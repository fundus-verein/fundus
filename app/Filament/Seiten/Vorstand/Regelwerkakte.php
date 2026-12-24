<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Auswahlfeld;
use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Concerns\ZeigtDokument;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Protokoll\Erfassung;
use App\Regelwerke\Regelwerke;
use App\Vorstand\Beschluesse;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/** Fassungen eines Regelwerks (Fachkonzept 12.5). */
final class Regelwerkakte extends Listenseite
{
    use ZeigtDokument;

    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'regelwerke/akte';

    #[Locked]
    #[Url]
    public ?int $regelwerk = null;

    public static function canAccess(): bool
    {
        return Regelwerkliste::canAccess();
    }

    public function mount(): void
    {
        abort_if($this->regelwerk === null || DB::table('regelwerk')->where('id', $this->regelwerk)->doesntExist(), 404);
    }

    public function getTitle(): string
    {
        return (string) DB::table('regelwerk')->where('id', $this->regelwerk)->value('bezeichnung');
    }

    public function table(Table $table): Table
    {
        $dienst = fn (): Regelwerke => app(Regelwerke::class);

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect($dienst()->fassungen((int) $this->regelwerk, now()->toDateString()))->mapWithKeys(fn (\stdClass $f): array => [(string) $f->id => (array) $f]))
            ->columns([
                TextColumn::make('nummer')->label('Fassung')
                    ->erlaeuterung(fn (array $record): ?string => Erfassung::vermerk('Angelegt', $record['angelegt_von'], $record['angelegt_am'])),
                Spalte::status('stand', 'Stand')->formatStateUsing(fn (string $state): string => Regelwerke::STAND[$state] ?? $state)
                    ->color(fn (string $state): string => ['in_kraft' => 'success', 'beschlossen' => 'info', 'entwurf' => 'warning'][$state] ?? 'gray'),
                Spalte::datum('wirksam_ab', 'Wirksam ab'),
                TextColumn::make('beschluss')->label('Beschluss')->placeholder('–')->state(fn (array $record): ?string => $record['beschluss'] ?? $record['beschluss_hinweis']),
                Spalte::datum('beschlossen_am', 'Beschlossen am'),
                Spalte::datum('eingetragen_am', 'Eingetragen am')
                    // Wer die Eintragung ins Vereinsregister vermerkt hat (Abgleich „Daten ohne Anzeige“)
                    ->erlaeuterung(fn (array $record): ?string => $record['eingetragen_am'] === null ? null : Erfassung::vermerk('Vermerkt', $record['eingetragen_von'], null)),
                Spalte::text('aenderungen', 'Änderungen'),
            ])
            ->recordActions([
                Action::make('wortlaut')->label('Wortlaut')->icon('heroicon-o-document-text')->iconButton()
                    // Im Fundus-Betrachter statt roh im neuen Tab (4.12.2026, B1)
                    ->action(fn (array $record) => $this->dokumentZeigen((int) $record['dokument_id'], false)),
                // Gegenüberstellung mit der vorigen Fassung (12.5, Anlage der MV-Einladung 14.1)
                Action::make('gegenueberstellen')->label('Gegenüberstellung mit der vorigen Fassung')->icon('heroicon-o-arrows-right-left')->iconButton()
                    ->visible(fn (array $record): bool => $record['vorige_id'] !== null)
                    ->url(fn (array $record): string => Regelwerkgegenueberstellung::getUrl(['alt' => $record['vorige_id'], 'neu' => $record['id']]), true),
                Action::make('beschliessen')->label('Beschlossen …')->icon('heroicon-o-check-badge')->iconButton()->color('success')->recht(Recht::GremienPflegen)
                    ->visible(fn (array $record): bool => $record['stand'] === 'entwurf')
                    ->modalDescription('Danach ist die Fassung fest. Sie gilt von selbst ab dem Datum; die Satzung frühestens mit der Eintragung ins Vereinsregister.')
                    ->schema(fn (array $record): array => [
                        DatePicker::make('gilt_ab')->label('Gilt ab')->required(),
                        Select::make('beschluss')->label('Beschluss')->searchable()->live()->options(fn (): array => app(Beschluesse::class)->auswahl())->required((int) $record['nummer'] !== 1),
                        TextInput::make('hinweis')->label('Beschluss vor Fundus')->maxLength(200)->visible(fn (Get $get): bool => (int) $record['nummer'] === 1 && blank($get('beschluss')))
                            ->erlaeuterung('Nur bei der ersten Fassung, z. B. „Gründungsversammlung, Protokoll TOP 3“.'),
                        DatePicker::make('beschlossen_am')->label('Beschlossen am')->visible(fn (Get $get): bool => (int) $record['nummer'] === 1 && blank($get('beschluss'))),
                    ])
                    ->modalSubmitActionLabel('Festschreiben')
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->beschliessen((int) $record['id'], substr((string) $data['gilt_ab'], 0, 10),
                        filled($data['beschluss'] ?? null) ? (int) $data['beschluss'] : null, $data['hinweis'] ?? null, filled($data['beschlossen_am'] ?? null) ? substr((string) $data['beschlossen_am'], 0, 10) : null))),
                Action::make('eintragen')->label('Eingetragen …')->modalSubmitActionLabel('Als eingetragen vermerken')->icon('heroicon-o-building-library')->iconButton()->recht(Recht::GremienPflegen)
                    ->visible(fn (array $record): bool => $record['art'] === 'satzung' && $record['gilt_ab'] !== null && $record['eingetragen_am'] === null)
                    ->schema([DatePicker::make('am')->label('Eingetragen am')->required()->maxDate(now())])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->eintragen((int) $record['id'], substr((string) $data['am'], 0, 10)))),
                Action::make('parameter')->label('Parameter verknüpfen …')->icon('heroicon-o-adjustments-horizontal')->iconButton()->recht(Recht::GremienPflegen)
                    ->visible(fn (array $record): bool => $record['stand'] !== 'entwurf')
                    ->schema([
                        Select::make('schluessel')->label('Vereinsparameter')->required()->searchable()->options(fn (): array => DB::table('parameter_definition')->orderBy('bezeichnung')->pluck('bezeichnung', 'schluessel')->all()),
                        TextInput::make('fundstelle')->label('Fundstelle')->required()->maxLength(100)->placeholder('z. B. § 5 Abs. 2'),
                    ])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->parameterPruefen((int) $record['id'], (string) $data['schluessel'], (string) $data['fundstelle']))),
            ])
            ->headerActions([
                Action::make('zurueck')->label('Alle Regelwerke')->icon('heroicon-o-arrow-left')->color('gray')->url(Regelwerkliste::getUrl()),
                Action::make('fassung')->label('Neue Fassung')->icon('heroicon-o-plus')->recht(Recht::GremienPflegen)
                    ->modalDescription('Der Wortlaut ist ein PDF aus dem Archiv (Post & Dokumente › Ablage, Dokumente ablegen).')
                    ->schema([
                        Auswahlfeld::dokument('dokument', 'Wortlaut (PDF)')->required(),
                        Textarea::make('aenderungen')->label('Änderungen gegenüber der vorigen Fassung')->rows(4)->maxLength(5000),
                    ])
                    ->modalSubmitActionLabel('Anlegen')
                    ->action(fn (array $data) => $this->speichern(fn () => $dienst()->fassung((int) $this->regelwerk, (int) $data['dokument'], $data['aenderungen'] ?? null))),
            ])
            ->emptyStateHeading('Noch keine Fassung'));
    }
}
