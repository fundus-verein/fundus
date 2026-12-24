<?php

declare(strict_types=1);

namespace App\Partner;

/** Eine fachliche Regel verhindert die Änderung; die Meldung ist für Menschen geschrieben. */
final class PartnerNichtMoeglich extends \DomainException {}
