<?php

declare(strict_types=1);

namespace App\Mitglieder;

/**
 * Status einer Mitgliedschaft (Fachkonzept 5.4.2, Lebenszyklus 6.2).
 *
 *   beantragt ─┬─▶ abgelehnt
 *              └─▶ aktiv ⇄ ruhend ──▶ beendet (Kündigung, Tod, Streichung, Ausschluss)
 *
 * „Abgelehnt“ und „beendet“ sind endgültig: Ein Wiedereintritt ist eine neue Mitgliedschaft.
 */
enum Status: string
{
    case Beantragt = 'beantragt';
    case Abgelehnt = 'abgelehnt';
    case Aktiv = 'aktiv';
    case Ruhend = 'ruhend';
    case Beendet = 'beendet';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Beantragt => 'beantragt',
            self::Abgelehnt => 'abgelehnt',
            self::Aktiv => 'aktiv',
            self::Ruhend => 'ruhend',
            self::Beendet => 'beendet',
        };
    }

    /** Laufend = zählt für „höchstens eine Mitgliedschaft je Partner zur selben Zeit“. */
    public function laufend(): bool
    {
        return in_array($this, [self::Beantragt, self::Aktiv, self::Ruhend], true);
    }

    /** Mitglied im Sinne der Satzung (Mitgliederzahl, Beitrag, Stimmrecht laut Mitgliedsart). */
    public function istMitglied(): bool
    {
        return in_array($this, [self::Aktiv, self::Ruhend], true);
    }

    /** Farbe für Filament-Badges */
    public function farbe(): string
    {
        return match ($this) {
            self::Beantragt => 'warning',
            self::Aktiv => 'success',
            self::Ruhend => 'gray',
            self::Abgelehnt, self::Beendet => 'danger',
        };
    }
}
