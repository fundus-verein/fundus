<?php

declare(strict_types=1);

namespace Tests\Feature\Partner;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Datenschutz\PersoenlicherExport;
use App\Filament\Seiten\Mitglieder\Adressabgleichliste;
use App\Filament\Seiten\Mitglieder\Dublettenliste;
use App\Filament\Seiten\Mitglieder\Massenaenderungsseite;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Gruppen\Gruppen;
use App\Mitglieder\Massenaenderungen;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\Partner;
use App\Partner\Dublettensuche;
use App\Partner\Partnerverwaltung;
use App\Partner\Zusammenfuehrung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Dubletten, Zusammenführung und Massenänderungen (Fachkonzept 5.4.1, 6.4, I69). Daten erfunden. */
final class ZusammenfuehrungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        $konto = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($konto, Rolle::Mitgliederverwaltung, '2020-01-01');
        $this->actingAs($konto);
    }

    private function person(string $vorname, ?string $email, ?string $geburt = null, bool $anschrift = false): int
    {
        return app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => $vorname, 'nachname' => 'Muster'], $geburt, $anschrift ? ['strasse' => 'Weg', 'hausnummer' => '1', 'plz' => '68159', 'ort' => 'Mannheim'] : null, $email);
    }

    /** @return list<string> */
    private function paare(): array
    {
        return array_map(fn (array $p): string => $p['a'].'-'.$p['b'], app(Dublettensuche::class)->paare('2026-05-04'));
    }

    #[Test]
    public function die_suche_findet_aehnliche_namen_mit_gemeinsamem_merkmal(): void
    {
        $a = $this->person('Katharina', 'k@example.org', '1980-01-01');
        $b = $this->person('Katarina', 'K@example.org');
        $sohn = $this->person('Katharina', 'k@example.org', '2005-01-01');
        $c = $this->person('Katharina', 'anders@example.org');
        $this->assertContains("{$a}-{$b}", $this->paare());
        $this->assertNotContains("{$a}-{$sohn}", $this->paare());
        $this->assertNotContains("{$a}-{$c}", $this->paare());

        // Vergleichsschärfe 100 % (2.12.2026): nur exakt gleiche Namen, „Katarina“ fällt heraus
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Test');
            app(Vereinsparameter::class)->festlegen('mitglieder.dubletten_schaerfe', '2020-01-01', 100, grundlage: 'Test', kommentar: 'Test', heute: '2020-01-01');
        });
        $this->assertNotContains("{$a}-{$b}", $this->paare());
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Test');
            app(Vereinsparameter::class)->festlegen('mitglieder.dubletten_schaerfe', '2020-01-01', 80, grundlage: 'Test', kommentar: 'Test', heute: '2020-01-01');
        });
        Livewire::test(Dublettenliste::class)->assertOk()->assertSee('gleiche E-Mail-Adresse')->assertSeeHtml('href="'.Adressabgleichliste::getUrl().'"');
    }

    #[Test]
    public function der_regler_aendert_die_namensaehnlichkeit_nur_fuer_die_ansicht(): void
    {
        $a = $this->person('Katharina', 'k@example.org');
        $b = $this->person('Kai', 'k@example.org');
        // Vorgabe 80 %: „Kai“ ist zu weit weg (77 %); mit 60 % im Regler ein Verdacht (30.11.2026)
        $this->assertNotContains("{$a}-{$b}", $this->paare());
        Livewire::test(Dublettenliste::class)->assertSee('Vergleichsschärfe')->assertDontSee('Kai Muster')
            ->set('schwelle', 60)->assertSee('Kai Muster')->assertSee('Vorgabe 80 %');
        $this->assertNotContains("{$a}-{$b}", $this->paare());
    }

    #[Test]
    public function die_schaerfe_gilt_auch_fuer_anschrift_und_email(): void
    {
        // 2.12.2026: Der Regler soll die Vergleichsschärfe steuern, nicht nur die Beschriftung. Tippfehler in Straße
        // oder E-Mail sind darum bei lockerer Schärfe ein gemeinsames Merkmal, bei 100 % nicht.
        $wohnt = fn (string $vorname, string $strasse, string $nr, string $email): int => app(Partnerverwaltung::class)->personAnlegen('2020-01-01',
            ['vorname' => $vorname, 'nachname' => 'Muster'], null, ['strasse' => $strasse, 'hausnummer' => $nr, 'plz' => '68159', 'ort' => 'Mannheim'], $email);
        $a = $wohnt('Katharina', 'Hauptstraße', '5', 'katharina.muster@web.de');
        $b = $wohnt('Katharina', 'Hauptstrase', '5', 'kathi@gmx.de');
        $c = $wohnt('Katharina', 'Hauptstraße', '7', 'kmu@posteo.de');
        $d = $wohnt('Katharina', 'Nebenweg', '9', 'katharina.mustr@web.de');
        $suche = app(Dublettensuche::class);
        $paare = fn (int $schaerfe): array => array_column($suche->paare('2026-05-04', $schaerfe), 'gruende', null);
        $schluessel = fn (int $schaerfe): array => array_map(fn (array $p): string => $p['a'].'-'.$p['b'], $suche->paare('2026-05-04', $schaerfe));

        $this->assertContains("{$a}-{$b}", $schluessel(80), 'Straße mit Tippfehler, gleiche Hausnummer');
        $this->assertContains("{$a}-{$d}", $schluessel(80), 'E-Mail mit Tippfehler, gleiche Domain');
        $this->assertNotContains("{$a}-{$c}", $schluessel(50), 'andere Hausnummer ist nie dieselbe Anschrift');
        $this->assertSame([], array_intersect(["{$a}-{$b}", "{$a}-{$d}"], $schluessel(100)));
        $this->assertNotEmpty(array_filter($paare(80), fn (string $g): bool => str_contains($g, 'ähnliche Anschrift')));
    }

    #[Test]
    public function zusammenfuehren_verweist_und_laesst_sich_aufheben(): void
    {
        $ziel = $this->person('Eva', null);
        $doppelt = $this->person('Eva', 'eva@example.org', null, true);
        $dienst = app(Zusammenfuehrung::class);
        $dienst->zusammenfuehren($doppelt, $ziel, 'Zweimal angelegt');

        $this->assertSame([$ziel, $doppelt], $dienst->alle($doppelt));
        $this->assertSame([$ziel], Partner::suche(Partner::zumStichtag('2026-05-04'), 'Muster')->pluck('id')->map(intval(...))->all());
        // Kontaktdaten sind beim Ziel ergänzt, die Auskunft umfasst beide
        $this->assertSame('eva@example.org', Partner::zumStichtag('2026-05-04')->findOrFail($ziel)->email);
        $this->assertCount(2, app(PersoenlicherExport::class)->daten($ziel)['Name']);
        Livewire::test(PartnerAnsicht::class, ['partner' => $doppelt])->assertOk()->assertSee('Doppelter Eintrag');
        Livewire::test(PartnerAnsicht::class, ['partner' => $ziel])->assertOk()->assertSee('Enthält auch');

        $dienst->aufheben($doppelt, 'Doch zwei Personen');
        $this->assertSame([$doppelt], $dienst->alle($doppelt));
        $dienst->zusammenfuehren($doppelt, $ziel, 'Doch dieselbe');
        $this->assertSame(2, DB::table('partner_zusammenfuehrung')->count());
    }

    #[Test]
    public function was_noch_laeuft_verhindert_das_zusammenfuehren_und_ketten_gibt_es_nicht(): void
    {
        $mitglied = $this->person('Eva', null);
        app(Mitgliederverwaltung::class)->aufnehmen($mitglied, '2020-01-01', app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Ordentlich', true, true));
        $andere = $this->person('Eva', null);
        $dienst = app(Zusammenfuehrung::class);
        try {
            $dienst->zusammenfuehren($mitglied, $andere, 'doppelt');
            $this->fail();
        } catch (\DomainException $e) {
            $this->assertStringContainsString('laufende Mitgliedschaft', $e->getMessage());
        }
        $dienst->zusammenfuehren($andere, $mitglied, 'doppelt');
        $this->expectException(QueryException::class);
        $dienst->zusammenfuehren($this->person('Eva', null), $andere, 'doppelt');
    }

    #[Test]
    public function eine_massenaenderung_zeigt_erst_die_vorschau_und_fuehrt_genau_diese_aus(): void
    {
        $arten = app(Mitgliedsarten::class);
        $ordentlich = $arten->anlegen('2010-01-01', 'Ordentlich', true, true);
        $ermaessigt = $arten->anlegen('2010-01-01', 'Ermäßigt', true, true);
        $verwaltung = app(Mitgliederverwaltung::class);
        $m1 = $verwaltung->aufnehmen($this->person('Anna', null), '2020-01-01', $ordentlich);
        $m2 = $verwaltung->aufnehmen($this->person('Ben', null), '2020-01-01', $ermaessigt);
        $m3 = $verwaltung->aufnehmen($this->person('Cem', null), '2020-01-01', $ordentlich);
        $dienst = app(Massenaenderungen::class);
        $id = $dienst->anlegen('mitgliedsart', ['mitgliedsart_id' => $ermaessigt], '2026-07-01', [$m1, $m2, $m3], 'Laufende Mitglieder · 3 Treffer', '2026-05-04');

        Livewire::test(Massenaenderungsseite::class, ['aenderung' => $id])->assertOk()->assertSee('Vorschau, noch nichts geändert')->assertSee('wird geändert')->assertSee('ist schon so');
        $verwaltung->artWechseln($m3, '2026-06-01', $ermaessigt);
        $this->assertSame(['geaendert' => 1, 'uebersprungen' => 2, 'fehler' => 0], $dienst->ausfuehren($id));
        $this->assertSame($ermaessigt, (int) DB::scalar("select mitgliedsart_id from mitgliedschaft_mitgliedsart where mitgliedschaft_id = ? and gueltig @> '2026-07-01'::date", [$m1]));
        $this->assertSame($ordentlich, (int) DB::scalar("select mitgliedsart_id from mitgliedschaft_mitgliedsart where mitgliedschaft_id = ? and gueltig @> '2026-06-30'::date", [$m1]));
        $this->expectExceptionMessage('schon ausgeführt');
        $dienst->ausfuehren($id);
    }

    #[Test]
    public function gruppe_und_jahresbetrag_gehen_als_massenaenderung(): void
    {
        $art = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Ordentlich', true, true);
        $m = app(Mitgliederverwaltung::class)->aufnehmen($this->person('Anna', null), '2020-01-01', $art);
        $ohne = app(Mitgliederverwaltung::class)->aufnehmen($this->person('Ben', null), '2020-01-01', $art);
        $gruppe = app(Gruppen::class)->anlegen('Helfer', '2020-01-01');
        $dienst = app(Massenaenderungen::class);
        $this->assertSame(2, $dienst->ausfuehren($dienst->anlegen('gruppe', ['gruppe_id' => $gruppe], '2026-05-04', [$m, $ohne], 'Auswahl', '2026-05-04'))['geaendert']);
        $this->assertCount(2, app(Gruppen::class)->mitgliederAm($gruppe, '2026-05-04'));

        $beitragsart = app(Beitragsarten::class)->anlegen('2020-01-01', 'Jahresbeitrag');
        foreach (['beitrag.modell' => 'frei', 'beitrag.rhythmen' => ['jaehrlich']] as $schluessel => $wert) {
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Test', kommentar: 'Test', heute: '2020-01-01');
        }
        $vorsitz = [];
        foreach (['Antrag', 'Umsetzung'] as $name) {
            $vorsitz[] = $konto = $this->konto($name);
            $this->aktiveRolle($this->mitZweitemFaktor($konto), Rolle::Vorsitz, '2020-01-01');
        }
        if (app(Beitragssaetze::class)->festlegen($vorsitz[0]->id, $beitragsart, $art, '2026-01-01', '10.00', null, 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            app(Beitragssaetze::class)->umsetzen($vorsitz[1]->id, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }
        app(Beitragsvereinbarungen::class)->vereinbaren($m, $beitragsart, '2026-05-01', ['jahresbetrag' => '30.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);
        $id = $dienst->anlegen('jahresbetrag', ['betrag' => '36,00'], '2027-01-01', [$m, $ohne], 'Auswahl', '2026-05-04');
        $this->assertSame('keine oder mehrere Beitragsvereinbarungen', DB::table('massenaenderung_position')->where('mitgliedschaft_id', $ohne)->where('massenaenderung_id', $id)->value('hindernis'));
        $this->assertSame(1, $dienst->ausfuehren($id)['geaendert']);
        $this->expectExceptionMessage('als Zahl');
        $dienst->anlegen('jahresbetrag', ['betrag' => 'viel'], '2027-01-01', [$m], 'Auswahl', '2026-05-04');
    }
}
