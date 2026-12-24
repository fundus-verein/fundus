<?php

declare(strict_types=1);

namespace App\Berichte;

use App\Console\Commands\NeuVerschluesseln;
use App\Support\Csv;
use App\Support\Iban;
use Illuminate\Support\Facades\DB;

/**
 * Datenträgerüberlassung an die Finanzverwaltung (Fachkonzept 10.14, § 147 Abs. 6 AO): die steuerlich relevanten Tabellen
 * eines Geschäftsjahres als CSV mit Datenwörterbuch, dazu die Beschreibung index.xml im üblichen Format des
 * Beschreibungsstandards, damit Prüfprogramme die Tabellen einlesen. Nur, was zu den Buchungen des Jahres gehört.
 */
final class Steuerdatenexport
{
    /** Tabelle => Bedingung auf die Zeilen; :j = Geschäftsjahr, :a/:b = erster und letzter Tag */
    private const array TABELLEN = [
        'geschaeftsjahr' => 't.id = :j',
        'buchung' => 't.geschaeftsjahr_id = :j',
        'buchung_zeile' => 't.buchung_id in (select id from buchung where geschaeftsjahr_id = :j)',
        'buchung_kontoumsatz' => 't.buchung_id in (select id from buchung where geschaeftsjahr_id = :j)',
        'belegverknuepfung' => 't.buchung_id in (select id from buchung where geschaeftsjahr_id = :j)',
        'beleg' => 't.id in (select v.beleg_id from belegverknuepfung v join buchung g on g.id = v.buchung_id where g.geschaeftsjahr_id = :j)',
        'kontoumsatz' => 't.buchungstag between :a and :b',
        'geldkonto' => null, 'geldkonto_zustand' => null, 'buchungskategorie' => null, 'buchungskategorie_zustand' => null, 'sphaere' => null,
        'aufteilungsschluessel' => null, 'aufteilungsschluessel_zustand' => null,
        'spende' => 't.datum between :a and :b',
        'zuwendungsbestaetigung' => 't.ausgestellt_am::date between :a and :b',
        'rechnung' => 't.geschaeftsjahr_id = :j',
        'rechnung_position' => 't.rechnung_id in (select id from rechnung where geschaeftsjahr_id = :j)',
        'ruecklage' => null, 'ruecklage_zustand' => null, 'ruecklage_bewegung' => null,
        'inventargegenstand' => null,
    ];

