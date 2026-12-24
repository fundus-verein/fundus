<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Filament\Bereiche\Verwaltung;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Blaettern;
use App\Filament\Tabelle\Spalte;
use App\Models\Protokolleintrag;
use App\Protokoll\Protokollanzeige;
use App\Protokoll\Protokollsuche;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * Reiter „Änderungsprotokoll“ (Fachkonzept 5.3 und 17.5, Backlog 3 Teil C): wer hat wann was geändert, mit
 * altem und neuem Wert. Nur lesen; geschrieben wird das Protokoll vom Datenbank-Trigger (E-05).
 *
 * Wer das Recht „Änderungs- und Zugriffsprotokoll sehen“ hat, sieht hier auch alte Werte, die in der
 * Fachtabelle längst überschrieben sind (TOMs). Geheimnisse (Kennwort-Hash, Anmeldegeheimnis, IBAN
 * verschlüsselt) zeigt Protokollanzeige nie. „Kette prüfen“ rechnet die Hash-Kette nach (G12) und
 * ist dazu ein Knopf, weil die Prüfung das ganze Protokoll liest.
 */
final class Aenderungsprotokoll extends Listenseite
{
    use Blaettern;

    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Änderungen';

    protected static ?string $title = 'Änderungsprotokoll';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'aenderungsprotokoll';

    protected static array $rechte = [Recht::ProtokollSehen];

    public function getSubheading(): string
    {
        return 'Jede Änderung an Stammdaten, Beiträgen und Einstellungen, mit Benutzer und altem und neuem Wert. Das Protokoll lässt sich nicht ändern.';
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('ketteBruefen')->label('Kette prüfen')->icon('heroicon-o-shield-check')->color('gray')->recht(Recht::ProtokollSehen)
                ->requiresConfirmation()
                ->modalHeading('Hash-Kette prüfen')
                ->modalDescription('Rechnet die Kette über alle Einträge nach. Das kann bei vielen Einträgen einen Moment dauern.')
                ->modalSubmitActionLabel('Prüfen')
                ->action(function (): void {
                    $p = DB::selectOne('select erste_abweichung, eintraege, letzter_hash from protokoll_pruefen()');
                    if ($p->erste_abweichung === null) {
                        Notification::make()->success()->title('Kette in Ordnung')
                            ->body("{$p->eintraege} Einträge, lückenlos und unverändert. Prüfwert: ".substr((string) $p->letzter_hash, 0, 16).'…')->send();
                    } else {
                        Notification::make()->danger()->persistent()->title('Die Kette ist nicht in Ordnung')
                            ->body("Die erste Abweichung ist bei Eintrag {$p->erste_abweichung} von {$p->eintraege}. Bitte sofort Vorsitz und Kassenprüfung informieren.")->send();
                    }
                }),
        ];
    }

    /**
     * Der Text der Änderung ist berechnet und lässt sich nicht in der Datenbank filtern
     *
     * @return list<string>
     */
    protected function ohneSpaltenfilter(): array
    {
        return ['aenderung'];
    }

    /** Einträge zu gesperrten Personen nimmt schon die Abfrage heraus; übrige Texte nennen „gesperrte Person“ (Art. 18) */
    protected function zeileFaelltWegBei(): array
    {
        return [];
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            // Benutzername per Join, damit Filtern und Sortieren in der Datenbank laufen (das Protokoll wird groß)
            ->query(app(Protokollsuche::class)->ohneGesperrte(Protokolleintrag::query()
                ->leftJoin('users', 'users.id', '=', 'aenderungsprotokoll.benutzer_id')
                ->select('aenderungsprotokoll.*', 'users.name as benutzer_name')))
            ->defaultSort('lfd_nr', 'desc')
            ->defaultPaginationPageOption(50)
            ->recordAction('ansehen')
            ->columns([
                TextColumn::make('lfd_nr')->label('Nr.')->sortable(),
                // Zweizeilig, damit das Protokoll auf 1280 px passt (24.11.2026)
                ...Spalte::zweizeilig(
                    TextColumn::make('zeitpunkt')->label('Wann')->dateTime('d.m.Y H:i:s')->sortable(),
                    Spalte::kurz('benutzer_name', 'Wer')->placeholder('System')->sortable(),
                ),
                ...Spalte::zweizeilig(
                    // Fachlich gedeutet („SEPA-Mandat eingetragen ab …“, „… beendet zum …“), sortiert nach Tabelle (8.12.2026)
                    Spalte::kurz('tabelle', 'Was')->formatStateUsing(fn (Protokolleintrag $record): string => Protokollanzeige::was($record))
                        ->tooltip(fn (Protokolleintrag $record): string => Protokollanzeige::was($record))->sortable(),
                    Spalte::kurz('datensatz', 'Zeile'),
                ),
                ...Spalte::zweizeilig(
                    Spalte::status('aktion', 'Aktion')
                        ->formatStateUsing(fn (string $state): string => Protokollanzeige::aktion($state))
                        ->color(fn (string $state): string => $state === 'DELETE' ? 'danger' : ($state === 'INSERT' ? 'success' : 'gray')),
                    Spalte::kurz('aenderungsart', 'Art'),
                ),
                ...Spalte::zweizeilig(
                    Spalte::kurz('aenderung', 'Änderung', '24rem')
                        ->state(fn (Protokolleintrag $record): string => Protokollanzeige::kurz($record, 2))
                        ->tooltip(fn (Protokolleintrag $record): ?string => Protokollanzeige::kurz($record, 12) ?: null),
                    Spalte::kurz('quelle', 'Quelle'),
                ),
                TextColumn::make('kommentar')->label('Grund')->placeholder('–')->limit(30)->toggleable(isToggledHiddenByDefault: true)
                    ->tooltip(fn (Protokolleintrag $record): ?string => filled($record->kommentar) && mb_strlen($record->kommentar) > 30 ? $record->kommentar : null),
            ])
            ->recordActions([
                $this->mitBlaettern(Action::make('ansehen')->label('Ansehen')->icon('heroicon-o-eye')->color('gray')->iconButton()->tooltip('Ansehen')
                    ->modalHeading(fn (Protokolleintrag $record): string => 'Eintrag '.$record->lfd_nr.': '.Protokollanzeige::was($record))
                    ->modalContent(fn (Protokolleintrag $record) => view('filament.teile.protokolleintrag', ['eintrag' => $record->loadMissing('benutzer')]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Schließen')),
            ]));
    }
}
