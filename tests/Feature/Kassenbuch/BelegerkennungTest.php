<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Erkennung\Sprachmodell;
use App\Filament\Seiten\Kassenbuch\Belegliste;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Kassenbuch\Belegabgleich;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Belegzuordnung;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Erkennung\Belegerkennung;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Support\Iban;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Field;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Erechnungsbeispiel;
use Tests\Support\NachgebautesSprachmodell;
use Tests\TestCase;

/**
 * Belegerkennung und Abgleich mit den Kontoumsätzen (Fachkonzept 10.6.1; 21.11.2026: alle drei Stufen, von beiden
 * Seiten, Kategorie aus früheren Buchungen, sonst KI-Vorschlag). Firmen, Nummern und IBANs sind erfunden.
 */
final class BelegerkennungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string ANDERE_IBAN = 'DE02120300000000202051';

    private int $jahr;

    private int $giro;

    private int $papier;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        Filament::setCurrentPanel('verwaltung');
        $this->travelTo('2027-02-10 10:00');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Kasse);
        $this->actingAs($user);

        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $kategorien = app(Buchungskategorien::class);
        $this->papier = $kategorien->mitSphaere('2027-01-01', 'Bastelbedarf', Richtung::Ausgabe, Sphaere::Ideell);
        // Eine zweite Kategorie, damit das Sprachmodell wirklich auswählt
        $kategorien->mitSphaere('2027-01-01', 'Raummiete', Richtung::Ausgabe, Sphaere::Ideell);
    }

    /** @param  array<string, string>  $angaben */
    private function umsatz(string $tag, string $betrag, array $angaben = []): int
    {
        return app(Kontoumsaetze::class)->erfassen($this->giro, $tag, $betrag, $angaben);
    }

    #[Test]
    public function der_passende_umsatz_steht_vorne_und_nennt_seine_gruende(): void
    {
        $passend = $this->umsatz('2027-01-20', '-119.00', [
            'verwendungszweck' => 'Rechnung RE-2027-0042', 'gegenpartei_name' => 'Papierhaus Beispiel GmbH', 'gegenpartei_iban' => Erechnungsbeispiel::IBAN,
        ]);
        $this->umsatz('2027-01-25', '-119.00', ['verwendungszweck' => 'Lastschrift Strom']);
        // Anderer Betrag oder zu spät: nie dabei
        $this->umsatz('2027-01-20', '-118.00', ['verwendungszweck' => 'RE-2027-0042']);
        $this->umsatz('2027-06-30', '-119.00', ['verwendungszweck' => 'RE-2027-0042']);

        $treffer = app(Belegabgleich::class)->umsaetze([
            'betrag' => '119.00', 'belegdatum' => '2027-01-15', 'rechnungsnummer' => 'RE-2027-0042',
            'iban' => Erechnungsbeispiel::IBAN, 'aussteller' => 'Papierhaus Beispiel GmbH',
        ]);

        $this->assertSame($passend, $treffer[0]['id']);
        $this->assertSame(['Rechnungsnummer im Verwendungszweck', 'gleiche IBAN', 'Name passt', 'zeitnah'], $treffer[0]['gruende']);
        $this->assertNull($treffer[0]['buchung_id']);
        $this->assertCount(1, $treffer, 'Der Umsatz ohne Gemeinsamkeit (nur Betrag) fällt weg, wenn ein besserer da ist.');
    }

    #[Test]
    public function doppelte_rechnung_und_geaenderte_iban_werden_gewarnt(): void
    {
        $belege = app(Belege::class);
        $belege->anlegen($this->jahr, 'rechnung', '2027-01-15', 'Papierhaus Beispiel GmbH', '119.00', ablageort: 'Ordner 1',
            rechnungsnummer: 'RE-2027-0042', iban: Erechnungsbeispiel::IBAN);

        $abgleich = app(Belegabgleich::class);
        $doppelt = $abgleich->warnungen(['rechnungsnummer' => 're-2027-0042 ', 'aussteller' => 'Papierhaus Beispiel GmbH', 'iban' => Erechnungsbeispiel::IBAN]);
        $this->assertStringContainsString('Doppelte Rechnung?', implode(' ', $doppelt));

        $neueIban = $abgleich->warnungen(['rechnungsnummer' => 'RE-2027-0050', 'aussteller' => 'Papierhaus Beispiel GmbH', 'iban' => self::ANDERE_IBAN]);
        $this->assertSame(['Geänderte IBAN: An „Papierhaus Beispiel GmbH“ ging bisher Geld an eine andere IBAN. Bitte vor der Zahlung beim Aussteller nachfragen (nicht über die Angaben auf dieser Rechnung).'], $neueIban);

        $this->assertSame([], $abgleich->warnungen(['rechnungsnummer' => 'RE-2027-0051', 'aussteller' => 'Papierhaus Beispiel GmbH', 'iban' => Erechnungsbeispiel::IBAN]));
    }

    #[Test]
    public function die_kategorie_kommt_aus_frueheren_buchungen_derselben_gegenpartei(): void
    {
        $alt = $this->umsatz('2027-01-05', '-40.00', ['gegenpartei_name' => 'Papierhaus Beispiel GmbH', 'gegenpartei_iban' => Erechnungsbeispiel::IBAN]);
        app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-01-05', 'Papier', [$alt], [new Buchungszeile('-40.00', $this->papier, Sphaere::Ideell)]);

        $abgleich = app(Belegabgleich::class);
        $this->assertSame($this->papier, $abgleich->kategorieAusVorgeschichte(Erechnungsbeispiel::IBAN, null, '2027-02-01'));
        $this->assertNull($abgleich->kategorieAusVorgeschichte(self::ANDERE_IBAN, 'Unbekannt', '2027-02-01'));
    }

    #[Test]
    public function zuordnen_bucht_einen_offenen_umsatz_und_verknuepft_den_beleg(): void
    {
        $umsatz = $this->umsatz('2027-01-20', '-119.00', ['verwendungszweck' => 'RE-2027-0042']);
        $beleg = app(Belege::class)->anlegen($this->jahr, 'rechnung', '2027-01-15', 'Papierhaus Beispiel GmbH', '119.00', ablageort: 'Ordner 1',
            rechnungsnummer: 'RE-2027-0042');

        try {
            app(Belegzuordnung::class)->zuordnen($beleg, $umsatz, null);
            $this->fail('Ohne Kategorie darf keine Buchung entstehen.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Kategorie', $e->getMessage());
        }

        $buchung = app(Belegzuordnung::class)->zuordnen($beleg, $umsatz, $this->papier);

        $this->assertSame($buchung, (int) DB::table('buchung_kontoumsatz_gueltig')->where('kontoumsatz_id', $umsatz)->value('buchung_id'));
        $this->assertTrue(DB::table('belegverknuepfung')->where(['beleg_id' => $beleg, 'buchung_id' => $buchung])->exists());
        $this->assertSame($this->papier, (int) DB::table('buchung_zeile')->where('buchung_id', $buchung)->value('buchungskategorie_id'));
    }

    #[Test]
    public function aus_der_belegliste_wird_der_umsatz_zugeordnet(): void
    {
        $umsatz = $this->umsatz('2027-01-20', '-119.00', ['verwendungszweck' => 'Rechnung RE-2027-0042']);
        $beleg = app(Belege::class)->anlegen($this->jahr, 'rechnung', '2027-01-15', 'Papierhaus Beispiel GmbH', '119.00', ablageort: 'Ordner 1',
            rechnungsnummer: 'RE-2027-0042');

        Livewire::test(Belegliste::class)
            ->mountAction(TestAction::make('umsatz')->table($beleg))
            ->assertSchemaStateSet(['umsatz_id' => $umsatz])
            ->setActionData(['kategorie_id' => $this->papier])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Zugeordnet');

        $this->assertTrue(DB::table('belegverknuepfung')->where('beleg_id', $beleg)->exists());
    }

    #[Test]
    public function eine_xrechnung_wird_gelesen_und_das_sprachmodell_schlaegt_die_kategorie_vor(): void
    {
        app(Vereinsparameter::class)->festlegen('dokumente.ki_eingang', '2027-01-01', true, heute: '2027-01-01');
        $modell = new NachgebautesSprachmodell(['aussteller' => '', 'belegdatum' => '', 'betrag' => '', 'rechnungsnummer' => '', 'iban' => '', 'zahlungsreferenz' => '', 'kategorie' => 'Bastelbedarf']);
        $this->app->instance(Sprachmodell::class, $modell);
        $dokument = $this->xml(Erechnungsbeispiel::ubl(), 'e_rechnung');

        $this->assertSame(1, app(Belegerkennung::class)->abarbeiten());

        $vorschlag = app(Belegerkennung::class)->zumDokument($dokument);
        $this->assertNotNull($vorschlag);
        $this->assertSame('fertig', $vorschlag['status']);
        $this->assertSame('RE-2027-0042', $vorschlag['felder']['rechnungsnummer']);
        $this->assertSame('119.00', $vorschlag['felder']['betrag']);
        $this->assertSame('erechnung', $vorschlag['quellen']['iban']);
        $this->assertSame(['id' => $this->papier, 'quelle' => 'ki'], $vorschlag['kategorie']);
        // Das Modell bekam die gelesenen Angaben statt eines Seitenbilds (die Datei hat keine Seiten)
        $this->assertStringContainsString('Bastelpapier', $modell->fragen[0]['text']);
        // Gespeichert ist der Vorschlag im Klartext wie das Bild selbst (E-43)
        $this->assertStringContainsString('RE-2027-0042', (string) DB::table('ki_vorschlag')->value('felder'));

        // „Als Beleg erfassen“ ist vorbelegt; übernommen wie vorgeschlagen
        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('alsBeleg')->table($dokument))
            ->assertSchemaStateSet(['rechnungsnummer' => 'RE-2027-0042', 'iban' => Erechnungsbeispiel::IBAN, 'betrag' => '119,00', 'belegdatum' => '2027-01-15'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $beleg = DB::table('beleg')->where('dokument_id', $dokument)->sole();
        $this->assertSame('RE-2027-0042', $beleg->rechnungsnummer);
        $this->assertSame(Erechnungsbeispiel::IBAN, Iban::entschluesseln($beleg->iban_verschluesselt));
        $this->assertSame(Iban::suchwert(Erechnungsbeispiel::IBAN), $beleg->iban_suchwert);
        $ergebnis = DB::table('ki_vorschlag')->sole();
        $this->assertSame('uebernommen', $ergebnis->ergebnis);
        $this->assertNull($ergebnis->felder);
    }

    #[Test]
    public function die_ki_nennt_ihre_sicherheit_je_feld_und_bekommt_die_struktur_vorgegeben(): void
    {
        // 23.11.2026: genaue JSON-Struktur im Prompt, Sicherheit in Prozent je Feld
        app(Vereinsparameter::class)->festlegen('dokumente.ki_eingang', '2027-01-01', true, heute: '2027-01-01');
        $leer = ['wert' => '', 'sicherheit' => 0];
        $modell = new NachgebautesSprachmodell(['aussteller' => $leer, 'belegdatum' => $leer, 'betrag' => $leer, 'rechnungsnummer' => $leer,
            'iban' => $leer, 'zahlungsreferenz' => ['wert' => 'Kunde 4711', 'sicherheit' => 55], 'kategorie' => ['wert' => 'Bastelbedarf', 'sicherheit' => 92]]);
        $this->app->instance(Sprachmodell::class, $modell);
        $dokument = $this->xml(Erechnungsbeispiel::ubl(), 'e_rechnung');

        app(Belegerkennung::class)->abarbeiten();

        $this->assertStringContainsString('"kategorie": {"wert": "", "sicherheit": 0}', $modell->fragen[0]['anweisung']);
        $this->assertSame(['wert', 'sicherheit'], $modell->fragen[0]['schema']['properties']['betrag']['required']);
        $vorschlag = app(Belegerkennung::class)->zumDokument($dokument);
        $this->assertNotNull($vorschlag);
        // Nur KI-Felder tragen eine Sicherheit; was die E-Rechnung lieferte, nicht
        $this->assertSame(['kategorie' => 92], $vorschlag['sicherheit']);
        $this->assertSame('KI-Vorschlag, 92 % sicher', Belegliste::kategorieQuelle($vorschlag));
    }

    #[Test]
    public function unter_der_schwelle_ist_das_feld_gelb_auch_mit_erlaeuterung(): void
    {
        // Betrag, Rechnungsnummer und IBAN haben ein (i): Das darf die Markierung nicht überschreiben (Vorgabe 80 %)
        $vorschlag = ['felder' => [], 'quellen' => ['betrag' => 'ki', 'rechnungsnummer' => 'ki', 'aussteller' => 'ki'], 'hinweise' => [],
            'sicherheit' => ['betrag' => 64, 'rechnungsnummer' => 95, 'aussteller' => 50]];
        $felder = collect(Belegliste::belegfelder(vorschlag: $vorschlag))
            ->filter(fn ($feld): bool => $feld instanceof Field)->keyBy(fn (Field $feld): string => $feld->getName());
        $feld = function (string $name) use ($felder): Field {
            $gefunden = $felder->get($name);
            $this->assertInstanceOf(Field::class, $gefunden);

            return $gefunden;
        };

        $this->assertSame('warning', $feld('betrag')->getHintColor());
        $this->assertSame('KI-Vorschlag, 64 % sicher', $feld('betrag')->getHint());
        $this->assertSame('warning', $feld('aussteller')->getHintColor());
        $this->assertSame('gray', $feld('rechnungsnummer')->getHintColor(), 'über der Schwelle bleibt das (i) grau');
        $this->assertSame('KI-Vorschlag, 95 % sicher', $feld('rechnungsnummer')->getHint());
    }

    #[Test]
    public function faellt_das_sprachmodell_aus_bleibt_was_die_e_rechnung_liefert(): void
    {
        app(Vereinsparameter::class)->festlegen('dokumente.ki_eingang', '2027-01-01', true, heute: '2027-01-01');
        $this->app->instance(Sprachmodell::class, new NachgebautesSprachmodell(new \RuntimeException('Das Sprachmodell antwortet nicht.')));
        $dokument = $this->xml(Erechnungsbeispiel::cii(), 'e_rechnung');

        app(Belegerkennung::class)->abarbeiten();

        $vorschlag = app(Belegerkennung::class)->zumDokument($dokument);
        $this->assertNotNull($vorschlag);
        $this->assertSame('249.90', $vorschlag['felder']['betrag']);
        $this->assertNull($vorschlag['kategorie']);
        $this->assertContains('Das Sprachmodell hat nicht geantwortet; die übrigen Felder bitte von Hand eintragen.', $vorschlag['hinweise']);
    }

    private function xml(string $inhalt, ?string $art = null): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'xrechnung');
        file_put_contents($pfad, $inhalt);
        try {
            return app(Dokumente::class)->ablegen($pfad, 'rechnung.xml', 'Rechnung', Eingangsweg::Upload, '2027-02-01', $art);
        } finally {
            unlink($pfad);
        }
    }
}
