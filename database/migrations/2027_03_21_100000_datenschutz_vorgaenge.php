<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Register der Betroffenenanfragen (Fachkonzept 17.3, I43) und der Datenschutzvorfälle (17.8, I38).
 * Beides sind Vorgänge mit Frist, keine Zeitreihen. Löschen ist gesperrt, weil die Register
 * nachweisen, dass Fristen eingehalten wurden (Art. 12 Abs. 3, Art. 33 Abs. 5 DSGVO).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE betroffenenanfrage (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id         bigint      REFERENCES partner (id),
                person             text        NOT NULL CHECK (btrim(person) <> ''),
                art                text        NOT NULL CHECK (art IN ('auskunft', 'berichtigung', 'loeschung', 'einschraenkung', 'uebertragbarkeit', 'widerspruch', 'widerruf')),
                eingang_am         date        NOT NULL,
                eingangsweg        text        NOT NULL CHECK (eingangsweg IN ('portal', 'email', 'brief', 'persoenlich')),
                frist_bis          date        NOT NULL,
                verlaengert_bis    date,
                verlaengerungsgrund text       CHECK (btrim(verlaengerungsgrund) <> ''),
                identitaet_am      date,
                identitaet_wie     text        CHECK (btrim(identitaet_wie) <> ''),
                identitaet_von     bigint      REFERENCES users (id),
                massnahmen         text        CHECK (btrim(massnahmen) <> ''),
                empfaenger_informiert text,
                abgeschlossen_am   date,
                ergebnis           text        CHECK (btrim(ergebnis) <> ''),
                angelegt_am        timestamptz NOT NULL DEFAULT now(),
                angelegt_von       bigint      REFERENCES users (id),
                CONSTRAINT betroffenenanfrage_frist CHECK (frist_bis > eingang_am),
                CONSTRAINT betroffenenanfrage_verlaengerung CHECK ((verlaengert_bis IS NULL) = (verlaengerungsgrund IS NULL)
                    AND verlaengert_bis > frist_bis AND verlaengert_bis <= (frist_bis + interval '2 months')::date),
                CONSTRAINT betroffenenanfrage_identitaet CHECK ((identitaet_am IS NULL) = (identitaet_wie IS NULL)),
                CONSTRAINT betroffenenanfrage_abschluss CHECK ((abgeschlossen_am IS NULL) = (ergebnis IS NULL)
                    AND (abgeschlossen_am IS NULL OR (abgeschlossen_am >= eingang_am AND identitaet_am IS NOT NULL)))
            );
            COMMENT ON TABLE betroffenenanfrage IS 'Verwaltung: Anfragen nach Art. 15 bis 21 DSGVO mit Monatsfrist (I43)';

            CREATE TABLE datenschutzvorfall (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                gemeldet_am        timestamptz NOT NULL DEFAULT now(),
                gemeldet_von       bigint      REFERENCES users (id),
                kenntnis_seit      timestamptz NOT NULL,
                beschreibung       text        NOT NULL CHECK (btrim(beschreibung) <> ''),
                sofortmassnahmen   text        CHECK (btrim(sofortmassnahmen) <> ''),
                datenarten         text        CHECK (btrim(datenarten) <> ''),
                anzahl_personen    integer     CHECK (anzahl_personen >= 0),
                risiko             text        CHECK (risiko IN ('kein', 'risiko', 'hoch')),
                risiko_begruendung text        CHECK (btrim(risiko_begruendung) <> ''),
                bewertet_am        timestamptz,
                bewertet_von       bigint      REFERENCES users (id),
                behoerde_am        timestamptz,
                behoerde_aktenzeichen text,
                betroffene_am      date,
                ursache            text        CHECK (btrim(ursache) <> ''),
                massnahmen         text        CHECK (btrim(massnahmen) <> ''),
                abgeschlossen_am   date,
                CONSTRAINT datenschutzvorfall_kenntnis CHECK (kenntnis_seit <= gemeldet_am),
                CONSTRAINT datenschutzvorfall_bewertung CHECK ((risiko IS NULL) = (bewertet_am IS NULL)
                    AND (risiko IS NULL) = (risiko_begruendung IS NULL) AND (risiko IS NULL OR datenarten IS NOT NULL)),
                CONSTRAINT datenschutzvorfall_abschluss CHECK (abgeschlossen_am IS NULL
                    OR (risiko IS NOT NULL AND ursache IS NOT NULL AND massnahmen IS NOT NULL
                        AND (risiko = 'kein' OR behoerde_am IS NOT NULL) AND (risiko <> 'hoch' OR betroffene_am IS NOT NULL)))
            );
            COMMENT ON TABLE datenschutzvorfall IS 'Verwaltung: Register der Datenschutzvorfälle mit 72-Stunden-Frist (I38)';
        SQL);
        foreach (['betroffenenanfrage', 'datenschutzvorfall'] as $tabelle) {
            Protokoll::fuehren($tabelle);
            Rechte::fortfuehren($tabelle);
            DB::statement("CREATE TRIGGER unveraenderlich BEFORE DELETE ON {$tabelle} FOR EACH ROW EXECUTE FUNCTION unveraenderlich()");
        }
    }
};
