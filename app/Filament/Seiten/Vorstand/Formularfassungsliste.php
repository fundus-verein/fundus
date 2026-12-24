<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Concerns\ZeigtPdf;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Markdownfeld;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Protokoll\Erfassung;
use App\Regelwerke\Formularfassungen;
use App\Regelwerke\Papiervorlagen;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** Fassungen der Texte öffentlicher Formulare (Fachkonzept 12.5, I59, I61). */
final class Formularfassungsliste extends Listenseite
{
    use ZeigtPdf;
    use ZeigtZaehler;

    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $title = 'Formularfassungen';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'formularfassungen';

    protected static array $rechte = [Recht::GremienPflegen, Recht::KassenbuchBuchen, Recht::DatenschutzanfrageBearbeiten];

    public function table(Table $table): Table
    {
        $dienst = fn (): Formularfassungen => app(Formularfassungen::class);

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect($dienst()->liste(now()->toDateString()))->mapWithKeys(fn (\stdClass $f): array => [(string) $f->id => (array) $f]))
            ->columns([
                TextColumn::make('art')->label('Formular')->formatStateUsing(fn (string $state): string => Formularfassungen::ARTEN[$state] ?? $state),
                TextColumn::make('nummer')->label('Fassung'),
                Spalte::status('stand', 'Stand')->color(fn (string $state): string => $state === 'gilt' ? 'success' : ($state === 'ersetzt' ? 'gray' : 'warning'))
                    // Vier Augen sichtbar: wer angelegt, wer freigegeben, wer als zweite Person bestätigt hat (Abgleich „Daten ohne Anzeige“)
                    ->erlaeuterung(fn (array $record): string => implode("\n", array_filter([
                        Erfassung::vermerk('Angelegt', $record['angelegt_von'], $record['angelegt_am']),
                        $record['freigegeben_am'] === null ? null : Erfassung::vermerk('Freigegeben', $record['freigegeben_von'], $record['freigegeben_am']),
                        $record['zweite_am'] === null ? null : Erfassung::vermerk('Zweite Freigabe', $record['zweite_von'], $record['zweite_am']),
                    ]))),
                Spalte::text('einleitung', 'Einleitung'),
                Spalte::text('erklaerung', 'Erklärung'),
                Spalte::text('grundlagen', 'Beruht auf'),
            ])
            ->recordActions([
                Action::make('freigeben')->label('Freigeben …')->icon('heroicon-o-check')->link()->recht(Recht::GremienPflegen)
                    ->visible(fn (array $record): bool => $record['freigegeben_am'] === null)
                    ->modalDescription('Danach ist die Fassung fest; jede Änderung ist eine neue Fassung.')
                    ->schema([DatePicker::make('gilt_ab')->label('Gilt ab')->required()->minDate(now()->toDateString())])->vorbelegen(['gilt_ab' => now()->toDateString()])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->freigeben((int) $record['id'], substr((string) $data['gilt_ab'], 0, 10)))),
                Action::make('zweite')->label('Zweite Freigabe')->modalSubmitActionLabel('Freigeben')->icon('heroicon-o-check-badge')->link()->requiresConfirmation()->modalDescription('Mit der zweiten Freigabe geht die Fassung ab ihrem Datum online.')
                    ->disabled(fn (): bool => ! Gate::allows(Recht::KassenbuchBuchen->value) && ! Gate::allows(Recht::DatenschutzanfrageBearbeiten->value))->tooltip('Kasse oder Datenschutz, eine andere Person')
                    ->visible(fn (array $record): bool => in_array($record['art'], Formularfassungen::ZWEITE_PERSON, true) && $record['freigegeben_am'] !== null && $record['zweite_am'] === null)
                    ->action(fn (array $record) => $this->speichern(fn () => $dienst()->zweiteFreigabe((int) $record['id']))),
            ])
            ->headerActions([
                Action::make('papier')->label('Papiervorlage')->icon('heroicon-o-printer')->color('gray')
                    ->modalDescription('Formular zum Ausdrucken in der geltenden Fassung. Der QR-Code führt zum Online-Formular oder ins Portal, wenn es geöffnet ist.')
                    ->schema([Select::make('art')->label('Formular')->required()->options(Papiervorlagen::ARTEN)])
                    ->modalSubmitActionLabel('PDF anzeigen')
                    ->action(function (array $data): void {
                        $pdf = null;
                        if ($this->regelnBeachten(function () use (&$pdf, $data): void {
                            $pdf = app(Papiervorlagen::class)->pdf((string) $data['art'], now()->toDateString());
                        }) && is_string($pdf)) {
                            $titel = Papiervorlagen::ARTEN[(string) $data['art']];
                            $this->pdfZeigen($pdf, $titel, Str::slug($titel, language: 'de').'.pdf');
                        }
                    }),
                Action::make('anlegen')->label('Neue Fassung')->icon('heroicon-o-plus')->recht(Recht::GremienPflegen)
                    ->schema([
                        Select::make('art')->label('Formular')->required()->options(Formularfassungen::ARTEN),
                        Markdownfeld::make('einleitung')->label('Einleitung')->rows(4)->maxLength(5000)->erlaeuterung('Steht über dem Formular. Ohne Einleitung bleibt der Text der Software.'),
                        Textarea::make('erklaerung')->label('Erklärung zum Bestätigen')->rows(3)->maxLength(2000)->erlaeuterung('Pflicht-Häkchen über „Absenden“. Der Wortlaut wird mit dem Eingang gespeichert.'),
                        Select::make('grundlagen')->label('Beruht auf')->multiple()->options(fn (): array => DB::table('regelwerk_fassung as f')->join('regelwerk as r', 'r.id', '=', 'f.regelwerk_id')->whereNotNull('f.gilt_ab')->orderBy('r.bezeichnung')->orderByDesc('f.nummer')
                            ->get(['f.id', 'r.bezeichnung', 'f.nummer'])->mapWithKeys(fn (\stdClass $f): array => [(int) $f->id => $f->bezeichnung.' Fassung '.$f->nummer])->all()),
                    ])
                    ->modalSubmitActionLabel('Anlegen')
                    ->action(fn (array $data) => $this->speichern(fn () => $dienst()->anlegen((string) $data['art'], $data['einleitung'] ?? null, $data['erklaerung'] ?? null, array_values(array_map(intval(...), $data['grundlagen'] ?? []))))),
            ])
            ->emptyStateHeading('Noch keine eigene Fassung')
            ->emptyStateDescription('Solange gelten die Texte der Software.'));
    }
}
