<?php

declare(strict_types=1);

namespace Tests\Feature\Import;

use App\Filament\Seiten\Mitglieder\Listenimportseite;
use App\Filament\Seiten\Mitglieder\Partnerliste;
use App\Gruppen\Gruppen;
use App\Import\Listenimport;
use App\Merkmale\Datentyp;
use App\Merkmale\Merkmale;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Allgemeiner Listen-Import (Fachkonzept 6.4, 18.3). Alle Namen sind erfunden. */
final class ListenimportTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $ida;

    private int $bert;

    private int $max1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        Filament::setCurrentPanel('verwaltung');
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $p = app(Partnerverwaltung::class);
        $this->ida = $p->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Listenmeier'], email: 'ida.listen@example.org');
        $this->bert = $p->personAnlegen('2020-01-01', ['vorname' => 'Bert', 'nachname' => 'Listenhelfer'], email: 'bert.listen@example.org');
        $this->max1 = $p->personAnlegen('2020-01-01', ['vorname' => 'Max', 'nachname' => 'Listenmuster'], anschrift: ['strasse' => 'Am Park', 'hausnummer' => '1', 'plz' => '68159', 'ort' => 'Mannheim']);
        // Gleichnamiger zweiter Max: der Name allein ist nicht eindeutig
        $p->personAnlegen('2020-01-01', ['vorname' => 'Max', 'nachname' => 'Listenmuster'], anschrift: ['strasse' => 'Ringweg', 'hausnummer' => '2', 'plz' => '68167', 'ort' => 'Mannheim']);
    }

    /** @param  list<list<string>>  $zeilen */
    private function csv(array $zeilen): string
    {
        $pfad = sys_get_temp_dir().'/liste-'.uniqid().'.csv';
        file_put_contents($pfad, implode("\n", array_map(fn (array $z): string => implode(';', $z), $zeilen)));

        return $pfad;
    }

    private function nummer(int $partner): string
    {
        return (string) DB::table('partner')->where('id', $partner)->value('partnernummer');
    }

    #[Test]
    public function zeilen_werden_zugeordnet_und_unklares_bleibt_liegen(): void
    {
        $import = app(Listenimport::class);
        $tabelle = $import->lesen($this->csv([
            ['Nr', 'Vorname', 'Nachname', 'E-Mail', 'PLZ', 'Aufgabe'],
            [$this->nummer($this->ida), 'Ida', 'Listenmeier', '', '', 'Kuchen'],
            [$this->nummer($this->bert), 'Falsch', 'Anders', '', '', 'Kasse'],
            ['', 'Bert', 'X', 'BERT.listen@example.org', '', 'Aufbau'],
            ['', 'Max', 'Listenmuster', '', '68159', 'Grill'],
            ['', 'Max', 'Listenmuster', '', '', 'Grill'],
            ['', 'Nora', 'Neulistig', 'nora.neu@example.org', '', 'Abbau'],
            ['', 'Ida', 'Listenmeier', 'ida.listen@example.org', '', 'doppelt'],
            ['', 'Otto', 'Fremdling', 'ida.listen@example.org', '', 'Familie'],
        ]));
        $zuordnung = $import->zuordnungVorschlagen($tabelle['kopf']);
        $this->assertSame(['partnernummer' => 0, 'vorname' => 1, 'nachname' => 2, 'email' => 3, 'plz' => 4, 'wert' => 5], $zuordnung);

        $gruppe = app(Gruppen::class)->anlegen('Helfer Sommerfest (Listentest)', '2020-01-01');
        $merkmal = app(Merkmale::class)->anlegen('Helferaufgabe (Listentest)', Datentyp::Text, 'person', '2010-01-01', 'mitglieder_sehen', 'mitgliedsunterlage');
        $auftrag = ['gruppe_id' => $gruppe, 'merkmal_id' => $merkmal, 'neue_anlegen' => true];

        $pruefung = $import->pruefen($tabelle, $zuordnung, $auftrag, '2026-05-04');
        $this->assertSame(['gefunden', 'unklar', 'gefunden', 'gefunden', 'unklar', 'neu', 'doppelt', 'unklar'], array_column($pruefung, 'status'));
        $this->assertSame([$this->ida, null, $this->bert, $this->max1, null, null, $this->ida, null], array_column($pruefung, 'partner_id'));
        $this->assertStringContainsString('E-Mail-Adresse gehört zu jemand anderem', $pruefung[7]['hinweis'], 'Gleiche Adresse, anderer Name: z. B. ein Familienmitglied');
        $this->assertStringContainsString('gehört zu jemand anderem', $pruefung[1]['hinweis'], 'Nummer passt, Name nicht: lieber nichts tun');
        $this->assertStringContainsString('2 Personen heißen so', $pruefung[4]['hinweis']);
        $this->assertSame([], app(Gruppen::class)->mitgliederAm($gruppe, '2026-05-04'), 'Prüfen ändert nichts');

        $e = $import->ausfuehren($tabelle, $zuordnung, $auftrag, '2026-05-04', 'helfer.csv', 'Helferliste Sommerfest 2026');
        $this->assertSame([1, 4, 4, 4], [$e['angelegt'], $e['gruppe'], $e['merkmal'], $e['liegen']]);
        $nora = (int) DB::table('personenname')->where('nachname', 'Neulistig')->value('partner_id');
        $this->assertGreaterThan(0, $nora);
        $this->assertEqualsCanonicalizing([$this->ida, $this->bert, $this->max1, $nora], array_map(fn (\stdClass $m): int => (int) $m->partner_id, app(Gruppen::class)->mitgliederAm($gruppe, '2026-05-04')));

        $protokoll = DB::table('aenderungsprotokoll')->where('vorgang', 'Listen-Import')->get();
        $this->assertNotEmpty($protokoll);
        $this->assertSame(['Import'], $protokoll->pluck('aenderungsart')->unique()->values()->all(), 'Alles als ein Import im Änderungsprotokoll');
        $this->assertSame(['datei:helfer.csv'], $protokoll->pluck('bezug')->unique()->values()->all());
    }

    #[Test]
    public function aehnliche_werden_nicht_angelegt_und_ohne_auftrag_geht_nichts(): void
    {
        $import = app(Listenimport::class);
        $tabelle = $import->lesen($this->csv([['Vorname', 'Nachname', 'Straße', 'Hausnummer', 'PLZ'], ['Max', 'Listenmustr', 'Am Park', '1', '68159']]));
        $zuordnung = $import->zuordnungVorschlagen($tabelle['kopf']);

        $zeile = $import->pruefen($tabelle, $zuordnung, ['neue_anlegen' => true], '2026-05-04')[0];
        $this->assertSame('unklar', $zeile['status']);
        $this->assertStringContainsString('ähnlicher Eintrag', $zeile['hinweis']);

        $this->expectException(\DomainException::class);
        $import->pruefen($tabelle, $zuordnung, [], '2026-05-04');
    }

    #[Test]
    public function die_seite_fuehrt_durch_lesen_pruefen_importieren(): void
    {
        Livewire::test(Partnerliste::class)->assertActionHasUrl(TestAction::make('listenimport')->table(), Listenimportseite::getUrl());
        $gruppe = app(Gruppen::class)->anlegen('Spender (Listentest)', '2020-01-01');
        $seite = Livewire::test(Listenimportseite::class)->assertOk()->assertSee('Noch keine Liste gelesen');
        $seite->set('tabelle', app(Listenimport::class)->lesen($this->csv([['E-Mail'], ['ida.listen@example.org']])))->set('dateiname', 'spender.csv')
            ->set('auftrag', ['zuordnung' => ['email' => 0]])
            ->callAction('pruefen', ['email' => 0, 'gruppe_id' => $gruppe, 'ab' => '2026-05-04'])->assertHasNoActionErrors()
            ->assertSee('über die E-Mail-Adresse')
            ->callAction('importieren', ['kommentar' => 'Spenderliste 2026'])->assertHasNoActionErrors()
            ->assertActionDisabled('importieren');
        $this->assertSame([$this->ida], array_map(fn (\stdClass $m): int => (int) $m->partner_id, app(Gruppen::class)->mitgliederAm($gruppe, '2026-05-04')));
    }

    #[Test]
    public function falsche_plz_oder_email_bleibt_liegen_statt_den_import_zu_kippen(): void
    {
        // Fuzzing 30.11.2026, F9: vorher brach eine einzige solche Zeile den ganzen Import mit einem Datenbankfehler ab
        $import = app(Listenimport::class);
        $tabelle = $import->lesen($this->csv([
            ['Vorname', 'Nachname', 'E-Mail', 'Straße', 'Hausnummer', 'PLZ', 'Ort'],
            ['Paula', 'Postleitzahl', '', 'Weg', '1', 'a,b', 'Mannheim'],
            ['Erik', 'Emailfehler', 'erik@@example', '', '', '', ''],
            ['Rita', 'Richtigmann', 'rita.richtig@example.org', 'Weg', '2', '68159', 'Mannheim'],
        ]));
        $zuordnung = $import->zuordnungVorschlagen($tabelle['kopf']);
        $gruppe = app(Gruppen::class)->anlegen('Fehlerprobe (Listentest)', '2020-01-01');
        $auftrag = ['gruppe_id' => $gruppe, 'neue_anlegen' => true];

        $pruefung = $import->pruefen($tabelle, $zuordnung, $auftrag, '2026-05-04');
        $this->assertSame(['fehler', 'fehler', 'neu'], array_column($pruefung, 'status'));
        $this->assertStringContainsString('keine deutsche Postleitzahl', $pruefung[0]['hinweis']);
        $this->assertStringContainsString('keine E-Mail-Adresse', $pruefung[1]['hinweis']);

        $e = $import->ausfuehren($tabelle, $zuordnung, $auftrag, '2026-05-04', 'fehler.csv', 'Probe');
        $this->assertSame([1, 2], [$e['angelegt'], $e['liegen']]);
    }

    #[Test]
    public function zu_lange_dateien_werden_beim_lesen_abgelehnt(): void
    {
        // Fuzzing 30.11.2026, F8: vorher landete die ganze Datei im Speicher, bevor die Zeilengrenze griff
        $zeilen = [['Vorname', 'Nachname']];
        for ($i = 0; $i < 10_001; $i++) {
            $zeilen[] = ['V'.$i, 'N'.$i];
        }
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('zu viele Zeilen');
        app(Listenimport::class)->lesen($this->csv($zeilen));
    }
}
