<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Dokumente\Dokumente;
use App\Filament\Seiten\Kassenbuch\Auszugsvorschau;
use App\Filament\Seiten\Kassenbuch\Geldkontenliste;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoauszuege;
use App\Kassenbuch\Kontoauszug\AuszugUngueltig;
use App\Kassenbuch\Kontoauszug\Camt053;
use App\Kassenbuch\Kontoumsaetze;
use App\Models\Kontoumsatz;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Kontoauszug einlesen (Fachkonzept 10.7, Schritt 1): camt.053 oder camt.052 → Kontoumsätze, ohne Doppelte */
final class KontoauszugImportTest extends TestCase
{
    use DatabaseTransactions;
    use ErfundeneKontoauszuege;
    use MitRollen;

    private Kontoauszuege $auszuege;

    private int $giro;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        $this->auszuege = app(Kontoauszuege::class);
        app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro', iban: 'DE02 1203 0000 0000 2020 51');
    }

    private function datei(string $inhalt, string $endung = 'xml'): string
    {
        $pfad = tempnam(sys_get_temp_dir(), 'test').'.'.$endung;
        file_put_contents($pfad, $inhalt);

        return $pfad;
    }

    /** @return list<array{tag: string, betrag: string, name?: string, iban?: string, zweck?: string, ref?: string}> */
    private static function februar(): array
    {
        return [
            ['tag' => '2027-02-01', 'betrag' => '10.22', 'name' => 'Erika Beispiel', 'iban' => self::MITGLIED_IBAN, 'zweck' => 'Beitrag 2027 Mitglied 1001', 'ref' => 'BANK-0001'],
            ['tag' => '2027-02-03', 'betrag' => '-4.90', 'name' => 'Testbank', 'zweck' => 'Kontoführung', 'ref' => 'BANK-0002'],
            ['tag' => '2027-02-03', 'betrag' => '25.00', 'name' => 'Max Muster', 'zweck' => 'Spende'],   // ohne Bankreferenz
        ];
    }

    #[Test]
    public function liest_umsaetze_ein_und_legt_die_datei_als_kontoauszug_ab(): void
    {
        $pfad = $this->datei(self::camt053(self::februar()));
        $ergebnis = $this->auszuege->einlesen($pfad, 'auszug-februar.xml');

        $this->assertSame(['auszuege' => 1, 'neu' => 3, 'doppelt' => 0], $ergebnis);
        $umsaetze = DB::table('kontoumsatz')->where('geldkonto_id', $this->giro)->orderBy('id')->get();
        $this->assertSame(['10.22', '-4.90', '25.00'], $umsaetze->pluck('betrag')->all());
        $erster = $umsaetze->first();
        $this->assertNotNull($erster);
        $this->assertSame(['2027-02-01', 'Erika Beispiel', self::MITGLIED_IBAN, 'Beitrag 2027 Mitglied 1001', 'BANK-0001', 'Import'],
            [$erster->buchungstag, $erster->gegenpartei_name, Iban::entschluesseln($erster->gegenpartei_iban_verschluesselt), $erster->verwendungszweck, $erster->bankreferenz, $erster->herkunft]);

        $auszug = DB::table('kontoauszug')->sole();
        $this->assertSame(['2027-02-01', '2027-02-03', '100.00', '130.32', '7'], [$auszug->von, $auszug->bis, $auszug->anfangssaldo, $auszug->endsaldo, $auszug->auszugsnummer]);
        $dokument = DB::table('dokument')->where('id', $auszug->dokument_id)->sole();
        $this->assertSame('kontoauszug', $dokument->dokumentklasse);
        $this->assertStringContainsString('Testgiro Nr. 7 01.02.2027–03.02.2027', $dokument->titel);

        // Alle drei stehen auf der Klärungsliste
        $this->assertCount(3, app(Kontoumsaetze::class)->klaerungsliste($this->giro));
    }

    #[Test]
    public function denselben_zeitraum_noch_einmal_einlesen_legt_nichts_doppelt_an(): void
    {
        $this->auszuege->einlesen($this->datei(self::camt053(self::februar())), 'a.xml');

        // Später heruntergeladen: dieselben drei und ein neuer
        $mehr = [...self::februar(), ['tag' => '2027-02-04', 'betrag' => '10.22', 'name' => 'Erika Beispiel', 'ref' => 'BANK-0003']];
        $vorschau = $this->auszuege->vorschau($this->datei(self::camt053($mehr, kennung: 'AUSZUG-2')), 'b.xml');
        $this->assertCount(1, $vorschau);
        $this->assertSame([3, 1, []], [$vorschau[0]->doppelt, count($vorschau[0]->neu), $vorschau[0]->fehler]);

        $ergebnis = $this->auszuege->einlesen($this->datei(self::camt053($mehr, kennung: 'AUSZUG-2')), 'b.xml');
        $this->assertSame(['auszuege' => 1, 'neu' => 1, 'doppelt' => 3], $ergebnis);
        $this->assertSame(4, DB::table('kontoumsatz')->where('geldkonto_id', $this->giro)->count());

        // Nichts Neues: kein weiterer Auszug, kein weiteres Dokument
        $ergebnis = $this->auszuege->einlesen($this->datei(self::camt053($mehr, kennung: 'AUSZUG-2')), 'b.xml');
        $this->assertSame(['auszuege' => 0, 'neu' => 0, 'doppelt' => 4], $ergebnis);
        $this->assertSame(2, DB::table('kontoauszug')->count());
    }

    #[Test]
    public function gleiche_posten_ohne_referenz_im_selben_auszug_kommen_beide_an(): void
    {
        $zweimal = [
            ['tag' => '2027-02-05', 'betrag' => '5.00', 'name' => 'Max Muster', 'zweck' => 'Kuchenverkauf'],
            ['tag' => '2027-02-05', 'betrag' => '5.00', 'name' => 'Max Muster', 'zweck' => 'Kuchenverkauf'],
        ];
        $this->assertSame(2, $this->auszuege->einlesen($this->datei(self::camt053($zweimal)), 'x.xml')['neu']);
        $this->assertSame(0, $this->auszuege->einlesen($this->datei(self::camt053($zweimal)), 'x.xml')['neu']);
    }

    #[Test]
    public function neuere_version_ruecklastschrift_sammelbuchung_und_vorgemerkte_posten(): void
    {
        $posten = [
            // Rücklastschrift: Die Bank lässt das Mitglied als Zahler stehen, obwohl Geld abgeht
            ['tag' => '2027-03-02', 'betrag' => '-13.22', 'name' => 'Erika Beispiel', 'iban' => self::MITGLIED_IBAN, 'zweck' => 'RUECKLASTSCHRIFT', 'ref' => 'R-1', 'rueck' => true],
            // Sammelgutschrift eines Lastschriftlaufs: ein Umsatz, Zweck aus dem Zusatztext der Bank
            ['tag' => '2027-03-01', 'betrag' => '30.66', 'ref' => 'S-1', 'zahlungen' => 3],
            ['tag' => '2027-03-03', 'betrag' => '99.00', 'name' => 'Noch offen', 'status' => 'PDNG'],
        ];
        $vorschau = $this->auszuege->vorschau($this->datei(self::camt053($posten, version: 8)), 'v8.xml');

        $this->assertSame([], $vorschau[0]->fehler);
        $this->assertCount(2, $vorschau[0]->neu);
        [$rueck, $sammel] = $vorschau[0]->neu;
        $this->assertSame(['-13.22', 'Erika Beispiel', self::MITGLIED_IBAN], [$rueck->betrag, $rueck->gegenparteiName, $rueck->gegenparteiIban]);
        $this->assertSame([null, 'SAMMEL-GUTSCHRIFT'], [$sammel->gegenparteiName, $sammel->verwendungszweck]);
        $this->assertContains('1 vorgemerkte Umsätze (noch nicht gebucht) werden nicht übernommen.', $vorschau[0]->hinweise);
    }

    #[Test]
    public function liest_auch_den_umsatzbericht_camt052(): void
    {
        $vorschau = $this->auszuege->vorschau($this->datei(self::camt053(self::februar(), version: 8, bericht: true)), 'bericht.xml');

        $this->assertSame([], $vorschau[0]->fehler);
        $this->assertCount(3, $vorschau[0]->neu);

        $this->assertSame(3, $this->auszuege->einlesen($this->datei(self::camt053(self::februar(), version: 8, bericht: true)), 'bericht.xml')['neu']);
        // Der spätere Kontoauszug (camt.053) über dieselben Tage legt nichts doppelt an
        $this->assertSame(0, $this->auszuege->einlesen($this->datei(self::camt053(self::februar(), version: 8)), 'auszug.xml')['neu']);
    }

    #[Test]
    public function leerer_umsatzbericht_ohne_zeitraum_ist_kein_fehler(): void
    {
        // So liefert die Sparkasse den Bankabruf für ein Konto ohne Buchungen: nur Salden, kein FrToDt, kein Ntry (8.12.2026)
        $xml = (string) preg_replace('#<FrToDt>.*?</FrToDt>#s', '', self::camt053([], version: 8, bericht: true));
        $vorschau = $this->auszuege->vorschau($this->datei($xml), 'leer.xml');

        $this->assertSame([], $vorschau[0]->fehler);
        $this->assertSame([], $vorschau[0]->neu);
        $this->assertSame('2027-02-01', $vorschau[0]->auszug->von);
        $this->assertSame(['auszuege' => 0, 'neu' => 0, 'doppelt' => 0], $this->auszuege->einlesen($this->datei($xml), 'leer.xml'));
    }

    #[Test]
    public function fehler_verhindern_das_einlesen_ganz(): void
    {
        // Unbekanntes Konto
        $fremd = $this->auszuege->vorschau($this->datei(self::camt053(self::februar(), iban: self::MITGLIED_IBAN)), 'f.xml');
        $this->assertStringContainsString('Zur IBAN '.self::MITGLIED_IBAN.' gibt es kein Geldkonto', $fremd[0]->fehler[0]);
        // Die Vorschau führt direkt zu den Geldkonten, um die IBAN einzutragen
        Filament::setCurrentPanel('verwaltung');
        $this->assertStringContainsString(Geldkontenliste::getUrl(panel: 'verwaltung'), Auszugsvorschau::html($fremd));

        // Endsaldo passt nicht: Datei unvollständig
        $luecke = $this->auszuege->vorschau($this->datei(self::camt053(self::februar(), ende: '999.99')), 'l.xml');
        $this->assertStringContainsString('unvollständig', $luecke[0]->fehler[0]);

        // Kein Geschäftsjahr
        $frueh = $this->auszuege->vorschau($this->datei(self::camt053([['tag' => '2026-12-30', 'betrag' => '1.00', 'ref' => 'A']])), 'j.xml');
        $this->assertSame(['Für den 30.12.2026 gibt es kein Geschäftsjahr.'], $frueh[0]->fehler);

        try {
            $this->auszuege->einlesen($this->datei(self::camt053(self::februar(), ende: '999.99')), 'l.xml');
            $this->fail('Ein unvollständiger Auszug hätte abgelehnt werden müssen.');
        } catch (\DomainException $e) {
            $this->assertStringStartsWith('Nichts eingelesen:', $e->getMessage());
        }
        $this->assertSame(0, DB::table('kontoumsatz')->count());
        $this->assertSame(0, DB::table('dokument')->count());
    }

    #[Test]
    public function anfangssaldo_wird_mit_dem_bestand_verglichen(): void
    {
        $vorschau = $this->auszuege->vorschau($this->datei(self::camt053(self::februar(), anfang: '250.00')), 'a.xml');
        $this->assertContains('Anfangssaldo laut Bank 250,00 €, Bestand in Fundus am 31.01.2027 0,00 €. Fehlt ein früherer Auszug?', $vorschau[0]->hinweise);
    }

    #[Test]
    public function zip_mit_mehreren_auszuegen(): void
    {
        $zipPfad = tempnam(sys_get_temp_dir(), 'test').'.zip';
        $zip = new \ZipArchive;
        $zip->open($zipPfad, \ZipArchive::CREATE);
        $zip->addFromString('2027-02-01.xml', self::camt053([self::februar()[0]], kennung: 'T1'));
        $zip->addFromString('2027-02-03.xml', self::camt053([self::februar()[1]], anfang: '110.22', kennung: 'T2'));
        $zip->addFromString('liesmich.txt', 'kein Auszug');
        $zip->close();

        $this->assertSame(['auszuege' => 2, 'neu' => 2, 'doppelt' => 0], $this->auszuege->einlesen($zipPfad, 'auszuege.zip'));
        $this->assertSame(['2027-02-01.xml', '2027-02-03.xml'],
            DB::table('dokument_version')->orderBy('dateiname')->pluck('dateiname')->all());
    }

    /** Fuzzing 30.11.2026 (F3): gleicher Dateiname in zwei Ordnern, früher zeigten beide Auszüge auf dieselbe Bankdatei */
    #[Test]
    public function zip_mit_gleichen_dateinamen_in_ordnern_legt_jede_datei_ab(): void
    {
        $zipPfad = tempnam(sys_get_temp_dir(), 'test').'.zip';
        $zip = new \ZipArchive;
        $zip->open($zipPfad, \ZipArchive::CREATE);
        $zip->addFromString('januar/auszug.xml', self::camt053([['tag' => '2027-01-10', 'betrag' => '5.00', 'ref' => 'J1']], kennung: 'J'));
        $zip->addFromString('februar/auszug.xml', self::camt053([self::februar()[0]], kennung: 'F'));
        $zip->close();

        $this->assertSame(['auszuege' => 2, 'neu' => 2, 'doppelt' => 0], $this->auszuege->einlesen($zipPfad, 'auszuege.zip'));
        $auszuege = DB::table('kontoauszug')->orderBy('von')->get(['kennung', 'dokument_id']);
        $this->assertCount(2, $auszuege->pluck('dokument_id')->unique(), 'jeder Auszug hat seine eigene Bankdatei');
        foreach ($auszuege as $a) {
            $version = DB::table('dokument_version')->where('dokument_id', $a->dokument_id)->sole();
            $inhalt = (string) Storage::disk('dokumente')->get(Dokumente::ablagepfad((string) $version->sha256));
            $this->assertStringContainsString('<Id>'.$a->kennung.'</Id>', $inhalt);
        }
    }

    /** Fuzzing 30.11.2026 (F4): ein Posten über 0,00 € ließ die ganze Datei mit einem Datenbankfehler scheitern */
    #[Test]
    public function posten_ueber_null_euro_werden_mit_hinweis_uebergangen(): void
    {
        $pfad = $this->datei(self::camt053([...self::februar(), ['tag' => '2027-02-03', 'betrag' => '0.00', 'zweck' => 'Rechnungsabschluss', 'ref' => 'NULL-1']]));

        $pruefung = $this->auszuege->vorschau($pfad, 'a.xml')[0];
        $this->assertContains('1 Posten über 0,00 € (Hinweis der Bank) wird nicht übernommen.', $pruefung->hinweise);
        $this->assertSame([], $pruefung->fehler);
        $this->assertSame(['auszuege' => 1, 'neu' => 3, 'doppelt' => 0], $this->auszuege->einlesen($pfad, 'a.xml'));
    }

    /** Fuzzing 30.11.2026 (F5): mehr als gut 4.000 Posten sprengten die Parametergrenze eines einzelnen Inserts */
    #[Test]
    public function sehr_viele_posten_werden_in_stuecken_eingelesen(): void
    {
        $posten = array_map(fn (int $i): array => ['tag' => '2027-02-03', 'betrag' => '1.00', 'ref' => 'R'.$i], range(1, 4500));

        $this->assertSame(['auszuege' => 1, 'neu' => 4500, 'doppelt' => 0], $this->auszuege->einlesen($this->datei(self::camt053($posten)), 'gross.xml'));
    }

    /** So liefert die Sparkasse eine Rücklastschrift (10.12.2026): zwei Entgeltzeilen ohne Richtung, eine davon 0,00 € */
    #[Test]
    public function entgelt_aus_mehreren_zeilen_ohne_richtung_wird_addiert(): void
    {
        $xml = self::camt053([['tag' => '2027-02-03', 'betrag' => '-27.13', 'ref' => 'S1', 'rueck' => true, 'original' => '25.00', 'gebuehr' => '9.99']]);
        $xml = str_replace('<Chrgs><Rcrd><Amt Ccy="EUR">9.99</Amt><CdtDbtInd>DBIT</CdtDbtInd></Rcrd></Chrgs>',
            '<Chrgs><Rcrd><Amt Ccy="EUR">2.13</Amt><Agt><FinInstnId><BICFI>TESTDEFFXXX</BICFI></FinInstnId></Agt></Rcrd>'
            .'<Rcrd><Amt Ccy="EUR">0.00</Amt><Agt><FinInstnId><BICFI>TESTDE66XXX</BICFI></FinInstnId></Agt></Rcrd></Chrgs>', $xml);

        $this->auszuege->einlesen($this->datei($xml), 'a.xml');
        $this->assertSame('2.13', DB::table('kontoumsatz')->where('bankreferenz', 'S1')->value('bankgebuehr'));
    }

    /** Ohne Chrgs ist der Unterschied zwischen Abbuchung und ursprünglichem Betrag (InstdAmt) das Entgelt; bei Gutschriften nicht */
    #[Test]
    public function ohne_chrgs_ist_das_entgelt_der_unterschied_zum_urspruenglichen_betrag(): void
    {
        $this->auszuege->einlesen($this->datei(self::camt053([
            ['tag' => '2027-02-03', 'betrag' => '-27.13', 'ref' => 'D1', 'rueck' => true, 'original' => '25.00'],
            ['tag' => '2027-02-03', 'betrag' => '-25.00', 'ref' => 'D2', 'original' => '25.00'],
            ['tag' => '2027-02-03', 'betrag' => '23.00', 'ref' => 'D3', 'original' => '25.00'],
        ])), 'a.xml');

        $this->assertSame(['D1' => '2.13', 'D2' => null, 'D3' => null],
            DB::table('kontoumsatz')->orderBy('bankreferenz')->pluck('bankgebuehr', 'bankreferenz')->all());
    }

    /** Fuzzing 30.11.2026 (F7): eine unsinnig große Entgeltsumme ist kein Vorschlag, sondern wird übergangen */
    #[Test]
    public function zu_grosse_entgeltsumme_wird_uebergangen(): void
    {
        $xml = self::camt053([['tag' => '2027-02-03', 'betrag' => '-1.00', 'ref' => 'G1', 'gebuehr' => '999999999999.99']]);
        $xml = str_replace('<Chrgs>', str_repeat('<Chrgs><Rcrd><Amt Ccy="EUR">999999999999.99</Amt><CdtDbtInd>DBIT</CdtDbtInd></Rcrd></Chrgs>', 3).'<Chrgs>', $xml);

        $this->auszuege->einlesen($this->datei($xml), 'a.xml');
        $this->assertNull(DB::table('kontoumsatz')->where('bankreferenz', 'G1')->value('bankgebuehr'));
    }

    #[Test]
    public function eingelesene_umsaetze_aendern_sich_nie(): void
    {
        $this->auszuege->einlesen($this->datei(self::camt053(self::februar())), 'a.xml');
        $id = (int) DB::table('kontoumsatz')->where('bankreferenz', 'BANK-0001')->value('id');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('Eingelesene Kontoumsätze');
        app(Kontoumsaetze::class)->berichtigen($id, ['betrag' => '21.00'], 'Test');
    }

    #[Test]
    public function unlesbare_dateien_werden_abgelehnt(): void
    {
        $leser = app(Camt053::class);
        foreach ([
            'kein XML' => 'Hallo',
            'pain statt camt' => '<Document xmlns="urn:iso:std:iso:20022:tech:xsd:pain.008.001.08"/>',
            'DOCTYPE' => '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.02">&e;</Document>',
            'Dollar' => str_replace('<Ccy>EUR</Ccy>', '<Ccy>USD</Ccy>', self::camt053(self::februar())),
            // Fuzzing 30.11.2026 (F6): in UTF-16 sah die Textsuche die DOCTYPE-Angabe nicht
            'DOCTYPE in UTF-16' => "\xFF\xFE".mb_convert_encoding(str_replace('<?xml version="1.0" encoding="UTF-8"?>',
                '<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE Document [<!ENTITY x "eingeschleust">]>', self::camt053(self::februar())), 'UTF-16LE', 'UTF-8'),
        ] as $fall => $xml) {
            try {
                $leser->lesen($xml);
                $this->fail("{$fall} hätte abgelehnt werden müssen.");
            } catch (AuszugUngueltig) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function die_datenbank_sperrt_doppelte_und_eingelesene_ohne_auszug(): void
    {
        $this->auszuege->einlesen($this->datei(self::camt053(self::februar())), 'a.xml');
        $vorhanden = DB::table('kontoumsatz')->where('bankreferenz', 'BANK-0001')->sole();

        $einfuegen = fn (array $werte) => DB::transaction(function () use ($werte): void {
            Kontext::vorgang(Aenderungsart::Import, Quelle::Import, 'Test');
            DB::table('kontoumsatz')->insert(['geldkonto_id' => $this->giro, 'buchungstag' => '2027-02-01', 'betrag' => '10.22', 'herkunft' => 'Import', ...$werte]);
        });
        try {
            $einfuegen(['kontoauszug_id' => $vorhanden->kontoauszug_id, 'importschluessel' => $vorhanden->importschluessel]);
            $this->fail('Doppelter Importschlüssel hätte scheitern müssen.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('kontoumsatz_einmal_eingelesen', $e->getMessage());
        }

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('kontoumsatz_import_mit_auszug');
        $einfuegen([]);
    }

    #[Test]
    public function kasse_liest_in_der_oberflaeche_ein(): void
    {
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('local');
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $this->actingAs($kasse);

        $datei = fn (): UploadedFile => UploadedFile::fake()->createWithContent('auszug.xml', self::camt053(self::februar()));
        Livewire::test(Kontoumsatzliste::class)
            ->callAction(TestAction::make('einlesen')->table(), ['dateien' => [$datei()]])
            ->assertHasNoActionErrors()
            ->assertNotified('3 Umsätze eingelesen');
        $this->assertSame(3, DB::table('kontoumsatz')->where('herkunft', 'Import')->count());
        $this->assertSame([], Storage::disk('local')->allFiles('hochladen'));

        Livewire::test(Kontoumsatzliste::class)
            ->callAction(TestAction::make('einlesen')->table(), ['dateien' => [$datei()]])
            ->assertNotified('0 Umsätze eingelesen')
            ->assertTableColumnFormattedStateSet('herkunft', 'Kontoauszug', Kontoumsatz::query()->where('bankreferenz', 'BANK-0001')->sole());
    }
}
