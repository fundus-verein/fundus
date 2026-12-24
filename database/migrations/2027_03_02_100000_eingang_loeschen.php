<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Löschen im Eingang (Fachkonzept 11.7, 23.11.2026): Ein Dokument, das noch im Eingang liegt und nirgends
 * zugeordnet ist, darf gelöscht werden, etwa ein versehentlich hochgeladenes, ein doppeltes oder das Logo aus der
 * Signatur einer Mail. Abgelegte Dokumente bleiben unlöschbar (G5); sie gehen nur nach ihrer Frist (dokument_loeschen).
 *
 *   dokument_loeschung.anlass  'frist' (wie bisher, nach Aufbewahrungsfrist) oder 'eingang'. Der Nachweis bleibt in
 *                              beiden Fällen, dazu wer und wann im Änderungsprotokoll.
 *   dokument_eingang_loeschen  einziger Weg (SECURITY DEFINER). Die Datenbank prüft selbst, was „im Eingang und nicht
 *                              zugeordnet“ heißt: Status „neu“ (also ohne Art), kein Bezug, kein Stapel, aus dem schon
 *                              Teile entstanden sind. Alles, was sonst auf das Dokument verweist (Beleg, Kontoauszug,
 *                              Mandat, Formular, die Mail selbst, Anhang einer versandten Nachricht), hält schon der
 *                              Fremdschlüssel fest. Ausnahme: der Anhang einer eingegangenen Mail. Die Mail (.eml)
 *                              bleibt als eigenes Dokument und enthält ihn weiter; am Anhang steht dann der Grund.
 *
 * Anders als nach Fristablauf wird das Protokoll nicht geschwärzt: Ein Fehlgriff im Eingang soll nachvollziehbar
 * bleiben (G12), und die Frist für ein Dokument ohne Art läuft ohnehin noch.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE dokument_loeschung
                ADD COLUMN anlass text NOT NULL DEFAULT 'frist' CHECK (anlass IN ('frist', 'eingang'))
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION dokument_eingang_loeschen(p_dokument_id bigint, p_grund text) RETURNS integer
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = fundus, public
            AS $$
            DECLARE
                d     dokument;
                vers  integer;
            BEGIN
                IF p_grund IS NULL OR btrim(p_grund) = '' THEN
                    RAISE EXCEPTION 'Bitte einen Grund angeben.' USING ERRCODE = 'check_violation';
                END IF;
                SELECT * INTO d FROM dokument WHERE id = p_dokument_id FOR UPDATE;
                IF NOT FOUND THEN
                    RAISE EXCEPTION 'Dokument % gibt es nicht.', p_dokument_id USING ERRCODE = 'check_violation';
                END IF;
                IF d.status <> 'neu' OR d.dokumentart IS NOT NULL THEN
                    RAISE EXCEPTION 'Dokument % ist schon eingeordnet und lässt sich nicht mehr löschen.', p_dokument_id
                        USING ERRCODE = 'check_violation';
                END IF;
                IF EXISTS (SELECT 1 FROM dokumentbezug WHERE dokument_id = p_dokument_id) THEN
                    RAISE EXCEPTION 'Dokument % ist schon zugeordnet und lässt sich nicht mehr löschen.', p_dokument_id
                        USING ERRCODE = 'check_violation';
                END IF;
                IF EXISTS (SELECT 1 FROM dokumentteil t JOIN dokumentversion v ON v.id = t.quelle_version_id
                            WHERE v.dokument_id = p_dokument_id) THEN
                    RAISE EXCEPTION 'Aus Dokument % sind schon Teile abgelegt; es lässt sich nicht mehr löschen.', p_dokument_id
                        USING ERRCODE = 'check_violation';
                END IF;
                IF EXISTS (SELECT 1 FROM eingangsmail WHERE dokument_id = p_dokument_id) THEN
                    RAISE EXCEPTION 'Dokument % ist eine eingegangene E-Mail; sie bleibt erhalten. Löschen lassen sich nur ihre Anhänge.', p_dokument_id
                        USING ERRCODE = 'check_violation';
                END IF;

                SELECT count(*) INTO vers FROM dokumentversion WHERE dokument_id = p_dokument_id;
                INSERT INTO dokument_loeschung (dokument_id, dokumentart, eingangsdatum, versionen, grund, anlass)
                     VALUES (p_dokument_id, NULL, d.eingangsdatum, vers, btrim(p_grund), 'eingang');

                UPDATE eingangsmail_anhang
                   SET dokument_id = NULL, uebersprungen_grund = 'Im Eingang gelöscht: ' || btrim(p_grund)
                 WHERE dokument_id = p_dokument_id;
                -- Weitere Verweise (Beleg, Formular, Anhang einer versandten Nachricht …) lassen die DELETEs am Fremdschlüssel scheitern
                DELETE FROM dokumentversion WHERE dokument_id = p_dokument_id;
                DELETE FROM dokument WHERE id = p_dokument_id;
                RETURN vers;
            END
            $$;
            REVOKE ALL ON FUNCTION dokument_eingang_loeschen(bigint, text) FROM PUBLIC;
        SQL);
        DB::statement('GRANT EXECUTE ON FUNCTION dokument_eingang_loeschen(bigint, text) TO '.Rechte::ANWENDUNG);
    }
};
