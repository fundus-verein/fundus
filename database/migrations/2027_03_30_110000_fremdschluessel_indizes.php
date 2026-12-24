<?php

declare(strict_types=1);

use App\Support\Datenbank\Fremdschluesselindizes;
use Illuminate\Database\Migrations\Migration;

/**
 * Indizes für alle Fremdschlüssel ohne Index, außer auf Benutzerkonten und Kataloge (Audit 20.11.2026, B-11; E-47,
 * 25.11.2026). Stand dieser Migration: rund 120 Indizes, vor allem
 * Verweise auf Partner, Dokument, Beschluss, Antrag, Projekt, Mandat und Mitgliedschaft. Welche Ziele ausgenommen sind
 * und warum, steht in App\Support\Datenbank\Fremdschluesselindizes; SchemaInvariantenTest hält die Regel für jede
 * spätere Migration fest.
 *
 * Keine neuen Tabellen, darum keine Änderung an Rechten (E-23) oder Protokoll.
 */
return new class extends Migration
{
    public function up(): void
    {
        Fremdschluesselindizes::anlegen();
    }
};
