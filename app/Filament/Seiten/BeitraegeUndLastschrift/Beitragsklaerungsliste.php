<?php

declare(strict_types=1);

namespace App\Filament\Seiten\BeitraegeUndLastschrift;

use App\Beitraege\Beitragskorrekturen;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Kassenbuch\Betrag;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Reiter „Beitrag geändert“ (Fachkonzept 7.6): Klärungsfälle aus rückwirkenden Änderungen. Je
 * Mitglied und Beitragsjahr der neu berechnete Beitrag, der erhobene und die Differenz; die Kasse
 * entscheidet Nachforderung, Erstattung oder Verzicht mit Begründung. Abgeschlossene Geschäftsjahre
 * zeigt nur der Filter „Beitragsjahre“ (22.12.2026). Die Regeln stehen in
 * App\Beitraege\Beitragskorrekturen.
 */
final class Beitragsklaerungsliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = BeitraegeUndLastschrift::class;

    protected static ?string $navigationLabel = 'Beitrag geändert';

    protected static ?string $title = 'Beitrag rückwirkend geändert';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'beitrag-geaendert';

    public static function canAccess(): bool
    {
        // Namen und Beträge aller Mitglieder: nur für die Kasse (wie der Beitragslauf)
        return Gate::allows(Recht::MitgliederSehen->value) && Gate::allows(Recht::FinanzenSummenSehen->value);
    }

    public function table(Table $table): Table
    {
        $recht = Recht::KassenbuchBuchen;

        return $this->mitSpaltenfiltern($table
            ->records(fn (array $filters): Collection => collect(app(Beitragskorrekturen::class)->faelle(($filters['jahre']['value'] ?? 'offen') === 'alle'))
                ->keyBy(fn (array $f): string => $f['beitragsart_id'].'-'.$f['beitragsjahr'].'-'.$f['mitgliedschaft_id']))
            ->description('Mit den heutigen Daten gerechnet, ergibt sich für diese Mitglieder ein anderer Beitrag, als erhoben ist, etwa nach einer rückwirkenden Befreiung oder einem nachgetragenen Eintritt. Bestehende Forderungen bleiben unverändert; die Entscheidung ergänzt eine Nachforderung oder eine Gutschrift.')
            ->emptyStateHeading('Erhobene Beiträge passen zu den heutigen Daten')
            ->filters([
                SelectFilter::make('jahre')->label('Beitragsjahre')->default('offen')->selectablePlaceholder(false)
                    ->options(['offen' => 'Nur offene Geschäftsjahre', 'alle' => 'Auch abgeschlossene Geschäftsjahre']),
            ])
            ->columns([
                Spalte::mitgliedsnummer(),
                Spalte::partner('name', 'Name'),
                TextColumn::make('beitragsjahr')->label('Jahr')
                    ->description(fn (array $record): string => $record['beitragsart']),
                Spalte::geld('ist', 'erhoben'),
                Spalte::geld('soll', 'neu berechnet'),
                TextColumn::make('differenz')->label('Differenz')->alignEnd()->weight('bold')
                    ->color(fn (string $state): string => Betrag::cent($state) > 0 ? 'warning' : 'info')
                    ->formatStateUsing(fn (string $state): string => (Betrag::cent($state) > 0 ? '+' : '').Anzeige::euro($state)),
                Spalte::text('hinweis', 'Hinweis'),
            ])
            ->recordActions([
                Action::make('entscheiden')->label('Entscheiden')->icon('heroicon-o-scale')->link()
                    ->recht($recht)
                    ->modalHeading(fn (array $record): string => 'Beitrag '.$record['beitragsjahr'].': '.($record['name'] ?? 'Mitglied'))
                    ->modalDescription(fn (array $record): string => 'Erhoben '.Anzeige::euro($record['ist'])
                        .', neu berechnet '.Anzeige::euro($record['soll']).'.')
                    ->schema(fn (array $record): array => [
                        Radio::make('entscheidung')->label('Entscheidung')->required()
                            ->options(Betrag::cent($record['differenz']) > 0
                                ? ['nachforderung' => 'Nachforderung über '.Anzeige::euro($record['differenz']), 'verzicht' => 'Verzicht, es bleibt beim erhobenen Betrag']
                                : ['erstattung' => 'Erstattung über '.Anzeige::euro(ltrim($record['differenz'], '-')).' (Gutschrift auf Offenes)', 'verzicht' => 'Verzicht, es bleibt beim erhobenen Betrag'])
                            ->default(Betrag::cent($record['differenz']) > 0 ? 'nachforderung' : 'erstattung'),
                        Begruendungsfeld::korrektur(null, 'grund'),
                    ])
                    ->modalSubmitActionLabel('Entscheiden')
                    ->action(function (array $data, array $record): void {
                        if ($this->regelnBeachten(fn () => app(Beitragskorrekturen::class)->entscheiden((int) Auth::id(), $record['mitgliedschaft_id'],
                            $record['beitragsart_id'], $record['beitragsjahr'], (string) $data['entscheidung'], (string) $data['grund'], $record['differenz']))) {
                            Notification::make()->success()->title(Beitragskorrekturen::ENTSCHEIDUNGEN[(string) $data['entscheidung']].' vermerkt')->send();
                            $this->resetTable();
                        }
                    }),
            ]));
    }
}
