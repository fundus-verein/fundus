<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Arbeitsstand der Hintergrund-Erkennung nicht mehr ins Änderungsprotokoll (30.11.2026). Gleiches Vorgehen wie bei `postfach_lauf` (E-45) und beim Merk-Token.
 *
 * - `eingangserkennung` hält je eingegangener Dokumentversion nur den Stand des Hintergrundlaufs (in Arbeit, fertig,
 *   Fehler), Versuche und den nächsten Versuch. Jedes Dokument erzeugte mindestens zwei Einträge, bei ausgefallenem
 *   Dienst bis zu rund zwanzig. Fachdaten stehen dort nicht: Das Ergebnis liegt in `stapelanalyse`, `stapelseite`
 *   und `ki_vorschlag`, die protokolliert bleiben. Wie `ki_auftrag` und `ki_lesung` ohne Protokoll; der Schutz vor
 *   TRUNCATE bleibt. (Der Trigger nannte außerdem noch die alte Schlüsselspalte `dokumentversion_id`, E-46.)
 *
 * - `ki_vorschlag` bleibt protokolliert, aber ein UPDATE, das nur den Arbeitsstand ändert (status, verfahren, fehler,
 *   versuche, naechster_versuch, dauer_ms), nicht mehr: Das sind die Wiederholungen bei ausgefallenem KI-Dienst.
 *   Anlegen, Löschen, das Ergebnis (fertig mit Feldern), die Übernahme durch einen Menschen (ergebnis, partner_id,
 *   beleg_id) und das Leeren der Felder stehen weiter im Protokoll. Der Trigger wird dafür geteilt wie an `users`.
 *
 * Bisherige Einträge bleiben, wie sie sind (E-05).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP TRIGGER protokoll ON eingangserkennung');

        DB::statement('DROP TRIGGER protokoll ON ki_vorschlag');
        DB::statement("CREATE TRIGGER protokoll AFTER INSERT OR DELETE ON ki_vorschlag
                       FOR EACH ROW EXECUTE FUNCTION protokolliere('id', 'felder')");
        DB::statement("CREATE TRIGGER protokoll_aenderung AFTER UPDATE ON ki_vorschlag
                       FOR EACH ROW
                       WHEN ((to_jsonb(OLD) - 'status' - 'verfahren' - 'fehler' - 'versuche' - 'naechster_versuch' - 'dauer_ms')
                             IS DISTINCT FROM (to_jsonb(NEW) - 'status' - 'verfahren' - 'fehler' - 'versuche' - 'naechster_versuch' - 'dauer_ms')
                             OR (NEW.status = 'fertig' AND OLD.status IS DISTINCT FROM 'fertig'))
                       EXECUTE FUNCTION protokolliere('id', 'felder')");

        DB::statement("COMMENT ON TABLE eingangserkennung IS 'Post & Dokumente: Erkennungslauf je Dokumentversion im Eingang (Arbeitsstand, ohne Änderungsprotokoll)'");
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER protokoll_aenderung ON ki_vorschlag');
        DB::statement('DROP TRIGGER protokoll ON ki_vorschlag');
        DB::statement("CREATE TRIGGER protokoll AFTER INSERT OR UPDATE OR DELETE ON ki_vorschlag
                       FOR EACH ROW EXECUTE FUNCTION protokolliere('id', 'felder')");
        DB::statement("CREATE TRIGGER protokoll AFTER INSERT OR UPDATE OR DELETE ON eingangserkennung
                       FOR EACH ROW EXECUTE FUNCTION protokolliere('dokument_version_id', '')");
    }
};
