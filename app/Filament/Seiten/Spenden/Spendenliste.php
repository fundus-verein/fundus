<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Spenden;

use App\Beitraege\Guthaben;
use App\Filament\Auswahlfeld;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Spenden;
use App\Filament\Betragsfeld;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Seiten\Kassenbuch\Kassenbuchformular;
use App\Filament\Seiten\Mitglieder\PartnerAnlegen;
use App\Filament\Tabelle\FiltertNachPartner;
use App\Filament\Tabelle\NachPartner;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Tabelle\Spalte;
use App\Projekte\Projekte;
use App\Protokoll\Erfassung;
use App\Spenden\Dauerspenden;
use App\Spenden\Spenden as Dienst;
use App\Spenden\Verrechnungen;
use App\Spenden\Zuwendungsbestaetigungen;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Reiter „Spenden“ (Fachkonzept 9.1): Geld-, Sach- und Aufwandsspenden. */
final class Spendenliste extends Listenseite implements FiltertNachPartner
{
    use NachPartner;
    use ZeigtZaehler;

    protected static ?string $cluster = Spenden::class;

    protected static ?string $navigationLabel = 'Spenden';

    protected static ?string $title = 'Spenden';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'spenden';

    protected static array $rechte = [Recht::KassenbuchEinzelnSehen];

    protected function getHeaderActions(): array
    {
        $projekt = fn (): Select => Select::make('projekt')->label('Zweckbindung (Projekt)')->searchable()->options(fn (): array => app(Projekte::class)->auswahl());

        return [
            Action::make('ausBuchung')->label('Geldspende erfassen')->icon('heroicon-o-plus')->recht(Recht::KassenbuchBuchen)
                ->modalDescription('Aus einer Einnahme im Kassenbuch. Ohne Person ist die Spende anonym und lässt sich nicht bestätigen.')
                ->schema([
                    Select::make('zeile')->label('Einnahme im Kassenbuch')->required()->searchable()
                        ->options(fn (): array => app(Dienst::class)->buchungszeilen())->getSearchResultsUsing(fn (string $search): array => app(Dienst::class)->buchungszeilen($search))
                        ->getOptionLabelUsing(fn (mixed $value): string => app(Dienst::class)->buchungszeilen()[(int) $value] ?? 'Buchungszeile '.$value),
                    // Vorbelegt mit der Gegenpartei des Kontoumsatzes hinter der gewählten Einnahme
                    PartnerAnlegen::an(Auswahlfeld::partner('partner', 'Spender (leer = anonym)'), Recht::KassenbuchBuchen, fn (Get $get): ?array => PartnerAnlegen::gegenpartei($get('zeile'))),
                    $projekt(),
                    Select::make('vereinbarung')->label('Rate einer Dauerspende')->options(fn (): array => collect(app(Dauerspenden::class)->liste(now()->toDateString()))
                        ->mapWithKeys(fn (\stdClass $v): array => [(int) $v->id => $v->name.', '.Anzeige::euro($v->betrag).' '.Dauerspenden::RHYTHMEN[$v->rhythmus]])->all()),
                ])
                ->action(fn (array $data) => $this->speichern(fn () => app(Dienst::class)->ausBuchung((int) $data['zeile'], self::zahl($data['partner'] ?? null), self::zahl($data['projekt'] ?? null), self::zahl($data['vereinbarung'] ?? null)))),
            ActionGroup::make([
                Action::make('sachspende')->label('Sachspende …')->modalSubmitActionLabel('Sachspende erfassen')->recht(Recht::KassenbuchBuchen)
                    ->schema([
                        PartnerAnlegen::an(Auswahlfeld::partner('partner', 'Spender')->required(), Recht::KassenbuchBuchen),
                        DatePicker::make('datum')->label('Tag')->required()->default(now()->toDateString())->maxDate(now()->toDateString()),
                        Betragsfeld::make('wert', 'Wert')->required(),
                        Textarea::make('sache')->label('Genaue Bezeichnung mit Alter, Zustand, Kaufpreis')->required()->rows(2),
                        Textarea::make('nachweis')->label('Wertnachweis (Rechnung, Gutachten, Marktwert mit Begründung)')->required()->rows(2),
                        Select::make('vermoegen')->label('Herkunft')->required()->options(Dienst::VERMOEGEN),
                        $projekt(),
                        ...self::verrechnungsfelder('sach'),
                    ])
                    ->action(fn (array $data) => $this->speichern(fn () => $this->mitVerrechnung(fn (): int => app(Dienst::class)->sachspende((int) $data['partner'], (string) $data['datum'], (string) $data['wert'], (string) $data['sache'], (string) $data['nachweis'], (string) $data['vermoegen'], self::zahl($data['projekt'] ?? null)), $data))),
                Action::make('verzicht')->label('Aus Auslagenverzicht …')->modalSubmitActionLabel('Spende erfassen')->recht(Recht::KassenbuchBuchen)
                    ->schema([Select::make('antrag')->label('Angenommener Verzicht')->required()->options(fn (): array => app(Dienst::class)->verzichte()), ...self::verrechnungsfelder('aufwand')])
                    ->action(fn (array $data) => $this->speichern(fn () => $this->mitVerrechnung(fn (): int => app(Dienst::class)->ausVerzicht((int) $data['antrag']), $data))),
                Action::make('guthaben')->label('Guthaben umwidmen …')->modalSubmitActionLabel('Als Spende umwidmen')->recht(Recht::KassenbuchBuchen)
                    ->modalDescription('Nur nach Rückfrage bei der Person. Das Guthaben wird aufgehoben und als Spende geführt.')
                    ->schema([
                        Select::make('guthaben')->label('Guthaben')->required()->options(fn (): array => DB::table('guthaben')->whereNull('aufgehoben_am')->orderBy('id')->get(['id', 'partner_id', 'betrag'])
                            ->mapWithKeys(fn (\stdClass $g): array => [(int) $g->id => app(Guthaben::class)->name((int) $g->partner_id).', '.Anzeige::euro($g->betrag)])->all()),
                        Begruendungsfeld::korrektur(null, label: 'Zustimmung der Person (wann, wie)'),
                    ])
                    ->action(fn (array $data) => $this->speichern(fn () => app(Dienst::class)->ausGuthaben((int) $data['guthaben'], (string) $data['begruendung']))),
            ])->label('Weitere')->icon('heroicon-o-chevron-down')->button()->color('gray'),
        ];
    }

