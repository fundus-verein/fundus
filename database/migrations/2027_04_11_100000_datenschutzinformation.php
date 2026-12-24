<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nachweis der Datenschutzinformation (Fachkonzept 17.3 „Information, wenn Daten nicht von der Person selbst stammen“,
 * 6.5 Schritt 6; Art. 13, 14 und Art. 5 Abs. 2 DSGVO): wer welche Fassung der Datenschutzhinweise wann auf welchem Weg
 * bekommen hat. Die Fassung ist der Tag, ab dem der Text im Vereinsparameter verein.datenschutzhinweise gilt.
 *
 *   partner_datenschutzinformation   Ereignis: Person, Tag, Fassung, Weg, ggf. die Mail, die den Link trug
 *
 * Fundus vermerkt von selbst, wenn eine Mail mit dem Link auf die Datenschutzhinweise im Fuß an die Person
 * hinausgegangen ist (App\Kommunikation\Versand); Briefe, Aushändigung und Altfälle vermerkt ein Mensch.
 *
 * Hart in der Datenbank:
 *  - Je Person und Fassung ein Vermerk: Der erste Nachweis genügt, ein zweiter Versand ändert nichts.
 *  - Der Vermerk liegt nicht vor dem Beginn der Fassung; eine Mail hat den Weg „E-Mail“.
 *  - Wer von Hand vermerkt, steht in vermerkt_von; ohne steht der Vermerk nur mit einer Mail (automatisch).
 * Nur anfügen, protokolliert: Ein Nachweis wird nicht nachträglich geändert. Er enthält keine Daten außer dem Bezug
 * auf die Person und bleibt auch nach einer Anonymisierung stehen (Rechenschaft, Art. 5 Abs. 2).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE partner_datenschutzinformation (
                id            bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id    bigint      NOT NULL REFERENCES partner (id),
                fassung_ab    date        NOT NULL,
                informiert_am date        NOT NULL,
                weg           text        NOT NULL CHECK (weg IN ('email', 'brief', 'portal', 'formular', 'persoenlich', 'sonstiger')),
                nachricht_id  bigint      REFERENCES nachricht (id),
                vermerkt_von  bigint      REFERENCES users (id),
                vermerkt_am   timestamptz NOT NULL DEFAULT now(),
                kommentar     text        CHECK (kommentar IS NULL OR btrim(kommentar) <> ''),
                CONSTRAINT partner_datenschutzinformation_einmal UNIQUE (partner_id, fassung_ab),
                CONSTRAINT partner_datenschutzinformation_nicht_vor_fassung CHECK (informiert_am >= fassung_ab),
                CONSTRAINT partner_datenschutzinformation_mail CHECK (nachricht_id IS NULL OR weg = 'email'),
                CONSTRAINT partner_datenschutzinformation_wer CHECK (vermerkt_von IS NOT NULL OR nachricht_id IS NOT NULL)
            )
        SQL);
        // partner_id deckt die UNIQUE-Sperre ab; die Mail braucht einen eigenen Index (E-47)
        DB::statement('CREATE INDEX partner_datenschutzinformation_nachricht_id_index ON partner_datenschutzinformation (nachricht_id)');
        DB::statement("COMMENT ON TABLE partner_datenschutzinformation IS 'Datenschutz: Nachweis, wer welche Fassung der Datenschutzhinweise wann auf welchem Weg bekommen hat (Art. 13, 14)'");

        Protokoll::fuehren('partner_datenschutzinformation');
        Rechte::anfuegen('partner_datenschutzinformation');
    }
};
