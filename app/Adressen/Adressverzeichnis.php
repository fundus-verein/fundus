<?php

declare(strict_types=1);

namespace App\Adressen;

use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Abfragen an das eigene Adressverzeichnis (Fachkonzept 18.7, E-55), für Prüfung, Abgleich und Vorschläge beim Eingeben.
 *
 * Alle Vergleiche laufen über den Schlüssel aus adressverzeichnis_schluessel(): Die Anfrage schickt den Text, die
 * Datenbank normalisiert ihn mit derselben Funktion wie die gespeicherten Spalten. So können Daten und Suche nie
 * verschieden vereinfachen.
 *
 * Zwei Schalter entscheiden, ob geprüft wird:
 *   - Betrieb: Ist ein Verzeichnis geladen (ADRESSVERZEICHNIS_QUELLE, Ladebefehl)?
 *   - Vereinsparameter adresspruefung.aktiv: Will der Verein die Adressprüfung nutzen?
 */
final class Adressverzeichnis
{
    /** Quellenangabe, die jede Oberfläche mit Vorschlägen zeigt (Lizenz ODbL, Fachkonzept 18.7) */
    public const QUELLE = '© OpenStreetMap-Mitwirkende';

    /** Höchstens so viele Straßen holt eine Gegend; Berlin hat gut 10.000 */
    private const GEGEND_HOECHSTENS = 20_000;

    /** Ab dieser Trigramm-Ähnlichkeit (0 bis 1) gilt ein Ortsname als Tippfehler eines bekannten („Manheim“) */
    private const ORT_AEHNLICH = 0.5;

    private ?string $bestand = null;

    private bool $bestandGelesen = false;

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /** Ist die Adressprüfung am Stichtag eingeschaltet und ein Verzeichnis geladen? */
    public function bereit(string $stichtag): bool
    {
        return $this->parameter->wert('adresspruefung.aktiv', $stichtag) === true && $this->bestand() !== null;
    }

    /**
     * Der geltende Bestand („a“ oder „b“), null wenn nichts geladen ist. Auch null, wenn der Bestand leer ist: So
     * steht es nach dem Wiederherstellen einer Sicherung, bis die nächste Nacht neu lädt. Ein leeres Verzeichnis
     * würde sonst jede Anschrift „nicht gefunden“ melden.
     */
    public function bestand(): ?string
    {
        if (! $this->bestandGelesen) {
            $zeile = DB::selectOne(
                'SELECT v.aktiv FROM adressverzeichnis v
                  WHERE v.id = 1 AND EXISTS (SELECT 1 FROM adressverzeichnis_strasse s WHERE s.bestand = v.aktiv)'
            );
            $this->bestand = is_string($zeile->aktiv ?? null) ? $zeile->aktiv : null;
            $this->bestandGelesen = true;
        }

        return $this->bestand;
    }

    /**
     * Alle Straßen einer Gegend: unter der Postleitzahl oder in einem der Orte (auch als Ortsteil erfasst). Je Straße,
     * Postleitzahl und Ort eine Zeile; die Hausnummern aus mehreren Ortsteilen sind zusammengeführt.
     *
     * @param  list<string>  $orte
     * @return list<Verzeichnisstrasse>
     */
    public function gegend(?string $plz, array $orte): array
    {
        $bestand = $this->bestand();
        if ($bestand === null || ($plz === null && $orte === [])) {
            return [];
        }

        $bedingungen = [];
        $werte = [$bestand];
        if ($plz !== null) {
            $bedingungen[] = 'plz = ?';
            $werte[] = $plz;
        }
        foreach ($orte as $ort) {
            $bedingungen[] = 'ort_schluessel = adressverzeichnis_schluessel(?) OR teil_schluessel = adressverzeichnis_schluessel(?)';
            array_push($werte, $ort, $ort);
        }

        $zeilen = DB::select(
            'SELECT plz, ort, ortsteil, name, schluessel, hausnummern FROM adressverzeichnis_strasse
              WHERE bestand = ? AND ('.implode(' OR ', $bedingungen).')
              ORDER BY plz, ort, name, ortsteil NULLS FIRST
              LIMIT '.self::GEGEND_HOECHSTENS,
            $werte,
        );

        return self::zusammengefasst($zeilen);
    }

