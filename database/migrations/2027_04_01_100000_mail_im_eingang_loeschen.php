<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nicht zugeordnete E-Mails im Eingang löschen (Fachkonzept 11.6/11.7; 25.11.2026, E-49). Bisher blieb jede
 * eingegangene Mail, und schon der ungeprüfte Partner-Vorschlag nach der Absenderadresse galt als Zuordnung.
 *
 *   dokument_eingang_sperrgrund  warum sich ein Dokument im Eingang nicht löschen lässt, NULL = löschbar. Liste und
 *                                Löschfunktion fragen dieselbe Stelle und können nicht auseinanderlaufen.
 *   dokument_eingang_loeschen    löscht jetzt auch eine Mail, und zwar mit ihren Anhängen; ist einer davon gesperrt,
 *                                bleibt alles. Den Vorschlag löscht sie mit.
 *   eingangsmail_loeschung       Message-ID einer gelöschten Mail aus dem Postfach, damit ein Abruf sie nicht neu
 *                                anlegt. Hochgeladene Mails stehen nicht darin: Wer eine Kopie versehentlich hochlädt
 *                                und löscht, soll die echte Mail aus dem Postfach trotzdem noch bekommen.
 *
 * Der Vorschlag ist daran zu erkennen, dass er mit der Mail entstand (gleicher Zeitpunkt der Transaktion) und die Mail
 * noch ungeprüft ist. Ein Bezug, den ein Mensch herstellt, entsteht später und sperrt.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE eingangsmail_loeschung (
                message_id   text        PRIMARY KEY CHECK (btrim(message_id) <> ''),
                dokument_id  bigint      NOT NULL UNIQUE REFERENCES dokument_loeschung (dokument_id),
                geloescht_am timestamptz NOT NULL DEFAULT now()
            );
            COMMENT ON TABLE eingangsmail_loeschung IS 'Post & Dokumente: Kennung gelöschter E-Mails, damit der Abruf sie nicht neu anlegt';
            CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON eingangsmail_loeschung
                FOR EACH ROW EXECUTE FUNCTION unveraenderlich();
        SQL);
        Protokoll::fuehren('eingangsmail_loeschung', 'message_id');
        Rechte::lesen('eingangsmail_loeschung');

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION dokument_eingang_sperrgrund(p_dokument_id bigint) RETURNS text
            LANGUAGE plpgsql STABLE
            SET search_path = fundus, public
            AS $$
            BEGIN
                RETURN (SELECT CASE
                    WHEN d.status <> 'neu' OR d.dokumentklasse IS NOT NULL THEN 'schon eingeordnet'
                    WHEN EXISTS (SELECT 1 FROM dokument_bezug b
                                  WHERE b.dokument_id = d.id
                                    AND NOT EXISTS (SELECT 1 FROM eingangsmail m
                                                     WHERE (m.dokument_id = d.id
                                                            OR m.id = (SELECT a.eingangsmail_id FROM eingangsmail_anlage a WHERE a.dokument_id = d.id))
                                                       AND m.partner_id = b.partner_id
                                                       AND m.partner_quelle = 'Absenderadresse' AND m.partner_geprueft_am IS NULL
                                                       AND b.angelegt_am = m.empfangen_am)) THEN 'schon zugeordnet'
                    WHEN EXISTS (SELECT 1 FROM dokument_teil t JOIN dokument_version v ON v.id = t.quelle_version_id
                                  WHERE v.dokument_id = d.id) THEN 'schon in Teile aufgeteilt'
                    WHEN EXISTS (SELECT 1 FROM beleg g WHERE g.dokument_id = d.id) THEN 'schon Beleg im Kassenbuch'
                    WHEN EXISTS (SELECT 1 FROM formulareingang f WHERE d.id IN (f.dokument_id, f.mandat_dokument_id))
                      OR EXISTS (SELECT 1 FROM formulareingang_anlage f WHERE f.dokument_id = d.id)
                      OR EXISTS (SELECT 1 FROM rueckfrage_antwort_anlage r WHERE r.dokument_id = d.id) THEN 'Teil eines Formulars oder einer Rückfrage'
                    WHEN EXISTS (SELECT 1 FROM eingangsmail m JOIN nachricht n ON n.eingangsmail_id = m.id
                                  WHERE m.dokument_id = d.id) THEN 'schon beantwortet'
                    WHEN EXISTS (SELECT 1 FROM eingangsmail m JOIN mailweiterleitung w ON w.eingangsmail_id = m.id
                                  WHERE m.dokument_id = d.id) THEN 'schon weitergeleitet'
                    ELSE (SELECT 'Anhang „' || a.dateiname || '“ ist ' || dokument_eingang_sperrgrund(a.dokument_id)
                            FROM eingangsmail m JOIN eingangsmail_anlage a ON a.eingangsmail_id = m.id
                           WHERE m.dokument_id = d.id AND a.dokument_id IS NOT NULL
                             AND dokument_eingang_sperrgrund(a.dokument_id) IS NOT NULL
                           ORDER BY a.id LIMIT 1)
                END
                FROM dokument d WHERE d.id = p_dokument_id);
            END
            $$;

            CREATE OR REPLACE FUNCTION dokument_eingang_loeschen(p_dokument_id bigint, p_grund text) RETURNS integer
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = fundus, public
            AS $$
            DECLARE
                d       dokument;
                mail    eingangsmail;
                sperre  text;
                anhang  bigint;
                vers    integer;
                gesamt  integer := 0;
            BEGIN
                IF p_grund IS NULL OR btrim(p_grund) = '' THEN
                    RAISE EXCEPTION 'Bitte einen Grund angeben.' USING ERRCODE = 'check_violation';
                END IF;
                -- Mail zuerst sperren, auch als Mail des Anhangs: gegen ein gleichzeitiges Bestätigen, Antworten, Weiterleiten
                PERFORM 1 FROM eingangsmail
                  WHERE dokument_id = p_dokument_id
                     OR id = (SELECT eingangsmail_id FROM eingangsmail_anlage WHERE dokument_id = p_dokument_id)
                    FOR UPDATE;
                SELECT * INTO d FROM dokument WHERE id = p_dokument_id FOR UPDATE;
                IF NOT FOUND THEN
                    RAISE EXCEPTION 'Dokument % gibt es nicht.', p_dokument_id USING ERRCODE = 'check_violation';
                END IF;
                sperre := dokument_eingang_sperrgrund(p_dokument_id);
                IF sperre IS NOT NULL THEN
                    RAISE EXCEPTION 'Dokument % lässt sich nicht mehr löschen: %.', p_dokument_id, sperre USING ERRCODE = 'check_violation';
                END IF;

                SELECT * INTO mail FROM eingangsmail WHERE dokument_id = p_dokument_id;
                IF FOUND THEN
                    FOR anhang IN SELECT a.dokument_id FROM eingangsmail_anlage a
                                   WHERE a.eingangsmail_id = mail.id AND a.dokument_id IS NOT NULL ORDER BY a.id LOOP
                        gesamt := gesamt + dokument_eingang_loeschen(anhang, p_grund);
                    END LOOP;
                END IF;

                SELECT count(*) INTO vers FROM dokument_version WHERE dokument_id = p_dokument_id;
                INSERT INTO dokument_loeschung (dokument_id, dokumentklasse, eingangsdatum, versionen, grund, anlass)
                     VALUES (p_dokument_id, NULL, d.eingangsdatum, vers, btrim(p_grund), 'eingang');

                IF mail.id IS NOT NULL THEN
                    IF mail.postfach <> 'hochgeladen' THEN
                        INSERT INTO eingangsmail_loeschung (message_id, dokument_id) VALUES (mail.message_id, p_dokument_id)
                            ON CONFLICT (message_id) DO NOTHING;
                    END IF;
                    DELETE FROM eingangsmail_anlage WHERE eingangsmail_id = mail.id;
                    DELETE FROM eingangsmail WHERE id = mail.id;
                END IF;
                UPDATE eingangsmail_anlage
                   SET dokument_id = NULL, uebersprungen_grund = 'Im Eingang gelöscht: ' || btrim(p_grund)
                 WHERE dokument_id = p_dokument_id;
                -- Was jetzt noch an Bezügen da ist, ist nur der ungeprüfte Vorschlag (siehe Sperrgrund)
                DELETE FROM dokument_bezug WHERE dokument_id = p_dokument_id;
                -- Weitere Verweise (Anhang einer versandten Nachricht …) lassen die DELETEs am Fremdschlüssel scheitern
                DELETE FROM dokument_version WHERE dokument_id = p_dokument_id;
                DELETE FROM dokument WHERE id = p_dokument_id;
                RETURN gesamt + vers;
            END
            $$;
            REVOKE ALL ON FUNCTION dokument_eingang_sperrgrund(bigint) FROM PUBLIC;
        SQL);
        DB::statement('GRANT EXECUTE ON FUNCTION dokument_eingang_sperrgrund(bigint) TO '.Rechte::ANWENDUNG);
    }
};
