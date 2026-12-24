<?php

declare(strict_types=1);

namespace Tests\Feature\Wiedervorlagen;

use App\Filament\Seiten\Start\Pflichtenkalenderliste;
use App\Models\User;
use App\Wiedervorlagen\Pflichtenkalender;
use App\Wiedervorlagen\Wiedervorlagen;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Pflichtenkalender (Fachkonzept 12.2; 3.12.2026: nur Kalender, Steuererklärung jährlich). Daten erfunden. */
final class PflichtenkalenderTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $vorsitz;

    private User $pruefung;

    private Pflichtenkalender $kalender;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-05-04 10:00');
        Filament::setCurrentPanel('verwaltung');
        $this->vorsitz = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($this->vorsitz, Rolle::Vorsitz, '2020-01-01');
        $this->pruefung = $this->mitZweitemFaktor($this->konto('Pruefung'));
        $this->aktiveRolle($this->pruefung, Rolle::Kassenpruefung, '2020-01-01', bezug: '[2025-01-01,2026-01-01)');
        $this->actingAs($this->vorsitz);
        $this->kalender = app(Pflichtenkalender::class);
    }

    #[Test]
    public function der_katalog_ist_stimmig(): void
    {
        $rollen = array_column(Rolle::cases(), 'value');
        $this->assertGreaterThan(10, count(Pflichtenkalender::katalog()));
        foreach (Pflichtenkalender::katalog() as $schluessel => $p) {
            $this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*$/', $schluessel, 'Schlüssel passt zum CHECK der Spalte');
            $this->assertNotSame('', trim($p['titel']));
            $this->assertNotSame('', trim($p['erklaerung']));
            // MM-TT, das es in jedem Jahr gibt (kein 29.2.)
            $this->assertTrue($p['termin'] === null || (preg_match('/^(\d\d)-(\d\d)$/', $p['termin'], $t) === 1 && checkdate((int) $t[1], (int) $t[2], 2027)), $schluessel.': Termin MM-TT');
            $this->assertTrue($p['wiederholung'] === null || isset(Wiedervorlagen::WIEDERHOLUNG[$p['wiederholung']]), $schluessel.': Wiederholung');
            $this->assertTrue($p['wiederholung'] === null || $p['termin'] !== null, $schluessel.': Wiederholung nur mit Termin');
            $this->assertTrue($p['rolle'] === null || in_array($p['rolle'], $rollen, true), $schluessel.': Rolle');
            $this->assertTrue($p['link'] === null || str_starts_with($p['link'], 'https://'), $schluessel.': Link');
        }
    }

    #[Test]
    public function der_naechste_termin_liegt_nach_heute(): void
    {
        $this->assertSame('2026-06-01', Pflichtenkalender::naechsterTermin('06-01', '2026-05-04'));
        $this->assertSame('2027-03-01', Pflichtenkalender::naechsterTermin('03-01', '2026-05-04'));
        $this->assertSame('2027-05-04', Pflichtenkalender::naechsterTermin('05-04', '2026-05-04'));
    }

    #[Test]
    public function uebernehmen_legt_eine_wiedervorlage_an_und_erledigen_traegt_die_pflicht_weiter(): void
    {
        $vorschlag = $this->kalender->vorschlag('kuenstlersozialabgabe', '2026-05-04');
        $this->assertSame(['Künstlersozialabgabe melden', '2027-03-01', 'jaehrlich', 'r:kasse'],
            [$vorschlag['titel'], $vorschlag['datum'], $vorschlag['wiederholung'], $vorschlag['zustaendig']]);
        $this->assertStringContainsString('kuenstlersozialkasse.de', (string) $vorschlag['bemerkung']);

        $id = $this->kalender->uebernehmen('kuenstlersozialabgabe', $vorschlag);
        $this->assertSame('kuenstlersozialabgabe', DB::table('wiedervorlage')->where('id', $id)->value('pflicht'));
        $zeile = $this->zeile('kuenstlersozialabgabe');
        $this->assertSame([$id, '2027-03-01', 'Kasse'], [$zeile['wiedervorlage_id'], $zeile['datum'], $zeile['wer']]);

        // Ändern lässt die Pflicht stehen; Erledigen legt die nächste mit derselben Pflicht an
        app(Wiedervorlagen::class)->aendern($id, ['titel' => 'KSK melden', 'datum' => '2026-05-01', 'wiederholung' => 'jaehrlich', 'zustaendig' => 'r:kasse']);
        $naechste = app(Wiedervorlagen::class)->erledigen($id);
        $this->assertSame(['kuenstlersozialabgabe', '2027-05-01'], array_values((array) DB::table('wiedervorlage')->where('id', $naechste)->first(['pflicht', 'datum'])));
        $zeile = $this->zeile('kuenstlersozialabgabe');
        $this->assertSame([$naechste, '2026-05-04'], [$zeile['wiedervorlage_id'], $zeile['erledigt_am']]);

        // Die alte wieder öffnen ginge nur doppelt: verständlich abgelehnt
        try {
            app(Wiedervorlagen::class)->wiederOeffnen($id);
            $this->fail('Doppelt offen');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('schon eine Wiedervorlage offen', $e->getMessage());
        }

        $this->expectExceptionMessage('schon übernommen');
        $this->kalender->uebernehmen('kuenstlersozialabgabe', $vorschlag);
    }

    #[Test]
    public function je_pflicht_hoechstens_eine_offene_auch_in_der_datenbank(): void
    {
        $zeile = ['titel' => 'GEMA', 'pflicht' => 'gema', 'verantwortlich' => $this->vorsitz->id, 'angelegt_von' => $this->vorsitz->id];
        Kontextpflicht::testaufbau(fn () => DB::table('wiedervorlage')->insert($zeile));
        $this->expectException(QueryException::class);
        Kontextpflicht::testaufbau(fn () => DB::table('wiedervorlage')->insert($zeile));
    }

    #[Test]
    public function unbekannte_pflicht_wird_abgelehnt(): void
    {
        $this->expectExceptionMessage('gibt es im Katalog nicht');
        $this->kalender->uebernehmen('gibt_es_nicht', ['titel' => 'x', 'zustaendig' => 'r:vorsitz']);
    }

    #[Test]
    public function markierte_pflichten_mit_den_vorschlaegen_uebernehmen(): void
    {
        Livewire::test(Pflichtenkalenderliste::class)->selectTableRecords(['gema', 'freistellungsbescheid'])
            ->callAction(TestAction::make('alleUebernehmen')->table()->bulk(), ['zustaendig' => 'u:'.$this->vorsitz->id])
            ->assertNotified('2 Pflichten übernommen');
        $this->assertSame(2, DB::table('wiedervorlage')->whereIn('pflicht', ['gema', 'freistellungsbescheid'])->where('verantwortlich', $this->vorsitz->id)->count());
        Livewire::test(Pflichtenkalenderliste::class)->selectTableRecords(['gema'])
            ->callAction(TestAction::make('alleUebernehmen')->table()->bulk())->assertNotified('Nichts übernommen');
    }

    #[Test]
    public function die_seite_uebernimmt_und_laesst_entfallen(): void
    {
        Livewire::test(Pflichtenkalenderliste::class)->assertOk()->assertSee('Künstlersozialabgabe melden')->assertSee('Musik bei der GEMA anmelden')
            ->callAction(TestAction::make('uebernehmen')->table('gema'), ['titel' => 'GEMA fürs Sommerfest', 'datum' => '2026-06-01', 'zustaendig' => 'u:'.$this->vorsitz->id])
            ->assertHasNoActionErrors();
        $id = (int) DB::table('wiedervorlage')->where('pflicht', 'gema')->value('id');
        $this->assertSame('GEMA fürs Sommerfest', DB::table('wiedervorlage')->where('id', $id)->value('titel'));

        Livewire::test(Pflichtenkalenderliste::class)->assertSee('nächste 01.06.2026')
            ->callAction(TestAction::make('entfaellt')->table('gema'), ['grund' => 'Macht die Schule'])->assertHasNoActionErrors();
        $this->assertSame('entfallen', DB::table('wiedervorlage')->where('id', $id)->value('status'));

        // Kassenprüfung sieht die Seite, kann aber nichts übernehmen
        $this->actingAs($this->pruefung);
        Livewire::test(Pflichtenkalenderliste::class)->assertOk()->assertActionDisabled(TestAction::make('uebernehmen')->table('gema'));
    }

    /** @return array<string, mixed> die Zeile einer Pflicht in der Liste der Seite */
    private function zeile(string $schluessel): array
    {
        foreach ($this->kalender->liste() as $zeile) {
            if ($zeile['schluessel'] === $schluessel) {
                return $zeile;
            }
        }
        $this->fail('Pflicht fehlt: '.$schluessel);
    }
}
