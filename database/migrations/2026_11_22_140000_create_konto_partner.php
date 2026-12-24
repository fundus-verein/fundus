<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Welcher Partner (Person) hinter einem Benutzerkonto steht (Fachkonzept 12.3; Entscheidung
 * 18.11.2026: Vorstandsmitglieder stimmen selbst mit eigenem Konto ab). Abstimmungen kennen
 * Stimmberechtigte als Partner aus der Gremienbesetzung; über diese Zuordnung findet Fundus das
 * Konto, mit dem jemand abstimmt, und umgekehrt.
 *
 * Zeitreihe mit Gültigkeit: Je Tag gehört ein Konto zu höchstens einem Partner und ein Partner zu
 * höchstens einem Konto. Pflege in Verwaltung › Benutzer (Recht „Benutzer verwalten“).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE konto_partner (
                id         bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                user_id    bigint    NOT NULL REFERENCES users (id),
                partner_id bigint    NOT NULL REFERENCES partner (id),
                gueltig    daterange NOT NULL,
                CONSTRAINT konto_partner_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT konto_partner_ein_partner_je_konto UNIQUE (user_id, gueltig WITHOUT OVERLAPS),
                CONSTRAINT konto_partner_ein_konto_je_partner UNIQUE (partner_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('konto_partner');
        Rechte::schreiben('konto_partner');
    }
};
