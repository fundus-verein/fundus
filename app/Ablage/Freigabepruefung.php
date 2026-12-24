<?php

declare(strict_types=1);

namespace App\Ablage;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Freigabeprüfung der externen Ablage (Fachkonzept 18.5, 25.11.2026): Hat das Ablagekonto an jedem Ziel genau
 * die Rechte, die es braucht? Fundus darf in Dokumentablage und Export nur neue Dateien anlegen (E-17); dass es dort
 * nicht überschreiben oder löschen kann, sichert die Nextcloud-Freigabe „nur Erstellen“. Zu viele Rechte fallen im
 * Betrieb nie auf, weil kein Lauf daran scheitert. Darum liest Fundus die Rechte täglich und auf Knopfdruck.
 *
 * **Nur lesend** (25.11.2026, keine Testdatei): eine WebDAV-Abfrage PROPFIND mit Tiefe 0 je Ordner. Nextcloud
 * meldet in `ocs:share-permissions` (Namensraum open-collaboration-services.org) die Rechte der Freigabe (1 Lesen,
 * 2 Bearbeiten, 4 Erstellen, 8 Löschen, 16 Teilen) und in `oc:owner-id` den Besitzer. Auf dem Ziel wird nichts
 * angelegt, geändert oder gelöscht.
 *
 * `oc:permissions` (Buchstaben) taugt nur als Ersatz: Am obersten Ordner einer Freigabe setzt Nextcloud dort immer
 * `D` und `NV`, weil der Empfänger die Freigabe bei sich entfernen und umbenennen darf (Nextcloud 31,
 * SharedStorage::getPermissions und DavUtil::getDavPermissions). Bis 25.11.2026 fragte Fundus die nicht vorhandene
 * Eigenschaft `nc:share-permissions` ab und meldete darum bei richtig eingerichteten Freigaben „Bearbeiten, Löschen“.
 *
 * Meldungen enthalten keine Pfade, Adressen oder Namen (wie ablage_lauf), denn ablage_pruefung wird nicht gelöscht.
 */
class Freigabepruefung
{
    public const int LESEN = 1;

    public const int BEARBEITEN = 2;

    public const int ERSTELLEN = 4;

    public const int LOESCHEN = 8;

    public const int TEILEN = 16;

    /** Bezeichnungen wie im Freigabedialog der Nextcloud */
    private const array WORTE = [
        self::LESEN => 'Lesen', self::ERSTELLEN => 'Erstellen', self::BEARBEITEN => 'Bearbeiten',
        self::LOESCHEN => 'Löschen', self::TEILEN => 'Teilen',
    ];

    /** Nur die Eigenschaften, die die Prüfung braucht */
    private const string ANFRAGE = <<<'XML'
        <?xml version="1.0" encoding="utf-8"?>
        <d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns" xmlns:ocs="http://open-collaboration-services.org/ns">
          <d:prop><d:resourcetype/><oc:permissions/><ocs:share-permissions/><oc:owner-id/></d:prop>
        </d:propfind>
        XML;

    public function __construct(
        private readonly Ablageziele $ziele,
        private readonly RcloneKennwort $kennwort,
    ) {}

    /**
     * Alle eingerichteten Ziele prüfen und das Ergebnis eintragen (täglich und Knopf auf Verwaltung › Sicherung).
     *
     * @return array<string, array{ergebnis: string, rechte: ?string, meldung: string}>
     */
    public function allePruefen(): array
    {
        $ergebnisse = [];
        foreach (Ablageziele::ALLE as $art) {
            if ($this->ziele->eingerichtet($art)) {
                $ergebnisse[$art] = $this->pruefen($art);
                DB::table('ablage_pruefung')->insert(['art' => $art, 'zeitpunkt' => now()] + $ergebnisse[$art]);
            }
        }

        return $ergebnisse;
    }

    /**
     * Ein Ziel prüfen, ohne einzutragen.
     *
     * @return array{ergebnis: string, rechte: ?string, meldung: string}
     */
    public function pruefen(string $art): array
    {
        $ziel = $this->ziele->ziel($art) ?? throw new \InvalidArgumentException("Ablageziel „{$art}“ ist nicht eingerichtet.");
        if (str_starts_with($ziel, '/')) {
            return $this->ordnerPruefen($art, $ziel);
        }
        [$remote, $ordner] = explode(':', $ziel, 2) + [1 => ''];

        return $this->remotePruefen($art, $remote, $ordner);
    }

