<?php

declare(strict_types=1);

namespace App\Einrichtung;

/** Eine Regel der Einrichtung verhindert den Schritt; die Meldung ist für Menschen geschrieben. */
final class EinrichtungNichtMoeglich extends \DomainException {}
