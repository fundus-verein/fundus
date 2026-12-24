<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingang\Eingangserkennung;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Einordnung;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Erkennung\Belegerkennung;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Lastschrift\Bankverbindungen;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Vorstand\MitMitgliedern;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Erechnungsbeispiel;
use Tests\Support\MerkendeStapelerkennung;
use Tests\Support\Stapelscan;
use Tests\TestCase;

/** Post & Dokumente › Dokumente › Ansehen: in der Vorschau einordnen und je Art weiterarbeiten (Fachkonzept 11.7) */
final class EinordnenTest extends TestCase
{
    use DatabaseTransactions;
    use MitMitgliedern;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        MerkendeStapelerkennung::einschalten($this->app);
        $this->travelTo('2027-02-10 10:00');
        // Kasse bucht Belege, Schriftführung nimmt Mitglieder auf; beide bearbeiten Dokumente
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Kasse);
        $this->aktiveRolle($user, Rolle::Schriftfuehrung);
        $this->actingAs($user);
        app(Geschaeftsjahre::class)->anlegen(2027);
    }

    private function dokument(string $titel, ?string $art = null, string $inhalt = "%PDF-1.4\n% Test\n%%EOF\n", string $name = 'datei.pdf'): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'dok');
        file_put_contents($pfad, $inhalt);
        try {
            return app(Dokumente::class)->ablegen($pfad, $name, $titel, Eingangsweg::Upload, '2027-02-01', $art);
        } finally {
            unlink($pfad);
        }
    }

    #[Test]
    public function ein_brief_aus_dem_eingang_bekommt_art_titel_und_bezug_in_einem_schritt(): void
    {
        $dokument = $this->dokument('scan0001');
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ole', 'nachname' => 'Einordnetest']);

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($dokument))
            ->assertMountedActionModalSee('Dokumentklasse')
            ->setActionData(['dokumentklasse' => 'vertrag', 'titel' => 'Mietvertrag Lagerraum', 'partner_id' => $partner])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Eingeordnet');

        $zeile = DB::table('dokument')->where('id', $dokument)->sole();
        $this->assertSame('vertrag', $zeile->dokumentklasse);
        $this->assertSame('Mietvertrag Lagerraum', $zeile->titel);
        $this->assertTrue(DB::table('dokument_bezug')->where('dokument_id', $dokument)->where('partner_id', $partner)->exists());
    }

    #[Test]
    public function eine_e_rechnung_wird_mit_den_erkannten_belegfeldern_gleich_zum_beleg(): void
    {
        $dokument = $this->dokument('Rechnung', 'e_rechnung', Erechnungsbeispiel::ubl(), 'rechnung.xml');
        app(Belegerkennung::class)->abarbeiten();

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($dokument))
            ->assertSchemaStateSet(['dokumentklasse' => 'e_rechnung', 'beleg' => true, 'rechnungsnummer' => 'RE-2027-0042', 'betrag' => '119,00',
                'beschreibung' => 'rechnung.xml'])   // Informationen zum Beleg: vorbelegt mit dem Dateinamen (23.11.2026)
            // Die XML lesbar statt des Hinweises „keine Vorschau“ (4.12.2026, B3)
            ->assertMountedActionModalSee(['XRechnung UBL', 'Papierhaus Beispiel GmbH', 'Bastelpapier für das Schulfest', 'Umsatzsteuer', '119,00'])
            ->assertMountedActionModalDontSee('keine Vorschau')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $beleg = DB::table('beleg')->where('dokument_id', $dokument)->sole();
        $this->assertSame('RE-2027-0042', $beleg->rechnungsnummer);
        $this->assertSame('rechnung.xml', $beleg->beschreibung);
        $this->assertSame('uebernommen', DB::table('ki_vorschlag')->value('ergebnis'));
    }

    #[Test]
    public function ohne_haekchen_entsteht_kein_beleg(): void
    {
        $dokument = $this->dokument('Quittung Bäcker');

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($dokument))
            ->setActionData(['dokumentklasse' => 'quittung', 'beleg' => false])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('quittung', DB::table('dokument')->where('id', $dokument)->value('dokumentklasse'));
        $this->assertFalse(DB::table('beleg')->where('dokument_id', $dokument)->exists());
    }

    #[Test]
    public function zum_von_hand_eingegebenen_betrag_laesst_sich_der_passende_umsatz_zuordnen(): void
    {
        // 23.11.2026: Die Auswahl richtet sich nach dem, was im Formular steht, nicht nur nach dem KI-Vorschlag.
        // Hier gibt es gar keinen Vorschlag; früher fehlte das Feld dann ganz
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $kategorie = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Bastelbedarf', Richtung::Ausgabe, Sphaere::Ideell);
        $umsatz = app(Kontoumsaetze::class)->erfassen($giro, '2027-01-21', '-12.50', ['gegenpartei_name' => 'Bäckerei Beispiel']);
        $dokument = $this->dokument('Quittung Bäcker');

        $test = Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($dokument))
            ->setActionData(['dokumentklasse' => 'quittung', 'beleg' => true, 'belegdatum' => '2027-01-20', 'aussteller' => 'Bäckerei Beispiel'])
            ->assertMountedActionModalSee('Kein passender Kontoumsatz zu Betrag und Datum')
            ->setActionData(['betrag' => '12,50'])
            ->assertMountedActionModalSee('Bäckerei Beispiel')
            ->assertMountedActionModalDontSee('Kein passender Kontoumsatz zu Betrag und Datum')
            ->setActionData(['umsatz_id' => $umsatz]);

        // Ein falscher Betrag nimmt die Auswahl wieder heraus; korrigiert steht der Umsatz wieder zur Wahl
        $test->setActionData(['betrag' => '13,00'])->assertSchemaStateSet(['umsatz_id' => null])
            ->setActionData(['betrag' => '12,50', 'umsatz_id' => $umsatz, 'kategorie_id' => $kategorie])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $beleg = (int) DB::table('beleg')->where('dokument_id', $dokument)->value('id');
        $buchung = (int) DB::table('buchung_kontoumsatz_gueltig')->where('kontoumsatz_id', $umsatz)->value('buchung_id');
        $this->assertTrue(DB::table('belegverknuepfung')->where(['beleg_id' => $beleg, 'buchung_id' => $buchung])->exists());
    }

    #[Test]
    public function speichern_und_weiter_oeffnet_das_naechste_offene_dokument(): void
    {
        $erstes = $this->dokument('Erstes', inhalt: "%PDF-1.4\n% 1\n");
        $zweites = $this->dokument('Zweites', inhalt: "%PDF-1.4\n% 2\n");

        $liste = Livewire::test(Dokumentliste::class, ['activeTab' => 'eingang']);
        // Die Liste beginnt mit dem neuesten; danach kommt das andere
        $oben = DB::table('dokument')->whereIn('id', [$erstes, $zweites])->orderByDesc('id')->value('id');
        $danach = $oben === $erstes ? $zweites : $erstes;
        $liste->mountAction(TestAction::make('ansehen')->table($oben))
            ->setActionData(['dokumentklasse' => 'protokoll'])
            ->callMountedAction(['weiter' => true])
            ->assertHasNoActionErrors()
            ->assertActionMounted(TestAction::make('ansehen')->table($danach));

        // Beim letzten offenen geht der Dialog zu und sagt es
        $liste->setActionData(['dokumentklasse' => 'protokoll'])
            ->callMountedAction(['weiter' => true])
            ->assertNotified('Keine weiteren offenen Dokumente in dieser Liste');
    }

    #[Test]
    public function eine_beitrittserklaerung_fuehrt_weiter_in_die_aufnahmemaske(): void
    {
        $dokument = $this->dokument('Beitritt Papier');

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($dokument))
            ->setActionData(['dokumentklasse' => 'beitrittserklaerung'])
            ->assertMountedActionModalSee('öffnet sich die Aufnahmemaske')
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertActionMounted(TestAction::make('alsMitglied')->table($dokument));
    }

    /**
     * Kündigung eines Mitglieds: Der Dialog erfasst sie selbst, mit dem Eingangsdatum des Schreibens und Austritt zum Ende des
     * Geschäftsjahres, ohne Seitenpanel (9.12.2026; vorher weiter zu „Kündigung erfassen“, 28.11.2026)
     */
    #[Test]
    public function eine_kuendigung_wird_im_dialog_gleich_erfasst(): void
    {
        $anna = $this->mitgliedAnlegen('Anna', 'Albers');
        $mitgliedschaft = (int) DB::table('mitgliedschaft')->where('partner_id', $anna)->value('id');
        $dokument = $this->dokument('Kündigung Albers');

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($dokument))
            ->setActionData(['dokumentklasse' => 'kuendigung', 'partner_id' => $anna])
            ->assertSchemaStateSet(['eingang_am' => '2027-02-01', 'zeitpunkt' => 'gj', 'folgen' => true])
            ->assertMountedActionModalSee('Zum Ende des Geschäftsjahres: Mitglied bis 31.12.2027')
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotDispatched('fu-partnerpanel');

        $this->assertSame('kuendigung', DB::table('dokument')->where('id', $dokument)->value('dokumentklasse'));
        $status = DB::table('mitgliedschaft_status')->where('mitgliedschaft_id', $mitgliedschaft)->where('status', 'beendet')->sole();
        $this->assertSame(['2028-01-01', '2027-02-01', 'kuendigung', 'Kündigung Albers'],
            [substr((string) $status->gueltig, 1, 10), (string) $status->eingang_am, $status->beendigungsgrund, $status->bezug]);
    }

    /**
     * Stammdatenänderung mit „Betrifft“: der Partner öffnet sich im Seitenpanel (W3). Bei „Speichern und weiter“ kommt nach dem
     * Schließen des Panels das nächste offene Dokument (5.12.2026).
     */
    #[Test]
    public function eine_stammdatenaenderung_oeffnet_den_partner_im_seitenpanel_und_danach_das_naechste_dokument(): void
    {
        $anna = $this->mitgliedAnlegen('Anna', 'Albers');
        // Die Liste beginnt mit dem neuesten: erst die Stammdatenänderung, danach das ältere offene
        $naechstes = $this->dokument('Noch offen', inhalt: "%PDF-1.4\n% 1\n");
        $dokument = $this->dokument('Neue Anschrift Albers', inhalt: "%PDF-1.4\n% 2\n");

        Livewire::test(Dokumentliste::class, ['activeTab' => 'eingang'])
            ->mountAction(TestAction::make('ansehen')->table($dokument))
            ->setActionData(['dokumentklasse' => 'stammdatenaenderung', 'partner_id' => $anna])
            ->assertMountedActionModalSee('rechts im Seitenpanel')
            ->callMountedAction(['weiter' => true])
            ->assertHasNoActionErrors()
            ->assertDispatched('fu-partnerpanel', url: PartnerAnsicht::getUrl(['partner' => $anna, 'reiter' => 'uebersicht']), ablauf: false)
            ->assertSet('nachPartnerpanel', $naechstes)
            ->dispatch('partnerpanel-geschlossen')
            ->assertActionMounted(TestAction::make('ansehen')->table($naechstes));
    }

    /** Papier-Mandat mit „Betrifft“: Speichern führt zu „SEPA-Mandat erfassen“, vorbelegt; das Mandat verweist aufs Dokument */
    #[Test]
    public function ein_papier_mandat_fuehrt_weiter_zu_mandat_erfassen(): void
    {
        $ben = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ben', 'nachname' => 'Brandt']);
        $konto = app(Bankverbindungen::class)->anlegen($ben, '2020-01-01', null, 'DE89370400440532013000');
        $dokument = $this->dokument('Mandat Brandt');
        $ziel = PartnerAnsicht::getUrl(['partner' => $ben, 'action' => 'mandatErteilen', 'actionArguments' => ['dokument' => $dokument]]);

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($dokument))
            ->setActionData(['dokumentklasse' => 'sepa_mandat', 'partner_id' => $ben])
            ->assertMountedActionModalSee('SEPA-Mandat erfassen')
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNoRedirect()
            ->assertDispatched('fu-partnerpanel', url: $ziel, ablauf: true);
        $this->assertSame($ziel, Dokumentliste::mandatErfassenUrl($dokument));

        Livewire::withQueryParams(['partner' => $ben, 'action' => 'mandatErteilen', 'actionArguments' => ['dokument' => $dokument]])
            ->test(PartnerAnsicht::class)->call('mountDefaultActions')
            ->assertSet('mountedActions.0.name', 'mandatErteilen')
            ->assertSchemaStateSet(['erteilt_am' => '2027-02-01', 'bankverbindung' => $konto, 'erteilungsweg' => 'papier'])
            ->setActionData(['fassung' => 'Lastschriftmandat 01/2027', 'bestaetigen' => false])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame($dokument, (int) DB::table('sepa_mandat')->where('partner_id', $ben)->value('dokument_id'));
        $this->assertNull(Dokumentliste::mandatErfassenUrl($dokument), 'einmal reicht');

        // Ein fremdes Dokument im Argument verknüpft nichts
        $fremd = $this->dokument('Mandat von jemand anderem', 'sepa_mandat');
        Livewire::withQueryParams(['partner' => $ben, 'action' => 'mandatErteilen', 'actionArguments' => ['dokument' => $fremd]])
            ->test(PartnerAnsicht::class)->call('mountDefaultActions')
            ->assertSchemaStateSet(['erteilt_am' => '2027-02-10']);
    }

    #[Test]
    public function eine_gesetzte_art_laesst_sich_ohne_begruendung_aendern(): void
    {
        // 23.11.2026: die Art jederzeit ändern, ohne Begründung. Eine Rechnung ohne Beleg ist noch offen
        // und lässt sich darum im Dialog umordnen
        $rechnung = $this->dokument('Rechnung?', 'rechnung', "%PDF-1.4\n% R\n");
        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($rechnung))
            ->assertMountedActionModalDontSee('Begründung')
            ->setActionData(['dokumentklasse' => 'protokoll'])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame('protokoll', DB::table('dokument')->where('id', $rechnung)->value('dokumentklasse'));

        // Auch über „Klassifizieren“ in der Liste, ohne Feld für eine Begründung
        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('klassifizieren')->table($rechnung))
            ->assertMountedActionModalDontSee('Begründung')
            ->setActionData(['dokumentklasse' => 'rechnung'])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame('rechnung', DB::table('dokument')->where('id', $rechnung)->value('dokumentklasse'));
    }

    #[Test]
    public function erledigte_dokumente_zeigt_der_dialog_nur_an(): void
    {
        $protokoll = $this->dokument('Vorstandsprotokoll', 'protokoll');

        Livewire::test(Dokumentliste::class)->filterTable('erledigt', '')
            ->mountAction(TestAction::make('ansehen')->table($protokoll))
            ->assertMountedActionModalSee(['Versionen', 'Prüfsumme'])
            ->assertMountedActionModalDontSee('Dokumentklasse');
    }

    /**
     * ←/→ bzw. ‹ › in der reinen Ansicht (28.11.2026, T1). Die Knöpfe unten gehören danach zum neuen Dokument:
     * Filament merkt sich die Fußknöpfe samt Datensatz, Blaettern baut die Tabelle darum neu.
     */
    #[Test]
    public function die_reine_ansicht_blaettert_und_ihre_knoepfe_meinen_das_neue_dokument(): void
    {
        $erstes = $this->dokument('Protokoll Januar', 'protokoll');
        $zweites = $this->dokument('Protokoll Februar', 'protokoll');
        $version = fn (int $id): int => (int) DB::table('dokument_version')->where('dokument_id', $id)->max('id');

        // Gleiches Eingangsdatum: neueste zuerst nach Nummer
        Livewire::test(Dokumentliste::class, ['activeTab' => 'alle'])->filterTable('erledigt', '')
            ->assertActionDisabled([TestAction::make('ansehen')->table($zweites), TestAction::make('vorige')])
            ->callAction([TestAction::make('ansehen')->table($zweites), TestAction::make('naechste')])
            ->assertActionMounted(TestAction::make('ansehen')->table($erstes))
            // Derselbe Stand wie in der Antwort aufs Blättern: der Knopf „Herunterladen“ des geöffneten Fensters
            ->tap(fn ($test) => $this->assertSame(Dokumentliste::dateiadresse($version($erstes), true),
                $test->instance()->getMountedAction()?->getModalAction('herunterladen')?->getUrl()));

        // Beim Einordnen nicht: Blättern verwürfe die Eingaben
        $neu = $this->dokument('scan0002');
        Livewire::test(Dokumentliste::class, ['activeTab' => 'eingang'])
            ->mountAction(TestAction::make('ansehen')->table($neu))
            ->assertActionDoesNotExist([TestAction::make('ansehen')->table($neu), TestAction::make('naechste')]);
    }

    #[Test]
    public function ein_stapel_mit_mehreren_schriftstuecken_geht_zum_teilen(): void
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'stapel');
        Stapelscan::schreiben([
            ['titel' => 'Beitrittserklärung', 'zeilen' => 8],
            ['titel' => 'Austrittserklärung', 'zeilen' => 8],
        ], $pfad);
        try {
            $dokument = app(Dokumente::class)->ablegen($pfad, 'scan.pdf', 'Scan Elternabend', Eingangsweg::Scan, '2027-02-01');
        } finally {
            unlink($pfad);
        }
        $version = (int) DB::table('dokument_version')->where('dokument_id', $dokument)->value('id');
        app(Eingangserkennung::class)->erkennen($version);

        $this->assertTrue(app(Einordnung::class)->mussGeteiltWerden($version));
        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($dokument))
            ->assertMountedActionModalDontSee('Dokumentklasse')
            ->assertMountedActionModalSee('In „Eingang bearbeiten“ teilen');
        $this->expectException(\DomainException::class);
        app(Einordnung::class)->einordnen($dokument, 'beitrittserklaerung');
    }

    #[Test]
    public function ein_einzelnes_gelesenes_schriftstueck_uebernimmt_den_vorschlag_und_schliesst_die_analyse_ab(): void
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'scan');
        Stapelscan::schreiben([['titel' => 'Austrittserklärung', 'zeilen' => 8]], $pfad);
        try {
            $dokument = app(Dokumente::class)->ablegen($pfad, 'scan.pdf', 'Scan', Eingangsweg::Scan, '2027-02-01');
        } finally {
            unlink($pfad);
        }
        $version = (int) DB::table('dokument_version')->where('dokument_id', $dokument)->value('id');
        app(Eingangserkennung::class)->erkennen($version);

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($dokument))
            ->assertSchemaStateSet(['dokumentklasse' => 'kuendigung'])
            ->assertMountedActionModalSee('am Titel erkannt')
            // Eine Seite lässt sich nicht teilen
            ->assertMountedActionModalDontSee('In „Eingang bearbeiten“ teilen')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('kuendigung', DB::table('dokument')->where('id', $dokument)->value('dokumentklasse'));
        $this->assertNotNull(DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('uebernommen_am'));
    }

    #[Test]
    public function eine_mehrseitige_pdf_mit_einem_schriftstueck_laesst_sich_einordnen_oder_teilen(): void
    {
        // 24.11.2026 („PDF visuell auftrennen“): Teilen auch dann anbieten, wenn die Erkennung nichts trennt
        $pfad = (string) tempnam(sys_get_temp_dir(), 'scan');
        Stapelscan::schreiben([['titel' => 'Austrittserklärung', 'zeilen' => 8], ['zeilen' => 6]], $pfad);
        try {
            $dokument = app(Dokumente::class)->ablegen($pfad, 'scan.pdf', 'Scan', Eingangsweg::Scan, '2027-02-01');
        } finally {
            unlink($pfad);
        }
        $version = (int) DB::table('dokument_version')->where('dokument_id', $dokument)->value('id');
        app(Eingangserkennung::class)->erkennen($version);

        $this->assertFalse(app(Einordnung::class)->mussGeteiltWerden($version));
        $this->assertTrue(app(Einordnung::class)->teilbar($version));
        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($dokument))
            ->assertMountedActionModalSee(['Dokumentklasse', 'In „Eingang bearbeiten“ teilen']);
    }
}
