<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Kommunikation\Abmeldelink;
use App\Kommunikation\Kanalwahl;
use App\Kommunikation\Textsatz;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Fuß jeder Mail: Impressum, Datenschutzhinweise, Abmeldelink (Fachkonzept 15.4, 11.3). Alle Daten sind erfunden. */
final class FusslinksTest extends TestCase
{
    use DatabaseTransactions;

    private function mitglied(): int
    {
        $id = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Finn', 'nachname' => 'Fußtest'],
            anschrift: ['strasse' => 'Testweg', 'plz' => '68159', 'ort' => 'Mannheim'], email: 'finn@example.org');
        $art = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Fußtest-Art '.$id, true, true);
        app(Mitgliederverwaltung::class)->aufnehmen($id, '2020-01-01', $art);

        return $id;
    }

    private function parameter(string $schluessel, string $wert): void
    {
        DB::transaction(function () use ($schluessel, $wert): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Test');
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Test', kommentar: 'Test', heute: '2020-01-01');
        });
    }

    #[Test]
    public function impressum_und_datenschutz_stehen_im_fuss_wenn_der_verein_sie_hinterlegt_hat(): void
    {
        $heute = now()->toDateString();
        $this->parameter('verein.impressum', '');
        $this->parameter('verein.datenschutzhinweise', '');
        $this->assertSame([], Textsatz::fusslinks(null, null, $heute), 'Ohne Text kein Link, die Seite gäbe 404');

        $this->parameter('verein.impressum', "Förderverein Muster e. V.\nSchulweg 1");
        $this->parameter('verein.datenschutzhinweise', 'Wir verarbeiten …');
        $html = Textsatz::email('<p>Hallo</p>', 'Test', $heute);
        $this->assertStringContainsString('href="'.route('formulare.impressum').'"', $html);
        $this->assertStringContainsString('>Datenschutzhinweise</a>', $html);
        $this->assertStringNotContainsString('abbestellen', $html, 'Systemmail ohne Zweck: kein Abmeldelink');
        $this->assertStringContainsString('Impressum: '.route('formulare.impressum'), Textsatz::fusstext(null, null, $heute));
    }

    #[Test]
    public function abmeldelink_nur_bei_nachrichten_die_man_abbestellen_kann(): void
    {
        $partner = $this->mitglied();
        $links = app(Abmeldelink::class);
        $this->assertNotNull($links->fuer($partner, 'rundbrief'));
        $this->assertStringContainsString('/abbestellen/'.$partner.'/werbung', (string) $links->fuer($partner, 'spendenaufruf'));
        foreach (['einladung_mv', 'beitragsinformation', 'spendendank', 'persoenlich'] as $zweck) {
            $this->assertNull($links->fuer($partner, $zweck), $zweck);
        }
        $this->assertNull($links->fuer(null, 'rundbrief'));
        $this->assertStringContainsString('Diese E-Mails abbestellen', Textsatz::email('<p>Hallo</p>', 'Rundbrief', now()->toDateString(), $partner, 'rundbrief'));
    }

    #[Test]
    public function abmelden_schliesst_auch_mitglieder_vom_rundbrief_aus_aber_nicht_von_pflichtnachrichten(): void
    {
        $partner = $this->mitglied();
        $heute = now()->toDateString();
        $wahl = app(Kanalwahl::class);
        $this->assertSame('email', $wahl->fuer($partner, 'rundbrief', $heute)->kanal, 'Mitglieder bekommen den Rundbrief ohne Einwilligung');

        $link = (string) app(Abmeldelink::class)->fuer($partner, 'rundbrief');
        $this->get(explode('?', $link)[0])->assertForbidden();
        $this->get($link)->assertOk()->assertSee('Abbestellen');
        $this->assertSame('email', $wahl->fuer($partner, 'rundbrief', $heute)->kanal, 'Der Aufruf allein meldet nicht ab');

        $this->post($link)->assertOk()->assertSee('Sie sind abgemeldet');
        $weg = $wahl->fuer($partner, 'rundbrief', $heute);
        $this->assertNull($weg->kanal);
        $this->assertStringStartsWith('abgemeldet', (string) $weg->ausgeschlossen);
        $this->assertNull($wahl->fuer($partner, 'veranstaltungseinladung', $heute)->kanal, 'Vereinsinformation deckt auch Einladungen');
        $this->assertSame('email', $wahl->fuer($partner, 'einladung_mv', $heute)->kanal, 'Pflichtkommunikation bleibt');

        $this->post($link)->assertOk()->assertSee('schon abgemeldet');
        // Ein-Klick-Abmeldung (RFC 8058): Das Mail-Programm hat kein CSRF-Token, die Signatur schützt
        $route = app('router')->getRoutes()->match(Request::create(explode('?', $link)[0], 'POST'));
        $this->assertContains(ValidateCsrfToken::class, $route->excludedMiddleware());
        $stand = DB::table('einwilligung')->where('partner_id', $partner)->where('einwilligungszweck', 'vereinsinformation')->get();
        $this->assertCount(1, $stand);
        $eintrag = $stand->firstOrFail();
        $this->assertSame([false, 'email'], [(bool) $eintrag->erteilt, $eintrag->weg]);
        $this->assertTrue(DB::table('aenderungsprotokoll')->where('tabelle', 'einwilligung')->where('quelle', 'Formular')->exists());
    }

    #[Test]
    public function veralteter_abbestell_link_zeigt_eine_verstaendliche_seite(): void
    {
        $this->withoutVite();
        $this->get('/formulare/abbestellen/1/werbung?signature=falsch')->assertForbidden()
            ->assertSee('Dieser Link ist abgelaufen')->assertSee('neuesten E-Mail');
    }
}
