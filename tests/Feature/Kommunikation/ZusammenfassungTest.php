<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Filament\Seiten\Profil;
use App\Jobs\SystemnachrichtSenden;
use App\Kommunikation\Zusammenfassungen;
use App\Models\User;
use App\Vereinsparameter\Werttyp;
use App\Zugang\Rolle;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/**
 * Zusammenfassung „Zu erledigen“ per E-Mail (Fachkonzept 11.3; 24.11.2026).
 *
 * Offene Liste in diesen Tests: „Konten ohne Person“ (Recht „Benutzerkonten verwalten“, Rolle Administrator). Konten aus
 * der Fabrik haben keine Person, die Liste ist also ohne weitere Testdaten gefüllt und wächst mit jedem neuen Konto.
 */
final class ZusammenfassungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Zusammenfassungen $zusammenfassungen;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Filament::setCurrentPanel('verwaltung');
        // Montag
        $this->travelTo('2026-11-23 07:10');
        $this->zusammenfassungen = app(Zusammenfassungen::class);
    }

    private function mitRolle(string $name, Rolle $rolle): User
    {
        $konto = $this->mitZweitemFaktor($this->konto($name));
        $this->aktiveRolle($konto, $rolle, '2020-01-01');

        return $konto;
    }

    /** @return list<SystemnachrichtSenden> */
    private function mails(): array
    {
        return array_values(array_filter(Queue::pushed(SystemnachrichtSenden::class)->all(), fn (mixed $job): bool => $job instanceof SystemnachrichtSenden));
    }

    #[Test]
    public function vorgabe_kasse_und_mitgliederverwaltung_werktags_sonst_aus(): void
    {
        $tag = '2026-11-23';
        $this->assertSame('werktags', $this->zusammenfassungen->taktDerRollen($this->mitRolle('K', Rolle::Kasse)->id, $tag));
        $this->assertSame('werktags', $this->zusammenfassungen->taktDerRollen($this->mitRolle('M', Rolle::Mitgliederverwaltung)->id, $tag));
        $this->assertSame('aus', $this->zusammenfassungen->taktDerRollen($this->mitRolle('V', Rolle::Vorsitz)->id, $tag));
        $this->assertSame('aus', $this->zusammenfassungen->taktDerRollen($this->mitRolle('A', Rolle::Administrator)->id, $tag));
    }

    #[Test]
    public function eigene_wahl_geht_vor_ohne_rolle_nie(): void
    {
        $kasse = $this->mitRolle('K', Rolle::Kasse);
        Kontextpflicht::testaufbau(fn () => $kasse->update(['zusammenfassung_takt' => 'aus']));
        $this->assertSame('aus', $this->zusammenfassungen->takt($kasse, '2026-11-23'));

        $vorsitz = $this->mitRolle('V', Rolle::Vorsitz);
        Kontextpflicht::testaufbau(fn () => $vorsitz->update(['zusammenfassung_takt' => 'woechentlich']));
        $this->assertSame('woechentlich', $this->zusammenfassungen->takt($vorsitz, '2026-11-23'));

        // Ein Portalkonto ohne Verwaltungsrolle bekommt nie eine, auch wenn die Spalte gesetzt wäre
        $ohne = $this->konto('Ohne Rolle');
        Kontextpflicht::testaufbau(fn () => $ohne->update(['zusammenfassung_takt' => 'taeglich']));
        $this->assertSame('aus', $this->zusammenfassungen->takt($ohne, '2026-11-23'));
    }

    #[Test]
    public function wann_ein_konto_dran_ist(): void
    {
        $z = $this->zusammenfassungen;
        $montag = fn (string $zeit): CarbonImmutable => CarbonImmutable::parse("2026-11-23 {$zeit}");

        $this->assertFalse($z->istDran('werktags', $montag('06:59'), null), 'vor 7 Uhr');
        $this->assertTrue($z->istDran('werktags', $montag('07:00'), null));
        $this->assertTrue($z->istDran('werktags', $montag('15:00'), $montag('06:00')), 'heute vor 7 Uhr geprüft zählt nicht');
        $this->assertFalse($z->istDran('werktags', $montag('15:00'), $montag('07:05')), 'heute schon geprüft');
        $this->assertTrue($z->istDran('werktags', CarbonImmutable::parse('2026-11-24 07:00'), $montag('07:05')), 'Dienstag wieder');
        $this->assertFalse($z->istDran('werktags', CarbonImmutable::parse('2026-11-28 08:00'), null), 'Samstag nicht');
        $this->assertTrue($z->istDran('taeglich', CarbonImmutable::parse('2026-11-28 08:00'), null), 'täglich auch samstags');
        $this->assertTrue($z->istDran('woechentlich', $montag('08:00'), null), 'Vorgabe Montag');
        $this->assertFalse($z->istDran('woechentlich', CarbonImmutable::parse('2026-11-24 08:00'), null));
        $this->assertFalse($z->istDran('aus', $montag('08:00'), null));
    }

    #[Test]
    public function mail_nur_mit_offenen_listen_und_mit_den_rechten_des_kontos(): void
    {
        $admin = $this->mitRolle('Admin', Rolle::Administrator);
        Kontextpflicht::testaufbau(fn () => $admin->update(['zusammenfassung_takt' => 'werktags']));
        // Kasse: werktags laut Vorgabe, in ihren Listen ist nichts offen
        $kasse = $this->mitRolle('Kasse', Rolle::Kasse);

        $this->assertSame(1, $this->zusammenfassungen->versenden());
        $mails = $this->mails();
        $this->assertCount(1, $mails);
        $this->assertSame($admin->email, $mails[0]->an);
        $this->assertSame('mail.zusammenfassung', $mails[0]->ansicht);
        $titel = array_column(array_merge(...array_values($mails[0]->daten['bereiche'])), 'titel');
        $this->assertContains('Konten ohne Person', $titel);
        $this->assertNotContains('Buchungen ohne Beleg', $titel, 'nur Listen mit Rechten des Kontos');

        // Beide sind geprüft, auch die Kasse ohne Mail
        $this->assertNull(DB::table('benutzer_zusammenfassung')->where('user_id', $kasse->id)->value('gesendet_am'));
        $this->assertNotNull(DB::table('benutzer_zusammenfassung')->where('user_id', $kasse->id)->value('geprueft_am'));

        // Am selben Tag nicht noch einmal
        $this->travelTo('2026-11-23 12:00');
        $this->assertSame(0, $this->zusammenfassungen->versenden());
    }

    #[Test]
    public function veraenderung_seit_der_letzten_pruefung(): void
    {
        $admin = $this->mitRolle('Admin', Rolle::Administrator);
        Kontextpflicht::testaufbau(fn () => $admin->update(['zusammenfassung_takt' => 'werktags']));
        $this->zusammenfassungen->versenden();
        $erste = $this->offen($this->mails()[0], 'Konten ohne Person');
        $this->assertNull($erste['veraenderung'], 'beim ersten Mal keine Veränderung');

        $this->konto('Noch eins ohne Person');
        $this->travelTo('2026-11-24 07:10');
        $this->zusammenfassungen->versenden();
        $mail = $this->mails()[1];
        $zweite = $this->offen($mail, 'Konten ohne Person');
        $this->assertSame($erste['anzahl'] + 1, $zweite['anzahl']);
        $this->assertSame(1, $zweite['veraenderung']);
        $this->assertSame('23.11.2026', $mail->daten['seit']);

        // Text der Mail: Anzahl mit Veränderung und Link, keine Namen der Konten
        $html = view('mail.zusammenfassung', $mail->daten)->render();
        $this->assertStringContainsString('Konten ohne Person</a>: '.$zweite['anzahl'].' (+1)', $html);
        $this->assertStringContainsString('href="'.e($zweite['url']).'"', $html);
        $this->assertStringNotContainsString('Noch eins ohne Person', $html);
    }

    /** @return array{titel: string, anzahl: int, url: string, veraenderung: ?int} */
    private function offen(SystemnachrichtSenden $mail, string $titel): array
    {
        foreach ($mail->daten['bereiche'] as $listen) {
            foreach ($listen as $l) {
                if ($l['titel'] === $titel) {
                    return $l;
                }
            }
        }
        $this->fail("Liste „{$titel}“ fehlt in der Mail");
    }

    #[Test]
    public function auswertung_als_anderes_konto_laesst_die_anmeldung_unveraendert(): void
    {
        $ich = $this->anmelden(Rolle::Kasse);
        $admin = $this->mitRolle('Admin', Rolle::Administrator);

        $titel = array_column($this->zusammenfassungen->arbeitslistenFuer($admin), 'titel');

        $this->assertContains('Konten ohne Person', $titel);
        $this->assertSame($ich->id, Auth::id());
    }

    #[Test]
    public function eigener_takt_auf_der_profilseite(): void
    {
        $ich = $this->anmelden(Rolle::Kasse);

        Livewire::test(Profil::class)
            ->assertSee('wie für meine Rollen vorgesehen (werktags (Montag bis Freitag))')
            ->fillForm(['zusammenfassung_takt' => 'woechentlich'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('woechentlich', $ich->fresh()?->zusammenfassung_takt);
        $this->assertTrue(DB::table('aenderungsprotokoll')->where('tabelle', 'users')->where('vorgang', 'Eigenes Profil ändern')->exists());
    }

    #[Test]
    public function link_aus_der_mail_fuehrt_nach_der_anmeldung_in_die_gefilterte_liste(): void
    {
        // Um 7 Uhr ist man abgemeldet (anmeldung.abmeldung_nach_minuten). Fundus merkt sich die Adresse samt Filter.
        $url = Kontoumsatzliste::getUrl(['tableFilters' => ['stand' => ['value' => 'offen']]]);
        $this->get($url)->assertRedirect();
        $this->assertSame($url, session('url.intended'));
    }

    #[Test]
    public function mehrfachauswahl_darf_leer_sein_nur_mit_leitplanke(): void
    {
        $this->assertNull(Werttyp::Mehrfachauswahl->pruefe([], ['werte' => ['Kasse'], 'leer_erlaubt' => true]));
        $this->assertNotNull(Werttyp::Mehrfachauswahl->pruefe([], ['werte' => ['Kasse']]));
    }
}
