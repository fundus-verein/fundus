<?php

declare(strict_types=1);

namespace App\Adressen;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Pdo\Pgsql;
use RuntimeException;
use Throwable;

/**
 * Lädt das Adressverzeichnis aus dem OpenStreetMap-Auszug von Photon (Fachkonzept 18.7, E-55).
 *
 * Ablauf ohne Unterbrechung für die Anwendung:
 *   1. Den Bestand leeren, der gerade nicht gilt (A oder B), und die Zwischentabelle.
 *   2. Den Auszug Zeile für Zeile lesen und Häuser und Straßen per COPY in die Zwischentabelle schreiben.
 *   3. Je Postleitzahl, Ort, Ortsteil und Straße eine Zeile mit allen Hausnummern in den freien Bestand schreiben.
 *   4. Statistik erneuern und in einer Zeile umschalten. Danach den alten Bestand leeren, damit das Verzeichnis nur
 *      einmal Platz braucht (gut 300 MB); während des Ladens kurz rund 1,5 GB (30.11.2026).
 *
 * Scheitert ein Schritt, bleibt der geltende Bestand, wie er war, und der Fehler steht für die Verwaltung in
 * adressverzeichnis.lauf_fehler.
 *
 * Der Auszug ist eine JSON-Zeilen-Datei (eine Zeile je Dokument). Fundus braucht davon nur Straßen (address_type
 * „street“) und Häuser (mit „housenumber“); alle anderen Zeilen überspringt es, ohne sie zu entschlüsseln, denn die
 * Datei ist entpackt über 15 GB groß.
 */
final class Adressverzeichnisladung
{
    /** Zeilen je COPY in die Zwischentabelle */
    private const STAPEL = 5000;

    /** Nach so vielen gelesenen Zeilen schreibt der Lauf seinen Fortschritt für die Anzeige */
    private const FORTSCHRITT_ALLE = 500_000;

    /** Die konfigurierte Quelle (ADRESSVERZEICHNIS_QUELLE); leer heißt: Fundus lädt kein Verzeichnis. */
    public static function quelle(): ?string
    {
        $quelle = trim((string) config('services.adressverzeichnis.quelle'));

        return $quelle === '' ? null : $quelle;
    }

    /**
     * Lädt den Auszug aus $quelle (https-Adresse oder Datei, .jsonl oder .jsonl.zst) in den freien Bestand und schaltet um.
     *
     * @param  (callable(int): void)|null  $fortschritt  bekommt die Zahl der gelesenen Zeilen
     * @return array{bestand: string, strassen: int, hausnummern: int, stand: ?string, zeilen: int}
     */
    public function laden(string $quelle, ?callable $fortschritt = null): array
    {
        $alt = DB::scalar('SELECT aktiv FROM adressverzeichnis WHERE id = 1');
        $neu = $alt === 'a' ? 'b' : 'a';

        DB::update('UPDATE adressverzeichnis SET lauf_seit = now(), lauf_zeilen = 0 WHERE id = 1');

        try {
            DB::select('SELECT adressverzeichnis_leeren(?)', [$neu]);
            [$zeilen, $stand] = $this->einlesen($quelle, $fortschritt);
            $umfang = $this->zusammenfassen($neu);

            if ($umfang['strassen'] === 0) {
                throw new RuntimeException('Der Auszug enthält keine Straße mit Postleitzahl. Der geltende Bestand bleibt.');
            }

            DB::select('SELECT adressverzeichnis_auswerten()');
            DB::update(
                'UPDATE adressverzeichnis SET aktiv = ?, quelle = ?, stand = ?, geladen_am = now(), strassen = ?, hausnummern = ?,
                        lauf_seit = NULL, lauf_zeilen = ?, lauf_fehler = NULL, lauf_fehler_am = NULL
                  WHERE id = 1',
                [$neu, self::ohneZugangsdaten($quelle), $stand, $umfang['strassen'], $umfang['hausnummern'], $zeilen],
            );
            // Alten Bestand und Zwischentabelle leeren: Ab jetzt liest jede Anfrage den neuen
            DB::select('SELECT adressverzeichnis_leeren(?)', [$alt]);
        } catch (Throwable $fehler) {
            DB::update(
                'UPDATE adressverzeichnis SET lauf_seit = NULL, lauf_fehler = ?, lauf_fehler_am = now() WHERE id = 1',
                [mb_substr($fehler->getMessage(), 0, 1000)],
            );
            // Den halb geladenen freien Bestand nicht stehen lassen: er braucht sonst bis zum nächsten Lauf Platz
            rescue(fn () => DB::select('SELECT adressverzeichnis_leeren(?)', [$neu]), report: false);

            throw $fehler;
        }

        return ['bestand' => $neu, 'stand' => $stand, 'zeilen' => $zeilen] + $umfang;
    }

