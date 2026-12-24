<?php

declare(strict_types=1);

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ein Wiedervorlage-System für alles (Fachkonzept 5b, 6.4, 12.2; 1.12.2026).
 *
 * Bisher gab es zwei fast gleiche Dinge: die Wiedervorlage (Datum, eine Person, optional ein Partner, nur „erledigt“)
 * und die Aufgabe des Vorstands (Termin, Person aus dem Vorstand, Bezug auf Thema/Beschluss/Antrag/Sitzung, Stand
 * offen/erledigt/entfallen). Entschieden ist, beides zusammenzulegen („kombiniere doch die Aufgaben mit den
 * Vorlagen“, 1.12.2026). Ein Muster je Sache (E-44): Die Tabelle `aufgabe` geht in `wiedervorlage` auf.
 *
 * Neu an der Wiedervorlage:
 *   - Bezug auf beliebige Akten (5b „Bezugsobjekt“): je Zielart eine eigene Verweisspalte, damit die Datenbank den
 *     Verweis prüft (kein „art + id“ ohne Fremdschlüssel). Eine Aufgabe aus einer Sitzung zu einem Thema hat zwei.
 *   - Zuständig ist genau eine Person oder eine Rolle (1.12.2026). Bei einer Rolle sehen alle, die sie am Tag
 *     aktiv haben, die Wiedervorlage unter „Meine“.
 *   - Stand offen, erledigt oder entfallen; abgeschlossen_am/_von sagen, wann und von wem (statt erledigt_am/_von).
 *     Wieder öffnen bleibt möglich, wie bei den Aufgaben; jeder Schritt steht im Änderungsprotokoll.
 *   - Wiederholung monatlich, vierteljährlich oder jährlich (1.12.2026): beim Erledigen legt der Dienst die
 *     nächste an. Wiederholen geht nur mit Datum.
 *   - „Nur Vorstand“: sehen nur Personen mit Vorstandsrechten (wie bisher die Aufgaben). Übernommene Aufgaben und
 *     alles mit Bezug auf Thema, Beschluss oder Sitzung sind es immer (CHECK).
 *   - Das Datum darf fehlen (Aufgaben hatten einen freiwilligen Termin).
 *
 * Die Aufgaben werden übernommen; ihre Einträge im Änderungsprotokoll bleiben unter dem Tabellennamen `aufgabe`
 * stehen (die Nummern ändern sich, darum keine Umbenennung in protokoll_tabellenname). Die Übernahme selbst steht
 * als Softwareupdate im Protokoll.
 */
return new class extends Migration
{
    /** @var array<string, string> Verweisspalte => Zieltabelle */
    private const array BEZUG = [
        'thema_id' => 'thema', 'beschluss_id' => 'beschluss', 'antrag_id' => 'antrag', 'sitzung_id' => 'sitzung',
        'dokument_id' => 'dokument', 'buchung_id' => 'buchung', 'veranstaltung_id' => 'veranstaltung',
        'inventargegenstand_id' => 'inventargegenstand',
    ];

    public function up(): void
    {
        DB::statement('ALTER TABLE wiedervorlage DROP CONSTRAINT wiedervorlage_erledigt');
        DB::statement('ALTER TABLE wiedervorlage RENAME COLUMN erledigt_am TO abgeschlossen_am');
        DB::statement('ALTER TABLE wiedervorlage RENAME COLUMN erledigt_von TO abgeschlossen_von');
        DB::statement(<<<'SQL'
            ALTER TABLE wiedervorlage
                ALTER COLUMN datum DROP NOT NULL,
                ALTER COLUMN verantwortlich DROP NOT NULL,
                ADD COLUMN rolle        text    REFERENCES rolle (schluessel),
                ADD COLUMN status       text    NOT NULL DEFAULT 'offen' CHECK (status IN ('offen', 'erledigt', 'entfallen')),
                ADD COLUMN grund        text    CHECK (btrim(grund) <> ''),
                ADD COLUMN wiederholung text    CHECK (wiederholung IN ('monatlich', 'vierteljaehrlich', 'jaehrlich')),
                ADD COLUMN vorstand     boolean NOT NULL DEFAULT false
        SQL);
        foreach (self::BEZUG as $spalte => $ziel) {
            DB::statement("ALTER TABLE wiedervorlage ADD COLUMN {$spalte} bigint REFERENCES {$ziel} (id)");
            DB::statement("CREATE INDEX wiedervorlage_{$spalte}_index ON wiedervorlage ({$spalte})");
        }

        // Daten übernehmen, als Softwareupdate im Protokoll: den Stand aus dem bisherigen „erledigt“, dann die Aufgaben.
        // Abgeschlossen „wann, von wem“ einer Aufgabe aus ihrem letzten Protokolleintrag.
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Softwareupdate, Quelle::System, 'Vorstandsaufgaben als Wiedervorlagen übernehmen',
                kommentar: 'Aufgaben und Wiedervorlagen zusammengelegt (1.12.2026)');
            DB::update("UPDATE wiedervorlage SET status = 'erledigt' WHERE abgeschlossen_am IS NOT NULL");
            DB::insert(<<<'SQL'
                INSERT INTO wiedervorlage (titel, bemerkung, datum, verantwortlich, status, abgeschlossen_am, abgeschlossen_von,
                                           vorstand, thema_id, beschluss_id, antrag_id, sitzung_id, angelegt_am, angelegt_von)
                SELECT a.titel, a.beschreibung, a.termin, a.verantwortlich, a.status,
                       CASE WHEN a.status <> 'offen' THEN coalesce(p.zeitpunkt, a.angelegt_am) END,
                       CASE WHEN a.status <> 'offen' THEN coalesce(p.benutzer_id, a.angelegt_von) END,
                       true, a.thema_id, a.beschluss_id, a.antrag_id, a.sitzung_id, a.angelegt_am, a.angelegt_von
                  FROM aufgabe a
                  LEFT JOIN LATERAL (SELECT e.zeitpunkt, e.benutzer_id FROM aenderungsprotokoll e
                                      WHERE e.tabelle = 'aufgabe' AND e.datensatz = a.id::text
                                      ORDER BY e.lfd_nr DESC LIMIT 1) p ON true
                 ORDER BY a.id
            SQL);
        });
        DB::statement('DROP TABLE aufgabe');

        DB::statement(<<<'SQL'
            ALTER TABLE wiedervorlage
                ADD CONSTRAINT wiedervorlage_zustaendig CHECK (num_nonnulls(verantwortlich, rolle) = 1),
                ADD CONSTRAINT wiedervorlage_abgeschlossen CHECK (
                    (status = 'offen') = (abgeschlossen_am IS NULL) AND (abgeschlossen_am IS NULL) = (abgeschlossen_von IS NULL)),
                ADD CONSTRAINT wiedervorlage_grund_nur_entfallen CHECK (grund IS NULL OR status = 'entfallen'),
                ADD CONSTRAINT wiedervorlage_wiederholung_mit_datum CHECK (wiederholung IS NULL OR datum IS NOT NULL),
                ADD CONSTRAINT wiedervorlage_vorstandssachen CHECK (vorstand OR num_nonnulls(thema_id, beschluss_id, sitzung_id) = 0)
        SQL);

        DB::statement("COMMENT ON TABLE wiedervorlage IS 'Start: Wiedervorlage (auch Aufgabe des Vorstands) mit Datum, Zuständigkeit und Bezug'");
    }
};
