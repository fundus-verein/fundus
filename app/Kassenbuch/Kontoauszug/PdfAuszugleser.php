<?php

declare(strict_types=1);

namespace App\Kassenbuch\Kontoauszug;

use App\Kassenbuch\Betrag;
use Symfony\Component\Process\Process;

/**
 * Liest Konto, Auszugsnummer, Zeitraum und Endsaldo aus der Textebene eines PDF-Kontoauszugs (Fachkonzept 10.7).
 *
 * Nur mit pdftotext auf dem eigenen Server, ohne KI: Ein Kontoauszug enthält Namen und Zahlungen vieler Personen und
 * soll dafür nirgendwohin geschickt werden. Die Angaben stehen außerdem bei jeder Bank in festen Zeilen:
 *
 *     Kontoauszug 3/2027
 *     Kontostand am 26.02.2027, Auszug Nr. 2                1.234,56
 *     …
 *     Kontostand am 31.03.2027 um 20:05 Uhr                 2.345,67
 *
 * Der erste Kontostand ist der Schluss des vorigen Auszugs; dieser beginnt am Tag danach. Was nicht eindeutig ist,
 * bleibt leer.
 */
final class PdfAuszugleser
{
    private const string DATUM = '(\d{1,2})\.\s?(\d{1,2})\.\s?(\d{4}|\d{2})(?!\d)';

    private const string SALDO = '/\b(?:konto(?:stand|saldo)|(?:anfangs|end|schluss)?saldo)\b/iu';

    /** Betrag am Zeilenende, mit Vorzeichen davor oder dahinter; S und H stehen für Soll und Haben */
    private const string BETRAG = '/(?<![\d.,])([+-]?)\s?(\d{1,3}(?:\.\d{3})+|\d+),(\d{2})\s*(?:EUR|€)?\s*([+-]|[SH]\b)?\s*(?:EUR|€)?\s*$/u';

    public function lesen(string $pfad): PdfAngaben
    {
        $prozess = new Process(['pdftotext', '-layout', '-enc', 'UTF-8', '-q', $pfad, '-']);
        $prozess->setTimeout(60);
        $prozess->run();

        // Kein lesbares PDF oder ein Scan ohne Text: alles leer, die Kasse füllt es aus
        return $prozess->isSuccessful() ? self::ausText($prozess->getOutput()) : new PdfAngaben;
    }

    public static function ausText(string $text): PdfAngaben
    {
        // Banken setzen gern geschützte Leerzeichen und ein typografisches Minus
        $text = str_replace(["\u{00A0}", "\u{202F}", "\u{2212}", "\u{2013}"], [' ', ' ', '-', '-'], $text);
        $zeilen = preg_split('/\R|\f/', $text) ?: [];

        $salden = [];
        $ersteSaldozeile = null;
        foreach ($zeilen as $i => $zeile) {
            if (preg_match(self::SALDO, $zeile) === 1 && ($tag = self::datum($zeile)) !== null && ($betrag = self::betrag($zeile)) !== null) {
                $ersteSaldozeile ??= $i;
                $salden[] = ['tag' => $tag, 'betrag' => $betrag];
            }
        }
        [$von, $bis] = self::zeitraum($zeilen);
        $tage = array_column($salden, 'tag');
        // Ein einzelner Kontostand kann Anfang oder Ende sein; nur mit einem Zeitraum daneben ist klar, welches
        sort($tage);
        $erster = $tage[0] ?? null;
        $letzter = array_last($tage);
        if ($erster !== null && $erster !== $letzter) {
            $bis ??= $letzter;
            $von ??= date('Y-m-d', (int) strtotime($erster.' +1 day'));
        }
        $amEnde = $bis !== null && $letzter === $bis
            ? array_values(array_unique(array_column(array_filter($salden, fn (array $s): bool => $s['tag'] === $letzter), 'betrag'))) : [];
        [$nummer, $jahr] = self::nummer($zeilen);

        return new PdfAngaben(
            iban: self::iban($zeilen, $ersteSaldozeile),
            nummer: $nummer,
            jahr: $jahr ?? ($nummer === null || $bis === null ? null : (int) substr($bis, 0, 4)),
            von: $von !== null && $bis !== null && $von <= $bis ? $von : null,
            bis: $bis,
            endsaldo: count($amEnde) === 1 ? $amEnde[0] : null,
        );
    }

