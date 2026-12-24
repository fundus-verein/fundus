<?php

declare(strict_types=1);

namespace Tests\Feature\Ablage;

use App\Ablage\Exportanforderungen;
use App\Filament\Seiten\Verwaltung\Vereinsexportseite;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Vereins-Export auf Anforderung (Fachkonzept 18.4 a). Daten erfunden. */
final class ExportanforderungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string KENNWORT = 'ein-langes-kennwort';

    private Exportanforderungen $dienst;

    private User $vorsitz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dienst = app(Exportanforderungen::class);
        $this->vorsitz = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($this->vorsitz, Rolle::Vorsitz);
        $this->actingAs($this->vorsitz);
        Filament::setCurrentPanel('verwaltung');
        app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Export']);
    }

    protected function tearDown(): void
    {
        foreach (DB::table('vereinsexport_anforderung')->pluck('id') as $id) {
            File::delete(Exportanforderungen::pfad((int) $id));
        }
        parent::tearDown();
    }

    /** Anforderung wie aus der Oberfläche, der Hintergrundauftrag wird direkt ausgeführt */
    private function export(string ...$bereiche): int
    {
        $id = $this->dienst->anfordern((int) $this->vorsitz->id, array_values($bereiche), [], false, 'Archiv', self::KENNWORT);
        $this->dienst->erstellen($id, self::KENNWORT);

        return $id;
    }

    #[Test]
    public function das_archiv_ist_verschluesselt_und_enthaelt_nur_die_auswahl(): void
    {
        $id = $this->export('Mitglieder');
        $this->assertSame('fertig', DB::table('vereinsexport_anforderung')->where('id', $id)->value('status'));

        $zip = new \ZipArchive;
        $zip->open($this->dienst->laden($id, (int) $this->vorsitz->id));
        $this->assertFalse($zip->getFromName('tabellen/personenname.csv'), 'ohne Kennwort nicht lesbar');
        $zip->setPassword(self::KENNWORT);
        $this->assertStringContainsString('Ida', (string) $zip->getFromName('tabellen/personenname.csv'));
        $this->assertFalse($zip->locateName('tabellen/buchung.csv'));
        $this->assertNotFalse($zip->locateName('datenwoerterbuch.csv'));
    }

    #[Test]
    public function jede_anforderung_und_jeder_download_steht_im_protokoll(): void
    {
        $id = $this->export('Mitglieder');
        $this->dienst->laden($id, (int) $this->vorsitz->id);
        $eintraege = DB::table('zugriffsprotokoll')->orderBy('id')->get(['gegenstand', 'user_id'])->map(fn (\stdClass $e): array => [(string) $e->gegenstand, (int) $e->user_id])->all();
        $this->assertCount(2, $eintraege);
        $this->assertStringContainsString('Mitglieder; alle Jahre; ohne Dokumente', $eintraege[0][0]);
        $this->assertSame((int) $this->vorsitz->id, $eintraege[1][1]);
        $this->assertTrue(DB::table('aenderungsprotokoll')->where('tabelle', 'vereinsexport_anforderung')->exists());
        $this->assertStringNotContainsString(self::KENNWORT, (string) json_encode(DB::table('vereinsexport_anforderung')->where('id', $id)->first()));
        $this->assertStringNotContainsString(self::KENNWORT, (string) json_encode(DB::table('aenderungsprotokoll')->where('tabelle', 'vereinsexport_anforderung')->get()));
    }

    #[Test]
    public function nur_die_anfordernde_person_und_nur_bis_zum_ablauf(): void
    {
        $id = $this->export('Mitglieder');
        $andere = $this->mitZweitemFaktor($this->konto('Zweite'));
        $this->aktiveRolle($andere, Rolle::Vorsitz);
        try {
            $this->dienst->laden($id, (int) $andere->id);
            $this->fail('fremder Export');
        } catch (\DomainException) {
        }
        $this->get(route('filament.verwaltung.vereinsexport.laden', ['id' => $id]))->assertOk();

        $this->travel(8)->days();
        // Über den Dienst, nicht die Route: Nach acht Tagen verlangt die Verwaltung eine neue Anmeldung
        try {
            $this->dienst->laden($id, (int) $this->vorsitz->id);
            $this->fail('abgelaufen');
        } catch (\DomainException) {
        }
        $this->assertSame(1, $this->dienst->aufraeumen());
        $this->assertFileDoesNotExist(Exportanforderungen::pfad($id));
    }

    #[Test]
    public function ohne_recht_und_mit_kurzem_kennwort_geht_nichts(): void
    {
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse);
        foreach ([[(int) $kasse->id, self::KENNWORT], [(int) $this->vorsitz->id, 'kurz']] as [$user, $kennwort]) {
            try {
                $this->dienst->anfordern($user, [], [], false, 'Archiv', $kennwort);
                $this->fail('hätte scheitern müssen');
            } catch (\DomainException) {
            }
        }
        Livewire::test(Vereinsexportseite::class)->assertOk()
            ->callAction('anfordern', ['bereiche' => ['Mitglieder'], 'zweck' => 'Archiv', 'kennwort' => self::KENNWORT, 'kennwort_wiederholt' => self::KENNWORT])
            ->assertHasNoActionErrors();
        $this->assertSame(1, DB::table('vereinsexport_anforderung')->count());
    }
}
