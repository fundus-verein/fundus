<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ausschluss eines Mitglieds (Fachkonzept 6.2, I54): Einleitung mit Begründung, Anhörung mit Frist,
 * Beschluss des zuständigen Organs und, wenn das Mitglied sie einlegt, die Berufung.
 *
 * Ein Verfahren ist ein Vorgang, keine Zeitreihe: Jeder Schritt hat seinen Tag. Die Mitgliedschaft selbst
 * endet weiter über mitgliedschaft_status. Dass es keinen Status „beendet (Ausschluss)“ ohne Beschluss und
 * dokumentierte Anhörung gibt, prüft die Datenbank beim COMMIT (Constraint-Trigger), nicht nur der Dienst.
 *
 * Löschen ist gesperrt; Begründung und Stellungnahme überschreibt die Anonymisierung (17.4).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE mitgliedschaft_ausschluss (
                id                    bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                mitgliedschaft_id     bigint      NOT NULL REFERENCES mitgliedschaft (id),
                eingeleitet_am        date        NOT NULL,
                begruendung           text        NOT NULL CHECK (btrim(begruendung) <> ''),
                anhoerung_bis         date        NOT NULL,
                anhoerung_am          date,
                stellungnahme         text        CHECK (btrim(stellungnahme) <> ''),
                beschluss_id          bigint      REFERENCES beschluss (id),
                wirksam_ab            date,
                eingestellt_am        date,
                einstellungsgrund     text        CHECK (btrim(einstellungsgrund) <> ''),
                berufung_am           date,
                berufung_ergebnis     text        CHECK (berufung_ergebnis IN ('bestaetigt', 'aufgehoben')),
                berufung_beschluss_id bigint      REFERENCES beschluss (id),
                angelegt_am           timestamptz NOT NULL DEFAULT now(),
                angelegt_von          bigint      REFERENCES users (id),
                CONSTRAINT mitgliedschaft_ausschluss_frist CHECK (anhoerung_bis >= eingeleitet_am),
                CONSTRAINT mitgliedschaft_ausschluss_anhoerung CHECK ((anhoerung_am IS NULL) = (stellungnahme IS NULL)
                    AND anhoerung_am >= eingeleitet_am),
                CONSTRAINT mitgliedschaft_ausschluss_beschluss CHECK ((beschluss_id IS NULL) = (wirksam_ab IS NULL)
                    AND (beschluss_id IS NULL OR anhoerung_am IS NOT NULL)),
                CONSTRAINT mitgliedschaft_ausschluss_einstellung CHECK ((eingestellt_am IS NULL) = (einstellungsgrund IS NULL)
                    AND (eingestellt_am IS NULL OR beschluss_id IS NULL)),
                CONSTRAINT mitgliedschaft_ausschluss_berufung CHECK ((berufung_am IS NULL OR beschluss_id IS NOT NULL)
                    AND (berufung_ergebnis IS NULL) = (berufung_beschluss_id IS NULL)
                    AND (berufung_ergebnis IS NULL OR berufung_am IS NOT NULL))
            )
        SQL);
        DB::statement("COMMENT ON TABLE mitgliedschaft_ausschluss IS 'Mitglieder: Ausschlussverfahren mit Anhörung, Beschluss und Berufung (I54)'");
        // Sichert Integrität: je Mitgliedschaft läuft höchstens ein Verfahren vor dem Beschluss
        DB::statement('CREATE UNIQUE INDEX mitgliedschaft_ausschluss_eines_offen ON mitgliedschaft_ausschluss (mitgliedschaft_id)
                        WHERE beschluss_id IS NULL AND eingestellt_am IS NULL');

        Protokoll::fuehren('mitgliedschaft_ausschluss');
        Rechte::fortfuehren('mitgliedschaft_ausschluss');

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER unveraenderlich BEFORE DELETE ON mitgliedschaft_ausschluss
                FOR EACH ROW EXECUTE FUNCTION unveraenderlich();

            CREATE FUNCTION pruefe_ausschluss() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF EXISTS (SELECT FROM mitgliedschaft_status s
                            WHERE s.mitgliedschaft_id = NEW.mitgliedschaft_id AND s.beendigungsgrund = 'ausschluss'
                              AND NOT EXISTS (SELECT FROM mitgliedschaft_ausschluss a
                                               WHERE a.mitgliedschaft_id = s.mitgliedschaft_id AND a.beschluss_id IS NOT NULL
                                                 AND a.anhoerung_am IS NOT NULL AND a.wirksam_ab = lower(s.gueltig)
                                                 AND a.berufung_ergebnis IS DISTINCT FROM 'aufgehoben')) THEN
                    RAISE EXCEPTION 'Ein Ausschluss braucht einen Beschluss und eine dokumentierte Anhörung (I54).'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NULL;
            END
            $$;

            CREATE CONSTRAINT TRIGGER ausschlussregeln AFTER INSERT OR UPDATE ON mitgliedschaft_status
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION pruefe_ausschluss();
            CREATE CONSTRAINT TRIGGER ausschlussregeln AFTER UPDATE ON mitgliedschaft_ausschluss
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION pruefe_ausschluss();
        SQL);

        DB::insert(
            'insert into kommunikationszweck (schluessel, bezeichnung, pflicht, einwilligung_noetig, einwilligungszweck, kanaele, standardkanal)
             values (?, ?, ?, ?, ?, ?::text[], ?)',
            ['ausschluss', 'Mitteilung über den Ausschluss', true, 'nie', null, '{email,brief}', 'brief'],
        );
    }
};
