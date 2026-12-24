<?php

declare(strict_types=1);

namespace App\Filament\Seiten\BeitraegeUndLastschrift;

use App\Beitraege\Mahnstufen;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * Reiter „Mahnstufen“ (Fachkonzept 7.7, 5.12): die Regelliste des Mahnwesens, heute gültig.
 * Bisher nur per Migration gesetzt und nirgends zu sehen (Abgleich „Daten ohne Anzeige“,
 * 26.11.2026). Änderungen gelten ab einem Datum; Mahnungen behalten ihre Stufe.
 *
 * Ändern darf, wer Vereinsparameter ändern darf, weil die Abstände wie Fristen wirken.
 */
final class Mahnstufenliste extends Listenseite
{
    protected static ?string $cluster = BeitraegeUndLastschrift::class;

    protected static ?string $navigationLabel = 'Mahnstufen';

    protected static ?string $title = 'Mahnstufen';

    protected static ?int $navigationSort = 10;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'mahnstufen';

    protected static array $rechte = [Recht::MitgliederSehen, Recht::VereinsparameterAendern];

    public function getSubheading(): string
    {
        return 'Die erste Stufe zählt ab Fälligkeit, jede weitere ab der vorigen Mahnung. Nach der letzten Stufe geht der Fall an den Vorstand.';
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Mahnstufen::class)->liste(now()->toDateString()))
                ->mapWithKeys(fn (\stdClass $s): array => [(string) $s->id => (array) $s]))
            ->columns([
                TextColumn::make('reihenfolge')->label('Nr.')->alignEnd(),
                TextColumn::make('bezeichnung')->label('Stufe'),
                TextColumn::make('abstand_tage')->label('Abstand')->alignEnd()
                    ->formatStateUsing(fn (mixed $state): string => ((int) $state).' Tage'),
                Spalte::datum('ab', 'Gilt seit'),
            ])
            ->recordActions([
                $this->aendernAbAktion(app(Mahnstufen::class), $this->felder(),
                    fn (array $record, string $ab, array $data, ?Folgezustaende $folge, ?string $kommentar) => app(Mahnstufen::class)
                        ->fortschreiben((int) $record['id'], $ab, self::werte($data), $folge, $kommentar),
                    anlass: $this->grundlage())
                    ->recht(Recht::VereinsparameterAendern),
                // Kein Löschen: Mahnungen verweisen auf die Stufe (Gültigkeitszeit, E-01)
                $this->beendenAktion(fn (array $record, string $ab, ?string $kommentar) => app(Mahnstufen::class)->beenden((int) $record['id'], $ab, $kommentar),
                    'Die Stufe gilt nach diesem Tag nicht mehr. Schon verschickte Mahnungen bleiben unverändert.', $this->grundlage())
                    ->recht(Recht::VereinsparameterAendern),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Mahnstufe anlegen')->icon('heroicon-o-plus')
                    ->recht(Recht::VereinsparameterAendern)
                    ->schema([...$this->felder(), $this->grundlage()])
                    ->vorbelegen(['ab' => now()->toDateString(), 'abstand_tage' => 14])
                    ->action(fn (array $data) => $this->speichern(function () use ($data): void {
                        $w = self::werte($data);
                        app(Mahnstufen::class)->anlegen($data['ab'], $w['bezeichnung'], $w['reihenfolge'], $w['abstand_tage'], $data['kommentar']);
                    })),
            ])
            ->emptyStateHeading('Keine Mahnstufen')
            ->emptyStateDescription('Ohne Mahnstufe schlägt Fundus keine Mahnungen vor.'));
    }

    /** @return list<Component|Field> */
    private function felder(): array
    {
        return [
            Gueltigkeitsfelder::ab(),
            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
            TextInput::make('reihenfolge')->label('Nr.')->integer()->minValue(1)->maxValue(9)->required()
                ->erlaeuterung('Die wievielte Mahnung das ist. Jede Nummer gibt es zu einem Tag nur einmal.'),
            TextInput::make('abstand_tage')->label('Abstand (Tage)')->integer()->minValue(1)->maxValue(365)->required()
                ->erlaeuterung('So viele Tage nach der Fälligkeit (erste Stufe) bzw. nach der vorigen Mahnung wird die Stufe vorgeschlagen.'),
        ];
    }

    private function grundlage(): Textarea
    {
        return Begruendungsfeld::grund(null, 'kommentar', 'Grundlage')->columnSpanFull()
            ->placeholder('z. B. Vorstandsbeschluss V-2027-004 zum Mahnwesen');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{bezeichnung: string, reihenfolge: int, abstand_tage: int}
     */
    private static function werte(array $data): array
    {
        return [
            'bezeichnung' => trim((string) $data['bezeichnung']),
            'reihenfolge' => (int) $data['reihenfolge'],
            'abstand_tage' => (int) $data['abstand_tage'],
        ];
    }
}
