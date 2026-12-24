<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Berichte;

use App\Berichte\Bericht;
use App\Berichte\Pruefzeitraum;
use App\Berichte\Steuerauswertung;
use App\Berichte\Vermoegensauswahl;
use App\Berichte\Vermoegensstatistik;
use App\Filament\Bereiche\Berichte;
use App\Filament\Dialogbreite;
use App\Partner\Darstellung;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/**
 * Reiter „Vermögen“ (Fachkonzept 16, 24.11.2026): Vermögensstatistik mit Mittelfluss als Sankey (Herkunft →
 * Sphäre → Verwendung), Wasserfall vom Anfangs- zum Endbestand (6.12.2026), Geldvermögen je Monatsende und den Zahlen
 * als Tabellen. Zeitraum (Geschäftsjahr oder frei) und
 * Filter (Sphäre, Projekt, Geldkonto, Gliederung, nur festgeschrieben, Schwelle für „Sonstige“) stehen in der Adresse,
 * damit sich eine Auswertung als Link weitergeben lässt. Ein Klick auf ein Band oder eine Zahl öffnet die Buchungen
 * dahinter (Prüfpfad, 10.14). Kassenprüfer sehen nur Zeiträume innerhalb ihres Prüfungszeitraums.
 */
final class Vermoegensseite extends Page
{
    use Berichtsknoepfe;

    protected static ?string $cluster = Berichte::class;

    protected static ?string $navigationLabel = 'Vermögen';

    protected static ?string $title = 'Vermögen';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'vermoegen';

    protected string $view = 'filament.seiten.berichte.vermoegen';

    #[Url]
    public ?string $von = null;

    #[Url]
    public ?string $bis = null;

    /** @var list<string> */
    #[Url]
    public array $sphaeren = [];

    /** @var list<int> */
    #[Url]
    public array $projekte = [];

    /** @var list<int> */
    #[Url]
    public array $konten = [];

    #[Url]
    public string $gliederung = Vermoegensauswahl::NACH_KATEGORIE;

    #[Url]
    public bool $fest = false;

    #[Url]
    public float $sonstige = 2.0;

    public static function canAccess(): bool
    {
        return Gate::allows(Recht::FinanzenSummenSehen->value);
    }

    /** @return list<\stdClass> erlaubte Geschäftsjahre, das jüngste zuerst */
    public function jahre(): array
    {
        return app(Pruefzeitraum::class)->geschaeftsjahre((int) Auth::id(), Recht::FinanzenSummenSehen, $this->heute());
    }

    /**
     * Die gültige Auswahl: ohne Zeitraum in der Adresse das jüngste erlaubte Geschäftsjahr (bis heute). Null, wenn die
     * Person kein Geschäftsjahr sehen darf oder der gewählte Zeitraum außerhalb ihres Prüfungszeitraums liegt.
     */
    public function auswahl(): ?Vermoegensauswahl
    {
        $jahr = Pruefzeitraum::vorgabe($this->jahre(), $this->heute());
        if ($jahr === null) {
            return null;
        }
        $von = $this->von ?? (string) $jahr->beginn;
        $bis = $this->bis ?? ($jahr->beginn <= $this->heute() ? min((string) $jahr->ende, $this->heute()) : (string) $jahr->ende);
        if ($von > $bis || ! $this->zeitraumErlaubt($von, $bis)) {
            return null;
        }

        return new Vermoegensauswahl($von, $bis,
            array_values(array_intersect(Steuerauswertung::SPHAEREN, array_map(strval(...), $this->sphaeren))),
            array_map(intval(...), $this->projekte),
            array_map(intval(...), $this->konten),
            $this->gliederung === Vermoegensauswahl::NACH_PROJEKT ? Vermoegensauswahl::NACH_PROJEKT : Vermoegensauswahl::NACH_KATEGORIE,
            $this->fest,
            max(0.0, min(20.0, $this->sonstige)));
    }

