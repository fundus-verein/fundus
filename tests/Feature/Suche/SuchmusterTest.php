<?php

declare(strict_types=1);

namespace Tests\Feature\Suche;

use App\Models\Partner;
use App\Partner\Partnerverwaltung;
use App\Support\Suche\Suchmuster;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Suchsprache V14 (6.12.2026): dieselben Treffer in PHP-Listen und in SQL.
 */
final class SuchmusterTest extends TestCase
{
    use DatabaseTransactions;

    private const array NAMEN = ['Müller', 'Mueller', 'Maier', 'Meier', 'Mayer', 'Schmidt', 'José Garcia', 'Straße 1', 'Muster GmbH', '', null];

    #[Test]
    public function schreibweise_wie_in_der_datenbank(): void
    {
        foreach (['Müller-Straße', 'ÄÖÜ äöü ß', 'José Œuvre Ångström', 'Łódź', 'Ça va'] as $text) {
            $this->assertSame(DB::scalar('select suchform(?)', [$text]), Suchmuster::form($text), $text);
        }
    }

    #[Test]
    public function sprache_in_php_und_sql_gleich(): void
    {
        $faelle = [
            'müller' => ['Müller', 'Mueller'],
            'MUELLER' => ['Müller', 'Mueller'],
            'M??er' => ['Maier', 'Meier', 'Mayer'],
            'm*' => ['Müller', 'Mueller', 'Maier', 'Meier', 'Mayer', 'Muster GmbH'],
            'maier; meier' => ['Maier', 'Meier'],
            "Maier\nMeier\n" => ['Maier', 'Meier'],
            'm* -gmbh' => ['Müller', 'Mueller', 'Maier', 'Meier', 'Mayer'],
            '=meier' => ['Meier'],
            'jose' => ['José Garcia'],
            'strasse' => ['Straße 1'],
            '"jose garcia"' => ['José Garcia'],
            '(leer)' => ['', null],
            '~Schmitt' => ['Schmidt'],
            'Schmitt' => ['Schmidt'],   // ähnlich, automatisch
        ];
        foreach ($faelle as $eingabe => $erwartet) {
            $m = new Suchmuster($eingabe, 0.6);
            $php = array_values(array_filter(self::NAMEN, fn (?string $n): bool => $m->passt([$n])));
            $this->assertSame($erwartet, $php, "PHP: {$eingabe}");
            $this->assertSame($erwartet, $this->sql($m), "SQL: {$eingabe}");
        }
    }

    #[Test]
    public function genaue_treffer_vor_aehnlichen(): void
    {
        $m = new Suchmuster('Schmitt', 0.6);
        $this->assertTrue($m->sucheAehnliche());
        $this->assertFalse($m->exakt(['Schmidt']));
        $this->assertTrue($m->exakt(['Schmitt']));
        $this->assertFalse((new Suchmuster('abc', 0.6))->sucheAehnliche());

        $zeilen = DB::table(DB::raw("(values (1, 'Schmidt'), (2, 'Schmitt')) as t(id, name)"))->select('id');
        $this->assertSame([2, 1], $m->anwenden($zeilen, 't.name')->orderBy('id')->pluck('id')->map(fn (mixed $i): int => (int) $i)->all());
    }

