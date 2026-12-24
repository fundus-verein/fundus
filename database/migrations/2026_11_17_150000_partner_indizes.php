<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Indizes auf partner_id der Partner-Anker anschrift, email_adresse und telefonnummer.
 *
 * PostgreSQL legt für einen Fremdschlüssel keinen Index an, nur für Primärschlüssel und
 * UNIQUE. Die Partnerliste und die Suche (App\Models\Partner) holen je Partner Ort und
 * E-Mail über genau diese Spalte; ohne Index liest jede Zeile der Liste die ganze Tabelle.
 * Bei den Zustandstabellen ist das schon abgedeckt: Ihre Sperre gegen Überschneidungen
 * (UNIQUE (…_id, gueltig WITHOUT OVERLAPS)) ist selbst ein GiST-Index mit dem Anker vorn.
 *
 * Messung und Abwägung (welche Fremdschlüssel bewusst keinen Index bekommen):
 * docs/technik/datenmodell.md, Abschnitt „Indizes“.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX anschrift_partner_id_index ON anschrift (partner_id)');
        DB::statement('CREATE INDEX email_adresse_partner_id_index ON email_adresse (partner_id)');
        DB::statement('CREATE INDEX telefonnummer_partner_id_index ON telefonnummer (partner_id)');
    }
};
