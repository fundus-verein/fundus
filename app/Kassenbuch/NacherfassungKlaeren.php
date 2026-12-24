<?php

declare(strict_types=1);

namespace App\Kassenbuch;

/** Ein Beleg der Nacherfassung lässt sich so nicht buchen und kommt auf die Klärungsliste. */
final class NacherfassungKlaeren extends \DomainException {}
