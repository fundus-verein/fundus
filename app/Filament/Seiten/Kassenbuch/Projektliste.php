<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Filament\Auswahlfeld;
use App\Filament\Bereiche\Kassenbuch;
use App\Filament\Dialogbreite;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Models\Projekt;
use App\Projekte\Projektart;
use App\Projekte\Projekte;
use App\Projekte\Projektnummer;
use App\Ruecklagen\Ruecklagen;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Vorstand\Beschluesse;
use App\Zugang\Recht;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reiter „Projekte“ im Bereich Beiträge & Lastschrift (Fachkonzept 10.11): Projekte mit Laufzeit, Verantwortlichen
 * und Beschluss, dazu Einnahmen, Ausgaben und Ergebnis aus den zugeordneten Buchungszeilen.
 *
 * Sehen: „Finanzen in Summen sehen“ oder „Projekte anlegen und ändern“. Schreiben nur mit Letzterem.
 */
final class Projektliste extends Listenseite
{
    protected static ?string $cluster = Kassenbuch::class;

    protected static ?string $navigationLabel = 'Projekte';

    protected static ?string $title = 'Projekte';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'projekte';

    protected static array $rechte = [Recht::FinanzenSummenSehen, Recht::ProjektePflegen];

    public function getSubheading(): string
    {
        return 'Auswertung neben der Sphäre: Schulfest, Spendenaktion, Anschaffung. Summen aus allen zugeordneten Buchungszeilen.';
    }

