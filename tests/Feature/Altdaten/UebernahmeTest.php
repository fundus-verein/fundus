<?php

declare(strict_types=1);

namespace Tests\Feature\Altdaten;

use App\Altdaten\Anonymisierung;
use App\Altdaten\Einstellungen;
use App\Altdaten\Exportleser;
use App\Altdaten\Meldung;
use App\Altdaten\Pruefbericht;
use App\Altdaten\Uebernahme;
use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\NachAustritt;
use App\Kommunikation\Mustertexte;
use App\Mitglieder\Mitgliedsarten;
use App\Models\User;
use App\Support\Protokoll\Kontext;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Altdatenübernahme aus FIRMA&VEREIN (Fachkonzept 6.5) mit erfundenen Problemfällen.
 *
 * Es gibt nur einen Musterexport mit einer Zeile; dieser Test spielt deshalb nach, womit echte Daten
 * kommen können: Mannheimer Quadrate, Hausnummer-Zusätze, Postleitzahlen als Zahl, Beträge als Text,
 * mehrere Werte in einer Zelle, Firmen, abweichende Kontoinhaber und Ehemalige. Alle Namen, Adressen
 * und IBANs sind erfunden.
 */
final class UebernahmeTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string IBAN_A = 'DE89370400440532013000';

    private const string IBAN_B = 'DE02500105170137075030';

    private const string IBAN_C = 'DE02120300000000202051';

    protected function setUp(): void
    {
        parent::setUp();
        // Dieselben Namen wie in der Einrichtung des Beispielvereins; Mitgliedsart gilt ab vor dem frühesten Eintritt
        $arten = app(Mitgliedsarten::class);
        $mitglied = $arten->idZurBezeichnung('Mitglied', '2026-11-18') ?? $arten->anlegen('2000-01-01', 'Mitglied', true, true);
        $beitrag = app(Beitragsarten::class);
        $art = $beitrag->idZurBezeichnung('Mitgliedsbeitrag', '2027-01-01') ?? $beitrag->anlegen('2000-01-01', 'Mitgliedsbeitrag');

        $this->parameter('beitrag.modell', 'frei');
        [$a, $b] = array_map(function (string $name): int {
            $user = $this->mitZweitemFaktor($this->konto($name));
            $this->aktiveRolle($user, Rolle::Vorsitz);

            return $user->id;
        }, ['Antrag', 'Umsetzung']);
        $saetze = app(Beitragssaetze::class);
        if ($saetze->festlegen($a, $art, $mitglied, '2026-01-01', '10.22', '24.00', 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            $saetze->umsetzen($b, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }
    }

    private function parameter(string $schluessel, mixed $wert): void
    {
        app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Satzung (Test)', kommentar: 'Test', heute: '2020-01-01');
    }

    /**
     * Eine Exportzeile; nicht genannte Spalten bleiben leer. Datumszellen als Excel-Zahl, wie sie ankommen.
     *
     * @param  array<string, mixed>  $werte
     * @return array{zeile: int, werte: array<string, mixed>}
     */
    private function zeile(int $nr, array $werte): array
    {
        // Was nicht genannt ist, ist wie bei den meisten Zeilen: Mannheim, Lastschrift, 60 €
        $vorgabe = ['ort' => 'Mannheim', 'plz' => 68161, 'zahlmerkmal' => 'Abwicklung über Konto', 'betraege' => '60,00'];

        return ['zeile' => $nr, 'werte' => $werte + $vorgabe + array_fill_keys(Exportleser::SPALTEN, null)];
    }

    private function serie(string $iso): int
    {
        return (int) (new \DateTimeImmutable($iso))->diff(new \DateTimeImmutable('1899-12-30'))->days;
    }

    /** @return array{zeilen: list<array{zeile: int, werte: array<string, mixed>}>, fehlend: list<string>, unbekannt: list<string>} */
    private function export(): array
    {
        return ['fehlend' => [], 'unbekannt' => [], 'zeilen' => [
            // Quadrat nur im kombinierten Feld, PLZ als Zahl, Mandat vor dem letzten Lauf
            $this->zeile(2, ['persnr' => 1001, 'name' => 'Beispiel', 'vorname' => 'Anna', 'briefanrede' => 'Sehr geehrte Frau Beispiel',
                'strassehausnr' => 'Q 7, 24', 'email' => 'anna@example.org', 'kontoinhaber' => 'Beispiel, Anna', 'iban' => self::IBAN_A, 'bic' => 'COBA DE FF',
                'mandatsref' => 1001, 'mandatsdat' => $this->serie('2020-05-01'), 'eintritt' => $this->serie('2020-05-01')]),
            // Hausnummer-Zusatz, PLZ mit führender Null verloren, Mandat nach dem letzten Lauf: Erstlastschrift
            $this->zeile(3, ['persnr' => 1002, 'name' => 'Muster', 'vorname' => 'Ben', 'briefanrede' => 'Sehr geehrter Herr Dr. Muster', 'titel' => 'Dr.',
                'plz' => 1067, 'ort' => 'Dresden', 'strasse' => 'Hauptstr.', 'hausnr' => '12 a', 'zahlmerkmal' => 'Abwicklung über Konto', 'betraege' => '25',
                'kontoinhaber' => 'Muster, Ben', 'iban' => self::IBAN_B, 'mandatsref' => '1002', 'mandatsdat' => '15.01.2026', 'eintritt' => '15.01.2026']),
            // Firma ohne Vorname, Überweiser
            $this->zeile(4, ['persnr' => 1003, 'name' => 'Bäckerei Krause GmbH', 'strasse' => 'N 3', 'hausnr' => 15, 'zahlmerkmal' => 'Überweisung', 'betraege' => '100,00',
                'eintritt' => $this->serie('2019-03-01')]),
            // Kind; Eltern zahlen (Peter Schmidt kommt erst danach in der Datei)
            $this->zeile(5, ['persnr' => 1004, 'name' => 'Schmidt', 'vorname' => 'Lea', 'strasse' => 'Lindenweg', 'hausnr' => '3', 'kontoinhaber' => 'Schmidt, Peter',
                'iban' => self::IBAN_C, 'mandatsref' => '1004', 'mandatsdat' => '01.03.2021', 'eintritt' => '01.03.2021']),
            $this->zeile(6, ['persnr' => 1005, 'name' => 'Schmidt', 'vorname' => 'Peter', 'strasse' => 'Lindenweg', 'hausnr' => '3', 'kontoinhaber' => 'Schmidt, Peter',
                'iban' => self::IBAN_C, 'mandatsref' => '1005', 'mandatsdat' => '01.03.2021', 'eintritt' => '01.03.2021']),
            // Kündigung im November, Austritt zum 31.12.: noch Mitglied bis Jahresende, danach kein Beitrag
            $this->zeile(7, ['persnr' => 1006, 'name' => 'Gehtbald', 'vorname' => 'Eva', 'strasse' => 'Ring', 'hausnr' => '1', 'eintritt' => '01.01.2018',
                'kuendigung' => '30.11.2026', 'austritt' => '31.12.2026']),
            // Lange ausgetreten: Löschfrist abgelaufen, nur anonym
            $this->zeile(8, ['persnr' => 1007, 'name' => 'Altlast', 'vorname' => 'Uwe', 'strasse' => 'Weg', 'hausnr' => '2', 'eintritt' => '01.01.2010', 'austritt' => '31.12.2019']),
            // Mehrere Beträge, unbekanntes Zahlmerkmal, ungültige IBAN
            $this->zeile(9, ['persnr' => 1008, 'name' => 'Vielbeitrag', 'vorname' => 'Jan', 'strasse' => 'Weg', 'hausnr' => '4', 'betraege' => '60,00; 30,00', 'eintritt' => '01.01.2020']),
            $this->zeile(10, ['persnr' => 1009, 'name' => 'Falschkonto', 'vorname' => 'Kai', 'strasse' => 'Weg', 'hausnr' => '5', 'zahlmerkmal' => 'Seltsam', 'iban' => 'DE00123456780000000000',
                'mandatsref' => '1009', 'eintritt' => '01.01.2020']),
            // Mehrere E-Mail-Adressen, eine kaputt
            $this->zeile(11, ['persnr' => 1010, 'name' => 'Postlos', 'vorname' => 'Mia', 'strasse' => 'Weg', 'hausnr' => '6', 'email' => 'a@example.org; b@example.org, kaputt', 'eintritt' => '01.01.2020']),
            // Doppelte PersNr: Fehler; fehlender Eintritt: Ersatzdatum 01.01.2025 und Prüfliste (19.11.2026)
            $this->zeile(12, ['persnr' => 1001, 'name' => 'Doppelt', 'vorname' => 'Dora', 'strasse' => 'Weg', 'hausnr' => '7', 'eintritt' => '01.01.2020']),
            $this->zeile(13, ['persnr' => 1012, 'name' => 'Ohnedatum', 'vorname' => 'Olaf', 'strasse' => 'Weg', 'hausnr' => '8']),
            // Betrag 0 und Hinweis auf Todesfall; abweichender Kontoinhaber; Mandatsreferenz doppelt
            $this->zeile(14, ['persnr' => 1013, 'name' => 'Frei', 'vorname' => 'Fritz', 'strasse' => 'Weg', 'hausnr' => '9', 'betraege' => '0,00', 'hinweis' => 'verstorben? Witwe fragen', 'eintritt' => '01.01.2020']),
            $this->zeile(15, ['persnr' => 1015, 'name' => 'Enkel', 'vorname' => 'Tom', 'strasse' => 'Weg', 'hausnr' => '10', 'kontoinhaber' => 'Maria Kunz', 'iban' => self::IBAN_B,
                'mandatsref' => '1001', 'mandatsdat' => '01.01.2022', 'eintritt' => '01.01.2022']),
        ]];
    }

    private function einstellungen(): Einstellungen
    {
        return new Einstellungen('test.xlsx', stichtag: '2026-11-18', beitragAb: '2027-01-01', letzterLauf: '2025-12-01');
    }

    private function meldungen(Pruefbericht $bericht, int $zeile): string
    {
        return implode(' | ', array_map(fn (Meldung $m): string => "{$m->stufe}:{$m->code}", $bericht->zeilen[$zeile]['meldungen']));
    }

    #[Test]
    public function probelauf_zeigt_alles_und_hinterlaesst_nichts(): void
    {
        $vorher = DB::table('mitgliedschaft')->count();
        $zaehlungVorher = DB::selectOne('select last_value, is_called from mitgliedsnummer_seq');
        $bericht = app(Uebernahme::class)->ausfuehren($this->export(), $this->einstellungen(), echt: false);
        $this->assertEquals($zaehlungVorher, DB::selectOne('select last_value, is_called from mitgliedsnummer_seq'), 'Auch die Zählung der Mitgliedsnummern bleibt, wie sie war');
        $this->assertSame($vorher, DB::table('mitgliedschaft')->count(), 'Der Probelauf darf nichts speichern');
        $this->assertSame(0, DB::table('partner')->where('typ', 'person')->whereRaw("id in (select partner_id from personenname where nachname = 'Beispiel')")->count());
        $this->assertSame(13, $bericht->mitgliederUebernommen + $bericht->anonymUebernommen);
        $this->assertSame(12, $bericht->mitgliederUebernommen);
        $this->assertSame(1, $bericht->anonymUebernommen);
        $this->assertSame(1, $bericht->nichtUebernommen);
        $this->assertGreaterThan(1015, $bericht->naechsteMitgliedsnummer, 'Nächste Nummer liegt über der höchsten übernommenen');
    }

    #[Test]
    public function echtlauf_uebernimmt_nummern_eins_zu_eins_und_stellt_die_zaehlung_nach(): void
    {
        $bericht = app(Uebernahme::class)->ausfuehren($this->export(), $this->einstellungen(), echt: true);

        $this->assertGreaterThanOrEqual(1015, (int) DB::table('mitgliedschaft')->max('mitgliedsnummer'));
        foreach ([1001, 1002, 1003, 1004, 1005, 1006, 1007, 1008, 1009, 1010, 1012, 1013, 1015] as $nummer) {
            $this->assertTrue(DB::table('mitgliedschaft')->where('mitgliedsnummer', $nummer)->exists(), "Nummer {$nummer}");
        }
        // Die zweite 1001 (PersNr doppelt) fehlt; 1012 ohne Eintritt ist mit dem Ersatzdatum da
        $this->assertSame('2025-01-01', DB::scalar('select lower(s.gueltig)::text from mitgliedschaft m join mitgliedschaft_status s on s.mitgliedschaft_id = m.id where m.mitgliedsnummer = 1012 order by lower(s.gueltig) limit 1'));
        $this->assertSame(1, DB::table('mitgliedschaft')->where('mitgliedsnummer', 1001)->count());

        // Neue Nummern beginnen oberhalb der höchsten übernommenen
        $this->assertGreaterThanOrEqual($bericht->naechsteMitgliedsnummer, (int) DB::scalar("select nextval('mitgliedsnummer_seq')"));
        $this->assertGreaterThan(1015, $bericht->naechsteMitgliedsnummer);
    }

    #[Test]
    public function anschriften_werden_bereinigt(): void
    {
        app(Uebernahme::class)->ausfuehren($this->export(), $this->einstellungen(), echt: true);

        $anschrift = fn (int $nr): \stdClass => DB::selectOne(
            'select z.strasse, z.hausnummer, z.plz, z.ort, z.land from mitgliedschaft m join anschrift a on a.partner_id = m.partner_id
               join anschrift_zustand z on z.anschrift_id = a.id where m.mitgliedsnummer = ?', [$nr]);
        $this->assertSame(['Q 7', '24', '68161'], [$anschrift(1001)->strasse, $anschrift(1001)->hausnummer, $anschrift(1001)->plz]);
        $this->assertSame('DE', $anschrift(1001)->land);
        $this->assertSame(['Hauptstr.', '12a', '01067'], [$anschrift(1002)->strasse, $anschrift(1002)->hausnummer, $anschrift(1002)->plz]);
        $this->assertSame(['N 3', '15'], [$anschrift(1003)->strasse, $anschrift(1003)->hausnummer]);
    }

    #[Test]
    public function personen_firmen_anrede_und_merkmale(): void
    {
        app(Uebernahme::class)->ausfuehren($this->export(), $this->einstellungen(), echt: true);

        $name = fn (int $nr): \stdClass => DB::selectOne(
            'select n.* from mitgliedschaft m join personenname n on n.partner_id = m.partner_id where m.mitgliedsnummer = ?', [$nr]);
        $this->assertSame(['Frau', null], [$name(1001)->anrede, $name(1001)->briefanrede], 'Standardanrede bleibt leer');
        $this->assertSame(['Herr', 'Dr.'], [$name(1002)->anrede, $name(1002)->titel]);
        $this->assertNull($name(1002)->briefanrede);

        $firma = DB::selectOne('select o.name, p.typ from mitgliedschaft m join partner p on p.id = m.partner_id join organisationsname o on o.partner_id = p.id where m.mitgliedsnummer = 1003');
        $this->assertSame(['Bäckerei Krause GmbH', 'organisation'], [$firma->name, $firma->typ]);

        $this->assertSame(2, (int) DB::scalar('select count(*) from email_adresse e join mitgliedschaft m on m.partner_id = e.partner_id where m.mitgliedsnummer = 1010'));
        $wert = DB::scalar("select z.wert from mitgliedschaft m join merkmalswert w on w.partner_id = m.partner_id join merkmalswert_zustand z on z.merkmalswert_id = w.id
                             join merkmalsdefinition_zustand d on d.merkmalsdefinition_id = w.merkmalsdefinition_id where m.mitgliedsnummer = 1001 and d.bezeichnung = 'Nr. im Altsystem'");
        $this->assertSame('1001', $wert);
    }

    #[Test]
    public function mandate_und_folgelastschrift_aus_dem_datum_des_letzten_laufs(): void
    {
        $bericht = app(Uebernahme::class)->ausfuehren($this->export(), $this->einstellungen(), echt: true);

        $mandat = fn (string $ref): \stdClass => DB::selectOne('select * from sepa_mandat where mandatsreferenz = ?', [$ref]);
        $this->assertTrue($mandat('1001')->uebernahme_genutzt);
        $this->assertSame('2025-12-01', $mandat('1001')->uebernahme_letzte_nutzung);
        $this->assertFalse($mandat('1002')->uebernahme_genutzt, 'Mandat von 2026 wurde im Lauf vom Dezember 2025 noch nicht eingezogen');
        $this->assertNull($mandat('1002')->uebernahme_letzte_nutzung);
        // Die Referenz bleibt unverändert (6.5)
        $this->assertSame(1, DB::table('sepa_mandat')->where('mandatsreferenz', '1001')->count());

        $erst = array_column($bericht->erstlastschriften, 'nummer');
        $this->assertContains(1002, $erst);
        $this->assertNotContains(1001, $erst);
        // Doppelte Referenz nur einmal gemeldet, mit der Zeile der ersten (Probelauf 19.11.2026)
        $this->assertStringContainsString('klaerung:referenz_neu', $this->meldungen($bericht, 15));
        $this->assertStringNotContainsString('referenz_doppelt', $this->meldungen($bericht, 15));
        // Die neue Referenz ist als Mandatsänderung gekennzeichnet: die bisherige steht am Mandat (8.2)
        $this->assertSame(['1001'], DB::table('sepa_mandat')->whereNotNull('bisherige_mandatsreferenz')->pluck('bisherige_mandatsreferenz')->all());
    }

    #[Test]
    public function ohne_datum_des_letzten_laufs_bleibt_die_nutzung_unbekannt_und_der_bericht_warnt(): void
    {
        $e = new Einstellungen('test.xlsx', stichtag: '2026-11-18', beitragAb: '2027-01-01');
        $bericht = app(Uebernahme::class)->ausfuehren($this->export(), $e, echt: true);

        $this->assertNull(DB::table('sepa_mandat')->where('mandatsreferenz', '1001')->value('uebernahme_genutzt'));
        $this->assertStringContainsString('--letzter-lauf', implode(' ', $bericht->allgemein));
    }

    #[Test]
    public function abweichender_kontoinhaber_bleibt_text_an_der_bankverbindung_des_mitglieds(): void
    {
        $bericht = app(Uebernahme::class)->ausfuehren($this->export(), $this->einstellungen(), echt: true);

        // Lea (1004) wird von Peter Schmidt (1005) bezahlt: Mandat und Konto gehören Lea, Peter steht nur als Text daran
        $partner = fn (int $nr): int => (int) DB::table('mitgliedschaft')->where('mitgliedsnummer', $nr)->value('partner_id');
        $inhaber = fn (int $nr): ?string => DB::table('bankverbindung_zustand as z')->join('bankverbindung as b', 'b.id', '=', 'z.bankverbindung_id')
            ->where('b.partner_id', $partner($nr))->value('z.kontoinhaber');
        $this->assertSame($partner(1004), (int) DB::table('sepa_mandat')->where('mandatsreferenz', '1004')->value('partner_id'));
        $this->assertSame($partner(1005), (int) DB::table('sepa_mandat')->where('mandatsreferenz', '1005')->value('partner_id'));
        $this->assertSame('Schmidt, Peter', $inhaber(1004));
        $this->assertNull($inhaber(1005), 'Kontoinhaber ist das Mitglied selbst: Feld bleibt leer');
        $this->assertNull($inhaber(1001));
        $this->assertStringContainsString('kontoinhaber_abweichend', $this->meldungen($bericht, 5));
        $this->assertStringNotContainsString('kontoinhaber_abweichend', $this->meldungen($bericht, 6));

        // Maria Kunz (Zeile 15) ist kein Partner: Es gibt keinen Partner „nur Zahler“ mehr
        $this->assertSame('Maria Kunz', $inhaber(1015));
        $this->assertNull(DB::selectOne("select partner_id from personenname where nachname = 'Kunz' and vorname = 'Maria'"));
        $this->assertStringContainsString('kontoinhaber_abweichend', $this->meldungen($bericht, 15));
    }

    #[Test]
    public function beitragsvereinbarungen_gelten_ab_dem_beitragsstart(): void
    {
        app(Uebernahme::class)->ausfuehren($this->export(), $this->einstellungen(), echt: true);

        $v = fn (int $nr): ?\stdClass => DB::selectOne(
            'select lower(z.gueltig)::text as ab, z.* from mitgliedschaft m join beitragsvereinbarung b on b.mitgliedschaft_id = m.id
               join beitragsvereinbarung_zustand z on z.beitragsvereinbarung_id = b.id where m.mitgliedsnummer = ?', [$nr]);
        [$a, $b, $c, $frei] = [$v(1001), $v(1002), $v(1003), $v(1013)];
        $this->assertNotNull($a);
        $this->assertNotNull($b);
        $this->assertNotNull($c);
        $this->assertNotNull($frei);
        $this->assertSame(['2027-01-01', '60.00', 'lastschrift', 'jaehrlich'], [$a->ab, $a->jahresbetrag, $a->zahlweise, $a->rhythmus]);
        $this->assertSame('25.00', $b->jahresbetrag);
        $this->assertSame('ueberweisung', $c->zahlweise);
        $this->assertNotNull($a->sepa_mandat_id);
        $this->assertNull($v(1006), 'Austritt zum 31.12.: kein Beitrag mehr im neuen Jahr');
        $this->assertNull($v(1008), 'Mehrere Beträge: nichts geraten');
        $this->assertNotNull($frei->befreiungsgrund, 'Betrag 0 wird als Befreiung übernommen');
    }

    #[Test]
    public function beitragsstart_2026_mit_spaeter_erteiltem_mandat_ergibt_zwei_zeilen(): void
    {
        // 19.11.2026: Der Jahresbeitrag 2026 wird erst im Dezember aus Fundus eingezogen (--beitrag-ab=2026-01-01).
        // Mitglied seit 2015, Mandat erst am 21.07.2026: bis dahin Überweisung, ab dem Erteilungstag Lastschrift.
        $export = ['fehlend' => [], 'unbekannt' => [], 'zeilen' => [
            $this->zeile(2, ['persnr' => 2001, 'name' => 'Spaet', 'vorname' => 'Sina', 'strasse' => 'Weg', 'hausnr' => '1', 'kontoinhaber' => 'Spaet, Sina',
                'iban' => self::IBAN_A, 'mandatsref' => '2001', 'mandatsdat' => '21.07.2026', 'eintritt' => '01.03.2015']),
            // Eintritt im Laufe des Jahres, Mandat am selben Tag: eine Zeile ab dem Eintritt
            $this->zeile(3, ['persnr' => 2002, 'name' => 'Neu', 'vorname' => 'Nils', 'strasse' => 'Weg', 'hausnr' => '2', 'kontoinhaber' => 'Neu, Nils',
                'iban' => self::IBAN_B, 'mandatsref' => '2002', 'mandatsdat' => '01.04.2026', 'eintritt' => '01.04.2026']),
        ]];
        $e = new Einstellungen('test.xlsx', stichtag: '2026-11-19', beitragAb: '2026-01-01', letzterLauf: '2025-12-01');
        $bericht = app(Uebernahme::class)->ausfuehren($export, $e, echt: true);

        $zeilen = fn (int $nr): array => array_map(fn (\stdClass $z): array => [$z->ab, $z->zahlweise, $z->sepa_mandat_id !== null], DB::select(
            'select lower(z.gueltig)::text as ab, z.zahlweise, z.sepa_mandat_id from mitgliedschaft m join beitragsvereinbarung b on b.mitgliedschaft_id = m.id
               join beitragsvereinbarung_zustand z on z.beitragsvereinbarung_id = b.id where m.mitgliedsnummer = ? order by lower(z.gueltig)', [$nr]));

        $this->assertSame([['2026-01-01', 'ueberweisung', false], ['2026-07-21', 'lastschrift', true]], $zeilen(2001));
        $this->assertSame([['2026-04-01', 'lastschrift', true]], $zeilen(2002));
        $this->assertSame(2, $bericht->vereinbarungenAngelegt);
        $this->assertStringContainsString('hinweis:mandat_spaeter', $this->meldungen($bericht, 2));
        $this->assertStringNotContainsString('vereinbarung_fehlt', $this->meldungen($bericht, 2));
    }

    #[Test]
    public function kuendigung_austritt_und_ehemalige(): void
    {
        $bericht = app(Uebernahme::class)->ausfuehren($this->export(), $this->einstellungen(), echt: true);

        // „Austritt 31.12.2026“ = letzter Tag: beendet ab 01.01.2027, Grund Kündigung mit Eingang
        $s = DB::selectOne("select s.beendigungsgrund, s.eingang_am::text as eingang, lower(s.gueltig)::text as ab from mitgliedschaft m join mitgliedschaft_status s on s.mitgliedschaft_id = m.id
                             where m.mitgliedsnummer = 1006 and s.status = 'beendet'");
        $this->assertSame(['kuendigung', '2026-11-30', '2027-01-01'], [$s->beendigungsgrund, $s->eingang, $s->ab]);

        // Lange ausgetreten: anonym, ohne Namen, Anschrift und Konto
        $anonym = DB::selectOne("select n.vorname, n.nachname, s.beendigungsgrund from mitgliedschaft m join personenname n on n.partner_id = m.partner_id
                                  join mitgliedschaft_status s on s.mitgliedschaft_id = m.id and s.status = 'beendet' where m.mitgliedsnummer = 1007");
        $this->assertSame(['Anonymisiert', 'Altmitglied 1007', 'unbekannt'], [$anonym->vorname, $anonym->nachname, $anonym->beendigungsgrund]);
        $this->assertSame(0, (int) DB::scalar('select count(*) from anschrift a join mitgliedschaft m on m.partner_id = a.partner_id where m.mitgliedsnummer = 1007'));
        $this->assertSame('anonym', $bericht->zeilen[8]['ergebnis']);
        $this->assertSame(['2019' => 1], $bericht->anonymNachJahr);
    }

    /**
     * Importregeln vom 20.11.2026: „Hinweis“ wird Notiz am Partner; ein Kündigungsdatum, das nicht als
     * Eingang taugt, auch; ein Austritt aus der Datei beendet Vereinbarung und Mandat zum Austritt.
     */
    #[Test]
    public function hinweis_kuendigung_und_austritt_nach_den_regeln_vom_20_11(): void
    {
        $export = ['fehlend' => [], 'unbekannt' => [], 'zeilen' => [
            // Kündigung vor dem Austritt: Eingang am Status; Hinweis mit Zeilenumbruch
            $this->zeile(2, ['persnr' => 2001, 'name' => 'Erfunden', 'vorname' => 'Anna', 'strasse' => 'Weg', 'hausnr' => '1', 'hinweis' => "zahlt auch für Tochter\nnur   Brief",
                'iban' => self::IBAN_A, 'mandatsref' => '2001', 'mandatsdat' => '01.03.2020', 'eintritt' => '01.03.2020', 'kuendigung' => '15.10.2026', 'austritt' => '31.12.2026']),
            // Kündigung erst nach dem Austritt erfasst: Notiz statt Eingang
            $this->zeile(3, ['persnr' => 2002, 'name' => 'Ausgedacht', 'vorname' => 'Berta', 'strasse' => 'Weg', 'hausnr' => '2',
                'iban' => self::IBAN_B, 'mandatsref' => '2002', 'mandatsdat' => '01.03.2020', 'eintritt' => '01.03.2020', 'kuendigung' => '10.01.2027', 'austritt' => '31.12.2026']),
            // Kündigung ohne Austritt: Austritt nur berechnet, Mandat bleibt aktiv (Widerruf ist endgültig)
            $this->zeile(4, ['persnr' => 2003, 'name' => 'Probe', 'vorname' => 'Dora', 'strasse' => 'Weg', 'hausnr' => '3',
                'iban' => self::IBAN_C, 'mandatsref' => '2003', 'mandatsdat' => '01.03.2020', 'eintritt' => '01.03.2020', 'kuendigung' => '02.11.2026']),
            // Unlesbare Kündigung: Rohwert als Notiz
            $this->zeile(5, ['persnr' => 2004, 'name' => 'Muster', 'vorname' => 'Erna', 'strasse' => 'Weg', 'hausnr' => '4', 'eintritt' => '01.03.2020', 'kuendigung' => 'Anfang 2025']),
            // Mandat erst nach dem Beitragsstart erteilt (zwei Zeilen), Austritt erst Ende 2027
            $this->zeile(6, ['persnr' => 2005, 'name' => 'Spaet', 'vorname' => 'Gerda', 'strasse' => 'Weg', 'hausnr' => '5',
                'iban' => self::IBAN_A, 'mandatsref' => '2005', 'mandatsdat' => '01.03.2026', 'eintritt' => '01.03.2020', 'austritt' => '31.12.2027']),
        ]];
        $e = new Einstellungen('test.xlsx', stichtag: '2026-11-20', beitragAb: '2026-01-01', letzterLauf: '2025-12-01');
        $bericht = app(Uebernahme::class)->ausfuehren($export, $e, echt: true);

        $partner = fn (int $nr): int => (int) DB::table('mitgliedschaft')->where('mitgliedsnummer', $nr)->value('partner_id');
        $notizen = fn (int $nr): array => DB::table('notiz')->where('partner_id', $partner($nr))->orderBy('id')->pluck('text')->all();
        $status = fn (int $nr): \stdClass => DB::selectOne("select s.beendigungsgrund, s.eingang_am::text as eingang, lower(s.gueltig)::text as ab
            from mitgliedschaft m join mitgliedschaft_status s on s.mitgliedschaft_id = m.id where m.mitgliedsnummer = ? and s.status = 'beendet'", [$nr]);
        $mandat = fn (string $ref): array => array_map(fn (\stdClass $z): string => "{$z->status} ab {$z->ab}", DB::select(
            'select z.status, lower(z.gueltig)::text as ab from sepa_mandat m join sepa_mandat_zustand z on z.sepa_mandat_id = m.id
              where m.mandatsreferenz = ? order by lower(z.gueltig)', [$ref]));
        $vereinbarungBis = fn (int $nr): ?string => DB::scalar('select max(upper(z.gueltig))::text from beitragsvereinbarung v
            join beitragsvereinbarung_zustand z on z.beitragsvereinbarung_id = v.id join mitgliedschaft m on m.id = v.mitgliedschaft_id where m.mitgliedsnummer = ?', [$nr]);

        // Hinweis: Notiz mit Importtag, Zeilenumbruch bleibt, Datum = Importtag
        $this->assertSame(["Hinweis aus dem Altsystem:\nzahlt auch für Tochter\nnur Brief"], $notizen(2001));
        $this->assertSame(['2026-11-20'], DB::table('notiz')->where('partner_id', $partner(2001))->pluck('datum')->map(fn ($d): string => substr((string) $d, 0, 10))->all());
        $this->assertSame(['kuendigung', '2026-10-15', '2027-01-01'], [$status(2001)->beendigungsgrund, $status(2001)->eingang, $status(2001)->ab]);

        // Kündigung nach dem Austritt: kein Eingang, Grund unbekannt, Datum in der Notiz
        $this->assertSame(['unbekannt', null], [$status(2002)->beendigungsgrund, $status(2002)->eingang]);
        $this->assertCount(1, $notizen(2002));
        $this->assertStringContainsString('10.01.2027', $notizen(2002)[0]);
        $this->assertStringContainsString('klaerung:kuendigung_nach_austritt', $this->meldungen($bericht, 3));

        // Unlesbare Kündigung: Rohwert in der Notiz, Mitgliedschaft läuft
        $this->assertSame(['Kündigung laut Altsystem: „Anfang 2025“ (kein lesbares Datum)'], $notizen(2004));

        // Austritt aus der Datei: Vereinbarung endet, Mandat ab dem Austritt widerrufen
        $this->assertSame(['aktiv ab 2020-03-01', 'widerrufen ab 2027-01-01'], $mandat('2001'));
        $this->assertSame(['aktiv ab 2020-03-01', 'widerrufen ab 2027-01-01'], $mandat('2002'));
        $this->assertSame('2027-01-01', $vereinbarungBis(2001));
        $this->assertSame('Mitgliedschaft beendet (Altsystem)', DB::table('sepa_mandat_zustand')->where('status', 'widerrufen')->value('grund'));
        $this->assertStringContainsString('hinweis:mandat_beendet', $this->meldungen($bericht, 2));
        // Mandat nach dem Beitragsstart: auch die zweite Zeile der Vereinbarung endet zum Austritt
        $this->assertSame(['aktiv ab 2026-03-01', 'widerrufen ab 2028-01-01'], $mandat('2005'));
        $this->assertSame('2028-01-01', $vereinbarungBis(2005));

        // Austritt nur aus der Kündigung berechnet: nichts widerrufen, Vereinbarung offen
        $this->assertSame(['aktiv ab 2020-03-01'], $mandat('2003'));
        $this->assertNull($vereinbarungBis(2003));

        $this->assertSame(3, $bericht->mandateBeendet);
        $this->assertSame(3, $bericht->notizenAngelegt);
        // Die Prüfliste „Nach Austritt“ hat nichts mehr zu tun, außer dem berechneten Austritt
        $faelle = app(NachAustritt::class)->faelle();
        $this->assertSame([2003], array_values(array_unique(array_map(fn (array $f): int => (int) $f['mitgliedsnummer'], $faelle))));
    }

    #[Test]
    public function bericht_meldet_unklares_statt_zu_raten(): void
    {
        $bericht = app(Uebernahme::class)->ausfuehren($this->export(), $this->einstellungen(), echt: false);

        $this->assertStringContainsString('plz_aufgefuellt', $this->meldungen($bericht, 3));
        $this->assertStringContainsString('betrag_mehrfach', $this->meldungen($bericht, 9));
        $this->assertStringContainsString('zahlmerkmal_unbekannt', $this->meldungen($bericht, 10));
        $this->assertStringContainsString('iban_ungueltig', $this->meldungen($bericht, 10));
        $this->assertStringContainsString('email_ungueltig', $this->meldungen($bericht, 11));
        $this->assertStringContainsString('fehler:nummer_doppelt', $this->meldungen($bericht, 12));
        $this->assertStringContainsString('klaerung:eintritt_ersatz', $this->meldungen($bericht, 13));
        // „Hinweis“ wird Notiz am Partner und steht darum im Protokoll, ohne den Text (20.11.2026)
        $this->assertStringContainsString('hinweis:hinweis_als_notiz', $this->meldungen($bericht, 14));
        $this->assertStringContainsString('betrag_null', $this->meldungen($bericht, 14));
        $this->assertStringNotContainsString('organisation_vermutet', $this->meldungen($bericht, 4));
        $this->assertSame(['31.12.' => 2], $bericht->austrittstage, 'Beide Austritte liegen am 31.12.: stützt die Annahme „letzter Tag“');
        $this->assertStringContainsString('Zeile;', trim(substr($bericht->alsCsv(), 3)));
    }

    #[Test]
    public function teilbare_fassung_enthaelt_zaehler_und_beispiele_aber_keine_personendaten(): void
    {
        $bericht = app(Uebernahme::class)->ausfuehren($this->export(), $this->einstellungen(), echt: false);
        $teilbar = $bericht->teilbar(new Anonymisierung(versatz: -8, festeDaten: $bericht->festeDaten));

        // Kein Wert, der eine Person erkennen lässt: Namen, Straßen, Orte, E-Mail, IBAN, Mitgliedsnummern, Dateiname
        foreach (['Anna', 'Muster', 'Krause', 'Schmidt', 'Vielbeitrag', 'Falschkonto', 'Postlos', 'Doppelt', 'Ohnedatum', 'Kunz',
            'Lindenweg', 'Hauptstr', 'Dresden', 'Mannheim', 'example.org', 'kaputt', 'DE00', 'DE89', 'DE02', '1001', '1009', '68161', 'test.xlsx', 'Witwe'] as $echt) {
            $this->assertDoesNotMatchRegularExpression('/\b'.preg_quote($echt, '/').'(?!\p{Ll})/u', $teilbar, "„{$echt}“ darf in der teilbaren Fassung nicht stehen");
        }
        // Wohl aber Zähler, Klartext-Werte und je Grund ein Beispiel mit erhaltener Form
        $this->assertStringContainsString('### iban_ungueltig (1 Zeile)', $teilbar);
        $this->assertStringContainsString('### zahlmerkmal_unbekannt (1 Zeile)', $teilbar);
        $this->assertStringContainsString('| Seltsam | 1 |', $teilbar);
        $this->assertStringContainsString('| Abwicklung über Konto |', $teilbar);
        $this->assertStringContainsString('| 60,00; 30,00 | 1 |', $teilbar);
        $this->assertStringContainsString('Postleitzahl „9999“ auf 5 Stellen aufgefüllt', $teilbar);
        $this->assertStringContainsString('| 9999 (Zahl) | 1 |', $teilbar, 'Form der Postleitzahl als Zahl');
        $this->assertStringContainsString('| HausNr | 99 x |', $teilbar);
        $this->assertStringContainsString('| Hinweis | (Text, 24 Zeichen) |', $teilbar);
        $this->assertStringContainsString('| BriefAnrede | Sehr geehrter Herr Dr. Xxxxxx |', $teilbar);
        $this->assertMatchesRegularExpression('/PersNr E\d+ steht schon in Zeile 2/', $teilbar);
        // Daten um 8 Jahre zurück verschoben, Tag und Monat und der Beitragsstart bleiben
        $this->assertStringContainsString('| Eintritt | 15.01.2018 |', $teilbar);
        $this->assertStringContainsString('Beendigungsgrund „unbekannt (Übernahme)“', $teilbar);
        $this->assertStringContainsString('01.01.2027', $teilbar);
        $this->assertStringContainsString('(Datumszelle aus Excel)', $teilbar);
    }

    #[Test]
    public function import_befehl_schreibt_mit_dem_bericht_auch_die_teilbare_fassung(): void
    {
        $ordner = sys_get_temp_dir().'/fundus-teilbar-'.bin2hex(random_bytes(4));
        mkdir($ordner);
        $datei = $ordner.'/export.csv';
        file_put_contents($datei, "PersNr;Name;Vorname;Strasse;HausNr;PLZ;Ort;Zahlmerkmal;Beträge;Eintritt\n4711;Erfunden;Erna;Q 7;24;68161;Mannheim;Komisch;60,00;01.02.2020\n");

        /** @var PendingCommand $befehl */
        $befehl = $this->artisan('fundus:import', ['was' => 'firmaverein', 'datei' => $datei, '--stichtag' => '2026-11-18', '--letzter-lauf' => '2025-12-01', '--bericht' => $ordner.'/pruefliste.csv']);
        $befehl->assertExitCode(0)->run();

        $this->assertFileExists($ordner.'/pruefliste.csv');
        $this->assertStringContainsString('Erfunden', (string) file_get_contents($ordner.'/pruefliste.csv'));
        $teilbar = (string) file_get_contents($ordner.'/pruefliste-teilbar.md');
        $this->assertStringContainsString('teilbare Fassung', $teilbar);
        $this->assertStringContainsString('Komisch', $teilbar);
        $this->assertStringNotContainsString('Erfunden', $teilbar);
        $this->assertStringNotContainsString('4711', $teilbar);
        array_map('unlink', glob($ordner.'/*') ?: []);
        rmdir($ordner);
    }

    #[Test]
    public function familieneintrag_wird_eine_mitgliedschaft_und_fehlende_anschrift_ist_nur_ein_hinweis(): void
    {
        $export = ['fehlend' => [], 'unbekannt' => [], 'zeilen' => [
            // Briefanrede an die Familie: Anna wird Mitglied, die Briefanrede bleibt (Fachkonzept 21.1 Nr. 54)
            $this->zeile(2, ['persnr' => 2001, 'name' => 'Muster', 'vorname' => 'Anna', 'briefanrede' => 'Sehr geehrte Familie Muster',
                'strasse' => 'Weg', 'hausnr' => '1', 'eintritt' => '01.01.2020']),
            // Name komplett im Namensfeld, kein Vorname: nicht aufgeteilt, als Familie mit dem Namen 1:1
            $this->zeile(3, ['persnr' => 2002, 'name' => 'Karl u. Lisa Beispiel', 'briefanrede' => 'Liebe Familie Beispiel-Weber',
                'strasse' => 'Weg', 'hausnr' => '2', 'eintritt' => '01.01.2020']),
            // Gar keine Anschrift: kein Fehler, nur ein Hinweis
            $this->zeile(4, ['persnr' => 2003, 'name' => 'Ohne', 'vorname' => 'Adresse', 'plz' => null, 'ort' => null, 'eintritt' => '01.01.2020']),
            // „Nichtzahler“ gilt als beitragsfrei: nur ein Hinweis, keine Klärung
            $this->zeile(5, ['persnr' => 2004, 'name' => 'Mann', 'vorname' => 'Max', 'strasse' => 'Weg', 'hausnr' => '3', 'zahlmerkmal' => 'Nichtzahler', 'eintritt' => '01.01.2020']),
            // „Familie Muster“ ohne Vorname: wer gemeint ist, bleibt offen; als Familie übernommen, Hinweis (19.11.2026)
            $this->zeile(6, ['persnr' => 2005, 'name' => 'Familie Muster', 'strasse' => 'Weg', 'hausnr' => '4', 'eintritt' => '01.01.2020']),
            // Paar im Vornamen: eine Mitgliedschaft, Vorname 1:1 (19.11.2026)
            $this->zeile(7, ['persnr' => 2006, 'name' => 'Muster', 'vorname' => 'Renate & Wolf', 'briefanrede' => 'Liebe Renate, lieber Wolf',
                'strasse' => 'Weg', 'hausnr' => '5', 'zahlmerkmal' => 'Rechnung', 'eintritt' => '01.01.2020']),
        ]];

        $bericht = app(Uebernahme::class)->ausfuehren($export, $this->einstellungen(), echt: true);

        $this->assertStringContainsString('hinweis:zahlmerkmal_nichtzahler', $this->meldungen($bericht, 5));
        $this->assertStringNotContainsString('klaerung', $this->meldungen($bericht, 5));
        $this->assertSame(6, $bericht->mitgliederUebernommen);
        $this->assertStringContainsString('hinweis:familie', $this->meldungen($bericht, 2));
        $this->assertStringNotContainsString('anrede_unklar', $this->meldungen($bericht, 2));
        $this->assertStringContainsString('hinweis:familie_ohne_vorname', $this->meldungen($bericht, 3));
        $this->assertStringContainsString('hinweis:familie', $this->meldungen($bericht, 7));
        $this->assertStringNotContainsString('klaerung', $this->meldungen($bericht, 7));
        $this->assertStringContainsString('hinweis:familie_ohne_vorname', $this->meldungen($bericht, 6));
        $this->assertStringContainsString('hinweis:anschrift_fehlt', $this->meldungen($bericht, 4));
        $this->assertStringNotContainsString('fehler', $this->meldungen($bericht, 4));

        $person = fn (int $nr): ?object => DB::selectOne('select p.typ, n.vorname, n.nachname, n.briefanrede from mitgliedschaft m join partner p on p.id = m.partner_id
                                   join personenname n on n.partner_id = p.id where m.mitgliedsnummer = ?', [$nr]);
        $this->assertEquals((object) ['typ' => 'person', 'vorname' => 'Anna', 'nachname' => 'Muster', 'briefanrede' => 'Sehr geehrte Familie Muster'], $person(2001));
        $this->assertEquals((object) ['typ' => 'person', 'vorname' => 'Renate & Wolf', 'nachname' => 'Muster', 'briefanrede' => 'Liebe Renate, lieber Wolf'], $person(2006));
        $this->assertSame(1, DB::table('mitgliedschaft')->where('mitgliedsnummer', 2006)->count(), 'eine Mitgliedschaft für das Paar');
        $this->assertSame(2, DB::table('partner')->where('typ', 'familie')->count(), 'Familie nur, wenn kein Vorname eine Person nennt');
        $this->assertSame('Karl u. Lisa Beispiel', DB::scalar('select o.name from mitgliedschaft m join organisationsname o on o.partner_id = m.partner_id where m.mitgliedsnummer = 2002'));
        $this->assertSame('Familie Muster', DB::scalar('select o.name from mitgliedschaft m join organisationsname o on o.partner_id = m.partner_id where m.mitgliedsnummer = 2005'));
        $this->assertSame(0, (int) DB::scalar('select count(*) from anschrift a join mitgliedschaft m on m.partner_id = a.partner_id where m.mitgliedsnummer = 2003'));
    }

    #[Test]
    public function probelauf_19_11_genauer_gelesen(): void
    {
        // Fälle aus dem echten Probelauf (19.11.2026), mit erfundenen Werten
        $export = ['fehlend' => [], 'unbekannt' => [], 'zeilen' => [
            // Kontoinhaber nur mit Nachnamen: dieselbe Person
            $this->zeile(2, ['persnr' => 3001, 'name' => 'Nurname', 'vorname' => 'Nina', 'strasse' => 'Weg', 'hausnr' => '1', 'kontoinhaber' => 'Nurname',
                'iban' => self::IBAN_A, 'mandatsref' => 3001, 'mandatsdat' => '01.03.2021', 'eintritt' => '01.03.2021']),
            // Hausnummer schon im Feld „Strasse“, HausNr leer
            $this->zeile(3, ['persnr' => 3002, 'name' => 'Strassig', 'vorname' => 'Sven', 'strasse' => 'Lange Rötterstr. 120', 'strassehausnr' => 'Lange Rötterstr. 120',
                'iban' => self::IBAN_B, 'mandatsref' => 3002, 'mandatsdat' => '01.03.2021', 'eintritt' => '01.03.2021']),
            // Land in eigener Schreibweise
            $this->zeile(4, ['persnr' => 3003, 'name' => 'Brite', 'vorname' => 'Bea', 'land' => 'Grossbritanien', 'plz' => 'SW1 1AA', 'ort' => 'London',
                'strassehausnr' => 'Baker Street 21', 'zahlmerkmal' => 'Rechnung', 'eintritt' => '01.03.2021']),
            // Mandatsreferenz doppelt: das zweite Mandat bekommt eine neue Referenz und wird trotzdem eingezogen
            $this->zeile(5, ['persnr' => 3004, 'name' => 'Zweitref', 'vorname' => 'Zoe', 'strasse' => 'Weg', 'hausnr' => '2',
                'iban' => self::IBAN_C, 'mandatsref' => 3001, 'mandatsdat' => '01.03.2021', 'eintritt' => '01.03.2021']),
            // Austritt zum 31.12.2026: übernommen, aber am 01.01.2027 kein laufendes Mitglied mehr
            $this->zeile(6, ['persnr' => 3005, 'name' => 'Gehtbald', 'vorname' => 'Gert', 'strasse' => 'Weg', 'hausnr' => '3', 'eintritt' => '01.01.2018',
                'kuendigung' => '30.11.2026', 'austritt' => '31.12.2026']),
        ]];

        $bericht = app(Uebernahme::class)->ausfuehren($export, $this->einstellungen(), echt: true);

        $this->assertStringNotContainsString('kontoinhaber_abweichend', $this->meldungen($bericht, 2));
        $this->assertStringNotContainsString('strasse', $this->meldungen($bericht, 3));
        $anschrift = fn (int $nr): ?object => DB::selectOne('select z.strasse, z.hausnummer, z.land from anschrift a join anschrift_zustand z on z.anschrift_id = a.id
                                   join mitgliedschaft m on m.partner_id = a.partner_id where m.mitgliedsnummer = ?', [$nr]);
        $this->assertEquals((object) ['strasse' => 'Lange Rötterstr.', 'hausnummer' => '120', 'land' => 'DE'], $anschrift(3002));
        $this->assertEquals((object) ['strasse' => 'Baker Street', 'hausnummer' => '21', 'land' => 'GB'], $anschrift(3003));
        $this->assertStringNotContainsString('land', $this->meldungen($bericht, 4));

        // Neue Referenz nach dem Vereinsparameter, erste Lastschrift darauf als Erstlastschrift
        $this->assertStringNotContainsString('referenz_doppelt', $this->meldungen($bericht, 5));
        $this->assertStringContainsString('klaerung:referenz_neu', $this->meldungen($bericht, 5));
        $texte = array_map(fn (Meldung $m): string => $m->text, array_filter($bericht->zeilen[5]['meldungen'], fn (Meldung $m): bool => $m->code === 'referenz_neu'));
        $this->assertStringContainsString('steht schon in Zeile 2', implode(' ', $texte));
        $neu = DB::selectOne('select s.mandatsreferenz, s.uebernahme_genutzt from sepa_mandat s join mitgliedschaft m on m.partner_id = s.partner_id where m.mitgliedsnummer = 3004');
        $this->assertNotNull($neu);
        $this->assertNotSame('3001', $neu->mandatsreferenz);
        $this->assertFalse((bool) $neu->uebernahme_genutzt);
        $this->assertSame(1, $bericht->neueReferenzen);
        $this->assertContains($neu->mandatsreferenz, array_column($bericht->erstlastschriften, 'referenz'));

        // Abgleich zum Beitragsstart: Wer zum 31.12. austritt, zählt auf keiner Seite mit
        $this->assertSame(5, $bericht->mitgliederUebernommen);
        $this->assertSame([['laufende Mitglieder am 01.01.2027', 4, 4], ['Lastschriftzahler mit Mandat', 3, 3]], array_slice($bericht->abgleich(), 0, 2));
        $this->assertSame($bericht->beitragssummeLautDatei, $bericht->beitragssummeUebernommen);
    }

    #[Test]
    public function restfaelle_aus_dem_zweiten_probelauf_werden_uebernommen(): void
    {
        // Fälle aus dem zweiten Probelauf (19.11.2026), mit erfundenen Werten: übernehmen und protokollieren statt ablehnen
        $export = ['fehlend' => [], 'unbekannt' => [], 'zeilen' => [
            // Unklare Briefanrede: Anrede „Person“
            $this->zeile(2, ['persnr' => 4001, 'name' => 'Neutral', 'vorname' => 'Kim', 'briefanrede' => 'Hallo Kim', 'strasse' => 'Weg', 'hausnr' => '1',
                'zahlmerkmal' => 'Rechnung', 'betraege' => '20,00', 'eintritt' => '01.03.2021']),
            // Straße ohne Hausnummer: Anschrift trotzdem übernommen
            $this->zeile(3, ['persnr' => 4002, 'name' => 'Anger', 'vorname' => 'Ali', 'strasse' => 'Am Anger', 'zahlmerkmal' => 'Rechnung', 'betraege' => '20,00', 'eintritt' => '01.03.2021']),
            // Lastschrift ohne Mandatsreferenz: Mandat mit neuer Referenz ergänzt; abweichender Kontoinhaber (Erklärtext mit „Art. 14“)
            $this->zeile(4, ['persnr' => 4003, 'name' => 'Ohnemandat', 'vorname' => 'Olga', 'strasse' => 'Weg', 'hausnr' => '14', 'kontoinhaber' => 'Erna Zahlt',
                'iban' => self::IBAN_A, 'zahlmerkmal' => 'Abwicklung über Konto', 'betraege' => '20,00', 'eintritt' => '01.03.2021']),
            // Kein Eintritt: Ersatzdatum aus dem Vereinsparameter
            $this->zeile(5, ['persnr' => 4004, 'name' => 'Spaet', 'vorname' => 'Sam', 'strasse' => 'Weg', 'hausnr' => '2', 'zahlmerkmal' => 'Rechnung', 'betraege' => '20,00']),
        ]];

        $bericht = app(Uebernahme::class)->ausfuehren($export, $this->einstellungen(), echt: true);

        $this->assertSame(4, $bericht->mitgliederUebernommen);
        $this->assertSame(0, $bericht->nichtUebernommen);
        $this->assertStringContainsString('hinweis:anrede_unklar', $this->meldungen($bericht, 2));
        $this->assertSame('Person', DB::scalar('select n.anrede from mitgliedschaft m join personenname n on n.partner_id = m.partner_id where m.mitgliedsnummer = 4001'));

        $this->assertStringContainsString('klaerung:hausnummer_fehlt', $this->meldungen($bericht, 3));
        $anschrift = DB::selectOne('select z.strasse, z.hausnummer from anschrift a join anschrift_zustand z on z.anschrift_id = a.id join mitgliedschaft m on m.partner_id = a.partner_id where m.mitgliedsnummer = 4002');
        $this->assertEquals((object) ['strasse' => 'Am Anger', 'hausnummer' => null], $anschrift);

        // Lastschrift mit IBAN, ohne Mandatsreferenz: Mandat mit neuer Referenz ergänzt (21.11.2026)
        $this->assertStringContainsString('klaerung:mandat_ergaenzt', $this->meldungen($bericht, 4));
        $this->assertStringNotContainsString('lastschrift_ohne_mandat', $this->meldungen($bericht, 4));
        $vereinbarung = DB::selectOne('select z.zahlweise, z.sepa_mandat_id from mitgliedschaft m join beitragsvereinbarung b on b.mitgliedschaft_id = m.id
                                       join beitragsvereinbarung_zustand z on z.beitragsvereinbarung_id = b.id where m.mitgliedsnummer = 4003');
        $this->assertSame('lastschrift', $vereinbarung->zahlweise);
        $this->assertNotNull($vereinbarung->sepa_mandat_id);
        $this->assertSame(1, $bericht->mandateErgaenzt);

        $this->assertStringContainsString('klaerung:eintritt_ersatz', $this->meldungen($bericht, 5));
        $this->assertSame('2025-01-01', DB::scalar('select min(lower(s.gueltig))::text from mitgliedschaft m join mitgliedschaft_status s on s.mitgliedschaft_id = m.id where m.mitgliedsnummer = 4004'));

        // Teilbare Fassung: Gesetzesverweise im Erklärtext bleiben, auch wenn die Hausnummer der Zeile 14 ist
        $teilbar = $bericht->teilbar(new Anonymisierung(versatz: -8, festeDaten: $bericht->festeDaten));
        $this->assertStringContainsString('Datenschutzhinweise (Art. 14)', $teilbar);
        $this->assertStringNotContainsString('Art. 99', $teilbar);
    }

    #[Test]
    public function zweiter_lauf_uebernimmt_nichts_doppelt(): void
    {
        $uebernahme = app(Uebernahme::class);
        $uebernahme->ausfuehren($this->export(), $this->einstellungen(), echt: true);
        $anzahl = DB::table('mitgliedschaft')->count();

        $zweiter = $uebernahme->ausfuehren($this->export(), $this->einstellungen(), echt: true);
        $this->assertSame($anzahl, DB::table('mitgliedschaft')->count());
        $this->assertSame(0, $zweiter->mitgliederUebernommen);
        $this->assertGreaterThan(0, $zweiter->schonVorhanden);
    }

    #[Test]
    public function aenderungsprotokoll_nennt_import_und_datei(): void
    {
        app(Uebernahme::class)->ausfuehren($this->export(), $this->einstellungen(), echt: true);

        $eintrag = DB::selectOne("select aenderungsart, quelle, vorgang, bezug from aenderungsprotokoll where tabelle = 'mitgliedschaft' and neu ->> 'mitgliedsnummer' = '1001' order by lfd_nr limit 1");
        $this->assertSame(['Import', 'Import', 'Altdatenimport', 'test.xlsx'], [$eintrag->aenderungsart, $eintrag->quelle, $eintrag->vorgang, $eintrag->bezug]);
    }

    /** Backlog 3, Teil A: Der Ersteller des Imports steht auch im Änderungsprotokoll, danach gilt er nicht mehr */
    #[Test]
    public function befehl_schreibt_den_ersteller_ins_aenderungsprotokoll(): void
    {
        $ich = User::factory()->create();
        $mappe = new Spreadsheet;
        $blatt = $mappe->getActiveSheet();
        foreach (['PersNr', 'Name', 'Vorname', 'PLZ', 'Ort', 'Strasse', 'HausNr', 'Zahlmerkmal', 'Beträge', 'Eintritt'] as $i => $kopf) {
            $blatt->setCellValue([$i + 1, 1], $kopf);
        }
        foreach ([2001, 'Probe', 'Pia', 1067, 'Dresden', 'Hauptstr.', 3, 'Überweisung', '30,00', 45605] as $i => $wert) {
            $blatt->setCellValue([$i + 1, 2], $wert);
        }
        $pfad = tempnam(sys_get_temp_dir(), 'fv').'.xlsx';
        (new Xlsx($mappe))->save($pfad);

        try {
            $befehl = $this->artisan('fundus:import', ['was' => 'firmaverein', 'datei' => $pfad, '--stichtag' => '2026-11-18', '--letzter-lauf' => '2025-12-01',
                '--uebernehmen' => true, '--ersteller' => $ich->email]);
            $this->assertInstanceOf(PendingCommand::class, $befehl);
            $befehl->assertExitCode(0)->run();
        } finally {
            unlink($pfad);
        }

        $eintrag = DB::selectOne("select benutzer_id from aenderungsprotokoll where tabelle = 'mitgliedschaft' and neu ->> 'mitgliedsnummer' = '2001' order by lfd_nr limit 1");
        $this->assertSame($ich->id, $eintrag->benutzer_id);
        $this->assertNull(Kontext::benutzerId(), 'der Ersteller bleibt nicht im Kontext hängen');
    }

    #[Test]
    public function befehl_zeigt_den_probelauf_und_speichert_nichts(): void
    {
        $mappe = new Spreadsheet;
        $blatt = $mappe->getActiveSheet();
        foreach (['PersNr', 'Name', 'Vorname', 'PLZ', 'Ort', 'Strasse', 'HausNr', 'Zahlmerkmal', 'Beträge', 'Eintritt'] as $i => $kopf) {
            $blatt->setCellValue([$i + 1, 1], $kopf);
        }
        foreach ([2001, 'Probe', 'Pia', 1067, 'Dresden', 'Hauptstr.', 3, 'Überweisung', '30,00', 45605] as $i => $wert) {
            $blatt->setCellValue([$i + 1, 2], $wert);
        }
        $pfad = tempnam(sys_get_temp_dir(), 'fv').'.xlsx';
        (new Xlsx($mappe))->save($pfad);

        try {
            $befehl = $this->artisan('fundus:import', ['was' => 'firmaverein', 'datei' => $pfad, '--stichtag' => '2026-11-18', '--letzter-lauf' => '2025-12-01']);
            $this->assertInstanceOf(PendingCommand::class, $befehl);
            $befehl->expectsOutputToContain('Probelauf Übernahme')
                ->expectsOutputToContain('nichts wurde gespeichert')
                ->assertExitCode(0)
                ->run();
        } finally {
            unlink($pfad);
        }

        $this->assertFalse(DB::table('mitgliedschaft')->where('mitgliedsnummer', 2001)->exists());
        $fehlt = $this->artisan('fundus:import', ['was' => 'firmaverein', 'datei' => $pfad.'.fehlt']);
        $this->assertInstanceOf(PendingCommand::class, $fehlt);
        $fehlt->assertExitCode(1);
    }

    #[Test]
    public function fehlende_mitgliedsart_nennt_was_es_gibt(): void
    {
        $e = new Einstellungen('test.xlsx', stichtag: '2026-11-18', artPerson: 'Gibtesnicht');
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Vorhanden:');
        app(Uebernahme::class)->ausfuehren($this->export(), $e, echt: false);
    }

    #[Test]
    public function ein_langer_import_frischt_die_statistik_auf_und_laeuft_durch(): void
    {
        // Mehr als 100 Zeilen: Der Import ruft import_statistik_aktualisieren() (ANALYZE) in seiner Transaktion auf
        $zeilen = [];
        for ($i = 1; $i <= 120; $i++) {
            $zeilen[] = $this->zeile($i + 1, ['persnr' => 7000 + $i, 'name' => "Lang{$i}", 'vorname' => 'Test', 'strasse' => 'Weg', 'hausnr' => (string) $i,
                'zahlmerkmal' => 'Überweisung', 'eintritt' => '01.03.2021']);
        }
        $schritte = [];
        $uebernahme = app(Uebernahme::class);
        $uebernahme->fortschritt = function (string $schritt, int $nr, int $gesamt) use (&$schritte): void {
            $schritte[] = [$schritt, $nr, $gesamt];
        };

        $bericht = $uebernahme->ausfuehren(['fehlend' => [], 'unbekannt' => [], 'zeilen' => $zeilen], $this->einstellungen(), echt: false);

        $this->assertSame(120, $bericht->mitgliederUebernommen);
        $this->assertContains(['Mitglieder', 120, 120], $schritte);
        $this->assertSame(0, DB::table('mitgliedschaft')->where('mitgliedsnummer', 7001)->count(), 'Probelauf rollt zurück');
    }

    #[Test]
    public function dieselbe_person_mehrfach_mitglied_wird_ein_partner_mit_einer_laufenden_mitgliedschaft(): void
    {
        // 21.11.2026: Eltern sind im Altsystem je Kind einmal Mitglied. Gleicher Name und gleiche Anschrift,
        // IBAN oder E-Mail = dieselbe Person. Getrennte Zeiträume bleiben eigene Mitgliedschaften desselben Partners.
        $ich = $this->anmelden(Rolle::Vorsitz);
        app(Mustertexte::class)->uebernehmen(['uebernahme_mitteilung', 'uebernahme_mitteilung'], '2026-01-01');
        $mutter = ['name' => 'Kindermann', 'vorname' => 'Maria', 'strasse' => 'Lindenweg', 'hausnr' => '5', 'email' => 'maria@example.org'];
        $export = ['fehlend' => [], 'unbekannt' => [], 'zeilen' => [
            // erstes Kind, inzwischen ausgetreten; Lücke bis zum zweiten Kind
            $this->zeile(2, $mutter + ['persnr' => 2001, 'iban' => self::IBAN_A, 'mandatsref' => '2001', 'mandatsdat' => '01.09.2018', 'betraege' => '20,00',
                'eintritt' => '01.09.2018', 'austritt' => '31.12.2023']),
            // zweites und drittes Kind, laufen beide: eine Mitgliedschaft, Beitrag addiert; das dritte ohne Mandatsreferenz, andere Anschrift
            $this->zeile(3, $mutter + ['persnr' => 2002, 'iban' => self::IBAN_A, 'mandatsref' => '2002', 'mandatsdat' => '01.09.2024', 'betraege' => '20,00', 'eintritt' => '01.09.2024']),
            $this->zeile(4, ['strasse' => 'Ring', 'hausnr' => '9'] + $mutter + ['persnr' => 2003, 'iban' => self::IBAN_A, 'betraege' => '30,00', 'eintritt' => '01.09.2025']),
            // gleicher Name, aber nichts gemeinsam: nicht zusammengefasst, nur gemeldet
            $this->zeile(5, ['persnr' => 2005, 'name' => 'Kindermann', 'vorname' => 'Maria', 'strasse' => 'Bergstraße', 'hausnr' => '1', 'plz' => 69117, 'ort' => 'Heidelberg',
                'iban' => self::IBAN_B, 'mandatsref' => '2005', 'mandatsdat' => '01.01.2022', 'eintritt' => '01.01.2022']),
        ]];
        $einstellungen = new Einstellungen('test.xlsx', stichtag: '2026-11-18', beitragAb: '2027-01-01', letzterLauf: '2025-12-01', ersteller: $ich->id);

        $bericht = app(Uebernahme::class)->ausfuehren($export, $einstellungen, echt: true);

        $this->assertSame(1, $bericht->zusammengefasst);
        $this->assertSame('zusammengefasst', $bericht->zeilen[4]['ergebnis']);
        $this->assertStringContainsString('klaerung:zusammengefasst', $this->meldungen($bericht, 3));
        $this->assertStringContainsString('hinweis:aufgegangen', $this->meldungen($bericht, 4));
        $this->assertStringContainsString('klaerung:dublette_verdacht', $this->meldungen($bericht, 5));
        $this->assertSame(0, DB::table('mitgliedschaft')->where('mitgliedsnummer', 2003)->count());

        // Ein Partner mit zwei Mitgliedschaften: 2001 (beendet) und 2002 (läuft, Eintritt des zweiten Kindes)
        $partner = DB::table('mitgliedschaft')->whereIn('mitgliedsnummer', [2001, 2002])->pluck('partner_id', 'mitgliedsnummer');
        $this->assertSame($partner[2001], $partner[2002]);
        $this->assertNotSame($partner[2001], DB::table('mitgliedschaft')->where('mitgliedsnummer', 2005)->value('partner_id'));
        $this->assertSame(1, DB::table('email_adresse')->where('partner_id', $partner[2001])->count(), 'jede Adresse einmal');

        // Beitrag zusammen 50 €, über das Mandat 2002 (2003 hatte keins und braucht keins mehr)
        $v = DB::selectOne('select z.jahresbetrag::text as betrag, z.zahlweise, m.mandatsreferenz from mitgliedschaft s join beitragsvereinbarung b on b.mitgliedschaft_id = s.id
            join beitragsvereinbarung_zustand z on z.beitragsvereinbarung_id = b.id join sepa_mandat m on m.id = z.sepa_mandat_id where s.mitgliedsnummer = 2002');
        $this->assertEquals((object) ['betrag' => '50.00', 'zahlweise' => 'lastschrift', 'mandatsreferenz' => '2002'], $v);
        $this->assertSame(0, $bericht->mandateErgaenzt);

        // Nachvollziehbar: alle Nummern als Merkmal, die zusammengefassten Zeilen als Notiz
        $notiz = (string) DB::table('notiz')->where('partner_id', $partner[2001])->where('text', 'like', 'Im Altsystem mehrfach%')->value('text');
        $this->assertStringContainsString('PersNr 2002: Eintritt 01.09.2024, Beitrag 20,00 €, Mandat 2002', $notiz);
        $this->assertStringContainsString('PersNr 2003: Eintritt 01.09.2025, Beitrag 30,00 €', $notiz);
        $this->assertSame('2001, 2002, 2003', DB::scalar("select z.wert from merkmalswert w join merkmalswert_zustand z on z.merkmalswert_id = w.id
            join merkmalsdefinition_zustand d on d.merkmalsdefinition_id = w.merkmalsdefinition_id where w.partner_id = ? and d.bezeichnung = 'Nr. im Altsystem'", [$partner[2001]]));

        // Mitteilung an Maria liegt im Ausgang und geht erst nach der Freigabe hinaus
        $this->assertSame(1, $bericht->mitteilungen);
        $n = DB::table('nachricht as n')->join('nachricht_ausgang as a', 'a.nachricht_id', '=', 'n.id')->where('n.partner_id', $partner[2001])->sole();
        $this->assertSame(['uebernahme_mitteilung', 'email', $ich->id], [$n->zweck, $n->kanal, (int) $n->erstellt_von]);
        $this->assertStringContainsString('zusammengefasst. Ihr Jahresbeitrag beträgt zusammen 50,00 €', $n->inhalt_text);
        $this->assertStringContainsString('Mandatsreferenz: 2002', $n->inhalt_text);
        $this->assertStringContainsString('DE89 **** 3000', $n->inhalt_text);
        $this->assertFalse((bool) DB::scalar('select nachricht_freigegeben(?)', [$n->id]));

        // Zugleich Dauer-Vorabankündigung wie die Begrüßung (21.11.2026), vermerkt ohne Lauf
        $this->assertStringContainsString('zugleich die Vorabankündigung für alle künftigen Einzüge', $n->inhalt_text);
        $v = DB::table('vorabankuendigung')->where('nachricht_id', $n->id)->sole();
        $this->assertSame(['dauer', '50.00', null], [$v->art, (string) $v->betrag, $v->lastschriftlauf_id]);
    }
}
