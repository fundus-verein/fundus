<?php

declare(strict_types=1);

namespace Tests\Feature\Beitraege;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragslauf;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Beitraege\Mahnungen;
use App\Beitraege\Zahlungseingaenge;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\BeitraegeUndLastschrift\Mahnungsliste;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Freigaberuecknahme;
use App\Kommunikation\Vorlagen;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\Mitgliedsnummer;
use App\Partner\Anschriftenart;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mime\Email;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Mahnwesen: Stufen, Sperre, Nachricht und Vorlage an den Vorstand (Fachkonzept 7.7) */
final class MahnungenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Zahlungseingaenge $eingaenge;

    private int $art;

    private int $mitgliedsart;

    private int $kasse;

    private int $girokonto;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->eingaenge = app(Zahlungseingaenge::class);
        $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Testbeitrag');
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Testmitglied', true, true);
        foreach ([
            'beitrag.modell' => 'frei',
            'beitrag.rhythmen' => ['jaehrlich'],
            'beitrag.faelligkeit_monate' => 11,
            'lastschrift.glaeubiger_id' => 'DE98ZZZ09999999999',
            'lastschrift.name_bei_bank' => 'Testverein Förderverein e. V.',
        ] as $schluessel => $wert) {
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Vorstandsbeschluss (Test)', kommentar: 'Test', heute: '2020-01-01');
        }

        $antrag = $this->konto('Antrag');
        $this->aktiveRolle($this->mitZweitemFaktor($antrag), Rolle::Vorsitz);
        $umsetzung = $this->konto('Umsetzung');
        $this->aktiveRolle($this->mitZweitemFaktor($umsetzung), Rolle::Vorsitz);
        $saetze = app(Beitragssaetze::class);
        if ($saetze->festlegen($antrag->id, $this->art, $this->mitgliedsart, '2026-01-01', '10.22', null, 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            $saetze->umsetzen($umsetzung->id, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }
        $this->kasse = $this->konto('Kasse')->id;
        $this->girokonto = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2020-01-01', 'Vereinskonto (Test)', 'DE02120300000000202051', 'BYLADEM1001');
        app(Geschaeftsjahre::class)->anlegen(2026);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{partner: int, mitgliedschaft: int, nummer: string} Mitglied, das überweist, mit Forderung über 24 € */
    private function mitglied(string $nachname, ?string $iban = null, string $zahlweise = 'ueberweisung'): array
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Erika', 'nachname' => $nachname]);
        $mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($partner, '2026-01-01', $this->mitgliedsart);
        $mandat = null;
        if ($iban !== null) {
            $konto = app(Bankverbindungen::class)->anlegen($partner, '2026-01-01', 'Erika '.$nachname, $iban);
            if ($zahlweise === 'lastschrift') {
                $mandat = app(Mandate::class)->erteilen($partner, $konto, '2026-01-01', 'Beitrittserklärung (Test)');
            }
        }
        app(Beitragsvereinbarungen::class)->vereinbaren($mitgliedschaft, $this->art, '2026-01-01', array_filter([
            'jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => $zahlweise, 'sepa_mandat_id' => $mandat,
        ]));

        return [
            'partner' => $partner,
            'mitgliedschaft' => $mitgliedschaft,
            'nummer' => app(Mitgliedsnummer::class)->anzeigen((int) DB::table('mitgliedschaft')->where('id', $mitgliedschaft)->value('mitgliedsnummer')),
        ];
    }

    private function forderung(int $mitgliedschaft): int
    {
        return (int) DB::table('forderung')->where('mitgliedschaft_id', $mitgliedschaft)->value('id');
    }

    /** @param  array<string, string|null>  $angaben */
    private function eingang(string $betrag, array $angaben, ?int $konto = null, bool $buchen = true): int
    {
        $umsatz = app(Kontoumsaetze::class)->erfassen($konto ?? $this->girokonto, '2026-12-07', $betrag, $angaben);
        if ($buchen) {
            $kategorie = DB::table('buchungskategorie_zustand')->where('bezeichnung', 'Beiträge (Test)')->value('buchungskategorie_id')
                ?? app(Buchungskategorien::class)->mitSphaere('2026-01-01', 'Beiträge (Test)', Richtung::Einnahme, Sphaere::Ideell);
            app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2026-12-07', 'Beitrag', [$umsatz], [new Buchungszeile($betrag, (int) $kategorie, Sphaere::Ideell)]);
        }

        return $umsatz;
    }

    /**
     * @param  list<array{art: string, partner_id: int, stufe: array{bezeichnung: string}|null, betrag: string}>  $faelle
     * @return list<string>
     */
    private static function kurz(array $faelle): array
    {
        return array_map(fn (array $f): string => $f['partner_id'].' '.($f['stufe']['bezeichnung'] ?? $f['art']).' '.$f['betrag'], $faelle);
    }

    #[Test]
    public function stufen_sperre_und_vorlage_an_den_vorstand(): void
    {
        $mahnungen = app(Mahnungen::class);
        $anna = $this->mitglied('Anna');
        $bert = $this->mitglied('Bert');
        $this->mitglied('Carl', 'DE89370400440532013000', 'lastschrift'); // wartet auf den Lastschriftlauf
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);

        // Fällig am 01.12., Erinnerung 14 Tage danach
        $this->assertSame([], $mahnungen->faellig('2026-12-14'));
        $this->assertSame([$anna['partner'].' Zahlungserinnerung 24.00', $bert['partner'].' Zahlungserinnerung 24.00'], self::kurz($mahnungen->faellig('2026-12-16')));

        // Teilzahlung mindert den gemahnten Betrag
        $umsatz = $this->eingang('10.00', ['gegenpartei_name' => 'Bert', 'verwendungszweck' => 'Beitrag '.$bert['nummer']]);
        $this->eingaenge->zuordnen($this->kasse, $umsatz, $this->forderung($bert['mitgliedschaft']), '10.00');
        $this->assertSame([$anna['partner'].' Zahlungserinnerung 24.00', $bert['partner'].' Zahlungserinnerung 14.00'], self::kurz($mahnungen->faellig('2026-12-16')));

        // Mahnsperre für Bert, dann vermerkt die Kasse Annas Erinnerung nach einem Anruf
        $sperre = $mahnungen->sperren($bert['partner'], '2026-12-16', null, 'Zahlung wird geklärt (Test)');
        $this->assertCount(1, $mahnungen->aktiveSperren('2026-12-16'));
        try {
            $mahnungen->vermerken($this->kasse, $anna['partner'], (int) $mahnungen->stufen('2026-12-16')[0]['id'], ' ', '2026-12-16');
            $this->fail('Vermerk ohne Kommentar');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('wie gemahnt', $e->getMessage());
        }
        $erste = $mahnungen->vermerken($this->kasse, $anna['partner'], (int) $mahnungen->stufen('2026-12-16')[0]['id'], 'telefonisch erinnert (Test)', '2026-12-16');
        $this->assertSame([], $mahnungen->faellig('2026-12-16'));
        $this->assertSame('24.00', DB::table('mahnung')->where('id', $erste)->value('betrag'));

        // Zweite Stufe 14 Tage nach der ersten; die Sperre endet. Sortiert nach Stufe, dann Name
        $this->assertSame([], $mahnungen->faellig('2026-12-29'));
        $mahnungen->sperreBeenden($sperre, '2026-12-29');
        $this->assertSame([$bert['partner'].' Zahlungserinnerung 14.00', $anna['partner'].' 1. Mahnung 24.00'], self::kurz($mahnungen->faellig('2026-12-30')));
        try {
            $mahnungen->sperreBeenden($sperre, '2027-01-10');
            $this->fail('Sperre verlängert');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('nur verkürzt', $e->getMessage());
        }

        // Mahnung als Nachricht über die Vorlage; ohne Kanal bleibt Bert offen
        app(Partnerverwaltung::class)->emailHinzufuegen($anna['partner'], '2026-01-01', 'anna@example.org');
        $this->anmelden(Rolle::Vorsitz);
        $vorlage = app(Vorlagen::class)->anlegen('mahnung', 'email', '2026-01-01', 'Mahnung (Test)', '{{mahnstufe}}', 'Offen sind {{betrag}}:\n{{forderungen}}');
        $ergebnis = $mahnungen->erzeugen($this->kasse, ['email' => $vorlage], null, '2026-12-30');
        $this->assertSame(1, $ergebnis['erzeugt']);
        $this->assertCount(1, $ergebnis['uebersprungen']);
        $m = DB::table('mahnung')->where('schuldner_partner_id', $anna['partner'])->where('reihenfolge', 2)->first();
        $this->assertNotNull($m);
        $text = (string) DB::table('nachricht')->where('id', $m->nachricht_id)->value('inhalt_text');
        $this->assertStringContainsString('Offen sind 24,00 €', $text);
        $this->assertStringContainsString('fällig am 01.12.2026: 24,00 €', $text);

        // Im Ausgang: nicht mehr fällig, aber noch nicht gemahnt; verworfen ist sie wieder fällig
        $ausgang = app(Ausgang::class);
        $this->assertSame([], array_filter(self::kurz($mahnungen->faellig('2027-01-13')), fn (string $f): bool => str_contains($f, $anna['partner'].' ')));
        $this->assertCount(1, $mahnungen->vonPartner($anna['partner']), 'nur die vermerkte Erinnerung');
        $ausgang->verwerfen($this->kasse, [(int) $m->nachricht_id]);
        $this->assertContains($anna['partner'].' 1. Mahnung 24.00', self::kurz($mahnungen->faellig('2026-12-30')));
        $this->assertSame(1, $mahnungen->erzeugen($this->kasse, ['email' => $vorlage], null, '2026-12-30')['erzeugt']);
        $m = DB::table('mahnung')->where('schuldner_partner_id', $anna['partner'])->where('reihenfolge', 2)->orderByDesc('id')->first();
        $this->assertNotNull($m);
        $ausgang->freigeben($this->kasse, [(int) $m->nachricht_id]);

        // Nach der letzten Stufe und ihrem Abstand: Vorlage an den Vorstand
        $this->assertSame([$bert['partner'].' Zahlungserinnerung 14.00'], self::kurz($mahnungen->faellig('2027-01-12')));
        $this->assertSame([$bert['partner'].' Zahlungserinnerung 14.00', $anna['partner'].' vorstand 24.00'], self::kurz($mahnungen->faellig('2027-01-13')));

        // Die Datenbank: nur Forderungen des Schuldners, je Stufe einmal, unveränderlich
        $zweite = Kontextpflicht::testaufbau(fn () => DB::table('mahnung')->insertGetId(['schuldner_partner_id' => $anna['partner'], 'mahnstufe_id' => $m->mahnstufe_id, 'reihenfolge' => 2,
            'bezeichnung' => '1. Mahnung', 'tag' => '2027-01-13', 'betrag' => '24.00', 'erstellt_von' => $this->kasse]));
        foreach ([
            [$bert, 'ihres Schuldners'],
            [$anna, 'mahnung_forderung_einmal_je_stufe'],
        ] as [$wer, $meldung]) {
            try {
                DB::transaction(fn () => DB::table('mahnung_forderung')->insert(['mahnung_id' => $zweite, 'forderung_id' => $this->forderung($wer['mitgliedschaft']), 'reihenfolge' => 2, 'offen' => '1.00']));
                $this->fail($meldung);
            } catch (QueryException $e) {
                $this->assertStringContainsString($meldung, $e->getMessage());
            }
        }
        try {
            DB::transaction(fn () => DB::table('mahnung')->where('id', $m->id)->update(['betrag' => '1.00']));
            $this->fail('Mahnung geändert');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    #[Test]
    public function mahnungsliste_in_der_oberflaeche(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $dora = $this->mitglied('Dora');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->anmelden(Rolle::Kasse);

        $liste = array_column(Arbeitslisten::fuer((int) auth()->id()), null, 'titel');
        $this->assertSame(1, $liste['Mahnungen fällig']['anzahl']);

        $schluessel = $dora['partner'].'-'.app(Mahnungen::class)->stufen('2026-12-20')[0]['id'];
        Livewire::test(Mahnungsliste::class)
            ->assertSee('Erika Dora')
            ->assertSee('Zahlungserinnerung')
            ->callAction(TestAction::make('sperren')->table($schluessel), ['ab' => '2026-12-20', 'grund' => 'Klärung (Test)'])
            ->assertNotified('Mahnsperre gesetzt')
            ->assertSee('Klärung (Test)');
        $this->assertSame(1, DB::table('mahnsperre')->count());
    }

    #[Test]
    public function markierte_mahnen_vermerken_und_sperren(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $dora = $this->mitglied('Dora');
        $emil = $this->mitglied('Emil');
        $this->mitglied('Frieda');
        app(Partnerverwaltung::class)->emailHinzufuegen($dora['partner'], '2026-01-01', 'dora@example.org');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->anmelden(Rolle::Vorsitz);
        $vorlage = app(Vorlagen::class)->anlegen('mahnung', 'email', '2026-01-01', 'Mahnung (Test)', '{{mahnstufe}}', "{{briefanrede}},\n\noffen sind {{betrag}}.");
        $brief = app(Vorlagen::class)->anlegen('mahnung', 'brief', '2026-01-01', 'Mahnung (Brief, Test)', '{{mahnstufe}}', "{{briefanrede}},\n\noffen sind {{betrag}}.");
        $this->anmelden(Rolle::Kasse);
        $stufe = app(Mahnungen::class)->stufen('2026-12-20')[0]['id'];
        $schluessel = fn (array $m): string => $m['partner'].'-'.$stufe;

        // Nur Dora wird gemahnt, Emil und Frieda bleiben in der Liste
        Livewire::test(Mahnungsliste::class)->selectTableRecords([$schluessel($dora)])
            ->callAction(TestAction::make('markierteMahnen')->table()->bulk(), ['email' => $vorlage, 'brief' => $brief])
            ->assertNotified('1 Mahnung erzeugt');
        $this->assertSame(1, DB::table('mahnung')->count());

        Livewire::test(Mahnungsliste::class)->selectTableRecords([$schluessel($emil)])
            ->callAction(TestAction::make('alleVermerken')->table()->bulk(), ['kommentar' => 'angerufen'])
            ->assertNotified('1 Mahnung vermerkt');
        $this->assertSame(2, DB::table('mahnung')->count());

        // Frieda ist noch fällig; eine Mahnsperre je Person
        $alle = array_column(app(Mahnungen::class)->faellig(), 'schluessel');
        Livewire::test(Mahnungsliste::class)->selectTableRecords($alle)
            ->callAction(TestAction::make('alleSperren')->table()->bulk(), ['ab' => '2026-12-20', 'grund' => 'Klärung (Test)'])
            ->assertNotified('1 Mahnsperre gesetzt');
        $this->assertSame(1, DB::table('mahnsperre')->count());
    }

    #[Test]
    public function testmail_vor_dem_erzeugen_geht_nur_an_mich(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->mitglied('Dora');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->anmelden(Rolle::Vorsitz);
        $vorlage = app(Vorlagen::class)->anlegen('mahnung', 'email', '2026-01-01', 'Mahnung (Test)', '{{mahnstufe}}', "{{briefanrede}},\n\noffen sind {{betrag}}.");
        $this->anmelden(Rolle::Kasse);
        $ich = (string) auth()->user()?->email;

        // Der Vorlage fehlt das Konto: Der Dialog warnt, bevor die Mahnungen entstehen (Audit 22.12.2026, N4)
        Livewire::test(Mahnungsliste::class)->mountAction(TestAction::make('erzeugen')->table())
            ->assertMountedActionModalSee('Vereinskonto fehlt im Text');

        Livewire::test(Mahnungsliste::class)
            ->callAction(TestAction::make('erzeugen')->table()->arguments(['testmail' => true]), ['email' => $vorlage])
            ->assertNotified('Testmail');

        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $mails = array_values(iterator_to_array($transport->messages()));
        $this->assertCount(1, $mails);
        $mail = $mails[0]->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $mail);
        $this->assertSame([$ich], array_map(fn ($x): string => $x->getAddress(), $mail->getTo()));
        $this->assertStringContainsString('Dora', (string) $mail->getTextBody());
        $this->assertSame(0, DB::table('mahnung')->count(), 'Die Testmail erzeugt keine Mahnung.');
    }

    /** Die nächste Stufe beruht auf dem Tag der Freigabe: Danach bleibt sie (Fachkonzept 11.3, E-57) */
    #[Test]
    public function freigabe_einer_mahnung_laesst_sich_bis_zur_naechsten_stufe_zuruecknehmen(): void
    {
        $dora = $this->mitglied('Dora');
        app(Partnerverwaltung::class)->anschriftHinzufuegen($dora['partner'], Anschriftenart::Wohnanschrift, '2026-01-01', ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim']);
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->anmelden(Rolle::Vorsitz);
        $brief = app(Vorlagen::class)->anlegen('mahnung', 'brief', '2026-01-01', 'Mahnung (Brief, Test)', '{{mahnstufe}}', "{{briefanrede}},\n\noffen sind {{betrag}}.");
        $kasse = $this->anmelden(Rolle::Kasse)->id;
        $mahnungen = app(Mahnungen::class);
        $this->assertSame(1, $mahnungen->erzeugen($kasse, ['brief' => $brief])['erzeugt']);
        $id = (int) DB::table('mahnung')->value('nachricht_id');
        app(Ausgang::class)->freigeben($kasse, [$id]);
        $this->assertCount(1, $mahnungen->vonPartner($dora['partner']));

        // Zurückgenommen: wieder „im Ausgang“, also nicht gemahnt und nicht noch einmal fällig
        app(Freigaberuecknahme::class)->zuruecknehmen($kasse, $id);
        $this->assertSame([], $mahnungen->vonPartner($dora['partner']));
        $this->assertSame([], $mahnungen->faellig('2027-01-13'));

        app(Ausgang::class)->freigeben($kasse, [$id]);
        Carbon::setTestNow('2026-12-31 10:00:00');
        $mahnungen->vermerken($kasse, $dora['partner'], (int) $mahnungen->stufen('2026-12-31')[1]['id'], 'angerufen (Test)', '2026-12-31');
        $this->expectExceptionMessage('Mahnung der nächsten Stufe');
        app(Freigaberuecknahme::class)->zuruecknehmen($kasse, $id);
    }
}
