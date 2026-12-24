<?php

declare(strict_types=1);

namespace Tests\Feature\Wiedervorlagen;

use App\Filament\Seiten\Start;
use App\Filament\Seiten\Start\Wiedervorlagenliste;
use App\Filament\Seiten\Vorstand\Aufgabenliste;
use App\Filament\Seiten\Vorstand\Themenakte;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Vorstand\Themen;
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

/** Wiedervorlagen für alles und die Startseite (Fachkonzept 6.4, 12.2; 1.12.2026). Daten erfunden. */
final class WiedervorlagenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $vorsitz;

    private User $mitglieder;

    private User $pruefung;

    private Wiedervorlagen $dienst;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-05-04 10:00');
        Filament::setCurrentPanel('verwaltung');
        $this->vorsitz = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($this->vorsitz, Rolle::Vorsitz, '2020-01-01');
        $this->mitglieder = $this->mitZweitemFaktor($this->konto('Mitglieder'));
        $this->aktiveRolle($this->mitglieder, Rolle::Mitgliederverwaltung, '2020-01-01');
        $this->pruefung = $this->mitZweitemFaktor($this->konto('Pruefung'));
        $this->aktiveRolle($this->pruefung, Rolle::Kassenpruefung, '2020-01-01', bezug: '[2025-01-01,2026-01-01)');
        $this->actingAs($this->vorsitz);
        $this->dienst = app(Wiedervorlagen::class);
    }

    #[Test]
    public function eine_rolle_ist_zustaendig_und_alle_rolleninhaber_sehen_sie_als_eigene(): void
    {
        $this->dienst->anlegen(['titel' => 'Adressen nachtragen', 'zustaendig' => 'r:mitgliederverwaltung', 'datum' => '2026-05-01']);
        $this->assertSame(1, $this->dienst->faellige((int) $this->mitglieder->id));
        $this->assertSame(0, $this->dienst->faellige((int) $this->vorsitz->id));

        $this->actingAs($this->mitglieder);
        $meine = $this->dienst->liste('meine');
        $this->assertCount(1, $meine);
        $this->assertTrue($meine[0]->ist_rolle);
        $this->assertSame('Mitgliederverwaltung', $meine[0]->wer);
    }

    #[Test]
    public function zustaendig_ist_genau_eine_person_oder_eine_rolle(): void
    {
        $this->expectException(QueryException::class);
        Kontextpflicht::testaufbau(fn () => DB::table('wiedervorlage')->insert(['titel' => 'Beides', 'verantwortlich' => $this->vorsitz->id,
            'rolle' => 'vorsitz', 'angelegt_von' => $this->vorsitz->id]));
    }

    #[Test]
    public function mit_wiederholung_entsteht_beim_erledigen_die_naechste(): void
    {
        $id = $this->dienst->anlegen(['titel' => 'Versicherung prüfen', 'zustaendig' => 'u:'.$this->vorsitz->id, 'datum' => '2026-01-31', 'wiederholung' => 'monatlich']);
        $naechste = $this->dienst->erledigen($id);

        $this->assertNotNull($naechste);
        // 31.01. → 28.02. → 31.03. (Monatsende bleibt Monatsende) → … bis nach heute (4.5.)
        $this->assertSame('2026-05-31', DB::table('wiedervorlage')->where('id', $naechste)->value('datum'));
        $this->assertSame('erledigt', DB::table('wiedervorlage')->where('id', $id)->value('status'));
        $this->assertSame('2027-02-28', Wiedervorlagen::naechstesDatum('2026-02-28', 'jaehrlich', '2026-05-04'));
        $this->assertSame('2026-07-30', Wiedervorlagen::naechstesDatum('2026-04-30', 'vierteljaehrlich', '2026-05-04'));

        $this->expectExceptionMessage('Grund');
        $this->dienst->entfaellt($naechste, ' ');
    }

    #[Test]
    public function entfallen_beendet_die_wiederholung_und_wieder_oeffnen_geht(): void
    {
        $id = $this->dienst->anlegen(['titel' => 'Kassenprüfung terminieren', 'zustaendig' => 'r:vorsitz', 'datum' => '2026-06-01', 'wiederholung' => 'jaehrlich']);
        $this->dienst->entfaellt($id, 'Macht jetzt die Kasse');
        $this->assertSame(1, DB::table('wiedervorlage')->count() - DB::table('wiedervorlage')->where('id', '<>', $id)->count());
        $this->assertSame(['entfallen', 'Macht jetzt die Kasse'], array_values((array) DB::table('wiedervorlage')->where('id', $id)->first(['status', 'grund'])));
        $this->assertSame([], array_filter($this->dienst->liste('alle'), fn (\stdClass $w): bool => $w->titel === 'Kassenprüfung terminieren'));

        $this->dienst->wiederOeffnen($id);
        $this->assertNull(DB::table('wiedervorlage')->where('id', $id)->value('abgeschlossen_am'));
        $this->dienst->verschieben($id, '2026-06-15');
        $this->assertSame('2026-06-15', DB::table('wiedervorlage')->where('id', $id)->value('datum'));
    }

    #[Test]
    public function vorstandssachen_und_fremde_akten_bleiben_verborgen(): void
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2000-01-01', ['vorname' => 'Eva', 'nachname' => 'Beispiel'], null, email: 'eva@example.org');
        $thema = app(Themen::class)->anlegen('Schulhof', null, null);
        $this->dienst->anlegen(['titel' => 'Angebot Kletterwand', 'zustaendig' => 'u:'.$this->vorsitz->id, 'thema_id' => $thema]);
        $this->dienst->anlegen(['titel' => 'Eva anrufen', 'zustaendig' => 'u:'.$this->vorsitz->id, 'partner_id' => $partner]);
        $this->dienst->anlegen(['titel' => 'Ohne Bezug', 'zustaendig' => 'u:'.$this->vorsitz->id]);
        $this->assertTrue((bool) DB::table('wiedervorlage')->where('thema_id', $thema)->value('vorstand'), 'am Thema immer nur Vorstand');

        $this->actingAs($this->mitglieder);
        $titel = array_column($this->dienst->liste('alle'), 'titel');
        $this->assertContains('Eva anrufen', $titel);
        $this->assertContains('Ohne Bezug', $titel);
        $this->assertNotContains('Angebot Kletterwand', $titel);

        // Kassenprüfung: nur lesend, ohne Vorstandsrechte; darf nichts anlegen
        $this->actingAs($this->pruefung);
        $this->assertFalse(Wiedervorlagen::darfSchreiben());
        $this->assertNotContains('Angebot Kletterwand', array_column($this->dienst->liste('alle'), 'titel'));
        $this->expectExceptionMessage('fachliche Rolle');
        $this->dienst->anlegen(['titel' => 'Darf nicht', 'zustaendig' => 'u:'.$this->pruefung->id]);
    }

    #[Test]
    public function die_vorstandsliste_zeigt_nur_vorstandssachen(): void
    {
        $this->dienst->anlegen(['titel' => 'Protokoll verteilen', 'zustaendig' => 'u:'.$this->vorsitz->id, 'vorstand' => true]);
        $this->dienst->anlegen(['titel' => 'Allgemeines', 'zustaendig' => 'u:'.$this->vorsitz->id]);
        Livewire::test(Aufgabenliste::class)->assertOk()->assertSee('Protokoll verteilen')->assertDontSee('Allgemeines');
        Livewire::test(Wiedervorlagenliste::class)->assertOk()->assertSee('Protokoll verteilen')->assertSee('Allgemeines');
    }

    #[Test]
    public function aus_der_akte_entsteht_die_wiedervorlage_mit_bezug(): void
    {
        $thema = app(Themen::class)->anlegen('Helferfest', null, null);
        Livewire::test(Themenakte::class, ['thema' => $thema])
            ->callAction('wiedervorlage', ['titel' => 'Getränke bestellen', 'datum' => '2026-06-01', 'zustaendig' => 'u:'.$this->vorsitz->id])
            ->assertHasNoActionErrors()->assertSee('Getränke bestellen');
        $this->assertSame($thema, (int) DB::table('wiedervorlage')->where('titel', 'Getränke bestellen')->value('thema_id'));
    }

    #[Test]
    public function die_liste_erledigt_verschiebt_und_legt_an(): void
    {
        $id = (string) $this->dienst->anlegen(['titel' => 'Abhaken', 'zustaendig' => 'u:'.$this->vorsitz->id, 'datum' => '2026-05-01']);
        Livewire::test(Wiedervorlagenliste::class)
            ->callAction(TestAction::make('woche')->table($id))
            ->callAction(TestAction::make('anlegen')->table(), ['titel' => 'Neu aus der Liste', 'datum' => '2026-05-10', 'zustaendig' => 'r:kasse'])
            ->assertHasNoActionErrors();
        $this->assertSame('2026-05-11', DB::table('wiedervorlage')->where('id', $id)->value('datum'));
        $this->assertSame('kasse', DB::table('wiedervorlage')->where('titel', 'Neu aus der Liste')->value('rolle'));
        Livewire::test(Wiedervorlagenliste::class)->callAction(TestAction::make('erledigt')->table($id));
        $this->assertSame('erledigt', DB::table('wiedervorlage')->where('id', $id)->value('status'));
    }

    #[Test]
    public function markierte_lassen_sich_erledigen_verschieben_und_entfallen(): void
    {
        $neu = fn (string $titel): string => (string) $this->dienst->anlegen(['titel' => $titel, 'zustaendig' => 'u:'.$this->vorsitz->id, 'datum' => '2026-05-01']);
        [$a, $b, $c] = [$neu('Eins'), $neu('Zwei'), $neu('Drei')];
        $status = fn (string $id): string => (string) DB::table('wiedervorlage')->where('id', $id)->value('status');

        Livewire::test(Wiedervorlagenliste::class)->selectTableRecords([$a, $b])
            ->callAction(TestAction::make('alleVerschieben')->table()->bulk(), ['datum' => '2026-06-01'])
            ->assertNotified('2 Wiedervorlagen verschoben');
        $this->assertSame('2026-06-01', DB::table('wiedervorlage')->where('id', $b)->value('datum'));

        Livewire::test(Wiedervorlagenliste::class)->selectTableRecords([$a, $b])
            ->callAction(TestAction::make('alleErledigt')->table()->bulk())->assertNotified('2 Wiedervorlagen erledigt');
        $this->assertSame('erledigt', $status($a));

        // Erledigte stehen nicht mehr in der Liste der offenen; nur die offene entfällt, mit Grund
        Livewire::test(Wiedervorlagenliste::class)->set('tableFilters.auswahl.value', 'alle')->selectTableRecords([$a, $c])
            ->callAction(TestAction::make('alleEntfallen')->table()->bulk(), ['grund' => 'Hat sich erledigt'])
            ->assertNotified('1 Wiedervorlage entfallen');
        $this->assertSame('entfallen', $status($c));
    }

    #[Test]
    public function die_startseite_zeigt_meine_wiedervorlagen_und_laesst_abhaken(): void
    {
        $id = $this->dienst->anlegen(['titel' => 'Bescheid anfordern', 'zustaendig' => 'u:'.$this->vorsitz->id, 'datum' => '2026-05-01']);
        $this->get(Start::getUrl())->assertOk()->assertSee('Guten Morgen, Vorsitz', false)->assertSee('Meine Wiedervorlagen')
            ->assertSee('Bescheid anfordern')->assertSee('Überfällig')->assertSee('Zu erledigen');

        Livewire::test(Start::class)->call('verschieben', $id, 'morgen');
        $this->assertSame('2026-05-05', DB::table('wiedervorlage')->where('id', $id)->value('datum'));
        Livewire::test(Start::class)->call('erledigen', $id)
            ->set('neuTitel', 'Schnell notiert')->set('neuWann', 'monat')->call('schnellAnlegen')->assertSet('neuTitel', '');
        $this->assertSame('erledigt', DB::table('wiedervorlage')->where('id', $id)->value('status'));
        $this->assertSame('2026-06-04', DB::table('wiedervorlage')->where('titel', 'Schnell notiert')->value('datum'));
    }
}
