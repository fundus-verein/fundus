<?php

declare(strict_types=1);

namespace Tests\Feature\Zugang;

use App\Filament\Seiten\Verwaltung\Rechte;
use App\Models\User;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use App\Zugang\Rechtematrix;
use App\Zugang\Rolle;
use App\Zugang\Rollenvergabe;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Rechtematrix ändern mit zweiter Person (Fachkonzept 4.3, I63 bis I65) */
final class RechtematrixAendernTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $admin;

    private User $vorsitz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-05-03 10:00');
        $this->admin = $this->konto('Ada Admin');
        $this->aktiveRolle($this->admin, Rolle::Administrator);
        $this->vorsitz = $this->konto('Vera Vorsitz');
        $this->aktiveRolle($this->vorsitz, Rolle::Vorsitz);
    }

    /** @return list<string> */
    private function rechte(string $rolle): array
    {
        return app(Rechtematrix::class)->rechteAm($rolle, '2027-06-01');
    }

    #[Test]
    public function eine_zweite_person_setzt_um_und_erst_dann_gilt_es(): void
    {
        $matrix = app(Rechtematrix::class);
        $neu = [...array_diff($this->rechte('schriftfuehrung'), ['rundmail']), 'protokoll_sehen'];

        $this->assertSame(Rechtematrix::BEANTRAGT, $matrix->beantragen($this->admin->id, 'schriftfuehrung', '2027-06-01', $neu, 'Vorstandsbeschluss 28.04.2027'));
        $this->assertContains('rundmail', $this->rechte('schriftfuehrung'), 'Beantragt gilt noch nicht');
        $antrag = $matrix->offene()[0];
        $this->assertSame(['Änderungs- und Zugriffsprotokoll sehen'], $antrag->erteilen);
        $this->assertSame(1, $matrix->zuEntscheiden($this->vorsitz->id));
        $this->assertSame(0, $matrix->zuEntscheiden($this->admin->id), 'Den eigenen Antrag entscheidet man nicht');

        try {
            $matrix->umsetzen($this->admin->id, (int) $antrag->id);
            $this->fail('Selbst umsetzen darf nicht gehen');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Vier-Augen', $e->getMessage());
        }
        $matrix->umsetzen($this->vorsitz->id, (int) $antrag->id);

        $this->assertEqualsCanonicalizing($neu, $this->rechte('schriftfuehrung'));
        $this->assertContains('rundmail', $matrix->rechteAm('schriftfuehrung', '2027-05-31'), 'Bis zum Vortag wie bisher');
        $this->assertSame([], $matrix->offene());

        $schrift = $this->konto('Sina Schrift');
        $this->aktiveRolle($schrift, Rolle::Schriftfuehrung);
        $this->travelTo('2027-06-01 08:00');
        app(Berechtigungen::class)->vergessen();
        $this->assertFalse(app(Berechtigungen::class)->darf($schrift->id, Recht::Rundmail, '2027-06-01'));
        $this->assertTrue(app(Berechtigungen::class)->darf($schrift->id, Recht::ProtokollSehen, '2027-06-01'));

        $protokoll = DB::table('aenderungsprotokoll')->where('tabelle', 'rolle_recht')->where('vorgang', 'Rechte einer Rolle umsetzen')->count();
        $this->assertSame(2, $protokoll, 'Ein Recht dazu, eines weg, beides im Änderungsprotokoll');
    }

    #[Test]
    public function ohne_freigabe_gilt_es_sofort_aber_nie_fuer_die_eigene_rolle(): void
    {
        app(Vereinsparameter::class)->festlegen('freigabe.rollenvergabe', '2027-05-03', false, heute: '2027-05-03');
        $matrix = app(Rechtematrix::class);

        $this->assertSame(Rechtematrix::SOFORT, $matrix->beantragen($this->vorsitz->id, 'kasse', '2027-06-01', [...$this->rechte('kasse'), 'rundmail'], 'Beschluss'));
        $this->assertContains('rundmail', $this->rechte('kasse'));
        $this->assertTrue((bool) DB::table('rolle_recht_aenderung')->where('rolle', 'kasse')->value('ohne_zweitfreigabe'), 'Für die Nachkontrolle markiert');
        $this->assertStringContainsString('dazu rundmail', (string) DB::table('nachkontrolle')->where('art', 'rechtematrix')->value('eckdaten'));

        // Der Vorsitz erweitert den Vorsitz: immer eine zweite Person (I65)
        $this->assertSame(Rechtematrix::BEANTRAGT, $matrix->beantragen($this->vorsitz->id, 'vorsitz', '2027-06-01', [...$this->rechte('vorsitz'), 'mitglied_aendern'], 'Beschluss'));
        // Rechte der eigenen Rolle wegnehmen geht allein
        $this->assertSame(Rechtematrix::SOFORT, $matrix->beantragen($this->admin->id, 'administrator', '2027-06-01', ['benutzer_verwalten'], 'Beschluss'));

        // Auch am Dienst vorbei lässt die Datenbank keine Selbsterweiterung ohne zweite Person zu
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('I65');
        DB::insert("insert into rolle_recht_aenderung (rolle, ab, erteilen, begruendung, beantragt_von, ohne_zweitfreigabe, entschieden_am, entscheidung)
            values ('administrator', '2027-06-01', '{vereinsparameter_aendern}', 'x', ?, true, now(), 'umgesetzt')", [$this->admin->id]);
    }

    #[Test]
    public function leitplanken_und_unsinnige_antraege_werden_abgelehnt(): void
    {
        $matrix = app(Rechtematrix::class);
        $fehler = function (callable $tun, string $text): void {
            try {
                $tun();
                $this->fail("Erwartet: {$text}");
            } catch (\DomainException $e) {
                $this->assertStringContainsString($text, $e->getMessage());
            }
        };
        $fehler(fn () => $matrix->beantragen($this->admin->id, 'kassenpruefung', '2027-06-01', [...$this->rechte('kassenpruefung'), 'kassenbuch_buchen'], 'x'), 'nur lesen');
        $fehler(fn () => $matrix->beantragen($this->admin->id, 'administrator', '2027-06-01', [...$this->rechte('administrator'), 'mitglieder_sehen'], 'x'), 'keinen Zugang zu Fachdaten');
        $fehler(fn () => $matrix->beantragen($this->admin->id, 'kasse', '2027-04-01', [], 'x'), 'nicht rückwirkend');
        $fehler(fn () => $matrix->beantragen($this->admin->id, 'kasse', '2027-06-01', $this->rechte('kasse'), 'x'), 'schon hat');
        $fehler(fn () => $matrix->beantragen($this->admin->id, 'kasse', '2027-06-01', ['rundmail'], ' '), 'begründen');
        $kasse = $this->konto('Kai Kasse');
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $fehler(fn () => $matrix->beantragen($kasse->id, 'kasse', '2027-06-01', ['rundmail'], 'x'), 'Benutzerkonten und Rollen verwalten');

        // Ein offener Antrag je Rolle; zurückziehen kann nur, wer beantragt hat; ablehnen nur mit Grund
        $matrix->beantragen($this->admin->id, 'kasse', '2027-06-01', [...$this->rechte('kasse'), 'rundmail'], 'Beschluss');
        $id = (int) $matrix->offene()[0]->id;
        $fehler(fn () => $matrix->zurueckziehen($this->vorsitz->id, $id), 'nur, wer den Antrag gestellt hat');
        $fehler(fn () => $matrix->ablehnen($this->vorsitz->id, $id, ''), 'Grund');
        $matrix->ablehnen($this->vorsitz->id, $id, 'Nicht beschlossen');
        $this->assertSame('abgelehnt', DB::table('rolle_recht_aenderung')->where('id', $id)->value('entscheidung'));
        $this->assertNotContains('rundmail', $this->rechte('kasse'));

        // Eine schon eingetragene spätere Änderung wird nicht überholt
        app(Vereinsparameter::class)->festlegen('freigabe.rollenvergabe', '2027-05-03', false, heute: '2027-05-03');
        $matrix->beantragen($this->admin->id, 'kasse', '2027-09-01', [...$this->rechte('kasse'), 'rundmail'], 'Beschluss');
        $fehler(fn () => $matrix->beantragen($this->admin->id, 'kasse', '2027-06-01', [...$this->rechte('kasse'), 'rundmail'], 'x'), 'ab 01.09.2027 schon eine Änderung');
    }

    #[Test]
    public function die_seite_beantragt_und_eine_zweite_person_setzt_um(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->actingAs($this->mitZweitemFaktor($this->admin));
        $rechte = [...$this->rechte('kasse'), 'rundmail'];
        Livewire::test(Rechte::class)->assertOk()->assertActionHidden('entscheiden')
            ->callAction('aendern', ['rolle' => 'kasse', 'ab' => '2027-06-01', 'begruendung' => 'Vorstandsbeschluss', 'rechte' => $rechte])
            ->assertHasNoActionErrors()->assertNotified('Beantragt; eine zweite Person setzt die Änderung um')
            ->assertSee('Beantragt, noch nicht umgesetzt')->assertSee('+ Rundmail');

        $this->actingAs($this->mitZweitemFaktor($this->vorsitz));
        $antrag = (int) app(Rechtematrix::class)->offene()[0]->id;
        Livewire::test(Rechte::class)->callAction('entscheiden', ['antrag' => $antrag, 'entscheidung' => 'umsetzen'])->assertHasNoActionErrors()
            ->assertDontSee('Beantragt, noch nicht umgesetzt');
        $this->assertContains('rundmail', $this->rechte('kasse'));

        Livewire::test(Rechte::class)->callAction('rolleAnlegen', ['bezeichnung' => 'Barkasse', 'beschreibung' => 'Kasse am Fest', 'fachdaten' => true])
            ->assertHasNoActionErrors()->assertNotified('Rolle angelegt');
        $this->assertTrue((bool) DB::table('rolle')->where('bezeichnung', 'Barkasse')->value('eigene'));
    }

    #[Test]
    public function eigene_rolle_anlegen_mit_rechten_ausstatten_und_vergeben(): void
    {
        app(Vereinsparameter::class)->festlegen('freigabe.rollenvergabe', '2027-05-03', false, heute: '2027-05-03');
        $matrix = app(Rechtematrix::class);
        $rolle = $matrix->rolleAnlegen($this->admin->id, 'Festausschuss', 'Plant das Sommerfest.', true, false);
        $this->assertSame('eigen_festausschuss', $rolle);
        $this->assertSame([], $this->rechte($rolle), 'Neu angelegt ohne Rechte');
        try {
            $matrix->rolleAnlegen($this->admin->id, 'festausschuss', 'Doppelt', true, false);
            $this->fail('Doppelte Bezeichnung');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('gibt es schon', $e->getMessage());
        }

        $matrix->beantragen($this->admin->id, $rolle, '2027-05-03', ['veranstaltungen_planen'], 'Vorstandsbeschluss');
        $helga = $this->konto('Helga Fest');
        app(Rollenvergabe::class)->beantragen($this->admin->id, $helga->id, $rolle, '2027-05-03');
        app(Berechtigungen::class)->vergessen();
        $this->assertSame([$rolle], app(Berechtigungen::class)->rollenAm($helga->id, '2027-05-03'));
        $this->assertTrue(app(Berechtigungen::class)->darf($helga->id, Recht::VeranstaltungenPlanen, '2027-05-03'));
        $this->assertFalse(app(Berechtigungen::class)->darf($helga->id, Recht::MitgliederSehen, '2027-05-03'));

        $matrix->rolleBeschreiben($this->admin->id, $rolle, 'Festkomitee', 'Plant alle Feste.');
        $this->assertSame('Festkomitee', DB::table('rolle')->where('schluessel', $rolle)->value('bezeichnung'));

        // Die festen Rollen bleiben, wie Fundus sie liefert, auch am Dienst vorbei
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('festen Rollen');
        DB::update("update rolle set bezeichnung = 'Kassenwart' where schluessel = 'kasse'");
    }
}
