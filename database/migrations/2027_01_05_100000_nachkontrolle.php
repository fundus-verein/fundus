<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nachkontrolle bei abgeschalteter Zweitfreigabe (Fachkonzept 4.2, I64).
 *
 * Ist eine Vier-Augen-Freigabe abgeschaltet, führt eine Person die Aktion allein aus. Die Dienste kennzeichnen
 * den Vorgang schon heute als „ohne Zweitfreigabe“ (Spalte ohne_zweitfreigabe in der jeweiligen Tabelle). Neu:
 *
 *   nachkontrolle           Sicht (VIEW) über alle so gekennzeichneten Vorgänge: Art, Vorgang, wer, wann, Eckdaten.
 *                           Sie liest nur die Haupttabellen und speichert nichts doppelt; ein neuer Vorgangstyp mit
 *                           Nachkontrolle kommt hier dazu.
 *   nachkontrolle_meldung   je Vorgang die Meldung an den Empfänger (Vereinsparameter freigabe.nachkontrolle_empfaenger),
 *                           nur angefügt, nie geändert: Sie belegt, dass und wann eine zweite Person informiert wurde.
 *
 * Außerdem das Leserecht „Nachkontrolle sehen“ (Vorgabe Vorsitz, Stellvertretung, Kassenprüfung) für die Liste im
 * Kassenbuch, die zum Kassenprüfungspaket gehört (10.14).
 *
 * Und: Der Katalog antragsstatus_uebergang wird ans Änderungsprotokoll angeschlossen (AGENTS.md: jede Katalogtabelle).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE VIEW nachkontrolle AS
                SELECT 'rollenvergabe'::text AS art, z.id AS vorgang_id, z.beantragt_von AS ausgeloest_von,
                       z.beantragt_am AS ausgeloest_am,
                       'Rolle „' || r.bezeichnung || '“ für ' || u.name || ' ab ' || to_char(lower(z.gueltig), 'DD.MM.YYYY') AS eckdaten
                  FROM rollenzuweisung z
                  JOIN rolle r ON r.schluessel = z.rolle
                  JOIN users u ON u.id = z.user_id
                 WHERE z.ohne_zweitfreigabe
                UNION ALL
                SELECT 'eigenbeleg', b.id, b.angelegt_von, b.angelegt_am,
                       'Eigenbeleg ' || b.belegnummer || ' vom ' || to_char(b.belegdatum, 'DD.MM.YYYY') || ': ' || coalesce(b.eigenbeleg_begruendung, '')
                  FROM beleg b
                 WHERE b.ohne_zweitfreigabe
                UNION ALL
                SELECT 'finanzielle_parameter', p.id, p.beantragt_von, p.beantragt_am,
                       'Vereinsparameter „' || coalesce(d.bezeichnung, p.schluessel) || '“ ab ' || to_char(p.ab, 'DD.MM.YYYY') || ': ' || p.wert::text
                  FROM parameter_antrag p
                  LEFT JOIN parameter_definition d ON d.schluessel = p.schluessel
                 WHERE p.ohne_zweitfreigabe
                UNION ALL
                SELECT 'beitragssaetze', s.id, s.beantragt_von, s.beantragt_am,
                       'Beitragssätze ab ' || to_char(s.ab, 'DD.MM.YYYY')
                  FROM beitragssatz_antrag s
                 WHERE s.ohne_zweitfreigabe
                UNION ALL
                SELECT 'bankverbindung_verein', g.id, g.beantragt_von, g.beantragt_am,
                       'Bankverbindung des Vereins ab ' || to_char(g.ab, 'DD.MM.YYYY') || coalesce(' (' || g.bank || ')', '')
                  FROM geldkonto_antrag g
                 WHERE g.ohne_zweitfreigabe
                UNION ALL
                SELECT 'lastschriftlauf', e.id, e.von, e.am,
                       'Lastschriftlauf ' || l.id || ': ' || l.anzahl || ' Lastschriften, Summe '
                       || to_char(l.summe, 'FM999G999G990D00') || ' €, Fälligkeit ' || to_char(l.faelligkeit, 'DD.MM.YYYY')
                  FROM lastschriftlauf_ereignis e
                  JOIN lastschriftlauf l ON l.id = e.lastschriftlauf_id
                 WHERE e.ohne_zweitfreigabe
                UNION ALL
                SELECT 'ausbuchung', a.id, a.beantragt_von, a.beantragt_am,
                       'Ausbuchung über ' || to_char(a.betrag, 'FM999G990D00') || ' €: ' || a.grund
                  FROM ausbuchung a
                 WHERE a.ohne_zweitfreigabe
                UNION ALL
                SELECT 'auszahlung', x.id, x.erfasst_von, coalesce(x.freigabe_am, x.ausgezahlt_am::timestamptz),
                       'Auszahlung zu Antrag ' || an.nummer || ' über ' || to_char(x.betrag, 'FM999G999G990D00') || ' €'
                  FROM antrag_auszahlung x
                  JOIN antrag an ON an.id = x.antrag_id
                 WHERE x.ohne_zweitfreigabe
                UNION ALL
                -- Im Portal gemeldete Bankverbindung, ohne Prüfung übernommen (freigabe.portal_bankverbindung aus)
                SELECT 'portal_bankverbindung', k.id, NULL::bigint, k.erledigt_am,
                       'Neue Bankverbindung im Portal ab ' || to_char(k.gilt_ab, 'DD.MM.YYYY') || ' (Partner ' || k.partner_id || ')'
                  FROM kontoaenderung k
                 WHERE k.status = 'uebernommen' AND k.erledigt_von IS NULL
        SQL);
        Rechte::lesen('nachkontrolle');

        DB::statement(<<<'SQL'
            CREATE TABLE nachkontrolle_meldung (
                art         text        NOT NULL CHECK (btrim(art) <> ''),
                vorgang_id  bigint      NOT NULL,
                gemeldet_am timestamptz NOT NULL DEFAULT now(),
                empfaenger  text        NOT NULL CHECK (btrim(empfaenger) <> ''),
                PRIMARY KEY (art, vorgang_id)
            )
        SQL);
        DB::statement('CREATE TRIGGER nachkontrolle_meldung_unveraenderlich BEFORE UPDATE OR DELETE ON nachkontrolle_meldung FOR EACH ROW EXECUTE FUNCTION unveraenderlich()');
        Protokoll::fuehren('nachkontrolle_meldung', 'vorgang_id');
        Rechte::anfuegen('nachkontrolle_meldung');

        DB::insert(<<<'SQL'
            INSERT INTO recht (schluessel, bezeichnung, art, fachdaten, bereich, kapitel, reihenfolge)
            SELECT 'nachkontrolle_sehen', 'Nachkontrolle (Vorgänge ohne Zweitfreigabe) sehen', 'lesen', true,
                   'Kassenbuch', '4.2, I64, 10.14', max(reihenfolge) + 1
              FROM recht
        SQL);
        foreach (['vorsitz', 'stellv_vorsitz', 'kassenpruefung'] as $rolle) {
            DB::insert("insert into rollenrecht (rolle, recht, gueltig) values (?, 'nachkontrolle_sehen', daterange(null, null))", [$rolle]);
        }

        Protokoll::fuehren('antragsstatus_uebergang', 'von');
    }
};
