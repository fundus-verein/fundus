<?php

declare(strict_types=1);

namespace Tests\Feature\Antraege;

use App\Antraege\Antraege;
use App\Antraege\Antragsarten;
use App\Antraege\Antragsstatus;
use App\Filament\Ablauf\Antragsablauf;
use App\Filament\Seiten\Vorstand\Antragsakte;
use App\Filament\Seiten\Vorstand\Beschlussliste;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Vorstand\Abstimmungen;
use App\Vorstand\Aemter;
use App\Vorstand\Beschluesse;
use App\Vorstand\Besetzungen;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Benutzerkonten;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Vorstand\MitMitgliedern;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Der Vorstand stimmt über einen Antrag ab; der Schluss trägt die Entscheidung ein (Fachkonzept 13.6, 12.3) */
final class AntragAbstimmungTest extends TestCase
{
    use DatabaseTransactions;
    use MitMitgliedern;
    use MitRollen;

    private Abstimmungen $abstimmungen;

    private Antraege $antraege;

    private User $leitung;

    private User $admin;

    /** @var array<string, User> */
    private array $konten = [];

    /** @var array<string, int> */
    private array $partner = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        $this->abstimmungen = app(Abstimmungen::class);
        $this->antraege = app(Antraege::class);
        $vorstand = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Vorstand', 'V');
        $beisitz = app(Aemter::class)->anlegen($vorstand, '2020-01-01', 'Beisitz', false, true, false);

        $this->leitung = $this->mitZweitemFaktor($this->konto('Leitung'));
        $this->aktiveRolle($this->leitung, Rolle::Vorsitz, '2020-01-01');
        // Administration auf eigenem Konto (E-40): ordnet die Konten den Personen zu
        $this->admin = $this->mitZweitemFaktor($this->konto('Administration'));
        $this->aktiveRolle($this->admin, Rolle::Administrator, '2020-01-01');
        $this->actingAs($this->leitung);

