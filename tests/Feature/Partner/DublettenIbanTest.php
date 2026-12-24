<?php

declare(strict_types=1);

namespace Tests\Feature\Partner;

use App\Datenschutz\Bankdatenloeschung;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Lastschrift\Bankverbindungen;
use App\Partner\Dublettensuche;
use App\Partner\Partnerverwaltung;
use App\Support\Iban;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Gleiche IBAN in der Dublettenprüfung (Fachkonzept 6.4, 26.11.2026). Daten erfunden. */
final class DublettenIbanTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string KONTO = 'DE89 3704 0044 0532 0130 00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        $konto = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($konto, Rolle::Mitgliederverwaltung, '2020-01-01');
        $this->actingAs($konto);
    }

    private function person(string $vorname, string $nachname, ?string $iban = null): int
    {
        $id = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => $vorname, 'nachname' => $nachname], null, null, null);
        if ($iban !== null) {
            app(Bankverbindungen::class)->anlegen($id, '2020-01-01', null, $iban);
        }

        return $id;
    }

    /** @return array<string, string> Paar → Gründe */
    private function paare(): array
    {
        $paare = [];
        foreach (app(Dublettensuche::class)->paare('2026-05-04') as $p) {
            $paare[$p['a'].'-'.$p['b']] = $p['gruende'];
        }

        return $paare;
    }

    #[Test]
    public function gleiche_iban_bei_aehnlichem_namen_ist_ein_dublettenverdacht(): void
    {
        $a = $this->person('Katharina', 'Beispiel', self::KONTO);
        $b = $this->person('Katarina', 'Beispiel', 'DE89370400440532013000');

        $this->assertSame('ähnlicher Name (96 %), gleiche IBAN', $this->paare()["{$a}-{$b}"] ?? null);
    }

    #[Test]
    public function ein_familienkonto_ist_kein_treffer_sondern_nur_ein_hinweis(): void
    {
        $mutter = $this->person('Petra', 'Erfunden', self::KONTO);
        $kind = $this->person('Maximilian', 'Erfunden', self::KONTO);
        $fremd = $this->person('Otto', 'Anders', 'DE02120300000000202051');

        $this->assertArrayNotHasKey("{$mutter}-{$kind}", $this->paare());
        $suche = app(Dublettensuche::class);
        $this->assertSame([$kind], array_column($suche->gleichesKonto(self::KONTO, $mutter, '2026-05-04'), 'id'));
        $this->assertSame([$mutter, $kind], array_column($suche->gleichesKonto('de89370400440532013000', null, '2026-05-04'), 'id'));
        $this->assertSame([], $suche->gleichesKonto('DE00 1234', null, '2026-05-04'));
        $this->assertSame([], $suche->kontoteiler($fremd, '2026-05-04'));

        $teiler = $suche->kontoteiler($mutter, '2026-05-04');
        $this->assertCount(1, $teiler);
        $this->assertSame('Maximilian Erfunden (Partner '.DB::table('partner')->where('id', $kind)->value('partnernummer').')', array_values($teiler)[0][0]['anzeige']);
    }

    #[Test]
    public function partneransicht_und_erfassung_zeigen_das_gemeinsame_konto_nur_mit_bankrecht(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $mutter = $this->person('Petra', 'Erfunden', self::KONTO);
        $kind = $this->person('Maximilian', 'Erfunden', self::KONTO);
        $neu = $this->person('Otto', 'Anders');

        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse, '2020-01-01');
        $this->actingAs($kasse);
        Livewire::test(PartnerAnsicht::class, ['partner' => $mutter])->assertOk()->assertSee('Dieses Konto nutzen auch')->assertSee('Maximilian Erfunden');
        Livewire::test(PartnerAnsicht::class, ['partner' => $neu])->mountAction('bankverbindungHinzufuegen')
            ->fillForm(['iban' => self::KONTO], 'mountedActionSchema0')->assertMountedActionModalSee(['Dieses Konto nutzen auch', 'Petra Erfunden', 'Maximilian Erfunden']);

        $schrift = $this->mitZweitemFaktor($this->konto('Schrift2'));
        $this->aktiveRolle($schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($schrift);
        Livewire::test(PartnerAnsicht::class, ['partner' => $kind])->assertOk()->assertDontSee('Dieses Konto nutzen auch');
    }

    #[Test]
    public function geloeschte_bankdaten_gelten_nicht_als_gleiches_konto(): void
    {
        $a = $this->person('Katharina', 'Beispiel', self::KONTO);
        $b = $this->person('Katarina', 'Beispiel', 'DE02120300000000202051');
        // So sieht es nach der Bankdatenlöschung aus: alle tragen dieselbe Platzhalter-IBAN
        Kontextpflicht::testaufbau(fn () => DB::table('bankverbindung_zustand')->whereIn('bankverbindung_id', DB::table('bankverbindung')->whereIn('partner_id', [$a, $b])->pluck('id'))
            ->update(['iban_suchwert' => Iban::suchwert(Bankdatenloeschung::IBAN)]));

        $this->assertArrayNotHasKey("{$a}-{$b}", $this->paare());
        $this->assertSame([], app(Dublettensuche::class)->kontoteiler($a, '2026-05-04'));
    }
}
