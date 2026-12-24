<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingang\Eingangserkennung;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Erkennung\Sprachmodell;
use App\Dokumente\Erkennung\Texterkenner;
use App\Dokumente\Stapel\Stapelteilung;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Filament\Seiten\PostUndDokumente\Stapelpruefung;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Erkennung\Belegerkennung;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Erechnungsbeispiel;
use Tests\Support\FesterTexterkenner;
use Tests\Support\MerkendeStapelerkennung;
use Tests\Support\NachgebautesSprachmodell;
use Tests\Support\Stapelscan;
use Tests\TestCase;

/**
 * „Eingang bearbeiten“ (Fachkonzept 11.7, 11.9, 10.6.1; 21.11.2026): Jeder Eingang wird im Hintergrund gelesen,
 * das Sprachmodell gibt Hinweise auf Seitengrenzen und Art, die Maske teilt, ordnet ein und legt mit Beleg ab.
 * Das Sprachmodell und die Texterkennung sind nachgebaut; alle Angaben sind erfunden.
 */
final class EingangTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private NachgebautesSprachmodell $modell;

    /** @var list<array{seite: int, neues_schriftstueck: bool, dokumentklasse: string}> */
    private array $seitenAntwort = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        Filament::setCurrentPanel('verwaltung');
        MerkendeStapelerkennung::einschalten($this->app);
        // Texterkennung nachgebaut: Tesseract liest die Balken der erfundenen Seiten ohnehin nicht
        $this->app->instance(Texterkenner::class, new FesterTexterkenner("Papierhaus Beispiel GmbH\nRechnung RE-2027-0042"));
        $this->travelTo('2027-02-10 10:00');
        app(Vereinsparameter::class)->festlegen('dokumente.ki_eingang', '2027-01-01', true, heute: '2027-01-01');

        $this->modell = new NachgebautesSprachmodell;
        $this->modell->antworter = fn (array $schema): array => isset($schema['properties']['seiten'])
            ? ['seiten' => $this->seitenAntwort]
            : ['aussteller' => 'Papierhaus Beispiel GmbH', 'belegdatum' => '2027-01-15', 'betrag' => '84,50', 'rechnungsnummer' => 'RE-2027-0042',
                'iban' => '', 'zahlungsreferenz' => '', 'kategorie' => ''];
        $this->app->instance(Sprachmodell::class, $this->modell);
    }

    /** @param  list<array{qr?: string, leer?: bool, zeilen?: int}>  $seiten */
    private function scan(array $seiten): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'eingang');
        Stapelscan::schreiben($seiten, $pfad);
        try {
            $dokument = app(Dokumente::class)->ablegen($pfad, 'scan.pdf', 'Scan', Eingangsweg::Scan, '2027-02-09');
        } finally {
            unlink($pfad);
        }

        return (int) DB::table('dokument_version')->where('dokument_id', $dokument)->value('id');
    }

    /** Der Lauf aus dem Zeitplan */
    private function befehl(): void
    {
        $lauf = $this->artisan('fundus:eingang-erkennen');
        $this->assertInstanceOf(PendingCommand::class, $lauf);
        $lauf->assertSuccessful()->run();
    }

    private function xml(string $inhalt): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'xrechnung');
        file_put_contents($pfad, $inhalt);
        try {
            $dokument = app(Dokumente::class)->ablegen($pfad, 'rechnung.xml', 'Rechnung per E-Mail', Eingangsweg::Upload, '2027-02-09');
        } finally {
            unlink($pfad);
        }

        return (int) DB::table('dokument_version')->where('dokument_id', $dokument)->value('id');
    }

    #[Test]
    #[Group('langsam')]
    public function der_hintergrund_liest_einen_neuen_eingang_mit_hinweisen_des_sprachmodells(): void
    {
        $version = $this->scan([['zeilen' => 5], ['zeilen' => 7], ['zeilen' => 4]]);
        $this->seitenAntwort = [
            ['seite' => 1, 'neues_schriftstueck' => true, 'dokumentklasse' => 'rechnung'],
            ['seite' => 2, 'neues_schriftstueck' => false, 'dokumentklasse' => 'rechnung'],
            ['seite' => 3, 'neues_schriftstueck' => true, 'dokumentklasse' => 'kuendigung'],
        ];

        $this->assertSame([$version], app(Eingangserkennung::class)->faellige());
        $this->befehl();

        $this->assertSame('fertig', DB::table('eingangserkennung')->where('dokument_version_id', $version)->value('status'));
        $this->assertSame('Leerseiten + Text + ollama:qwen3:4b', DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('verfahren'));
        $this->assertNull(DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('analysiert_von'), 'Im Hintergrund ist niemand angemeldet.');
        $teile = app(Stapelteilung::class)->teile($version);
        $this->assertSame([[1, 2], [3]], array_map(fn ($t) => $t->seiten, $teile));
        $this->assertSame(['rechnung', 'kuendigung'], array_map(fn ($t) => $t->dokumentklasse, $teile));
        $this->assertSame(['ki', 'ki'], array_map(fn ($t) => $t->artQuelle, $teile));
        // Nur der Anfang jeder Seite geht ans Modell
        $this->assertStringContainsString('=== Seite 3 ===', $this->modell->fragen[0]['text']);

        // Im selben Lauf: Belegfelder für die Rechnung (Seiten 1–2), nicht für die Kündigung
        $vorschlag = app(Belegerkennung::class)->zumTeil($version, [1, 2]);
        $this->assertNotNull($vorschlag);
        $this->assertSame('84.50', $vorschlag['felder']['betrag']);
        $this->assertSame('ki', $vorschlag['quellen']['betrag']);
        $this->assertNull(app(Belegerkennung::class)->zumTeil($version, [3]));

        // Gelesen ist gelesen: nichts mehr fällig
        $this->assertSame([], app(Eingangserkennung::class)->faellige());
        // Und es ist noch nichts angelegt (I35)
        $this->assertSame(1, DB::table('dokument')->count());
    }

    #[Test]
    #[Group('langsam')]
    public function faellt_das_sprachmodell_aus_liest_fundus_spaeter_ohne_es(): void
    {
        $version = $this->scan([['zeilen' => 5], ['zeilen' => 6]]);
        $this->modell->antworter = fn (): array => throw new \RuntimeException('Das Sprachmodell antwortet nicht.');
        $erkennung = app(Eingangserkennung::class);

        $erkennung->erkennen($version);
        $stand = DB::table('eingangserkennung')->where('dokument_version_id', $version)->sole();
        $this->assertSame('fehler', $stand->status);
        $this->assertSame(1, (int) $stand->versuche);
        // Die Seiten stehen schon (mit Titel und Text), fertig ist die Analyse nicht: Aufteilen geht noch nicht
        $this->assertNull(DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('fertig_am'), 'Ohne Antwort ist nichts fertig.');
        $this->assertSame(['text', 'text'], DB::table('stapelanalyse_seite')->where('dokument_version_id', $version)->orderBy('seite')->pluck('lesestand')->all());
        $this->assertSame([], $erkennung->faellige(), 'Der nächste Versuch kommt erst nach 10 Minuten.');

        $this->travel(11)->minutes();
        $this->assertSame([$version], $erkennung->faellige());
        $erkennung->erkennen($version);
        $this->travel(21)->minutes();
        // Dritter Versuch ohne Sprachmodell
        $erkennung->erkennen($version);

        $this->assertSame('fertig', DB::table('eingangserkennung')->where('dokument_version_id', $version)->value('status'));
        $this->assertSame('Leerseiten + Text', DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('verfahren'));
    }

    #[Test]
    public function eine_e_rechnung_als_xml_ist_ein_schriftstueck_mit_art_e_rechnung(): void
    {
        $version = $this->xml(Erechnungsbeispiel::ubl());

        app(Eingangserkennung::class)->erkennen($version);

        $teile = app(Stapelteilung::class)->teile($version);
        $this->assertCount(1, $teile);
        $this->assertSame('e_rechnung', $teile[0]->dokumentklasse);
        $this->assertSame('regel', $teile[0]->artQuelle);
        $this->assertSame('XML', DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('verfahren'));
    }

    #[Test]
    #[Group('langsam')]
    public function von_hand_teilen_und_die_art_waehlen(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $version = $this->scan([['zeilen' => 5], ['zeilen' => 6], ['zeilen' => 7]]);
        $this->seitenAntwort = [
            ['seite' => 1, 'neues_schriftstueck' => true, 'dokumentklasse' => 'unbekannt'],
            ['seite' => 2, 'neues_schriftstueck' => false, 'dokumentklasse' => 'unbekannt'],
            ['seite' => 3, 'neues_schriftstueck' => false, 'dokumentklasse' => 'unbekannt'],
        ];
        app(Eingangserkennung::class)->erkennen($version);

        Livewire::test(Stapelpruefung::class, ['version' => $version])
            ->assertSee('Eingang bearbeiten')
            ->assertSee('KI: gehört zur vorigen Seite')
            // Schere an Seite 3, dann den ersten Teil mit der Auswahl an der Kachel direkt einordnen (26.11.2026)
            ->callAction(TestAction::make('beginn')->table(3))
            ->call('einordnenAnKachel', 1, 'schriftverkehr')
            ->assertHasNoActionErrors();

        $teile = app(Stapelteilung::class)->teile($version);
        $this->assertSame([[1, 2], [3]], array_map(fn ($t) => $t->seiten, $teile));
        $angelegt = app(Stapelteilung::class)->angelegt($version);
        $this->assertSame([1], array_keys($angelegt));
        $this->assertSame('schriftverkehr', DB::table('dokument')->where('id', $angelegt[1])->value('dokumentklasse'));
        $this->assertNull($teile[1]->dokumentklasse, '„unbekannt“ vom Modell ist keine Art.');
    }

    #[Test]
    public function ablegen_legt_dokument_beleg_und_buchung_in_einem_schritt_an(): void
    {
        $this->anmelden(Rolle::Kasse);
        app(Geschaeftsjahre::class)->anlegen(2027);
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $kategorie = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Bastelbedarf', Richtung::Ausgabe, Sphaere::Ideell);
        $umsatz = app(Kontoumsaetze::class)->erfassen($giro, '2027-01-27', '-119.00', [
            'verwendungszweck' => 'RE-2027-0042', 'gegenpartei_name' => 'Papierhaus Beispiel GmbH', 'gegenpartei_iban' => Erechnungsbeispiel::IBAN,
        ]);
        $version = $this->xml(Erechnungsbeispiel::ubl());
        $this->befehl();

        // Ein einziges Schriftstück: „Eingang bearbeiten“ führt zum Einordnen-Dialog (26.11.2026: kein zweiter Dialog)
        $dokumentId = (int) DB::table('dokument_version')->where('id', $version)->value('dokument_id');
        Livewire::test(Stapelpruefung::class, ['version' => $version])
            ->assertActionVisible(TestAction::make('einordnen')->table())
            ->assertActionHidden(TestAction::make('aufteilen')->table());
        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($dokumentId))
            ->assertSchemaStateSet([
                'dokumentklasse' => 'e_rechnung', 'beleg' => true, 'betrag' => '119,00', 'rechnungsnummer' => 'RE-2027-0042',
                'iban' => Erechnungsbeispiel::IBAN, 'umsatz_id' => $umsatz,
            ])
            ->setActionData(['kategorie_id' => $kategorie])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        // Der Eingang selbst ist eingeordnet (keine Kopie), der Beleg zeigt auf ihn und ist gebucht
        $dokument = DB::table('dokument')->sole();
        $this->assertSame('e_rechnung', $dokument->dokumentklasse);
        $beleg = DB::table('beleg')->where('dokument_id', $dokument->id)->sole();
        $this->assertSame('RE-2027-0042', $beleg->rechnungsnummer);
        $buchung = (int) DB::table('buchung_kontoumsatz_gueltig')->where('kontoumsatz_id', $umsatz)->value('buchung_id');
        $this->assertTrue(DB::table('belegverknuepfung')->where(['beleg_id' => $beleg->id, 'buchung_id' => $buchung])->exists());
        $this->assertSame('uebernommen', DB::table('ki_vorschlag')->value('ergebnis'));
        $this->assertNotNull(DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('uebernommen_am'));
    }

    #[Test]
    public function nach_korrigiertem_betrag_steht_der_dazu_passende_umsatz_zur_wahl(): void
    {
        // 23.11.2026: Vorschlag 119 €, richtig sind 100 €. Danach muss der 100-€-Umsatz wählbar sein (10.6.1)
        $this->anmelden(Rolle::Kasse);
        app(Geschaeftsjahre::class)->anlegen(2027);
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $kategorie = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Bastelbedarf', Richtung::Ausgabe, Sphaere::Ideell);
        $zumVorschlag = app(Kontoumsaetze::class)->erfassen($giro, '2027-01-27', '-119.00', ['verwendungszweck' => 'RE-2027-0042']);
        $korrigiert = app(Kontoumsaetze::class)->erfassen($giro, '2027-01-27', '-100.00', [
            'verwendungszweck' => 'RE-2027-0042', 'gegenpartei_name' => 'Papierhaus Beispiel GmbH',
        ]);
        $version = $this->xml(Erechnungsbeispiel::ubl());
        $this->befehl();

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table((int) DB::table('dokument_version')->where('id', $version)->value('dokument_id')))
            ->assertSchemaStateSet(['umsatz_id' => $zumVorschlag])
            // Der gewählte Umsatz passt nicht mehr: Fundus wählt den jetzt passenden
            ->setActionData(['betrag' => '100,00'])
            ->assertSchemaStateSet(['umsatz_id' => $korrigiert])
            ->setActionData(['kategorie_id' => $kategorie])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertNotNull(DB::table('buchung_kontoumsatz_gueltig')->where('kontoumsatz_id', $korrigiert)->value('buchung_id'));
        $this->assertNull(DB::table('buchung_kontoumsatz_gueltig')->where('kontoumsatz_id', $zumVorschlag)->value('buchung_id'));
    }

    #[Test]
    public function ohne_kassenrecht_gibt_es_keinen_beleg(): void
    {
        // Schriftführung und Betriebsprüfung: sieht Rechnungen, bucht aber nicht
        $user = $this->anmelden(Rolle::Schriftfuehrung);
        $this->aktiveRolle($user, Rolle::Betriebspruefung, bezug: '[2027-01-01,2028-01-01)');
        $version = $this->xml(Erechnungsbeispiel::ubl());
        app(Eingangserkennung::class)->erkennen($version);

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table((int) DB::table('dokument_version')->where('id', $version)->value('dokument_id')))
            ->assertSchemaStateSet(['dokumentklasse' => 'e_rechnung'])
            ->assertFormFieldHidden('beleg')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('e_rechnung', DB::table('dokument')->value('dokumentklasse'));
        $this->assertFalse(DB::table('beleg')->exists());
    }

    #[Test]
    public function eine_art_die_man_nicht_sehen_darf_wird_nicht_vorgeschlagen(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $version = $this->xml(Erechnungsbeispiel::ubl());
        app(Eingangserkennung::class)->erkennen($version);

        Livewire::test(Stapelpruefung::class, ['version' => $version])
            ->mountAction(TestAction::make('uebernehmen')->table())
            ->assertSchemaStateSet(['art_1' => null]);
    }
}
