<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Verpflichtung auf Vertraulichkeit (Fachkonzept 17.7; Art. 29, 32 Abs. 4 DSGVO): Wer Zugang zur Verwaltung hat, bestätigt
 * vor dem ersten Blick auf Daten den Text aus dem Vereinsparameter verein.vertraulichkeitsverpflichtung, und nach jeder
 * neuen Fassung erneut. Die Fassung ist der Tag, ab dem der Text gilt.
 *
 *   vertraulichkeitsverpflichtung   Ereignis: wer welche Fassung wann bestätigt hat
 *
 * Je Konto und Fassung eine Bestätigung. Nur anfügen, protokolliert: Der Nachweis wird nicht nachträglich geändert.
 * Kein Index außer der Sperre: users ist vom Index ausgenommen (E-47), die Sperre deckt die Abfrage je Konto ab.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE vertraulichkeitsverpflichtung (
                id            bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                user_id       bigint      NOT NULL REFERENCES users (id),
                fassung_ab    date        NOT NULL,
                bestaetigt_am timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT vertraulichkeitsverpflichtung_einmal UNIQUE (user_id, fassung_ab)
            )
        SQL);
        DB::statement("COMMENT ON TABLE vertraulichkeitsverpflichtung IS 'Zugang: wer welche Fassung der Verpflichtung auf Vertraulichkeit wann bestätigt hat (Art. 29, 32 Abs. 4)'");

        Protokoll::fuehren('vertraulichkeitsverpflichtung');
        Rechte::anfuegen('vertraulichkeitsverpflichtung');
    }
};