    /** Das jüngste Ergebnis eines eingerichteten Ziels */
    public function letzte(string $art): ?\stdClass
    {
        if (! $this->ziele->eingerichtet($art)) {
            return null;
        }

        return DB::selectOne('select * from ablage_pruefung where art = ? order by zeitpunkt desc, id desc limit 1', [$art]);
    }

    /** Für die Arbeitsliste „Ablage-Freigabe falsch“: eingerichtete Ziele, deren letzte Prüfung „falsch“ ergab */
    public function anzahlFalsch(): int
    {
        return count(array_filter(Ablageziele::ALLE, fn (string $art): bool => $this->letzte($art)?->ergebnis === 'falsch'));
    }

    /** @return array{ergebnis: string, rechte: ?string, meldung: string} */
    private function remotePruefen(string $art, string $remote, string $ordner): array
    {
        // Wie rclone den Namen in Umgebungsvariablen schreibt: groß, „-“ als „_“
        $praefix = 'RCLONE_CONFIG_'.strtoupper(str_replace('-', '_', $remote)).'_';
        $typ = $this->umgebung($praefix.'TYPE');
        if ($typ === null) {
            return $this->ergebnis('falsch', "In der .env fehlt {$praefix}TYPE: Das Remote ist nicht beschrieben.");
        }
        if (strtolower($typ) !== 'webdav') {
            return $this->ergebnis('nicht_pruefbar', "Rechte prüft Fundus nur bei Nextcloud (WebDAV); dieses Ziel ist vom Typ „{$typ}“.");
        }
        $url = $this->umgebung($praefix.'URL');
        $benutzer = $this->umgebung($praefix.'USER');
        $verschleiert = $this->umgebung($praefix.'PASS');
        if ($url === null || $benutzer === null || $verschleiert === null) {
            return $this->ergebnis('falsch', "In der .env fehlen {$praefix}URL, _USER oder _PASS.");
        }
        try {
            $kennwort = $this->kennwort->entschleiern($verschleiert);
        } catch (AblageNichtErreichbar) {
            return $this->ergebnis('falsch', "{$praefix}PASS lässt sich nicht lesen. Ist es mit „rclone obscure“ verschleiert?");
        }

        $teile = array_values(array_filter(explode('/', $ordner), fn (string $teil): bool => $teil !== ''));
        $adresse = rtrim($url, '/').'/'.implode('/', array_map('rawurlencode', $teile));
        try {
            $antwort = Http::withBasicAuth($benutzer, $kennwort)
                ->withHeaders(['Depth' => '0'])
                ->withBody(self::ANFRAGE, 'application/xml; charset=utf-8')
                ->connectTimeout(15)->timeout(30)
                ->send('PROPFIND', $adresse);
        } catch (ConnectionException) {
            return $this->ergebnis('nicht_erreichbar', 'Die Nextcloud antwortet nicht. Der nächste Lauf prüft erneut.');
        }

        return match ($antwort->status()) {
            207 => $this->deuten($art, $antwort->body(), $benutzer),
            401 => $this->ergebnis('falsch', 'Anmeldung abgelehnt (401). Benutzer und App-Kennwort in der .env prüfen.'),
            403 => $this->ergebnis('falsch', 'Zugriff verweigert (403). Ist der Ordner an das Ablagekonto freigegeben?'),
            404 => $this->ergebnis('falsch', 'Diesen Ordner gibt es beim Ablagekonto nicht (404). Ist die Freigabe angenommen, und stimmt der Name in FUNDUS_ABLAGE_'.strtoupper($art).'?'),
            default => $this->ergebnis('nicht_erreichbar', 'Die Nextcloud meldet HTTP '.$antwort->status().'. Der nächste Lauf prüft erneut.'),
        };
    }

