<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vereinsleben;

use App\Filament\Auswahlfeld;
use App\Filament\Bereiche\Vereinsleben;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Formulare\Anfrageformulare;
use App\Formulare\Formulareingaenge;
use App\Gruppen\Gruppen;
use App\Models\Veranstaltung;
use App\Models\VeranstaltungAnmeldung;
use App\Veranstaltungen\Anmeldestatus;
use App\Veranstaltungen\Anmeldungen;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Url;

/**
 * Anmeldungen zu einer Veranstaltung (Fachkonzept 14.2): anmelden, abmelden, von der Warteliste
 * nachrücken und am Tag die Teilnahme abhaken. Kein eigener Reiter; geöffnet aus der
 * Veranstaltungsliste. Anmeldungen über Portal und öffentlichen Link kommen mit Kapitel 15.
 */
final class Anmeldeliste extends Listenseite
{
    protected static ?string $cluster = Vereinsleben::class;

    protected static ?string $title = 'Anmeldungen';

    protected static ?string $slug = 'veranstaltungen/anmeldungen';

    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public ?int $veranstaltung = null;

    public static function canAccess(): bool
    {
        return Veranstaltungsliste::canAccess();
    }

    public function getTitle(): string
    {
        return 'Anmeldungen: '.$this->veranstaltung()->bezeichnung;
    }

    public function getSubheading(): string
    {
        $v = $this->veranstaltung();
        $teile = [Veranstaltungsliste::zeitraum($v->beginn, $v->ende)];
        if ($v->ort !== null) {
            $teile[] = $v->ort;
        }
        if ($v->gruppe_id !== null) {
            // Wer gemeint ist, am Tag der Veranstaltung (auch bei regelbasierten Gruppen)
            $teile[] = 'für die Gruppe „'.$v->gruppe.'“ ('.count(app(Gruppen::class)->mitgliederAm($v->gruppe_id, substr($v->beginn, 0, 10))).' Personen)';
        }
        if (! $v->anmeldung_erforderlich) {
            $teile[] = 'keine Anmeldung vorgesehen';
        } else {
            $teile[] = $v->belegt.' Personen angemeldet'.($v->teilnehmergrenze !== null ? ' von '.$v->teilnehmergrenze : '');
            if ($v->warteliste > 0) {
                $teile[] = $v->warteliste.' auf der Warteliste';
            }
        }
        if ($v->abgesagt) {
            $teile[] = 'abgesagt: '.$v->absagegrund;
        }

        return implode(' · ', $teile);
    }

