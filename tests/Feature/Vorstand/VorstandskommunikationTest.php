<?php

declare(strict_types=1);

namespace Tests\Feature\Vorstand;

use App\Filament\Seiten\Vereinsleben\Kalender;
use App\Filament\Seiten\Vorstand\Aufgabenliste;
use App\Filament\Seiten\Vorstand\Sitzungsakte;
use App\Filament\Seiten\Vorstand\Sitzungsliste;
use App\Filament\Seiten\Vorstand\Themenakte;
use App\Filament\Seiten\Vorstand\Themenliste;
use App\Kommunikation\Textsatz;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Vorstand\Sitzungen;
use App\Vorstand\Themen;
use App\Wiedervorlagen\Wiedervorlagen;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Themen, Aufgaben, Sitzungen (Fachkonzept 12.2) und der Portal-Link in Mails an Mitglieder. Daten erfunden. */
final class VorstandskommunikationTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $vorsitz;

    private User $zweite;

    /** @var list<string> */
    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        Event::listen(MessageSent::class, function (MessageSent $e): void {
            $this->mails[] = (string) $e->message->getHtmlBody();
        });
        $this->vorsitz = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($this->vorsitz, Rolle::Vorsitz, '2020-01-01');
        $this->zweite = $this->mitZweitemFaktor($this->konto('Beisitz'));
        $this->aktiveRolle($this->zweite, Rolle::Vorstand, '2020-01-01');
        $this->actingAs($this->vorsitz);
    }

    #[Test]
    public function ein_thema_sammelt_unveraenderliche_beitraege_und_hinweise_ohne_inhalt(): void
    {
        $id = app(Themen::class)->anlegen('Schulhof', 'Geheimer Plan', null, [$this->zweite->id]);
        $this->assertCount(1, $this->mails);
        $this->assertStringNotContainsString('Geheimer Plan', $this->mails[0]);
        $this->assertStringNotContainsString('Schulhof', $this->mails[0]);
        $this->actingAs($this->zweite);
        app(Themen::class)->beitrag($id, 'Ich bin dafür.');
        Livewire::test(Themenliste::class)->assertOk()->assertSee('Schulhof');
        Livewire::test(Themenakte::class, ['thema' => $id])->assertOk()->assertSee('Ich bin dafür.');
        app(Themen::class)->schliessen($id, 'Wird gebaut');
        try {
            app(Themen::class)->beitrag($id, 'Doch nicht.');
            $this->fail();
        } catch (\DomainException $e) {
            $this->assertStringContainsString('geschlossen', $e->getMessage());
        }
        $this->expectException(QueryException::class);
        DB::table('thema_beitrag')->update(['text' => 'x']);
    }

    #[Test]
    public function aufgaben_haben_verantwortliche_aus_dem_vorstand(): void
    {
        // Aufgaben sind seit 1.12.2026 Wiedervorlagen mit „nur Vorstand“
        $aufgaben = app(Wiedervorlagen::class);
        $id = $aufgaben->anlegen(['titel' => 'Angebot einholen', 'zustaendig' => 'u:'.$this->zweite->id, 'datum' => '2026-05-01', 'vorstand' => true]);
        $this->assertSame(1, $aufgaben->faellige($this->zweite->id));
        $this->assertCount(1, $this->mails, 'wer eine Vorstandsaufgabe bekommt, erfährt es per Mail');
        Livewire::test(Aufgabenliste::class)->assertOk()->assertSee('Angebot einholen');
        $aufgaben->erledigen($id);
        $this->assertSame(0, $aufgaben->faellige($this->zweite->id));
        $fremd = $this->konto('Fremd');
        $this->expectExceptionMessage('aus dem Vorstand');
        $aufgaben->anlegen(['titel' => 'X', 'zustaendig' => 'u:'.$fremd->id, 'vorstand' => true]);
    }

    #[Test]
    public function eine_sitzung_fuehrt_von_der_tagesordnung_zum_festen_protokoll(): void
    {
        $gremium = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Testvorstand', 'TV');
        $sitzungen = app(Sitzungen::class);
        $id = $sitzungen->anlegen($gremium, '2026-05-03 19:00', 'Schule');
        $thema = app(Themen::class)->anlegen('Schulhof', null, null);
        $sitzungen->punkt($id, 'Begrüßung');
        $sitzungen->punkt($id, 'Schulhof', $thema);
        $sitzungen->punkt($id, 'Verschiedenes');
        [$eins, $zwei] = $sitzungen->punkte($id);
        $sitzungen->punktEntfernen((int) $eins->id);
        $this->assertSame([1, 2], array_map(fn (\stdClass $p): int => (int) $p->nummer, $sitzungen->punkte($id)));
        $sitzungen->niederschrift((int) $zwei->id, 'Aussprache');
        $sitzungen->beschluss((int) $zwei->id, 'Der Schulhof wird gefördert.', '3 Ja');
        $this->assertSame('Der Schulhof wird gefördert.', $sitzungen->punkte($id)[0]->wortlaut);
        $person = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Eva', 'nachname' => 'Muster']);
        $sitzungen->anwesenheit($id, [$person => 'gast']);
        Livewire::test(Sitzungsliste::class)->assertOk()->assertSee('Testvorstand');
        Livewire::test(Sitzungsakte::class, ['sitzung' => $id])->assertOk()->assertSee('Aussprache')->assertSee('Eva Muster');
        Livewire::test(Kalender::class, ['monat' => '2026-05'])->assertSee('Sitzung');
        $sitzungen->abschliessen($id, 'Leitung: Vorsitz, Ende 21 Uhr');
        $this->expectException(QueryException::class);
        DB::table('sitzung_punkt')->where('id', $zwei->id)->update(['niederschrift' => 'anders']);
    }

    #[Test]
    public function die_kassenpruefung_sieht_nichts_davon(): void
    {
        $datenschutz = $this->mitZweitemFaktor($this->konto('Prüfung'));
        $this->aktiveRolle($datenschutz, Rolle::Datenschutz, '2020-01-01');
        $this->actingAs($datenschutz);
        $this->assertFalse(Themenliste::canAccess());
        $this->assertFalse(Sitzungsliste::canAccess());
        $this->expectExceptionMessage('dem Vorstand vorbehalten');
        app(Themen::class)->anlegen('X', null, null);
    }

    #[Test]
    public function mails_an_mitglieder_verlinken_auf_das_offene_portal(): void
    {
        $person = fn (string $n): int => app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Eva', 'nachname' => $n]);
        $mitglied = $person('Mitglied');
        app(Mitgliederverwaltung::class)->aufnehmen($mitglied, '2020-01-01', app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Ordentlich', true, true));
        $gast = $person('Gast');
        $this->assertStringNotContainsString('Mitgliederportal', Textsatz::email('<p>x</p>', 'B', '2026-05-04', $mitglied));
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Test');
            app(Vereinsparameter::class)->festlegen('portal.aktiv', '2020-01-01', true, grundlage: 'Test', kommentar: 'Test', heute: '2020-01-01');
        });
        $this->assertStringContainsString(route('portal.start'), Textsatz::email('<p>x</p>', 'B', '2026-05-04', $mitglied));
        $this->assertStringNotContainsString('Mitgliederportal', Textsatz::email('<p>x</p>', 'B', '2026-05-04', $gast));
        $this->assertStringNotContainsString('Mitgliederportal', Textsatz::email('<p>x</p>', 'B', '2026-05-04'));
    }
}
