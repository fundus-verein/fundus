<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Mitglieder\Mitgliederfilter;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\Mitgliedschaft;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Portal\Portalstatus;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/**
 * Portalzugang in der Partnerverwaltung (26.11.2026): Kurzüberblick der Partneransicht, Spalte und Filter
 * „Portal“ in der Mitgliederliste. Alle Daten sind erfunden.
 */
final class PortalstatusTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    /** @var array<string, int> Vorname => Partner */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Mitgliederverwaltung);
        $this->actingAs($user);
        $this->portalSchalten(true);

        $art = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Portaltest ordentlich', true, true);
        foreach (['Anna', 'Ben', 'Cem', 'Dora'] as $vorname) {
            $this->p[$vorname] = app(Partnerverwaltung::class)->personAnlegen('2010-01-01', ['vorname' => $vorname, 'nachname' => 'Portaltest']);
            app(Mitgliederverwaltung::class)->aufnehmen($this->p[$vorname], '2020-01-01', $art);
        }
        // Anna hat Zugang seit dem 1.3.2026, Ben ein gesperrtes Konto, Cem nur ein Zweitkonto der Administration, Dora nichts
        $this->kontoZuordnen($this->p['Anna'], '2026-03-01');
        $ben = $this->kontoZuordnen($this->p['Ben'], '2026-03-01');
        Kontextpflicht::testaufbau(fn () => $ben->forceFill(['gesperrt_ab' => now()->subDay()])->save());
        $this->kontoZuordnen($this->p['Cem'], '2026-03-01', zweitkonto: true);
    }

    private function portalSchalten(bool $an): void
    {
        DB::transaction(function () use ($an): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('portal.aktiv', now()->toDateString(), $an);
        });
    }

    private function kontoZuordnen(int $partner, string $ab, bool $zweitkonto = false): User
    {
        $user = $this->konto('Konto '.$partner);
        DB::transaction(function () use ($user, $partner, $ab, $zweitkonto): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
            (new Zeitreihe('benutzer_partner', ['user_id' => $user->id]))->fortschreiben($ab, ['partner_id' => $partner, 'zweitkonto' => $zweitkonto]);
        });

        return $user;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return list<string>
     */
    private function treffer(array $definition, ?string $tag = null): array
    {
        $tag ??= now()->toDateString();
        $namen = Mitgliederfilter::anwenden(Mitgliedschaft::zumStichtag($tag), $definition, $tag)
            ->where('anzeigename', 'like', '% Portaltest')->pluck('anzeigename')->map(fn (string $n): string => explode(' ', $n)[0])->all();
        sort($namen);

        return $namen;
    }

    #[Test]
    public function status_je_person_zum_stichtag(): void
    {
        $heute = now()->toDateString();
        $this->assertSame(['status' => Portalstatus::Zugang, 'seit' => '2026-03-01'], Portalstatus::fuerPartner($this->p['Anna'], $heute));
        $this->assertSame(Portalstatus::Gesperrt, Portalstatus::fuerPartner($this->p['Ben'], $heute)['status']);
        // Das Zweitkonto der Administration zählt nicht fürs Portal (E-40)
        $this->assertSame(['status' => Portalstatus::KeinZugang, 'seit' => null], Portalstatus::fuerPartner($this->p['Cem'], $heute));
        $this->assertSame(Portalstatus::KeinZugang, Portalstatus::fuerPartner($this->p['Dora'], $heute)['status']);
        // Vor der Zuordnung gab es keinen Zugang
        $this->assertSame(Portalstatus::KeinZugang, Portalstatus::fuerPartner($this->p['Anna'], '2026-02-28')['status']);
    }

    #[Test]
    public function filter_portal_wirkt_und_steht_im_klartext(): void
    {
        $this->assertSame(['Anna'], $this->treffer(['portal' => ['zugang']]));
        $this->assertSame(['Cem', 'Dora'], $this->treffer(['portal' => ['kein_zugang']]));
        $this->assertSame(['Anna', 'Ben'], $this->treffer(['portal' => ['zugang', 'gesperrt']]));
        $this->assertSame(['Anna', 'Ben', 'Cem', 'Dora'], $this->treffer(['portal' => ['kein_zugang']], '2026-01-01'));
        $this->assertStringContainsString('Portal: Zugang oder gesperrt', Mitgliederfilter::klartext(['portal' => ['gesperrt', 'zugang']], '2027-01-01'));

        $this->expectException(\DomainException::class);
        Mitgliederfilter::pruefen(['portal' => ['irgendwas']]);
    }

    #[Test]
    public function mitgliederliste_zeigt_spalte_und_filter_nur_bei_offenem_portal(): void
    {
        Livewire::test(Mitgliederliste::class)
            ->assertTableColumnExists('portal')
            ->filterTable('portal', ['gesperrt'])
            ->assertCanSeeTableRecords(Mitgliedschaft::zumStichtag(now()->toDateString())->where('partner_id', $this->p['Ben'])->get())
            ->assertCanNotSeeTableRecords(Mitgliedschaft::zumStichtag(now()->toDateString())->where('partner_id', $this->p['Anna'])->get());

        $this->portalSchalten(false);
        Livewire::test(Mitgliederliste::class)->assertTableColumnDoesNotExist('portal');
    }

    #[Test]
    public function partneransicht_nennt_den_zugang_in_der_uebersicht(): void
    {
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->p['Anna']])->assertSee('Zugang seit 01.03.2026');
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->p['Ben']])->assertSee('gesperrt');
        // Die Kanalwahl im Reiter Kommunikation sagt „kein Zugang zum Portal“, darum mit dem Feldnamen davor
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->p['Dora']])->assertSeeInOrder(['Portal</td>', 'kein Zugang'], false);

        $this->portalSchalten(false);
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->p['Anna']])->assertDontSee('Zugang seit');
    }
}
