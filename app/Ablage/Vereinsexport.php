<?php

declare(strict_types=1);

namespace App\Ablage;

use App\Console\Commands\NeuVerschluesseln;
use App\Handbuch\Pruefunterlagen;
use App\Kassenbuch\Tabellenformat\KassenbuchdatenLaden;
use App\Kassenbuch\Tabellenformat\KassenbuchTabelle;
use App\Models\Mitgliedschaft;
use App\Support\Csv;
use App\Support\Iban;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Vereins-Export (Fachkonzept 18.4 a, 18.5 Aufgabe 2 „lesbare Sicherung“): alle Daten des Vereins in offenen
 * Formaten, lesbar ohne Fundus. 21.11.2026: monatlich in die externe Ablage, im Klartext und vollständig,
 * auch mit IBAN (Schutz durch die Freigabe, E-17).
 *
 *   LIESMICH.txt              was wo steht
 *   tabellen/<tabelle>.csv    jede Tabelle mit allen Zeitständen (Gültigkeitszeit als Bereich „[ab,bis)“),
 *                             dazu das Änderungsprotokoll; IBAN und verschlüsselte Angaben im Klartext
 *   datenwoerterbuch.csv      jede Spalte mit Typ, Pflicht und Verweis auf eine andere Tabelle
 *   mitglieder-<stichtag>.csv Mitgliederliste zum Stichtag
 *   kassenbuch/<jahr>.xlsx    Kassenbuch je Geschäftsjahr im Kassenbuch-Tabellenformat (wieder einlesbar)
 *   dokumentation/*.md        Verfahrensdokumentation, VVT und TOMs in der Fassung des Programmstands (19.1 Regel 5)
 *   exportprotokoll.csv       Datei, Zeilen, Größe, SHA-256
 *   pruefsummen.sha256        Prüfsummen zum Nachprüfen mit `sha256sum -c`
 *
 * Die Dokumente selbst liegen in der Dokumentablage daneben (18.5 Aufgabe 1) und werden nicht jeden Monat neu
 * kopiert; tabellen/ablage_datei.csv sagt, welche Datei zu welcher Dokumentversion gehört.
 *
 * CSV wie in Deutschland üblich für Excel: UTF-8 mit BOM, Semikolon, Ja/Nein als „ja“/„nein“.
 */
final class Vereinsexport
{
    /** Tabellen, die nicht hineingehören, mit Grund (Technik, Sitzungen, Kennwörter) */
    public const array AUSGENOMMEN = [
        'migrations' => 'technisch, die Anwendung darf sie nicht lesen',
        'sessions' => 'Anmeldesitzungen', 'cache' => 'Zwischenspeicher', 'cache_locks' => 'Zwischenspeicher',
        'jobs' => 'Warteschlange', 'job_batches' => 'Warteschlange', 'failed_jobs' => 'Warteschlange',
        'password_reset_tokens' => 'Links zum Kennwort-Setzen',
        'anmeldeprotokoll' => 'Betriebsprotokoll der Anmeldungen (IP-Adressen), keine Vereinsdaten',
    ];

    /** Spalten, die nie hinausgehen: Kennwörter und Zwei-Faktor-Geheimnisse der Konten */
    public const array SPALTEN_AUSGENOMMEN = [
        'users' => ['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'],
        'lastschriftdatei' => ['inhalt_verschluesselt'],
    ];

    /** Tabellen mit verschlüsselter JSON-Spalte „angaben“ */
    private const array ANGABEN = NeuVerschluesseln::ANGABEN;

    public function __construct(
        private readonly KassenbuchdatenLaden $kassenbuchLaden,
        private readonly KassenbuchTabelle $kassenbuch,
    ) {}