    /**
     * Die IBAN des Kontos steht im Kopf, also über dem ersten Kontostand. Weiter unten stehen IBANs von Zahlungspartnern;
     * eine davon zu nehmen, ordnete den Auszug dem falschen Konto zu. Auch zwei verschiedene im Kopf sind nicht eindeutig.
     *
     * @param  list<string>  $zeilen
     */
    private static function iban(array $zeilen, ?int $ersteSaldozeile): ?string
    {
        $kopf = implode("\n", array_slice($zeilen, 0, $ersteSaldozeile ?? 0));
        preg_match_all('/\b[A-Z]{2}\d{2}(?: ?[A-Z0-9]{4}){2,7}(?: ?[A-Z0-9]{1,3})?\b/', $kopf, $treffer);
        $ibans = [];
        foreach ($treffer[0] as $kandidat) {
            $iban = str_replace(' ', '', $kandidat);
            // Deutsche IBANs haben immer 22 Stellen; was die Zeile danach noch bringt (etwa die BIC), gehört nicht dazu
            $iban = str_starts_with($iban, 'DE') ? substr($iban, 0, 22) : $iban;
            if (self::pruefziffer($iban)) {
                $ibans[$iban] = true;
            }
        }

        return count($ibans) === 1 ? (string) array_key_first($ibans) : null;
    }

    /** Prüfziffer nach ISO 13616 (Modulo 97) */
    private static function pruefziffer(string $iban): bool
    {
        if (strlen($iban) < 15 || (str_starts_with($iban, 'DE') && preg_match('/^DE\d{20}$/', $iban) !== 1)) {
            return false;
        }
        $rest = 0;
        foreach (str_split(substr($iban, 4).substr($iban, 0, 4)) as $zeichen) {
            $wert = ctype_digit($zeichen) ? $zeichen : (string) (ord($zeichen) - 55);
            $rest = (int) ($rest.$wert) % 97;
        }

        return $rest === 1;
    }

    /**
     * „Kontoauszug 3/2027“, „Auszug Nr. 003 / 2027“, „Auszugsnummer: 3“. Zeilen mit Kontostand zählen nicht: Dort steht
     * die Nummer des vorigen Auszugs.
     *
     * @param  list<string>  $zeilen
     * @return array{0: ?string, 1: ?int}
     */
    private static function nummer(array $zeilen): array
    {
        $ohneJahr = null;
        foreach ($zeilen as $zeile) {
            if (preg_match(self::SALDO, $zeile) === 1) {
                continue;
            }
            if (preg_match('~\b(?:konto)?auszug(?:s?nummer)?:?\s*(?:nr\.?|nummer)?:?\s*0*([1-9]\d{0,3})\s*/\s*(20\d{2})\b~iu', $zeile, $t) === 1) {
                return [$t[1], (int) $t[2]];
            }
            if ($ohneJahr === null && preg_match('~\b(?:konto)?auszug(?:s?nummer:?|\s*(?:nr\.?|nummer):?)\s*0*([1-9]\d{0,3})(?![\d./])~iu', $zeile, $t) === 1) {
                $ohneJahr = $t[1];
            }
        }

        return [$ohneJahr, null];
    }

    /**
     * Ein ausdrücklich genannter Zeitraum: „Zeitraum: 01.03.2027 - 31.03.2027“, „Kontoauszug vom 01.03.2027 bis 31.03.2027“.
     * Der Abrechnungszeitraum der Zinsen („Rechnungsabschluss“) ist ein anderer.
     *
     * @param  list<string>  $zeilen
     * @return array{0: ?string, 1: ?string}
     */
    private static function zeitraum(array $zeilen): array
    {
        foreach ($zeilen as $zeile) {
            if (preg_match('/\b(?:auszugs)?zeitraum\b|\b(?:konto)?auszug\b/iu', $zeile) === 1
                && preg_match('/'.self::DATUM.'\s*(?:bis(?:\s+zum)?|-)\s*'.self::DATUM.'/iu', $zeile, $t) === 1) {
                $von = self::tag($t[1], $t[2], $t[3]);
                $bis = self::tag($t[4], $t[5], $t[6]);
                if ($von !== null && $bis !== null && $von <= $bis) {
                    return [$von, $bis];
                }
            }
        }

        return [null, null];
    }

    private static function datum(string $zeile): ?string
    {
        return preg_match('/(?<!\d)'.self::DATUM.'/', $zeile, $t) === 1 ? self::tag($t[1], $t[2], $t[3]) : null;
    }

    private static function tag(string $tag, string $monat, string $jahr): ?string
    {
        $jahr = strlen($jahr) === 2 ? '20'.$jahr : $jahr;

        return checkdate((int) $monat, (int) $tag, (int) $jahr) ? sprintf('%s-%02d-%02d', $jahr, $monat, $tag) : null;
    }

    private static function betrag(string $zeile): ?string
    {
        if (preg_match(self::BETRAG, $zeile, $t) !== 1) {
            return null;
        }
        $minus = $t[1] === '-' || in_array($t[4] ?? '', ['-', 'S'], true);

        return Betrag::pruefen(($minus ? '-' : '').str_replace('.', '', $t[2]).'.'.$t[3]);
    }
}
