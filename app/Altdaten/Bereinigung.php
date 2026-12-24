<?php

declare(strict_types=1);

namespace App\Altdaten;

use App\Kassenbuch\Betrag;
use Carbon\CarbonImmutable;

/**
 * Bereinigt einzelne Werte aus dem Export von FIRMA&VEREIN (Fachkonzept 6.5).
 *
 * Alles hier ist reine Textarbeit ohne Datenbank, damit sich jede Regel mit wenigen Beispielen
 * prüfen lässt. Es wird nie geraten: Wo ein Wert mehrdeutig ist, liefert die Methode das Beste, was
 * sich begründen lässt, und eine Meldung für den Prüfbericht dazu.
 *
 * Warum so vorsichtig? Es gibt nur einen Musterexport mit einer Zeile. Echte Daten haben Eigenheiten,
 * die wir nicht kennen: Excel macht aus PLZ und Hausnummern Zahlen, aus Beträgen Text, und von Hand
 * gepflegte Felder enthalten alles Mögliche. Lieber eine Meldung zu viel als ein stilles Raten.
 */
final class Bereinigung
{
    /** Wörter, an denen eine Organisation zu erkennen ist (Fachkonzept 6.5: Rechtsformen). */
    private const string ORGANISATION = '/(?<![\p{L}])(gmbh|ggmbh|mbh|ag|kg|ohg|gbr|ug|se|e\.?\s?v\.?|e\.?\s?k\.?|eg|stiftung|verein|förderverein|foerderverein|schule|kindergarten|kita|gemeinde|stadt|bank|sparkasse|apotheke|praxis|handels|kanzlei|büro|bäckerei|metzgerei|club|gesellschaft|institut|schulen|stadtwerke|firma)(?![\p{L}])/iu';

    /**
     * Zahl oder Text aus einer Zelle als Text: ganze Zahlen ohne „.0“, ohne Randleerzeichen und
     * ohne doppelte Leerzeichen. Leer wird null.
     */
    public static function text(mixed $roh): ?string
    {
        if ($roh === null) {
            return null;
        }
        if (is_float($roh) && floor($roh) === $roh && abs($roh) < 1e15) {
            $roh = (int) $roh;
        }
        if ($roh instanceof \DateTimeInterface) {
            return $roh->format('Y-m-d');
        }
        $text = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', (string) $roh));

        return $text === '' ? null : $text;
    }

    /**
     * Freitext (z. B. „Hinweis“) als Text für eine Notiz: anders als text() bleiben Zeilenumbrüche erhalten,
     * innerhalb der Zeilen werden Leerzeichen zusammengefasst, leere Zeilen am Rand fallen weg. Leer wird null.
     */
    public static function freitext(mixed $roh): ?string
    {
        if ($roh === null || $roh instanceof \DateTimeInterface || is_int($roh) || is_float($roh)) {
            return self::text($roh);
        }
        $zeilen = array_map(
            fn (string $zeile): string => trim((string) preg_replace('/[^\S\n]+|\x{00A0}/u', ' ', $zeile)),
            preg_split('/\r\n|\r|\n/', (string) $roh) ?: [],
        );
        $text = trim(implode("\n", $zeilen));

        return $text === '' ? null : $text;
    }

    /**
     * Land auf den Zwei-Buchstaben-Code bringen; leer heißt Deutschland [A].
     *
     * Die Schreibweisen („D“, „Deutschland“, „Grossbritanien“ …) sind kein Code, sondern eine einstellbare Liste
     * (Vereinsparameter „altdaten.laender“, Leitlinie „konfigurierbar“). Hier kommt sie schon als Zuordnung an,
     * siehe schreibweisen(). Ein zweibuchstabiger Code geht auch ohne Eintrag durch.
     *
     * @param  array<string, string>  $schreibweisen  Vergleichsform der Schreibweise → Ländercode
     * @return array{wert: ?string, meldung: ?string}
     */
    public static function land(?string $roh, array $schreibweisen = []): array
    {
        if ($roh === null) {
            return ['wert' => 'DE', 'meldung' => null];
        }
        $schluessel = self::landschluessel($roh);
        if (isset($schreibweisen[$schluessel])) {
            return ['wert' => $schreibweisen[$schluessel], 'meldung' => null];
        }
        $code = mb_strtoupper(trim($roh, " .\t"));
        if (preg_match('/^[A-Z]{2}$/', $code) === 1) {
            return ['wert' => $code, 'meldung' => "Land „{$roh}“ als Ländercode übernommen"];
        }

        return ['wert' => null, 'meldung' => "Land „{$roh}“ ist unbekannt (Schreibweise im Vereinsparameter „Länder-Schreibweisen im Altdatenimport“ ergänzen)"];
    }

