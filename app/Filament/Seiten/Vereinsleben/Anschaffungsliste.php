<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vereinsleben;

use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Vereinsleben;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Querverweise;
use App\Filament\Tabelle\Spalte;
use App\Inventar\Anschaffungsvorschlaege;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Reiter „Anschaffungen“ im Bereich Vereinsleben (Fachkonzept 10.15): Buchungen der
 * Anschaffungskategorien ab der Aufnahme-Wertgrenze, die noch nicht im Inventar stehen.
 *
 * Die Liste zeigt Buchungen, darum braucht sie zusätzlich „Kassenbuch einzeln sehen“; aufnehmen
 * darf, wer „Inventar pflegen“ hat. Nur lesend auf das Kassenbuch. „Aufnehmen“ öffnet die Aufnahme im Reiter Inventar mit den
 * Angaben der Buchung; „Kein Inventar“ hält mit Grund fest, warum nicht (z. B. Geschenk an die Schule).
 */
final class Anschaffungsliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = Vereinsleben::class;

    protected static ?string $navigationLabel = 'Anschaffungen';

    protected static ?string $title = 'Anschaffungen ohne Inventar';

    protected static ?int $navigationSort = 21;

    protected static ?string $slug = 'inventar/anschaffungen';

    public static function canAccess(): bool
    {
        return Gate::allows(Recht::KassenbuchEinzelnSehen->value) && Inventarliste::canAccess();
    }

    public function getSubheading(): string
    {
        return 'Vorschläge aus dem Kassenbuch: Kategorien und Wertgrenze laut Einstellungen „Inventar“ (Verwaltung › Einrichtung).';
    }

    public function table(Table $table): Table
    {
        $pflegen = Recht::InventarPflegen;

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Anschaffungsvorschlaege::class)->offen())
                ->mapWithKeys(fn (\stdClass $v): array => [(string) $v->buchung_id => (array) $v]))
            ->paginated(false)
            ->columns([
                Spalte::datum('buchungsdatum', 'Datum'),
                TextColumn::make('buchung_id')->label('Buchung')->formatStateUsing(fn (int|string $state): string => 'Nr. '.$state)
                    ->url(fn (array $record): ?string => Querverweise::buchung((int) $record['buchung_id'])),
                TextColumn::make('buchungstext')->label('Text')->limit(50),
                TextColumn::make('kategorie')->label('Kategorie'),
                TextColumn::make('betrag')->label('Betrag')->alignEnd()
                    ->formatStateUsing(fn (string $state): string => Anzeige::euro($state)),
            ])
            ->recordActions([
                Action::make('aufnehmen')->label('Aufnehmen')->icon('heroicon-o-plus')->button()
                    ->recht($pflegen)
                    ->url(fn (array $record): string => Inventarliste::getUrl(['tableAction' => 'aufnehmen', 'tableActionArguments' => [
                        'buchung' => $record['buchung_id'], 'datum' => $record['buchungsdatum'], 'betrag' => $record['betrag'], 'text' => $record['buchungstext'],
                    ]])),
                Action::make('keinInventar')->label('Kein Inventar …')->modalSubmitActionLabel('Als kein Inventar vermerken')->icon('heroicon-o-x-mark')->link()->color('gray')
                    ->recht($pflegen)
                    ->modalDescription('Zum Beispiel, weil der Gegenstand der Schule geschenkt wurde (Sachförderung) oder ein Verbrauchsgut ist. '
                        .'Die Buchung verschwindet dann von dieser Liste; der Grund steht im Änderungsprotokoll.')
                    ->schema([Begruendungsfeld::korrektur(null)])
                    ->action(function (array $data, array $record): void {
                        $this->speichern(fn () => app(Anschaffungsvorschlaege::class)->keinInventar((int) $record['buchung_id'], (string) $data['begruendung']), 'Vermerkt');
                    }),
            ])
            ->emptyStateHeading('Keine offenen Anschaffungen')
            ->emptyStateDescription('Alle Anschaffungen ab der Wertgrenze stehen im Inventar oder sind als „kein Inventar“ vermerkt.'));
    }
}
