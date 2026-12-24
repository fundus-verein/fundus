<?php

declare(strict_types=1);

namespace App\Freigaben;

use App\Einrichtung\Betriebsphase;
use App\Vereinsparameter\Vereinsparameter;

/**
 * Entscheidet je Aktion und Stichtag, ob eine zweite Person freigeben muss (Fachkonzept 4.2, I63, I64).
 *
 * Fest im Code (nicht abschaltbar, 5.12 „Was fest bleibt“):
 *  - Wo eine Freigabe verlangt wird, müssen auslösende und freigebende Person verschieden sein (I63).
 *  - Wo sie abgeschaltet ist, gibt es die Nachkontrolle (I64).
 *  - Eine Rolle für die eigene Person bestätigt immer eine zweite Person (I65).
 *
 * In der Einrichtung (Betriebsphase, E-38) ruhen alle Zweitfreigaben: Der Administrator richtet allein ein, die
 * Vorgänge tragen „ohne Zweitfreigabe“, und der Vorstand nimmt den Einrichtungsstand ab. Nur die Regel I65 für
 * eigene Rollen bleibt (Rollenvergabe). Nach der Abnahme gelten die eingestellten Freigaben.
 *
 * Genutzt von allen Aktionen aus Freigabeaktion außer Export mit Bankdaten und Komplett-Export: Exporte brauchen
 * keine zweite Person, jeder steht im Zugriffsprotokoll (25.11. und 6.12.2026).
 */
final class Freigaben
{
    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Betriebsphase $betriebsphase,
    ) {}

    public function verlangt(Freigabeaktion $aktion, string|\DateTimeInterface $stichtag): bool
    {
        if ($this->betriebsphase->inEinrichtung()) {
            return false;
        }

        return (bool) $this->parameter->wert($aktion->parameter(), $stichtag);
    }

    /** I63: Freigeben darf nur, wer den Vorgang nicht selbst ausgelöst hat. */
    public function darfFreigeben(int $ausloeserId, int $freigeberId): bool
    {
        return $ausloeserId !== $freigeberId;
    }
}
