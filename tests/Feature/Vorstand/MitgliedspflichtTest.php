<?php

declare(strict_types=1);

namespace Tests\Feature\Vorstand;

use App\Filament\Arbeitslisten;
use App\Mitglieder\Mitgliederverwaltung;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vorstand\Aemter;
use App\Vorstand\Besetzungen;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Benutzerkonten;
use App\Zugang\Ersteinrichtung;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Ämter nur für Mitglieder, Konten nur mit Person (Entscheidung 18.11.2026) */
final class MitgliedspflichtTest extends TestCase
{
    use DatabaseTransactions;
    use MitMitgliedern;
    use MitRollen;

    private int $kassenpruefung;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        // Gilt für jedes Gremium, nicht nur den Vorstand
        $gremium = app(Gremien::class)->anlegen(Gremienart::Kassenpruefung, '2020-01-01', 'Kassenprüfung', 'KP');
        $this->kassenpruefung = app(Aemter::class)->anlegen($gremium, '2020-01-01', 'Kassenprüfer', false, true, false);
    }

    #[Test]
    public function amt_nur_fuer_aktive_mitglieder(): void
    {
        $gast = app(Partnerverwaltung::class)->personAnlegen('2000-01-01', ['vorname' => 'Gerd', 'nachname' => 'Gast']);
        try {
            app(Besetzungen::class)->besetzen($this->kassenpruefung, $gast, '2026-03-01');
            $this->fail('Nichtmitglied');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('kein aktives Mitglied', $e->getMessage());
        }

        // Auch an der Anwendung vorbei lehnt die Datenbank ab
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('aktives Mitglied');
        Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
        DB::insert("insert into amt_besetzung (amt_id, partner_id, gueltig) values (?, ?, daterange('2026-03-01', null))", [$this->kassenpruefung, $gast]);
    }

    #[Test]
    public function mitglied_ab_beginn_des_amts(): void
    {
        $neu = $this->mitglied(app(Partnerverwaltung::class)->personAnlegen('2000-01-01', ['vorname' => 'Nora', 'nachname' => 'Neu']), '2026-04-01');

        $this->expectException(\DomainException::class);
        app(Besetzungen::class)->besetzen($this->kassenpruefung, $neu, '2026-03-01');
    }

    #[Test]
    public function endet_die_mitgliedschaft_meldet_die_startseite(): void
    {
        $paul = $this->mitgliedAnlegen('Paul', 'Pruefer');
        app(Besetzungen::class)->besetzen($this->kassenpruefung, $paul, '2024-01-01');
        $this->assertSame([], app(Besetzungen::class)->ohneMitgliedschaft('2026-05-04'));

        $mitgliedschaft = (int) DB::table('mitgliedschaft')->where('partner_id', $paul)->value('id');
        app(Mitgliederverwaltung::class)->kuendigen($mitgliedschaft, '2026-02-01', '2026-03-01', kommentar: 'Austritt sofort (Test)');

        $this->assertSame(['Paul Pruefer'], array_column(app(Besetzungen::class)->ohneMitgliedschaft('2026-05-04'), 'name'));

        $leitung = $this->mitZweitemFaktor($this->konto('Leitung'));
        $this->aktiveRolle($leitung, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($leitung);
        $this->assertSame(1, collect(Arbeitslisten::fuer($leitung->id))->firstWhere('titel', 'Amtsträger ohne Mitgliedschaft')['anzahl'] ?? null);
    }

    #[Test]
    public function konto_wird_mit_person_angelegt(): void
    {
        Notification::fake();
        $admin = $this->mitZweitemFaktor($this->konto('Admin'));
        $this->aktiveRolle($admin, Rolle::Administrator, '2020-01-01');
        $person = app(Partnerverwaltung::class)->personAnlegen('2000-01-01', ['vorname' => 'Kim', 'nachname' => 'Konto']);

        [$user] = app(Benutzerkonten::class)->anlegen($admin->id, 'Kim Konto', 'kim@example.org', $person);

        $this->assertSame($person, app(Benutzerkonten::class)->partnerVon($user->id, '2026-05-04'));
        $this->assertNotContains($user->id, app(Benutzerkonten::class)->ohnePerson('2026-05-04'));
        $this->assertContains($admin->id, app(Benutzerkonten::class)->ohnePerson('2026-05-04'), 'das Testkonto hat keine Person');
        $this->assertSame(['vorname' => 'Anna Lena', 'nachname' => 'Brandt'], Benutzerkonten::namensteile(' Anna  Lena Brandt '));
    }

    #[Test]
    public function ersteinrichtung_legt_personen_fuer_beide_konten_an(): void
    {
        Notification::fake();
        $e = app(Ersteinrichtung::class)->einrichten('Lena Brandt', 'lena@example.org', 'ein-langes-kennwort',
            'Thomas Vogt', 'thomas@example.org', '2026-03-15');

        foreach ([$e['administrator'], $e['vorsitz']] as $konto) {
            /** @var User $konto */
            $partner = app(Benutzerkonten::class)->partnerVon($konto->id, '2026-05-04');
            $this->assertNotNull($partner);
            $this->assertSame(explode(' ', $konto->name)[1], DB::table('personenname')->where('partner_id', $partner)->value('nachname'));
        }
    }
}
