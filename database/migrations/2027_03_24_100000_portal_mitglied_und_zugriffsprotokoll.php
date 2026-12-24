<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Portal für Mitglieder (Fachkonzept 15.2): Antrag auf Namensänderung, den die Verwaltung bestätigt.
 * Zugriffsprotokoll (18.1, 18.3): wer sensible Daten angesehen oder exportiert hat. Nur anfügen; ohne
 * Änderungsprotokoll, weil jede Zeile selbst schon ein unveränderliches Ereignis ist.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE partner_namensantrag (
                id             bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id     bigint      NOT NULL REFERENCES partner (id),
                vorname        text        NOT NULL CHECK (btrim(vorname) <> ''),
                nachname       text        NOT NULL CHECK (btrim(nachname) <> ''),
                gilt_ab        date        NOT NULL,
                begruendung    text,
                eingegangen_am timestamptz NOT NULL DEFAULT now(),
                status         text        NOT NULL DEFAULT 'offen' CHECK (status IN ('offen', 'uebernommen', 'abgelehnt')),
                erledigt_am    timestamptz,
                erledigt_von   bigint      REFERENCES users (id),
                ablehnungsgrund text       CHECK (btrim(ablehnungsgrund) <> ''),
                CONSTRAINT partner_namensantrag_erledigt CHECK ((status = 'offen') = (erledigt_am IS NULL) AND (status = 'offen') = (erledigt_von IS NULL)),
                CONSTRAINT partner_namensantrag_abgelehnt CHECK ((status = 'abgelehnt') = (ablehnungsgrund IS NOT NULL))
            );
            COMMENT ON TABLE partner_namensantrag IS 'Mitglieder: Antrag auf Namensänderung aus dem Portal';
            CREATE UNIQUE INDEX partner_namensantrag_ein_offener ON partner_namensantrag (partner_id) WHERE status = 'offen';

            CREATE TABLE zugriffsprotokoll (
                id         bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                zeitpunkt  timestamptz NOT NULL DEFAULT now(),
                user_id    bigint      REFERENCES users (id),
                art        text        NOT NULL CHECK (art IN ('ansicht', 'export')),
                gegenstand text        NOT NULL CHECK (btrim(gegenstand) <> ''),
                partner_id bigint      REFERENCES partner (id),
                anzahl     integer     CHECK (anzahl >= 0),
                zweck      text,
                empfaenger text
            );
            COMMENT ON TABLE zugriffsprotokoll IS 'Protokoll: wer sensible Daten angesehen oder exportiert hat';
        SQL);
        Protokoll::fuehren('partner_namensantrag');
        Rechte::schreiben('partner_namensantrag');
        Rechte::anfuegen('zugriffsprotokoll');
        DB::statement('CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON zugriffsprotokoll FOR EACH ROW EXECUTE FUNCTION unveraenderlich()');
        DB::statement('CREATE TRIGGER kein_truncate BEFORE TRUNCATE ON zugriffsprotokoll FOR EACH STATEMENT EXECUTE FUNCTION unveraenderlich()');
    }
};
