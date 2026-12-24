<?php

declare(strict_types=1);

namespace App\Kassenbuch\Erkennung;

use App\Kassenbuch\Geldkonten;

/**
 * GiroCode (EPC-QR, „SEPA-Überweisung per QR“) auf einer Rechnung lesen (Fachkonzept 10.6.1, Stufe 2).
 *
 * Aufbau nach EPC069-12, eine Angabe je Zeile:
 *
 *     BCD                Kennung
 *     001 | 002          Version
 *     1 | 2 | …          Zeichensatz (1 = UTF-8)
 *     SCT                Überweisung
 *     BIC                (ab Version 002 optional)
 *     Name des Empfängers
 *     IBAN
 *     EUR12.34           Betrag (optional)
 *     Zweckcode          (optional, z. B. GDDS)
 *     Referenz           strukturierte Zahlungsreferenz (optional)
 *     Verwendungszweck   (optional; Referenz oder Zweck, nicht beides)
 *     Hinweis            (optional)
 *
 * Gelesen wird nicht geraten: Was nicht dem Aufbau folgt, ist kein GiroCode (null). Die IBAN-Prüfziffer prüft Fundus
 * selbst; eine falsche IBAN wird verworfen und als Hinweis gemeldet.
 */
final readonly class Girocode
{
    /**
     * @param  string|null  $betrag  Dezimaltext mit Punkt, z. B. "84.50"
     * @param  list<string>  $hinweise
     */
    private function __construct(
        public string $empfaenger,
        public ?string $iban,
        public ?string $bic,
        public ?string $betrag,
        public ?string $referenz,
        public ?string $zweck,
        public array $hinweise,
    ) {}

    public static function lesen(string $code): ?self
    {
        $zeilen = preg_split('/\r\n|\n|\r/', $code) ?: [];
        if (count($zeilen) < 7 || trim($zeilen[0]) !== 'BCD' || ! in_array(trim($zeilen[1]), ['001', '002'], true) || trim($zeilen[3]) !== 'SCT') {
            return null;
        }
        $zeile = fn (int $i): ?string => isset($zeilen[$i]) && trim($zeilen[$i]) !== '' ? trim($zeilen[$i]) : null;
        $name = $zeile(5);
        if ($name === null) {
            return null;
        }

        $hinweise = [];
        $iban = $zeile(6);
        if ($iban !== null) {
            $iban = Geldkonten::ibanOhneLeerzeichen($iban);
            if (! Geldkonten::ibanGueltig($iban)) {
                $hinweise[] = 'Die IBAN im GiroCode hat eine falsche Prüfziffer und wurde nicht übernommen.';
                $iban = null;
            }
        }

        $betrag = null;
        if (($roh = $zeile(7)) !== null) {
            // Als Text rechnen, nie als Gleitkommazahl (Geldbeträge, Kassenbuch)
            if (preg_match('/^EUR(\d{1,9})(?:\.(\d{1,2}))?$/', $roh, $treffer) === 1 && ltrim($treffer[1].($treffer[2] ?? ''), '0') !== '') {
                $betrag = (ltrim($treffer[1], '0') ?: '0').'.'.str_pad($treffer[2] ?? '', 2, '0');
            } else {
                $hinweise[] = 'Der Betrag im GiroCode ist nicht lesbar.';
            }
        }

        return new self($name, $iban, $zeile(4), $betrag, $zeile(9), $zeile(10), $hinweise);
    }
}