    #[Test]
    public function bereiche_bei_zahl_und_datum(): void
    {
        $zahlen = ['5', '100', '250.50', '1000'];
        foreach (['>100' => ['250.50', '1000'], '100..300' => ['100', '250.50'], '<=100' => ['5', '100'], '1.000' => ['1000']] as $eingabe => $erwartet) {
            $m = new Suchmuster($eingabe, 0.6);
            if ($eingabe !== '1.000') {
                $this->assertSame($erwartet, array_values(array_filter($zahlen, fn (string $z): bool => $m->passt([$z]))), "PHP: {$eingabe}");
            }
            [$sql, $b] = $m->sql('t.z', 'zahl');
            $treffer = DB::table(DB::raw("(values ('5'), ('100'), ('250.50'), ('1000')) as t(z)"))->whereRaw($sql, $b)->pluck('z')->all();
            $this->assertSame($erwartet === ['1000'] ? $treffer : $erwartet, $treffer, "SQL: {$eingabe}");
        }
        $tage = ['2026-01-15', '2026-03-31', '2026-04-01', '2025-12-31'];
        foreach (['1.1.2026..31.3.2026' => ['2026-01-15', '2026-03-31'], '>3.2026' => ['2026-04-01'], '2025..2025' => ['2025-12-31']] as $eingabe => $erwartet) {
            $m = new Suchmuster($eingabe, 0.6);
            $this->assertSame($erwartet, array_values(array_filter($tage, fn (string $t): bool => $m->passt([$t]))), "PHP: {$eingabe}");
            [$sql, $b] = $m->sql('t.d', 'datum');
            $this->assertSame($erwartet, DB::table(DB::raw("(values ('2026-01-15'::date), ('2026-03-31'::date), ('2026-04-01'::date), ('2025-12-31'::date)) as t(d)"))
                ->whereRaw($sql, $b)->pluck('d')->map(fn (mixed $d): string => (string) $d)->all(), "SQL: {$eingabe}");
        }
    }

    #[Test]
    public function ueber_mehrere_werte(): void
    {
        // Partner: ein Wort im Namen, eines im Ort
        $m = new Suchmuster('müller mannheim', 0.6);
        $this->assertTrue($m->passt(['Anna Müller', 'Mannheim']));
        $this->assertFalse($m->passt(['Anna Müller', 'Heidelberg']));
        [$sql, $b] = $m->werteSql("select unnest(array['Anna Mueller', 'Mannheim']) as wert");
        $this->assertTrue((bool) DB::scalar("select {$sql}", $b));
    }

    /** @return list<?string> */
    private function sql(Suchmuster $m): array
    {
        $werte = implode(', ', array_map(fn (int $i): string => "({$i}, ?)", array_keys(self::NAMEN)));
        [$bedingung, $b] = $m->sql('t.name');

        return array_values(array_map(fn (mixed $n): ?string => $n === null ? null : (string) $n,
            DB::table(DB::raw("(values {$werte}) as t(nr, name)"))->addBinding(self::NAMEN, 'from')
                ->whereRaw($bedingung, $b)->orderBy('nr')->pluck('name')->all()));
    }

    #[Test]
    public function partnersuche_mit_schreibweise_listen_und_aehnlichen(): void
    {
        $p = app(Partnerverwaltung::class);
        $mueller = $p->personAnlegen('2020-01-01', ['vorname' => 'Jörg', 'nachname' => 'Müller']);
        $schmidt = $p->personAnlegen('2020-01-01', ['vorname' => 'Ina', 'nachname' => 'Schmidt']);
        $schmitt = $p->personAnlegen('2020-01-01', ['vorname' => 'Uwe', 'nachname' => 'Schmitt']);
        app(Vereinsparameter::class)->festlegen('suche.aehnlichkeit', '2020-01-01', 60, kommentar: 'Test', heute: '2020-01-01');
        $ids = fn (string $text): array => Partner::suche(Partner::query(), $text)->whereIn('partner.id', [$mueller, $schmidt, $schmitt])
            ->pluck('partner.id')->map(fn (mixed $id): int => (int) $id)->all();

        $this->assertSame([$mueller], $ids('joerg mueller'));
        $this->assertSame([$mueller, $schmidt], $ids('müller; ina'));
        $this->assertSame([$schmitt, $schmidt], $ids('Schmitt'));   // genau zuerst, ähnlich danach
        $this->assertSame([$schmidt], $ids('schmi* -uwe'));
        $this->assertTrue(Partner::nurAehnlich($schmidt, 'Schmitt'));
        $this->assertFalse(Partner::nurAehnlich($schmitt, 'Schmitt'));
    }
}
