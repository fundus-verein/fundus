<?php

declare(strict_types=1);

namespace App\Kassenbuch\Tabellenformat;

use App\Support\Tabellenschrift;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Schreibt Kassenbuchdaten im Kassenbuch-Tabellenformat (Fachkonzept 18.3) als XLSX oder ODS.
 *
 * Aufbau (Formatversion 1, Datenwörterbuch: docs/technik/kassenbuch-tabellenformat.md):
 *  - Blatt "Buchungen": eine Zeile je Buchung bzw. Aufteilungsposten, Spalten aus
 *    Tabellenformat::SPALTEN. Auswahllisten für Geldkonto, Kategorie, Sphäre und
 *    Aufteilungsschlüssel; Datum muss im Geschäftsjahr liegen; Betrag als Zahl.
 *  - Blatt "Info": Verein, Zeitraum, Erzeugung, Formatversion, Belegnummern und die Bestände
 *    je Geldkonto. End- und Gesamtbestand rechnet die Tabelle selbst (Formeln), so dass auch die
 *    in Excel weitergeführte Vorlage immer aktuelle Bestände zeigt.
 *  - Blatt "Listen": die gültigen Werte für die Auswahllisten, schreibgeschützt.
 *
 * Die Auswahllisten warnen bei fremden Werten nur, statt sie zu verbieten: Das Fachkonzept
 * (10.8) erlaubt in der Übergangszeit, einen neuen Wert vorerst frei einzutragen. Solche Werte
 * werden beim Einlesen über die Zuordnung alt → neu aufgelöst.
 */
final class KassenbuchTabelle
{
    /** So viele leere Zeilen bekommen Auswahllisten und Prüfungen (reicht für ein Jahr). */
    public const int LEERE_ZEILEN = 3000;

    private const string FORMAT_DATUM = 'DD.MM.YYYY';

    private const string FORMAT_BETRAG = '#,##0.00;[Red]-#,##0.00';

    /**
     * Die Zahl der leeren Zeilen ist nur für Tests einstellbar: Formate und Prüfungen für 3000 Zeilen
     * kosten beim Schreiben und Lesen je Datei rund eine Sekunde (ODS beim Laden über zwei). Die
     * Anwendung nimmt immer LEERE_ZEILEN; ein Test je Format prüft die volle Größe.
     */
    public function __construct(private readonly int $leereZeilen = self::LEERE_ZEILEN) {}

    public function erzeugen(Kassenbuchdaten $daten): Spreadsheet
    {
        $mappe = Tabellenschrift::setzen(new Spreadsheet);
        $mappe->getProperties()
            ->setCreator('Fundus')
            ->setTitle("Kassenbuch {$daten->geschaeftsjahr}")
            ->setSubject($daten->verein)
            ->setCustomProperty('Fundus-Formatversion', Tabellenformat::VERSION);

        $buchungen = $mappe->getActiveSheet()->setTitle(Tabellenformat::BLATT_BUCHUNGEN);
        $info = $mappe->createSheet()->setTitle(Tabellenformat::BLATT_INFO);
        $listen = $mappe->createSheet()->setTitle(Tabellenformat::BLATT_LISTEN);

        // Listen zuerst: Die Auswahllisten in "Buchungen" verweisen auf ihre Bereiche.
        $this->listen($mappe, $listen, $daten);
        $this->buchungen($buchungen, $daten);
        $this->info($info, $daten);

        $mappe->setActiveSheetIndex(0);

        return $mappe;
    }

    /** @param  'xlsx'|'ods'  $format */
    public function speichern(Kassenbuchdaten $daten, string $pfad, string $format): void
    {
        $mappe = $this->erzeugen($daten);
        IOFactory::createWriter($mappe, $format === 'ods' ? 'Ods' : 'Xlsx')->save($pfad);
        $mappe->disconnectWorksheets();

        // Der ODS-Schreiber von PhpSpreadsheet kennt keine Datenprüfungen; sie werden
        // nachträglich in die Datei eingesetzt (siehe OdsPruefungen).
        if ($format === 'ods') {
            new OdsPruefungen()->einsetzen($pfad, Tabellenformat::BLATT_BUCHUNGEN, $this->pruefungen($daten), $this->letzteZeile($daten));
        }
    }

