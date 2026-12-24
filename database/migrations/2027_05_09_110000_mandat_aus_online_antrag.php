<?php

declare(strict_types=1);

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Das SEPA-Mandat aus dem Online-Mitgliedsantrag geht nicht mehr unter (Fachkonzept 8.2, 15.1; Audit 22.12.2026, N2).
 *
 * Übernimmt jemand ohne das Recht „Bankverbindung eines Mitglieds ändern“ den Antrag (etwa die Schriftführung), entstand
 * bisher kein Mandat, das Mandat-Dokument hing an niemandem, und die Kasse erfuhr nichts. Jetzt wird daraus ein Antrag in
 * bankverbindung_aenderung, wie bei einem neuen Konto aus dem Portal oder einem Mandat über den Code im Brief: Die Kasse
 * übernimmt oder lehnt ab.
 *
 *   bankverbindung_aenderung.formulareingang_id   dritte Herkunft neben Portalkonto und Code. Wie beim Code entscheidet
 *                                                 immer ein Mensch, und die Herkunft ändert sich nie.
 *
 * Bestand: Mandat-Dokumente schon übernommener Anträge bekommen den fehlenden Bezug zur Person. Die Kasse sieht sie dann
 * an der Person und erfasst das Mandat dort. Ein Antrag lässt sich nicht nachträglich anlegen, weil die Angaben mit der
 * Übernahme gelöscht sind.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE bankverbindung_aenderung ADD COLUMN formulareingang_id bigint UNIQUE REFERENCES formulareingang (id);
            COMMENT ON COLUMN bankverbindung_aenderung.formulareingang_id IS 'Mandat aus diesem Online-Mitgliedsantrag';
            ALTER TABLE bankverbindung_aenderung DROP CONSTRAINT bankverbindung_aenderung_herkunft;
            ALTER TABLE bankverbindung_aenderung ADD CONSTRAINT bankverbindung_aenderung_herkunft CHECK (num_nonnulls(konto_id, umstellcode_id, formulareingang_id) = 1);
            ALTER TABLE bankverbindung_aenderung ADD CONSTRAINT bankverbindung_aenderung_formular_geprueft CHECK (formulareingang_id IS NULL OR status = 'offen' OR erledigt_von IS NOT NULL);

            CREATE FUNCTION bankverbindung_aenderung_formular_pruefen() RETURNS trigger LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND NEW.formulareingang_id IS DISTINCT FROM OLD.formulareingang_id THEN
                    RAISE EXCEPTION 'Ein Antrag auf eine neue Bankverbindung wird nicht nachträglich geändert.' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'INSERT' AND NEW.formulareingang_id IS NOT NULL AND NOT EXISTS (
                    SELECT 1 FROM formulareingang f
                     WHERE f.id = NEW.formulareingang_id AND f.partner_id = NEW.partner_id AND f.mandat_dokument_id = NEW.dokument_id) THEN
                    RAISE EXCEPTION 'Der Online-Antrag gehört zu einer anderen Person oder enthält dieses Mandat nicht.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER bankverbindung_aenderung_formular BEFORE INSERT OR UPDATE ON bankverbindung_aenderung
                FOR EACH ROW EXECUTE FUNCTION bankverbindung_aenderung_formular_pruefen();
            COMMENT ON TABLE bankverbindung_aenderung IS 'Beiträge: neue Bankverbindung mit Mandat, beantragt im Portal, über den Code im Brief oder im Online-Mitgliedsantrag';
        SQL);

        DB::transaction(function (): void {
            $ohneBezug = DB::table('formulareingang as f')->whereNotNull('f.mandat_dokument_id')->whereNotNull('f.partner_id')
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('dokument_bezug as b')
                    ->whereColumn('b.dokument_id', 'f.mandat_dokument_id')->whereColumn('b.partner_id', 'f.partner_id'))
                ->get(['f.mandat_dokument_id', 'f.partner_id']);
            if ($ohneBezug->isEmpty()) {
                return;
            }
            Kontext::vorgang(Aenderungsart::Softwareupdate, Quelle::System, 'Mandat-Dokumente aus Online-Anträgen der Person zuordnen');
            foreach ($ohneBezug as $f) {
                DB::table('dokument_bezug')->insert(['dokument_id' => $f->mandat_dokument_id, 'partner_id' => $f->partner_id, 'rolle' => 'betrifft']);
            }
        });
    }
};
