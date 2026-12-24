<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Erinnerung an Helferdienste (14.2) und die öffentlichen Formulare Kontakt, Spende, Veranstaltungsanmeldung (15.1). */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE dienst_erinnerung (
                dienst_id   bigint      NOT NULL REFERENCES dienst (id),
                partner_id  bigint      NOT NULL REFERENCES partner (id),
                beginn      timestamp(0) NOT NULL,
                gesendet_am timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (dienst_id, partner_id, beginn)
            );
            COMMENT ON TABLE dienst_erinnerung IS 'Veranstaltungen: verschickte Erinnerungen an Helferdienste';

            ALTER TABLE formulareingang DROP CONSTRAINT formulareingang_art_check;
            ALTER TABLE formulareingang ADD CONSTRAINT formulareingang_art_check
                CHECK (art IN ('foerderantrag', 'mitgliedsantrag', 'kontakt', 'spende', 'veranstaltung'));
            -- Anmeldungen von Gästen werden kurz aufbewahrt (14.2), darum ohne eigenes Dokument
            ALTER TABLE formulareingang DROP CONSTRAINT formulareingang_unbestaetigt_ohne_dokument;
            ALTER TABLE formulareingang ADD CONSTRAINT formulareingang_unbestaetigt_ohne_dokument CHECK (
                (status = 'unbestaetigt') = (bestaetigt_am IS NULL)
                AND (dokument_id IS NOT NULL) = (status <> 'unbestaetigt' AND art <> 'veranstaltung'));
            ALTER TABLE formulareingang DROP CONSTRAINT formulareingang_uebernommen_mit_ziel;
            ALTER TABLE formulareingang ADD CONSTRAINT formulareingang_uebernommen_mit_ziel CHECK (status <> 'uebernommen'
                OR (art = 'foerderantrag' AND antrag_id IS NOT NULL)
                OR (art = 'mitgliedsantrag' AND mitgliedschaft_id IS NOT NULL AND partner_id IS NOT NULL)
                OR art = 'kontakt' OR (art IN ('spende', 'veranstaltung') AND partner_id IS NOT NULL));
            ALTER TABLE formulareingang DROP CONSTRAINT formulareingang_ziel_passt_zur_art;
            ALTER TABLE formulareingang ADD CONSTRAINT formulareingang_ziel_passt_zur_art CHECK (
                (antrag_id IS NULL OR art = 'foerderantrag') AND (mitgliedschaft_id IS NULL OR art = 'mitgliedsantrag')
                AND (partner_id IS NULL OR art IN ('mitgliedsantrag', 'spende', 'veranstaltung')));

            CREATE OR REPLACE FUNCTION formulareingang_loeschen_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                -- Erledigte Anmeldungen zu Veranstaltungen sind die einzige Ausnahme (14.2)
                IF OLD.status <> 'unbestaetigt' AND NOT (OLD.art = 'veranstaltung' AND OLD.erledigt_am IS NOT NULL) THEN
                    RAISE EXCEPTION 'Ein bestätigter Formulareingang wird nie gelöscht (Fachkonzept 15.4, G5).';
                END IF;
                RETURN OLD;
            END
            $$;
            DROP TRIGGER formulareingang_pruefen ON formulareingang;
            CREATE TRIGGER formulareingang_pruefen BEFORE UPDATE ON formulareingang FOR EACH ROW EXECUTE FUNCTION formulareingang_pruefen();
            CREATE TRIGGER formulareingang_loeschen_pruefen BEFORE DELETE ON formulareingang FOR EACH ROW EXECUTE FUNCTION formulareingang_loeschen_pruefen();
            -- Die Adresse steht nicht mehr im Protokoll, sonst bliebe sie nach dem Löschen dort
            DROP TRIGGER protokoll ON formulareingang;
            DROP TRIGGER kein_truncate ON formulareingang;
        SQL);
        Protokoll::fuehren('formulareingang', 'id', ['angaben', 'bestaetigung_hash', 'email']);
        Protokoll::fuehren('dienst_erinnerung', 'dienst_id');
        Rechte::anfuegen('dienst_erinnerung');
    }
};
