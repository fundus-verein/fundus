<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Sichtbarkeit;
use App\Filament\Auswahlfeld;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** DMS-Kern (Fachkonzept 11.7): ablegen, Versionen, Klassifizierung, Bezüge, Sichtbarkeit */
final class DokumenteTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Dokumente $dokumente;

    /** @var list<string> */
    private array $dateien = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        $this->dokumente = app(Dokumente::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->dateien as $datei) {
            @unlink($datei);
        }
        parent::tearDown();
    }

    /** Eine kleine, echte PDF-Datei (finfo erkennt sie am Inhalt) */
    private function pdf(string $inhalt = 'Rechnung 42'): string
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'dok');
        file_put_contents($pfad, "%PDF-1.4\n% {$inhalt}\n%%EOF\n");
        $this->dateien[] = $pfad;

        return $pfad;
    }

    #[Test]
    public function ablegen_speichert_die_datei_unter_ihrer_pruefsumme(): void
    {
        $pfad = $this->pdf();
        $id = $this->dokumente->ablegen($pfad, 'Rechnung.pdf', 'Rechnung Bäckerei', Eingangsweg::Upload, '2027-01-15');

        $version = DB::table('dokument_version')->where('dokument_id', $id)->sole();
        $this->assertSame(1, (int) $version->nummer);
        $this->assertSame('application/pdf', $version->mime);
        $this->assertSame(hash_file('sha256', $pfad), $version->sha256);
        Storage::disk('dokumente')->assertExists(Dokumente::ablagepfad((string) $version->sha256));
        $this->assertSame('neu', DB::table('dokument')->where('id', $id)->value('status'));
    }

    #[Test]
    public function nur_erlaubte_dateitypen_nach_inhalt_nicht_nach_endung(): void
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'dok');
        file_put_contents($pfad, '<html><script>alert(1)</script></html>');
        $this->dateien[] = $pfad;

        $this->expectException(\DomainException::class);
        $this->dokumente->ablegen($pfad, 'harmlos.pdf', 'Getarnt', Eingangsweg::Upload, '2027-01-15');
    }

    #[Test]
    public function neue_version_zaehlt_hoch_und_braucht_einen_grund(): void
    {
        $id = $this->dokumente->ablegen($this->pdf('Seite 1'), 'scan.pdf', 'Scan', Eingangsweg::Scan, '2027-01-15');
        $this->dokumente->neueVersion($id, $this->pdf('Seite 1 und 2'), 'scan.pdf', 'Rückseite fehlte');

        $this->assertSame([1, 2], DB::table('dokument_version')->where('dokument_id', $id)->orderBy('nummer')
            ->pluck('nummer')->map(fn (mixed $n): int => (int) $n)->all());

        $this->expectException(\InvalidArgumentException::class);
        $this->dokumente->neueVersion($id, $this->pdf('Seite 3'), 'scan.pdf', ' ');
    }

    #[Test]
    public function auch_der_eigentuemer_aendert_keine_version(): void
    {
        // Der Trigger hält auch fundus_owner auf, nicht nur die fehlenden Rechte der Anwendung
        $owner = DB::connection('pgsql_owner');
        $owner->beginTransaction();
        try {
            $dokument = (int) $owner->table('dokument')->insertGetId(['titel' => 'T', 'eingangsweg' => 'Upload', 'eingangsdatum' => '2027-01-15']);
            $werte = ['dokument_id' => $dokument, 'dateiname' => 'a.pdf', 'mime' => 'application/pdf', 'groesse' => 1, 'sha256' => str_repeat('a', 64)];
            $version = (int) $owner->table('dokument_version')->insertGetId([...$werte, 'nummer' => 1]);

            $versuche = [
                'Nummer übersprungen' => fn () => $owner->table('dokument_version')->insert([...$werte, 'nummer' => 3, 'grund' => 'x']),
                'Datei getauscht' => fn () => $owner->table('dokument_version')->where('id', $version)->update(['sha256' => str_repeat('b', 64)]),
                'gelöscht' => fn () => $owner->table('dokument_version')->where('id', $version)->delete(),
            ];
            foreach ($versuche as $was => $versuch) {
                $owner->statement('SAVEPOINT versuch');
                try {
                    $versuch();
                    $this->fail("{$was}: Der Trigger hätte das verhindern müssen.");
                } catch (QueryException $e) {
                    $this->assertSame('23514', $e->getCode(), $was);
                    $owner->statement('ROLLBACK TO SAVEPOINT versuch');
                }
            }
        } finally {
            $owner->rollBack();
        }
    }

    #[Test]
    public function die_anwendung_darf_keine_dokumente_loeschen(): void
    {
        $id = $this->dokumente->ablegen($this->pdf(), 'a.pdf', 'A', Eingangsweg::Upload, '2027-01-15');

        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('dokument')->where('id', $id)->delete());
    }

    #[Test]
    public function sichtkontrolle_wird_genau_einmal_vermerkt(): void
    {
        $user = $this->konto('Scannerin');
        $this->actingAs($user);
        $id = $this->dokumente->ablegen($this->pdf(), 'scan.pdf', 'Scan', Eingangsweg::Scan, '2027-01-15');
        $version = (int) DB::table('dokument_version')->where('dokument_id', $id)->value('id');

        $this->dokumente->sichtkontrolleBestaetigen($version);
        $this->assertSame($user->id, (int) DB::table('dokument_version')->where('id', $version)->value('sichtkontrolle_von'));

        $this->expectException(\DomainException::class);
        $this->dokumente->sichtkontrolleBestaetigen($version);
    }

    #[Test]
    public function klassifizieren_setzt_art_und_status_eine_aenderung_braucht_keine_begruendung(): void
    {
        $id = $this->dokumente->ablegen($this->pdf(), 'a.pdf', 'A', Eingangsweg::Upload, '2027-01-15');

        $this->dokumente->klassifizieren($id, 'rechnung');
        $dokument = DB::table('dokument')->where('id', $id)->sole();
        $this->assertSame(['rechnung', 'klassifiziert'], [$dokument->dokumentklasse, $dokument->status]);

        // 23.11.2026: ohne Begründung als Fortschreibung, mit Begründung als Korrektur mit Kommentar
        $this->dokumente->klassifizieren($id, 'quittung');
        $this->assertSame('quittung', DB::table('dokument')->where('id', $id)->value('dokumentklasse'));
        $this->dokumente->klassifizieren($id, 'rechnung', 'Doch eine Rechnung');
        $this->assertSame('rechnung', DB::table('dokument')->where('id', $id)->value('dokumentklasse'));
        $letzte = DB::table('aenderungsprotokoll')->where('tabelle', 'dokument')->where('datensatz', (string) $id)->orderByDesc('lfd_nr')->first(['aenderungsart', 'kommentar']);
        $this->assertNotNull($letzte);
        $this->assertSame(['Korrektur', 'Doch eine Rechnung'], [$letzte->aenderungsart, $letzte->kommentar]);
    }

    #[Test]
    public function unbekannte_dokumentklasse_wird_abgelehnt(): void
    {
        $id = $this->dokumente->ablegen($this->pdf(), 'a.pdf', 'A', Eingangsweg::Upload, '2027-01-15');

        $this->expectException(\DomainException::class);
        $this->dokumente->klassifizieren($id, 'gibt_es_nicht');
    }

    #[Test]
    public function bezug_zu_einem_partner_und_loesen_mit_begruendung(): void
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2027-01-01', ['vorname' => 'Erika', 'nachname' => 'Muster']);
        $id = $this->dokumente->ablegen($this->pdf(), 'k.pdf', 'Kündigung', Eingangsweg::Upload, '2027-01-15', 'kuendigung');

        $bezug = $this->dokumente->partnerBezug($id, $partner, Bezugsrolle::Betrifft);
        $this->assertSame($partner, (int) DB::table('dokument_bezug')->where('id', $bezug)->value('partner_id'));

        $this->dokumente->bezugLoesen($bezug, 'falsche Person');
        $this->assertFalse(DB::table('dokument_bezug')->where('id', $bezug)->exists());
        $this->assertSame('falsche Person', DB::table('aenderungsprotokoll')
            ->where('tabelle', 'dokument_bezug')->orderByDesc('lfd_nr')->value('kommentar'));
    }

    #[Test]
    public function gleiche_datei_wird_erkannt(): void
    {
        $pfad = $this->pdf('dieselbe Rechnung');
        $erstes = $this->dokumente->ablegen($pfad, 'r.pdf', 'per Mail', Eingangsweg::EMail, '2027-01-15');

        $this->assertSame([$erstes], $this->dokumente->mitGleicherDatei($pfad));
        $this->assertSame([], $this->dokumente->mitGleicherDatei($this->pdf('andere Rechnung')));
    }

    #[Test]
    public function sichtbarkeit_folgt_der_dokumentklasse(): void
    {
        $neu = $this->dokumente->ablegen($this->pdf('1'), 'a.pdf', 'Unklar', Eingangsweg::Upload, '2027-01-15');
        $rechnung = $this->dokumente->ablegen($this->pdf('2'), 'b.pdf', 'Rechnung', Eingangsweg::Upload, '2027-01-15', 'rechnung');
        $kuendigung = $this->dokumente->ablegen($this->pdf('3'), 'c.pdf', 'Kündigung', Eingangsweg::Upload, '2027-01-15', 'kuendigung');

        $kasse = $this->konto('Kasse');
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $pruefer = $this->konto('Prüfer');
        $this->aktiveRolle($pruefer, Rolle::Kassenpruefung, bezug: '[2027-01-01,2028-01-01)');
        $admin = $this->konto('Admin');
        $this->aktiveRolle($admin, Rolle::Administrator);

        $sicht = app(Sichtbarkeit::class);
        $sichtbar = function (int $userId) use ($sicht): array {
            $abfrage = DB::table('dokument')->orderBy('id');
            $sicht->einschraenken($userId, $abfrage);

            return $abfrage->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        };

        // Kasse: neue (darf bearbeiten), Rechnungen, Kündigungen (sieht Mitglieder)
        $this->assertSame([$neu, $rechnung, $kuendigung], $sichtbar($kasse->id));
        // Kassenprüfung: Rechnung und Kündigung (sieht Mitglieder, 4.3), aber nichts Unklassifiziertes
        $this->assertSame([$rechnung, $kuendigung], $sichtbar($pruefer->id));
        // Administrator: keine Fachdaten (4.1)
        $this->assertSame([], $sichtbar($admin->id));
    }

    #[Test]
    public function die_dokumentauswahl_bietet_nur_sichtbare_dokumente_an(): void
    {
        // Vorher zeigte Auswahlfeld::dokument() die Titel aller Dokumente (Analyse Dialoge 1.12.2026)
        $neu = $this->dokumente->ablegen($this->pdf('1'), 'a.pdf', 'Unklar', Eingangsweg::Upload, '2027-01-15');
        $rechnung = $this->dokumente->ablegen($this->pdf('2'), 'b.pdf', 'Rechnung', Eingangsweg::Upload, '2027-01-15', 'rechnung');
        $pruefer = $this->konto('Prüfer');
        $this->aktiveRolle($pruefer, Rolle::Kassenpruefung, bezug: '[2027-01-01,2028-01-01)');
        $this->travelTo('2027-03-01');
        $this->actingAs($pruefer);

        $this->assertTrue(Auswahlfeld::dokumentWaehlbar($rechnung));
        $this->assertFalse(Auswahlfeld::dokumentWaehlbar($neu));
        // Die zusätzliche Einschränkung des Dialogs gilt auch bei der Prüfung beim Speichern
        $this->assertFalse(Auswahlfeld::dokumentWaehlbar($rechnung, fn (Builder $query) => $query->where('dokument.id', '<>', $rechnung)));
    }
}
