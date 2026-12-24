<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Anhänge an Mails und Briefen (Fachkonzept 5.4.8, 11.3, 11.5; 20.11.2026). Ein Anhang ist immer ein
 * Dokument der Ablage (11.7): hochgeladen im Dialog oder aus den Dokumenten gewählt. So bleibt nachweisbar,
 * wer was bekommen hat, und dieselbe Satzung liegt nicht hundertfach als Kopie herum.
 *
 *   vorlage_fassung_anlage   feste Anhänge einer Vorlagenfassung, z. B. die Satzung an der Begrüßung. Verweist auf
 *                            das Dokument, nicht auf eine Version: Bekommt die Satzung eine neue Version, geht die
 *                            neue mit. Wie die Fassung selbst wird die Liste nie geändert, nur mit der nächsten
 *                            Fassung neu festgelegt.
 *   aussendung_anlage        Anhänge einer Aussendung, beim Vorbereiten festgehalten, und zwar die Version, die
 *                            die vorbereitende Person gesehen hat (dieselbe Regel wie Auswahl und Fassung).
 *   nachricht_anlage         Anhänge einer Nachricht: Teil der Momentaufnahme „was hat wer wann bekommen“ (5.4.8,
 *                            G6), darum die genaue Dokumentversion. Ein Brief trägt nur PDF-Anhänge; nur die lassen
 *                            sich hinter den Brief in den Briefstapel drucken (Trigger unten).
 *
 * Das Logo im Mailkopf ist kein Anhang: Seine Dokumentversion steht im HTML der Nachricht selbst
 * (cid:vereinslogo-<Version>.png, App\Kommunikation\Mailanhaenge).
 *
 * Alle drei nur anfügen: Eine versandte Anlage wird nie ausgetauscht (G5).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE vorlage_fassung_anlage (
                vorlage_fassung_id bigint   NOT NULL REFERENCES vorlage_fassung (id),
                dokument_id        bigint   NOT NULL REFERENCES dokument (id),
                reihenfolge        smallint NOT NULL CHECK (reihenfolge > 0),
                PRIMARY KEY (vorlage_fassung_id, dokument_id),
                UNIQUE (vorlage_fassung_id, reihenfolge)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE aussendung_anlage (
                aussendung_id      bigint   NOT NULL REFERENCES aussendung (id),
                dokumentversion_id bigint   NOT NULL REFERENCES dokumentversion (id),
                reihenfolge        smallint NOT NULL CHECK (reihenfolge > 0),
                PRIMARY KEY (aussendung_id, dokumentversion_id),
                UNIQUE (aussendung_id, reihenfolge)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE nachricht_anlage (
                nachricht_id       bigint   NOT NULL REFERENCES nachricht (id),
                dokumentversion_id bigint   NOT NULL REFERENCES dokumentversion (id),
                reihenfolge        smallint NOT NULL CHECK (reihenfolge > 0),
                PRIMARY KEY (nachricht_id, dokumentversion_id),
                UNIQUE (nachricht_id, reihenfolge)
            )
        SQL);

        // Briefe tragen nur PDF-Anhänge: Nur die druckt der Briefstapel hinter den Brief (11.5). Eine Bilddatei oder
        // E-Rechnung an einem Brief käme sonst nie beim Empfänger an, stünde aber als „bekommen“ in der Nachricht.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_nachricht_anlage() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM nachricht n, dokumentversion v
                            WHERE n.id = NEW.nachricht_id AND v.id = NEW.dokumentversion_id
                              AND n.kanal = 'brief' AND v.mime <> 'application/pdf') THEN
                    RAISE EXCEPTION 'Ein Brief kann nur PDF-Dateien als Anlage tragen.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER nachricht_anlage_pruefen BEFORE INSERT ON nachricht_anlage
                FOR EACH ROW EXECUTE FUNCTION pruefe_nachricht_anlage();
        SQL);

        Protokoll::fuehren('vorlage_fassung_anlage', 'vorlage_fassung_id');
        Protokoll::fuehren('aussendung_anlage', 'aussendung_id');
        Protokoll::fuehren('nachricht_anlage', 'nachricht_id');
        Rechte::anfuegen('vorlage_fassung_anlage', 'aussendung_anlage', 'nachricht_anlage');
    }
};
