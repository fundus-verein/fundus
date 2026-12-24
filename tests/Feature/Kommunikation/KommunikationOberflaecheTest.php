<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\PostUndDokumente\Briefempfaenger;
use App\Kommunikation\Einwilligungen;
use App\Kommunikation\Kanalwahl;
use App\Kommunikation\Kommunikationsvorgaben;
use App\Kommunikation\Versandwege;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Kommunikation in der Partneransicht und Bericht „Wer bekommt Briefe und warum?“ (11.4). Daten erfunden. */
final class KommunikationOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $mitEmail;

    private int $ohneEmail;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $art = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Oberflächentest-Art', true, true);
        $p = app(Partnerverwaltung::class);
        $anschrift = ['strasse' => 'Briefweg', 'hausnummer' => '1', 'plz' => '68159', 'ort' => 'Mannheim'];
        $this->mitEmail = $p->personAnlegen('2020-01-01', ['vorname' => 'Ella', 'nachname' => 'Kanalober'], anschrift: $anschrift, email: 'ella@example.org');
        $this->ohneEmail = $p->personAnlegen('2020-01-01', ['vorname' => 'Otto', 'nachname' => 'Kanalober'], anschrift: $anschrift);
        foreach ([$this->mitEmail, $this->ohneEmail] as $id) {
            app(Mitgliederverwaltung::class)->aufnehmen($id, '2020-01-01', $art);
        }
    }

    #[Test]
    public function vorgabe_und_einwilligung_in_der_partneransicht(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $heute = now()->toDateString();

        $seite = Livewire::test(PartnerAnsicht::class, ['partner' => $this->mitEmail])
            ->assertSee('Kommunikation')->assertSee('ella@example.org')->assertSee('nicht erteilt')
            ->callAction('vorgabeSetzen', ['zweck' => 'beitragsinformation', 'kanal' => 'brief', 'ab' => $heute])
            ->assertHasNoActionErrors();
        $this->assertSame('brief', app(Kanalwahl::class)->fuer($this->mitEmail, 'beitragsinformation', $heute)->kanal);

        $seite->callAction(TestAction::make('vorgabeAufheben')->arguments(['zweck' => 'beitragsinformation']), ['ab' => now()->subDay()->toDateString()])
            ->assertHasNoActionErrors();
        $this->assertSame('email', app(Kanalwahl::class)->fuer($this->mitEmail, 'beitragsinformation', $heute)->kanal);

        // Werbung: erst „wartet auf Bestätigung“, dann wirksam
        $seite->callAction(TestAction::make('einwilligungErteilen')->arguments(['zweck' => 'werbung']), [
            'ab' => $heute, 'weg' => 'formular', 'wortlaut' => 'Spendenaufrufe per E-Mail erwünscht.',
        ])->assertHasNoActionErrors()->assertSee('wartet auf Bestätigung');
        $seite->callAction(TestAction::make('einwilligungBestaetigen')->arguments(['zweck' => 'werbung']), ['am' => $heute])
            ->assertHasNoActionErrors();
        $this->assertTrue(app(Einwilligungen::class)->liegtVor($this->mitEmail, 'werbung', $heute));

        // Unzulässiger Kanal: Meldung statt Absturz
        $seite->callAction('vorgabeSetzen', ['zweck' => 'rundbrief', 'kanal' => 'brief', 'ab' => $heute]);
        $this->assertSame('email', app(Kanalwahl::class)->fuer($this->mitEmail, 'rundbrief', $heute)->kanal);

        // Ohne „Mitglied anlegen und ändern“ ausgegraut, aber sichtbar
        $this->anmelden(Rolle::Kasse);
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->mitEmail])
            ->assertSee('Kommunikation')->assertActionDisabled('vorgabeSetzen');
    }

    #[Test]
    public function versand_zeigt_grundweg_und_abweichungen(): void
    {
        // V13 (6.12.2026): nur die Abweichungen einzeln, „Alles per Brief“ als ein Knopf
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $heute = now()->toDateString();
        app(Kommunikationsvorgaben::class)->setzen($this->mitEmail, 'beitragsinformation', $heute, 'brief');

        $seite = Livewire::test(PartnerAnsicht::class, ['partner' => $this->mitEmail])
            ->assertSee('Versand')->assertSee('E-Mail an ella@example.org')
            ->assertSee('abweichend:')->assertSee('Brief an Briefweg 1, 68159 Mannheim')
            ->assertSee('Vorgabe für „Rechnung und Beitragsinformation“: Brief')
            ->assertSee('Zwecke zeigen');
        $versand = Versandwege::zusammenfassen(array_map(fn (string $zweck): array => ['zweck' => $zweck, 'weg' => app(Kanalwahl::class)->fuer($this->mitEmail, $zweck, $heute)],
            ['rundbrief', 'beitragsinformation', 'persoenlich']));
        $this->assertSame('E-Mail an ella@example.org', $versand['grundweg']);
        $this->assertSame(['beitragsinformation'], array_merge(...array_column($versand['abweichungen'], 'zwecke')));

        $seite->callAction(TestAction::make('versandAlles')->arguments(['kanal' => 'brief']), ['ab' => $heute])->assertHasNoActionErrors();
        $this->assertSame('brief', app(Kanalwahl::class)->fuer($this->mitEmail, 'persoenlich', $heute)->kanal);
        $this->assertSame('email', app(Kanalwahl::class)->fuer($this->mitEmail, 'rundbrief', $heute)->kanal);   // Rundbrief nur per E-Mail
    }

    #[Test]
    public function bericht_wer_bekommt_briefe(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        Livewire::test(Briefempfaenger::class)
            ->assertSee('Otto Kanalober')->assertSee('Briefweg 1, 68159 Mannheim')->assertSee('Rückfall auf Brief')->assertSee('zu klären')
            ->assertDontSee('Ella Kanalober')
            ->filterTable('kanal', 'kein')->assertDontSee('Otto Kanalober')
            ->filterTable('kanal', null)->filterTable('zweck', 'rundbrief')->assertSee('Otto Kanalober')->assertSee('kein Versand');
    }
}
