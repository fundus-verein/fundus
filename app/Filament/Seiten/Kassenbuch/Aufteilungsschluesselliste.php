<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Filament\Bereiche\Kassenbuch;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Kassenbuch\Aufteilungsschluessel;
use App\Kassenbuch\Sphaere;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reiter „Aufteilungsschlüssel“ (Fachkonzept 10.5, 21.2 E9): Anteile je steuerlicher Sphäre mit
 * „gilt ab“. Beim Buchen gelten die Anteile am Buchungsdatum, und das Ergebnis ist nur ein
 * Vorschlag. Die Summe von 100 % und die erlaubten Sphären prüft die Datenbank (pruefe_anteile).
 */
final class Aufteilungsschluesselliste extends Listenseite
{
    protected static ?string $cluster = Kassenbuch::class;

    protected static ?string $navigationLabel = 'Aufteilungsschlüssel';

    protected static ?string $title = 'Aufteilungsschlüssel';

    protected static ?int $navigationSort = 11;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'aufteilungsschluessel';

    protected static array $rechte = [Recht::FinanzenSummenSehen, Recht::KassenbuchBuchen];

    public function table(Table $table): Table
    {
        $pflegen = Recht::KassenbuchBuchen;

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Aufteilungsschluessel::class)->gueltigAm(now()->toDateString()))
                ->mapWithKeys(fn (\stdClass $s): array => [(string) $s->id => (array) $s]))
            ->columns([
                TextColumn::make('bezeichnung')->label('Bezeichnung'),
                TextColumn::make('anteile')->label('Anteile')
                    ->formatStateUsing(fn (string $state): string => self::anteileText(self::anteile($state))),
                Spalte::datum('ab', 'Gilt seit'),
            ])
            ->recordActions([
                $this->aendernAbAktion(app(Aufteilungsschluessel::class), $this->felder(),
                    fn (array $record, string $ab, array $data, ?Folgezustaende $folge, ?string $kommentar) => app(Aufteilungsschluessel::class)->fortschreiben(
                        (int) $record['id'], $ab,
                        ['bezeichnung' => trim((string) $data['bezeichnung']), 'anteile' => json_encode(self::eingabeanteile($data), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)],
                        $folge, $kommentar,
                    ),
                    werte: fn (array $record): array => ['bezeichnung' => $record['bezeichnung'], ...self::formularanteile(self::anteile((string) $record['anteile']))],
                    beschreibung: 'Gebuchte Zeilen bleiben, wie sie sind. Die neuen Anteile gelten für Buchungen ab dem gewählten Tag.',
                    label: 'Anteile ab …')
                    ->recht($pflegen),
                $this->beendenAktion(fn (array $record, string $ab, ?string $kommentar) => app(Aufteilungsschluessel::class)->beenden((int) $record['id'], $ab, $kommentar),
                    'Der Schlüssel wird nach diesem Tag nicht mehr vorgeschlagen. Kategorien, die ihn dann noch vorschlagen, müssen vorher umgestellt werden.')
                    ->recht($pflegen),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Schlüssel anlegen')->icon('heroicon-o-plus')
                    ->recht($pflegen)
                    ->schema($this->felder())
                    ->vorbelegen(['ab' => now()->toDateString()])
                    ->action(fn (array $data) => $this->speichern(fn () => app(Aufteilungsschluessel::class)->anlegen(
                        (string) $data['ab'], trim((string) $data['bezeichnung']), self::eingabeanteile($data),
                    ))),
            ])
            ->paginated(false)
            ->emptyStateHeading('Noch keine Aufteilungsschlüssel')
            ->emptyStateDescription('Ein Schlüssel verteilt gemischte Kosten auf die Sphären, z. B. „Fest“ für Standgebühren.'));
    }

    /** @return list<Component|Field> */
    private function felder(): array
    {
        $anteile = [];
        foreach (self::sphaeren() as $schluessel => $bezeichnung) {
            $anteile[] = TextInput::make('anteil_'.$schluessel)->label($bezeichnung)->numeric()->minValue(0)->maxValue(100)
                ->step(0.01)->suffix('%');
        }

        return [
            Gueltigkeitsfelder::ab(),
            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
            Grid::make(2)->schema($anteile),
        ];
    }

    /** @return array<string, string> nur die steuerlichen Sphären; nur sie dürfen in einem Schlüssel stehen */
    private static function sphaeren(): array
    {
        return once(fn (): array => DB::table('sphaere')->where('steuerlich', true)->orderBy('reihenfolge')
            ->pluck('bezeichnung', 'schluessel')->all());
    }

    /** @return array<string, float> */
    private static function anteile(string $json): array
    {
        /** @var array<string, int|float> $werte */
        $werte = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return array_map(floatval(...), $werte);
    }

    /** @param  array<string, float>  $anteile */
    private static function anteileText(array $anteile): string
    {
        $teile = [];
        foreach (self::sphaeren() as $schluessel => $bezeichnung) {
            if (isset($anteile[$schluessel])) {
                $teile[] = $bezeichnung.' '.number_format($anteile[$schluessel], fmod($anteile[$schluessel], 1.0) === 0.0 ? 0 : 2, ',', '.').' %';
            }
        }

        return implode(' · ', $teile);
    }

    /**
     * @param  array<string, float>  $anteile
     * @return array<string, float>
     */
    private static function formularanteile(array $anteile): array
    {
        $felder = [];
        foreach ($anteile as $schluessel => $wert) {
            $felder['anteil_'.$schluessel] = $wert;
        }

        return $felder;
    }

    /**
     * Leere und Null-Felder fallen weg (ein Anteil muss über 0 liegen).
     *
     * @param  array<string, mixed>  $data
     * @return array<value-of<Sphaere>, float>
     */
    private static function eingabeanteile(array $data): array
    {
        $anteile = [];
        foreach (Sphaere::cases() as $sphaere) {
            $wert = $data['anteil_'.$sphaere->value] ?? null;
            if ($wert !== null && $wert !== '' && (float) $wert !== 0.0) {
                // Auch eine nicht steuerliche Sphäre käme hier nur an, wenn jemand das Formular umgeht;
                // die Datenbank lehnt sie dann ab (pruefe_anteile).
                $anteile[$sphaere->value] = round((float) $wert, 2);
            }
        }

        return $anteile;
    }
}