    /**
     * Straßen mit genau diesem Namen in der Gegend (schneller Weg für den Normalfall, ein Indexzugriff).
     *
     * @param  list<string>  $orte
     * @return list<Verzeichnisstrasse>
     */
    public function strasse(string $name, ?string $plz, array $orte): array
    {
        $bestand = $this->bestand();
        if ($bestand === null) {
            return [];
        }

        $bedingungen = [];
        $werte = [$bestand, $name];
        if ($plz !== null) {
            $bedingungen[] = 'plz = ?';
            $werte[] = $plz;
        }
        foreach ($orte as $ort) {
            $bedingungen[] = 'ort_schluessel = adressverzeichnis_schluessel(?) OR teil_schluessel = adressverzeichnis_schluessel(?)';
            array_push($werte, $ort, $ort);
        }
        if ($bedingungen === []) {
            return [];
        }

        return self::zusammengefasst(DB::select(
            'SELECT plz, ort, ortsteil, name, schluessel, hausnummern FROM adressverzeichnis_strasse
              WHERE bestand = ? AND schluessel = adressverzeichnis_schluessel(?) AND ('.implode(' OR ', $bedingungen).')
              ORDER BY plz, ort, name, ortsteil NULLS FIRST',
            $werte,
        ));
    }

    /**
     * Bekannte Orte, die einem unbekannten Ortsnamen ähneln („Manheim“ → Mannheim), ähnlichster zuerst. Über die
     * Trigramme (pg_trgm), weil hier keine Postleitzahl die Suche eingrenzt.
     *
     * @return list<string>
     */
    public function aehnlicheOrte(string $ort, int $anzahl = 3): array
    {
        $bestand = $this->bestand();
        if ($bestand === null) {
            return [];
        }

        // % nutzt den Index mit der Vorgabe-Schwelle 0,3; die eigene Schwelle filtert danach
        return array_values(array_map(fn (object $z): string => (string) ((array) $z)['ort'], DB::select(
            'SELECT ort, max(similarity(ort_schluessel, k.s)) AS wert
               FROM adressverzeichnis_strasse, (SELECT adressverzeichnis_schluessel(?) AS s) k
              WHERE bestand = ? AND ort_schluessel % k.s AND similarity(ort_schluessel, k.s) >= ?
              GROUP BY ort ORDER BY wert DESC, ort LIMIT ?',
            [$ort, $bestand, self::ORT_AEHNLICH, $anzahl],
        )));
    }

