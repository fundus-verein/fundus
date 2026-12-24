<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Antraege\Antraege;
use App\Antraege\Antragsarten;
use App\Antraege\Antragstellerzugang;
use App\Beitraege\Guthaben;
use App\Beitraege\Guthabenrueckzahlungen;
use App\Berichte\Steuerdatenexport;
use App\Betrieb\Sicherungstests;
use App\Filament\Seiten\BeitraegeUndLastschrift\Guthabenrueckzahlungsliste;
use App\Filament\Seiten\Mitglieder\Jubilaeumsliste;
use App\Filament\Seiten\Start\Wiedervorlagenliste;
use App\Filament\Seiten\Verwaltung\Sicherung;
use App\Filament\Seiten\Vorstand\Antragsakte;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Wiedervorlagen\Wiedervorlagen;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Punkte 16 bis 21 der Lückenliste (Fachkonzept 13.3, 18.2, 10.14, 7.10, 6.2, 6.4). Daten erfunden. */
final class KleineLueckenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $kasse;

    private User $vorsitz;

    private string $mail = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('dokumente');
        $this->travelTo('2026-05-04 10:00');
        Event::listen(MessageSent::class, function (MessageSent $e): void {
            $this->mail = (string) $e->message->getHtmlBody();
        });
        $this->kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($this->kasse, Rolle::Kasse, '2020-01-01');
        $this->vorsitz = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($this->vorsitz, Rolle::Vorsitz, '2020-01-01');
        $this->actingAs($this->kasse);
    }

    private function person(string $name, ?string $geburt = null): int
    {
        return app(Partnerverwaltung::class)->personAnlegen('2000-01-01', ['vorname' => 'Eva', 'nachname' => $name], $geburt, email: strtolower($name).'@example.org');
    }

    /** @return array{konto: int, kategorie: int, guthaben: int, partner: int} */
    private function guthaben(): array
    {
        app(Geschaeftsjahre::class)->anlegen(2026);
        $konto = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2026-01-01', 'Testgiro');
        $kategorie = app(Buchungskategorien::class)->mitSphaere('2020-01-01', 'Testbeitrag', Richtung::Einnahme, Sphaere::Ideell);
        $umsatz = app(Kontoumsaetze::class)->erfassen($konto, '2026-03-01', '50.00');
        app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2026-03-01', 'Test', [$umsatz], [new Buchungszeile('50.00', $kategorie, Sphaere::Ideell)]);
        $partner = $this->person('Muster');

        return ['konto' => $konto, 'kategorie' => $kategorie, 'partner' => $partner, 'guthaben' => app(Guthaben::class)->vermerken($this->kasse->id, $umsatz, $partner, '30.00')];
    }

    #[Test]
    public function eine_rueckzahlung_braucht_zwei_personen_und_bindet_das_guthaben(): void
    {
        $g = $this->guthaben();
        $dienst = app(Guthabenrueckzahlungen::class);
        $id = $dienst->beantragen($g['guthaben'], '30.00', 'Eva Muster', 'DE89 3704 0044 0532 0130 00');
        $this->assertSame('0.00', (string) DB::scalar('select guthaben_rest(?)::text', [$g['guthaben']]));
        Livewire::test(Guthabenrueckzahlungsliste::class)->assertOk()->assertSee('wartet auf Freigabe');
        $this->actingAs($this->vorsitz);
        $dienst->entscheiden($id, true);
        $this->actingAs($this->kasse);
        $umsatz = app(Kontoumsaetze::class)->erfassen($g['konto'], '2026-04-01', '-30.00');
        $this->assertArrayHasKey($umsatz, $dienst->umsatzauswahl($id));
        $dienst->ausgezahlt($id, $umsatz, 'Name weicht ab: E. Muster');
        $this->assertSame('ausgezahlt', $dienst->liste()[0]->stand);
        $this->assertStringNotContainsString('DE89370400440532013000', (string) DB::table('guthaben_rueckzahlung')->value('iban_verschluesselt'));
        $this->expectExceptionMessage('höchstens der Rest');
        $dienst->beantragen($g['guthaben'], '1.00', 'Eva Muster', 'DE89370400440532013000');
    }

    #[Test]
    public function an_erben_nur_mit_sterbedatum_und_nachweis(): void
    {
        $g = $this->guthaben();
        $this->expectExceptionMessage('An Erben');
        app(Guthabenrueckzahlungen::class)->beantragen($g['guthaben'], '30.00', 'Erbin', 'DE89370400440532013000', true);
    }

    #[Test]
    public function die_steuerdaten_enthalten_das_jahr_mit_woerterbuch(): void
    {
        $this->guthaben();
        $jahr = DB::selectOne("select id, bezeichnung, lower(zeitraum)::text as beginn, (upper(zeitraum) - 1)::text as ende from geschaeftsjahr where bezeichnung = '2026'");
        $this->assertNotNull($jahr);
        $pfad = app(Steuerdatenexport::class)->erzeugen($jahr);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($pfad));
        $this->assertStringContainsString('50.00', (string) $zip->getFromName('buchung_zeile.csv'));
        $this->assertStringContainsString('buchung_zeile;', (string) $zip->getFromName('datenwoerterbuch.csv'));
        $this->assertNotFalse(simplexml_load_string((string) $zip->getFromName('index.xml')));
        $this->assertStringNotContainsString('verschluesselt', (string) $zip->getFromName('kontoumsatz.csv'));
        $zip->close();
        unlink($pfad);
    }

    #[Test]
    public function tests_der_sicherung_werden_festgehalten_und_angemahnt(): void
    {
        $dienst = app(Sicherungstests::class);
        $this->assertTrue($dienst->ueberfaellig('ausfall'));
        $dienst->erfassen('ausfall', '2026-04-01', 'bestanden', 'Vorsitz, Vertretung', null);
        $this->assertFalse($dienst->ueberfaellig('ausfall'));
        $this->travelTo('2027-06-01');
        $this->assertTrue($dienst->ueberfaellig('ausfall'));
        $admin = $this->mitZweitemFaktor($this->konto('Admin'));
        $this->aktiveRolle($admin, Rolle::Administrator, '2020-01-01');
        $this->actingAs($admin);
        Livewire::test(Sicherung::class)->assertOk()->assertSee('01.04.2026')->assertSee('(fällig)');
        $this->expectExceptionMessage('was nicht geklappt');
        $dienst->erfassen('wiederherstellung', '2026-04-01', 'gescheitert', 'X', null);
    }

    #[Test]
    public function wiedervorlagen_und_jubilaeen(): void
    {
        $this->actingAs($this->vorsitz);
        $mitglied = $this->person('Jubel', '1980-07-01');
        app(Mitgliederverwaltung::class)->aufnehmen($mitglied, '2016-03-01', app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Ordentlich', true, true));
        $dienst = app(Wiedervorlagen::class);
        $id = $dienst->anlegen(['titel' => 'Nachweis läuft ab', 'datum' => '2026-05-01', 'zustaendig' => 'u:'.$this->vorsitz->id, 'partner_id' => $mitglied]);
        $this->assertSame(1, $dienst->faellige($this->vorsitz->id));
        Livewire::test(Wiedervorlagenliste::class)->assertOk()->assertSee('Nachweis läuft ab');
        $dienst->erledigen($id);
        $this->assertSame(0, $dienst->faellige($this->vorsitz->id));
        Livewire::test(Jubilaeumsliste::class)->assertOk()->assertSee('10 Jahre Mitglied')->assertDontSee('46. Geburtstag');
    }

    #[Test]
    public function der_antragsteller_sieht_den_stand_und_reicht_unterlagen_nach(): void
    {
        $this->actingAs($this->vorsitz);
        $art = app(Antragsarten::class)->id('sachfoerderung');
        $antrag = app(Antraege::class)->erfassen($this->person('Antrag'), $art, '2026-05-01', 'einzelperson_gruppe', 'Theaterfahrt', 'Wir fahren ins Theater.', betrag: '100.00');
        $this->assertTrue(app(Antragstellerzugang::class)->versenden($antrag));
        $this->assertSame(1, preg_match('#formulare/antrag/([A-Za-z0-9]{48})#', $this->mail, $t));
        $adresse = route('formulare.antrag', ['token' => $t[1] ?? '']);
        $this->get($adresse)->assertOk()->assertSee('Theaterfahrt')->assertSee('eingegangen');
        $this->post($adresse, ['anlagen' => [UploadedFile::fake()->createWithContent('angebot.pdf', "%PDF-1.4\n% Angebot\n%%EOF\n")]])->assertSessionHasNoErrors();
        $this->get($adresse)->assertSee('angebot.pdf');
        // Die Akte zeigt, wann der Link verschickt wurde und bis wann er gilt (Abgleich „Daten ohne Anzeige“)
        Filament::setCurrentPanel('verwaltung');
        Livewire::test(Antragsakte::class, ['antrag' => $antrag])->assertSee('Link verschickt am')->assertSee('gültig bis');
        $this->get(route('formulare.antrag', ['token' => str_repeat('x', 48)]))->assertStatus(410);
        $this->travelTo('2027-06-01');
        $this->get($adresse)->assertStatus(410);
    }
}
