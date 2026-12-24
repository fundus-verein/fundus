<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * dokument_eingang_sperrgrund ohne Endlosrekursion (Fund 30.11.2026 beim Zusammenführen auf develop).
 *
 * Die Funktion prüft bei einer Mail auch ihre Anhänge und ruft sich dafür selbst auf. Der Aufruf stand als Filter in
 * einer Unterabfrage (`… AND dokument_eingang_sperrgrund(a.dokument_id) IS NOT NULL`). Je nach Statistik wählte
 * PostgreSQL einen Plan, der diesen Filter auf allen Zeilen von `eingangsmail_anlage` auswertet, bevor er nach der
 * Mail filtert. Dann prüfte ein Anhang sich selbst wieder, bis „stack depth limit exceeded“ (in der vollen Testsuite
 * sporadisch in EingangLoeschenTest und EmlTest; im Betrieb ebenso möglich, sobald genug Mails im Eingang liegen).
 *
 * Jetzt: erst die eigenen Sperrgründe, dann die Anhänge der Mail in einer Schleife, jeder genau einmal und nie das
 * Dokument selbst. Ergebnis und Wortlaut bleiben gleich (Migration 2027_04_01_100000_mail_im_eingang_loeschen).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION dokument_eingang_sperrgrund(p_dokument_id bigint) RETURNS text
            LANGUAGE plpgsql STABLE
            SET search_path = fundus, public
            AS $$
            DECLARE
                grund  text;
                anlage record;
            BEGIN
                SELECT CASE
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
                    ELSE NULL
                END INTO grund
                FROM dokument d WHERE d.id = p_dokument_id;
                IF grund IS NOT NULL THEN
                    RETURN grund;
                END IF;

                FOR anlage IN SELECT a.dateiname, a.dokument_id
                                FROM eingangsmail m JOIN eingangsmail_anlage a ON a.eingangsmail_id = m.id
                               WHERE m.dokument_id = p_dokument_id AND a.dokument_id IS NOT NULL AND a.dokument_id <> p_dokument_id
                               ORDER BY a.id
                LOOP
                    grund := dokument_eingang_sperrgrund(anlage.dokument_id);
                    IF grund IS NOT NULL THEN
                        RETURN 'Anhang „' || anlage.dateiname || '“ ist ' || grund;
                    END IF;
                END LOOP;
                RETURN NULL;
            END
            $$;
        SQL);
    }
};
