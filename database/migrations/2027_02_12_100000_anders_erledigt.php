<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * „Anders erledigt“ (23.11.2026): Kündigungsbestätigung und Vorabankündigung, die nicht über Fundus
 * hinausgingen, sondern persönlich, am Telefon, per eigener E-Mail oder schon im Altsystem.
 *
 * Fundus leitet „Kündigung ohne Bestätigung“ und „Vorabankündigungen offen“ aus seinen eigenen Nachrichten
 * ab. Was auf anderem Weg erledigt wurde, sah es bisher nicht; nach dem Altdatenimport standen darum viele
 * Kündigungen in der Arbeitsliste. Ein Vermerk hält fest, dass und wie es erledigt wurde.
 *
 *   kuendigungsbestaetigung_vermerk  Ereignis je Kündigung: Mitgliedschaft, Eingang der Kündigung (damit der
 *                                    Vermerk nur für genau diese Kündigung gilt; nach einer Rücknahme und einer
 *                                    neuen Kündigung ist er wieder offen), Weg und Tag. Nur anfügen (6.4).
 *                                    Freitext gibt es bewusst nicht: Der Kommentar steht im Änderungsprotokoll,
 *                                    die Tabelle enthält so keine Personendaten, die bei der Anonymisierung
 *                                    geschwärzt werden müssten.
 *   vorabankuendigung.kanal 'anders' Die Vorabankündigung bekommt einen vierten Kanal. Ziel ist dann der Weg
 *                                    (z. B. „persönlich“), der Text ein fester Satz. Sonst gilt alles wie bei
 *                                    jeder Vorabankündigung (Betrag, Termin, Bankverbindung prüft der Trigger).
 *
 * Kein Index auf mitgliedschaft_id: wenige Zeilen, die Arbeitsliste liest je gekündigter Mitgliedschaft
 * (docs/technik/datenmodell.md › Indizes).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE kuendigungsbestaetigung_vermerk (
                id                bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                mitgliedschaft_id bigint NOT NULL REFERENCES mitgliedschaft (id),
                eingang_am        date   NOT NULL,
                weg               text   NOT NULL CHECK (weg IN ('persoenlich', 'telefon', 'email', 'brief', 'altsystem', 'sonstiges')),
                am                date   NOT NULL,
                CONSTRAINT kuendigungsbestaetigung_vermerk_einmal UNIQUE (mitgliedschaft_id, eingang_am)
            )
        SQL);
        DB::statement('CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON kuendigungsbestaetigung_vermerk FOR EACH ROW EXECUTE FUNCTION unveraenderlich()');
        Protokoll::fuehren('kuendigungsbestaetigung_vermerk');
        Rechte::anfuegen('kuendigungsbestaetigung_vermerk');

        DB::statement('ALTER TABLE vorabankuendigung DROP CONSTRAINT vorabankuendigung_kanal_check');
        DB::statement("ALTER TABLE vorabankuendigung ADD CONSTRAINT vorabankuendigung_kanal_check CHECK (kanal IN ('email', 'brief', 'portal', 'anders'))");
    }
};
