<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Filament\Seiten\Mitglieder\Namensantragsliste;
use App\Kommunikation\Einwilligungen;
use App\Mitglieder\Mitgliederauskunft;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Portal\EigeneMitgliedschaft;
use App\Portal\Portalzugang;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Portal › Meine Mitgliedschaft (Fachkonzept 15.2, 11.2 I53, 18.4 b). Daten erfunden. */
final class MeineMitgliedschaftTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $mia;

    private int $mitgliedschaft;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        // Vor dem echten Heute: Die Portal-Anmeldung prüft mit current_date der Datenbank
        $this->travelTo('2026-03-01 10:00');
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('portal.aktiv', now()->toDateString(), true);
        });
        $this->mia = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Mia', 'nachname' => 'Mitglied'], email: 'mia@example.org');
        $art = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Mitglied', true, true);
        $this->mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($this->mia, '2020-01-01', $art);
        $this->user = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');
        $this->actingAs($this->user, 'portal');
    }

    #[Test]
    public function kuendigen_nur_mit_bestaetigung_und_zum_satzungsgemaessen_tag(): void
    {
        // Die Online-Kündigung ist ab Werk aus (portal.kuendigung, 27.11.2026)
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('portal.kuendigung', now()->toDateString(), true);
        });
        $this->post(route('portal.mitgliedschaft.kuendigen'))->assertSessionHasErrors('bestaetigt');
        $erwartet = app(EigeneMitgliedschaft::class)->austrittBei('2026-03-01');
        $this->post(route('portal.mitgliedschaft.kuendigen'), ['bestaetigt' => '1'])->assertSessionHasNoErrors();

        $this->assertSame($erwartet, app(EigeneMitgliedschaft::class)->mitgliedschaft($this->mia)['gekuendigt_bis'] ?? null);
        $this->assertTrue(app(Mitgliederauskunft::class)->statusanzeigeAm($this->mitgliedschaft, '2026-03-01')?->gekuendigt());
        $this->assertSame('Portal', DB::table('aenderungsprotokoll')->where('tabelle', 'mitgliedschaft_status')->orderByDesc('lfd_nr')->value('quelle'));
        $this->post(route('portal.mitgliedschaft.kuendigen'), ['bestaetigt' => '1'])->assertSessionHasErrors('mitgliedschaft');
    }

    #[Test]
    public function werbung_gilt_erst_nach_dem_link(): void
    {
        $e = app(Einwilligungen::class);
        $this->post(route('portal.mitgliedschaft.einwilligung'), ['zweck' => 'werbung', 'aktion' => 'erteilen'])->assertSessionHasNoErrors();
        $this->assertFalse($e->liegtVor($this->mia, 'werbung', '2026-03-01'));

        $link = URL::temporarySignedRoute('portal.einwilligung.bestaetigen', now()->addHour(), ['konto' => $this->user->id, 'zweck' => 'werbung']);
        $this->get($link)->assertOk();
        $this->assertFalse($e->liegtVor($this->mia, 'werbung', '2026-03-01'), 'Öffnen allein bestätigt nichts');
        $this->post($link)->assertSessionHasNoErrors();
        $this->assertTrue($e->liegtVor($this->mia, 'werbung', '2026-03-01'));

        $this->travelTo('2026-03-02 10:00');
        $this->post(route('portal.mitgliedschaft.einwilligung'), ['zweck' => 'werbung', 'aktion' => 'widerrufen'])->assertSessionHasNoErrors();
        $this->assertFalse($e->liegtVor($this->mia, 'werbung', '2026-03-02'));
    }

    #[Test]
    public function link_eines_anderen_kontos_bestaetigt_nichts(): void
    {
        $this->post(route('portal.mitgliedschaft.einwilligung'), ['zweck' => 'werbung', 'aktion' => 'erteilen']);
        $link = URL::temporarySignedRoute('portal.einwilligung.bestaetigen', now()->addHour(), ['konto' => $this->user->id + 1, 'zweck' => 'werbung']);
        $this->post($link)->assertSessionHasErrors('mitgliedschaft');
        $this->assertFalse(app(Einwilligungen::class)->liegtVor($this->mia, 'werbung', '2026-03-01'));
    }

    #[Test]
    public function name_gilt_erst_nach_der_pruefung(): void
    {
        $this->post(route('portal.mitgliedschaft.name'), ['vorname' => 'Mia', 'nachname' => 'Neu', 'ab' => '2026-03-01'])->assertSessionHasNoErrors();
        $this->assertSame('Mia Mitglied', app(EigeneMitgliedschaft::class)->name($this->mia));

        $verwaltung = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($verwaltung, Rolle::Mitgliederverwaltung);
        $this->actingAs($verwaltung);
        Filament::setCurrentPanel('verwaltung');
        Livewire::test(Namensantragsliste::class)->assertOk()->assertSee('Mia Neu');
        app(EigeneMitgliedschaft::class)->nameUebernehmen((int) DB::table('partner_name_aenderung')->value('id'), $verwaltung->id);
        $this->assertSame('Mia Neu', app(EigeneMitgliedschaft::class)->name($this->mia));
    }

    #[Test]
    public function eigene_daten_und_bescheinigung_und_das_zugriffsprotokoll(): void
    {
        $fremd = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Fremde', 'nachname' => 'Person']);
        $antwort = $this->post(route('portal.mitgliedschaft.export'))->assertOk();
        $this->assertInstanceOf(BinaryFileResponse::class, $antwort->baseResponse);
        $zip = new \ZipArchive;
        $zip->open($antwort->baseResponse->getFile()->getPathname());
        $json = (string) $zip->getFromName('daten.json');
        $this->assertStringContainsString('Mitglied', $json);
        $this->assertStringNotContainsString('Fremde', $json);
        $this->assertStringStartsWith('%PDF', (string) $zip->getFromName('auskunft.pdf'));
        $this->assertSame(1, DB::table('zugriffsprotokoll')->where('partner_id', $this->mia)->where('art', 'export')->count());
        $this->assertSame(0, DB::table('zugriffsprotokoll')->where('partner_id', $fremd)->count());

        $this->assertStringStartsWith('%PDF', (string) $this->get(route('portal.mitgliedschaft.bescheinigung'))->assertOk()->getContent());
        $this->get(route('portal.mitgliedschaft'))->assertOk()->assertSee('Meine Mitgliedschaft');
    }
}
