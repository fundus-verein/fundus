<?php

declare(strict_types=1);

namespace App\Rechnungen;

/**
 * E-Rechnung als XML (UN/CEFACT CII, EN 16931) für XRechnung und zum Einbetten in das PDF (Fachkonzept 7.9).
 * Reine Umsetzung der Daten; die Summen rechnet Rechnungen.
 */
final class Erechnung
{
    public const string PROFIL_EN16931 = 'urn:cen.eu:en16931:2017';

    public const string PROFIL_XRECHNUNG = 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0';

    private const string RSM = 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100';

    private const string RAM = 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100';

    private const string UDT = 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100';

    private \DOMDocument $dom;

    /** @param  array<string, mixed>  $r  Daten aus Rechnungen::daten() */
    public function xml(array $r): string
    {
        $this->dom = new \DOMDocument('1.0', 'UTF-8');
        $this->dom->formatOutput = true;
        $wurzel = $this->dom->createElementNS(self::RSM, 'rsm:CrossIndustryInvoice');
        $wurzel->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ram', self::RAM);
        $wurzel->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:udt', self::UDT);
        $this->dom->appendChild($wurzel);

        $kontext = $this->rsm($wurzel, 'ExchangedDocumentContext');
        if (filled($r['leitweg_id'])) {
            // XRechnung verlangt den Geschäftsprozess (Peppol BIS Billing)
            $this->ram($this->ram($kontext, 'BusinessProcessSpecifiedDocumentContextParameter'), 'ID', 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0');
        }
        $this->ram($this->ram($kontext, 'GuidelineSpecifiedDocumentContextParameter'), 'ID', filled($r['leitweg_id']) ? self::PROFIL_XRECHNUNG : self::PROFIL_EN16931);
        $dokument = $this->rsm($wurzel, 'ExchangedDocument');
        $this->ram($dokument, 'ID', (string) $r['nummer']);
        // 380 Rechnung, 384 Rechnungskorrektur (Stornorechnung)
        $this->ram($dokument, 'TypeCode', $r['storno_nummer'] === null ? '380' : '384');
        $this->datum($this->ram($dokument, 'IssueDateTime'), (string) $r['rechnungsdatum']);
        foreach ($r['hinweise'] as $hinweis) {
            $this->ram($this->ram($dokument, 'IncludedNote'), 'Content', (string) $hinweis);
        }

        $vorgang = $this->rsm($wurzel, 'SupplyChainTradeTransaction');
        foreach ($r['positionen'] as $p) {
            $zeile = $this->ram($vorgang, 'IncludedSupplyChainTradeLineItem');
            $this->ram($this->ram($zeile, 'AssociatedDocumentLineDocument'), 'LineID', (string) $p['nr']);
            $this->ram($this->ram($zeile, 'SpecifiedTradeProduct'), 'Name', (string) $p['text']);
            $this->ram($this->ram($this->ram($zeile, 'SpecifiedLineTradeAgreement'), 'NetPriceProductTradePrice'), 'ChargeAmount', (string) $p['einzelpreis']);
            $this->ram($this->ram($zeile, 'SpecifiedLineTradeDelivery'), 'BilledQuantity', (string) $p['menge'])->setAttribute('unitCode', 'C62');
            $abrechnung = $this->ram($zeile, 'SpecifiedLineTradeSettlement');
            $steuer = $this->ram($abrechnung, 'ApplicableTradeTax');
            $this->ram($steuer, 'TypeCode', 'VAT');
            $this->ram($steuer, 'CategoryCode', self::kategorie((string) $p['steuersatz']));
            $this->ram($steuer, 'RateApplicablePercent', (string) $p['steuersatz']);
            $this->ram($this->ram($abrechnung, 'SpecifiedTradeSettlementLineMonetarySummation'), 'LineTotalAmount', (string) $p['netto']);
        }

        $vertrag = $this->ram($vorgang, 'ApplicableHeaderTradeAgreement');
        $this->ram($vertrag, 'BuyerReference', filled($r['leitweg_id']) ? (string) $r['leitweg_id'] : (string) $r['nummer']);
        $this->partei($vertrag, 'SellerTradeParty', $r['verkaeufer']);
        $this->partei($vertrag, 'BuyerTradeParty', $r['kaeufer'] + ['leitweg_id' => $r['leitweg_id']]);
        $lieferung = $this->ram($vorgang, 'ApplicableHeaderTradeDelivery');
        $this->datum($this->ram($this->ram($lieferung, 'ActualDeliverySupplyChainEvent'), 'OccurrenceDateTime'), (string) $r['leistung_bis']);

        $abrechnung = $this->ram($vorgang, 'ApplicableHeaderTradeSettlement');
        $this->ram($abrechnung, 'PaymentReference', (string) $r['nummer']);
        $this->ram($abrechnung, 'InvoiceCurrencyCode', 'EUR');
        $zahlweg = $this->ram($abrechnung, 'SpecifiedTradeSettlementPaymentMeans');
        $this->ram($zahlweg, 'TypeCode', '58');
        $this->ram($this->ram($zahlweg, 'PayeePartyCreditorFinancialAccount'), 'IBANID', (string) $r['verkaeufer']['iban']);
        foreach ($r['steuern'] as $s) {
            $steuer = $this->ram($abrechnung, 'ApplicableTradeTax');
            $this->ram($steuer, 'CalculatedAmount', (string) $s['steuer']);
            $this->ram($steuer, 'TypeCode', 'VAT');
            if ($s['hinweis'] !== null) {
                $this->ram($steuer, 'ExemptionReason', (string) $s['hinweis']);
            }
            $this->ram($steuer, 'BasisAmount', (string) $s['netto']);
            $this->ram($steuer, 'CategoryCode', self::kategorie((string) $s['satz']));
            $this->ram($steuer, 'RateApplicablePercent', (string) $s['satz']);
        }
        $zeitraum = $this->ram($abrechnung, 'BillingSpecifiedPeriod');
        $this->datum($this->ram($zeitraum, 'StartDateTime'), (string) $r['leistung_von']);
        $this->datum($this->ram($zeitraum, 'EndDateTime'), (string) $r['leistung_bis']);
        if ($r['faellig_am'] !== null) {
            $this->datum($this->ram($this->ram($abrechnung, 'SpecifiedTradePaymentTerms'), 'DueDateDateTime'), (string) $r['faellig_am']);
        }
        $summe = $this->ram($abrechnung, 'SpecifiedTradeSettlementHeaderMonetarySummation');
        $this->ram($summe, 'LineTotalAmount', (string) $r['netto']);
        $this->ram($summe, 'TaxBasisTotalAmount', (string) $r['netto']);
        $this->ram($summe, 'TaxTotalAmount', (string) $r['steuer'])->setAttribute('currencyID', 'EUR');
        $this->ram($summe, 'GrandTotalAmount', (string) $r['brutto']);
        $this->ram($summe, 'DuePayableAmount', (string) $r['brutto']);
        if ($r['storno_nummer'] !== null) {
            $this->ram($this->ram($abrechnung, 'InvoiceReferencedDocument'), 'IssuerAssignedID', (string) $r['storno_nummer']);
        }

        return (string) $this->dom->saveXML();
    }

    /** S = Steuersatz, E = steuerfrei mit Grund */
    private static function kategorie(string $satz): string
    {
        return (float) $satz > 0 ? 'S' : 'E';
    }

    /** @param  array<string, string|null>  $p */
    private function partei(\DOMElement $in, string $name, array $p): void
    {
        $partei = $this->ram($in, $name);
        // BR-CO-26: Der Verkäufer braucht eine Kennung. Registernummer, sonst die Steuernummer
        if (blank($p['registernummer'] ?? null) && filled($p['steuernummer'] ?? null)) {
            $this->ram($partei, 'ID', (string) $p['steuernummer']);
        }
        $this->ram($partei, 'Name', (string) $p['name']);
        if (filled($p['registernummer'] ?? null)) {
            $this->ram($this->ram($partei, 'SpecifiedLegalOrganization'), 'ID', (string) $p['registernummer']);
        }
        if (filled($p['email'] ?? null)) {
            $kontakt = $this->ram($partei, 'DefinedTradeContact');
            $this->ram($kontakt, 'PersonName', (string) $p['name']);
            if (filled($p['telefon'] ?? null)) {
                $this->ram($this->ram($kontakt, 'TelephoneUniversalCommunication'), 'CompleteNumber', (string) $p['telefon']);
            }
            $this->ram($this->ram($kontakt, 'EmailURIUniversalCommunication'), 'URIID', (string) $p['email']);
        }
        $anschrift = $this->ram($partei, 'PostalTradeAddress');
        $this->ram($anschrift, 'PostcodeCode', (string) $p['plz']);
        $this->ram($anschrift, 'LineOne', (string) $p['strasse']);
        $this->ram($anschrift, 'CityName', (string) $p['ort']);
        $this->ram($anschrift, 'CountryID', (string) ($p['land'] ?? 'DE'));
        if (filled($p['leitweg_id'] ?? null)) {
            // 0204: Leitweg-ID als elektronische Adresse des Empfängers
            $this->ram($this->ram($partei, 'URIUniversalCommunication'), 'URIID', (string) $p['leitweg_id'])->setAttribute('schemeID', '0204');
        } elseif (filled($p['email'] ?? null)) {
            $this->ram($this->ram($partei, 'URIUniversalCommunication'), 'URIID', (string) $p['email'])->setAttribute('schemeID', 'EM');
        }
        if (filled($p['steuernummer'] ?? null)) {
            $this->ram($this->ram($partei, 'SpecifiedTaxRegistration'), 'ID', (string) $p['steuernummer'])->setAttribute('schemeID', 'FC');
        }
    }

    private function datum(\DOMElement $in, string $tag): void
    {
        $e = $this->dom->createElementNS(self::UDT, 'udt:DateTimeString');
        $e->setAttribute('format', '102');
        $e->appendChild($this->dom->createTextNode(str_replace('-', '', $tag)));
        $in->appendChild($e);
    }

    private function rsm(\DOMElement $in, string $name): \DOMElement
    {
        $e = $this->dom->createElementNS(self::RSM, 'rsm:'.$name);
        $in->appendChild($e);

        return $e;
    }

    private function ram(\DOMElement $in, string $name, ?string $text = null): \DOMElement
    {
        $e = $this->dom->createElementNS(self::RAM, 'ram:'.$name);
        if ($text !== null) {
            $e->appendChild($this->dom->createTextNode($text));
        }
        $in->appendChild($e);

        return $e;
    }
}
