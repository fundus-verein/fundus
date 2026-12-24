<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eigenbeleg ohne Betrag (24.11.2026; Fachkonzept 10.6).
 *
 * Ein irrtümlich erfasster Kontoumsatz, der schon zu einer festgeschriebenen Buchung gehörte, lässt sich
 * nicht mehr löschen (E-30). Er wird mit einem Gegenumsatz auf 0 ausgeglichen und beide zusammen als
 * Geldtransfer gebucht. Festschreiben verlangt einen Beleg (I18); dafür gibt es einen Eigenbeleg, aber
 * über keinen Betrag: Es ist kein Geld geflossen.
 *
 * Bisher verlangte beleg_eigenbeleg einen Betrag. Jetzt darf er fehlen (leer = kein Geldfluss).
 * Unverändert gilt: Begründung und Aussteller sind Pflicht, und ein Beleg über 0,00 € bleibt verboten
 * (beleg_betrag_check), damit „leer“ eindeutig ist.
 *
 * Rechte (E-23) ändern sich nicht: Es kommt keine Tabelle dazu.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE beleg DROP CONSTRAINT beleg_eigenbeleg');
        DB::statement(<<<'SQL'
            ALTER TABLE beleg ADD CONSTRAINT beleg_eigenbeleg CHECK (
                (belegart = 'eigenbeleg') = (eigenbeleg_begruendung IS NOT NULL)
                AND (belegart <> 'eigenbeleg' OR (btrim(eigenbeleg_begruendung) <> '' AND btrim(coalesce(aussteller, '')) <> '')))
        SQL);
    }

    public function down(): void
    {
        // Scheitert, sobald es einen Eigenbeleg ohne Betrag gibt; das ist gewollt (keine stille Datenänderung)
        DB::statement('ALTER TABLE beleg DROP CONSTRAINT beleg_eigenbeleg');
        DB::statement(<<<'SQL'
            ALTER TABLE beleg ADD CONSTRAINT beleg_eigenbeleg CHECK (
                (belegart = 'eigenbeleg') = (eigenbeleg_begruendung IS NOT NULL)
                AND (belegart <> 'eigenbeleg' OR (btrim(eigenbeleg_begruendung) <> '' AND betrag IS NOT NULL
                                                  AND btrim(coalesce(aussteller, '')) <> '')))
        SQL);
    }
};
