<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Dokumente;
use App\Dokumente\Dokumentklassen;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Sichtbarkeit;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Models\Dokument;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Mehrere Klassen je Dokument (Fachkonzept 11.7; 18.12.2026). Hauptklasse wie bisher, dazu weitere Klassen und Ordnungsklassen ohne Recht und Frist. Daten erfunden.
 */
final class MehrereKlassenTest extends TestCase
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

    private function pdf(string $inhalt): string
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'dok');
        file_put_contents($pfad, "%PDF-1.4\n% {$inhalt}\n%%EOF\n");
        $this->dateien[] = $pfad;

        return $pfad;
    }

    /** @return list<int> sichtbare Dokumente der Person */
    private function sichtbar(int $userId): array
    {
        $abfrage = DB::table('dokument')->orderBy('id');
        app(Sichtbarkeit::class)->einschraenken($userId, $abfrage);

        return array_values($abfrage->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    #[Test]
    public function die_strengste_klasse_entscheidet_wer_das_dokument_sieht(): void
    {
        $kasse = $this->konto('Kasse');
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $pruefer = $this->konto('Prüfer');
        $this->aktiveRolle($pruefer, Rolle::Kassenpruefung, bezug: '[2027-01-01,2028-01-01)');
        $sicht = app(Sichtbarkeit::class);
        // eine Klasse, die die Kasse sieht, die Kassenprüfung aber nicht
        $streng = array_values(array_diff($sicht->arten($kasse->id), $sicht->arten($pruefer->id), ['rechnung']))[0] ?? null;
        $this->assertNotNull($streng, 'Die Rollen unterscheiden sich in mindestens einer Klasse');

        $id = $this->dokumente->ablegen($this->pdf('1'), 'a.pdf', 'Rechnung Sommerfest', Eingangsweg::Upload, '2027-01-15', 'rechnung');
        $this->assertContains($id, $this->sichtbar($pruefer->id));

        $this->dokumente->weitereKlassenSetzen($id, [$streng], $kasse->id);

        $this->assertSame([$streng], $this->dokumente->weitereKlassen($id));
        $this->assertNotContains($id, $this->sichtbar($pruefer->id), 'die strengere weitere Klasse versteckt es');
        $this->assertFalse($sicht->darfDokumentSehen($pruefer->id, $id));
        $this->assertContains($id, $this->sichtbar($kasse->id));
        $this->assertTrue($sicht->darfDokumentSehen($kasse->id, $id));

        // Wer eine Klasse nicht sieht, kann sie nicht vergeben (sonst versteckte er das Dokument vor sich selbst)
        $zweites = $this->dokumente->ablegen($this->pdf('1b'), 'a2.pdf', 'Rechnung Getränke', Eingangsweg::Upload, '2027-01-15', 'rechnung');
        $this->expectExceptionMessage('nicht sehen');
        $this->dokumente->weitereKlassenSetzen($zweites, [$streng], $pruefer->id);
    }

    #[Test]
    public function ordnungsklassen_aendern_weder_sicht_noch_frist(): void
    {
        $pruefer = $this->konto('Prüfer');
        $this->aktiveRolle($pruefer, Rolle::Kassenpruefung, bezug: '[2027-01-01,2028-01-01)');
        $sommerfest = app(Dokumentklassen::class)->ordnungsklasseAnlegen('Sommerfest 2027');
        $id = $this->dokumente->ablegen($this->pdf('2'), 'b.pdf', 'Rechnung Grill', Eingangsweg::Upload, '2027-01-15', 'rechnung');
        $frist = DB::selectOne('select dokument_loeschbar_ab(?)::text as ab', [$id])?->ab;

        $this->dokumente->weitereKlassenSetzen($id, [$sommerfest], $pruefer->id);

        $this->assertContains($sommerfest, app(Sichtbarkeit::class)->arten($pruefer->id), 'Ordnungsklassen sieht jede Person');
        $this->assertContains($id, $this->sichtbar($pruefer->id));
        $this->assertSame($frist, DB::selectOne('select dokument_loeschbar_ab(?)::text as ab', [$id])?->ab);

        // Nie Hauptklasse
        $this->expectExceptionMessage('dient nur der Ordnung');
        $this->dokumente->klassifizieren($id, $sommerfest);
    }

    #[Test]
    public function die_laengste_frist_aller_klassen_gilt(): void
    {
        $admin = $this->konto('Vorstand');
        $this->aktiveRolle($admin, Rolle::Vorsitz);
        $id = $this->dokumente->ablegen($this->pdf('3'), 'c.pdf', 'Schreiben', Eingangsweg::Upload, '2027-01-15', 'sonstiges');
        $kurz = DB::selectOne('select dokument_loeschbar_ab(?)::text as ab', [$id])?->ab;
        // eine sichtbare Klasse mit dauerhafter oder längerer Aufbewahrung
        $lang = DB::table('dokumentklasse as d')->join('aufbewahrungsklasse as k', 'k.schluessel', '=', 'd.aufbewahrungsklasse')
            ->whereIn('d.schluessel', app(Sichtbarkeit::class)->arten($admin->id))->where('d.aktiv', true)
            ->where(fn ($query) => $query->whereNull('k.frist_monate')->orWhere('k.frist_monate', '>', 24))
            ->orderBy('d.reihenfolge')->value('d.schluessel');
        $this->assertIsString($lang);

        $this->dokumente->weitereKlassenSetzen($id, [(string) $lang], $admin->id);

        $neu = DB::selectOne('select dokument_loeschbar_ab(?)::text as ab', [$id])?->ab;
        $this->assertTrue($neu === null || $neu > $kurz, 'die Frist wird nie kürzer, sondern so lang wie die längste Klasse');

        // Wieder weg: die kurze Frist gilt wieder (Änderung steht im Protokoll)
        $this->dokumente->weitereKlassenSetzen($id, [], $admin->id, 'falsch eingeordnet');
        $this->assertSame($kurz, DB::selectOne('select dokument_loeschbar_ab(?)::text as ab', [$id])?->ab);
        $this->assertSame('falsch eingeordnet', DB::table('aenderungsprotokoll')->where('tabelle', 'dokument_klasse')->orderByDesc('lfd_nr')->value('kommentar'));
    }

    #[Test]
    public function wird_eine_weitere_klasse_zur_hauptklasse_steht_sie_nicht_doppelt_da(): void
    {
        $kasse = $this->konto('Kasse');
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $id = $this->dokumente->ablegen($this->pdf('4'), 'd.pdf', 'Quittung', Eingangsweg::Upload, '2027-01-15', 'rechnung');
        $this->dokumente->weitereKlassenSetzen($id, ['quittung', 'rechnung'], $kasse->id);
        $this->assertSame(['quittung'], $this->dokumente->weitereKlassen($id), 'die Hauptklasse zählt nicht als weitere');

        $this->dokumente->klassifizieren($id, 'quittung');

        $this->assertSame('quittung', DB::table('dokument')->where('id', $id)->value('dokumentklasse'));
        $this->assertSame([], $this->dokumente->weitereKlassen($id));
    }

    #[Test]
    public function die_datenbank_verlangt_eine_hauptklasse_vor_weiteren_klassen(): void
    {
        $id = $this->dokumente->ablegen($this->pdf('5'), 'e.pdf', 'Unklar', Eingangsweg::Upload, '2027-01-15');

        $this->expectException(QueryException::class);
        DB::transaction(function () use ($id): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Test');
            DB::table('dokument_klasse')->insert(['dokument_id' => $id, 'dokumentklasse' => 'rechnung']);
        });
    }

    #[Test]
    public function die_ablage_zeigt_plaketten_und_filtert_auch_nach_weiteren_klassen(): void
    {
        $ich = $this->konto('Schrift');
        $this->aktiveRolle($ich, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($ich);
        Filament::setCurrentPanel('verwaltung');
        $sommerfest = app(Dokumentklassen::class)->ordnungsklasseAnlegen('Sommerfest 2027');
        $mit = $this->dokumente->ablegen($this->pdf('p1'), 'a.pdf', 'Plakat', Eingangsweg::Upload, '2027-01-15', 'sonstiges');
        $ohne = $this->dokumente->ablegen($this->pdf('p2'), 'b.pdf', 'Anderes', Eingangsweg::Upload, '2027-01-15', 'sonstiges');

        Livewire::test(Dokumentliste::class, ['activeTab' => 'alle'])->filterTable('erledigt', '')
            // Weitere Klassen setzt der Dialog „Klassen“
            ->callAction(TestAction::make('klassifizieren')->table(Dokument::find($mit)), ['dokumentklasse' => 'sonstiges', 'weitere' => [$sommerfest]])
            ->assertHasNoFormErrors()
            ->assertSeeHtml('#Sommerfest 2027')
            ->filterTable('dokumentklasse', $sommerfest)
            ->assertCanSeeTableRecords([Dokument::find($mit)])
            ->assertCanNotSeeTableRecords([Dokument::find($ohne)]);
        $this->assertSame([$sommerfest], $this->dokumente->weitereKlassen($mit));
    }
}