    /**
     * Die PROPFIND-Antwort lesen und mit dem Soll vergleichen.
     *
     * @return array{ergebnis: string, rechte: ?string, meldung: string}
     */
    private function deuten(string $art, string $xml, string $benutzer): array
    {
        $dom = new \DOMDocument;
        // LIBXML_NONET: nichts nachladen; externe Entitäten lädt PHP 8 ohnehin nicht
        if (trim($xml) === '' || ! @$dom->loadXML($xml, LIBXML_NONET)) {
            return $this->ergebnis('nicht_erreichbar', 'Die Antwort des Ziels ist nicht lesbar.');
        }
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('d', 'DAV:');
        $xpath->registerNamespace('oc', 'http://owncloud.org/ns');
        $xpath->registerNamespace('ocs', 'http://open-collaboration-services.org/ns');
        $basis = '(//d:response)[1]/d:propstat[contains(d:status, " 200")]/d:prop/';
        $wert = function (string $eigenschaft) use ($xpath, $basis): ?string {
            $knoten = $xpath->query($basis.$eigenschaft);
            $erster = $knoten === false ? null : $knoten->item(0);
            $text = $erster instanceof \DOMNode ? trim($erster->textContent) : '';

            return $text === '' ? null : $text;
        };

        $sammlung = $xpath->query($basis.'d:resourcetype/d:collection');
        if ($sammlung === false || $sammlung->length === 0) {
            return $this->ergebnis('falsch', 'Das Ziel ist eine Datei, kein Ordner.');
        }
        $freigabe = $wert('ocs:share-permissions');
        $buchstaben = $wert('oc:permissions');
        if (($freigabe === null || ! ctype_digit($freigabe)) && $buchstaben === null) {
            return $this->ergebnis('nicht_pruefbar', 'Das Ziel antwortet, meldet aber keine Rechte. Rechte prüft Fundus nur bei Nextcloud.');
        }
        $genau = $freigabe !== null && ctype_digit($freigabe);
        // Ohne ocs:share-permissions: In einer Freigabe (S oder M) sagen D und NV nichts über die Dateien darin
        $unsicher = ! $genau && strpbrk((string) $buchstaben, 'SM') !== false;
        $rechte = $genau ? (int) $freigabe : $this->ausBuchstaben((string) $buchstaben, $unsicher);
        $worte = $this->worte($rechte);

        // Ein eigener Ordner des Ablagekontos hat immer alle Rechte; nur eine Freigabe aus einem anderen Konto
        // lässt sich auf „Erstellen“ begrenzen (docs/technik/ablage.md, Nextcloud einrichten, Schritt 1 bis 3)
        $besitzer = $wert('oc:owner-id');
        if ($art !== Ablageziele::IMPORT && $besitzer !== null && strcasecmp($besitzer, $benutzer) === 0) {
            return $this->ergebnis('falsch', 'Der Ordner gehört dem Ablagekonto selbst, Fundus hat dort alle Rechte. Den Ordner im Konto des Vereins anlegen und an das Ablagekonto nur mit „Erstellen“ freigeben.', $worte);
        }

        if ($unsicher) {
            return $this->ungefaehr($art, $rechte, $worte);
        }

        $fehler = [];
        if ($art === Ablageziele::IMPORT) {
            if (($rechte & self::LOESCHEN) === 0) {
                $fehler[] = 'Fundus darf hier nicht löschen, übernommene Dateien blieben im Import-Ordner liegen. In der Freigabe „Löschen“ anhaken.';
            }
        } else {
            if (($rechte & self::ERSTELLEN) === 0) {
                $fehler[] = 'Fundus darf hier keine Dateien anlegen. In der Freigabe „Erstellen“ anhaken.';
            }
            $zuviel = $this->worte($rechte & (self::BEARBEITEN | self::LOESCHEN));
            if ($zuviel !== null) {
                $fehler[] = "Die Freigabe erlaubt auch {$this->undListe($zuviel)}. Fundus braucht nur „Erstellen“: bitte abwählen, damit die Ablage auch bei einem übernommenen Server unversehrt bleibt.";
            }
        }
        if ($fehler !== []) {
            return $this->ergebnis('falsch', implode(' ', $fehler), $worte);
        }
        if (($rechte & self::TEILEN) !== 0) {
            return $this->ergebnis('hinweis', 'Die Freigabe erlaubt Teilen. Fundus braucht das nicht; besser abwählen.', $worte);
        }

        return $this->ergebnis('ok', $art === Ablageziele::IMPORT
            ? 'Freigabe passt: Fundus kann Dateien holen und danach löschen.'
            : 'Freigabe passt: Fundus kann neue Dateien anlegen, aber nichts ändern oder löschen.', $worte);
    }

