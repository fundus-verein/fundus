<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Auswahlfeld;
use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Vorstand\GeboreneStimmberechtigte;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * Reiter „Stimmrecht der MV“: Wer hat in der Mitgliederversammlung eine Stimme, ohne Mitglied zu sein?
 * (Fachkonzept 14.1, I71.) Beim Beispielverein die Schulleitung und ihre Stellvertretung.
 * Die Teilnehmerliste der Versammlung übernimmt diese Liste mit den stimmberechtigten Mitgliedern.
 */
final class Stimmberechtigtenliste extends Listenseite
{
    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static ?string $navigationLabel = 'Stimmrecht der MV';

    protected static ?string $title = 'Geborene Stimmberechtigte der Mitgliederversammlung';

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'stimmrecht-mv';

    protected static array $rechte = [Recht::BeschluesseSehen, Recht::GremienPflegen];

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(GeboreneStimmberechtigte::class)->am(now()->toDateString()))
                ->mapWithKeys(fn (\stdClass $z): array => [(string) $z->id => (array) $z]))
            ->columns([
                TextColumn::make('funktion')->label('Funktion'),
                Spalte::partner('name', 'Person'),
                Spalte::janein('ist_mitglied', 'Mitglied')
                    ->tooltip('Wer zugleich Mitglied ist, hat trotzdem nur eine Stimme.'),
                Spalte::datum('ab', 'Seit'),
                TextColumn::make('bezug')->label('Grundlage')->placeholder('–'),
            ])
            ->recordActions([
                $this->beendenAktion(fn (array $record, string $ab, ?string $kommentar) => app(GeboreneStimmberechtigte::class)->beenden((int) $record['id'], $ab, $kommentar),
                    fn (array $record): string => "{$record['name']} hat nach diesem Tag kein Stimmrecht mehr als {$record['funktion']}.")
                    ->recht(Recht::GremienPflegen),
            ])
            ->headerActions([
                Action::make('besetzen')->label('Funktion besetzen')->icon('heroicon-o-plus')
                    ->recht(Recht::GremienPflegen)
                    ->modalSubmitActionLabel('Eintragen')
                    ->schema([
                        TextInput::make('funktion')->label('Funktion')->required()->maxLength(100)->placeholder('z. B. Schulleitung'),
                        Auswahlfeld::partner('partner_id', 'Person')->required(),
                        Gueltigkeitsfelder::ab('Stimmrecht ab'),
                        TextInput::make('bezug')->label('Grundlage')->maxLength(200)->placeholder('z. B. Satzung § 12 Abs. 2'),
                    ])
                    ->vorbelegen(['ab' => now()->toDateString(), 'bezug' => 'Satzung § 12 Abs. 2'])
                    ->action(fn (array $data) => $this->speichern(fn () => app(GeboreneStimmberechtigte::class)
                        ->besetzen($data['funktion'], (int) $data['partner_id'], $data['ab'], $data['bezug'] ?? null))),
            ])
            ->emptyStateHeading('Keine geborenen Stimmberechtigten')
            ->emptyStateDescription('Nur nötig, wenn die Satzung Funktionen ohne Mitgliedschaft ein Stimmrecht gibt, z. B. der Schulleitung.'));
    }
}