    /** @return string Pfad der ZIP-Datei; der Aufrufer löscht sie */
    public function erzeugen(\stdClass $jahr): string
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'steuerdaten');
        $zip = new \ZipArchive;
        if ($zip->open($pfad, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Das Archiv lässt sich nicht anlegen.');
        }
        $woerterbuch = [['tabelle', 'bedeutung', 'spalte', 'typ', 'pflicht', 'verweis', 'beschreibung']];
        $tabellen = [];
        $summen = [];
        foreach (self::TABELLEN as $tabelle => $bedingung) {
            $spalten = $this->spalten($tabelle);
            if ($spalten === []) {
                continue;
            }
            $zeilen = [array_map(fn (\stdClass $s): string => self::name($tabelle, (string) $s->spalte), $spalten)];
            foreach ($this->zeilen($tabelle, $bedingung, $jahr) as $z) {
                $werte = [];
                foreach ($spalten as $s) {
                    $wert = $z->{$s->spalte};
                    $werte[] = match (true) {
                        $wert === null => '', is_bool($wert) => $wert ? 'ja' : 'nein',
                        $this->verschluesselt($tabelle, (string) $s->spalte) => (string) Iban::entschluesseln($wert),
                        default => (string) $wert,
                    };
                }
                $zeilen[] = $werte;
            }
            $inhalt = self::csv($zeilen);
            $zip->addFromString($tabelle.'.csv', $inhalt);
            $summen[$tabelle.'.csv'] = hash('sha256', $inhalt);
            $bedeutung = (string) DB::scalar("select obj_description(to_regclass(?), 'pg_class')", [$tabelle]);
            foreach ($spalten as $s) {
                $woerterbuch[] = [$tabelle, $bedeutung, self::name($tabelle, (string) $s->spalte), (string) $s->typ, $s->pflicht ? 'ja' : 'nein', (string) $s->verweis, (string) $s->beschreibung];
            }
            $tabellen[$tabelle] = ['bedeutung' => $bedeutung, 'spalten' => $spalten, 'zeilen' => count($zeilen) - 1];
        }
        foreach (['datenwoerterbuch.csv' => self::csv($woerterbuch), 'index.xml' => $this->index($jahr, $tabellen), 'LIESMICH.txt' => $this->liesmich($jahr, $tabellen)] as $name => $inhalt) {
            $zip->addFromString($name, $inhalt);
            $summen[$name] = hash('sha256', $inhalt);
        }
        $zip->addFromString('pruefsummen.sha256', implode("\n", array_map(fn (string $n, string $h): string => "{$h}  {$n}", array_keys($summen), $summen))."\n");
        $zip->close();

        return $pfad;
    }

    /** @return list<\stdClass> */
    private function zeilen(string $tabelle, ?string $bedingung, \stdClass $jahr): array
    {
        $werte = [];
        $sql = (string) preg_replace_callback('/:([jab])\b/', function (array $t) use ($jahr, &$werte): string {
            $werte[] = ['j' => $jahr->id, 'a' => $jahr->beginn, 'b' => $jahr->ende][$t[1]];

            return $t[1] === 'j' ? '?::bigint' : '?::date';
        }, $bedingung ?? 'true');

        return array_values(DB::select("select t.* from {$tabelle} t where {$sql} order by 1", $werte));
    }

    /** @return list<\stdClass> spalte, typ, pflicht, verweis, beschreibung; ohne Suchwerte */
    private function spalten(string $tabelle): array
    {
        return array_values(DB::select(
            "select a.attname as spalte, format_type(a.atttypid, a.atttypmod) as typ, a.attnotnull as pflicht, col_description(a.attrelid, a.attnum) as beschreibung,
                    (select c.confrelid::regclass::text from pg_constraint c where c.conrelid = a.attrelid and c.contype = 'f' and c.conkey = array[a.attnum] limit 1) as verweis
               from pg_attribute a where a.attrelid = to_regclass(?) and a.attnum > 0 and not a.attisdropped and a.attname not like '%suchwert' order by a.attnum", [$tabelle]));
    }

    private function verschluesselt(string $tabelle, string $spalte): bool
    {
        return array_key_exists($spalte, NeuVerschluesseln::SPALTEN[$tabelle] ?? []);
    }

    private static function name(string $tabelle, string $spalte): string
    {
        return array_key_exists($spalte, NeuVerschluesseln::SPALTEN[$tabelle] ?? []) ? (string) preg_replace('/_verschluesselt$/', '', $spalte) : $spalte;
    }

    /** @param  list<list<string>>  $zeilen */
    private static function csv(array $zeilen): string
    {
        $griff = fopen('php://temp', 'w+b') ?: throw new \RuntimeException('Kein Zwischenspeicher.');
        foreach ($zeilen as $z) {
            fputcsv($griff, array_map(Csv::feld(...), $z), ';', '"', '', "\r\n");
        }
        rewind($griff);

        return (string) stream_get_contents($griff);
    }

    /** @param  array<string, array{bedeutung: string, spalten: list<\stdClass>, zeilen: int}>  $tabellen */
    private function index(\stdClass $jahr, array $tabellen): string
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;
        $dom->appendChild((new \DOMImplementation)->createDocumentType('DataSet', '', 'gdpdu-01-09-2004.dtd'));
        $neu = function (\DOMElement $eltern, string $name, ?string $text = null) use ($dom): \DOMElement {
            $e = $dom->createElement($name);
            if ($text !== null) {
                $e->appendChild($dom->createTextNode($text));
            }
            $eltern->appendChild($e);

            return $e;
        };
        $wurzel = $dom->createElement('DataSet');
        $dom->appendChild($wurzel);
        $neu($wurzel, 'Version', '1.0');
        $lieferant = $neu($wurzel, 'DataSupplier');
        $neu($lieferant, 'Name', 'Fundus');
        $neu($lieferant, 'Location', '');
        $neu($lieferant, 'Comment', 'Geschäftsjahr '.$jahr->bezeichnung);
        $medium = $neu($wurzel, 'Media');
        $neu($medium, 'Name', 'Fundus '.$jahr->bezeichnung);
        foreach ($tabellen as $name => $t) {
            $tabelle = $neu($medium, 'Table');
            $neu($tabelle, 'URL', $name.'.csv');
            $neu($tabelle, 'Name', $name);
            $neu($tabelle, 'Description', $t['bedeutung']);
            $neu($tabelle, 'UTF8');
            $neu($tabelle, 'DecimalSymbol', '.');
            $neu($tabelle, 'DigitGroupingSymbol', ',');
            $bereich = $neu($tabelle, 'Range');
            $neu($bereich, 'From', '2');
            $form = $neu($tabelle, 'VariableLength');
            $neu($form, 'ColumnDelimiter', ';');
            $neu($form, 'RecordDelimiter', '&#13;&#10;');
            $neu($form, 'TextEncapsulator', '"');
            foreach ($t['spalten'] as $i => $s) {
                $spalte = $neu($form, $i === 0 && ! str_contains((string) $s->typ, 'range') ? 'VariablePrimaryKey' : 'VariableColumn');
                $neu($spalte, 'Name', self::name($name, (string) $s->spalte));
                if (preg_match('/^(bigint|integer)$/', (string) $s->typ) === 1) {
                    $neu($spalte, 'Numeric');
                } elseif (preg_match('/betrag|numeric/', (string) $s->typ) === 1) {
                    $neu($neu($spalte, 'Numeric'), 'Accuracy', '2');
                } elseif ($s->typ === 'date') {
                    $neu($neu($spalte, 'Date'), 'Format', 'YYYY-MM-DD');
                } else {
                    $neu($spalte, 'AlphaNumeric');
                }
            }
        }

        // Der Zeilentrenner steht in der Beschreibung als Zeichenverweis
        return str_replace('&amp;#13;&amp;#10;', '&#13;&#10;', (string) $dom->saveXML());
    }

    /** @param  array<string, array{bedeutung: string, spalten: list<\stdClass>, zeilen: int}>  $tabellen */
    private function liesmich(\stdClass $jahr, array $tabellen): string
    {
        return implode("\r\n", [
            "Steuerlich relevante Daten, Geschäftsjahr {$jahr->bezeichnung} ({$jahr->beginn} bis {$jahr->ende})",
            'Datenträgerüberlassung nach § 147 Abs. 6 AO, erzeugt mit Fundus.',
            '',
            'Je Tabelle eine CSV-Datei (UTF-8, Semikolon, erste Zeile Spaltennamen, Dezimalpunkt, Datum JJJJ-MM-TT).',
            'datenwoerterbuch.csv erklärt jede Spalte, index.xml beschreibt die Tabellen für Prüfprogramme.',
            'Zeiträume wie „[2026-01-01,)“: ab einschließlich, bis ausschließlich, leer = offen. IBAN im Klartext.',
            Csv::HINWEIS,
            'Die Belegdateien stehen im Kassenprüfungspaket desselben Jahres.',
            '',
            ...array_map(fn (string $n, array $t): string => str_pad($n, 32).str_pad((string) $t['zeilen'], 8, ' ', STR_PAD_LEFT).' Zeilen  '.$t['bedeutung'], array_keys($tabellen), $tabellen),
            '',
        ]);
    }
}
