<?php

declare(strict_types=1);

namespace App\Zugang;

/** Ein Dienst lehnt ab, weil der fragenden Person das Recht fehlt (Rechtspruefung, Audit B-06). */
final class RechtFehlt extends \DomainException {}
