<?php

declare(strict_types=1);

namespace App\Zugang;

/** Eine Regel der Rollenvergabe verhindert den Schritt; die Meldung ist für Menschen geschrieben. */
final class RollenvergabeNichtMoeglich extends \DomainException {}
