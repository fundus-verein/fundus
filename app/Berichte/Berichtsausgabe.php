<?php

declare(strict_types=1);

namespace App\Berichte;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Kommunikation\Briefsatz;
use App\Kommunikation\Erscheinungsbild;
use App\Kommunikation\Typst;
use App\Partner\Darstellung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Support\Tabellenschrift;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Berichte ausgeben (Fachkonzept 10.14, 18.3): PDF zum Einreichen und Ablegen (PDF/A über Typst, E-14), XLSX oder
 * ODS zum Nachrechnen (echte Zahlen mit Zahlenformat), und jede Datei ins Exportprotokoll (bericht_export) mit
 * SHA-256. Auf Wunsch wird das PDF als Dokument abgelegt und liegt damit später unverändert vor (3.8 Regel 6).
 */
final class Berichtsausgabe
{
    public function __construct(private readonly Vereinsparameter $parameter) {}

    /**
     * Den Bericht als PDF/A setzen.
     *
     * @param  string  $markdown  Freitext vor den Tabellen (Jahresbericht), Markdown wie in Briefvorlagen
     */
    public function pdf(Bericht $bericht, string $heute, string $markdown = ''): string
    {
        return Typst::pdf('bericht.typ', [
            'titel' => $bericht->titel,
            'untertitel' => ($bericht->liste ? 'Stand ' : 'Zeitraum ').$bericht->zeitraum.' · erstellt am '.Darstellung::datum($heute),
            'verein' => (string) $this->parameter->wert('verein.name', $heute),
            'kopf' => Erscheinungsbild::daten($heute),
            'stand' => $bericht->titel.' · Stand '.Darstellung::datum($heute),
            'hinweise' => $bericht->hinweise,
            'bloecke' => trim($markdown) === '' ? [] : Briefsatz::bloecke($markdown, []),
            // Diagramme als SVG-Dateien neben daten.json (Typst liest nur im Laufordner)
            'diagramme' => array_map(fn (int $i, Diagramm $d): array => ['titel' => $d->titel(), 'datei' => "diagramm-{$i}.svg"],
                array_keys($bericht->diagramme), $bericht->diagramme),
            'quer' => $bericht->liste && self::quer($bericht->tabellen[0] ?? null),
            'tabellen' => array_map(fn (Tabelle $t): array => ($bericht->liste ? ['breiten' => self::breiten($t)] : []) + [
                'titel' => $t->titel,
                'spalten' => array_map(fn (array $s): string => $s[0], $t->spalten),
                'rechts' => array_map(fn (int $i): bool => $t->rechts($i), array_keys($t->spalten)),
                'zeilen' => $t->leer()
                    ? [array_pad(['keine Einträge'], count($t->spalten), '')]
                    : array_map(fn (int $z): array => array_map(fn (int $s): string => $bericht->liste ? self::trennbar($t->anzeigen($z, $s)) : $t->anzeigen($z, $s), array_keys($t->spalten)), array_keys($t->zeilen)),
                'fett' => $t->summenzeilen,
                'hinweis' => (string) $t->hinweis,
            ], $bericht->tabellen),
        ], [...Erscheinungsbild::dateien($heute),
            ...array_combine(array_map(fn (int $i): string => "diagramm-{$i}.svg", array_keys($bericht->diagramme)),
                array_map(fn (Diagramm $d): string => $d->svg(), $bericht->diagramme))]);
    }

    /**
     * Anteile der Spaltenbreiten einer Liste nach der Textlänge (90. Perzentil, damit ein Ausreißer nicht alles bestimmt),
     * mindestens so breit wie das längste Wort der Überschrift.
     *
     * @return list<float>
     */
    private static function breiten(Tabelle $t): array
    {
        $breiten = [];
        foreach ($t->spalten as $s => [$kopf]) {
            $laengen = array_map(fn (int $z): int => mb_strlen($t->anzeigen($z, $s)), array_keys($t->zeilen));
            sort($laengen);
            $typisch = $laengen === [] ? 0 : $laengen[(int) floor((count($laengen) - 1) * 0.9)];
            // Das längste nicht trennbare Wort muss hineinpassen, sonst liefe es in die Nachbarspalte
            $wort = 0;
            foreach ([$kopf, ...array_map(fn (int $z): string => self::trennbar($t->anzeigen($z, $s)), array_keys($t->zeilen))] as $text) {
                $wort = max($wort, ...array_map(mb_strlen(...), preg_split('/[\s\x{200B}]+/u', $text) ?: ['']));
            }
            $wort = min($wort, 24);
            $breiten[] = (float) max(5, $wort + 1, min($typisch + 1, 40));
        }

        return $breiten;
    }

