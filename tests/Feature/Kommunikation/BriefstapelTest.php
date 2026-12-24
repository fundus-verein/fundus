<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Filament\Seiten\PostUndDokumente\Aussendungsliste;
use App\Filament\Seiten\PostUndDokumente\Briefstapelliste;
use App\Filament\Seiten\PostUndDokumente\Vorlagenliste;
use App\Gruppen\Gruppen;
use App\Kommunikation\Aussendungen;
use App\Kommunikation\Briefsatz;
use App\Kommunikation\Briefstapel;
use App\Kommunikation\Vorlagen;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Briefe als Momentaufnahme und Briefstapel mit Typst (Fachkonzept 11.5, E-14). Daten erfunden. */
final class BriefstapelTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $schrift;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-05-04 10:00');
        $this->schrift = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($this->schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->schrift);
        app(Vereinsparameter::class)->festlegen('verein.ort', '2026-01-01', 'Mannheim', kommentar: 'Test', heute: '2026-05-04');
    }

    /** @return int ID der (freigegebenen) Aussendung mit zwei Briefen */
    private function aussendungMitBriefen(bool $freigeben = true): int
    {
        $v = app(Vorlagen::class);
        $email = $v->anlegen('einladung_mv', 'email', '2026-01-01', 'Einladung', 'Einladung', 'Hallo');
        $brief = $v->anlegen('einladung_mv', 'brief', '2026-01-01', 'Einladung (Brief)', 'Einladung zur Mitgliederversammlung',
            "{{briefanrede}},\n\nwir laden **herzlich** ein.\n\n1. Bericht\n2. Wahlen\n\nMit freundlichen Grüßen\nDer Vorstand");
        $partner = [];
        foreach ([['Weber', '68159'], ['Berg', '10115']] as [$name, $plz]) {
            $id = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Herr', 'titel' => 'Dr.', 'vorname' => 'Ben', 'nachname' => $name],
                anschrift: ['strasse' => 'Testweg', 'hausnummer' => '1', 'plz' => $plz, 'ort' => 'Teststadt']);
            app(Mitgliederverwaltung::class)->aufnehmen($id, '2020-01-01', app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Art '.$name, true, true));
            $partner[] = $id;
        }
        $gruppe = app(Gruppen::class)->anlegen('Brieftest', '2020-01-01');
        app(Gruppen::class)->aufnehmen($gruppe, $partner, '2020-01-01');
        $id = app(Aussendungen::class)->vorbereiten('einladung_mv', 'MV 2026', ['gruppe' => $gruppe], ['email' => $email, 'brief' => $brief], '2026-05-04', '2026-05-04');
        if ($freigeben) {
            app(Aussendungen::class)->freigeben($id);
        }

        return $id;
    }

    #[Test]
    public function brieftext_wird_zu_daten_und_werte_bleiben_text(): void
    {
        $bloecke = Briefsatz::bloecke("{{briefanrede}},\n\nwir laden **herzlich** ein.\n\n- eins\n- zwei\n\nGruß\nVorstand",
            ['briefanrede' => 'Sehr geehrte Frau *Weber* #strong[x]']);

        $this->assertSame([['text' => 'Sehr geehrte Frau *Weber* #strong[x],']], $bloecke[0]['teile'], 'Wert wirkt nicht als Markdown');
        $this->assertSame([['text' => 'wir laden '], ['text' => 'herzlich', 'fett' => true], ['text' => ' ein.']], $bloecke[1]['teile']);
        $this->assertSame(['art' => 'liste', 'nummeriert' => false, 'start' => 1, 'punkte' => [[['text' => 'eins']], [['text' => 'zwei']]]], $bloecke[2]);
        $this->assertSame([['text' => 'Gruß'], ['umbruch' => true], ['text' => 'Vorstand']], $bloecke[3]['teile']);
    }

    #[Test]
    public function freigabe_haelt_den_brief_als_satzdaten_fest(): void
    {
        $id = $this->aussendungMitBriefen();

        $satz = json_decode((string) DB::table('nachricht')->where(['aussendung_id' => $id, 'kanal' => 'brief'])->orderBy('id')->value('inhalt_satz'), true);
        $this->assertSame(['Herrn Dr. Ben Weber', 'Testweg 1', '68159 Teststadt'], $satz['anschrift']);
        $this->assertSame('Mannheim, 04.05.2026', $satz['datum']);
        $this->assertSame('Einladung zur Mitgliederversammlung', $satz['betreff']);
        $this->assertSame([['text' => 'Sehr geehrter Herr Dr. Weber,']], $satz['bloecke'][0]['teile']);
    }

    #[Test]
    public function stapel_nach_plz_drucken_und_zur_post(): void
    {
        $aussendung = $this->aussendungMitBriefen();
        $stapel = app(Briefstapel::class);
        $this->assertSame(['titel' => 'MV 2026', 'briefe' => 2], app(Briefstapel::class)->offeneQuellen()[$aussendung]);

        $id = $stapel->erstellen($aussendung);
        $pdf = $stapel->datei($id);
        $this->assertStringStartsWith('%PDF-', $pdf);
        // nach PLZ: Berlin (10115) vor Mannheim (68159)
        $this->assertSame(['10115', '68159'], DB::table('briefstapel_brief as b')->join('nachricht as n', 'n.id', '=', 'b.nachricht_id')
            ->where('b.briefstapel_id', $id)->orderBy('b.nr')->selectRaw("n.inhalt_satz->>'plz' as plz")->pluck('plz')->all());
        $this->assertSame([], $stapel->offeneQuellen());

        try {
            $stapel->zurPost($id, '2026-05-04', 170);
            $this->fail('zur Post vor dem Druck');
        } catch (QueryException $e) {
            $this->assertStringContainsString('briefstapel_zur_post_nach_druck', $e->getMessage());
        }
        $stapel->gedruckt($id, '2026-05-04');
        $stapel->zurPost($id, '2026-05-04', 170);
        $this->assertSame(['2026-05-04', '2026-05-04', 170], [$stapel->liste()[0]->gedruckt_am, $stapel->liste()[0]->zur_post_am, $stapel->liste()[0]->porto_cent]);

        // Jeder der beiden Abschlüsse lässt sich nur einmal setzen (Trigger einmal_setzen_gruppen, E-37)
        foreach ([['gedruckt_am' => '2026-05-03'], ['porto_cent' => 180]] as $werte) {
            try {
                DB::transaction(fn () => DB::table('briefstapel')->where('id', $id)->update($werte));
                $this->fail('Ein Abschluss am Briefstapel ließ sich ein zweites Mal setzen');
            } catch (QueryException $e) {
                $this->assertStringContainsString('schon gesetzt', $e->getMessage());
            }
        }

        $this->expectExceptionMessage('keine offenen Briefe');
        $stapel->erstellen($aussendung);
    }

    #[Test]
    public function oberflaeche_stapel_erstellen_und_bestaetigen(): void
    {
        $aussendung = $this->aussendungMitBriefen();
        Filament::setCurrentPanel('verwaltung');
        Livewire::test(Briefstapelliste::class)
            ->assertSee('2 Brief(e) warten')
            ->callAction(TestAction::make('erstellen')->table(), data: ['quelle' => (string) $aussendung])
            ->assertHasNoActionErrors()
            ->assertNotified('Briefstapel erstellt');

        $id = (int) DB::table('briefstapel')->value('id');
        Livewire::test(Briefstapelliste::class)
            ->callAction(TestAction::make('gedruckt')->table((string) $id), data: ['am' => '2026-05-04'])
            ->assertNotified('Als gedruckt vermerkt');
        Livewire::test(Briefstapelliste::class)
            ->callAction(TestAction::make('zurPost')->table((string) $id), data: ['am' => '2026-05-04', 'porto' => '1.70'])
            ->assertHasNoActionErrors();
        $this->assertSame(['2026-05-04', 170], [app(Briefstapel::class)->liste()[0]->zur_post_am, app(Briefstapel::class)->liste()[0]->porto_cent]);
    }

    #[Test]
    public function brief_vorschau_der_vorlage_als_pdf(): void
    {
        $v = app(Vorlagen::class);
        $brief = $v->anlegen('einladung_mv', 'brief', '2026-01-01', 'Einladung (Brief)', 'Einladung', "{{briefanrede}},\n\nwir laden ein.");
        $this->assertStringStartsWith('%PDF-', $v->briefVorschau($brief, '2026-05-04'));

        Filament::setCurrentPanel('verwaltung');
        Livewire::withQueryParams(['thema' => Vorlagenliste::ALLE])->test(Vorlagenliste::class)
            ->assertActionHidden(TestAction::make('vorschau')->table((string) $brief))
            ->callAction(TestAction::make('briefVorschau')->table((string) $brief))
            ->assertActionMounted('pdfAnsicht');
    }

    #[Test]
    public function vorschau_fuer_einen_empfaenger_vor_und_nach_der_freigabe(): void
    {
        $id = $this->aussendungMitBriefen(freigeben: false);
        $partner = (int) DB::table('aussendung_empfaenger')->where(['aussendung_id' => $id, 'kanal' => 'brief'])->orderBy('partner_id')->value('partner_id');

        $vorher = app(Aussendungen::class)->vorschau($id, $partner);
        $this->assertSame('brief', $vorher['kanal']);
        $this->assertSame('Herrn Dr. Ben Weber', $vorher['satz']['anschrift'][0] ?? null);
        $this->assertSame(0, DB::table('nachricht')->where('aussendung_id', $id)->count(), 'Vorschau schreibt nichts');

        Filament::setCurrentPanel('verwaltung');
        Livewire::test(Aussendungsliste::class)
            // Ein Dialog für Mail und Brief (Analyse Dialoge 1.12.2026): „Brief (PDF)“ zeigt den Brief über dem Dialog
            ->callAction(TestAction::make('vorschau')->table((string) $id)->arguments(['brief' => true]), data: ['partner_id' => $partner])
            ->assertActionMounted('pdfAnsicht');

        app(Aussendungen::class)->freigeben($id);
        $this->assertEquals($vorher['satz'], app(Aussendungen::class)->vorschau($id, $partner)['satz'], 'nach der Freigabe die festgehaltene Nachricht');
    }
}
