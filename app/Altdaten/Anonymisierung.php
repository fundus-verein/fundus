<?php

declare(strict_types=1);

namespace App\Altdaten;

use Carbon\CarbonImmutable;

/**
 * Formerhaltende Anonymisierung für die teilbare Fassung des Prüfprotokolls (Fachkonzept 6.5, Schritt 2).
 *
 * Ziel: Ein Formatproblem bleibt sichtbar, die Person nicht. Darum wird nicht gelöscht, sondern die
 * Form des Wertes erhalten:
 *   - Buchstaben werden zu „X“ bzw. „x“, Ziffern zu „9“, Satz- und Leerzeichen bleiben
 *     („Q 7, 24“ → „X 9, 99“, „max@example.org“ → „xxx@xxxxxxx.xxx“).
 *   - Mitgliedsnummern werden zu fortlaufenden Ersatznummern (E1, E2 …), dieselbe Nummer bleibt
 *     im ganzen Protokoll dieselbe Ersatznummer (so bleibt „PersNr doppelt“ nachvollziehbar).
 *   - Datumsangaben behalten Format und Reihenfolge, werden aber um einen zufälligen, im ganzen
 *     Protokoll gleichen Versatz verschoben. Der Versatz steht nirgends im Protokoll. Er beträgt ganze
 *     Jahre (4 bis 20, ein Vielfaches von 4): Tag und Monat bleiben, denn gerade sie sind die Formatfrage
 *     („Austritt 31.12. oder 01.01.?“) und stehen ohnehin als Zählung im Protokoll. Ein Versatz in Tagen
 *     ließe sich aus dieser Zählung zurückrechnen. Mit Vielfachen von 4 bleibt ein 29.02. gültig.
 *   - Werte ohne Personenbezug bleiben Klartext, weil gerade sie geklärt werden sollen:
 *     Zahlmerkmal, Beträge, Land (siehe KLARTEXT).
 *   - Der Hinweis (Freitext) erscheint nur als Länge.
 *
 * Eine Instanz gilt für genau ein Protokoll: Versatz und Ersatznummern sind darin fest.
 */
final class Anonymisierung
{
    /** Spalten ohne Personenbezug: bleiben im Klartext (Fachkonzept 6.5, Schritt 2). */
    public const array KLARTEXT = ['zahlmerkmal', 'betraege', 'land'];

    /** Spalten mit Datum: werden verschoben statt maskiert. */
    public const array DATUM = ['mandatsdat', 'eintritt', 'kuendigung', 'austritt'];

    /**
     * Wörter in Titel und Briefanrede, die nichts über die Person verraten, aber die Form der Anrede
     * zeigen (für die Klärung von „anrede_unklar“ und „familie“ wichtig).
     */
    private const array ANREDEWOERTER = [
        'sehr', 'geehrte', 'geehrter', 'geehrtes', 'liebe', 'lieber', 'liebes', 'hallo', 'guten', 'tag',
        'frau', 'herr', 'herrn', 'familie', 'firma', 'damen', 'und', 'herren', 'eheleute', 'dr', 'prof',
        'dipl', 'ing', 'med', 'rer', 'nat', 'phil', 'jur', 'h.c', 'mult', 'von', 'zu',
    ];

    /** Kurze Wörter, die in Namen vorkommen, in Meldungstexten aber nicht maskiert werden müssen. */
    private const array FUELLWOERTER = ['und', 'von', 'van', 'der', 'die', 'das', 'den', 'dem', 'des', 'zum', 'zur', 'vom', 'bei', 'mit', 'auf'];

    /** Versatz in Jahren */
    public readonly int $versatz;

    /** @var array<string, string> Mitgliedsnummer → Ersatznummer */
    private array $ersatz = [];

    /**
     * @param  int|null  $versatz  Jahre; ohne Angabe zufällig 4, 8, 12, 16 oder 20 Jahre vor oder zurück
     * @param  list<string>  $festeDaten  Daten (JJJJ-MM-TT), die nicht verschoben werden: die Einstellungen
     *                                    des Laufs (Stichtag, Beitragsstart, letzter Lauf), keine Personendaten
     */
    public function __construct(?int $versatz = null, private readonly array $festeDaten = [])
    {
        $this->versatz = $versatz ?? 4 * random_int(1, 5) * (random_int(0, 1) === 1 ? 1 : -1);
    }

