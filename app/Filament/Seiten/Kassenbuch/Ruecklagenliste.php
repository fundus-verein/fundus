<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Filament\Bereiche\Kassenbuch;
use App\Filament\Betragsfeld;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Dialogbreite;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Kassenbuch\Geschaeftsjahre;
use App\Models\Ruecklage;
use App\Projekte\Projekte;
use App\Ruecklagen\Bewegungsart;
use App\Ruecklagen\Ruecklagen;
use App\Ruecklagen\Ruecklagenart;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Vorstand\Beschluesse;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Reiter „Rücklagen“ im Bereich Kassenbuch (Fachkonzept 10.9): Zweckbindungen nach § 62 AO mit ihrem Stand heute.
 * Rücklagen sind keine Konten; Geld bewegt sich nur im Kassenbuch. Hier steht, welcher Teil des Vermögens wofür
 * gebunden ist, mit Beschluss.
 *
 * Fundus gibt Empfehlungen (24.11.2026): beim Bilden einer freien Rücklage den Höchstbetrag, beim Auflösen einer
 * Zweckrücklage mit Projekt die Projektausgaben seit der Bildung. Gesetzliche Grenzen meldet die Maske als Warnung.
 *
 * Sehen: „Finanzen in Summen sehen“ oder „Rücklagen bilden und auflösen“. Schreiben nur mit Letzterem. Nur bei
 * eingeschaltetem Funktionsschalter (kassenbuch.ruecklagen_aktiv, 5.12).
 */
