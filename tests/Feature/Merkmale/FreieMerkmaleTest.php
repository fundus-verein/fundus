<?php

declare(strict_types=1);

namespace Tests\Feature\Merkmale;

use App\Filament\Seiten\Mitglieder\Merkmalsliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Merkmale\Datentyp;
use App\Merkmale\Merkmale;
use App\Merkmale\Merkmalswerte;
use App\Mitglieder\Mitgliederfilter;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\Mitgliedschaft;
use App\Partner\Partnerverwaltung;
use App\Zugang\Recht;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Freie Merkmale (Fachkonzept 5.4.1, 6.4, I24). Alle Daten sind erfunden. */
final class FreieMerkmaleTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Merkmale $merkmale;

    private Merkmalswerte $werte;

    private int $person;

    private int $firma;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $this->merkmale = app(Merkmale::class);
        $this->werte = app(Merkmalswerte::class);
        $partner = app(Partnerverwaltung::class);
        $this->person = $partner->personAnlegen('2020-01-01', ['vorname' => 'Mia', 'nachname' => 'Merkmal']);
        $this->firma = $partner->organisationAnlegen('2020-01-01', ['name' => 'Beispiel GmbH']);
    }

    private function klasse(): int
    {
        return $this->merkmale->anlegen('Kind in Klasse', Datentyp::Auswahl, 'person', '2024-08-01',
            Recht::MitgliederSehen->value, 'mitgliedsunterlage', ['1a', '1b', '2a, „Sonne“']);
    }

    /** @return array<string, ?string> Bezeichnung => Wert am Tag */
    private function wertAm(int $partner, string $typ, string $tag): array
    {
        return collect($this->werte->fuerPartner($partner, $typ, $tag))->mapWithKeys(fn (array $m): array => [$m['definition']->bezeichnung => $m['wert']])->all();
    }

    #[Test]
    public function werte_mit_verlauf_datentyp_und_auslaufen(): void
    {
        $klasse = $this->klasse();
        $this->assertSame(['1a', '1b', '2a, „Sonne“'], $this->merkmale->sichtbarAm('2025-01-01')[0]->auswahlwerte);
        $helfer = $this->merkmale->anlegen('Helferbereitschaft', Datentyp::JaNein, 'beide', '2024-01-01', Recht::MitgliederSehen->value, 'mitgliedsunterlage');
        $seit = $this->merkmale->anlegen('Spender seit', Datentyp::Datum, 'beide', '2024-01-01', Recht::MitgliederSehen->value, 'mitgliedsunterlage');

        $this->werte->setzen($this->person, $klasse, '2024-09-01', '1a');
        $this->werte->setzen($this->person, $klasse, '2025-08-01', '2a, „Sonne“', kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->werte->setzen($this->person, $helfer, '2024-09-01', true);
        $this->werte->setzen($this->firma, $seit, '2024-09-01', '15.03.2019');

        $this->assertSame(['Helferbereitschaft' => 'ja', 'Kind in Klasse' => '1a', 'Spender seit' => null], $this->wertAm($this->person, 'person', '2025-01-01'));
        $this->assertSame('2a, „Sonne“', $this->wertAm($this->person, 'person', '2025-09-01')['Kind in Klasse']);
        $this->assertSame('2019-03-15', $this->wertAm($this->firma, 'organisation', '2025-01-01')['Spender seit']);
        $this->assertArrayNotHasKey('Kind in Klasse', $this->wertAm($this->firma, 'organisation', '2025-01-01'));

        foreach ([fn () => $this->werte->setzen($this->person, $klasse, '2025-01-01', '3c'),
            fn () => $this->werte->setzen($this->person, $seit, '2025-01-01', 'irgendwann')] as $falsch) {
            try {
                $falsch();
                $this->fail('Ein unpassender Wert hätte scheitern müssen.');
            } catch (\DomainException) {
            }
        }

        // Auslaufen beendet auch die Werte; der Verlauf bleibt
        $this->merkmale->auslaufen($klasse, '2026-08-01', kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->assertArrayNotHasKey('Kind in Klasse', $this->wertAm($this->person, 'person', '2026-09-01'));
        $this->assertSame('2026-08-01', DB::selectOne("select upper(gueltig)::text as bis from merkmalswert_zustand where wert = '2a, „Sonne“'")?->bis);
    }

    #[Test]
    public function die_datenbank_prueft_i24_und_datentyp(): void
    {
        $klasse = $this->klasse();
        $this->werte->setzen($this->person, $klasse, '2024-09-01', '1b');
        $wert = (int) DB::table('merkmalswert')->where('partner_id', $this->person)->value('id');
        Kontextpflicht::testaufbau(fn () => DB::insert('insert into merkmalswert (partner_id, merkmalsdefinition_id) values (?, ?)', [$this->firma, $klasse]));
        $firmenwert = (int) DB::table('merkmalswert')->where('partner_id', $this->firma)->value('id');

        foreach ([
            "update merkmalswert_zustand set wert = 'Mathe' where merkmalswert_id = {$wert}",
            "update merkmalswert_zustand set gueltig = daterange('2024-01-01', null) where merkmalswert_id = {$wert}",
            "insert into merkmalswert_zustand (merkmalswert_id, gueltig, wert) values ({$firmenwert}, daterange('2024-09-01', null), '1a')",
            "update merkmalsdefinition_zustand set auswahlwerte = null where merkmalsdefinition_id = {$klasse}",
        ] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql));
                $this->fail('Die Datenbank hätte ablehnen müssen: '.$sql);
            } catch (QueryException $e) {
                $this->assertStringContainsString('23514', $e->getMessage());
            }
        }
    }

    #[Test]
    public function oberflaeche_definieren_setzen_und_sichtbarkeit(): void
    {
        Livewire::test(Merkmalsliste::class)
            ->callAction(TestAction::make('anlegen')->table(), [
                'bezeichnung' => 'Helferbereitschaft', 'datentyp' => 'janein', 'gilt_fuer' => 'beide', 'ab' => '2024-01-01',
                'recht_sehen' => Recht::MitgliederSehen->value, 'aufbewahrungsklasse' => 'mitgliedsunterlage',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Angelegt')
            ->assertSee('Helferbereitschaft');
        $id = (int) DB::table('merkmalsdefinition_zustand')->where('bezeichnung', 'Helferbereitschaft')->value('merkmalsdefinition_id');
        // Ein heikles Merkmal nur für die Kasse
        $this->merkmale->anlegen('Spendenvolumen intern', Datentyp::Zahl, 'beide', '2024-01-01', Recht::KassenbuchEinzelnSehen->value, 'buchungsbeleg');

        Livewire::test(PartnerAnsicht::class, ['partner' => $this->person])
            ->assertSee('Helferbereitschaft')->assertDontSee('Spendenvolumen intern')
            ->callAction(TestAction::make('merkmalSetzen')->arguments(['definition' => $id]), ['ab' => '2025-01-01', 'wert' => 'ja'])
            ->assertHasNoFormErrors();
        $this->assertSame('ja', $this->wertAm($this->person, 'person', now()->toDateString())['Helferbereitschaft']);

        // Ohne „Freie Merkmale und Gruppen definieren“ und ohne „Mitglied anlegen und ändern“: nur sehen
        $this->anmelden(Rolle::Vorstand);
        Livewire::test(Merkmalsliste::class)->assertActionDisabled(TestAction::make('anlegen')->table());
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->person])->assertSee('Helferbereitschaft')
            ->assertActionDisabled(TestAction::make('merkmalSetzen')->arguments(['definition' => $id]));
    }

    #[Test]
    public function merkmale_an_der_mitgliedschaft(): void
    {
        $art = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Merkmaltest-Art', true, true);
        $verwaltung = app(Mitgliederverwaltung::class);
        $erste = $verwaltung->aufnehmen($this->person, '2021-01-01', $art);
        $verwaltung->kuendigen($erste, '2022-10-01', '2023-01-01', kommentar: 'Testfall');
        $zweite = $verwaltung->aufnehmen($this->person, '2024-01-01', $art);

        $weg = $this->merkmale->anlegen('Beitritt über', Datentyp::Auswahl, 'mitgliedschaft', '2020-01-01',
            Recht::MitgliederSehen->value, 'mitgliedsunterlage', ['Schulfest', 'Elternabend']);
        $this->werte->setzenAnMitgliedschaft($erste, $weg, '2021-01-01', 'Schulfest');
        $this->werte->setzenAnMitgliedschaft($zweite, $weg, '2024-01-01', 'Elternabend');

        // Jede Mitgliedschaft hat ihren eigenen Wert; am Partner erscheint das Merkmal nicht
        $this->assertSame('Schulfest', $this->werte->fuerMitgliedschaft($erste, '2022-06-01')[0]['wert']);
        $this->assertSame('Elternabend', $this->werte->fuerMitgliedschaft($zweite, '2025-06-01')[0]['wert']);
        $this->assertSame([], array_filter($this->werte->fuerPartner($this->person, 'person', '2025-06-01'),
            fn (array $m): bool => (int) $m['definition']->id === $weg));

        // Filter der Mitgliederliste findet den Wert der Mitgliedschaft
        $treffer = fn (string $wert, string $tag): array => array_map('intval', Mitgliederfilter::anwenden(Mitgliedschaft::zumStichtag($tag),
            ['merkmal' => ['id' => $weg, 'wert' => $wert]], $tag)->where('mitgliedschaft.partner_id', $this->person)->pluck('mitgliedschaft.id')->all());
        $this->assertSame([$zweite], $treffer('Elternabend', '2025-06-01'));
        $this->assertSame([$erste], $treffer('Schulfest', '2025-06-01'), 'Die beendete erste Mitgliedschaft behält ihren Wert');

        // Die Datenbank hält Träger und „gilt für“ auseinander
        foreach ([
            fn () => $this->werte->setzen($this->person, $weg, '2024-01-01', 'Schulfest'),
            fn () => $this->werte->setzenAnMitgliedschaft($zweite, $this->klasse(), '2024-09-01', '1a'),
            fn () => DB::insert('insert into merkmalswert (partner_id, mitgliedschaft_id, merkmalsdefinition_id) values (?, ?, ?)', [$this->person, $zweite, $weg]),
        ] as $verboten) {
            try {
                DB::transaction($verboten);
                $this->fail('Die Datenbank hätte ablehnen müssen.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('23514', $e->getMessage());
            }
        }

        // Oberfläche: in der Partneransicht unter der Mitgliedschaft setzen
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->person, 'stichtag' => '2025-06-01'])
            ->assertSee('Beitritt über')->assertSee('Elternabend')
            ->callAction(TestAction::make('merkmalSetzen')->arguments(['definition' => $weg, 'mitgliedschaft' => $zweite]), ['ab' => '2025-06-01', 'wert' => 'Schulfest', 'kommentar' => 'Rückwirkend nachgetragen (Test)'])
            ->assertHasNoActionErrors();
        $this->assertSame('Schulfest', $this->werte->fuerMitgliedschaft($zweite, '2025-06-01')[0]['wert']);
        $this->assertSame('Elternabend', $this->werte->fuerMitgliedschaft($zweite, '2025-05-31')[0]['wert']);
    }
}