    /** Form erhalten: Großbuchstaben → X, Kleinbuchstaben und andere Buchstaben → x, Ziffern → 9. */
    public static function maske(string $text): string
    {
        return (string) preg_replace_callback('/[\p{L}\p{Nd}]/u', fn (array $t): string => match (true) {
            preg_match('/\p{Lu}/u', $t[0]) === 1 => 'X',
            preg_match('/\p{L}/u', $t[0]) === 1 => 'x',
            default => '9',
        }, $text);
    }

    /** Ersatznummer für eine Mitgliedsnummer, im ganzen Protokoll gleich. */
    public function ersatznummer(int|string $nummer): string
    {
        $schluessel = (string) $nummer;

        return $this->ersatz[$schluessel] ??= 'E'.(count($this->ersatz) + 1);
    }

    /**
     * Ein Wert einer Exportspalte, so wie er in der Beispielzeile erscheint.
     *
     * Zahlen aus Excel bekommen den Zusatz „(Zahl)“: Ob eine Postleitzahl als Zahl oder als Text kam,
     * ist oft genau die Formatfrage.
     */
    public function spalte(string $spalte, mixed $roh): ?string
    {
        $zahl = is_int($roh) || is_float($roh);
        $text = Bereinigung::text($roh);
        if ($text === null) {
            return null;
        }

        if (in_array($spalte, self::KLARTEXT, true)) {
            return $text.($zahl ? ' (Zahl)' : '');
        }
        if ($spalte === 'hinweis') {
            return '(Text, '.mb_strlen((string) $text).' Zeichen)';
        }
        if (in_array($spalte, self::DATUM, true)) {
            return $this->datumswert($roh);
        }
        if ($spalte === 'persnr' && preg_match('/^\d{1,15}$/', (string) $text) === 1) {
            return $this->ersatznummer((int) $text).($zahl ? ' (Zahl)' : '');
        }
        if ($spalte === 'titel' || $spalte === 'briefanrede') {
            return $this->anrede((string) $text);
        }

        return self::maske((string) $text).($zahl ? ' (Zahl)' : '');
    }

    /**
     * Eine Meldung so umschreiben, dass sie keine Werte der Person mehr enthält.
     *
     * Die Meldungen zitieren Werte in „…“ und nennen Nummern und Daten im Fließtext. Darum:
     *   1. Zitierte Werte werden maskiert (Daten verschoben), außer sie stammen aus einer Klartext-Spalte.
     *   2. Daten im Fließtext werden verschoben, Mitgliedsnummern ersetzt.
     *   3. Jedes Wort, das in einer personenbezogenen Spalte der Zeile vorkommt, wird maskiert.
     *      Das fängt auch Fehlertexte der Datenbank ab, deren Aufbau wir nicht kennen.
     *
     * @param  array<string, mixed>  $werte  die Rohwerte der Zeile
     */
    public function meldung(string $text, array $werte): string
    {
        $klartext = [];
        foreach (self::KLARTEXT as $spalte) {
            $wert = Bereinigung::text($werte[$spalte] ?? null);
            if ($wert !== null) {
                $klartext[] = $wert;
            }
        }
        $woerter = $this->personenwoerter($werte);

        $muster = '/„([^“]*)“'                                  // zitierter Wert
            .'|\b(\d{1,2})\.(\d{1,2})\.(\d{4})\b'                // Datum TT.MM.JJJJ
            .'|\b(\d{4})-(\d{2})-(\d{2})\b'                      // Datum JJJJ-MM-TT
            .'|\b(PersNr|Mitgliedsnummer|Altmitglied)\s+(\d+)'   // Mitgliedsnummer
            .'|\b(?:Art\.|Artikel|§§?)\s*\d+[a-z]?\b'             // Gesetzesverweis im Erklärtext
            .'|[\p{L}\p{N}][\p{L}\p{N}@._+\-]*/u';               // sonstiges Wort

        return (string) preg_replace_callback($muster, function (array $t) use ($klartext, $woerter): string {
            if (str_starts_with($t[0], '„')) {
                return '„'.$this->zitat($t[1] ?? '', $klartext).'“';
            }
            if (($t[2] ?? '') !== '' || ($t[5] ?? '') !== '') {
                return $this->datumText($t[0]);
            }
            if (($t[8] ?? '') !== '') {
                return $t[8].' '.$this->ersatznummer($t[9]);
            }
            // Gesetzesverweise („Art. 14“, „§ 31a“) gehören zum festen Erklärtext, nicht zur Person: Sonst wird aus
            // „Art. 14“ ein „Art. 99“, wenn die Hausnummer der Zeile 14 ist (Probelauf 19.11.2026)
            if (preg_match('/^(?:Art\.|Artikel|§)/u', $t[0]) === 1) {
                return $t[0];
            }

            return $this->wort($t[0], $woerter);
        }, $text);
    }

