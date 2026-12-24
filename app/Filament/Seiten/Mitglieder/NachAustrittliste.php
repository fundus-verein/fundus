<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Beitraege\NachAustritt;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Mitglieder;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Tabelle\Spalte;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * Reiter „Nach Austritt“ (Fachkonzept 7.4, Prüfliste umgekehrt): beendete Mitgliedschaften, deren
 * Beitragsvereinbarung oder Beitragsmandat weiterläuft. Je Fall ein Vorschlag (Vereinbarung ab
 * dem Austritt beenden, Mandat widerrufen); die Kasse bzw. Mitgliederverwaltung entscheidet.
 * Die Regeln stehen in App\Beitraege\NachAustritt.
 */
final class NachAustrittliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = Mitglieder::class;

    protected static ?string $navigationLabel = 'Nach Austritt';

    protected static ?string $title = 'Nach Austritt noch aktiv';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'nach-austritt';

    protected static array $rechte = [Recht::MitgliederSehen];

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(NachAustritt::class)->faelle())->keyBy(fn (array $f): string => $f['art'].'-'.$f['id']))
            ->description('Die Mitgliedschaft ist beendet, aber eine Beitragsvereinbarung oder ein Beitragsmandat läuft weiter. Ein Beitragslauf erhebt nach dem Austritt nichts mehr; die Liste hält die Daten sauber.')
            ->emptyStateHeading('Nach Austritten läuft nichts mehr weiter')
            ->columns([
                Spalte::mitgliedsnummer(),
                Spalte::partner('name', 'Name'),
                Spalte::datum('beendet_ab', 'beendet ab'),
                Spalte::text('text', 'läuft weiter'),
            ])
            ->recordActions([
                Action::make('beenden')->label('Vereinbarung beenden')->icon('heroicon-o-stop')->link()
                    ->visible(fn (array $record): bool => $record['art'] === 'vereinbarung')
                    ->recht(Recht::MitgliedAendern)
                    ->requiresConfirmation()
                    ->modalDescription(fn (array $record): string => 'Die Vereinbarung gilt dann nur bis zum Tag vor dem Austritt ('.Anzeige::datum($record['beendet_ab']).'). Der Verlauf bleibt erhalten.')
                    ->schema([TextInput::make('kommentar')->label('Kommentar (optional)')])
                    ->modalSubmitActionLabel('Beenden')
                    ->action(function (array $data, array $record): void {
                        $kommentar = filled($data['kommentar'] ?? null) ? (string) $data['kommentar'] : null;
                        $this->speichern(fn () => app(NachAustritt::class)->vereinbarungBeenden((int) $record['id'], $kommentar), 'Vereinbarung beendet');
                    }),
                Action::make('widerrufen')->label('Mandat widerrufen')->icon('heroicon-o-no-symbol')->link()->color('danger')
                    ->visible(fn (array $record): bool => $record['art'] === 'mandat')
                    ->recht(Recht::BankverbindungMitgliedAendern)
                    ->modalDescription(fn (array $record): string => 'Ab dem Austritt ('.Anzeige::datum($record['beendet_ab']).') zieht kein Lauf mehr mit diesem Mandat ein. Wird es für etwas anderes gebraucht (z. B. eine Spende), hier nicht widerrufen.')
                    ->schema([Begruendungsfeld::grund()->default('Mitgliedschaft beendet, Mandat nicht mehr benötigt')])
                    ->modalSubmitActionLabel('Widerrufen')
                    ->action(function (array $data, array $record): void {
                        $this->speichern(fn () => app(NachAustritt::class)->mandatWiderrufen((int) $record['id'], (string) $data['grund']), 'Mandat widerrufen');
                    }),
            ])
            // Nach dem Austrittsstichtag (Schuljahresende) viele gleiche Fälle auf einmal (8.12.2026)
            ->toolbarActions([
                Sammelaktion::jeZeile('alleBeenden', 'Vereinbarungen beenden', ['Vereinbarung', 'Vereinbarungen'], 'beendet', fn (array $z, array $data) => $z['art'] !== 'vereinbarung'
                    ? Sammelaktion::ueberspringen('keine Vereinbarung')
                    : app(NachAustritt::class)->vereinbarungBeenden((int) $z['id'], filled($data['kommentar'] ?? null) ? (string) $data['kommentar'] : null))
                    ->icon('heroicon-o-stop')->recht(Recht::MitgliedAendern)
                    ->modalDescription('Jede markierte Vereinbarung gilt dann nur bis zum Tag vor dem jeweiligen Austritt. Der Verlauf bleibt erhalten.')
                    ->schema([TextInput::make('kommentar')->label('Kommentar (optional)')])
                    ->modalSubmitActionLabel('Beenden'),
                Sammelaktion::jeZeile('alleWiderrufen', 'Mandate widerrufen …', ['Mandat', 'Mandate'], 'widerrufen', fn (array $z, array $data) => $z['art'] !== 'mandat'
                    ? Sammelaktion::ueberspringen('kein Mandat')
                    : app(NachAustritt::class)->mandatWiderrufen((int) $z['id'], (string) $data['grund']))
                    ->icon('heroicon-o-no-symbol')->color('danger')->recht(Recht::BankverbindungMitgliedAendern)
                    ->modalDescription('Ab dem jeweiligen Austritt zieht kein Lauf mehr mit diesen Mandaten ein. Mandate, die für etwas anderes gebraucht werden (z. B. eine Spende), nicht markieren.')
                    ->schema([Begruendungsfeld::grund()->default('Mitgliedschaft beendet, Mandat nicht mehr benötigt')])
                    ->modalSubmitActionLabel('Widerrufen'),
            ]));
    }
}
