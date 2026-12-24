<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Regelwerke\Regelwerke;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/** Satzung, Ordnungen und Richtlinien (Fachkonzept 12.5). */
final class Regelwerkliste extends Listenseite
{
    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static ?string $title = 'Regelwerke';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'regelwerke';

    protected static array $rechte = [Recht::BeschluesseSehen, Recht::GremienPflegen];

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Regelwerke::class)->liste(now()->toDateString()))->mapWithKeys(fn (\stdClass $r): array => [(string) $r->id => (array) $r]))
            ->recordUrl(fn (array $record): string => Regelwerkakte::getUrl(['regelwerk' => $record['id']]))
            ->columns([
                TextColumn::make('bezeichnung')->label('Regelwerk')->weight('medium'),
                TextColumn::make('organ')->label('Beschließt')->formatStateUsing(fn (string $state): string => Regelwerke::ORGANE[$state] ?? $state),
                TextColumn::make('nummer')->label('Geltende Fassung')->placeholder('noch keine')->formatStateUsing(fn (int $state): string => 'Fassung '.$state),
                Spalte::datum('gilt_seit', 'Gilt seit'),
                Spalte::datum('naechste_ab', 'Nächste ab'),
                IconColumn::make('oeffentlich')->label('Öffentlich')->boolean(),
            ])
            ->recordActions([
                Action::make('aendern')->label('Ändern')->icon('heroicon-o-pencil')->iconButton()->recht(Recht::GremienPflegen)
                    ->schema(self::felder(false))
                    ->vorbelegen(fn (array $record): array => ['bezeichnung' => $record['bezeichnung'], 'organ' => $record['organ'], 'oeffentlich' => (bool) $record['oeffentlich']])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Regelwerke::class)->aendern((int) $record['id'], $data['bezeichnung'], $data['organ'], (bool) ($data['oeffentlich'] ?? false)))),
            ])
            ->headerActions([
                Action::make('parameter')->label('Parameter prüfen')->icon('heroicon-o-clipboard-document-check')->color('warning')->url(Regelwerkparameterliste::getUrl())
                    ->visible(fn (): bool => app(Regelwerke::class)->parameterZuPruefen(now()->toDateString()) !== []),
                Action::make('anlegen')->label('Regelwerk anlegen')->icon('heroicon-o-plus')->recht(Recht::GremienPflegen)
                    ->schema(self::felder(true))->modalSubmitActionLabel('Anlegen')
                    ->action(fn (array $data) => $this->speichern(fn () => app(Regelwerke::class)->anlegen($data['art'], $data['bezeichnung'], $data['organ'], (bool) ($data['oeffentlich'] ?? false)))),
            ])
            ->emptyStateHeading('Noch kein Regelwerk')
            ->emptyStateDescription('Zum Beispiel Satzung, Beitragsordnung und Förderrichtlinie, jeweils mit Wortlaut und Beschluss.'));
    }

    /** @return list<Grid> */
    private static function felder(bool $neu): array
    {
        return [Grid::make(2)->schema([
            ...($neu ? [Select::make('art')->label('Art')->required()->options(Regelwerke::neueArten())] : []),
            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
            Select::make('organ')->label('Beschließt')->required()->options(Regelwerke::ORGANE),
            Toggle::make('oeffentlich')->label('Öffentlich')->erlaeuterung('Erscheint mit der geltenden Fassung auf den öffentlichen Seiten und im Portal.'),
        ])];
    }
}