    /**
     * Die Liste aus dem Vereinsparameter („Grossbritanien=GB; UK=GB; D=DE“) als Zuordnung Vergleichsform → Code.
     * Einträge ohne „=“ oder ohne zweibuchstabigen Code werden übergangen (die Leitplanke des Parameters lässt sie nicht zu).
     *
     * @return array<string, string>
     */
    public static function schreibweisen(?string $liste): array
    {
        $zuordnung = [];
        foreach (preg_split('/[;\n]+/u', (string) $liste) ?: [] as $eintrag) {
            if (preg_match('/^\s*(.+?)\s*=\s*([A-Za-z]{2})\s*$/u', $eintrag, $t) === 1) {
                $zuordnung[self::landschluessel($t[1])] = strtoupper($t[2]);
            }
        }

        return $zuordnung;
    }

    /** Schreibweise eines Landes zum Vergleichen: groß, ohne Punkte und Leerzeichen am Rand, ß wie ss. */
    private static function landschluessel(string $text): string
    {
        return str_replace('ß', 'SS', mb_strtoupper(trim($text, " .\t")));
    }

    /**
     * Postleitzahl: Excel macht aus „01067“ die Zahl 1067. Bei deutschen Anschriften wird auf fünf
     * Stellen aufgefüllt (und gemeldet, weil auch ein Zahlendreher dahinterstecken kann).
     *
     * @return array{wert: ?string, meldung: ?string}
     */
    public static function plz(?string $roh, string $land): array
    {
        if ($roh === null) {
            return ['wert' => null, 'meldung' => 'Postleitzahl fehlt'];
        }
        $plz = preg_replace('/\.0+$/', '', $roh) ?? $roh;
        if ($land !== 'DE') {
            return ['wert' => $plz, 'meldung' => null];
        }
        $plz = preg_replace('/^D[-\s]*/i', '', $plz) ?? $plz;
        if (preg_match('/^\d{5}$/', $plz) === 1) {
            return ['wert' => $plz, 'meldung' => null];
        }
        if (preg_match('/^\d{3,4}$/', $plz) === 1) {
            $voll = str_pad($plz, 5, '0', STR_PAD_LEFT);

            return ['wert' => $voll, 'meldung' => "Postleitzahl „{$roh}“ auf 5 Stellen aufgefüllt ({$voll})"];
        }

        return ['wert' => null, 'meldung' => "Postleitzahl „{$roh}“ ist keine deutsche Postleitzahl"];
    }

    /**
     * Straße und Hausnummer (Fachkonzept 6.5): Sind Strasse und HausNr gefüllt, gelten sie. Sonst wird
     * StrasseHausNr getrennt, auch bei Mannheimer Quadraten („Q 7, 24“ → „Q 7“ / „24“).
     *
     * @return array{strasse: ?string, hausnummer: ?string, meldungen: list<string>}
     */
    public static function strasse(?string $strasse, ?string $hausnummer, ?string $kombi): array
    {
        $meldungen = [];
        // Steht die Hausnummer schon im Feld „Strasse“ („Hauptstr. 12“), wird sie dort abgetrennt, statt einen
        // Widerspruch zu melden (echter Probelauf 19.11.2026, Fachkonzept 6.5). Ein Widerspruch bleibt es nur,
        // wenn im Feld „HausNr“ eine andere Nummer steht.
        if ($strasse !== null) {
            $geteilt = self::trennen($strasse);
            if ($geteilt['hausnummer'] !== null && self::quadrat($strasse) === null) {
                if ($hausnummer === null || self::hausnummer($hausnummer) === $geteilt['hausnummer']) {
                    $strasse = $geteilt['strasse'];
                    $hausnummer = $geteilt['hausnummer'];
                }
            }
        }
        if ($strasse !== null && $hausnummer !== null) {
            [$s, $h] = [self::quadrat($strasse) ?? $strasse, self::hausnummer($hausnummer)];
            // Die Quadrat-Schreibweise („Q7“ → „Q 7“) ändert nur die Optik, kein Widerspruch
            if ($kombi !== null && self::vergleichsform($strasse.$hausnummer) !== self::vergleichsform($kombi)
                && self::vergleichsform($s.$h) !== self::vergleichsform($kombi)) {
                $meldungen[] = "Strasse/HausNr („{$strasse} {$hausnummer}“) und StrasseHausNr („{$kombi}“) widersprechen sich; Strasse/HausNr gelten";
            }

            return ['strasse' => $s, 'hausnummer' => $h, 'meldungen' => $meldungen];
        }

        // Nur eines der beiden Felder gefüllt: zusammen mit dem kombinierten Feld auswerten
        // (sind beide gefüllt, ist die Methode oben schon zurückgekehrt: höchstens eines ist hier gesetzt)
        $quelle = $kombi ?? $strasse ?? $hausnummer;
        if ($quelle === null) {
            return ['strasse' => null, 'hausnummer' => null, 'meldungen' => ['Straße fehlt']];
        }

        // Fehlt die Hausnummer, meldet das die Zeilenprüfung als eigenen Grund (hausnummer_fehlt)
        $trennung = self::trennen($quelle);
        if ($strasse !== null && $kombi !== null && self::vergleichsform($strasse) !== self::vergleichsform($trennung['strasse'])) {
            $meldungen[] = "Strasse („{$strasse}“) und StrasseHausNr („{$kombi}“) widersprechen sich; StrasseHausNr gilt";
        }

        return ['strasse' => $trennung['strasse'], 'hausnummer' => $trennung['hausnummer'], 'meldungen' => $meldungen];
    }

