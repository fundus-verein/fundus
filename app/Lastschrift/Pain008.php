<?php

declare(strict_types=1);

namespace App\Lastschrift;

use App\Kassenbuch\Betrag;

/**
 * Lastschriftdatei im SEPA-Format pain.008 (Fachkonzept 8.3 Schritt 5), nach den Vorgaben der
 * Deutschen Kreditwirtschaft (DFÜ-Abkommen Anlage 3): SEPA-Basislastschrift (CORE), je Sequenz
 * (FRST, RCUR) ein Sammelauftrag mit Batch-Buchung, damit auf dem Vereinskonto eine
 * Sammelgutschrift je Sequenz ankommt (I47).
 *
 * Zeichensatz: der erweiterte Zeichensatz der Deutschen Kreditwirtschaft (lateinische Buchstaben,
 * Ziffern, Umlaute, ß und / - ? : ( ) . , ' + & * $ %). Andere Zeichen werden in die nächste
 * lateinische Form übertragen (é → e). Wird ein Text dadurch zu lang, gibt es null zurück; die
 * Position fällt dann mit Grund heraus, gekürzt wird nie (I67).
 *
 * Jede erzeugte Datei prüft Fundus vor dem Speichern gegen das XML-Schema des Formats
 * (resources/sepa/, Herkunft dort in LIESMICH.md). Für pain.008.001.08 ist das die
 * DK-Fassung GBIC_4, die strenger ist als das ISO-Schema (z. B. Zeichensatz der Referenzen,
 * strukturierte Anschrift). Eine Datei, die die Bank schon formal abweisen würde, kommt so gar
 * nicht erst in den Lauf.
 *
 * @phpstan-type Kopf array{nachricht_id: string, erzeugt_am: string, termin: string, glaeubiger_id: string,
 *     name: string, iban: string, bic: string|null}
 * @phpstan-type Zeile array{ende_zu_ende_id: string, betrag: string, sequenz: string, mandatsreferenz: string,
 *     mandat_erteilt_am: string, iban: string, bic: string|null, kontoinhaber: string, verwendungszweck: string}
 */
final class Pain008
{
    public const array FORMATE = ['pain.008.001.08', 'pain.008.001.02'];

    /** XML-Schema je Format, Dateien in resources/sepa/ (Quelle und Prüfsumme: LIESMICH.md dort) */
    private const array SCHEMAS = [
        'pain.008.001.08' => 'pain.008.001.08_GBIC_4.xsd',
        'pain.008.001.02' => 'pain.008.001.02.xsd',
    ];

    private const string ERLAUBT = "/[^A-Za-z0-9ÄÖÜäöüß\\/\\-?:().,'+&*$% ]/u";

    /**
     * Bereinigt einen Text für die Datei. Null, wenn er danach länger als erlaubt oder leer ist.
     */
    public static function text(string $text, int $hoechstens): ?string
    {
        $ergebnis = preg_replace_callback(self::ERLAUBT, function (array $treffer): string {
            $ersatz = transliterator_transliterate('Any-Latin; Latin-ASCII', $treffer[0]);

            return (string) preg_replace(self::ERLAUBT, '', (string) $ersatz);
        }, $text);
        $ergebnis = trim((string) preg_replace('/\s+/u', ' ', (string) $ergebnis));

        return $ergebnis === '' || mb_strlen($ergebnis) > $hoechstens ? null : $ergebnis;
    }