    /**
     * Die Prüfregeln der Spalten im Blatt "Buchungen", an EINER Stelle für XLSX und ODS.
     *
     * @return array<string, array{art: 'liste'|'datum'|'betrag', liste?: string, von?: float, bis?: float, titel: string, text: string, nurWarnung: bool}>
     */
    public function pruefungen(Kassenbuchdaten $daten): array
    {
        $regeln = [];
        foreach (Tabellenformat::SPALTEN as $schluessel => $spalte) {
            if (isset($spalte['liste'])) {
                $regeln[$schluessel] = [
                    'art' => 'liste',
                    'liste' => $spalte['liste'],
                    'titel' => "{$spalte['titel']} nicht in der Liste",
                    'text' => 'Dieser Wert ist Fundus nicht bekannt. Du kannst ihn trotzdem eintragen; beim Einlesen wird er einem bekannten Wert zugeordnet oder landet in der Klärungsliste.',
                    // nur warnen: In der Übergangszeit darf ein neuer Wert vorerst frei eingetragen werden (10.8)
                    'nurWarnung' => true,
                ];
            } elseif ($spalte['typ'] === 'datum') {
                $regeln[$schluessel] = [
                    'art' => 'datum',
                    'von' => (float) Date::PHPToExcel(new \DateTimeImmutable($daten->beginn)),
                    'bis' => (float) Date::PHPToExcel(new \DateTimeImmutable($daten->ende)),
                    'titel' => 'Datum außerhalb des Geschäftsjahres',
                    'text' => "Das Buchungsdatum muss zwischen {$this->datum($daten->beginn)} und {$this->datum($daten->ende)} liegen.",
                    'nurWarnung' => false,
                ];
            } elseif ($spalte['typ'] === 'betrag') {
                $regeln[$schluessel] = [
                    'art' => 'betrag',
                    'von' => -999999999.99,
                    'bis' => 999999999.99,
                    'titel' => 'Kein Betrag',
                    'text' => 'Bitte einen Betrag in Euro eintragen: Einnahme positiv, Ausgabe negativ.',
                    'nurWarnung' => false,
                ];
            }
        }

        return $regeln;
    }

    private function buchungen(Worksheet $blatt, Kassenbuchdaten $daten): void
    {
        $spalten = Tabellenformat::SPALTEN;
        $letzte = Tabellenformat::buchstabe(array_key_last($spalten));

        // Kopfzeile
        $nr = 0;
        foreach ($spalten as $spalte) {
            $blatt->setCellValue(chr(ord('A') + $nr++).'1', $spalte['titel']);
        }
        $blatt->getStyle("A1:{$letzte}1")->getFont()->setBold(true);
        $blatt->freezePane('A2');
        $blatt->setAutoFilter("A1:{$letzte}1");
        // Druck: quer, alle Spalten auf einer Seitenbreite, Kopfzeile auf jeder Seite
        $blatt->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd(1, 1);

        // Vorhandene Buchungen (beim Export; die Vorlage hat keine)
        $zeile = 2;
        foreach ($daten->buchungen as $buchung) {
            foreach ($spalten as $schluessel => $spalte) {
                $this->wert($blatt, Tabellenformat::buchstabe($schluessel).$zeile, $spalte['typ'], $buchung[$schluessel] ?? null);
            }
            $zeile++;
        }

        // Formate und Prüfungen für alle Zeilen, auch die leeren zum Weiterführen
        $bis = $this->letzteZeile($daten);
        $regeln = $this->pruefungen($daten);
        foreach ($spalten as $schluessel => $spalte) {
            $b = Tabellenformat::buchstabe($schluessel);
            $bereich = "{$b}2:{$b}{$bis}";

            $blatt->getStyle($bereich)->getNumberFormat()->setFormatCode(match ($spalte['typ']) {
                'datum' => self::FORMAT_DATUM,
                'betrag' => self::FORMAT_BETRAG,
                'text' => '@',
            });
            if (isset($regeln[$schluessel])) {
                $blatt->setDataValidation($bereich, $this->datenpruefung($regeln[$schluessel]));
            }

            $blatt->getColumnDimension($b)->setWidth(match ($schluessel) {
                'verwendungszweck', 'bemerkung' => 40,
                'kategorie', 'gegenseite', 'aufteilungsschluessel' => 28,
                'sphaere' => 30,
                default => 16,
            });
        }
    }

