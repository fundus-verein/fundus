<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Mitglieder;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Portal\EigeneMitgliedschaft;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/** Anträge auf Namensänderung aus dem Portal (Fachkonzept 15.2). Nicht in der Reiterleiste; man kommt über die Arbeitsliste hierher. */
final class Namensantragsliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = Mitglieder::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Namensänderungen aus dem Portal';

    protected static ?string $slug = 'namensantraege';

    protected static array $rechte = [Recht::MitgliedAendern];

    public function table(Table $table): Table
    {
        $dienst = fn (): EigeneMitgliedschaft => app(EigeneMitgliedschaft::class);

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect($dienst()->offeneNamensantraege())
                ->mapWithKeys(fn (\stdClass $a): array => [(string) $a->id => ['neu' => $a->vorname.' '.$a->nachname] + (array) $a]))
            ->columns([
                Spalte::datum('eingegangen_am', 'Eingang'),
                Spalte::partner('bisher', 'Bisher'),
                TextColumn::make('neu')->label('Neu'),
                Spalte::datum('gilt_ab', 'Gilt ab'),
                Spalte::text('begruendung', 'Grund'),
            ])
            ->recordActions([
                Action::make('uebernehmen')->label('Übernehmen')->icon('heroicon-o-check')->link()->recht(Recht::MitgliedAendern)->requiresConfirmation()->modalDescription(fn (array $record): string => 'Ab dem beantragten Tag gilt überall der neue Name „'.$record['neu'].'“; der bisherige bleibt im Verlauf.')
                    ->action(fn (array $record) => $this->speichern(fn () => $dienst()->nameUebernehmen((int) $record['id'], (int) auth()->id()))),
                Action::make('ablehnen')->label('Ablehnen …')->icon('heroicon-o-x-mark')->link()->color('danger')->recht(Recht::MitgliedAendern)
                    ->schema([Begruendungsfeld::grund()])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->nameAblehnen((int) $record['id'], (int) auth()->id(), (string) $data['grund']))),
            ])
            ->emptyStateHeading('Keine offenen Anträge'));
    }
}