    /**
     * Export in einen (leeren) lokalen Ordner schreiben.
     *
     * @param  list<string>  $bereiche  nur Tabellen dieser Bereiche (Tabellenkommentar „Bereich: Zweck“); leer = alle
     * @param  list<string>  $jahre  nur diese Geschäftsjahre im Kassenbuch; leer = alle
     * @return list<array{datei: string, zeilen: ?int, groesse: int, sha256: string}>
     */
    public function erstellen(string $ordner, string $stichtag, array $bereiche = [], array $jahre = []): array
    {
        if (! is_dir($ordner) && ! mkdir($ordner, 0700, true) && ! is_dir($ordner)) {
            throw new \RuntimeException('Der Arbeitsordner für den Export lässt sich nicht anlegen.');
        }
        $zeilen = [];
        $bereichVon = $this->bereiche();
        $gewuenscht = fn (string $bereich): bool => $bereiche === [] || in_array($bereich, $bereiche, true);
        $nurJahre = $jahre;

        // Ein Stand über alle Tabellen: lesende Transaktion mit Schnappschuss (in einer schon laufenden Transaktion,
        // etwa im Test, gilt deren Stand)
        $lesen = function () use ($ordner, $stichtag, &$zeilen, $bereichVon, $gewuenscht): void {
            mkdir($ordner.'/tabellen', 0700);
            foreach ($this->tabellen() as $tabelle) {
                if (! $gewuenscht($bereichVon[$tabelle] ?? '')) {
                    continue;
                }
                $zeilen["tabellen/{$tabelle}.csv"] = $this->tabelle($tabelle, "{$ordner}/tabellen/{$tabelle}.csv");
            }
            $zeilen['datenwoerterbuch.csv'] = $this->woerterbuch($ordner.'/datenwoerterbuch.csv');
            if ($gewuenscht('Mitglieder')) {
                $zeilen["mitglieder-{$stichtag}.csv"] = $this->mitglieder($ordner."/mitglieder-{$stichtag}.csv", $stichtag);
            }
        };
        if (DB::transactionLevel() > 0) {
            $lesen();
        } else {
            DB::transaction(function () use ($lesen): void {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
                $lesen();
            });
        }

        $jahre = ! $gewuenscht('Kassenbuch') ? [] : DB::table('geschaeftsjahr')->when($nurJahre !== [], fn ($query) => $query->whereIn('bezeichnung', $nurJahre))
            ->orderBy('zeitraum')->pluck('bezeichnung')->all();
        if ($jahre !== []) {
            mkdir($ordner.'/kassenbuch', 0700);
        }
        foreach ($jahre as $jahr) {
            $name = 'kassenbuch/'.str_replace('/', '-', (string) $jahr).'.xlsx';
            $this->kassenbuch->speichern($this->kassenbuchLaden->fuerJahr((string) $jahr, new \DateTimeImmutable), "{$ordner}/{$name}", 'xlsx');
            $zeilen[$name] = null;
        }

        // Verfahrensdokumentation, VVT und TOMs des laufenden Programmstands (19.1 Regel 5); im Image enthalten
        mkdir($ordner.'/dokumentation', 0700);
        foreach (array_keys(Pruefunterlagen::UNTERLAGEN) as $art) {
            if (is_file(Pruefunterlagen::pfad($art))) {
                copy(Pruefunterlagen::pfad($art), "{$ordner}/dokumentation/{$art}.md");
                $zeilen["dokumentation/{$art}.md"] = null;
            }
        }

        file_put_contents($ordner.'/LIESMICH.txt', $this->liesmich($stichtag));
        $zeilen['LIESMICH.txt'] = null;

        $protokoll = [];
        foreach ($zeilen as $datei => $anzahl) {
            $protokoll[] = ['datei' => $datei, 'zeilen' => $anzahl, 'groesse' => (int) filesize("{$ordner}/{$datei}"), 'sha256' => (string) hash_file('sha256', "{$ordner}/{$datei}")];
        }
        $this->csv($ordner.'/exportprotokoll.csv', ['datei', 'zeilen', 'groesse', 'sha256'], array_map(fn (array $p): array => array_values($p), $protokoll));
        $summen = implode('', array_map(fn (array $p): string => $p['sha256'].'  '.$p['datei']."\n", $protokoll));
        file_put_contents($ordner.'/pruefsummen.sha256', $summen);

        return $protokoll;
    }

    /** @return list<string> */
    public function tabellen(): array
    {
        $alle = DB::table('pg_tables')->whereRaw('schemaname = current_schema()')->orderBy('tablename')->pluck('tablename')->all();

        return array_values(array_filter(array_map('strval', $alle), fn (string $t): bool => ! array_key_exists($t, self::AUSGENOMMEN)));
    }

