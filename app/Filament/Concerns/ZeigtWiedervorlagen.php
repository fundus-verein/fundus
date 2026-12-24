<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Begruendungsfeld;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Tabelle\Spalte;
use App\Filament\Wiedervorlagedialog;
use App\Support\Anzeige;
use App\Wiedervorlagen\Bezug;
use App\Wiedervorlagen\Wiedervorlagen;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * Die Tabelle der Wiedervorlagen (Fachkonzept 6.4, 12.2), gemeinsam für Start › Wiedervorlagen und Vorstand › Aufgaben.
 * Auswahl Meine / Alle / Erledigt; Zeilenaktionen Erledigt, Später, Ändern, Entfällt, Wieder öffnen. Erledigt, Später
 * und Entfällt gibt es auch für alle markierten Zeilen (8.12.2026), etwa nach einer Sitzung oder einem Urlaub.
 *
 * Die Seite legt fest, ob sie nur Vorstandssachen zeigt (nurVorstand()) und kann über die Adresse einen Bezug setzen
 * ($bezug, $bezugId), etwa aus dem Dialog einer Akte „in der Liste“.
 */
trait ZeigtWiedervorlagen
{
    /** null: alle; true: nur Vorstand */
    abstract protected static function nurVorstand(): ?bool;

    /** Was die Liste beim Öffnen zeigt; die Seite kann es überschreiben */
    protected static function standardAuswahl(): string
    {
        return 'meine';
    }

