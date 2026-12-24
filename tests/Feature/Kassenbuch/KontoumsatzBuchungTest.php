<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Kassenbuch\Aufteilungsschluessel;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kassenbuchregeln;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Kontoumsatz, Buchung, Buchungszeile und ihre Integritätsregeln (Fachkonzept 10.3 bis 10.8) */
final class KontoumsatzBuchungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Kontoumsaetze $umsaetze;

    private Buchungen $buchungen;

    private int $jahr;

    private int $giro;

    private int $kuendigungsgeld;

    private int $kasse;

    private int $beitrag;

    private int $gebuehr;

    private int $sachspende;

    protected function setUp(): void
    {
        parent::setUp();
        $this->umsaetze = app(Kontoumsaetze::class);
        $this->buchungen = app(Buchungen::class);

        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $konten = app(Geldkonten::class);
        $this->giro = $konten->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $this->kuendigungsgeld = $konten->anlegen(Kontoart::Kuendigungsgeld, '2027-01-01', 'Testkündigungsgeld');
        $this->kasse = $konten->anlegen(Kontoart::Barkasse, '2027-01-01', 'Testkasse');

        $kategorien = app(Buchungskategorien::class);
        $this->beitrag = $kategorien->mitSphaere('2027-01-01', 'Testbeitrag', Richtung::Einnahme, Sphaere::Ideell);
        $this->gebuehr = $kategorien->mitSphaere('2027-01-01', 'Testgebühr', Richtung::Ausgabe, Sphaere::Vermoegensverwaltung);
        $this->sachspende = $kategorien->mitSphaere('2027-01-01', 'Testsachspende', Richtung::Beides, Sphaere::Ideell);
    }

    /** Mit einem Beleg (Papier im Ordner) festschreiben, wie es die Kasse tut (I18) */
    private function festschreiben(int $buchungId): void
    {
        $this->anmelden(Rolle::Kasse);
        $beleg = app(Belege::class)->anlegen($this->jahr, 'quittung', '2027-02-14', ablageort: 'Ordner 2027');
        app(Belege::class)->verknuepfen($beleg, $buchungId);
        $this->buchungen->festschreiben([$buchungId]);
    }

    private function zeile(string $betrag, int $kategorie, Sphaere $sphaere = Sphaere::Ideell): Buchungszeile
    {
        return new Buchungszeile($betrag, $kategorie, $sphaere);
    }

    #[Test]
    public function ruecklastschrift_mit_gebuehr_ist_eine_buchung_mit_zwei_sphaeren(): void
    {
        // Fachkonzept 10.4, Beispiel 1
        $umsatz = $this->umsaetze->erfassen($this->giro, '2027-02-14', '-22.13', ['verwendungszweck' => 'RUECKLASTSCHRIFT Test']);
        $this->assertCount(1, $this->umsaetze->klaerungsliste());

        $id = $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-14', 'Rücklastschrift Testbeitrag', [$umsatz], [
            $this->zeile('-20.00', $this->beitrag),
            $this->zeile('-2.13', $this->gebuehr, Sphaere::Vermoegensverwaltung),
        ]);

        $auskunft = $this->buchungen->auskunft($id);
        $this->assertNotNull($auskunft);
        $this->assertSame('erfasst', $auskunft['buchung']->status);
        $this->assertSame((int) $this->jahr, (int) $auskunft['buchung']->geschaeftsjahr_id);
        $this->assertSame(['-20.00', '-2.13'], array_map(fn ($z) => $z->betrag, $auskunft['zeilen']));
        $this->assertSame([], $this->umsaetze->klaerungsliste(), 'gebuchte Umsätze sind geklärt (I16)');
        $this->assertTrue(DB::table('aenderungsprotokoll')->where('tabelle', 'buchung_zeile')->where('aktion', 'INSERT')->exists());
    }

    #[Test]
    public function zeilen_und_umsaetze_muessen_auf_den_cent_uebereinstimmen(): void
    {
        $umsatz = $this->umsaetze->erfassen($this->giro, '2027-02-14', '-22.13');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('I15');
        $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-14', 'Rücklastschrift', [$umsatz], [$this->zeile('-20.00', $this->beitrag)]);
    }

    #[Test]
    public function ein_umsatz_gehoert_zu_hoechstens_einer_buchung(): void
    {
        $umsatz = $this->umsaetze->erfassen($this->giro, '2027-03-01', '30.00');
        $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-01', 'Beitrag', [$umsatz], [$this->zeile('30.00', $this->beitrag)]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('I16');
        $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-01', 'Beitrag noch einmal', [$umsatz], [$this->zeile('30.00', $this->beitrag)]);
    }

    #[Test]
    public function geldtransfer_verbindet_zwei_umsaetze_ohne_zeilen(): void
    {
        // Fachkonzept 10.4, Beispiel 3
        $ab = $this->umsaetze->erfassen($this->giro, '2027-04-01', '-10000.00');
        $zu = $this->umsaetze->erfassen($this->kuendigungsgeld, '2027-04-01', '10000.00');

        $id = $this->buchungen->erfassen(Buchungsart::Geldtransfer, '2027-04-01', 'Umbuchung auf Kündigungsgeld', [$ab, $zu], []);

        $this->assertCount(2, $this->buchungen->auskunft($id)['kontoumsaetze'] ?? []);
        $this->assertSame('-10000.00', $this->umsaetze->bestand($this->giro, '2027-12-31'));
    }

    #[Test]
    public function ein_geldtransfer_hat_keine_erfolgswirksamen_zeilen(): void
    {
        $ab = $this->umsaetze->erfassen($this->giro, '2027-04-01', '-100.00');
        $zu = $this->umsaetze->erfassen($this->kuendigungsgeld, '2027-04-01', '100.00');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('I17');
        $this->buchungen->erfassen(Buchungsart::Geldtransfer, '2027-04-01', 'Umbuchung', [$ab, $zu], [
            $this->zeile('50.00', $this->beitrag), $this->zeile('-50.00', $this->beitrag),
        ]);
    }

    #[Test]
    public function neutral_gibt_es_in_keiner_zeile(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->zeile('10.00', $this->beitrag, Sphaere::Neutral);
    }

    #[Test]
    public function verrechnung_ohne_geldfluss_gleicht_sich_aus(): void
    {
        // Sachspende (9.1): kein Kontoumsatz, Zeilen mit Summe 0
        $id = $this->buchungen->erfassen(Buchungsart::Verrechnung, '2027-05-02', 'Sachspende Bücher', [], [
            $this->zeile('80.00', $this->sachspende),
            $this->zeile('-80.00', $this->sachspende),
        ]);
        $this->assertNotNull($this->buchungen->auskunft($id));

        $umsatz = $this->umsaetze->erfassen($this->giro, '2027-05-02', '5.00');
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('Verrechnung bewegt kein Geld');
        $this->buchungen->erfassen(Buchungsart::Verrechnung, '2027-05-02', 'falsch', [$umsatz], [
            $this->zeile('5.00', $this->sachspende), $this->zeile('0.01', $this->sachspende),
        ]);
    }

    #[Test]
    public function vorschlag_aus_kategorie_mit_aufteilungsschluessel_ist_auf_den_cent_genau(): void
    {
        $schluessel = app(Aufteilungsschluessel::class)->anlegen('2027-01-01', 'Testfest', ['wirtschaftlich' => 60, 'ideell' => 40]);
        $standgebuehr = app(Buchungskategorien::class)->mitSchluessel('2027-01-01', 'Teststandgebühr', Richtung::Ausgabe, $schluessel);

        $zeilen = $this->buchungen->vorschlag($standgebuehr, '-100.01', '2027-06-20');

        $this->assertSame(['wirtschaftlich' => '-60.01', 'ideell' => '-40.00'], array_combine(
            array_map(fn (Buchungszeile $z): string => $z->sphaere->value, $zeilen),
            array_map(fn (Buchungszeile $z): string => $z->betrag, $zeilen),
        ));
        $this->assertSame($schluessel, $zeilen[0]->aufteilungsschluessel);

        $einfach = $this->buchungen->vorschlag($this->gebuehr, '-2.13', '2027-06-20');
        $this->assertCount(1, $einfach);
        $this->assertSame(Sphaere::Vermoegensverwaltung, $einfach[0]->sphaere);
    }

    #[Test]
    public function zeilen_sind_bis_zum_festschreiben_frei_aenderbar(): void
    {
        $umsatz = $this->umsaetze->erfassen($this->giro, '2027-02-14', '-22.13');
        $id = $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-14', 'Rücklastschrift', [$umsatz], [$this->zeile('-22.13', $this->beitrag)]);

        $this->buchungen->zeilenErsetzen($id, [
            $this->zeile('-20.00', $this->beitrag),
            $this->zeile('-2.13', $this->gebuehr, Sphaere::Wirtschaftlich),   // Sphäre je Zeile frei wählbar (10.4)
        ]);
        $this->assertCount(2, $this->buchungen->auskunft($id)['zeilen'] ?? []);

        // I19: festgeschrieben heißt unveränderlich
        $this->festschreiben($id);
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('I19');
        $this->buchungen->zeilenErsetzen($id, [$this->zeile('-22.13', $this->beitrag)]);
    }

    #[Test]
    public function festgeschriebene_buchung_laesst_sich_nicht_verwerfen(): void
    {
        $umsatz = $this->umsaetze->erfassen($this->giro, '2027-02-14', '10.00');
        $id = $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-14', 'Beitrag', [$umsatz], [$this->zeile('10.00', $this->beitrag)]);
        $this->festschreiben($id);

        // Der Dienst lehnt mit den Nummern ab; darunter sperrt die Datenbank ohnehin (I19)
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Nr. '.$id);
        $this->buchungen->verwerfen($id, 'Test');
    }

    #[Test]
    public function mehrere_buchungen_werden_alle_oder_keine_verworfen(): void
    {
        $a = $this->umsaetze->erfassen($this->giro, '2027-02-14', '10.00');
        $b = $this->umsaetze->erfassen($this->giro, '2027-02-15', '20.00');
        $erste = $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-14', 'Beitrag', [$a], [$this->zeile('10.00', $this->beitrag)]);
        $zweite = $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-15', 'Beitrag', [$b], [$this->zeile('20.00', $this->beitrag)]);
        $this->festschreiben($zweite);

        try {
            $this->buchungen->verwerfenAlle([$erste, $zweite], 'falsch erfasst');
            $this->fail('Eine festgeschriebene Buchung darf nicht mit verworfen werden.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Nr. '.$zweite, $e->getMessage());
        }
        $this->assertNotNull($this->buchungen->auskunft($erste), 'alle oder keine');

        $c = $this->umsaetze->erfassen($this->giro, '2027-02-16', '30.00');
        $dritte = $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-16', 'Beitrag', [$c], [$this->zeile('30.00', $this->beitrag)]);
        $this->assertSame([$a, $c], $this->buchungen->verwerfenAlle([$erste, $dritte], 'falsch erfasst'));
        $this->assertSame(1, DB::table('buchung')->count());
    }

    #[Test]
    public function verworfene_buchung_gibt_den_umsatz_wieder_frei(): void
    {
        $umsatz = $this->umsaetze->erfassen($this->giro, '2027-02-14', '10.00');
        $id = $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-14', 'Beitrag', [$umsatz], [$this->zeile('10.00', $this->beitrag)]);

        $this->buchungen->verwerfen($id, 'falsche Kategorie');

        $this->assertNull($this->buchungen->auskunft($id));
        $this->assertSame([$umsatz], array_map(fn ($u): int => (int) $u->id, $this->umsaetze->klaerungsliste()));
        $this->assertSame('falsche Kategorie', DB::table('aenderungsprotokoll')->where('tabelle', 'buchung')->where('aktion', 'DELETE')->value('kommentar'));
    }

    #[Test]
    public function von_hand_erfasster_umsatz_ist_bis_zum_buchen_berichtigbar(): void
    {
        // E-30 (Entscheidung 17.11.2026)
        $umsatz = $this->umsaetze->erfassen($this->kasse, '2027-06-20', '460.00', ['verwendungszweck' => 'Kuchenverkauf']);
        $this->umsaetze->berichtigen($umsatz, ['betrag' => '640.00'], 'Zahlendreher');
        $this->assertSame('640.00', $this->umsaetze->bestand($this->kasse, '2027-06-20'));

        $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-06-20', 'Kuchenverkauf Schulfest', [$umsatz], [$this->zeile('640.00', $this->beitrag, Sphaere::Wirtschaftlich)]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('schon gebucht');
        $this->umsaetze->loeschen($umsatz, 'doch nicht');
    }

    #[Test]
    public function berichtigen_braucht_eine_begruendung(): void
    {
        $umsatz = $this->umsaetze->erfassen($this->giro, '2027-01-05', '12.00');

        $this->expectException(\InvalidArgumentException::class);
        $this->umsaetze->berichtigen($umsatz, ['betrag' => '21.00'], ' ');
    }

    #[Test]
    public function die_barkasse_ist_an_keinem_tag_im_minus(): void
    {
        app(Geschaeftsjahre::class)->eroeffnungssaldo($this->jahr, $this->kasse, '100.00', 'Kassenzählung 31.12.2026');
        $zugang = $this->umsaetze->erfassen($this->kasse, '2027-01-02', '50.00');
        $this->umsaetze->erfassen($this->kasse, '2027-01-03', '-120.00');
        $this->assertSame('30.00', $this->umsaetze->bestand($this->kasse, '2027-01-03'));

        // nachträglich erfasster früherer Abgang: der 03.01. käme ins Minus
        try {
            $this->umsaetze->erfassen($this->kasse, '2027-01-02', '-40.00');
            $this->fail('I48 hätte greifen müssen');
        } catch (QueryException $e) {
            $this->assertStringContainsString('03.01.2027', $e->getMessage());
            $this->assertStringContainsString('I48', $e->getMessage());
        }

        // auch Löschen eines Zugangs zählt
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('I48');
        $this->umsaetze->loeschen($zugang, 'doppelt erfasst');
    }

    #[Test]
    public function ein_girokonto_darf_ins_minus(): void
    {
        $this->umsaetze->erfassen($this->giro, '2027-01-02', '-50.00');

        $this->assertSame('-50.00', $this->umsaetze->bestand($this->giro, '2027-01-02'));
    }

    #[Test]
    public function in_einem_abgeschlossenen_jahr_entsteht_nichts_mehr(): void
    {
        // Abgeschlossen wird nur aus „in Prüfung“ (Statusfolge 10.8, Trigger geschaeftsjahr_status_pruefen)
        // und nur nach dem letzten Tag, darum hier ein vergangenes Jahr
        $jahr = app(Geschaeftsjahre::class)->anlegen(2025);
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2025-01-01', 'Testgiro 2025');
        foreach (['in Prüfung', 'abgeschlossen'] as $status) {
            Kontextpflicht::testaufbau(fn () => DB::table('geschaeftsjahr')->where('id', $jahr)->update(['status' => $status]));
        }

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('I12');
        $this->umsaetze->erfassen($giro, '2025-07-01', '1.00');
    }

    #[Test]
    public function ohne_geschaeftsjahr_kein_umsatz(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('kein Geschäftsjahr');
        $this->umsaetze->erfassen($this->giro, '2030-01-01', '1.00');
    }

    #[Test]
    public function umsaetze_liegen_im_geschaeftsjahr_der_buchung(): void
    {
        app(Geschaeftsjahre::class)->anlegen(2028);
        $umsatz = $this->umsaetze->erfassen($this->giro, '2028-01-02', '10.00');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('im Geschäftsjahr der Buchung');
        $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-12-31', 'Beitrag', [$umsatz], [$this->zeile('10.00', $this->beitrag)]);
    }

    #[Test]
    public function vorjahreskorrektur_verweist_auf_ein_frueheres_jahr(): void
    {
        $alt = $this->buchungen->erfassen(Buchungsart::Verrechnung, '2027-05-02', 'Sachspende', [], [
            $this->zeile('80.00', $this->sachspende), $this->zeile('-80.00', $this->sachspende),
        ]);
        app(Geschaeftsjahre::class)->anlegen(2028);

        $neu = $this->buchungen->erfassen(Buchungsart::Verrechnung, '2028-02-10', 'Korrektur Sachspende 2027', [], [
            $this->zeile('-80.00', $this->sachspende), $this->zeile('80.00', $this->sachspende),
        ], vorjahreskorrekturVon: $alt);
        $this->assertSame($alt, (int) ($this->buchungen->auskunft($neu)['buchung']->vorjahreskorrektur_von ?? 0));

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('früheren Geschäftsjahr');
        $this->buchungen->erfassen(Buchungsart::Verrechnung, '2027-06-01', 'falsch herum', [], [
            $this->zeile('-1.00', $this->sachspende), $this->zeile('1.00', $this->sachspende),
        ], vorjahreskorrekturVon: $neu);
    }

    #[Test]
    public function die_regeln_greifen_auch_ohne_dienst_beim_commit(): void
    {
        // Wer am Dienst vorbei schreibt, kommt an der Datenbank nicht vorbei.
        $umsatz = $this->umsaetze->erfassen($this->giro, '2027-02-14', '-22.13');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('I15');
        DB::transaction(function () use ($umsatz): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Konsole, 'Test');
            $id = DB::table('buchung')->insertGetId([
                'geschaeftsjahr_id' => $this->jahr, 'buchungsdatum' => '2027-02-14',
                'buchungsart' => 'Einnahme/Ausgabe', 'buchungstext' => 'roh',
            ]);
            DB::table('buchung_kontoumsatz')->insert(['buchung_id' => $id, 'kontoumsatz_id' => $umsatz]);
            DB::table('buchung_zeile')->insert(['buchung_id' => $id, 'betrag' => '-20.00', 'buchungskategorie_id' => $this->beitrag, 'sphaere' => 'ideell']);
            Kassenbuchregeln::jetztPruefen();   // in Tests gibt es kein echtes COMMIT
        });
    }

    #[Test]
    public function betraege_werden_nie_als_gleitkommazahl_gerechnet(): void
    {
        $this->assertSame(-2213, Betrag::cent('-22.13'));
        $this->assertSame('0.30', Betrag::euro(Betrag::cent('0.1') + Betrag::cent('0.2')));
        $this->assertSame('1234.50', Betrag::pruefen('1234.5'));

        $this->expectException(\InvalidArgumentException::class);
        Betrag::pruefen('12,50');
    }
}