    /**
     * @param  Kopf  $kopf
     * @param  non-empty-list<Zeile>  $zeilen  Texte schon mit text() bereinigt
     */
    public static function erzeugen(string $format, array $kopf, array $zeilen): string
    {
        if (! in_array($format, self::FORMATE, true)) {
            throw new \DomainException("Das Dateiformat {$format} kennt Fundus nicht.");
        }
        $bicFeld = $format === 'pain.008.001.08' ? 'BICFI' : 'BIC';

        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $wurzel = $doc->appendChild($doc->createElementNS("urn:iso:std:iso:20022:tech:xsd:{$format}", 'Document'));
        $nachricht = $wurzel->appendChild($doc->createElement('CstmrDrctDbtInitn'));

        $kopfteil = self::kind($doc, $nachricht, 'GrpHdr');
        self::kind($doc, $kopfteil, 'MsgId', $kopf['nachricht_id']);
        self::kind($doc, $kopfteil, 'CreDtTm', $kopf['erzeugt_am']);
        self::kind($doc, $kopfteil, 'NbOfTxs', (string) count($zeilen));
        self::kind($doc, $kopfteil, 'CtrlSum', self::summe($zeilen));
        self::kind($doc, self::kind($doc, $kopfteil, 'InitgPty'), 'Nm', $kopf['name']);

        foreach (['FRST', 'RCUR'] as $sequenz) {
            $teil = array_values(array_filter($zeilen, fn (array $z): bool => $z['sequenz'] === $sequenz));
            if ($teil === []) {
                continue;
            }
            $auftrag = self::kind($doc, $nachricht, 'PmtInf');
            self::kind($doc, $auftrag, 'PmtInfId', $kopf['nachricht_id'].'-'.$sequenz);
            self::kind($doc, $auftrag, 'PmtMtd', 'DD');
            self::kind($doc, $auftrag, 'BtchBookg', 'true');
            self::kind($doc, $auftrag, 'NbOfTxs', (string) count($teil));
            self::kind($doc, $auftrag, 'CtrlSum', self::summe($teil));
            $art = self::kind($doc, $auftrag, 'PmtTpInf');
            self::kind($doc, self::kind($doc, $art, 'SvcLvl'), 'Cd', 'SEPA');
            self::kind($doc, self::kind($doc, $art, 'LclInstrm'), 'Cd', 'CORE');
            self::kind($doc, $art, 'SeqTp', $sequenz);
            self::kind($doc, $auftrag, 'ReqdColltnDt', $kopf['termin']);
            self::kind($doc, self::kind($doc, $auftrag, 'Cdtr'), 'Nm', $kopf['name']);
            self::kind($doc, self::kind($doc, self::kind($doc, $auftrag, 'CdtrAcct'), 'Id'), 'IBAN', $kopf['iban']);
            self::bank($doc, self::kind($doc, $auftrag, 'CdtrAgt'), $bicFeld, $kopf['bic']);
            self::kind($doc, $auftrag, 'ChrgBr', 'SLEV');
            $andere = self::kind($doc, self::kind($doc, self::kind($doc, self::kind($doc, $auftrag, 'CdtrSchmeId'), 'Id'), 'PrvtId'), 'Othr');
            self::kind($doc, $andere, 'Id', $kopf['glaeubiger_id']);
            self::kind($doc, self::kind($doc, $andere, 'SchmeNm'), 'Prtry', 'SEPA');

            foreach ($teil as $z) {
                $tx = self::kind($doc, $auftrag, 'DrctDbtTxInf');
                self::kind($doc, self::kind($doc, $tx, 'PmtId'), 'EndToEndId', $z['ende_zu_ende_id']);
                self::kind($doc, $tx, 'InstdAmt', Betrag::pruefen($z['betrag']))->setAttribute('Ccy', 'EUR');
                $mandat = self::kind($doc, self::kind($doc, $tx, 'DrctDbtTx'), 'MndtRltdInf');
                self::kind($doc, $mandat, 'MndtId', $z['mandatsreferenz']);
                self::kind($doc, $mandat, 'DtOfSgntr', $z['mandat_erteilt_am']);
                self::bank($doc, self::kind($doc, $tx, 'DbtrAgt'), $bicFeld, $z['bic']);
                self::kind($doc, self::kind($doc, $tx, 'Dbtr'), 'Nm', $z['kontoinhaber']);
                self::kind($doc, self::kind($doc, self::kind($doc, $tx, 'DbtrAcct'), 'Id'), 'IBAN', $z['iban']);
                self::kind($doc, self::kind($doc, $tx, 'RmtInf'), 'Ustrd', $z['verwendungszweck']);
            }
        }

        $xml = (string) $doc->saveXML();
        $fehler = self::pruefen($format, $xml);
        if ($fehler !== []) {
            // ein Fehler hier ist ein Fehler in Fundus, nicht in den Daten: die Texte sind vorher bereinigt
            throw new \DomainException('Die Lastschriftdatei entspricht nicht dem Schema '.$format.': '.implode('; ', array_slice($fehler, 0, 3)));
        }

        return $xml;
    }

    /**
     * Prüft eine Lastschriftdatei gegen das XML-Schema ihres Formats.
     *
     * @return list<string> Meldungen von libxml mit Zeilennummer, leer, wenn die Datei passt
     */
    public static function pruefen(string $format, string $xml): array
    {
        $schema = self::SCHEMAS[$format] ?? throw new \DomainException("Das Dateiformat {$format} kennt Fundus nicht.");
        $vorher = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $doc = new \DOMDocument;
            // LIBXML_NONET: weder Datei noch Schema dürfen etwas aus dem Netz nachladen
            $gueltig = $doc->loadXML($xml, LIBXML_NONET)
                && $doc->schemaValidate(dirname(__DIR__, 2).'/resources/sepa/'.$schema);
            $meldungen = array_map(
                fn (\LibXMLError $e): string => 'Zeile '.$e->line.': '.trim($e->message),
                libxml_get_errors(),
            );

            return $gueltig ? [] : ($meldungen === [] ? ['Datei ungültig'] : $meldungen);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($vorher);
        }
    }

    /** Ohne BIC (IBAN-only, im SEPA-Raum erlaubt) steht „NOTPROVIDED“. */
    private static function bank(\DOMDocument $doc, \DOMElement $agent, string $feld, ?string $bic): void
    {
        $institut = self::kind($doc, $agent, 'FinInstnId');
        if ($bic !== null && trim($bic) !== '') {
            self::kind($doc, $institut, $feld, strtoupper(trim($bic)));

            return;
        }
        self::kind($doc, self::kind($doc, $institut, 'Othr'), 'Id', 'NOTPROVIDED');
    }

    private static function kind(\DOMDocument $doc, \DOMNode $eltern, string $name, ?string $text = null): \DOMElement
    {
        // alle Elemente im Namensraum des Formats (Document trägt ihn)
        $element = $doc->createElementNS((string) $doc->documentElement?->namespaceURI, $name);
        if ($text !== null) {
            $element->appendChild($doc->createTextNode($text));
        }
        $eltern->appendChild($element);

        return $element;
    }

    /** @param  list<Zeile>  $zeilen */
    private static function summe(array $zeilen): string
    {
        return Betrag::euro(array_sum(array_map(fn (array $z): int => Betrag::cent($z['betrag']), $zeilen)));
    }
}
