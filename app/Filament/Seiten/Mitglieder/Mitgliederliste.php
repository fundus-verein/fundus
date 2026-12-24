<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Datenschutz\Verarbeitungssperren;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Mitglieder;
use App\Filament\Concerns\HatStichtag;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Dialogbreite;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Spaltenfilter\Spaltenfilter;
use App\Filament\Spaltenfilter\Spaltenfiltern;
use App\Filament\Tabelle\Blaetterliste;
use App\Filament\Tabelle\Filterbausteine;
use App\Filament\Tabelle\MitStammdatenfeldern;
use App\Filament\Tabelle\Sammelnachricht;
use App\Filament\Tabelle\Spalte;
use App\Filament\Tabelle\Stammdatenspalten;
use App\Filament\Wiedervorlagedialog;
use App\Gruppen\Gruppen;
use App\Kommunikation\AndererWeg;
use App\Listen\Stammdatenfeld;
use App\Listen\Stammdatenfelder;
use App\Merkmale\Merkmale;
use App\Mitglieder\Beendigungsgrund;
use App\Mitglieder\GespeicherteFilter;
use App\Mitglieder\Kuendigungsbestaetigungen;
use App\Mitglieder\Kuendigungsrechner;
use App\Mitglieder\Massenaenderungen;
use App\Mitglieder\Mitgliederfilter;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\Statusanzeige;
use App\Models\Mitgliedschaft;
use App\Models\Partner;
use App\Partner\Listenbearbeitung;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnertyp;
use App\Portal\Portalstatus;
use App\Portal\Portalzugang;
use App\Support\Anzeige;
use App\Wiedervorlagen\Bezug;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/**
 * Reiter „Mitglieder“: alle Mitgliedschaften, wie sie an einem Stichtag waren (Vorgabe: heute).
 * Vorgabe des Filters sind die laufenden (beantragt, aktiv, ruhend); ehemalige über den Filter.
 *
 * Aufgenommen wird in der Partneransicht („Mitgliedschaft aufnehmen“), weil zu jeder
 * Mitgliedschaft ein Partner gehört und es ihn vielleicht schon gibt (Dubletten vermeiden).
 */
final class Mitgliederliste extends Listenseite
{
    use Aufnahmedialog;
    use HatStichtag;
    use MitStammdatenfeldern;
    use Spaltenfiltern {
        spaltenfilter as automatischeSpaltenfilter;
        // Die Stammdatenfelder bestimmen, welche Spalten ohne Trichter bleiben und was der Export nachlädt
        MitStammdatenfeldern::ohneSpaltenfilter insteadof Spaltenfiltern;
        MitStammdatenfeldern::exportVorbereiten insteadof Spaltenfiltern;
    }
    use ZeigtZaehler;

    protected static ?string $cluster = Mitglieder::class;

    protected static ?string $navigationLabel = 'Mitglieder';

    protected static ?string $title = 'Mitglieder';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'mitgliedschaften';

    /**
     * Filter in der Adresse, damit Links (z. B. die Arbeitslisten der Startseite) eine
     * gefilterte Liste öffnen und sich eine Ansicht als Lesezeichen merken lässt.
     *
     * @var array<string, mixed>|null
     */
    #[Url]
    public ?array $tableFilters = null;

    protected static array $rechte = [Recht::MitgliederSehen];

    /**
     * Auswahl in Klartext (6.4): was die Liste gerade zeigt, mit Stichtag und Trefferzahl.
     * Dieselbe Zeile steht an einem gespeicherten Filter und später an Massenaktionen (I69).
     */
    public function getSubheading(): string
    {
        $definition = $this->definition();
        $treffer = Mitgliederfilter::anwenden(Verarbeitungssperren::ausblenden(Mitgliedschaft::zumStichtag($this->tag()), 'mitgliedschaft.partner_id'), $definition, $this->tag())->count();

        return Mitgliederfilter::klartext($definition, $this->tag(), $treffer)
            .' · Kündigung laut Satzung: '.app(Kuendigungsrechner::class)->regel($this->tag());
    }

    /**
     * Definition der gerade gesetzten Filter (ohne Suche). Dazu die Trichter auf Felder des Feldkatalogs, die in
     * gespeicherte Filter dürfen (Stammdatenfeld::speicherbar); die übrigen gelten nur in der Liste.
     *
     * @return array<string, mixed>
     */
    private function definition(): array
    {
        $felder = array_filter($this->stammdatenfelder(), fn (Stammdatenfeld $f): bool => $f->speicherbar);

        return Mitgliederfilter::ausTabellenfiltern($this->tableFilters)
            + Mitgliederfilter::pruefen(['felder' => array_intersect_key($this->spaltenauswahl, $felder)]);
    }

