<?php

declare(strict_types=1);

namespace Tests\Feature\Protokoll;

use App\Protokoll\Protokollanzeige;
use App\Protokoll\Protokollbezuege;
use App\Protokoll\Protokollfelder;
use App\Protokoll\Protokollschema;
use App\Protokoll\Protokollsuche;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Der Verlauf am Partner nennt nichts Rohes (8.12.2026). Geprüft gegen das Schema, damit
 * eine neue Spalte, ein neuer Verweis oder ein neuer Code sofort auffällt:
 * - jede Spalte einer Verlaufstabelle hat eine Bezeichnung in Protokollfelder::FELDER oder ist technisch,
 * - jeder Verweis zeigt auf eine Tabelle, die Protokollbezuege benennen kann,
 * - jeder Code aus einer CHECK-Liste ist übersetzt,
 * - jede Verlaufstabelle hat einen Namen in Protokollanzeige.
 */
final class ProtokollfelderTest extends TestCase
{
    #[Test]
    public function jede_spalte_im_verlauf_hat_eine_bezeichnung(): void
    {
        $fehlt = [];
        foreach (Protokollsuche::tabellen() as $tabelle) {
            $this->assertNotSame([], Protokollschema::spaltenVon($tabelle), "Tabelle {$tabelle} gibt es nicht");
            foreach (Protokollschema::spaltenVon($tabelle) as $spalte) {
                if (Protokollfelder::zeigen($spalte) && ! isset(Protokollfelder::FELDER[$spalte])) {
                    $fehlt[] = "{$tabelle}.{$spalte}";
                }
            }
        }

        $this->assertSame([], $fehlt, 'Bezeichnung in Protokollfelder::FELDER eintragen (oder in AUSGEBLENDET, wenn Leser sie nie sehen sollen)');
    }

    #[Test]
    public function jeder_verweis_im_verlauf_laesst_sich_benennen(): void
    {
        $fehlt = [];
        foreach (Protokollsuche::tabellen() as $tabelle) {
            foreach (Protokollschema::verweiseVon($tabelle) as $spalte => $ziel) {
                if (Protokollfelder::zeigen($spalte) && ! Protokollbezuege::kennt($ziel)) {
                    $fehlt[] = "{$tabelle}.{$spalte} → {$ziel}";
                }
            }
        }

        $this->assertSame([], $fehlt, 'Regel für die Zieltabelle in Protokollbezuege::REGELN eintragen');
    }

    #[Test]
    public function jeder_code_im_verlauf_ist_uebersetzt(): void
    {
        $tabellen = Protokollsuche::tabellen();
        $zeilen = DB::select(
            "select c.conrelid::regclass::text as tabelle, pg_get_constraintdef(c.oid) as regel
               from pg_constraint c
              where c.contype = 'c' and c.connamespace = current_schema()::regnamespace
                and pg_get_constraintdef(c.oid) ~ '= ANY \\(ARRAY\\['",
        );
        $fehlt = [];
        foreach ($zeilen as $z) {
            $tabelle = preg_replace('/^.*\./', '', (string) $z->tabelle) ?? '';
            if (! in_array($tabelle, $tabellen, true)) {
                continue;
            }
            // „(status = ANY (ARRAY['aktiv'::text, 'gesperrt'::text]))“
            preg_match_all('/\\(?(\\w+) = ANY \\(ARRAY\\[([^\\]]+)\\]/', (string) $z->regel, $treffer, PREG_SET_ORDER);
            foreach ($treffer as [, $spalte, $liste]) {
                preg_match_all("/'([^']*)'/", $liste, $codes);
                foreach ($codes[1] as $code) {
                    if (Protokollfelder::code($tabelle, $spalte, $code) === null) {
                        $fehlt[] = "{$tabelle}.{$spalte} = {$code}";
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($fehlt)), 'Code in Protokollfelder::WERTE übersetzen');
    }

    #[Test]
    public function jede_verlaufstabelle_hat_einen_namen(): void
    {
        $fehlt = array_values(array_filter(Protokollsuche::tabellen(),
            fn (string $t): bool => ! isset(Protokollanzeige::TABELLEN[$t])));

        $this->assertSame([], $fehlt, 'Namen in Protokollanzeige::TABELLEN eintragen');
    }

    #[Test]
    public function zeitreihen_und_anker_kommen_aus_dem_katalog(): void
    {
        $this->assertSame(['sepa_mandat_id'], Protokollschema::zeitreihe('sepa_mandat_zustand'));
        $this->assertSame('sepa_mandat', Protokollschema::anker('sepa_mandat_zustand'));
        $this->assertSame(['mitgliedschaft_id'], Protokollschema::zeitreihe('mitgliedschaft_status'));
        $this->assertNull(Protokollschema::anker('mitgliedschaft_status'));
        $this->assertSame(['geldkonto_id'], Protokollschema::zeitreihe('geldkonto_zustand'), 'von mehreren Bedingungen die mit dem Anker');
        $this->assertNull(Protokollschema::zeitreihe('forderung'));
        $this->assertSame('betrag', Protokollschema::typ('forderung', 'betrag'));
        $this->assertSame('partner', Protokollschema::verweis('forderung', 'schuldner_partner_id'));
    }
}
