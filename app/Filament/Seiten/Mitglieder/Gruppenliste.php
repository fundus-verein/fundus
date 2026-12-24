<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Auswahlfeld;
use App\Filament\Bereiche\Mitglieder;
use App\Filament\Concerns\HatStichtag;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Gruppen\Gruppen;
use App\Mitglieder\GespeicherteFilter;
use App\Models\Gruppe;
use App\Partner\Darstellung;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reiter „Gruppen“ im Bereich Mitglieder (Fachkonzept 5.4.1, 6.4): benannte Personenkreise wie
 * „Helferpool“, „Klassenvertretungen“, „Sponsoren“, wie sie an einem Stichtag bestehen.
 *
 * Sehen: „Mitgliederliste sehen“. Gruppen anlegen, ändern, auflösen: „Freie Merkmale und Gruppen
 * definieren“ (Rechtematrix 4.3). Wer dazugehört, pflegt „Mitglied anlegen und ändern“.
 */
final class Gruppenliste extends Listenseite
{
    use HatStichtag;

    protected static ?string $cluster = Mitglieder::class;

    protected static ?string $navigationLabel = 'Gruppen';

    protected static ?string $title = 'Gruppen';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'gruppen';

    protected static array $rechte = [Recht::MitgliederSehen];

    public function getSubheading(): string
    {
        return 'Stand '.($this->stichtag === null ? 'heute' : 'am '.Darstellung::datum($this->stichtag))
            .' · Personenkreise wie Helferpool oder Klassenvertretungen, mit Zugehörigkeit von–bis.';
    }

    public function table(Table $table): Table
    {
        $definieren = Recht::MerkmaleGruppenDefinieren;

        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => Gruppe::zumStichtag($this->tag()))
            ->defaultSort('bezeichnung')
            ->recordUrl(fn (Gruppe $record): string => Gruppenmitglieder::getUrl(['gruppe' => $record->id, 'stichtag' => $this->stichtag]))
            ->columns([
                TextColumn::make('bezeichnung')->label('Gruppe')->searchable()->sortable()->weight('medium'),
                TextColumn::make('mitglieder')->label('Mitglieder')->alignEnd()->sortable()
                    ->state(fn (Gruppe $record): int => $record->art === 'regelbasiert'
                        ? count(app(Gruppen::class)->mitgliederAm($record->id, $this->tag())) : $record->mitglieder),
                TextColumn::make('filter')->label('Regel')->placeholder('manuell')->limit(30)
                    ->tooltip(fn (Gruppe $record): ?string => $record->art === 'regelbasiert' ? 'Mitglieder werden zum Stichtag aus dem gespeicherten Filter berechnet' : null),
                TextColumn::make('zweck')->label('Zweck')->placeholder('–')->limit(50)->wrap(),
                Spalte::partner('verantwortlich', 'Verantwortlich', 'verantwortlich_id')->limit(24),
                Spalte::datum('seit', 'Seit')->sortable(),
            ])
            ->recordActions([
                Action::make('mitglieder')->label('Mitglieder')->icon('heroicon-o-user-group')->iconButton()->tooltip('Mitglieder')
                    ->url(fn (Gruppe $record): string => Gruppenmitglieder::getUrl(['gruppe' => $record->id, 'stichtag' => $this->stichtag])),
                // Bearbeiten-Aktionen sichtbar an der Zeile statt im ⋯-Menü (2.12.2026: Aktionen nicht verstecken), als
                // Symbole wie die übrigen Knöpfe der Zeile, damit sie einzeilig bleibt (UI-Leitbild: kompakt); Tooltip = Beschriftung, ohne Recht der Hinweis darauf
                ...array_map(fn (Action $aktion): Action => $aktion->iconButton()->tooltip($aktion->getTooltip() ?? $aktion->getLabel()), [
                    $this->aendernAbAktion(app(Gruppen::class), fn (Gruppe $record): array => [Grid::make(2)->schema([
                        Gueltigkeitsfelder::ab(), ...self::felder(),
                        ...($record->art === 'regelbasiert' ? [self::regelfeld()->required()] : []),
                    ])],
                        fn (Gruppe $record, string $ab, array $data, ?Folgezustaende $folge, ?string $kommentar) => app(Gruppen::class)->aendern(
                            $record->id, $ab, (string) $data['bezeichnung'], $data['zweck'] ?? null, self::partnerId($data['verantwortlich_id'] ?? null),
                            $folge, self::partnerId($data['filter_id'] ?? null), $kommentar,
                        ),
                        werte: fn (Gruppe $record): array => $record->only(['bezeichnung', 'zweck', 'verantwortlich_id', 'filter_id']))
                        ->recht($definieren),
                    $this->beendenAktion(fn (Gruppe $record, string $ab, ?string $kommentar) => app(Gruppen::class)->aufloesen($record->id, $ab, $kommentar),
                        'Nach diesem Tag gibt es die Gruppe nicht mehr; alle Zugehörigkeiten enden mit ihr. Wer wann dabei war, bleibt sichtbar (Stichtag).',
                        erfolg: 'Aufgelöst', name: 'aufloesen', label: 'Auflösen …')
                        ->icon('heroicon-o-archive-box-x-mark')
                        ->recht($definieren),
                ]),
            ])
            ->headerActions([
                $this->stichtagAktion('Leer = heute. Zeigt Gruppen und Mitgliederzahlen, wie sie an diesem Tag waren.'),
                Action::make('anlegen')->label('Gruppe anlegen')->icon('heroicon-o-plus')
                    ->recht($definieren)
                    ->schema([Grid::make(2)->schema([Gueltigkeitsfelder::ab('Besteht ab'), ...self::felder(),
                        self::regelfeld()->erlaeuterung('Leer = Mitglieder werden von Hand aufgenommen. Mit Filter: Wer dazugehört, berechnet Fundus zu jedem Stichtag (z. B. „alle aktiven Mitglieder in Mannheim“). Die Art lässt sich später nicht ändern.')])])
                    ->vorbelegen(['ab' => now()->toDateString()])
                    ->modalSubmitActionLabel('Anlegen')
                    ->action(fn (array $data) => $this->speichern(fn () => app(Gruppen::class)->anlegen(
                        (string) $data['bezeichnung'], (string) $data['ab'], $data['zweck'] ?? null, self::partnerId($data['verantwortlich_id'] ?? null),
                        self::partnerId($data['filter_id'] ?? null),
                    ), 'Angelegt')),
            ])
            ->emptyStateHeading('Noch keine Gruppen')
            ->emptyStateDescription('Zum Beispiel „Helferpool“, „Klassenvertretungen“ oder „Sponsoren“.'));
    }

    /** @return list<TextInput|Select|Textarea> */
    private static function felder(): array
    {
        return [
            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100)->placeholder('z. B. Helferpool'),
            Auswahlfeld::partner('verantwortlich_id', 'Verantwortlich'),
            Textarea::make('zweck')->label('Zweck')->rows(2)->columnSpanFull()
                ->placeholder('z. B. Ansprechbar für Schulfest und Arbeitseinsätze'),
        ];
    }

    /** Regel einer regelbasierten Gruppe: ein gespeicherter Filter der Mitgliederliste */
    private static function regelfeld(): Select
    {
        return Select::make('filter_id')->label('Regel (gespeicherter Filter)')->placeholder('keine: manuell gepflegt')
            ->options(fn (): array => app(GespeicherteFilter::class)->auswahl(now()->toDateString()));
    }

    private static function partnerId(mixed $wert): ?int
    {
        return $wert === null || $wert === '' ? null : (int) $wert;
    }
}
