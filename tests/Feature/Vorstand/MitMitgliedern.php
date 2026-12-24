<?php

declare(strict_types=1);

namespace Tests\Feature\Vorstand;

use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;

/**
 * Hilfe für Tests mit Ämtern: Ein Amt hat nur, wer Mitglied ist (18.11.2026). Diese Personen
 * sind ab 2000 aktive Mitglieder.
 */
trait MitMitgliedern
{
    private ?int $testMitgliedsart = null;

    protected function mitglied(int $partnerId, string $ab = '2000-01-01'): int
    {
        $this->testMitgliedsart ??= app(Mitgliedsarten::class)->anlegen('2000-01-01', 'Amtstest-Art', true, true);
        app(Mitgliederverwaltung::class)->aufnehmen($partnerId, $ab, $this->testMitgliedsart);

        return $partnerId;
    }

    /** Neue Person, die Mitglied ist */
    protected function mitgliedAnlegen(string $vorname, string $nachname): int
    {
        return $this->mitglied(app(Partnerverwaltung::class)->personAnlegen('2000-01-01', ['vorname' => $vorname, 'nachname' => $nachname]));
    }
}
