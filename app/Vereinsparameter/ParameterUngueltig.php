<?php

declare(strict_types=1);

namespace App\Vereinsparameter;

/** Ein Parameterwert verletzt Typ, Leitplanke oder eine Regel aus Fachkonzept 5.12. */
final class ParameterUngueltig extends \DomainException {}