    /**
     * Filter im Spaltenkopf wie in Excel (20.11.2026). Jeder ist nur eine zweite Oberfläche für
     * einen der Filter unten; gespeicherte Filter und Links gelten darum unverändert.
     *
     * @return array<string, Spaltenfilter>
     */
    public function spaltenfilter(): array
    {
        // Eigene Zuordnung zu den Filament-Filtern; übrige Spalten (Nr.) automatisch
        return [
            'anzeigename' => Spaltenfilter::text('name', 'anzeigename'),
            // Häkchen nach der Anzeige: „aktiv“ und „aktiv/gekündigt“ getrennt (20.11.2026)
            'statusanzeige' => Spaltenfilter::werte('status', 'statusanzeige', beschriftung: fn (string $wert): string => Statusanzeige::tryFrom($wert)?->bezeichnung() ?? $wert),
            // Die Liste zeigt den Namen der Mitgliedsart, der Filter rechnet mit ihrer ID
            'mitgliedsart' => Spaltenfilter::werte('mitgliedsart', werte: function (Builder $query): array {
                $namen = DB::query()->fromSub($query->toBase()->reorder(), 't')->whereNotNull('t.mitgliedsart')
                    ->select('t.mitgliedsart as name')->selectRaw('count(*) as anzahl')->groupBy('t.mitgliedsart')->pluck('anzahl', 'name');
                $werte = [];
                foreach (app(Mitgliedsarten::class)->auswahl($this->tag()) as $id => $name) {
                    if (isset($namen[$name])) {
                        $werte[(string) $id] = [$name, (int) $namen[$name]];
                    }
                }

                return $werte;
            }),
            'eintritt' => Spaltenfilter::jahre('eintritt', 'extract(year from t.eintritt::date)'),
            // Gespeichert ist der erste Tag danach; die Liste zeigt den letzten Tag
            'austritt' => Spaltenfilter::jahre('austritt', 'extract(year from t.austritt::date - 1)'),
            'strasse' => Spaltenfilter::text('strasse', 'strasse')->leer('ohne', 'strasse'),
            'ort' => Spaltenfilter::text('ort', 'ort')->textFeld('ort'),
            'email' => Spaltenfilter::text('email', 'email')->leer('ohne', 'email'),
            'telefon' => Spaltenfilter::text('telefon', 'telefon')->leer('ohne', 'telefon'),
        ] + ($this->portalAktiv() ? [
            'portal' => Spaltenfilter::werte('portal', 'portal', beschriftung: fn (string $wert): string => Portalstatus::tryFrom($wert)?->bezeichnung() ?? $wert),
        ] : []) + $this->automatischeSpaltenfilter();
    }