    /** Bis zu dieser Zeile gelten Formate und Prüfungen im Blatt "Buchungen". */
    public function letzteZeile(Kassenbuchdaten $daten): int
    {
        return 1 + count($daten->buchungen) + $this->leereZeilen;
    }

    /** @param  array{art: 'liste'|'datum'|'betrag', liste?: string, von?: float, bis?: float, titel: string, text: string, nurWarnung: bool}  $regel */
    private function datenpruefung(array $regel): DataValidation
    {
        $pruefung = (new DataValidation)
            ->setType(match ($regel['art']) {
                'liste' => DataValidation::TYPE_LIST,
                'datum' => DataValidation::TYPE_DATE,
                'betrag' => DataValidation::TYPE_DECIMAL,
            })
            ->setErrorStyle($regel['nurWarnung'] ? DataValidation::STYLE_WARNING : DataValidation::STYLE_STOP)
            ->setAllowBlank(true)
            ->setShowErrorMessage(true)
            ->setErrorTitle($regel['titel'])
            ->setError($regel['text']);

        if ($regel['art'] === 'liste') {
            return $pruefung->setShowDropDown(true)->setFormula1($regel['liste'] ?? '');
        }

        return $pruefung
            ->setOperator(DataValidation::OPERATOR_BETWEEN)
            ->setFormula1((string) ($regel['von'] ?? 0))
            ->setFormula2((string) ($regel['bis'] ?? 0));
    }