    /**
     * Liest den Auszug in die Zwischentabelle.
     *
     * @return array{0: int, 1: ?string} gelesene Zeilen und Stand der Kartendaten (Y-m-d) laut Kopfzeile
     */
    private function einlesen(string $quelle, ?callable $fortschritt): array
    {
        [$eingabe, $prozess, $fehlerausgabe] = $this->oeffnen($quelle);
        $stapel = [];
        $zeilen = 0;
        $stand = null;

        try {
            while (($zeile = fgets($eingabe)) !== false) {
                $zeilen++;
                if ($zeilen % self::FORTSCHRITT_ALLE === 0) {
                    DB::update('UPDATE adressverzeichnis SET lauf_zeilen = ? WHERE id = 1', [$zeilen]);
                    if ($fortschritt !== null) {
                        $fortschritt($zeilen);
                    }
                }

                // Kopfzeile: {"type":"NominatimDumpFile","content":{…,"data_timestamp":"2026-11-29T00:03:24…"}}
                if ($zeilen <= 3 && str_contains($zeile, '"NominatimDumpFile"')) {
                    $stand = self::standAusKopf($zeile);

                    continue;
                }
                // Schneller Vorfilter: Die meisten Zeilen sind Orte, Läden oder Flächen ohne Hausnummer
                if (! str_contains($zeile, '"housenumber"') && ! str_contains($zeile, '"address_type":"street"')) {
                    continue;
                }
                foreach (self::eintraege($zeile) as $eintrag) {
                    $stapel[] = $eintrag;
                }
                if (count($stapel) >= self::STAPEL) {
                    $this->schreiben($stapel);
                    $stapel = [];
                }
            }
            $this->schreiben($stapel);
        } finally {
            fclose($eingabe);
            $meldung = '';
            if ($fehlerausgabe !== null) {
                stream_set_blocking($fehlerausgabe, true);
                $meldung = trim((string) stream_get_contents($fehlerausgabe, 2000));
                fclose($fehlerausgabe);
            }
            $status = $prozess !== null ? proc_close($prozess) : 0;
        }

        if ($status !== 0) {
            throw new RuntimeException(trim("Herunterladen oder Entpacken von {$this->anzeige($quelle)} ist gescheitert (Status {$status}). {$meldung}"));
        }

        return [$zeilen, $stand];
    }

    /**
     * Ein Dokument des Auszugs als Zeilen für die Zwischentabelle: „PLZ\tOrt\tOrtsteil\tStraße\tHausnummer“.
     * Eine Straße ohne Hausnummer bekommt \N, damit es sie auch ohne bekanntes Haus gibt.
     *
     * @return list<string>
     */
    public static function eintraege(string $zeile): array
    {
        $dokument = json_decode($zeile, true);
        if (! is_array($dokument) || ($dokument['type'] ?? null) !== 'Place' || ! is_array($dokument['content'] ?? null)) {
            return [];
        }

        $eintraege = [];
        foreach ($dokument['content'] as $ort) {
            if (! is_array($ort) || ($ort['country_code'] ?? null) !== 'de') {
                continue;
            }
            $anschrift = is_array($ort['address'] ?? null) ? $ort['address'] : [];
            $plz = trim((string) ($ort['postcode'] ?? ''));
            $stadt = self::text($anschrift['city'] ?? $anschrift['town'] ?? $anschrift['village'] ?? $anschrift['locality'] ?? null);
            if (preg_match('/^[0-9]{5}$/', $plz) !== 1 || $stadt === null) {
                continue;
            }
            $teil = self::text($anschrift['suburb'] ?? $anschrift['district'] ?? $anschrift['city_district'] ?? null);

            $nummer = self::text($ort['housenumber'] ?? null);
            $strasse = $nummer !== null
                ? self::text($anschrift['street'] ?? null)
                : (($ort['address_type'] ?? null) === 'street' ? self::text($ort['name']['name'] ?? null) : null);
            if ($strasse === null) {
                continue;
            }

            // „1;3“ und „1,3“ sind zwei Häuser; gespeichert wird klein und ohne Leerzeichen („5 A“ → „5a“)
            $nummern = $nummer === null ? [null] : array_filter(
                array_map(fn (string $teil): string => preg_replace('/\s+/u', '', mb_strtolower($teil)) ?? '', preg_split('/[,;]/', $nummer) ?: []),
                fn (string $teil): bool => $teil !== '',
            );
            foreach ($nummern as $n) {
                $eintraege[] = implode("\t", [$plz, $stadt, $teil ?? '\N', $strasse, $n ?? '\N']);
            }
        }

        return $eintraege;
    }

