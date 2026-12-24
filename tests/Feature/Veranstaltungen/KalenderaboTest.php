<?php

declare(strict_types=1);

namespace Tests\Feature\Veranstaltungen;

use App\Filament\Seiten\Vereinsleben\Kalender;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Portal\Portalzugang;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Veranstaltungen\Ics;
use App\Veranstaltungen\Kalenderabos;
use App\Veranstaltungen\Termin;
use App\Veranstaltungen\Veranstaltungen;
use App\Veranstaltungen\Veranstaltungsart;
use App\Veranstaltungen\Zielgruppe;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Kalender-Abo mit geheimem Link (Fachkonzept 14.2). Daten erfunden. */
final class KalenderaboTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // Vor dem echten Heute: Die Portal-Anmeldung prüft mit current_date der Datenbank
        $this->travelTo('2026-05-04 10:00');
        $this->parameter('portal.aktiv', true);
        $this->parameter('verein.name', 'Förderverein Test');
        $vorsitz = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($vorsitz, Rolle::Vorsitz, '2020-01-01');
        $this->actingAs($vorsitz);
        Filament::setCurrentPanel('verwaltung');
    }

    private function parameter(string $schluessel, mixed $wert): void
    {
        DB::transaction(function () use ($schluessel, $wert): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Test');
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Test', kommentar: 'Test', heute: '2020-01-01');
        });
    }

    private function fest(string $titel, Zielgruppe $zielgruppe): int
    {
        return app(Veranstaltungen::class)->anlegen(['bezeichnung' => $titel, 'art' => Veranstaltungsart::Fest, 'beginn' => '2026-07-10 15:00', 'ende' => '2026-07-10 18:30',
            'ort' => 'Aula; Parkring 1, Mannheim', 'zielgruppe' => $zielgruppe, 'anmeldung_erforderlich' => false]);
    }

    private function person(string $name, bool $mitglied): int
    {
        $id = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Eva', 'nachname' => $name], email: strtolower($name).'@example.org');
        if ($mitglied) {
            app(Mitgliederverwaltung::class)->aufnehmen($id, '2020-01-01', app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Art '.$name, true, true));
        }

        return $id;
    }

    #[Test]
    public function portal_abo_zeigt_nur_termine_der_person_und_jeder_neue_link_ersetzt_den_alten(): void
    {
        $this->fest('Sommerfest', Zielgruppe::Oeffentlich);
        $intern = $this->fest('Mitgliederabend', Zielgruppe::Mitglieder);
        $mia = app(Portalzugang::class)->registrieren($this->person('Mia', true), 'mia@example.org', 'sehr-geheim-1');
        $this->actingAs($mia, 'portal');
        $this->get(route('portal.veranstaltungen'))->assertOk()->assertSee('Kalender abonnieren')->assertSee('Link erzeugen');
        $this->post(route('portal.kalender'))->assertSessionHas('kalenderlink');
        $link = (string) session('kalenderlink');
        $this->assertStringNotContainsString(substr($link, -20, 16), (string) json_encode(DB::table('kalender_abo')->get()));

        $this->app['auth']->forgetGuards();
        $antwort = $this->get($link)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
        $this->assertSame([], $antwort->headers->getCookies(), 'Kein Cookie, keine Sitzung');
        $inhalt = (string) $antwort->getContent();
        $this->assertStringContainsString('SUMMARY:Sommerfest', $inhalt);
        $this->assertStringContainsString('SUMMARY:Mitgliederabend', $inhalt);
        // 15:00 Sommerzeit in Berlin = 13:00 UTC; Sonderzeichen maskiert
        $this->assertStringContainsString("DTSTART:20260710T130000Z\r\nDTEND:20260710T163000Z", $inhalt);
        $this->assertStringContainsString('LOCATION:Aula\; Parkring 1\, Mannheim', $inhalt);

        app(Veranstaltungen::class)->absagen($intern, 'Regen');
        $this->assertStringContainsString('SUMMARY:Abgesagt: Mitgliederabend', (string) $this->get($link)->getContent());

        $neu = app(Kalenderabos::class)->neu((int) $mia->id, 'portal');
        $this->get($link)->assertNotFound();
        $this->get($neu)->assertOk();
        $this->parameter('portal.aktiv', false);
        $this->get($neu)->assertNotFound();
    }

    #[Test]
    public function gaeste_sehen_nichts_fuer_mitglieder_und_ausgeschaltet_liefert_nichts(): void
    {
        $this->fest('Sommerfest', Zielgruppe::Oeffentlich);
        $this->fest('Mitgliederabend', Zielgruppe::Mitglieder);
        $uli = app(Portalzugang::class)->registrieren($this->person('Uli', false), 'uli@example.org', 'sehr-geheim-1');
        $link = app(Kalenderabos::class)->neu((int) $uli->id, 'portal');
        $inhalt = (string) $this->get($link)->assertOk()->getContent();
        $this->assertStringContainsString('Sommerfest', $inhalt);
        $this->assertStringNotContainsString('Mitgliederabend', $inhalt);

        $this->parameter('veranstaltungen.kalender_abo', false);
        $this->get($link)->assertNotFound();
        $this->parameter('veranstaltungen.kalender_abo', true);
        app(Kalenderabos::class)->beenden((int) $uli->id, 'portal');
        $this->get($link)->assertNotFound();
        $this->get('/kalender/'.str_repeat('a', 48).'.ics')->assertNotFound();
    }

    #[Test]
    public function abo_der_verwaltung_folgt_den_rechten_von_heute(): void
    {
        $this->fest('Sommerfest', Zielgruppe::Oeffentlich);
        Livewire::test(Kalender::class)->assertOk()->assertActionVisible('abonnieren')->callAction('abonnieren')->assertHasNoActionErrors();
        $konto = $this->konto('Schrift');
        $this->aktiveRolle($this->mitZweitemFaktor($konto), Rolle::Schriftfuehrung, '2020-01-01');
        $link = app(Kalenderabos::class)->neu((int) $konto->id, 'verwaltung');
        $this->app['auth']->forgetGuards();
        $this->assertStringContainsString('Sommerfest', (string) $this->get($link)->assertOk()->getContent());

        $this->app['auth']->forgetGuards();
        $ohne = app(Kalenderabos::class)->neu((int) $this->konto('Ohne')->id, 'verwaltung');
        $this->get($ohne)->assertNotFound();
    }

    #[Test]
    public function lange_zeilen_werden_gefaltet_ohne_zeichen_zu_zerschneiden(): void
    {
        $titel = str_repeat('Übergrößenträger ', 12);
        $ics = Ics::kalender('Verein', [new Termin('x-1', 'veranstaltung', $titel, '2026-01-10 10:00:00', null, null, false)]);
        foreach (explode("\r\n", $ics) as $zeile) {
            $this->assertLessThanOrEqual(75, strlen($zeile));
            $this->assertTrue(mb_check_encoding($zeile, 'UTF-8'));
        }
        $this->assertStringContainsString('SUMMARY:'.$titel, str_replace("\r\n ", '', $ics));
        $this->assertStringContainsString("DTSTART:20260110T090000Z\r\nDTEND:20260110T110000Z", $ics);
    }
}
