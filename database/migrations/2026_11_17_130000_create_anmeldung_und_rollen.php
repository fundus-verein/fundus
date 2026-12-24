<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Anmeldung, Rollen und Rechte (Fachkonzept 4.1–4.3, 17.5).
 *
 * Fünf Bausteine:
 *
 *   rolle            Katalog der Verwaltungsrollen (Vorsitz, Kasse, Kassenprüfung …), fest
 *   recht            Katalog der Rechte (Mitgliederliste sehen, Kassenbuch buchen …), fest
 *   rollenrecht      welche Rolle welches Recht hat, mit "gilt ab" (die Rechtematrix 4.3)
 *   rollenzuweisung  wer welche Rolle von wann bis wann hat, mit Vier-Augen-Freigabe
 *   anmeldeprotokoll Anmeldungen, Fehlversuche, Abmeldungen (17.5)
 *
 * Mitglied, Spender, Antragsteller und Helfer sind KEINE vergebenen Rollen: Sie ergeben sich
 * später aus Mitgliedschaft, Spende, Antrag und Dienst. Jede Rolle in dieser Tabelle ist deshalb
 * eine Verwaltungsrolle, und jedes Konto mit einer solchen Rolle braucht den zweiten Faktor.
 *
 * Was die Datenbank selbst durchsetzt (Leitplanken, nicht abschaltbar):
 *   - Prüfrollen (nur lesend) bekommen nie ein schreibendes Recht.
 *   - Administrator und Betreiber bekommen nie ein Recht auf Fachdaten (4.1).
 *   - Niemand gibt sich selbst eine Rolle; freigeben muss eine andere Person (I63, I65).
 *     Einzige Ausnahme ist die Ersteinrichtung: Administrator und Vorsitz, zwei verschiedene
 *     Personen, damit es danach jemanden gibt, der freigeben kann.
 *   - Wer in einem Zeitraum die Kasse hatte, prüft diesen Zeitraum nicht (I62).
 *   - Eine entschiedene Zuweisung ändert sich nicht mehr; sie kann nur früher enden.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->protokollMitGeschuetztenSpalten();
        $this->benutzerkonten();
        $this->katalogeUndMatrix();
        $this->rollenzuweisung();
        $this->anmeldeprotokoll();
    }

    /**
     * Die Protokollfunktion lernt "geschützte Spalten": Kennwort-Hash und Zwei-Faktor-Geheimnis
     * dürfen nicht in ein Protokoll, das nie gelöscht wird. Statt des Werts steht dort
     * "(geschützt)" oder "(geändert)". Sonst unverändert gegenüber 2026_11_17_100000.
     */
    private function protokollMitGeschuetztenSpalten(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION protokolliere() RETURNS trigger
            LANGUAGE plpgsql SECURITY DEFINER SET search_path = fundus, public
            AS $$
            DECLARE
              e          aenderungsprotokoll;
              letzter    aenderungsprotokoll;
              zeile      jsonb := to_jsonb(coalesce(NEW, OLD));
              schluessel text := coalesce(TG_ARGV[0], 'id');
              geschuetzt text[] := CASE WHEN TG_NARGS > 1 AND TG_ARGV[1] <> ''
                                        THEN string_to_array(TG_ARGV[1], ',') ELSE '{}' END;
              zeile_alt  jsonb := CASE WHEN TG_OP <> 'INSERT' THEN to_jsonb(OLD) END;
              zeile_neu  jsonb := CASE WHEN TG_OP <> 'DELETE' THEN to_jsonb(NEW) END;
              spalte     text;
            BEGIN
              FOREACH spalte IN ARRAY geschuetzt LOOP
                IF (zeile_alt -> spalte) <> 'null'::jsonb THEN  -- fehlt der Schlüssel, ist der Vergleich NULL
                  zeile_alt := jsonb_set(zeile_alt, ARRAY[spalte], '"(geschützt)"');
                END IF;
                IF (zeile_neu -> spalte) <> 'null'::jsonb THEN
                  zeile_neu := jsonb_set(zeile_neu, ARRAY[spalte],
                    CASE WHEN TG_OP = 'UPDATE' AND to_jsonb(NEW) -> spalte IS DISTINCT FROM to_jsonb(OLD) -> spalte
                         THEN '"(geändert)"'::jsonb ELSE '"(geschützt)"'::jsonb END);
                END IF;
              END LOOP;

              PERFORM pg_advisory_xact_lock(hashtextextended('fundus:aenderungsprotokoll', 0));
              SELECT * INTO letzter FROM aenderungsprotokoll ORDER BY lfd_nr DESC LIMIT 1;

              e.lfd_nr        := coalesce(letzter.lfd_nr, 0) + 1;
              e.vorher_hash   := coalesce(letzter.hash, '\x00'::bytea);
              e.tabelle       := TG_TABLE_NAME;
              e.datensatz     := zeile ->> schluessel;
              e.aktion        := TG_OP;
              e.alt           := zeile_alt;
              e.neu           := zeile_neu;
              e.benutzer_id   := fundus_kontext('benutzer_id')::bigint;
              e.aenderungsart := fundus_kontext('aenderungsart');
              e.quelle        := fundus_kontext('quelle');
              e.vorgang       := fundus_kontext('vorgang');
              e.bezug         := fundus_kontext('bezug');
              e.kommentar     := fundus_kontext('kommentar');
              e.zeitpunkt     := date_trunc('microseconds', clock_timestamp());
              e.transaktion   := txid_current();
              e.hash          := protokoll_hash(e);

              INSERT INTO aenderungsprotokoll SELECT e.*;
              RETURN NULL;
            END
            $$
        SQL);
    }

    /**
     * Benutzerkonten: Zwei-Faktor (App-Code) und Sperre. Ab jetzt im Änderungsprotokoll,
     * aber ohne Kennwort, Merk-Token und Zwei-Faktor-Daten.
     */
    private function benutzerkonten(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE users
              ADD COLUMN app_authentication_secret         text,         -- verschlüsselt (Laravel encrypt)
              ADD COLUMN app_authentication_recovery_codes text,         -- verschlüsselt, Codes einzeln gehasht
              ADD COLUMN gesperrt_ab                       timestamptz   -- ab hier keine Anmeldung mehr
        SQL);
        DB::statement('CREATE UNIQUE INDEX users_email_klein ON users (lower(email))');

        Protokoll::fuehren('users', geschuetzt: [
            'password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes',
        ]);
    }

    private function katalogeUndMatrix(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE rolle (
                schluessel         text    PRIMARY KEY CHECK (schluessel ~ '^[a-z_]+$'),
                bezeichnung        text    NOT NULL UNIQUE,
                beschreibung       text    NOT NULL,
                fachdaten          boolean NOT NULL,   -- false: Administrator, Betreiber (4.1)
                nur_lesend         boolean NOT NULL,   -- Prüfrollen: Kassenprüfung, Betriebsprüfung, Steuerberatung
                mit_bezugszeitraum boolean NOT NULL,   -- Zuweisung nennt den geprüften Zeitraum (I62, 10.14)
                reihenfolge        integer NOT NULL UNIQUE
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE recht (
                schluessel  text    PRIMARY KEY CHECK (schluessel ~ '^[a-z_]+$'),
                bezeichnung text    NOT NULL UNIQUE,
                art         text    NOT NULL CHECK (art IN ('lesen', 'schreiben')),
                fachdaten   boolean NOT NULL,          -- berührt Daten von Mitgliedern, Geld, Anträgen …
                bereich     text    NOT NULL,          -- Hauptbereich der Oberfläche
                kapitel     text    NOT NULL,          -- Fundstelle im Fachkonzept
                reihenfolge integer NOT NULL UNIQUE
            )
        SQL);

        // Die Rechtematrix mit "gilt ab". Ändern kann sie später nur, wer Rechte verwalten darf,
        // mit zweiter Person (I65); in diesem Schritt liest die Anwendung sie nur.
        DB::statement(<<<'SQL'
            CREATE TABLE rollenrecht (
                rolle   text      NOT NULL REFERENCES rolle (schluessel),
                recht   text      NOT NULL REFERENCES recht (schluessel),
                gueltig daterange NOT NULL CHECK (NOT isempty(gueltig)),
                CONSTRAINT rollenrecht_eindeutig PRIMARY KEY (rolle, recht, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        // Leitplanken der Matrix (4.1, 4.3)
        DB::statement(<<<'SQL'
            CREATE FUNCTION pruefe_rollenrecht() RETURNS trigger
            LANGUAGE plpgsql SET search_path = fundus, public
            AS $$
            DECLARE
              ro rolle;
              re recht;
            BEGIN
              SELECT * INTO ro FROM rolle WHERE schluessel = NEW.rolle;
              SELECT * INTO re FROM recht WHERE schluessel = NEW.recht;
              IF ro.nur_lesend AND re.art = 'schreiben' THEN
                RAISE EXCEPTION 'Die Rolle % ist eine Prüfrolle und darf nur lesen (Recht: %).', ro.bezeichnung, re.bezeichnung
                  USING ERRCODE = 'check_violation';
              END IF;
              IF NOT ro.fachdaten AND re.fachdaten THEN
                RAISE EXCEPTION 'Die Rolle % gibt keinen Zugang zu Fachdaten (Recht: %).', ro.bezeichnung, re.bezeichnung
                  USING ERRCODE = 'check_violation';
              END IF;
              RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER leitplanken BEFORE INSERT OR UPDATE ON rollenrecht FOR EACH ROW EXECUTE FUNCTION pruefe_rollenrecht()');

        Protokoll::fuehren('rolle', 'schluessel');
        Protokoll::fuehren('recht', 'schluessel');
        Protokoll::fuehren('rollenrecht', 'rolle');
        Rechte::lesen('rolle', 'recht', 'rollenrecht');

        $this->katalogeFuellen();
    }

    /**
     * Rollen nach 4.1, Rechte nach der Matrix 4.3. Die Vorgabe der Matrix ist ein Vorschlag;
     * der Verein kann sie später ändern (mit "gilt ab"), aber nie gegen die Leitplanken.
     */
    private function katalogeFuellen(): void
    {
        //            schlüssel               bezeichnung                    fachdaten nur_lesend bezugszeitraum
        $rollen = [
            ['vorsitz',              'Vorsitz',                     true,  false, false, 'Leitet den Verein, beruft Sitzungen ein, eröffnet und schließt Abstimmungen.'],
            ['stellv_vorsitz',       'Stellvertretender Vorsitz',   true,  false, false, 'Wie Vorstand; vertritt den Vorsitz über eine befristete Zuweisung der Rolle Vorsitz.'],
            ['vorstand',             'Vorstandsmitglied',           true,  false, false, 'Stimmt ab, sieht Anträge, Beschlüsse und Finanzen in Summen.'],
            ['kasse',                'Kasse',                       true,  false, false, 'Beiträge, Lastschriften, Spenden, Kassenbuch und Belege. Auch eine Vertretung der Kasse bekommt diese Rolle, befristet.'],
            ['schriftfuehrung',      'Schriftführung',              true,  false, false, 'Protokolle, Kommunikation, Mitgliederpflege.'],
            ['mitgliederverwaltung', 'Mitgliederverwaltung',        true,  false, false, 'Pflege der Mitgliedsdaten, auch ohne Vorstandsamt.'],
            ['kassenpruefung',       'Kassenprüfung',               true,  true,  true,  'Nur lesend auf Finanzen und Protokolle, für den genannten Prüfungszeitraum (I62).'],
            ['datenschutz',          'Datenschutz',                 true,  false, false, 'Betroffenenanfragen, Datenschutzvorfälle, Löschliste, Protokolle.'],
            ['betriebspruefung',     'Betriebsprüfung',             true,  true,  true,  'Prüfung der Finanzverwaltung: nur lesend, befristet, auf den Prüfungszeitraum (10.14).'],
            ['steuerberatung',       'Steuerberatung',              true,  true,  true,  'Nur lesend auf Kassenbuch, Belege und Auswertungen eines Zeitraums.'],
            ['administrator',        'Administrator',               false, false, false, 'Einstellungen, Vereinsparameter, Benutzerkonten. Gibt keinen Zugang zu Fachdaten.'],
            ['betreiber',            'Betreiber',                   false, false, false, 'Betrieb der Installation. Gibt keinen fachlichen Zugang (17.6).'],
        ];
        foreach ($rollen as $i => [$schluessel, $bezeichnung, $fachdaten, $nurLesend, $bezug, $beschreibung]) {
            DB::insert(
                'insert into rolle (schluessel, bezeichnung, beschreibung, fachdaten, nur_lesend, mit_bezugszeitraum, reihenfolge) values (?, ?, ?, ?, ?, ?, ?)',
                [$schluessel, $bezeichnung, $beschreibung, $fachdaten, $nurLesend, $bezug, $i + 1],
            );
        }

        //            schlüssel                          bezeichnung                                 art          fachdaten bereich        kapitel
        $rechte = [
            ['mitglieder_sehen',                'Mitgliederliste sehen',                    'lesen',     true,  'Mitglieder',   '4.3'],
            ['mitglied_aendern',                'Mitglied anlegen und ändern',              'schreiben', true,  'Mitglieder',   '4.3'],
            ['aufnahme_freigeben',              'Aufnahmeantrag freigeben',                 'schreiben', true,  'Mitglieder',   '4.3'],
            ['bankdaten_sehen',                 'Bankdaten sehen',                          'lesen',     true,  'Mitglieder',   '4.2, 4.3'],
            ['bankverbindung_mitglied_aendern', 'Bankverbindung eines Mitglieds ändern',    'schreiben', true,  'Mitglieder',   '4.3'],
            ['finanzen_summen_sehen',           'Finanzen in Summen sehen',                 'lesen',     true,  'Finanzen',     '4.3'],
            ['kassenbuch_einzeln_sehen',        'Kassenbuch mit Einzelumsätzen und Belegen sehen', 'lesen', true, 'Finanzen',   '4.3'],
            ['kassenbuch_buchen',               'Kassenbuch buchen, Belege erfassen',       'schreiben', true,  'Finanzen',     '4.3'],
            ['lastschrift_sehen',               'Lastschriftläufe sehen',                   'lesen',     true,  'Finanzen',     '4.3'],
            ['lastschrift_erstellen',           'Lastschriftlauf erstellen',                'schreiben', true,  'Finanzen',     '4.3'],
            ['lastschrift_freigeben',           'Lastschriftlauf freigeben',                'schreiben', true,  'Finanzen',     '4.2, 4.3'],
            ['auslagen_freigeben',              'Auslagen freigeben',                       'schreiben', true,  'Finanzen',     '4.3'],
            ['kleinfoerderung_entscheiden',     'Kleinförderung entscheiden',               'schreiben', true,  'Finanzen',     '4.3, 13.9'],
            ['geschaeftsjahr_abschliessen',     'Geschäftsjahr abschließen',                'schreiben', true,  'Finanzen',     '4.3'],
            ['bankverbindung_verein_aendern',   'Bankverbindung des Vereins ändern',        'schreiben', true,  'Finanzen',     '4.3'],
            ['antraege_sehen',                  'Anträge sehen',                            'lesen',     true,  'Vorstand & Anträge', '4.3'],
            ['abstimmen',                       'Über Anträge abstimmen',                   'schreiben', true,  'Vorstand & Anträge', '4.3'],
            ['beschluesse_sehen',               'Beschlüsse sehen',                         'lesen',     true,  'Vorstand & Anträge', '4.3'],
            ['rundmail',                        'Rundmail an alle',                         'schreiben', true,  'Post & Dokumente',   '4.3'],
            ['protokoll_sehen',                 'Änderungs- und Zugriffsprotokoll sehen',   'lesen',     true,  'Verwaltung',   '4.3'],
            ['loeschliste_freigeben',           'Löschliste freigeben',                     'schreiben', true,  'Verwaltung',   '4.3, 17.4'],
            ['datenschutzanfrage_bearbeiten',   'Betroffenenanfrage bearbeiten',            'schreiben', true,  'Verwaltung',   '4.3, 17.3'],
            ['komplett_export',                 'Komplett-Export des Vereins',              'schreiben', true,  'Verwaltung',   '4.3, 18.4'],
            ['vereinsparameter_aendern',        'Vereinsparameter ändern',                  'schreiben', false, 'Verwaltung',   '4.3, 5.12'],
            ['benutzer_verwalten',              'Benutzerkonten und Rollen verwalten',      'schreiben', false, 'Verwaltung',   '4.3'],
        ];
        foreach ($rechte as $i => [$schluessel, $bezeichnung, $art, $fachdaten, $bereich, $kapitel]) {
            DB::insert(
                'insert into recht (schluessel, bezeichnung, art, fachdaten, bereich, kapitel, reihenfolge) values (?, ?, ?, ?, ?, ?, ?)',
                [$schluessel, $bezeichnung, $art, $fachdaten, $bereich, $kapitel, $i + 1],
            );
        }

        // Vorgabe der Matrix (4.3). "Abstimmen" hat nur, wer Vorstand ist: Kasse und Schriftführung
        // stimmen mit, wenn sie zusätzlich die Rolle Vorstandsmitglied haben.
        $vorstand = ['mitglieder_sehen', 'aufnahme_freigeben', 'finanzen_summen_sehen', 'lastschrift_sehen',
            'lastschrift_freigeben', 'auslagen_freigeben', 'bankverbindung_verein_aendern', 'antraege_sehen',
            'abstimmen', 'beschluesse_sehen', 'rundmail'];
        $matrix = [
            'vorsitz' => [...$vorstand, 'kleinfoerderung_entscheiden', 'geschaeftsjahr_abschliessen', 'protokoll_sehen',
                'loeschliste_freigeben', 'datenschutzanfrage_bearbeiten', 'komplett_export', 'vereinsparameter_aendern',
                'benutzer_verwalten'],
            'stellv_vorsitz' => [...$vorstand, 'kleinfoerderung_entscheiden'],
            'vorstand' => $vorstand,
            'kasse' => ['mitglieder_sehen', 'bankdaten_sehen', 'bankverbindung_mitglied_aendern', 'finanzen_summen_sehen',
                'kassenbuch_einzeln_sehen', 'kassenbuch_buchen', 'lastschrift_sehen', 'lastschrift_erstellen',
                'lastschrift_freigeben', 'auslagen_freigeben', 'kleinfoerderung_entscheiden', 'geschaeftsjahr_abschliessen',
                'bankverbindung_verein_aendern', 'antraege_sehen', 'beschluesse_sehen', 'protokoll_sehen'],
            'schriftfuehrung' => ['mitglieder_sehen', 'mitglied_aendern', 'aufnahme_freigeben', 'antraege_sehen',
                'beschluesse_sehen', 'rundmail'],
            'mitgliederverwaltung' => ['mitglieder_sehen', 'mitglied_aendern', 'aufnahme_freigeben', 'protokoll_sehen'],
            'kassenpruefung' => ['mitglieder_sehen', 'bankdaten_sehen', 'finanzen_summen_sehen', 'kassenbuch_einzeln_sehen',
                'lastschrift_sehen', 'antraege_sehen', 'beschluesse_sehen', 'protokoll_sehen'],
            'datenschutz' => ['protokoll_sehen', 'loeschliste_freigeben', 'datenschutzanfrage_bearbeiten'],
            'betriebspruefung' => ['finanzen_summen_sehen', 'kassenbuch_einzeln_sehen'],
            'steuerberatung' => ['finanzen_summen_sehen', 'kassenbuch_einzeln_sehen'],
            'administrator' => ['vereinsparameter_aendern', 'benutzer_verwalten'],
            'betreiber' => [],
        ];
        foreach ($matrix as $rolle => $rechteDerRolle) {
            foreach ($rechteDerRolle as $recht) {
                // gilt ohne Anfang: von der Einrichtung an
                DB::insert('insert into rollenrecht (rolle, recht, gueltig) values (?, ?, daterange(null, null))', [$rolle, $recht]);
            }
        }
    }

    private function rollenzuweisung(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE rollenzuweisung (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                user_id            bigint      NOT NULL REFERENCES users (id),
                rolle              text        NOT NULL REFERENCES rolle (schluessel),
                gueltig            daterange   NOT NULL CHECK (NOT isempty(gueltig) AND NOT lower_inf(gueltig)),
                bezugszeitraum     daterange   CHECK (bezugszeitraum IS NULL OR (NOT isempty(bezugszeitraum)
                                                      AND NOT lower_inf(bezugszeitraum) AND NOT upper_inf(bezugszeitraum))),
                status             text        NOT NULL CHECK (status IN ('beantragt', 'aktiv', 'abgelehnt', 'zurueckgezogen')),
                beantragt_von      bigint      REFERENCES users (id),
                beantragt_am       timestamptz NOT NULL DEFAULT now(),
                begruendung        text,
                entschieden_von    bigint      REFERENCES users (id),
                entschieden_am     timestamptz,
                ohne_zweitfreigabe boolean     NOT NULL DEFAULT false,  -- Freigabe war abgeschaltet: Nachkontrolle (I64)
                ersteinrichtung    boolean     NOT NULL DEFAULT false,  -- Administrator und Vorsitz bei der Installation (I65)

                -- I63/I65: Wer entscheidet, ist weder Antragsteller noch die Person, die die Rolle bekommt.
                CONSTRAINT rollenzuweisung_vier_augen CHECK (
                    entschieden_von IS NULL OR (entschieden_von <> user_id AND entschieden_von IS DISTINCT FROM beantragt_von)),
                -- Aktiv wird eine Zuweisung nur durch Freigabe, durch abgeschaltete Freigabe (nie für sich selbst)
                -- oder als Ersteinrichtung.
                CONSTRAINT rollenzuweisung_aktiv_nur_mit_freigabe CHECK (
                    status <> 'aktiv' OR ersteinrichtung OR entschieden_von IS NOT NULL
                    OR (ohne_zweitfreigabe AND beantragt_von <> user_id)),
                CONSTRAINT rollenzuweisung_ohne_zweitfreigabe CHECK (NOT ohne_zweitfreigabe OR entschieden_von IS NULL),
                CONSTRAINT rollenzuweisung_antragsteller CHECK (ersteinrichtung OR beantragt_von IS NOT NULL),
                CONSTRAINT rollenzuweisung_ersteinrichtung CHECK (
                    NOT ersteinrichtung OR (beantragt_von IS NULL AND rolle IN ('administrator', 'vorsitz') AND status = 'aktiv')),
                CONSTRAINT rollenzuweisung_entscheidung CHECK (
                    (status IN ('beantragt', 'zurueckgezogen') AND entschieden_von IS NULL)
                    OR status IN ('aktiv', 'abgelehnt')),
                -- dieselbe Rolle hat eine Person an jedem Tag höchstens einmal
                CONSTRAINT rollenzuweisung_keine_ueberschneidung
                    EXCLUDE USING gist (user_id WITH =, rolle WITH =, gueltig WITH &&) WHERE (status = 'aktiv')
            )
        SQL);
        DB::statement('CREATE INDEX rollenzuweisung_user ON rollenzuweisung (user_id)');

        DB::statement(<<<'SQL'
            CREATE FUNCTION pruefe_rollenzuweisung() RETURNS trigger
            LANGUAGE plpgsql SET search_path = fundus, public
            AS $$
            DECLARE
              ro rolle;
            BEGIN
              -- Zwei gleichzeitige Zuweisungen für dieselbe Person nacheinander prüfen (I62).
              PERFORM pg_advisory_xact_lock(hashtextextended('fundus:rollenzuweisung:' || NEW.user_id, 0));
              SELECT * INTO ro FROM rolle WHERE schluessel = NEW.rolle;

              IF TG_OP = 'UPDATE' THEN
                IF (NEW.user_id, NEW.rolle, NEW.bezugszeitraum, NEW.beantragt_von, NEW.beantragt_am, NEW.begruendung,
                    NEW.ohne_zweitfreigabe, NEW.ersteinrichtung)
                   IS DISTINCT FROM
                   (OLD.user_id, OLD.rolle, OLD.bezugszeitraum, OLD.beantragt_von, OLD.beantragt_am, OLD.begruendung,
                    OLD.ohne_zweitfreigabe, OLD.ersteinrichtung) THEN
                  RAISE EXCEPTION 'Eine Rollenzuweisung lässt sich nicht umschreiben; bitte neu beantragen.'
                    USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.status = 'beantragt' THEN
                  IF NEW.gueltig IS DISTINCT FROM OLD.gueltig THEN
                    RAISE EXCEPTION 'Der Zeitraum eines Antrags lässt sich nicht ändern; bitte neu beantragen.'
                      USING ERRCODE = 'check_violation';
                  END IF;
                ELSIF OLD.status = 'aktiv' THEN
                  -- Nur noch früher beenden: Rechte verkürzen braucht keine zweite Person, verlängern schon.
                  IF NEW.status <> 'aktiv' OR NEW.entschieden_von IS DISTINCT FROM OLD.entschieden_von
                     OR NEW.entschieden_am IS DISTINCT FROM OLD.entschieden_am
                     OR lower(NEW.gueltig) <> lower(OLD.gueltig)
                     OR NOT (upper_inf(OLD.gueltig) OR (NOT upper_inf(NEW.gueltig) AND upper(NEW.gueltig) <= upper(OLD.gueltig))) THEN
                    RAISE EXCEPTION 'Eine aktive Rollenzuweisung kann nur früher enden.'
                      USING ERRCODE = 'check_violation';
                  END IF;
                ELSE
                  RAISE EXCEPTION 'Die Rollenzuweisung ist abgeschlossen (%).', OLD.status USING ERRCODE = 'check_violation';
                END IF;
              END IF;

              IF ro.mit_bezugszeitraum <> (NEW.bezugszeitraum IS NOT NULL) THEN
                RAISE EXCEPTION 'Die Rolle % braucht %einen Prüfungszeitraum.', ro.bezeichnung,
                  CASE WHEN ro.mit_bezugszeitraum THEN '' ELSE 'keinen, aber hat ' END
                  USING ERRCODE = 'check_violation';
              END IF;

              -- Ersteinrichtung: je eine Zuweisung Administrator und Vorsitz, an zwei verschiedene Personen,
              -- und nur, solange es sonst keine Rolle gibt. Danach gilt ausnahmslos das Vier-Augen-Prinzip.
              IF NEW.ersteinrichtung AND EXISTS (
                   SELECT 1 FROM rollenzuweisung
                    WHERE id <> NEW.id AND (NOT ersteinrichtung OR rolle = NEW.rolle OR user_id = NEW.user_id)) THEN
                RAISE EXCEPTION 'Die Ersteinrichtung ist nur möglich, solange es noch keine Rollen gibt.'
                  USING ERRCODE = 'check_violation';
              END IF;

              -- I62: Niemand prüft die eigene Kassenführung.
              IF NEW.status = 'aktiv' AND NEW.rolle = 'kasse' AND EXISTS (
                   SELECT 1 FROM rollenzuweisung p
                    WHERE p.user_id = NEW.user_id AND p.rolle = 'kassenpruefung' AND p.status = 'aktiv'
                      AND p.bezugszeitraum && NEW.gueltig) THEN
                RAISE EXCEPTION 'Diese Person prüft einen Zeitraum, in dem sie die Kasse führen würde (I62).'
                  USING ERRCODE = 'check_violation';
              END IF;
              IF NEW.status = 'aktiv' AND NEW.rolle = 'kassenpruefung' AND EXISTS (
                   SELECT 1 FROM rollenzuweisung k
                    WHERE k.user_id = NEW.user_id AND k.rolle = 'kasse' AND k.status = 'aktiv'
                      AND k.gueltig && NEW.bezugszeitraum) THEN
                RAISE EXCEPTION 'Diese Person hatte im Prüfungszeitraum die Kasse und kann ihn nicht prüfen (I62).'
                  USING ERRCODE = 'check_violation';
              END IF;

              RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER regeln BEFORE INSERT OR UPDATE ON rollenzuweisung FOR EACH ROW EXECUTE FUNCTION pruefe_rollenzuweisung()');

        Protokoll::fuehren('rollenzuweisung');
        // Anlegen und entscheiden ja, löschen nie; geändert werden nur Status, Entscheidung und Ende.
        Rechte::anfuegen('rollenzuweisung');
        DB::statement('GRANT UPDATE (gueltig, status, entschieden_von, entschieden_am) ON rollenzuweisung TO '.Rechte::ANWENDUNG);
    }

    /**
     * Anmeldeprotokoll (17.5): getrennt vom Änderungsprotokoll, weil es keine Fachdaten ändert und
     * eine eigene, kürzere Löschfrist bekommt. Die Anwendung kann nur anfügen.
     */
    private function anmeldeprotokoll(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE anmeldeprotokoll (
                id         bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                zeitpunkt  timestamptz NOT NULL DEFAULT now(),
                ereignis   text        NOT NULL CHECK (ereignis IN (
                               'anmeldung', 'fehlversuch', 'zweiter_faktor_falsch', 'gesperrt', 'abmeldung', 'zeitablauf',
                               'kennwort_zurueckgesetzt')),
                user_id    bigint,     -- bekanntes Konto, sonst leer
                email      text,       -- wie eingegeben (nur bei Fehlversuchen nötig, um Angriffe zu erkennen)
                ip         inet,
                user_agent text
            )
        SQL);
        DB::statement('CREATE INDEX anmeldeprotokoll_zeitpunkt ON anmeldeprotokoll (zeitpunkt)');
        DB::statement('CREATE INDEX anmeldeprotokoll_user ON anmeldeprotokoll (user_id, zeitpunkt)');
        Rechte::anfuegen('anmeldeprotokoll');
    }
};
