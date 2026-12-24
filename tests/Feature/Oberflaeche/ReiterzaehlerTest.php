<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Mitglieder\Unterreiter;
use App\Filament\Seiten\Start;
use App\Filament\Seiten\Start\Wiedervorlagenliste;
use App\Filament\Seiten\Vereinsleben\Veranstaltungsliste;
use App\Models\User;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Wiedervorlagen\Wiedervorlagen;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Zähler an den Reitern (Fachkonzept 19.2) und Pflichtlinks auf jeder Portalseite (15.4). Daten erfunden. */
final class ReiterzaehlerTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $konto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.reiterzaehler' => true]);
        $user = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($user, Rolle::Vorsitz, '2020-01-01');
        $this->actingAs($user);
        $this->konto = (int) $user->id;
        Filament::setCurrentPanel('verwaltung');
    }

    #[Test]
    public function der_reiter_zeigt_die_offenen_punkte_und_die_startseite_zaehlt_frisch(): void
    {
        $this->assertNull(Wiedervorlagenliste::getNavigationBadge());
        // Was jemand anderes ändert, bleibt bis zu 30 Sekunden gemerkt; die Startseite erneuert
        $ich = User::query()->findOrFail($this->konto);
        $andere = $this->konto('Stellvertretung');
        $this->aktiveRolle($andere, Rolle::Vorsitz, '2020-01-01');
        $this->actingAs($andere);
        app(Wiedervorlagen::class)->anlegen(['titel' => 'Getan', 'zustaendig' => 'u:'.$this->konto, 'datum' => now()->subDay()->toDateString()]);
        $this->actingAs($ich);
        $this->assertNull(Wiedervorlagenliste::getNavigationBadge());
        $this->get(Start::getUrl())->assertOk();
        $this->assertSame('1', Wiedervorlagenliste::getNavigationBadge());
        $this->assertSame('Meine fälligen Wiedervorlagen: 1', Wiedervorlagenliste::getNavigationBadgeTooltip());
        $this->get(Wiedervorlagenliste::getUrl())->assertOk()->assertSee('Getan');
        $this->assertNull(Veranstaltungsliste::getNavigationBadge());
    }

    #[Test]
    public function ein_alter_stand_wird_gezeigt_und_nach_der_antwort_neu_gezaehlt(): void
    {
        // Messung 1.12.2026: Das Neuzählen nach 30 Sekunden hielt eine beliebige Seite bis zu 1,9 s auf
        $this->assertNull(Wiedervorlagenliste::getNavigationBadge());
        $andere = $this->konto('Stellvertretung');
        $this->aktiveRolle($andere, Rolle::Vorsitz, '2020-01-01');
        $ich = User::query()->findOrFail($this->konto);
        $this->actingAs($andere);
        app(Wiedervorlagen::class)->anlegen(['titel' => 'Von anderen', 'zustaendig' => 'u:'.$this->konto, 'datum' => now()->subDay()->toDateString()]);
        $this->actingAs($ich);

        $this->travel(31)->seconds();
        request()->attributes->remove('reiterzaehler:'.$this->konto.':'.now()->toDateString());
        $this->assertNull(Wiedervorlagenliste::getNavigationBadge(), 'erst der alte Stand, ohne zu warten');
        app()->terminate();
        request()->attributes->remove('reiterzaehler:'.$this->konto.':'.now()->toDateString());
        $this->assertSame('1', Wiedervorlagenliste::getNavigationBadge(), 'nach der Antwort neu gezählt');
    }

    #[Test]
    public function eigene_aenderung_zaehlt_sofort_frisch(): void
    {
        $aufgaben = app(Wiedervorlagen::class);
        $id = $aufgaben->anlegen(['titel' => 'Offen', 'zustaendig' => 'u:'.$this->konto, 'datum' => now()->subDay()->toDateString()]);
        $this->assertSame('1', Wiedervorlagenliste::getNavigationBadge(), 'nach eigener Änderung ohne 30 Sekunden Wartezeit');

        $aufgaben->erledigen($id);
        $this->assertNull(Wiedervorlagenliste::getNavigationBadge(), 'der letzte Punkt ist erledigt: die Zahl verschwindet');
    }

    #[Test]
    public function ausgeschaltet_wird_nichts_gezaehlt(): void
    {
        config(['app.reiterzaehler' => false]);
        DB::enableQueryLog();
        $this->assertNull(Wiedervorlagenliste::getNavigationBadge());
        $this->assertSame([], DB::getQueryLog());
    }

    #[Test]
    public function jede_seite_mit_arbeitsliste_hat_einen_zaehler(): void
    {
        $quelle = (string) file_get_contents((string) (new \ReflectionClass(Arbeitslisten::class))->getFileName());
        preg_match_all('/^use (App\\\\Filament\\\\Seiten\\\\[\w\\\\]+);/m', $quelle, $seiten);
        $ohne = [];
        foreach ($seiten[1] as $seite) {
            // Die Startseite nennt alle Listen, sie braucht keinen Zähler; Unterreiter zählen am Reiter „Stammdatenpflege“ mit
            if (! str_ends_with($seite, '\\Start') && ! is_subclass_of($seite, Unterreiter::class) && (new \ReflectionMethod($seite, 'getNavigationBadge'))->getDeclaringClass()->getName() !== $seite) {
                $ohne[] = $seite;
            }
        }
        $this->assertSame([], $ohne, 'Bitte den Trait ZeigtZaehler ergänzen.');
    }

    #[Test]
    public function portal_und_formulare_verlinken_impressum_und_datenschutz(): void
    {
        foreach (['portal.aktiv' => true, 'verein.impressum' => 'Impressum des Vereins', 'verein.datenschutzhinweise' => 'Hinweise'] as $schluessel => $wert) {
            DB::transaction(function () use ($schluessel, $wert): void {
                Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Test');
                app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Test', kommentar: 'Test', heute: '2020-01-01');
            });
        }
        // Im Portal die Fassung unter dem Portalhost (27.11.2026), in den Formularen die unter /formulare
        foreach (['portal.anmelden', 'portal.registrieren', 'portal.gesendet', 'portal.email-statt-brief', 'portal.impressum', 'portal.satzung'] as $seite) {
            $this->get(route($seite))->assertOk()->assertSee(route('portal.impressum'))->assertSee(route('portal.datenschutz'))
                ->assertDontSee(route('formulare.impressum'));
        }
        $this->get(route('portal.datenschutz'))->assertOk()->assertSee('Hinweise');
        $this->get(route('formulare.regelwerke'))->assertOk()->assertSee(route('formulare.impressum'))->assertSee(route('formulare.datenschutz'));
        // Jede Portalseite nutzt den Rahmen mit der Fußzeile
        foreach (glob(resource_path('views/portal/*.blade.php')) ?: [] as $ansicht) {
            $this->assertStringContainsString('<x-portal-rahmen', (string) file_get_contents($ansicht), $ansicht);
        }
    }
}