    public function table(Table $table): Table
    {
        $id = (int) $this->veranstaltung;

        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => VeranstaltungAnmeldung::zurVeranstaltung($id))
            ->defaultSort('angemeldet_am')
            ->columns([
                Spalte::partner('name', 'Name')->searchable()->sortable(),
                TextColumn::make('ort')->label('Ort')->placeholder('–')->limit(24)->toggleable(),
                TextColumn::make('personen')->label('Pers.')->alignEnd()->sortable(),
                Spalte::status('status', 'Status', Anmeldestatus::class),
                Spalte::zeitpunkt('angemeldet_am', 'Angemeldet')->sortable(),
                Spalte::zeitpunkt('zeitpunkt', 'Letzte Änderung')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('bemerkung')->label('Bemerkung')->placeholder('–')->limit(30),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')
                    ->options(['aktiv' => 'angemeldet oder Warteliste', ...collect(Anmeldestatus::cases())->mapWithKeys(fn (Anmeldestatus $s): array => [$s->value => $s->bezeichnung()])->all()])
                    ->default('aktiv')
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'aktiv' => $query->whereIn('status', ['angemeldet', 'warteliste', 'teilgenommen']),
                        default => $query->where('status', $data['value']),
                    }),
            ])
            ->recordActions([
                Action::make('teilgenommen')->label('Da')->icon('heroicon-o-check')->iconButton()->color('success')->tooltip('Teilnahme abhaken')
                    ->visible(fn (VeranstaltungAnmeldung $record): bool => $record->status === Anmeldestatus::Angemeldet->value)
                    ->action(fn (VeranstaltungAnmeldung $record) => $this->speichern(fn () => app(Anmeldungen::class)->teilgenommen($record->id))),
                Action::make('nachruecken')->label('Nachrücken')->modalSubmitActionLabel('Nachrücken lassen')->icon('heroicon-o-arrow-up-circle')->iconButton()->tooltip('Von der Warteliste nachrücken')
                    ->visible(fn (VeranstaltungAnmeldung $record): bool => $record->status === Anmeldestatus::Warteliste->value)
                    ->requiresConfirmation()->modalDescription('Bitte die Person selbst benachrichtigen; Fundus verschickt noch keine E-Mails.')
                    ->action(fn (VeranstaltungAnmeldung $record) => $this->speichern(fn () => app(Anmeldungen::class)->nachruecken($record->id), 'Nachgerückt')),
                Action::make('abmelden')->label('Abmelden')->icon('heroicon-o-user-minus')->iconButton()->color('danger')->tooltip('Abmelden')
                    ->visible(fn (VeranstaltungAnmeldung $record): bool => in_array($record->status, [Anmeldestatus::Angemeldet->value, Anmeldestatus::Warteliste->value], true))
                    ->schema([Textarea::make('bemerkung')->label('Bemerkung (optional)')->rows(2)])
                    ->modalSubmitActionLabel('Abmelden')
                    ->action(fn (array $data, VeranstaltungAnmeldung $record) => $this->speichern(
                        fn () => app(Anmeldungen::class)->abmelden($record->id, $data['bemerkung'] ?? null), 'Abgemeldet',
                    )),
            ])
            ->toolbarActions([
                BulkAction::make('alleDa')->label('Teilnahme abhaken')->icon('heroicon-o-check')->recht(Recht::VeranstaltungenPlanen)
                    ->action(function (Collection $records): void {
                        $this->speichern(function () use ($records): void {
                            foreach ($records as $record) {
                                if ($record instanceof VeranstaltungAnmeldung && $record->status === Anmeldestatus::Angemeldet->value) {
                                    app(Anmeldungen::class)->teilgenommen($record->id);
                                }
                            }
                        });
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->headerActions([
                Action::make('zurueck')->label('Alle Veranstaltungen')->icon('heroicon-o-arrow-left')->color('gray')
                    ->url(Veranstaltungsliste::getUrl()),
                Action::make('drucken')->label('Liste drucken')->icon('heroicon-o-printer')->color('gray')
                    ->url(fn (): string => Veranstaltungsdruck::getUrl(['veranstaltung' => $id, 'liste' => 'teilnehmer']), true),
                Action::make('oeffentlich')->label('Öffentliche Anmeldung')->icon('heroicon-o-link')->color('gray')
                    ->visible(fn (): bool => app(Formulareingaenge::class)->offen(Anfrageformulare::VERANSTALTUNG) && app(Anfrageformulare::class)->veranstaltung($id) !== null)
                    ->url(fn (): string => route('formulare.veranstaltung', ['veranstaltung' => $id]), true),
                Action::make('anmelden')->label('Anmelden')->icon('heroicon-o-user-plus')
                    ->visible(fn (): bool => $this->veranstaltung()->anmeldung_erforderlich && ! $this->veranstaltung()->abgesagt)
                    ->modalDescription('Gäste bitte vorher unter Mitglieder als Partner anlegen (mit Dublettenprüfung).')
                    ->schema([
                        Grid::make(3)->schema([
                            Auswahlfeld::partner('partner_id', 'Wer')->required()->columnSpan(2),
                            TextInput::make('personen')->label('Personen')->integer()->minValue(1)->maxValue(99)->required(),
                        ]),
                        Textarea::make('bemerkung')->label('Bemerkung (optional)')->rows(2),
                    ])
                    ->vorbelegen(['personen' => 1])
                    ->modalSubmitActionLabel('Anmelden')
                    ->action(function (array $data): void {
                        $status = null;
                        if ($this->regelnBeachten(function () use ($data, &$status): void {
                            $status = app(Anmeldungen::class)->anmelden((int) $this->veranstaltung, (int) $data['partner_id'], (int) $data['personen'], $data['bemerkung'] ?? null);
                        }) && $status !== null) {
                            $status === Anmeldestatus::Warteliste
                                ? Notification::make()->warning()->title('Auf der Warteliste')->body('Die Teilnehmergrenze ist erreicht.')->send()
                                : Notification::make()->success()->title('Angemeldet')->send();
                            $this->resetTable();
                        }
                    }),
            ])
            ->emptyStateHeading('Noch keine Anmeldungen'));
    }

    private function veranstaltung(): Veranstaltung
    {
        $v = $this->veranstaltung === null ? null : Veranstaltung::zumStichtag(now()->toDateString())->find($this->veranstaltung);
        abort_if($v === null, 404);

        return $v;
    }
}
