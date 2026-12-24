<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Filament\Seiten\PostUndDokumente\Vorlagenliste;
use App\Kommunikation\Anschriftfeld;
use App\Kommunikation\Platzhalter;
use App\Kommunikation\Textsatz;
use App\Kommunikation\Vorlagen;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Vorlagen mit Fassungen, Platzhaltern und Markdown für E-Mail (Fachkonzept 11.3, 5.4.8) */
final class VorlagenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Vorlagen $vorlagen;

    private User $schrift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        $this->vorlagen = app(Vorlagen::class);
        $this->schrift = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($this->schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->schrift);
    }

    private function rundbrief(): int
    {
        return $this->vorlagen->anlegen('rundbrief', 'email', '2026-01-01', 'Rundbrief', 'Neues vom {{verein}}',
            "{{briefanrede}},\n\nwir laden **herzlich** ein.\n\n- Sommerfest\n- Flohmarkt\n\nMitgliedsnummer {{mitgliedsnummer}}");
    }

    #[Test]
    public function fassungen_gelten_ab_ihrem_tag(): void
    {
        $id = $this->rundbrief();
        $this->vorlagen->neueFassung($id, '2026-06-01', 'Rundbrief', 'Sommer beim {{verein}}', "{{briefanrede}},\n\nneu.", 'Sommertext');

        $this->assertSame(1, $this->vorlagen->fassung($id, '2026-05-31')?->version);
        $this->assertSame(2, $this->vorlagen->fassung($id, '2026-06-01')?->version);
        $this->assertNull($this->vorlagen->fassung($id, '2025-12-31'));

        // Noch einmal am selben Tag: die höhere Version gilt
        $this->vorlagen->neueFassung($id, '2026-06-01', 'Rundbrief', 'Sommer', 'noch neuer', 'Tippfehler');
        $this->assertSame(3, $this->vorlagen->fassung($id, '2026-06-01')?->version);
        $this->assertSame([3], array_values(array_map(fn (\stdClass $v): int => (int) $v->version, array_filter($this->vorlagen->liste('2026-06-01'), fn (\stdClass $v): bool => (int) $v->id === $id))));

        $this->expectExceptionMessage('was sich ändert');
        $this->vorlagen->neueFassung($id, '2026-07-01', 'Rundbrief', 'X', 'Y', ' ');
    }

    #[Test]
    public function unbekannte_platzhalter_und_falscher_kanal_werden_abgelehnt(): void
    {
        try {
            $this->vorlagen->anlegen('rundbrief', 'email', '2026-01-01', 'Rundbrief', 'Hallo', 'Hallo {{vornmae}}');
            $this->fail('Tippfehler im Platzhalter');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('{{vornmae}}', $e->getMessage());
        }
        // Platzhalter eines anderen Zwecks gibt es hier nicht, beim eigenen schon
        $this->assertSame(['mandatsreferenz'], Platzhalter::unbekannt('{{mandatsreferenz}} {{name}}', 'rundbrief'));
        $this->assertSame([], Platzhalter::unbekannt('{{mandatsreferenz}} {{iban_gekuerzt}}', 'vorabankuendigung'));

        // Rundbrief nur per E-Mail (Katalog), darum lehnt die Datenbank einen Brief ab
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('nicht vorgesehen');
        Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
        DB::table('vorlage')->insert(['zweck' => 'rundbrief', 'kanal' => 'brief']);
    }

    #[Test]
    public function bedingungen_waehlen_den_text_nach_dem_wert(): void
    {
        // 23.11.2026: Platzhalter liefern nur Werte, den Satz wählt die Vorlage
        $text = "Hallo,\n\n{{#wenn mandatsreferenz}}\nMandat {{mandatsreferenz}}{{#wenn dauerankuendigung}}, jährlich{{/wenn}}.\n{{#sonst}}\nOhne Mandat.\n{{/wenn}}\n\nGruß";

        $this->assertSame("Hallo,\n\nMandat M-1, jährlich.\n\nGruß\n", Textsatz::text($text, ['mandatsreferenz' => 'M-1', 'dauerankuendigung' => 'ja']));
        $this->assertSame("Hallo,\n\nMandat M-1.\n\nGruß\n", Textsatz::text($text, ['mandatsreferenz' => 'M-1', 'dauerankuendigung' => '']));
        $this->assertSame("Hallo,\n\nOhne Mandat.\n\nGruß\n", Textsatz::text($text, ['mandatsreferenz' => ' ']));
        $this->assertStringNotContainsString('{{', Textsatz::html($text, []));
        $this->assertSame('Ab 01.12.', Textsatz::betreff('Ab {{#wenn x}}{{x}}{{#sonst}}sofort{{/wenn}}', ['x' => '01.12.']));

        // Ein Wert mit Marken wirkt nicht als Bedingung: Bedingungen löst Fundus vor dem Einsetzen auf
        $this->assertSame("Name {{#wenn a}}x{{/wenn}}\n", Textsatz::text('Name {{name}}', ['name' => '{{#wenn a}}x{{/wenn}}', 'a' => '']));
    }

    #[Test]
    public function fehlerhafte_bedingungen_werden_beim_speichern_abgelehnt(): void
    {
        foreach ([
            'Hallo {{#wenn mitglied_bis}}bis {{mitglied_bis}}' => 'fehlt noch ein {{/wenn}}',
            'Hallo {{/wenn}}' => 'ohne vorheriges',
            '{{#wenn name}}a{{#sonst}}b{{#sonst}}c{{/wenn}}' => 'Zwei {{#sonst}}',
            'Hallo {{#wen name}}x{{/wenn}}' => 'Unbekannte Marke {{#wen name}}',
            'Hallo {{#wenn mandatsreferenz}}x{{/wenn}}' => '{{mandatsreferenz}}',
        ] as $text => $meldung) {
            try {
                $this->vorlagen->anlegen('rundbrief', 'email', '2026-01-01', 'Rundbrief', 'Hallo', $text);
                $this->fail($text);
            } catch (\DomainException $e) {
                $this->assertStringContainsString($meldung, $e->getMessage(), $text);
            }
        }
        $this->assertSame(['mandatsreferenz'], Platzhalter::verwendet('{{#wenn mandatsreferenz}}x{{/wenn}}', 'begruessung'));
        $this->assertSame(0, DB::table('vorlage')->count());
    }

    #[Test]
    public function werte_werden_nach_dem_markdown_maskiert_eingesetzt(): void
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2000-01-01', ['anrede' => 'Frau', 'titel' => 'Dr.', 'vorname' => 'Anna', 'nachname' => '*Weber* <b>']);
        $werte = app(Platzhalter::class)->werte($partner, '2026-05-04');
        $this->assertSame('Sehr geehrte Frau Dr. *Weber* <b>', $werte['briefanrede']);

        $html = Textsatz::html("{{briefanrede}},\n\n**fett** <script>x</script>", $werte);
        $this->assertStringContainsString('Sehr geehrte Frau Dr. *Weber* &lt;b&gt;', $html, 'Wert wirkt nicht als Markdown oder HTML');
        $this->assertStringContainsString('<strong>fett</strong>', $html);
        $this->assertStringNotContainsString('<script>', $html, 'HTML im Vorlagentext wird maskiert');
        $this->assertStringStartsWith('Sehr geehrte Frau Dr. *Weber* <b>,', Textsatz::text('{{briefanrede}},', $werte));
    }

    #[Test]
    public function anrede_nach_vereinsparameter_und_ohne_anrede(): void
    {
        $verwaltung = app(Partnerverwaltung::class);
        $ben = $verwaltung->personAnlegen('2000-01-01', ['anrede' => 'Herr', 'vorname' => 'Ben', 'nachname' => 'Berg']);
        $kim = $verwaltung->personAnlegen('2000-01-01', ['vorname' => 'Kim', 'nachname' => 'Kurz']);
        $schule = $verwaltung->organisationAnlegen('2000-01-01', ['name' => 'Grundschule Nord']);
        $platzhalter = app(Platzhalter::class);

        $this->assertSame('Sehr geehrter Herr Berg', $platzhalter->werte($ben, '2026-05-04')['briefanrede']);
        $this->assertSame('Guten Tag Kim Kurz', $platzhalter->werte($kim, '2026-05-04')['briefanrede']);
        // Neutrale Anrede „Person“ (Migration anrede_person): wie ohne Anrede, auch im Anschriftfeld keine Anrede
        $alex = $verwaltung->personAnlegen('2000-01-01', ['anrede' => 'Person', 'vorname' => 'Alex', 'nachname' => 'Lang'],
            anschrift: ['strasse' => 'Q 7', 'hausnummer' => '24', 'plz' => '68161', 'ort' => 'Mannheim']);
        $this->assertSame('Guten Tag Alex Lang', $platzhalter->werte($alex, '2026-05-04')['briefanrede']);
        $this->assertSame('Alex Lang', Anschriftfeld::zeilen($alex, (int) DB::table('anschrift')->where('partner_id', $alex)->value('id'), '2026-05-04')[0]);
        // Andere Werte lässt die Datenbank weiterhin nicht zu
        try {
            $verwaltung->personAnlegen('2000-01-01', ['anrede' => 'Divers', 'vorname' => 'X', 'nachname' => 'Y']);
            $this->fail('Unbekannte Anrede muss die Datenbank ablehnen');
        } catch (QueryException $e) {
            $this->assertStringContainsString('personenname_anrede_check', $e->getMessage());
        }
        $this->assertSame('Sehr geehrte Damen und Herren', $platzhalter->werte($schule, '2026-05-04')['briefanrede']);
        $this->assertSame('Grundschule Nord', $platzhalter->werte($schule, '2026-05-04')['name']);

        app(Vereinsparameter::class)->festlegen('kommunikation.anrede_stil', '2026-06-01', 'persönlich', kommentar: 'Test', heute: '2026-05-04');
        $this->assertSame('Lieber Ben Berg', $platzhalter->werte($ben, '2026-06-01')['briefanrede']);
    }

    #[Test]
    public function oberflaeche_anlegen_und_vorschau(): void
    {
        Filament::setCurrentPanel('verwaltung');
        Livewire::withQueryParams(['thema' => Vorlagenliste::ALLE])->test(Vorlagenliste::class)
            ->callAction(TestAction::make('anlegen')->table(), data: [
                'zweck' => 'rundbrief', 'kanal' => 'email', 'gilt_ab' => '2026-05-01', 'bezeichnung' => 'Rundbrief',
                'betreff' => 'Neues vom {{verein}}', 'text' => "{{briefanrede}},\n\n**Sommerfest** am 1. Juli.",
            ])
            ->assertHasNoActionErrors()
            ->assertSee('Rundbrief');

        $id = (int) DB::table('vorlage')->value('id');
        Livewire::withQueryParams(['thema' => Vorlagenliste::ALLE])->test(Vorlagenliste::class)
            ->mountAction(TestAction::make('vorschau')->table($id))
            ->assertActionMounted(TestAction::make('vorschau')->table($id));
        $vorschau = $this->vorlagen->vorschau($id, '2026-05-04');
        $this->assertSame('Sehr geehrte Frau Muster,', strtok($vorschau['text'], "\n"));
        $this->assertStringContainsString('<strong>Sommerfest</strong>', $vorschau['html']);
    }

    /** Vorschau des ungespeicherten Texts im Dialog „Neue Fassung“ und „Vorlage anlegen“ (1.12.2026) */
    #[Test]
    public function vorschau_im_dialog_zeigt_den_ungespeicherten_text(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $id = $this->vorlagen->anlegen('spendendank', Vorlagen::BEIDE, '2026-01-01', 'Dank', 'Danke vom {{verein}}', "{{briefanrede}},\n\nalt.");
        $text = "{{briefanrede}},\n\n**Sommerfest** am 1. Juli.";

        $v = $this->vorlagen->entwurfVorschau('spendendank', 'Sommer beim {{verein}}', $text, '2026-05-04');
        $this->assertSame('Sehr geehrte Frau Muster,', strtok($v['text'], "\n"));
        $this->assertStringContainsString('<strong>Sommerfest</strong>', $v['html']);

        Livewire::withQueryParams(['thema' => Vorlagenliste::ALLE])->test(Vorlagenliste::class)
            ->mountAction(TestAction::make('fassung')->table($id))
            ->setActionData(['text' => $text])
            ->callMountedAction(['vorschau' => 'email'])
            ->assertActionMounted([TestAction::make('fassung')->table($id), TestAction::make('mailAnsicht')]);

        Livewire::withQueryParams(['thema' => Vorlagenliste::ALLE])->test(Vorlagenliste::class)
            ->mountAction(TestAction::make('fassung')->table($id))
            ->setActionData(['text' => $text])
            ->callMountedAction(['vorschau' => 'brief'])
            ->assertActionMounted([TestAction::make('fassung')->table($id), TestAction::make('pdfAnsicht')]);

        // Ein unbekannter Platzhalter wird gemeldet wie beim Speichern, die Vorschau bleibt zu
        Livewire::withQueryParams(['thema' => Vorlagenliste::ALLE])->test(Vorlagenliste::class)
            ->mountAction(TestAction::make('fassung')->table($id))
            ->setActionData(['text' => '{{gibtsnicht}}', 'aenderungsgrund' => 'x'])
            ->callMountedAction(['vorschau' => 'email'])
            ->assertNotified('Unbekannte Platzhalter: {{gibtsnicht}}. Erlaubt sind: '.implode(', ', array_map(fn (string $p): string => '{{'.$p.'}}', array_keys(Platzhalter::fuer('spendendank')))).'.')
            ->assertActionMounted(TestAction::make('fassung')->table($id));

        // Auch beim Anlegen, bevor es die Vorlage gibt
        Livewire::withQueryParams(['thema' => Vorlagenliste::ALLE])->test(Vorlagenliste::class)
            ->mountAction(TestAction::make('anlegen')->table())
            ->setActionData(['zweck' => 'rundbrief', 'kanal' => 'email', 'bezeichnung' => 'Neu', 'betreff' => 'Hallo', 'text' => $text])
            ->callMountedAction(['vorschau' => 'email'])
            ->assertActionMounted([TestAction::make('anlegen')->table(), TestAction::make('mailAnsicht')]);

        $this->assertSame(1, DB::table('vorlage_fassung')->where('vorlage_id', $id)->count(), 'die Vorschau speichert nichts');
        $this->assertSame(1, DB::table('vorlage')->count());
    }
}
