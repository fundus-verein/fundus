<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adressabgleich: Grund für „nicht gefunden“ (Fachkonzept 18.7; 30.11.2026).
 *
 * Der Kartenauszug kennt Orte und Postleitzahlen bundesweit, Straßen aber nur im eingespielten Umkreis. Darum fragt der
 * Massenabgleich bei „nicht gefunden“ nach, ob der Ort im Kartenauszug Straßen hat, und hält fest, warum:
 *
 *   strasse_fehlt   der Ort ist ganz im Kartenauszug, die Straße gibt es dort nicht (wahrscheinlich falsch erfasst)
 *   rand            der Ort liegt nur teilweise im Kartenauszug; die Straße fehlt vielleicht nur dort
 *   ausserhalb      der Ort hat keine Straßen im Kartenauszug oder liegt außerhalb des Gebiets: nicht prüfbar
 *   ort_unbekannt   weder Ort noch Postleitzahl im Kartenauszug
 *   unvollstaendig  Straße oder Ort fehlen
 *
 * Leer bei allen anderen Ergebnissen und bei Läufen vor dieser Migration. Der Grund gehört zum Ergebnis und ist wie
 * dieses nicht umschreibbar (Trigger adressabgleich_schuetzen). Die Tabelle besteht schon: Rechte (schreiben) gelten
 * weiter; im Änderungsprotokoll steht sie seit E-45 nicht mehr.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE adressabgleich_ergebnis
                ADD COLUMN grund text
                    CONSTRAINT adressabgleich_ergebnis_grund_check
                    CHECK (grund IN ('strasse_fehlt', 'rand', 'ausserhalb', 'ort_unbekannt', 'unvollstaendig')),
                ADD CONSTRAINT adressabgleich_ergebnis_grund_nur_nicht_gefunden
                    CHECK (grund IS NULL OR ergebnis = 'nicht_gefunden')
            SQL);
        DB::statement("COMMENT ON COLUMN adressabgleich_ergebnis.grund IS 'warum nicht gefunden (Fachkonzept 18.7)'");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION adressabgleich_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Ergebnisse des Adressabgleichs werden nicht gelöscht.' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_TABLE_NAME = 'adressabgleich_lauf' THEN
                    IF (NEW.stichtag, NEW.anzahl, NEW.gestartet_von, NEW.gestartet_am) IS DISTINCT FROM (OLD.stichtag, OLD.anzahl, OLD.gestartet_von, OLD.gestartet_am)
                       OR OLD.abgeschlossen_am IS NOT NULL THEN
                        RAISE EXCEPTION 'Ein Lauf des Adressabgleichs lässt sich nur einmal abschließen.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF (NEW.adressabgleich_lauf_id, NEW.anschrift_id, NEW.anschrift_zustand_id, NEW.fingerabdruck, NEW.ergebnis, NEW.grund, NEW.aehnlichkeit, NEW.vorschlaege)
                   IS DISTINCT FROM
                   (OLD.adressabgleich_lauf_id, OLD.anschrift_id, OLD.anschrift_zustand_id, OLD.fingerabdruck, OLD.ergebnis, OLD.grund, OLD.aehnlichkeit, OLD.vorschlaege) THEN
                    RAISE EXCEPTION 'Das Ergebnis des Adressabgleichs lässt sich nicht umschreiben.' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.entscheidung IS NOT NULL THEN
                    RAISE EXCEPTION 'Über diese Anschrift ist schon entschieden (%).', OLD.entscheidung USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            SQL);
    }
};
