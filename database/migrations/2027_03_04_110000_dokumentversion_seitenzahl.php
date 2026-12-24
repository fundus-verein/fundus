<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seitenzahl je Dokumentversion für die Spalte „Seiten“ in den Dokumentlisten (Fachkonzept 11.7, 23.11.2026).
 *
 *   NULL  noch nicht ermittelt (Bestand) oder ohne Seiten (XML, E-Mail, TIFF)
 *   0     ließ sich nicht zählen (beschädigte PDF, Öffnungskennwort)
 *   n     Seiten (Foto: 1)
 *
 * Neue Versionen bekommen sie beim Ablegen. Für den Bestand zählt der Befehl fundus:seitenzahlen-nachtragen (Zeitplan
 * stündlich) die Seiten aus der Ablage nach; eine Migration liest keine Dateien. Eine Version bleibt unveränderlich
 * (G5): Die Seitenzahl ist nur eine aus der Datei abgeleitete Angabe und darf darum genau einmal von leer auf eine
 * Zahl gesetzt werden, auch nach der Sichtkontrolle.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE dokumentversion ADD COLUMN seitenzahl integer CHECK (seitenzahl >= 0)');
        DB::statement('GRANT UPDATE (seitenzahl) ON dokumentversion TO '.Rechte::ANWENDUNG);
        $this->schutz(mitSeitenzahl: true);
    }

    public function down(): void
    {
        $this->schutz(mitSeitenzahl: false);
        DB::statement('ALTER TABLE dokumentversion DROP COLUMN seitenzahl');
    }

    private function schutz(bool $mitSeitenzahl): void
    {
        $seitenzahl = $mitSeitenzahl ? <<<'SQL'
                -- Seitenzahl nachtragen (fundus:seitenzahlen-nachtragen): einmal von leer auf eine Zahl, sonst nichts
                IF OLD.seitenzahl IS NULL AND NEW.seitenzahl IS NOT NULL
                   AND (NEW.sichtkontrolle_von, NEW.sichtkontrolle_am) IS NOT DISTINCT FROM (OLD.sichtkontrolle_von, OLD.sichtkontrolle_am) THEN
                    RETURN NEW;
                END IF;
                IF NEW.seitenzahl IS DISTINCT FROM OLD.seitenzahl THEN
                    RAISE EXCEPTION 'Die Seitenzahl einer Dokumentversion steht schon fest.'
                        USING ERRCODE = 'check_violation';
                END IF;
            SQL : '';

        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION dokumentversion_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS \$\$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF EXISTS (SELECT 1 FROM dokument_loeschung WHERE dokument_id = OLD.dokument_id) THEN
                        RETURN OLD;
                    END IF;
                    RAISE EXCEPTION 'Dokumentversionen werden nicht gelöscht; eine neue Fassung ist eine neue Version (G5).'
                        USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'INSERT' THEN
                    -- lückenlos hochzählen, damit "Version 3" immer zwei Vorgänger hat
                    IF NEW.nummer <> coalesce((SELECT max(nummer) FROM dokumentversion WHERE dokument_id = NEW.dokument_id), 0) + 1 THEN
                        RAISE EXCEPTION 'Die nächste Version von Dokument % hat eine andere Nummer.', NEW.dokument_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.sichtkontrolle_von IS NOT NULL THEN
                        RAISE EXCEPTION 'Die Sichtkontrolle kommt nach dem Hochladen.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                -- UPDATE: nur die Sichtkontrolle, nur einmal
                IF (NEW.id, NEW.dokument_id, NEW.nummer, NEW.dateiname, NEW.mime, NEW.groesse, NEW.sha256,
                    NEW.grund, NEW.hochgeladen_von, NEW.hochgeladen_am)
                   IS DISTINCT FROM
                   (OLD.id, OLD.dokument_id, OLD.nummer, OLD.dateiname, OLD.mime, OLD.groesse, OLD.sha256,
                    OLD.grund, OLD.hochgeladen_von, OLD.hochgeladen_am) THEN
                    RAISE EXCEPTION 'Eine Dokumentversion ist unveränderlich (G5).'
                        USING ERRCODE = 'check_violation';
                END IF;
            {$seitenzahl}
                IF OLD.sichtkontrolle_von IS NOT NULL THEN
                    RAISE EXCEPTION 'Die Sichtkontrolle ist schon vermerkt.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            \$\$;
        SQL);
    }
};
