<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bankdaten nach Ablauf der Frist löschen (Fachkonzept 17.4: SEPA-Mandat „solange genutzt, danach
 * 14 Monate“ ab der letzten Lastschrift; E-35).
 *
 *   aufbewahrungsklasse „sepa_mandat“   14 Monate ab Ereignis (letzte Lastschrift, ohne Nutzung das Ende
 *                                       des Mandats). 13 Monate kann ein Zahler eine Lastschrift ohne
 *                                       gültiges Mandat zurückfordern; so lange muss der Verein es zeigen können.
 *   bankverbindung_loeschbar_ab(bv)     frühester Löschtag einer Bankverbindung mit Mandaten: erst wenn jedes
 *                                       Mandat, das sie je genutzt hat, widerrufen oder verfallen ist, dann
 *                                       das späteste Fristende. NULL, solange ein Mandat aktiv oder gesperrt
 *                                       ist oder die Bankverbindung nie ein Mandat hatte (dann gilt die Frist
 *                                       der Person, die Anonymisierung löscht sie mit).
 *   bankverbindung_loeschung            Nachweis je gelöschter Bankverbindung (Grund, wer, wann), ohne Inhalte.
 *   protokoll_schwaerzung.anlass        zusätzlich „bankdaten“; die Löschliste blendet nur „anonymisierung“ aus.
 *   protokoll_schwaerzen_bankdaten()    schlanke Hülle um protokoll_schwaerzen_kern (SECURITY DEFINER).
 *
 * Gelöscht wird, indem IBAN, BIC und Kontoinhaber in allen Zeitständen überschrieben werden. Die Zeiträume
 * bleiben, damit die Regel „aktives Mandat nur mit gültiger Bankverbindung“ (I5) für die Vergangenheit
 * weiter stimmt. Die Momentaufnahme in den Lastschriftpositionen bleibt: Lastschriftläufe sind Bücher
 * (10 Jahre, § 147 AO).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::insert(
            'insert into aufbewahrungsklasse (schluessel, bezeichnung, frist_monate, beginn, grundlage) values (?, ?, ?, ?, ?)',
            ['sepa_mandat', 'SEPA-Mandate und Bankverbindungen', 14, 'Ereignis',
                'SEPA-Regelwerk: Erstattung ohne gültiges Mandat bis 13 Monate nach der Belastung; Beginn letzte Lastschrift bzw. Ende des Mandats'],
        );

        DB::statement('ALTER TABLE protokoll_schwaerzung DROP CONSTRAINT protokoll_schwaerzung_anlass_check');
        DB::statement("ALTER TABLE protokoll_schwaerzung ADD CONSTRAINT protokoll_schwaerzung_anlass_check
            CHECK (anlass IN ('anonymisierung', 'merkmalswerte', 'dokument', 'bankdaten'))");

        DB::statement(<<<'SQL'
            CREATE TABLE bankverbindung_loeschung (
                bankverbindung_id bigint      PRIMARY KEY REFERENCES bankverbindung (id),
                grund             text        NOT NULL CHECK (btrim(grund) <> ''),
                geloescht_von     bigint      NOT NULL REFERENCES users (id),
                geloescht_am      timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        DB::statement('CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON bankverbindung_loeschung FOR EACH ROW EXECUTE FUNCTION unveraenderlich()');
        Protokoll::fuehren('bankverbindung_loeschung', 'bankverbindung_id');
        Rechte::anfuegen('bankverbindung_loeschung');

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION bankverbindung_loeschbar_ab(p_bv bigint) RETURNS date
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                WITH mandat AS (
                    SELECT m.id,
                           -- Ende: Beginn des letzten, offenen Zustands, wenn er widerrufen oder verfallen ist
                           (SELECT CASE WHEN z.status IN ('widerrufen', 'verfallen') THEN lower(z.gueltig) END
                              FROM sepa_mandat_zustand z WHERE z.sepa_mandat_id = m.id
                             ORDER BY lower(z.gueltig) DESC LIMIT 1) AS ende
                      FROM sepa_mandat m
                     WHERE EXISTS (SELECT FROM sepa_mandat_zustand z WHERE z.sepa_mandat_id = m.id AND z.bankverbindung_id = p_bv)
                )
                SELECT CASE WHEN count(*) = 0 OR bool_or(ende IS NULL) THEN NULL
                            ELSE max(coalesce(sepa_mandat_letzte_nutzung(id), ende)
                                     + make_interval(months => (SELECT frist_monate FROM aufbewahrungsklasse WHERE schluessel = 'sepa_mandat')))::date
                       END
                  FROM mandat
            $$;

            CREATE FUNCTION protokoll_schwaerzen_bankdaten(p_partner_id bigint, p_grund text, p_lfd_nrn bigint[]) RETURNS integer
            LANGUAGE sql
            SECURITY DEFINER
            SET search_path = fundus, public
            AS $$ SELECT protokoll_schwaerzen_kern('bankdaten', p_partner_id, NULL, p_grund, p_lfd_nrn) $$;
            REVOKE ALL ON FUNCTION protokoll_schwaerzen_bankdaten(bigint, text, bigint[]) FROM PUBLIC;
        SQL);
        DB::statement('GRANT EXECUTE ON FUNCTION protokoll_schwaerzen_bankdaten(bigint, text, bigint[]) TO '.Rechte::ANWENDUNG);
    }
};
