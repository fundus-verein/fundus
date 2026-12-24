<?php

declare(strict_types=1);

namespace Tests\Feature\Partner;

use App\Kommunikation\Anschriftfeld;
use App\Kommunikation\Platzhalter;
use App\Models\Partner;
use App\Partner\Anschriftenart;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerauskunft;
use App\Partner\PartnerNichtMoeglich;
use App\Partner\Partnerverwaltung;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\FolgezustaendeVorhanden;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Partner mit Merkmalsgruppen und Gültigkeitszeit (Fachkonzept 5.3, 5.4.1) */
final class PartnerverwaltungTest extends TestCase
{
    use DatabaseTransactions;

    private Partnerverwaltung $partner;

    private Partnerauskunft $auskunft;

    protected function setUp(): void
    {
        parent::setUp();
        $this->partner = app(Partnerverwaltung::class);
        $this->auskunft = app(Partnerauskunft::class);
    }

    private function weber(): int
    {
        return $this->partner->personAnlegen(
            '2026-01-01',
            ['anrede' => 'Frau', 'vorname' => 'Anna', 'nachname' => 'Weber'],
            geburtsdatum: '1984-05-17',
            anschrift: ['strasse' => 'Q 7', 'hausnummer' => '24', 'plz' => '68161', 'ort' => 'Mannheim'],
            email: ' anna.weber@example.org ',
            telefon: '0621 123456',
        );
    }

    #[Test]
    public function eine_person_mit_allem_in_einem_vorgang_anlegen(): void
    {
        $id = $this->weber();

        $p = $this->auskunft->partner($id);
        $this->assertSame('person', $p?->typ);
        $this->assertGreaterThan(0, (int) $p->partnernummer);

        $zeile = Partner::zumStichtag('2026-03-01')->find($id);
        $this->assertSame('Anna Weber', $zeile?->anzeigename);
        $this->assertSame('Weber, Anna', $zeile->sortiername);
        $this->assertSame('68161 Mannheim', $zeile->ort);
        $this->assertSame('anna.weber@example.org', $zeile->email, 'Rand-Leerzeichen werden entfernt.');

        $anschriften = $this->auskunft->anker(Merkmalsgruppe::Anschrift, $id);
        $this->assertSame('wohnanschrift', $anschriften[0]['art']);
        $this->assertSame('DE', $anschriften[0]['verlauf'][0]->land, 'Ohne Angabe: Deutschland.');

        // Ein Vorgang im Änderungsprotokoll, alle Tabellen darin
        $transaktion = DB::table('aenderungsprotokoll')->where('tabelle', 'partner')->where('datensatz', (string) $id)->value('transaktion');
        $eintraege = DB::table('aenderungsprotokoll')->where('transaktion', $transaktion);
        $this->assertSame(['Person anlegen'], $eintraege->clone()->distinct()->pluck('vorgang')->all());
        $tabellen = $eintraege->clone()->distinct()->pluck('tabelle')->sort()->values()->all();
        $this->assertSame(['anschrift', 'anschrift_zustand', 'email_adresse', 'email_adresse_zustand', 'partner', 'personendaten', 'personenname', 'telefonnummer', 'telefonnummer_zustand'], $tabellen);
    }

    #[Test]
    public function vor_dem_anlegen_gibt_es_keinen_namen(): void
    {
        $id = $this->weber();
        $this->assertNull(Partner::zumStichtag('2025-12-31')->find($id)?->anzeigename);
    }

    #[Test]
    public function umzug_ab_datum_vorher_gilt_die_alte_anschrift(): void
    {
        $id = $this->weber();
        $anschrift = $this->auskunft->anker(Merkmalsgruppe::Anschrift, $id)[0]['id'];

        $this->partner->fortschreiben(Merkmalsgruppe::Anschrift, $anschrift, '2026-07-01',
            ['strasse' => 'Lange Rötterstraße', 'hausnummer' => '10', 'plz' => '68167'], kommentar: 'Rückwirkend nachgetragen (Test)');

        $this->assertSame('68161 Mannheim', Partner::zumStichtag('2026-06-30')->find($id)?->ort);
        $neu = Partner::zumStichtag('2026-07-01')->find($id);
        $this->assertSame('68167 Mannheim', $neu?->ort, 'Ort bleibt, PLZ ändert sich.');

        $verlauf = $this->auskunft->verlauf(Merkmalsgruppe::Anschrift, $anschrift);
        $this->assertCount(2, $verlauf);
        $this->assertSame('2026-07-01', $verlauf[0]->bis);
        $this->assertNull($verlauf[1]->bis);
    }

