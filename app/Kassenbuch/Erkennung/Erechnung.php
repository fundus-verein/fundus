<?php

declare(strict_types=1);

namespace App\Kassenbuch\Erkennung;

use App\Kassenbuch\Betrag;
use App\Kassenbuch\Geldkonten;

/**
 * Eine E-Rechnung lesen (Fachkonzept 10.6, 10.6.1 Stufe 1): XRechnung und ZUGFeRD/Factur-X in den beiden Syntaxen
 * der EN 16931, UBL (Invoice, CreditNote) und UN/CEFACT CII (CrossIndustryInvoice).
 *
 * Die Werte sind gelesen, nicht geraten. Vor der Übernahme prüft Fundus die Summen (Netto + Umsatzsteuer = Brutto),
 * die Pflichtfelder für den Beleg und die IBAN-Prüfziffer; was nicht passt, steht als Hinweis daneben. Eine volle
 * Prüfung gegen das Regelwerk (KoSIT-Prüftool) ist das nicht.
 *
 * Gesucht wird über den lokalen Namen der Elemente, nicht über Präfixe: Die Präfixe wählt jeder Aussteller anders.
 * Externe Entitäten werden nie geladen (LIBXML_NONET, kein LIBXML_NOENT), eine Rechnung kann also keine Dateien
 * oder Adressen nachladen.
 */
