<?php

declare(strict_types=1);

namespace Tests\Feature\Datenschutz;

use App\Datenschutz\Anonymisierung;
use App\Datenschutz\Betroffenenanfragen;
use App\Datenschutz\Loeschliste;
use App\Filament\Seiten\Verwaltung\Loeschliste as Seite;
use App\Kommunikation\Einwilligungen;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Anschriftenart;
use App\Partner\Notizen;
use App\Partner\Partnerverwaltung;
use App\Veranstaltungen\Anmeldungen;
use App\Veranstaltungen\Kalenderabos;
use App\Veranstaltungen\Veranstaltungen;
use App\Veranstaltungen\Veranstaltungsart;
use App\Veranstaltungen\Zielgruppe;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Anonymisieren nach Ablauf der Frist mit Schwärzen im Änderungsprotokoll (17.4, E-35). Daten erfunden. */
final class AnonymisierungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $anna;

    private int $ben;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->travelTo('2026-06-15 10:00:00');
        $art = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Anonymtest-Art', true, true);
        $v = app(Mitgliederverwaltung::class);
        $p = app(Partnerverwaltung::class);

        // Anna: ausgetreten Ende 2020, seit 2024 löschbar; mit Umzug, damit es mehrere Zeitstände gibt
        $this->anna = $p->personAnlegen('2010-01-01', ['vorname' => 'Anna', 'nachname' => 'Anonymtest'], '1980-05-05',
            ['strasse' => 'Altweg', 'plz' => '68159', 'ort' => 'Mannheim'], 'anna@example.org', '0621 123456');
        $p->anschriftHinzufuegen($this->anna, Anschriftenart::Postanschrift, '2018-01-01', ['strasse' => 'Neuweg', 'plz' => '68161', 'ort' => 'Mannheim']);
        app(Einwilligungen::class)->erteilen($this->anna, 'fotos', '2016-01-01', 'schriftlich', 'Fotos ja');
        app(Notizen::class)->anlegen($this->anna, '2019-01-01', 'Notiz: Anna ruft lieber abends an');
        $m = $v->aufnehmen($this->anna, '2015-01-01', $art);
        $v->kuendigen($m, '2020-10-01', '2021-01-01', kommentar: 'Schreiben von Anna Anonymtest');

        // Ben: aktiv, also nicht auf der Liste
        $this->ben = $p->personAnlegen('2010-01-01', ['vorname' => 'Ben', 'nachname' => 'Anonymtest'], email: 'ben@example.org');
        $v->aufnehmen($this->ben, '2015-01-01', $art);
    }

    /** Wie viele Protokolleinträge enthalten den Text noch irgendwo in alt, neu, Kommentar oder Bezug? */
    private function imProtokoll(string $text): int
    {
        return (int) DB::scalar(
            "select count(*) from aenderungsprotokoll
              where coalesce(alt::text, '') || coalesce(neu::text, '') || coalesce(kommentar, '') || coalesce(bezug, '') like ?",
            ['%'.$text.'%'],
        );
    }

    #[Test]
    public function anonymisieren_loescht_ueber_alle_zeitstaende_und_schwaerzt_das_protokoll(): void
    {
        $this->assertGreaterThan(0, $this->imProtokoll('Altweg'));
        $vorher = DB::selectOne('select * from protokoll_pruefen()');
        $this->assertNull($vorher->erste_abweichung);

        $anzahl = app(Anonymisierung::class)->anonymisieren($this->anna, 'Aufbewahrungsfrist abgelaufen', '2026-06-15');
        $this->assertGreaterThan(5, $anzahl);

        // Stammdaten: Name anonymisiert, Rest gelöscht, Mitgliedschaft bleibt
        $name = DB::table('personenname')->where('partner_id', $this->anna)->get();
        $this->assertSame(['Anonymisiert'], $name->pluck('vorname')->unique()->values()->all());
        $this->assertSame(0, DB::table('personendaten')->where('partner_id', $this->anna)->count());
        $this->assertSame(0, DB::table('anschrift_zustand')->whereIn('anschrift_id', DB::table('anschrift')->where('partner_id', $this->anna)->select('id'))->count());
        $this->assertSame(0, DB::table('email_adresse_zustand')->whereIn('email_adresse_id', DB::table('email_adresse')->where('partner_id', $this->anna)->select('id'))->count());
        $this->assertSame(0, DB::table('einwilligung')->where('partner_id', $this->anna)->count());
        $this->assertSame(0, DB::table('notiz')->where('partner_id', $this->anna)->count());
        $this->assertSame(1, DB::table('mitgliedschaft')->where('partner_id', $this->anna)->count());

        // Protokoll: keine Inhalte mehr, auch nicht aus der Anonymisierung selbst; die Kette ist intakt
        foreach (['Altweg', 'Neuweg', 'anna@example.org', '123456', '1980-05-05', 'Fotos ja', 'lieber abends', '"Anna"'] as $text) {
            $this->assertSame(0, $this->imProtokoll($text), $text);
        }
        $this->assertGreaterThan(0, $this->imProtokoll('ben@example.org'), 'andere Personen bleiben unberührt');
        $nachher = DB::selectOne('select * from protokoll_pruefen()');
        $this->assertNull($nachher->erste_abweichung);

        // Die Schwärzung ist selbst protokolliert, ohne Inhalte; die Person steht nicht mehr auf der Liste
        $schwaerzung = DB::table('protokoll_schwaerzung')->where('partner_id', $this->anna)->first();
        $this->assertNotNull($schwaerzung);
        $this->assertSame('Aufbewahrungsfrist abgelaufen', $schwaerzung->grund);
        $this->assertSame(1, DB::table('aenderungsprotokoll')->where('tabelle', 'protokoll_schwaerzung')->where('datensatz', (string) $schwaerzung->id)->count());
        $this->assertNotContains($this->anna, array_column(app(Loeschliste::class)->am('2026-06-15'), 'partner_id'));
    }

    #[Test]
    public function reines_portalkonto_wird_gesperrt_und_geleert_auch_im_protokoll(): void
    {
        $konto = $this->konto('Anna Anonymtest');
        Kontextpflicht::testaufbau(fn () => DB::table('users')->where('id', $konto->id)->update(['email' => 'anna.portal@example.org']));
        Kontextpflicht::testaufbau(fn () => DB::table('benutzer_partner')->insert(['user_id' => $konto->id, 'partner_id' => $this->anna, 'gueltig' => '[2020-01-01,)']));
        app(Kalenderabos::class)->neu((int) $konto->id, 'portal');
        // Vorgänge, deren Einträge mit geschwärzt werden (brachen vorher ab)
        $anfragen = app(Betroffenenanfragen::class);
        $id = $anfragen->erfassen($this->anna, 'Anna Anonymtest', 'auskunft', '2020-05-01', 'email');
        $anfragen->identitaetPruefen($id, '2020-05-02', 'Ausweis');
        $anfragen->abschliessen($id, '2020-05-03', 'Auskunft an Anna');
        $wiedervorlage = (int) Kontextpflicht::testaufbau(fn () => DB::table('wiedervorlage')->insertGetId(['titel' => 'Anna anrufen', 'datum' => '2020-06-01', 'verantwortlich' => $konto->id, 'partner_id' => $this->anna, 'angelegt_von' => $konto->id]));
        Kontextpflicht::testaufbau(fn () => DB::table('partner_name_aenderung')->insert(['partner_id' => $this->anna, 'vorname' => 'Annabell', 'nachname' => 'Anonymtest', 'gilt_ab' => '2020-07-01']));

        app(Anonymisierung::class)->anonymisieren($this->anna, 'Aufbewahrungsfrist abgelaufen', '2026-06-15');
        $neu = DB::table('users')->where('id', $konto->id)->first();
        $this->assertNotNull($neu);
        $this->assertSame(['Anonymisiert', "anonymisiert-{$konto->id}@anonymisiert.invalid"], [$neu->name, $neu->email]);
        $this->assertNotNull($neu->gesperrt_ab);
        $this->assertNotSame($konto->password, $neu->password);
        $this->assertFalse(app(Kalenderabos::class)->aktiv((int) $konto->id, 'portal'));
        $this->assertSame('Anonymisiert', DB::table('wiedervorlage')->where('id', $wiedervorlage)->value('titel'));
        foreach (['anna.portal@example.org', 'Auskunft an Anna', 'Anna anrufen', 'Annabell'] as $text) {
            $this->assertSame(0, $this->imProtokoll($text), $text);
        }
        $this->assertNull(DB::selectOne('select * from protokoll_pruefen()')->erste_abweichung);
    }

    #[Test]
    public function konto_mit_rolle_haelt_auf_und_bleibt_im_protokoll(): void
    {
        $konto = $this->konto('Anna Anonymtest');
        Kontextpflicht::testaufbau(fn () => DB::table('benutzer_partner')->insert(['user_id' => $konto->id, 'partner_id' => $this->anna, 'gueltig' => '[2020-01-01,)']));
        $this->aktiveRolle($konto, Rolle::Schriftfuehrung, '2020-01-01');
        $this->expectExceptionMessage('Rolle in der Verwaltung');
        app(Anonymisierung::class)->anonymisieren($this->anna, 'Test', '2026-06-15');
    }

    #[Test]
    public function gast_ohne_mitgliedschaft_laesst_sich_nach_der_veranstaltung_anonymisieren(): void
    {
        $gast = app(Partnerverwaltung::class)->personAnlegen('2026-01-01', ['vorname' => 'Gerd', 'nachname' => 'Gastmann'], email: 'gerd@example.org');
        $fest = app(Veranstaltungen::class)->anlegen(['bezeichnung' => 'Fest', 'art' => Veranstaltungsart::Fest, 'beginn' => '2026-01-20 15:00', 'ende' => '2026-01-20 18:00', 'zielgruppe' => Zielgruppe::Oeffentlich, 'anmeldung_erforderlich' => true]);
        app(Anmeldungen::class)->anmelden($fest, $gast, 1);

        app(Anonymisierung::class)->anonymisieren($gast, 'Gast, Frist abgelaufen', '2026-06-15');
        $this->assertSame(0, $this->imProtokoll('gerd@example.org'));
        $this->assertSame(0, $this->imProtokoll('Gastmann'));
    }

    #[Test]
    public function nur_wer_loeschbar_ist(): void
    {
        foreach ([[$this->ben, 'nicht auf der Löschliste'], [$this->anna, 'Grund']] as [$id, $erwartet]) {
            try {
                app(Anonymisierung::class)->anonymisieren($id, $id === $this->anna ? ' ' : 'Test', '2026-06-15');
                $this->fail('hätte abgelehnt werden müssen');
            } catch (\DomainException $e) {
                $this->assertStringContainsString($erwartet, $e->getMessage());
            }
        }
    }

    #[Test]
    public function in_der_loeschliste_mit_dem_recht(): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Datenschutz);
        $this->actingAs($user);
        $seite = Livewire::test(Seite::class)
            ->assertSee('Anna Anonymtest')
            ->callAction(TestAction::make('anonymisieren')->table((string) $this->anna), ['grund' => 'Frist abgelaufen'])
            ->assertHasNoActionErrors();
        $this->assertSame(1, DB::table('protokoll_schwaerzung')->where('partner_id', $this->anna)->count());
        Livewire::test(Seite::class)->assertDontSee('Anna Anonymtest')->assertSee('Niemand auf der Löschliste');
    }
}
