<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Antraege\Antraege;
use App\Antraege\Antragsarten;
use App\Antraege\Antragsstatus;
use App\Antraege\Foerderrichtlinie;
use App\Antraege\Verwendungsnachweise;
use App\Filament\Auswahlfeld;
use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Betragsfeld;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Filterbausteine;
use App\Filament\Tabelle\Spalte;
use App\Models\Partner;
use App\Partner\Partnerverwaltung;
use App\Support\Anzeige;
use App\Support\Suche\Suchmuster;
use App\Vorstand\Besetzungen;
use App\Vorstand\Gremienart;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reiter „Anträge“ (Fachkonzept 13): alle Förderanträge mit Status, offenen Rückfragen und Betreuer.
 * Ein Klick öffnet die Antragsakte. Antragsteller müssen keine Mitglieder sein (13.1); ein neuer
 * Antragsteller wird beim Erfassen als Partner angelegt.
 */
final class Antragsliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static ?string $navigationLabel = 'Anträge';

    protected static ?string $title = 'Anträge';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'antraege';

    /** Der aktuelle Status eines Antrags `a` (letztes Ereignis, 13.4) */
    public const LETZTER_STATUS = '(select s.status from antrag_status s where s.antrag_id = a.id order by s.id desc limit 1)';

    /** Antrag `a` hat eine unbeantwortete Rückfrage, deren Frist vor dem Tag (?) abgelaufen ist (13.5) */
    public const RUECKFRAGE_UEBERFAELLIG = 'exists (select 1 from rueckfrage r where r.antrag_id = a.id and r.frist < ?::date
        and not exists (select 1 from rueckfrage_antwort w where w.rueckfrage_id = r.id))';

    /** Antrag `a` hat eine erfasste Auszahlung, über deren Freigabe noch niemand entschieden hat (13.7, I63) */
    public const AUSZAHLUNG_FREIZUGEBEN = 'exists (select 1 from antrag_auszahlung z where z.antrag_id = a.id
        and z.freigabe_am is null)';

    protected static array $rechte = [Recht::AntraegeSehen];

    /** Fördermittel des laufenden Jahres (13.7 Fördermittelübersicht, 13.8 Fördervolumen) */
    public function getSubheading(): string
    {
        $richtlinie = app(Foerderrichtlinie::class);
        $heute = now()->toDateString();
        $bewilligt = 'bewilligt '.Anzeige::euro($richtlinie->bewilligt(now()->year))
            .', ausgezahlt '.Anzeige::euro($richtlinie->ausgezahlt(now()->year));
        $volumen = $richtlinie->volumen($heute);

        return 'Fördermittel '.now()->year.': '.($volumen === null
            ? $bewilligt.', kein Fördervolumen festgelegt'
            : 'Volumen '.Anzeige::euro($volumen).', '.$bewilligt.', verfügbar '.Anzeige::euro((string) $richtlinie->verfuegbar($heute)));
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (?string $search, array $filters): Collection => collect($this->antraege($search, $filters))
                ->mapWithKeys(fn (\stdClass $a): array => [(string) $a->id => (array) $a]))
            ->searchable()
            ->searchPlaceholder('Nummer, Titel, Antragsteller …')
            ->filters([
                SelectFilter::make('ansicht')->label('Ansicht')->default('offen')
                    ->options(['offen' => 'Offen (noch nicht entschieden)', 'ueberfaellig' => 'Rückfrage überfällig', 'entschieden' => 'Entschieden oder beendet',
                        'auszahlung' => 'Auszahlung freizugeben', 'nachweis' => 'Verwendungsnachweis überfällig']),
                SelectFilter::make('status')->label('Status')->options(Antragsstatus::auswahl()),
                SelectFilter::make('art')->label('Antragsart')->options(fn (): array => app(Antragsarten::class)->auswahl(now()->toDateString())),
                SelectFilter::make('jahr')->label('Jahr')
                    ->options(fn (): array => DB::table('antrag')->distinct()->orderByDesc('jahr')->pluck('jahr', 'jahr')->all()),
                // Ziele der Links aus der Statistik (6.12.2026): Förderungen zählen Bewilligungen nach Beschlussdatum
                // und Auszahlungen nach Auszahlungstag, nicht nach Antragsjahr (Fachkonzept 16)
                SelectFilter::make('entschieden')->label('Entschieden im Jahr')->options(fn (): array => Filterbausteine::jahre('beschluss', 'gefasst_am')),
                SelectFilter::make('ergebnis')->label('Ergebnis')->options(['bewilligt' => 'bewilligt (auch teilweise)', 'abgelehnt' => 'abgelehnt']),
                SelectFilter::make('ausgezahlt')->label('Ausgezahlt im Jahr')->options(fn (): array => Filterbausteine::jahre('antrag_auszahlung', 'ausgezahlt_am')),
            ])
            ->columns([
                TextColumn::make('nummer')->label('Nr.'),
                Spalte::datum('eingang_am', 'Eingang'),
                Spalte::partner('antragsteller', 'Antragsteller', 'antragsteller_id')->wrap()
                    ->description(fn (array $record): string => Antraege::EMPFAENGERART[$record['empfaengerart']] ?? ''),
                TextColumn::make('titel')->label('Titel')->wrap()
                    ->description(fn (array $record): string => $record['antragsart'].((int) $record['version'] > 1 ? " · Version {$record['version']}" : '')),
                TextColumn::make('betrag')->label('Beantragt')->alignEnd()->placeholder('–')
                    ->formatStateUsing(fn (?string $state): string => $state === null ? '–' : Anzeige::euro($state)),
                TextColumn::make('betreuer')->label('Betreuer')->placeholder('–'),
                Spalte::status('status', 'Status', Antragsstatus::class)
                    ->description(fn (array $record): ?string => (int) $record['rueckfragen'] > 0
                        ? $record['rueckfragen'].' Rückfrage'.((int) $record['rueckfragen'] > 1 ? 'n' : '').' offen' : null),
            ])
            ->recordUrl(fn (array $record): string => Antragsakte::getUrl(['antrag' => $record['id']]))
            ->headerActions([$this->erfassen()])
            ->emptyStateHeading('Keine Anträge')
            ->emptyStateDescription('Förderanträge von Schulen, Gruppen und Einzelpersonen, auch von Nichtmitgliedern.'));
    }

    private function erfassen(): Action
    {
        $art = fn (string $wert): \Closure => fn (Get $get): bool => $get('antragsteller_art') === $wert;

        return Action::make('erfassen')->label('Antrag erfassen')->icon('heroicon-o-plus')
            ->recht(Recht::AntraegeBearbeiten)
            ->modalWidth(Dialogbreite::NORMAL)->modalSubmitActionLabel('Erfassen')
            ->modalDescription('Die Nummer vergibt Fundus. Der Antrag steht danach auf „eingereicht“; ändert der Antragsteller später Inhalte, entsteht eine neue Version.')
            // Ohne eigenes Grid: Der Dialog ist schon zweispaltig (filament.teile.kompakt)
            ->schema([
                Radio::make('antragsteller_art')->label('Antragsteller')->inline()->live()->required()
                    ->options(['vorhanden' => 'schon in Fundus', 'organisation' => 'neue Organisation', 'person' => 'neue Person']),
                Auswahlfeld::partner('antragsteller_id', 'Antragsteller suchen')->required()->visible($art('vorhanden')),
                TextInput::make('organisation')->label('Name der Organisation')->required()->maxLength(200)->visible($art('organisation'))
                    ->placeholder('z. B. Grundschule am Park'),
                TextInput::make('vorname')->label('Vorname')->required()->maxLength(100)->visible($art('person')),
                TextInput::make('nachname')->label('Nachname')->required()->maxLength(100)->visible($art('person')),
                TextInput::make('email')->label('E-Mail (optional)')->email()->maxLength(200)
                    ->visible(fn (Get $get): bool => in_array($get('antragsteller_art'), ['organisation', 'person'], true)),
                Select::make('antragsart_id')->label('Antragsart')->required()
                    ->options(fn (): array => app(Antragsarten::class)->auswahl(now()->toDateString())),
                DatePicker::make('eingang_am')->label('Eingegangen am')->required(),
                Select::make('empfaengerart')->label('Empfängerart')->required()->options(Antraege::EMPFAENGERART)
                    ->erlaeuterung('Wohin Geld fließen darf, regelt das Gemeinnützigkeitsrecht. Die Vorprüfung kann das korrigieren.'),
                TextInput::make('titel')->label('Titel des Vorhabens')->required()->maxLength(200),
                Betragsfeld::make('betrag', 'Beantragter Betrag'),
                Textarea::make('beschreibung')->label('Beschreibung')->required()->rows(3)->columnSpanFull(),
                TextInput::make('zielgruppe')->label('Zielgruppe (optional)')->maxLength(200),
                Select::make('betreuer_id')->label('Antragsbetreuer (optional)')->searchable()
                    ->options(fn (): array => self::vorstandsmitglieder()),
                DatePicker::make('zeitraum_ab')->label('Vorhaben von'),
                DatePicker::make('zeitraum_bis')->label('Vorhaben bis einschließlich')->afterOrEqual('zeitraum_ab'),
                Textarea::make('finanzierungsplan')->label('Kosten- und Finanzierungsplan (optional)')->rows(2)->columnSpanFull(),
            ])
            ->vorbelegen(['antragsteller_art' => 'vorhanden', 'eingang_am' => now()->toDateString(), 'empfaengerart' => 'koerperschaft',
                'antragsart_id' => app(Antragsarten::class)->id('projektfoerderung')])
            ->action(function (array $data): void {
                $id = null;
                if ($this->regelnBeachten(function () use ($data, &$id): void {
                    $id = DB::transaction(fn (): int => app(Antraege::class)->erfassen(
                        $this->antragsteller($data), (int) $data['antragsart_id'], $data['eingang_am'], $data['empfaengerart'],
                        (string) $data['titel'], (string) $data['beschreibung'],
                        betrag: filled($data['betrag'] ?? null) ? (string) $data['betrag'] : null,
                        zielgruppe: $data['zielgruppe'] ?? null,
                        zeitraumAb: $data['zeitraum_ab'] ?? null,
                        zeitraumBis: $data['zeitraum_bis'] ?? null,
                        finanzierungsplan: $data['finanzierungsplan'] ?? null,
                        betreuerId: filled($data['betreuer_id'] ?? null) ? (int) $data['betreuer_id'] : null,
                    ));
                })) {
                    Notification::make()->success()->title('Antrag erfasst')->send();
                    $this->redirect(Antragsakte::getUrl(['antrag' => $id]));
                }
            });
    }

    /** @param  array<string, mixed>  $data */
    private function antragsteller(array $data): int
    {
        $partner = app(Partnerverwaltung::class);
        $email = filled($data['email'] ?? null) ? (string) $data['email'] : null;

        return match ($data['antragsteller_art']) {
            'organisation' => $partner->organisationAnlegen($data['eingang_am'], ['name' => trim((string) $data['organisation'])],
                email: $email, kommentar: 'Antragsteller'),
            'person' => $partner->personAnlegen($data['eingang_am'], ['vorname' => trim((string) $data['vorname']), 'nachname' => trim((string) $data['nachname'])],
                email: $email, kommentar: 'Antragsteller'),
            default => (int) $data['antragsteller_id'],
        };
    }

    /**
     * Antragsbetreuer ist in der Regel ein Vorstandsmitglied (13.6): die heutigen Amtsträger zuerst.
     *
     * @return array<int, string>
     */
    public static function vorstandsmitglieder(): array
    {
        $auswahl = [];
        foreach (app(Besetzungen::class)->am(now()->toDateString(), Gremienart::Vorstand) as $b) {
            $auswahl[(int) $b->partner_id] ??= "{$b->name} ({$b->amt})";
        }

        return $auswahl;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<\stdClass>
     */
    private function antraege(?string $search, array $filters): array
    {
        $heute = now()->toDateString();
        $bedingungen = [];
        $werte = [];

        // Suchsprache (V14)
        if (($muster = Suchmuster::aus($search)) !== null) {
            [$sql, $b] = $muster->sql(['a.nummer', 'v.titel', 'p.anzeigename']);
            $bedingungen[] = $sql;
            array_push($werte, ...$b);
        }
        $wert = fn (string $filter): ?string => filled($filters[$filter]['value'] ?? null) ? (string) $filters[$filter]['value'] : null;
        $offen = implode(', ', array_map(fn (string $s): string => "'{$s}'", self::offeneStatus()));
        if ($wert('ansicht') === 'offen') {
            $bedingungen[] = "s.status in ({$offen})";
        } elseif ($wert('ansicht') === 'entschieden') {
            $bedingungen[] = "s.status not in ({$offen})";
        } elseif ($wert('ansicht') === 'ueberfaellig') {
            $bedingungen[] = self::RUECKFRAGE_UEBERFAELLIG;
            $werte[] = $heute;
        } elseif ($wert('ansicht') === 'auszahlung') {
            $bedingungen[] = self::AUSZAHLUNG_FREIZUGEBEN;
        } elseif ($wert('ansicht') === 'nachweis') {
            $bedingungen[] = '('.Verwendungsnachweise::UEBERFAELLIG.')';
            $werte[] = $heute;
        }
        if (($status = $wert('status')) !== null) {
            $bedingungen[] = 's.status = ?';
            $werte[] = $status;
        }
        if (($art = $wert('art')) !== null) {
            $bedingungen[] = 'a.antragsart_id = ?';
            $werte[] = (int) $art;
        }
        if (($jahr = $wert('jahr')) !== null) {
            $bedingungen[] = 'a.jahr = ?';
            $werte[] = (int) $jahr;
        }
        $entschieden = $wert('entschieden');
        $ergebnis = $wert('ergebnis');
        if ($entschieden !== null || $ergebnis !== null) {
            $bedingungen[] = "exists (select 1 from antrag_entscheidung e join beschluss b on b.id = e.beschluss_id where e.antrag_id = a.id
                and (?::int is null or extract(year from b.gefasst_am) = ?::int)
                and (?::text is null or e.ergebnis = any(case ?::text when 'bewilligt' then array['bewilligt', 'teilbewilligt'] else array[?::text] end)))";
            array_push($werte, $entschieden, $entschieden, $ergebnis, $ergebnis, $ergebnis);
        }
        if (($ausgezahlt = $wert('ausgezahlt')) !== null) {
            $bedingungen[] = "exists (select 1 from antrag_auszahlung x where x.antrag_id = a.id and x.freigabe_ergebnis = 'freigegeben'
                and extract(year from x.ausgezahlt_am) = ?)";
            $werte[] = (int) $ausgezahlt;
        }
        $wo = $bedingungen === [] ? '' : 'where '.implode(' and ', $bedingungen);

        $partner = Partner::zumStichtag($heute);

        return array_values(DB::select(
            "select a.id, a.nummer, a.eingang_am::text as eingang_am, a.jahr, p.anzeigename as antragsteller, a.antragsteller_id,
                    az.bezeichnung as antragsart, a.empfaengerart, b.anzeigename as betreuer,
                    v.version, v.titel, v.betrag::text as betrag, s.status,
                    (select count(*) from rueckfrage r where r.antrag_id = a.id
                        and not exists (select 1 from rueckfrage_antwort w where w.rueckfrage_id = r.id)) as rueckfragen
               from antrag a
               join antragsart_zustand az on az.antragsart_id = a.antragsart_id and az.gueltig @> a.eingang_am
               join lateral (select * from antrag_version v where v.antrag_id = a.id order by v.version desc limit 1) v on true
               join lateral (select status from antrag_status s where s.antrag_id = a.id order by s.id desc limit 1) s on true
               left join ({$partner->toSql()}) p on p.id = a.antragsteller_id
               left join ({$partner->toSql()}) b on b.id = a.betreuer_id
               {$wo}
              order by a.eingang_am desc, a.id desc",
            [...$partner->getBindings(), ...$partner->getBindings(), ...$werte],
        ));
    }

    /** @return list<string> */
    public static function offeneStatus(): array
    {
        return array_values(array_map(fn (Antragsstatus $s): string => $s->value,
            array_filter(Antragsstatus::cases(), fn (Antragsstatus $s): bool => $s->offen())));
    }
}
