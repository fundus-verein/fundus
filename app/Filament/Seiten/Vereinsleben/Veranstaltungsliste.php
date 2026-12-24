<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vereinsleben;

use App\Filament\Auswahlfeld;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Vereinsleben;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Seiten\Kassenbuch\Projektliste;
use App\Filament\Tabelle\Filterbausteine;
use App\Filament\Tabelle\Spalte;
use App\Gruppen\Gruppen;
use App\Models\Veranstaltung;
use App\Projekte\Projekte;
use App\Veranstaltungen\Veranstaltungen;
use App\Veranstaltungen\Veranstaltungsart;
use App\Veranstaltungen\Zielgruppe;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/**
 * Reiter „Veranstaltungen“ im Bereich Vereinsleben (Fachkonzept 14.2): Schulfest, Benefizabend,
 * Einschulungscafé, Arbeitseinsatz. Bewusst nur das Nötigste: Anmeldung mit Warteliste und
 * Helferdienste, keine Preise, Tickets oder Raumbuchung (Kapitel 20).
 *
 * Recht „Veranstaltungen und Helferdienste planen“ (Rechtematrix 4.3), Funktionsschalter
 * veranstaltungen.aktiv (5.12).
 */
final class Veranstaltungsliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = Vereinsleben::class;

    protected static ?string $navigationLabel = 'Veranstaltungen';

    protected static ?string $title = 'Veranstaltungen';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'veranstaltungen';

    /** @var array<string, mixed>|null Filter in der Adresse (Links der Startseite) */
    #[Url]
    public ?array $tableFilters = null;

    public static function canAccess(): bool
    {
        return Gate::allows(Recht::VeranstaltungenPlanen->value) && app(Veranstaltungen::class)->eingeschaltet();
    }

    public function getSubheading(): string
    {
        return 'Anmeldung mit Warteliste und Helferdienste. Mitglieder melden sich im Portal an und übernehmen Dienste; an Dienste erinnert Fundus per E-Mail.';
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => Veranstaltung::zumStichtag(now()->toDateString()))
            ->defaultSort('beginn')
            ->recordUrl(fn (Veranstaltung $record): string => Anmeldeliste::getUrl(['veranstaltung' => $record->id]))
            ->columns([
                // Zweizeilig, damit die Liste auf 1280 px passt (24.11.2026)
                ...Spalte::zweizeilig(
                    Spalte::kurz('beginn', 'Wann')->sortable()
                        ->formatStateUsing(fn (Veranstaltung $record): string => self::zeitraum($record->beginn, $record->ende)),
                    Spalte::status('art', 'Art', Veranstaltungsart::class, 'gray'),
                ),
                TextColumn::make('bezeichnung')->label('Veranstaltung')->searchable()->sortable()->limit(36)
                    ->description(fn (Veranstaltung $record): ?string => $record->abgesagt ? 'abgesagt: '.$record->absagegrund : null)
                    ->color(fn (Veranstaltung $record): ?string => $record->abgesagt ? 'gray' : null),
                ...Spalte::zweizeilig(
                    Spalte::kurz('ort', 'Ort', '12rem'),
                    Spalte::kurz('zielgruppe', 'Für')
                        ->formatStateUsing(fn (string $state, Veranstaltung $record): string => $state === Zielgruppe::Gruppe->value
                            ? 'Gruppe '.$record->gruppe : Zielgruppe::from($state)->bezeichnung()),
                ),
                ...Spalte::zweizeilig(
                    Spalte::kurz('belegt', 'Anmeldungen')->alignEnd()
                        ->formatStateUsing(fn (Veranstaltung $record): string => ! $record->anmeldung_erforderlich ? '–'
                            : $record->belegt.($record->teilnehmergrenze !== null ? ' / '.$record->teilnehmergrenze : '')
                                .($record->warteliste > 0 ? ' (+'.$record->warteliste.' W.)' : ''))
                        ->tooltip('Personen angemeldet / Grenze; W. = Anmeldungen auf der Warteliste')
                        ->url(fn (Veranstaltung $record): string => Anmeldeliste::getUrl(['veranstaltung' => $record->id])),
                    // Zum Helferplan führt der Knopf in der Zeile
                    Spalte::kurz('dienste_offen', 'Helfer fehlen')
                        ->formatStateUsing(fn (Veranstaltung $record): string => $record->dienste === 0 ? '–' : (string) $record->dienste_offen)
                        ->color(fn (Veranstaltung $record): ?string => $record->dienste_offen > 0 && ! $record->abgesagt ? 'danger' : null),
                ),
                Spalte::partner('verantwortlich', 'Verantwortlich', 'verantwortlich_id')->limit(22)->toggleable(),
            ])
            ->filters([
                SelectFilter::make('zeit')->label('Zeitraum')
                    ->options(['kommend' => 'kommend', 'vergangen' => 'vergangen', 'helfer' => 'Helfer fehlen', 'warteliste' => 'Warteliste mit freiem Platz'])
                    ->default('kommend')
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'kommend' => $query->whereRaw('veranstaltung.ende::timestamp >= ?::timestamp', [now()->startOfDay()->toDateTimeString()]),
                        'vergangen' => $query->whereRaw('veranstaltung.ende::timestamp < ?::timestamp', [now()->startOfDay()->toDateTimeString()]),
                        'helfer' => $query->whereRaw(Veranstaltung::DIENSTE_OFFEN, [now()->startOfDay()->toDateTimeString()]),
                        'warteliste' => $query->whereRaw(Veranstaltung::WARTELISTE_PLATZ, [now()->startOfDay()->toDateTimeString()]),
                        default => $query,
                    }),
                SelectFilter::make('art')->label('Art')->options(Veranstaltungsart::auswahl()),
                // Ziele der Links aus der Statistik (6.12.2026): Beginn im Zeitraum, ohne abgesagte (Fachkonzept 16)
                Filterbausteine::spanne('zeitraum', 'Beginn', Filterbausteine::DATUM, fn (Builder $query, array $data): Builder => $query
                    ->when(filled($data['von'] ?? null), fn (Builder $q): Builder => $q->whereRaw('veranstaltung.beginn::date >= ?::date', [$data['von']]))
                    ->when(filled($data['bis'] ?? null), fn (Builder $q): Builder => $q->whereRaw('veranstaltung.beginn::date <= ?::date', [$data['bis']]))),
                SelectFilter::make('abgesagt')->label('Abgesagt')->options(['nein' => 'nicht abgesagt', 'ja' => 'abgesagt'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'nein' => $query->where('veranstaltung.abgesagt', false),
                        'ja' => $query->where('veranstaltung.abgesagt', true),
                        default => $query,
                    }),
            ])
            ->recordActions([
                Action::make('anmeldungen')->label('Anmeldungen')->icon('heroicon-o-user-group')->iconButton()->tooltip('Anmeldungen')
                    ->url(fn (Veranstaltung $record): string => Anmeldeliste::getUrl(['veranstaltung' => $record->id])),
                Action::make('helfer')->label('Helferplan')->icon('heroicon-o-hand-raised')->iconButton()->tooltip('Helferplan')
                    ->url(fn (Veranstaltung $record): string => Helferplan::getUrl(['veranstaltung' => $record->id])),
                // Bearbeiten-Aktionen sichtbar an der Zeile statt im ⋯-Menü (2.12.2026: Aktionen nicht verstecken), als
                // Symbole wie die übrigen Knöpfe der Zeile, damit sie einzeilig bleibt (UI-Leitbild: kompakt); Tooltip = Beschriftung, ohne Recht der Hinweis darauf
                ...array_map(fn (Action $aktion): Action => $aktion->iconButton()->tooltip($aktion->getTooltip() ?? $aktion->getLabel()), [
                    Action::make('aendern')->label('Ändern oder verschieben')->icon('heroicon-o-pencil')->link()
                        ->visible(fn (Veranstaltung $record): bool => ! $record->abgesagt)
                        ->modalDescription('Gilt ab heute. Die bisherige Planung bleibt im Verlauf sichtbar.')
                        ->schema(self::felder())
                        ->vorbelegen(fn (Veranstaltung $record): array => [
                            ...$record->only(['bezeichnung', 'art', 'beginn', 'ende', 'ort', 'verantwortlich_id', 'zielgruppe', 'anmeldung_erforderlich', 'teilnehmergrenze', 'projekt_id', 'gruppe_id']),
                        ])
                        ->action(fn (array $data, Veranstaltung $record) => $this->speichern(fn () => app(Veranstaltungen::class)->aendern($record->id, self::daten($data)))),
                    Action::make('absagen')->label('Absagen …')->icon('heroicon-o-x-circle')->link()->color('danger')
                        ->visible(fn (Veranstaltung $record): bool => ! $record->abgesagt)
                        ->modalDescription('Anmeldungen und Helferzusagen bleiben als Nachweis stehen. Bitte die Angemeldeten und Helfer selbst informieren.')
                        ->schema([Begruendungsfeld::grund()->placeholder('z. B. Unwetterwarnung')])
                        ->modalSubmitActionLabel('Absagen')
                        ->action(fn (array $data, Veranstaltung $record) => $this->speichern(
                            fn () => app(Veranstaltungen::class)->absagen($record->id, (string) $data['grund']), 'Abgesagt',
                        )),
                ]),
                // Seltener: Verlauf und Druck im Menü
                ActionGroup::make([
                    Action::make('verlauf')->label('Verlauf')->icon('heroicon-o-clock')->link()
                        ->modalHeading(fn (Veranstaltung $record): string => 'Verlauf: '.$record->bezeichnung)
                        ->modalContent(fn (Veranstaltung $record): View => self::verlaufAnsicht($record->id))
                        ->modalSubmitAction(false)->modalCancelActionLabel('Schließen'),
                    Action::make('teilnehmerliste')->label('Teilnehmerliste drucken')->icon('heroicon-o-printer')->link()
                        ->visible(fn (Veranstaltung $record): bool => $record->anmeldung_erforderlich)
                        ->url(fn (Veranstaltung $record): string => Veranstaltungsdruck::getUrl(['veranstaltung' => $record->id, 'liste' => 'teilnehmer']), true),
                    Action::make('helferliste')->label('Helferliste drucken')->icon('heroicon-o-printer')->link()
                        ->visible(fn (Veranstaltung $record): bool => $record->dienste > 0)
                        ->url(fn (Veranstaltung $record): string => Veranstaltungsdruck::getUrl(['veranstaltung' => $record->id, 'liste' => 'helfer']), true),
                ])->tooltip('Weitere Aktionen'),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Veranstaltung anlegen')->icon('heroicon-o-plus')->recht(Recht::VeranstaltungenPlanen)
                    ->schema(self::felder())
                    ->vorbelegen(['art' => Veranstaltungsart::Fest->value, 'zielgruppe' => Zielgruppe::Oeffentlich->value, 'anmeldung_erforderlich' => false])
                    ->modalSubmitActionLabel('Anlegen')
                    ->action(function (array $data): void {
                        $id = null;
                        if ($this->regelnBeachten(function () use ($data, &$id): void {
                            $id = app(Veranstaltungen::class)->anlegen(self::daten($data));
                        }) && $id !== null) {
                            Notification::make()->success()->title('Angelegt')
                                ->body('Dienste für Helfer legst du im Helferplan an.')->send();
                            $this->resetTable();
                        }
                    }),
            ])
            ->emptyStateHeading('Keine Veranstaltungen')
            ->emptyStateDescription('Schulfest, Benefizabend, Einschulungscafé, Arbeitseinsatz … Vergangene Veranstaltungen zeigt der Filter „vergangen“.'));
    }

    /** @return list<Field|Grid> */
    public static function felder(): array
    {
        return [
            Grid::make(3)->schema([
                TextInput::make('bezeichnung')->label('Titel')->required()->maxLength(200)->columnSpan(2)->placeholder('z. B. Schulfest 2027'),
                Select::make('art')->label('Art')->required()->options(Veranstaltungsart::auswahl()),
                DateTimePicker::make('beginn')->label('Beginn')->required()->seconds(false)->live(onBlur: true)
                    ->afterStateUpdated(fn (mixed $state, callable $set, Get $get) => $get('ende') === null && $state !== null ? $set('ende', $state) : null),
                DateTimePicker::make('ende')->label('Ende')->required()->seconds(false)->afterOrEqual('beginn'),
                TextInput::make('ort')->label('Ort')->maxLength(200)->placeholder('z. B. Schulhof'),
                Select::make('zielgruppe')->label('Für')->required()->options(Zielgruppe::auswahl())->live()
                    ->erlaeuterung('Öffentlich: auch Gäste. Gäste werden als Partner angelegt; Einladungen an Nichtmitglieder gehen nur mit Einwilligung. Gruppe: z. B. nur der Helferpool.'),
                Select::make('gruppe_id')->label('Gruppe')->required()
                    ->options(fn (): array => app(Gruppen::class)->auswahl(now()->toDateString()))
                    ->visible(fn (Get $get): bool => $get('zielgruppe') === Zielgruppe::Gruppe->value),
                Auswahlfeld::partner('verantwortlich_id', 'Verantwortlich'),
                // Fehlt das Projekt noch, legt das „+“ es an; Laufzeit ab dem Beginn der Veranstaltung
                Projektliste::mitAnlegen(Select::make('projekt_id')->label('Projekt')->placeholder('–')->searchable()
                    ->options(fn (): array => app(Projekte::class)->auswahl())
                    ->erlaeuterung('Einnahmen und Ausgaben der Veranstaltung ordnet die Kasse beim Buchen demselben Projekt zu; die Projektabrechnung zeigt das Ergebnis.'),
                    fn (Get $get): ?string => is_string($beginn = $get('beginn')) && $beginn !== '' ? substr($beginn, 0, 10) : null),
                Toggle::make('anmeldung_erforderlich')->label('Anmeldung erforderlich')->live()->inline(false),
                TextInput::make('teilnehmergrenze')->label('Teilnehmergrenze (Personen)')->integer()->minValue(1)->maxValue(99999)
                    ->visible(fn (Get $get): bool => (bool) $get('anmeldung_erforderlich'))
                    ->erlaeuterung('Leer = keine Grenze. Ist sie erreicht, kommen neue Anmeldungen auf die Warteliste.'),
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{bezeichnung: string, art: Veranstaltungsart, beginn: string, ende: string, ort: ?string,
     *     verantwortlich_id: ?int, zielgruppe: Zielgruppe, anmeldung_erforderlich: bool, teilnehmergrenze: ?int, projekt_id: ?int, gruppe_id: ?int}
     */
    private static function daten(array $data): array
    {
        return [
            'bezeichnung' => (string) $data['bezeichnung'],
            'art' => Veranstaltungsart::from((string) $data['art']),
            'beginn' => (string) $data['beginn'],
            'ende' => (string) $data['ende'],
            'ort' => isset($data['ort']) ? (string) $data['ort'] : null,
            'verantwortlich_id' => isset($data['verantwortlich_id']) && $data['verantwortlich_id'] !== '' ? (int) $data['verantwortlich_id'] : null,
            'zielgruppe' => Zielgruppe::from((string) $data['zielgruppe']),
            'anmeldung_erforderlich' => (bool) ($data['anmeldung_erforderlich'] ?? false),
            'teilnehmergrenze' => isset($data['teilnehmergrenze']) && $data['teilnehmergrenze'] !== '' ? (int) $data['teilnehmergrenze'] : null,
            'projekt_id' => isset($data['projekt_id']) && $data['projekt_id'] !== '' ? (int) $data['projekt_id'] : null,
            'gruppe_id' => isset($data['gruppe_id']) && $data['gruppe_id'] !== '' ? (int) $data['gruppe_id'] : null,
        ];
    }

    /** „12.06.2027 14:00–18:00“ oder über mehrere Tage „12.06.2027 14:00 – 13.06.2027 12:00“ */
    public static function zeitraum(string $beginn, string $ende): string
    {
        $b = (int) strtotime($beginn);
        $e = (int) strtotime($ende);

        return date('d.m.Y', $b) === date('d.m.Y', $e)
            ? date('d.m.Y H:i', $b).'–'.date('H:i', $e)
            : date('d.m.Y H:i', $b).' – '.date('d.m.Y H:i', $e);
    }

    /** Inhalt des Fensters „Verlauf“: alle Planungsstände aus dem Änderungsprotokoll, neueste zuerst */
    public static function verlaufAnsicht(int $id): View
    {
        $zeilen = array_map(fn (array $e): array => [
            'zeitraum' => date('d.m.Y H:i', (int) strtotime($e['zeitpunkt'])),
            'text' => $e['stand']->bezeichnung.' · '.self::zeitraum((string) $e['stand']->beginn, (string) $e['stand']->ende)
                .($e['stand']->ort !== null ? ' · '.$e['stand']->ort : '')
                .($e['stand']->teilnehmergrenze !== null ? ' · Grenze '.$e['stand']->teilnehmergrenze : '')
                .($e['stand']->abgesagt ? ' · abgesagt: '.$e['stand']->absagegrund : ''),
        ], app(Veranstaltungen::class)->verlauf($id));

        return view('filament.seiten.veranstaltung-verlauf', ['zeilen' => $zeilen]);
    }
}