    /**
     * Fasst die Zwischentabelle im freien Bestand zusammen: je Postleitzahl, Ort, Ortsteil und Straße eine Zeile.
     *
     * @return array{strassen: int, hausnummern: int}
     */
    private function zusammenfassen(string $bestand): array
    {
        DB::insert(
            "INSERT INTO adressverzeichnis_strasse (bestand, plz, ort, ortsteil, name, hausnummern)
             SELECT ?, plz, ort, ortsteil, strasse,
                    coalesce(string_agg(DISTINCT hausnummer, ',' ORDER BY hausnummer) FILTER (WHERE hausnummer IS NOT NULL), '')
               FROM adressverzeichnis_ladung
              GROUP BY plz, ort, ortsteil, strasse",
            [$bestand],
        );
        $umfang = DB::selectOne(
            "SELECT count(*) AS strassen,
                    coalesce(sum(CASE WHEN hausnummern = '' THEN 0 ELSE array_length(string_to_array(hausnummern, ','), 1) END), 0) AS hausnummern
               FROM adressverzeichnis_strasse WHERE bestand = ?",
            [$bestand],
        );

        return ['strassen' => (int) $umfang->strassen, 'hausnummern' => (int) $umfang->hausnummern];
    }

    /** @param  list<string>  $zeilen */
    private function schreiben(array $zeilen): void
    {
        if ($zeilen === []) {
            return;
        }
        $pdo = DB::connection()->getPdo();
        $spalten = 'plz, ort, ortsteil, strasse, hausnummer';
        // PDO setzt die Null-Markierung in E'…' ein; doppelter Gegenschrägstrich ergibt dort das \N von COPY
        $null = '\\\\N';
        $ok = $pdo instanceof Pgsql
            ? $pdo->copyFromArray('adressverzeichnis_ladung', $zeilen, "\t", $null, $spalten)
            : $pdo->pgsqlCopyFromArray('adressverzeichnis_ladung', $zeilen, "\t", $null, $spalten);
        if (! $ok) {
            throw new RuntimeException('Schreiben in die Zwischentabelle ist gescheitert.');
        }
    }

    /**
     * Öffnet den Auszug als Datenstrom. Adressen (https://, auch file://) lädt curl, .zst entpackt zstd; beides läuft als eigener Prozess,
     * damit PHP nie die ganze Datei im Speicher oder auf der Platte braucht.
     *
     * @return array{0: resource, 1: resource|null, 2: resource|null} Datenstrom, Prozess und dessen Fehlerausgabe
     *                                                                (null bei einer entpackten Datei)
     */
    private function oeffnen(string $quelle): array
    {
        $istAdresse = preg_match('#^(https?|file)://#i', $quelle) === 1;
        $gepackt = str_ends_with(strtolower(parse_url($quelle, PHP_URL_PATH) ?: $quelle), '.zst');

        if (! $istAdresse && ! $gepackt) {
            $datei = is_readable($quelle) ? fopen($quelle, 'rb') : false;
            if ($datei === false) {
                throw new RuntimeException("Datei {$quelle} ist nicht lesbar.");
            }

            return [$datei, null, null];
        }
        if (! $istAdresse && ! is_readable($quelle)) {
            throw new RuntimeException("Datei {$quelle} ist nicht lesbar.");
        }

        // pipefail: bricht der Download ab, gilt der ganze Lauf als gescheitert, nicht als kleiner Bestand
        $befehl = match (true) {
            $istAdresse && $gepackt => 'curl -fsSL --retry 3 "$1" | zstd -dc',
            $istAdresse => 'curl -fsSL --retry 3 "$1"',
            default => 'zstd -dc "$1"',
        };
        // Aus Sicht des Prozesses: Er schreibt (w) in beide Röhren, Fundus liest. Mit „r“ bekäme PHP das Schreib-Ende
        // und fgets() scheiterte mit „Bad file descriptor“ (Hauptinstallation 30.11.2026).
        $prozess = proc_open(['bash', '-o', 'pipefail', '-c', $befehl, 'laden', $quelle], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $roehren);
        if (! is_resource($prozess)) {
            throw new RuntimeException('curl oder zstd lässt sich nicht starten.');
        }

        // curl -s und zstd schreiben nur im Fehlerfall wenige Zeilen; gelesen wird sie nach dem Ende für die Meldung
        return [$roehren[1], $prozess, $roehren[2]];
    }

    /** „2026-11-29T00:03:24.000+00:00“ aus der Kopfzeile als Datum */
    private static function standAusKopf(string $zeile): ?string
    {
        $kopf = json_decode($zeile, true);
        $zeit = is_array($kopf) ? ($kopf['content']['data_timestamp'] ?? null) : null;

        return is_string($zeit) ? rescue(fn () => Carbon::parse($zeit)->toDateString(), report: false) : null;
    }

    /** Text für COPY: ohne Tabulator, Zeilenumbruch und Gegenschrägstrich, leer wird null */
    private static function text(mixed $wert): ?string
    {
        if (! is_string($wert)) {
            return null;
        }
        $wert = trim(str_replace(["\t", "\r", "\n", '\\'], [' ', ' ', ' ', '/'], $wert));

        return $wert === '' ? null : $wert;
    }

    /** Für Anzeige und Speicherung: eine Adresse ohne Benutzer und Kennwort */
    public static function ohneZugangsdaten(string $quelle): string
    {
        return preg_replace('#^(https?://)[^/@]*@#i', '$1', $quelle) ?? $quelle;
    }

    private function anzeige(string $quelle): string
    {
        return self::ohneZugangsdaten($quelle);
    }
}
