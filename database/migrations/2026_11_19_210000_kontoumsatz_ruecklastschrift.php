<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rücklastschriften aus dem Kontoauszug erkennen (Fachkonzept 8.4).
 *
 * Der Kontoauszug (camt.053) nennt bei einer zurückgegebenen Lastschrift die Ende-zu-Ende-Referenz
 * der ursprünglichen Lastschrift (bei Fundus `FUNDUS-L{Lauf}-P{Position}`) und den Rückgabegrund
 * (ISO 20022 ExternalReturnReason, z. B. AC04). Beides wird jetzt am Kontoumsatz mitgeführt, damit
 * Fundus die Rücklastschrift der Position vorschlagen kann. Erfasst wird weiter nur auf Bestätigung.
 *
 *   kontoumsatz.ende_zu_ende_referenz  EndToEndId der einzelnen Zahlung, falls genau eine
 *   kontoumsatz.rueckgabegrund         Code aus RtrInf/Rsn/Cd, nur bei Rückgaben
 *
 * Rechte und Protokoll der Tabelle bleiben, wie sie sind (schreiben, protokolliert).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE kontoumsatz ADD COLUMN ende_zu_ende_referenz text CHECK (btrim(ende_zu_ende_referenz) <> \'\')');
        DB::statement('ALTER TABLE kontoumsatz ADD COLUMN rueckgabegrund text CHECK (rueckgabegrund ~ \'^[A-Z0-9]{4}$\')');
    }
};