    /**
     * Reihenfolge der Liste für ‹ › auf der Partneransicht (Blaetterliste, 26.11.2026). Livewire ruft das
     * vor jedem Zeichnen; so passt sie immer zu Filtern, Suche und Sortierung, die gerade gelten.
     */
    public function rendering(): void
    {
        Blaetterliste::merken('mitglieder', array_map(fn (array $zeile): int => (int) $zeile[1]['partner_id'], $this->alleZeilen()));
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => Stammdatenfelder::anhaengen($this->mitPortalstatus(Verarbeitungssperren::ausblenden(Mitgliedschaft::zumStichtag($this->tag()), 'mitgliedschaft.partner_id')),
                $this->stammdatenfelderFuerAbfrage(), 'mitgliedschaft.partner_id', 'mitgliedschaft.id', $this->tag()))
            ->defaultSort('sortiername')
            ->recordUrl(fn (Mitgliedschaft $m): string => PartnerAnsicht::getUrl(['partner' => $m->partner_id, 'stichtag' => $this->stichtag, 'liste' => 'mitglieder']))
            ->columns([
                Spalte::mitgliedsnummer(stichtag: fn (): string => $this->tag())->sortable(),
                $this->bearbeitbar(TextColumn::make('anzeigename')->label('Name'),
                    fn (Mitgliedschaft $m): Merkmalsgruppe => in_array($m->typ, ['organisation', 'familie'], true) ? Merkmalsgruppe::Organisationsname : Merkmalsgruppe::Personenname)
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('sortiername', $direction === 'desc' ? 'desc' : 'asc'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => Mitgliedschaft::suche($query, $search)),
                // Zweizeilig, damit die Liste auf 1280 px passt (24.11.2026). Straße und Ort gehören zur Anschrift:
                // Ein Klick auf die Zelle ändert beide zusammen.
                ...Spalte::zweizeilig(
                    Spalte::status('statusanzeige', 'Status', Statusanzeige::class)->placeholder('noch nicht begonnen'),
                    Spalte::kurz('mitgliedsart', 'Mitgliedsart'),
                ),
                ...Spalte::zweizeilig(
                    Spalte::datum('eintritt', 'Eintritt')->sortable(),
                    Spalte::bis('austritt', 'Austritt', '–')->sortable(),
                ),
                ...Spalte::zweizeilig(
                    $this->bearbeitbar(Spalte::kurz('strasse', 'Straße')->toggleable(), Merkmalsgruppe::Anschrift),
                    // Eigene Aktion bleibt (z. B. für Links auf „Ort ändern“), der Klick geht über die Zelle der Straße
                    $this->bearbeitbar(Spalte::kurz('ort', 'Ort'), Merkmalsgruppe::Anschrift),
                ),
                $this->bearbeitbar(Spalte::kurz('email', 'E-Mail')->toggleable(), Merkmalsgruppe::Email),
                $this->bearbeitbar(TextColumn::make('telefon')->label('Telefon')->placeholder('–')->toggleable(isToggledHiddenByDefault: true), Merkmalsgruppe::Telefon),
                // Zugang zum Mitgliederportal am Stichtag (26.11.2026); nur, wenn das Portal eingeschaltet ist
                ...($this->portalAktiv() ? [Spalte::status('portal', 'Portal', Portalstatus::class)->toggleable()] : []),
                // Alle übrigen Stammdaten zum Einblenden über „Spalten“ (30.11.2026): filtern, sortieren, exportieren
                TextColumn::make('partnernummer')->label('Partnernummer')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Spalte::status('typ', 'Typ', Partnertyp::class)->toggleable(isToggledHiddenByDefault: true),
                ...Stammdatenspalten::spalten($this->stammdatenfelder(), 'partner_id', fn (): string => $this->tag()),
            ])
            ->filtersFormColumns(2)
            ->filters([
                // Mehrfachauswahl wie die Häkchen im Spaltenkopf; „value“ kommt aus älteren Links und Lesezeichen
                SelectFilter::make('status')->label('Status')->multiple()
                    ->options(collect(Statusanzeige::cases())->mapWithKeys(fn (Statusanzeige $s): array => [$s->value => $s->bezeichnung()])->all())
                    ->default(Mitgliederfilter::zuTabellenfiltern(['status' => 'laufend'])['status']['values'])
                    ->query(fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query,
                        ['status' => ($data['values'] ?? []) ?: ($data['value'] ?? null)], $this->tag()))
                    ->indicateUsing(fn (array $data): ?string => match ($s = Mitgliederfilter::pruefen(['status' => ($data['values'] ?? []) ?: ($data['value'] ?? null)])['status'] ?? null) {
                        null => null,
                        'laufend' => 'Status: laufend (beantragt, aktiv, ruhend)',
                        default => 'Status: '.Mitgliederfilter::statusKlartext(array_map('strval', (array) $s)),
                    }),
                // Weitere Kriterien (6.4); was sie bedeuten, steht in App\Mitglieder\Mitgliederfilter
                SelectFilter::make('mitgliedsart')->label('Mitgliedsart')->multiple()
                    ->options(fn (): array => app(Mitgliedsarten::class)->auswahl($this->tag()))
                    ->query(fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query, ['mitgliedsart' => $data['values'] ?? []], $this->tag())),
                SelectFilter::make('zahlweise')->label('Zahlweise')->multiple()->options(Mitgliederfilter::ZAHLWEISEN)
                    ->query(fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query, ['zahlweise' => $data['values'] ?? []], $this->tag())),
                SelectFilter::make('typ')->label('Personen oder Organisationen')->options(Mitgliederfilter::TYPEN)
                    ->query(fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query, ['typ' => $data['value'] ?? null], $this->tag())),
                SelectFilter::make('gruppe')->label('In Gruppe')
                    ->options(fn (): array => app(Gruppen::class)->auswahl($this->tag(), nurManuelle: true))
                    ->query(fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query, ['gruppe' => $data['value'] ?? null], $this->tag())),
                Filter::make('ort')
                    ->schema([TextInput::make('ort')->label('PLZ oder Ort enthält')->maxLength(100)])
                    ->query(fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query, ['ort' => $data['ort'] ?? null], $this->tag()))
                    ->indicateUsing(fn (array $data): ?string => filled($data['ort'] ?? null) ? 'Ort: '.$data['ort'] : null),
                Filter::make('name')
                    ->schema([TextInput::make('text')->label('Name enthält')->maxLength(100)])
                    ->query(fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query, ['name' => $data['text'] ?? null], $this->tag()))
                    ->indicateUsing(fn (array $data): ?string => filled($data['text'] ?? null) ? 'Name: '.$data['text'] : null),
                Filter::make('strasse')
                    ->schema([TextInput::make('text')->label('Straße enthält')->maxLength(100)])
                    ->query(fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query, ['strasse' => $data['text'] ?? null], $this->tag()))
                    ->indicateUsing(fn (array $data): ?string => filled($data['text'] ?? null) ? 'Straße: '.$data['text'] : null),
                Filter::make('email')
                    ->schema([TextInput::make('text')->label('E-Mail enthält')->maxLength(100)])
                    ->query(fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query, ['email' => $data['text'] ?? null], $this->tag()))
                    ->indicateUsing(fn (array $data): ?string => filled($data['text'] ?? null) ? 'E-Mail: '.$data['text'] : null),
                Filter::make('telefon')
                    ->schema([TextInput::make('text')->label('Telefon enthält')->maxLength(100)])
                    ->query(fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query, ['telefon' => $data['text'] ?? null], $this->tag()))
                    ->indicateUsing(fn (array $data): ?string => filled($data['text'] ?? null) ? 'Telefon: '.$data['text'] : null),
                ...($this->portalAktiv() ? [
                    SelectFilter::make('portal')->label('Portal')->multiple()
                        ->options(collect(Portalstatus::cases())->mapWithKeys(fn (Portalstatus $p): array => [$p->value => $p->bezeichnung()])->all())
                        ->query(fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query, ['portal' => $data['values'] ?? []], $this->tag())),
                ] : []),
                SelectFilter::make('ohne')->label('Angabe fehlt')->multiple()
                    ->options(array_map(fn (string $angabe): string => 'ohne '.$angabe, Mitgliederfilter::OHNE))
                    ->query(fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query, ['ohne' => $data['values'] ?? []], $this->tag()))
                    ->indicateUsing(fn (array $data): ?string => ($data['values'] ?? []) === [] ? null
                        : implode(', ', array_map(fn (string $angabe): string => 'ohne '.(Mitgliederfilter::OHNE[$angabe] ?? $angabe), $data['values']))),
                Filter::make('eintritt')
                    ->schema([Grid::make(2)->schema([
                        TextInput::make('ab')->label('Eintritt ab Jahr')->integer()->minValue(1800)->maxValue(2200),
                        TextInput::make('bis')->label('bis Jahr')->integer()->minValue(1800)->maxValue(2200),
                    ])])
                    ->query(fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query,
                        ['eintritt_ab' => $data['ab'] ?? null, 'eintritt_bis' => $data['bis'] ?? null], $this->tag()))
                    ->indicateUsing(fn (array $data): ?string => filled($data['ab'] ?? null) || filled($data['bis'] ?? null)
                        ? Mitgliederfilter::jahre('Eintritt', filled($data['ab'] ?? null) ? (int) $data['ab'] : null, filled($data['bis'] ?? null) ? (int) $data['bis'] : null) : null),
                Filter::make('austritt')
                    ->schema([Grid::make(2)->schema([
                        TextInput::make('ab')->label('Austritt ab Jahr')->integer()->minValue(1800)->maxValue(2200),
                        TextInput::make('bis')->label('bis Jahr')->integer()->minValue(1800)->maxValue(2200),
                    ])])
                    ->query(fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query,
                        ['austritt_ab' => $data['ab'] ?? null, 'austritt_bis' => $data['bis'] ?? null], $this->tag()))
                    ->indicateUsing(fn (array $data): ?string => filled($data['ab'] ?? null) || filled($data['bis'] ?? null)
                        ? Mitgliederfilter::jahre('Austritt', filled($data['ab'] ?? null) ? (int) $data['ab'] : null, filled($data['bis'] ?? null) ? (int) $data['bis'] : null) : null),
                // Ziele der Links aus der Statistik (6.12.2026): zählen genau wie dort (Mitgliederfilter, Fachkonzept 16)
                Filterbausteine::spanne('ende', 'Ende wirksam', Filterbausteine::DATUM,
                    fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query,
                        ['ende_von' => $data['von'] ?? null, 'ende_bis' => $data['bis'] ?? null, 'grund' => $data['grund'] ?? []], $this->tag()),
                    [Select::make('grund')->label('Grund')->multiple()->columnSpanFull()
                        ->options(collect(Beendigungsgrund::cases())->mapWithKeys(fn (Beendigungsgrund $g): array => [$g->value => $g->bezeichnung()])->all())],
                    fn (array $data): ?string => ($t = Filterbausteine::spannenText('Ende wirksam', $data['von'] ?? null, $data['bis'] ?? null, Filterbausteine::DATUM)
                        ?? (($data['grund'] ?? []) !== [] ? 'Ende' : null)) === null ? null
                        : $t.(($data['grund'] ?? []) === [] ? '' : ', Grund '.implode(' oder ', array_map(
                            fn (string $g): string => Beendigungsgrund::from($g)->bezeichnung(), (array) $data['grund'])))),
                Filterbausteine::spanne('alter', 'Alter', Filterbausteine::ZAHL,
                    fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query,
                        ['alter_von' => $data['von'] ?? null, 'alter_bis' => $data['bis'] ?? null], $this->tag()))
                    ->visible(fn (): bool => Gate::allows(Recht::GeburtsdatumSehen->value)),
                Filterbausteine::spanne('beitrag', 'Jahresbeitrag', Filterbausteine::BETRAG,
                    fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query,
                        ['beitrag_von' => $data['von'] ?? null, 'beitrag_bis' => $data['bis'] ?? null], $this->tag())),
                Filter::make('wohnort')
                    ->schema([TextInput::make('text')->label('Wohnort genau')->maxLength(100)])
                    ->query(fn (Builder $query, array $data): Builder => Mitgliederfilter::anwenden($query, ['wohnort' => $data['text'] ?? null], $this->tag()))
                    ->indicateUsing(fn (array $data): ?string => filled($data['text'] ?? null) ? 'Wohnort: '.$data['text'] : null),
                // Nur Merkmale, die die Person sieht (eigenes Recht je Merkmal, 5.4.1); auch über die Adresse
                Filter::make('merkmal')
                    ->schema([Grid::make(2)->schema([
                        Select::make('merkmal')->label('Freies Merkmal')
                            ->options(fn (): array => collect(app(Merkmale::class)->sichtbarAm($this->tag()))->pluck('bezeichnung', 'id')->all()),
                        TextInput::make('wert')->label('hat den Wert')->placeholder('leer = irgendein Wert')->maxLength(500),
                    ])])
                    ->query(function (Builder $query, array $data): Builder {
                        if (blank($data['merkmal'] ?? null)) {
                            return $query;
                        }
                        abort_unless($this->merkmalSichtbar((int) $data['merkmal']), 403);

                        return Mitgliederfilter::anwenden($query, ['merkmal' => ['id' => $data['merkmal'], 'wert' => $data['wert'] ?? null]], $this->tag());
                    })
                    ->indicateUsing(fn (array $data): ?string => filled($data['merkmal'] ?? null)
                        ? 'Merkmal'.(filled($data['wert'] ?? null) ? ' = '.$data['wert'] : ' gesetzt') : null),
            ])
            ->headerActions([
                $this->stichtagAktion(),
                $this->gespeicherteFilter(),
                // Aufgenommen wird weiter in der Partneransicht; dies ist nur der kurze Weg dorthin
                $this->aufnahmeAktion(),
                Action::make('personAnlegen')->label('Person anlegen')->icon('heroicon-o-user-plus')->color('gray')
                    ->recht(Recht::MitgliedAendern)
                    ->url(fn (): string => Partnerliste::getUrl(['tableAction' => 'personAnlegen'])),
            ])
            // Viele Kündigungen auf einmal als bestätigt vermerken, z. B. nach dem Altdatenimport (23.11.2026)
            ->toolbarActions([
                // Schreiben und Wiedervorlage für Markierte (8.12.2026); dieselben Bausteine wie in anderen Listen
                Sammelnachricht::aktion(fn (Collection $zeilen): array => $zeilen->mapWithKeys(fn (Mitgliedschaft $m): array => [(int) $m->partner_id => (string) $m->getAttribute('anzeigename')])->all()),
                Wiedervorlagedialog::sammelaktion(Bezug::Partner, fn (Mitgliedschaft $m): int => (int) $m->partner_id),
                // Massenänderung mit Vorschau (6.4): legt nur die Vorschau an, ausgeführt wird auf der nächsten Seite
                BulkAction::make('massenaenderung')->label('Markierte ändern …')->icon('heroicon-o-pencil-square')
                    ->recht(Recht::MitgliedAendern)
                    ->modalDescription('Zeigt zuerst eine Vorschau mit altem und neuem Wert je Mitglied; geändert wird erst danach.')
                    ->schema([
                        Select::make('art')->label('Was')->required()->live()->options(Massenaenderungen::ARTEN),
                        Gueltigkeitsfelder::ab('Gilt ab')->live(),
                        Select::make('mitgliedsart_id')->label('Neue Mitgliedsart')->required()->visible(fn (Get $get): bool => $get('art') === 'mitgliedsart')
                            ->options(fn (Get $get): array => app(Mitgliedsarten::class)->auswahl((string) ($get('ab') ?: now()->toDateString()))),
                        TextInput::make('betrag')->label('Neuer Jahresbeitrag in €')->required()->visible(fn (Get $get): bool => $get('art') === 'jahresbetrag')
                            ->erlaeuterung('Nur für Vereinbarungen mit eigenem Betrag. Wer den festen Beitragssatz zahlt, bleibt, wie er ist.'),
                        Select::make('gruppe_id')->label('Gruppe')->required()->visible(fn (Get $get): bool => in_array($get('art'), ['gruppe', 'gruppe_austragen'], true))
                            ->options(fn (Get $get): array => app(Gruppen::class)->auswahl((string) ($get('ab') ?: now()->toDateString()), nurManuelle: true)),
                        Select::make('merkmal_id')->label('Merkmal')->required()->visible(fn (Get $get): bool => $get('art') === 'merkmal')
                            ->options(fn (): array => collect(app(Merkmale::class)->gueltigAm(now()->toDateString()))->filter(fn (\stdClass $d): bool => Gate::allows((string) $d->recht_sehen))->mapWithKeys(fn (\stdClass $d): array => [(int) $d->id => (string) $d->bezeichnung])->all()),
                        TextInput::make('wert')->label('Wert')->required()->maxLength(500)->visible(fn (Get $get): bool => $get('art') === 'merkmal')
                            ->erlaeuterung('Bei „ja/nein“ ja oder nein, bei einer Auswahl genau der Eintrag, bei einem Datum 31.12.2026.'),
                    ])
                    ->vorbelegen(['ab' => now()->toDateString()])
                    ->modalSubmitActionLabel('Vorschau')
                    ->action(function (array $data, Collection $records): void {
                        $id = null;
                        if ($this->regelnBeachten(function () use ($data, $records, &$id): void {
                            $werte = array_intersect_key($data, array_flip(match ($data['art']) {
                                'mitgliedsart' => ['mitgliedsart_id'], 'jahresbetrag' => ['betrag'], 'merkmal' => ['merkmal_id', 'wert'], default => ['gruppe_id'],
                            }));
                            $id = app(Massenaenderungen::class)->anlegen((string) $data['art'], $werte, substr((string) $data['ab'], 0, 10),
                                array_values($records->map(fn (mixed $m): int => $m instanceof Mitgliedschaft ? (int) $m->id : 0)->filter()->all()), $this->getSubheading(), $this->tag());
                        })) {
                            $this->redirect(Massenaenderungsseite::getUrl(['aenderung' => $id]));
                        }
                    }),
                BulkAction::make('bestaetigungAndersErledigt')->label('Kündigungsbestätigung anders erledigt …')->icon('heroicon-o-check-circle')->color('gray')
                    ->recht(Recht::MitgliedAendern)
                    ->modalDescription('Für die markierten gekündigten Mitglieder ging die Bestätigung nicht über Fundus hinaus. Markierte ohne Kündigung oder mit Vermerk bleiben, wie sie sind.')
                    ->schema([
                        Select::make('weg')->label('Bestätigt')->required()->options(AndererWeg::auswahl()),
                        DatePicker::make('am')->label('Am')->required()->default(now()->toDateString())->maxDate(now()->toDateString()),
                        Gueltigkeitsfelder::anlass(),
                    ])
                    ->modalSubmitActionLabel('Vermerken')
                    ->action(function (array $data, Collection $records): void {
                        $anzahl = 0;
                        if ($this->regelnBeachten(function () use ($data, $records, &$anzahl): void {
                            DB::transaction(function () use ($data, $records, &$anzahl): void {
                                $dienst = app(Kuendigungsbestaetigungen::class);
                                foreach ($records as $m) {
                                    if ($m instanceof Mitgliedschaft && $dienst->offen((int) $m->id)
                                        && $dienst->andersErledigt((int) $m->id, AndererWeg::from((string) $data['weg']), (string) $data['am'], $data['kommentar'] ?? null)) {
                                        $anzahl++;
                                    }
                                }
                            });
                        })) {
                            Notification::make()->success()->title($anzahl === 1 ? '1 Kündigung vermerkt' : "{$anzahl} Kündigungen vermerkt")->send();
                        }
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading('Keine Mitglieder')
            ->emptyStateDescription('Neue Mitglieder über „Neues Mitglied“: Person, Beitrag und Konto in einer Maske.'));
    }

    /**
     * Gespeicherte Filter (6.4): vereinsweite (anlegen, ändern, löschen mit „Freie Merkmale und Gruppen
     * definieren“) und persönliche (jede Person für sich, ohne weiteres Recht; 18.11.2026).
     * Anwenden öffnet die Liste mit dem Filter in der Adresse.
     */
    private function gespeicherteFilter(): ActionGroup
    {
        $filter = app(GespeicherteFilter::class);
        $ich = (int) Auth::id();
        $vereinsweit = fn (): bool => Gate::allows(Recht::MerkmaleGruppenDefinieren->value);
        // Was die Person ändern darf: ihre persönlichen, die vereinsweiten nur mit dem Recht
        $aenderbar = fn (): array => $filter->auswahl(now()->toDateString(), $ich, vereinsweit: $vereinsweit());

        return ActionGroup::make([
            Action::make('filterLaden')->label('Gespeicherten Filter anwenden …')->icon('heroicon-o-funnel')
                ->schema([Select::make('filter')->label('Filter')->required()->options(fn (): array => $filter->auswahl($this->tag(), $ich))])
                ->modalSubmitActionLabel('Anwenden')
                ->action(function (array $data) use ($filter, $ich): void {
                    abort_unless($filter->darfAnwenden((int) $data['filter'], $ich), 403);
                    $definition = $filter->definitionAm((int) $data['filter'], $this->tag()) ?? [];
                    $merkmal = Mitgliederfilter::merkmalId($definition);
                    if ($merkmal !== null && ! $this->merkmalSichtbar($merkmal)) {
                        Notification::make()->danger()->title('Dieser Filter nutzt ein Merkmal, für das das Recht zum Sehen fehlt.')->send();

                        return;
                    }
                    $this->redirect(self::getUrl(array_filter(['stichtag' => $this->stichtag, 'tableFilters' => Mitgliederfilter::zuTabellenfiltern($definition),
                        'spalten' => $definition['felder'] ?? null])));
                }),
            Action::make('filterSpeichern')->label('Aktuellen Filter speichern …')->icon('heroicon-o-bookmark')
                ->modalDescription(fn (): string => 'Gespeichert wird: '.Mitgliederfilter::klartext($this->definition(), $this->tag())
                    .'. Der Stichtag gehört nicht dazu; der Filter gilt für jeden Tag, an dem er angewendet wird.')
                ->schema([Grid::make(2)->schema([
                    Toggle::make('vereinsweit')->label('Für alle im Verein (sonst nur für mich)')->inline(false)->live()
                        ->disabled(fn (): bool => ! $vereinsweit())
                        ->erlaeuterung('Vereinsweite Filter sehen alle mit der Mitgliederliste, und Gruppen können mit ihnen rechnen. Dafür braucht es „Freie Merkmale und Gruppen definieren“.'),
                    Select::make('ersetzt')->label('Bestehenden Filter ersetzen (optional)')->placeholder('nein, neu anlegen')
                        ->options(fn (): array => $aenderbar()),
                    Gueltigkeitsfelder::ab(),
                    TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100)->placeholder('z. B. Ermäßigte in Mannheim'),
                    TextInput::make('beschreibung')->label('Beschreibung (optional)')->maxLength(200)->columnSpanFull(),
                    Gueltigkeitsfelder::anlass()->columnSpanFull()->visible(fn (Get $get): bool => filled($get('ersetzt'))),
                ])])
                ->vorbelegen(['ab' => now()->toDateString(), 'vereinsweit' => false])
                ->modalSubmitActionLabel('Speichern')
                ->action(function (array $data) use ($filter, $ich, $vereinsweit): void {
                    $ersetzt = filled($data['ersetzt'] ?? null) ? (int) $data['ersetzt'] : null;
                    $besitzer = ($data['vereinsweit'] ?? false) && $vereinsweit() ? null : $ich;
                    if ($this->regelnBeachten(function () use ($filter, $data, $ersetzt, $besitzer, $ich, $vereinsweit): void {
                        if ($ersetzt === null) {
                            $filter->anlegen((string) $data['bezeichnung'], $this->definition(), (string) $data['ab'], $data['beschreibung'] ?? null, $besitzer);

                            return;
                        }
                        $this->darfAendern($filter, $ersetzt, $ich, $vereinsweit());
                        $filter->aendern($ersetzt, (string) $data['ab'], (string) $data['bezeichnung'], $this->definition(), $data['beschreibung'] ?? null, $data['kommentar'] ?? null);
                    })) {
                        Notification::make()->success()->title('Filter gespeichert')->send();
                    }
                }),
            Action::make('filterLoeschen')->label('Gespeicherten Filter löschen …')->icon('heroicon-o-trash')->color('danger')
                ->modalDescription('Nach diesem Tag wird der Filter nicht mehr angeboten; frühere Fassungen bleiben im Verlauf. Nutzt eine regelbasierte Gruppe den Filter, geht das nicht.')
                ->schema([
                    Select::make('filter')->label('Filter')->required()->options(fn (): array => $aenderbar()),
                    Gueltigkeitsfelder::letzterTag(), Gueltigkeitsfelder::anlass(beenden: true),
                ])
                ->vorbelegen(['ab' => now()->toDateString()])
                ->modalSubmitActionLabel('Löschen')
                ->action(function (array $data) use ($filter, $ich, $vereinsweit): void {
                    if ($this->regelnBeachten(function () use ($filter, $data, $ich, $vereinsweit): void {
                        $this->darfAendern($filter, (int) $data['filter'], $ich, $vereinsweit());
                        $filter->loeschen((int) $data['filter'], (string) $data['ab'], $data['kommentar'] ?? null);
                    })) {
                        Notification::make()->success()->title('Filter gelöscht')->send();
                    }
                }),
        ])->label('Gespeicherte Filter')->icon('heroicon-o-bookmark')->button()->color('gray');
    }

    /** Persönliche Filter ändert nur ihr Besitzer, vereinsweite nur, wer „Freie Merkmale und Gruppen definieren“ hat. */
    private function darfAendern(GespeicherteFilter $filter, int $id, int $ich, bool $vereinsweit): void
    {
        $besitzer = $filter->besitzer($id);
        if ($besitzer === null ? ! $vereinsweit : $besitzer !== $ich) {
            throw new \DomainException('Diesen Filter kann nur ändern, wer ihn gespeichert hat, bei vereinsweiten Filtern wer „Freie Merkmale und Gruppen definieren“ darf.');
        }
    }

    private function merkmalSichtbar(int $id): bool
    {
        return in_array($id, array_map(fn (\stdClass $d): int => (int) $d->id, app(Merkmale::class)->sichtbarAm($this->tag())), true);
    }

    protected function stammdatenMitMitgliedschaft(): bool
    {
        return true;
    }

    private function portalAktiv(): bool
    {
        return app(Portalzugang::class)->aktiv();
    }

    /**
     * Spalte `portal` (Portalstatus am Stichtag) für Anzeige und Spaltenfilter. Gefiltert wird über das Kriterium
     * „portal“ im Mitgliederfilter, damit gespeicherte Filter und Aussendungen dasselbe meinen.
     *
     * @param  Builder<Mitgliedschaft>  $query
     * @return Builder<Mitgliedschaft>
     */
    private function mitPortalstatus(Builder $query): Builder
    {
        if (! $this->portalAktiv()) {
            return $query;
        }
        [$ausdruck, $werte] = Portalstatus::sql('mitgliedschaft.partner_id', $this->tag());

        return $query->select('mitgliedschaft.*')->selectRaw($ausdruck.' as portal', $werte);
    }

    /**
     * Zelle anklicken: kleines Formular mit dem Wert, „ab Datum“ oder „Tippfehler korrigieren“
     * (17.11.2026). Den Eintrag hinter der Zelle findet und ändert
     * App\Partner\Listenbearbeitung, zeitscheibengerecht über Partnerverwaltung.
     * Ohne Recht „Mitglied anlegen und ändern“ bleibt die Zelle ein Link zur Partneransicht.
     *
     * @param  Merkmalsgruppe|\Closure(Mitgliedschaft): Merkmalsgruppe  $gruppe
     */
    private function bearbeitbar(TextColumn $spalte, Merkmalsgruppe|\Closure $gruppe): TextColumn
    {
        if (! Gate::allows(Recht::MitgliedAendern->value)) {
            return $spalte;
        }
        $gruppeVon = fn (Mitgliedschaft $m): Merkmalsgruppe => $gruppe instanceof Merkmalsgruppe ? $gruppe : $gruppe($m);

        return $spalte->action(
            Action::make('zelle_'.$spalte->getName())
                ->modalHeading(fn (Mitgliedschaft $record): string => $gruppeVon($record)->bezeichnung().': '.$record->anzeigename)
                ->modalWidth(Dialogbreite::SCHMAL)
                ->schema(fn (Mitgliedschaft $record): array => [
                    Radio::make('art')->label('Was ist passiert?')->required()->live()
                        ->options([
                            Listenbearbeitung::AENDERN => 'Geändert ab einem Datum (z. B. Umzug, Heirat, neue Adresse)',
                            Listenbearbeitung::KORRIGIEREN => 'Tippfehler: der bisherige Wert war von Anfang an falsch',
                        ])
                        ->disableOptionWhen(fn (string $value): bool => $value === Listenbearbeitung::KORRIGIEREN
                            && app(Listenbearbeitung::class)->eintragAm($gruppeVon($record), $record->partner_id, $this->tag()) === null),
                    ...Partnerformular::felder($gruppeVon($record)),
                    Partnerformular::ab()->visible(fn (Get $get): bool => $get('art') !== Listenbearbeitung::KORRIGIEREN),
                    Partnerformular::folge($gruppeVon($record), fn (): ?int => app(Listenbearbeitung::class)
                        ->eintragAm($gruppeVon($record), $record->partner_id, $this->tag())['schluessel'] ?? null)
                        ->hidden(fn (Get $get): bool => $get('art') === Listenbearbeitung::KORRIGIEREN),
                    Begruendungsfeld::kommentar()->rows(2)
                        ->label(fn (Get $get): string => $get('art') === Listenbearbeitung::KORRIGIEREN ? 'Begründung' : 'Anlass (optional)')
                        ->required(fn (Get $get): bool => $get('art') === Listenbearbeitung::KORRIGIEREN)
                        ->placeholder(fn (Get $get): string => $get('art') === Listenbearbeitung::KORRIGIEREN ? 'z. B. Tippfehler laut Aufnahmeantrag' : ''),
                ])
                ->vorbelegen(fn (Mitgliedschaft $record): array => [
                    'art' => Listenbearbeitung::AENDERN,
                    'ab' => now()->toDateString(),
                    ...(app(Listenbearbeitung::class)->eintragAm($gruppeVon($record), $record->partner_id, $this->tag())['werte'] ?? []),
                ])
                ->action(function (array $data, Mitgliedschaft $record) use ($gruppeVon): void {
                    $gruppe = $gruppeVon($record);
                    $this->speichern(fn () => app(Listenbearbeitung::class)->speichern(
                        $gruppe, $record->partner_id, $this->tag(), $data['art'], (string) ($data['ab'] ?? now()->toDateString()),
                        Partnerformular::werte($gruppe, $data), Gueltigkeitsfelder::folgeAus($data['folge'] ?? null), $data['kommentar'] ?? null,
                    ));
                })
                ->modalSubmitActionLabel('Speichern'),
        );
    }
}
