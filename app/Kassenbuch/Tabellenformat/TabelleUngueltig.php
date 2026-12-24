<?php

declare(strict_types=1);

namespace App\Kassenbuch\Tabellenformat;

/** Die Datei ist nicht im Kassenbuch-Tabellenformat (Blatt, Spalte oder Formatversion fehlt). */
final class TabelleUngueltig extends \RuntimeException {}