    /** Allgemeine Hinweise des Laufs: Dateiname weglassen, Daten verschieben (außer den Einstellungen). */
    public function allgemein(string $text, string $dateiname): string
    {
        $text = str_replace($dateiname, '(Dateiname weggelassen)', $text);

        return (string) preg_replace_callback('/\b\d{1,2}\.\d{1,2}\.\d{4}\b/', fn (array $t): string => $this->datumText($t[0]), $text);
    }

    /** Feste Texte, die Meldungen in Anführungszeichen setzen, ohne dass sie von der Person stammen. */
    private const array FESTE_ZITATE = ['unbekannt (Übernahme)'];

    /**
     * Ein zitierter Wert: Klartext bleibt, ein Datum wird verschoben, alles andere maskiert.
     * Lieber zu viel maskiert als ein umgeformter Wert der Person im Klartext.
     *
     * @param  list<string>  $klartext
     */
    private function zitat(string $wert, array $klartext): string
    {
        if (in_array($wert, self::FESTE_ZITATE, true)) {
            return $wert;
        }
        foreach ($klartext as $k) {
            if ($wert !== '' && str_contains($k, $wert)) {
                return $wert;
            }
        }
        $datum = Bereinigung::datum($wert);
        if ($datum['wert'] !== null && ! preg_match('/^\d+$/', $wert)) {
            return $this->datumText($wert);
        }

        // Anredewörter („Frau“, „Familie“, „Sehr geehrte“) bleiben auch im Zitat: Sie zeigen die Form der Anrede,
        // nicht die Person (Probelauf 19.11.2026)
        return $this->anrede($wert);
    }

    /** @param  array<string, true>  $woerter */
    private function wort(string $wort, array $woerter): string
    {
        $kern = rtrim($wort, '.-');
        foreach ([$wort, $kern, mb_strtolower($kern), strtoupper($kern)] as $form) {
            if (isset($woerter[$form])) {
                return self::maske($wort);
            }
        }

        return $wort;
    }