    public function table(Table $table): Table
    {
        // Einmal je Seitenaufbau fragen, nicht je Zeile
        $gesperrt = fn (): ?string => once(fn (): ?string => app(Zuwendungsbestaetigungen::class)->gesperrt(now()->toDateString()));

        return $this->mitSpaltenfiltern($table
            ->records(fn (array $filters): Collection => collect(app(Dienst::class)->liste())
                // Zweckbindung ja/nein (Link „davon zweckgebunden“ aus der Statistik, 6.12.2026)
                ->filter(fn (\stdClass $s): bool => match ($filters['zweck']['value'] ?? null) {
                    'gebunden' => $s->projekt_id !== null, 'frei' => $s->projekt_id === null, default => true,
                })
                ->mapWithKeys(fn (\stdClass $s): array => [(string) $s->id => ['stand' => $s->storniert_am === null ? 'erfasst' : 'storniert'] + (array) $s]))
            ->filters([
                SelectFilter::make('zweck')->label('Zweckbindung')->options(['gebunden' => 'zweckgebunden (Projekt)', 'frei' => 'ohne Zweckbindung']),
            ])
            ->columns([
                Spalte::datum('datum', 'Datum'),
                Spalte::partner('name', 'Spender')->placeholder('anonym'),
                TextColumn::make('art')->label('Art')->formatStateUsing(fn (string $state): string => Dienst::ARTEN[$state])
                    // Sachspende: was und wie der Wert belegt ist (§ 10b Abs. 3 EStG); bisher nur gespeichert (Abgleich „Daten ohne Anzeige“)
                    ->description(fn (array $record): ?string => filled($record['sache']) ? Str::limit((string) $record['sache'], 40) : null)
                    ->erlaeuterung(fn (array $record): ?string => implode("\n", array_filter([
                        filled($record['sache']) ? 'Sache: '.$record['sache'] : null,
                        filled($record['wertnachweis']) ? 'Wertnachweis: '.$record['wertnachweis'] : null,
                        filled($record['bemerkung']) ? 'Bemerkung: '.$record['bemerkung'] : null,
                    ])) ?: null),
                Spalte::geld('betrag', 'Betrag'),
                Spalte::kurz('projekt', 'Zweckbindung'),
                TextColumn::make('verrechnung')->label('Verrechnung')->placeholder('–')->formatStateUsing(fn (int $state): string => 'Nr. '.$state)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('bestaetigung')->label('Bestätigung')->placeholder('–'),
                Spalte::status('stand', 'Stand')->color(fn (string $state): string => $state === 'storniert' ? 'danger' : 'success')
                    ->erlaeuterung(fn (array $record): string => implode("\n", array_filter([
                        Erfassung::vermerk('Erfasst', $record['erfasst_von'], $record['erfasst_am']),
                        $record['storniert_am'] === null ? null : Erfassung::vermerk('Storniert', $record['storniert_von'], $record['storniert_am'], $record['storno_grund']),
                    ]))),
            ])
            ->recordActions([
                Action::make('bestaetigen')->label('Bestätigen')->modalSubmitActionLabel('Bestätigung ausstellen')->icon('heroicon-o-document-check')->link()->recht(Recht::KassenbuchBuchen, hindernis: $gesperrt)
                    ->visible(fn (array $record): bool => $record['storniert_am'] === null && $record['bestaetigung'] === null && $record['partner_id'] !== null)
                    ->requiresConfirmation()->modalHeading('Zuwendungsbestätigung ausstellen')->modalDescription('Fundus stellt eine Einzelbestätigung mit fortlaufender Nummer aus und legt sie als PDF ab, zum Ausdrucken und Unterschreiben. Ein Fehler lässt sich danach nur durch Stornieren berichtigen.')
                    ->action(fn (array $record) => $this->speichern(fn () => app(Zuwendungsbestaetigungen::class)->einzeln((int) $record['id']), 'Ausgestellt')),
                Action::make('danken')->label('Danken')->modalSubmitActionLabel('Dank in den Ausgang legen')->icon('heroicon-o-heart')->link()->recht(Recht::KassenbuchBuchen)
                    ->visible(fn (array $record): bool => $record['storniert_am'] === null && $record['partner_id'] !== null && ! $record['gedankt'])
                    ->requiresConfirmation()->modalDescription('Legt den Dank nach der Vorlage „Spendendank“ in den Ausgang.')
                    ->action(fn (array $record) => $this->speichern(fn () => app(Dienst::class)->danken((int) $record['id']), 'Dank im Ausgang')),
                Action::make('verrechnen')->label('Verrechnen …')->icon('heroicon-o-scale')->link()->recht(Recht::KassenbuchBuchen)
                    ->visible(fn (array $record): bool => $record['storniert_am'] === null && $record['art'] !== 'geld' && $record['verrechnung'] === null)
                    ->modalDescription('Bucht die Spende ohne Geldfluss: als Einnahme und in gleicher Höhe als Aufwand, mit Beleg.')
                    ->schema(fn (array $record): array => self::verrechnungsfelder((string) $record['art'], false))
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Verrechnungen::class)->buchen((int) $record['id'], (int) $data['einnahme'], self::zahl($data['ausgabe'] ?? null)), 'Gebucht')),
                Action::make('stornieren')->label('Stornieren …')->icon('heroicon-o-x-mark')->link()->color('danger')->recht(Recht::KassenbuchBuchen)
                    ->visible(fn (array $record): bool => $record['storniert_am'] === null)
                    ->schema([Begruendungsfeld::grund()])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Dienst::class)->stornieren((int) $record['id'], (string) $data['grund']))),
            ])
            // Danken und Bestätigen für alle markierten Spenden (8.12.2026), z. B. nach einem Schulfest
            ->toolbarActions([
                Sammelaktion::jeZeile('alleDanken', 'Danken', ['Dank', 'Danke'], 'in den Ausgang gelegt', fn (array $z) => match (true) {
                    $z['partner_id'] === null => Sammelaktion::ueberspringen('anonym'),
                    $z['storniert_am'] !== null => Sammelaktion::ueberspringen('storniert'),
                    (bool) $z['gedankt'] => Sammelaktion::ueberspringen('schon gedankt'),
                    default => app(Dienst::class)->danken((int) $z['id']),
                })->modalSubmitActionLabel('Dank in den Ausgang legen')->icon('heroicon-o-heart')->recht(Recht::KassenbuchBuchen)
                    ->requiresConfirmation()->modalDescription('Legt je Spende den Dank nach der Vorlage „Spendendank“ in den Ausgang. Anonyme, stornierte und schon bedankte Spenden bleiben aus.'),
                Sammelaktion::jeZeile('alleBestaetigen', 'Bestätigen', ['Bestätigung', 'Bestätigungen'], 'ausgestellt', fn (array $z) => match (true) {
                    $z['partner_id'] === null => Sammelaktion::ueberspringen('anonym'),
                    $z['storniert_am'] !== null => Sammelaktion::ueberspringen('storniert'),
                    $z['bestaetigung'] !== null => Sammelaktion::ueberspringen('schon bestätigt'),
                    default => app(Zuwendungsbestaetigungen::class)->einzeln((int) $z['id']),
                })->modalSubmitActionLabel('Bestätigungen ausstellen')->icon('heroicon-o-document-check')->color('gray')->recht(Recht::KassenbuchBuchen, hindernis: $gesperrt)
                    ->requiresConfirmation()->modalDescription('Stellt je markierter Spende eine Einzelbestätigung aus. Für alle Spenden eines Jahres an eine Person ist die Sammelbestätigung gedacht.'),
            ])
            ->emptyStateHeading('Noch keine Spenden'));
    }

    /**
     * Verrechnung gleich mitbuchen (9.1, 10.3); vorbelegt mit den Kategorien der letzten Verrechnung dieser Art.
     *
     * @return list<Field>
     */
    private static function verrechnungsfelder(string $art, bool $mitSchalter = true): array
    {
        $zuletzt = fn (): array => app(Verrechnungen::class)->zuletzt($art);
        $an = fn (Get $get): bool => ! $mitSchalter || (bool) $get('verrechnen');
        $felder = $mitSchalter ? [Toggle::make('verrechnen')->label('Gleich im Kassenbuch verrechnen')->default(true)->live()
            ->erlaeuterung('Bucht die Spende ohne Geldfluss: als Einnahme und in gleicher Höhe als Aufwand, mit Beleg. Festgeschrieben wird sie später im Kassenbuch.')] : [];
        $felder[] = Select::make('einnahme')->label('Einnahme-Kategorie')->searchable()->required($an)->visible($an)->options(fn (): array => Kassenbuchformular::kategorien())->default(fn (): ?int => $zuletzt()['einnahme']);
        if ($art === 'sach') {
            $felder[] = Select::make('ausgabe')->label('Aufwand-Kategorie')->searchable()->required($an)->visible($an)->options(fn (): array => Kassenbuchformular::kategorien())->default(fn (): ?int => $zuletzt()['ausgabe']);
        }

        return $felder;
    }

    /**
     * @param  \Closure(): int  $spende
     * @param  array<string, mixed>  $data
     */
    private function mitVerrechnung(\Closure $spende, array $data): void
    {
        DB::transaction(function () use ($spende, $data): void {
            $id = $spende();
            if ((bool) ($data['verrechnen'] ?? false)) {
                app(Verrechnungen::class)->buchen($id, (int) $data['einnahme'], self::zahl($data['ausgabe'] ?? null));
            }
        });
    }

    private static function zahl(mixed $wert): ?int
    {
        return filled($wert) ? (int) $wert : null;
    }
}
