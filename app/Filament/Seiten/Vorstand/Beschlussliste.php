<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Beitraege\Ausbuchungen;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Betragsfeld;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Querverweise;
use App\Filament\Tabelle\Blaettern;
use App\Filament\Tabelle\Filterbausteine;
use App\Filament\Tabelle\Spalte;
use App\Support\Anzeige;
use App\Support\Suche\Suchmuster;
use App\Vorstand\Abstimmungen;
use App\Vorstand\Beschluesse;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Recht;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Reiter „Beschlüsse“: die Entscheidungsdatenbank (Fachkonzept 12.4).
 *
 * Volltextsuche über Nummer, Titel, Wortlaut, Begründung und Schlagworte; Filter nach Gremium, Stand,
 * Schlagwort und Jahr; „Gültige Regelungen heute“ als eigener Filter. Ein Beschluss ist unveränderlich:
 * Geändert wird er durch einen neuen Beschluss mit Verweis, der den alten ab dann aufhebt.
 */
final class Beschlussliste extends Listenseite
{
    use Blaettern;

    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static ?string $navigationLabel = 'Beschlüsse';

    protected static ?string $title = 'Beschlüsse';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'beschluesse';

    protected static array $rechte = [Recht::BeschluesseSehen];

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (?string $search, array $filters): Collection => collect($this->beschluesse($search, $filters))
                ->mapWithKeys(fn (\stdClass $b): array => [(string) $b->id => (array) $b]))
            ->searchable()
            ->searchPlaceholder('Nummer, Titel, Wortlaut, Schlagwort …')
            ->filters([
                SelectFilter::make('regelung')->label('Ansicht')
                    ->options(['heute' => 'Gültige Regelungen heute', 'offen' => 'Umsetzung offen']),
                SelectFilter::make('status')->label('Stand heute')->options(Beschluesse::STATUS),
                SelectFilter::make('gremium')->label('Gremium')
                    ->options(fn (): array => app(Gremien::class)->auswahl(now()->toDateString())),
                SelectFilter::make('schlagwort')->label('Schlagwort')
                    ->options(fn (): array => DB::table('beschluss_schlagwort')->distinct()->orderBy('schlagwort')->pluck('schlagwort', 'schlagwort')->all()),
                SelectFilter::make('jahr')->label('Jahr')
                    ->options(fn (): array => DB::table('beschluss')->distinct()->orderByDesc('jahr')->pluck('jahr', 'jahr')->all()),
                // Ziele der Links aus der Statistik (6.12.2026): Vorstandsbeschlüsse nach Beschlusstag
                Filterbausteine::spanne('gefasst', 'Gefasst', Filterbausteine::DATUM),
                SelectFilter::make('gremienart')->label('Gremienart')
                    ->options(collect(Gremienart::cases())->mapWithKeys(fn (Gremienart $g): array => [$g->value => $g->bezeichnung()])->all()),
            ])
            ->columns([
                TextColumn::make('nummer')->label('Nr.'),
                Spalte::datum('gefasst_am', 'Datum'),
                TextColumn::make('gremium')->label('Gremium')
                    ->description(fn (array $record): string => Beschluesse::VERFAHREN[$record['verfahren']] ?? $record['verfahren']),
                TextColumn::make('titel')->label('Titel')->wrap()
                    ->description(fn (array $record): ?string => $record['schlagworte'] === null ? $record['ergebnis'] : '# '.$record['schlagworte']),
                TextColumn::make('wirkung')->label('Wirkung')->placeholder('–')
                    ->state(fn (array $record): ?string => self::wirkung($record)),
                Spalte::status('status', 'Stand', Beschluesse::STATUS)
                    ->color(fn (?string $state): string => match ($state) {
                        'gueltig' => 'success', 'aufgehoben' => 'gray', default => 'info',
                    })
                    ->tooltip(fn (array $record): ?string => $record['vermerk']),
            ])
            ->recordActions([
                $this->mitBlaettern(Action::make('ansehen')->label('Ansehen')->icon('heroicon-o-document-text')->link()
                    ->modalHeading(fn (array $record): string => "{$record['nummer']} {$record['titel']}")
                    ->modalContent(fn (array $record): HtmlString => $this->ansicht($record))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Schließen')),
                Action::make('erledigen')->label('Erledigt')->modalSubmitActionLabel('Als erledigt vermerken')->icon('heroicon-o-check')->link()
                    ->visible(fn (array $record): bool => $record['status'] === 'gueltig' && ! $record['dauerwirkung'])
                    ->recht(Recht::GremienPflegen)
                    ->modalDescription('Der Beschluss ist umgesetzt (Umsetzungskontrolle). Sein Wortlaut bleibt, wie er ist.')
                    ->schema([
                        DatePicker::make('am')->label('Erledigt am')->required(),
                        TextInput::make('vermerk')->label('Vermerk (optional)')->maxLength(200)->placeholder('z. B. Auszahlung am 12.12.'),
                    ])
                    ->vorbelegen(['am' => now()->toDateString()])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Beschluesse::class)->erledigen(
                        (int) $record['id'], $data['am'], $data['vermerk'] ?? null,
                    ))),
                Action::make('schlagworte')->label('Schlagworte')->modalSubmitActionLabel('Speichern')->icon('heroicon-o-tag')->link()->color('gray')
                    ->recht(Recht::GremienPflegen)
                    ->schema([self::schlagwortFeld()])
                    ->vorbelegen(fn (array $record): array => ['schlagworte' => $record['schlagworte'] === null ? [] : explode(', ', $record['schlagworte'])])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Beschluesse::class)->schlagworteSetzen(
                        (int) $record['id'], array_values($data['schlagworte'] ?? []),
                    ))),
            ])
            ->headerActions([$this->erfassen()])
            ->emptyStateHeading('Keine Beschlüsse')
            ->emptyStateDescription('Beschlüsse von Vorstand und Mitgliederversammlung landen hier, auch Wahlen aus „Besetzung“.'));
    }

    private function erfassen(): Action
    {
        $dauer = fn (Get $get): bool => (bool) $get('dauerwirkung');

        return Action::make('erfassen')->label('Beschluss erfassen')->icon('heroicon-o-plus')
            ->recht(Recht::GremienPflegen)
            ->modalWidth(Dialogbreite::NORMAL)
            ->modalDescription('Die Nummer vergibt Fundus. Ein Beschluss kann danach nicht mehr geändert werden, nur durch einen neuen Beschluss mit Verweis.')
            ->schema([
                Select::make('gremium_id')->label('Gremium')->required()
                    ->options(fn (): array => app(Gremien::class)->auswahl(now()->toDateString())),
                DatePicker::make('gefasst_am')->label('Gefasst am')->required(),
                Select::make('verfahren')->label('Verfahren')->required()->options(Beschluesse::VERFAHREN),
                TextInput::make('ergebnis')->label('Ergebnis')->maxLength(200)->placeholder('z. B. 5 Ja, 0 Nein, 1 Enthaltung'),
                TextInput::make('titel')->label('Titel')->required()->maxLength(200),
                self::schlagwortFeld(),
                Textarea::make('wortlaut')->label('Wortlaut')->required()->rows(3),
                Begruendungsfeld::kommentar(null, 'begruendung', 'Begründung (optional)')->rows(2),
                Toggle::make('dauerwirkung')->label('Regelung mit Dauerwirkung')->live()
                    ->erlaeuterung('z. B. Erstattungsregeln oder Zuständigkeiten. Erscheint unter „Gültige Regelungen heute“, solange sie gilt.'),
                Betragsfeld::make('betrag', 'Finanzielle Wirkung', mindestens: '0.00'),
                DatePicker::make('regelung_ab')->label('Regelung gilt ab')->visible($dauer)->required($dauer)
                    ->erlaeuterung('Leer = ab dem Beschlusstag'),
                DatePicker::make('regelung_letzter_tag')->label('Regelung gilt bis einschließlich')->visible($dauer)
                    ->erlaeuterung('Leer = unbefristet'),
                TextInput::make('haushaltsposten')->label('Haushaltsposten')->maxLength(100)
                    ->visible(fn (Get $get): bool => filled($get('betrag'))),
                Select::make('verweis_art')->label('Verweis auf früheren Beschluss')->options(Beschluesse::VERWEIS)->live()
                    ->erlaeuterung('„ändert“ und „hebt auf“: Der frühere Beschluss gilt ab dem Wirksamwerden dieses Beschlusses nicht mehr.'),
                Select::make('verweis_auf')->label('Früherer Beschluss')->searchable()
                    ->visible(fn (Get $get): bool => filled($get('verweis_art')))->required(fn (Get $get): bool => filled($get('verweis_art')))
                    ->options(fn (): array => app(Beschluesse::class)->auswahl()),
            ])
            ->vorbelegen(['gefasst_am' => now()->toDateString(), 'verfahren' => 'sitzung'])
            ->action(fn (array $data) => $this->speichern(fn () => app(Beschluesse::class)->erfassen(
                (int) $data['gremium_id'], $data['gefasst_am'], $data['verfahren'], (string) $data['titel'],
                (string) $data['wortlaut'], $data['ergebnis'] ?? null, $data['begruendung'] ?? null,
                dauerwirkung: (bool) ($data['dauerwirkung'] ?? false),
                regelungAb: $data['regelung_ab'] ?? null,
                regelungBis: blank($data['regelung_letzter_tag'] ?? null) ? null
                    : CarbonImmutable::parse($data['regelung_letzter_tag'])->addDay()->toDateString(),
                betrag: filled($data['betrag'] ?? null) ? (string) $data['betrag'] : null,
                haushaltsposten: $data['haushaltsposten'] ?? null,
                schlagworte: array_values($data['schlagworte'] ?? []),
                verweise: filled($data['verweis_art'] ?? null) ? [['bezug_id' => (int) $data['verweis_auf'], 'art' => (string) $data['verweis_art']]] : [],
            )));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<\stdClass>
     */
    private function beschluesse(?string $search, array $filters): array
    {
        $heute = now()->toDateString();
        $bedingungen = [];
        $werte = [$heute];

        // Suchsprache (V14): Schreibweise egal, *, ?, Listen, -ohne, ähnliche nachrangig
        if (($muster = Suchmuster::aus($search)) !== null) {
            [$sql, $b] = $muster->sql(['b.nummer', 'b.titel', 'b.wortlaut', 'b.begruendung',
                '(select string_agg(s.schlagwort, \' \') from beschluss_schlagwort s where s.beschluss_id = b.id)']);
            $bedingungen[] = $sql;
            array_push($werte, ...$b);
        }
        $wert = fn (string $filter): ?string => filled($filters[$filter]['value'] ?? null) ? (string) $filters[$filter]['value'] : null;
        if ($wert('regelung') === 'heute') {
            $bedingungen[] = "b.dauerwirkung and daterange(b.regelung_ab, b.regelung_bis) @> ?::date and z.status = 'gueltig'";
            $werte[] = $heute;
        } elseif ($wert('regelung') === 'offen') {
            $bedingungen[] = "not b.dauerwirkung and z.status = 'gueltig'";
        }
        if (($status = $wert('status')) !== null) {
            $bedingungen[] = 'z.status = ?';
            $werte[] = $status;
        }
        if (($gremium = $wert('gremium')) !== null) {
            $bedingungen[] = 'b.gremium_id = ?';
            $werte[] = (int) $gremium;
        }
        if (($schlagwort = $wert('schlagwort')) !== null) {
            $bedingungen[] = 'exists (select 1 from beschluss_schlagwort s where s.beschluss_id = b.id and s.schlagwort = ?)';
            $werte[] = $schlagwort;
        }
        if (($jahr = $wert('jahr')) !== null) {
            $bedingungen[] = 'b.jahr = ?';
            $werte[] = (int) $jahr;
        }

        if (($gefasst = Filterbausteine::bedingung($filters, 'gefasst', 'b.gefasst_am')) !== null) {
            $bedingungen[] = $gefasst[0];
            array_push($werte, ...$gefasst[1]);
        }
        if (($gremienart = $wert('gremienart')) !== null) {
            $bedingungen[] = 'exists (select 1 from gremium g where g.id = b.gremium_id and g.art = ?)';
            $werte[] = $gremienart;
        }
        $wo = $bedingungen === [] ? '' : 'where '.implode(' and ', $bedingungen);

        return array_values(DB::select(
            "select b.id, b.nummer, b.gefasst_am::text as gefasst_am, b.verfahren, b.titel, b.wortlaut, b.ergebnis, b.begruendung,
                    b.dauerwirkung, b.regelung_ab::text as regelung_ab, b.regelung_bis::text as regelung_bis, b.betrag::text as betrag,
                    b.haushaltsposten, gz.bezeichnung as gremium, z.status, z.vermerk,
                    (select string_agg(s.schlagwort, ', ' order by s.schlagwort) from beschluss_schlagwort s where s.beschluss_id = b.id) as schlagworte
               from beschluss b
               left join gremium_zustand gz on gz.gremium_id = b.gremium_id and gz.gueltig @> b.gefasst_am
               left join beschluss_zustand z on z.beschluss_id = b.id and z.gueltig @> greatest(?::date, b.gefasst_am)
               {$wo}
              order by b.gefasst_am desc, b.id desc",
            $werte,
        ));
    }

    /** @param  array<string, mixed>  $b */
    private static function wirkung(array $b): ?string
    {
        $teile = [];
        if ($b['dauerwirkung']) {
            $teile[] = 'gilt ab '.Anzeige::datum($b['regelung_ab'])
                .($b['regelung_bis'] === null ? '' : ' bis '.Anzeige::datum(CarbonImmutable::parse($b['regelung_bis'])->subDay()->toDateString()));
        }
        if ($b['betrag'] !== null) {
            $teile[] = Anzeige::euro($b['betrag']);
        }

        return $teile === [] ? null : implode(', ', $teile);
    }

    /** @param  array<string, mixed>  $b */
    private function ansicht(array $b): HtmlString
    {
        $zeilen = [
            'Gremium' => $b['gremium'].', '.(Beschluesse::VERFAHREN[$b['verfahren']] ?? $b['verfahren']).', '.Anzeige::datum($b['gefasst_am']),
            'Ergebnis' => $b['ergebnis'],
            'Wirkung' => self::wirkung($b),
            'Haushaltsposten' => $b['haushaltsposten'],
            'Stand heute' => (Beschluesse::STATUS[$b['status']] ?? '–').($b['vermerk'] ? " ({$b['vermerk']})" : ''),
            'Schlagworte' => $b['schlagworte'],
        ];
        $verlauf = app(Beschluesse::class)->verlauf((int) $b['id']);
        if (count($verlauf) > 1) {
            $zeilen['Verlauf'] = implode('; ', array_map(
                fn (array $z): string => 'ab '.Anzeige::datum($z['ab']).' '.Beschluesse::STATUS[$z['status']].($z['vermerk'] ? " ({$z['vermerk']})" : ''),
                $verlauf,
            ));
        }
        foreach (app(Beschluesse::class)->kette((int) $b['id']) as $v) {
            $zeilen[ucfirst($v['text'])] = ($zeilen[ucfirst($v['text'])] ?? null) === null
                ? "{$v['nummer']} {$v['titel']}" : $zeilen[ucfirst($v['text'])]."; {$v['nummer']} {$v['titel']}";
        }

        // Herkunft: Antrag, Abstimmung mit Stimmen, Mitgliederversammlung, Sitzung (4.12.2026, B2)
        $herkunft = app(Beschluesse::class)->herkunft((int) $b['id']);
        $link = fn (string $text, ?string $url): HtmlString => new HtmlString($url === null ? e($text)
            : '<a href="'.e($url).'" style="text-decoration: underline;">'.e($text).'</a>');
        if (($a = $herkunft['antrag']) !== null) {
            $zeilen['Antrag'] = $link(trim($a->nummer.' '.$a->titel), Antragsakte::canAccess() ? Antragsakte::getUrl(['antrag' => $a->id]) : null)
                ->toHtml().e(' · '.ucfirst((string) $a->ergebnis).($a->betrag !== null ? ' '.Anzeige::euro((string) $a->betrag) : ''));
        }
        if (($ab = $herkunft['abstimmung']) !== null) {
            $text = ($ab->verfahren === 'umlauf' ? 'Umlauf' : 'Sitzung').' vom '.Anzeige::datum($ab->eroeffnet_am)
                .": {$ab->ja} Ja, {$ab->nein} Nein, {$ab->enthaltung} Enthaltung".($ab->befangen > 0 ? ", {$ab->befangen} befangen" : '');
            $zeilen['Abstimmung'] = $link($text, Abstimmungsliste::canAccess() ? Abstimmungsliste::getUrl() : null)->toHtml();
            foreach (Abstimmungen::STIMMEN as $stimme => $name) {
                if (($herkunft['stimmen'][$stimme] ?? []) !== []) {
                    $zeilen['Abstimmung'] .= '<br>'.e($name.': '.implode(', ', $herkunft['stimmen'][$stimme]));
                }
            }
        }
        if (($v = $herkunft['versammlung']) !== null) {
            $zeilen['Mitgliederversammlung'] = $link('Versammlung vom '.Anzeige::datum($v->datum), Versammlungsakte::canAccess()
                ? Versammlungsakte::getUrl(['versammlung' => $v->versammlung_id]) : null)->toHtml()
                .e(" · {$v->titel}: {$v->ja} Ja, {$v->nein} Nein, {$v->enthaltung} Enthaltung".($v->geheim ? ' (geheim)' : ''));
        }
        if (($si = $herkunft['sitzung']) !== null) {
            $zeilen['Sitzung'] = $link('Sitzung vom '.Anzeige::datum($si->datum).", TOP {$si->nummer} {$si->titel}",
                Sitzungsakte::canAccess() ? Sitzungsakte::getUrl(['sitzung' => $si->sitzung_id]) : null)->toHtml();
        }
        // Was der Beschluss ausgelöst hat: Ausbuchungen je Mitglied (7.10, V9 6.12.2026)
        $ausbuchungen = app(Ausbuchungen::class)->zumBeschluss((int) $b['id']);
        if ($ausbuchungen !== []) {
            $zeilen['Ausbuchungen'] = implode(', ', array_map(fn (\stdClass $a): string => $link((string) $a->name, Querverweise::partner((int) $a->partner_id))->toHtml()
                .e(' '.Anzeige::euro((string) $a->betrag).($a->entscheidung === 'abgelehnt' ? ' (abgelehnt)' : ($a->entscheidung === null ? ' (wartet)' : ''))), $ausbuchungen));
        }
        // Diese Zeilen sind schon fertiges, maskiertes HTML
        $roh = ['Antrag', 'Abstimmung', 'Mitgliederversammlung', 'Sitzung', 'Ausbuchungen'];

        $html = '<p style="white-space: pre-line">'.e($b['wortlaut']).'</p>';
        if ($b['begruendung']) {
            $html .= '<p class="text-sm" style="margin-top: .5rem"><strong>Begründung:</strong> '.e($b['begruendung']).'</p>';
        }
        $html .= '<dl class="text-sm" style="display: grid; grid-template-columns: max-content 1fr; gap: .25rem 1rem; margin-top: .75rem">';
        foreach ($zeilen as $name => $wert) {
            if (filled($wert)) {
                $html .= '<dt style="font-weight: 600">'.e($name).'</dt><dd>'.(in_array($name, $roh, true) ? (string) $wert : e((string) $wert)).'</dd>';
            }
        }

        return new HtmlString($html.'</dl>');
    }

    private static function schlagwortFeld(): TagsInput
    {
        return TagsInput::make('schlagworte')->label('Schlagworte')->placeholder('Schlagwort + Enter')
            ->suggestions(fn (): array => DB::table('beschluss_schlagwort')->distinct()->orderBy('schlagwort')->pluck('schlagwort')->all());
    }
}