    /**
     * Einen zusammengesetzten Text am letzten Teil trennen, der mit einer Ziffer beginnt.
     *
     * @return array{strasse: string, hausnummer: ?string}
     */
    public static function trennen(string $text): array
    {
        $text = trim($text);
        // Ein Postfach hat keine Hausnummer; die Nummer gehört zum Postfach
        if (preg_match('/^postfach\b/iu', $text) === 1) {
            return ['strasse' => $text, 'hausnummer' => null];
        }
        // Mannheimer Quadrate: Buchstabe, Zahl, dann die Hausnummer („Q 7, 24“, „N3 15“, „C 1,5“)
        if (preg_match('/^([A-Za-z])\s*(\d{1,2})\s*[,.]?\s*(\d.*)$/u', $text, $t) === 1 && self::istQuadrat($t[1], $t[2])) {
            return ['strasse' => mb_strtoupper($t[1]).' '.$t[2], 'hausnummer' => self::hausnummer($t[3])];
        }
        // Quadrat ohne Hausnummer („Q 7“): nicht in eine „Straße Q“ und Hausnummer „7“ zerlegen
        if (preg_match('/^([A-Za-z])\s*(\d{1,2})$/u', $text, $t) === 1 && self::istQuadrat($t[1], $t[2])) {
            return ['strasse' => mb_strtoupper($t[1]).' '.$t[2], 'hausnummer' => null];
        }
        // Letzter Teil, der mit einer Ziffer beginnt („Hauptstr. 12a“, „Am Berg 3 - 5“, „Weg 12 1/2“)
        if (preg_match('/^(.*?\p{L}\.?)[\s,]+(\d+\s*[a-zA-Z]?(?:\s*[-\/–]\s*\d+\s*[a-zA-Z]?)?(?:\s+\d\/\d)?)$/u', $text, $t) === 1) {
            return ['strasse' => trim($t[1], ' ,'), 'hausnummer' => self::hausnummer($t[2])];
        }

        // „3. Gartenstraße“ o. Ä. und Namen ohne Nummer bleiben ganz Straße
        return ['strasse' => $text, 'hausnummer' => null];
    }

    /** „12 a“ → „12a“, „12 - 14“ → „12-14“; ganze Zahlen aus Excel ohne „.0“. */
    public static function hausnummer(string $roh): string
    {
        $h = preg_replace('/\.0+$/', '', trim($roh)) ?? $roh;
        $h = preg_replace('/(\d)\s+([a-zA-Z])$/', '$1$2', $h) ?? $h;
        $h = preg_replace('/\s*([-–\/])\s*/u', '$1', $h) ?? $h;

        return str_replace('–', '-', $h);
    }

    /** Schreibweise „Q7“ → „Q 7“; null, wenn der Text kein Quadrat ist. */
    private static function quadrat(string $text): ?string
    {
        if (preg_match('/^([A-Za-z])\s*(\d{1,2})$/u', trim($text), $t) === 1 && self::istQuadrat($t[1], $t[2])) {
            return mb_strtoupper($t[1]).' '.$t[2];
        }

        return null;
    }

