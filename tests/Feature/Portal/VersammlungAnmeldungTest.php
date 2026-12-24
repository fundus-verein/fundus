<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Gruppen\Gruppen;
use App\Kommunikation\Aussendungen;
use App\Kommunikation\Vorlagen;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Portal\Portalzugang;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Versammlungen;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Portal › Mitgliederversammlung: ansehen, anmelden, abmelden (Fachkonzept 14.1, 15.2). */
final class VersammlungAnmeldungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $mia;

    private User $portalUser;

    /** @var array{email: int, brief: int}|null */
    private ?array $vorlagen = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('portal.aktiv', now()->toDateString(), true);
        });
        $art = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Ordentlich', true, true);
        $this->mia = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Mia', 'nachname' => 'Portal'],
            anschrift: ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim'], email: 'mia@example.org');
        app(Mitgliederverwaltung::class)->aufnehmen($this->mia, '2020-01-01', $art);
        $this->portalUser = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');
    }

    /**
     * Versammlung in 30 Tagen (Daten relativ zu heute, weil die Datenbank mit ihrem eigenen Datum prüft); „eingeladen“ über den echten Weg (Aussendung, Fristprüfung), sonst „geplant“.
     * Danach ist wieder das Portalkonto angemeldet.
     */
    private function versammlung(string $form = 'hybrid', bool $einladen = true): int
    {
        $schrift = $this->mitZweitemFaktor($this->konto('Schrift'.uniqid()));
        $this->aktiveRolle($schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($schrift);

        $mv = app(Versammlungen::class);
        $v = app(Vorlagen::class);
        $this->vorlagen ??= [
            'email' => $v->anlegen('einladung_mv', 'email', '2026-01-01', 'Einladung MV', 'Einladung', "{{briefanrede}},\n\nwir laden ein."),
            'brief' => $v->anlegen('einladung_mv', 'brief', '2026-01-01', 'Einladung MV (Brief)', 'Einladung', "{{briefanrede}},\n\nwir laden ein."),
        ];
        $id = $mv->anlegen('ordentlich', now()->addDays(30)->toDateString(), '19:00', 'Aula der Schule', $form, $form === 'praesenz' ? null : 'https://meeting.example/mv', now()->toDateString());
        $mv->topHinzufuegen($id, 'Kassenbericht');
        if ($einladen) {
            $gruppen = app(Gruppen::class);
            $gruppe = $gruppen->anlegen('Kreis '.uniqid(), '2020-01-01');
            $gruppen->aufnehmen($gruppe, [$this->mia], '2020-01-01');
            $aussendung = app(Aussendungen::class)->vorbereiten('einladung_mv', 'MV 2026', ['gruppe' => $gruppe], $this->vorlagen, now()->toDateString(), now()->toDateString());
            app(Aussendungen::class)->freigeben($aussendung);
            $mv->einladen($id, $aussendung);
        }
        $this->actingAs($this->portalUser, 'portal');

        return $id;
    }

    private function anmeldungen(int $versammlung): int
    {
        return DB::table('versammlung_anmeldung')->where('versammlung_id', $versammlung)->whereNull('abgemeldet_am')->count();
    }

    #[Test]
    public function zeigt_nur_versammlungen_mit_einladung_und_tagesordnung(): void
    {
        $this->versammlung('hybrid', false);
        $this->versammlung('praesenz');

        $this->get('/portal/versammlung')->assertOk()
            ->assertSee('Kassenbericht')->assertSee('Aula')->assertSee('Anmelden');
        $this->assertSame(1, substr_count($this->get('/portal/versammlung')->getContent() ?: '', 'Tagesordnung</h3>'));
    }

    #[Test]
    public function anmelden_und_abmelden(): void
    {
        $id = $this->versammlung();
        $this->from('/portal/versammlung')->post("/portal/versammlung/{$id}/anmelden", ['teilnahme' => 'online'])
            ->assertRedirect('/portal/versammlung')->assertSessionHas('status');
        $this->assertSame(1, $this->anmeldungen($id));
        $this->get('/portal/versammlung')->assertSee('Sie sind angemeldet (online)');

        $this->from('/portal/versammlung')->post("/portal/versammlung/{$id}/abmelden")->assertSessionHas('status');
        $this->assertSame(0, $this->anmeldungen($id));

        // erneut anmelden nimmt die Abmeldung zurück, es bleibt bei einer Zeile
        $this->from('/portal/versammlung')->post("/portal/versammlung/{$id}/anmelden", ['teilnahme' => 'praesenz'])->assertSessionHas('status');
        $this->assertSame(1, $this->anmeldungen($id));
        $this->assertSame(1, DB::table('versammlung_anmeldung')->where('versammlung_id', $id)->count());
    }

    #[Test]
    public function teilnahmeart_muss_zur_form_passen(): void
    {
        $praesenz = $this->versammlung('praesenz');
        $this->from('/portal/versammlung')->post("/portal/versammlung/{$praesenz}/anmelden", ['teilnahme' => 'online'])->assertSessionHasErrors('teilnahme');
        $this->assertSame(0, DB::table('versammlung_anmeldung')->count());
        $hybrid = $this->versammlung('hybrid');
        $this->from('/portal/versammlung')->post("/portal/versammlung/{$hybrid}/anmelden", ['teilnahme' => 'online'])->assertSessionHas('status');
    }

    #[Test]
    public function keine_anmeldung_ohne_einladung_oder_nach_dem_termin(): void
    {
        $geplant = $this->versammlung('praesenz', false);
        $this->from('/portal/versammlung')->post("/portal/versammlung/{$geplant}/anmelden", ['teilnahme' => 'praesenz'])->assertSessionHasErrors('teilnahme');
        $this->assertSame(0, DB::table('versammlung_anmeldung')->count());

        $offen = $this->versammlung('praesenz');
        $this->travelTo(now()->addDays(31));
        $this->from('/portal/versammlung')->post("/portal/versammlung/{$offen}/anmelden", ['teilnahme' => 'praesenz'])->assertSessionHasErrors('teilnahme');
        $this->assertSame(0, DB::table('versammlung_anmeldung')->count());
    }

    #[Test]
    public function abmelden_ohne_anmeldung_wird_abgelehnt(): void
    {
        $id = $this->versammlung();
        $this->from('/portal/versammlung')->post("/portal/versammlung/{$id}/abmelden")->assertSessionHasErrors('teilnahme');
    }

    #[Test]
    public function datenbank_laesst_fremde_anmeldung_im_portal_nicht_zu(): void
    {
        $id = $this->versammlung();
        $fremd = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Frieda', 'nachname' => 'Fremd']);

        $this->expectException(QueryException::class);
        DB::transaction(function () use ($id, $fremd): void {
            Kontext::benutzer((int) auth('portal')->id());
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Portal, 'Test');
            DB::table('versammlung_anmeldung')->insert(['versammlung_id' => $id, 'partner_id' => $fremd, 'teilnahme' => 'praesenz']);
        });
    }

    #[Test]
    public function eine_anmeldung_wird_nie_geloescht(): void
    {
        $id = $this->versammlung();
        $this->post("/portal/versammlung/{$id}/anmelden", ['teilnahme' => 'praesenz']);

        $this->expectException(QueryException::class);
        DB::transaction(function () use ($id): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            DB::table('versammlung_anmeldung')->where('versammlung_id', $id)->delete();
        });
    }

    #[Test]
    public function teilnehmerliste_uebernimmt_die_anmeldung(): void
    {
        $id = $this->versammlung('praesenz');
        $this->post("/portal/versammlung/{$id}/anmelden", ['teilnahme' => 'praesenz']);

        $schrift = $this->mitZweitemFaktor($this->konto('Liste'));
        $this->aktiveRolle($schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($schrift);
        app(Versammlungen::class)->teilnehmerlisteErzeugen($id);

        $this->assertNotNull(DB::table('versammlung_teilnahme')->where(['versammlung_id' => $id, 'partner_id' => $this->mia])->value('angemeldet_am'));
    }
}
