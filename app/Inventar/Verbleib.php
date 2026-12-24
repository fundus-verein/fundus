<?php

declare(strict_types=1);

namespace App\Inventar;

/**
 * Wo ein Inventargegenstand ist (Fachkonzept 10.15, Modell 5.4 „Inventargegenstand“).
 *
 *   in Nutzung ⇄ überlassen (Leihvertrag, z. B. an die Schule)
 *              ⇄ verliehen  (kurz, z. B. an ein Mitglied: „verliehen an … bis …“)
 *   └──▶ Abgang: ausgesondert, verkauft, verschenkt (endgültig, mit Begründung)
 */
enum Verbleib: string
{
    case InNutzung = 'in Nutzung';
    case Ueberlassen = 'überlassen';
    case Verliehen = 'verliehen';
    case Ausgesondert = 'ausgesondert';
    case Verkauft = 'verkauft';
    case Verschenkt = 'verschenkt';

    /** Der Gegenstand ist bei einem Partner und kommt zurück. */
    public function beimPartner(): bool
    {
        return $this === self::Ueberlassen || $this === self::Verliehen;
    }

    /** Der Gegenstand verlässt den Verein; danach gibt es keinen weiteren Zustand. */
    public function istAbgang(): bool
    {
        return in_array($this, [self::Ausgesondert, self::Verkauft, self::Verschenkt], true);
    }

    /** @return list<self> */
    public static function abgaenge(): array
    {
        return [self::Ausgesondert, self::Verkauft, self::Verschenkt];
    }

    public function farbe(): string
    {
        return match ($this) {
            self::InNutzung => 'gray',
            self::Ueberlassen, self::Verliehen => 'info',
            self::Ausgesondert, self::Verkauft, self::Verschenkt => 'danger',
        };
    }
}
