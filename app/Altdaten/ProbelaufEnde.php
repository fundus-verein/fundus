<?php

declare(strict_types=1);

namespace App\Altdaten;

/** Beendet die Transaktion des Probelaufs, damit alles zurückgerollt wird (kein Fehler). */
final class ProbelaufEnde extends \RuntimeException {}
