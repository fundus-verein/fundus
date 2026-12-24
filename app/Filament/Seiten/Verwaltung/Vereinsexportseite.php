<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Ablage\Exportanforderungen;
use App\Filament\Bereiche\Verwaltung;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/** Reiter „Vereins-Export“ (Fachkonzept 18.4 a). Ohne zweite Person, mit Protokolleintrag (25.11.2026). */
final class Vereinsexportseite extends Listenseite
{
    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Vereins-Export';

    protected static ?string $title = 'Vereins-Export';

    protected static ?int $navigationSort = 9;

    protected static ?string $slug = 'vereins-export';

    protected static array $rechte = [Recht::KomplettExport];

    public function getSubheading(): string
    {
        return 'Alle Daten des Vereins in offenen Formaten, als ZIP mit Kennwort. Jede Anforderung und jeder Download wird protokolliert.';
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('anfordern')->label('Export anfordern')->icon('heroicon-o-archive-box-arrow-down')->recht(Recht::KomplettExport)
            ->modalDescription('Das Archiv enthält personenbezogene Daten und Bankdaten im Klartext. Fundus speichert das Kennwort nicht; ohne Kennwort lässt es sich nicht öffnen.')
            ->schema([
                CheckboxList::make('bereiche')->label('Bereiche (leer = alle)')->columns(2)->options(fn (): array => app(Exportanforderungen::class)->bereichsauswahl()),
                CheckboxList::make('jahre')->label('Geschäftsjahre (leer = alle)')->columns(3)->options(fn (): array => app(Exportanforderungen::class)->jahresauswahl())
                    ->erlaeuterung('Grenzt Kassenbuch-Dateien und Dokumente ein. Die Tabellen enthalten immer alle Zeitstände.'),
                Toggle::make('dokumente')->label('Mit Dokumenten und Belegen'),
                TextInput::make('zweck')->label('Zweck')->required()->maxLength(200),
                TextInput::make('kennwort')->label('Kennwort des Archivs')->password()->revealable()->required()->minLength(Exportanforderungen::KENNWORT_ZEICHEN)->autocomplete('new-password'),
                TextInput::make('kennwort_wiederholt')->label('Kennwort wiederholen')->password()->revealable()->required()->same('kennwort')->dehydrated(false)->autocomplete('new-password'),
            ])
            ->action(function (array $data): void {
                if ($this->regelnBeachten(fn () => app(Exportanforderungen::class)->anfordern((int) auth()->id(), array_values($data['bereiche'] ?? []), array_values($data['jahre'] ?? []),
                    (bool) ($data['dokumente'] ?? false), (string) $data['zweck'], (string) $data['kennwort']))) {
                    Notification::make()->success()->title('Der Export wird im Hintergrund gebaut')->body('Sobald er fertig ist, steht er hier zum Herunterladen.')->send();
                    $this->flushCachedTableRecords();
                }
            })];
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->poll('10s')
            ->records(fn (): Collection => collect(app(Exportanforderungen::class)->liste())->mapWithKeys(fn (\stdClass $a): array => [(string) $a->id => [
                'auswahl' => Exportanforderungen::auswahl(self::texte((string) $a->bereiche), self::texte((string) $a->jahre), (bool) $a->mit_dokumenten),
                'stand' => ['laeuft' => 'wird gebaut', 'fertig' => 'bereit', 'fehlgeschlagen' => 'fehlgeschlagen', 'abgelaufen' => 'abgelaufen'][$a->status],
            ] + (array) $a]))
            ->columns([
                Spalte::zeitpunkt('angefordert_am', 'Angefordert'),
                TextColumn::make('wer')->label('Von'),
                Spalte::text('auswahl', 'Auswahl'),
                Spalte::kurz('zweck', 'Zweck'),
                Spalte::status('stand', 'Stand')->color(fn (string $state): string => match ($state) {
                    'bereit' => 'success', 'fehlgeschlagen' => 'danger', 'wird gebaut' => 'warning', default => 'gray',
                }),
                Spalte::zeitpunkt('gueltig_bis', 'Ladbar bis'),
                TextColumn::make('geladen')->label('Geladen'),
            ])
            ->recordActions([
                Action::make('laden')->label('Herunterladen')->icon('heroicon-o-arrow-down-tray')->link()->recht(Recht::KomplettExport)
                    ->visible(fn (array $record): bool => $record['status'] === 'fertig' && (int) $record['angefordert_von'] === (int) auth()->id())
                    ->url(fn (array $record): string => route('filament.verwaltung.vereinsexport.laden', ['id' => $record['id']])),
            ])
            ->emptyStateHeading('Noch kein Export angefordert'));
    }

    /** @return list<string> */
    private static function texte(string $json): array
    {
        return array_values(array_filter((array) json_decode($json, true), is_string(...)));
    }
}
