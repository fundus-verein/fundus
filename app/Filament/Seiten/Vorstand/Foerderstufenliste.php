<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Antraege\Foerderstufen;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Betragsfeld;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * Reiter „Förderstufen“: die Regelliste der Förderrichtlinie (Fachkonzept 13.9, 5.12), heute gültig.
 * Die Liste ist frei definierbar (Entscheidung 18.11.2026). Änderungen gelten ab einem Datum;
 * laufende Anträge werden nach der Fassung am Eingangstag entschieden.
 *
 * Ändern darf, wer Vereinsparameter ändern darf, weil die Stufen wie finanzielle Parameter wirken.
 * Die Grundlage (Beschluss zur Förderrichtlinie) ist Pflicht.
 */
final class Foerderstufenliste extends Listenseite
{
    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static ?string $navigationLabel = 'Förderstufen';

    protected static ?string $title = 'Förderstufen';

    protected static ?int $navigationSort = 9;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'foerderstufen';

    protected static array $rechte = [Recht::AntraegeSehen];

    public function getSubheading(): string
    {
        return 'Die Stufe eines Betrags ist die mit der kleinsten Obergrenze, die ihn umfasst. Es gilt die Fassung am Eingangstag des Antrags.';
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Foerderstufen::class)->liste(now()->toDateString()))
                ->mapWithKeys(fn (\stdClass $s): array => [(string) $s->id => (array) $s]))
            ->columns([
                TextColumn::make('bezeichnung')->label('Stufe'),
                TextColumn::make('bis_betrag')->label('bis Betrag')->alignEnd()
                    ->formatStateUsing(fn (?string $state): string => $state === null ? 'ohne Grenze' : Anzeige::euro($state))
                    ->placeholder('ohne Grenze'),
                Spalte::janein('einzelentscheidung', 'allein entscheidbar'),
                TextColumn::make('hoechstzahl_jahr')->label('höchstens je Antragsteller und Jahr')->placeholder('—'),
                TextColumn::make('nachweis_frist_monate')->label('Nachweis (Monate)'),
                Spalte::datum('ab', 'Gilt seit'),
            ])
            ->recordActions([
                $this->aendernAbAktion(app(Foerderstufen::class), $this->felder(),
                    fn (array $record, string $ab, array $data, ?Folgezustaende $folge, ?string $kommentar) => app(Foerderstufen::class)
                        ->fortschreiben((int) $record['id'], $ab, self::werte($data), $folge, $kommentar),
                    anlass: $this->grundlage())
                    ->recht(Recht::VereinsparameterAendern),
                // Kein Löschen: Entscheidungen verweisen auf die Stufe (Gültigkeitszeit, E-01)
                $this->beendenAktion(fn (array $record, string $ab, ?string $kommentar) => app(Foerderstufen::class)->beenden((int) $record['id'], $ab, $kommentar),
                    'Die Stufe gilt nach diesem Tag nicht mehr. Anträge, die vorher eingegangen sind, werden weiter nach ihr entschieden.', $this->grundlage())
                    ->recht(Recht::VereinsparameterAendern),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Förderstufe anlegen')->icon('heroicon-o-plus')
                    ->recht(Recht::VereinsparameterAendern)
                    ->schema([...$this->felder(), $this->grundlage()])
                    ->vorbelegen(['ab' => now()->toDateString(), 'nachweis_frist_monate' => 3])
                    ->action(fn (array $data) => $this->speichern(function () use ($data): void {
                        $w = self::werte($data);
                        app(Foerderstufen::class)->anlegen($data['ab'], $w['bezeichnung'], $w['bis_betrag'], $w['einzelentscheidung'],
                            $w['hoechstzahl_jahr'], $w['nachweis_frist_monate'], $data['kommentar']);
                    })),
            ])
            ->emptyStateHeading('Keine Förderstufen')
            ->emptyStateDescription('Ohne Förderstufe kann Fundus keine Bewilligung einordnen. Mindestens eine Stufe ohne Obergrenze anlegen.'));
    }

    /** @return list<Component|Field> */
    private function felder(): array
    {
        return [
            Gueltigkeitsfelder::ab(),
            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
            Betragsfeld::make('bis_betrag', 'bis Betrag')
                ->erlaeuterung('Höchstbetrag je Vorhaben in dieser Stufe. Leer = ohne Grenze (die oberste Stufe).'),
            TextInput::make('nachweis_frist_monate')->label('Verwendungsnachweis nach (Monate)')->integer()->minValue(0)->maxValue(60)->required()
                ->erlaeuterung('Vorgabe für die Frist: so viele Monate nach Ende des Vorhabens (ohne Zeitraum: nach dem Beschluss).'),
            Toggle::make('einzelentscheidung')->label('allein entscheidbar')
                ->erlaeuterung('Eine Person mit dem Recht „Kleinförderung entscheiden“ darf allein entscheiden, auch ohne Beratung.'),
            TextInput::make('hoechstzahl_jahr')->label('höchstens je Antragsteller und Jahr')->integer()->minValue(1)
                ->erlaeuterung('Stückelungsschutz für Einzelentscheidungen. Leer = keine Grenze; jede weitere Förderung entscheidet dann der Vorstand.'),
        ];
    }

    private function grundlage(): Textarea
    {
        return Begruendungsfeld::grund(null, 'kommentar', 'Grundlage')->columnSpanFull()
            ->placeholder('z. B. Beschluss V-2027-003 zur Förderrichtlinie');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{bezeichnung: string, bis_betrag: ?string, einzelentscheidung: bool, hoechstzahl_jahr: ?int, nachweis_frist_monate: int}
     */
    private static function werte(array $data): array
    {
        return [
            'bezeichnung' => trim((string) $data['bezeichnung']),
            'bis_betrag' => filled($data['bis_betrag'] ?? null) ? (string) $data['bis_betrag'] : null,
            'einzelentscheidung' => (bool) ($data['einzelentscheidung'] ?? false),
            'hoechstzahl_jahr' => filled($data['hoechstzahl_jahr'] ?? null) ? (int) $data['hoechstzahl_jahr'] : null,
            'nachweis_frist_monate' => (int) $data['nachweis_frist_monate'],
        ];
    }
}
