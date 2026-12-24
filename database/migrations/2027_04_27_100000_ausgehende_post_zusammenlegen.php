<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ausgehende Post in einer Struktur (Datenmodell-Durchsicht 1.12.2026, Befund 3; 2.12.2026).
 *
 * Weiterleitungen eingegangener Mails (`mailweiterleitung`, `mailweiterleitung_ereignis`) und Antworten auf Kontaktanfragen
 * (`formulareingang_antwort`, `formulareingang_antwort_ereignis`) waren Nachbauten von `nachricht`: eigene Freigabe, eigene
 * Fehlerzählung, eigener Versand. Es gab sie nur, weil eine Nachricht immer einen Partner und eine Vorlage hatte. Jetzt
 * sind beide Nachrichten mit den Zwecken `weiterleitung` und `kontaktantwort`:
 *
 *   - `partner_id` und `vorlage_fassung_id` sind optional, aber nur bei diesen beiden Zwecken (CHECKs).
 *   - neu `user_id` (Weiterleitung an einen Benutzer) und `formulareingang_id` (die beantwortete Kontaktanfrage);
 *     `eingangsmail_id` nennt bei einer Weiterleitung die weitergeleitete Mail, die als .eml in `nachricht_anlage` hängt.
 *   - Freigabe in `nachricht_ausgang`, Versand und Fehler in `nachricht_zustellung`, wie bei jeder Einzelnachricht.
 *
 * `systemmail` bleibt getrennt: ohne Freigabe, Links unkenntlich, ohne Änderungsprotokoll, beim Anonymisieren gelöscht.
 *
 * Neu ist die Tabellenfunktion `nachricht_stand` (E-53): der Stand einer Nachricht an einer Stelle statt an vieren.
 *
 * Die Altdaten werden übernommen und gezählt; stimmt eine Zahl nicht, bricht die Migration ab und nichts ist geändert.
 * Danach werden die vier Tabellen gelöscht. Ihre Einträge im Änderungsprotokoll bleiben; jede übernommene Zeile
 * trägt dort den Kommentar „übernommen aus mailweiterleitung 12“ bzw. „… formulareingang_antwort 3“.
 */