    #[Test]
    public function rueckwirkende_aenderung_fragt_nach_spaeteren_zustaenden(): void
    {
        // Namensänderung ab 01.09. ist schon erfasst; jetzt kommt rückwirkend ein Titel ab 01.03.
        $id = $this->weber();
        $this->partner->fortschreiben(Merkmalsgruppe::Personenname, $id, '2026-09-01', ['nachname' => 'Weber-Schmidt'], kommentar: 'Rückwirkend nachgetragen (Test)');

        try {
            $this->partner->fortschreiben(Merkmalsgruppe::Personenname, $id, '2026-03-01', ['titel' => 'Dr.'], kommentar: 'Rückwirkend nachgetragen (Test)');
            $this->fail('Ohne Angabe muss gefragt werden.');
        } catch (FolgezustaendeVorhanden $e) {
            $this->assertSame(['2026-09-01'], $e->beginne);
        }

        $this->partner->fortschreiben(Merkmalsgruppe::Personenname, $id, '2026-03-01', ['titel' => 'Dr.'], Folgezustaende::Erhalten, kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->assertSame('Dr. Anna Weber', Partner::zumStichtag('2026-05-01')->find($id)?->anzeigename);
        // „Erhalten“ heißt: Der spätere Zustand bleibt, wie er war (ohne Titel)
        $this->assertSame('Anna Weber-Schmidt', Partner::zumStichtag('2026-10-01')->find($id)?->anzeigename);
    }

    #[Test]
    public function korrektur_braucht_kommentar_und_aendert_die_gueltigkeit_nicht(): void
    {
        $id = $this->weber();
        $zustand = $this->auskunft->verlauf(Merkmalsgruppe::Personenname, $id)[0];

        $this->partner->korrigieren(Merkmalsgruppe::Personenname, (int) $zustand->id, ['vorname' => 'Anne'], 'Tippfehler laut Aufnahmeantrag');

        $danach = $this->auskunft->verlauf(Merkmalsgruppe::Personenname, $id);
        $this->assertCount(1, $danach);
        $this->assertSame('Anne', $danach[0]->vorname);
        $this->assertSame('2026-01-01', $danach[0]->ab);

        $this->expectException(\Throwable::class);
        $this->partner->korrigieren(Merkmalsgruppe::Personenname, (int) $zustand->id, ['vorname' => 'Anna'], ' ');
    }

    #[Test]
    public function der_name_kann_nicht_enden(): void
    {
        $id = $this->weber();
        $this->expectException(PartnerNichtMoeglich::class);
        $this->partner->beenden(Merkmalsgruppe::Personenname, $id, '2027-01-01');
    }

    #[Test]
    public function telefonnummer_beenden_der_verlauf_bleibt(): void
    {
        $id = $this->weber();
        $telefon = $this->auskunft->anker(Merkmalsgruppe::Telefon, $id)[0]['id'];

        $this->partner->beenden(Merkmalsgruppe::Telefon, $telefon, '2026-06-01', 'abgemeldet');

        $verlauf = $this->auskunft->verlauf(Merkmalsgruppe::Telefon, $telefon);
        $this->assertCount(1, $verlauf);
        $this->assertSame('2026-06-01', $verlauf[0]->bis);
    }

    #[Test]
    public function je_anschriftenart_nur_eine_anschrift_zur_selben_zeit(): void
    {
        $id = $this->weber();

        // Rechnungsanschrift zusätzlich geht
        $this->partner->anschriftHinzufuegen($id, Anschriftenart::Rechnungsanschrift, '2026-02-01', ['strasse' => 'N 3', 'hausnummer' => '15', 'plz' => '68161', 'ort' => 'Mannheim']);
        $this->assertCount(2, $this->auskunft->anker(Merkmalsgruppe::Anschrift, $id));

        // Eine zweite Wohnanschrift nicht
        $this->expectException(PartnerNichtMoeglich::class);
        $this->partner->anschriftHinzufuegen($id, Anschriftenart::Wohnanschrift, '2026-08-01', ['plz' => '69117', 'ort' => 'Heidelberg']);
    }

    #[Test]
    public function familie_fuehrt_einen_freien_namen_ohne_geburtsdatum(): void
    {
        $id = $this->partner->familieAnlegen('2026-01-01', ['name' => 'Anna u. Ben Muster'],
            anschrift: ['strasse' => 'Q 7', 'hausnummer' => '24', 'plz' => '68161', 'ort' => 'Mannheim']);

        $zeile = Partner::zumStichtag('2026-01-01')->find($id);
        $this->assertSame('familie', $zeile?->typ);
        $this->assertSame('Anna u. Ben Muster', $zeile->anzeigename);
        $this->assertSame('wohnanschrift', $this->auskunft->anker(Merkmalsgruppe::Anschrift, $id)[0]['art']);

        // Anrede im Brief und im Anschriftenfeld: „Familie“ mit dem letzten Wort des Namens
        $werte = app(Platzhalter::class)->werte($id, '2026-03-01');
        $this->assertSame('Sehr geehrte Familie Muster', $werte['briefanrede']);
        $this->assertSame('Anna u. Ben Muster', $werte['name']);
        $this->assertSame('Familie Anna u. Ben Muster', Anschriftfeld::zeilen($id, (int) DB::table('anschrift')->where('partner_id', $id)->value('id'), '2026-03-01')[0]);

        // Ein Personenname an einer Familie bleibt verboten (Trigger der Datenbank)
        $this->expectException(QueryException::class);
        DB::transaction(function () use ($id): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Konsole, 'Test', kommentar: 'Test');
            DB::insert("insert into personenname (partner_id, gueltig, vorname, nachname) values (?, '[2026-01-01,)', 'X', 'Y')", [$id]);
        });
    }

    #[Test]
    public function organisation_hat_keinen_personennamen(): void
    {
        $schule = $this->partner->organisationAnlegen('2026-01-01', ['name' => 'Grundschule am Park', 'rechtsform' => 'öffentliche Schule'],
            anschrift: ['strasse' => 'Parkring', 'hausnummer' => '1', 'plz' => '68159', 'ort' => 'Mannheim']);

        $zeile = Partner::zumStichtag('2026-01-01')->find($schule);
        $this->assertSame('organisation', $zeile?->typ);
        $this->assertSame('Grundschule am Park', $zeile->anzeigename);
        $this->assertSame('postanschrift', $this->auskunft->anker(Merkmalsgruppe::Anschrift, $schule)[0]['art']);

        // Die Datenbank verhindert einen Personennamen an einer Organisation, auch am Code vorbei
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('nur für Partner vom Typ „person“');
        DB::transaction(function () use ($schule): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Konsole, 'Test', kommentar: 'Test');
            DB::insert("insert into personenname (partner_id, gueltig, vorname, nachname) values (?, '[2026-01-01,)', 'X', 'Y')", [$schule]);
        });
    }

    #[Test]
    public function die_datenbank_prueft_plz_email_und_telefon(): void
    {
        $id = $this->weber();
        foreach ([
            fn () => $this->partner->anschriftHinzufuegen($id, Anschriftenart::Postanschrift, '2026-01-01', ['plz' => '6816', 'ort' => 'Mannheim']),
            fn () => $this->partner->emailHinzufuegen($id, '2026-01-01', 'keine-adresse'),
            fn () => $this->partner->telefonHinzufuegen($id, '2026-01-01', 'abc'),
        ] as $versuch) {
            try {
                $versuch();
                $this->fail('Ungültiger Wert wurde gespeichert.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('check constraint', $e->getMessage());
            }
        }

        // Ausland: andere PLZ-Formate sind erlaubt
        $this->partner->anschriftHinzufuegen($id, Anschriftenart::Postanschrift, '2026-01-01', ['plz' => '1010', 'ort' => 'Wien', 'land' => 'at']);
        $this->assertSame('AT', $this->auskunft->anker(Merkmalsgruppe::Anschrift, $id)[1]['verlauf'][0]->land);
    }

    #[Test]
    public function partnernummern_sind_eindeutig_und_der_anker_ist_unveraenderlich(): void
    {
        $a = $this->weber();
        $b = $this->partner->organisationAnlegen('2026-01-01', ['name' => 'Bäckerei Krause']);
        $this->assertNotSame(
            $this->auskunft->partner($a)?->partnernummer,
            $this->auskunft->partner($b)?->partnernummer,
        );

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('permission denied');
        DB::update("update partner set typ = 'organisation' where id = ?", [$a]);
    }

    #[Test]
    public function suche_findet_auch_fruehere_namen(): void
    {
        $id = $this->weber();
        $this->partner->fortschreiben(Merkmalsgruppe::Personenname, $id, '2026-09-01', ['nachname' => 'Schmidt'], kommentar: 'Rückwirkend nachgetragen (Test)');

        $treffer = fn (string $text): array => Partner::suche(Partner::zumStichtag('2026-10-01'), $text)->pluck('id')->all();
        $this->assertSame([$id], $treffer('weber'));
        $this->assertSame([$id], $treffer('Mannheim'));
        $this->assertSame([], $treffer('Heidelberg'));
    }
}