    private function info(Worksheet $blatt, Kassenbuchdaten $daten): void
    {
        $blatt->setCellValue('A1', "Kassenbuch {$daten->geschaeftsjahr}");
        $blatt->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        // Feste Beschriftungen in Spalte A: Das Einlesen sucht die Werte über diese Texte.
        $angaben = [
            'Verein' => $daten->verein,
            'Geschäftsjahr' => $daten->geschaeftsjahr,
            'Zeitraum' => "{$this->datum($daten->beginn)} bis {$this->datum($daten->ende)}",
            'Art' => $daten->istVorlage() ? 'Leere Vorlage' : 'Kassenbuch-Export',
            'Erzeugt am' => $daten->erzeugtAm->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('d.m.Y H:i'),
            'Formatversion' => (string) Tabellenformat::VERSION,
            'Belegnummernformat' => $daten->belegnummerFormat,
            'Nächste Belegnummer' => $daten->naechsteBelegnummer,
        ];
        $zeile = 3;
        foreach ($angaben as $beschriftung => $wert) {
            $blatt->setCellValue("A{$zeile}", $beschriftung);
            $blatt->getCell("B{$zeile}")->setValueExplicit($wert, DataType::TYPE_STRING);
            $zeile++;
        }
        $blatt->getStyle('A3:A'.($zeile - 1))->getFont()->setBold(true);

        // Bestände je Geldkonto: Anfang erfasst, Rest als Formel über das Blatt "Buchungen"
        $zeile++;
        $kopf = $zeile;
        foreach (['Geldkonto', 'Kontoart', 'Anfangsbestand', 'Summe Buchungen', 'Endbestand'] as $i => $titel) {
            $blatt->setCellValue(chr(ord('A') + $i).$zeile, $titel);
        }
        $blatt->getStyle("A{$zeile}:E{$zeile}")->getFont()->setBold(true);

        $b = Tabellenformat::BLATT_BUCHUNGEN;
        $konto = Tabellenformat::buchstabe('geldkonto');
        $betrag = Tabellenformat::buchstabe('betrag');
        foreach ($daten->geldkonten as $geldkonto) {
            $zeile++;
            $blatt->getCell("A{$zeile}")->setValueExplicit($geldkonto['bezeichnung'], DataType::TYPE_STRING);
            $blatt->setCellValue("B{$zeile}", $geldkonto['kontoart']);
            if ($geldkonto['anfangsbestand'] !== null) {
                $blatt->getCell("C{$zeile}")->setValueExplicit($geldkonto['anfangsbestand'], DataType::TYPE_NUMERIC);
            }
            $blatt->setCellValue("D{$zeile}", "=SUMIFS({$b}!\${$betrag}:\${$betrag},{$b}!\${$konto}:\${$konto},A{$zeile})");
            $blatt->setCellValue("E{$zeile}", "=C{$zeile}+D{$zeile}");
        }
        $erste = $kopf + 1;
        $zeile++;
        $blatt->setCellValue("A{$zeile}", 'Gesamtvermögen');
        foreach (['C', 'D', 'E'] as $s) {
            $blatt->setCellValue("{$s}{$zeile}", $zeile > $erste ? "=SUM({$s}{$erste}:{$s}".($zeile - 1).')' : '=0');
        }
        $blatt->getStyle("A{$zeile}:E{$zeile}")->getFont()->setBold(true);
        $blatt->getStyle("C{$erste}:E{$zeile}")->getNumberFormat()->setFormatCode(self::FORMAT_BETRAG);

        // Hinweise für die Arbeit mit der Tabelle
        $zeile += 2;
        foreach ([
            'Hinweise',
            'Eine Zeile je Zahlung. Einnahmen positiv, Ausgaben negativ.',
            'Wird eine Zahlung auf mehrere Kategorien oder Sphären aufgeteilt: je Teil eine Zeile mit derselben Belegnummer.',
            'Geldtransfer zwischen eigenen Konten: zwei Zeilen (Abgang und Zugang), Sphäre „Neutral (Geldtransfer)“, keine Kategorie.',
            'Ein fehlender Anfangsbestand ist noch nicht erfasst; er wird vor dem Einlesen nachgetragen.',
            'Die Spalten und ihre Bedeutung beschreibt das Datenwörterbuch (Fundus-Doku: Kassenbuch-Tabellenformat).',
        ] as $i => $text) {
            $blatt->setCellValue("A{$zeile}", $text);
            if ($i === 0) {
                $blatt->getStyle("A{$zeile}")->getFont()->setBold(true);
            }
            $zeile++;
        }

        $blatt->getColumnDimension('A')->setWidth(24);
        $blatt->getColumnDimension('B')->setWidth(36);
        foreach (['C', 'D', 'E'] as $s) {
            $blatt->getColumnDimension($s)->setWidth(18);
        }
    }

