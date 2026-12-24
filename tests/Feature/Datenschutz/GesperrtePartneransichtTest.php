<?php

declare(strict_types=1);

namespace Tests\Feature\Datenschutz;

use App\Datenschutz\Verarbeitungssperren;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Partner\Anschriftenart;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Die Partneransicht zeigt und ändert nur den geöffneten Partner, auch wenn der Browser andere IDs zurückschickt (17.3). */
final class GesperrtePartneransichtTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $offen;

    private int $gesperrt;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $verwaltung = app(Partnerverwaltung::class);
        $anschrift = ['strasse' => 'Geheimweg', 'hausnummer' => '9', 'plz' => '68161', 'ort' => 'Mannheim', 'land' => 'DE'];
        $this->offen = $verwaltung->personAnlegen('2020-01-01', ['vorname' => 'Olga', 'nachname' => 'Offen'], email: 'olga@example.org');
        $this->gesperrt = $verwaltung->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Sperre'], email: 'ida@example.org');
        foreach ([$this->offen, $this->gesperrt] as $id) {
            $verwaltung->anschriftHinzufuegen($id, Anschriftenart::cases()[0], '2020-01-01', $anschrift);
        }
        app(Verarbeitungssperren::class)->sperren($this->gesperrt, now()->toDateString(), 'alles', 'einschraenkung');
    }

    #[Test]
    public function der_partner_laesst_sich_nach_dem_oeffnen_nicht_austauschen(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::withQueryParams(['partner' => $this->offen])->test(PartnerAnsicht::class)->set('partner', $this->gesperrt);
    }

    #[Test]
    public function aktionen_nehmen_nur_werte_des_geoeffneten_partners(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        foreach (['anschrift' => 'anschrift_zustand', 'email_adresse' => 'email_adresse_zustand'] as $anker => $gruppe) {
            foreach ([$this->offen => true, $this->gesperrt => false] as $partner => $geht) {
                $id = (int) DB::table($anker)->where('partner_id', $partner)->value('id');
                $this->oeffnen('aendern', ['gruppe' => $gruppe, 'schluessel' => $id], $geht);
                $zustand = (int) DB::table($gruppe)->where($anker.'_id', $id)->value('id');
                $this->oeffnen('korrigieren', ['gruppe' => $gruppe, 'zustand' => $zustand], $geht);
            }
        }
        $this->oeffnen('aendern', ['gruppe' => 'personenname', 'schluessel' => $this->offen], true);
        $this->oeffnen('aendern', ['gruppe' => 'personenname', 'schluessel' => $this->gesperrt], false);
        $this->oeffnen('aendern', ['gruppe' => 'unbekannt', 'schluessel' => $this->offen], false);
    }

    #[Test]
    public function auch_bankdaten_und_mandate_anderer_partner_bleiben_zu(): void
    {
        $this->anmelden(Rolle::Kasse);
        foreach ([$this->offen => true, $this->gesperrt => false] as $partner => $geht) {
            $iban = $geht ? 'DE89370400440532013000' : 'DE02120300000000202051';
            $bank = app(Bankverbindungen::class)->anlegen($partner, '2024-01-01', 'Testkonto', $iban);
            $mandat = app(Mandate::class)->erteilen($partner, $bank, '2024-01-01', 'Fassung 1');
            $this->oeffnen('bankverbindungAendern', ['schluessel' => $bank], $geht);
            $this->oeffnen('mandatStatus', ['schluessel' => $mandat, 'status' => 'gesperrt'], $geht);
        }
    }

    /** @param  array<string, mixed>  $argumente */
    private function oeffnen(string $aktion, array $argumente, bool $geht): void
    {
        $seite = Livewire::withQueryParams(['partner' => $this->offen])->test(PartnerAnsicht::class)->call('mountAction', $aktion, $argumente);
        $seite->assertDontSee('Ida')->assertDontSee('ida@example.org');
        $this->assertSame($geht ? 1 : 0, count((array) $seite->get('mountedActions')), $aktion.' '.json_encode($argumente));
    }
}