    protected function wiedervorlagenTabelle(Table $table): Table
    {
        $gesperrt = fn (): bool => ! Wiedervorlagen::darfSchreiben();
        $offen = fn (array $record): bool => $record['status'] === 'offen';
        $spaeter = fn (string $name, string $label, \Closure $datum): Action => Action::make($name)->label($label)
            ->action(fn (array $record) => $this->speichern(fn () => app(Wiedervorlagen::class)->verschieben((int) $record['id'], $datum()), 'Verschoben'));

        return $this->mitSpaltenfiltern($table
            ->records(fn (array $filters): Collection => collect(app(Wiedervorlagen::class)->liste(
                (string) ($filters['auswahl']['value'] ?? static::standardAuswahl()), static::nurVorstand(), Bezug::tryFrom((string) $this->bezug), $this->bezugId,
            ))->mapWithKeys(fn (\stdClass $w): array => [(string) $w->id => self::zeile($w)]))
            ->filters([
                SelectFilter::make('auswahl')->label('Zeigen')->default(static::standardAuswahl())->selectablePlaceholder(false)
                    ->options(['meine' => 'meine offenen', 'alle' => 'alle offenen', 'erledigt' => 'erledigt oder entfallen']),
            ])
            ->columns([
                Spalte::datum('datum', 'Am')
                    ->color(fn (array $record): ?string => $record['faellig'] ? 'danger' : null)->weight(fn (array $record): ?string => $record['faellig'] ? 'semibold' : null),
                TextColumn::make('titel')->label('Was')->weight('medium')->wrap()
                    ->description(fn (array $record): ?string => $record['beschreibung']),
                TextColumn::make('woran')->label('Woran')->html()->wrap()->placeholder('–'),
                TextColumn::make('wer')->label('Zuständig'),
                TextColumn::make('stand')->label('Stand')->wrap()->toggleable(),
            ])
            ->recordActions([
                Action::make('erledigt')->label('Erledigt')->icon('heroicon-o-check')->iconButton()->color('success')->visible($offen)->disabled($gesperrt)
                    ->action(fn (array $record) => $this->speichern(fn () => app(Wiedervorlagen::class)->erledigen((int) $record['id']),
                        $record['wiederholung'] !== null ? 'Erledigt, die nächste ist angelegt' : 'Erledigt')),
                ActionGroup::make([
                    $spaeter('morgen', 'morgen', fn (): string => now()->addDay()->toDateString()),
                    $spaeter('woche', 'in einer Woche', fn (): string => now()->addWeek()->toDateString()),
                    $spaeter('monat', 'in einem Monat', fn (): string => now()->addMonthNoOverflow()->toDateString()),
                    Action::make('datum')->label('anderes Datum …')->modalSubmitActionLabel('Datum ändern')->disabled($gesperrt)->schema([DatePicker::make('datum')->label('Neues Datum')->required()])
                        ->vorbelegen(fn (array $record): array => ['datum' => $record['datum'] ?? now()->toDateString()])
                        ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Wiedervorlagen::class)->verschieben((int) $record['id'], (string) $data['datum']), 'Verschoben')),
                ])->label('Später')->icon('heroicon-o-arrow-uturn-right')->iconButton()->tooltip('Später')->visible($offen),
                Action::make('aendern')->label('Ändern')->icon('heroicon-o-pencil')->iconButton()->visible($offen)->disabled($gesperrt)
                    ->schema(fn (array $record): array => Wiedervorlagedialog::felder(vorstand: (bool) $record['vorstand'], bearbeiten: true))
                    ->vorbelegen(fn (array $record): array => Wiedervorlagedialog::ausZeile($record))
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Wiedervorlagen::class)->aendern((int) $record['id'], $data))),
                Action::make('entfaellt')->label('Entfällt …')->modalSubmitActionLabel('Als entfallen vermerken')->icon('heroicon-o-x-mark')->iconButton()->color('gray')->visible($offen)->disabled($gesperrt)
                    ->modalDescription(fn (array $record): ?string => $record['wiederholung'] !== null ? 'Die Wiederholung endet damit.' : null)
                    ->schema([Begruendungsfeld::grund()])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Wiedervorlagen::class)->entfaellt((int) $record['id'], (string) $data['grund']))),
                Action::make('oeffnen')->label('Wieder öffnen')->icon('heroicon-o-arrow-path')->iconButton()->color('gray')->disabled($gesperrt)
                    ->visible(fn (array $record): bool => ! $offen($record))->requiresConfirmation()->modalDescription('Der Eintrag steht wieder unter „offen“, mit seinem bisherigen Datum.')
                    ->action(fn (array $record) => $this->speichern(fn () => app(Wiedervorlagen::class)->wiederOeffnen((int) $record['id']))),
            ])
            ->toolbarActions($this->wiedervorlagenSammelaktionen($gesperrt))
            ->headerActions([
                Action::make('anlegen')->label($this->nurVorstand() === true ? 'Aufgabe anlegen' : 'Wiedervorlage anlegen')->icon('heroicon-o-plus')->disabled($gesperrt)
                    ->schema(Wiedervorlagedialog::felder(vorstand: static::nurVorstand() === true))
                    ->vorbelegen(fn (): array => Wiedervorlagedialog::vorbelegung() + (static::nurVorstand() === true ? ['vorstand' => true] : []))
                    ->modalSubmitActionLabel('Anlegen')
                    ->action(fn (array $data) => $this->speichern(fn () => app(Wiedervorlagen::class)->anlegen(
                        $data + (static::nurVorstand() === true ? ['vorstand' => true] : [])), 'Angelegt')),
            ])
            ->emptyStateHeading('Keine Wiedervorlagen'));
    }

    /**
     * Sammelaktionen: dieselben Dienstaufrufe wie in der Zeile; nicht mehr offene Zeilen werden übersprungen.
     *
     * @param  \Closure(): bool  $gesperrt
     * @return list<BulkAction>
     */
    private function wiedervorlagenSammelaktionen(\Closure $gesperrt): array
    {
        $einheit = static::nurVorstand() === true ? ['Aufgabe', 'Aufgaben'] : ['Wiedervorlage', 'Wiedervorlagen'];
        $offen = fn (array $zeile, \Closure $schritt): mixed => $zeile['status'] === 'offen' ? $schritt() : Sammelaktion::ueberspringen('ist nicht mehr offen');
        $titel = fn (array $zeile): string => (string) $zeile['titel'];

        return [
            Sammelaktion::jeZeile('alleErledigt', 'Erledigt', $einheit, 'erledigt',
                fn (array $zeile): mixed => $offen($zeile, fn () => app(Wiedervorlagen::class)->erledigen((int) $zeile['id'])), $titel)
                ->icon('heroicon-o-check')->color('success')->disabled($gesperrt),
            Sammelaktion::jeZeile('alleVerschieben', 'Später …', $einheit, 'verschoben',
                fn (array $zeile, array $data): mixed => $offen($zeile, fn () => app(Wiedervorlagen::class)->verschieben((int) $zeile['id'], (string) $data['datum'])), $titel)
                ->icon('heroicon-o-arrow-uturn-right')->disabled($gesperrt)
                ->modalHeading('Markierte verschieben')->modalSubmitActionLabel('Verschieben')
                ->schema([DatePicker::make('datum')->label('Neues Datum')->required()->default(now()->addWeek()->toDateString())]),
            Sammelaktion::jeZeile('alleEntfallen', 'Entfällt …', $einheit, 'entfallen',
                fn (array $zeile, array $data): mixed => $offen($zeile, fn () => app(Wiedervorlagen::class)->entfaellt((int) $zeile['id'], (string) $data['grund'])), $titel)->modalSubmitActionLabel('Als entfallen vermerken')
                ->icon('heroicon-o-x-mark')->color('gray')->disabled($gesperrt)
                ->modalHeading('Markierte entfallen lassen')->modalDescription('Wiederholungen enden damit.')
                ->schema([Begruendungsfeld::grund()]),
        ];
    }

    /** @return array<string, mixed> */
    private static function zeile(\stdClass $w): array
    {
        $woran = array_map(fn (array $b): string => e($b['art']).' '.($b['url'] !== null
            ? '<a class="underline" href="'.e($b['url']).'">'.e($b['name']).'</a>' : e($b['name'])), $w->bezuege);
        $zusatz = array_filter([
            $w->wiederholung !== null ? '↻ '.Wiedervorlagen::WIEDERHOLUNG[$w->wiederholung] : null,
            $w->vorstand ? 'nur Vorstand' : null,
            $w->bemerkung,
        ]);

        return (array) $w + [
            'woran' => $woran === [] ? null : implode('<br>', $woran),
            'beschreibung' => $zusatz === [] ? null : implode(' · ', $zusatz),
            'stand' => $w->status === 'offen' ? 'offen' : Wiedervorlagen::STATUS[$w->status].' am '.Anzeige::datum(substr((string) $w->abgeschlossen_am, 0, 10))
                .($w->grund !== null ? ': '.$w->grund : ''),
        ];
    }
}
