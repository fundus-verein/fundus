<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Berichte;

use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Berichte;
use App\Filament\Listenseite;
use App\Haushalt\Haushaltsplaene;
use App\Kassenbuch\Betrag;
use App\Projekte\Projekte;
use App\Protokoll\Erfassung;
use App\Support\Anzeige;
use App\Vorstand\Beschluesse;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/** Haushaltsplan mit Plan-Ist-Vergleich (Fachkonzept 10.12, 10.14). */
final class Haushaltsplanseite extends Listenseite
{
    protected static ?string $cluster = Berichte::class;

    protected static ?string $title = 'Haushaltsplan';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'haushaltsplan';

    #[Url]
    public ?int $jahr = null;

    #[Url]
    public ?int $version = null;

    /** @var array{0: mixed}|null Geschäftsjahr ohne Auswahl, einmal je Anfrage gelesen */
    private ?array $jahrVorgabe = null;

    /** @var array<int, list<\stdClass>> Geschäftsjahr => Versionen des Plans, je Anfrage */
    private array $versionen = [];

    public static function canAccess(): bool
    {
        return Gate::allows(Recht::FinanzenSummenSehen->value) && app(Haushaltsplaene::class)->eingeschaltet();
    }

    public function getSubheading(): string
    {
        $jahr = $this->jahrId();
        if ($jahr === null) {
            return 'Es gibt noch kein Geschäftsjahr.';
        }
        $plan = $this->plan();
        $zeilen = $this->zeilen();
        $summe = fn (string $s): string => Anzeige::euro(Betrag::euro((int) array_sum(array_column($zeilen, $s))));
        $stand = $plan === null ? 'noch kein Plan' : 'Version '.$plan->version.', '.self::stand($plan);
        // Wer den Beschluss eingetragen hat (Abgleich „Daten ohne Anzeige“)
        if ($plan !== null && $plan->status !== 'entwurf' && ($plan->beschlossen_am ?? null) !== null) {
            $stand .= ', eingetragen '.Erfassung::vermerk('', $plan->beschlossen_von ?? null, $plan->beschlossen_am);
        }

        return DB::table('geschaeftsjahr')->where('id', $jahr)->value('bezeichnung').' · '.$stand
            .' · Einnahmen Plan '.$summe('plan_einnahmen').', Ist '.$summe('ist_einnahmen').' · Ausgaben Plan '.$summe('plan_ausgaben').', Ist '.$summe('ist_ausgaben');
    }