final readonly class Erechnung
{
    /** Größte Datei, die gelesen wird; eine Rechnung mit vielen Positionen liegt weit darunter */
    private const int HOECHSTGROESSE = 5 * 1024 * 1024;

    /**
     * @param  'ubl'|'cii'  $syntax
     * @param  array<string, string|null>  $felder  rechnungsnummer, belegdatum, faellig_am, aussteller, ust_id, iban, betrag, zahlungsreferenz, leistung
     * @param  list<string>  $hinweise
     * @param  list<array{bezeichnung: string, menge: ?string, einheit: ?string, betrag: ?string}>  $positionen  für die lesbare Ansicht
     * @param  array{netto: ?string, steuer: ?string, brutto: ?string}  $summen  als Euro-Text, für die lesbare Ansicht
     */
    private function __construct(
        public string $syntax,
        public array $felder,
        public array $hinweise,
        public bool $gutschrift = false,
        public array $positionen = [],
        public array $summen = ['netto' => null, 'steuer' => null, 'brutto' => null],
    ) {}

    /** Höchstens so viele Positionen zeigt die Ansicht; eine Vereinsrechnung hat selten mehr als eine Handvoll */
    private const int HOECHSTE_POSITIONEN = 200;

    public static function lesen(string $xml): ?self
    {
        if ($xml === '' || strlen($xml) > self::HOECHSTGROESSE) {
            return null;
        }
        $dom = new \DOMDocument;
        $alt = libxml_use_internal_errors(true);
        try {
            if (! $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS)) {
                return null;
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($alt);
        }
        $wurzel = $dom->documentElement?->localName;

        return match ($wurzel) {
            'Invoice', 'CreditNote' => self::ubl(new \DOMXPath($dom), $wurzel === 'CreditNote'),
            'CrossIndustryInvoice' => self::cii(new \DOMXPath($dom)),
            default => null,
        };
    }

    private static function ubl(\DOMXPath $x, bool $gutschrift): self
    {
        $lieferant = "/*/*[local-name()='AccountingSupplierParty']/*[local-name()='Party']";
        $summe = "/*/*[local-name()='LegalMonetaryTotal']";

        return self::fertig('ubl', [
            'rechnungsnummer' => self::text($x, "/*/*[local-name()='ID']"),
            'belegdatum' => self::datum(self::text($x, "/*/*[local-name()='IssueDate']")),
            'faellig_am' => self::datum(self::text($x, "/*/*[local-name()='DueDate']")
                ?? self::text($x, "/*/*[local-name()='PaymentMeans']/*[local-name()='PaymentDueDate']")),
            'aussteller' => self::text($x, $lieferant."/*[local-name()='PartyLegalEntity']/*[local-name()='RegistrationName']")
                ?? self::text($x, $lieferant."/*[local-name()='PartyName']/*[local-name()='Name']"),
            'ust_id' => self::text($x, $lieferant."/*[local-name()='PartyTaxScheme']/*[local-name()='CompanyID']"),
            'iban' => self::text($x, "/*/*[local-name()='PaymentMeans']/*[local-name()='PayeeFinancialAccount']/*[local-name()='ID']"),
            'zahlungsreferenz' => self::text($x, "/*/*[local-name()='PaymentMeans']/*[local-name()='PaymentID']"),
            'leistung' => self::positionen($x, "/*/*[local-name()='InvoiceLine' or local-name()='CreditNoteLine']/*[local-name()='Item']/*[local-name()='Name']"),
            'waehrung' => self::text($x, "/*/*[local-name()='DocumentCurrencyCode']"),
            'netto' => self::text($x, $summe."/*[local-name()='TaxExclusiveAmount']"),
            'brutto' => self::text($x, $summe."/*[local-name()='TaxInclusiveAmount']"),
            'steuer' => self::text($x, "/*/*[local-name()='TaxTotal']/*[local-name()='TaxAmount']"),
            'betrag' => self::text($x, $summe."/*[local-name()='PayableAmount']") ?? self::text($x, $summe."/*[local-name()='TaxInclusiveAmount']"),
        ], $gutschrift, self::zeilen($x, "/*/*[local-name()='InvoiceLine' or local-name()='CreditNoteLine']",
            "*[local-name()='Item']/*[local-name()='Name']", "*[local-name()='InvoicedQuantity' or local-name()='CreditedQuantity']",
            "*[local-name()='LineExtensionAmount']"));
    }

    private static function cii(\DOMXPath $x): self
    {
        $handel = "/*/*[local-name()='SupplyChainTradeTransaction']";
        $verkaeufer = $handel."/*[local-name()='ApplicableHeaderTradeAgreement']/*[local-name()='SellerTradeParty']";
        $abrechnung = $handel."/*[local-name()='ApplicableHeaderTradeSettlement']";
        $summe = $abrechnung."/*[local-name()='SpecifiedTradeSettlementHeaderMonetarySummation']";

        return self::fertig('cii', [
            'rechnungsnummer' => self::text($x, "/*/*[local-name()='ExchangedDocument']/*[local-name()='ID']"),
            'belegdatum' => self::datum(self::text($x, "/*/*[local-name()='ExchangedDocument']/*[local-name()='IssueDateTime']/*[local-name()='DateTimeString']")),
            'faellig_am' => self::datum(self::text($x, $abrechnung."/*[local-name()='SpecifiedTradePaymentTerms']/*[local-name()='DueDateDateTime']/*[local-name()='DateTimeString']")),
            'aussteller' => self::text($x, $verkaeufer."/*[local-name()='Name']"),
            'ust_id' => self::text($x, $verkaeufer."/*[local-name()='SpecifiedTaxRegistration']/*[local-name()='ID'][@schemeID='VA']"),
            'iban' => self::text($x, $abrechnung."/*[local-name()='SpecifiedTradeSettlementPaymentMeans']/*[local-name()='PayeePartyCreditorFinancialAccount']/*[local-name()='IBANID']"),
            'zahlungsreferenz' => self::text($x, $abrechnung."/*[local-name()='PaymentReference']"),
            'leistung' => self::positionen($x, $handel."/*[local-name()='IncludedSupplyChainTradeLineItem']/*[local-name()='SpecifiedTradeProduct']/*[local-name()='Name']"),
            'waehrung' => self::text($x, $abrechnung."/*[local-name()='InvoiceCurrencyCode']"),
            'netto' => self::text($x, $summe."/*[local-name()='TaxBasisTotalAmount']"),
            'brutto' => self::text($x, $summe."/*[local-name()='GrandTotalAmount']"),
            'steuer' => self::text($x, $summe."/*[local-name()='TaxTotalAmount']"),
            'betrag' => self::text($x, $summe."/*[local-name()='DuePayableAmount']") ?? self::text($x, $summe."/*[local-name()='GrandTotalAmount']"),
        ], false, self::zeilen($x, $handel."/*[local-name()='IncludedSupplyChainTradeLineItem']",
            "*[local-name()='SpecifiedTradeProduct']/*[local-name()='Name']",
            "*[local-name()='SpecifiedLineTradeDelivery']/*[local-name()='BilledQuantity']",
            "*[local-name()='SpecifiedLineTradeSettlement']/*[local-name()='SpecifiedTradeSettlementLineMonetarySummation']/*[local-name()='LineTotalAmount']"));
    }

    /**
     * Prüfen und auf die Felder des Belegs zuschneiden.
     *
     * @param  'ubl'|'cii'  $syntax
     * @param  array<string, string|null>  $roh
     * @param  list<array{bezeichnung: string, menge: ?string, einheit: ?string, betrag: ?string}>  $positionen
     */
    private static function fertig(string $syntax, array $roh, bool $gutschrift, array $positionen = []): self
    {
        $hinweise = [];
        $cent = [];
        foreach (['netto', 'brutto', 'steuer', 'betrag'] as $feld) {
            try {
                $cent[$feld] = $roh[$feld] === null ? null : Betrag::cent(self::zweiStellen($roh[$feld]));
            } catch (\InvalidArgumentException) {
                $cent[$feld] = null;
                $hinweise[] = 'Ein Betrag in der E-Rechnung ist nicht lesbar ('.$feld.').';
            }
        }
        if ($cent['netto'] !== null && $cent['steuer'] !== null && $cent['brutto'] !== null && $cent['brutto'] !== $cent['netto'] + $cent['steuer']) {
            $hinweise[] = 'Die Summen der E-Rechnung gehen nicht auf: Netto '.Betrag::euro($cent['netto']).' + Umsatzsteuer '
                .Betrag::euro($cent['steuer']).' ist nicht Brutto '.Betrag::euro($cent['brutto']).'.';
        }
        if ($roh['waehrung'] !== null && strtoupper($roh['waehrung']) !== 'EUR') {
            $hinweise[] = 'Die E-Rechnung ist in '.$roh['waehrung'].' ausgestellt, nicht in Euro: Betrag bitte prüfen.';
        }

        $iban = $roh['iban'];
        if ($iban !== null) {
            $iban = Geldkonten::ibanOhneLeerzeichen($iban);
            if (! Geldkonten::ibanGueltig($iban)) {
                $hinweise[] = 'Die IBAN in der E-Rechnung hat eine falsche Prüfziffer und wurde nicht übernommen.';
                $iban = null;
            }
        }

        $betrag = $cent['betrag'];
        if ($betrag !== null && $gutschrift) {
            // Eine Gutschrift ist Geld, das der Verein bekommt; auf dem Beleg steht der Betrag ohne Vorzeichen
            $hinweise[] = 'Das ist eine Gutschrift: Der Verein bekommt den Betrag.';
        }
        $felder = [
            'rechnungsnummer' => $roh['rechnungsnummer'],
            'belegdatum' => $roh['belegdatum'],
            'faellig_am' => $roh['faellig_am'],
            'aussteller' => $roh['aussteller'],
            'ust_id' => $roh['ust_id'],
            'iban' => $iban,
            'betrag' => $betrag === null || $betrag === 0 ? null : Betrag::euro(abs($betrag)),
            'zahlungsreferenz' => $roh['zahlungsreferenz'],
            'leistung' => $roh['leistung'],
        ];
        foreach (['rechnungsnummer' => 'Rechnungsnummer', 'belegdatum' => 'Rechnungsdatum', 'aussteller' => 'Aussteller', 'betrag' => 'Betrag'] as $feld => $name) {
            if ($felder[$feld] === null) {
                $hinweise[] = 'In der E-Rechnung fehlt die Angabe „'.$name.'“.';
            }
        }

        $euro = fn (?int $c): ?string => $c === null ? null : Betrag::euro($c);

        return new self($syntax, $felder, $hinweise, $gutschrift, $positionen,
            ['netto' => $euro($cent['netto']), 'steuer' => $euro($cent['steuer']), 'brutto' => $euro($cent['brutto'])]);
    }

    private static function text(\DOMXPath $x, string $pfad): ?string
    {
        $knoten = $x->query($pfad);
        $erster = $knoten === false ? null : $knoten->item(0);
        $text = $erster instanceof \DOMElement ? trim((string) preg_replace('/\s+/u', ' ', $erster->textContent)) : '';

        return $text === '' ? null : mb_substr($text, 0, 200);
    }

    /**
     * Alle Positionen für die lesbare Ansicht (4.12.2026, B3): Bezeichnung, Menge mit Einheit (UN/ECE-Code wie in
     * der Datei) und Nettobetrag der Zeile. Pfade relativ zur Zeile.
     *
     * @return list<array{bezeichnung: string, menge: ?string, einheit: ?string, betrag: ?string}>
     */
    private static function zeilen(\DOMXPath $x, string $zeile, string $name, string $menge, string $betrag): array
    {
        $knoten = $x->query($zeile);
        $liste = [];
        foreach ($knoten === false ? [] : $knoten as $k) {
            if (count($liste) >= self::HOECHSTE_POSITIONEN) {
                break;
            }
            if (! $k instanceof \DOMElement) {
                continue;
            }
            $wert = function (string $pfad) use ($x, $k): ?\DOMElement {
                $treffer = $x->query($pfad, $k);
                $erster = $treffer === false ? null : $treffer->item(0);

                return $erster instanceof \DOMElement ? $erster : null;
            };
            $m = $wert($menge);
            $b = $wert($betrag);
            try {
                $euro = $b === null ? null : Betrag::euro(Betrag::cent(self::zweiStellen(trim($b->textContent))));
            } catch (\InvalidArgumentException) {
                $euro = null;
            }
            $liste[] = [
                'bezeichnung' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $wert($name)?->textContent)), 0, 300),
                'menge' => $m === null ? null : mb_substr(trim($m->textContent), 0, 30),
                'einheit' => $m === null || $m->getAttribute('unitCode') === '' ? null : mb_substr($m->getAttribute('unitCode'), 0, 10),
                'betrag' => $euro,
            ];
        }

        return $liste;
    }

    /** Die ersten Positionen als Stichworte für die Kategorie; mehr braucht niemand */
    private static function positionen(\DOMXPath $x, string $pfad): ?string
    {
        $knoten = $x->query($pfad);
        $namen = [];
        foreach ($knoten === false ? [] : $knoten as $k) {
            if (count($namen) >= 5) {
                break;
            }
            if ($k instanceof \DOMElement) {
                $namen[] = trim($k->textContent);
            }
        }
        $text = implode('; ', array_filter($namen));

        return $text === '' ? null : mb_substr($text, 0, 300);
    }

    /** JJJJ-MM-TT aus „2027-01-15“ (UBL) oder „20270115“ (CII, Format 102) */
    private static function datum(?string $wert): ?string
    {
        if ($wert === null) {
            return null;
        }
        if (preg_match('/^(\d{4})-?(\d{2})-?(\d{2})/', $wert, $t) !== 1 || ! checkdate((int) $t[2], (int) $t[3], (int) $t[1])) {
            return null;
        }

        return "{$t[1]}-{$t[2]}-{$t[3]}";
    }

    /** Beträge kommen mit beliebig vielen Nachkommastellen; der Beleg führt Cent (kaufmännisch gerundet, als Text) */
    private static function zweiStellen(string $wert): string
    {
        if (preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', trim($wert), $t) !== 1) {
            return $wert;
        }
        $nachkomma = str_pad($t[3] ?? '', 3, '0');
        $cent = (int) $t[2] * 100 + (int) substr($nachkomma, 0, 2) + ((int) $nachkomma[2] >= 5 ? 1 : 0);

        return ($t[1] === '-' ? '-' : '').Betrag::euro($cent);
    }
}
