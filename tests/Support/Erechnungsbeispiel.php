<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Erfundene E-Rechnungen für Tests, je eine in den beiden Syntaxen der EN 16931 (XRechnung UBL, ZUGFeRD/Factur-X CII).
 * Firma, Anschrift und Nummern sind ausgedacht; DE89370400440532013000 ist die übliche Beispiel-IBAN.
 */
final class Erechnungsbeispiel
{
    public const string IBAN = 'DE89370400440532013000';

    public static function ubl(string $nummer = 'RE-2027-0042', string $brutto = '119.00', string $netto = '100.00', string $steuer = '19.00', string $iban = self::IBAN): string
    {
        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <ubl:Invoice xmlns:ubl="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"
                xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"
                xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">
              <cbc:CustomizationID>urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0</cbc:CustomizationID>
              <cbc:ID>{$nummer}</cbc:ID>
              <cbc:IssueDate>2027-01-15</cbc:IssueDate>
              <cbc:DueDate>2027-01-29</cbc:DueDate>
              <cbc:DocumentCurrencyCode>EUR</cbc:DocumentCurrencyCode>
              <cac:AccountingSupplierParty><cac:Party>
                <cac:PartyName><cbc:Name>Papierhaus Beispiel</cbc:Name></cac:PartyName>
                <cac:PartyTaxScheme><cbc:CompanyID>DE123456789</cbc:CompanyID></cac:PartyTaxScheme>
                <cac:PartyLegalEntity><cbc:RegistrationName>Papierhaus Beispiel GmbH</cbc:RegistrationName></cac:PartyLegalEntity>
              </cac:Party></cac:AccountingSupplierParty>
              <cac:PaymentMeans>
                <cbc:PaymentMeansCode>58</cbc:PaymentMeansCode>
                <cbc:PaymentID>{$nummer}</cbc:PaymentID>
                <cac:PayeeFinancialAccount><cbc:ID>{$iban}</cbc:ID></cac:PayeeFinancialAccount>
              </cac:PaymentMeans>
              <cac:TaxTotal><cbc:TaxAmount currencyID="EUR">{$steuer}</cbc:TaxAmount></cac:TaxTotal>
              <cac:LegalMonetaryTotal>
                <cbc:TaxExclusiveAmount currencyID="EUR">{$netto}</cbc:TaxExclusiveAmount>
                <cbc:TaxInclusiveAmount currencyID="EUR">{$brutto}</cbc:TaxInclusiveAmount>
                <cbc:PayableAmount currencyID="EUR">{$brutto}</cbc:PayableAmount>
              </cac:LegalMonetaryTotal>
              <cac:InvoiceLine><cbc:ID>1</cbc:ID><cbc:InvoicedQuantity unitCode="H87">20</cbc:InvoicedQuantity>
                <cbc:LineExtensionAmount currencyID="EUR">{$netto}</cbc:LineExtensionAmount>
                <cac:Item><cbc:Name>Bastelpapier für das Schulfest</cbc:Name></cac:Item></cac:InvoiceLine>
            </ubl:Invoice>
            XML;
    }

    public static function cii(): string
    {
        $iban = self::IBAN;

        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <rsm:CrossIndustryInvoice xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100"
                xmlns:ram="urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100"
                xmlns:udt="urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100">
              <rsm:ExchangedDocument>
                <ram:ID>2027-117</ram:ID>
                <ram:TypeCode>380</ram:TypeCode>
                <ram:IssueDateTime><udt:DateTimeString format="102">20270203</udt:DateTimeString></ram:IssueDateTime>
              </rsm:ExchangedDocument>
              <rsm:SupplyChainTradeTransaction>
                <ram:IncludedSupplyChainTradeLineItem><ram:SpecifiedTradeProduct><ram:Name>Hüpfburg Miete</ram:Name></ram:SpecifiedTradeProduct>
                  <ram:SpecifiedLineTradeDelivery><ram:BilledQuantity unitCode="DAY">2</ram:BilledQuantity></ram:SpecifiedLineTradeDelivery>
                  <ram:SpecifiedLineTradeSettlement><ram:SpecifiedTradeSettlementLineMonetarySummation><ram:LineTotalAmount>210.00</ram:LineTotalAmount></ram:SpecifiedTradeSettlementLineMonetarySummation></ram:SpecifiedLineTradeSettlement>
                </ram:IncludedSupplyChainTradeLineItem>
                <ram:ApplicableHeaderTradeAgreement>
                  <ram:SellerTradeParty><ram:Name>Spielverleih Muster</ram:Name>
                    <ram:SpecifiedTaxRegistration><ram:ID schemeID="VA">DE987654321</ram:ID></ram:SpecifiedTaxRegistration>
                  </ram:SellerTradeParty>
                </ram:ApplicableHeaderTradeAgreement>
                <ram:ApplicableHeaderTradeSettlement>
                  <ram:PaymentReference>KD 4711 / 2027-117</ram:PaymentReference>
                  <ram:InvoiceCurrencyCode>EUR</ram:InvoiceCurrencyCode>
                  <ram:SpecifiedTradeSettlementPaymentMeans>
                    <ram:TypeCode>58</ram:TypeCode>
                    <ram:PayeePartyCreditorFinancialAccount><ram:IBANID>{$iban}</ram:IBANID></ram:PayeePartyCreditorFinancialAccount>
                  </ram:SpecifiedTradeSettlementPaymentMeans>
                  <ram:SpecifiedTradeSettlementHeaderMonetarySummation>
                    <ram:TaxBasisTotalAmount>210.00</ram:TaxBasisTotalAmount>
                    <ram:TaxTotalAmount currencyID="EUR">39.90</ram:TaxTotalAmount>
                    <ram:GrandTotalAmount>249.90</ram:GrandTotalAmount>
                    <ram:DuePayableAmount>249.90</ram:DuePayableAmount>
                  </ram:SpecifiedTradeSettlementHeaderMonetarySummation>
                </ram:ApplicableHeaderTradeSettlement>
              </rsm:SupplyChainTradeTransaction>
            </rsm:CrossIndustryInvoice>
            XML;
    }
}
