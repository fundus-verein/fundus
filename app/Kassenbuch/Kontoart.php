<?php

declare(strict_types=1);

namespace App\Kassenbuch;

/**
 * Art eines Geldkontos (Fachkonzept 5.4.11). Steht im Anker, ändert sich also nie.
 * Die Werte entsprechen der CHECK-Bedingung in der Tabelle geldkonto.
 */
enum Kontoart: string
{
    case Girokonto = 'Girokonto';
    case Tagesgeld = 'Tagesgeld';
    case Kuendigungsgeld = 'Kündigungsgeld';
    case Barkasse = 'Barkasse';
    case Zahlungsdienst = 'Zahlungsdienst';
    /** z. B. "Geld unterwegs" für Transfers über den Jahreswechsel (10.5) */
    case Verrechnungskonto = 'Verrechnungskonto';

    /** Ein Bestand unter 0 weist hier immer auf einen Erfassungsfehler hin (I48). */
    public function darfNegativSein(): bool
    {
        return $this !== self::Barkasse;
    }
}