    /**
     * Vorschläge zu einer angefangenen Eingabe („Trützschler Str 23 Mannh“, „68199 Trütz“, „Q7 5“), für das Suchfeld
     * „Anschrift suchen“ in Verwaltung und Portal (Fachkonzept 18.7). Weniger als drei Zeichen fragen nicht.
     *
     * Die Eingabe zerfällt in Straße, Hausnummer, Postleitzahl und Ort. Gesucht wird über den Anfang des Schlüssels
     * (Zusammen-, Getrennt- und Bindestrichschreibung, „Str.“ zählen gleich); findet das nichts, über Trigramme
     * (Tippfehler). Ohne Postleitzahl und Ort kommen zuerst Straßen nahe dem Sitz des Vereins (Postleitzahl aus
     * verein.anschrift); das ersetzt das frühere Gebiet der Adressprüfung.
     *
     * @return list<Kartenanschrift>
     */
    public function vorschlaege(string $eingabe, string $stichtag, int $anzahl = 5): array
    {
        $eingabe = trim($eingabe);
        $bestand = $this->bestand();
        if (mb_strlen($eingabe) < 3 || $bestand === null) {
            return [];
        }
        $teile = self::eingabeZerlegen($eingabe);
        if ($teile['strasse'] === null) {
            return [];
        }

        $filter = '';
        $werte = [];
        if ($teile['plz'] !== null) {
            $filter .= ' AND plz LIKE ?';
            $werte[] = $teile['plz'].'%';
        }
        if ($teile['ort'] !== null) {
            $filter .= " AND (ort_schluessel LIKE adressverzeichnis_schluessel(?) || '%' OR teil_schluessel = adressverzeichnis_schluessel(?))";
            array_push($werte, $teile['ort'], $teile['ort']);
        }
        $vereinsplz = $this->vereinsplz($stichtag);
        // Eine Zahl allein wäre in ORDER BY die Nummer einer Spalte; darum ohne Sitz einfach nach Postleitzahl
        $abstand = $vereinsplz === null ? 'plz' : 'abs(plz::int - '.$vereinsplz.')';

        // Anfang des Schlüssels: genaue Treffer zuerst, dann die nächsten am Sitz des Vereins, dann die kürzesten
        $zeilen = DB::select(
            "SELECT plz, ort, ortsteil, name, schluessel, hausnummern FROM adressverzeichnis_strasse, (SELECT adressverzeichnis_schluessel(?) AS s) k
              WHERE bestand = ? AND k.s <> '' AND schluessel LIKE k.s || '%'{$filter}
              ORDER BY schluessel = k.s DESC, {$abstand}, length(name), name, plz
              LIMIT ?",
            [$teile['strasse'], $bestand, ...$werte, $anzahl * 4],
        );
        // Nichts mit diesem Anfang: Tippfehler über Trigramme, ähnlichste zuerst
        if ($zeilen === [] && mb_strlen($teile['strasse']) >= 4) {
            $zeilen = DB::select(
                "SELECT plz, ort, ortsteil, name, schluessel, hausnummern FROM adressverzeichnis_strasse, (SELECT adressverzeichnis_schluessel(?) AS s) k
                  WHERE bestand = ? AND schluessel % k.s{$filter}
                  ORDER BY similarity(schluessel, k.s) DESC, {$abstand}, name
                  LIMIT ?",
                [$teile['strasse'], $bestand, ...$werte, $anzahl * 4],
            );
        }

        $vorschlaege = [];
        foreach (self::zusammengefasst($zeilen) as $strasse) {
            $karte = $strasse->kartenanschrift($teile['hausnummer']);
            $vorschlaege[$karte->text()] ??= $karte;
        }

        return array_slice(array_values($vorschlaege), 0, $anzahl);
    }

    /**
     * Eine freie Eingabe in Straße, Hausnummer, Postleitzahl und Ort zerlegen:
     * „Trützschler Straße 23, 68199 Mannheim“ → Trützschler Straße | 23 | 68199 | Mannheim.
     * Mannheimer Quadrate („Q7 5“, „Q 7, 5“) sind Straßen aus Buchstabe und Zahl.
     *
     * @return array{strasse: ?string, hausnummer: ?string, plz: ?string, ort: ?string}
     */
    public static function eingabeZerlegen(string $eingabe): array
    {
        $rest = trim((string) preg_replace('/\s+/u', ' ', $eingabe));
        $plz = null;
        if (preg_match('/(?<!\d)(\d{5})(?!\d)/', $rest, $t) === 1) {
            $plz = $t[1];
            $rest = trim(str_replace($t[1], ' ', $rest));
        } elseif (preg_match('/^(\d{2,4})\s+(.+)$/u', $rest, $t) === 1) {
            // angefangene Postleitzahl vorne: „681 Trütz“
            [$plz, $rest] = [$t[1], $t[2]];
        }

        $strasse = $rest;
        $hausnummer = null;
        $ort = null;
        $quadrat = preg_match('/^([A-Ua-u]\s?\d{1,2})(?=[\s,]|$)(.*)$/u', $rest, $q) === 1;
        $kopf = $quadrat ? $q[1] : '';
        $schwanz = $quadrat ? $q[2] : $rest;
        if (preg_match('/^(.*?\p{L}[^\d,]*?)?[\s,]*(\d+\s?[a-zA-Z]?(?:\s?[-\/]\s?\d+[a-zA-Z]?)?)\b[\s,]*(.*)$/u', $schwanz, $t) === 1 && ($quadrat || trim($t[1]) !== '')) {
            $strasse = trim($kopf.' '.trim($t[1]));
            $hausnummer = str_replace(' ', '', $t[2]);
            $ort = trim($t[3], " ,\t") ?: null;
        } elseif ($quadrat) {
            $strasse = $kopf;
            $ort = trim($schwanz, " ,\t") ?: null;
        } elseif (str_contains($rest, ',')) {
            [$strasse, $ort] = array_map('trim', explode(',', $rest, 2));
            $ort = $ort !== '' ? $ort : null;
        }
        $strasse = trim($strasse, " ,\t");

        return ['strasse' => $strasse !== '' ? $strasse : null, 'hausnummer' => $hausnummer, 'plz' => $plz, 'ort' => $ort];
    }

