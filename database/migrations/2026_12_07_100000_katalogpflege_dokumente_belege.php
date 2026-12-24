<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dokumentarten und Belegarten pflegt der Verein selbst (Fachkonzept 5.4.13, 11.7, 10.6; Leitlinie 5.12
 * „Einstellen statt programmieren“). Bisher durfte die Anwendung beide Kataloge nur lesen.
 *
 * Was die Datenbank dabei festhält (Integrität, nicht Geschmack):
 *   - Nichts wird gelöscht und kein Schlüssel umbenannt: Dokumente, Belege und das Änderungsprotokoll
 *     verweisen darauf. Abschalten geht über `aktiv`.
 *   - `fest`: Arten, unter denen Fundus selbst Dokumente oder Belege anlegt (Kontoauszug, SEPA-Mandat,
 *     Leihvertrag, Bestandsbestätigung, Kassenzählprotokoll, Systembeleg, Eigenbeleg). Sie bleiben aktiv,
 *     und bei Belegarten bleibt die Dokumentart, weil der Code sich darauf verlässt. Bezeichnung und
 *     Reihenfolge sind auch hier frei.
 *   - Aufbewahrung nie kürzer (5.12: „strenger, nie lockerer“): Eine Dokumentart bekommt nur eine
 *     Aufbewahrungsklasse, die mindestens so lange aufbewahrt. Sonst würde die Löschliste Unterlagen
 *     freigeben, deren gesetzliche Frist noch läuft (§ 147 AO).
 *   - Eine aktive Belegart braucht eine aktive Dokumentart (sonst ließe sich die Datei nicht ablegen);
 *     eine Dokumentart, die eine aktive Belegart nutzt, bleibt aktiv.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE dokumentart ADD COLUMN fest boolean NOT NULL DEFAULT false');
        DB::statement('ALTER TABLE belegart ADD COLUMN fest boolean NOT NULL DEFAULT false');
        DB::statement("ALTER TABLE dokumentart ADD CONSTRAINT dokumentart_bezeichnung_gefuellt CHECK (btrim(bezeichnung) <> '' AND btrim(bereich) <> '')");
        DB::statement("ALTER TABLE belegart ADD CONSTRAINT belegart_bezeichnung_gefuellt CHECK (btrim(bezeichnung) <> '')");
        DB::update("UPDATE dokumentart SET fest = true WHERE schluessel IN
                    ('kontoauszug', 'sepa_mandat', 'leihvertrag', 'bestandsbestaetigung', 'kassenzaehlprotokoll', 'systembeleg')");
        DB::update("UPDATE belegart SET fest = true WHERE schluessel IN ('eigenbeleg', 'kassenzaehlprotokoll', 'systembeleg')");

        // Hält die Aufbewahrung mindestens so lang: dauerhaft schlägt alles; sonst nicht weniger Monate
        // und kein früherer Beginn („Eingang“ statt „Ende des Kalenderjahres“).
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION aufbewahrung_nicht_kuerzer(p_alt text, p_neu text) RETURNS boolean
            LANGUAGE sql STABLE SET search_path = fundus, public
            AS $$
              SELECT p_alt = p_neu
                  OR n.frist_monate IS NULL
                  OR (a.frist_monate IS NOT NULL AND n.frist_monate >= a.frist_monate
                      AND (n.beginn = a.beginn OR n.beginn = 'Ende des Kalenderjahres'))
                FROM aufbewahrungsklasse a, aufbewahrungsklasse n
               WHERE a.schluessel = p_alt AND n.schluessel = p_neu
            $$;

            CREATE FUNCTION dokumentart_pflegen() RETURNS trigger
            LANGUAGE plpgsql SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Dokumentart „%“ kann nicht gelöscht werden, nur abgeschaltet.', OLD.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'INSERT' THEN
                    IF NEW.fest THEN
                        RAISE EXCEPTION 'Feste Dokumentarten bringt nur die Software mit.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF NEW.schluessel <> OLD.schluessel OR NEW.fest <> OLD.fest THEN
                    RAISE EXCEPTION 'Schlüssel und Kennzeichen „fest“ einer Dokumentart ändern sich nie.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.fest AND NOT NEW.aktiv THEN
                    RAISE EXCEPTION 'Dokumentart „%“ nutzt Fundus selbst; sie bleibt aktiv.', NEW.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NOT (aufbewahrung_nicht_kuerzer(OLD.aufbewahrungsklasse, NEW.aufbewahrungsklasse)) THEN
                    RAISE EXCEPTION 'Dokumentart „%“: Die Aufbewahrung darf nicht kürzer werden.', NEW.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.aktiv AND NOT NEW.aktiv
                   AND EXISTS (SELECT 1 FROM belegart b WHERE b.dokumentart = NEW.schluessel AND b.aktiv) THEN
                    RAISE EXCEPTION 'Dokumentart „%“ nutzt eine aktive Belegart; erst die Belegart abschalten.', NEW.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER dokumentart_pflegen BEFORE INSERT OR UPDATE OR DELETE ON dokumentart
                FOR EACH ROW EXECUTE FUNCTION dokumentart_pflegen();

            CREATE FUNCTION belegart_pflegen() RETURNS trigger
            LANGUAGE plpgsql SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Belegart „%“ kann nicht gelöscht werden, nur abgeschaltet.', OLD.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'INSERT' AND NEW.fest THEN
                    RAISE EXCEPTION 'Feste Belegarten bringt nur die Software mit.' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.schluessel <> OLD.schluessel OR NEW.fest <> OLD.fest THEN
                        RAISE EXCEPTION 'Schlüssel und Kennzeichen „fest“ einer Belegart ändern sich nie.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.fest AND (NOT NEW.aktiv OR NEW.dokumentart IS DISTINCT FROM OLD.dokumentart) THEN
                        RAISE EXCEPTION 'Belegart „%“ nutzt Fundus selbst; sie bleibt aktiv und behält ihre Dokumentart.', NEW.bezeichnung
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF NEW.aktiv AND NEW.dokumentart IS NOT NULL
                   AND NOT EXISTS (SELECT 1 FROM dokumentart d WHERE d.schluessel = NEW.dokumentart AND d.aktiv) THEN
                    RAISE EXCEPTION 'Belegart „%“: Die Dokumentart ist abgeschaltet.', NEW.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER belegart_pflegen BEFORE INSERT OR UPDATE OR DELETE ON belegart
                FOR EACH ROW EXECUTE FUNCTION belegart_pflegen();
        SQL);

        // Bisher nur lesen (E-23). DELETE gewährt „schreiben“ mit, die Trigger lehnen es ab.
        Rechte::schreiben('dokumentart', 'belegart');
    }
};
