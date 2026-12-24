<?php

declare(strict_types=1);

namespace Tests\Feature\Einrichtung;

use App\Einrichtung\Betriebsphase;
use App\Einrichtung\EinrichtungNichtMoeglich;
use App\Einrichtung\Einrichtungsassistent;
use App\Filament\Seiten\Verwaltung\Einrichtung;
use App\Filament\Seiten\Verwaltung\Einrichtungsassistent as Seite;
use App\Models\User;
use App\Vereinsparameter\ParameterUngueltig;
use App\Vereinsparameter\Vereinsparameter;
use App\Vereinsparameter\Werttyp;
use App\Zugang\Ersteinrichtung;
use App\Zugang\Rolle;
use App\Zugang\Rollenvergabe;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Der Einrichtungsassistent (Fachkonzept 21.2): Status aus den Daten und Bestätigen der Pflichtparameter. */
final class EinrichtungsassistentTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected bool $mindestalterAbWerk = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-18 10:00:00');
        Notification::fake();
        $this->admin = app(Ersteinrichtung::class)->einrichten('Lena Brandt', 'lena@example.org', 'ein-langes-kennwort')['administrator'];
    }

    /** @return array<string, array<string, mixed>> */
    private function schritte(): array
    {
        return collect(app(Einrichtungsassistent::class)->schritte())->keyBy('schluessel')->all();
    }

    #[Test]
    public function frische_einrichtung_hat_offene_pflichtschritte_und_optionale(): void
    {
        $schritte = $this->schritte();

        $this->assertSame('offen', $schritte['satzung']['status']);
        $this->assertSame('offen', $schritte['kassenbuch']['status']);
        $this->assertSame('offen', $schritte['abnahme']['status']);
        // Ohne Konfiguration sind Mail und Altdaten freiwillig und offen, nie Pflicht
        $this->assertSame('optional', $schritte['altdaten']['status']);
        $this->assertContains('mitglieder', array_map('strtolower', $schritte['satzung']['bereiche']));
        $this->assertNotEmpty($schritte['satzung']['bestaetigbar']);
    }

    #[Test]
    public function bestaetigen_schreibt_den_wert_unveraendert_mit_herkunft_bestaetigt(): void
    {
        $vorher = app(Vereinsparameter::class)->wert('mitgliedschaft.mindestalter', '2026-11-18');

        $anzahl = app(Einrichtungsassistent::class)->bestaetigen(
            $this->admin->id, ['mitgliedschaft.mindestalter'], '2026-11-18', 'Satzung vom 17.05.2018',
        );

        $this->assertSame(1, $anzahl);
        $this->assertSame($vorher, app(Vereinsparameter::class)->wert('mitgliedschaft.mindestalter', '2026-11-18'));
        $this->assertSame('vom Verein bestätigt', DB::table('parameter_wert')->where('schluessel', 'mitgliedschaft.mindestalter')->value('herkunft'));
        $this->assertNotContains('mitgliedschaft.mindestalter', $this->schritte()['satzung']['bestaetigbar']);
    }

    #[Test]
    public function ohne_grundlage_wird_nichts_bestaetigt(): void
    {
        $this->expectException(ParameterUngueltig::class);
        app(Einrichtungsassistent::class)->bestaetigen($this->admin->id, ['mitgliedschaft.mindestalter'], '2026-11-18', '  ');
    }

    #[Test]
    public function parameter_ohne_wert_lassen_sich_nicht_bestaetigen(): void
    {
        // verein.name hat keine Plattform-Vorgabe: Er muss eingegeben werden
        $this->assertNotContains('verein.name', $this->schritte()['verein']['bestaetigbar']);
        $this->assertGreaterThanOrEqual(1, $this->schritte()['verein']['parameter']['fehlt']);
    }

    #[Test]
    public function nach_der_abnahme_ist_bestaetigen_gesperrt(): void
    {
        $vorsitz = User::factory()->create(['name' => 'Thomas Vogt']);
        app(Rollenvergabe::class)->beantragen($this->admin->id, $vorsitz->id, Rolle::Vorsitz, '2026-11-18');
        app(Betriebsphase::class)->vorlegen($this->admin->id);
        app(Betriebsphase::class)->abnehmen($vorsitz->id, 'Vorstandsbeschluss');
        $this->expectException(EinrichtungNichtMoeglich::class);
        app(Einrichtungsassistent::class)->bestaetigen($this->admin->id, ['mitgliedschaft.mindestalter'], '2026-11-18', 'Satzung');
    }

    #[Test]
    public function die_seite_zeigt_die_schritte_und_bestaetigt_per_knopf(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(Seite::class)
            ->assertSuccessful()
            ->assertSee('Einrichtungsassistent')
            ->assertSee('Mitgliedsarten und Beiträge')
            ->assertSee('Pflichtschritten erledigt')
            ->mountAction('bestaetigen', ['schritt' => 'satzung'])
            ->fillForm(['ab' => '2026-11-18', 'grundlage' => 'Satzung vom 17.05.2018'], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertNotified();

        $this->assertSame([], $this->schritte()['satzung']['bestaetigbar']);
    }

    #[Test]
    public function alle_offenen_bestaetigen_mit_einem_datum_und_einer_grundlage(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(Seite::class)
            ->mountAction('bestaetigen', ['schritt' => '*'])
            ->fillForm(['ab' => '2026-11-18', 'grundlage' => 'Satzung vom 17.05.2018'], 'mountedActionSchema0')
            ->callMountedAction(['schritt' => '*'])
            ->assertNotified();

        foreach ($this->schritte() as $s) {
            $this->assertSame([], $s['bestaetigbar'], $s['schluessel']);
        }
    }

    #[Test]
    public function grunddaten_in_einem_formular_aendern_und_bestaetigen(): void
    {
        $this->actingAs($this->admin);
        $test = Livewire::test(Seite::class)->mountAction('grunddaten');
        $daten = ['ab' => '2026-11-18', 'grundlage' => 'Satzung vom 17.05.2018', 'p_verein__name' => 'Förderverein Beispiel e. V.', 'p_kassenbuch__startjahr' => 2027, 'p_mitgliedschaft__mindestalter' => 16];
        $test->fillForm($daten, 'mountedActionSchema0')->callMountedAction()->assertNotified('Grunddaten gespeichert');

        $vp = app(Vereinsparameter::class);
        $this->assertSame('Förderverein Beispiel e. V.', $vp->wert('verein.name', '2026-11-18'));
        $this->assertSame(16, $vp->wert('mitgliedschaft.mindestalter', '2026-11-18'));
        // Geändert = festgelegt, unverändert = bestätigt: Danach ist nichts mehr zu bestätigen
        $this->assertSame('vom Verein festgelegt', DB::table('parameter_wert')->where('schluessel', 'mitgliedschaft.mindestalter')->value('herkunft'));
        $this->assertSame('vom Verein bestätigt', DB::table('parameter_wert')->where('schluessel', 'mitgliedschaft.kuendigungsfrist_monate')->value('herkunft'));
        foreach ($this->schritte() as $s) {
            $this->assertSame([], $s['bestaetigbar'], $s['schluessel']);
            $this->assertSame(0, $s['parameter']['fehlt'], $s['schluessel']);
        }
    }

    #[Test]
    public function geschaeftsjahr_beginn_nimmt_mehrere_schreibweisen_und_meldet_deutsch(): void
    {
        $this->actingAs($this->admin);
        $grund = ['ab' => '2026-11-18', 'grundlage' => 'Satzung', 'p_verein__name' => 'Förderverein & Freunde e. V.', 'p_kassenbuch__startjahr' => 2027];

        // Ungültig: Meldung auf Deutsch, nie der Schlüssel „validation.regex“
        Livewire::test(Seite::class)->mountAction('grunddaten')
            ->fillForm($grund + ['p_verein__geschaeftsjahr_beginn' => 'Januar'], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasFormErrors(['p_verein__geschaeftsjahr_beginn' => 'regex'])
            // Der Reiter „Vereinsdaten und Logo“ trägt die Fehlerzahl in Rot (Plakette), die anderen nicht
            ->tap(function ($t): void {
                $gruppen = collect(app(Einrichtungsassistent::class)->grunddaten())->keyBy('titel');
                $this->assertSame(1, $t->instance()->fehlerAufReiter(($gruppen['Vereinsdaten und Logo']['parameter'] ?? [])));
                $this->assertSame(0, $t->instance()->fehlerAufReiter(($gruppen['Lastschrift']['parameter'] ?? [])));
            });
        $this->assertStringNotContainsString('validation.', __('validation.regex', ['attribute' => 'Feld']));
        $this->assertStringContainsString('ungültiges Format', __('validation.regex', ['attribute' => 'Feld']));

        // „1.7.“, „01-07“ und „01.07“ ergeben alle den 1. Juli
        foreach (['1.7.', '01-07', '01.07'] as $eingabe) {
            $this->assertSame('07-01', Einrichtung::eingabewert(Werttyp::Monatstag, $eingabe));
        }
    }

    #[Test]
    public function das_logo_laesst_sich_in_den_grunddaten_hochladen(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
        $this->actingAs($this->admin);
        Livewire::test(Seite::class)->mountAction('grunddaten')
            ->fillForm([
                'ab' => '2026-11-18', 'grundlage' => 'Satzung', 'p_verein__name' => 'Förderverein e. V.', 'p_kassenbuch__startjahr' => 2027,
                'p_verein__anschrift' => 'Schulstraße 1, 68159 Mannheim', 'p_verein__registernummer' => 'VR 12345', 'p_verein__akzentfarbe' => '#336699',
                'wert' => UploadedFile::fake()->createWithContent('logo.png', (string) $png),
            ], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertNotified('Grunddaten gespeichert');

        $this->assertNotNull(app(Vereinsparameter::class)->wert('verein.logo', '2026-11-18'));
    }

    #[Test]
    public function grunddaten_mit_logo_gelten_ohne_begruendung_ab_beginn_des_geschaeftsjahres(): void
    {
        // Ersteinrichtung im November mit „gilt ab 01.01.2026“: Es gibt keinen eigenen Vorgängerwert, also
        // keine Begründungspflicht bei Rückwirkung (3.8). Früher scheiterte das am Logo.
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
        $this->actingAs($this->admin);
        Livewire::test(Seite::class)->mountAction('grunddaten')
            ->fillForm([
                'ab' => '2026-01-01', 'grundlage' => 'Satzung', 'p_verein__name' => 'Förderverein e. V.', 'p_kassenbuch__startjahr' => 2027,
                'p_verein__anschrift' => 'Schulstraße 1, 68159 Mannheim',
                'wert' => UploadedFile::fake()->createWithContent('logo.png', (string) $png),
            ], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertNotified('Grunddaten gespeichert');

        $vp = app(Vereinsparameter::class);
        $this->assertNotNull($vp->wert('verein.logo', '2026-01-01'));
        $this->assertSame('Förderverein e. V.', $vp->wert('verein.name', '2026-01-01'));
    }

    #[Test]
    public function nach_einer_ablehnung_klappt_der_zweite_versuch_ohne_neues_hochladen(): void
    {
        // Das Logo ist schon abgelegt, dann scheitert ein späterer Schritt (Mitgliedsart ohne Mindestbeitrag).
        // Die Datenbank rollt zurück; die hochgeladene Datei muss für den nächsten Versuch noch da sein.
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
        $this->actingAs($this->admin);
        $test = Livewire::test(Seite::class)->mountAction('grunddaten')
            ->fillForm([
                'ab' => '2026-11-18', 'grundlage' => 'Satzung', 'p_verein__name' => 'Förderverein e. V.', 'p_kassenbuch__startjahr' => 2027,
                'ea_mitgliedsart' => 'Ordentliches Mitglied',
                'wert' => UploadedFile::fake()->createWithContent('logo.png', (string) $png),
            ], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertNotified('Nicht möglich')
            ->assertActionMounted('grunddaten');
        $this->assertNull(app(Vereinsparameter::class)->wert('verein.logo', '2026-11-18'));

        $test->fillForm(['ea_mindestbeitrag' => '10,22'], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertNotified('Grunddaten gespeichert');
        $this->assertNotNull(app(Vereinsparameter::class)->wert('verein.logo', '2026-11-18'));
    }

    #[Test]
    public function erstausstattung_legt_mitgliedsart_beitrag_konto_und_erstes_jahr_an(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(Seite::class)->mountAction('grunddaten')
            ->fillForm([
                'ab' => '2026-11-18', 'grundlage' => 'Satzung', 'p_verein__name' => 'Förderverein e. V.', 'p_kassenbuch__startjahr' => 2027,
                'ea_mitgliedsart' => 'Ordentliches Mitglied', 'ea_stimmberechtigt' => true, 'ea_mindestbeitrag' => '10,22', 'ea_vorschlag' => '24,00',
                'ea_glaeubiger_id' => 'DE98ZZZ09999999999', 'ea_name_bei_bank' => 'Förderverein e. V.',
                'ea_konto' => 'Girokonto Sparkasse', 'ea_iban' => 'DE89 3704 0044 0532 0130 00', 'ea_saldo' => '1.234,50', 'ea_nachweis' => 'Kontoauszug zum 31.12.2026',
            ], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertNotified('Grunddaten gespeichert');

        $this->assertSame('Ordentliches Mitglied', DB::table('mitgliedsart_zustand')->value('bezeichnung'));
        $this->assertSame('10.22', DB::table('beitragssatz')->value('mindestbetrag'));
        $this->assertSame('DE98ZZZ09999999999', app(Vereinsparameter::class)->wert('lastschrift.glaeubiger_id', '2026-11-18'));
        $this->assertSame('DE89370400440532013000', DB::table('geldkonto_zustand')->value('iban'));
        $this->assertSame(1, DB::table('geschaeftsjahr')->count());
        $this->assertSame('1234.50', DB::table('eroeffnungssaldo')->value('betrag'));
        $this->assertSame('erledigt', $this->schritte()['beitraege']['status'] === 'erledigt' && $this->schritte()['kassenbuch']['status'] === 'erledigt' ? 'erledigt' : 'offen');
    }

    #[Test]
    public function erstausstattung_ohne_mindestbeitrag_wird_abgelehnt_und_schreibt_nichts(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(Seite::class)->mountAction('grunddaten')
            ->fillForm(['ab' => '2026-11-18', 'grundlage' => 'Satzung', 'p_verein__name' => 'Förderverein e. V.', 'p_kassenbuch__startjahr' => 2027, 'ea_mitgliedsart' => 'Ordentliches Mitglied'], 'mountedActionSchema0')
            ->callMountedAction();

        $this->assertSame(0, DB::table('mitgliedsart')->count());
        $this->assertNull(app(Vereinsparameter::class)->wert('verein.name', '2026-11-18'));
    }

    #[Test]
    public function beginn_der_erstausstattung_laesst_sich_vorverlegen(): void
    {
        $this->actingAs($this->admin);
        $grunddaten = ['ab' => '2026-11-18', 'grundlage' => 'Satzung', 'p_verein__name' => 'Förderverein e. V.', 'p_kassenbuch__startjahr' => 2027];
        Livewire::test(Seite::class)->mountAction('grunddaten')
            ->fillForm([...$grunddaten, 'ea_mitgliedsart' => 'Ordentliches Mitglied', 'ea_mindestbeitrag' => '10,22'], 'mountedActionSchema0')
            ->callMountedAction()->assertNotified('Grunddaten gespeichert');
        $protokollVorher = DB::table('aenderungsprotokoll')->count();

        Livewire::test(Seite::class)->mountAction('grunddaten')
            ->fillForm([...$grunddaten, 'ea_vorverlegen' => '2008-01-01'], 'mountedActionSchema0')
            ->callMountedAction()->assertNotified('Grunddaten gespeichert');

        $this->assertSame('2008-01-01', DB::table('mitgliedsart_zustand')->selectRaw('lower(gueltig)::text as ab')->value('ab'));
        $this->assertSame('2008-01-01', DB::table('beitragsart_zustand')->selectRaw('lower(gueltig)::text as ab')->value('ab'));
        $this->assertSame(1, DB::table('beitragssatz')->count());
        $this->assertSame('2008-01-01', DB::table('beitragssatz')->selectRaw('lower(gueltig)::text as ab')->value('ab'));
        $this->assertSame('10.22', DB::table('beitragssatz')->value('mindestbetrag'));
        $this->assertGreaterThan($protokollVorher, DB::table('aenderungsprotokoll')->count());
    }
}
