<?php

declare(strict_types=1);

namespace Tests\Feature\Datenschutz;

use App\Datenschutz\Betroffenenanfragen;
use App\Datenschutz\Datenschutzvorfaelle;
use App\Datenschutz\Loeschliste;
use App\Datenschutz\Verarbeitungssperren;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\Mitglieder\Partnerliste;
use App\Filament\Seiten\Verwaltung\Betroffenenanfragenliste;
use App\Filament\Seiten\Verwaltung\Datenschutzvorfallliste;
use App\Kommunikation\Kanalwahl;
use App\Models\Partner;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Betroffenenanfragen (I43) und Datenschutzvorfälle (I38), Fachkonzept 17.3 und 17.8. Daten erfunden. */
final class DatenschutzvorgaengeTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-01 10:00');
    }

    private function anmelden(Rolle $rolle): void
    {
        $user = $this->mitZweitemFaktor($this->konto($rolle->name));
        $this->aktiveRolle($user, $rolle);
        $this->actingAs($user);
        Filament::setCurrentPanel('verwaltung');
    }

    #[Test]
    public function die_anfrage_hat_einen_monat_und_sperrt_die_loeschung(): void
    {
        $dienst = app(Betroffenenanfragen::class);
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Frage']);
        $id = $dienst->erfassen($partner, 'Ida Frage', 'auskunft', '2026-05-31', 'email');

        $this->assertSame('2026-06-30', $dienst->register('2026-06-01')[0]->frist);
        $this->assertSame('offen', $dienst->register('2026-06-01')[0]->stand);
        $this->assertSame('Frist läuft ab', $dienst->register('2026-06-21')[0]->stand);
        $this->assertSame('überfällig', $dienst->register('2026-07-01')[0]->stand);
        $this->assertContains('laufende Betroffenenanfrage', app(Loeschliste::class)->sperrgruende($partner, '2026-06-01'));

        try {
            $dienst->abschliessen($id, '2026-06-01', 'Auskunft erteilt');
            $this->fail('ohne Identitätsprüfung');
        } catch (\DomainException) {
        }
        $dienst->identitaetPruefen($id, '2026-06-01', 'Rückfrage an bekannte Adresse');
        $dienst->verlaengern($id, '2026-08-30', 'Viele Unterlagen');

        // Die Antwort ist eine Nachricht an diese Person aus der Kommunikation (11.3)
        $vorlage = (int) Kontextpflicht::testaufbau(fn () => DB::table('vorlage')->insertGetId(['zweck' => 'persoenlich', 'kanal' => 'email']));
        $fassung = (int) Kontextpflicht::testaufbau(fn () => DB::table('vorlage_fassung')->insertGetId(['vorlage_id' => $vorlage, 'version' => 1, 'gilt_ab' => '2026-01-01', 'bezeichnung' => 'P', 'betreff' => 'P', 'text' => 'P', 'erstellt_von' => $this->konto('schreibt')->id]));
        $nachricht = (int) Kontextpflicht::testaufbau(fn () => DB::table('nachricht')->insertGetId(['partner_id' => $partner, 'zweck' => 'persoenlich', 'kanal' => 'email', 'ziel' => 'ida@example.org',
            'vorlage_fassung_id' => $fassung, 'betreff' => 'Ihre Auskunft', 'inhalt_html' => '<p>x</p>', 'inhalt_text' => 'x']));
        $this->assertStringContainsString('E-Mail „Ihre Auskunft“', $dienst->antworten($dienst->register('2026-06-01')[0])[$nachricht]);
        try {
            $dienst->abschliessen($id, '2026-06-01', 'Auskunft erteilt', $nachricht + 1);
            $this->fail('fremde Nachricht');
        } catch (\DomainException) {
        }
        $dienst->abschliessen($id, '2026-06-01', 'Auskunft erteilt', $nachricht);
        $this->assertSame($nachricht, DB::table('betroffenenanfrage')->where('id', $id)->value('antwort_nachricht_id'));
        $this->assertSame('abgeschlossen', $dienst->register('2026-06-01')[0]->stand);
        $this->assertNotContains('laufende Betroffenenanfrage', app(Loeschliste::class)->sperrgruende($partner, '2026-06-01'));
    }

    #[Test]
    public function laenger_als_zwei_monate_geht_nicht(): void
    {
        $dienst = app(Betroffenenanfragen::class);
        $id = $dienst->erfassen(null, 'Unbekannt', 'loeschung', '2026-05-20', 'brief');
        $this->expectException(\DomainException::class);
        $dienst->verlaengern($id, '2026-08-21', 'zu lang');
    }

    #[Test]
    public function der_vorfall_laeuft_auf_72_stunden(): void
    {
        $dienst = app(Datenschutzvorfaelle::class);
        $id = $dienst->melden('2026-06-01 09:00', 'Liste an falsche Adresse', null);
        $this->assertSame('zu bewerten', $dienst->register()[0]->stand);
        $this->travelTo('2026-06-03 09:30');
        $this->assertSame('Bewertung überfällig', $dienst->register()[0]->stand);
        $this->travelTo('2026-06-04 09:30');
        $this->assertSame('72 Stunden überschritten', $dienst->register()[0]->stand);

        $dienst->bewerten($id, 'hoch', 'Bankdaten betroffen', 'Name, IBAN', 12, 'Empfänger gebeten zu löschen');
        $this->assertStringContainsString('Name, IBAN', $dienst->entwurf(DB::table('datenschutzvorfall')->sole()));
        foreach ([fn () => $dienst->behoerdeGemeldet($id, '2026-06-04 10:00', 'AZ 1'), fn () => $dienst->betroffeneInformiert($id, '2026-06-04')] as $schritt) {
            try {
                $dienst->abschliessen($id, '2026-06-04', 'Tippfehler', 'Vorschau');
                $this->fail('noch nicht abschließbar');
            } catch (\DomainException) {
            }
            $schritt();
        }
        $dienst->abschliessen($id, '2026-06-04', 'Tippfehler', 'Vorschau');
        $this->assertSame('abgeschlossen', $dienst->register()[0]->stand);
        $this->assertSame(0, $dienst->dringend());
    }

    #[Test]
    public function melden_darf_jede_rolle_das_register_sieht_nur_der_datenschutz(): void
    {
        $this->anmelden(Rolle::Kasse);
        $this->assertFalse(Betroffenenanfragenliste::canAccess());
        Livewire::test(Datenschutzvorfallliste::class)->assertOk()
            ->callAction('melden', ['kenntnis_seit' => '2026-06-01 09:00', 'beschreibung' => 'Laptop gestohlen'])
            ->assertHasNoActionErrors()
            ->assertDontSee('Laptop gestohlen');
        $this->assertSame(1, DB::table('datenschutzvorfall')->count());

        $this->anmelden(Rolle::Datenschutz);
        Livewire::test(Datenschutzvorfallliste::class)->assertOk()->assertSee('Laptop gestohlen')
            ->assertSee('Gemeldet von Kasse am 01.06.2026');
        Livewire::test(Betroffenenanfragenliste::class)->assertOk()
            ->callAction('erfassen', ['art' => 'auskunft', 'eingang_am' => '2026-06-01', 'weg' => 'email', 'person' => 'Ida Frage'])
            ->assertHasNoActionErrors();
        $this->assertSame(1, DB::table('betroffenenanfrage')->count());

        // Identitätsprüfung und Verlängerung stehen mit Person und Grund in der Liste (Abgleich „Daten ohne Anzeige“)
        $id = (int) DB::table('betroffenenanfrage')->value('id');
        app(Betroffenenanfragen::class)->identitaetPruefen($id, '2026-06-01', 'Rückfrage an bekannte Adresse');
        app(Betroffenenanfragen::class)->verlaengern($id, '2026-08-30', 'Viele Unterlagen');
        Livewire::test(Betroffenenanfragenliste::class)
            ->assertSee('Identität geprüft von Datenschutz am 01.06.2026: Rückfrage an bekannte Adresse')
            ->assertSee('Verlängert von 01.07.2026 auf 30.08.2026: Viele Unterlagen')
            ->assertSee('Erfasst von Datenschutz am');
    }

    #[Test]
    public function gesperrte_daten_sehen_nur_kasse_und_datenschutz(): void
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Sperre'], email: 'ida@example.org');
        $sperren = app(Verarbeitungssperren::class);
        $sperren->sperren($partner, '2026-06-01', 'alles', 'einschraenkung');

        $this->anmelden(Rolle::Mitgliederverwaltung);
        Livewire::test(Partnerliste::class)->assertOk()->assertDontSee('Sperre');
        $this->get(PartnerAnsicht::getUrl(['partner' => $partner]))->assertForbidden();
        $this->assertSame(0, Partner::suche(Partner::query(), 'Sperre')->count());

        $this->anmelden(Rolle::Kasse);
        $this->get(PartnerAnsicht::getUrl(['partner' => $partner]))->assertOk();

        $wege = app(Kanalwahl::class);
        $this->assertSame('Verarbeitung gesperrt', $wege->fuer($partner, 'helfererinnerung', '2026-06-01')->ausgeschlossen);

        $sperren->aufheben($partner, '2026-06-02');
        $this->assertNull($sperren->umfang($partner, '2026-06-02'));
    }
}