    public function table(Table $table): Table
    {
        $pflegen = Recht::ProjektePflegen;
        $nummer = app(Projektnummer::class);

        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => Projekt::uebersicht())
            ->defaultSort('projektnummer', 'desc')
            ->columns([
                Spalte::nummer('projektnummer', 'Nr.', Projektnummer::class)->sortable(),
                TextColumn::make('bezeichnung')->label('Projekt')->searchable()->sortable()->weight('medium'),
                TextColumn::make('art')->label('Art')->formatStateUsing(fn (string $state): string => Projektart::from($state)->bezeichnung()),
                TextColumn::make('laufzeit')->label('Laufzeit')
                    ->state(fn (Projekt $record): string => self::laufzeit($record->ab, $record->bis)),
                // Beschluss unter der verantwortlichen Person: sonst rollte die Liste bei 1280 px seitwärts (2.12.2026)
                ...Spalte::zweizeilig(
                    Spalte::partner('verantwortlich', 'Verantwortlich', 'verantwortlich_id')->limit(24),
                    Spalte::kurz('beschluss', 'Beschluss')->placeholder('–'),
                ),
                Spalte::geld('einnahmen', 'Einnahmen')->sortable(),
                Spalte::geld('ausgaben', 'Ausgaben')->sortable(),
                Spalte::geld('ergebnis', 'Ergebnis')->sortable()->weight('medium')
                    ->color(fn (string $state): ?string => (float) $state < 0 ? 'danger' : null),
                Spalte::geld('ruecklage', 'Rücklage')->visible(fn (): bool => app(Ruecklagen::class)->eingeschaltet())
                    ->erlaeuterung('Heute für das Projekt gebunden (Kassenbuch › Rücklagen).'),
            ])
            ->filters([
                SelectFilter::make('art')->label('Art')->options(Projektart::auswahl()),
            ])
            ->recordActions([
                Action::make('abrechnung')->label('Abrechnung')->icon('heroicon-o-calculator')->iconButton()->tooltip('Projektabrechnung')
                    ->modalHeading(fn (Projekt $record): string => 'Abrechnung: '.$nummer->anzeigen($record->projektnummer).' '.$record->bezeichnung)
                    ->modalContent(fn (Projekt $record): View => self::abrechnungAnsicht($record->id))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Schließen'),
                // Bearbeiten-Aktionen sichtbar an der Zeile statt im ⋯-Menü (2.12.2026: Aktionen nicht verstecken), als
                // Symbole wie die übrigen Knöpfe der Zeile, damit sie einzeilig bleibt (UI-Leitbild: kompakt); Tooltip = Beschriftung, ohne Recht der Hinweis darauf
                ...array_map(fn (Action $aktion): Action => $aktion->iconButton()->tooltip($aktion->getTooltip() ?? $aktion->getLabel()), [
                    $this->aendernAbAktion(app(Projekte::class), [Grid::make(2)->schema([Gueltigkeitsfelder::ab(), ...self::felder()])],
                        fn (Projekt $record, string $ab, array $data, ?Folgezustaende $folge, ?string $kommentar) => app(Projekte::class)->aendern(
                            $record->id, $ab, (string) $data['bezeichnung'], Projektart::from((string) $data['art']),
                            self::waehlteId($data['verantwortlich_id'] ?? null), self::waehlteId($data['beschluss_id'] ?? null), $folge, $kommentar,
                        ),
                        werte: fn (Projekt $record): array => [
                            'ab' => self::innerhalb(now()->toDateString(), $record->ab, $record->bis),
                            ...$record->only(['bezeichnung', 'art', 'verantwortlich_id', 'beschluss_id']),
                        ])
                        ->recht($pflegen),
                    $this->beendenAktion(fn (Projekt $record, string $ab, ?string $kommentar) => app(Projekte::class)->beenden($record->id, $ab, $kommentar),
                        'Letzter Tag der Laufzeit. Buchungen danach dürfen das Projekt weiter tragen, die Oberfläche warnt nur.', erfolg: 'Beendet')
                        ->icon('heroicon-o-flag')->modalSubmitActionLabel('Beenden')
                        ->recht($pflegen),
                ]),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Projekt anlegen')->icon('heroicon-o-plus')
                    ->recht($pflegen)
                    ->schema([Grid::make(2)->schema([
                        Gueltigkeitsfelder::ab('Laufzeit ab'),
                        Gueltigkeitsfelder::letzterTag('Bis einschließlich (optional)', 'bis')->required(false)->afterOrEqual('ab'),
                        ...self::felder(),
                    ])])
                    ->vorbelegen(['ab' => now()->toDateString(), 'art' => Projektart::Veranstaltung->value])
                    ->modalSubmitActionLabel('Anlegen')
                    ->action(fn (array $data) => $this->speichern(fn () => app(Projekte::class)->anlegen(
                        (string) $data['bezeichnung'], Projektart::from((string) $data['art']), (string) $data['ab'],
                        $data['bis'] ?? null,
                        self::waehlteId($data['verantwortlich_id'] ?? null), self::waehlteId($data['beschluss_id'] ?? null),
                    ), 'Angelegt')),
            ])
            ->emptyStateHeading('Noch keine Projekte')
            ->emptyStateDescription('Zum Beispiel „Schulfest 2027“ oder „Anschaffung Tablets“. Beim Buchen lässt sich jede Zeile einem Projekt zuordnen.'));
    }

    /** @return list<TextInput|Select> */
    private static function felder(): array
    {
        return [
            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100)->placeholder('z. B. Schulfest 2027'),
            Select::make('art')->label('Art')->options(Projektart::auswahl())->required(),
            Auswahlfeld::partner('verantwortlich_id', 'Verantwortlich'),
            Select::make('beschluss_id')->label('Beschluss (optional)')->searchable()
                ->options(fn (): array => app(Beschluesse::class)->auswahl()),
        ];
    }

    /**
     * Projektfeld mit „+“: Wer beim Buchen oder bei einer Veranstaltung merkt, dass das Projekt noch fehlt, legt es
     * gleich dort an, statt den Dialog abzubrechen (Wunsch 24.11.2026, z. B. für zweckgebundene Spenden).
     * Das Mini-Fenster fragt nur die Pflichtangaben (Fachkonzept 10.11); Ende, Verantwortliche und Beschluss
     * ergänzt man später hier in der Liste. Ohne das Recht ist das „+“ ausgegraut (Rechtehinweis).
     *
     * @param  Closure(Get): ?string  $tag  Tag, mit dem „Laufzeit ab“ vorbelegt wird (z. B. das Buchungsdatum), damit
     *                                      die Zuordnung nicht gleich „außerhalb der Laufzeit“ liegt (I27)
     */
    public static function mitAnlegen(Select $feld, Closure $tag): Select
    {
        return $feld
            ->createOptionModalHeading('Projekt anlegen')
            ->createOptionForm([
                TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100)->placeholder('z. B. Spenden Schulgarten'),
                Select::make('art')->label('Art')->options(Projektart::auswahl())->required(),
                Gueltigkeitsfelder::ab('Laufzeit ab'),
            ])
            ->createOptionAction(fn (Action $action): Action => $action
                ->label('Projekt anlegen')
                ->recht(Recht::ProjektePflegen, 'Projekt anlegen')
                ->modalWidth(Dialogbreite::SCHMAL)
                ->modalSubmitActionLabel('Anlegen')
                // Spendenaktion vorbelegt: Projekte beim Buchen sind meist zweckgebundene Spenden (24.11.2026)
                ->vorbelegen(fn (Select $component): array => [
                    'art' => Projektart::Spendenaktion->value,
                    'ab' => $tag($component->makeGetUtility()) ?? now()->toDateString(),
                ]))
            ->createOptionUsing(fn (array $data): int => app(Projekte::class)->anlegen(
                (string) $data['bezeichnung'], Projektart::from((string) $data['art']), (string) $data['ab'],
            ));
    }

    /** Inhalt des Fensters „Abrechnung“: Summen je Sphäre und Kategorie (10.10) */
    public static function abrechnungAnsicht(int $id): View
    {
        $sphaeren = Kassenbuchformular::sphaeren();
        $zeilen = array_map(fn (\stdClass $z): array => [
            'sphaere' => $sphaeren[$z->sphaere] ?? $z->sphaere,
            'kategorie' => $z->kategorie,
            'einnahmen' => Anzeige::euro($z->einnahmen),
            'ausgaben' => Anzeige::euro($z->ausgaben),
            'ergebnis' => Anzeige::euro($z->ergebnis),
            'offen' => (float) $z->offen !== 0.0 ? Anzeige::euro($z->offen) : null,
        ], app(Projekte::class)->abrechnung($id));

        return view('filament.seiten.projektabrechnung', ['zeilen' => $zeilen]);
    }

    private static function laufzeit(string $ab, ?string $bis): string
    {
        return Anzeige::datum($ab).' – '.($bis === null ? 'offen' : Anzeige::datum($bis.' -1 day'));
    }

    /** Vorschlag für „Gilt ab“: heute, aber nicht außerhalb der Laufzeit (ändern geht nur innerhalb) */
    private static function innerhalb(string $tag, string $ab, ?string $bis): string
    {
        if ($tag < $ab) {
            return $ab;
        }

        return $bis !== null && $tag >= $bis ? date('Y-m-d', (int) strtotime($bis.' -1 day')) : $tag;
    }

    private static function waehlteId(mixed $wert): ?int
    {
        return $wert === null || $wert === '' ? null : (int) $wert;
    }
}