        foreach (['Anna', 'Ben', 'Cem'] as $vorname) {
            $partner = $this->mitgliedAnlegen($vorname, 'Test');
            app(Besetzungen::class)->besetzen($beisitz, $partner, '2024-01-01');
            $this->partner[$vorname] = $partner;
            $this->konten[$vorname] = $this->konto($vorname);
            app(Benutzerkonten::class)->partnerZuordnen($this->admin->id, $this->konten[$vorname]->id, $partner, '2024-01-01');
        }
    }

    private function antrag(?int $antragsteller = null): int
    {
        $antragsteller ??= app(Partnerverwaltung::class)->organisationAnlegen('2026-01-01', ['name' => 'Grundschule Abstimmung']);
        $id = $this->antraege->erfassen($antragsteller, app(Antragsarten::class)->id('projektfoerderung'), '2026-04-01', 'koerperschaft',
            'Theater-AG', 'Kostüme für die Theater-AG.', '800.00');
        $this->antraege->statusWechseln($id, Antragsstatus::InVorpruefung);
        $this->antraege->statusWechseln($id, Antragsstatus::InBeratung);

        return $id;
    }

    /** @param array<string, string> $stimmen */
    private function abstimmen(int $abstimmung, array $stimmen): void
    {
        foreach ($stimmen as $vorname => $stimme) {
            $this->actingAs($this->konten[$vorname]);
            $this->abstimmungen->stimmeAbgeben($abstimmung, $stimme);
        }
        $this->actingAs($this->leitung);
    }

    #[Test]
    public function angenommen_wird_bewilligt_mit_beschluss(): void
    {
        $antrag = $this->antrag();
        $id = $this->abstimmungen->ueberAntragEroeffnen($antrag, 'sitzung', '2026-05-04');
        $this->assertSame(Antragsstatus::InAbstimmung, $this->antraege->status($antrag));
        $this->assertStringContainsString('mit 800,00 €', $this->abstimmungen->abstimmung($id)->wortlaut);

        $this->abstimmen($id, ['Anna' => 'ja', 'Ben' => 'ja', 'Cem' => 'nein']);
        $beschluss = $this->abstimmungen->schliessen($id, '2026-05-04');

        $this->assertSame(Antragsstatus::Bewilligt, $this->antraege->status($antrag));
        $this->assertSame($beschluss, (int) DB::table('antrag_entscheidung')->where('antrag_id', $antrag)->value('beschluss_id'));
        $this->assertSame($beschluss, (int) DB::table('abstimmung')->where('id', $id)->value('beschluss_id'));
        $this->assertSame('2 Ja, 1 Nein, 0 Enthaltung', DB::table('beschluss')->where('id', $beschluss)->value('ergebnis'));
    }

    /** Audit 22.12.2026, N10: „in Abstimmung“ ohne Abstimmung war eine Sackgasse; Altfälle kommen wieder heraus */
    #[Test]
    public function ein_antrag_in_abstimmung_ohne_abstimmung_laesst_sich_nachholen(): void
    {
        $antrag = $this->antrag();
        Kontextpflicht::testaufbau(fn () => DB::table('antrag_status')->insert(['antrag_id' => $antrag, 'status' => 'in_abstimmung', 'durch' => auth()->id()]));
        $this->assertStringContainsString('Es läuft keine Abstimmung', (string) Antragsablauf::fuer($antrag)->naechster);

        Filament::setCurrentPanel('verwaltung');
        Livewire::test(Antragsakte::class, ['antrag' => $antrag])->assertActionVisible('abstimmung');
        $this->abstimmungen->ueberAntragEroeffnen($antrag, 'sitzung', '2026-05-04');
        $this->assertSame('Wartet auf das Ergebnis der Abstimmung im Vorstand.', Antragsablauf::fuer($antrag)->wartet);
        Livewire::test(Antragsakte::class, ['antrag' => $antrag])->assertActionHidden('abstimmung');
    }

    #[Test]
    public function die_beschlussansicht_zeigt_antrag_und_stimmen(): void
    {
        // 4.12.2026 (B2): Der Beschluss zeigt, über welchen Antrag er entscheidet und wer wie gestimmt hat
        $antrag = $this->antrag();
        $id = $this->abstimmungen->ueberAntragEroeffnen($antrag, 'sitzung', '2026-05-04');
        $this->abstimmen($id, ['Anna' => 'ja', 'Ben' => 'ja', 'Cem' => 'nein']);
        $beschluss = (int) $this->abstimmungen->schliessen($id, '2026-05-04');

        $herkunft = app(Beschluesse::class)->herkunft($beschluss);
        $this->assertSame($antrag, (int) $herkunft['antrag']?->id);
        $this->assertSame(['ja' => ['Anna Test', 'Ben Test'], 'nein' => ['Cem Test']], $herkunft['stimmen']);

        Filament::setCurrentPanel('verwaltung');
        Livewire::test(Beschlussliste::class)
            ->mountTableAction('ansehen', (string) $beschluss)
            ->assertMountedActionModalSee(['Theater-AG', 'Bewilligt', '2 Ja, 1 Nein', 'Ja: Anna Test, Ben Test', 'Nein: Cem Test'])
            ->assertMountedActionModalSeeHtml(Antragsakte::getUrl(['antrag' => $antrag]));
    }

    #[Test]
    public function geringerer_betrag_wird_teilbewilligung(): void
    {
        $antrag = $this->antrag();
        $id = $this->abstimmungen->ueberAntragEroeffnen($antrag, 'sitzung', '2026-05-04', '500.00');
        $this->abstimmen($id, ['Anna' => 'ja', 'Ben' => 'ja']);
        $this->abstimmungen->schliessen($id, '2026-05-04');

        $this->assertSame(Antragsstatus::Teilbewilligt, $this->antraege->status($antrag));
        $this->assertSame('500.00', DB::table('antrag_entscheidung')->where('antrag_id', $antrag)->value('betrag'));

        $this->expectExceptionMessage('höchstens der beantragte Betrag');
        $this->abstimmungen->ueberAntragEroeffnen($this->antrag(), 'sitzung', '2026-05-04', '900.00');
    }

    #[Test]
    public function abgelehnt_oder_vertagt(): void
    {
        $abgelehnt = $this->antrag();
        $id = $this->abstimmungen->ueberAntragEroeffnen($abgelehnt, 'sitzung', '2026-05-04');
        $this->abstimmen($id, ['Anna' => 'nein', 'Ben' => 'nein']);
        $this->abstimmungen->schliessen($id, '2026-05-04');
        $this->assertSame(Antragsstatus::Abgelehnt, $this->antraege->status($abgelehnt));

        // 1 von 3 nimmt teil: nicht beschlussfähig, der Antrag ist vertagt und kann wieder beraten werden
        $vertagt = $this->antrag();
        $zweite = $this->abstimmungen->ueberAntragEroeffnen($vertagt, 'sitzung', '2026-05-04');
        $this->abstimmen($zweite, ['Anna' => 'ja']);
        $this->abstimmungen->schliessen($zweite, '2026-05-04');
        $this->assertSame(Antragsstatus::Vertagt, $this->antraege->status($vertagt));
    }

    #[Test]
    public function antragsteller_im_vorstand_ist_ausgeschlossen(): void
    {
        $antrag = $this->antrag($this->partner['Cem']);
        $id = $this->abstimmungen->ueberAntragEroeffnen($antrag, 'umlauf', '2026-05-04');

        $this->assertSame('ausschluss', DB::table('abstimmung_befangenheit')->where('abstimmung_id', $id)->where('partner_id', $this->partner['Cem'])->value('art'));
        $this->abstimmen($id, ['Anna' => 'ja', 'Ben' => 'ja']);
        $this->assertTrue($this->abstimmungen->stand($id)['angenommen'], 'im Umlauf genügen alle Nicht-Ausgeschlossenen');

        $this->expectExceptionMessage('läuft schon eine Abstimmung');
        $this->abstimmungen->ueberAntragEroeffnen($antrag, 'umlauf', '2026-05-04');
    }

    #[Test]
    public function aus_der_akte_eroeffnen(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $antrag = $this->antrag();

        Livewire::test(Antragsakte::class, ['antrag' => $antrag])
            ->assertActionVisible('abstimmung')
            ->callAction('abstimmung', data: ['verfahren' => 'umlauf', 'eroeffnet_am' => '2026-05-04'])
            ->assertHasNoActionErrors()
            ->assertActionHidden('abstimmung')
            ->assertSee('noch offen: Anna Test, Ben Test, Cem Test');
        $this->assertSame('2026-05-11', DB::table('abstimmung')->where('antrag_id', $antrag)->value('frist'));
    }
}
