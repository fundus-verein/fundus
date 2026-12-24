<?php

declare(strict_types=1);

namespace Tests\Feature\Regelwerke;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Seiten\Vorstand\Formularfassungsliste;
use App\Filament\Seiten\Vorstand\Regelwerkakte;
use App\Filament\Seiten\Vorstand\Regelwerkgegenueberstellung;
use App\Filament\Seiten\Vorstand\Regelwerkliste;
use App\Filament\Seiten\Vorstand\Regelwerkparameterliste;
use App\Formulare\Anfrageformulare;
use App\Formulare\Formulareingaenge;
use App\Formulare\Formularschutz;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Regelwerke\Formularfassungen;
use App\Regelwerke\Regelwerke;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Beschluesse;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\TextPdf;
use Tests\TestCase;

/** Regelwerke, Fassungen und Formulartexte (Fachkonzept 12.5, I56 bis I61). Daten erfunden. */
final class RegelwerkeTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $vorsitz;

    private Regelwerke $dienst;

    private int $nr = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('dokumente');
        $this->travelTo('2026-05-04 10:00');
        $this->vorsitz = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($this->vorsitz, Rolle::Vorsitz, '2020-01-01');
        $this->actingAs($this->vorsitz);
        $this->dienst = app(Regelwerke::class);
    }

    private function pdf(): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'rw');
        file_put_contents($pfad, "%PDF-1.4\n% Wortlaut ".(++$this->nr)."\n%%EOF\n");

        return app(Dokumente::class)->ablegen($pfad, 'wortlaut'.$this->nr.'.pdf', 'Wortlaut '.$this->nr, Eingangsweg::Upload, '2026-05-04', 'sonstiges');
    }

    /** @param  list<string>  $zeilen */
    private function textPdf(array $zeilen): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'rw');
        file_put_contents($pfad, TextPdf::inhalt($zeilen));

        return app(Dokumente::class)->ablegen($pfad, 'satzung'.(++$this->nr).'.pdf', 'Satzung '.$this->nr, Eingangsweg::Upload, '2026-05-04', 'sonstiges');
    }

    private function beschluss(Gremienart $art, string $am): int
    {
        $gremium = DB::table('gremium')->where('art', $art->value)->value('id') ?? app(Gremien::class)->anlegen($art, '2020-01-01', 'Test '.$art->value, strtoupper(substr($art->value, 0, 2)));

        return app(Beschluesse::class)->erfassen((int) $gremium, $am, 'sitzung', 'Fassung', 'Die Fassung ist beschlossen.');
    }

    /** @return list<string> Stand je Fassung, neueste zuerst */
    private function stand(int $regelwerk, string $tag): array
    {
        return array_map(fn (\stdClass $f): string => (string) $f->stand, $this->dienst->fassungen($regelwerk, $tag));
    }

    private function parameter(string $schluessel, mixed $wert): void
    {
        DB::transaction(function () use ($schluessel, $wert): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Test');
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Test', kommentar: 'Test', heute: '2020-01-01');
        });
    }

    #[Test]
    public function fassungen_schliessen_lueckenlos_an_und_sind_nach_dem_beschluss_fest(): void
    {
        $r = $this->dienst->anlegen('beitragsordnung', 'Beitragsordnung', 'mitgliederversammlung', true);
        $eins = $this->dienst->fassung($r, $this->pdf(), null);
        $this->assertSame(['entwurf'], $this->stand($r, '2026-05-04'));
        $this->dienst->beschliessen($eins, '2020-01-01', null, 'Gründung, TOP 3', '2019-12-01');
        $zwei = $this->dienst->fassung($r, $this->pdf(), 'Beitrag höher');
        try {
            $this->dienst->beschliessen($zwei, '2027-01-01', $this->beschluss(Gremienart::Vorstand, '2026-04-01'), null, null);
            $this->fail('falsches Organ');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Mitgliederversammlung', $e->getMessage());
        }
        $this->dienst->beschliessen($zwei, '2027-01-01', $this->beschluss(Gremienart::Mitgliederversammlung, '2026-04-01'), null, null);
        $this->assertSame(['beschlossen', 'in_kraft'], $this->stand($r, '2026-12-31'));
        $this->assertSame(['in_kraft', 'ausser_kraft'], $this->stand($r, '2027-01-01'));
        $this->get(route('formulare.regelwerke'))->assertOk()->assertSee('gilt ab 01.01.2027');
        $this->get(route('formulare.regelwerk', $zwei))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        Livewire::test(Regelwerkliste::class)->assertOk()->assertSee('Beitragsordnung');
        Livewire::test(Regelwerkakte::class, ['regelwerk' => $r])->assertOk()->assertSee('Gründung, TOP 3');
        $this->expectException(QueryException::class);
        DB::table('regelwerk_fassung')->where('id', $eins)->update(['gilt_ab' => '2021-01-01']);
    }

    #[Test]
    public function die_satzung_gilt_erst_mit_der_eintragung_und_vorgaenge_merken_sich_die_fassung(): void
    {
        $r = $this->dienst->anlegen('satzung', 'Satzung', 'mitgliederversammlung', false);
        $f = $this->dienst->fassung($r, $this->pdf(), null);
        $this->dienst->beschliessen($f, '2026-01-01', $this->beschluss(Gremienart::Mitgliederversammlung, '2025-12-01'), null, null);
        $this->assertSame(['beschlossen'], $this->stand($r, '2026-05-04'));
        $art = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Ordentlich', true, true);
        $person = fn (string $n): int => app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Eva', 'nachname' => $n]);
        $vorher = app(Mitgliederverwaltung::class)->aufnehmen($person('Vorher'), '2026-02-01', $art);
        $this->dienst->eintragen($f, '2026-03-01');
        $this->assertSame(['in_kraft'], $this->stand($r, '2026-03-01'));
        $nachher = app(Mitgliederverwaltung::class)->aufnehmen($person('Nachher'), '2026-04-01', $art);
        $this->assertSame([], $this->dienst->grundlagen('mitgliedschaft_id', $vorher));
        $this->assertSame('Satzung', $this->dienst->grundlagen('mitgliedschaft_id', $nachher)[0]->bezeichnung);
        // Nicht öffentlich
        $this->get(route('formulare.regelwerk', $f))->assertNotFound();
        $this->expectExceptionMessage('gibt es schon');
        $this->dienst->anlegen('satzung', 'Satzung 2', 'mitgliederversammlung', false);
    }

    #[Test]
    public function eine_neue_fassung_bringt_parameter_und_formulare_auf_die_arbeitsliste(): void
    {
        $r = $this->dienst->anlegen('foerderrichtlinie', 'Förderrichtlinie', 'vorstand', true);
        $eins = $this->dienst->fassung($r, $this->pdf(), null);
        $this->dienst->beschliessen($eins, '2026-01-01', $this->beschluss(Gremienart::Vorstand, '2025-12-01'), null, null);
        $this->dienst->parameterPruefen($eins, 'foerderung.jahresvolumen', '§ 2');
        $formulare = app(Formularfassungen::class);
        $formulare->freigeben($formulare->anlegen('foerderantrag', 'Nach der Richtlinie', null, [$eins]), '2026-05-04');
        $this->assertSame([], $this->dienst->parameterZuPruefen('2026-05-04'));
        $this->assertSame(0, $formulare->zuPruefen('2026-05-04'));

        $zwei = $this->dienst->fassung($r, $this->pdf(), null);
        $this->dienst->beschliessen($zwei, '2026-05-01', $this->beschluss(Gremienart::Vorstand, '2026-04-01'), null, null);
        $this->assertSame('§ 2', $this->dienst->parameterZuPruefen('2026-05-04')[0]->fundstelle);
        $this->assertSame(1, $formulare->zuPruefen('2026-05-04'));
        Livewire::test(Regelwerkparameterliste::class)->assertOk()->assertSee('§ 2');
        $this->dienst->parameterPruefen($zwei, 'foerderung.jahresvolumen', '§ 3');
        $this->assertSame([], $this->dienst->parameterZuPruefen('2026-05-04'));
    }

    #[Test]
    public function formulartexte_gelten_nach_der_freigabe_und_der_eingang_merkt_sie_sich(): void
    {
        Mail::fake();
        $this->parameter('verein.impressum', 'Verein');
        $this->parameter('verein.datenschutzhinweise', 'Hinweise');
        $this->parameter('formulare.kontakt_aktiv', true);
        $this->parameter('formulare.spende_aktiv', true);
        $formulare = app(Formularfassungen::class);
        $formulare->freigeben($formulare->anlegen('kontakt', 'Schön, dass Sie schreiben.', 'Ich bin einverstanden.', []), '2026-05-04');
        $this->get(route('formulare.kontakt'))->assertSee('Schön, dass Sie schreiben.')->assertSee('Ich bin einverstanden.');
        $stempel = Formularschutz::zeitstempel();
        $this->travel(10)->seconds();
        $eingabe = ['vorname' => 'A', 'nachname' => 'B', 'email' => 'a@example.org', 'titel' => 'T', 'beschreibung' => 'X', 'datenschutz' => '1', Formularschutz::ZEITFELD => $stempel];
        $this->post(route('formulare.kontakt'), $eingabe)->assertSessionHasErrors('erklaerung');
        $this->post(route('formulare.kontakt'), $eingabe + ['erklaerung' => '1'])->assertSessionHasNoErrors();
        $e = DB::table('formulareingang')->where('art', Anfrageformulare::KONTAKT)->first() ?? $this->fail();
        $this->assertSame('1.1', $e->formularfassung);
        $this->assertStringContainsString('einverstanden', (string) $e->angaben);

        // Mit Bankbezug: zweite Person
        $spende = $formulare->anlegen('spende', 'Danke.', null, []);
        $formulare->freigeben($spende, '2026-05-04');
        $this->assertNull($formulare->am('spende', '2026-05-04'));
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse, '2020-01-01');
        $this->actingAs($kasse);
        $formulare->zweiteFreigabe($spende);
        $this->assertSame('1.1', $formulare->kennung('spende', '1', '2026-05-04'));
        Livewire::test(Formularfassungsliste::class)->assertOk()->assertSee('gilt');
        $this->assertTrue(app(Formulareingaenge::class)->offen('spende'));
    }

    #[Test]
    public function gegenueberstellung_alt_neu_fuer_die_einladung(): void
    {
        $r = $this->dienst->anlegen('satzung', 'Satzung', 'mitgliederversammlung', true);
        $eins = $this->dienst->fassung($r, $this->textPdf(['§ 1 Name', 'Der Verein heißt Förderverein.', '§ 5 Vorstand', '(1) Der Vorstand besteht aus drei Personen.']), null);
        $this->dienst->beschliessen($eins, '2020-01-01', null, 'Gründung, TOP 3', '2019-12-01');
        $zwei = $this->dienst->fassung($r, $this->textPdf(['§ 1 Name', 'Der Verein heißt Förderverein.', '§ 5 Vorstand', '(1) Der Vorstand besteht aus fünf Personen.', '(2) Er tagt online.']), 'Vorstand größer');

        $vorige = array_column($this->dienst->fassungen($r, '2026-05-04'), 'vorige_id', 'id');
        $this->assertSame([$zwei => $eins, $eins => null], $vorige, 'Die erste Fassung hat nichts zum Gegenüberstellen');
        Livewire::test(Regelwerkakte::class, ['regelwerk' => $r])->assertTableActionVisible('gegenueberstellen', (string) $zwei)->assertTableActionHidden('gegenueberstellen', (string) $eins);

        $this->get(Regelwerkgegenueberstellung::getUrl(['alt' => $eins, 'neu' => $zwei]))->assertOk()
            ->assertSee('Bisherige Fassung (1)')->assertSee('Neue Fassung (2)')->assertSee('2 Absätze sind geändert.')
            ->assertSee('<del>drei</del>', false)->assertSee('<ins>fünf</ins>', false)->assertSee('<ins>(2) Er tagt online.</ins>', false)
            ->assertSee('Vorstand größer');

        // Eingescannt, ohne Textebene: kein Raten, sondern ein Hinweis
        $drei = $this->dienst->fassung($r, $this->pdf(), null);
        $this->get(Regelwerkgegenueberstellung::getUrl(['alt' => $zwei, 'neu' => $drei]))->assertOk()->assertSee('Fassung 3 hat keine Textebene');

        // Nur Fassungen desselben Regelwerks
        $andere = $this->dienst->anlegen('beitragsordnung', 'Beitragsordnung', 'mitgliederversammlung', true);
        $fremd = $this->dienst->fassung($andere, $this->pdf(), null);
        $this->get(Regelwerkgegenueberstellung::getUrl(['alt' => $eins, 'neu' => $fremd]))->assertNotFound();
    }
}
