<?php

declare(strict_types=1);

namespace Tests\Feature\Inventar;

use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Vereinsleben\Inventarliste;
use App\Filament\Seiten\Vereinsleben\Inventarverzeichnisdruck;
use App\Inventar\Inventarverzeichnis;
use App\Inventar\Verbleib;
use App\Models\Inventargegenstand;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Inventarverzeichnis zum Stichtag und Funktionsschalter „Inventar“ (Fachkonzept 10.15, 5.12).
 */
final class InventarverzeichnisTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Inventarverzeichnis $inventar;

    private int $schule;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->inventar = app(Inventarverzeichnis::class);
        $this->schule = app(Partnerverwaltung::class)->organisationAnlegen('2020-01-01', ['name' => 'Grundschule Beispielstadt']);

        $this->inventar->aufnehmen('Beamer', '2024-03-01', '529.00', null, '2024-03-01', 'Raum 104');
        $wippe = $this->inventar->aufnehmen('Wippe', '2025-05-01', '620.50', null, '2025-05-01');
        $this->inventar->ueberlassen($wippe, '2025-06-01', Verbleib::Ueberlassen, $this->schule, 'Pausenhof', kommentar: 'Rückwirkend nachgetragen (Test)');
        $zelt = $this->inventar->aufnehmen('Zelt', '2023-04-01', '300.00', null, '2023-04-01');
        $this->inventar->abgang($zelt, '2026-02-01', Verbleib::Ausgesondert, 'Plane gerissen');
        $alt = $this->inventar->aufnehmen('Alte Musikanlage', '2020-04-01', '250.00', null, '2020-04-01');
        $this->inventar->abgang($alt, '2025-02-01', Verbleib::Ausgesondert, 'Defekt');
    }

    #[Test]
    public function verzeichnis_trennt_bestand_und_abgaenge_des_jahres(): void
    {
        $v = $this->inventar->verzeichnis('2026-06-30');

        $this->assertSame(['Beamer', 'Wippe'], array_map(fn (Inventargegenstand $g): string => $g->bezeichnung, $v['bestand']));
        $this->assertSame('1149.50', $v['summe_bestand']);
        // Die Musikanlage ging 2025 ab und steht nicht mehr im Verzeichnis 2026
        $this->assertSame(['Zelt'], array_map(fn (Inventargegenstand $g): string => $g->bezeichnung, $v['abgaenge']));
        $this->assertSame('300.00', $v['summe_abgaenge']);
        $this->assertSame('Grundschule Beispielstadt', $v['bestand'][1]->partnername);

        // Zum 31.12.2025: das Zelt war noch da, die Musikanlage ging in dem Jahr ab
        $v2025 = $this->inventar->verzeichnis('2025-12-31');
        $this->assertSame(['Beamer', 'Wippe', 'Zelt'], array_map(fn (Inventargegenstand $g): string => $g->bezeichnung, $v2025['bestand']));
        $this->assertSame(['Alte Musikanlage'], array_map(fn (Inventargegenstand $g): string => $g->bezeichnung, $v2025['abgaenge']));
    }

    #[Test]
    public function druckansicht_zum_stichtag(): void
    {
        $this->anmelden(Rolle::Vorstand);

        // Ohne Stichtag oder mit einem ungültigen: Stand von heute (vorher Fehler 500)
        foreach ([[], ['stichtag' => ''], ['stichtag' => 'x']] as $adresse) {
            $this->get(Inventarverzeichnisdruck::getUrl($adresse))->assertOk()->assertSee('Inventarverzeichnis zum '.now()->format('d.m.Y'));
        }
        $this->get(Inventarverzeichnisdruck::getUrl(['stichtag' => '2026-06-30']))
            ->assertOk()
            ->assertSee('Inventarverzeichnis zum 30.06.2026')
            ->assertSee('Grundschule Beispielstadt')
            ->assertSee('1.149,50 €')
            ->assertSee('Plane gerissen')
            ->assertDontSee('Alte Musikanlage');
    }

    #[Test]
    public function ausgeschaltet_ist_das_inventar_nirgends_zu_sehen(): void
    {
        $user = $this->anmelden(Rolle::Kasse);
        $this->assertTrue(Inventarliste::canAccess());

        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('inventar.aktiv', now()->toDateString(), false);
        });

        $this->assertFalse(Inventarliste::canAccess());
        $this->get(Inventarverzeichnisdruck::getUrl())->assertForbidden();
        $titel = array_column(Arbeitslisten::fuer($user->id), 'titel');
        $this->assertNotContains('Leihgaben: Rückgabe fällig', $titel);
        // Erfasstes bleibt erhalten
        $this->assertCount(2, $this->inventar->verzeichnis(now()->toDateString())['bestand']);
    }
}