    /**
     * Alle Wörter aus personenbezogenen Spalten der Zeile, in den Formen, in denen Meldungen sie zitieren
     * (IBAN ohne Leerzeichen und groß, E-Mail klein, Postleitzahl mit und ohne führende Null).
     *
     * @param  array<string, mixed>  $werte
     * @return array<string, true>
     */
    private function personenwoerter(array $werte): array
    {
        $woerter = [];
        foreach ($werte as $spalte => $roh) {
            if (in_array($spalte, self::KLARTEXT, true) || in_array($spalte, self::DATUM, true)) {
                continue;
            }
            $text = Bereinigung::text($roh);
            if ($text === null) {
                continue;
            }
            $teile = preg_split('/[\s,;:\/()„“"\']+/u', $text) ?: [];
            $teile[] = $text;
            $teile[] = (string) preg_replace('/\s+/u', '', $text);
            foreach ($teile as $teil) {
                $teil = rtrim($teil, '.-');
                // Füll- und Anredewörter verraten nichts über die Person. Würden sie maskiert, träfe das auch den
                // Meldungstext selbst („lässt sich Frau oder Herr nicht ableiten“ → „Xxxx oder Xxxx“)
                if (mb_strlen($teil) < 2 || in_array(mb_strtolower($teil), self::FUELLWOERTER, true) || in_array(mb_strtolower($teil), self::ANREDEWOERTER, true)) {
                    continue;
                }
                foreach ([$teil, mb_strtolower($teil), strtoupper($teil)] as $form) {
                    $woerter[$form] = true;
                }
                if (preg_match('/^\d+$/', $teil) === 1) {
                    $woerter[ltrim($teil, '0')] = true;
                    $woerter[str_pad($teil, 5, '0', STR_PAD_LEFT)] = true;
                }
            }
        }
        unset($woerter['']);

        return $woerter;
    }

    /** Titel und Briefanrede: Anredewörter bleiben, Namen werden maskiert. */
    private function anrede(string $text): string
    {
        return (string) preg_replace_callback('/[\p{L}\p{N}][\p{L}\p{N}.\-]*/u', function (array $t): string {
            return in_array(mb_strtolower(rtrim($t[0], '.')), self::ANREDEWOERTER, true) ? $t[0] : self::maske($t[0]);
        }, $text);
    }

    /**
     * Datumszelle: Text behält sein Format; eine Excel-Datumszahl oder ein Datumswert erscheint verschoben als
     * TT.MM.JJJJ (die Zahl selbst sagt beim Lesen nichts, Probelauf 19.11.2026). Wie die Zelle ankam, zeigt die
     * Zählung „Formen“ der teilbaren Fassung; in der Beispielzeile wäre der Zusatz nur irreführend. Unlesbares wird maskiert.
     */
    private function datumswert(mixed $roh): string
    {
        if ($roh instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($roh)->addYears($this->versatz)->format('d.m.Y');
        }
        if (is_int($roh) || is_float($roh)) {
            $datum = Bereinigung::datum($roh)['wert'];

            return $datum !== null ? $this->verschoben($datum)->format('d.m.Y') : self::maske((string) $roh).' (Zahl)';
        }

        return $this->datumText(trim((string) $roh));
    }

    /**
     * Ein Datum als Text verschieben und im selben Format zurückgeben („1.3.21“ bleibt ohne führende
     * Nullen und mit zweistelligem Jahr). Was kein Datum ist, wird maskiert.
     */
    private function datumText(string $text): string
    {
        $datum = Bereinigung::datum($text)['wert'];
        if ($datum === null) {
            return self::maske($text);
        }
        if (in_array($datum, $this->festeDaten, true)) {
            return $text;
        }
        $neu = CarbonImmutable::parse($datum)->addYears($this->versatz);

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(.*)$/', $text, $t) === 1) {
            return $neu->format('Y').'-'.self::stellen($neu->month, $t[2]).'-'.self::stellen($neu->day, $t[3]).self::maske($t[4]);
        }
        if (preg_match('/^(\d{1,2})([.\/])(\d{1,2})[.\/](\d{2}|\d{4})$/', $text, $t) === 1) {
            $jahr = strlen($t[4]) === 2 ? $neu->format('y') : $neu->format('Y');

            return self::stellen($neu->day, $t[1]).$t[2].self::stellen($neu->month, $t[3]).$t[2].$jahr;
        }

        // Excel-Seriennummer als Text: wie eine Datumszelle als TT.MM.JJJJ
        return $neu->format('d.m.Y');
    }

    private function verschoben(string $datum): CarbonImmutable
    {
        return CarbonImmutable::parse($datum)->addYears($this->versatz);
    }

    /** Zahl mit so vielen Stellen wie im Original (führende Null nur, wenn das Original eine hatte). */
    private static function stellen(int $zahl, string $vorbild): string
    {
        return strlen($vorbild) === 2 ? sprintf('%02d', $zahl) : (string) $zahl;
    }
}
