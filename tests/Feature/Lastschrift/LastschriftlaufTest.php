<?php

declare(strict_types=1);

namespace Tests\Feature\Lastschrift;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragslauf;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Beitraege\Mitgliedskonto;
use App\Beitraege\Zahlungseingaenge;
use App\Filament\Ablauf\Ablaufstand;
use App\Filament\Ablauf\Lastschriftablauf;
use App\Filament\Ablauf\Schrittzustand;
use App\Filament\Arbeitslisten;
use App\Filament\Querverweise;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragslaufseite;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragsvereinbarungsliste;
use App\Filament\Seiten\BeitraegeUndLastschrift\Lastschriftseite;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Kassenbuch\Bankgebuehren;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoauszuege;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Freigaberuecknahme;
use App\Kommunikation\Mustertexte;
use App\Kommunikation\Nachrichtbearbeitung;
use App\Kommunikation\Vorlagen;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Lastschriftdateien;
use App\Lastschrift\Lastschriftlaeufe;
use App\Lastschrift\Mandate;
use App\Lastschrift\Pain008;
use App\Lastschrift\Ruecklastschriften;
use App\Lastschrift\Ruecklastschriftmitteilungen;
use App\Lastschrift\Sammelgutschriften;
use App\Lastschrift\Vorabankuendigungen;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\Kontoumsatz;
use App\Models\Mitgliedschaft;
use App\Partner\Anschriftenart;
use App\Partner\Partnerverwaltung;
use App\Portal\EigeneBeitraege;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mime\Email;
use Tests\Feature\Kassenbuch\ErfundeneKontoauszuege;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Lastschriftlauf Schritte 1 bis 3: Auswahl, Prüfung, Freigabe (Fachkonzept 8.3, I8, I63, I64, I67) */
final class LastschriftlaufTest extends TestCase
{
    use DatabaseTransactions;
    use ErfundeneKontoauszuege;
    use MitRollen;

    private Lastschriftlaeufe $laeufe;

    private int $art;

    private int $mitgliedsart;

    /** Ersteller und Freigeber (Kasse und Vorstand) */
    private int $kasse;

    private int $vorstand;

