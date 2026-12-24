<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * E-Mail-Postfach des Vereins (Fachkonzept 11.6, E-16): Eingang per IMAP.
 *
 *   eingangsmail          Eine abgeholte E-Mail. Die Mail selbst ist ein Dokument (die .eml-Datei im
 *                         DMS, Eingangsweg „E-Mail“); diese Tabelle hält, was Fundus über sie weiß:
 *                         Kennung (Message-ID), Absender, Betreff, Fadenbezug (In-Reply-To, References),
 *                         den Partner-Vorschlag und die Art (normale Mail, Zustellfehler, Abwesenheit).
 *   eingangsmail_anhang   Jede Anlage. Brauchbare Dateien (PDF, Bild, XML) sind eigene Dokumente und
 *                         laufen wie jeder Eingang durch Klassifizierung und Stapel-Aufteilung; andere
 *                         Dateien stehen mit Grund als „übersprungen“ da und bleiben in der .eml erhalten.
 *   postfach_lauf         Ein Abruf: wann, wie viele neu, doppelt, fehlgeschlagen, aufgeräumt, und der
 *                         Fehler. Daraus erkennt Fundus ein Postfach, das nicht mehr antwortet (11.6).
 *
 * Hart in der Datenbank:
 *  - Jede Mail genau einmal (I36): Message-ID ist eindeutig. Fehlt sie in der Mail, bildet Fundus
 *    „sha256:“ und die Prüfsumme der Mail, damit auch dann ein zweiter Abruf nichts verdoppelt.
 *  - Ein Partner-Vorschlag hat immer eine Quelle; „geprüft“ gibt es nur mit Partner. Absender lassen
 *    sich fälschen: Eine per Adresse zugeordnete Mail gilt als ungeprüft, bis jemand sie angesehen hat.
 *  - Die Mail, ihre Anlagen und die Läufe werden nur angefügt. Geändert werden darf allein, was ein
 *    Mensch berichtigt: Partner, Quelle, Prüfung.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->eingangsmail();
        $this->anhang();
        $this->lauf();
    }

    private function eingangsmail(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE eingangsmail (
                id                  bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                -- die .eml-Datei als Dokument; ein Dokument gehört zu höchstens einer Mail
                dokument_id         bigint      NOT NULL UNIQUE REFERENCES dokument (id),
                -- Message-ID ohne spitze Klammern, oder „sha256:…“, wenn die Mail keine hat (I36)
                message_id          text        NOT NULL UNIQUE CHECK (btrim(message_id) <> ''),
                -- Postfach, aus dem sie kam; je Verein können mehrere angebunden sein (11.6)
                postfach            text        NOT NULL CHECK (btrim(postfach) <> ''),
                -- Ort im Postfach beim Abruf. Ändert der Anbieter UIDVALIDITY, bleibt die Message-ID maßgeblich.
                uid_validity        bigint,
                uid                 bigint,
                absender_adresse    text,
                absender_name       text,
                betreff             text        NOT NULL DEFAULT '',
                -- laut Kopfzeile „Date“; fälschbar und nur zur Anzeige. Maßgeblich ist empfangen_am.
                gesendet_am         timestamptz,
                empfangen_am        timestamptz NOT NULL DEFAULT now(),
                in_antwort_auf      text,
                referenzen          text[]      NOT NULL DEFAULT '{}',
                partner_id          bigint      REFERENCES partner (id),
                partner_quelle      text        CHECK (partner_quelle IN ('Absenderadresse', 'manuell')),
                partner_geprueft_am timestamptz,
                art                 text        NOT NULL DEFAULT 'normal'
                                                CHECK (art IN ('normal', 'zustellfehler', 'abwesenheit', 'automatisch')),
                CONSTRAINT eingangsmail_partner_mit_quelle CHECK ((partner_id IS NULL) = (partner_quelle IS NULL)),
                CONSTRAINT eingangsmail_pruefung_mit_partner CHECK (partner_geprueft_am IS NULL OR partner_id IS NOT NULL)
            )
        SQL);

        // Bewusst keine Indizes außer denen der Eindeutigkeit: Ein Verein bekommt einige tausend Mails im
        // Jahr; ein Index kommt erst nach einer Messung (datenmodell.md › Indizes).

        Protokoll::fuehren('eingangsmail');
        Rechte::anfuegen('eingangsmail');
        // Nur die Zuordnung darf ein Mensch berichtigen; Absender, Betreff und Kennung sind Tatsachen
        DB::statement('GRANT UPDATE (partner_id, partner_quelle, partner_geprueft_am) ON eingangsmail TO '.Rechte::ANWENDUNG);
    }

    private function anhang(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE eingangsmail_anhang (
                id               bigint  GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                eingangsmail_id  bigint  NOT NULL REFERENCES eingangsmail (id),
                -- als Dokument abgelegt; leer, wenn die Datei übersprungen wurde
                dokument_id      bigint  UNIQUE REFERENCES dokument (id),
                dateiname        text    NOT NULL CHECK (btrim(dateiname) <> ''),
                mime             text,
                groesse          bigint  CHECK (groesse >= 0),
                uebersprungen_grund text CHECK (uebersprungen_grund IS NULL OR btrim(uebersprungen_grund) <> ''),
                CONSTRAINT eingangsmail_anhang_dokument_oder_grund CHECK ((dokument_id IS NULL) = (uebersprungen_grund IS NOT NULL))
            )
        SQL);

        Protokoll::fuehren('eingangsmail_anhang');
        Rechte::anfuegen('eingangsmail_anhang');
    }

    private function lauf(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE postfach_lauf (
                id             bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                postfach       text        NOT NULL CHECK (btrim(postfach) <> ''),
                begonnen_am    timestamptz NOT NULL,
                beendet_am     timestamptz NOT NULL,
                neu            integer     NOT NULL DEFAULT 0 CHECK (neu >= 0),
                doppelt        integer     NOT NULL DEFAULT 0 CHECK (doppelt >= 0),
                fehlgeschlagen integer     NOT NULL DEFAULT 0 CHECK (fehlgeschlagen >= 0),
                aufgeraeumt    integer     NOT NULL DEFAULT 0 CHECK (aufgeraeumt >= 0),
                -- Fehler des ganzen Laufs (Anmeldung, Verbindung); Fehler einzelner Mails stehen im Protokoll der Anwendung
                fehler         text        CHECK (fehler IS NULL OR btrim(fehler) <> ''),
                CONSTRAINT postfach_lauf_zeit CHECK (beendet_am >= begonnen_am)
            )
        SQL);

        Protokoll::fuehren('postfach_lauf');
        Rechte::anfuegen('postfach_lauf');
    }
};
