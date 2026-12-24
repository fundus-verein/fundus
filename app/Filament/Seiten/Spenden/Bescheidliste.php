<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Spenden;

use App\Filament\Bereiche\Spenden;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Protokoll\Erfassung;
use App\Spenden\Bescheide;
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

/** Reiter „Bescheide“ im Menü Einstellungen (Fachkonzept 9.2, I39). */
final class Bescheidliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = Spenden::class;

    protected static ?string $navigationLabel = 'Bescheide';

    protected static ?string $title = 'Bescheide des Finanzamts';

    protected static ?int $navigationSort = 9;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'bescheide';

    protected static array $rechte = [Recht::KassenbuchEinzelnSehen];

    protected function getHeaderActions(): array
    {
        return [Action::make('erfassen')->label('Bescheid erfassen')->icon('heroicon-o-plus')->recht(Recht::BankverbindungVereinAendern)
            ->modalDescription('Ein Bescheid lässt sich danach nicht mehr ändern; ein neuer Bescheid ist ein neuer Eintrag.')
            ->modalSubmitActionLabel('Endgültig erfassen')->endgueltig()
            ->schema([
                Select::make('art')->label('Art')->required()->options(Bescheide::ARTEN)->live(),
                TextInput::make('finanzamt')->label('Finanzamt')->required()->maxLength(100)->placeholder('z. B. Mannheim-Stadt'),
                TextInput::make('steuernummer')->label('Steuernummer')->required()->maxLength(40),
                DatePicker::make('vom')->label('Bescheid vom')->required()->maxDate(now()->toDateString()),
                TextInput::make('veranlagung')->label('Letzter Veranlagungszeitraum')->maxLength(40)->placeholder('z. B. 2025 oder 2023 bis 2025')
                    ->visible(fn (Get $get): bool => $get('art') !== 'feststellung_60a')->required(fn (Get $get): bool => $get('art') === 'freistellung')
                    ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                        if (filled($value) && ! Bescheide::istVeranlagung((string) $value, $get('vom'))) {
                            $fail(Bescheide::VERANLAGUNG_FALSCH);
                        }
                    }),
                Textarea::make('zwecke')->label('Begünstigte Zwecke (Wortlaut des Bescheids)')->required()->rows(2),
                DatePicker::make('anzeige')->label('Maschinelles Verfahren angezeigt am (optional)')->maxDate(now()->toDateString()),
            ])
            ->action(fn (array $data) => $this->speichern(fn () => app(Bescheide::class)->erfassen((string) $data['art'], (string) $data['finanzamt'], (string) $data['steuernummer'], (string) $data['vom'], $data['veranlagung'] ?? null, (string) $data['zwecke'], $data['anzeige'] ?? null)))];
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Bescheide::class)->liste())->mapWithKeys(fn (\stdClass $b): array => [(string) $b->id => ['stand' => $b->gueltig_bis >= now()->toDateString() ? 'gültig' : 'zu alt'] + (array) $b]))
            ->columns([
                TextColumn::make('art')->label('Art')->formatStateUsing(fn (string $state): string => Bescheide::ARTEN[$state]),
                TextColumn::make('finanzamt')->label('Finanzamt'),
                TextColumn::make('steuernummer')->label('Steuernummer'),
                Spalte::datum('bescheid_vom', 'Vom'),
                Spalte::datum('gueltig_bis', 'Für Bestätigungen bis'),
                // Ab wann Bestätigungen maschinell erstellt werden dürfen (R 10b.1 EStR); bisher nur gespeichert (Abgleich „Daten ohne Anzeige“)
                Spalte::datum('anzeige_am', 'Maschinell angezeigt')
                    ->erlaeuterung('Tag, an dem der Verein dem Finanzamt das maschinelle Verfahren angezeigt hat. Ab dann erstellt Fundus Bestätigungen ohne Unterschrift, wenn das in der Einrichtung eingeschaltet ist.'),
                Spalte::kurz('zwecke', 'Zwecke'),
                Spalte::status('stand', 'Stand')->color(fn (string $state): string => $state === 'gültig' ? 'success' : 'danger')
                    ->erlaeuterung(fn (array $record): ?string => Erfassung::vermerk('Erfasst', $record['angelegt_von'], $record['angelegt_am'])),
            ])
            ->emptyStateHeading('Noch kein Bescheid erfasst'));
    }
}
