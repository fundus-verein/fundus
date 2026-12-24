<?php

declare(strict_types=1);

namespace Tests\Feature\Datenschutz;

use App\Datenschutz\GesperrtePersonen;
use App\Datenschutz\Verarbeitungssperren;
use App\Filament\GesperrteVerbergen;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Filament\Seiten\Spenden\Spendenliste;
use App\Models\User;
use App\Zugang\Rolle;
use Database\Seeders\HandbuchDatenSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Clusters\Cluster;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Verarbeitungssperre (Art. 18, Fachkonzept 17.3) quer durch die Verwaltung: Fast alle Personen des Demo-Datensatzes
 * werden gesperrt, dann darf keine Seite und keine Akte einen ihrer Namen zeigen. Neue Seiten sind von selbst dabei.
 */
#[Group('langsam')]
final class GesperrtePersonenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    /** Parameter der Adresse => Tabelle: Akten und Unterlisten, die eine ID brauchen; je bis zu vier Datensätze */
    private const array AKTEN = ['antrag' => 'antrag', 'sitzung' => 'sitzung', 'versammlung' => 'versammlung', 'thema' => 'thema',
        'regelwerk' => 'regelwerk', 'gruppe' => 'gruppe', 'veranstaltung' => 'veranstaltung'];

    /** @var array<int, string> Partner-ID => Name */
    private array $gesperrt = [];

    /**
     * Beide Prüfungen am Demo-Datensatz in einem Test: Das Einspielen dauert allein mehrere Sekunden (in der CI bis zu 17)
     * und liefe sonst je Test noch einmal (Messung 24.12.2026).
     */
    #[Test]
    public function der_demo_datensatz_zeigt_keine_gesperrten_personen(): void
    {
        $this->demoDatensatzSperren();
        $this->keineSeiteNenntGesperrtePersonen();
        $this->finanzlisteBehaeltZeileUndBetragAberNichtDenNamen();
    }

    private function demoDatensatzSperren(): void
    {
        $this->seed(HandbuchDatenSeeder::class);
        // Wer selbst ein Konto hat, steht als Bearbeiter in Protokollen und bleibt hier außen vor
        foreach (DB::select("select n.partner_id, concat_ws(' ', n.vorname, n.nachname) as name from personenname n where n.gueltig @> current_date
              and not exists (select 1 from users u where u.name ilike '%'||n.nachname||'%')
              and not exists (select 1 from personenname a where a.partner_id <> n.partner_id and a.vorname = n.vorname and a.nachname = n.nachname)") as $p) {
            app(Verarbeitungssperren::class)->sperren((int) $p->partner_id, now()->toDateString(), 'alles', 'einschraenkung');
            $this->gesperrt[(int) $p->partner_id] = $p->name;
        }
        $this->assertGreaterThan(15, count($this->gesperrt));
    }

    private function keineSeiteNenntGesperrtePersonen(): void
    {
        $this->anmeldenOhneKasse();
        $funde = [];
        $geoeffnet = 0;
        foreach (Filament::getPanel('verwaltung')?->getPages() ?? [] as $seite) {
            if (! is_subclass_of($seite, Page::class) || is_subclass_of($seite, Cluster::class) || ! $seite::canAccess()) {
                continue;
            }
            foreach ($this->adressen($seite) as $adresse) {
                $antwort = $this->get($adresse);
                $this->assertContains($antwort->status(), [200, 302, 403, 404], $adresse);
                $geoeffnet += $antwort->status() === 200 ? 1 : 0;
                $text = html_entity_decode(strip_tags((string) $antwort->getContent()));
                foreach ($this->gesperrt as $name) {
                    if (str_contains($text, $name)) {
                        $funde[] = class_basename($seite).' '.parse_url($adresse, PHP_URL_QUERY).': '.$name;
                    }
                }
            }
        }
        $this->assertSame([], $funde);
        $this->assertGreaterThan(70, $geoeffnet);
    }

    private function finanzlisteBehaeltZeileUndBetragAberNichtDenNamen(): void
    {
        // Eine Person, die überwiesen hat; die Kasse sieht sie weiter
        Filament::setCurrentPanel('verwaltung');
        $this->anmelden(Rolle::Kasse);
        $zeilen = $this->zeilen(Livewire::test(Kontoumsatzliste::class));
        $zeile = $zeilen->first(fn ($z): bool => isset($this->gesperrt[(int) $z->getAttribute('gegenpartei_partner_id')]));
        $this->assertNotNull($zeile, 'Der Demo-Datensatz braucht einen Umsatz einer gesperrten Person');
        $name = $this->gesperrt[(int) $zeile->getAttribute('gegenpartei_partner_id')];
        Livewire::test(Kontoumsatzliste::class)->searchTable($name)->assertSee($name);

        $this->anmeldenOhneKasse();
        $liste = Livewire::test(Kontoumsatzliste::class)->assertSee(GesperrtePersonen::PLATZHALTER)->assertDontSee($name);
        $this->assertSame($zeilen->count(), $this->zeilen($liste)->count());
        // Die Suche verrät nicht, hinter welchem Platzhalter die Person steht
        $liste->searchTable($name)->assertCanNotSeeTableRecords([$zeile])->searchTable('');
        // … und die Adresse ?partner=… auch nicht
        $spender = (int) DB::table('spende')->whereIn('partner_id', array_keys($this->gesperrt))->value('partner_id');
        $this->assertGreaterThan(0, $spender);
        Livewire::test(Spendenliste::class)->assertSee(GesperrtePersonen::PLATZHALTER);
        Livewire::withQueryParams(['partner' => $spender])->test(Spendenliste::class)->assertDontSee($this->gesperrt[$spender])->assertCountTableRecords(0);
        Livewire::withQueryParams([]);

        $export = Livewire::test(Kontoumsatzliste::class)->mountAction(TestAction::make('listeExportieren')->table())->setActionData(['format' => 'csv'])->callMountedAction()->assertHasNoActionErrors();
        $csv = (string) base64_decode((string) ($export->effects['download']['content'] ?? ''), true);
        $this->assertStringContainsString(GesperrtePersonen::PLATZHALTER, $csv);
        foreach ($this->gesperrt as $n) {
            $this->assertStringNotContainsString($n, $csv);
        }
    }

    #[Test]
    public function der_zustand_der_komponente_bleibt_unveraendert(): void
    {
        $html = '<div wire:snapshot="{&quot;name&quot;:&quot;Jörg O&#039;Neil&quot;}" title="Jörg O&#039;Neil">J\\u00f6rg O\\u0027Neil</div>';
        $this->assertSame('<div wire:snapshot="{&quot;name&quot;:&quot;Jörg O&#039;Neil&quot;}" title="gesperrte Person">gesperrte Person</div>',
            GesperrteVerbergen::ersetzen($html, ["Jörg O'Neil"]));
    }

    /**
     * @param  Testable<Kontoumsatzliste>  $liste
     * @return Collection<int, Model>
     */
    private function zeilen(Testable $liste): Collection
    {
        $seite = $liste->instance();
        $this->assertInstanceOf(Kontoumsatzliste::class, $seite);

        return $seite->getFilteredTableQuery()?->get() ?? new Collection;
    }

    /** Ein Konto mit allen Rollen, die gesperrte Personen nicht sehen dürfen, damit sich möglichst jede Seite öffnet */
    private function anmeldenOhneKasse(): User
    {
        $konto = $this->anmelden(Rolle::Vorstand, Rolle::Schriftfuehrung, Rolle::Mitgliederverwaltung, Rolle::StellvVorsitz);
        foreach ([Rolle::Kassenpruefung, Rolle::Betriebspruefung] as $rolle) {
            $this->aktiveRolle($konto, $rolle, bis: '2030-01-01', bezug: '[2020-01-01,2030-01-01)');
        }
        $this->assertFalse(Verarbeitungssperren::sichtbar());

        return $konto;
    }

    /**
     * @param  class-string<Page>  $seite
     * @return list<string>
     */
    private function adressen(string $seite): array
    {
        foreach (self::AKTEN as $parameter => $tabelle) {
            if (property_exists($seite, $parameter)) {
                return array_values(array_map(fn (int $id): string => $seite::getUrl([$parameter => $id], panel: 'verwaltung'),
                    DB::table($tabelle)->orderBy('id')->limit(4)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()));
            }
        }

        return [$seite::getUrl(panel: 'verwaltung')];
    }
}
