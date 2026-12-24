<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kommunikations-Kern, Teil 1: alles, was die Kanalwahl braucht (Fachkonzept 5.6, 11.2, 11.4, 5.4.8).
 * Vorlagen, Aussendungen, Nachrichten und Briefstapel folgen mit eigenen Migrationen.
 *
 *   einwilligungszweck      Katalog: wofür eingewilligt wird (Vereinsinformation, Werbung, Fotos …),
 *                           mit „Double-Opt-in nötig“ (11.2)
 *   kommunikationszweck     Katalog: wozu eine Nachricht dient, Pflicht ja/nein, wann eine Einwilligung
 *                           nötig ist (nie / nur bei Nichtmitgliedern / immer), zulässige Kanäle, Standardkanal.
 *                           Der Zweck „alle“ trägt die allgemeine Kommunikationsvorgabe („immer Brief“).
 *   einwilligung            Zeitreihe je Partner und Einwilligungszweck: erteilt ja/nein, Weg, Wortlaut,
 *                           bestätigt am. Widerruf = Fortschreibung auf „nein“ (5.4.1).
 *   kommunikationsvorgabe   Zeitreihe je Partner und Kommunikationszweck: Kanal, optional die Anschrift
 *                           bzw. E-Mail-Adresse, an die es gehen soll (11.4).
 *
 * Die Kataloge sind Daten, keine Konstanten: Der Verein kann Kanäle und Einwilligungsregeln ändern,
 * ohne dass Code angefasst wird. Die Schlüssel der Zwecke dagegen sind fest, weil Programmteile sie
 * nennen (z. B. „vorabankuendigung“ im Lastschriftlauf).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->kataloge();
        $this->einwilligung();
        $this->kommunikationsvorgabe();
    }

    private function kataloge(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE einwilligungszweck (
                schluessel    text    PRIMARY KEY CHECK (schluessel ~ '^[a-z_]+$'),
                bezeichnung   text    NOT NULL UNIQUE CHECK (btrim(bezeichnung) <> ''),
                double_opt_in boolean NOT NULL,
                erlaeuterung  text
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE kommunikationszweck (
                schluessel         text    PRIMARY KEY CHECK (schluessel ~ '^[a-z_]+$'),
                bezeichnung        text    NOT NULL UNIQUE CHECK (btrim(bezeichnung) <> ''),
                pflicht            boolean NOT NULL,
                einwilligung_noetig text   NOT NULL CHECK (einwilligung_noetig IN ('nie', 'nichtmitglieder', 'immer')),
                einwilligungszweck text    REFERENCES einwilligungszweck (schluessel),
                kanaele            text[]  NOT NULL CHECK (cardinality(kanaele) > 0 AND kanaele <@ ARRAY['email', 'brief', 'portal']),
                standardkanal      text    NOT NULL,
                CONSTRAINT kommunikationszweck_standard_zulaessig CHECK (standardkanal = ANY (kanaele)),
                -- Einwilligungszweck genau dann, wenn überhaupt eine Einwilligung nötig sein kann
                CONSTRAINT kommunikationszweck_einwilligung CHECK ((einwilligung_noetig = 'nie') = (einwilligungszweck IS NULL)),
                -- Pflichtkommunikation braucht nie eine Einwilligung (11.2: Satzung/Vertrag)
                CONSTRAINT kommunikationszweck_pflicht_ohne_einwilligung CHECK (NOT pflicht OR einwilligung_noetig = 'nie')
            )
        SQL);

        foreach ([
            ['vereinsinformation', 'Vereinsinformation (Rundbrief, Veranstaltungshinweise)', true, 'An Mitglieder auch ohne Einwilligung, an Nichtmitglieder nur mit (11.2).'],
            ['werbung', 'Werbung und Spendenaufrufe', true, 'Ausdrückliche Einwilligung mit Double-Opt-in (§ 7 UWG, I53).'],
            ['fotos', 'Fotos von Veranstaltungen', false, null],
            ['veroeffentlichung', 'Veröffentlichung mit Namen', false, 'z. B. gefördertes Vorhaben, Ehrungen'],
            ['geburtstag', 'Geburtstag in der Liste für den Vorstand', false, null],
        ] as [$schluessel, $bezeichnung, $doi, $erlaeuterung]) {
            DB::insert('insert into einwilligungszweck (schluessel, bezeichnung, double_opt_in, erlaeuterung) values (?, ?, ?, ?)',
                [$schluessel, $bezeichnung, $doi, $erlaeuterung]);
        }

        // Muster nach 5.4.8 und 11.2. Kanäle: E-Mail Standard, Brief als Ausnahme (11.1); Portal nur, wo
        // „liegt zum Abruf bereit“ sinnvoll ist. Der Rundbrief geht nur per E-Mail (11.4: sonst kein Versand).
        foreach ([
            ['alle', 'Alle Zwecke (allgemeine Vorgabe)', false, 'nie', null, ['email', 'brief', 'portal'], 'email'],
            ['beitragsinformation', 'Rechnung und Beitragsinformation', true, 'nie', null, ['email', 'brief', 'portal'], 'email'],
            ['vorabankuendigung', 'Vorabankündigung Lastschrift', true, 'nie', null, ['email', 'brief'], 'email'],
            ['mahnung', 'Mahnung', true, 'nie', null, ['email', 'brief'], 'email'],
            ['kuendigungsbestaetigung', 'Kündigungsbestätigung', true, 'nie', null, ['email', 'brief'], 'email'],
            ['einladung_mv', 'Einladung zur Mitgliederversammlung', true, 'nie', null, ['email', 'brief'], 'email'],
            ['rundbrief', 'Rundbrief', false, 'nichtmitglieder', 'vereinsinformation', ['email'], 'email'],
            ['veranstaltungseinladung', 'Veranstaltungseinladung', false, 'nichtmitglieder', 'vereinsinformation', ['email', 'brief'], 'email'],
            ['spendenaufruf', 'Spendenaufruf', false, 'immer', 'werbung', ['email', 'brief'], 'email'],
            ['spendendank', 'Spendendank', false, 'nie', null, ['email', 'brief'], 'email'],
            ['zuwendungsbestaetigung', 'Zuwendungsbestätigung', true, 'nie', null, ['email', 'brief', 'portal'], 'email'],
            ['antragskorrespondenz', 'Antragskorrespondenz', false, 'nie', null, ['email', 'brief', 'portal'], 'email'],
            ['helfererinnerung', 'Helfererinnerung', false, 'nie', null, ['email'], 'email'],
            ['auslagenbescheid', 'Auslagenbescheid', false, 'nie', null, ['email', 'brief', 'portal'], 'email'],
        ] as [$schluessel, $bezeichnung, $pflicht, $noetig, $einwilligung, $kanaele, $standard]) {
            DB::insert(
                'insert into kommunikationszweck (schluessel, bezeichnung, pflicht, einwilligung_noetig, einwilligungszweck, kanaele, standardkanal)
                 values (?, ?, ?, ?, ?, ?::text[], ?)',
                [$schluessel, $bezeichnung, $pflicht, $noetig, $einwilligung, '{'.implode(',', $kanaele).'}', $standard],
            );
        }

        foreach (['einwilligungszweck', 'kommunikationszweck'] as $tabelle) {
            Protokoll::fuehren($tabelle);
            Rechte::schreiben($tabelle);
        }
    }

    private function einwilligung(): void
    {
        // Wortlaut: der Text bzw. die Kennung der Formularfassung, der zugestimmt wurde (12.5). Solange es
        // noch keine versionierten Formulare gibt, steht hier der Text selbst.
        DB::statement(<<<'SQL'
            CREATE TABLE einwilligung (
                id                 bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id         bigint    NOT NULL REFERENCES partner (id),
                einwilligungszweck text      NOT NULL REFERENCES einwilligungszweck (schluessel),
                gueltig            daterange NOT NULL,
                erteilt            boolean   NOT NULL,
                weg                text      NOT NULL CHECK (weg IN ('formular', 'schriftlich', 'portal', 'email', 'muendlich', 'import')),
                wortlaut           text      CHECK (btrim(wortlaut) <> ''),
                bestaetigt_am      date,
                CONSTRAINT einwilligung_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT einwilligung_ohne_ueberschneidung UNIQUE (partner_id, einwilligungszweck, gueltig WITHOUT OVERLAPS),
                -- Wer einwilligt, willigt in einen bestimmten Wortlaut ein (11.2); ein Widerruf braucht keinen
                CONSTRAINT einwilligung_wortlaut CHECK (NOT erteilt OR wortlaut IS NOT NULL),
                CONSTRAINT einwilligung_bestaetigt_nur_wenn_erteilt CHECK (erteilt OR bestaetigt_am IS NULL)
            )
        SQL);

        Protokoll::fuehren('einwilligung');
        Rechte::schreiben('einwilligung');
    }

    private function kommunikationsvorgabe(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE kommunikationsvorgabe (
                id                  bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id          bigint    NOT NULL REFERENCES partner (id),
                kommunikationszweck text      NOT NULL REFERENCES kommunikationszweck (schluessel),
                gueltig             daterange NOT NULL,
                kanal               text      NOT NULL CHECK (kanal IN ('email', 'brief', 'portal')),
                anschrift_id        bigint    REFERENCES anschrift (id),
                email_adresse_id    bigint    REFERENCES email_adresse (id),
                CONSTRAINT kommunikationsvorgabe_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT kommunikationsvorgabe_ohne_ueberschneidung UNIQUE (partner_id, kommunikationszweck, gueltig WITHOUT OVERLAPS),
                CONSTRAINT kommunikationsvorgabe_anschrift_nur_brief CHECK (kanal = 'brief' OR anschrift_id IS NULL),
                CONSTRAINT kommunikationsvorgabe_email_nur_email CHECK (kanal = 'email' OR email_adresse_id IS NULL)
            )
        SQL);

        // Kanal muss für den Zweck zulässig sein, Anschrift und E-Mail-Adresse müssen dem Partner gehören.
        // Trigger statt CHECK, weil beides in anderen Tabellen steht.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION kommunikationsvorgabe_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM kommunikationszweck WHERE schluessel = NEW.kommunikationszweck AND NEW.kanal = ANY (kanaele)) THEN
                    RAISE EXCEPTION 'Der Kanal „%“ ist für diesen Zweck nicht zulässig.', NEW.kanal USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.anschrift_id IS NOT NULL
                   AND NOT EXISTS (SELECT 1 FROM anschrift WHERE id = NEW.anschrift_id AND partner_id = NEW.partner_id) THEN
                    RAISE EXCEPTION 'Die Anschrift gehört nicht zu diesem Partner.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.email_adresse_id IS NOT NULL
                   AND NOT EXISTS (SELECT 1 FROM email_adresse WHERE id = NEW.email_adresse_id AND partner_id = NEW.partner_id) THEN
                    RAISE EXCEPTION 'Die E-Mail-Adresse gehört nicht zu diesem Partner.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER kommunikationsvorgabe_pruefen BEFORE INSERT OR UPDATE ON kommunikationsvorgabe
                FOR EACH ROW EXECUTE FUNCTION kommunikationsvorgabe_pruefen();
        SQL);

        Protokoll::fuehren('kommunikationsvorgabe');
        Rechte::schreiben('kommunikationsvorgabe');
    }
};
