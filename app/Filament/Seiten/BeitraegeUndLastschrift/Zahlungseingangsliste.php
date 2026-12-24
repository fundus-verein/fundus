<?php

declare(strict_types=1);

namespace App\Filament\Seiten\BeitraegeUndLastschrift;

use App\Beitraege\Guthaben;
use App\Beitraege\Zahlungseingaenge;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Betragsfeld;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Querverweise;
use App\Filament\Tabelle\FiltertNachPartner;
use App\Filament\Tabelle\NachPartner;
use App\Filament\Tabelle\Spalte;
use App\Kassenbuch\Betrag;
use App\Lastschrift\Bankverbindungen;
use App\Partner\Dublettensuche;
use App\Protokoll\Erfassung;
use App\Support\Anzeige;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/**
 * Reiter „Zahlungseingänge“ im Bereich Beiträge & Lastschrift (Fachkonzept 7.5, E-34): gebuchte Eingänge
 * (Überweisungen, Bareinzahlungen) offenen Forderungen zuordnen.
 *
 * Gezeigt werden Eingänge mit noch nicht zugeordnetem Rest. Fundus schlägt passende Forderungen
 * vor (Mitgliedsnummer im Verwendungszweck, IBAN, Name, Betrag); zugeordnet wird erst auf
 * Bestätigung. Ohne Vorschlag ist ein Eingang meist keine Beitragszahlung (Spende, Zuschuss) und
 * steht nur in der Ansicht „alle“. Eingänge aus festgeschriebenen Buchungen bekommen keinen Vorschlag mehr
 * (10.12.2026); zuordnen lassen sie sich in „alle“ weiter von Hand. Eine falsche Zuordnung wird mit Grund aufgehoben.
 *
 * Die Regeln stehen in App\Beitraege\Zahlungseingaenge und im Trigger zahlung_pruefen.
 */
final class Zahlungseingangsliste extends Listenseite implements FiltertNachPartner
{
    use NachPartner;
    use ZeigtZaehler;

    protected static ?string $cluster = BeitraegeUndLastschrift::class;

    protected static ?string $navigationLabel = 'Zahlungseingänge';

    protected static ?string $title = 'Zahlungseingänge';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'zahlungseingaenge';

    #[Url]
    public ?string $von = null;

    #[Url]
    public ?string $bis = null;

    /** auch Eingänge ohne Vorschlag und schon ganz zugeordnete zeigen */
    #[Url]
    public bool $alle = false;

    /** @var list<array<string, mixed>>|null je Anfrage einmal gerechnet */
    private ?array $zeilen = null;

    /** Zuordnen braucht Kassenbuch und Mitglieder: der Eingang ist Kassenbuch, die Forderung gehört einem Mitglied. */
    public static function canAccess(): bool
    {
        return Gate::allows(Recht::KassenbuchEinzelnSehen->value) && Gate::allows(Recht::MitgliederSehen->value);
    }

    public function mount(): void
    {
        $this->von ??= now()->subDays(self::tage())->toDateString();
        $this->bis ??= now()->toDateString();
    }

