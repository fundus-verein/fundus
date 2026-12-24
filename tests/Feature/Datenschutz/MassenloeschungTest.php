<?php

declare(strict_types=1);

namespace Tests\Feature\Datenschutz;

use App\Datenschutz\Massenloeschungen;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Verwaltung\Loeschliste;
use App\Freigaben\Nachkontrolle;
use App\Merkmale\Datentyp;
use App\Merkmale\Merkmale;
use App\Merkmale\Merkmalswerte;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Kontext;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Sammellöschungen nach Frist mit Zweitfreigabe oder Nachkontrolle (Fachkonzept 17.4, I63, I64). Daten erfunden. */
final class MassenloeschungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private string $heute;

    private int $klasse;

    private int $person;

    private Massenloeschungen $dienst;

    protected function setUp(): void
    {
        parent::setUp();
        $this->heute = now()->toDateString();
        $this->dienst = app(Massenloeschungen::class);
        $this->person = app(Partnerverwaltung::class)->personAnlegen('2010-01-01', ['vorname' => 'Berta', 'nachname' => 'Massenlöschtest']);
        $this->klasse = app(Merkmale::class)->anlegen('Klasse (Massenlöschtest)', Datentyp::Text, 'person', '2010-01-01', 'mitglieder_sehen', 'mitgliedsunterlage');
        $werte = app(Merkmalswerte::class);
        $werte->setzen($this->person, $this->klasse, '2012-01-01', '3b');
        $werte->beenden($this->person, $this->klasse, '2013-08-01', kommentar: 'Rückwirkend nachgetragen (Test)');
    }

    /** @return list<string> */
    private function werte(): array
    {
        return array_values(array_map(fn (mixed $w): string => (string) $w, DB::table('merkmalswert_zustand as z')->join('merkmalswert as w', 'w.id', '=', 'z.merkmalswert_id')
            ->where('w.merkmalsdefinition_id', $this->klasse)->pluck('z.wert')->all()));
    }

    #[Test]
    public function mit_zweitfreigabe_loescht_erst_die_zweite_person(): void
    {
        $datenschutz = $this->konto('Datenschutz')->id;
        $vorsitz = $this->konto('Vorsitz')->id;
        $faellig = count($this->dienst->faellig('merkmalswerte', $this->heute));
        $this->assertGreaterThan(0, $faellig);

        [$stand, $anzahl] = $this->dienst->beantragen($datenschutz, 'merkmalswerte', $this->heute, 'Aufbewahrungsfrist abgelaufen (Test)');
        $this->assertSame([Massenloeschungen::BEANTRAGT, $faellig], [$stand, $anzahl]);
        $this->assertSame(['3b'], $this->werte());
        $antrag = (int) $this->dienst->offene()[0]->id;
        $this->expectDomain(fn () => $this->dienst->beantragen($datenschutz, 'merkmalswerte', $this->heute, 'noch einmal'), 'wartet schon');
        $this->expectDomain(fn () => $this->dienst->umsetzen($datenschutz, $antrag, $this->heute), 'andere Person');
        try {
            Kontextpflicht::testaufbau(fn () => DB::transaction(fn () => DB::table('massenloeschung')->insert([
                'art' => 'merkmalswerte', 'datensaetze' => '{1}', 'begruendung' => 'x', 'beantragt_von' => $datenschutz, 'ohne_zweitfreigabe' => false, 'in_einrichtung' => false,
            ])));
            $this->fail('Zweiter offener Antrag gleicher Art');
        } catch (QueryException $e) {
            $this->assertStringContainsString('massenloeschung_ein_offener', $e->getMessage());
        }

        $this->assertSame($faellig, $this->dienst->umsetzen($vorsitz, $antrag, $this->heute));
        $this->assertSame([], $this->werte());
        $this->assertSame([], $this->dienst->offene());
        $this->assertSame("{$faellig} gelöscht", DB::table('massenloeschung')->where('id', $antrag)->value('ergebnis'));
        $this->assertNull(DB::selectOne('select * from protokoll_pruefen()')->erste_abweichung);
    }

    #[Test]
    public function geloescht_wird_nur_die_momentaufnahme(): void
    {
        $datenschutz = $this->konto('Datenschutz')->id;
        $this->dienst->beantragen($datenschutz, 'merkmalswerte', $this->heute, 'Aufbewahrungsfrist abgelaufen (Test)');
        // Nach dem Antrag wird ein weiterer Wert fällig: Er gehört nicht zum Antrag und bleibt
        $andere = app(Partnerverwaltung::class)->personAnlegen('2010-01-01', ['vorname' => 'Carl', 'nachname' => 'Massenlöschtest']);
        app(Merkmalswerte::class)->setzen($andere, $this->klasse, '2012-01-01', '7a');
        app(Merkmalswerte::class)->beenden($andere, $this->klasse, '2013-08-01', kommentar: 'Rückwirkend nachgetragen (Test)');

        $this->dienst->umsetzen($this->konto('Vorsitz')->id, (int) $this->dienst->offene()[0]->id, $this->heute);
        $this->assertSame(['7a'], $this->werte());
    }

    #[Test]
    public function ablehnen_zurueckziehen_und_ohne_freigabe(): void
    {
        $datenschutz = $this->konto('Datenschutz')->id;
        $vorsitz = $this->konto('Vorsitz')->id;
        $this->dienst->beantragen($datenschutz, 'merkmalswerte', $this->heute, 'Frist abgelaufen (Test)');
        $this->expectDomain(fn () => $this->dienst->ablehnen($vorsitz, (int) $this->dienst->offene()[0]->id, ' '), 'Grund');
        $this->dienst->ablehnen($vorsitz, (int) $this->dienst->offene()[0]->id, 'erst Klassenlisten prüfen (Test)');
        $this->dienst->beantragen($datenschutz, 'merkmalswerte', $this->heute, 'Frist abgelaufen (Test)');
        $this->dienst->zurueckziehen($datenschutz, (int) $this->dienst->offene()[0]->id);
        $this->assertSame(['3b'], $this->werte());

        // Freigabe aus: gleich gelöscht, gekennzeichnet für die Nachkontrolle (I64)
        app(Vereinsparameter::class)->festlegen('freigabe.massenloeschung', '2020-01-01', false, grundlage: 'Vorstandsbeschluss (Test)', kommentar: 'Test', heute: '2020-01-01');
        [$stand] = $this->dienst->beantragen($datenschutz, 'merkmalswerte', $this->heute, 'Frist abgelaufen (Test)');
        $this->assertSame(Massenloeschungen::SOFORT, $stand);
        $this->assertSame([], $this->werte());
        $eintrag = collect(app(Nachkontrolle::class)->alle())->firstWhere('art', 'massenloeschung');
        $this->assertStringContainsString('Merkmalswerte nach Frist gelöscht', (string) $eintrag?->eckdaten);
    }

    #[Test]
    public function oberflaeche_beantragen_und_entscheiden(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $antragsteller = $this->anmelden(Rolle::Datenschutz);
        Kontext::benutzer($antragsteller->id);
        Livewire::test(Loeschliste::class)
            ->assertActionHidden('massenloeschungEntscheiden')
            ->callAction('merkmalswerteLoeschen', ['begruendung' => 'Aufbewahrungsfrist abgelaufen (Test)'])
            ->assertHasNoActionErrors()
            ->assertNotified();
        $this->assertCount(1, $this->dienst->offene());
        Livewire::test(Loeschliste::class)->assertActionDisabled('merkmalswerteLoeschen');

        $freigeber = $this->anmelden(Rolle::Vorsitz);
        Kontext::benutzer($freigeber->id);
        $liste = array_column(Arbeitslisten::fuer($freigeber->id), null, 'titel');
        $this->assertSame(1, $liste['Massenlöschung freigeben']['anzahl']);
        Livewire::test(Loeschliste::class)
            ->callAction('massenloeschungEntscheiden', ['antrag' => $this->dienst->offene()[0]->id, 'entscheidung' => 'umsetzen'])
            ->assertHasNoActionErrors()
            ->assertNotified();
        $this->assertSame([], $this->werte());
    }

    private function expectDomain(callable $aufruf, string $text): void
    {
        try {
            $aufruf();
            $this->fail('hätte abgelehnt werden müssen: '.$text);
        } catch (\DomainException $e) {
            $this->assertStringContainsString($text, $e->getMessage());
        }
    }
}
