<?php

declare(strict_types=1);

namespace Tests\Feature\Datenschutz;

use App\Datenschutz\Loeschliste;
use App\Filament\Seiten\Verwaltung\Loeschliste as Seite;
use App\Kommunikation\Einwilligungen;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Spenden\Spenden;
use App\Veranstaltungen\Dienste;
use App\Veranstaltungen\Veranstaltungen;
use App\Veranstaltungen\Veranstaltungsart;
use App\Veranstaltungen\Zielgruppe;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Benutzerkonten;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Löschliste mit Hinderungsgründen (Fachkonzept 17.4, I68). Alle Daten sind erfunden. */
final class LoeschlisteTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    /** @var array<string, int> Vorname => Partner */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->travelTo('2026-06-15 10:00:00');
        $art = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Löschtest-Art', true, true);
        $v = app(Mitgliederverwaltung::class);

        // Anna: ausgetreten zum 31.12.2020 → Frist ab 01.01.2021, 36 Monate → löschbar seit 01.01.2024
        $m = $v->aufnehmen($this->person('Anna'), '2015-01-01', $art);
        $v->kuendigen($m, '2020-10-01', '2021-01-01', kommentar: 'Testfall');
        // Ben: ausgetreten zum 31.12.2024 → erst 2028 löschbar
        $m = $v->aufnehmen($this->person('Ben'), '2015-01-01', $art);
        $v->kuendigen($m, '2024-10-01', '2025-01-01', kommentar: 'Testfall');
        // Cem: Antrag abgelehnt am 01.03.2025 → 6 Monate → löschbar seit 01.09.2025
        $m = $v->aufnehmen($this->person('Cem'), '2025-02-01', $art, nurBeantragt: true);
        $v->ablehnen($m, '2025-03-01', kommentar: 'Rückwirkend nachgetragen (Test)');
        // Dora: aktiv → nie auf der Liste
        $v->aufnehmen($this->person('Dora'), '2015-01-01', $art);
        // Emil: wie Anna, hat aber ein Benutzerkonto mit Rolle
        $m = $v->aufnehmen($this->person('Emil'), '2015-01-01', $art);
        $v->kuendigen($m, '2020-10-01', '2021-01-01', kommentar: 'Testfall');
    }

    private function person(string $vorname): int
    {
        return $this->p[$vorname] = app(Partnerverwaltung::class)->personAnlegen('2010-01-01', ['vorname' => $vorname, 'nachname' => 'Löschtest']);
    }

    /** @return array<string, array{anlass: string, faellig_ab: string, gruende: list<string>}> */
    private function liste(string $tag): array
    {
        $namen = array_flip($this->p);
        $ergebnis = [];
        foreach (app(Loeschliste::class)->am($tag) as $k) {
            if (isset($namen[$k->partner_id])) {
                $ergebnis[$namen[$k->partner_id]] = ['anlass' => $k->anlass, 'faellig_ab' => $k->faellig_ab, 'gruende' => $k->gruende];
            }
        }
        ksort($ergebnis);

        return $ergebnis;
    }

    #[Test]
    public function mit_austritt_ist_ein_ehemaliges_mitglied_sofort_faellig(): void
    {
        // Satzung des Beispielvereins: Name, Anschrift und Geburtsjahr sofort mit dem Austritt löschen.
        // Die Regel gilt für Austritte ab dem Tag, ab dem sie eingestellt ist: Ben tritt zum 01.01.2025 aus.
        app(Vereinsparameter::class)->festlegen('datenschutz.verzeichnisdaten_loeschen', '2024-12-01', 'mit Austritt', grundlage: 'Satzung § 2a Nr. 7', kommentar: 'Test', heute: '2026-06-15');

        $liste = $this->liste('2026-06-15');
        $this->assertSame('2025-01-01', $liste['Ben']['faellig_ab'], 'sofort mit Wirksamwerden des Austritts');
        $this->assertSame([], $liste['Ben']['gruende']);
        $this->assertSame('2024-01-01', $liste['Anna']['faellig_ab'], 'Austritt vor der Einstellung: Regel von damals');
        $this->assertArrayNotHasKey('Ben', $this->liste('2024-12-31'));
        $this->assertArrayHasKey('Ben', $this->liste('2025-01-01'), 'am Tag des Wirksamwerdens');
    }

    #[Test]
    public function ohne_einstellung_bleibt_die_frist_der_aufbewahrung(): void
    {
        $this->assertArrayNotHasKey('Ben', $this->liste('2026-06-15'));
        $this->assertSame('nach Frist', app(Vereinsparameter::class)->wert('datenschutz.verzeichnisdaten_loeschen', '2026-06-15'));
    }

    #[Test]
    public function fristen_und_hinderungsgruende(): void
    {
        $admin = $this->mitZweitemFaktor($this->konto('Admin'));
        $this->aktiveRolle($admin, Rolle::Administrator);
        $konto = $this->konto('Emil Löschtest');
        app(Benutzerkonten::class)->partnerZuordnen($admin->id, $konto->id, $this->p['Emil'], '2020-01-01');
        $this->aktiveRolle($konto, Rolle::Schriftfuehrung, '2020-01-01');

        $this->assertSame([
            'Anna' => ['anlass' => 'ehemaliges Mitglied', 'faellig_ab' => '2024-01-01', 'gruende' => []],
            'Cem' => ['anlass' => 'abgelehnter Aufnahmeantrag', 'faellig_ab' => '2025-09-01', 'gruende' => []],
            'Emil' => ['anlass' => 'ehemaliges Mitglied', 'faellig_ab' => '2024-01-01', 'gruende' => ['hat ein Benutzerkonto mit (früherer) Rolle in der Verwaltung']],
        ], $this->liste('2026-06-15'));

        // Vor Ablauf der Frist steht niemand darauf; Ben kommt 2028 dazu
        $this->assertSame([], $this->liste('2023-12-31'));
        $this->assertArrayHasKey('Ben', $this->liste('2028-01-01'));

        // Endet die Zuordnung zum Konto, ist Emil wieder löschbar
        app(Benutzerkonten::class)->partnerZuordnen($admin->id, $konto->id, null, '2026-07-01');
        $this->assertSame([], $this->liste('2026-07-01')['Emil']['gruende']);
    }

    #[Test]
    public function spender_helfer_und_interessenten_ohne_mitgliedschaft(): void
    {
        // Frieda: Sachspende 2022 → Frist „spender“ 36 Monate ab 01.01.2023 → fällig 01.01.2026
        app(Spenden::class)->sachspende($this->person('Frieda'), '2022-05-01', '50.00', 'Bücherkiste', 'Kaufbeleg', 'privat');
        // Gustav: Dienst am 20.05.2024 → Frist „helfer“ 12 Monate ab 01.01.2025 → fällig 01.01.2026
        $fest = app(Veranstaltungen::class)->anlegen(['bezeichnung' => 'Schulfest', 'art' => Veranstaltungsart::Fest, 'beginn' => '2024-05-20 14:00', 'ende' => '2024-05-20 18:00',
            'zielgruppe' => Zielgruppe::Oeffentlich, 'anmeldung_erforderlich' => false, 'teilnehmergrenze' => null]);
        $dienst = app(Dienste::class)->anlegen($fest, 'Kuchenstand', '2024-05-20 14:00', '2024-05-20 16:00', 2);
        app(Dienste::class)->zusagen($dienst, $this->person('Gustav'));
        // Hanna: nur angelegt (heute) → Interessentin, 6 Monate nach der letzten Aktivität
        $this->person('Hanna');
        // Ida: Spenderin wie Frieda, hat aber in Fotos eingewilligt → gesperrt
        app(Spenden::class)->sachspende($this->person('Ida'), '2022-05-01', '20.00', 'Spielesammlung', 'Schätzung', 'privat');
        app(Einwilligungen::class)->erteilen($this->p['Ida'], 'fotos', '2022-05-01', 'schriftlich', 'Fotos ja');

        $liste = $this->liste('2026-06-15');
        $this->assertSame(['anlass' => 'Spender', 'faellig_ab' => '2026-01-01', 'gruende' => []], $liste['Frieda']);
        $this->assertSame(['anlass' => 'Helfer', 'faellig_ab' => '2026-01-01', 'gruende' => []], $liste['Gustav']);
        $this->assertSame(['Einwilligung „Fotos von Veranstaltungen“ erteilt'], $liste['Ida']['gruende']);
        $this->assertArrayNotHasKey('Hanna', $liste);
        $this->assertArrayNotHasKey('Frieda', $this->liste('2025-12-31'));

        // angelegt_am setzt die Datenbank (echte Uhrzeit), darum hier daraus gerechnet
        $faellig = (string) DB::scalar("select (angelegt_am::date + interval '6 months')::date::text from partner where id = ?", [$this->p['Hanna']]);
        $this->assertSame(['anlass' => 'Interessent ohne Mitgliedschaft', 'faellig_ab' => $faellig, 'gruende' => []], $this->liste($faellig)['Hanna']);
    }

    #[Test]
    public function nur_mit_recht_loeschliste_freigeben(): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Datenschutz);
        $this->actingAs($user);
        Livewire::test(Seite::class)
            ->assertSee('Anna Löschtest')->assertSee('jetzt löschbar')->assertDontSee('Dora Löschtest')
            ->filterTable('stand', 'gesperrt')
            ->assertDontSee('Anna Löschtest');

        $andere = $this->mitZweitemFaktor($this->konto('Ohne Recht'));
        $this->aktiveRolle($andere, Rolle::Mitgliederverwaltung);
        $this->actingAs($andere);
        $this->assertFalse(Seite::canAccess());
    }
}