    /** Kassenprüfer: der ganze Zeitraum muss in einem ihrer Prüfungszeiträume liegen (Fachkonzept 4, I62) */
    private function zeitraumErlaubt(string $von, string $bis): bool
    {
        $zeitraeume = app(Pruefzeitraum::class)->zeitraeume((int) Auth::id(), Recht::FinanzenSummenSehen, $this->heute());
        if ($zeitraeume === null) {
            return true;
        }
        foreach ($zeitraeume as [$a, $b]) {
            if ($a <= $von && $bis < $b) {
                return true;
            }
        }

        return false;
    }

    protected function bericht(): Bericht
    {
        $auswahl = $this->auswahl();
        if ($auswahl === null) {
            throw new \DomainException('Für diesen Zeitraum gibt es keine Zahlen, die du sehen darfst.');
        }

        return app(Vermoegensstatistik::class)->bericht($auswahl);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $auswahl = $this->auswahl();

        return ['bericht' => $auswahl === null ? null : $this->bericht(), 'filter' => $auswahl === null ? [] : $this->filtertext($auswahl)];
    }

    /**
     * Die gesetzten Filter in Worten für die Zeile über dem Bericht.
     *
     * @return list<string>
     */
    private function filtertext(Vermoegensauswahl $a): array
    {
        $text = [];
        if ($a->sphaeren !== []) {
            $namen = DB::table('sphaere')->pluck('bezeichnung', 'schluessel')->all();
            $text[] = 'Sphäre: '.implode(', ', array_map(fn (string $s): string => (string) ($namen[$s] ?? $s), $a->sphaeren));
        }
        if ($a->projekte !== []) {
            $namen = self::projektauswahl();
            $text[] = 'Projekt: '.implode(', ', array_map(fn (int $p): string => $namen[$p] ?? 'Projekt '.$p, $a->projekte));
        }
        if ($a->geldkonten !== []) {
            $namen = self::kontenauswahl();
            $text[] = 'Konto: '.implode(', ', array_map(fn (int $k): string => $namen[$k] ?? 'Konto '.$k, $a->geldkonten));
        }
        $text[] = 'gegliedert nach '.($a->gliederung === Vermoegensauswahl::NACH_PROJEKT ? 'Projekt' : 'Kategorie');
        if ($a->nurFestgeschrieben) {
            $text[] = 'nur festgeschriebene Buchungen';
        }

        return $text;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('auswahl')
                ->label(fn (): string => ($a = $this->auswahl()) === null ? 'Zeitraum und Filter'
                    : Darstellung::datum($a->von).' – '.Darstellung::datum($a->bis))
                ->icon('heroicon-o-adjustments-horizontal')->color('gray')
                ->modalHeading('Zeitraum und Filter')->modalWidth(Dialogbreite::NORMAL)
                ->schema([
                    Grid::make(3)->schema([
                        Select::make('jahr')->label('Geschäftsjahr')->live()
                            ->options(fn (): array => array_column(array_map(fn (\stdClass $j): array => (array) $j, $this->jahre()), 'bezeichnung', 'id'))
                            ->erlaeuterung('Setzt Von und Bis auf das Geschäftsjahr. Danach lassen sich beide frei ändern, z. B. für ein Quartal.')
                            ->afterStateUpdated(function (mixed $state, Set $set): void {
                                foreach ($this->jahre() as $j) {
                                    if ((int) $j->id === (int) $state) {
                                        $set('von', $j->beginn);
                                        $set('bis', $j->ende);
                                    }
                                }
                            }),
                        DatePicker::make('von')->label('Von')->required(),
                        DatePicker::make('bis')->label('Bis')->required()->afterOrEqual('von'),
                    ]),
                    Grid::make(3)->schema([
                        Select::make('sphaeren')->label('Sphäre')->multiple()
                            ->options(fn (): array => DB::table('sphaere')->whereIn('schluessel', Steuerauswertung::SPHAEREN)
                                ->orderBy('reihenfolge')->pluck('bezeichnung', 'schluessel')->all())
                            ->erlaeuterung('Leer: alle vier Sphären. Mit Filter zeigt das Diagramm keinen Bestand, nur Fehlbetrag und Überschuss.'),
                        Select::make('projekte')->label('Projekt')->multiple()->searchable()->options(fn (): array => self::projektauswahl())
                            ->erlaeuterung('Leer: alle Buchungen, mit und ohne Projekt.'),
                        Select::make('konten')->label('Geldkonto')->multiple()->options(fn (): array => self::kontenauswahl())
                            ->erlaeuterung('Leer: alle Konten. Mit Auswahl zählen nur Buchungen mit einem Umsatz auf diesen Konten.'),
                    ]),
                    Grid::make(3)->schema([
                        Radio::make('gliederung')->label('Herkunft und Verwendung nach')->inline()
                            ->options([Vermoegensauswahl::NACH_KATEGORIE => 'Kategorie', Vermoegensauswahl::NACH_PROJEKT => 'Projekt']),
                        TextInput::make('sonstige')->label('„Sonstige“ unter')->numeric()->minValue(0)->maxValue(20)->step(0.5)->suffix('%')
                            ->erlaeuterung('Kleine Posten einer Seite stehen zusammen unter „Sonstige“, damit das Diagramm lesbar bleibt. 0 zeigt alle einzeln.'),
                        Checkbox::make('fest')->label('Nur festgeschriebene Buchungen')
                            ->erlaeuterung('Ohne Haken zählen auch erfasste, noch nicht festgeschriebene Buchungen; der Bericht sagt dann „vorläufig“.'),
                    ]),
                ])
                ->vorbelegen(function (): array {
                    $a = $this->auswahl();

                    return ['von' => $a?->von, 'bis' => $a?->bis, 'sphaeren' => $this->sphaeren, 'projekte' => $this->projekte,
                        'konten' => $this->konten, 'gliederung' => $this->gliederung, 'fest' => $this->fest, 'sonstige' => $this->sonstige];
                })
                ->modalSubmitActionLabel('Anzeigen')
                ->action(function (array $data): void {
                    $this->von = substr((string) $data['von'], 0, 10);
                    $this->bis = substr((string) $data['bis'], 0, 10);
                    $this->sphaeren = array_values(array_map(strval(...), (array) ($data['sphaeren'] ?? [])));
                    $this->projekte = array_values(array_map(intval(...), (array) ($data['projekte'] ?? [])));
                    $this->konten = array_values(array_map(intval(...), (array) ($data['konten'] ?? [])));
                    $this->gliederung = (string) ($data['gliederung'] ?? Vermoegensauswahl::NACH_KATEGORIE);
                    $this->fest = (bool) ($data['fest'] ?? false);
                    $this->sonstige = (float) ($data['sonstige'] ?? 2.0);
                }),
            $this->ausgabeKnoepfe(Recht::FinanzenSummenSehen)->hidden(fn (): bool => $this->auswahl() === null),
        ];
    }

    /** @return array<int, string> Projekte mit jüngster Bezeichnung und „ohne Projekt“ (0) */
    private static function projektauswahl(): array
    {
        return [0 => 'ohne Projekt'] + collect(DB::select(
            'select distinct on (projekt_id) projekt_id as id, bezeichnung
               from projekt_zustand order by projekt_id, upper(gueltig) desc nulls first',
        ))->sortBy('bezeichnung')->mapWithKeys(fn (\stdClass $p): array => [(int) $p->id => (string) $p->bezeichnung])->all();
    }

    /** @return array<int, string> Geldkonten mit jüngster Bezeichnung */
    private static function kontenauswahl(): array
    {
        return collect(DB::select(
            'select distinct on (geldkonto_id) geldkonto_id as id, bezeichnung
               from geldkonto_zustand order by geldkonto_id, upper(gueltig) desc nulls first',
        ))->sortBy('bezeichnung')->mapWithKeys(fn (\stdClass $k): array => [(int) $k->id => (string) $k->bezeichnung])->all();
    }
}
