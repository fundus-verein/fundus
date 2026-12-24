<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Freitext „Informationen zum Beleg“ (Fachkonzept 10.6, 23.11.2026): Woran man einen Beleg wiedererkennt,
 * z. B. „Ersatzteile Beamer, Bestellung vom 23.08.“. Vorbelegt mit dem Dateinamen des Dokuments; die Auswahllisten
 * für Belege durchsuchen ihn mit.
 *
 * Die Spalte ist eine Notiz und gehört nicht zum Beleginhalt (Datum, Aussteller, Betrag): Sie bleibt auch am
 * Beleg einer festgeschriebenen Buchung änderbar wie der Ablageort (Entscheidung 23.11.2026). beleg_schuetzen
 * und beleg_zahlung_schuetzen zählen sie darum nicht mit; jede Änderung steht im Änderungsprotokoll. Ein stornierter
 * Beleg ändert sich weiter gar nicht mehr (beleg_schuetzen).
 *
 * Bestand: Jeder nicht stornierte Beleg mit Datei bekommt einmal den Dateinamen der neuesten Dokumentversion,
 * protokolliert als „Softwareupdate“. Stornierte Belege bleiben leer, der Trigger lässt sie nicht mehr ändern.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE beleg ADD COLUMN beschreibung text CHECK (btrim(beschreibung) <> '')");
        DB::statement('GRANT UPDATE (beschreibung) ON beleg TO '.Rechte::ANWENDUNG);

        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Softwareupdate, Quelle::System, 'Informationen zum Beleg aus dem Dateinamen');
            DB::statement(<<<'SQL'
                UPDATE beleg g
                   SET beschreibung = (SELECT btrim(v.dateiname) FROM dokumentversion v
                                        WHERE v.dokument_id = g.dokument_id ORDER BY v.nummer DESC LIMIT 1)
                 WHERE g.dokument_id IS NOT NULL
                   AND g.storniert_am IS NULL
                   AND g.beschreibung IS NULL
                   AND EXISTS (SELECT 1 FROM dokumentversion v WHERE v.dokument_id = g.dokument_id)
            SQL);
        });
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE beleg DROP COLUMN beschreibung');
    }
};