    public function table(Table $table): Table
    {
        $euro = fn (string $feld, string $titel): TextColumn => TextColumn::make($feld)->label($titel)->alignEnd()->formatStateUsing(fn (int $state): string => $state === 0 ? '–' : Anzeige::euro(Betrag::euro($state)));

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect($this->zeilen())->values()->mapWithKeys(fn (array $z, int $i): array => [(string) ($z['id'] ?? 'o'.$i) => $z]))
            ->paginated(false)
            ->columns([
                TextColumn::make('bezeichnung')->label('Kategorie und Projekt')->wrap()->weight('medium')
                    ->description(fn (array $record): ?string => implode(' · ', array_filter([$record['foerdervolumen'] ? 'Fördervolumen' : null, $record['bemerkung']])) ?: null),
                $euro('plan_einnahmen', 'Einnahmen Plan'),
                $euro('ist_einnahmen', 'Ist'),
                $euro('vorjahr_einnahmen', 'Vorjahr'),
                $euro('plan_ausgaben', 'Ausgaben Plan'),
                $euro('ist_ausgaben', 'Ist')->color(fn (array $record): ?string => $record['ueberschritten'] ? 'danger' : null)
                    ->tooltip(fn (array $record): ?string => $record['ueberschritten'] ? 'Ansatz überschritten' : null),
                $euro('vorjahr_ausgaben', 'Vorjahr'),
            ])
            ->recordActions([
                Action::make('aendern')->label('Ändern')->icon('heroicon-o-pencil')->iconButton()->recht(Recht::KassenbuchBuchen)
                    ->visible(fn (): bool => $this->istEntwurf())
                    ->schema(fn (): array => $this->felder())
                    ->vorbelegen(fn (array $record): array => ['kategorie' => $record['kategorie'], 'projekt' => $record['projekt'], 'einnahmen' => self::eingabe($record['plan_einnahmen']), 'ausgaben' => self::eingabe($record['plan_ausgaben']),
                        'foerdervolumen' => $record['foerdervolumen'], 'bemerkung' => $record['bemerkung']])
                    ->action(fn (array $data, array $record) => $this->ansatz($data, $record['id'] === null ? null : (int) $record['id'])),
                Action::make('loeschen')->label('Löschen')->icon('heroicon-o-trash')->iconButton()->color('danger')->recht(Recht::KassenbuchBuchen)
                    ->visible(fn (array $record): bool => $record['id'] !== null && $this->istEntwurf())->requiresConfirmation()->modalDescription('Der Planansatz verschwindet aus dem Entwurf, mit Einnahmen, Ausgaben und Bemerkung. Gebuchtes bleibt unverändert.')
                    ->action(fn (array $record) => $this->speichern(fn () => app(Haushaltsplaene::class)->ansatzLoeschen((int) $record['id']))),
            ])
            ->headerActions([
                Action::make('auswahl')->label('Jahr und Version')->modalSubmitActionLabel('Anzeigen')->icon('heroicon-o-calendar')->color('gray')
                    ->schema([
                        Select::make('jahr')->label('Geschäftsjahr')->required()->live()->options(fn (): array => DB::table('geschaeftsjahr')->orderByRaw('lower(zeitraum) desc')->pluck('bezeichnung', 'id')->all()),
                        Select::make('version')->label('Version')->placeholder('geltende, sonst Entwurf')
                            ->options(fn (Get $get): array => collect(app(Haushaltsplaene::class)->versionen((int) $get('jahr')))->mapWithKeys(fn (\stdClass $v): array => [(int) $v->id => 'Version '.$v->version.', '.self::stand($v)])->all()),
                    ])
                    ->vorbelegen(fn (): array => ['jahr' => $this->jahrId(), 'version' => $this->version])
                    ->action(function (array $data): void {
                        $this->jahr = (int) $data['jahr'];
                        $this->version = filled($data['version'] ?? null) ? (int) $data['version'] : null;
                        $this->flushCachedTableRecords();
                    }),
                Action::make('entwurf')->label(fn (): string => collect($this->versionen())->contains('status', 'beschlossen') ? 'Nachtrag entwerfen' : 'Plan entwerfen')->icon('heroicon-o-document-plus')->recht(Recht::KassenbuchBuchen)
                    ->visible(fn (): bool => $this->jahrId() !== null && collect($this->versionen())->where('status', 'entwurf')->isEmpty())
                    ->requiresConfirmation()->modalDescription('Der Entwurf übernimmt die geltende Version. Beim ersten Plan schlägt Fundus das Ist des Vorjahres je Kategorie vor.')
                    ->action(fn () => $this->speichern(function (): void {
                        $this->version = app(Haushaltsplaene::class)->entwurf((int) $this->jahrId());
                    })),
                Action::make('ansatz')->label('Ansatz hinzufügen')->icon('heroicon-o-plus')->recht(Recht::KassenbuchBuchen)
                    ->visible(fn (): bool => $this->istEntwurf())->schema(fn (): array => $this->felder())->modalSubmitActionLabel('Hinzufügen')
                    ->action(fn (array $data) => $this->ansatz($data, null)),
                Action::make('beschliessen')->label('Beschlossen …')->icon('heroicon-o-check-badge')->color('success')->recht(Recht::GremienPflegen)
                    ->visible(fn (): bool => $this->istEntwurf())
                    ->modalDescription('Der Plan ist danach fest; die bisher geltende Version ist ersetzt und bleibt sichtbar.')
                    ->schema([Select::make('beschluss')->label('Beschluss')->required()->searchable()->options(fn (): array => app(Beschluesse::class)->auswahl())])
                    ->endgueltig()->modalSubmitActionLabel('Festschreiben')
                    ->action(fn (array $data) => $this->speichern(fn () => app(Haushaltsplaene::class)->beschliessen((int) $this->plan()?->id, (int) $data['beschluss']))),
                Action::make('verwerfen')->label('Entwurf verwerfen …')->icon('heroicon-o-x-mark')->color('gray')->recht(Recht::KassenbuchBuchen)
                    ->visible(fn (): bool => $this->istEntwurf())
                    ->endgueltig()->schema([Begruendungsfeld::grund()])
                    ->action(fn (array $data) => $this->speichern(function () use ($data): void {
                        app(Haushaltsplaene::class)->verwerfen((int) $this->plan()?->id, (string) $data['grund']);
                        $this->version = null;
                    })),
            ])
            ->emptyStateHeading('Noch kein Haushaltsplan')
            ->emptyStateDescription('Ohne Plan funktioniert alles andere unverändert.'));
    }

    /** @return list<Grid> */
    private function felder(): array
    {
        $betrag = fn (string $name, string $label): TextInput => TextInput::make($name)->label($label)->required()->default('0,00')->regex('/^\d{1,9}([.,]\d{1,2})?$/')->validationMessages(['regex' => 'Bitte einen Betrag wie 1250,00 angeben.']);

        return [Grid::make(2)->schema([
            Select::make('kategorie')->label('Kategorie')->searchable()->options(fn (): array => app(Haushaltsplaene::class)->kategorien(now()->toDateString())),
            Select::make('projekt')->label('Projekt (optional)')->searchable()->options(fn (): array => app(Projekte::class)->auswahl()),
            $betrag('einnahmen', 'Einnahmen in €'),
            $betrag('ausgaben', 'Ausgaben in €'),
            Toggle::make('foerdervolumen')->label('Ausgaben sind das Fördervolumen für Anträge')->erlaeuterung('Nur ein Ansatz je Plan. Gilt der Plan, rechnet die Antragsverwaltung damit statt mit dem Vereinsparameter.'),
            TextInput::make('bemerkung')->label('Bemerkung')->maxLength(200),
        ])];
    }

    /** @param  array<string, mixed>  $data */
    private function ansatz(array $data, ?int $id): void
    {
        $zahl = fn (mixed $w): string => str_replace(',', '.', (string) $w);
        $this->speichern(fn () => app(Haushaltsplaene::class)->ansatz((int) $this->plan()?->id, $id, filled($data['kategorie'] ?? null) ? (int) $data['kategorie'] : null, filled($data['projekt'] ?? null) ? (int) $data['projekt'] : null,
            $zahl($data['einnahmen']), $zahl($data['ausgaben']), (bool) ($data['foerdervolumen'] ?? false), $data['bemerkung'] ?? null));
    }

    private static function eingabe(int $cent): string
    {
        return number_format($cent / 100, 2, ',', '');
    }

    private static function stand(\stdClass $plan): string
    {
        return match ($plan->status) {
            'beschlossen' => 'beschlossen ('.$plan->nummer.')',
            'ersetzt' => 'ersetzt ('.$plan->nummer.')',
            'verworfen' => 'verworfen',
            default => 'Entwurf',
        };
    }

    private function jahrId(): ?int
    {
        // Ohne Auswahl das Geschäftsjahr von heute, sonst das jüngste
        if ($this->jahr !== null) {
            return $this->jahr;
        }
        $this->jahrVorgabe ??= [DB::scalar('select id from geschaeftsjahr order by (zeitraum @> ?::date) desc, lower(zeitraum) desc limit 1', [now()->toDateString()])];

        return $this->jahrVorgabe[0] === null ? null : (int) $this->jahrVorgabe[0];
    }

    /** @return list<\stdClass> Versionen des gewählten Jahres; Knöpfe, Kopf und Zeilen fragen gut 15-mal danach */
    private function versionen(): array
    {
        $jahr = $this->jahrId();

        return $jahr === null ? [] : $this->versionen[$jahr] ??= app(Haushaltsplaene::class)->versionen($jahr);
    }

    /** Wie überall speichern und danach auch die Versionen neu lesen */
    protected function speichern(callable $schritt, ?string $erfolg = 'Gespeichert'): bool
    {
        $this->versionen = [];
        $ok = parent::speichern($schritt, $erfolg);
        $this->versionen = [];

        return $ok;
    }

    private function plan(): ?\stdClass
    {
        $versionen = collect($this->versionen());

        return $versionen->firstWhere('id', $this->version) ?? $versionen->firstWhere('status', 'beschlossen') ?? $versionen->firstWhere('status', 'entwurf');
    }

    private function istEntwurf(): bool
    {
        return $this->plan()?->status === 'entwurf';
    }

    /** @return list<array<string, mixed>> */
    private function zeilen(): array
    {
        $plan = $this->plan();

        return $this->jahrId() === null ? [] : app(Haushaltsplaene::class)->vergleich($this->jahrId(), $plan === null ? null : (int) $plan->id);
    }
}
