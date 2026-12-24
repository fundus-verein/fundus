<?php

declare(strict_types=1);

namespace App\Rechnungen;

use App\Support\Anzeige;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** GiroCode (EPC-QR) für Überweisungen (Fachkonzept 7.9). */
final class Girocodeerzeugung
{
    /** Am Ende des Verwendungszwecks auf Briefen (25.11.2026): so zählt die Statistik Zahlungen über den Code */
    public const string KENNZEICHEN = 'via QR';

    public static function inhalt(string $empfaenger, string $iban, string $betrag, string $zweck): string
    {
        return implode("\n", ['BCD', '002', '1', 'SCT', '', mb_substr($empfaenger, 0, 70), $iban, 'EUR'.$betrag, '', '', mb_substr($zweck, 0, 140)]);
    }

    public static function svg(string $inhalt): string
    {
        // EPC069-12 verlangt Fehlerkorrektur M
        return (new Writer(new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd)))->writeString($inhalt, 'UTF-8', ErrorCorrectionLevel::M());
    }

    /** Als PNG für E-Mails: Viele Mailprogramme zeigen kein SVG */
    public static function png(string $inhalt): string
    {
        return new Writer(new GDLibRenderer(280, 4))->writeString($inhalt, 'UTF-8', ErrorCorrectionLevel::M());
    }

    /**
     * Block für eine E-Mail: der Code als eingebettetes Bild (Mailanhaenge) und dieselben Angaben als Text, weil sich ein Code auf
     * dem eigenen Bildschirm am Handy nicht scannen lässt (25.11.2026).
     *
     * @return array{html: string, text: string}
     */
    public static function mailblock(string $inhalt): array
    {
        $teile = explode("\n", $inhalt);
        $angaben = [
            'Empfänger' => $teile[5] ?? '', 'IBAN' => trim(chunk_split($teile[6] ?? '', 4, ' ')),
            'Betrag' => Anzeige::euro(substr($teile[7] ?? 'EUR0.00', 3)), 'Verwendungszweck' => trim(str_replace(self::KENNZEICHEN, '', $teile[10] ?? '')),
        ];
        $zeilen = '';
        foreach ($angaben as $was => $wert) {
            $zeilen .= e($was).': <strong>'.e($wert).'</strong><br>';
        }
        $bild = '<img src="cid:'.self::bildname($inhalt).'" data-girocode="'.base64_encode($inhalt).'" alt="GiroCode für die Überweisung" width="140" height="140" border="0">';

        return [
            'html' => '<table role="presentation" width="100%" cellpadding="8" cellspacing="0" border="0"><tr><td width="156" valign="top">'.$bild.'</td>'
                .'<td valign="middle"><strong>Beitrag überweisen</strong><br>'.$zeilen.'Mit der Banking-App scannen, dann ist alles schon ausgefüllt.</td></tr></table>',
            'text' => "\nBeitrag überweisen\n".implode("\n", array_map(fn (string $was, string $wert): string => $was.': '.$wert, array_keys($angaben), $angaben))."\n",
        ];
    }

    /** Name des eingebetteten Bildes; hängt am Inhalt, damit gleiche Mails gleich aussehen */
    public static function bildname(string $inhalt): string
    {
        return 'girocode-'.substr(hash('sha256', $inhalt), 0, 12).'.png';
    }
}
