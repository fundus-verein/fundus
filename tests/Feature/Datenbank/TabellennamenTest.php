<?php

declare(strict_types=1);

namespace Tests\Feature\Datenbank;

use App\Protokoll\FruehereTabellennamen;
use App\Protokoll\Protokollanzeige;
use App\Protokoll\Protokollsuche;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Einheitliche Tabellennamen (E-46, Migrationen tabellen_einheitlich_benennen, partner_name_aenderung): Die alten Namen sind weg, auch in
 * Datenbankfunktionen, und ältere Protokolleinträge unter dem alten Namen werden weiter gefunden.
 */
final class TabellennamenTest extends TestCase
{
    /** @return array<string, string> alter Name => neuer Name */
    private function zuordnung(): array
    {
        return DB::table('protokoll_tabellenname')->pluck('neu', 'alt')->map(fn (mixed $n): string => (string) $n)->all();
    }

    #[Test]
    public function alle_umbenannten_tabellen_tragen_den_neuen_namen(): void
    {
        $zuordnung = $this->zuordnung();
        // 31 aus #301, dazu partner_namensantrag → partner_name_aenderung (2.12.2026)
        $this->assertCount(32, $zuordnung);

        foreach ($zuordnung as $alt => $neu) {
            $this->assertNull(DB::scalar('select to_regclass(?)', ['fundus.'.$alt]), "{$alt} gibt es noch");
            $this->assertNotNull(DB::scalar('select to_regclass(?)', ['fundus.'.$neu]), "{$neu} fehlt");
        }
    }

    #[Test]
    public function keine_funktion_nennt_noch_einen_alten_namen_ausser_beim_lesen_des_protokolls(): void
    {
        $muster = '\m('.implode('|', array_keys($this->zuordnung())).')\M';
        $funktionen = DB::table('pg_proc')->whereRaw("pronamespace = 'fundus'::regnamespace and prosrc ~ ?", [$muster])
            ->orderBy('proname')->pluck('proname')->all();

        // Nur diese lesen das Protokoll nach Tabellennamen und nennen darum bewusst auch die alten Namen
        $this->assertSame(['betriebsphase_pruefen', 'dokument_loeschen', 'protokoll_inhalt_partner', 'protokoll_schwaerzen_kern'], $funktionen);
    }

    #[Test]
    public function jede_tabelle_hat_einen_kommentar_mit_bereich(): void
    {
        // Über pg_class statt über den Namen: Sonst wertet der Planer regclass je nach Statistik auch für fremde Schemas aus
        $ohne = DB::table('pg_class as c')->join('pg_namespace as n', 'n.oid', '=', 'c.relnamespace')->where('n.nspname', 'fundus')->whereIn('c.relkind', ['r', 'p'])
            ->whereRaw("coalesce(obj_description(c.oid, 'pg_class'), '') !~ '^[^:]+: .+'")
            ->orderBy('c.relname')->pluck('c.relname')->all();

        $this->assertSame([], $ohne, 'Jede neue Tabelle bekommt in ihrer Migration COMMENT ON TABLE … IS \'Bereich: Zweck\' (E-46).');
    }

    #[Test]
    public function beantragte_aenderungen_enden_auf_aenderung_nicht_auf_antrag(): void
    {
        // „Antrag“ ist in Fundus der Förderantrag und was man an Verein oder Versammlung stellt; eine beantragte Änderung
        // eigener Daten heißt <sache>_aenderung (E-46). partner_namensantrag war so durchgerutscht (Durchsicht 1.12.2026).
        $echteAntraege = ['antrag', 'auslagenantrag', 'versammlung_antrag'];
        $tabellen = DB::table('pg_class as c')->join('pg_namespace as n', 'n.oid', '=', 'c.relnamespace')->where('n.nspname', 'fundus')
            ->where('c.relkind', 'r')->where('c.relname', 'like', '%antrag')->orderBy('c.relname')->pluck('c.relname')->all();

        $this->assertSame([], array_values(array_diff($tabellen, $echteAntraege)));
    }

    #[Test]
    public function verweisspalten_heissen_wie_ihre_zieltabelle(): void
    {
        $alt = ['dokumentversion_id', 'lastschriftposition_id', 'adressabgleich_id', 'amtsbesetzung_id', 'antragsversion_id'];

        $this->assertSame(0, (int) DB::scalar(
            "select count(*) from information_schema.columns where table_schema = 'fundus' and column_name = any(?::text[])",
            ['{'.implode(',', $alt).'}'],
        ));
    }

    #[Test]
    public function fruehere_namen_werden_beim_suchen_und_anzeigen_mitgenommen(): void
    {
        $this->assertEqualsCanonicalizing(['rolle_zuweisung', 'rollenzuweisung'], FruehereTabellennamen::mit('rolle_zuweisung'));
        $this->assertSame(['partner'], FruehereTabellennamen::mit('partner'));
        $this->assertSame('rolle_zuweisung', FruehereTabellennamen::heute('rollenzuweisung'));
        $this->assertSame(Protokollanzeige::tabelle('rolle_zuweisung'), Protokollanzeige::tabelle('rollenzuweisung'));
        $this->assertSame('Neue tabelle', Protokollanzeige::tabelle('neue_tabelle'), 'unbekannte Tabellen fallen auf den Namen zurück');
    }

    #[Test]
    public function protokollsuche_findet_eintraege_unter_dem_alten_namen(): void
    {
        // Einen Eintrag unter dem alten Namen kann ein Test nicht anlegen: Ins Protokoll schreibt nur der Trigger,
        // und der nimmt den heutigen Namen. Geprüft wird darum, dass die Abfrage beide Namen mitgibt.
        $sql = [];
        DB::listen(function ($abfrage) use (&$sql): void {
            $sql[] = [$abfrage->sql, $abfrage->bindings];
        });

        app(Protokollsuche::class)->zuletzt('rolle_zuweisung', [1]);

        $treffer = array_values(array_filter($sql, fn (array $a): bool => str_contains($a[0], 'from aenderungsprotokoll')));
        $this->assertNotEmpty($treffer);
        $this->assertContains('{rolle_zuweisung,rollenzuweisung}', $treffer[0][1]);
    }
}