    /** Postleitzahl des Vereinssitzes aus verein.anschrift („Schulstraße 1 · 68159 Mannheim“), als Zahl */
    private function vereinsplz(string $stichtag): ?int
    {
        $anschrift = $this->parameter->wert('verein.anschrift', $stichtag);

        return is_string($anschrift) && preg_match('/(?<!\d)(\d{5})(?!\d)/', $anschrift, $t) === 1 ? (int) $t[1] : null;
    }

    /**
     * Zeilen mit gleicher Straße, Postleitzahl und gleichem Ort zusammenführen. Eine Straße durch zwei Ortsteile steht
     * im Auszug zweimal; für Fundus ist es eine Straße mit allen ihren Häusern. Ebenso eine Straße, die OpenStreetMap in
     * zwei Schreibweisen führt („Rohrhofer Straße“ und „Rohrhoferstraße“, Abgleichliste 30.11.2026): gleicher Schlüssel,
     * eine Straße. Sie heißt wie die Schreibweise mit den meisten Häusern; die übrigen gelten auch als richtig.
     *
     * @param  array<int, object>  $zeilen
     * @return list<Verzeichnisstrasse>
     */
    private static function zusammengefasst(array $zeilen): array
    {
        /** @var array<string, array{plz: string, ort: string, ortsteil: ?string, namen: array<string, int>, hausnummern: array<string, true>}> $strassen */
        $strassen = [];
        foreach ($zeilen as $zeile) {
            $z = array_map(fn (mixed $w): ?string => is_scalar($w) ? (string) $w : null, (array) $zeile);
            [$plz, $ort, $name] = [$z['plz'] ?? '', $z['ort'] ?? '', $z['name'] ?? ''];
            $schluessel = $plz.'|'.$ort.'|'.($z['schluessel'] ?? $name);
            $nummern = ($z['hausnummern'] ?? '') === '' ? [] : explode(',', (string) $z['hausnummern']);
            $strassen[$schluessel] ??= ['plz' => $plz, 'ort' => $ort, 'ortsteil' => $z['ortsteil'] ?? null, 'namen' => [], 'hausnummern' => []];
            $strassen[$schluessel]['namen'][$name] = ($strassen[$schluessel]['namen'][$name] ?? 0) + count($nummern);
            foreach ($nummern as $nummer) {
                $strassen[$schluessel]['hausnummern'][$nummer] = true;
            }
        }

        return array_values(array_map(function (array $s): Verzeichnisstrasse {
            $namen = $s['namen'];
            arsort($namen);
            $namen = array_map('strval', array_keys($namen));

            return new Verzeichnisstrasse($s['plz'], $s['ort'], $s['ortsteil'], $namen[0], array_map('strval', array_keys($s['hausnummern'])), $namen);
        }, $strassen));
    }
}
