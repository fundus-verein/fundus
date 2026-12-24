<?php

declare(strict_types=1);

namespace Tests\Feature\Adressen;

use App\Filament\Rueckmeldung;
use App\Filament\Seiten\Mitglieder\Adressabgleichliste;
use App\Models\Adressabgleichergebnis;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Mitglieder › Adressabgleich: Lauf mit Fortschritt, Klärungsliste, Übernehmen, So lassen (18.7) */
final class AdressabgleichOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitAdressverzeichnis;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->adressverzeichnisEinschalten();
        $this->verzeichnis([['68161', 'Mannheim', 'Innenstadt', 'Q 7', '']]);
        $v = app(Partnerverwaltung::class);
        $v->personAnlegen('2026-01-01', ['vorname' => 'Eva', 'nachname' => 'Quadrat'],
            anschrift: ['strasse' => 'Q7', 'hausnummer' => '24', 'plz' => '68159', 'ort' => 'Mannheim']);
        $v->personAnlegen('2026-01-01', ['vorname' => 'Udo', 'nachname' => 'Richtig'],
            anschrift: ['strasse' => 'Q 7', 'hausnummer' => '1', 'plz' => '68161', 'ort' => 'Mannheim']);
    }

    #[Test]
    public function abgleich_starten_klaeren_und_uebernehmen(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);

        $seite = Livewire::test(Adressabgleichliste::class)
            ->assertSee('Noch kein Abgleich')
            ->callAction(TestAction::make('starten')->table(), ['stichtag' => now()->toDateString()])
            ->assertHasNoActionErrors();
        // Die synchrone Warteschlange (Tests) lässt den Lauf beim Start ganz durchlaufen; die Seite liest nur nach
        $seite->assertNotified('Abgleich läuft im Hintergrund')->call('aktualisieren')->assertSee('Letzter Abgleich');

        $offen = Adressabgleichergebnis::query()->whereNull('entscheidung')->where('ergebnis', 'sicher_abweichend')->get();
        $this->assertCount(1, $offen, 'nur Eva weicht ab, Udo ist bestätigt');
        $seite->assertCanSeeTableRecords($offen)->assertSee('Eva Quadrat')->assertDontSee('Udo Richtig')
            // jetzt falsch: fett rot; im Vorschlag neu: fett blau
            ->assertSeeHtml('<strong class="fu-abgleich-falsch">Q7</strong>')
            ->assertSeeHtml('<strong class="fu-abgleich-falsch">68159</strong>')
            ->assertSeeHtml('<strong class="fu-abgleich-neu">Q 7</strong>')
            ->assertSee('Vorschlag');

        // ohne Rückfrage: ein Klick speichert sofort
        $seite->callAction(TestAction::make('uebernehmen')->table($offen->first()))
            ->assertHasNoActionErrors()
            ->assertNotified('Übernommen');

        $this->assertSame(['Q 7', '68161'], array_values((array) DB::selectOne(
            "select z.strasse, z.plz from anschrift_zustand z join anschrift a on a.id = z.anschrift_id
               join personenname n on n.partner_id = a.partner_id where n.nachname = 'Quadrat' and z.gueltig @> current_date",
        )));
        // Die Zeile bleibt bis zum nächsten Lauf als „übernommen“ stehen, die alte Anschrift durchgestrichen darüber
        $seite->assertCanSeeTableRecords($offen)->assertSee('übernommen')
            ->assertDontSeeHtml('fu-abgleich-falsch')
            ->assertSeeHtml('<del style="opacity: .7;">Q7 24, 68159 Mannheim</del><br />Q 7 24, 68161 Mannheim');
        $this->assertSame('Adressabgleich', DB::scalar(
            "select kommentar from aenderungsprotokoll where tabelle = 'anschrift_zustand' order by lfd_nr desc limit 1"));
    }

    #[Test]
    public function der_regler_aendert_die_vergleichsschaerfe_nur_in_der_ansicht(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $seite = Livewire::test(Adressabgleichliste::class)
            ->callAction(TestAction::make('starten')->table(), ['stichtag' => now()->toDateString()])->call('aktualisieren');
        $eva = Adressabgleichergebnis::query()->whereNull('entscheidung')->where('ergebnis', 'sicher_abweichend')->sole();
        $seite->assertSee('Vergleichsschärfe')->assertSee('sicher abweichend');

        // Schärfer als Evas Treffer: kein Treffer mehr, „nicht gefunden“, und die Sammelübernahme lässt sie aus
        // (2.12.2026: der Regler soll die Schärfe ändern, nicht nur die Beschriftung)
        $seite->set('schaerfe', min(100, $eva->aehnlichkeit + 1))->assertSee('kein Treffer ab dieser Schärfe')
            ->callTableBulkAction('alleUebernehmen', [$eva])->assertNotified('0 übernommen');
        $this->assertNull($eva->fresh()?->entscheidung);
        $this->assertSame('sicher_abweichend', $eva->fresh()?->ergebnis);
        $seite->set('schaerfe', null)->assertSee('sicher abweichend')->assertDontSee('kein Treffer ab dieser Schärfe');
    }

    #[Test]
    public function rueckmeldung_erscheint_beim_naechsten_seitenaufruf(): void
    {
        $konto = $this->anmelden(Rolle::Mitgliederverwaltung);
        Rueckmeldung::fuer($konto->id, 'Adressabgleich fertig', '2 Anschriften geprüft: 1 zu klären, 0 nicht gefunden.',
            Adressabgleichliste::getUrl());

        $this->get(Adressabgleichliste::getUrl())->assertOk();
        Notification::assertNotified('Adressabgleich fertig');

        $this->get(Adressabgleichliste::getUrl())->assertOk();
        Notification::assertNotNotified('Adressabgleich fertig');
    }

    #[Test]
    public function bei_mehreren_vorschlaegen_auswahlmenue(): void
    {
        $this->verzeichnis([['68163', 'Mannheim', 'Lindenhof', 'Q 7', '']]);
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $seite = Livewire::test(Adressabgleichliste::class)
            ->callAction(TestAction::make('starten')->table(), ['stichtag' => now()->toDateString()]);
        $seite->call('aktualisieren');

        $eva = Adressabgleichergebnis::query()->whereNull('entscheidung')->where('ergebnis', 'unsicher')->firstOrFail();
        $seite->assertActionHidden(TestAction::make('uebernehmen')->table($eva))
            ->assertActionVisible(TestAction::make('vorschlag1')->table($eva))
            ->assertActionHasLabel(TestAction::make('vorschlag1')->table($eva), 'Q 7 24, 68163 Mannheim')
            ->assertActionHidden(TestAction::make('vorschlag2')->table($eva))
            ->callAction(TestAction::make('vorschlag1')->table($eva))
            ->assertNotified('Übernommen');

        $this->assertSame('68163', DB::scalar(
            "select z.plz from anschrift_zustand z join anschrift a on a.id = z.anschrift_id
               join personenname n on n.partner_id = a.partner_id where n.nachname = 'Quadrat' and z.gueltig @> current_date"));
    }

    #[Test]
    public function mehrere_auf_einmal_so_lassen(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $seite = Livewire::test(Adressabgleichliste::class)
            ->callAction(TestAction::make('starten')->table(), ['stichtag' => now()->toDateString()]);
        $seite->call('aktualisieren');

        $offen = Adressabgleichergebnis::query()->whereNull('entscheidung')->where('ergebnis', 'sicher_abweichend')->get();
        $seite->callTableBulkAction('alleSoLassen', $offen)->assertNotified('1 gemerkt');
        $this->assertSame('so_lassen', Adressabgleichergebnis::query()->find($offen->first()?->id)?->entscheidung);
    }

    #[Test]
    public function neu_beginnen_leert_die_liste(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $seite = Livewire::test(Adressabgleichliste::class)
            ->callAction(TestAction::make('starten')->table(), ['stichtag' => now()->toDateString()]);
        $alt = (int) DB::scalar('select max(id) from adressabgleich_lauf');

        $seite->assertActionHasLabel(TestAction::make('starten')->table(), 'Neu beginnen')
            ->callAction(TestAction::make('starten')->table(), ['stichtag' => now()->toDateString()])
            ->assertHasNoActionErrors();

        $neu = (int) DB::scalar('select max(id) from adressabgleich_lauf');
        $this->assertGreaterThan($alt, $neu);
        $this->assertNotNull(DB::scalar('select abgeschlossen_am from adressabgleich_lauf where id = ?', [$alt]));
        $this->assertGreaterThan(0, (int) DB::scalar('select count(*) from adressabgleich_ergebnis where adressabgleich_lauf_id = ?', [$alt]),
            'der alte Lauf bleibt gespeichert');
        $seite->assertCanNotSeeTableRecords(Adressabgleichergebnis::query()->where('adressabgleich_lauf_id', $alt)->get());
    }

    #[Test]
    public function ohne_recht_auf_aenderung_nur_lesen(): void
    {
        $this->anmelden(Rolle::Kasse);   // sieht Mitglieder, ändert sie nicht (Rechtematrix 4.3)

        Livewire::test(Adressabgleichliste::class)
            ->assertActionDisabled(TestAction::make('starten')->table());
    }

    #[Test]
    public function ohne_eingeschaltete_adresspruefung_kein_start(): void
    {
        $this->adressverzeichnisEinschalten();   // leert das Verzeichnis
        $this->anmelden(Rolle::Mitgliederverwaltung);

        Livewire::test(Adressabgleichliste::class)
            ->assertSee('Adressverzeichnis ist noch nicht geladen')
            ->assertActionDisabled(TestAction::make('starten')->table());
    }
}
