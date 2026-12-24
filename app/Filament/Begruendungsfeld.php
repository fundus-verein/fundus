<?php

declare(strict_types=1);

namespace App\Filament;

use Filament\Forms\Components\Textarea;

/**
 * Pflichtfelder „Begründung“ und „Grund“, einmal gebaut (Analyse Dialoge 1.12.2026). Vorher stand jedes Feld einzeln
 * da, rund 40-mal mit leicht anderen Zeilenzahlen und Hinweisen.
 *
 *  - korrektur(): Begründung einer Korrektur oder eines Stornos (GoBD, Fachkonzept G10, 10.8). Sie steht im
 *    Änderungsprotokoll, darum ist sie Pflicht.
 *  - grund():     Grund einer Ablehnung, eines Verwerfens oder Widerrufs. Wer ihn sieht (Antragsteller im Portal,
 *    Mitglied per Mail), sagt der Hinweis des Dialogs.
 *  - kommentar(): freiwilliger Kommentar zu einem Vorgang (steht im Änderungsprotokoll), einzeilig (6.12.2026).
 *
 * Die Feldnamen bleiben, wie die Dienste sie erwarten (begruendung, grund, kommentar), damit kein Formular
 * seine Daten anders liefert als bisher.
 */
final class Begruendungsfeld
{
    public const string KORREKTUR = 'Pflicht bei einer Korrektur. Sie steht im Änderungsprotokoll.';

    public static function korrektur(?string $erlaeuterung = self::KORREKTUR, string $name = 'begruendung', string $label = 'Begründung'): Textarea
    {
        $feld = Textarea::make($name)->label($label)->required()->rows(2)->maxLength(2000);

        return $erlaeuterung === null ? $feld : $feld->erlaeuterung($erlaeuterung);
    }

    public static function grund(?string $erlaeuterung = null, string $name = 'grund', string $label = 'Grund'): Textarea
    {
        $feld = Textarea::make($name)->label($label)->required()->rows(2)->maxLength(2000);

        return $erlaeuterung === null ? $feld : $feld->erlaeuterung($erlaeuterung);
    }

    public static function kommentar(?string $erlaeuterung = null, string $name = 'kommentar', string $label = 'Kommentar (optional)'): Textarea
    {
        $feld = Textarea::make($name)->label($label)->rows(1)->maxLength(2000);

        return $erlaeuterung === null ? $feld : $feld->erlaeuterung($erlaeuterung);
    }
}
