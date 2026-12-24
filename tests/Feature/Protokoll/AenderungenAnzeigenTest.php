<?php

declare(strict_types=1);

namespace Tests\Feature\Protokoll;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\Verwaltung\Aenderungsprotokoll;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use App\Protokoll\Protokollsuche;
use App\Support\Protokoll\Kontext;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Backlog 3, Teile B bis D: Das Änderungsprotokoll an der Oberfläche. Wer das Recht „Protokoll sehen“ hat
 * (Mitgliederverwaltung), sieht den Reiter „Änderungen“, „zuletzt geändert von … am …“ und die eigene Seite.
 * Schriftführung und Vorstand sehen Mitglieder, aber kein Protokoll.
 */
final class AenderungenAnzeigenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    /** Legt als der angemeldete Benutzer eine Person an und ändert dann ihre Anschrift ab einem Tag */
    private function personMitAenderung(string $nachname): int
    {
        $id = app(Partnerverwaltung::class)->personAnlegen('2026-01-01', ['vorname' => 'Eva', 'nachname' => $nachname],
            anschrift: ['plz' => '68159', 'ort' => 'Mannheim']);
        $anschrift = DB::table('anschrift')->where('partner_id', $id)->value('id');
        app(Partnerverwaltung::class)->fortschreiben(Merkmalsgruppe::Anschrift, (int) $anschrift, now()->toDateString(), ['plz' => '69117', 'ort' => 'Heidelberg']);

        return $id;
    }

    #[Test]
    public function der_reiter_aenderungen_zeigt_wer_wann_was_geaendert_hat(): void
    {
        $user = $this->anmelden(Rolle::Mitgliederverwaltung);
        Kontext::benutzer($user->id);
        $id = $this->personMitAenderung('Lang');

        Livewire::test(PartnerAnsicht::class, ['partner' => $id, 'reiter' => 'aenderungen'])
            ->assertSee('Ganzes Änderungsprotokoll')
            ->assertSee('Testperson')                    // Wer
            ->assertSee('Anschrift angelegt')
            ->assertSee('Anschrift geändert ab')         // alter Zustand endet, neuer beginnt: ein Schritt (8.12.2026)
            ->assertSee('Mannheim')
            ->assertSee('Heidelberg')
            ->assertSee('Name angelegt');
    }

    #[Test]
    public function ohne_das_recht_gibt_es_weder_reiter_noch_hinweis(): void
    {
        $user = $this->anmelden(Rolle::Schriftfuehrung);
        Kontext::benutzer($user->id);
        $id = $this->personMitAenderung('Lang');

        Livewire::test(PartnerAnsicht::class, ['partner' => $id])
            ->assertDontSee('Ganzes Änderungsprotokoll')
            ->assertDontSee('von Testperson am');
        $this->assertFalse(Aenderungsprotokoll::canAccess());
    }

    #[Test]
    public function an_jedem_wert_steht_zuletzt_geaendert_von_am(): void
    {
        $user = $this->anmelden(Rolle::Mitgliederverwaltung);
        Kontext::benutzer($user->id);
        $id = $this->personMitAenderung('Lang');

        Livewire::test(PartnerAnsicht::class, ['partner' => $id, 'stichtag' => '2026-08-01'])
            ->assertSee('von Testperson am');
    }

    #[Test]
    public function die_suche_findet_den_partner_samt_unterzeilen_und_keine_fremden(): void
    {
        $user = $this->anmelden(Rolle::Mitgliederverwaltung);
        Kontext::benutzer($user->id);
        $meiner = $this->personMitAenderung('Lang');
        $fremder = $this->personMitAenderung('Fremdling');

        $tabellen = app(Protokollsuche::class)->fuerPartner($meiner)->get()->pluck('tabelle')->unique()->all();
        $this->assertContains('partner', $tabellen);
        $this->assertContains('personenname', $tabellen);
        $this->assertContains('anschrift_zustand', $tabellen, 'Zustandstabellen werden über ihren Anker gefunden');

        $inhalt = app(Protokollsuche::class)->fuerPartner($meiner)->get()->map(fn ($e) => json_encode([$e->alt, $e->neu]))->implode(' ');
        $this->assertStringContainsString('"Lang"', $inhalt);
        $this->assertStringNotContainsString('Fremdling', $inhalt);
        $this->assertNotSame($meiner, $fremder);
    }

    #[Test]
    public function die_eigene_seite_zeigt_eintraege_und_prueft_die_kette(): void
    {
        $user = $this->anmelden(Rolle::Mitgliederverwaltung);
        Kontext::benutzer($user->id);
        $this->personMitAenderung('Lang');

        $this->assertTrue(Aenderungsprotokoll::canAccess());
        Livewire::test(Aenderungsprotokoll::class)
            ->assertSuccessful()
            ->assertSee('Testperson')
            ->callAction('ketteBruefen')
            ->assertNotified('Kette in Ordnung');
    }

    #[Test]
    public function die_eigene_seite_ist_ohne_das_recht_gesperrt(): void
    {
        $this->anmelden(Rolle::Vorstand);

        $this->assertFalse(Aenderungsprotokoll::canAccess());
        Livewire::test(Aenderungsprotokoll::class)->assertForbidden();
    }
}
