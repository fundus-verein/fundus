<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Protokoll\Erfassung;
use App\Support\Anzeige;
use App\Vorstand\Abstimmungen;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Benutzerkonten;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Reiter „Abstimmungen“ (Fachkonzept 12.3): offene Abstimmungen mit Zwischenstand, die eigene Stimme,
 * Befangenheit und der Schluss mit Beschluss. Abstimmen kann jede stimmberechtigte Person mit dem
 * eigenen Konto (Entscheidung 18.11.2026), auch ohne weiteres Recht; darum sieht den Reiter,
 * wer Beschlüsse sieht oder einer Person zugeordnet ist.
 */
final class Abstimmungsliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static ?string $navigationLabel = 'Abstimmungen';

    protected static ?string $title = 'Abstimmungen';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'abstimmungen';

    public static function canAccess(): bool
    {
        return Gate::allows(Recht::BeschluesseSehen->value)
            || (Auth::id() !== null && app(Benutzerkonten::class)->partnerVon((int) Auth::id(), now()->toDateString()) !== null);
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (array $filters): Collection => $this->zeilen($filters['ansicht']['value'] ?? 'offen'))
            ->columns([
                // Zweizeilig, damit die Liste mit den Knöpfen auf 1280 px passt (24.11.2026)
                ...Spalte::zweizeilig(
                    Spalte::kurz('titel', 'Gegenstand', '18rem')->tooltip(fn (array $record): string => (string) $record['wortlaut']),
                    Spalte::kurz('gremium', 'Gremium'),
                ),
                ...Spalte::zweizeilig(
                    Spalte::kurz('verfahren', 'Verfahren')->formatStateUsing(fn (string $state): string => Abstimmungen::VERFAHREN[$state] ?? $state),
                    Spalte::datum('frist', 'Frist'),
                ),
                ...Spalte::zweizeilig(
                    Spalte::kurz('stand', 'Stand'),
                    Spalte::kurz('meine', 'Meine Stimme')->placeholder('—')
                        ->formatStateUsing(fn (?string $state): string => $state === null ? '—' : (Abstimmungen::STIMMEN[$state] ?? $state)),
                ),
                ...Spalte::zweizeilig(
                    Spalte::status('ergebnis', 'Ergebnis')
                        ->color(fn (string $state): string => match ($state) {
                            'angenommen' => 'success', 'abgelehnt' => 'danger', default => 'gray',
                        })
                        ->erlaeuterung(fn (array $record): string => $record['vermerk']),
                    Spalte::kurz('beschluss', 'Beschluss')->placeholder('—'),
                ),
            ])
            ->filters([
                SelectFilter::make('ansicht')->label('Ansicht')->default('offen')->selectablePlaceholder(false)
                    ->options(['offen' => 'offen', 'geschlossen' => 'geschlossen', 'alle' => 'alle']),
            ])
            ->headerActions([$this->eroeffnenAction()])
            ->recordActions([
                $this->abstimmenAction(),
                $this->befangenheitAction(),
                $this->schliessenAction(),
            ])
            ->emptyStateHeading('Keine Abstimmungen')
            ->emptyStateDescription('Eine Abstimmung eröffnet, wer Gremien und Ämter pflegt. Stimmberechtigt ist, wer am Tag der Eröffnung ein Amt mit Stimmrecht im Gremium hat.'));
    }

    /** @return Collection<string, array{id: int, titel: mixed, wortlaut: mixed, gremium: string, verfahren: mixed, frist: mixed, stand: string, meine: ?string, ergebnis: string, beschluss: mixed, geschlossen: bool, vermerk: string}> */
    private function zeilen(string $ansicht): Collection
    {
        $dienst = app(Abstimmungen::class);
        $ids = DB::table('abstimmung as a')
            ->when($ansicht === 'offen', fn ($query) => $query->whereNull('a.geschlossen_um'))
            ->when($ansicht === 'geschlossen', fn ($query) => $query->whereNotNull('a.geschlossen_um'))
            ->orderByDesc('a.frist')->orderByDesc('a.id')->pluck('a.id');

        return $ids->mapWithKeys(function (mixed $id) use ($dienst): array {
            $a = $dienst->abstimmung((int) $id);
            $stand = $dienst->stand((int) $id);
            $schluss = DB::table('abstimmung as s')->leftJoin('beschluss as b', 'b.id', '=', 's.beschluss_id')
                ->where('s.id', $id)->whereNotNull('s.geschlossen_um')->select('s.angenommen', 'b.nummer', 's.geschlossen_um', 's.geschlossen_von')->first();

            return [(string) $id => [
                'id' => (int) $id,
                'titel' => $a->titel,
                'wortlaut' => $a->wortlaut,
                'gremium' => app(Gremien::class)->auswahl($a->eroeffnet_am)[(int) $a->gremium_id] ?? '',
                'verfahren' => $a->verfahren,
                'frist' => $a->frist,
                'stand' => $stand['text'].($schluss === null && $stand['offen'] !== [] ? ' · offen: '.count($stand['offen']) : ''),
                'meine' => $dienst->eigeneStimme((int) $id),
                'ergebnis' => $schluss === null ? 'läuft' : ($schluss->angenommen ? 'angenommen' : 'abgelehnt'),
                'beschluss' => $schluss?->nummer,
                'geschlossen' => $schluss !== null,
                // Wer eröffnet und wer geschlossen hat (Abgleich „Daten ohne Anzeige“); nie, wer wann abgestimmt hat
                'vermerk' => implode("\n", array_filter([
                    Erfassung::vermerk('Eröffnet', $a->eroeffnet_von ?? null, $a->eroeffnet_um ?? $a->eroeffnet_am, uhrzeit: isset($a->eroeffnet_um)),
                    $schluss === null ? null : Erfassung::vermerk('Geschlossen', $schluss->geschlossen_von, $schluss->geschlossen_um, uhrzeit: true),
                ])),
            ]];
        });
    }

    private function eroeffnenAction(): Action
    {
        return Action::make('eroeffnen')->label('Abstimmung eröffnen')->icon('heroicon-o-plus')
            ->recht(Recht::GremienPflegen)
            ->modalDescription('Stimmberechtigt ist, wer am Tag der Eröffnung ein Amt mit Stimmrecht im Gremium hat. Mehrheit, Beschlussfähigkeit und Umlaufregel kommen aus den Vereinsparametern und bleiben für diese Abstimmung fest.')
            ->schema([
                Select::make('gremium_id')->label('Gremium')->required()
                    ->options(fn (): array => array_filter(app(Gremien::class)->auswahl(now()->toDateString()),
                        fn (int $id): bool => app(Gremien::class)->art($id) !== Gremienart::Mitgliederversammlung, ARRAY_FILTER_USE_KEY)),
                Radio::make('verfahren')->label('Verfahren')->options(Abstimmungen::VERFAHREN)->inline()->required()->live(),
                TextInput::make('titel')->label('Gegenstand')->required()->maxLength(200)->columnSpanFull(),
                Textarea::make('wortlaut')->label('Beschlussvorlage im Wortlaut')->required()->rows(3)->columnSpanFull(),
                DatePicker::make('eroeffnet_am')->label('Eröffnet am')->required(),
                DatePicker::make('frist')->label('Abstimmen bis')->afterOrEqual('eroeffnet_am')
                    ->erlaeuterung('Leer: Sitzung am selben Tag, Umlauf nach dem Vereinsparameter „Frist für Abstimmungen im Umlauf“.'),
                Select::make('mehrheit')->label('Mehrheit')->options(Abstimmungen::MEHRHEIT)->placeholder('wie im Vereinsparameter')
                    ->erlaeuterung('Nur ändern, wenn für diesen Gegenstand eine andere Mehrheit gilt (z. B. Satzung).'),
            ])
            ->vorbelegen(fn (): array => ['eroeffnet_am' => now()->toDateString(), 'verfahren' => 'sitzung',
                'gremium_id' => app(Gremien::class)->organ(Gremienart::Vorstand)])
            ->action(fn (array $data) => $this->speichern(fn () => app(Abstimmungen::class)->eroeffnen(
                (int) $data['gremium_id'], $data['verfahren'], (string) $data['titel'], (string) $data['wortlaut'], $data['eroeffnet_am'],
                $data['frist'] ?? null, filled($data['mehrheit'] ?? null) ? $data['mehrheit'] : null,
            )));
    }

    private function abstimmenAction(): Action
    {
        return Action::make('abstimmen')->label('Abstimmen')->icon('heroicon-o-hand-raised')->button()->size('sm')
            ->visible(fn (array $record): bool => app(Abstimmungen::class)->darfAbstimmen((int) $record['id']))
            ->modalHeading(fn (array $record): string => (string) $record['titel'])
            ->modalDescription(fn (array $record): string => (string) $record['wortlaut'])
            ->schema([
                Radio::make('stimme')->label('Deine Stimme')->options(Abstimmungen::STIMMEN)->inline()->required()
                    ->erlaeuterung('Bis zum Schluss der Abstimmung kannst du deine Stimme ändern; es zählt die letzte.'),
            ])
            ->vorbelegen(fn (array $record): array => ['stimme' => $record['meine']])
            ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Abstimmungen::class)->stimmeAbgeben(
                (int) $record['id'], (string) $data['stimme'],
            )));
    }

    private function befangenheitAction(): Action
    {
        return Action::make('befangenheit')->label('Befangenheit')->modalSubmitActionLabel('Speichern')->icon('heroicon-o-no-symbol')->link()->color('warning')
            ->visible(fn (array $record): bool => ! $record['geschlossen']
                && (Gate::allows(Recht::GremienPflegen->value) || app(Abstimmungen::class)->darfAbstimmen((int) $record['id'])))
            ->modalDescription('Wer befangen ist, stimmt nicht mit; eine schon abgegebene Stimme zählt dann nicht. Betrifft der Gegenstand ein Rechtsgeschäft oder einen Rechtsstreit mit der Person, ist sie ausgeschlossen (§ 34 BGB).')
            ->schema(fn (array $record): array => [
                Select::make('partner_id')->label('Person')->required()
                    ->options(fn (): array => $this->stimmberechtigte((int) $record['id']))
                    ->disabled(! Gate::allows(Recht::GremienPflegen->value))->dehydrated(),
                Radio::make('art')->label('Art')->options(Abstimmungen::BEFANGENHEIT)->required(),
                Begruendungsfeld::korrektur(null)->columnSpanFull(),
            ])
            ->vorbelegen(fn (array $record): array => ['art' => 'freiwillig',
                'partner_id' => app(Benutzerkonten::class)->partnerVon((int) Auth::id(), app(Abstimmungen::class)->abstimmung((int) $record['id'])->eroeffnet_am)])
            ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Abstimmungen::class)->befangenheit(
                (int) $record['id'], (int) $data['partner_id'], (string) $data['art'], (string) $data['begruendung'],
            )));
    }

    private function schliessenAction(): Action
    {
        return Action::make('schliessen')->label('Schließen')->icon('heroicon-o-lock-closed')->link()
            ->visible(fn (array $record): bool => ! $record['geschlossen'])
            ->recht(Recht::GremienPflegen)
            ->modalHeading('Abstimmung schließen und Ergebnis bestätigen')
            ->modalDescription(function (array $record): string {
                $stand = app(Abstimmungen::class)->stand((int) $record['id']);

                $abstimmung = app(Abstimmungen::class)->abstimmung((int) $record['id']);
                $frist = Abstimmungen::fristLaeuft($abstimmung)
                    ? 'Die Frist läuft noch bis '.Anzeige::datum($abstimmung->frist).($stand['offen'] === [] ? '; bis dahin lassen sich Stimmen noch ändern. ' : ', '.(count($stand['offen']) === 1 ? 'eine Stimme fehlt' : count($stand['offen']).' Stimmen fehlen').'. ')
                    : '';

                return $frist.$stand['text'].'. '.($stand['beschlussfaehig'] ? '' : 'Nicht beschlussfähig. ')
                    .($stand['angenommen'] ? 'Angenommen: Fundus legt den Beschluss an.' : 'Nicht angenommen: Es entsteht kein Beschluss.')
                    .($stand['offen'] === [] ? '' : ' Noch nicht abgestimmt: '.implode(', ', $stand['offen']).'.')
                    .' Danach ist nichts mehr änderbar.';
            })
            ->schema(fn (array $record): array => [
                DatePicker::make('am')->label('Beschlossen am')->required(),
                ...(Abstimmungen::fristLaeuft(app(Abstimmungen::class)->abstimmung((int) $record['id']))
                    ? [Begruendungsfeld::grund('Warum vor Ablauf der Frist? Steht im Änderungsprotokoll.')] : []),
            ])
            // Haben schon alle abgestimmt, liegt der Grund auf der Hand
            ->vorbelegen(fn (array $record): array => ['am' => now()->toDateString(),
                'grund' => app(Abstimmungen::class)->stand((int) $record['id'])['offen'] === [] ? 'Alle Stimmberechtigten haben abgestimmt.' : null])
            ->modalSubmitActionLabel('Endgültig schließen')->endgueltig()
            ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Abstimmungen::class)->schliessen(
                (int) $record['id'], $data['am'], $data['grund'] ?? null,
            ), 'Abstimmung geschlossen'));
    }

    /** @return array<int, string> Partner-ID => Name der Stimmberechtigten */
    private function stimmberechtigte(int $id): array
    {
        $am = app(Abstimmungen::class)->abstimmung($id)->eroeffnet_am;

        return collect(DB::select(
            "select s.partner_id, coalesce(
                    (select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = s.partner_id and n.gueltig @> ?::date),
                    (select o.name from organisationsname o where o.partner_id = s.partner_id and o.gueltig @> ?::date)) as name
               from abstimmung_stimmberechtigt s where s.abstimmung_id = ? order by name",
            [$am, $am, $id],
        ))->mapWithKeys(fn (\stdClass $z): array => [(int) $z->partner_id => (string) $z->name])->all();
    }
}
