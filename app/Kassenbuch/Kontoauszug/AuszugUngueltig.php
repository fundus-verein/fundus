<?php

declare(strict_types=1);

namespace App\Kassenbuch\Kontoauszug;

/** Die Datei lässt sich nicht als Kontoauszug lesen. Die Meldung ist für die Kasse gedacht. */
final class AuszugUngueltig extends \DomainException {}
