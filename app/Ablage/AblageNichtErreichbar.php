<?php

declare(strict_types=1);

namespace App\Ablage;

/** Das Ablageziel antwortet nicht oder weist den Zugriff ab (Netz, Anmeldung, Rechte). */
final class AblageNichtErreichbar extends \RuntimeException {}
