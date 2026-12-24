<?php

declare(strict_types=1);

namespace Tests\Feature\Vorstand;

use App\Filament\Seiten\Vorstand\Versammlungsakte;
use App\Gruppen\Gruppen;
use App\Kommunikation\Aussendungen;
use App\Kommunikation\Vorlagen;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Aemter;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Vorstand\Versammlungen;
use App\Vorstand\Versammlungsergebnisse;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Beschlussfähigkeit, Wahl, Protokoll (Fachkonzept 14.1). Daten erfunden. */
final class VersammlungsergebnisseTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Versammlungen $mv;

    private Versammlungsergebnisse $erg;

    private int $mitgliedsart;

    private int $versammlung;

    private int $top;

    /** @var array<string, int> Name => Partner */
    private array $leute = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        $this->mv = app(Versammlungen::class);
        $this->erg = app(Versammlungsergebnisse::class);
        $schrift = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($schrift);
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Ordentlich', true, true);
        app(Gremien::class)->anlegen(Gremienart::Mitgliederversammlung, '2020-01-01', 'Mitgliederversammlung', 'M');
        $this->parameter('abstimmung.beschlussfaehigkeit_prozent', 0);
    }

    private function parameter(string $schluessel, mixed $wert): void
    {
        app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Satzung (Test)', kommentar: 'Test', heute: '2020-01-01');
    }

    private function mitglied(string $nachname): int
    {
        $id = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Eva', 'nachname' => $nachname],
            anschrift: ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim'], email: strtolower($nachname).'@example.org');
        app(Mitgliederverwaltung::class)->aufnehmen($id, '2020-01-01', $this->mitgliedsart);

        return $this->leute[$nachname] = $id;
    }

    /**
     * Versammlung am 30.06. mit Tagesordnung, eingeladen, Teilnehmerliste am 30.06. erzeugt.
     *
     * @param  list<string>  $namen  Mitglieder mit Stimme
     */
    private function lauf(array $namen, string $form = 'praesenz'): void
    {
        foreach ($namen as $name) {
            $this->mitglied($name);
        }
        $this->versammlung = $this->mv->anlegen('ordentlich', '2026-06-30', '19:00', 'Aula', $form, $form === 'praesenz' ? null : 'https://meeting.example/x', '2026-06-01');
        $this->top = $this->mv->topHinzufuegen($this->versammlung, 'Satzung');
        $this->mv->topHinzufuegen($this->versammlung, 'Wahlen');

        $vorlagen = app(Vorlagen::class);
        $vorlage = $vorlagen->anlegen('einladung_mv', 'email', '2026-01-01', 'Einladung MV', 'Einladung', "{{briefanrede}},\n\nwir laden ein.");
        $gruppen = app(Gruppen::class);
        $gruppe = $gruppen->anlegen('Kreis', '2020-01-01');
        $gruppen->aufnehmen($gruppe, array_values($this->leute), '2020-01-01');
        $aussendungen = app(Aussendungen::class);
        $aussendung = $aussendungen->vorbereiten('einladung_mv', 'MV 2026', ['gruppe' => $gruppe], ['email' => $vorlage], '2026-05-04', '2026-05-10');
        $aussendungen->freigeben($aussendung);
        $this->mv->einladen($this->versammlung, $aussendung);

        $this->travelTo('2026-06-30 18:30');
        $this->mv->teilnehmerlisteErzeugen($this->versammlung);
    }

    private function da(string $name, string $wie = 'praesenz'): void
    {
        $zeile = (int) DB::table('versammlung_teilnahme')->where(['versammlung_id' => $this->versammlung, 'partner_id' => $this->leute[$name]])->value('id');
        $this->mv->anwesenheitVermerken($zeile, $wie);
    }

    private function dokument(): int
    {
        return (int) Kontextpflicht::testaufbau(fn () => DB::table('dokument')->insertGetId(['titel' => 'Ergebnisprotokoll', 'eingangsweg' => 'Upload', 'eingangsdatum' => '2026-06-30']));
    }

    private function fehler(callable $aufruf): string
    {
        try {
            $aufruf();
        } catch (\DomainException $e) {
            return $e->getMessage();
        }
        $this->fail('Regel nicht gegriffen');
    }

    /** @return array{ja: int, nein: int, enthaltung: int} */
    private static function s(int $ja, int $nein = 0, int $enthaltung = 0): array
    {
        return ['ja' => $ja, 'nein' => $nein, 'enthaltung' => $enthaltung];
    }

    #[Test]
    public function vollmachten_haben_eine_hoechstzahl_und_keine_ketten(): void
    {
        $this->lauf(['Anton', 'Berta', 'Clara', 'Dora', 'Emil']);
        $this->parameter('versammlung.vollmacht_hoechstzahl', 2);
        $a = $this->leute;

        $this->erg->vollmachtErteilen($this->versammlung, $a['Berta'], $a['Anton']);
        $this->erg->vollmachtErteilen($this->versammlung, $a['Clara'], $a['Anton']);
        $this->assertStringContainsString('höchstens 2', $this->fehler(fn () => $this->erg->vollmachtErteilen($this->versammlung, $a['Dora'], $a['Anton'])));
        $this->assertStringContainsString('schon eine Vollmacht', $this->fehler(fn () => $this->erg->vollmachtErteilen($this->versammlung, $a['Berta'], $a['Emil'])));
        $this->assertStringContainsString('nicht weitergeben', $this->fehler(fn () => $this->erg->vollmachtErteilen($this->versammlung, $a['Anton'], $a['Emil'])));
        $this->assertStringContainsString('nicht weitergeben', $this->fehler(fn () => $this->erg->vollmachtErteilen($this->versammlung, $a['Dora'], $a['Berta'])));
        $this->assertStringContainsString('selbst', $this->fehler(fn () => $this->erg->vollmachtErteilen($this->versammlung, $a['Dora'], $a['Dora'])));

        // Ein Gast hat keine Stimme, kann also weder geben noch nehmen
        $gast = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Gast', 'nachname' => 'Gerd']);
        $this->mv->gastHinzufuegen($this->versammlung, $gast, 'Gast');
        $this->assertStringContainsString('nicht als stimmberechtigt', $this->fehler(fn () => $this->erg->vollmachtErteilen($this->versammlung, $gast, $a['Emil'])));
    }

    #[Test]
    public function ohne_hoechstzahl_sind_vollmachten_nicht_zulaessig(): void
    {
        $this->lauf(['Anton', 'Berta']);
        $this->parameter('versammlung.vollmacht_hoechstzahl', 0);

        $this->assertStringContainsString('keine Vollmachten zulässig', $this->fehler(fn () => $this->erg->vollmachtErteilen($this->versammlung, $this->leute['Berta'], $this->leute['Anton'])));
    }

    #[Test]
    public function eine_vollmacht_wirkt_nur_wenn_der_bevollmaechtigte_da_ist_und_der_geber_nicht(): void
    {
        $this->lauf(['Anton', 'Berta', 'Clara']);
        $this->erg->vollmachtErteilen($this->versammlung, $this->leute['Berta'], $this->leute['Anton'], $this->dokument());

        $this->assertSame(['gesamt' => 3, 'anwesend' => 0, 'praesenz' => 0, 'online' => 0, 'vollmachten' => 0], $this->erg->stimmen($this->versammlung));
        $this->da('Anton');
        $this->assertSame(2, $this->erg->stimmen($this->versammlung)['anwesend'], 'Anton stimmt für sich und Berta');
        $this->da('Berta');
        $stimmen = $this->erg->stimmen($this->versammlung);
        $this->assertSame([2, 0], [$stimmen['anwesend'], $stimmen['vollmachten']], 'Kommt Berta selbst, stimmt sie selbst');
        $this->assertFalse($this->erg->vollmachten($this->versammlung)[0]->wirksam);
    }

    #[Test]
    public function ohne_beschlussfaehigkeit_gibt_es_keinen_beschluss(): void
    {
        $this->lauf(['Anton', 'Berta', 'Clara', 'Dora']);
        $this->parameter('abstimmung.beschlussfaehigkeit_prozent', 50);
        $this->da('Anton');

        $ergebnis = $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'Jahresbericht', 'Der Jahresbericht wird genehmigt.', self::s(1), topId: $this->top);

        $this->assertFalse($ergebnis['beschlussfaehig']);
        $this->assertFalse($ergebnis['angenommen']);
        $this->assertNull($ergebnis['beschluss_id']);
        $this->assertSame(0, DB::table('beschluss')->count());

        // Mit Vollmachten für zwei weitere Stimmen sind es 3 von 4: beschlussfähig
        $this->erg->vollmachtErteilen($this->versammlung, $this->leute['Clara'], $this->leute['Anton']);
        $this->erg->vollmachtErteilen($this->versammlung, $this->leute['Dora'], $this->leute['Anton']);
        $zweites = $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'Jahresbericht', 'Der Jahresbericht wird genehmigt.', self::s(3));
        $this->assertTrue($zweites['beschlussfaehig']);
        $this->assertTrue($zweites['angenommen']);
        $this->assertStringContainsString('3 Ja, 0 Nein, 0 Enthaltung bei 3 von 4 Stimmen', $zweites['text']);
    }

    #[Test]
    public function ein_angenommenes_ergebnis_wird_ein_beschluss_der_versammlung_und_bleibt_unveraenderlich(): void
    {
        $this->lauf(['Anton', 'Berta', 'Clara']);
        foreach (['Anton', 'Berta', 'Clara'] as $n) {
            $this->da($n);
        }

        $e = $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'Haushalt', 'Der Haushalt wird beschlossen.', self::s(2, 1), topId: $this->top);

        $this->assertTrue($e['angenommen']);
        $beschluss = DB::table('beschluss')->where('id', $e['beschluss_id'])->first();
        $this->assertNotNull($beschluss);
        $this->assertSame('M-2026-001', $beschluss->nummer);
        $this->assertSame('2026-06-30', $beschluss->gefasst_am);
        $this->assertSame('Der Haushalt wird beschlossen.', $beschluss->wortlaut);
        $liste = $this->erg->ergebnisse($this->versammlung);
        $this->assertSame([1, 'M-2026-001'], [(int) $liste[0]->top_nummer, $liste[0]->beschluss_nummer]);

        $abgelehnt = $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'Beitrag', 'Der Beitrag steigt.', self::s(1, 2));
        $this->assertFalse($abgelehnt['angenommen']);
        $this->assertTrue($abgelehnt['beschlussfaehig']);
        $this->assertNull($abgelehnt['beschluss_id']);

        $this->expectException(QueryException::class);
        DB::table('versammlung_abstimmung')->where('id', $e['id'])->update(['angenommen' => false]);
    }

    #[Test]
    public function die_mehrheitsregel_wird_je_ergebnis_gewaehlt_und_festgehalten(): void
    {
        $this->lauf(['Anton', 'Berta', 'Clara']);
        foreach (['Anton', 'Berta', 'Clara'] as $n) {
            $this->da($n);
        }

        // 2 Ja, 1 Nein: einfache Mehrheit reicht, zwei Drittel von 3 verlangt 2 von 3 (2*3 >= 3*2), aber 2 Ja und 2 Nein nicht
        $this->assertTrue($this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'A', 'A', self::s(2, 1), mehrheit: 'zwei_drittel')['angenommen']);
        $this->assertFalse($this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'B', 'B', self::s(1, 1, 1), mehrheit: 'zwei_drittel')['angenommen']);
        $this->assertFalse($this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'C', 'C', self::s(2, 0, 1), mehrheit: 'alle')['angenommen'], 'Enthaltung zählt wie Nein');
        $this->assertTrue($this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'D', 'D', self::s(3), mehrheit: 'alle')['angenommen']);
        $this->assertSame('zwei_drittel', DB::table('versammlung_abstimmung')->orderBy('id')->value('mehrheit'));
    }

    #[Test]
    public function die_summe_der_stimmen_darf_die_anwesenden_nicht_uebersteigen(): void
    {
        $this->lauf(['Anton', 'Berta', 'Clara']);
        $this->da('Anton');
        $this->da('Berta');

        $this->assertStringContainsString('nur 2 Stimmen anwesend', $this->fehler(fn () => $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'X', 'X', self::s(3))));
        $this->assertStringContainsString('Bitte die Stimmen eintragen', $this->fehler(fn () => $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'X', 'X', self::s(0))));
        $this->assertStringContainsString('keine Online-Teilnahme', $this->fehler(fn () => $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'X', 'X', self::s(1), self::s(1), werkzeugDokumentId: $this->dokument())));
    }

    #[Test]
    public function online_stimmen_kommen_aus_dem_werkzeug_mit_ergebnisprotokoll(): void
    {
        $this->lauf(['Anton', 'Berta', 'Clara', 'Dora'], 'hybrid');
        $this->da('Anton');
        $this->da('Berta');
        $this->da('Clara', 'online');
        $this->da('Dora', 'online');
        $dokument = $this->dokument();

        $this->assertStringContainsString('zuerst in den Vereinsparametern', $this->fehler(fn () => $this->erg->ergebnisErfassen(
            $this->versammlung, 'beschluss', 'X', 'X', self::s(2), self::s(2), werkzeugDokumentId: $dokument)));

        $this->parameter('versammlung.abstimmungswerkzeug', 'Abstimmungsdienst Beispiel');
        $this->assertStringContainsString('Ergebnisprotokoll', $this->fehler(fn () => $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'X', 'X', self::s(2), self::s(2))));
        $this->assertStringContainsString('nur 2 Stimmen online', $this->fehler(fn () => $this->erg->ergebnisErfassen(
            $this->versammlung, 'beschluss', 'X', 'X', self::s(2), self::s(3), werkzeugDokumentId: $dokument)));
        $this->assertStringContainsString('Wahlgeheimnis', $this->fehler(fn () => $this->erg->ergebnisErfassen(
            $this->versammlung, 'beschluss', 'X', 'X', self::s(2), self::s(2), geheim: true, werkzeugDokumentId: $dokument)));

        $e = $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'Haushalt', 'Der Haushalt wird beschlossen.', self::s(2), self::s(1, 1), werkzeugDokumentId: $dokument);
        $this->assertTrue($e['angenommen']);
        $this->assertStringContainsString('3 Ja, 1 Nein', $e['text']);
        $this->assertStringContainsString('davon online: 1 Ja, 1 Nein', $e['text']);

        $this->parameter('versammlung.abstimmungswerkzeug_geheim', true);
        $geheim = $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'Vorstandswahl', 'Geheim', self::s(2), self::s(2), geheim: true, werkzeugDokumentId: $dokument);
        $this->assertTrue($geheim['angenommen']);
    }

    #[Test]
    public function eine_angenommene_wahl_besetzt_das_amt_ab_dem_versammlungstag(): void
    {
        $this->lauf(['Anton', 'Berta', 'Clara']);
        $vorstand = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Vorstand', 'V');
        $amt = app(Aemter::class)->anlegen($vorstand, '2020-01-01', 'Kasse', vertretungsberechtigt: false, reihenfolge: 3);
        foreach (['Anton', 'Berta', 'Clara'] as $n) {
            $this->da($n);
        }

        $abgelehnt = $this->erg->ergebnisErfassen($this->versammlung, 'wahl', '', null, self::s(1, 2),
            wahl: ['amt_id' => $amt, 'kandidat_id' => $this->leute['Clara']]);
        $this->assertFalse($abgelehnt['angenommen']);
        $this->assertNull($abgelehnt['besetzung_id']);

        $gewaehlt = $this->erg->ergebnisErfassen($this->versammlung, 'wahl', '', null, self::s(3), topId: $this->top,
            wahl: ['amt_id' => $amt, 'kandidat_id' => $this->leute['Clara'], 'amtszeit_bis' => '2029-07-01']);
        $this->assertTrue($gewaehlt['angenommen']);
        $besetzung = DB::selectOne('select partner_id, lower(gueltig)::text as ab, amtszeit_bis::text as bis, beschluss_id from amt_besetzung where id = ?', [$gewaehlt['besetzung_id']]);
        $this->assertSame([$this->leute['Clara'], '2026-06-30', '2029-07-01', $gewaehlt['beschluss_id']], [(int) $besetzung->partner_id, $besetzung->ab, $besetzung->bis, (int) $besetzung->beschluss_id]);
        $beschluss = DB::table('beschluss')->where('id', $gewaehlt['beschluss_id'])->first();
        $this->assertNotNull($beschluss);
        $this->assertSame('Eva Clara wird für das Amt „Kasse“ gewählt.', $beschluss->wortlaut);

        // Wer kein Mitglied ist, wird nicht gewählt; nichts bleibt halb gespeichert
        $fremd = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Frank', 'nachname' => 'Fremd']);
        $vorher = DB::table('versammlung_abstimmung')->count();
        $this->assertStringContainsString('Mitglied', $this->fehler(fn () => $this->erg->ergebnisErfassen($this->versammlung, 'wahl', '', null, self::s(3),
            wahl: ['amt_id' => $amt, 'kandidat_id' => $fremd])));
        $this->assertSame($vorher, DB::table('versammlung_abstimmung')->count());
    }

    #[Test]
    public function ergebnisse_gibt_es_am_tag_der_versammlung_und_nicht_nach_dem_abschluss(): void
    {
        $this->lauf(['Anton', 'Berta']);
        $this->da('Anton');
        $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'A', 'A', self::s(1));
        $this->mv->abschliessen($this->versammlung);

        $this->assertStringContainsString('noch nicht abgeschlossen', $this->fehler(fn () => $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'B', 'B', self::s(1))));
        $this->assertStringContainsString('noch nicht abgeschlossen', $this->fehler(fn () => $this->erg->vollmachtErteilen($this->versammlung, $this->leute['Berta'], $this->leute['Anton'])));
        $this->expectException(QueryException::class);
        DB::table('versammlung_abstimmung')->insert(['versammlung_id' => $this->versammlung, 'art' => 'beschluss', 'titel' => 'C', 'wortlaut' => 'C', 'mehrheit' => 'abgegeben',
            'quorum_prozent' => 0, 'stimmen_gesamt' => 2, 'stimmen_anwesend' => 1, 'beschlussfaehig' => true, 'angenommen' => false]);
    }

    #[Test]
    public function das_protokoll_hat_unveraenderliche_fassungen_mit_begruendung(): void
    {
        $this->lauf(['Anton', 'Berta', 'Clara']);
        foreach (['Anton', 'Berta', 'Clara'] as $n) {
            $this->da($n);
        }
        $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'Haushalt', 'Der Haushalt wird beschlossen.', self::s(3), topId: $this->top);

        $entwurf = $this->erg->protokollEntwurf($this->versammlung);
        $this->assertStringContainsString('Protokoll der ordentlichen Mitgliederversammlung am 30.06.2026', $entwurf);
        $this->assertStringContainsString('## TOP 1: Satzung', $entwurf);
        $this->assertStringContainsString('angenommen als Beschluss M-2026-001', $entwurf);
        $this->assertStringContainsString('3 von 3 Stimmen', $entwurf);

        $this->erg->protokollSpeichern($this->versammlung, $entwurf);
        $this->assertStringContainsString('Begründung', $this->fehler(fn () => $this->erg->protokollSpeichern($this->versammlung, $entwurf."\nNachtrag")));
        $this->erg->protokollSpeichern($this->versammlung, $entwurf."\nNachtrag", 'Berichtigung zu TOP 1');

        $letzte = $this->erg->protokoll($this->versammlung);
        $this->assertNotNull($letzte);
        $this->assertSame(2, (int) $letzte->fassung);
        $this->assertCount(2, $this->erg->protokollFassungen($this->versammlung));
        $this->assertStringContainsString('Nachtrag', (string) $letzte->text);

        $this->expectException(QueryException::class);
        DB::table('versammlung_protokoll')->where('versammlung_id', $this->versammlung)->update(['text' => 'anders']);
    }

    #[Test]
    public function ein_protokoll_gibt_es_erst_nach_der_einladung(): void
    {
        $this->travelTo('2026-05-04 10:00');
        $id = $this->mv->anlegen('ordentlich', '2026-06-30', '19:00', 'Aula', 'praesenz', null, '2026-06-01');

        $this->assertStringContainsString('erst, wenn zur Versammlung eingeladen', $this->fehler(fn () => $this->erg->protokollSpeichern($id, 'Text')));
    }

    #[Test]
    public function die_akte_erfasst_vollmacht_ergebnis_und_protokoll(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->lauf(['Anton', 'Berta', 'Clara']);
        $this->da('Anton');
        $this->da('Berta');

        Livewire::test(Versammlungsakte::class, ['versammlung' => $this->versammlung])
            ->assertSee('Vollmachten, Ergebnisse und Protokoll')
            ->callAction(TestAction::make('vollmacht')->table(), [
                'vollmachtgeber_id' => $this->leute['Clara'], 'bevollmaechtigter_id' => $this->leute['Anton'], 'dokument_id' => null,
            ])
            ->assertHasNoActionErrors()
            ->callAction(TestAction::make('ergebnis')->table(), [
                'art' => 'beschluss', 'top_id' => $this->top, 'mehrheit' => 'abgegeben', 'titel' => 'Haushalt', 'wortlaut' => 'Der Haushalt wird beschlossen.',
                'praesenz_ja' => 3, 'praesenz_nein' => 0, 'praesenz_enthaltung' => 0,
            ])
            ->assertHasNoActionErrors()
            ->assertSee('Beschluss M-2026-001')
            ->callAction(TestAction::make('protokoll')->table(), ['text' => 'Protokoll der Versammlung'])
            ->assertHasNoActionErrors()
            ->assertSee('Fassung 1');

        $this->assertSame(1, DB::table('versammlung_vollmacht')->count());
        $this->assertSame('M-2026-001', DB::table('beschluss')->value('nummer'));
    }

    #[Test]
    public function bei_stimmengleichheit_entscheidet_die_versammlungsleitung_nur_wenn_der_verein_es_kennt(): void
    {
        $this->lauf(['Anton', 'Berta', 'Clara', 'Dora']);
        foreach (['Anton', 'Berta', 'Clara', 'Dora'] as $n) {
            $this->da($n);
        }

        // Ohne Vereinsparameter: Gleichstand ist abgelehnt, ein Stichentscheid wird nicht angenommen
        $this->assertFalse($this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'A', 'A', self::s(2, 2))['angenommen']);
        $this->assertStringContainsString('kennt der Verein nicht', $this->fehler(fn () => $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'B', 'B', self::s(2, 2), stichentscheid: 'ja')));

        $this->parameter('versammlung.stichentscheid', true);
        $this->assertTrue($this->erg->stichentscheidErlaubt($this->versammlung));
        $ja = $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'C', 'C', self::s(2, 2), stichentscheid: 'ja');
        $this->assertTrue($ja['angenommen']);
        $this->assertStringContainsString('entschied die Versammlungsleitung mit Ja', $ja['text']);
        $this->assertStringContainsString('Versammlungsleitung mit Ja', (string) DB::table('beschluss')->where('id', $ja['beschluss_id'])->value('ergebnis'));
        $nein = $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'D', 'D', self::s(1, 1, 2), stichentscheid: 'nein');
        $this->assertFalse($nein['angenommen']);

        // Nur bei Gleichstand und einfacher Mehrheit (Satzung § 13 Abs. 3: nicht bei zwei Dritteln)
        $this->assertStringContainsString('nur bei Stimmengleichheit', $this->fehler(fn () => $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'E', 'E', self::s(3, 1), stichentscheid: 'ja')));
        $this->assertStringContainsString('nur bei Stimmengleichheit', $this->fehler(fn () => $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'F', 'F', self::s(2, 2), mehrheit: 'zwei_drittel', stichentscheid: 'ja')));

        // Die Datenbank lässt einen Stichentscheid ohne Gleichstand nicht zu
        $this->expectException(QueryException::class);
        DB::table('versammlung_abstimmung')->insert(['versammlung_id' => $this->versammlung, 'art' => 'beschluss', 'titel' => 'G', 'wortlaut' => 'G', 'mehrheit' => 'abgegeben',
            'quorum_prozent' => 0, 'stimmen_gesamt' => 4, 'stimmen_anwesend' => 4, 'praesenz_ja' => 3, 'praesenz_nein' => 1, 'beschlussfaehig' => true, 'angenommen' => false, 'stichentscheid' => 'nein']);
    }

    #[Test]
    public function ein_falsch_erfasstes_ergebnis_wird_berichtigt_und_bleibt_sichtbar(): void
    {
        $this->lauf(['Anton', 'Berta', 'Clara']);
        foreach (['Anton', 'Berta', 'Clara'] as $n) {
            $this->da($n);
        }
        $alt = $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'Haushalt', 'Der Haushalt wird beschlossen.', self::s(1, 2), topId: $this->top);
        $this->assertFalse($alt['angenommen']);

        $this->assertStringContainsString('Begründung', $this->fehler(fn () => $this->erg->ergebnisBerichtigen($alt['id'], ' ', self::s(2, 1))));
        $this->assertStringContainsString('nur 3 Stimmen anwesend', $this->fehler(fn () => $this->erg->ergebnisBerichtigen($alt['id'], 'verzählt', self::s(3, 1))));

        // abgelehnt → angenommen: Der Beschluss entsteht mit der Berichtigung
        $neu = $this->erg->ergebnisBerichtigen($alt['id'], 'Ja und Nein vertauscht', self::s(2, 1));
        $this->assertTrue($neu['angenommen']);
        $this->assertSame('M-2026-001', DB::table('beschluss')->where('id', $neu['beschluss_id'])->value('nummer'));
        $this->assertStringContainsString('schon berichtigt', $this->fehler(fn () => $this->erg->ergebnisBerichtigen($alt['id'], 'nochmal', self::s(3))));

        // angenommen → angenommen: Beschluss bleibt derselbe
        $zweite = $this->erg->ergebnisBerichtigen($neu['id'], 'Eine Enthaltung übersehen', self::s(2, 0, 1));
        $this->assertSame($neu['beschluss_id'], $zweite['beschluss_id']);
        $this->assertSame(1, DB::table('beschluss')->count());

        // angenommen → abgelehnt: Der Beschluss gilt ab dem Versammlungstag als aufgehoben, Nummer bleibt
        $dritte = $this->erg->ergebnisBerichtigen($zweite['id'], 'Nachzählung: 1 Ja, 2 Nein', self::s(1, 2));
        $this->assertFalse($dritte['angenommen']);
        $this->assertNull($dritte['beschluss_id']);
        $stand = DB::selectOne('select status, vermerk, lower(gueltig)::text as ab from beschluss_zustand where beschluss_id = ?', [$neu['beschluss_id']]);
        $this->assertSame(['aufgehoben', '2026-06-30'], [$stand->status, $stand->ab]);
        $this->assertStringContainsString('Nachzählung', (string) $stand->vermerk);

        // Alle vier Zeilen bleiben, nur die letzte gilt; das Protokoll zeigt die geltende mit Begründung
        $this->assertCount(4, $this->erg->ergebnisse($this->versammlung));
        $geltend = $this->erg->ergebnisse($this->versammlung, auchBerichtigte: false);
        $this->assertSame([$dritte['id']], array_map(fn (\stdClass $e): int => (int) $e->id, $geltend));
        $entwurf = $this->erg->protokollEntwurf($this->versammlung);
        $this->assertStringContainsString('_Berichtigt:_ Nachzählung: 1 Ja, 2 Nein', $entwurf);
        $this->assertSame(1, substr_count($entwurf, 'Antrag: Haushalt'));

        // Eine Berichtigung ändert nie den Antrag
        $this->expectException(QueryException::class);
        DB::table('versammlung_abstimmung')->insert(['versammlung_id' => $this->versammlung, 'art' => 'beschluss', 'titel' => 'Anders', 'wortlaut' => 'Anders',
            'mehrheit' => 'abgegeben', 'quorum_prozent' => 0, 'stimmen_gesamt' => 3, 'stimmen_anwesend' => 3, 'praesenz_ja' => 1,
            'beschlussfaehig' => true, 'angenommen' => false, 'berichtigt_id' => $dritte['id'], 'begruendung' => 'Test', 'top_id' => $this->top]);
    }

    #[Test]
    public function eine_angenommene_wahl_laesst_sich_nicht_als_nicht_gewaehlt_berichtigen(): void
    {
        $this->lauf(['Anton', 'Berta', 'Clara']);
        $vorstand = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Vorstand', 'V');
        $amt = app(Aemter::class)->anlegen($vorstand, '2020-01-01', 'Kasse', vertretungsberechtigt: false, reihenfolge: 3);
        foreach (['Anton', 'Berta', 'Clara'] as $n) {
            $this->da($n);
        }
        $wahl = $this->erg->ergebnisErfassen($this->versammlung, 'wahl', '', null, self::s(3), wahl: ['amt_id' => $amt, 'kandidat_id' => $this->leute['Clara']]);

        // Stimmen berichtigen, Wahl bleibt angenommen: Besetzung bleibt dieselbe
        $neu = $this->erg->ergebnisBerichtigen($wahl['id'], 'eine Enthaltung', self::s(2, 0, 1));
        $this->assertSame($wahl['besetzung_id'], $neu['besetzung_id']);
        $this->assertSame(1, DB::table('amt_besetzung')->count());

        $this->assertStringContainsString('im Amt geführt', $this->fehler(fn () => $this->erg->ergebnisBerichtigen($neu['id'], 'verzählt', self::s(1, 2))));
    }

    #[Test]
    public function das_protokoll_laesst_sich_als_pdf_herunterladen(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->lauf(['Anton', 'Berta']);
        $this->da('Anton');
        $this->assertStringContainsString('noch kein Protokoll', $this->fehler(fn () => $this->erg->protokollPdf($this->versammlung)));
        $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'Haushalt', 'Der Haushalt wird beschlossen.', self::s(1), topId: $this->top);
        $this->erg->protokollSpeichern($this->versammlung, $this->erg->protokollEntwurf($this->versammlung));

        $pdf = $this->erg->protokollPdf($this->versammlung);
        $this->assertSame('protokoll-2026-06-30-fassung-1.pdf', $pdf['name']);
        $this->assertStringStartsWith('%PDF', $pdf['inhalt']);

        Livewire::test(Versammlungsakte::class, ['versammlung' => $this->versammlung])
            ->callAction(TestAction::make('protokollPdf')->table())
            ->assertFileDownloaded('protokoll-2026-06-30-fassung-1.pdf');
    }

    #[Test]
    public function die_akte_berichtigt_ein_ergebnis_mit_stichentscheid(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->parameter('versammlung.stichentscheid', true);
        $this->lauf(['Anton', 'Berta', 'Clara']);
        foreach (['Anton', 'Berta', 'Clara'] as $n) {
            $this->da($n);
        }
        $alt = $this->erg->ergebnisErfassen($this->versammlung, 'beschluss', 'Haushalt', 'Der Haushalt wird beschlossen.', self::s(2, 1), topId: $this->top);

        Livewire::test(Versammlungsakte::class, ['versammlung' => $this->versammlung])
            ->callAction(TestAction::make('berichtigen')->table(), [
                'ergebnis_id' => $alt['id'], 'mehrheit' => 'abgegeben', 'begruendung' => 'Eine Stimme war Nein',
                'praesenz_ja' => 1, 'praesenz_nein' => 1, 'praesenz_enthaltung' => 1, 'stichentscheid' => 'nein',
            ])
            ->assertHasNoActionErrors()
            ->assertSee('Berichtigung: Eine Stimme war Nein')
            ->assertSee('Stichentscheid der Versammlungsleitung: Nein');

        $this->assertSame('aufgehoben', DB::table('beschluss_zustand')->where('beschluss_id', $alt['beschluss_id'])->value('status'));
    }
}
