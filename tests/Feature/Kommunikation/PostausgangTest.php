<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Filament\Seiten\PostUndDokumente\Postausgangliste;
use App\Kommunikation\Ausgang;
use App\Kommunikation\PersoenlicheNachrichten;
use App\Kommunikation\Postausgang;
use App\Kommunikation\Versand;
use App\Kommunikation\Vorlagen;
use App\Models\Postausgangeintrag;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Postfach\Postfachabruf;
use App\Postfach\Weiterleitungen;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Postfach\SpeicherPostfach;
use Tests\Feature\Postfach\Testmail;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Postausgang: alle ausgehende Post über alle Partner (Fachkonzept 11.3, 1.12.2026), mit dem Stand aus Ausgang,
 * Zustellung und Briefstapel, dazu Systemmails und Weiterleitungen. Daten erfunden.
 */
final class PostausgangTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $ich;

    private int $partner;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Mail::fake();
        Storage::fake('dokumente');
        Filament::setCurrentPanel('verwaltung');
        $this->travelTo('2026-05-04 10:00');
        $this->ich = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($this->ich, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->ich);
        $v = app(Vorlagen::class);
        foreach (['email', 'brief'] as $kanal) {
            $v->anlegen('persoenlich', $kanal, '2026-01-01', 'Persönlich', '{{betreff}}', "{{briefanrede}},\n\n{{nachrichtentext}}");
        }
        $this->partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Eva', 'nachname' => 'Beispiel'],
            anschrift: ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim'], email: 'eva@example.org');
    }

    private function nachricht(string $kanal, string $betreff): int
    {
        return app(PersoenlicheNachrichten::class)->senden($this->partner, $kanal, $betreff, 'danke für Ihre Hilfe.');
    }

    /** @return array<string, string> Betreff => Stand */
    private function staende(): array
    {
        return Postausgangeintrag::liste()->orderBy('schluessel')->pluck('stand', 'betreff')->all();
    }

    #[Test]
    public function stand_kommt_aus_ausgang_zustellung_und_briefstapel(): void
    {
        $ausgang = app(Ausgang::class);
        $offen = $this->nachricht('email', 'Noch im Ausgang');
        $verworfen = $this->nachricht('email', 'Verworfen');
        $mail = $this->nachricht('email', 'Versendet');
        $brief = $this->nachricht('brief', 'Ein Brief');
        $ausgang->verwerfen($this->ich->id, [$verworfen], 'doppelt');
        $ausgang->freigeben($this->ich->id, [$mail, $brief]);
        $this->assertSame('wartet', $this->staende()['Versendet']);

        app(Versand::class)->welle();

        $this->assertEquals([
            'Noch im Ausgang' => 'ausgang', 'Verworfen' => 'verworfen', 'Versendet' => 'versendet', 'Ein Brief' => 'brief_offen',
        ], $this->staende());
        $zeile = Postausgangeintrag::liste()->where('nachricht_id', $mail)->firstOrFail();
        $this->assertSame('Eva Beispiel', $zeile->empfaenger);
        $this->assertSame('eva@example.org', $zeile->ziel);
        $this->assertSame('Persönliche Nachricht', $zeile->art);
        $this->assertSame('Schrift', $zeile->erstellt_von_name);
        $this->assertNotNull($zeile->stand_am);

        // Rückläufer: unzustellbar schlägt versendet
        DB::transaction(function () use ($mail): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Test');
            DB::table('nachricht_zustellung')->insert(['nachricht_id' => $mail, 'ereignis' => 'unzustellbar', 'zeitpunkt' => now(), 'detail' => 'Postfach unbekannt']);
        });
        $this->assertSame('unzustellbar', $this->staende()['Versendet']);
        $this->assertSame($offen, (int) Postausgangeintrag::liste()->where('stand', 'ausgang')->value('nachricht_id'));
    }

    #[Test]
    public function systemmails_und_weiterleitungen_stehen_mit_drin(): void
    {
        DB::table('systemmail')->insert(['partner_id' => $this->partner, 'an' => 'eva@example.org', 'betreff' => 'Ihr Anmeldelink',
            'inhalt_html' => '<p>Link: [unkenntlich]</p>', 'gesendet_am' => now()]);
        $postfach = new SpeicherPostfach;
        $postfach->hinein(Testmail::roh(von: 'Druckerei Beispiel <buchhaltung@example.org>', betreff: 'Fwd: Ihre Rechnung Nr. 7', messageId: '<p1@example.org>', text: 'Anbei.'));
        app(Postfachabruf::class)->abrufen($postfach, 'verein');
        $mailId = (int) DB::table('eingangsmail')->where('message_id', 'p1@example.org')->value('id');
        app(Weiterleitungen::class)->anlegen($mailId, 'steuerberater@example.net', null, null, 'Bitte prüfen.', $this->ich->id);

        // Seit 2.12.2026 ist die Weiterleitung eine Nachricht mit dem Zweck „weiterleitung“ (Datenmodell-Durchsicht, Befund 3)
        $zeilen = Postausgangeintrag::liste()->orderBy('schluessel')->get()->keyBy(fn (Postausgangeintrag $z): string => $z->zweck ?? $z->quelle)->all();
        $this->assertEqualsCanonicalizing(['systemmail', 'weiterleitung'], array_keys($zeilen));
        $this->assertSame(['nachricht', 'Weiterleitung einer E-Mail', $mailId], [$zeilen['weiterleitung']->quelle, $zeilen['weiterleitung']->art, $zeilen['weiterleitung']->eingangsmail_id]);
        $this->assertSame(['Eva Beispiel', 'versendet', 'Systemmail'], [$zeilen['systemmail']->empfaenger, $zeilen['systemmail']->stand, $zeilen['systemmail']->art]);
        // Betreff wie beim Versand (Weiterleitungen::betreff): ein „WG:“, frühere „Fwd:“ entfernt
        $this->assertSame('WG: Ihre Rechnung Nr. 7', $zeilen['weiterleitung']->betreff);
        $this->assertSame(['steuerberater@example.net', 'ausgang'], [$zeilen['weiterleitung']->empfaenger, $zeilen['weiterleitung']->stand]);
    }

    #[Test]
    public function liste_zeigt_alle_partner_und_ansehen_oeffnet_die_nachricht(): void
    {
        $id = $this->nachricht('email', 'Ihr Helferdienst');
        app(Ausgang::class)->freigeben($this->ich->id, [$id]);
        $anderer = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Herr', 'vorname' => 'Max', 'nachname' => 'Muster'],
            anschrift: ['strasse' => 'Musterweg 2', 'plz' => '68161', 'ort' => 'Mannheim'], email: 'max@example.org');
        app(PersoenlicheNachrichten::class)->senden($anderer, 'email', 'Ihre Frage', 'gern geschehen.');

        Livewire::test(Postausgangliste::class)
            ->assertSee('Eva Beispiel')->assertSee('Max Muster')->assertSee('im Ausgang')
            ->searchTable('Helferdienst')
            ->assertSee('Ihr Helferdienst')->assertDontSee('Ihre Frage')
            ->mountAction(TestAction::make('ansehen')->table('n'.$id))
            ->assertSee('eva@example.org')
            ->assertHasNoErrors();
    }

    #[Test]
    public function seite_nur_mit_den_rechten_des_ausgangs(): void
    {
        $ohne = $this->mitZweitemFaktor($this->konto('Ohne'));
        $this->actingAs($ohne);
        $this->assertFalse(Postausgangliste::canAccess());
        $this->actingAs($this->ich);
        $this->assertTrue(Postausgangliste::canAccess());
    }

    #[Test]
    public function der_versand_laeuft_als_ablauf_mit_schritten(): void
    {
        // 18.12.2026: Versand von Mails und Briefen linear wie die anderen Vorgänge
        $ausgang = app(Ausgang::class);
        $this->nachricht('email', 'Noch im Ausgang');
        $brief = $this->nachricht('brief', 'Ein Brief');
        $ausgang->freigeben($this->ich->id, [$brief]);

        $je = app(Postausgang::class)->jeSchritt();
        $this->assertSame(['email' => 1, 'brief' => 0], $je['freigeben']);
        $this->assertSame(['email' => 0, 'brief' => 1], $je['versenden']);

        $stand = Postausgangliste::gesamtablauf($je);
        $aktuell = $stand->aktuell();
        $this->assertNotNull($aktuell);
        $this->assertSame('Freigeben', $aktuell->bezeichnung);
        $this->assertSame('(1)', $aktuell->zusatz);
        $this->assertSame('(1 Brief drucken)', $stand->schritte[1]->zusatz);

        // Je Zeile die kleine Leiste: Brief wartet auf den Druck, Mail auf die Freigabe
        $this->assertSame('Drucken', Postausgangliste::ablauf('brief', 'brief_offen')->aktuell()?->bezeichnung);
        $this->assertSame('Freigeben', Postausgangliste::ablauf('email', 'ausgang')->aktuell()?->bezeichnung);
        $this->assertNull(Postausgangliste::ablauf('email', 'versendet')->aktuell());

        Livewire::test(Postausgangliste::class)
            ->assertSeeText('Nächster Schritt')
            ->filterTable('schritt', 'versenden')
            ->assertCanSeeTableRecords(Postausgangeintrag::liste()->where('nachricht_id', $brief)->get())
            ->assertCountTableRecords(1);
    }

    /** Seit 28.12.2026 ohne Umweg über den Ausgang: Bearbeiten, Freigeben und Verwerfen in Zeile und Fenster */
    #[Test]
    public function wartendes_laesst_sich_gleich_hier_bearbeiten_und_entscheiden(): void
    {
        $eins = $this->nachricht('email', 'Erste Mail');
        $zwei = $this->nachricht('brief', 'Ein Brief');
        $drei = $this->nachricht('email', 'Dritte Mail');
        $fenster = TestAction::make('ansehen')->table('n'.$eins);

        $seite = Livewire::test(Postausgangliste::class)
            ->callAction(TestAction::make('bearbeiten')->table('n'.$eins), ['betreff' => 'Aus der Zeile', 'text' => 'Neuer Text'])
            ->assertHasNoErrors()->assertSee('Aus der Zeile')
            // Die Vorschau hält den Dialog an: Filament frischt dabei die Zeile auf (Postausgangeintrag::refresh)
            ->mountAction([$fenster, TestAction::make('fensterBearbeiten')])
            ->fillForm(['betreff' => 'Aus dem Fenster', 'text' => 'Noch neuer'])
            ->callMountedAction(['vorschau' => true])
            ->assertActionMounted([$fenster, TestAction::make('fensterBearbeiten'), TestAction::make('mailAnsicht')])
            ->call('unmountAction', false)
            ->callMountedAction()
            ->assertHasNoErrors()->assertActionMounted($fenster)->assertSee('Aus dem Fenster')
            ->call('unmountAction')
            ->callAction([$fenster, TestAction::make('fensterFreigeben')])
            ->assertHasNoErrors()->assertActionNotMounted($fenster)
            ->callAction(TestAction::make('freigeben')->table('n'.$zwei))
            ->callAction(TestAction::make('verwerfen')->table('n'.$drei), ['grund' => 'doppelt'])
            ->assertHasNoErrors();
        $this->assertSame(['Aus dem Fenster' => 'wartet', 'Ein Brief' => 'brief_offen', 'Dritte Mail' => 'verworfen'],
            array_replace(['Aus dem Fenster' => null, 'Ein Brief' => null, 'Dritte Mail' => null], $this->staende()));

        // Entschiedenes hat die Knöpfe nicht mehr
        foreach (['bearbeiten', 'freigeben', 'verwerfen'] as $knopf) {
            $seite->assertActionHidden(TestAction::make($knopf)->table('n'.$eins));
        }
        $seite->assertActionHidden(TestAction::make('zuruecknehmen')->table('n'.$eins))
            ->assertActionVisible(TestAction::make('zuruecknehmen')->table('n'.$zwei));
    }

    #[Test]
    public function freigabe_eines_briefs_zuruecknehmen_und_danach_bearbeiten(): void
    {
        $id = $this->nachricht('brief', 'Ein Brief');
        app(Ausgang::class)->freigeben($this->ich->id, [$id]);
        $fenster = TestAction::make('ansehen')->table('n'.$id);

        Livewire::test(Postausgangliste::class)
            ->callAction([$fenster, TestAction::make('fensterZuruecknehmen')], ['grund' => 'Tippfehler'])
            ->assertHasNoErrors()
            ->assertActionMounted($fenster)->assertSee('Tippfehler')
            ->call('unmountAction')
            ->callAction(TestAction::make('bearbeiten')->table('n'.$id), ['betreff' => 'Berichtigt', 'text' => 'Ohne Tippfehler.'])
            ->assertHasNoErrors()
            ->callAction(TestAction::make('freigeben')->table('n'.$id))
            ->assertHasNoErrors()
            ->callAction(TestAction::make('zuruecknehmen')->table('n'.$id))
            ->assertHasNoErrors();
        $this->assertSame(['Berichtigt' => 'ausgang'], $this->staende());
        $this->assertSame(2, DB::table('nachricht_ruecknahme')->where('nachricht_id', $id)->count());
    }
}
