<?php

declare(strict_types=1);

namespace Tests\Feature\Adressen;

use App\Adressen\Massenabgleich;
use App\Filament\Rueckmeldung;
use App\Jobs\AdressabgleichSchritt;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerauskunft;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Bus\UniqueLock;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Massenabgleich mit Klärungsliste (Fachkonzept 18.7 Nr. 2) */
final class MassenabgleichTest extends TestCase
{
    use DatabaseTransactions;
    use MitAdressverzeichnis;
    use MitRollen;

    private const STICHTAG = '2026-06-01';

    private int $user;

    /** @var array<string, int> Anschrift-Anker je Name */
    private array $anschrift = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->adressverzeichnisEinschalten();
        $this->verzeichnis();
        $this->user = $this->konto('Mitgliederverwaltung')->id;

        $v = app(Partnerverwaltung::class);
        foreach ([
            'richtig' => ['strasse' => 'Hauptstraße', 'hausnummer' => '5', 'plz' => '68259', 'ort' => 'Mannheim'],
            'quadrat' => ['strasse' => 'Q7', 'hausnummer' => '24', 'plz' => '68159', 'ort' => 'Mannheim'],
            'neubau' => ['strasse' => 'Am Neubaugebiet', 'hausnummer' => '1', 'plz' => '68199', 'ort' => 'Mannheim'],
            'zuerich' => ['strasse' => 'Bahnhofstrasse', 'hausnummer' => '1', 'plz' => '8001', 'ort' => 'Zürich', 'land' => 'CH'],
        ] as $name => $anschrift) {
            $id = $v->personAnlegen('2026-01-01', ['vorname' => 'Test', 'nachname' => ucfirst($name)], anschrift: $anschrift);
            $this->anschrift[$name] = app(Partnerauskunft::class)->anker(Merkmalsgruppe::Anschrift, $id)[0]['id'];
        }
    }

    private function dienst(): Massenabgleich
    {
        return app(Massenabgleich::class);
    }

    /** @return array<string, \stdClass> Ergebnisse eines Laufs je Name */
    private function ergebnisse(int $lauf): array
    {
        $zeilen = collect(DB::select('select * from adressabgleich_ergebnis where adressabgleich_lauf_id = ?', [$lauf]))->keyBy('anschrift_id');
        $ergebnis = [];
        foreach ($this->anschrift as $name => $id) {
            if ($zeilen->has($id)) {
                $ergebnis[$name] = $zeilen[$id];
            }
        }

        return $ergebnis;
    }

    /** Alle Anschriften am Stichtag, aber nur die des Tests interessieren (Demo-Daten gibt es in Tests nicht) */
    private function durchlaufen(): int
    {
        $lauf = $this->dienst()->starten(self::STICHTAG, $this->user);
        $runden = 0;
        while ($this->dienst()->weiter($lauf, anzahl: 2) > 0) {
            $this->assertLessThan(100, ++$runden);
        }

        return $lauf;
    }

    #[Test]
    public function lauf_ordnet_jede_anschrift_einer_gruppe_zu_und_aendert_nichts(): void
    {
        $lauf = $this->durchlaufen();
        $e = $this->ergebnisse($lauf);

        $this->assertSame('bestaetigt', $e['richtig']->ergebnis);
        $this->assertSame('sicher_abweichend', $e['quadrat']->ergebnis);
        // Jeder Vorschlag trägt seine Ähnlichkeit, damit der Regler der Liste ohne neuen Lauf wirkt (2.12.2026)
        $this->assertEquals([['strasse' => 'Q 7', 'plz' => '68161', 'ort' => 'Mannheim', 'land' => 'DE', 'aehnlichkeit' => $e['quadrat']->aehnlichkeit]],
            json_decode($e['quadrat']->vorschlaege, true));
        $this->assertSame('nicht_gefunden', $e['neubau']->ergebnis);
        $this->assertSame('nicht_geprueft', $e['zuerich']->ergebnis);
        $this->assertNotNull(DB::selectOne('select abgeschlossen_am from adressabgleich_lauf where id = ?', [$lauf])->abgeschlossen_am);

        // Nichts geändert, solange niemand entscheidet
        $this->assertSame('Q7', DB::selectOne('select strasse from anschrift_zustand where anschrift_id = ?', [$this->anschrift['quadrat']])->strasse);
    }

    #[Test]
    public function uebernehmen_schreibt_ab_heute_fort_und_laesst_die_hausnummer(): void
    {
        $lauf = $this->durchlaufen();
        $ergebnis = $this->ergebnisse($lauf)['quadrat'];
        $heute = now()->toDateString();

        $this->dienst()->uebernehmen((int) $ergebnis->id, 0, $this->user);

        // Wunsch 20.11.2026: kein hartes Ändern, die alte Schreibweise endet gestern und bleibt im Verlauf
        $zeilen = DB::select('select * from anschrift_zustand where anschrift_id = ? order by lower(gueltig)', [$this->anschrift['quadrat']]);
        $this->assertCount(2, $zeilen);
        [$alt, $neu] = $zeilen;
        $this->assertSame(['Q7', '24', '68159'], [$alt->strasse, $alt->hausnummer, $alt->plz]);
        $this->assertSame("[2026-01-01,{$heute})", $alt->gueltig);
        $this->assertSame(['Q 7', '24', '68161', 'Mannheim'], [$neu->strasse, $neu->hausnummer, $neu->plz, $neu->ort]);
        $this->assertSame("[{$heute},)", $neu->gueltig);

        $protokoll = DB::selectOne(
            "select aenderungsart, kommentar from aenderungsprotokoll where tabelle = 'anschrift_zustand' and datensatz = ? order by lfd_nr desc limit 1",
            [(string) $neu->id],
        );
        $this->assertSame(['Fortschreibung', 'Adressabgleich'], [$protokoll->aenderungsart, $protokoll->kommentar]);

        $this->assertSame('uebernommen', DB::selectOne('select entscheidung from adressabgleich_ergebnis where id = ?', [$ergebnis->id])->entscheidung);
        // Ergebnisse schützen sich selbst und stehen nicht im Änderungsprotokoll, der Lauf schon (Migration protokoll_entlasten)
        $this->assertSame(0, (int) DB::scalar("select count(*) from aenderungsprotokoll where tabelle = 'adressabgleich_ergebnis' and datensatz = ?", [(string) $ergebnis->id]));
        $this->assertSame(1, (int) DB::scalar("select count(*) from aenderungsprotokoll where tabelle = 'adressabgleich_lauf' and datensatz = ? and aktion = 'INSERT'", [(string) $ergebnis->adressabgleich_lauf_id]));

        // nur einmal entscheiden
        $this->expectException(\DomainException::class);
        $this->dienst()->soLassen((int) $ergebnis->id, $this->user);
    }

    #[Test]
    public function so_lassen_wird_gemerkt_bis_sich_die_anschrift_aendert(): void
    {
        $erster = $this->durchlaufen();
        $this->dienst()->soLassen((int) $this->ergebnisse($erster)['quadrat']->id, $this->user);

        // Nächster Lauf: dieselbe Anschrift kommt nicht wieder auf die Liste
        $zweiter = $this->durchlaufen();
        $this->assertSame('so_lassen', $this->ergebnisse($zweiter)['quadrat']->entscheidung);

        // Anschrift geändert (hier: PLZ korrigiert): beim nächsten Lauf wieder offen
        $zustand = (int) DB::selectOne('select id from anschrift_zustand where anschrift_id = ?', [$this->anschrift['quadrat']])->id;
        app(Partnerverwaltung::class)->korrigieren(Merkmalsgruppe::Anschrift, $zustand, ['plz' => '68161'], 'Test');
        $dritter = $this->durchlaufen();
        $this->assertNull($this->ergebnisse($dritter)['quadrat']->entscheidung);
    }

    #[Test]
    public function uebernehmen_nach_aenderung_der_anschrift_geht_nicht(): void
    {
        $lauf = $this->durchlaufen();
        $zustand = (int) DB::selectOne('select id from anschrift_zustand where anschrift_id = ?', [$this->anschrift['quadrat']])->id;
        app(Partnerverwaltung::class)->korrigieren(Merkmalsgruppe::Anschrift, $zustand, ['hausnummer' => '25'], 'Test');

        $this->expectException(\DomainException::class);
        $this->dienst()->uebernehmen((int) $this->ergebnisse($lauf)['quadrat']->id, 0, $this->user);
    }

    #[Test]
    public function hausnummer_mit_zusatz_zaehlt_als_ihre_zahl(): void
    {
        $this->anschriftAnlegen('zusatz', ['strasse' => 'Hauptstraße', 'hausnummer' => '5/1', 'plz' => '68259', 'ort' => 'Mannheim']);

        $e = $this->ergebnisse($this->durchlaufen());

        $this->assertSame('bestaetigt', $e['zusatz']->ergebnis);
        $this->assertSame('5/1', DB::scalar('select hausnummer from anschrift_zustand where anschrift_id = ?', [$this->anschrift['zusatz']]),
            'die erfasste Hausnummer bleibt');
    }

    #[Test]
    public function neu_beginnen_beendet_den_offenen_lauf_und_loescht_nichts(): void
    {
        $alt = $this->dienst()->starten(self::STICHTAG, $this->user);
        $this->dienst()->weiter($alt, anzahl: 1);

        $neu = $this->dienst()->starten(self::STICHTAG, $this->user, neuBeginnen: true);

        $this->assertNotSame($alt, $neu);
        $this->assertNotNull(DB::scalar('select abgeschlossen_am from adressabgleich_lauf where id = ?', [$alt]));
        $this->assertSame(1, (int) DB::scalar('select count(*) from adressabgleich_ergebnis where adressabgleich_lauf_id = ?', [$alt]), 'alte Ergebnisse bleiben');
        $this->assertSame(0, (int) DB::scalar('select count(*) from adressabgleich_ergebnis where adressabgleich_lauf_id = ?', [$neu]), 'neue Liste ist leer');
        $this->assertSame($neu, (int) $this->dienst()->aktuellerLauf()?->id);
    }

    #[Test]
    public function hintergrund_prueft_schritt_fuer_schritt_und_legt_den_naechsten_schritt_an(): void
    {
        Queue::fake();
        $lauf = $this->dienst()->starten(self::STICHTAG, $this->user);
        $this->dienst()->anstossen();
        Queue::assertPushed(AdressabgleichSchritt::class, 1);

        // Ein Schritt prüft JE_SCHRITT Anschriften; ist noch etwas offen, folgt gleich der nächste
        $this->anschriftenAnlegen(Massenabgleich::JE_SCHRITT);
        $this->arbeiterNimmtSchritt();
        $this->dienst()->schritt();

        $this->assertSame(Massenabgleich::JE_SCHRITT, $this->dienst()->zahlen($lauf)['geprueft']);
        Queue::assertPushed(AdressabgleichSchritt::class, 2);
    }

    #[Test]
    public function fertig_meldet_sich_nur_bei_der_person_die_gestartet_hat(): void
    {
        $andere = $this->konto('Mitgliederverwaltung')->id;
        $lauf = $this->dienst()->starten(self::STICHTAG, $this->user);

        // Synchrone Warteschlange (Tests): Die Kette läuft in einem Zug durch
        $this->dienst()->anstossen();

        $this->assertNotNull(DB::scalar('select abgeschlossen_am from adressabgleich_lauf where id = ?', [$lauf]));
        Rueckmeldung::zeigen($andere);
        $this->assertSame([], $this->hinweise(), 'andere bekommen nichts');
        Rueckmeldung::zeigen($this->user);
        $hinweise = $this->hinweise();
        $this->assertSame(['Adressabgleich fertig'], array_column($hinweise, 'titel'));
        $this->assertMatchesRegularExpression('/^\d+ Anschriften geprüft: 1 zu klären, 1 nicht gefunden\.$/', implode('|', array_column($hinweise, 'text')));

        Rueckmeldung::zeigen($this->user);
        $this->assertSame([], $this->hinweise(), 'nur einmal');
    }

    /**
     * Regelmäßig (30.11.2026): Alle adresspruefung.abgleich_monate Monate startet der Zeitplan selbst einen Lauf,
     * im Namen der Person, die den letzten gestartet hat. Vorgabe 0 = nur von Hand; nie ohne einen ersten Lauf, nie
     * neben einem offenen.
     */
    #[Test]
    public function regelmaessig_startet_nach_der_eingestellten_zeit_einen_neuen_lauf(): void
    {
        Queue::fake();
        $this->assertNull($this->dienst()->regelmaessig('2026-12-01'), 'ohne ersten Lauf nichts');

        $erster = $this->dienst()->starten(self::STICHTAG, $this->user);
        Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Konsole, 'Lauf abschließen (Test)');
        DB::update('update adressabgleich_lauf set abgeschlossen_am = now() where id = ?', [$erster]);
        $gestartet = substr((string) DB::scalar('select gestartet_am from adressabgleich_lauf where id = ?', [$erster]), 0, 10);
        $spaeter = fn (string $dauer): string => date('Y-m-d', (int) strtotime($gestartet.' '.$dauer));
        $this->assertNull($this->dienst()->regelmaessig($spaeter('+2 years')), 'Vorgabe 0: nur von Hand');

        app(Vereinsparameter::class)->festlegen('adresspruefung.abgleich_monate', '2020-01-01', 6, kommentar: 'Test', heute: '2020-01-01');
        $this->assertNull($this->dienst()->regelmaessig($spaeter('+6 months -1 day')));
        Queue::assertNothingPushed();

        $neu = $this->dienst()->regelmaessig($spaeter('+6 months'));
        $this->assertNotNull($neu);
        $this->assertNotSame($erster, $neu);
        $lauf = DB::selectOne('select stichtag::text, gestartet_von from adressabgleich_lauf where id = ?', [$neu]);
        $this->assertSame([$spaeter('+6 months'), $this->user], [$lauf->stichtag, (int) $lauf->gestartet_von]);
        Queue::assertPushed(AdressabgleichSchritt::class, 1);

        // Solange er offen ist, kein weiterer
        $this->assertNull($this->dienst()->regelmaessig($spaeter('+13 months')));
    }

    /** Wie der Arbeiter beim Start eines Jobs: Die Sperre „eindeutig bis zum Start“ fällt (die Testwarteschlange startet nichts). */
    private function arbeiterNimmtSchritt(): void
    {
        (new UniqueLock(Cache::driver()))->release(new AdressabgleichSchritt);
    }

    /**
     * Die Hinweise, die gerade für die Sitzung bereitliegen (und damit abgeholt sind).
     *
     * @return list<array{titel: ?string, text: ?string}>
     */
    private function hinweise(): array
    {
        app(NotificationMailbox::class)->flush();
        $komponente = new Notifications;
        $komponente->mount();
        $komponente->pullNotifications();

        return array_values($komponente->notifications->map(fn ($n): array => ['titel' => $n->getTitle(), 'text' => $n->getBody()])->all());
    }

    private function anschriftenAnlegen(int $anzahl): void
    {
        for ($i = 1; $i <= $anzahl; $i++) {
            $this->anschriftAnlegen("weitere{$i}", ['strasse' => 'Hauptstraße', 'hausnummer' => (string) $i, 'plz' => '68259', 'ort' => 'Mannheim']);
        }
    }

    /** @param  array{strasse: string, hausnummer: string, plz: string, ort: string}  $anschrift */
    private function anschriftAnlegen(string $name, array $anschrift): void
    {
        $id = app(Partnerverwaltung::class)->personAnlegen('2026-01-01', ['vorname' => 'Test', 'nachname' => ucfirst($name)], anschrift: $anschrift);
        $this->anschrift[$name] = app(Partnerauskunft::class)->anker(Merkmalsgruppe::Anschrift, $id)[0]['id'];
    }

    #[Test]
    public function ergebnisse_sind_unveraenderlich(): void
    {
        $lauf = $this->durchlaufen();
        $id = $this->ergebnisse($lauf)['quadrat']->id;

        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::update("update adressabgleich_ergebnis set ergebnis = 'bestaetigt' where id = ?", [$id]));
    }
}
