<?php

declare(strict_types=1);

namespace Tests\Feature\Lastschrift;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Kommunikation\Mustertexte;
use App\Kommunikation\Platzhalter;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Lastschrift\Mandatsbitten;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** „Neues Mandat erbitten …“ bei verfallenem oder gesperrtem Mandat (Abkürzung A10, Fachkonzept 8.2, 11.3). Daten erfunden. */
final class MandatsbitteTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $partner;

    private int $mandat;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->travelTo('2026-11-28 10:00');
        $this->anmelden(Rolle::Kasse, Rolle::Schriftfuehrung);
        app(Mustertexte::class)->uebernehmen(['mandat_erbitten'], '2026-01-01');
        // Die Papiervorlage braucht den Mandatstext des Vereins (Gläubiger-ID, Name bei der Bank); Werte erfunden
        foreach (['verein.name' => 'Testverein e. V.', 'lastschrift.glaeubiger_id' => 'DE98ZZZ09999999999', 'lastschrift.name_bei_bank' => 'Testverein'] as $schluessel => $wert) {
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Satzung (Test)', kommentar: 'Test', heute: '2020-01-01');
        }
        $this->partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Mia', 'nachname' => 'Mandatsbitte'],
            anschrift: ['strasse' => 'Testweg 3', 'plz' => '68159', 'ort' => 'Mannheim']);
        $konto = app(Bankverbindungen::class)->anlegen($this->partner, '2020-01-01', 'Mia Mandatsbitte', 'DE89370400440532013000');
        $this->mandat = app(Mandate::class)->erteilen($this->partner, $konto, '2020-01-01', 'Beitrittserklärung (Test)');
    }

    #[Test]
    public function der_entwurf_kennt_referenz_stand_und_portal(): void
    {
        $muster = app(Mustertexte::class)->alle()['mandat_erbitten'];
        $mitPortal = Platzhalter::einsetzen($muster['text'], 'mandat_erbitten', ['mandatsreferenz' => 'M-7', 'mandat_verfallen' => 'ja', 'portal_link' => 'https://portal.example.org/p', 'brief' => '']);
        $this->assertStringContainsString('Mandatsreferenz M-7 ist verfallen', $mitPortal);
        $this->assertStringContainsString('[Hier Mandat erteilen](https://portal.example.org/p)', $mitPortal);
        $this->assertStringNotContainsString('beiliegende Formular', $mitPortal);
        $this->assertStringNotContainsString('{{#', $mitPortal, 'alle Bedingungen aufgelöst');
        $this->assertStringContainsString('{{briefanrede}}', $mitPortal, 'allgemeine Platzhalter bleiben fürs Erzeugen');

        $ohnePortal = Platzhalter::einsetzen($muster['text'], 'mandat_erbitten', ['mandatsreferenz' => 'M-7', 'mandat_verfallen' => '', 'portal_link' => '', 'brief' => 'ja']);
        $this->assertStringContainsString('können wir zurzeit nicht nutzen', $ohnePortal);
        $this->assertStringContainsString('beiliegende Formular „SEPA-Lastschriftmandat“', $ohnePortal);
        $this->assertStringNotContainsString('Mitgliederportal', $ohnePortal);
    }

    #[Test]
    public function aus_der_partneransicht_in_den_ausgang_mit_papiervorlage(): void
    {
        $seite = Livewire::test(PartnerAnsicht::class, ['partner' => $this->partner]);
        // Aktives Mandat: kein Knopf
        $seite->assertDontSeeHtml('mountAction(\'mandatErbitten\'')->assertActionHidden(TestAction::make('mandatErbitten')->arguments(['schluessel' => $this->mandat]));

        app(Mandate::class)->sperren($this->mandat, '2026-11-01', 'Rücklastschrift (Test)');
        $referenz = (string) DB::table('sepa_mandat')->where('id', $this->mandat)->value('mandatsreferenz');

        // Ohne E-Mail-Adresse der Brief; Portal ist zu, darum die Papiervorlage als Anhang
        $seite = Livewire::test(PartnerAnsicht::class, ['partner' => $this->partner])
            ->assertSee('Neues Mandat erbitten')
            ->callAction(TestAction::make('mandatErbitten')->arguments(['schluessel' => $this->mandat]))
            ->assertActionMounted('briefSchreiben');
        $daten = $seite->instance()->mountedActions[0]['data'] ?? [];
        $this->assertSame('Bitte um ein neues SEPA-Lastschriftmandat', $daten['betreff'] ?? null);
        $this->assertStringContainsString("Mandatsreferenz {$referenz} können wir zurzeit nicht nutzen", (string) ($daten['text'] ?? ''));
        $this->assertStringNotContainsString('‹', (string) ($daten['text'] ?? ''), 'keine Lücken übrig');
        $this->assertSame(['SEPA-Lastschriftmandat.pdf'], array_values((array) ($daten['anhang_dateinamen'] ?? [])));

        $seite->callMountedAction()->assertHasNoActionErrors();
        $n = DB::table('nachricht')->where(['partner_id' => $this->partner, 'zweck' => Mandatsbitten::ZWECK])->sole();
        $this->assertSame('brief', $n->kanal);
        $this->assertTrue(DB::table('nachricht_ausgang')->where('nachricht_id', $n->id)->exists(), 'liegt im Ausgang');
        $this->assertTrue(DB::table('nachricht_anlage')->where('nachricht_id', $n->id)->exists(), 'Papiervorlage hängt an');
    }

    #[Test]
    public function ohne_dialog_fuer_die_sammelaktion(): void
    {
        $bitte = app(Mandatsbitten::class);
        try {
            $bitte->senden($this->mandat, $this->partner);
            $this->fail('aktives Mandat');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('nicht verfallen oder gesperrt', $e->getMessage());
        }
        app(Mandate::class)->sperren($this->mandat, '2026-11-01', 'Rücklastschrift (Test)');
        $id = $bitte->senden($this->mandat, $this->partner);
        $n = DB::table('nachricht')->where('id', $id)->sole();
        $this->assertSame(['brief', Mandatsbitten::ZWECK], [$n->kanal, $n->zweck]);
        $this->assertStringContainsString('können wir zurzeit nicht nutzen', (string) $n->inhalt_text);
        $this->assertTrue(DB::table('nachricht_ausgang')->where('nachricht_id', $id)->exists(), 'liegt im Ausgang');
        $this->assertTrue(DB::table('nachricht_anlage')->where('nachricht_id', $id)->exists(), 'Papiervorlage hängt an');

        // Erbeten seit der Sperre: ja, im Ausgang; eine Bitte vor dem jetzigen Stand zählt nicht
        // (erzeugt_am setzt die Datenbank, darum der Tag der Datenbank)
        $heute = (string) DB::scalar('select current_date::text');
        $this->assertSame([$this->mandat => ['am' => $heute, 'im_ausgang' => true]], $bitte->erbeten([$this->mandat => '2026-11-01']));
        $this->assertSame([], $bitte->erbeten([$this->mandat => (string) DB::scalar('select (current_date + 1)::text')]));
    }

    #[Test]
    public function der_link_aus_der_vereinbarungsliste_oeffnet_den_dialog(): void
    {
        // Vereinbarungen & Mandate verlinkt den Brief-Dialog mit der Mandatsnummer; Filament öffnet ihn nach dem Laden
        app(Mandate::class)->sperren($this->mandat, '2026-11-01', 'Rücklastschrift (Test)');
        $seite = Livewire::withQueryParams(['partner' => $this->partner, 'action' => 'briefSchreiben', 'actionArguments' => ['zweck' => Mandatsbitten::ZWECK, 'mandat' => $this->mandat]])
            ->test(PartnerAnsicht::class)
            ->call('mountDefaultActions');
        $this->assertSame('briefSchreiben', $seite->instance()->mountedActions[0]['name'] ?? null);
        $this->assertSame('Bitte um ein neues SEPA-Lastschriftmandat', $seite->instance()->mountedActions[0]['data']['betreff'] ?? null);
        $this->assertStringContainsString('können wir zurzeit nicht nutzen', (string) ($seite->instance()->mountedActions[0]['data']['text'] ?? ''));

        // Ein fremdes Mandat setzt nichts ein: Lücken statt Werte
        $seite = Livewire::withQueryParams(['partner' => $this->partner, 'action' => 'briefSchreiben', 'actionArguments' => ['zweck' => Mandatsbitten::ZWECK, 'mandat' => $this->mandat + 999]])
            ->test(PartnerAnsicht::class)->call('mountDefaultActions');
        $this->assertStringContainsString('‹mandatsreferenz›', (string) ($seite->instance()->mountedActions[0]['data']['text'] ?? ''));
    }
}