    protected function setUp(): void
    {
        parent::setUp();
        // Feste Uhr: der Einzugstermin muss in der Zukunft liegen
        Carbon::setTestNow('2026-11-18 10:00:00');
        $this->laeufe = app(Lastschriftlaeufe::class);
        $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Testbeitrag');
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Testmitglied', true, true);

        $this->parameter([
            'beitrag.modell' => 'frei',
            'beitrag.rhythmen' => ['jaehrlich', 'vierteljaehrlich'],
            'beitrag.faelligkeit_monate' => 11,
            'lastschrift.glaeubiger_id' => 'DE98ZZZ09999999999',
            'lastschrift.name_bei_bank' => 'Testverein Förderverein e. V.',
            'freigabe.lastschriftlauf' => true,
        ]);

        $antrag = $this->konto('Antrag');
        $this->aktiveRolle($this->mitZweitemFaktor($antrag), Rolle::Vorsitz);
        $umsetzung = $this->konto('Umsetzung');
        $this->aktiveRolle($this->mitZweitemFaktor($umsetzung), Rolle::Vorsitz);
        $saetze = app(Beitragssaetze::class);
        if ($saetze->festlegen($antrag->id, $this->art, $this->mitgliedsart, '2026-01-01', '10.22', null, 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            $saetze->umsetzen($umsetzung->id, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }

        $this->kasse = $this->konto('Kasse')->id;
        $this->vorstand = $this->konto('Vorstand')->id;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $werte */
    private function parameter(array $werte, string $ab = '2020-01-01'): void
    {
        foreach ($werte as $schluessel => $wert) {
            app(Vereinsparameter::class)->festlegen($schluessel, $ab, $wert, grundlage: 'Vorstandsbeschluss (Test)', kommentar: 'Test', heute: '2020-01-01');
        }
    }

    /**
     * Mitglied mit Vereinbarung; mit IBAN auch Bankverbindung und Mandat.
     *
     * @return array{partner: int, mitgliedschaft: int, mandat: int|null}
     */
    private function mitglied(string $nachname, string $zahlweise = 'lastschrift', ?string $iban = 'DE89370400440532013000', string $rhythmus = 'jaehrlich', ?string $bisherigeReferenz = null): array
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Test', 'nachname' => $nachname]);
        $mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($partner, '2026-01-01', $this->mitgliedsart);
        $mandat = null;
        if ($iban !== null) {
            $konto = app(Bankverbindungen::class)->anlegen($partner, '2026-01-01', 'Test '.mb_substr($nachname, 0, 20), $iban);
            $mandat = app(Mandate::class)->erteilen($partner, $konto, '2026-01-01', 'Beitrittserklärung (Test)', bisherigeReferenz: $bisherigeReferenz);
        }
        app(Beitragsvereinbarungen::class)->vereinbaren($mitgliedschaft, $this->art, '2026-01-01', array_filter([
            'jahresbetrag' => '24.00', 'rhythmus' => $rhythmus, 'zahlweise' => $zahlweise, 'sepa_mandat_id' => $zahlweise === 'lastschrift' ? $mandat : null,
        ]));

        return ['partner' => $partner, 'mitgliedschaft' => $mitgliedschaft, 'mandat' => $mandat];
    }

    private function einzugskonto(): int
    {
        return app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2020-01-01', 'Vereinskonto (Test)', 'DE02120300000000202051', 'BYLADEM1001');
    }

    private function beitragslauf(): void
    {
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
    }

    #[Test]
    public function vorschau_trennt_einziehbar_und_problemfaelle(): void
    {
        $gut = $this->mitglied('Lastschrift');
        $ohne = $this->mitglied('Ohnemandat', iban: null);
        $this->mitglied('Ueberweisung', 'ueberweisung', null);
        $gesperrt = $this->mitglied('Gesperrt');
        app(Mandate::class)->sperren((int) $gesperrt['mandat'], '2026-06-01', 'Rücklastschrift (Test)', kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->beitragslauf();

        $v = $this->laeufe->vorschau('2026-12-07', '2026-12-31');
        $this->assertSame([], $v['fehlt']);
        $this->assertSame(1, $v['anzahl']);
        $this->assertSame('24.00', $v['summe']);
        $p = $v['einziehbar'][0];
        $this->assertSame($gut['mitgliedschaft'], $p['mitgliedschaft_id']);
        $this->assertSame('FRST', $p['sequenz']);
        $this->assertSame('Test Lastschrift', $p['name']);
        $this->assertSame('Test Lastschrift', $p['kontoinhaber'], 'Kontoinhaber laut Bankverbindung');
        $this->assertStringStartsWith((string) $p['mitgliedsnummer'].' Testbeitrag', $p['verwendungszweck']);

        // Überweiser stehen gar nicht drin; Problemfälle mit Grund
        $gruende = array_column($v['problemfaelle'], 'gruende', 'mitgliedschaft_id');
        $this->assertCount(2, $gruende);
        $this->assertSame(['kein SEPA-Mandat'], $gruende[$ohne['mitgliedschaft']]);
        $this->assertStringContainsString('nicht aktiv (gesperrt)', $gruende[$gesperrt['mitgliedschaft']][0]);

        // Auswahl „fällig bis“ vor dem 1.12.: nichts
        $this->assertSame(0, $this->laeufe->vorschau('2026-12-07', '2026-11-30')['anzahl']);
    }

    #[Test]
    public function ohne_abweichenden_kontoinhaber_ist_das_mitglied_der_zahlungspflichtige(): void
    {
        // Kontoinhaber „falls abweichend“ leer: In der Lastschrift steht der Name des Mitglieds (8.2)
        $selbst = $this->mitglied('Selbstzahler');
        $konto = (int) DB::table('bankverbindung')->where('partner_id', $selbst['partner'])->value('id');
        app(Bankverbindungen::class)->aendern($konto, '2026-02-01', ['kontoinhaber' => null], kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->assertNull(app(Bankverbindungen::class)->am($konto, '2026-03-01')?->kontoinhaber);
        $this->beitragslauf();

        $v = $this->laeufe->vorschau('2026-12-07', '2026-12-31');
        $this->assertSame(1, $v['anzahl']);
        $this->assertSame('Test Selbstzahler', $v['einziehbar'][0]['kontoinhaber']);

        $lauf = $this->laeufe->erstellen($this->kasse, '2026-12-07', '2026-12-31');
        $this->assertSame(['Test Selbstzahler'], DB::table('lastschriftlauf_position')->where('lastschriftlauf_id', $lauf)->pluck('kontoinhaber')->all());
    }

    #[Test]
    public function spaeter_erteiltes_mandat_zaehlt_ueber_die_vereinbarung(): void
    {
        $m = $this->mitglied('Spaet', iban: null);
        $this->beitragslauf();
        $this->assertSame(0, $this->laeufe->vorschau('2026-12-07', '2026-12-31')['anzahl']);

        // Mandat nachgereicht: die Forderung bleibt unverändert, die Vereinbarung am Einzugstermin entscheidet
        $konto = app(Bankverbindungen::class)->anlegen($m['partner'], '2026-11-01', 'Test Spaet', 'DE89370400440532013000');
        $mandat = app(Mandate::class)->erteilen($m['partner'], $konto, '2026-11-01', 'Online-Mandat (Test)');
        $vereinbarung = (int) DB::table('beitragsvereinbarung')->where('mitgliedschaft_id', $m['mitgliedschaft'])->value('id');
        app(Beitragsvereinbarungen::class)->aendern($vereinbarung, '2026-11-01', ['zahlweise' => 'lastschrift', 'sepa_mandat_id' => $mandat]);

        $v = $this->laeufe->vorschau('2026-12-07', '2026-12-31');
        $this->assertSame(1, $v['anzahl']);
        $this->assertSame($mandat, $v['einziehbar'][0]['sepa_mandat_id']);
        $this->assertNull(DB::table('forderung')->value('sepa_mandat_id'));
    }

    #[Test]
    public function erstellen_freigeben_mit_vier_augen_und_folgelauf_rcur(): void
    {
        $m = $this->mitglied('Quartal', rhythmus: 'vierteljaehrlich');
        $this->beitragslauf();

        $lauf = $this->laeufe->erstellen($this->kasse, '2026-12-07', '2026-09-30');
        $this->assertSame(3, DB::table('lastschriftlauf_position')->where('lastschriftlauf_id', $lauf)->count());
        $this->assertSame(['FRST'], DB::table('lastschriftlauf_position')->distinct()->pluck('sequenz')->all());
        $kopf = DB::selectOne('select glaeubiger_id, summe::text as summe from lastschriftlauf where id = ?', [$lauf]);
        $this->assertSame('DE98ZZZ09999999999', $kopf->glaeubiger_id);
        $this->assertSame('18.00', $kopf->summe);
        $this->assertSame('erstellt', $this->laeufe->laeufe()[0]->status);

        // In einem zweiten Lauf stehen die Forderungen nicht noch einmal
        $this->assertSame(1, $this->laeufe->vorschau('2026-12-07', '2026-12-31')['anzahl']);

        // Vier Augen: der Ersteller gibt nicht frei
        try {
            $this->laeufe->freigeben($this->kasse, $lauf);
            $this->fail('Ersteller durfte freigeben');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('andere Person', $e->getMessage());
        }
        $this->laeufe->freigeben($this->vorstand, $lauf, 'geprüft (Test)');
        $this->assertSame('freigegeben', $this->laeufe->laeufe()[0]->status);
        $this->assertFalse((bool) $this->laeufe->laeufe()[0]->ohne_zweitfreigabe);

        // Erst wenn der Lauf eingereicht ist, gilt das Mandat als genutzt
        $this->assertSame('FRST', $this->laeufe->vorschau('2026-12-10', '2026-12-31')['einziehbar'][0]['sequenz']);
        app(Lastschriftdateien::class)->erzeugen($this->kasse, $lauf, $this->einzugskonto());
        app(Lastschriftdateien::class)->eingereicht($this->kasse, $lauf, '2026-11-18');

        // Folgelauf: dasselbe Mandat ist jetzt genutzt, also Folgelastschrift
        $v = $this->laeufe->vorschau('2026-12-10', '2026-12-31');
        $this->assertSame($m['mandat'], $v['einziehbar'][0]['sepa_mandat_id']);
        $this->assertSame('RCUR', $v['einziehbar'][0]['sequenz']);
    }

    #[Test]
    public function ohne_zweitfreigabe_gibt_der_ersteller_selbst_frei_mit_kennzeichen(): void
    {
        $this->parameter(['freigabe.lastschriftlauf' => false], '2026-01-01');
        $this->mitglied('Allein');
        $this->beitragslauf();

        $lauf = $this->laeufe->erstellen($this->kasse, '2026-12-07', '2026-12-31');
        $this->laeufe->freigeben($this->kasse, $lauf);
        $this->assertTrue((bool) DB::table('lastschriftlauf_ereignis')->where('ereignis', 'freigegeben')->value('ohne_zweitfreigabe'));
    }

    #[Test]
    public function verwerfen_gibt_die_forderungen_wieder_frei(): void
    {
        $this->mitglied('Verworfen');
        $this->beitragslauf();
        $lauf = $this->laeufe->erstellen($this->kasse, '2026-12-07', '2026-12-31');
        $this->assertSame(0, $this->laeufe->vorschau('2026-12-07', '2026-12-31')['anzahl']);

        try {
            $this->laeufe->verwerfen($this->kasse, $lauf, ' ');
            $this->fail('Verwerfen ohne Grund');
        } catch (\DomainException) {
        }
        $this->laeufe->verwerfen($this->kasse, $lauf, 'Termin falsch (Test)');
        $this->assertSame('verworfen', $this->laeufe->laeufe()[0]->status);
        $this->assertSame('Termin falsch (Test)', $this->laeufe->laeufe()[0]->verwerfungsgrund);
        $this->assertSame(1, $this->laeufe->vorschau('2026-12-07', '2026-12-31')['anzahl']);

        // Nach „verworfen“ geht nichts mehr, auch keine Freigabe
        $this->expectException(QueryException::class);
        $this->laeufe->freigeben($this->vorstand, $lauf);
    }

    #[Test]
    public function erstellen_verlangt_zukunft_glaeubigerangaben_und_einziehbares(): void
    {
        $this->mitglied('Termin');
        $this->beitragslauf();
        foreach ([
            fn () => $this->laeufe->erstellen($this->kasse, '2026-11-18', '2026-12-31'),
            fn () => $this->laeufe->erstellen($this->kasse, '2026-12-07', '2026-11-30'),
        ] as $versuch) {
            try {
                $versuch();
                $this->fail('Lauf hätte nicht entstehen dürfen');
            } catch (\DomainException) {
            }
        }
        $this->assertSame(0, DB::table('lastschriftlauf')->count());
    }

    #[Test]
    public function verwendungszweck_ueber_140_zeichen_wird_problemfall(): void
    {
        // Die Vorlage selbst ist kurz genug; erst der eingesetzte Name macht den Text zu lang
        $this->parameter(['lastschrift.verwendungszweck' => '{mitgliedsnummer} {bezug} {name}'], '2026-01-01');
        $this->mitglied('Lang'.str_repeat('e', 120));
        $this->beitragslauf();

        $v = $this->laeufe->vorschau('2026-12-07', '2026-12-31');
        $this->assertSame(0, $v['anzahl']);
        $this->assertStringStartsWith('Verwendungszweck länger als 140 Zeichen', $v['problemfaelle'][0]['gruende'][0]);
    }

    #[Test]
    public function beitragslauf_storno_erst_nach_verwerfen_des_lastschriftlaufs(): void
    {
        $this->mitglied('Storno');
        $this->beitragslauf();
        $beitragslauf = (int) DB::table('beitragslauf')->value('id');
        $lauf = $this->laeufe->erstellen($this->kasse, '2026-12-07', '2026-12-31');

        try {
            app(Beitragslauf::class)->stornieren($this->kasse, $beitragslauf, 'falscher Satz (Test)');
            $this->fail('Storno trotz offenem Lastschriftlauf');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Lastschriftlauf zuerst verwerfen', $e->getMessage());
        }
        // auch am Dienst vorbei nicht
        DB::beginTransaction();
        try {
            DB::table('gutschrift')->insert(['forderung_id' => DB::table('forderung')->value('id'), 'betrag' => '1.00', 'grund' => 'Test', 'erstellt_von' => $this->kasse]);
            $this->fail('Gutschrift trotz offenem Lastschriftlauf');
        } catch (QueryException) {
        } finally {
            DB::rollBack();
        }

        $this->laeufe->verwerfen($this->kasse, $lauf, 'Beitragslauf wird storniert (Test)');
        $this->assertSame(1, app(Beitragslauf::class)->stornieren($this->kasse, $beitragslauf, 'falscher Satz (Test)'));
        $this->assertSame(0, $this->laeufe->vorschau('2026-12-07', '2026-12-31')['anzahl']);
    }

    /** Lauf erstellt und freigegeben */
    private function freigegebenerLauf(string $bis = '2026-12-31'): int
    {
        $lauf = $this->laeufe->erstellen($this->kasse, '2026-12-07', $bis);
        $this->laeufe->freigeben($this->vorstand, $lauf);

        return $lauf;
    }

    #[Test]
    public function datei_prueft_erneut_und_schliesst_geaenderte_positionen_aus(): void
    {
        $bleibt = $this->mitglied('Bleibt');
        $gesperrt = $this->mitglied('Gesperrt', iban: 'DE12500105170648489890');
        $wechsel = $this->mitglied('Wechsel', iban: 'DE02100100100006820101');
        $this->beitragslauf();
        $lauf = $this->freigegebenerLauf();
        $this->assertSame(3, (int) DB::table('lastschriftlauf')->where('id', $lauf)->value('anzahl'));

        // Nach der Freigabe: Mandat gesperrt, beim anderen neues Konto (I46)
        app(Mandate::class)->sperren((int) $gesperrt['mandat'], '2026-11-20', 'Widerruf (Test)');
        $neu = app(Bankverbindungen::class)->anlegen($wechsel['partner'], '2026-11-20', 'Test Wechsel', 'DE89370400440532013000');
        app(Mandate::class)->kontoWechseln((int) $wechsel['mandat'], '2026-11-20', $neu);

        $dateien = app(Lastschriftdateien::class);
        $ergebnis = $dateien->erzeugen($this->kasse, $lauf, $this->einzugskonto());
        $this->assertSame(1, $ergebnis['anzahl']);
        $this->assertSame('24.00', $ergebnis['summe']);
        $gruende = array_column($ergebnis['ausgeschlossen'], 'grund');
        sort($gruende);
        $this->assertSame(['Bankverbindung des Mandats hat sich geändert (Kontowechsel)', 'Mandat '.DB::table('sepa_mandat')->where('id', $gesperrt['mandat'])->value('mandatsreferenz').' am Einzugstermin nicht mehr aktiv (gesperrt)'], $gruende);
        $this->assertSame('datei_erzeugt', $this->laeufe->laeufe()[0]->status);

        // Inhalt: pain.008.001.08, Sammelauftrag FRST, Prüfsumme gespeichert
        $datei = $dateien->letzte($lauf);
        $this->assertNotNull($datei);
        $inhalt = Crypt::decryptString((string) $datei->inhalt_verschluesselt);
        $this->assertStringNotContainsString('<IBAN>', (string) $datei->inhalt_verschluesselt, 'verschlüsselt gespeichert (E-08)');
        $this->assertSame(hash('sha256', $inhalt), $datei->sha256);
        $this->assertSame([], Pain008::pruefen('pain.008.001.08', $inhalt), 'gespeicherte Datei passt zum DK-Schema');
        $xml = new \DOMDocument;
        $xml->loadXML($inhalt);
        $x = new \DOMXPath($xml);
        $x->registerNamespace('p', 'urn:iso:std:iso:20022:tech:xsd:pain.008.001.08');
        $wert = function (string $pfad) use ($x): string {
            $treffer = $x->query($pfad);
            $this->assertNotFalse($treffer);

            return (string) $treffer->item(0)?->nodeValue;
        };
        $this->assertSame('1', $wert('//p:GrpHdr/p:NbOfTxs'));
        $this->assertSame('24.00', $wert('//p:GrpHdr/p:CtrlSum'));
        $this->assertSame('FRST', $wert('//p:PmtInf/p:PmtTpInf/p:SeqTp'));
        $this->assertSame('CORE', $wert('//p:PmtInf/p:PmtTpInf/p:LclInstrm/p:Cd'));
        $this->assertSame('2026-12-07', $wert('//p:PmtInf/p:ReqdColltnDt'));
        $this->assertSame('DE02120300000000202051', $wert('//p:CdtrAcct/p:Id/p:IBAN'));
        $this->assertSame('BYLADEM1001', $wert('//p:CdtrAgt/p:FinInstnId/p:BICFI'));
        $this->assertSame('DE98ZZZ09999999999', $wert('//p:CdtrSchmeId//p:Othr/p:Id'));
        $this->assertSame('NOTPROVIDED', $wert('//p:DbtrAgt/p:FinInstnId/p:Othr/p:Id'));
        $this->assertSame('DE89370400440532013000', $wert('//p:DrctDbtTxInf/p:DbtrAcct/p:Id/p:IBAN'));
        $this->assertSame('Test Bleibt', $wert('//p:DrctDbtTxInf/p:Dbtr/p:Nm'));
        $this->assertStringContainsString('Testbeitrag', $wert('//p:DrctDbtTxInf/p:RmtInf/p:Ustrd'));

        // Die herausgefallenen Forderungen sind wieder frei: Kontowechsel einziehbar, gesperrt Problemfall
        $v = $this->laeufe->vorschau('2026-12-08', '2026-12-31');
        $this->assertSame([$wechsel['mitgliedschaft']], array_column($v['einziehbar'], 'mitgliedschaft_id'));
        $this->assertSame([$gesperrt['mitgliedschaft']], array_column($v['problemfaelle'], 'mitgliedschaft_id'));
        $this->assertNotContains($bleibt['mitgliedschaft'], array_column([...$v['einziehbar'], ...$v['problemfaelle']], 'mitgliedschaft_id'));
    }

    #[Test]
    public function einreichung_mit_tag_danach_kein_verwerfen(): void
    {
        $this->parameter(['lastschrift.dateiformat' => 'pain.008.001.02'], '2026-01-01');
        $this->mitglied('Einreichung');
        $this->beitragslauf();
        $lauf = $this->freigegebenerLauf();
        $dateien = app(Lastschriftdateien::class);

        // Ohne Datei keine Einreichung; zweite Datei erlaubt, solange nicht eingereicht
        try {
            $dateien->eingereicht($this->kasse, $lauf, '2026-11-18');
            $this->fail('Einreichung ohne Datei');
        } catch (\DomainException) {
        }
        $konto = $this->einzugskonto();
        $dateien->erzeugen($this->kasse, $lauf, $konto);
        $dateien->erzeugen($this->kasse, $lauf, $konto);
        $datei = $dateien->letzte($lauf);
        $this->assertNotNull($datei);
        $this->assertSame("FUNDUS-L{$lauf}-D2", $datei->nachricht_id);
        $inhalt = Crypt::decryptString((string) $datei->inhalt_verschluesselt);
        $this->assertStringContainsString('urn:iso:std:iso:20022:tech:xsd:pain.008.001.02', $inhalt);
        $this->assertSame([], Pain008::pruefen('pain.008.001.02', $inhalt), 'gespeicherte Datei passt zum ISO-Schema');
        $this->assertStringContainsString('<BIC>BYLADEM1001</BIC>', $inhalt);

        foreach (['2026-11-19', '2026-11-17'] as $falsch) {
            try {
                $dateien->eingereicht($this->kasse, $lauf, $falsch);
                $this->fail("Einreichung am {$falsch}");
            } catch (\DomainException) {
            }
        }
        $dateien->eingereicht($this->kasse, $lauf, '2026-11-18', 'Online-Banking (Test)');
        $this->assertSame('eingereicht', $this->laeufe->laeufe()[0]->status);
        $this->assertSame('2026-11-18', $this->laeufe->laeufe()[0]->eingereicht_am);

        // Eingereicht: keine neue Datei, kein Verwerfen, keine Gutschrift
        foreach ([
            fn () => $this->laeufe->verwerfen($this->kasse, $lauf, 'zu spät (Test)'),
            fn () => $dateien->erzeugen($this->kasse, $lauf, $konto),
        ] as $versuch) {
            try {
                $versuch();
                $this->fail('nach der Einreichung nicht mehr möglich');
            } catch (\DomainException|QueryException) {
            }
        }
        $this->assertSame('eingereicht', $this->laeufe->laeufe()[0]->status);
    }

    #[Test]
    public function datei_nur_nach_freigabe_vor_dem_termin_und_mit_girokonto(): void
    {
        $this->mitglied('Termin');
        $this->beitragslauf();
        $lauf = $this->laeufe->erstellen($this->kasse, '2026-12-07', '2026-12-31');
        $dateien = app(Lastschriftdateien::class);
        $konto = $this->einzugskonto();
        $this->assertSame([$konto => 'Vereinskonto (Test) (DE02 1203 0000 0000 2020 51)'], $dateien->einzugskonten('2026-12-07'));

        $versuche = [
            fn () => $dateien->erzeugen($this->kasse, $lauf, $konto), // nicht freigegeben
            function () use ($dateien, $lauf): void {
                $this->laeufe->freigeben($this->vorstand, $lauf);
                $kasse = app(Geldkonten::class)->anlegen(Kontoart::Barkasse, '2020-01-01', 'Barkasse (Test)');
                $dateien->erzeugen($this->kasse, $lauf, $kasse); // keine IBAN
            },
            function () use ($dateien, $lauf, $konto): void {
                Carbon::setTestNow('2026-12-07 08:00:00');
                $dateien->erzeugen($this->kasse, $lauf, $konto); // Termin erreicht
            },
        ];
        foreach ($versuche as $i => $versuch) {
            try {
                $versuch();
                $this->fail("Versuch {$i} hätte scheitern müssen");
            } catch (\DomainException) {
            }
        }
        $this->assertSame(0, DB::table('lastschriftdatei')->count());
    }

    #[Test]
    public function texte_im_zeichensatz_der_bank(): void
    {
        $this->assertSame('Zoe Celik-Müller', Pain008::text('Zoë  Çelik-Müller', 70));
        $this->assertSame('Beitrag 2026 & mehr', Pain008::text('Beitrag 2026 & mehr', 140));
        $this->assertNull(Pain008::text('€', 70));
        $this->assertNull(Pain008::text(str_repeat('a', 71), 70));
    }

    /** Eingang auf dem Konto, als Einnahme gebucht (nicht festgeschrieben) */
    private function gutschriftGebucht(int $konto, string $betrag, string $tag = '2026-12-07', bool $buchen = true): int
    {
        if (DB::table('geschaeftsjahr')->count() === 0) {
            app(Geschaeftsjahre::class)->anlegen(2026);
        }
        $umsatz = app(Kontoumsaetze::class)->erfassen($konto, $tag, $betrag, ['verwendungszweck' => 'SAMMELGUTSCHRIFT (Test)']);
        if ($buchen) {
            $kategorie = DB::table('buchungskategorie_zustand')->where('bezeichnung', 'Beiträge (Test)')->value('buchungskategorie_id')
                ?? app(Buchungskategorien::class)->mitSphaere('2026-01-01', 'Beiträge (Test)', Richtung::Einnahme, Sphaere::Ideell);
            app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, $tag, 'Sammelgutschrift', [$umsatz], [new Buchungszeile($betrag, (int) $kategorie, Sphaere::Ideell)]);
        }

        return $umsatz;
    }

    /** @return array{0: int, 1: int} Lauf und Einzugskonto, eingereicht */
    private function eingereichterLauf(): array
    {
        $lauf = $this->freigegebenerLauf();
        $konto = $this->einzugskonto();
        app(Lastschriftdateien::class)->erzeugen($this->kasse, $lauf, $konto);
        app(Lastschriftdateien::class)->eingereicht($this->kasse, $lauf, '2026-11-18');

        return [$lauf, $konto];
    }

    #[Test]
    public function sammelgutschrift_macht_forderungen_bezahlt(): void
    {
        $a = $this->mitglied('Erst');
        $this->mitglied('Zweit', iban: 'DE12500105170648489890');
        $this->beitragslauf();
        [$lauf, $konto] = $this->eingereichterLauf();
        $gutschriften = app(Sammelgutschriften::class);

        // Im Einzug: noch offen, im Mitgliedskonto gekennzeichnet
        $vorher = app(Mitgliedskonto::class)->fuerPartner($a['partner'], '2026-12-01');
        $this->assertTrue($vorher['forderungen'][0]['im_einzug']);
        $this->assertSame('24.00', $vorher['saldo']);

        // Nicht gebucht oder falscher Betrag: kein Vorschlag, keine Zuordnung
        $ungebucht = $this->gutschriftGebucht($konto, '48.00', buchen: false);
        $falsch = $this->gutschriftGebucht($konto, '47.00');
        $this->assertSame([], $gutschriften->vorschlaege($lauf));
        foreach ([[$ungebucht], [$falsch]] as $umsaetze) {
            try {
                $gutschriften->zuordnen($this->kasse, $lauf, $umsaetze);
                $this->fail('Zuordnung hätte scheitern müssen');
            } catch (\DomainException) {
            }
        }

        $richtig = $this->gutschriftGebucht($konto, '48.00');
        $this->assertSame([$richtig], array_map(fn (\stdClass $u): int => (int) $u->id, $gutschriften->vorschlaege($lauf)));
        $this->assertSame(2, $gutschriften->zuordnen($this->kasse, $lauf, [$richtig]));
        $this->assertSame('gutgeschrieben', $this->laeufe->laeufe()[0]->status);

        $nachher = app(Mitgliedskonto::class)->fuerPartner($a['partner'], '2026-12-01');
        $this->assertSame('24.00', $nachher['forderungen'][0]['bezahlt']);
        $this->assertFalse($nachher['forderungen'][0]['im_einzug']);
        $this->assertSame('0.00', $nachher['saldo']);
        $this->assertSame(0, $this->laeufe->vorschau('2026-12-10', '2026-12-31')['anzahl'] + count($this->laeufe->vorschau('2026-12-10', '2026-12-31')['problemfaelle']));

        // Ein Umsatz zahlt nicht doppelt, eine Forderung nicht über ihren Betrag (Datenbank)
        foreach ([
            fn () => DB::table('zahlung')->insert(['forderung_id' => DB::table('forderung')->value('id'), 'kontoumsatz_id' => $falsch, 'betrag' => '1.00', 'zahlweg' => 'ueberweisung', 'zugeordnet_von' => $this->kasse]),
            fn () => DB::table('lastschriftlauf_ereignis')->insert(['lastschriftlauf_id' => $lauf, 'ereignis' => 'verworfen', 'von' => $this->kasse, 'bemerkung' => 'Test']),
        ] as $i => $versuch) {
            DB::beginTransaction();
            try {
                $versuch();
                $this->fail("Versuch {$i} hätte scheitern müssen");
            } catch (QueryException) {
            } finally {
                DB::rollBack();
            }
        }
    }

    #[Test]
    public function sammelgutschrift_je_sequenz(): void
    {
        $m = $this->mitglied('Quartal', rhythmus: 'vierteljaehrlich');
        $neu = $this->mitglied('Neu', iban: 'DE12500105170648489890');
        $this->beitragslauf();
        // Erster Lauf eingereicht: Folgelauf hat das Mandat als RCUR
        $erster = $this->laeufe->erstellen($this->kasse, '2026-12-07', '2026-06-30');
        $this->laeufe->freigeben($this->vorstand, $erster);
        $konto = $this->einzugskonto();
        app(Lastschriftdateien::class)->erzeugen($this->kasse, $erster, $konto);
        app(Lastschriftdateien::class)->eingereicht($this->kasse, $erster, '2026-11-18');
        $zweiter = $this->laeufe->erstellen($this->kasse, '2026-12-08', '2026-12-31');
        $this->laeufe->freigeben($this->vorstand, $zweiter);
        app(Lastschriftdateien::class)->erzeugen($this->kasse, $zweiter, $konto);
        app(Lastschriftdateien::class)->eingereicht($this->kasse, $zweiter, '2026-11-18');
        $this->assertSame(['FRST', 'RCUR'], DB::table('lastschriftlauf_position')->where('lastschriftlauf_id', $zweiter)->orderBy('sequenz')->distinct()->pluck('sequenz')->all());

        // Bank bucht je Sammelauftrag: 24,00 (FRST, neues Mitglied) und 12,00 (RCUR, zwei Quartale)
        $frst = $this->gutschriftGebucht($konto, '24.00', '2026-12-08');
        $rcur = $this->gutschriftGebucht($konto, '12.00', '2026-12-08');
        $gutschriften = app(Sammelgutschriften::class);
        try {
            $gutschriften->zuordnen($this->kasse, $zweiter, [$frst]);
            $this->fail('Ein Sammelauftrag fehlt');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('RCUR', $e->getMessage());
        }
        $this->assertSame(3, $gutschriften->zuordnen($this->kasse, $zweiter, [$rcur, $frst]));
        $this->assertSame(1, DB::table('zahlung')->where('kontoumsatz_id', $frst)->count());
        $this->assertSame(2, DB::table('zahlung')->where('kontoumsatz_id', $rcur)->count());
        $this->assertSame($neu['mitgliedschaft'], (int) DB::table('forderung')->where('id', DB::table('zahlung')->where('kontoumsatz_id', $frst)->value('forderung_id'))->value('mitgliedschaft_id'));
        $this->assertNotNull($m['mandat']);
    }

    #[Test]
    public function sammelgutschrift_mit_von_hand_ergaenztem_einzug(): void
    {
        // 4.12.2026: Im Banking einen neuen Einzug über 50 € ergänzt; die Bank schreibt den Erstlastschrift-Block
        // mit 82 statt 81 Posten gut. Fundus ordnet trotzdem zu, die 50 € bleiben als offener Eingang am Umsatz.
        $this->mitglied('Quartal', rhythmus: 'vierteljaehrlich');
        $this->mitglied('Neu', iban: 'DE12500105170648489890');
        $this->beitragslauf();
        $erster = $this->laeufe->erstellen($this->kasse, '2026-12-07', '2026-06-30');
        $this->laeufe->freigeben($this->vorstand, $erster);
        $konto = $this->einzugskonto();
        app(Lastschriftdateien::class)->erzeugen($this->kasse, $erster, $konto);
        app(Lastschriftdateien::class)->eingereicht($this->kasse, $erster, '2026-11-18');
        $zweiter = $this->laeufe->erstellen($this->kasse, '2026-12-08', '2026-12-31');
        $this->laeufe->freigeben($this->vorstand, $zweiter);
        app(Lastschriftdateien::class)->erzeugen($this->kasse, $zweiter, $konto);
        app(Lastschriftdateien::class)->eingereicht($this->kasse, $zweiter, '2026-11-18');

        // FRST 24,00 aus Fundus + 50,00 von Hand = 74,00; RCUR 12,00 genau
        $frst = $this->gutschriftGebucht($konto, '74.00', '2026-12-08');
        $rcur = $this->gutschriftGebucht($konto, '12.00', '2026-12-08');
        $gutschriften = app(Sammelgutschriften::class);
        $vorschlaege = $gutschriften->vorschlaege($zweiter);
        $this->assertSame([$rcur, $frst], array_map(fn (\stdClass $u): int => (int) $u->id, $vorschlaege), 'genau passende zuerst');
        $this->assertSame([null, '50.00'], array_map(fn (\stdClass $u): ?string => $u->mehrbetrag, $vorschlaege));

        $this->assertSame(3, $gutschriften->zuordnen($this->kasse, $zweiter, [$frst, $rcur]));
        $this->assertSame(1, DB::table('zahlung')->where('kontoumsatz_id', $frst)->count());
        $this->assertSame('50.00', (string) DB::selectOne('select (betrag - kontoumsatz_vergeben(id))::text as rest from kontoumsatz where id = ?', [$frst])->rest);
        $this->assertStringContainsString("Mehrbetrag 50.00 € aus Kontoumsatz {$frst} bleibt offen",
            (string) DB::table('lastschriftlauf_ereignis')->where(['lastschriftlauf_id' => $zweiter, 'ereignis' => 'gutgeschrieben'])->value('bemerkung'));
        // Der Rest ist ein gewöhnlicher offener Zahlungseingang
        $this->assertContains($frst, array_map(fn (\stdClass $u): int => (int) $u->id, app(Zahlungseingaenge::class)->offen('2026-12-01', '2026-12-31')));
    }

    #[Test]
    public function sammelgutschrift_aufteilen_ordnet_eindeutig_oder_fragt_nach(): void
    {
        $teile = fn (array $betraege): array => Sammelgutschriften::aufteilen('36.00', ['FRST' => '24.00', 'RCUR' => '12.00'], $betraege);

        $this->assertSame(['umsatz' => ['gesamt' => 1], 'mehrbetrag' => []], $teile([1 => '36.00']));
        $this->assertSame(['umsatz' => ['gesamt' => 1], 'mehrbetrag' => [1 => '50.00']], $teile([1 => '86.00']));
        $this->assertSame(['umsatz' => ['FRST' => 1, 'RCUR' => 2], 'mehrbetrag' => []], $teile([1 => '24.00', 2 => '12.00']));
        // Beide mit Mehrbetrag: der kleinere zuerst, dann ist der größere eindeutig
        $this->assertSame(['umsatz' => ['RCUR' => 2, 'FRST' => 1], 'mehrbetrag' => [2 => '5.00', 1 => '50.00']], $teile([1 => '74.00', 2 => '17.00']));

        foreach ([
            'kleiner als der Sammelauftrag' => [[1 => '23.00', 2 => '12.00'], 'Rücklastschriften'],
            'Sammelauftrag fehlt' => [[1 => '20.00'], 'FRST fehlt'],
            'nicht eindeutig' => [[1 => '30.00', 2 => '40.00'], 'mehrere'],
        ] as $fall => [$betraege, $text]) {
            try {
                Sammelgutschriften::aufteilen('36.00', ['FRST' => '24.00', 'RCUR' => '12.00'], $betraege);
                $this->fail("{$fall}: hätte scheitern müssen");
            } catch (\DomainException $e) {
                $this->assertStringContainsString($text, $e->getMessage(), $fall);
            }
        }
    }

    #[Test]
    public function mit_nur_rcur_ein_sammelauftrag_und_eine_gutschrift(): void
    {
        // 21.11.2026: Schalter lastschrift.nur_rcur, auch die erste Lastschrift eines Mandats als RCUR
        $this->parameter(['lastschrift.nur_rcur' => true]);
        $m = $this->mitglied('Quartal', rhythmus: 'vierteljaehrlich');
        $this->mitglied('Neu', iban: 'DE12500105170648489890');
        $this->beitragslauf();
        $lauf = $this->laeufe->erstellen($this->kasse, '2026-12-08', '2026-12-31');
        $this->assertSame(['RCUR'], DB::table('lastschriftlauf_position')->where('lastschriftlauf_id', $lauf)->distinct()->pluck('sequenz')->all());
        $this->laeufe->freigeben($this->vorstand, $lauf);
        $konto = $this->einzugskonto();
        app(Lastschriftdateien::class)->erzeugen($this->kasse, $lauf, $konto);

        // Ein Sammelauftrag in der Datei
        $inhalt = Crypt::decryptString((string) app(Lastschriftdateien::class)->letzte($lauf)?->inhalt_verschluesselt);
        $this->assertSame([], Pain008::pruefen('pain.008.001.08', $inhalt));
        $this->assertSame(1, substr_count($inhalt, '<PmtInf>'));
        $this->assertSame(1, substr_count($inhalt, '<SeqTp>RCUR</SeqTp>'));

        // Die Bank bucht eine Sammelgutschrift über alles
        app(Lastschriftdateien::class)->eingereicht($this->kasse, $lauf, '2026-11-18');
        $summe = (string) DB::table('lastschriftlauf_position')->where('lastschriftlauf_id', $lauf)->sum('betrag');
        $gutschrift = $this->gutschriftGebucht($konto, number_format((float) $summe, 2, '.', ''), '2026-12-08');
        $this->assertSame(DB::table('lastschriftlauf_position')->where('lastschriftlauf_id', $lauf)->count(), app(Sammelgutschriften::class)->zuordnen($this->kasse, $lauf, [$gutschrift]));
        $this->assertNotNull($m['mandat']);
    }

    /** @return array{0: int, 1: int} Lauf und Einzugskonto, gutgeschrieben */
    private function gutgeschriebenerLauf(string $summe): array
    {
        [$lauf, $konto] = $this->eingereichterLauf();
        app(Sammelgutschriften::class)->zuordnen($this->kasse, $lauf, [$this->gutschriftGebucht($konto, $summe)]);

        return [$lauf, $konto];
    }

    private function position(int $lauf, int $mitgliedschaft): int
    {
        return (int) DB::table('lastschriftlauf_position as p')->join('forderung as f', 'f.id', '=', 'p.forderung_id')
            ->where(['p.lastschriftlauf_id' => $lauf, 'f.mitgliedschaft_id' => $mitgliedschaft])->value('p.id');
    }

    #[Test]
    public function ruecklastschrift_oeffnet_forderung_und_sperrt_mandat(): void
    {
        $erloschen = $this->mitglied('Erloschen');
        $deckung = $this->mitglied('Deckung', iban: 'DE12500105170648489890');
        $this->beitragslauf();
        $rueck = app(Ruecklastschriften::class);

        // Vor der Gutschrift geht es nicht
        [$lauf, $konto] = $this->eingereichterLauf();
        try {
            $rueck->erfassen($this->kasse, $this->position($lauf, $erloschen['mitgliedschaft']), 'AC04', '2026-11-18', null, true);
            $this->fail('Rücklastschrift vor der Gutschrift');
        } catch (\DomainException) {
        }
        app(Sammelgutschriften::class)->zuordnen($this->kasse, $lauf, [$this->gutschriftGebucht($konto, '48.00')]);

        Carbon::setTestNow('2026-12-10 10:00:00');
        $rueckbuchung = $this->gutschriftGebucht($konto, '-27.50', '2026-12-09', buchen: false);
        $this->assertSame([$rueckbuchung], array_keys($rueck->rueckbuchungen($lauf)));
        $rueck->erfassen($this->kasse, $this->position($lauf, $erloschen['mitgliedschaft']), 'AC04', '2026-12-09', $rueckbuchung, true, 'Bank meldet Konto erloschen (Test)');
        $rueck->erfassen($this->kasse, $this->position($lauf, $deckung['mitgliedschaft']), 'AM04', '2026-12-09', null, false);

        // Zahlung aufgehoben, Forderung offen, Mandat gesperrt nur bei AC04
        $this->assertSame('24.00', app(Mitgliedskonto::class)->fuerPartner($erloschen['partner'], '2026-12-10')['saldo']);
        $this->assertSame('gesperrt', DB::table('sepa_mandat_zustand')->where('sepa_mandat_id', $erloschen['mandat'])->whereRaw("gueltig @> '2026-12-10'::date")->value('status'));
        $this->assertSame('aktiv', DB::table('sepa_mandat_zustand')->where('sepa_mandat_id', $deckung['mandat'])->whereRaw("gueltig @> '2026-12-10'::date")->value('status'));
        $this->assertCount(2, $rueck->offen());
        $this->assertTrue((bool) DB::table('ruecklastschrift')->where('kontoumsatz_id', $rueckbuchung)->value('mandat_gesperrt'));

        // Nächster Lauf: Deckung wieder einziehbar (Folgelastschrift), Erloschen Problemfall
        $v = $this->laeufe->vorschau('2026-12-20', '2026-12-31');
        $this->assertSame([$deckung['mitgliedschaft']], array_column($v['einziehbar'], 'mitgliedschaft_id'));
        $this->assertSame('RCUR', $v['einziehbar'][0]['sequenz']);
        $this->assertSame([$erloschen['mitgliedschaft']], array_column($v['problemfaelle'], 'mitgliedschaft_id'));

        // Zweimal dieselbe Position nicht; Aufhebung einer fremden Zahlung nicht (Datenbank)
        try {
            $rueck->erfassen($this->kasse, $this->position($lauf, $deckung['mitgliedschaft']), 'AM04', '2026-12-09', null, false);
            $this->fail('doppelte Rücklastschrift');
        } catch (\DomainException) {
        }
        DB::beginTransaction();
        try {
            DB::table('ruecklastschrift')->insert([
                'lastschriftlauf_position_id' => $this->position($lauf, $erloschen['mitgliedschaft']) + 1000, 'zahlung_id' => DB::table('zahlung')->whereNotNull('aufgehoben_am')->value('id'),
                'grund_code' => 'AC04', 'grund' => 'Test', 'rueckgabetag' => '2026-12-09', 'mandat_gesperrt' => false, 'erfasst_von' => $this->kasse,
            ]);
            $this->fail('fremde Aufhebung');
        } catch (QueryException) {
        } finally {
            DB::rollBack();
        }
    }

    /**
     * 8.12.2026: Kündigung zum Jahresende hat das Mandat ab 01.01. widerrufen; die Rücklastschrift im Dezember
     * scheiterte an „Es gibt bereits spätere Zustände … im Formular beantworten“, obwohl der Dialog keine Frage hat.
     * Jetzt gilt die Sperre bis zum Widerruf, der Widerruf bleibt.
     */
    #[Test]
    public function ruecklastschrift_bei_gekuendigtem_mitglied_sperrt_bis_zum_widerruf(): void
    {
        $gekuendigt = $this->mitglied('Gekuendigt');
        $this->beitragslauf();
        [$lauf, $konto] = $this->gutgeschriebenerLauf('24.00');
        $mandat = $gekuendigt['mandat'] ?? $this->fail('Mitglied ohne Mandat');
        DB::transaction(fn () => app(Mandate::class)->widerrufen($mandat, '2027-01-01', 'Kündigung zum Jahresende (Test)'));

        Carbon::setTestNow('2026-12-10 10:00:00');
        $rueckbuchung = $this->gutschriftGebucht($konto, '-24.00', '2026-12-09', buchen: false);
        app(Ruecklastschriften::class)->erfassen($this->kasse, $this->position($lauf, $gekuendigt['mitgliedschaft']), 'AC04', '2026-12-09', $rueckbuchung, true);

        $status = fn (string $tag): ?string => DB::table('sepa_mandat_zustand')->where('sepa_mandat_id', $mandat)
            ->whereRaw('gueltig @> ?::date', [$tag])->value('status');
        $this->assertSame('aktiv', $status('2026-12-08'));
        $this->assertSame('gesperrt', $status('2026-12-31'));
        $this->assertSame('widerrufen', $status('2027-01-01'));
        $this->assertTrue((bool) DB::table('ruecklastschrift')->where('kontoumsatz_id', $rueckbuchung)->value('mandat_gesperrt'));
    }

    #[Test]
    public function lauf_fuehrt_zum_beitragslauf_zur_sammelgutschrift_und_zur_rueckbuchung(): void
    {
        // Verknüpfungen V6/V7 (6.12.2026): vom Lastschriftlauf zurück zum Beitragslauf und weiter ins Kassenbuch
        Filament::setCurrentPanel('verwaltung');
        $m = $this->mitglied('Verknuepft');
        $this->beitragslauf();
        [$lauf, $konto] = $this->gutgeschriebenerLauf('24.00');
        $bezuege = $this->laeufe->bezuege($lauf);
        $this->assertSame([['beitragsart_id' => $this->art, 'beitragsjahr' => 2026]], $bezuege['beitragslaeufe']);
        $this->assertNotNull($bezuege['sammelgutschrift']);

        Carbon::setTestNow('2026-12-10 10:00:00');
        $rueckbuchung = $this->gutschriftGebucht($konto, '-24.00', '2026-12-09', buchen: false);
        app(Ruecklastschriften::class)->erfassen($this->kasse, $this->position($lauf, $m['mitgliedschaft']), 'AM04', '2026-12-09', $rueckbuchung, false);

        $this->anmelden(Rolle::Kasse);
        $forderung = (string) DB::table('forderung')->where('mitgliedschaft_id', $m['mitgliedschaft'])->value('id');
        Livewire::test(Lastschriftseite::class, ['lauf' => $lauf])
            ->assertSee('Forderungen aus:')
            ->assertSee('Beitragslauf 2026')
            ->assertActionVisible(TestAction::make('sammelgutschrift')->table())
            ->assertActionHasUrl(TestAction::make('sammelgutschrift')->table(), (string) Querverweise::kontoumsatz((int) $bezuege['sammelgutschrift']))
            ->assertActionVisible(TestAction::make('rueckbuchung')->table($forderung))
            ->assertActionHasUrl(TestAction::make('rueckbuchung')->table($forderung), (string) Querverweise::kontoumsatz($rueckbuchung));
        // Dieselben Sprünge in der Arbeitsliste „Rücklastschriften klären“ (eigener Zeilenaufbau, 8.12.2026)
        Livewire::test(Lastschriftseite::class, ['ruecklaeufer' => true])
            ->assertSeeHtml('href="'.e((string) Querverweise::partner($m['partner'])).'"')
            ->assertActionVisible(TestAction::make('rueckbuchung')->table($forderung))
            ->assertActionHasUrl(TestAction::make('rueckbuchung')->table($forderung), (string) Querverweise::kontoumsatz($rueckbuchung));
        Livewire::test(Beitragslaufseite::class, ['beitragsart' => $this->art, 'jahr' => 2026, 'schritt' => 'ausfuehren'])
            ->assertActionVisible(TestAction::make('lastschriftlauf')->table())
            ->assertActionHasUrl(TestAction::make('lastschriftlauf')->table(), Lastschriftseite::getUrl(['neu' => 1]));
    }

    #[Test]
    public function ruecklastschrift_ueber_die_seite_und_arbeitsliste(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $m = $this->mitglied('Seite');
        $this->beitragslauf();
        [$lauf] = $this->gutgeschriebenerLauf('24.00');

        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->anmelden(Rolle::Kasse);
        $forderung = (string) DB::table('forderung')->where('mitgliedschaft_id', $m['mitgliedschaft'])->value('id');
        Livewire::test(Lastschriftseite::class, ['lauf' => $lauf])
            ->callAction(TestAction::make('ruecklastschrift')->table($forderung), ['code' => 'MD06', 'tag' => '2026-12-09', 'sperren' => true])
            ->assertNotified('Rücklastschrift erfasst')
            ->assertSee('Rücklastschrift MD06 Widerspruch des Zahlers am 09.12.2026, Mandat gesperrt');

        $liste = array_column(Arbeitslisten::fuer((int) auth()->id()), null, 'titel');
        $this->assertSame(1, $liste['Rücklastschriften klären']['anzahl']);
        $this->assertStringContainsString('ruecklaeufer=1', $liste['Rücklastschriften klären']['url']);
        Livewire::test(Lastschriftseite::class, ['ruecklaeufer' => true])
            ->assertSee('Rücklastschriften klären: 1 Forderungen')
            ->assertSee('Test Seite')
            // Name öffnet den Partner wie in der Laufansicht (8.12.2026: hier fehlte der Link)
            ->assertSeeHtml('href="'.e((string) Querverweise::partner($m['partner'])).'"')
            ->assertActionHidden(TestAction::make('erstellen')->table());
    }

    /**
     * Vier Zahler mit Rücklastschrift aus einem gutgeschriebenen Lauf, je einer je Grundgruppe, alle mit E-Mail.
     *
     * @return array{lauf: int, zahler: array<string, array{partner: int, mitgliedschaft: int, mandat: int|null, ruecklastschrift: int}>, vorlage: int}
     */
    private function ruecklaeuferJeGrund(): array
    {
        $this->parameter(['lastschrift.gebuehr_weiterbelasten' => true]);
        $gruende = ['Erloschen' => ['AC04', 'DE89370400440532013000'], 'Deckung' => ['AM04', 'DE12500105170648489890'], 'Widerspruch' => ['MD06', 'DE75512108001245126199'],
            'Verstorben' => ['MD07', 'DE91100000000123456789']];
        $mitglieder = [];
        foreach ($gruende as $name => [, $iban]) {
            $mitglieder[$name] = $this->mitglied($name, iban: $iban);
            app(Partnerverwaltung::class)->emailHinzufuegen($mitglieder[$name]['partner'], '2026-01-01', mb_strtolower($name).'@example.org');
        }
        $this->beitragslauf();
        [$lauf] = $this->gutgeschriebenerLauf('96.00');
        Carbon::setTestNow('2026-12-10 10:00:00');
        $zahler = [];
        foreach ($mitglieder as $name => $m) {
            $code = $gruende[$name][0];
            $zahler[$name] = $m + ['ruecklastschrift' => app(Ruecklastschriften::class)->erfassen($this->kasse, $this->position($lauf, $m['mitgliedschaft']), $code, '2026-12-09', null,
                (bool) Ruecklastschriften::GRUENDE[$code][1], gebuehr: $name === 'Erloschen' ? '3.00' : null)];
        }
        $this->anmelden(Rolle::Vorsitz);
        app(Mustertexte::class)->uebernehmen(['ruecklastschrift'], '2026-01-01');

        return ['lauf' => $lauf, 'zahler' => $zahler, 'vorlage' => (int) DB::table('vorlage')->where('zweck', Ruecklastschriftmitteilungen::ZWECK)->value('id')];
    }

    #[Test]
    public function ruecklastschrift_mitteilen_geht_auf_den_grund_ein_und_setzt_mahnsperre(): void
    {
        ['zahler' => $z, 'vorlage' => $vorlage] = $this->ruecklaeuferJeGrund();
        $dienst = app(Ruecklastschriftmitteilungen::class);
        $ids = array_column($z, 'ruecklastschrift');

        // Vorschau und Testmail ohne Empfänger: Der Link führt auf die echte Portalseite, nicht auf „[portal_link]“ (4.12.2026)
        $beispiel = app(Vorlagen::class)->vorschau($vorlage, '2026-12-04', zusatz: ['konto_ungueltig' => 'ja']);
        $this->assertStringContainsString('href="'.route('portal.kontaktdaten').'#bank"', $beispiel['html']);
        $this->assertStringNotContainsString('[portal_link]', $beispiel['html'].$beispiel['text']);

        $ergebnis = $dienst->anschreiben($this->kasse, $ids, ['email' => $vorlage, 'brief' => $vorlage]);
        $this->assertSame(3, $ergebnis['erzeugt']);
        $this->assertSame(3, $ergebnis['gesperrt']);
        $this->assertSame(['Test Verstorben: Bank meldet „verstorben“, bitte von Hand klären'], $ergebnis['uebersprungen']);

        $text = fn (string $name): string => (string) DB::table('nachricht as n')->join('ruecklastschrift_mitteilung as m', 'm.nachricht_id', '=', 'n.id')
            ->where('m.ruecklastschrift_id', $z[$name]['ruecklastschrift'])->value('n.inhalt_text');
        // Konto erloschen: Gebühr weitergegeben, Bitte um neue Bankverbindung
        $this->assertStringContainsString('am 09.12.2026 zurückgegeben (Grund laut Bank: Konto erloschen)', $text('Erloschen'));
        $this->assertStringContainsString('hat uns die Bank 3,00 € berechnet', $text('Erloschen'));
        $this->assertStringContainsString('Insgesamt offen: **27,00 €**', $text('Erloschen'));
        $this->assertStringContainsString('Bitte teilen Sie uns Ihre aktuelle Bankverbindung mit', $text('Erloschen'));
        $this->assertStringContainsString('DE02 1203 0000 0000 2020 51', $text('Erloschen'));
        // Deckung (Mandat aktiv): erneuter Einzug angekündigt (4.12.2026), keine Gebühr
        $this->assertStringContainsString('Wir versuchen den Einzug mit unserer nächsten Lastschrift noch einmal', $text('Deckung'));
        $this->assertStringNotContainsString('berechnet', $text('Deckung'));
        $this->assertStringNotContainsString('Bankverbindung mit', $text('Deckung'));
        // Widerspruch: Bitte um Überweisung
        $this->assertStringContainsString('Sie haben der Lastschrift widersprochen', $text('Widerspruch'));
        $this->assertStringNotContainsString('noch einmal', $text('Widerspruch'));
        $this->assertSame(1, DB::table('nachricht_ausgang as a')->join('ruecklastschrift_mitteilung as m', 'm.nachricht_id', '=', 'a.nachricht_id')
            ->where('m.ruecklastschrift_id', $z['Deckung']['ruecklastschrift'])->whereNull('a.entschieden_am')->count(), 'wartet im Ausgang');

        // Mahnsperre bis einschließlich 23.12.2026; eine bestehende Sperre bleibt
        $sperre = DB::selectOne('select lower(gueltig)::text as ab, upper(gueltig)::text as bis, grund from mahnsperre where partner_id = ?', [$z['Deckung']['partner']]);
        $this->assertNotNull($sperre);
        $this->assertSame(['2026-12-10', '2026-12-24'], [$sperre->ab, $sperre->bis]);
        $this->assertStringContainsString('Rücklastschrift mitgeteilt', (string) $sperre->grund);

        // Noch einmal: schon angeschrieben. Verworfen: erneut möglich, die Sperre wird nicht doppelt gesetzt
        $stand = $dienst->stand($ids);
        // Der Tag des Schreibens ist der Tag, an dem die Datenbank es angelegt hat (keine Testuhr)
        $this->assertSame(['am' => (string) DB::scalar('select current_date::text'), 'im_ausgang' => true], $stand[$z['Deckung']['ruecklastschrift']]);
        $this->assertArrayNotHasKey($z['Verstorben']['ruecklastschrift'], $stand);
        $nochmal = $dienst->anschreiben($this->kasse, [$z['Deckung']['ruecklastschrift']], ['email' => $vorlage]);
        $this->assertSame([0, ['Test Deckung: schon angeschrieben']], [$nochmal['erzeugt'], $nochmal['uebersprungen']]);
        $nachricht = (int) DB::table('ruecklastschrift_mitteilung')->where('ruecklastschrift_id', $z['Deckung']['ruecklastschrift'])->value('nachricht_id');
        app(Ausgang::class)->verwerfen($this->kasse, [$nachricht]);
        $this->assertArrayNotHasKey($z['Deckung']['ruecklastschrift'], $dienst->stand($ids));
        $this->assertSame(['erzeugt' => 1, 'gesperrt' => 0, 'uebersprungen' => []], $dienst->anschreiben($this->kasse, [$z['Deckung']['ruecklastschrift']], ['email' => $vorlage]));
        $this->assertSame(1, DB::table('mahnsperre')->where('partner_id', $z['Deckung']['partner'])->count());

        // Die Datenbank verknüpft nur Mitteilungen zur Rücklastschrift
        DB::beginTransaction();
        try {
            DB::table('ruecklastschrift_mitteilung')->insert(['ruecklastschrift_id' => $z['Verstorben']['ruecklastschrift'],
                'nachricht_id' => DB::table('nachricht')->where('zweck', '<>', 'ruecklastschrift')->value('id') ?? 0]);
            $this->fail('fremde Nachricht');
        } catch (QueryException) {
        } finally {
            DB::rollBack();
        }
    }

    #[Test]
    public function ruecklastschrift_anschreiben_ueber_die_arbeitsliste(): void
    {
        Filament::setCurrentPanel('verwaltung');
        ['zahler' => $z, 'vorlage' => $vorlage] = $this->ruecklaeuferJeGrund();
        $this->anmelden(Rolle::Kasse);
        $forderung = fn (string $name): string => (string) DB::table('forderung')->where('mitgliedschaft_id', $z[$name]['mitgliedschaft'])->where('entstehungsgrund', '<>', 'ruecklastschriftgebuehr')->value('id');

        Livewire::test(Lastschriftseite::class, ['ruecklaeufer' => true])
            ->assertActionVisible(TestAction::make('anschreiben')->table()->bulk())
            ->selectTableRecords([$forderung('Deckung'), $forderung('Verstorben')])
            ->callAction(TestAction::make('anschreiben')->table()->bulk(), ['email' => $vorlage, 'brief' => $vorlage])
            ->assertNotified('1 Schreiben erzeugt, 1 Mahnsperren gesetzt')
            ->assertSee('im Ausgang');
        $this->assertSame(1, DB::table('ruecklastschrift_mitteilung')->count());

        // Im Lauf (nicht in der Arbeitsliste) gibt es die Aktion nicht; dafür führt ein Knopf mit der Zahl der offenen Fälle hin
        Livewire::test(Lastschriftseite::class, ['lauf' => (int) DB::table('lastschriftlauf')->value('id')])
            ->assertActionHidden(TestAction::make('anschreiben')->table()->bulk())
            ->assertActionVisible(TestAction::make('ruecklaeufer')->table())
            ->assertActionExists(TestAction::make('ruecklaeufer')->table(), fn (Action $action): bool => (int) $action->getBadge() === count(app(Ruecklastschriften::class)->offen()))
            ->callAction(TestAction::make('ruecklaeufer')->table())
            ->assertSet('ruecklaeufer', true)
            ->assertActionHidden(TestAction::make('ruecklaeufer')->table())
            ->assertActionVisible(TestAction::make('anschreiben')->table()->bulk());
    }

    #[Test]
    public function datenbank_sichert_reihenfolge_vier_augen_und_einmaligkeit(): void
    {
        $this->mitglied('Datenbank');
        $this->beitragslauf();
        $lauf = $this->laeufe->erstellen($this->kasse, '2026-12-07', '2026-12-31');
        $position = DB::table('lastschriftlauf_position')->where('lastschriftlauf_id', $lauf)->first();
        $this->assertNotNull($position);

        $versuche = [
            // Freigabe durch den Ersteller ohne Kennzeichen
            fn () => DB::table('lastschriftlauf_ereignis')->insert(['lastschriftlauf_id' => $lauf, 'ereignis' => 'freigegeben', 'von' => $this->kasse]),
            // zweimal „erstellt“
            fn () => DB::table('lastschriftlauf_ereignis')->insert(['lastschriftlauf_id' => $lauf, 'ereignis' => 'erstellt', 'von' => $this->kasse]),
            // Position ändern
            fn () => DB::table('lastschriftlauf_position')->where('id', $position->id)->update(['betrag' => '1.00']),
            // dieselbe Forderung in einem zweiten Lauf
            function () use ($position): void {
                $zweiter = (int) DB::selectOne("insert into lastschriftlauf (faelligkeit, auswahl_bis, glaeubiger_id, name_bei_bank, anzahl, summe, erstellt_von)
                    values ('2026-12-08', '2026-12-31', 'DE98ZZZ09999999999', 'Test', 1, 24, ?) returning id", [$this->kasse])->id;
                DB::table('lastschriftlauf_position')->insert(['lastschriftlauf_id' => $zweiter] + array_diff_key((array) $position, ['id' => 0, 'lastschriftlauf_id' => 0]));
            },
        ];
        foreach ($versuche as $i => $versuch) {
            DB::beginTransaction();
            try {
                $versuch();
                $this->fail("Versuch {$i} hätte scheitern müssen");
            } catch (QueryException) {
            } finally {
                DB::rollBack();
            }
        }
        $this->assertSame(1, DB::table('lastschriftlauf')->count());
    }

    #[Test]
    public function seite_erstellen_und_freigeben_mit_rechten(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->mitglied('Seite');
        $this->mitglied('Ohnemandat', iban: null);
        $this->beitragslauf();
        $parameter = ['termin' => '2026-12-07', 'bis' => '2026-12-31'];

        // Die Mitgliederverwaltung sieht keine Lastschriften
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $this->get(Lastschriftseite::getUrl($parameter))->assertForbidden();

        // Kasse: Vorschau mit voller IBAN, Problemfall mit Grund, Lauf erstellen
        $this->anmelden(Rolle::Kasse);
        $seite = Livewire::test(Lastschriftseite::class, $parameter)
            ->assertSee('Einziehbar: 1 Lastschriften über 24,00 €')
            ->assertSee('DE89 3704 0044 0532 0130 00')
            ->assertSee('kein SEPA-Mandat')
            ->callAction(TestAction::make('erstellen')->table(), ['kommentar' => 'Dezember-Einzug (Test)'])
            ->assertNotified('Lastschriftlauf erstellt')
            ->assertSee('Angezeigt wird die gespeicherte Momentaufnahme')
            ->assertSee('Test Seite')
            ->assertActionHidden(TestAction::make('erstellen')->table())
            ->assertActionVisible(TestAction::make('freigeben')->table());
        $lauf = $seite->get('lauf');
        $this->assertIsInt($lauf);

        // Vorstand: IBAN nur gekürzt, darf freigeben
        $this->anmelden(Rolle::Vorstand);
        Livewire::test(Lastschriftseite::class, ['lauf' => $lauf])
            ->assertSee('DE89 … 3000')
            ->assertDontSee('DE89 3704')
            ->assertActionDisabled(TestAction::make('verwerfen')->table())
            ->callAction(TestAction::make('freigeben')->table())
            ->assertNotified('Lastschriftlauf freigegeben')
            ->assertSee('Status: <strong>freigegeben, Datei offen</strong>; freigegeben von', false)
            ->assertActionHidden(TestAction::make('freigeben')->table())
            ->assertActionDisabled(TestAction::make('datei')->table());

        // Kasse: Datei erzeugen, herunterladen, Einreichung bestätigen
        $konto = $this->einzugskonto();
        $this->anmelden(Rolle::Kasse);
        Livewire::test(Lastschriftseite::class, ['lauf' => $lauf])
            ->callAction(TestAction::make('datei')->table(), ['geldkonto' => $konto])
            ->assertNotified('Lastschriftdatei erzeugt')
            ->assertSee("Datei FUNDUS-L{$lauf}-D1 (pain.008.001.08)")
            ->callAction(TestAction::make('herunterladen')->table())
            ->assertFileDownloaded("FUNDUS-L{$lauf}-D1.xml")
            ->callAction(TestAction::make('eingereicht')->table(), ['tag' => '2026-11-18'])
            ->assertNotified('Einreichung bestätigt')
            ->assertSee('eingereicht am 18.11.2026')
            ->assertActionHidden(TestAction::make('verwerfen')->table())
            ->assertActionHidden(TestAction::make('datei')->table())
            ->assertActionVisible(TestAction::make('gutschrift')->table());

        $umsatz = $this->gutschriftGebucht($konto, '24.00');
        Livewire::test(Lastschriftseite::class, ['lauf' => $lauf])
            ->callAction(TestAction::make('gutschrift')->table(), ['umsaetze' => [$umsatz]])
            ->assertNotified('Sammelgutschrift zugeordnet')
            ->assertSee('Status: <strong>gutgeschrieben</strong>', false)
            ->assertActionHidden(TestAction::make('gutschrift')->table());
    }

    #[Test]
    public function abschluss_erst_nach_der_widerspruchsfrist_mit_bericht(): void
    {
        $bleibt = $this->mitglied('Bleibt');
        $zurueck = $this->mitglied('Zurueck', iban: 'DE12500105170648489890');
        $this->beitragslauf();
        [$lauf] = $this->gutgeschriebenerLauf('48.00');

        // Bis zum Ende der Widerspruchsfrist ist die Zahlung vorläufig, Abschluss geht nicht
        Carbon::setTestNow('2026-12-10 10:00:00');
        $konto = app(Mitgliedskonto::class)->fuerPartner($bleibt['partner'], '2026-12-10');
        $this->assertSame('2027-02-01', $konto['forderungen'][0]['vorlaeufig_bis']);
        app(Ruecklastschriften::class)->erfassen($this->kasse, $this->position($lauf, $zurueck['mitgliedschaft']), 'MD06', '2026-12-09', null, true);
        try {
            $this->laeufe->abschliessen($this->kasse, $lauf, '2026-12-10');
            $this->fail('Abschluss vor Fristende');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('frühestens am 01.02.2027', $e->getMessage());
        }
        // Auch die Datenbank lehnt es ab
        try {
            DB::beginTransaction();
            DB::table('lastschriftlauf_ereignis')->insert(['lastschriftlauf_id' => $lauf, 'ereignis' => 'abgeschlossen', 'von' => $this->kasse, 'tag' => '2027-01-31']);
            $this->fail('Abschluss vor Fristende in der Datenbank');
        } catch (QueryException $e) {
            $this->assertStringContainsString('frühestens am 01.02.2027', $e->getMessage());
        } finally {
            DB::rollBack();
        }
        $this->assertSame([], $this->laeufe->abzuschliessen());

        // Nach der Frist: Arbeitsliste, Bericht, Abschluss
        Carbon::setTestNow('2027-02-01 10:00:00');
        $this->assertSame([$lauf], array_map(fn (\stdClass $l): int => (int) $l->id, $this->laeufe->abzuschliessen()));
        $this->assertSame([
            'eingereicht' => 2, 'eingereicht_summe' => '48.00', 'ausgeschlossen' => 0, 'gutgeschrieben' => 2, 'gutgeschrieben_summe' => '48.00',
            'zurueck' => 1, 'zurueck_summe' => '24.00', 'verblieben' => 1, 'verblieben_summe' => '24.00', 'noch_offen' => 1,
        ], $this->laeufe->bericht($lauf));
        $this->laeufe->abschliessen($this->kasse, $lauf, '2027-02-01', 'Frist abgelaufen (Test)');
        $kopf = collect($this->laeufe->laeufe())->firstWhere('id', $lauf);
        $this->assertNotNull($kopf);
        $this->assertSame('abgeschlossen', $kopf->status);
        $this->assertSame('2027-02-01', $kopf->abgeschlossen_am);
        $this->assertNull(app(Mitgliedskonto::class)->fuerPartner($bleibt['partner'], '2027-02-01')['forderungen'][0]['vorlaeufig_bis']);
        $this->assertSame([], $this->laeufe->abzuschliessen());

        // Danach: Rücklastschrift wegen fehlenden Mandats geht weiter (13 Monate), das Mandat bleibt genutzt (Folgelastschrift)
        app(Ruecklastschriften::class)->erfassen($this->kasse, $this->position($lauf, $bleibt['mitgliedschaft']), 'MD01', '2027-02-01', null, false);
        $v = $this->laeufe->vorschau('2027-02-15', '2027-02-15');
        $this->assertSame(['RCUR'], array_column($v['einziehbar'], 'sequenz'));
        try {
            $this->laeufe->abschliessen($this->kasse, $lauf, '2027-02-01');
            $this->fail('zweimal abschließen');
        } catch (QueryException $e) {
            $this->assertStringContainsString('nach „abgeschlossen“ nicht möglich', $e->getMessage());
        }
    }

    #[Test]
    public function abschluss_ueber_die_seite(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->mitglied('Seite');
        $this->beitragslauf();
        [$lauf] = $this->gutgeschriebenerLauf('24.00');
        $this->anmelden(Rolle::Kasse);

        Carbon::setTestNow('2026-12-10 10:00:00');
        Livewire::test(Lastschriftseite::class, ['lauf' => $lauf])
            ->assertSee('Widerspruchsfrist (8 Wochen) bis 01.02.2027')
            ->assertActionDisabled(TestAction::make('abschliessen')->table());

        Carbon::setTestNow('2027-02-01 10:00:00');
        $liste = array_column(Arbeitslisten::fuer((int) auth()->id()), null, 'titel');
        $this->assertSame(1, $liste['Lastschriftläufe abschließen']['anzahl']);
        Livewire::test(Lastschriftseite::class, ['lauf' => $lauf])
            ->callAction(TestAction::make('abschliessen')->table(), ['tag' => '2027-02-01'])
            ->assertNotified('Lastschriftlauf abgeschlossen')
            ->assertSee('Abgeschlossen am 01.02.2027')
            ->assertSee('verblieben 1 über 24,00 €')
            ->assertActionHidden(TestAction::make('abschliessen')->table());
    }

    /**
     * 10.12.2026 (Fachkonzept 8.4, Beispiel 1 in 10.4): „Umsatz buchen“ legt eine Rückbuchung mit Entgelt der Bank
     * als zwei Zeilen an, der Beitrag mit der Kategorie seiner Beitragsart, das Entgelt mit „kassenbuch.kategorie_bankgebuehr“.
     */
    #[Test]
    public function umsatz_buchen_teilt_die_rueckbuchung_in_beitrag_und_entgelt(): void
    {
        Storage::fake('dokumente');
        $widerspruch = $this->mitglied('Widerspruch');
        $this->beitragslauf();
        [$lauf] = $this->gutgeschriebenerLauf('24.00');
        $position = $this->position($lauf, $widerspruch['mitgliedschaft']);
        $beitrag = (int) DB::table('buchungskategorie_zustand')->where('bezeichnung', 'Beiträge (Test)')->value('buchungskategorie_id');
        app(Beitragsarten::class)->fortschreiben($this->art, '2026-01-01', ['buchungskategorie_id' => $beitrag], kommentar: 'Test');
        $entgelt = app(Buchungskategorien::class)->mitSphaere('2026-01-01', 'Bankgebühr', Richtung::Ausgabe, Sphaere::Vermoegensverwaltung);

        Carbon::setTestNow('2026-12-10 10:00:00');
        $pfad = tempnam(sys_get_temp_dir(), 'camt').'.xml';
        file_put_contents($pfad, self::camt053([
            ['tag' => '2026-12-08', 'betrag' => '-26.13', 'name' => 'Test Widerspruch', 'iban' => 'DE89370400440532013000', 'zweck' => 'RUECKLASTSCHRIFT', 'ref' => 'R-1', 'rueck' => true,
                'e2e' => "FUNDUS-L{$lauf}-P{$position}", 'grund' => 'MD06', 'original' => '24.00', 'gebuehr' => '2.13'],
            ['tag' => '2026-12-09', 'betrag' => '-10.00', 'name' => 'Testbank', 'zweck' => 'Auslandsüberweisung', 'ref' => 'R-2', 'gebuehr' => '1.50'],
            ['tag' => '2026-12-09', 'betrag' => '-4.90', 'name' => 'Erika Beispiel', 'zweck' => 'Auslagenerstattung', 'ref' => 'R-3'],
        ], anfang: '24.00'));
        app(Kontoauszuege::class)->einlesen($pfad, 'auszug-dezember.xml');
        $id = fn (string $ref): int => (int) DB::table('kontoumsatz')->where('bankreferenz', $ref)->value('id');

        $dienst = app(Bankgebuehren::class);
        $this->assertSame(['betrag' => '-24.00', 'gebuehr' => '-2.13', 'kategorie' => $beitrag, 'gebuehr_kategorie' => $entgelt, 'ruecklastschrift' => true],
            $dienst->aufteilung($id('R-1')));
        $this->assertSame(['betrag' => '-8.50', 'gebuehr' => '-1.50', 'kategorie' => null, 'gebuehr_kategorie' => $entgelt, 'ruecklastschrift' => false],
            $dienst->aufteilung($id('R-2')));
        $this->assertNull($dienst->aufteilung($id('R-3')));
        // Mehrere Bezeichnungen: Es gilt die erste, die es gibt
        $this->parameter(['kassenbuch.kategorie_bankgebuehr' => 'Gibt es nicht; Bankgebühr']);
        $this->assertSame($entgelt, $dienst->kategorie('2026-12-08'));

        Filament::setCurrentPanel('verwaltung');
        $this->anmelden(Rolle::Kasse);
        $zurueck = Repeater::fake();
        try {
            $zeilen = fn (string $ref): array => array_map(fn (array $z): array => [$z['betrag'], $z['kategorie'] === null ? null : (int) $z['kategorie'], $z['sphaere'], $z['text']],
                array_values(Livewire::test(Kontoumsatzliste::class)
                    ->mountAction(TestAction::make('buchen')->table(Kontoumsatz::liste()->findOrFail($id($ref))))
                    ->get('mountedActions')[0]['data']['zeilen']));
            $this->assertSame([['-24,00', $beitrag, 'ideell', null], ['-2,13', $entgelt, 'vermoegensverwaltung', 'Rücklastschriftgebühr']], $zeilen('R-1'));
            $this->assertSame([['-8,50', null, null, null], ['-1,50', $entgelt, 'vermoegensverwaltung', 'Entgelt der Bank']], $zeilen('R-2'));
            $this->assertCount(1, $zeilen('R-3'));
        } finally {
            $zurueck();
        }
    }

    #[Test]
    public function ruecklaeufer_aus_dem_kontoauszug_uebernehmen(): void
    {
        Storage::fake('dokumente');
        $erloschen = $this->mitglied('Erloschen');
        $fremd = $this->mitglied('Fremdgrund', iban: 'DE12500105170648489890');
        $this->beitragslauf();
        [$lauf] = $this->gutgeschriebenerLauf('48.00');
        $pErloschen = $this->position($lauf, $erloschen['mitgliedschaft']);
        $pFremd = $this->position($lauf, $fremd['mitgliedschaft']);

        Carbon::setTestNow('2026-12-10 10:00:00');
        $pfad = tempnam(sys_get_temp_dir(), 'camt').'.xml';
        file_put_contents($pfad, self::camt053([
            ['tag' => '2026-12-08', 'betrag' => '-27.50', 'name' => 'Test Erloschen', 'iban' => 'DE89370400440532013000', 'zweck' => 'RUECKLASTSCHRIFT', 'ref' => 'R-1', 'rueck' => true,
                'e2e' => "FUNDUS-L{$lauf}-P{$pErloschen}", 'grund' => 'AC04'],
            ['tag' => '2026-12-09', 'betrag' => '-24.00', 'name' => 'Test Fremdgrund', 'iban' => 'DE12500105170648489890', 'zweck' => 'RUECKLASTSCHRIFT', 'ref' => 'R-2', 'rueck' => true,
                'e2e' => "FUNDUS-L{$lauf}-P{$pFremd}", 'grund' => 'FF01', 'gebuehr' => '2.95'],
            ['tag' => '2026-12-09', 'betrag' => '-4.90', 'name' => 'Erika Beispiel', 'iban' => self::MITGLIED_IBAN, 'zweck' => 'Auslagenerstattung', 'ref' => 'R-3'],
        ], anfang: '48.00'));
        app(Kontoauszuege::class)->einlesen($pfad, 'auszug-dezember.xml');
        $this->assertSame(['AC04', 'FF01', null], DB::table('kontoumsatz')->where('betrag', '<', 0)->orderBy('buchungstag')->orderBy('id')->pluck('rueckgabegrund')->all());

        // Zwei Rückläufer erkannt, der dritte Posten ist keine Lastschrift
        $rueck = app(Ruecklastschriften::class);
        $vorschlaege = $rueck->ausKontoauszug();
        $this->assertSame([[$pErloschen, 'AC04', 'Konto erloschen', true], [$pFremd, 'FF01', null, false]],
            array_map(fn (array $v): array => [$v['position_id'], $v['code'], $v['grund'], $v['sperren']], $vorschlaege));

        // Gebühr: erst aus der Differenz (27,50 statt 24,00 €), sonst aus dem Entgelt der Bank; je Position auch beim Erfassen von Hand
        $this->assertSame(['3.50', '2.95'], array_column($vorschlaege, 'gebuehr'));
        $this->assertSame('3.50', $rueck->gebuehrVorschlag($pErloschen, $vorschlaege[0]['kontoumsatz_id']));

        // Ein unbekannter Grund wird nicht übernommen, der bekannte schon (mit Sperre und Rückbuchung)
        try {
            $rueck->uebernehmen($this->kasse, [$vorschlaege[1]['kontoumsatz_id']]);
            $this->fail('unbekannter Grund');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('FF01', $e->getMessage());
        }
        try {
            $rueck->uebernehmen($this->kasse, [$vorschlaege[0]['kontoumsatz_id']], gebuehren: true);
            $this->fail('Weiterbelastung nicht eingeschaltet');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('nicht weiter', $e->getMessage());
        }
        $this->parameter(['lastschrift.gebuehr_weiterbelasten' => true]);
        $this->assertSame(1, $rueck->uebernehmen($this->kasse, [$vorschlaege[0]['kontoumsatz_id']], gebuehren: true));
        $this->assertSame(['3.50', 'ueberweisung'], array_values((array) DB::selectOne('select f.betrag::text, f.zahlweise from ruecklastschrift_gebuehr g join forderung f on f.id = g.forderung_id')));
        $r = DB::table('ruecklastschrift')->where('lastschriftlauf_position_id', $pErloschen)->first();
        $this->assertNotNull($r);
        $this->assertSame(['AC04', '2026-12-08', $vorschlaege[0]['kontoumsatz_id'], true],
            [$r->grund_code, (string) $r->rueckgabetag, (int) $r->kontoumsatz_id, $r->mandat_gesperrt]);
        $this->assertSame([$pFremd], array_column($rueck->ausKontoauszug(), 'position_id'));

        // Seite: Knopf mit Anzahl, Übernahme des Rests scheitert am unbekannten Grund
        Filament::setCurrentPanel('verwaltung');
        $this->anmelden(Rolle::Kasse);
        $liste = array_column(Arbeitslisten::fuer((int) auth()->id()), null, 'titel');
        $this->assertSame(1, $liste['Rückläufer im Kontoauszug']['anzahl']);
        Livewire::test(Lastschriftseite::class, ['ruecklaeufer' => true])
            ->assertActionVisible(TestAction::make('kontoauszug')->table())
            ->callAction(TestAction::make('kontoauszug')->table(), ['umsaetze' => [$vorschlaege[1]['kontoumsatz_id']]])
            ->assertNotNotified('1 Rücklastschriften übernommen');

        // Kontoumsätze: In der Zeile des Rückläufers führt ein Link zur Übernahme, genau dieser Umsatz ist vorgewählt
        $offen = $vorschlaege[1]['kontoumsatz_id'];
        $auslage = (int) DB::table('kontoumsatz')->where('betrag', '-4.90')->value('id');
        $liste = Livewire::test(Kontoumsatzliste::class)
            ->assertActionVisible(TestAction::make('ruecklastschrift')->table(Kontoumsatz::liste()->findOrFail($offen)))
            ->assertActionHidden(TestAction::make('ruecklastschrift')->table(Kontoumsatz::liste()->findOrFail($auslage)))
            ->assertActionEnabled(TestAction::make('ruecklastschrift')->table(Kontoumsatz::liste()->findOrFail($offen)));
        $url = Lastschriftseite::getUrl(['ruecklaeufer' => 1, 'action' => 'kontoauszug', 'actionArguments' => ['umsatz' => $offen]]);
        $liste->assertActionHasUrl(TestAction::make('ruecklastschrift')->table(Kontoumsatz::liste()->findOrFail($offen)), $url);
        Livewire::test(Lastschriftseite::class, ['ruecklaeufer' => true])
            ->mountAction(TestAction::make('kontoauszug')->table()->arguments(['umsatz' => $offen]))
            ->assertSchemaStateSet(['umsaetze' => [$offen]]);
    }

    #[Test]
    public function vorabankuendigung_mit_dauerankuendigung(): void
    {
        $vorab = app(Vorabankuendigungen::class);
        $a = $this->mitglied('Erst');
        app(Partnerverwaltung::class)->emailHinzufuegen($a['partner'], '2026-01-01', 'erst@example.org');
        // ohne E-Mail und Anschrift; Mandatsänderung aus dem Altdatenimport (doppelte Referenz, 6.5)
        $b = $this->mitglied('Zweit', iban: 'DE12500105170648489890', bisherigeReferenz: 'ALT-7');
        $this->beitragslauf();
        $lauf = $this->laeufe->erstellen($this->kasse, '2026-12-07', '2026-12-31');

        // Was offen ist, mit Zustellweg und Platzhaltern für die Vorlage
        $offen = array_column($vorab->offen($lauf), null, 'sepa_mandat_id');
        $this->assertCount(2, $offen);
        $o = $offen[(int) $a['mandat']];
        $this->assertSame(['dauer', 'erste Ankündigung', '24.00'], [$o['art'], $o['grund'], $o['betrag']]);
        $this->assertSame('email', $o['zustellweg']->kanal);
        $this->assertSame('24,00 €', $o['werte']['betrag']);
        // Nur Werte, den Satz schreibt die Vorlage (23.11.2026)
        $this->assertSame(['07.12.2026', '07.12.', 'ja'], [$o['werte']['faelligkeit'], $o['werte']['faelligkeit_jaehrlich'], $o['werte']['dauerankuendigung']]);
        $this->assertSame('DE89 **** 3000', $o['werte']['iban_gekuerzt']);
        $this->assertSame('DE98ZZZ09999999999', $o['werte']['glaeubiger_id']);
        $this->assertFalse($offen[(int) $b['mandat']]['zustellweg']->wirdVersendet());
        // Die erste Ankündigung nach einer Mandatsänderung nennt neue und bisherige Referenz (8.2)
        $this->assertSame('', $o['werte']['bisherige_mandatsreferenz']);
        $this->assertSame('Mandatsänderung, erste Ankündigung (bisher ALT-7)', $offen[(int) $b['mandat']]['grund']);
        $this->assertSame('ALT-7', $offen[(int) $b['mandat']]['werte']['bisherige_mandatsreferenz']);

        // Erst nach der Freigabe (8.3), sagt die Datenbank
        try {
            DB::beginTransaction();
            $vorab->vermerken($this->kasse, $lauf, [(int) $a['mandat'] => 'Ankündigung (Test)']);
            $this->fail('vor der Freigabe');
        } catch (QueryException $e) {
            $this->assertStringContainsString('nach der Freigabe', $e->getMessage());
        } finally {
            DB::rollBack();
        }
        $this->laeufe->freigeben($this->vorstand, $lauf);
        $stand = $vorab->stand($lauf);
        $this->assertSame([2, 2, '2026-11-23', false], [$stand['mandate'], $stand['offen'], $stand['spaetestens'], $stand['zu_spaet']]);
        $this->assertTrue($vorab->stand($lauf, '2026-11-24')['zu_spaet']);

        // Seite und Arbeitsliste zeigen, was offen ist
        Filament::setCurrentPanel('verwaltung');
        $this->anmelden(Rolle::Kasse);
        Livewire::test(Lastschriftseite::class, ['lauf' => $lauf])
            ->assertSee('Vorabankündigung: 0 von 2 Zahlern angekündigt')
            ->assertSee('rechtzeitig bis 23.11.2026');
        $liste = array_column(Arbeitslisten::fuer((int) auth()->id()), null, 'titel');
        $this->assertSame(2, $liste['Vorabankündigungen offen']['anzahl']);
        $this->assertStringContainsString('lauf='.$lauf, $liste['Vorabankündigungen offen']['url']);

        try {
            $vorab->vermerken($this->kasse, $lauf, [(int) $b['mandat'] => 'Ankündigung (Test)']);
            $this->fail('nicht zustellbar');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('nicht zustellbar', $e->getMessage());
        }
        $this->assertSame(1, $vorab->vermerken($this->kasse, $lauf, [(int) $a['mandat'] => 'Ankündigung (Test)']));
        $zeile = DB::table('vorabankuendigung')->first();
        $this->assertNotNull($zeile);
        $this->assertSame(['email', 'erst@example.org', '24.00', '2026-12-07'], [$zeile->kanal, $zeile->ziel, $zeile->betrag, $zeile->termin]);
        $this->assertSame([(int) $b['mandat']], array_column($vorab->offen($lauf), 'sepa_mandat_id'));
        $this->assertSame(1, $vorab->stand($lauf)['angekuendigt']);
        try {
            $vorab->vermerken($this->kasse, $lauf, [(int) $a['mandat'] => 'noch einmal']);
            $this->fail('doppelt');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('keine Vorabankündigung (mehr)', $e->getMessage());
        }

        // Nächstes Jahr: gleicher Betrag, Termin und Bankverbindung, die Dauerankündigung deckt den Lauf ab
        app(Lastschriftdateien::class)->erzeugen($this->kasse, $lauf, $this->einzugskonto());
        app(Lastschriftdateien::class)->eingereicht($this->kasse, $lauf, '2026-11-18');
        Carbon::setTestNow('2027-11-01 10:00:00');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2027, null);
        $lauf2 = $this->laeufe->erstellen($this->kasse, '2027-12-07', '2027-12-31');
        $this->assertSame([(int) $b['mandat']], array_column($vorab->offen($lauf2), 'sepa_mandat_id'));
        $this->assertSame(1, $vorab->stand($lauf2)['durch_dauer']);

        // Anderer Termin: neu ankündigen
        $this->laeufe->verwerfen($this->kasse, $lauf2, 'Termin falsch (Test)');
        $lauf3 = $this->laeufe->erstellen($this->kasse, '2027-12-08', '2027-12-31');
        $this->assertSame('Termin geändert (bisher 07.12.)', array_column($vorab->offen($lauf3), 'grund', 'sepa_mandat_id')[(int) $a['mandat']]);

        // Ohne Dauerankündigung wird jeder Lauf einzeln angekündigt
        $this->parameter(['lastschrift.dauerankuendigung' => false], '2027-01-01');
        $o = array_column($vorab->offen($lauf3), null, 'sepa_mandat_id')[(int) $a['mandat']];
        $this->assertSame(['einzeln', 'Einzelankündigung', '08.12.2027', ''], [$o['art'], $o['grund'], $o['werte']['faelligkeit'], $o['werte']['dauerankuendigung']]);
    }

    #[Test]
    public function vorabankuendigung_ueber_vorlage_erzeugen(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $a = $this->mitglied('Erst');
        app(Partnerverwaltung::class)->emailHinzufuegen($a['partner'], '2026-01-01', 'erst@example.org');
        $this->mitglied('Zweit', iban: 'DE12500105170648489890'); // nicht erreichbar
        $this->beitragslauf();
        $lauf = $this->laeufe->erstellen($this->kasse, '2026-12-07', '2026-12-31');
        $this->laeufe->freigeben($this->vorstand, $lauf);

        $this->anmelden(Rolle::Vorsitz);
        $vorlage = app(Vorlagen::class)->anlegen('vorabankuendigung', 'email', '2026-01-01', 'Vorabankündigung (Test)', 'Lastschrift {{#wenn dauerankuendigung}}jährlich am {{faelligkeit_jaehrlich}}, erstmals am {{/wenn}}{{faelligkeit}}',
            'Wir ziehen {{betrag}} von {{iban_gekuerzt}} ein (Mandat {{mandatsreferenz}}, Gläubiger-ID {{glaeubiger_id}}).');

        $this->anmelden(Rolle::Kasse);
        Livewire::test(Lastschriftseite::class, ['lauf' => $lauf])
            ->assertActionVisible(TestAction::make('vorab')->table())
            ->callAction(TestAction::make('vorab')->table(), ['email' => $vorlage])
            ->assertNotified('1 Vorabankündigungen erzeugt');

        $v = DB::table('vorabankuendigung')->first();
        $this->assertNotNull($v);
        $this->assertNotNull($v->nachricht_id);
        $this->assertSame((int) $a['mandat'], (int) $v->sepa_mandat_id);
        $text = (string) DB::table('nachricht')->where('id', $v->nachricht_id)->value('inhalt_text');
        $this->assertStringContainsString('Wir ziehen 24,00 € von DE89 **** 3000 ein', $text);
        $this->assertStringContainsString('Lastschrift jährlich am 07.12., erstmals am 07.12.2026', (string) DB::table('nachricht')->where('id', $v->nachricht_id)->value('betreff'));
        $this->assertNull($v->nachricht, 'Der Wortlaut steht nur an der Nachricht');
        $vorab = app(Vorabankuendigungen::class);
        $this->assertSame([1, 1, 0], [$vorab->stand($lauf)['offen'], $vorab->stand($lauf)['im_ausgang'], $vorab->stand($lauf)['angekuendigt']]);

        // Verworfen: wieder offen und neu erzeugbar; freigegeben: angekündigt
        $ich = (int) auth()->id();
        app(Ausgang::class)->verwerfen($ich, [(int) $v->nachricht_id]);
        $this->assertSame([2, 0], [$vorab->stand($lauf)['offen'], $vorab->stand($lauf)['im_ausgang']]);
        $this->assertSame(1, $vorab->erzeugen($ich, $lauf, ['email' => $vorlage])['erzeugt']);
        $neu = (int) DB::table('vorabankuendigung')->max('nachricht_id');

        // Pflichtangaben bleiben stehen
        $bearbeitung = app(Nachrichtbearbeitung::class);
        $e = $bearbeitung->entwurf($neu);
        foreach (['24,00' => '25,00', 'Mandat ' => 'x', '07.12.2026' => '08.12.2026'] as $alt => $ersatz) {
            $text = $alt === 'Mandat ' ? 'Wir ziehen 24,00 € ein.' : str_replace($alt, $ersatz, $e['text']);
            try {
                $bearbeitung->speichern($ich, $neu, str_replace($alt, $ersatz, $e['betreff']), $text);
                $this->fail($alt);
            } catch (\DomainException $f) {
                $this->assertStringContainsString('müssen stehen bleiben', $f->getMessage());
            }
        }
        $bearbeitung->speichern($ich, $neu, $e['betreff'], $e['text']."\n\nBitte sorgen Sie für Deckung.", $e['stand']);
        app(Ausgang::class)->freigeben($ich, [$neu]);
        $this->assertSame([1, 0, 1], [$vorab->stand($lauf)['offen'], $vorab->stand($lauf)['im_ausgang'], $vorab->stand($lauf)['angekuendigt']]);
    }

    /** Audit 22.12.2026, N9: Nach dem Einreichen stand ein ✓ hinter „Vorab ankündigen“, obwohl die Mail noch im Ausgang lag */
    #[Test]
    public function nach_dem_einreichen_bleibt_eine_unversendete_ankuendigung_sichtbar(): void
    {
        $a = $this->mitglied('Erst');
        app(Partnerverwaltung::class)->emailHinzufuegen($a['partner'], '2026-01-01', 'erst@example.org');
        $this->beitragslauf();
        $lauf = $this->laeufe->erstellen($this->kasse, '2026-12-07', '2026-12-31');
        $this->laeufe->freigeben($this->vorstand, $lauf);
        $this->anmelden(Rolle::Vorsitz);
        $vorlage = app(Vorlagen::class)->anlegen('vorabankuendigung', 'email', '2026-01-01', 'Vorab (Test)', 'Lastschrift', 'Wir ziehen {{betrag}} am {{faelligkeit}} ein, Mandat {{mandatsreferenz}}, {{glaeubiger_id}}.');
        $kasse = $this->anmelden(Rolle::Kasse);
        app(Vorabankuendigungen::class)->erzeugen($kasse->id, $lauf, ['email' => $vorlage]);
        app(Lastschriftdateien::class)->erzeugen($kasse->id, $lauf, $this->einzugskonto());
        app(Lastschriftdateien::class)->eingereicht($kasse->id, $lauf, '2026-11-18');

        $stand = function () use ($lauf, $kasse): Ablaufstand {
            $kopf = collect($this->laeufe->laeufe())->firstWhere('id', $lauf);
            $this->assertInstanceOf(\stdClass::class, $kopf);

            return app(Lastschriftablauf::class)->stand($kopf, $kasse->id);
        };
        $this->assertSame(['(1 offen)', Schrittzustand::Offen], [$stand()->schritte[2]->zusatz, $stand()->schritte[2]->zustand]);
        $this->assertStringContainsString('Eine Vorabankündigung liegt noch unversendet im Ausgang', (string) $stand()->naechster);

        app(Ausgang::class)->freigeben($kasse->id, [(int) DB::table('vorabankuendigung')->value('nachricht_id')]);
        $this->assertSame(['✓', Schrittzustand::Erledigt], [$stand()->schritte[2]->zusatz, $stand()->schritte[2]->zustand]);
        $this->assertStringStartsWith('Sobald die Sammelgutschrift', (string) $stand()->naechster);
    }

    /** Audit 22.12.2026, N14: Lastschriftzahler lasen im Portal „überfällig“, obwohl nur der Verein noch nicht eingezogen hatte */
    #[Test]
    public function portal_nennt_den_einzugstermin_sobald_der_lauf_feststeht(): void
    {
        $a = $this->mitglied('Erst');
        $this->beitragslauf();
        $zeile = function () use ($a): array {
            $u = app(EigeneBeitraege::class)->uebersicht($a['partner'], now()->toDateString());

            return [$u['forderungen'][0]['status'], $u['forderungen'][0]['hinweis'], $u['einzug'], $u['saldo']];
        };
        $ohneTermin = ['wird per Lastschrift eingezogen', 'Der Termin steht hier, sobald er feststeht.', '24,00 €', null];
        $this->assertSame($ohneTermin, $zeile());

        $lauf = $this->laeufe->erstellen($this->kasse, '2026-12-07', '2026-12-31');
        $this->assertSame($ohneTermin, $zeile(), 'ein Entwurf ist noch kein Termin');
        $this->laeufe->freigeben($this->vorstand, $lauf);
        $this->assertSame('Einzug am 07.12.2026.', $zeile()[1]);

        // Der Verein ist mit dem Einzug spät dran: Für das Mitglied bleibt es dabei
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->assertSame(['wird per Lastschrift eingezogen', 'Einzug am 07.12.2026; die Zahlung wird noch gebucht.', '24,00 €', null], $zeile());

        // Ohne nutzbares Mandat zieht niemand ein: offen, mit Hinweis, aber nicht „überfällig“
        $this->laeufe->verwerfen($this->kasse, $lauf, 'Test');
        app(Mandate::class)->sperren((int) $a['mandat'], '2026-12-19', 'Rücklastschrift (Test)', kommentar: 'Test');
        [$status, $hinweis, $einzug, $saldo] = $zeile();
        $this->assertSame(['offen', null, '24,00 €'], [$status, $einzug, $saldo]);
        $this->assertStringContainsString('gültiges Lastschriftmandat fehlt', (string) $hinweis);
    }

    #[Test]
    public function vorabankuendigung_eines_verworfenen_laufs_geht_nicht_mehr_hinaus(): void
    {
        $a = $this->mitglied('Erst');
        app(Partnerverwaltung::class)->emailHinzufuegen($a['partner'], '2026-01-01', 'erst@example.org');
        $this->beitragslauf();
        $lauf = $this->freigegebenerLauf();
        $this->anmelden(Rolle::Vorsitz);
        $vorlage = app(Vorlagen::class)->anlegen('vorabankuendigung', 'email', '2026-01-01', 'Vorab (Test)', 'Lastschrift', 'Wir ziehen {{betrag}} ein.');
        app(Vorabankuendigungen::class)->erzeugen($this->kasse, $lauf, ['email' => $vorlage]);
        $id = (int) DB::table('vorabankuendigung')->value('nachricht_id');
        $this->anmelden(Rolle::Kasse);
        $this->laeufe->verwerfen($this->kasse, $lauf, 'falscher Termin (Test)');
        $this->expectExceptionMessage('Lastschriftlauf ist verworfen');
        app(Ausgang::class)->freigeben($this->kasse, [$id]);
    }

    #[Test]
    public function vorabankuendigung_anders_erledigt_je_zeile_und_fuer_mehrere(): void
    {
        // 23.11.2026: Die Kasse hat Zahler selbst informiert; danach gelten sie als angekündigt
        Filament::setCurrentPanel('verwaltung');
        $a = $this->mitglied('Erst');
        $b = $this->mitglied('Zweit', iban: 'DE12500105170648489890');
        $c = $this->mitglied('Dritt', iban: 'DE02120300000000202051');
        $this->beitragslauf();
        $lauf = $this->freigegebenerLauf();
        $this->assertSame(3, app(Vorabankuendigungen::class)->stand($lauf)['offen']);

        $this->anmelden(Rolle::Kasse);
        $zeile = (string) DB::table('lastschriftlauf_position')->where('lastschriftlauf_id', $lauf)->where('sepa_mandat_id', $a['mandat'])->value('forderung_id');
        Livewire::test(Lastschriftseite::class, ['lauf' => $lauf])
            ->callAction(TestAction::make('vorabAndersZeile')->table($zeile), ['weg' => 'persoenlich', 'tag' => '2026-11-10'])
            ->assertNotified('1 Vorabankündigung vermerkt')
            ->assertActionHidden(TestAction::make('vorabAndersZeile')->table($zeile))
            ->callAction(TestAction::make('vorabAnders')->table(), ['mandate' => [(int) $b['mandat'], (int) $c['mandat']], 'weg' => 'telefon', 'tag' => '2026-11-10'])
            ->assertNotified('2 Vorabankündigungen vermerkt')
            ->assertActionHidden(TestAction::make('vorabAnders')->table());

        $this->assertSame(0, app(Vorabankuendigungen::class)->stand($lauf)['offen']);
        $v = DB::table('vorabankuendigung')->where('sepa_mandat_id', $a['mandat'])->first();
        $this->assertNotNull($v);
        $this->assertSame(['anders', 'persönlich', 'dauer', '24.00'], [$v->kanal, $v->ziel, $v->art, $v->betrag]);
        $this->assertStringContainsString('nicht über Fundus', (string) $v->nachricht);
        // Die Partneransicht nennt den Weg
        $this->assertSame('anders', app(Vorabankuendigungen::class)->standFuerMandat((int) $a['mandat'])['letzte']?->kanal);
    }

    #[Test]
    public function testmail_vor_den_vorabankuendigungen_geht_nur_an_mich(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $a = $this->mitglied('Erst');
        app(Partnerverwaltung::class)->emailHinzufuegen($a['partner'], '2026-01-01', 'erst@example.org');
        $this->beitragslauf();
        $lauf = $this->laeufe->erstellen($this->kasse, '2026-12-07', '2026-12-31');
        $this->laeufe->freigeben($this->vorstand, $lauf);

        $this->anmelden(Rolle::Vorsitz);
        $vorlage = app(Vorlagen::class)->anlegen('vorabankuendigung', 'email', '2026-01-01', 'Vorabankündigung (Test)', 'Lastschrift {{faelligkeit}}',
            'Wir ziehen {{betrag}} von {{iban_gekuerzt}} ein.');

        $this->anmelden(Rolle::Kasse);
        $ich = (string) auth()->user()?->email;
        Livewire::test(Lastschriftseite::class, ['lauf' => $lauf])
            ->callAction(TestAction::make('vorab')->table()->arguments(['testmail' => true]), ['email' => $vorlage])
            ->assertNotified('Testmail');

        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $mails = iterator_to_array($transport->messages());
        $this->assertCount(1, $mails);
        $mail = $mails[array_key_first($mails)]->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $mail);
        $this->assertSame([$ich], array_map(fn ($x): string => $x->getAddress(), $mail->getTo()));
        $this->assertStringContainsString('Wir ziehen 24,00 € von DE89 **** 3000 ein', (string) $mail->getTextBody());
        $this->assertSame(0, DB::table('vorabankuendigung')->count(), 'Die Testmail erzeugt keine Ankündigung.');
    }

    #[Test]
    public function mandat_verfaellt_nach_36_monaten_ohne_lastschrift(): void
    {
        $mandate = app(Mandate::class);
        $a = $this->mitglied('Ungenutzt');
        $b = $this->mitglied('Genutzt', iban: 'DE12500105170648489890');
        $this->beitragslauf();
        // A bleibt im ersten Lauf außen vor (gesperrt), danach wieder aktiv: nie genutzt
        $mandate->sperren((int) $a['mandat'], '2026-11-01', 'Klärung (Test)');
        $lauf = $this->freigegebenerLauf();
        app(Lastschriftdateien::class)->erzeugen($this->kasse, $lauf, $this->einzugskonto());
        app(Lastschriftdateien::class)->eingereicht($this->kasse, $lauf, '2026-11-18');
        $mandate->entsperren((int) $a['mandat'], '2026-12-10');

        // Ohne Nutzung ab Erteilung, sonst ab dem letzten eingereichten Einzug
        $this->assertSame('2029-01-01', $mandate->verfaelltAm((int) $a['mandat']));
        $this->assertSame('2029-12-07', $mandate->verfaelltAm((int) $b['mandat']));
        // sepa_mandat_am: nutzbar nur aktiv und vor dem Verfallstag, auch solange der Status noch „aktiv“ sagt
        $nutzbar = fn (string $tag): ?\stdClass => DB::selectOne('select status, nutzbar from sepa_mandat_am(?::date) where sepa_mandat_id = ?', [$tag, $a['mandat']]);
        $this->assertTrue($nutzbar('2028-12-31')?->nutzbar);
        $this->assertSame(['aktiv', false], [$nutzbar('2029-01-01')?->status, $nutzbar('2029-01-01')?->nutzbar]);
        $this->assertFalse($nutzbar('2026-11-05')?->nutzbar, 'gesperrt');

        // Beitragslauf und Lastschriftlauf melden es als Problemfall
        Carbon::setTestNow('2029-02-01 10:00:00');
        $v = $this->laeufe->vorschau('2029-02-10', '2029-02-28');
        $this->assertSame(0, $v['anzahl']);
        $this->assertSame(['Mandat '.DB::table('sepa_mandat')->where('id', $a['mandat'])->value('mandatsreferenz').' am 01.01.2029 verfallen (36 Monate ohne Lastschrift, 8.2)'], $v['problemfaelle'][0]['gruende']);
        $hinweise = array_column(app(Beitragslauf::class)->vorschau($this->art, 2029)['positionen'], 'hinweise', 'mitgliedschaft_id');
        $this->assertStringContainsString('verfällt am 01.01.2029', implode(' ', $hinweise[$a['mitgliedschaft']]));
        $this->assertSame([], $hinweise[$b['mitgliedschaft']]);

        // Status ab dem Verfallstag; ein zweiter Aufruf findet nichts mehr
        $this->assertCount(1, $mandate->verfallVermerken('2029-02-01'));
        $this->assertSame('verfallen', $mandate->am((int) $a['mandat'], '2029-01-01')?->status);
        $this->assertSame('aktiv', $mandate->am((int) $a['mandat'], '2028-12-31')?->status);
        $this->assertSame([], $mandate->verfallVermerken('2029-02-01'));

        // Die Datenbank nimmt keine Lastschrift mit verfallenem Mandat, auch nicht am Dienst vorbei
        Carbon::setTestNow('2029-11-01 10:00:00');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2029, null);
        $lauf2 = $this->laeufe->erstellen($this->kasse, '2029-12-03', '2029-12-31');
        $this->assertSame([(int) $b['mandat']], DB::table('lastschriftlauf_position')->where('lastschriftlauf_id', $lauf2)->pluck('sepa_mandat_id')->map(fn ($id): int => (int) $id)->all());
        $vorlage = (array) DB::table('lastschriftlauf_position')->where('lastschriftlauf_id', $lauf2)->first();
        unset($vorlage['id']);
        try {
            DB::table('lastschriftlauf_position')->insert([...$vorlage, 'sepa_mandat_id' => $a['mandat'],
                'forderung_id' => DB::table('forderung')->where('mitgliedschaft_id', $a['mitgliedschaft'])->max('id')]);
            $this->fail('verfallenes Mandat angenommen');
        } catch (QueryException $e) {
            $this->assertStringContainsString('verfallen (36 Monate', $e->getMessage());
        }
    }

    /**
     * Arbeitsliste „Mandat verfällt bald“ der angemeldeten Person, jedes Mal frisch gezählt
     *
     * @return array<string, mixed>|null
     *
     * @phpstan-impure
     */
    private function verfaelltBald(): ?array
    {
        $liste = collect(Arbeitslisten::fuer((int) auth()->id()))->firstWhere('titel', 'Mandat verfällt bald');

        return is_array($liste) ? $liste : null;
    }

    private function befehl(string $befehl): PendingCommand
    {
        $lauf = $this->artisan($befehl);
        $this->assertInstanceOf(PendingCommand::class, $lauf);

        return $lauf;
    }

    /**
     * Mandatsverfall vorher sehen und nachts vermerken (30.11.2026): Die Arbeitsliste „Mandat verfällt bald“ zeigt
     * Lastschriftzahler, deren Mandat in den nächsten Monaten (lastschrift.verfall_vorwarnung_monate) verfällt; 0 schaltet
     * sie ab. Der nächtliche Befehl setzt „verfallen“ ab dem Verfallstag, ohne auf den nächsten Lastschriftlauf zu warten.
     */
    #[Test]
    public function mandatsverfall_kommt_vorher_auf_die_arbeitsliste_und_wird_nachts_vermerkt(): void
    {
        $a = $this->mitglied('Ungenutzt');
        $mandat = (int) $a['mandat'];
        $this->assertSame('2029-01-01', app(Mandate::class)->verfaelltAm($mandat));

        $this->anmelden(Rolle::Kasse);
        // Vorgabe 3 Monate: im September noch nicht, ab Oktober 2028 schon
        Carbon::setTestNow('2028-09-30 10:00:00');
        $this->assertSame(0, $this->verfaelltBald()['anzahl'] ?? null);
        Carbon::setTestNow('2028-10-02 10:00:00');
        $this->assertSame(1, $this->verfaelltBald()['anzahl'] ?? null);
        $this->assertStringContainsString('vereinbarung', (string) ($this->verfaelltBald()['url'] ?? ''));
        Livewire::test(Beitragsvereinbarungsliste::class)
            ->filterTable('vereinbarung', 'verfaellt_bald')
            ->assertCanSeeTableRecords([Mitgliedschaft::query()->findOrFail($a['mitgliedschaft'])])
            ->assertCountTableRecords(1);

        // 0 = keine Vorwarnung, die Liste verschwindet
        $this->parameter(['lastschrift.verfall_vorwarnung_monate' => 0], '2028-10-01');
        $this->assertNull($this->verfaelltBald());
        $this->parameter(['lastschrift.verfall_vorwarnung_monate' => 3], '2028-10-02');

        // Nachts vor dem Verfallstag passiert nichts, danach steht „verfallen“ und die Liste ist leer
        Carbon::setTestNow('2028-12-31 02:40:00');
        $this->befehl('fundus:mandate-verfall')->expectsOutput('Kein Mandat verfallen.')->assertSuccessful();
        Carbon::setTestNow('2029-01-01 02:40:00');
        $this->befehl('fundus:mandate-verfall')->assertSuccessful();
        $this->assertSame('verfallen', app(Mandate::class)->am($mandat, '2029-01-01')?->status);
        $this->assertSame(0, $this->verfaelltBald()['anzahl'] ?? null);
    }

    /**
     * Läufe auffindbar (Backlog 24.11.2026, Baukasten „Ablauf“): Die Seite öffnet den offenen Lauf, die
     * Arbeitslisten führen je Schritt dorthin, der Ersteller sieht „Wartet auf Freigabe“ und einen
     * ausgegrauten Knopf, die zweite Person sieht den Lauf in „Lastschriftläufe freigeben“.
     */
    #[Test]
    public function offener_lauf_ist_auffindbar_und_wartet_auf_die_zweite_person(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->mitglied('Auffindbar');
        $this->beitragslauf();
        $liste = fn (int $userId, string $titel): ?array => collect(Arbeitslisten::fuer($userId))->firstWhere('titel', $titel);
        $anzahl = fn (int $userId, string $titel): ?int => $liste($userId, $titel)['anzahl'] ?? null;

        $kasse = $this->anmelden(Rolle::Kasse);
        $lauf = $this->laeufe->erstellen($kasse->id, '2026-12-07', '2026-12-31');
        // Den eigenen Lauf gibt die Kasse nicht frei: er zählt bei ihr nicht mit
        $this->assertSame(0, $anzahl($kasse->id, 'Lastschriftläufe freigeben'));
        $this->assertSame(0, $anzahl($kasse->id, 'Lastschriftdatei erzeugen'));
        Livewire::test(Lastschriftseite::class)
            ->assertSet('lauf', $lauf)
            ->assertSee('2. Freigeben')
            ->assertSee('Wartet auf Freigabe durch eine zweite Person (nicht durch dich, du hast ihn ausgelöst).')
            ->assertActionDisabled(TestAction::make('freigeben')->table())
            ->assertActionVisible(TestAction::make('neu')->table())
            ->callAction(TestAction::make('neu')->table())
            ->assertSet('lauf', null)
            ->assertSet('neu', true)
            ->assertSee('Einziehbar: 0 Lastschriften');
        // „Neuer Lauf“ bleibt in der Adresse, damit Neu laden nicht wieder auf den offenen Lauf springt
        Livewire::withQueryParams(['neu' => 1])->test(Lastschriftseite::class)->assertSet('lauf', null);

        // Die zweite Person: Arbeitsliste mit Link auf den Lauf, Knopf frei, Name des Erstellers im Hinweis
        $vorstand = $this->anmelden(Rolle::Vorstand);
        $freigeben = $liste($vorstand->id, 'Lastschriftläufe freigeben');
        $this->assertNotNull($freigeben);
        $this->assertSame(1, $freigeben['anzahl']);
        $this->assertStringContainsString('lauf='.$lauf, $freigeben['url']);
        // Datei und Einreichung sind Sache der Kasse; der Vorstand sieht diese Listen nicht
        $this->assertNull($liste($vorstand->id, 'Lastschriftdatei erzeugen'));
        Livewire::withQueryParams([])->test(Lastschriftseite::class)
            ->assertSet('lauf', $lauf)
            ->assertSee('Wartet auf Freigabe durch eine zweite Person (nicht '.$kasse->name.').')
            ->assertActionEnabled(TestAction::make('freigeben')->table())
            ->callAction(TestAction::make('freigeben')->table())
            ->assertNotified('Lastschriftlauf freigegeben')
            ->assertSee('4. Datei erzeugen');

        // Danach steht der Lauf bei der Kasse unter „Lastschriftdatei erzeugen“
        $this->assertSame(0, $anzahl($vorstand->id, 'Lastschriftläufe freigeben'));
        $this->actingAs($kasse);
        $this->assertSame(1, $anzahl($kasse->id, 'Lastschriftdatei erzeugen'));
        app(Lastschriftdateien::class)->erzeugen($kasse->id, $lauf, $this->einzugskonto());
        $this->assertSame(1, $anzahl($kasse->id, 'Einreichung bestätigen'));
        app(Lastschriftdateien::class)->eingereicht($kasse->id, $lauf, '2026-11-18');
        $this->assertSame(1, $anzahl($kasse->id, 'Sammelgutschrift zuordnen'));
    }

    #[Test]
    public function ohne_zweitfreigabe_steht_der_eigene_lauf_in_der_liste(): void
    {
        $this->parameter(['freigabe.lastschriftlauf' => false], '2026-01-01');
        $this->mitglied('Allein');
        $this->beitragslauf();

        $kasse = $this->anmelden(Rolle::Kasse);
        $this->laeufe->erstellen($kasse->id, '2026-12-07', '2026-12-31');
        $this->assertSame(1, collect(Arbeitslisten::fuer($kasse->id))->firstWhere('titel', 'Lastschriftläufe freigeben')['anzahl'] ?? null);
        Filament::setCurrentPanel('verwaltung');
        Livewire::test(Lastschriftseite::class)
            ->assertDontSee('Wartet auf Freigabe')
            ->assertSee('Die Zweitfreigabe ist abgeschaltet')
            ->assertActionEnabled(TestAction::make('freigeben')->table());
    }

    #[Test]
    public function termin_auf_bankarbeitstag_mit_vorlauf_und_summe_unter_dem_einreicherlimit(): void
    {
        $this->mitglied('Limittest');
        $this->beitragslauf();
        $this->assertStringContainsString('kein Bankarbeitstag', (string) $this->laeufe->terminHindernis('2026-12-05', '2026-11-18'));
        // Vorgabe zwei Bankarbeitstage: Einzug am Freitag 20.11. hätte am Mittwoch 18.11. eingereicht sein müssen, das geht heute noch
        $this->assertNull($this->laeufe->terminHindernis('2026-11-20', '2026-11-18'));
        $this->assertStringContainsString('Frühester möglicher Einzugstermin: 23.11.2026', (string) $this->laeufe->terminHindernis('2026-11-20', '2026-11-19'));
        try {
            $this->laeufe->erstellen($this->kasse, '2026-12-05', '2026-12-31');
            $this->fail('Samstag angenommen');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Nächster Bankarbeitstag: 07.12.2026', $e->getMessage());
        }

        $this->parameter(['lastschrift.einreicherlimit' => '20.00'], '2026-01-01');
        $v = $this->laeufe->vorschau('2026-12-07', '2026-12-31');
        $this->assertStringContainsString('über dem Einreicherlimit', implode(' ', $v['hindernisse']));
        try {
            $this->laeufe->erstellen($this->kasse, '2026-12-07', '2026-12-31');
            $this->fail('Limit überschritten');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('in mehreren Läufen', $e->getMessage());
        }
        $this->parameter(['lastschrift.einreicherlimit' => '5000.00'], '2026-01-01');
        $this->assertSame([], $this->laeufe->vorschau('2026-12-07', '2026-12-31')['hindernisse']);
    }

    /** Die Lastschriftdatei beruht auf der Ankündigung: Danach bleibt ihre Freigabe (Fachkonzept 11.3, E-57) */
    #[Test]
    public function freigabe_der_vorabankuendigung_laesst_sich_bis_zur_datei_zuruecknehmen(): void
    {
        $a = $this->mitglied('Erst');
        app(Partnerverwaltung::class)->anschriftHinzufuegen($a['partner'], Anschriftenart::Wohnanschrift, '2026-01-01', ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim']);
        $this->beitragslauf();
        $lauf = $this->freigegebenerLauf();
        $this->anmelden(Rolle::Vorsitz);
        $vorlage = app(Vorlagen::class)->anlegen('vorabankuendigung', 'brief', '2026-01-01', 'Vorab (Test)', 'Lastschrift', 'Wir ziehen {{betrag}} am {{faelligkeit}} ein, Mandat {{mandatsreferenz}}, {{glaeubiger_id}}.');
        $kasse = $this->anmelden(Rolle::Kasse)->id;
        $vorab = app(Vorabankuendigungen::class);
        $vorab->erzeugen($kasse, $lauf, ['brief' => $vorlage]);
        $id = (int) DB::table('vorabankuendigung')->value('nachricht_id');
        app(Ausgang::class)->freigeben($kasse, [$id]);
        $this->assertSame([1, 0], [$vorab->stand($lauf)['angekuendigt'], $vorab->stand($lauf)['im_ausgang']]);

        app(Freigaberuecknahme::class)->zuruecknehmen($kasse, $id);
        $this->assertSame([0, 1], [$vorab->stand($lauf)['angekuendigt'], $vorab->stand($lauf)['im_ausgang']]);

        app(Ausgang::class)->freigeben($kasse, [$id]);
        app(Lastschriftdateien::class)->erzeugen($kasse, $lauf, $this->einzugskonto());
        $this->expectExceptionMessage('schon in einer Lastschriftdatei');
        app(Freigaberuecknahme::class)->zuruecknehmen($kasse, $id);
    }
}