    /** Querformat, wenn die Zeilen im Hochformat nicht hineinpassen */
    private static function quer(?Tabelle $t): bool
    {
        return $t !== null && array_sum(self::breiten($t)) > 95;
    }

    /** Lange Wörter (E-Mail-Adressen, Referenzen) dürfen an Trennzeichen umbrechen: unsichtbares Leerzeichen U+200B */
    private static function trennbar(string $text): string
    {
        return (string) preg_replace('/([@._\/-])(?=\S{3})/u', "$1\u{200B}", $text);
    }

    /**
     * Den Bericht als Tabellenkalkulation: ein Blatt, die Tabellen untereinander, Zahlen als Zahlen.
     *
     * @param  string  $format  xlsx oder ods
     */
    public function tabelle(Bericht $bericht, string $format, string $heute): string
    {
        return $this->mappe([$bericht], $format, $heute);
    }

    /**
     * Mehrere Berichte als Mappe, je Bericht ein Blatt (z. B. das Kassenprüfungspaket).
     *
     * @param  list<Bericht>  $berichte
     * @param  string  $format  xlsx oder ods
     */
    public function mappe(array $berichte, string $format, string $heute): string
    {
        if (! in_array($format, ['xlsx', 'ods'], true)) {
            throw new \InvalidArgumentException('Format muss xlsx oder ods sein.');
        }
        $mappe = Tabellenschrift::setzen(new Spreadsheet);
        $mappe->getProperties()->setTitle($berichte[0]->titel ?? 'Bericht')->setCreator('Fundus');
        $mappe->removeSheetByIndex(0);
        $namen = [];
        foreach ($berichte as $bericht) {
            $name = mb_substr(trim((string) preg_replace('/[\\\\\/?*\[\]:]/', ' ', $bericht->titel)), 0, 28);
            $basis = $name;
            for ($i = 2; in_array(mb_strtolower($name), $namen, true); $i++) {
                $name = $basis.' '.$i;
            }
            $namen[] = mb_strtolower($name);
            $this->blatt($mappe->createSheet()->setTitle($name), $bericht, $heute);
        }
        $mappe->setActiveSheetIndex(0);

        $datei = tempnam(sys_get_temp_dir(), 'bericht');
        try {
            IOFactory::createWriter($mappe, $format === 'xlsx' ? 'Xlsx' : 'Ods')->save($datei);

            return (string) file_get_contents($datei);
        } finally {
            @unlink($datei);
        }
    }

    private function blatt(Worksheet $blatt, Bericht $bericht, string $heute): void
    {
        $blatt->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);

