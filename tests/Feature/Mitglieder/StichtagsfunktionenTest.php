<?php

declare(strict_types=1);

namespace Tests\Feature\Mitglieder;

use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * SQL-Stichtagsfunktionen statt Materialized Views (E-53): ist_mitglied, mitgliedschaft_am,
 * mitgliedschaft_eintritt, mitgliedschaft_austritt, partner_name_am. Halboffene Gültigkeit [ab, bis) (E-01).
 */
final class StichtagsfunktionenTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function die_funktionen_lesen_status_art_eintritt_und_austritt_zum_stichtag(): void
    {
        $art = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Stichtagstest-Art', true, true);
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Stichtagstest']);
        $verwaltung = app(Mitgliederverwaltung::class);
        $id = $verwaltung->aufnehmen($partner, '2021-01-01', $art);
        $verwaltung->ruhenLassen($id, '2022-01-01', kommentar: 'Test');
        $verwaltung->beendenOhneGrund($id, '2023-01-01', kommentar: 'Test');

        $mitglied = fn (string $tag): bool => (bool) DB::scalar('select ist_mitglied(?, ?::date)', [$partner, $tag]);
        $this->assertFalse($mitglied('2020-12-31'));
        $this->assertTrue($mitglied('2021-01-01'));
        $this->assertTrue($mitglied('2022-06-01'), 'Ruhend zählt als Mitglied.');
        $this->assertFalse($mitglied('2023-01-01'), 'Am ersten Tag „beendet“ nicht mehr Mitglied.');

        $zeile = fn (string $tag): ?\stdClass => DB::selectOne('select * from mitgliedschaft_am(?::date) where mitgliedschaft_id = ?', [$tag, $id]);
        $this->assertNull($zeile('2020-12-31'));
        $aktiv = $zeile('2021-06-01');
        $this->assertNotNull($aktiv);
        $this->assertSame('aktiv', $aktiv->status);
        $this->assertSame($partner, (int) $aktiv->partner_id);
        $this->assertSame($art, (int) $aktiv->mitgliedsart_id);
        $ruhend = $zeile('2022-06-01');
        $beendet = $zeile('2023-06-01');
        $this->assertSame('ruhend', $ruhend?->status);
        $this->assertSame('beendet', $beendet?->status);
        // Spalte mitglied: dieselbe Regel wie ist_mitglied() (aktiv oder ruhend)
        $this->assertSame([true, true, false], [$aktiv->mitglied, $ruhend->mitglied, $beendet->mitglied]);

        $this->assertSame('2021-01-01', DB::scalar('select mitgliedschaft_eintritt(?)::text', [$id]));
        $this->assertSame('2023-01-01', DB::scalar('select mitgliedschaft_austritt(?)::text', [$id]));
    }

    #[Test]
    public function partnername_fuer_personen_familien_und_organisationen_zum_stichtag(): void
    {
        $partner = app(Partnerverwaltung::class);
        $person = $partner->personAnlegen('2020-01-01', ['titel' => 'Dr.', 'vorname' => 'Ida', 'nachname' => 'Stichtagstest']);
        $partner->fortschreiben(Merkmalsgruppe::Personenname, $person, '2024-01-01', ['nachname' => 'Neuname'], kommentar: 'Heirat');
        $familie = $partner->familieAnlegen('2021-01-01', ['name' => 'Anna u. Ben Stichtagstest']);
        $verein = $partner->organisationAnlegen('2021-01-01', ['name' => 'Stichtagstest e. V.', 'namenszusatz' => 'Abteilung Musik']);

        $name = fn (int $id, string $tag): ?string => DB::scalar('select anzeigename from partner_name_am(?, ?::date)', [$id, $tag]);
        $sortiert = fn (int $id, string $tag): ?string => DB::scalar('select sortiername from partner_name_am(?, ?::date)', [$id, $tag]);
        $this->assertSame('Dr. Ida Stichtagstest', $name($person, '2023-12-31'));
        $this->assertSame('Dr. Ida Neuname', $name($person, '2024-01-01'));
        $this->assertSame('Stichtagstest, Ida', $sortiert($person, '2023-12-31'));
        $this->assertSame('Neuname, Ida', $sortiert($person, '2024-01-01'));
        $this->assertSame('Anna u. Ben Stichtagstest', $name($familie, '2024-01-01'), 'Familien haben ihren Namen in organisationsname (E-39).');
        $this->assertSame('Stichtagstest e. V. Abteilung Musik', $name($verein, '2024-01-01'));
        $this->assertSame('Stichtagstest e. V.', $sortiert($verein, '2024-01-01'));
        $this->assertNull($name($familie, '2019-01-01'), 'Vor der Erfassung gibt es keinen Namen.');
        $this->assertNull($name(0, '2024-01-01'));
    }

    #[Test]
    public function die_funktionen_gehoeren_der_anwendung_zum_ausfuehren_und_werden_eingebettet(): void
    {
        foreach (['ist_mitglied', 'mitgliedschaft_am', 'mitgliedschaft_eintritt', 'mitgliedschaft_austritt', 'partner_name_am'] as $funktion) {
            $this->assertTrue((bool) DB::scalar(
                "select has_function_privilege('fundus_app', p.oid, 'EXECUTE') from pg_proc p
                   join pg_namespace n on n.oid = p.pronamespace where n.nspname = 'fundus' and p.proname = ?",
                [$funktion],
            ), $funktion);
        }
        // Ohne eigenes search_path bettet PostgreSQL die Funktion in die Abfrage ein (kein Funktionsaufruf im Plan)
        $plan = implode("\n", array_map(fn (\stdClass $z): string => (string) array_values((array) $z)[0],
            DB::select("explain select * from mitgliedschaft_am(current_date) where status = 'aktiv'")));
        $this->assertStringNotContainsString('Function Scan', $plan);
        // Auch den Partnernamen setzt der Planer ein, wenn er per lateral join kommt (gemessen 2.12.2026: so schnell wie ausgeschrieben)
        $plan = implode("\n", array_map(fn (\stdClass $z): string => (string) array_values((array) $z)[0],
            DB::select('explain select p.id, pn.anzeigename from partner p left join lateral partner_name_am(p.id, current_date) pn on true')));
        $this->assertStringNotContainsString('Function Scan', $plan);
    }
}
