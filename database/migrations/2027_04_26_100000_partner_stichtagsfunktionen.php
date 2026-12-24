<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Stichtagsfunktion für den Namen eines Partners (E-53; Durchsicht Datenmodell 1.12.2026, 2.12.2026).
 *
 * Den Namen eines Partners schrieb jede Abfrage selbst aus personenname und organisationsname zusammen, an rund
 * 110 Stellen in drei Spielarten: Name am Stichtag, jüngster Name, und nur personenname. Die letzte vergaß Familien
 * und Organisationen (E-39: deren Name steht in organisationsname); so fehlten Familien bei den Mitgliedsjubiläen,
 * in der Liste der Kontoänderungen stand kein Name, und Portal-Mails sprachen sie mit „Mitglied“ an. Jetzt steht die
 * Regel einmal in der Datenbank, in der Form von Partner::zumStichtag:
 *
 *   partner_name_am(partner, stichtag)  eine Zeile mit
 *     anzeigename  „Titel Vorname Nachname Namenszusatz“ bzw. „Name Namenszusatz“ (Organisation, Familie)
 *     sortiername  „Nachname, Vorname“ bzw. „Name“
 *
 * Streng zum Stichtag: Vor der Erfassung des Partners ist der Name leer, wie bisher in Partner::zumStichtag. Stellen,
 * die bisher „den jüngsten Namen“ suchten, fragen mit current_date: Der Name ist eine Pflichtgruppe ohne Ende, heute
 * gilt also immer einer.
 *
 * Bewusst eine Tabellenfunktion (RETURNS TABLE), keine skalare: Eine skalare SQL-Funktion mit Unterabfragen setzt
 * der Planer nie in die Abfrage ein, er ruft sie je Zeile auf (gemessen 2.12.2026 mit 1.000 Partnern: 22 ms statt
 * 5 ms). Die Tabellenfunktion setzt er ein, per `left join lateral partner_name_am(p.id, ?) pn on true` ist sie so
 * schnell wie der ausgeschriebene Join. Wie die Mitgliedschafts-Funktionen: LANGUAGE sql STABLE, kein SET
 * search_path (verhindert das Einsetzen), Tabellen mit Schema, kein SECURITY DEFINER, die Anwendung bekommt nur
 * EXECUTE.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION partner_name_am(p_partner_id bigint, p_stichtag date)
            RETURNS TABLE (anzeigename text, sortiername text)
            LANGUAGE sql STABLE PARALLEL SAFE ROWS 1
            AS $$
                SELECT coalesce(
                    (SELECT concat_ws(' ', n.titel, n.vorname, n.nachname, n.namenszusatz) FROM fundus.personenname n
                      WHERE n.partner_id = p_partner_id AND n.gueltig @> p_stichtag),
                    (SELECT concat_ws(' ', o.name, o.namenszusatz) FROM fundus.organisationsname o
                      WHERE o.partner_id = p_partner_id AND o.gueltig @> p_stichtag)),
                  coalesce(
                    (SELECT n.nachname || ', ' || n.vorname FROM fundus.personenname n
                      WHERE n.partner_id = p_partner_id AND n.gueltig @> p_stichtag),
                    (SELECT o.name FROM fundus.organisationsname o
                      WHERE o.partner_id = p_partner_id AND o.gueltig @> p_stichtag))
            $$;

            COMMENT ON FUNCTION partner_name_am(bigint, date) IS 'Mitglieder: Anzeige- und Sortiername eines Partners (Person, Organisation, Familie) am Stichtag';
        SQL);

        DB::statement('GRANT EXECUTE ON FUNCTION partner_name_am(bigint, date) TO '.Rechte::ANWENDUNG);
    }
};
