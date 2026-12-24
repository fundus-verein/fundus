<?php

declare(strict_types=1);

namespace Tests\Feature\Antraege;

use App\Antraege\Antraege;
use App\Antraege\Antragsarten;
use App\Antraege\Antragsstatus;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vorstand\Beschluesse;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Anträge intern bearbeiten: Nummer, Versionen, Lebenszyklus, Rückfragen, Entscheidung (Fachkonzept 13) */
final class AntraegeTest extends TestCase
{
    use DatabaseTransactions;

    private Antraege $antraege;

    private int $vorstand;

    private int $schule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antraege = app(Antraege::class);
        $this->vorstand = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Vorstand', 'V');
        // Antragsteller ohne Mitgliedschaft (13.1)
        $this->schule = app(Partnerverwaltung::class)->organisationAnlegen('2026-01-01', ['name' => 'Grundschule Testweg']);
    }

    private function antrag(string $eingang = '2026-03-02', ?string $betrag = '1200.00'): int
    {
        return $this->antraege->erfassen($this->schule, app(Antragsarten::class)->id('projektfoerderung'), $eingang, 'koerperschaft',
            'Hochbeete', 'Vier Hochbeete für den Schulgarten.', $betrag, zeitraumAb: '2026-04-01', zeitraumBis: '2026-06-30');
    }

    /** @return list<string> */
    private function verlauf(int $id): array
    {
        return array_values(array_map(fn (mixed $s): string => (string) $s, DB::table('antrag_status')->where('antrag_id', $id)->orderBy('id')->pluck('status')->all()));
    }

    #[Test]
    public function antrag_bekommt_nummer_version_und_status(): void
    {
        $erster = $this->antrag();
        $zweiter = $this->antrag('2026-05-10');

        $this->assertSame('A-2026-001', DB::table('antrag')->where('id', $erster)->value('nummer'));
        $this->assertSame('A-2026-002', DB::table('antrag')->where('id', $zweiter)->value('nummer'));
        $this->assertSame(Antragsstatus::Eingereicht, $this->antraege->status($erster));

        $version = $this->antraege->aktuelleVersion($erster);
        $this->assertSame(1, (int) $version->version);
        $this->assertSame('2026-06-30', $version->zeitraum_bis, 'letzter Tag einschließlich');
    }

    #[Test]
    public function betreuer_und_empfaengerart_wechseln_sofort_und_der_verlauf_steht_im_protokoll(): void
    {
        $id = $this->antrag();
        $betreuerin = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Berta', 'nachname' => 'Betreuer']);

        $this->antraege->zuordnen($id, $betreuerin, 'einzelperson_gruppe', 'Gruppe ohne Trägerverein');

        $antrag = $this->antraege->antrag($id);
        $this->assertSame([$betreuerin, 'einzelperson_gruppe'], [(int) $antrag->betreuer_id, $antrag->empfaengerart]);
        $eintrag = DB::table('aenderungsprotokoll')->where('tabelle', 'antrag')->where('aktion', 'UPDATE')->orderByDesc('lfd_nr')->first(['alt', 'neu', 'kommentar']);
        $this->assertNotNull($eintrag);
        $this->assertSame('koerperschaft', json_decode((string) $eintrag->alt, true)['empfaengerart']);
        $this->assertSame('Gruppe ohne Trägerverein', $eintrag->kommentar);

        // Nummer und Eingang bleiben fest (anfügen, E-23), und kein Umweg über ein gemischtes Update mit dem Abschluss (E-37)
        foreach ([['nummer' => 'A-2026-999'], ['betreuer_id' => null, 'nachweis_bemerkung' => 'zusammen']] as $aenderung) {
            try {
                DB::transaction(function () use ($id, $aenderung): void {
                    Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
                    DB::table('antrag')->where('id', $id)->update($aenderung);
                });
                $this->fail('Unerlaubtes Update ging durch: '.implode(', ', array_keys($aenderung)));
            } catch (QueryException) {
                $this->assertSame($betreuerin, (int) DB::table('antrag')->where('id', $id)->value('betreuer_id'));
            }
        }
    }

    #[Test]
    public function nur_erlaubte_statuswechsel(): void
    {
        $id = $this->antrag();
        $this->assertSame([Antragsstatus::InVorpruefung, Antragsstatus::Zurueckgezogen], $this->antraege->naechsteStatus($id));

        try {
            $this->antraege->statusWechseln($id, Antragsstatus::InAbstimmung);
            $this->fail('„in Abstimmung“ entsteht nur durch eine Abstimmung');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('einer Abstimmung', $e->getMessage());
        }
        // Auch dort nicht, wo die Datenbank den Übergang kennt (Audit 22.12.2026, N10)
        $this->antraege->statusWechseln($id, Antragsstatus::InVorpruefung);
        $this->antraege->statusWechseln($id, Antragsstatus::InBeratung);
        $this->assertNotContains(Antragsstatus::InAbstimmung, $this->antraege->naechsteStatus($id));

        $this->expectException(\DomainException::class);
        $this->antraege->statusWechseln($id, Antragsstatus::Zurueckgezogen);
    }

    #[Test]
    public function rueckfrage_haelt_den_antrag_an_bis_alles_beantwortet_ist(): void
    {
        $id = $this->antrag();
        $this->antraege->statusWechseln($id, Antragsstatus::InVorpruefung);
        $this->antraege->statusWechseln($id, Antragsstatus::InBeratung);

        $eins = $this->antraege->rueckfrageStellen($id, 'Gibt es ein Angebot?', '2026-03-10');
        $zwei = $this->antraege->rueckfrageStellen($id, 'Wer pflegt die Beete in den Ferien?', '2026-03-10', '2026-03-17');
        $this->assertSame(Antragsstatus::RueckfrageOffen, $this->antraege->status($id));
        $this->assertSame('2026-03-24', DB::table('rueckfrage')->where('id', $eins)->value('frist'), 'Vorgabe 14 Tage');
        $this->assertNotContains(Antragsstatus::InAbstimmung, $this->antraege->naechsteStatus($id), 'keine Abstimmung bei offener Rückfrage');

        $this->antraege->antwortErfassen($eins, 'Angebot liegt bei.', '2026-03-12');
        $this->assertSame(Antragsstatus::RueckfrageOffen, $this->antraege->status($id), 'eine Rückfrage ist noch offen');
        $this->antraege->antwortErfassen($zwei, 'Die Ganztagsbetreuung.', '2026-03-14');
        $this->assertSame(Antragsstatus::InBeratung, $this->antraege->status($id));

        $this->expectException(\DomainException::class);
        $this->antraege->antwortErfassen($zwei, 'Noch einmal', '2026-03-15');
    }

    #[Test]
    public function neue_version_braucht_einen_grund_und_alte_bleiben(): void
    {
        $id = $this->antrag();
        $this->antraege->neueVersion($id, '2026-03-20', 'Angebot günstiger', 'Hochbeete', 'Drei Hochbeete.', '900.00');

        $this->assertSame(['1200.00', '900.00'], DB::table('antrag_version')->where('antrag_id', $id)->orderBy('version')->pluck('betrag')->all());
        $this->assertSame(2, (int) $this->antraege->aktuelleVersion($id)->version);

        DB::beginTransaction();
        try {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
            DB::insert("insert into antrag_version (antrag_id, version, titel, beschreibung, eingereicht_am) values (?, 3, 'x', 'y', '2026-03-21')", [$id]);
            $this->fail('Version ohne Änderungsgrund');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        } finally {
            DB::rollBack();
        }
    }

    #[Test]
    public function teilbewilligung_legt_beschluss_an_und_bezieht_sich_auf_die_version(): void
    {
        $id = $this->antrag();
        $this->antraege->statusWechseln($id, Antragsstatus::InVorpruefung);
        $this->antraege->statusWechseln($id, Antragsstatus::InBeratung);

        $beschlussId = $this->antraege->entscheiden($id, 'teilbewilligt', $this->vorstand, '2026-04-08', 'sitzung', '800.00',
            auflagen: 'Fotos für den Rundbrief', fristVerwendungsnachweis: '2026-09-30', abstimmungsergebnis: '4 Ja, 0 Nein');

        $beschluss = DB::table('beschluss')->where('id', $beschlussId)->first();
        $this->assertNotNull($beschluss);
        $this->assertSame('V-2026-001', $beschluss->nummer);
        $this->assertSame('800.00', $beschluss->betrag);
        $this->assertStringContainsString('teilweise bewilligt: 800,00 € statt 1.200,00 €', $beschluss->wortlaut);
        $this->assertStringContainsString('Grundschule Testweg', $beschluss->wortlaut);
        $this->assertSame('gueltig', app(Beschluesse::class)->statusAm($beschlussId, '2026-04-08'), 'Umsetzung offen bis zur Auszahlung');
        $this->assertSame(Antragsstatus::Teilbewilligt, $this->antraege->status($id));

        $entscheidung = DB::table('antrag_entscheidung')->where('antrag_id', $id)->first();
        $this->assertNotNull($entscheidung);
        $this->assertSame($this->antraege->aktuelleVersion($id)->id, $entscheidung->antrag_version_id);

        $this->expectException(\DomainException::class);
        $this->antraege->neueVersion($id, '2026-04-10', 'zu spät', 'x', 'y');
    }

    #[Test]
    public function teilbewilligung_unter_dem_beantragten_und_ablehnung_mit_begruendung(): void
    {
        $id = $this->antrag();
        $this->antraege->statusWechseln($id, Antragsstatus::InVorpruefung);
        $this->antraege->statusWechseln($id, Antragsstatus::InBeratung);

        foreach ([
            fn () => $this->antraege->entscheiden($id, 'teilbewilligt', $this->vorstand, '2026-04-08', 'sitzung', '1200.00'),
            fn () => $this->antraege->entscheiden($id, 'abgelehnt', $this->vorstand, '2026-04-08', 'sitzung'),
        ] as $versuch) {
            try {
                $versuch();
                $this->fail('muss abgelehnt werden');
            } catch (\DomainException) {
                $this->assertSame(0, DB::table('beschluss')->count(), 'kein halber Beschluss');
            }
        }

        $this->antraege->entscheiden($id, 'abgelehnt', $this->vorstand, '2026-04-08', 'sitzung', begruendung: 'Pflichtaufgabe des Schulträgers');
        $this->assertSame(Antragsstatus::Abgelehnt, $this->antraege->status($id));
        $this->assertSame([], $this->antraege->naechsteStatus($id), 'abgelehnt ist endgültig');
    }

    #[Test]
    public function vertagen_und_spaeter_bewilligen(): void
    {
        $id = $this->antrag();
        $this->antraege->statusWechseln($id, Antragsstatus::InVorpruefung);
        $this->antraege->statusWechseln($id, Antragsstatus::InBeratung);
        $this->antraege->entscheiden($id, 'vertagt', $this->vorstand, '2026-04-08', 'sitzung');
        $this->antraege->statusWechseln($id, Antragsstatus::InBeratung);
        $this->antraege->entscheiden($id, 'bewilligt', $this->vorstand, '2026-05-06', 'umlauf');
        $this->antraege->statusWechseln($id, Antragsstatus::ZusageVersandt);

        $this->assertSame(['eingereicht', 'in_vorpruefung', 'in_beratung', 'vertagt', 'in_beratung', 'bewilligt', 'zusage_versandt'], $this->verlauf($id));
        $this->assertSame('1200.00', DB::table('antrag_entscheidung')->where('ergebnis', 'bewilligt')->value('betrag'), 'Vorgabe: beantragter Betrag');
    }

    #[Test]
    public function hinweis_wenn_der_antragsteller_mitglied_ist(): void
    {
        $this->assertSame([], $this->antraege->hinweise($this->antrag()));

        $person = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Eva', 'nachname' => 'Muster']);
        $art = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Antragstest-Art', true, true);
        app(Mitgliederverwaltung::class)->aufnehmen($person, '2020-01-01', $art);
        $id = $this->antraege->erfassen($person, app(Antragsarten::class)->id('kleinfoerderung'), '2026-03-02', 'einzelperson_gruppe',
            'Lesekiste', 'Bücher für die Klasse.', '150.00');

        $this->assertStringContainsString('§ 55 AO', implode(' ', $this->antraege->hinweise($id)));
    }
}