    /**
     * Die Mannheimer Innenstadt hat die Quadrate A bis U (ohne I, J, V bis Z) mit den Zahlen 1 bis 7
     * (ab dem Ring 1 bis 8; bei den Buchstaben A bis G sind es 1 bis 6, daher großzügig bis 8).
     */
    private static function istQuadrat(string $buchstabe, string $zahl): bool
    {
        $b = mb_strtoupper($buchstabe);

        return preg_match('/^[A-HK-U]$/', $b) === 1 && (int) $zahl >= 1 && (int) $zahl <= 8;
    }

    /** Zum Vergleichen zweier Schreibweisen: klein, ohne Leerzeichen und Satzzeichen, „str.“ = „straße“. */
    public static function vergleichsform(string $text): string
    {
        $t = mb_strtolower($text);
        $t = str_replace(['ß', 'ä', 'ö', 'ü'], ['ss', 'ae', 'oe', 'ue'], $t);
        // „Hauptstraße“ und „Hauptstr.“ sind dasselbe (gilt für beide Seiten des Vergleichs gleich)
        $t = str_replace(['strasse', 'str.'], 'str', $t);

        return (string) preg_replace('/[^a-z0-9]/', '', $t);
    }

    /**
     * Mehrere Werte in einer Zelle trennen (Semikolon, Komma, Schrägstrich, Zeilenumbruch, „und“).
     *
     * @return list<string>
     */
    public static function mehrere(?string $roh, string $trenner = '/[;,\n\r|]+|\s+und\s+/u'): array
    {
        if ($roh === null) {
            return [];
        }
        $teile = array_map(fn (string $t): string => trim($t), preg_split($trenner, $roh) ?: []);

        return array_values(array_filter($teile, fn (string $t): bool => $t !== ''));
    }

    /**
     * E-Mail-Adressen aus einer Zelle: gültige (ohne Dubletten) und ungültige getrennt.
     *
     * @return array{gueltig: list<string>, ungueltig: list<string>}
     */
    public static function emails(?string $roh): array
    {
        $gueltig = [];
        $ungueltig = [];
        foreach (self::mehrere($roh, '/[;,\s|]+/u') as $teil) {
            $teil = trim($teil, " <>\t\"'");
            $teil = (string) preg_replace('/^mailto:/i', '', $teil);
            if (preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $teil) === 1) {
                $gueltig[mb_strtolower($teil)] ??= $teil;
            } elseif ($teil !== '') {
                $ungueltig[] = $teil;
            }
        }

