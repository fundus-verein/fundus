<?php

declare(strict_types=1);

namespace App\Mitglieder;

/** Eine fachliche Regel verhindert den Schritt; die Meldung ist für Menschen geschrieben. */
final class MitgliedschaftNichtMoeglich extends \DomainException {}