    public function table(Table $table): Table
    {
        $bankdaten = Gate::allows(Recht::BankdatenSehen->value);
        $buchen = Recht::KassenbuchBuchen;

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect($this->zeilen())->keyBy('id'))
            ->emptyStateHeading($this->alle ? 'Keine Eingänge im Zeitraum' : 'Keine Eingänge mit Vorschlag')
            ->emptyStateDescription($this->alle ? null : 'Eingänge ohne passende Forderung (z. B. Spenden) stehen unter „alle Eingänge“.')
            ->columns([
                Spalte::datum('buchungstag', 'Tag')
                    ->url(fn (array $record): ?string => Querverweise::kontoumsatz((int) $record['id']))
                    ->description(fn (array $record): string => (string) $record['geldkonto']),
                Spalte::partner('gegenpartei_name', 'Zahler')->wrap()
                    ->description(fn (array $record): ?string => $record['gegenpartei_iban'] === null ? null
                        : ($bankdaten ? Bankverbindungen::ibanAnzeigen((string) $record['gegenpartei_iban']) : substr((string) $record['gegenpartei_iban'], 0, 4).' … '.substr((string) $record['gegenpartei_iban'], -4))),
                TextColumn::make('verwendungszweck')->label('Verwendungszweck')->placeholder('–')->wrap()->limit(80),
                Spalte::geld('betrag', 'Betrag'),
                Spalte::geld('rest', 'nicht zugeordnet')
                    ->color(fn (string $state): ?string => Betrag::cent($state) === 0 ? 'success' : null)
                    ->description(fn (array $record): ?string => $record['aufgehoben'] === [] ? null
                        : (count($record['aufgehoben']) === 1 ? '1 Zuordnung aufgehoben' : count($record['aufgehoben']).' Zuordnungen aufgehoben'))
                    // Grund und Person einer Aufhebung stehen sonst nur im Protokoll (Abgleich „Daten ohne Anzeige“)
                    ->erlaeuterung(fn (array $record): ?string => $record['aufgehoben'] === [] ? null : implode("\n", $record['aufgehoben'])),
                // Festgeschriebene Buchungen bekommen keinen Vorschlag (10.12.2026), von Hand geht es weiter
                TextColumn::make('vorschlag')->label('Vorschlag')->wrap()->placeholder('–')
                    ->state(fn (array $record): ?string => $record['vorschlaege'] === [] ? ($record['festgeschrieben'] && Betrag::cent((string) $record['rest']) > 0 ? 'festgeschrieben, nur von Hand' : null)
                        : $record['vorschlaege'][0]['text'])
                    ->color(fn (array $record): ?string => $record['vorschlaege'] === [] ? 'gray' : null)
                    ->description(fn (array $record): ?string => $record['vorschlaege'] === [] ? null
                        : implode(', ', $record['vorschlaege'][0]['gruende']).(count($record['vorschlaege']) > 1 ? ' (+'.(count($record['vorschlaege']) - 1).' weitere)' : '')),
            ])
            ->recordActions([
                Action::make('zuordnen')->label('Zuordnen')->icon('heroicon-o-link')->link()
                    ->visible(fn (array $record): bool => Betrag::cent((string) $record['rest']) > 0)
                    ->recht($buchen)
                    ->modalHeading(fn (array $record): string => 'Zuordnen: '.Anzeige::euro((string) $record['rest']).' von '.($record['gegenpartei_name'] ?? 'unbekannt'))
                    ->modalDescription('Je Forderung entsteht eine Zahlung; die Forderung gilt dann als (teilweise) bezahlt. Bleibt ein Rest, lässt er sich einer weiteren Forderung zuordnen.')
                    ->modalWidth(Dialogbreite::NORMAL)
                    ->vorbelegen(fn (array $record): array => self::zuordnenVorbelegung((string) $record['rest'], $record['vorschlaege'][0] ?? null))
                    ->schema(fn (array $record): array => self::zuordnenFelder((int) $record['id'], (string) $record['rest']))
                    ->modalSubmitActionLabel('Zuordnen')
                    ->action(function (array $data, array $record): void {
                        $kommentar = filled($data['kommentar'] ?? null) ? (string) $data['kommentar'] : null;
                        if ($this->regelnBeachten(fn () => app(Zahlungseingaenge::class)->zuordnen((int) auth()->id(), (int) $record['id'],
                            (int) $data['forderung'], (string) $data['betrag'], $kommentar))) {
                            Notification::make()->success()->title('Zahlung zugeordnet')->send();
                            $this->neuLaden();
                        }
                    }),
                Action::make('guthaben')->label('Rest als Guthaben')->icon('heroicon-o-wallet')->link()
                    ->visible(fn (array $record): bool => Betrag::cent((string) $record['rest']) > 0)
                    ->recht($buchen)
                    ->modalHeading(fn (array $record): string => 'Rest als Guthaben: '.Anzeige::euro((string) $record['rest']))
                    ->modalDescription('Eine Überzahlung bleibt als Guthaben des Zahlers stehen, erscheint im Mitgliedskonto und wird mit seiner nächsten Forderung verrechnet.')
                    ->vorbelegen(fn (array $record): array => ['partner' => $record['zahler'][0] ?? null, 'betrag' => (string) $record['rest']])
                    ->schema(fn (array $record): array => [
                        Select::make('partner')->label('Guthaben für')->required()->searchable()
                            ->options(fn (): array => collect(array_unique($record['zahler']))
                                ->mapWithKeys(fn (int $p): array => [$p => app(Guthaben::class)->name($p) ?? 'Partner '.$p])->all())
                            ->getSearchResultsUsing(fn (string $search): array => app(Guthaben::class)->partnerSuchen($search))
                            ->getOptionLabelUsing(fn ($value): ?string => app(Guthaben::class)->name((int) $value)),
                        Grid::make(2)->schema([
                            Betragsfeld::make('betrag', 'Betrag')->required(),
                            Textarea::make('bemerkung')->label('Bemerkung (optional)')->rows(1),
                        ]),
                    ])
                    ->modalSubmitActionLabel('Vermerken')
                    ->action(function (array $data, array $record): void {
                        $bemerkung = filled($data['bemerkung'] ?? null) ? (string) $data['bemerkung'] : null;
                        if ($this->regelnBeachten(fn () => app(Guthaben::class)->vermerken((int) auth()->id(), (int) $record['id'], (int) $data['partner'],
                            (string) $data['betrag'], $bemerkung))) {
                            Notification::make()->success()->title('Guthaben vermerkt')->send();
                            $this->neuLaden();
                        }
                    }),
                Action::make('aufheben')->label('Zuordnung aufheben')->icon('heroicon-o-x-mark')->link()->color('danger')
                    ->visible(fn (array $record): bool => $record['aufhebbar'] !== [])
                    ->recht($buchen)
                    ->modalDescription('Die Zahlung bzw. das Guthaben bleibt mit Grund im Protokoll; die Forderung ist danach wieder offen. Ein Guthaben lässt sich erst aufheben, wenn nichts mehr davon verrechnet ist. Lastschriftzahlungen gehen über die Rücklastschrift.')
                    ->schema(fn (array $record): array => [
                        Select::make('zahlung')->label('Zuordnung')->required()->options($record['aufhebbar'])
                            ->default(count($record['aufhebbar']) === 1 ? array_key_first($record['aufhebbar']) : null),
                        Begruendungsfeld::grund(),
                    ])
                    ->modalSubmitActionLabel('Aufheben')
                    ->action(function (array $data): void {
                        $wahl = (string) $data['zahlung'];
                        $id = (int) substr($wahl, 1);
                        if ($this->regelnBeachten(fn () => str_starts_with($wahl, 'g')
                            ? app(Guthaben::class)->aufheben((int) auth()->id(), $id, (string) $data['grund'])
                            : app(Zahlungseingaenge::class)->aufheben((int) auth()->id(), $id, (string) $data['grund']))) {
                            Notification::make()->success()->title('Zuordnung aufgehoben')->send();
                            $this->neuLaden();
                        }
                    }),
            ])
            ->headerActions([
                // Alle Forderungen mit Zahlungen, Gutschriften und Ausbuchungen (6.12.2026; eigene Liste ohne Reiter)
                Action::make('alleForderungen')->label('Alle Forderungen')->icon('heroicon-o-table-cells')->color('gray')
                    ->visible(fn (): bool => Forderungsliste::canAccess())->url(fn (): string => Forderungsliste::getUrl()),
                Action::make('zeitraum')->label(fn (): string => 'Eingänge '.Anzeige::datum((string) $this->von).' bis '.Anzeige::datum((string) $this->bis))->modalSubmitActionLabel('Anzeigen')
                    ->icon('heroicon-o-calendar')->color('gray')
                    ->schema([Grid::make(2)->schema([
                        DatePicker::make('von')->label('von')->required(),
                        DatePicker::make('bis')->label('bis')->required()->afterOrEqual('von'),
                    ])])
                    ->vorbelegen(fn (): array => ['von' => $this->von, 'bis' => $this->bis])
                    ->action(function (array $data): void {
                        $this->von = (string) $data['von'];
                        $this->bis = (string) $data['bis'];
                        $this->neuLaden();
                    }),
                Action::make('rueckzahlungen')->label('Guthaben zurückzahlen')->icon('heroicon-o-arrow-uturn-left')->color('gray')->url(Guthabenrueckzahlungsliste::getUrl())->visible(fn (): bool => Guthabenrueckzahlungsliste::canAccess()),
                Action::make('verrechnen')->label(fn (): string => 'Guthaben verrechnen ('.count(app(Guthaben::class)->vorschlaege()).')')
                    ->icon('heroicon-o-arrows-right-left')
                    ->visible(fn (): bool => app(Guthaben::class)->vorschlaege() !== [])
                    ->recht($buchen)
                    ->modalDescription('Je Guthaben die älteste offene Forderung desselben Zahlers. Reicht ein Guthaben für mehrere Forderungen, verrechnet Fundus der Reihe nach weiter. Jede Verrechnung ist eine Zahlung aus dem ursprünglichen Eingang und lässt sich mit Grund aufheben.')
                    ->modalWidth(Dialogbreite::NORMAL)
                    ->schema([CheckboxList::make('guthaben')->label('Verrechnen')->required()
                        ->options(fn (): array => collect(app(Guthaben::class)->vorschlaege())->mapWithKeys(fn (array $v): array => [$v['guthaben_id'] => sprintf('%s: %s mit %s, fällig %s',
                            $v['name'] ?? 'Partner '.$v['partner_id'], Anzeige::euro($v['betrag']), $v['bezug'], Anzeige::datum($v['faellig_am']))])->all())
                        ->default(fn (): array => array_column(app(Guthaben::class)->vorschlaege(), 'guthaben_id'))])
                    ->modalSubmitActionLabel('Verrechnen')
                    ->action(function (array $data): void {
                        $gewaehlt = array_values(array_map('intval', (array) ($data['guthaben'] ?? [])));
                        $anzahl = 0;
                        if ($this->regelnBeachten(function () use (&$anzahl, $gewaehlt): void {
                            $anzahl = app(Guthaben::class)->verrechnenNachVorschlag((int) auth()->id(), $gewaehlt);
                        })) {
                            Notification::make()->success()->title("{$anzahl} Verrechnungen")->send();
                            $this->neuLaden();
                        }
                    }),
                Action::make('ansicht')->label(fn (): string => $this->alle ? 'Nur mit Vorschlag' : 'Alle Eingänge')
                    ->icon('heroicon-o-funnel')->color('gray')
                    ->action(function (): void {
                        $this->alle = ! $this->alle;
                        $this->neuLaden();
                    }),
            ]));
    }

    /** Anzahl der offenen Eingänge mit Vorschlag im eingestellten Zeitraum (Arbeitsliste). */
    public static function anzahlMitVorschlag(): int
    {
        $dienst = app(Zahlungseingaenge::class);

        return count(array_filter($dienst->vorschlaegeFuer($dienst->offen(now()->subDays(self::tage())->toDateString(), now()->toDateString()), 1)));
    }

    /** Wie weit Liste und Startseite zurückschauen: Vereinsparameter statt fester 90 Tage (Code-Scan 19.11.2026). */
    private static function tage(): int
    {
        return (int) app(Vereinsparameter::class)->wert('beitrag.zahlungseingaenge_tage', now()->toDateString());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function zeilen(): array
    {
        if ($this->zeilen !== null) {
            return $this->zeilen;
        }
        $dienst = app(Zahlungseingaenge::class);
        $eingaenge = $dienst->offen((string) $this->von, (string) $this->bis, $this->alle);
        $vorschlaege = $dienst->vorschlaegeFuer(array_values(array_filter($eingaenge, fn (\stdClass $u): bool => Betrag::cent((string) $u->rest) > 0)));

        $ids = array_map(fn (\stdClass $u): int => (int) $u->id, $eingaenge);
        $zuordnungen = $dienst->zuordnungen($ids);
        $guthaben = $dienst->guthaben($ids);
        $zeilen = [];
        foreach ($eingaenge as $u) {
            $zeile = (array) $u;
            $zeile['vorschlaege'] = $vorschlaege[(int) $u->id] ?? [];
            $zeile['aufhebbar'] = [];
            $zeile['aufgehoben'] = [];
            $zeile['zahler'] = [];
            foreach ($zuordnungen[(int) $u->id] ?? [] as $z) {
                if ($z->aufgehoben !== true && $z->zahlweg !== 'lastschrift') {
                    $zeile['aufhebbar']['z'.$z->id] = ($z->guthaben_id === null ? '' : 'Verrechnung mit Guthaben, ').$z->bezug.': '.Anzeige::euro((string) $z->betrag);
                    $zeile['zahler'][] = (int) $z->schuldner_partner_id;
                }
                if ($z->aufgehoben === true) {
                    $zeile['aufgehoben'][] = $z->bezug.' '.Anzeige::euro((string) $z->betrag).': '
                        .Erfassung::vermerk('aufgehoben', $z->aufgehoben_von, $z->aufgehoben_am, $z->aufhebungsgrund);
                }
            }
            foreach ($guthaben[(int) $u->id] ?? [] as $g) {
                if ($g->aufgehoben !== true) {
                    $zeile['aufhebbar']['g'.$g->id] = 'Guthaben '.Anzeige::euro((string) $g->betrag).' (übrig '.Anzeige::euro((string) $g->rest).')';
                } else {
                    $zeile['aufgehoben'][] = 'Guthaben '.Anzeige::euro((string) $g->betrag).': '
                        .Erfassung::vermerk('aufgehoben', $g->aufgehoben_von, $g->aufgehoben_am, $g->aufhebungsgrund);
                }
            }
            $zeile['partner_id'] = $this->zahler($zeile['zahler'], $u);
            // Ohne Vorschlag nur in „alle“, außer es ist schon etwas zugeordnet: dann ist der Rest meist eine Überzahlung
            if (! $this->alle && $zeile['vorschlaege'] === [] && ! (Betrag::cent((string) $u->rest) > 0 && $zeile['zahler'] !== [])) {
                continue;
            }
            $zeilen[] = $zeile;
        }

        return $this->zeilen = $zeilen;
    }

    /**
     * Der Zahler gilt als bekannt (Name wird zum Link, Abkürzung A4), wenn genau eine Person zugeordnet ist oder,
     * ohne Zuordnung, genau eine Person das Konto hat. Teilen sich mehrere das Konto (Familie), bleibt es offen.
     *
     * @param  list<int>  $zugeordnet
     */
    private function zahler(array $zugeordnet, \stdClass $u): ?int
    {
        $zugeordnet = array_values(array_unique($zugeordnet));
        if ($zugeordnet !== []) {
            return count($zugeordnet) === 1 ? $zugeordnet[0] : null;
        }
        $inhaber = app(Dublettensuche::class)->gleichesKonto($u->gegenpartei_iban, null, (string) $u->buchungstag);

        return count($inhaber) === 1 ? $inhaber[0]['id'] : null;
    }

    private function neuLaden(): void
    {
        $this->zeilen = null;
        $this->resetTable();
    }

    /** Vorschlag: so viel, wie offen ist, höchstens der Rest des Eingangs */
    /**
     * Dialog „Zuordnen“: Forderung und Betrag. Auch im Fenster einer Buchung im Kassenbuch (27.11.2026), darum hier
     * einmal, damit beide Stellen dasselbe tun.
     *
     * @return list<Select|Grid>
     */
    public static function zuordnenFelder(int $kontoumsatzId, string $rest): array
    {
        return [
            Select::make('forderung')->label('Forderung')->required()->live()->searchable()
                ->options(fn (): array => collect(app(Zahlungseingaenge::class)->vorschlaege($kontoumsatzId))
                    ->mapWithKeys(fn (array $v): array => [$v['forderung_id'] => $v['text'].' (offen '.$v['offen'].' €; '.implode(', ', $v['gruende']).')'])->all())
                ->getSearchResultsUsing(fn (string $search): array => app(Zahlungseingaenge::class)->suchen($search))
                ->getOptionLabelUsing(fn ($value): ?string => app(Zahlungseingaenge::class)->suchen('', 2000)[(int) $value] ?? null)
                ->afterStateUpdated(fn ($state, $set) => $set('betrag', filled($state)
                    ? self::vorschlagBetrag($rest, app(Zahlungseingaenge::class)->offenerBetrag((int) $state)) : null))
                ->hintIcon('heroicon-o-information-circle', 'Vorschläge nach Mitgliedsnummer im Verwendungszweck, IBAN, Name und Betrag. Andere offene Forderungen per Suche nach Name, Nummer oder Bezug.'),
            Grid::make(2)->schema([
                Betragsfeld::make('betrag', 'Betrag')->required(),
                Begruendungsfeld::kommentar(),
            ]),
        ];
    }

    /**
     * Vorbelegung des Dialogs „Zuordnen“: der beste Vorschlag und so viel vom Rest, wie dort offen ist.
     *
     * @param  array{forderung_id: int, offen: string}|null  $vorschlag
     * @return array{forderung: int|null, betrag: string|null}
     */
    public static function zuordnenVorbelegung(string $rest, ?array $vorschlag): array
    {
        return ['forderung' => $vorschlag['forderung_id'] ?? null, 'betrag' => self::vorschlagBetrag($rest, $vorschlag['offen'] ?? null)];
    }

    private static function vorschlagBetrag(string $rest, ?string $offen): ?string
    {
        if ($offen === null) {
            return null;
        }

        return Betrag::euro(min(Betrag::cent($rest), Betrag::cent($offen)));
    }
}