return new class extends Migration
{
    /** Zwecke ohne Vorlage und ohne Kanalwahl (App\Kommunikation\Nachrichten::OHNE_VORLAGE) */
    private const string OHNE_VORLAGE = "('weiterleitung', 'kontaktantwort')";

    public function up(): void
    {
        $this->spalten();
        $this->zwecke();
        $this->stand();
        $this->uebernehmen();
        $this->sperrgrund();
        $this->aufraeumen();
    }

    private function spalten(): void
    {
        $ohne = self::OHNE_VORLAGE;
        DB::unprepared(<<<SQL
            ALTER TABLE nachricht
                ALTER COLUMN partner_id DROP NOT NULL,
                ALTER COLUMN vorlage_fassung_id DROP NOT NULL,
                ADD COLUMN user_id bigint REFERENCES users (id),
                ADD COLUMN formulareingang_id bigint REFERENCES formulareingang (id),
                -- Genau die beiden Zwecke ohne Vorlage haben keine; sie laufen nie durch die Kanalwahl und gehen nur per Mail
                ADD CONSTRAINT nachricht_ohne_vorlage CHECK ((vorlage_fassung_id IS NULL) = (zweck IN {$ohne})),
                ADD CONSTRAINT nachricht_ohne_vorlage_nur_email CHECK (zweck NOT IN {$ohne} OR (kanal = 'email' AND aussendung_id IS NULL)),
                -- Ohne Partner nur diese beiden; eine Kontaktanfrage hat nie einen Partner (CHECK an formulareingang)
                ADD CONSTRAINT nachricht_ohne_partner CHECK (partner_id IS NOT NULL OR zweck IN {$ohne}),
                ADD CONSTRAINT nachricht_kontaktantwort_ohne_partner CHECK (zweck <> 'kontaktantwort' OR partner_id IS NULL),
                ADD CONSTRAINT nachricht_kontaktantwort_mit_eingang CHECK ((zweck = 'kontaktantwort') = (formulareingang_id IS NOT NULL)),
                -- Eine Weiterleitung geht an einen Partner, einen Benutzer oder eine freie Adresse, nie an zwei davon
                ADD CONSTRAINT nachricht_benutzer_nur_weiterleitung CHECK (user_id IS NULL OR (zweck = 'weiterleitung' AND partner_id IS NULL)),
                ADD CONSTRAINT nachricht_ohne_vorlage_adresse CHECK (zweck NOT IN {$ohne} OR ziel ~ '^[^@\\s<>]+@[^@\\s<>]+\\.[^@\\s<>]+$'),
                DROP CONSTRAINT nachricht_antwort_mit_mail,
                -- Antwort und Weiterleitung nennen ihre Eingangsmail, sonst keine Nachricht
                ADD CONSTRAINT nachricht_eingangsmail_passt CHECK ((zweck IN ('antwort', 'weiterleitung')) = (eingangsmail_id IS NOT NULL));

            -- Eine Antwort je Mail, aber weiterleiten darf man dieselbe Mail mehrmals
            DROP INDEX nachricht_je_mail_eine_antwort;
            CREATE UNIQUE INDEX nachricht_je_mail_eine_antwort ON nachricht (eingangsmail_id) WHERE zweck = 'antwort';
            CREATE INDEX nachricht_eingangsmail_index ON nachricht (eingangsmail_id) WHERE eingangsmail_id IS NOT NULL;
            CREATE INDEX nachricht_formulareingang_index ON nachricht (formulareingang_id) WHERE formulareingang_id IS NOT NULL;

            -- Wie bisher an formulareingang_antwort: nur auf eine bestätigte Kontaktanfrage, auch nach dem Erledigen
            CREATE FUNCTION pruefe_nachricht_kontaktantwort() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS \$\$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM formulareingang
                                WHERE id = NEW.formulareingang_id AND art = 'kontakt' AND status <> 'unbestaetigt') THEN
                    RAISE EXCEPTION 'Antworten gibt es nur auf bestätigte Kontaktanfragen.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            \$\$;
            CREATE TRIGGER nachricht_kontaktantwort_pruefen BEFORE INSERT ON nachricht
                FOR EACH ROW WHEN (NEW.formulareingang_id IS NOT NULL) EXECUTE FUNCTION pruefe_nachricht_kontaktantwort();

            COMMENT ON COLUMN nachricht.partner_id IS 'Empfänger; leer nur bei Weiterleitung an Benutzer oder freie Adresse und bei Antwort auf Kontaktanfrage';
            COMMENT ON COLUMN nachricht.user_id IS 'Weiterleitung an einen Benutzer von Fundus (seine Anmelde-Adresse)';
            COMMENT ON COLUMN nachricht.formulareingang_id IS 'Antwort auf diese Kontaktanfrage aus dem öffentlichen Formular';
            COMMENT ON COLUMN nachricht.eingangsmail_id IS 'Antwort: die beantwortete Mail; Weiterleitung: die weitergeleitete Mail (als .eml in nachricht_anlage)';
        SQL);
    }

    private function zwecke(): void
    {
        foreach ([
            ['weiterleitung', 'Weiterleitung einer E-Mail', 900],
            ['kontaktantwort', 'Antwort auf eine Kontaktanfrage', 910],
        ] as [$schluessel, $bezeichnung, $reihenfolge]) {
            DB::insert(
                "insert into kommunikationszweck (schluessel, bezeichnung, pflicht, einwilligung_noetig, einwilligungszweck, kanaele, standardkanal, gruppe, reihenfolge)
                 values (?, ?, false, 'nie', null, '{email}', 'email', 'verein', ?)",
                [$schluessel, $bezeichnung, $reihenfolge],
            );
        }
    }

    /**
     * Stand einer Nachricht (E-53, Tabellenfunktion statt skalarer Funktion: PostgreSQL bettet sie ein). Bisher leiteten
     * Postausgang, Ausgang und die Liste der Formulareingänge ihn je selbst her. Parameter statt current_date, weil die
     * Zahl der Versuche ein Vereinsparameter ist und die Anwendung „heute“ selbst bestimmt.
     */
    private function stand(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION nachricht_stand(p_nachricht_id bigint, p_heute date, p_versuche integer)
            RETURNS TABLE (stand text, stand_am timestamptz, fehlversuche bigint, versendet_am timestamptz)
            LANGUAGE sql STABLE PARALLEL SAFE ROWS 1
            AS $$
                SELECT k.stand,
                       CASE k.stand
                           WHEN 'ausgang' THEN a.abgelegt_am
                           WHEN 'verworfen' THEN coalesce(a.entschieden_am, au.entschieden_am)
                           WHEN 'aussendung_offen' THEN au.vorbereitet_am
                           WHEN 'unzustellbar' THEN zu.unzustellbar_am
                           WHEN 'versendet' THEN zu.versendet_am
                           WHEN 'fehlgeschlagen' THEN zu.fehler_am
                           WHEN 'geplant' THEN au.versandtag::timestamptz
                           WHEN 'zur_post' THEN bs.zur_post_am::timestamptz
                           WHEN 'gedruckt' THEN bs.gedruckt_am::timestamptz
                           WHEN 'im_stapel' THEN bs.erstellt_am
                           WHEN 'wartet' THEN coalesce(zu.fehler_am, a.entschieden_am, au.entschieden_am, n.erzeugt_am)
                           ELSE coalesce(a.entschieden_am, au.entschieden_am, n.erzeugt_am)
                       END,
                       coalesce(zu.fehler, 0), zu.versendet_am
                  FROM fundus.nachricht n
                  LEFT JOIN fundus.nachricht_ausgang a ON a.nachricht_id = n.id
                  LEFT JOIN fundus.aussendung au ON au.id = n.aussendung_id
                  LEFT JOIN LATERAL (
                      SELECT max(u.zeitpunkt) FILTER (WHERE u.ereignis = 'versendet') AS versendet_am,
                             max(u.zeitpunkt) FILTER (WHERE u.ereignis = 'unzustellbar') AS unzustellbar_am,
                             max(u.zeitpunkt) FILTER (WHERE u.ereignis = 'fehlgeschlagen') AS fehler_am,
                             count(*) FILTER (WHERE u.ereignis = 'fehlgeschlagen') AS fehler
                        FROM fundus.nachricht_zustellung u WHERE u.nachricht_id = n.id
                  ) zu ON n.kanal = 'email'
                  LEFT JOIN LATERAL (
                      SELECT st.gedruckt_am, st.zur_post_am, st.erstellt_am
                        FROM fundus.briefstapel_brief bb JOIN fundus.briefstapel st ON st.id = bb.briefstapel_id
                       WHERE bb.nachricht_id = n.id AND st.ersetzt_am IS NULL
                       ORDER BY st.id DESC LIMIT 1
                  ) bs ON n.kanal = 'brief'
                 CROSS JOIN LATERAL (
                      SELECT CASE
                          WHEN a.nachricht_id IS NOT NULL AND a.entscheidung IS NULL THEN 'ausgang'
                          WHEN a.entscheidung = 'verworfen' OR au.entscheidung = 'verworfen' THEN 'verworfen'
                          WHEN n.aussendung_id IS NOT NULL AND au.entscheidung IS NULL THEN 'aussendung_offen'
                          WHEN n.kanal = 'email' AND zu.unzustellbar_am IS NOT NULL THEN 'unzustellbar'
                          WHEN n.kanal = 'email' AND zu.versendet_am IS NOT NULL THEN 'versendet'
                          WHEN n.kanal = 'email' AND zu.fehler >= p_versuche THEN 'fehlgeschlagen'
                          WHEN n.kanal = 'email' AND au.versandtag > p_heute THEN 'geplant'
                          WHEN n.kanal = 'email' THEN 'wartet'
                          WHEN bs.zur_post_am IS NOT NULL THEN 'zur_post'
                          WHEN bs.gedruckt_am IS NOT NULL THEN 'gedruckt'
                          WHEN bs.erstellt_am IS NOT NULL THEN 'im_stapel'
                          ELSE 'brief_offen'
                      END AS stand
                  ) k
                 WHERE n.id = p_nachricht_id
            $$;

            COMMENT ON FUNCTION nachricht_stand(bigint, date, integer) IS 'Kommunikation: Stand einer Nachricht (Ausgang, Aussendung, Zustellung, Briefstapel) mit Zeitpunkt und Fehlversuchen';
        SQL);
        DB::statement('GRANT EXECUTE ON FUNCTION nachricht_stand(bigint, date, integer) TO '.Rechte::ANWENDUNG);
    }

    private function uebernehmen(): void
    {
        $vorher = $this->zaehlenAlt();

        DB::transaction(function (): void {
            foreach (DB::select(
                'select w.*, e.betreff, e.absender_adresse, e.absender_name, e.gesendet_am, e.empfangen_am, u.name as von_name,
                        (select v.id from dokument_version v where v.dokument_id = e.dokument_id order by v.nummer limit 1) as version_id
                   from mailweiterleitung w join eingangsmail e on e.id = w.eingangsmail_id left join users u on u.id = w.erstellt_von
                  order by w.id',
            ) as $w) {
                Kontext::vorgang(Aenderungsart::Softwareupdate, Quelle::System, 'Ausgehende Post zusammenlegen',
                    bezug: 'e-mail:'.$w->eingangsmail_id, kommentar: 'übernommen aus mailweiterleitung '.$w->id);
                $text = self::weiterleitungstext($w);
                $id = (int) DB::table('nachricht')->insertGetId([
                    'partner_id' => $w->partner_id, 'user_id' => $w->user_id, 'zweck' => 'weiterleitung', 'kanal' => 'email', 'ziel' => $w->ziel,
                    'betreff' => self::weiterleitungsbetreff((string) $w->betreff), 'inhalt_html' => nl2br(e($text)), 'inhalt_text' => $text,
                    'quelltext' => $w->begleittext, 'eingangsmail_id' => $w->eingangsmail_id, 'erzeugt_am' => $w->erstellt_am,
                ]);
                if ($w->version_id !== null) {
                    DB::table('nachricht_anlage')->insert(['nachricht_id' => $id, 'dokument_version_id' => $w->version_id, 'reihenfolge' => 1]);
                }
                $this->ausgangUndZustellung($id, (int) $w->erstellt_von, (string) $w->erstellt_am,
                    DB::table('mailweiterleitung_ereignis')->where('mailweiterleitung_id', $w->id)->orderBy('id')->get()->values()->all());
            }

            foreach (DB::select('select a.*, f.email from formulareingang_antwort a join formulareingang f on f.id = a.formulareingang_id order by a.id') as $a) {
                Kontext::vorgang(Aenderungsart::Softwareupdate, Quelle::System, 'Ausgehende Post zusammenlegen',
                    bezug: 'formulareingang:'.$a->formulareingang_id, kommentar: 'übernommen aus formulareingang_antwort '.$a->id);
                $id = (int) DB::table('nachricht')->insertGetId([
                    'zweck' => 'kontaktantwort', 'kanal' => 'email', 'ziel' => $a->email, 'formulareingang_id' => $a->formulareingang_id,
                    'betreff' => $a->betreff, 'inhalt_html' => $a->inhalt_html, 'inhalt_text' => $a->inhalt_text, 'quelltext' => $a->text,
                    'erzeugt_am' => $a->erstellt_am,
                ]);
                $this->ausgangUndZustellung($id, (int) $a->erstellt_von, (string) $a->erstellt_am,
                    DB::table('formulareingang_antwort_ereignis')->where('formulareingang_antwort_id', $a->id)->orderBy('id')->get()->values()->all());
            }
        });

        $nachher = $this->zaehlenNeu();
        foreach (['weiterleitung', 'kontaktantwort'] as $art) {
            foreach (['zeilen', 'freigegeben', 'verworfen', 'versendet', 'fehlgeschlagen'] as $was) {
                if ($vorher[$art][$was] !== $nachher[$art][$was]) {
                    throw new RuntimeException("Übernahme {$art}: {$was} vorher {$vorher[$art][$was]}, nachher {$nachher[$art][$was]}. Nichts geändert.");
                }
            }
        }
    }

    /**
     * Ausgang mit Entscheidung, danach die Versandversuche. Reihenfolge wie im Betrieb: Die Datenbank nimmt ein
     * Zustellereignis nur für eine freigegebene Nachricht an.
     *
     * @param  array<int, stdClass>  $ereignisse
     */
    private function ausgangUndZustellung(int $nachrichtId, int $erstelltVon, string $erstelltAm, array $ereignisse): void
    {
        $entscheidung = collect($ereignisse)->first(fn (stdClass $x): bool => in_array($x->ereignis, ['freigegeben', 'verworfen'], true));
        DB::table('nachricht_ausgang')->insert([
            'nachricht_id' => $nachrichtId, 'erstellt_von' => $erstelltVon, 'abgelegt_am' => $erstelltAm,
            'entschieden_am' => $entscheidung?->zeitpunkt, 'entschieden_von' => $entscheidung?->durch, 'entscheidung' => $entscheidung?->ereignis,
            'entscheidungsgrund' => $entscheidung?->ereignis === 'verworfen' && trim((string) $entscheidung->detail) !== '' ? $entscheidung->detail : null,
        ]);
        foreach ($ereignisse as $x) {
            if (in_array($x->ereignis, ['versendet', 'fehlgeschlagen'], true)) {
                DB::table('nachricht_zustellung')->insert([
                    'nachricht_id' => $nachrichtId, 'ereignis' => $x->ereignis, 'zeitpunkt' => $x->zeitpunkt, 'message_id' => $x->message_id,
                    'detail' => $x->ereignis === 'fehlgeschlagen' ? (trim((string) $x->detail) !== '' ? $x->detail : '(ohne Angabe)') : $x->detail,
                ]);
            }
        }
    }

    /**
     * Zahlen vor der Übernahme aus den alten Tabellen
     *
     * @return array<string, array<string, int>>
     */
    private function zaehlenAlt(): array
    {
        $alt = fn (string $tabelle, string $ereignisse): array => ['zeilen' => (int) DB::scalar("select count(*) from {$tabelle}")]
            + collect(['freigegeben', 'verworfen', 'versendet', 'fehlgeschlagen'])
                ->mapWithKeys(fn (string $e): array => [$e => (int) DB::scalar("select count(*) from {$ereignisse} where ereignis = ?", [$e])])->all();

        return [
            'weiterleitung' => $alt('mailweiterleitung', 'mailweiterleitung_ereignis'),
            'kontaktantwort' => $alt('formulareingang_antwort', 'formulareingang_antwort_ereignis'),
        ];
    }

    /**
     * Dieselben Zahlen danach aus nachricht, nachricht_ausgang und nachricht_zustellung
     *
     * @return array<string, array<string, int>>
     */
    private function zaehlenNeu(): array
    {
        $neu = fn (string $zweck): array => [
            'zeilen' => (int) DB::scalar('select count(*) from nachricht where zweck = ?', [$zweck]),
            'freigegeben' => (int) DB::scalar("select count(*) from nachricht_ausgang a join nachricht n on n.id = a.nachricht_id where n.zweck = ? and a.entscheidung = 'freigegeben'", [$zweck]),
            'verworfen' => (int) DB::scalar("select count(*) from nachricht_ausgang a join nachricht n on n.id = a.nachricht_id where n.zweck = ? and a.entscheidung = 'verworfen'", [$zweck]),
            'versendet' => (int) DB::scalar("select count(*) from nachricht_zustellung z join nachricht n on n.id = z.nachricht_id where n.zweck = ? and z.ereignis = 'versendet'", [$zweck]),
            'fehlgeschlagen' => (int) DB::scalar("select count(*) from nachricht_zustellung z join nachricht n on n.id = z.nachricht_id where n.zweck = ? and z.ereignis = 'fehlgeschlagen'", [$zweck]),
        ];

        return ['weiterleitung' => $neu('weiterleitung'), 'kontaktantwort' => $neu('kontaktantwort')];
    }

    /**
     * Sperrgrund im Eingang: „schon weitergeleitet“ liest jetzt `nachricht` (Zweck weiterleitung); „schon beantwortet“
     * zählt nur noch Antworten, weil auch Weiterleitungen eine eingangsmail_id tragen. Sonst unverändert aus
     * 2027_04_19_130000_sperrgrund_ohne_rekursion.
     */
    private function sperrgrund(): void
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
                                  WHERE m.dokument_id = d.id AND n.zweck = 'antwort') THEN 'schon beantwortet'
                    WHEN EXISTS (SELECT 1 FROM eingangsmail m JOIN nachricht n ON n.eingangsmail_id = m.id
                                  WHERE m.dokument_id = d.id AND n.zweck = 'weiterleitung') THEN 'schon weitergeleitet'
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

    private function aufraeumen(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE mailweiterleitung_ereignis;
            DROP TABLE mailweiterleitung;
            DROP FUNCTION pruefe_mailweiterleitung_ereignis();
            DROP TABLE formulareingang_antwort_ereignis;
            DROP TABLE formulareingang_antwort;
            DROP FUNCTION pruefe_formulareingang_antwort_ereignis();
            DROP FUNCTION pruefe_formulareingang_antwort();
        SQL);
    }

    /** Text der Weiterleitung, wie App\Postfach\Weiterleitungen ihn am 2.12.2026 beim Versand baute (hier eingefroren) */
    private static function weiterleitungstext(stdClass $w): string
    {
        $absender = $w->absender_name !== null && $w->absender_name !== ''
            ? $w->absender_name.' <'.$w->absender_adresse.'>' : (string) $w->absender_adresse;
        $datum = CarbonImmutable::parse((string) ($w->gesendet_am ?? $w->empfangen_am))->setTimezone((string) config('app.timezone'))->format('d.m.Y H:i');

        return trim(implode("\n", array_filter([
            $w->begleittext,
            $w->begleittext !== null ? '' : null,
            '-------- Weitergeleitete Nachricht --------',
            'Von: '.$absender,
            'Datum: '.$datum,
            'Betreff: '.((string) $w->betreff !== '' ? $w->betreff : '(ohne Betreff)'),
            '',
            'Die Nachricht hängt vollständig mit allen Anlagen an (.eml).'.($w->von_name !== null ? ' Weitergeleitet von '.$w->von_name.'.' : ''),
        ], fn (?string $zeile): bool => $zeile !== null)));
    }

    private static function weiterleitungsbetreff(string $betreff): string
    {
        $ohne = trim((string) preg_replace('/^(\s*(wg|fwd?|weitergeleitet)\s*:\s*)+/iu', '', $betreff));

        return 'WG: '.($ohne === '' ? '(ohne Betreff)' : $ohne);
    }

    public function down(): void
    {
        throw new RuntimeException('Nicht umkehrbar: Weiterleitungen und Kontaktantworten sind in nachricht aufgegangen.');
    }
};