    /** @return array<string, string> Tabelle => Bereich aus dem Tabellenkommentar (E-46) */
    public function bereiche(): array
    {
        $bereiche = [];
        foreach (DB::select("select c.relname as t, split_part(coalesce(obj_description(c.oid), ''), ':', 1) as b from pg_class c join pg_namespace n on n.oid = c.relnamespace
                              where n.nspname = current_schema() and c.relkind in ('r', 'p')") as $z) {
            if (! array_key_exists($z->t, self::AUSGENOMMEN)) {
                $bereiche[(string) $z->t] = (string) $z->b;
            }
        }

        return $bereiche;
    }

    private function tabelle(string $tabelle, string $datei): int
    {
        $spalten = array_values(array_diff(
            DB::table('information_schema.columns')->whereRaw('table_schema = current_schema()')->where('table_name', $tabelle)->orderBy('ordinal_position')->pluck('column_name')->map(fn ($s): string => (string) $s)->all(),
            self::SPALTEN_AUSGENOMMEN[$tabelle] ?? [],
        ));
        $chiffren = array_keys(array_diff_key(NeuVerschluesseln::SPALTEN[$tabelle] ?? [], array_flip(self::SPALTEN_AUSGENOMMEN[$tabelle] ?? [])));
        $angaben = in_array($tabelle, self::ANGABEN, true);

        $kopf = array_map(fn (string $s): string => in_array($s, $chiffren, true) ? (string) preg_replace('/_verschluesselt$/', '', $s) : $s, $spalten);
        $griff = $this->oeffnen($datei, $kopf);
        $anzahl = 0;
        $liste = implode(', ', array_map(fn (string $s): string => '"'.str_replace('"', '""', $s).'"', $spalten));
        foreach (DB::cursor("select {$liste} from \"{$tabelle}\" order by 1") as $zeile) {
            $werte = [];
            foreach ($spalten as $spalte) {
                $wert = $zeile->{$spalte};
                if ($wert !== null && in_array($spalte, $chiffren, true)) {
                    $wert = $this->entschluesseln((string) $wert);
                } elseif ($wert !== null && $angaben && $spalte === 'angaben') {
                    $wert = $this->angabenKlar((string) $wert);
                }
                $werte[] = $this->text($wert);
            }
            fputcsv($griff, $werte, ';', '"', '');
            $anzahl++;
        }
        fclose($griff);

        return $anzahl;
    }

    private function woerterbuch(string $datei): int
    {
        $zeilen = DB::select(
            "select c.table_name, c.column_name, c.data_type, c.is_nullable,
                    (select string_agg(distinct ccu.table_name || '.' || ccu.column_name, ', ')
                       from information_schema.key_column_usage k
                       join information_schema.table_constraints tc on tc.constraint_name = k.constraint_name and tc.constraint_schema = k.constraint_schema
                       join information_schema.constraint_column_usage ccu on ccu.constraint_name = k.constraint_name and ccu.constraint_schema = k.constraint_schema
                      where tc.constraint_type = 'FOREIGN KEY' and k.table_schema = c.table_schema and k.table_name = c.table_name and k.column_name = c.column_name) as verweis,
                    col_description((quote_ident(c.table_schema) || '.' || quote_ident(c.table_name))::regclass, c.ordinal_position) as beschreibung
               from information_schema.columns c
              where c.table_schema = current_schema()
              order by c.table_name, c.ordinal_position",
        );
        $tabellen = array_flip($this->tabellen());
        $daten = [];
        foreach ($zeilen as $z) {
            if (! isset($tabellen[$z->table_name]) || in_array($z->column_name, self::SPALTEN_AUSGENOMMEN[$z->table_name] ?? [], true)) {
                continue;
            }
            $verschluesselt = array_key_exists((string) $z->column_name, NeuVerschluesseln::SPALTEN[$z->table_name] ?? []);
            $daten[] = [
                $z->table_name,
                $verschluesselt ? preg_replace('/_verschluesselt$/', '', (string) $z->column_name) : $z->column_name,
                $verschluesselt ? 'text (in Fundus verschlüsselt, hier Klartext)' : $z->data_type,
                $z->is_nullable === 'NO' ? 'ja' : 'nein',
                $z->verweis ?? '',
                $z->beschreibung ?? '',
            ];
        }
        $this->csv($datei, ['tabelle', 'spalte', 'typ', 'pflicht', 'verweis', 'beschreibung'], $daten);

        return count($daten);
    }

    private function mitglieder(string $datei, string $stichtag): int
    {
        $partnernummern = DB::table('partner')->pluck('partnernummer', 'id')->all();
        $daten = Mitgliedschaft::zumStichtag($stichtag)->orderBy('mitgliedsnummer')->get()
            ->map(fn (Mitgliedschaft $m): array => [
                $m->mitgliedsnummer, $partnernummern[$m->partner_id] ?? '', $m->getAttribute('anzeigename'), $m->getAttribute('strasse'), $m->getAttribute('ort'),
                $m->getAttribute('email'), $m->getAttribute('telefon'), $m->getAttribute('mitgliedsart'), $m->getAttribute('statusanzeige'),
                $m->getAttribute('eintritt'), $m->getAttribute('austritt'),
            ])->values()->all();
        $this->csv($datei, ['mitgliedsnummer', 'partnernummer', 'name', 'strasse', 'ort', 'email', 'telefon', 'mitgliedsart', 'status', 'eintritt', 'austritt'], $daten);

        return count($daten);
    }

    private function liesmich(string $stichtag): string
    {
        $ausgenommen = implode("\n", array_map(fn (string $t, string $g): string => "  - {$t}: {$g}", array_keys(self::AUSGENOMMEN), self::AUSGENOMMEN));

        return <<<TXT
            Vereins-Export aus Fundus, Stand {$stichtag}
            ==========================================

            Dieser Ordner enthält alle Daten des Vereins in offenen Formaten. Er lässt sich ohne Fundus lesen,
            z. B. mit Excel, LibreOffice oder einem Texteditor. Er enthält personenbezogene Daten und Bankdaten:
            nur für Berechtigte, nicht weitergeben.

            tabellen/           je Tabelle eine CSV-Datei (UTF-8, Semikolon) mit allen Zeitständen.
                                „gueltig“ ist ein Zeitraum „[ab,bis)“: ab einschließlich, bis ausschließlich,
                                leer = offen. aenderungsprotokoll.csv ist das Änderungsprotokoll mit Prüfkette.
                                IBAN-Spalten stehen im Klartext (in Fundus verschlüsselt).
            datenwoerterbuch.csv  jede Spalte mit Typ, Pflicht und Verweis auf eine andere Tabelle.
                                Ausführlich: Datenwörterbuch der technischen Dokumentation (docs/technik/datenmodell.md).
            mitglieder-*.csv    Mitgliederliste zum Stichtag.
            kassenbuch/         Kassenbuch je Geschäftsjahr im Kassenbuch-Tabellenformat; lässt sich wieder einlesen.
            dokumentation/      Verfahrensdokumentation (verfahrensdoku.md), Verzeichnis der Verarbeitungstätigkeiten (vvt.md)
                                und Schutzmaßnahmen (toms.md) in der Fassung des Programmstands beim Export.
            exportprotokoll.csv Datei, Zeilenzahl, Größe und SHA-256 jeder Datei.
            pruefsummen.sha256  zum Nachprüfen: sha256sum -c pruefsummen.sha256

            Texte, die wie eine Formel beginnen (=, +, -, @), haben in den CSV-Dateien ein vorangestelltes Hochkomma,
            damit Excel sie nicht ausführt. In Fundus selbst steht der Text ohne dieses Zeichen.

            Die Dokumente liegen in der Dokumentablage neben diesem Ordner; welche Datei zu welcher Dokumentversion
            gehört, steht in tabellen/ablage_datei.csv.

            Nicht enthalten:
            {$ausgenommen}
              - Kennwörter und Zwei-Faktor-Geheimnisse der Konten, Inhalt der Lastschriftdateien

            TXT;
    }

    /**
     * @param  list<string>  $kopf
     * @param  array<int, array<int, mixed>>  $zeilen
     */
    private function csv(string $datei, array $kopf, array $zeilen): void
    {
        $griff = $this->oeffnen($datei, $kopf);
        foreach ($zeilen as $zeile) {
            fputcsv($griff, array_map(fn (mixed $w): string => $this->text($w), $zeile), ';', '"', '');
        }
        fclose($griff);
    }

    /**
     * @param  list<string>  $kopf
     * @return resource
     */
    private function oeffnen(string $datei, array $kopf)
    {
        $griff = fopen($datei, 'wb');
        if ($griff === false) {
            throw new \RuntimeException('Die Exportdatei lässt sich nicht schreiben.');
        }
        fwrite($griff, "\u{FEFF}");
        fputcsv($griff, $kopf, ';', '"', '');

        return $griff;
    }

    private function text(mixed $wert): string
    {
        return match (true) {
            $wert === null => '',
            $wert === true => 'ja',
            $wert === false => 'nein',
            is_string($wert) => Csv::feld($wert),
            is_scalar($wert) => (string) $wert,
            default => (string) json_encode($wert, JSON_UNESCAPED_UNICODE),
        };
    }

    private function entschluesseln(string $chiffre): string
    {
        try {
            return Crypt::decryptString($chiffre);
        } catch (\Throwable) {
            return '(nicht lesbar: anderer Schlüssel)';
        }
    }

    private function angabenKlar(string $json): string
    {
        try {
            /** @var array<string, mixed> $angaben */
            $angaben = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

            return (string) json_encode(Iban::inAngabenEntschluesseln($angaben), JSON_UNESCAPED_UNICODE);
        } catch (\Throwable) {
            return $json;
        }
    }
}