    /**
     * Ein Ordner im Container (Ziel beginnt mit „/“): Ob Fundus löschen oder überschreiben kann, regeln dort die
     * Rechte des Dateisystems, und die lassen sich ohne Schreibversuch nicht sicher feststellen.
     *
     * @return array{ergebnis: string, rechte: ?string, meldung: string}
     */
    private function ordnerPruefen(string $art, string $ordner): array
    {
        if (! is_dir($ordner)) {
            return $this->ergebnis('falsch', 'Der Ordner fehlt (Freigabe nicht eingehängt?).');
        }
        if (! is_writable($ordner)) {
            return $this->ergebnis('falsch', $art === Ablageziele::IMPORT
                ? 'Fundus darf in diesem Ordner nicht löschen; übernommene Dateien blieben liegen.'
                : 'Fundus darf in diesem Ordner nichts anlegen.');
        }

        return $art === Ablageziele::IMPORT
            ? $this->ergebnis('ok', 'Ordner beschreibbar: Fundus kann Dateien holen und danach löschen.')
            : $this->ergebnis('nicht_pruefbar', 'Ordner beschreibbar. Ob Fundus dort auch löschen kann, regeln die Rechte des Dateisystems; das prüft Fundus nur bei Nextcloud.');
    }

    /**
     * Nur die Buchstaben aus oc:permissions, ohne die Rechte der Freigabe: Fundus sieht sicher, ob es anlegen darf,
     * aber nicht, ob es auch ändern oder löschen darf (D und NV stehen am Freigabeordner immer). Darum weder „passt“
     * noch „zu viel“, sondern „nicht prüfbar“; nur ein fehlendes „Erstellen“ ist sicher falsch.
     *
     * @return array{ergebnis: string, rechte: ?string, meldung: string}
     */
    private function ungefaehr(string $art, int $rechte, ?string $worte): array
    {
        if (($rechte & self::ERSTELLEN) === 0) {
            return $this->ergebnis('falsch', 'Fundus darf hier keine Dateien anlegen. In der Freigabe „Erstellen“ anhaken.', $worte);
        }

        return $this->ergebnis('nicht_pruefbar', $art === Ablageziele::IMPORT
            ? 'Fundus kann hier Dateien sehen. Ob es sie nach der Übernahme löschen darf, meldet diese Nextcloud nicht (ocs:share-permissions fehlt).'
            : 'Fundus kann hier Dateien anlegen. Ob die Freigabe auch Bearbeiten oder Löschen erlaubt, meldet diese Nextcloud nicht (ocs:share-permissions fehlt).', $worte);
    }

    /**
     * Ohne ocs:share-permissions (ownCloud, ältere Nextcloud): die Buchstaben aus oc:permissions. In einer Freigabe
     * ($unsicher) bleiben D, N, V und W außen vor, weil Nextcloud sie am Freigabeordner immer setzt.
     */
    private function ausBuchstaben(string $buchstaben, bool $unsicher): int
    {
        $zeichen = ['C' => self::ERSTELLEN, 'K' => self::ERSTELLEN, 'R' => self::TEILEN];
        if (! $unsicher) {
            $zeichen += ['W' => self::BEARBEITEN, 'N' => self::BEARBEITEN, 'D' => self::LOESCHEN];
        }
        $rechte = self::LESEN;
        foreach ($zeichen as $buchstabe => $recht) {
            if (str_contains($buchstaben, $buchstabe)) {
                $rechte |= $recht;
            }
        }

        return $rechte;
    }

    private function worte(int $rechte): ?string
    {
        $worte = [];
        foreach (self::WORTE as $recht => $wort) {
            if (($rechte & $recht) !== 0) {
                $worte[] = $wort;
            }
        }

        return $worte === [] ? null : implode(', ', $worte);
    }

    /** „Bearbeiten, Löschen“ → „„Bearbeiten“ und „Löschen““ */
    private function undListe(string $worte): string
    {
        $teile = array_map(fn (string $wort): string => "„{$wort}“", explode(', ', $worte));
        $letztes = array_pop($teile);

        return $teile === [] ? (string) $letztes : implode(', ', $teile).' und '.$letztes;
    }

    private function umgebung(string $name): ?string
    {
        $wert = getenv($name);
        if ($wert === false) {
            $wert = $_ENV[$name] ?? $_SERVER[$name] ?? null;
        }

        return is_string($wert) && trim($wert) !== '' ? trim($wert) : null;
    }

    /** @return array{ergebnis: string, rechte: ?string, meldung: string} */
    private function ergebnis(string $ergebnis, string $meldung, ?string $rechte = null): array
    {
        return ['ergebnis' => $ergebnis, 'rechte' => $rechte, 'meldung' => $meldung];
    }
}
