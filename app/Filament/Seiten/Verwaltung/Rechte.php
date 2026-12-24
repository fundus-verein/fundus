<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Filament\Bereiche\Verwaltung;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Dialogbreite;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Models\User;
use App\Support\Anzeige;
use App\Zugang\Recht;
use App\Zugang\Rechtematrix;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\IconPosition;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * Reiter „Rechte“: die Rechtematrix (Fachkonzept 4.3), wie sie heute gilt. Für alle Verwaltungskonten
 * sichtbar, damit jede Person nachsehen kann, wer was darf. Die Matrix nennt Rollen und Rechte, keine Personen.
 * Ändern: „Rechte ändern …“ beantragt die Rechte einer Rolle ab einem Tag, eine zweite Person setzt sie unter
 * „Anträge entscheiden …“ um (I63 bis I65); die Arbeit macht {@see Rechtematrix}.
 */
final class Rechte extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Rechte';

    protected static ?string $title = 'Rechte';

    protected static ?int $navigationSort = 3;

    /** Reiter im Menü „Zugang“ (App\Filament\Reitergruppe, 26.11.2026). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Zugang;

    protected static ?string $slug = 'rechte';

    /** Alle Verwaltungskonten (Sicherheitsprüfung 19.11.2026, N11: Leserecht ausdrücklich festgelegt, siehe oben) */
    public static function canAccess(): bool
    {
        $user = auth()->user();
        $panel = Filament::getCurrentOrDefaultPanel();

        return $user instanceof User && $panel !== null && $user->canAccessPanel($panel);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Text::make('Rechte hängen an Rollen, eine Person hat die Summe ihrer Rollen. Prüfrollen lesen nur; '
                .'Administrator und Betreiber sehen keine Fachdaten.'),
            // Als Closure, weil Filament das Schema zwischenspeichert und ein neuer Antrag sonst erst nach dem Neuladen erschiene
            Text::make(fn (): string => 'Beantragt, noch nicht umgesetzt: '.implode(' · ', array_map(fn (\stdClass $a): string => self::antragstext($a), app(Rechtematrix::class)->offene())))
                ->color('warning')->visible(fn (): bool => app(Rechtematrix::class)->offene() !== []),
            EmbeddedTable::make(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('aendern')->label('Rechte ändern …')->icon('heroicon-o-pencil-square')->recht(Recht::BenutzerVerwalten)
                ->modalWidth(Dialogbreite::BREIT)
                ->modalDescription('Die Auswahl sind alle Rechte, die die Rolle ab dem Tag haben soll. Ist die Freigabe „Rollenvergabe“ eingeschaltet oder erweiterst du eine eigene Rolle, setzt eine zweite Person die Änderung um.')
                ->schema([
                    Grid::make(3)->schema([
                        Select::make('rolle')->label('Rolle')->required()->live()
                            ->options(fn (): array => DB::table('rolle')->orderBy('reihenfolge')->pluck('bezeichnung', 'schluessel')->all())
                            ->afterStateUpdated(fn (?string $state, Get $get, Set $set) => $set('rechte', $state === null ? [] : app(Rechtematrix::class)->rechteAm($state, (string) ($get('ab') ?: now()->toDateString())))),
                        Gueltigkeitsfelder::ab('Gilt ab')->minDate(now()->toDateString()),
                        TextInput::make('begruendung')->label('Begründung')->required()->maxLength(300)->placeholder('z. B. Vorstandsbeschluss vom …'),
                    ]),
                    CheckboxList::make('rechte')->label('Rechte der Rolle')->columns(3)->bulkToggleable()
                        ->options(fn (): array => DB::table('recht')->orderBy('reihenfolge')->pluck('bezeichnung', 'schluessel')->all())
                        ->descriptions(fn (): array => DB::table('recht')->orderBy('reihenfolge')->get()
                            ->mapWithKeys(fn (\stdClass $r): array => [$r->schluessel => $r->bereich.($r->art === 'lesen' ? ', lesend' : ', schreibend')])->all()),
                ])
                ->vorbelegen(fn (): array => ['ab' => now()->toDateString(), 'rechte' => []])
                ->modalSubmitActionLabel('Beantragen')
                ->action(function (array $data): void {
                    $this->regelnBeachten(function () use ($data): void {
                        $ergebnis = app(Rechtematrix::class)->beantragen((int) auth()->id(), (string) $data['rolle'], substr((string) $data['ab'], 0, 10),
                            array_values(array_map(strval(...), (array) ($data['rechte'] ?? []))), (string) $data['begruendung']);
                        Notification::make()->success()->title($ergebnis === Rechtematrix::SOFORT ? 'Rechte geändert' : 'Beantragt; eine zweite Person setzt die Änderung um')->send();
                        $this->resetTable();
                    });
                }),
            Action::make('rolleAnlegen')->label('Eigene Rolle …')->icon('heroicon-o-plus')->color('gray')->recht(Recht::BenutzerVerwalten)
                ->modalDescription('Eine eigene Rolle, z. B. „Festausschuss“ nur mit Veranstaltungen. Sie hat zuerst kein Recht; die Rechte gibst du ihr danach mit „Rechte ändern …“.')
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(60),
                        TextInput::make('beschreibung')->label('Beschreibung')->required()->maxLength(300),
                        Toggle::make('fachdaten')->label('Sieht Fachdaten')->default(true)
                            ->erlaeuterung('Aus: wie Administrator und Betreiber, nur Einstellungen ohne Mitglieder, Geld und Anträge.'),
                        Toggle::make('nur_lesend')->label('Nur lesend')->erlaeuterung('Wie die Prüfrollen: Die Rolle bekommt kein schreibendes Recht.'),
                    ]),
                ])
                ->modalSubmitActionLabel('Anlegen')
                ->action(function (array $data): void {
                    $this->regelnBeachten(function () use ($data): void {
                        app(Rechtematrix::class)->rolleAnlegen((int) auth()->id(), (string) $data['bezeichnung'], (string) $data['beschreibung'],
                            (bool) ($data['fachdaten'] ?? false), (bool) ($data['nur_lesend'] ?? false));
                        Notification::make()->success()->title('Rolle angelegt')->body('Jetzt mit „Rechte ändern …“ ihre Rechte festlegen.')->send();
                        $this->redirect(self::getUrl());
                    });
                }),
            Action::make('rolleBeschreiben')->label('Eigene Rolle umbenennen …')->modalSubmitActionLabel('Umbenennen')->icon('heroicon-o-pencil')->color('gray')->recht(Recht::BenutzerVerwalten)
                ->visible(fn (): bool => DB::table('rolle')->where('eigene', true)->exists())
                ->schema([
                    Select::make('rolle')->label('Rolle')->required()->live()
                        ->options(fn (): array => DB::table('rolle')->where('eigene', true)->orderBy('reihenfolge')->pluck('bezeichnung', 'schluessel')->all())
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            $r = DB::table('rolle')->where('schluessel', $state)->first();
                            $set('bezeichnung', $r?->bezeichnung);
                            $set('beschreibung', $r?->beschreibung);
                        }),
                    TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(60),
                    TextInput::make('beschreibung')->label('Beschreibung')->required()->maxLength(300),
                ])
                ->action(function (array $data): void {
                    $this->regelnBeachten(function () use ($data): void {
                        app(Rechtematrix::class)->rolleBeschreiben((int) auth()->id(), (string) $data['rolle'], (string) $data['bezeichnung'], (string) $data['beschreibung']);
                        Notification::make()->success()->title('Gespeichert')->send();
                        $this->redirect(self::getUrl());
                    });
                }),
            Action::make('entscheiden')->label('Anträge entscheiden …')->icon('heroicon-o-check-badge')->color('gray')->recht(Recht::BenutzerVerwalten)
                ->visible(fn (): bool => app(Rechtematrix::class)->offene() !== [])
                ->schema([
                    Select::make('antrag')->label('Antrag')->required()
                        ->options(fn (): array => collect(app(Rechtematrix::class)->offene())->mapWithKeys(fn (\stdClass $a): array => [$a->id => self::antragstext($a).' (von '.$a->wer.': '.$a->begruendung.')'])->all()),
                    Radio::make('entscheidung')->label('Entscheidung')->required()->live()->inline()
                        ->options(['umsetzen' => 'Umsetzen', 'ablehnen' => 'Ablehnen', 'zurueckziehen' => 'Eigenen Antrag zurückziehen']),
                    TextInput::make('grund')->label('Grund der Ablehnung')->maxLength(300)
                        ->visible(fn (Get $get): bool => $get('entscheidung') === 'ablehnen')->required(fn (Get $get): bool => $get('entscheidung') === 'ablehnen'),
                ])
                ->modalSubmitActionLabel('Entscheiden')
                ->action(function (array $data): void {
                    $this->regelnBeachten(function () use ($data): void {
                        $matrix = app(Rechtematrix::class);
                        $user = (int) auth()->id();
                        $antrag = (int) $data['antrag'];
                        match ($data['entscheidung']) {
                            'umsetzen' => $matrix->umsetzen($user, $antrag),
                            'ablehnen' => $matrix->ablehnen($user, $antrag, (string) ($data['grund'] ?? '')),
                            default => $matrix->zurueckziehen($user, $antrag),
                        };
                        Notification::make()->success()->title(['umsetzen' => 'Umgesetzt', 'ablehnen' => 'Abgelehnt'][$data['entscheidung']] ?? 'Zurückgezogen')->send();
                        $this->resetTable();
                    });
                }),
        ];
    }

    private static function antragstext(\stdClass $a): string
    {
        return $a->rolle_bezeichnung.' ab '.Anzeige::datum($a->ab).': '.implode(', ', [
            ...array_map(fn (string $r): string => '+ '.$r, $a->erteilen),
            ...array_map(fn (string $r): string => '− '.$r, $a->entziehen),
        ]);
    }

    public function table(Table $table): Table
    {
        $heute = now()->toDateString();
        $rollen = DB::select('select schluessel, bezeichnung, nur_lesend from rolle order by reihenfolge');
        $matrix = [];
        foreach (DB::select('select rolle, recht from rolle_recht where gueltig @> ?::date', [$heute]) as $z) {
            $matrix[$z->recht][$z->rolle] = true;
        }

        // Recht über Bereich in einer Zelle, damit alle Rollen bei 1280 px nebeneinander passen (24.11.2026).
        // Lesend/schreibend als kleines Symbol hinter dem Namen.
        $spalten = Spalte::zweizeilig(
            Spalte::kurz('bezeichnung', 'Recht', '18rem')
                ->icon(fn (array $record): string => $record['art'] === 'lesen' ? 'heroicon-o-eye' : 'heroicon-o-pencil-square')
                ->iconPosition(IconPosition::After)->iconColor('gray')
                ->tooltip(fn (array $record): string => $record['bezeichnung'].' ('.($record['art'] === 'lesen' ? 'lesend' : 'schreibend').')'),
            Spalte::kurz('bereich', 'Bereich'),
        );
        foreach ($rollen as $rolle) {
            // Prüfrollen mit Kennzeichen „nur lesend“ (Abgleich „Daten ohne Anzeige“)
            $spalten[] = IconColumn::make($rolle->schluessel)->label($rolle->bezeichnung.($rolle->nur_lesend ? ' (nur lesend)' : ''))->alignCenter()->wrapHeader()
                // Rollennamen senkrecht (kompakt.blade.php), damit alle Rollen bei 1366 px nebeneinander passen
                ->extraHeaderAttributes(['class' => 'fu-matrix-kopf'])
                ->state(fn (array $record): bool => $record[$rolle->schluessel])
                ->icon(fn (bool $state): ?string => $state ? 'heroicon-o-check' : null)
                ->color('success');
        }

        return $this->mitSpaltenfiltern($table
            ->records(function () use ($rollen, $matrix): array {
                $zeilen = [];
                foreach (DB::select('select schluessel, bezeichnung, art, bereich from recht order by reihenfolge') as $recht) {
                    $zeile = ['bereich' => $recht->bereich, 'bezeichnung' => $recht->bezeichnung, 'art' => $recht->art];
                    foreach ($rollen as $rolle) {
                        $zeile[$rolle->schluessel] = isset($matrix[$recht->schluessel][$rolle->schluessel]);
                    }
                    $zeilen[$recht->schluessel] = $zeile;
                }

                return $zeilen;
            })
            ->columns($spalten)
            ->paginated(false));
    }
}