        $r = 1;
        $blatt->setCellValue([1, $r], $bericht->titel);
        $blatt->getStyle([1, $r])->getFont()->setBold(true)->setSize(14);
        $r++;
        $blatt->setCellValue([1, $r], ($bericht->liste ? '' : 'Zeitraum ').$bericht->zeitraum.' · Stand '.Darstellung::datum($heute).' · '.(string) $this->parameter->wert('verein.name', $heute));
        $r += 2;
        foreach ($bericht->hinweise as $hinweis) {
            $blatt->setCellValue([1, $r], $hinweis);
            $blatt->getStyle([1, $r])->getFont()->getColor()->setRGB('B45309');
            $r++;
        }
        $breite = 1;
        foreach ($bericht->tabellen as $t) {
            $r++;
            $blatt->setCellValue([1, $r], $t->titel);
            $blatt->getStyle([1, $r])->getFont()->setBold(true)->setSize(12);
            $r++;
            foreach ($t->spalten as $i => [$kopf]) {
                // Als Text, damit eine Überschrift nie als Formel gilt
                $blatt->setCellValueExplicit([$i + 1, $r], $kopf, DataType::TYPE_STRING);
                $blatt->getStyle([$i + 1, $r])->getFont()->setBold(true);
                $blatt->getStyle([$i + 1, $r])->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN);
                if ($t->rechts($i)) {
                    $blatt->getStyle([$i + 1, $r])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }
            }
            $breite = max($breite, count($t->spalten));
            $kopfzeile = $r;
            $r++;
            if ($t->leer()) {
                $blatt->setCellValue([1, $r], 'keine Einträge');
                $r++;
            }
            foreach ($t->zeilen as $z => $zeile) {
                foreach ($zeile as $s => $wert) {
                    if ($wert === null || $wert === '') {
                        continue;
                    }
                    $art = $t->art($z, $s);
                    if ($art === Tabelle::TEXT) {
                        $blatt->setCellValueExplicit([$s + 1, $r], (string) $wert, DataType::TYPE_STRING);
                    } else {
                        $blatt->setCellValue([$s + 1, $r], $art === Tabelle::PROZENT ? (float) $wert / 100 : (float) $wert);
                        $blatt->getStyle([$s + 1, $r])->getNumberFormat()->setFormatCode(match ($art) {
                            Tabelle::EURO => '#,##0.00 "€";-#,##0.00 "€"',
                            Tabelle::PROZENT => '0.0 %',
                            Tabelle::DEZIMAL => '#,##0.0',
                            default => '#,##0',
                        });
                    }
                    if (in_array($z, $t->summenzeilen, true)) {
                        $blatt->getStyle([$s + 1, $r])->getFont()->setBold(true);
                    }
                }
                $r++;
            }
            // Suchfilter auf der Überschriftenzeile (25.11.2026); ein Blatt kann nur einen haben. Summenzeilen gehören nicht dazu.
            $letzte = $kopfzeile + count($t->zeilen) - count($t->summenzeilen);
            if (count($bericht->tabellen) === 1 && $letzte > $kopfzeile) {
                $blatt->setAutoFilter([1, $kopfzeile, count($t->spalten), $letzte]);
                $blatt->freezePane([1, $kopfzeile + 1]);
            }
            if ($t->hinweis !== null) {
                $blatt->setCellValue([1, $r], $t->hinweis);
                $blatt->getStyle([1, $r])->getFont()->setItalic(true)->setSize(9);
                $r++;
            }
        }
        $this->logoSetzen($blatt, $breite, $heute);
        $blatt->getColumnDimension('A')->setWidth(48);
        for ($i = 2; $i <= $breite; $i++) {
            $blatt->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth(16);
        }
    }

    /** Vereinslogo oben rechts, wie in Mails und PDF; ohne Logo bleibt der Kopf schlicht */
    private function logoSetzen(Worksheet $blatt, int $breite, string $heute): void
    {
        $logo = Erscheinungsbild::mailLogo($heute);
        $bild = $logo === null ? false : @imagecreatefromstring($logo['inhalt']);
        if ($bild === false) {
            return;
        }
        imagealphablending($bild, false);
        imagesavealpha($bild, true);
        $zeichnung = new MemoryDrawing;
        $zeichnung->setName('Vereinslogo')->setDescription('Vereinslogo');
        $zeichnung->setImageResource($bild);
        $zeichnung->setRenderingFunction(MemoryDrawing::RENDERING_PNG);
        $zeichnung->setMimeType(MemoryDrawing::MIMETYPE_PNG);
        $zeichnung->setHeight(40);
        $zeichnung->setCoordinates(Coordinate::stringFromColumnIndex(max(2, $breite)).'1');
        $zeichnung->setWorksheet($blatt);
    }

    /**
     * Eine erzeugte Datei ins Exportprotokoll schreiben (10.14: jeder Bericht ist ein protokollierter Exportvorgang).
     *
     * @return int ID des Eintrags
     */
    public function protokollieren(string $art, string $zeitraum, string $format, string $dateiname, string $inhalt, ?int $dokumentId = null): int
    {
        return DB::transaction(function () use ($art, $zeitraum, $format, $dateiname, $inhalt, $dokumentId): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Bericht exportieren', bezug: "bericht:{$art}:{$zeitraum}");

            return (int) DB::table('bericht_export')->insertGetId([
                'art' => $art,
                'zeitraum' => $zeitraum,
                'format' => $format,
                'dateiname' => $dateiname,
                'groesse' => strlen($inhalt),
                'sha256' => hash('sha256', $inhalt),
                'dokument_id' => $dokumentId,
                'erstellt_von' => Auth::id() ?? throw new \LogicException('Berichte exportiert nur eine angemeldete Person.'),
            ]);
        });
    }

    /**
     * Das PDF eines Berichts als Dokument ablegen und protokollieren.
     *
     * @param  string  $dokumentklasse  finanzbericht oder jahresbericht
     * @return int ID des Dokuments
     */
    public function ablegen(Bericht $bericht, string $pdf, string $dokumentklasse, string $heute): int
    {
        $datei = tempnam(sys_get_temp_dir(), 'bericht');
        file_put_contents($datei, $pdf);
        try {
            $dateiname = $bericht->dateiname().'.pdf';
            $id = app(Dokumente::class)->ablegen($datei, $dateiname, $bericht->titel.' (Stand '.Darstellung::datum($heute).')',
                Eingangsweg::System, $heute, $dokumentklasse);
            $this->protokollieren($bericht->art, $bericht->zeitraum, 'pdf', $dateiname, $pdf, $id);

            return $id;
        } finally {
            @unlink($datei);
        }
    }
}
