<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eigene Vorlagen unter eigenem Namen (Fachkonzept 11.3, 5.4.8; 5.12.2026).
 *
 * Bisher nahm Fundus überall, wo es „die“ Vorlage eines Zwecks braucht (Vorbelegung im Schreib-Dialog, Kündigungsbestätigung,
 * Mandatsbestätigung, Anlassnachrichten …), die neueste. Eine zweite Vorlage unter „Persönliche Nachricht“ wurde dadurch zum
 * vorbelegten Text jeder Mail, unter einem Anlass-Zweck übernahm sie sogar die automatischen Schreiben.
 *
 *   vorlage.eigen          fest beim Anlegen: true = eigene Vorlage (nur zur Auswahl in den Schreib-Dialogen), false =
 *                          Standardvorlage des Zwecks. Keine Spalte zum Umschalten: vorlage ist eine Anfügetabelle; wer eine
 *                          andere Standardvorlage will, legt eine neue Fassung an.
 *   Sicht vorlage_je_kanal nennt jetzt nur Standardvorlagen. Alles, was eine Vorlage automatisch wählt, bleibt damit unverändert.
 *   Sicht vorlage_waehlbar alle heute wählbaren Vorlagen je Kanal, eigene eingeschlossen, für die Auswahl im Dialog.
 *
 * Bestand: Hat ein Zweck je Kanal mehr als eine Standardvorlage, bleibt die älteste der Standard (meist der übernommene
 * Mustertext). Jede weitere wird wie beim Trennen (E-37) als eigene Vorlage mit allen Fassungen neu angelegt und abgelöst.
 * So ändert sich keine Zeile, versandte Nachrichten verweisen weiter auf ihre Fassung.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE vorlage ADD COLUMN eigen boolean NOT NULL DEFAULT false;
            COMMENT ON COLUMN vorlage.eigen IS 'Eigene Vorlage unter eigenem Namen: nur zur Auswahl, nie Standard des Zwecks';

            CREATE OR REPLACE VIEW vorlage_je_kanal AS
                SELECT v.id, v.zweck, k.kanal, v.kanal = 'beide' AS fuer_beide
                  FROM vorlage v CROSS JOIN (VALUES ('email'), ('brief')) AS k (kanal)
                 WHERE v.abgeloest_am IS NULL AND NOT v.eigen AND v.kanal IN (k.kanal, 'beide');
            COMMENT ON VIEW vorlage_je_kanal IS 'Kommunikation: Standardvorlagen, die heute für einen Kanal gelten';

            CREATE VIEW vorlage_waehlbar AS
                SELECT v.id, v.zweck, k.kanal, v.kanal = 'beide' AS fuer_beide, v.eigen
                  FROM vorlage v CROSS JOIN (VALUES ('email'), ('brief')) AS k (kanal)
                 WHERE v.abgeloest_am IS NULL AND v.kanal IN (k.kanal, 'beide');
            COMMENT ON VIEW vorlage_waehlbar IS 'Kommunikation: alle heute wählbaren Vorlagen je Kanal, eigene eingeschlossen';
        SQL);
        Rechte::lesen('vorlage_waehlbar');

        DB::transaction(function (): void {
            $weitere = $this->weitere();
            if ($weitere === []) {
                return;
            }
            Kontext::vorgang(Aenderungsart::Softwareupdate, Quelle::System, 'Weitere Vorlagen eines Zwecks werden eigene Vorlagen');
            foreach ($weitere as $id) {
                $this->alsEigene($id);
            }
        });
    }

    /**
     * Vorlagen, die neben einer älteren Standardvorlage desselben Zwecks für einen Kanal stehen. Je Kanal gilt wie in
     * Vorlagen::jeKanal() eine eigene des Kanals vor der gemeinsamen, hier aber die älteste statt der neuesten.
     *
     * @return list<int>
     */
    private function weitere(): array
    {
        $bleibt = [];
        $alle = [];
        foreach (DB::table('vorlage_je_kanal')->orderBy('fuer_beide')->orderBy('id')->get(['id', 'zweck', 'kanal']) as $v) {
            $alle[(int) $v->id] = true;
            $bleibt[$v->zweck.'|'.$v->kanal] ??= (int) $v->id;
        }

        return array_values(array_diff(array_keys($alle), array_values($bleibt)));
    }

    private function alsEigene(int $id): void
    {
        $alt = DB::table('vorlage')->where('id', $id)->sole();
        $neu = (int) DB::table('vorlage')->insertGetId(['zweck' => $alt->zweck, 'kanal' => $alt->kanal, 'eigen' => true]);
        foreach (DB::table('vorlage_fassung')->where('vorlage_id', $id)->orderBy('version')->get() as $f) {
            $fassung = (int) DB::table('vorlage_fassung')->insertGetId(['vorlage_id' => $neu] + array_diff_key((array) $f, ['id' => 1, 'vorlage_id' => 1]));
            foreach (DB::table('vorlage_fassung_anlage')->where('vorlage_fassung_id', $f->id)->get() as $a) {
                DB::table('vorlage_fassung_anlage')->insert(['vorlage_fassung_id' => $fassung, 'dokument_id' => $a->dokument_id, 'reihenfolge' => $a->reihenfolge]);
            }
        }
        DB::table('vorlage')->where('id', $id)->update(['abgeloest_am' => DB::raw('now()')]);
    }
};