    /**
     * Blatt "Listen": je Liste ein Abschnitt. Ganz links steht die Auswahl (jeder Name einmal),
     * auf die der benannte Bereich zeigt; rechts daneben die Einzelheiten mit Gültigkeit.
     * Spalten: Geldkonten A (Einzelheiten B-C), Kategorien E (F-J), Sphären L (M-N),
     * Aufteilungsschlüssel P (Q-T).
     */
    private function listen(Spreadsheet $mappe, Worksheet $blatt, Kassenbuchdaten $daten): void
    {
        $this->abschnitt($mappe, $blatt, 'A', Tabellenformat::LISTE_GELDKONTEN, 'Geldkonten',
            ['Kontoart'],
            array_map(fn (array $k): array => [$k['bezeichnung'], $k['kontoart']], $daten->geldkonten));

        $this->abschnitt($mappe, $blatt, 'E', Tabellenformat::LISTE_KATEGORIEN, 'Kategorien',
            ['Richtung', 'Vorschlag', 'gilt ab', 'gilt bis'],
            array_map(fn (array $k): array => [$k['bezeichnung'], $k['richtung'], $k['vorschlag'], $this->datum($k['ab']), $k['bis'] === null ? '' : $this->datum($k['bis'])], $daten->kategorien));

        $this->abschnitt($mappe, $blatt, 'L', Tabellenformat::LISTE_SPHAEREN, 'Sphären',
            ['Art'],
            array_map(fn (array $s): array => [$s['bezeichnung'], $s['steuerlich'] ? 'steuerliche Sphäre' : 'technisches Kennzeichen'], $daten->sphaeren));

        $this->abschnitt($mappe, $blatt, 'P', Tabellenformat::LISTE_SCHLUESSEL, 'Aufteilungsschlüssel',
            ['Anteile', 'gilt ab', 'gilt bis'],
            array_map(fn (array $s): array => [$s['bezeichnung'], $s['anteile'], $this->datum($s['ab']), $s['bis'] === null ? '' : $this->datum($s['bis'])], $daten->aufteilungsschluessel));

        $blatt->getStyle('A1:T1')->getFont()->setBold(true);
        // Schreibschutz ohne Kennwort: verhindert versehentliches Ändern, lässt sich aber aufheben.
        $blatt->getProtection()->setSheet(true);
    }

    /**
     * @param  list<string>  $einzelheiten  Überschriften der Detailspalten
     * @param  list<list<string>>  $zeilen  je Zeile: Bezeichnung, dann die Einzelheiten
     */
    private function abschnitt(Spreadsheet $mappe, Worksheet $blatt, string $start, string $name, string $titel, array $einzelheiten, array $zeilen): void
    {
        // Spalte $start: Auswahl, jeder Name einmal
        $auswahl = array_values(array_unique(array_map(fn (array $z): string => $z[0], $zeilen)));
        $blatt->setCellValue("{$start}1", $titel);
        foreach ($auswahl as $i => $text) {
            $blatt->getCell($start.($i + 2))->setValueExplicit($text, DataType::TYPE_STRING);
        }
        $ende = max(2, count($auswahl) + 1);
        $mappe->addNamedRange(new NamedRange($name, $blatt, "\${$start}\$2:\${$start}\${$ende}"));
        $blatt->getColumnDimension($start)->setWidth(32);

        // Rechts daneben: Einzelheiten (Bezeichnung wiederholt, falls ein Name mehrere Zeiträume hat)
        $spalte = chr(ord($start) + 1);
        foreach (['Bezeichnung', ...$einzelheiten] as $i => $ueberschrift) {
            $blatt->setCellValue(chr(ord($spalte) + $i).'1', $ueberschrift);
        }
        foreach ($zeilen as $r => $zeile) {
            foreach ($zeile as $i => $wert) {
                $blatt->getCell(chr(ord($spalte) + $i).($r + 2))->setValueExplicit($wert, DataType::TYPE_STRING);
            }
        }
    }

    private function wert(Worksheet $blatt, string $zelle, string $typ, ?string $wert): void
    {
        if ($wert === null || $wert === '') {
            return;
        }
        match ($typ) {
            'datum' => $blatt->setCellValue($zelle, Date::PHPToExcel(new \DateTimeImmutable($wert))),
            'betrag' => $blatt->getCell($zelle)->setValueExplicit($wert, DataType::TYPE_NUMERIC),
            default => $blatt->getCell($zelle)->setValueExplicit($wert, DataType::TYPE_STRING),
        };
    }

    private function datum(string $iso): string
    {
        return (new \DateTimeImmutable($iso))->format('d.m.Y');
    }
}
