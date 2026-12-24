<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dritter Anrede-Wert „Person“ neben Frau und Herr (19.11.2026; Fachkonzept 5.4.1, 6.5).
 *
 * „Person“ ist eine bewusst neutrale Anrede: Das Anschriftfeld nennt keine Anrede, die Briefanrede lautet
 * „Guten Tag Vorname Nachname“ (wie bei leerer Anrede). Anders als „leer“ zeigt der Wert, dass die Anrede
 * festgelegt ist und nicht nur fehlt; danach lässt sich filtern. Der Altdatenimport trägt ihn ein, wenn sich
 * Frau oder Herr aus der Briefanrede nicht ableiten lässt.
 *
 * Nur die Prüfregel wird weiter; vorhandene Zeilen, Protokoll und Rechte ändern sich nicht.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE personenname DROP CONSTRAINT personenname_anrede_check');
        DB::statement("ALTER TABLE personenname ADD CONSTRAINT personenname_anrede_check CHECK (anrede IN ('Frau', 'Herr', 'Person'))");
    }
};
