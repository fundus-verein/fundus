<?php

declare(strict_types=1);

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Standardschrift aller XLSX- und ODS-Dateien von Fundus (13.12.2026). Eine Tabelle enthält nur den Namen der
 * Schrift, nicht die Schrift selbst: Die Hausschrift Inter fehlt auf den meisten Rechnern. Arial gibt es überall, in
 * LibreOffice als maßgleiche Liberation Sans. Ohne diese Angabe schrieb PhpSpreadsheet Calibri, die unter Linux fehlt.
 */
final class Tabellenschrift
{
    public const NAME = 'Arial';

    public const GROESSE = 10;

    public static function setzen(Spreadsheet $mappe): Spreadsheet
    {
        $mappe->getDefaultStyle()->getFont()->setName(self::NAME)->setSize(self::GROESSE);

        return $mappe;
    }
}
