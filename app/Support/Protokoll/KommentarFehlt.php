<?php

declare(strict_types=1);

namespace App\Support\Protokoll;

/**
 * Eine Änderung braucht einen Kommentar, hat aber keinen: Korrektur oder Anonymisierung (G10) oder starke
 * Rückwirkung (Fachkonzept 3.8). Fachliche Ablehnung mit lesbarem Text; als DomainException zeigt die
 * Oberfläche sie als Meldung im offenen Dialog (MeldetRegelverstoesse), nicht als Fehlerseite.
 */
final class KommentarFehlt extends \DomainException {}
