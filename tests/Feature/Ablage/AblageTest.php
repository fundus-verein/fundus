<?php

declare(strict_types=1);

namespace Tests\Feature\Ablage;

use App\Ablage\Ablagelaeufe;
use App\Ablage\AblageLoeschliste;
use App\Ablage\Ablageplan;
use App\Ablage\Ablageziele;
use App\Ablage\Dokumentspiegel;
use App\Ablage\Exportablage;
use App\Ablage\Importordner;
use App\Ablage\Vereinsexport;
use App\Datenschutz\Dokumentloeschung;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Dokumente\PdfSchutz;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/**
 * Externe Ablage (Fachkonzept 18.5, E-17): Dokumentablage nach Ablageplan, nur schreiben, Löschliste, Import-Ordner
 * und lesbare Sicherung. Das Ziel ist hier ein Ordner im Dateisystem (OrdnerTreiber); rclone gegen eine echte
 * Nextcloud ist in docs/technik/ablage.md beschrieben und von Hand geprüft.
 */
final class AblageTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private string $wurzel;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        $this->wurzel = sys_get_temp_dir().'/fundus-ablage-test-'.bin2hex(random_bytes(4));
        foreach (['dokumente', 'export', 'import'] as $ziel) {
            mkdir("{$this->wurzel}/{$ziel}", 0700, true);
            config(["ablage.ziele.{$ziel}" => "{$this->wurzel}/{$ziel}"]);
        }
        $this->anmelden(Rolle::Vorsitz);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->wurzel);
        parent::tearDown();
    }

    private function pdf(string $inhalt): string
    {
        $pfad = $this->wurzel.'/'.bin2hex(random_bytes(4)).'.pdf';
        file_put_contents($pfad, "%PDF-1.4\n% {$inhalt}\n%%EOF\n");

        return $pfad;
    }

    /** Eine echte PDF mit Kennwortschutz (qpdf): $oeffnen leer = nur Rechte gesperrt */
    private function geschuetztePdf(string $oeffnen): string
    {
        $leer = $this->wurzel.'/leer-'.bin2hex(random_bytes(3)).'.pdf';
        $ziel = $this->wurzel.'/geschuetzt-'.bin2hex(random_bytes(3)).'.pdf';
        exec('qpdf --empty '.escapeshellarg($leer));
        exec('qpdf --encrypt '.escapeshellarg($oeffnen).' besitzer 256 -- '.escapeshellarg($leer).' '.escapeshellarg($ziel).' 2>&1', $ausgabe, $code);
        $this->assertFileExists($ziel, 'qpdf fehlt? '.implode(' ', $ausgabe));

        return $ziel;
    }

    private function kuendigungVon(string $vorname, string $nachname, string $eingang = '2027-03-01'): int
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2027-01-01', ['vorname' => $vorname, 'nachname' => $nachname]);
        $dokumente = app(Dokumente::class);
        $id = $dokumente->ablegen($this->pdf("Kündigung {$nachname}"), 'scan.pdf', 'Kündigung', Eingangsweg::Upload, $eingang, dokumentklasse: 'kuendigung');
        $dokumente->partnerBezug($id, $partner);

        return $id;
    }

    private function abgewiesen(): int
    {
        return DB::table('import_datei')->where('ergebnis', 'abgewiesen')->count();
    }

    private function partnernummer(int $dokumentId): string
    {
        return (string) DB::scalar('select p.partnernummer from dokument_bezug b join partner p on p.id = b.partner_id where b.dokument_id = ?', [$dokumentId]);
    }

    #[Test]
    public function vorlage_laesst_leere_platzhalter_samt_trennstrich_weg(): void
    {
        $vorlage = 'Finanzen/{jahr}/{datum} {dokumentart} {belegnummer} - {titel}';
        $this->assertSame('Finanzen/2027/2027-03-01 Rechnung - Bäckerei_Schmitt',
            Ablageplan::einsetzen($vorlage, ['jahr' => '2027', 'datum' => '2027-03-01', 'dokumentart' => 'Rechnung', 'belegnummer' => '', 'titel' => 'Bäckerei/Schmitt']));
        $this->assertSame('Mitglieder/2027/2027-03-01 Kündigung',
            Ablageplan::einsetzen('Mitglieder/{jahr}/{datum} {dokumentart} - {partnernummer} {name}', ['jahr' => '2027', 'datum' => '2027-03-01', 'dokumentart' => 'Kündigung']));
        $this->assertSame('a (2).pdf', Ablageplan::frei('a.pdf', fn (string $p): bool => $p === 'a.pdf'));
    }

    #[Test]
    public function klassifizierte_dokumente_kommen_einmal_mit_sprechendem_namen_in_die_ablage(): void
    {
        $id = $this->kuendigungVon('Erika', 'Mustermann');
        $nummer = $this->partnernummer($id);
        $ohneArt = app(Dokumente::class)->ablegen($this->pdf('neu'), 'neu.pdf', 'Unbekannt', Eingangsweg::Upload, '2027-03-02');
        $mandat = app(Dokumente::class)->ablegen($this->pdf('Mandat'), 'mandat.pdf', 'SEPA-Mandat', Eingangsweg::Upload, '2027-03-02', dokumentklasse: 'sepa_mandat');

        // Vor Ablauf der Wartezeit: nichts
        $this->assertSame(0, app(Dokumentspiegel::class)->spiegeln());

        $this->travel(2)->hours();
        $this->assertSame(1, app(Dokumentspiegel::class)->spiegeln());
        $erwartet = "Mitglieder/2027/2027-03-01 Kündigung - {$nummer} Mustermann, Erika.pdf";
        $this->assertFileExists("{$this->wurzel}/dokumente/{$erwartet}");
        $this->assertSame($erwartet, DB::table('ablage_datei')->value('pfad'));
        // Ohne Art (neu) und Bankunterlagen (extern ausgeschlossen) bleiben draußen
        $this->assertSame(0, DB::table('ablage_datei')->join('dokument_version as v', 'v.id', '=', 'ablage_datei.dokument_version_id')
            ->whereIn('v.dokument_id', [$ohneArt, $mandat])->count());

        // Zweiter Lauf schreibt nichts; eine neue Version bekommt einen eigenen Namen, die alte Datei bleibt
        $this->assertSame(0, app(Dokumentspiegel::class)->spiegeln());
        app(Dokumente::class)->neueVersion($id, $this->pdf('Rückseite'), 'scan2.pdf', 'Rückseite fehlte');
        $this->travel(2)->hours();
        $this->assertSame(1, app(Dokumentspiegel::class)->spiegeln());
        $this->assertFileExists("{$this->wurzel}/dokumente/Mitglieder/2027/2027-03-01 Kündigung - {$nummer} Mustermann, Erika (Version 2).pdf");
        $this->assertSame(2, (int) DB::table('ablage_lauf')->where(['art' => 'dokumente', 'erfolg' => true])->count());
    }

    #[Test]
    public function ein_vorhandener_name_wird_nie_ueberschrieben(): void
    {
        $id = $this->kuendigungVon('Erika', 'Mustermann');
        $name = "Mitglieder/2027/2027-03-01 Kündigung - {$this->partnernummer($id)} Mustermann, Erika.pdf";
        mkdir(dirname("{$this->wurzel}/dokumente/{$name}"), 0700, true);
        file_put_contents("{$this->wurzel}/dokumente/{$name}", 'fremd');

        $this->travel(2)->hours();
        app(Dokumentspiegel::class)->spiegeln();

        $this->assertSame('fremd', file_get_contents("{$this->wurzel}/dokumente/{$name}"));
        $this->assertFileExists("{$this->wurzel}/dokumente/".str_replace('.pdf', ' (2).pdf', $name));
    }

    #[Test]
    public function ziel_nicht_erreichbar_wird_eingetragen_und_spaeter_nachgeholt(): void
    {
        $this->kuendigungVon('Erika', 'Mustermann');
        File::deleteDirectory("{$this->wurzel}/dokumente");   // Freigabe weg
        $this->travel(2)->hours();

        $this->assertSame(0, app(Dokumentspiegel::class)->spiegeln());
        $this->assertSame(0, DB::table('ablage_datei')->count());
        $this->assertSame('fehler', app(Dokumentspiegel::class)->stand()['status']);

        $this->travel(25)->hours();
        app(Dokumentspiegel::class)->spiegeln();
        $this->assertSame('gestoert', app(Dokumentspiegel::class)->stand()['status']);

        mkdir("{$this->wurzel}/dokumente");
        $this->assertSame(1, app(Dokumentspiegel::class)->spiegeln());
        $this->assertSame('ok', app(Dokumentspiegel::class)->stand()['status']);
    }

    #[Test]
    public function frischer_fehler_steht_vor_lange_wartenden_dateien(): void
    {
        $this->kuendigungVon('Erika', 'Mustermann');
        $this->travel(26)->hours();   // fällig seit mehr als 24 Stunden, z. B. weil das Ziel bisher aus war
        File::deleteDirectory("{$this->wurzel}/dokumente");
        app(Dokumentspiegel::class)->spiegeln();

        $stand = app(Dokumentspiegel::class)->stand();
        $this->assertSame('gestoert', $stand['status']);
        $this->assertStringContainsString('Dateien warten seit mehr als 24 Stunden', $stand['text']);
        $this->assertStringContainsString('Der letzte Lauf ist gescheitert', $stand['text']);
    }

    #[Test]
    public function ohne_ziel_weist_der_stand_auf_alte_laeufe_hin(): void
    {
        $laeufe = app(Ablagelaeufe::class);
        config(['ablage.ziele.import' => null]);
        $this->assertSame('Nicht eingerichtet (FUNDUS_ABLAGE_IMPORT in der .env).', $laeufe->stand(Ablageziele::IMPORT)['text']);

        $laeufe->eintragen(Ablageziele::IMPORT, now()->subDay(), true, 2, null);
        $stand = $laeufe->stand(Ablageziele::IMPORT);
        $this->assertSame('aus', $stand['status']);
        $this->assertStringContainsString('Die Läufe unten sagen nichts über den heutigen Stand.', $stand['text']);
    }

    #[Test]
    public function geloeschte_dokumente_kommen_auf_die_loeschliste_und_werden_abgehakt(): void
    {
        $id = $this->kuendigungVon('Erika', 'Mustermann', '2010-03-01');
        $this->travel(2)->hours();
        app(Dokumentspiegel::class)->spiegeln();
        $pfad = (string) DB::table('ablage_datei')->value('pfad');

        Kontextpflicht::testaufbau(fn () => DB::table('dokument')->where('id', $id)->update(['dokumentklasse' => 'sonstiges']));   // Frist „posteingang“ längst abgelaufen
        app(Dokumentloeschung::class)->loeschen($id, 'Frist abgelaufen', now()->toDateString());

        $offen = app(AblageLoeschliste::class)->offen();
        $this->assertCount(1, $offen);
        $this->assertSame($pfad, $offen[0]->pfad);
        $this->assertSame(0, DB::table('ablage_datei')->count());
        // Fundus löscht nicht selbst
        $this->assertFileExists("{$this->wurzel}/dokumente/{$pfad}");

        app(AblageLoeschliste::class)->erledigt((int) $offen[0]->id, (int) auth()->id());
        $eintrag = DB::table('ablage_loeschung')->first();
        $this->assertNull($eintrag?->pfad);
        $this->assertNotNull($eintrag?->erledigt_am);

        $this->expectException(QueryException::class);
        DB::table('ablage_loeschung')->delete();
    }

    #[Test]
    public function zuruecksetzen_setzt_alle_abgelegten_dokumente_auf_die_loeschliste(): void
    {
        $this->kuendigungVon('Erika', 'Mustermann');
        $this->travel(2)->hours();
        app(Dokumentspiegel::class)->spiegeln();
        $pfad = (string) DB::table('ablage_datei')->value('pfad');

        $this->assertSame(1, app(AblageLoeschliste::class)->einrichtungZurueckgesetzt());
        $offen = app(AblageLoeschliste::class)->offen();
        $this->assertCount(1, $offen);
        $this->assertSame($pfad, $offen[0]->pfad);
        $this->assertNull($offen[0]->dokument_id);
        $this->assertSame(0, DB::table('ablage_datei')->count());
    }

    #[Test]
    public function import_ordner_legt_dateien_in_den_posteingang_und_raeumt_auf(): void
    {
        copy($this->pdf('Scan vom Handy'), "{$this->wurzel}/import/scan 1.pdf");
        mkdir("{$this->wurzel}/import/unterordner");
        file_put_contents("{$this->wurzel}/import/unterordner/brief.docx", 'kein pdf');
        file_put_contents("{$this->wurzel}/import/.versteckt", 'x');

        $this->assertSame(1, app(Importordner::class)->abholen());

        $dokument = DB::table('dokument')->orderByDesc('id')->first(['eingangsweg', 'status']);
        $this->assertEquals((object) ['eingangsweg' => 'Import-Ordner', 'status' => 'neu'], $dokument);
        $this->assertFileDoesNotExist("{$this->wurzel}/import/scan 1.pdf");
        // Nicht erlaubter Typ bleibt liegen, wird gemeldet und nicht jedes Mal neu geholt
        $this->assertFileExists("{$this->wurzel}/import/unterordner/brief.docx");
        $this->assertSame(1, $this->abgewiesen());
        app(Importordner::class)->abholen();
        $this->assertCount(1, DB::table('import_datei')->where('ergebnis', 'abgewiesen')->get(), 'nicht erneut geholt');

        // Dieselbe Datei noch einmal: nicht doppelt, aber aus dem Ordner
        $erste = (string) DB::table('dokument_version')->orderByDesc('id')->value('sha256');
        $kopie = $this->pdf('Scan vom Handy');
        $this->assertSame($erste, hash_file('sha256', $kopie));
        copy($kopie, "{$this->wurzel}/import/nochmal.pdf");
        $this->assertSame(0, app(Importordner::class)->abholen());
        $this->assertFileDoesNotExist("{$this->wurzel}/import/nochmal.pdf");
        $this->assertSame(1, DB::table('import_datei')->where('ergebnis', 'doppelt')->count());
    }

    #[Test]
    public function geschuetzte_pdf_wird_mit_bekanntem_kennwort_entsperrt(): void
    {
        config(['ablage.pdf_kennwoerter' => 'falsch scanner123']);
        $id = app(Dokumente::class)->ablegen($this->geschuetztePdf('scanner123'), 'konto.pdf', 'Geschützt', Eingangsweg::EMail, '2027-03-01');

        $this->assertSame([1 => null, 2 => Dokumente::GRUND_SCHUTZ_ENTFERNT],
            DB::table('dokument_version')->where('dokument_id', $id)->orderBy('nummer')->pluck('grund', 'nummer')->all());
        $this->assertSame(0, DB::table('dokument_pdfschutz')->count());
    }

    #[Test]
    public function qpdf_erkennt_und_entfernt_den_schutz(): void
    {
        $schutz = new PdfSchutz;
        $ziel = $this->wurzel.'/offen.pdf';

        $rechte = $this->geschuetztePdf('');
        $this->assertSame(PdfSchutz::RECHTE, $schutz->zustand($rechte), (string) $schutz->letzterFehler);
        $this->assertTrue($schutz->entfernen($rechte, null, $ziel), (string) $schutz->letzterFehler);

        $kennwort = $this->geschuetztePdf('geheim');
        $this->assertSame(PdfSchutz::KENNWORT, $schutz->zustand($kennwort), (string) $schutz->letzterFehler);
        $this->assertFalse($schutz->entfernen($kennwort, 'falsch', $ziel.'2'));
        $this->assertTrue($schutz->entfernen($kennwort, 'geheim', $ziel.'3'), (string) $schutz->letzterFehler);
    }

    #[Test]
    public function reiner_rechteschutz_wird_ohne_kennwort_entfernt(): void
    {
        $id = app(Dokumente::class)->ablegen($this->geschuetztePdf(''), 'bescheid.pdf', 'Geschützt', Eingangsweg::Upload, '2027-03-01');

        $this->assertSame(2, DB::table('dokument_version')->where('dokument_id', $id)->count());
    }

    #[Test]
    public function unbekanntes_kennwort_wird_einmal_eingegeben_und_nicht_gespeichert(): void
    {
        config(['ablage.pdf_kennwoerter' => null]);
        $id = app(Dokumente::class)->ablegen($this->geschuetztePdf('geheim'), 'konto.pdf', 'Geschützt', Eingangsweg::Importordner, '2027-03-01');
        $this->assertSame(1, DB::table('dokument_pdfschutz')->count());

        try {
            app(Dokumente::class)->kennwortEingeben($id, 'falsch');
            $this->fail('Falsches Kennwort angenommen');
        } catch (\DomainException $e) {
            $this->assertSame('Das Kennwort passt nicht.', $e->getMessage());
        }

        app(Dokumente::class)->kennwortEingeben($id, 'geheim');
        $this->assertSame(2, DB::table('dokument_version')->where('dokument_id', $id)->count());
        $this->assertStringNotContainsString('geheim', (string) json_encode(DB::table('aenderungsprotokoll')->orderByDesc('lfd_nr')->limit(5)->get()));

        $this->expectException(\DomainException::class);
        app(Dokumente::class)->kennwortEingeben($id, 'geheim');
    }

    #[Test]
    public function vereinsexport_ist_vollstaendig_und_ohne_kennwoerter(): void
    {
        $this->kuendigungVon('Erika', 'Mustermann');
        $this->kuendigungVon('=1+1', 'Formel');
        $ordner = $this->wurzel.'/arbeit';

        $protokoll = app(Vereinsexport::class)->erstellen($ordner, '2027-03-01');

        $dateien = array_column($protokoll, 'datei');
        $this->assertContains('tabellen/partner.csv', $dateien);
        $this->assertContains('tabellen/aenderungsprotokoll.csv', $dateien);
        $this->assertContains('datenwoerterbuch.csv', $dateien);
        $this->assertNotContains('tabellen/sessions.csv', $dateien);
        $this->assertStringContainsString('Mustermann', (string) file_get_contents($ordner.'/tabellen/personenname.csv'));
        $this->assertStringContainsString(";'=1+1;", (string) file_get_contents($ordner.'/tabellen/personenname.csv'));
        $kopf = str_getcsv(substr((string) strtok((string) file_get_contents($ordner.'/tabellen/users.csv'), "\n"), 3), ';', '"', '');
        $this->assertNotContains('password', $kopf);
        $this->assertNotContains('app_authentication_secret', $kopf);
        // Prüfsummen stimmen
        foreach (file($ordner.'/pruefsummen.sha256', FILE_IGNORE_NEW_LINES) ?: [] as $zeile) {
            [$summe, $datei] = explode('  ', $zeile, 2);
            $this->assertSame($summe, hash_file('sha256', "{$ordner}/{$datei}"), $datei);
        }
    }

    #[Test]
    public function export_kommt_monatlich_in_die_ablage_und_alte_auf_die_loeschliste(): void
    {
        $ablage = app(Exportablage::class);
        $this->assertTrue($ablage->faellig('2027-03-01'));
        foreach (range(1, 12) as $monat) {
            DB::table('vereinsexport')->insert(['stichtag' => sprintf('2026-%02d-01', $monat), 'ordner' => sprintf('2026-%02d-01', $monat),
                'dateien' => 1, 'groesse' => 1, 'pruefsumme' => str_repeat('a', 64)]);
        }

        $id = $ablage->ablegen('2027-03-01');

        $this->assertNotNull($id);
        $this->assertFileExists("{$this->wurzel}/export/2027-03-01/pruefsummen.sha256");
        $this->assertFileExists("{$this->wurzel}/export/2027-03-01/tabellen/partner.csv");
        $this->assertFalse($ablage->faellig('2027-03-20'));
        $this->assertTrue($ablage->faellig('2027-04-01'));
        $offen = app(AblageLoeschliste::class)->offen();
        $this->assertCount(1, $offen);
        $this->assertSame('2026-01-01', $offen[0]->pfad);
        $this->assertSame('export', $offen[0]->ziel);
    }
}
