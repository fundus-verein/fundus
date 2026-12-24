<?php

declare(strict_types=1);

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ordnungsmerkmal für Einrichtungswerte und Texte: Gruppe und Reihenfolge statt Alphabet (25.11.2026, Fachkonzept 5.12,
 * 11.3). Die Werte der Parameter kommen aus dem Katalog (fundus:katalog-abgleichen), die der Zwecke von hier. Die Gruppen und
 * ihre Themen stehen in App\Vereinsparameter\Themen und App\Kommunikation\Textthemen.
 */
return new class extends Migration
{
    private const array ZWECKE = [
        'mitgliedschaft' => ['begruessung', 'mandatsbestaetigung', 'aufnahme_abgelehnt', 'kuendigungsbestaetigung', 'streichung', 'ausschluss', 'uebernahme_mitteilung'],
        'beitrag' => ['beitragsinformation', 'beitragsaenderung', 'vorabankuendigung', 'mandat_bestaetigung', 'mandat_kontowechsel', 'mandat_widerruf', 'mahnung'],
        'geld' => ['spendenaufruf', 'spendendank', 'zuwendungsbestaetigung', 'rechnung', 'auslagenbescheid'],
        'verein' => ['rundbrief', 'einladung_mv', 'veranstaltungseinladung', 'helfererinnerung', 'antragskorrespondenz', 'persoenlich', 'antwort'],
    ];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE parameter_definition
                ADD COLUMN gruppe text NOT NULL DEFAULT 'ohne' CHECK (gruppe ~ '^[a-z_]+$'),
                ADD COLUMN reihenfolge integer NOT NULL DEFAULT 0;
            ALTER TABLE kommunikationszweck
                ADD COLUMN gruppe text NOT NULL DEFAULT 'verein' CHECK (gruppe ~ '^[a-z_]+$'),
                ADD COLUMN reihenfolge integer NOT NULL DEFAULT 0;
        SQL);
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Softwareupdate, Quelle::System, 'Ordnungsmerkmal der Kommunikationszwecke');
            foreach (self::ZWECKE as $gruppe => $zwecke) {
                foreach ($zwecke as $i => $zweck) {
                    DB::table('kommunikationszweck')->where('schluessel', $zweck)->update(['gruppe' => $gruppe, 'reihenfolge' => ($i + 1) * 10]);
                }
            }
        });
    }
};