        return ['gueltig' => array_values($gueltig), 'ungueltig' => $ungueltig];
    }

    /**
     * Beträge aus Text wie „60,00“, „1.234,56 €“, „60“ oder „60,00; 30,00“. Mehrere Werte werden
     * einzeln geliefert; was keine Zahl ist, kommt als Rest zurück.
     *
     * @return array{betraege: list<string>, rest: list<string>}
     */
    public static function betraege(mixed $roh): array
    {
        // Über Text statt float und mit derselben Grenze wie die Datenbank (zwölf Stellen vor dem Komma, Betrag::pruefen):
        // Vorher wurde „99999999999999999999“ still gerundet und 1e308 aus einer Excel-Zelle zu einer 300-stelligen Zahl,
        // die erst die Datenbank ablehnte (Fuzzing 30.11.2026, F11)
        if (is_int($roh) || is_float($roh)) {
            $text = is_float($roh) && is_finite($roh) && abs($roh) < 1e12 ? sprintf('%.2f', round($roh, 2)) : (string) $roh;

            $betrag = self::alsBetrag($text);

            return $betrag === null ? ['betraege' => [], 'rest' => [$text]] : ['betraege' => [$betrag], 'rest' => []];
        }
        $text = self::text($roh);
        $betraege = [];
        $rest = [];
        foreach (self::mehrere($text, '/[;\n\r|\/]+|\s{2,}/u') as $teil) {
            $zahl = trim(str_ireplace(['€', 'eur', 'euro'], '', $teil));
            $betrag = match (true) {
                preg_match('/^-?\d{1,3}(\.\d{3})*,\d{1,2}$|^-?\d+,\d{1,2}$|^-?\d+$/', $zahl) === 1 => self::alsBetrag(str_replace(',', '.', str_replace('.', '', $zahl))),
                // englische Schreibweise aus einer CSV-Datei
                preg_match('/^-?\d+\.\d{1,2}$/', $zahl) === 1 => self::alsBetrag($zahl),
                default => null,
            };
            if ($betrag === null) {
                $rest[] = $teil;
            } else {
                $betraege[] = $betrag;
            }
        }

        return ['betraege' => $betraege, 'rest' => $rest];
    }

    /** Dezimaltext mit Punkt als Betrag mit zwei Nachkommastellen, oder null, wenn er zu groß oder keiner ist. */
    private static function alsBetrag(string $zahl): ?string
    {
        // führende Nullen zählen nicht als Stellen („0060,00“)
        $zahl = (string) preg_replace('/^(-?)0+(?=\d)/', '$1', $zahl);
        try {
            return Betrag::pruefen($zahl);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Datum aus einer Excel-Zahl, einem Datumswert oder Text („09.11.2024“, „9.11.24“, „2024-11-09“).
     * Zweistellige Jahre bis 49 gelten als 20xx.
     *
     * @return array{wert: ?string, meldung: ?string} Wert als JJJJ-MM-TT
     */
    public static function datum(mixed $roh): array
    {
        if ($roh === null || (is_string($roh) && trim($roh) === '')) {
            return ['wert' => null, 'meldung' => null];
        }
        if ($roh instanceof \DateTimeInterface) {
            return ['wert' => $roh->format('Y-m-d'), 'meldung' => null];
        }
        // Excel-Seriennummer (1900-System): 45605 = 09.11.2024
        if (is_int($roh) || is_float($roh) || (is_string($roh) && preg_match('/^\d{4,6}(\.\d+)?$/', trim($roh)) === 1)) {
            $zahl = (float) $roh;
            if ($zahl > 1 && $zahl < 2958466) {
                $tag = CarbonImmutable::parse('1899-12-30')->addDays((int) floor($zahl))->toDateString();

                return ['wert' => $tag, 'meldung' => null];
            }

            return ['wert' => null, 'meldung' => "„{$roh}“ ist kein Datum"];
        }
        $text = trim((string) $roh);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $text, $t) === 1) {
            [$j, $m, $d] = [(int) $t[1], (int) $t[2], (int) $t[3]];
        } elseif (preg_match('/^(\d{1,2})[.\/](\d{1,2})[.\/](\d{2}|\d{4})$/', $text, $t) === 1) {
            [$d, $m, $j] = [(int) $t[1], (int) $t[2], (int) $t[3]];
            if ($j < 100) {
                $j += $j < 50 ? 2000 : 1900;
            }
        } else {
            return ['wert' => null, 'meldung' => "„{$text}“ ist kein Datum"];
        }
        if (! checkdate($m, $d, $j)) {
            return ['wert' => null, 'meldung' => "„{$text}“ ist kein gültiges Datum"];
        }

        return ['wert' => sprintf('%04d-%02d-%02d', $j, $m, $d), 'meldung' => null];
    }

    /** Anrede aus der Briefanrede: „Sehr geehrte Frau …“ → Frau, „Sehr geehrter Herr …“ → Herr. */
    public static function anrede(?string $briefanrede): ?string
    {
        if ($briefanrede === null) {
            return null;
        }
        $frau = preg_match('/\bfrau\b|\bliebe\b/iu', $briefanrede) === 1;
        $herr = preg_match('/\bherr(n)?\b|\blieber\b/iu', $briefanrede) === 1;
        if ($frau && ! $herr) {
            return 'Frau';
        }
        if ($herr && ! $frau) {
            return 'Herr';
        }

        return null;
    }

    /**
     * Ob die Briefanrede dem entspricht, was Fundus selbst bilden würde („Sehr geehrte Frau Dr. Weber“).
     * Dann bleibt das Feld leer (keine Doppelpflege, 6.5).
     */
    public static function briefanredeIstStandard(?string $briefanrede, ?string $anrede, ?string $titel, string $vorname, string $nachname): bool
    {
        if ($briefanrede === null || $anrede === null) {
            return $briefanrede === null;
        }
        $nach = trim(($titel !== null ? $titel.' ' : '').$nachname);
        $formen = match ($anrede) {
            'Frau' => ["Sehr geehrte Frau {$nach}", "Liebe {$vorname} {$nachname}"],
            'Herr' => ["Sehr geehrter Herr {$nach}", "Lieber {$vorname} {$nachname}"],
            // neutrale Anrede „Person“: so bildet Fundus die Briefanrede (Platzhalter::briefanrede)
            default => ["Guten Tag {$vorname} {$nachname}"],
        };

        return array_any($formen, fn (string $form): bool => self::vergleichsform($form) === self::vergleichsform($briefanrede));
    }

    /** Sieht der Name nach einer Organisation aus (Rechtsform oder typisches Wort)? */
    public static function istOrganisation(string $name): bool
    {
        return preg_match(self::ORGANISATION, $name) === 1;
    }

    /** Hinweis auf eine Gemeinschaft im Namen („Müller und Frau“, „Hans & Anna Meier“). */
    public static function nenntMehrerePersonen(string $name): bool
    {
        return preg_match('/\s(und|u\.|&|\+)\s|\bfamilie\b|\beheleute\b/iu', $name) === 1;
    }

    /**
     * Nachname eines Familien- oder Paareintrags: „Familie“, „Fam.“, „Eheleute“ vor dem Namen fallen weg
     * („Familie Muster“ → „Muster“), sonst bleibt der Name 1:1 (auch „Muster u. Beispiel“). Aufgeteilt wird nichts
     * (19.11.2026, Fachkonzept 21.1 Nr. 54).
     */
    public static function ohneFamilienwort(string $name): string
    {
        return trim((string) preg_replace('/^(?:familie|fam\.|eheleute)\s+/iu', '', trim($name)));
    }

    /** Briefanrede an eine Familie („Sehr geehrte Familie Muster“, „Liebe Familie …“). */
    public static function nenntFamilie(string $briefanrede): bool
    {
        return preg_match('/\bfamilie\b|\beheleute\b/iu', $briefanrede) === 1;
    }

    /**
     * Wörter eines Namens zum Vergleichen: klein, ohne Titel und Füllwörter.
     *
     * @return list<string>
     */
    public static function namensteile(string $name): array
    {
        $t = mb_strtolower($name);
        $t = str_replace(['ß', 'ä', 'ö', 'ü'], ['ss', 'ae', 'oe', 'ue'], $t);
        $teile = preg_split('/[^a-z0-9]+/', $t) ?: [];
        $weg = ['dr', 'prof', 'und', 'u', 'frau', 'herr', 'fam', 'familie', 'eheleute', 'med', 'dipl', 'ing', 'von', 'van', 'de'];

        return array_values(array_filter($teile, fn (string $w): bool => $w !== '' && ! in_array($w, $weg, true)));
    }

    /**
     * Gehört der Kontoinhaber zum Mitglied? Ja, wenn
     *   - alle Namensteile des Mitglieds im Kontoinhaber vorkommen („Müller, Hans“, „Hans und Anna Müller“), oder
     *   - der Kontoinhaber nur aus dem Namen des Mitglieds besteht und den ganzen Nachnamen enthält
     *     („Müller“, „Müller H“ bei Hans Müller).
     *
     * Warum der zweite Fall: Im echten Probelauf (19.11.2026) stand bei 234 Zeilen im Kontoinhaber oft nur der
     * Nachname. Das ist dieselbe Person, keine Abweichung (Fachkonzept 6.5, KontoInhaber). Ein anderer Vorname
     * („Anna Müller“ bei Hans Müller) bleibt eine Abweichung.
     */
    public static function kontoinhaberIstMitglied(string $inhaber, string $vorname, string $nachname): bool
    {
        $konto = self::namensteile($inhaber);
        $mitglied = self::namensteile($vorname.' '.$nachname);
        $nach = self::namensteile($nachname);
        if ($mitglied === []) {
            return false;
        }
        if (array_diff($mitglied, $konto) === []) {
            return true;
        }

        // Nur Teile des Mitgliedsnamens, darunter der ganze Nachname. Einzelne Buchstaben gelten als Initiale des Vornamens.
        $ohneInitialen = array_values(array_filter($konto, fn (string $w): bool => mb_strlen($w) > 1));
        $initialenPassen = array_filter(array_diff($konto, $ohneInitialen), fn (string $i): bool => ! array_filter($mitglied, fn (string $w): bool => str_starts_with($w, $i))) === [];

        return $nach !== [] && $ohneInitialen !== [] && $initialenPassen
            && array_diff($nach, $konto) === [] && array_diff($ohneInitialen, $mitglied) === [];
    }
}