final class Ruecklagenliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = Kassenbuch::class;

    protected static ?string $navigationLabel = 'Rücklagen';

    protected static ?string $title = 'Rücklagen';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'ruecklagen';

    public static function canAccess(): bool
    {
        return Gate::any([Recht::FinanzenSummenSehen->value, Recht::RuecklagenPflegen->value])
            && app(Ruecklagen::class)->eingeschaltet();
    }

    public function getSubheading(): string
    {
        $gebunden = app(Ruecklagen::class)->gebunden(now()->toDateString());

        return 'Zweckbindungen nach § 62 AO, keine Konten. Heute gebunden: '.Anzeige::euro($gebunden).'.';
    }

    public function table(Table $table): Table
    {
        $pflegen = Recht::RuecklagenPflegen;
        $heute = now()->toDateString();

        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => Ruecklage::uebersicht($heute))
            ->defaultSort('bezeichnung')
            ->columns([
                TextColumn::make('bezeichnung')->label('Rücklage')->searchable()->sortable()->weight('medium')
                    ->erlaeuterung(fn (Ruecklage $record): string => $record->zweck),
                TextColumn::make('art')->label('Art')->formatStateUsing(fn (string $state): string => Ruecklagenart::from($state)->bezeichnung()),
                Spalte::kurz('projekt', 'Projekt'),
                Spalte::datum('verwendung_bis', 'Verwendung bis')->sortable()
                    ->color(fn (Ruecklage $record): ?string => $record->ueberfaellig ? 'danger' : null)
                    ->erlaeuterung(fn (Ruecklage $record): ?string => $record->ueberfaellig
                        ? 'Überfällig: Die Mittel sind noch gebunden. Verwenden, die Frist per Beschluss verlängern oder auflösen.' : null),
                TextColumn::make('beschluss')->label('Beschluss')->placeholder(Anzeige::LEER),
                Spalte::geld('stand', 'Stand heute')->sortable()->weight('medium'),
            ])
            ->filters([
                SelectFilter::make('art')->label('Art')->options(Ruecklagenart::auswahl()),
                // Aufgelöste Rücklagen mit 0 € blenden wir aus, statt sie zu beenden oder zu löschen (11.12.2026):
                // Löschen verbietet die GoBD (Bewegungen mit Beschluss), und eine Wiederbeschaffungsrücklage wird oft
                // später wieder aufgefüllt. Eine frisch angelegte Rücklage ohne Bewegung bleibt sichtbar.
                SelectFilter::make('zeigen')->label('Zeigen')->default('bestand')->selectablePlaceholder(false)
                    ->options(['bestand' => 'mit Bestand oder neu', 'alle' => 'auch aufgelöste (0 €)'])
                    // Der Normalfall braucht keine Zeile „Aktive Filter“ (UI-Leitbild: kompakt); nur „alle“ zeigt sie an
                    ->indicateUsing(fn (array $data): ?string => ($data['value'] ?? null) === 'alle' ? 'Zeigen: auch aufgelöste (0 €)' : null)
                    ->query(fn (Builder $query, array $data): Builder => ($data['value'] ?? 'bestand') === 'alle' ? $query
                        : $query->whereRaw('(stand::numeric <> 0 or not exists (select 1 from ruecklage_bewegung b where b.ruecklage_id = ruecklage.id))')),
            ])
            ->recordActions([
                Action::make('bewegungen')->label('Bewegungen')->icon('heroicon-o-list-bullet')->iconButton()->tooltip('Bewegungen')
                    ->modalHeading(fn (Ruecklage $record): string => 'Bewegungen: '.$record->bezeichnung)
                    ->modalContent(fn (Ruecklage $record): View => self::bewegungenAnsicht($record->id))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Schließen'),
                Action::make('bilden')->label('Bilden …')->icon('heroicon-o-arrow-down-tray')->iconButton()->tooltip('Mittel binden')
                    ->recht($pflegen)
                    ->modalHeading(fn (Ruecklage $record): string => 'Bilden: '.$record->bezeichnung)->modalWidth(Dialogbreite::SCHMAL)
                    ->schema(fn (Ruecklage $record): array => [Grid::make(2)->schema([
                        DatePicker::make('stichtag')->label('Stichtag')->required()->live()
                            ->erlaeuterung('Tag, an dem die Bindung wirkt, meist der letzte Tag des Geschäftsjahres. Sein Geschäftsjahr ist das Jahr, aus dessen Mitteln gebildet wird.'),
                        Betragsfeld::make('betrag', 'Betrag')->required()
                            ->erlaeuterung(fn (Get $get): ?string => $record->art === Ruecklagenart::Frei->value ? self::empfehlung($get('stichtag')) : null),
                        self::beschlussfeld()->required(),
                        TextInput::make('begruendung')->label('Bemerkung (optional)')->maxLength(500),
                    ])])
                    ->vorbelegen(fn (Ruecklage $record): array => self::bildenVorbelegung($record))
                    ->modalSubmitActionLabel('Bilden')
                    ->action(fn (array $data, Ruecklage $record) => $this->speichernMitWarnungen(fn (): array => app(Ruecklagen::class)->bilden(
                        $record->id, (string) $data['stichtag'], (string) $data['betrag'], (int) $data['beschluss_id'], $data['begruendung'] ?? null,
                    ), 'Gebildet')),
                Action::make('aufloesen')->label('Auflösen …')->icon('heroicon-o-arrow-up-tray')->iconButton()->tooltip('Bindung aufheben')
                    ->recht($pflegen)
                    ->modalHeading(fn (Ruecklage $record): string => 'Auflösen: '.$record->bezeichnung)->modalWidth(Dialogbreite::SCHMAL)
                    ->schema(fn (Ruecklage $record): array => [Grid::make(2)->schema([
                        Radio::make('art')->label('Grund')->required()->live()->columnSpanFull()->inline()
                            ->options([
                                Bewegungsart::AufloesungVerwendung->value => 'Mittel für den Zweck ausgegeben',
                                Bewegungsart::AufloesungWegfall->value => 'Zweck entfallen (Beschluss)',
                            ]),
                        DatePicker::make('stichtag')->label('Stichtag')->required(),
                        Betragsfeld::make('betrag', 'Betrag')->required()
                            ->erlaeuterung($record->projekt_id !== null
                                ? 'Vorschlag: Ausgaben des Projekts „'.$record->projekt.'“ seit der Bildung, abzüglich schon aufgelöster Beträge, höchstens der Stand.'
                                : 'Ohne Projekt rechnet Fundus nichts vor. Höchstens der Stand.'),
                        self::beschlussfeld()->required(fn (Get $get): bool => $get('art') === Bewegungsart::AufloesungWegfall->value),
                        TextInput::make('begruendung')->label('Bemerkung (optional)')->maxLength(500),
                    ])])
                    ->vorbelegen(fn (Ruecklage $record): array => [
                        'art' => Bewegungsart::AufloesungVerwendung->value,
                        'stichtag' => now()->toDateString(),
                        'betrag' => app(Ruecklagen::class)->vorschlagAufloesung($record->id, now()->toDateString()),
                    ])
                    ->modalSubmitActionLabel('Auflösen')
                    ->action(fn (array $data, Ruecklage $record) => $this->speichernMitWarnungen(fn () => app(Ruecklagen::class)->aufloesen(
                        $record->id, Bewegungsart::from((string) $data['art']), (string) $data['stichtag'], (string) $data['betrag'],
                        self::waehlteId($data['beschluss_id'] ?? null), $data['begruendung'] ?? null,
                    ), 'Aufgelöst')),
                // Bearbeiten-Aktionen sichtbar an der Zeile statt im ⋯-Menü (2.12.2026: Aktionen nicht verstecken), als
                // Symbole wie die übrigen Knöpfe der Zeile, damit sie einzeilig bleibt (UI-Leitbild: kompakt); Tooltip = Beschriftung, ohne Recht der Hinweis darauf
                ...array_map(fn (Action $aktion): Action => $aktion->iconButton()->tooltip($aktion->getTooltip() ?? $aktion->getLabel()), [
                    $this->aendernAbAktion(app(Ruecklagen::class), fn (Ruecklage $record): array => [Grid::make(2)->schema([Gueltigkeitsfelder::ab(), ...self::felder($record->art)])],
                        fn (Ruecklage $record, string $ab, array $data, ?Folgezustaende $folge, ?string $kommentar) => app(Ruecklagen::class)->aendern(
                            $record->id, $ab, (string) $data['bezeichnung'], (string) $data['zweck'],
                            self::waehlteId($data['projekt_id'] ?? null), self::waehlteId($data['beschluss_id'] ?? null), $data['verwendung_bis'] ?? null,
                            $folge, $kommentar,
                        ),
                        werte: fn (Ruecklage $record): array => [
                            'ab' => max(now()->toDateString(), $record->ab),
                            ...$record->only(['bezeichnung', 'zweck', 'projekt_id', 'beschluss_id', 'verwendung_bis']),
                        ],
                        speichern: fn (callable $schritt) => $this->speichernMitWarnungen($schritt))
                        ->recht($pflegen),
                    Action::make('stornieren')->label('Bewegung stornieren …')->icon('heroicon-o-arrow-uturn-left')->link()->color('danger')
                        ->recht($pflegen)
                        ->modalDescription('Eine falsch erfasste Bewegung wird nicht geändert oder gelöscht, sondern mit einer Gegenbuchung aufgehoben (GoBD).')
                        ->schema(fn (Ruecklage $record): array => [
                            Select::make('bewegung_id')->label('Bewegung')->required()->options(self::stornierbar($record->id)),
                            TextInput::make('begruendung')->label('Begründung')->required()->maxLength(500),
                        ])
                        ->modalSubmitActionLabel('Stornieren')
                        ->action(fn (array $data) => $this->speichernMitWarnungen(
                            fn () => app(Ruecklagen::class)->stornieren((int) $data['bewegung_id'], (string) $data['begruendung']), 'Storniert',
                        )),
                ]),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Rücklage anlegen')->icon('heroicon-o-plus')
                    ->recht($pflegen)
                    ->schema([Grid::make(2)->schema([
                        Select::make('art')->label('Art')->options(Ruecklagenart::auswahl())->required()->live()
                            ->erlaeuterung('Zweckrücklage: für ein konkretes Vorhaben (§ 62 Abs. 1 Nr. 1 AO). Wiederbeschaffung: für Ersatz von Geräten (Nr. 2). Freie Rücklage: ohne Zweck, der Höhe nach begrenzt (Nr. 3).'),
                        Gueltigkeitsfelder::ab('Gilt ab'),
                        ...self::felder(null),
                        Betragsfeld::make('betrag', 'Gleich binden (optional)')
                            ->erlaeuterung('Leer lassen, um später über „Bilden …“ zu binden.'),
                        Toggle::make('eroeffnung')->label('Stand aus der Zeit vor Fundus')->live()->inline(false)
                            ->erlaeuterung('Übernimmt einen Stand aus dem alten Kassenbuch als Eröffnung. Statt eines Beschlusses genügt dann ein Nachweis.'),
                        TextInput::make('nachweis')->label('Nachweis')->maxLength(500)->columnSpanFull()
                            ->visible(fn (Get $get): bool => (bool) $get('eroeffnung'))
                            ->placeholder('z. B. Excel-Kassenbuch 2026, Blatt Rücklagen'),
                    ])])
                    ->vorbelegen(['ab' => now()->toDateString(), 'art' => Ruecklagenart::Zweck->value])
                    ->modalSubmitActionLabel('Anlegen')
                    ->action(fn (array $data) => $this->speichernMitWarnungen(fn (): array => $this->anlegen($data), 'Angelegt')),
            ])
            ->emptyStateHeading('Noch keine Rücklagen')
            ->emptyStateDescription('Zum Beispiel „Spielgeräte Pausenhof“ als Zweckrücklage oder eine freie Rücklage zur Sicherung der Vereinsarbeit.'));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string> Warnungen
     */
    private function anlegen(array $data): array
    {
        $dienst = app(Ruecklagen::class);
        $art = Ruecklagenart::from((string) $data['art']);
        $beschluss = self::waehlteId($data['beschluss_id'] ?? null);
        $id = $dienst->anlegen($art, (string) $data['bezeichnung'], (string) $data['zweck'], (string) $data['ab'],
            self::waehlteId($data['projekt_id'] ?? null), $beschluss, $data['verwendung_bis'] ?? null);
        if (blank($data['betrag'] ?? null)) {
            return [];
        }
        if ((bool) ($data['eroeffnung'] ?? false)) {
            $dienst->eroeffnen($id, (string) $data['ab'], (string) $data['betrag'], $beschluss, $data['nachweis'] ?? null);

            return [];
        }
        if ($beschluss === null) {
            throw new \DomainException('Eine Rücklage wird per Vorstandsbeschluss gebildet: Bitte den Beschluss wählen oder den Betrag leer lassen.');
        }

        return $dienst->bilden($id, (string) $data['ab'], (string) $data['betrag'], $beschluss);
    }

    /** @return list<TextInput|Select|DatePicker> */
    private static function felder(?string $art): array
    {
        $istZweck = fn (Get $get): bool => ($art ?? $get('art')) === Ruecklagenart::Zweck->value;

        return [
            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100)->placeholder('z. B. Spielgeräte Pausenhof'),
            TextInput::make('zweck')->label('Zweck')->required()->maxLength(500)->placeholder('z. B. Anschaffung neuer Spielgeräte'),
            Select::make('projekt_id')->label('Projekt (optional)')->searchable()
                ->options(fn (): array => app(Projekte::class)->auswahl())
                ->erlaeuterung('Mit Projekt schlägt Fundus beim Auflösen die Projektausgaben seit der Bildung vor.'),
            self::beschlussfeld(),
            DatePicker::make('verwendung_bis')->label('Verwendung geplant bis')
                ->visible($istZweck)->required($istZweck)
                ->erlaeuterung('Das Finanzamt erwartet bei einer Zweckrücklage eine konkrete Zeitvorstellung. Danach erscheint sie auf der Startseite, solange noch Mittel gebunden sind.'),
        ];
    }

    private static function beschlussfeld(): Select
    {
        return Select::make('beschluss_id')->label('Beschluss')->searchable()
            ->options(fn (): array => app(Beschluesse::class)->auswahl());
    }

    /** @return array<string, mixed> */
    private static function bildenVorbelegung(Ruecklage $record): array
    {
        // Rücklagen bildet man meist zum Jahresende: letzter Tag des laufenden (sonst des nächstliegenden) Geschäftsjahres
        $heute = now()->toDateString();
        $stichtag = (string) (DB::scalar(
            'select (upper(zeitraum) - 1)::text from geschaeftsjahr
              order by (zeitraum @> ?::date) desc, abs(lower(zeitraum) - ?::date) limit 1',
            [$heute, $heute],
        ) ?? $heute);
        $werte = ['stichtag' => $stichtag];
        if ($record->art === Ruecklagenart::Frei->value) {
            $jahr = app(Geschaeftsjahre::class)->zumDatum($stichtag);
            if ($jahr !== null) {
                $werte['betrag'] = number_format(max(0.0, app(Ruecklagen::class)->hoechstbetragFrei((int) $jahr->id)['moeglich']), 2, '.', '');
            }
        }

        return $werte;
    }

    /** Die Empfehlung für eine freie Rücklage als Text für das (i) am Betrag */
    private static function empfehlung(mixed $stichtag): string
    {
        $jahr = is_string($stichtag) && $stichtag !== '' ? app(Geschaeftsjahre::class)->zumDatum($stichtag) : null;
        if ($jahr === null) {
            return 'Für den Stichtag gibt es kein Geschäftsjahr.';
        }
        $h = app(Ruecklagen::class)->hoechstbetragFrei((int) $jahr->id);

        return 'Empfehlung: '.Anzeige::euro(max(0.0, $h['moeglich'])).' noch möglich. '.Ruecklagen::rechnung($h);
    }

    /** @return array<int, string> nicht stornierte Bewegungen, die kein Storno sind */
    private static function stornierbar(int $id): array
    {
        $auswahl = [];
        foreach (app(Ruecklagen::class)->bewegungen($id) as $b) {
            if (! $b->storniert && $b->art !== Bewegungsart::Storno->value) {
                $auswahl[(int) $b->id] = Anzeige::datum($b->stichtag).' · '.Bewegungsart::from($b->art)->bezeichnung().' · '.Anzeige::euro($b->betrag);
            }
        }

        return $auswahl;
    }

    /** Inhalt des Fensters „Bewegungen“ */
    public static function bewegungenAnsicht(int $id): View
    {
        $stand = 0.0;
        $zeilen = [];
        foreach (app(Ruecklagen::class)->bewegungen($id) as $b) {
            $stand += (float) $b->betrag;
            $zeilen[] = [
                'stichtag' => Anzeige::datum($b->stichtag),
                'art' => Bewegungsart::from($b->art)->bezeichnung(),
                'betrag' => Anzeige::euro($b->betrag),
                'stand' => Anzeige::euro(round($stand, 2)),
                'beschluss' => $b->beschluss,
                'begruendung' => $b->begruendung,
                'storniert' => (bool) $b->storniert,
            ];
        }

        return view('filament.seiten.ruecklagenbewegungen', ['zeilen' => $zeilen]);
    }

    private static function waehlteId(mixed $wert): ?int
    {
        return $wert === null || $wert === '' ? null : (int) $wert;
    }

    /** Wie speichern(), aber Warnungen des Dienstes (Liste von Texten) bleiben als Hinweis stehen */
    private function speichernMitWarnungen(callable $schritt, string $erfolg = 'Gespeichert'): void
    {
        $warnungen = [];
        if ($this->regelnBeachten(function () use ($schritt, &$warnungen): void {
            $ergebnis = $schritt();
            $warnungen = is_array($ergebnis) ? $ergebnis : [];
        })) {
            if ($warnungen === []) {
                Notification::make()->success()->title($erfolg)->send();
            } else {
                Notification::make()->warning()->title($erfolg.', bitte prüfen')->body(implode("\n\n", $warnungen))->persistent()->send();
            }
            $this->flushCachedTableRecords();
        }
    }
}
