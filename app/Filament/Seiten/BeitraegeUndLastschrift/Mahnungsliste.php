<?php

declare(strict_types=1);

namespace App\Filament\Seiten\BeitraegeUndLastschrift;

use App\Beitraege\Ausbuchungen;
use App\Beitraege\Mahnungen;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Rechtehinweis;
use App\Filament\Seiten\PostUndDokumente\Ausgangliste;
use App\Filament\Tabelle\FiltertNachPartner;
use App\Filament\Tabelle\NachPartner;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Tabelle\Sammelergebnis;
use App\Filament\Tabelle\Spalte;
use App\Filament\TestmailKnopf;
use App\Filament\Vorlagenfelder;
use App\Kommunikation\Vorlagen;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Reiter „Mahnungen“ (Fachkonzept 7.7): was heute zu mahnen ist, je Schuldner und Stufe, dazu die
 * Fälle für den Vorstand nach der letzten Stufe und die Mahnsperren. Erzeugt werden die Mahnungen
 * als Nachrichten über die Vorlagen (Zweck „Mahnung“); einzeln lässt sich eine Mahnung auch ohne
 * Nachricht vermerken. Nach der letzten Stufe lässt sich ausbuchen (7.10); wartende Ausbuchungen gibt
 * hier eine zweite Person frei. Die Regeln stehen in App\Beitraege\Mahnungen und Ausbuchungen.
 *
 * Mahnen, Vermerken, Mahnsperre, Ausbuchen und die Entscheidung über Ausbuchungen gehen auch für alle markierten
 * Zeilen (Sammelaktion, 8.12.2026). Zeilen der falschen Art werden mit Grund übersprungen.
 *
 * @phpstan-import-type Fall from Mahnungen
 */
final class Mahnungsliste extends Listenseite implements FiltertNachPartner
{
    use NachPartner;
    use ZeigtZaehler;

    protected static ?string $cluster = BeitraegeUndLastschrift::class;

    protected static ?string $navigationLabel = 'Mahnungen';

    protected static ?string $title = 'Mahnungen';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'mahnungen';

    public static function canAccess(): bool
    {
        // Namen und offene Beträge aller Schuldner: nur für die Kasse (wie der Beitragslauf)
        return Gate::allows(Recht::MitgliederSehen->value) && Gate::allows(Recht::FinanzenSummenSehen->value);
    }

    public function table(Table $table): Table
    {
        $recht = Recht::KassenbuchBuchen;

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => $this->zeilen())
            ->description('Überfällige Forderungen je Schuldner und nächster Mahnstufe, Fälle für den Vorstand nach der letzten Stufe, Ausbuchungen, die auf Freigabe warten, und laufende Mahnsperren. Lastschriften, die noch nie zurückkamen, warten auf den nächsten Lauf und erscheinen hier nicht, ebenso Forderungen, deren Mahnung noch im Ausgang liegt.')
            ->emptyStateHeading('Heute ist nichts zu mahnen')
            ->columns([
                Spalte::partner('name', 'Schuldner'),
                Spalte::status('was', 'Stufe')
                    ->color(fn (array $record): string => match ($record['art']) {
                        'vorstand' => 'danger', 'gesperrt' => 'gray', 'ausbuchung' => 'info', default => 'warning',
                    }),
                Spalte::geld('betrag', 'offen'),
                Spalte::text('text', 'Forderungen bzw. Grund'),
                Spalte::datum('ab', 'fällig seit'),
            ])
            ->headerActions([
                // Alle Forderungen mit Zahlungen, Gutschriften und Ausbuchungen (6.12.2026; eigene Liste ohne Reiter)
                Action::make('alleForderungen')->label('Alle Forderungen')->icon('heroicon-o-table-cells')->color('gray')
                    ->visible(fn (): bool => Forderungsliste::canAccess())->url(fn (): string => Forderungsliste::getUrl()),
                Action::make('erzeugen')->label('Mahnungen erzeugen')->icon('heroicon-o-envelope')
                    ->visible(fn (): bool => $this->zeilen()->contains(fn (array $z): bool => $z['art'] === 'stufe'))
                    ->recht($recht)
                    ->modalDescription('Je Schuldner und Stufe entsteht eine Nachricht nach der Kanalwahl. Sie wartet im Ausgang, lässt sich dort einzeln bearbeiten und geht erst nach der Freigabe hinaus. Wer nicht erreichbar ist, bleibt in der Liste.')
                    ->schema([
                        Select::make('stufe')->label('Stufe')->placeholder('alle fälligen Stufen')
                            ->options(fn (): array => array_column(app(Mahnungen::class)->stufen(now()->toDateString()), 'bezeichnung', 'id')),
                        ...Vorlagenfelder::paar(Mahnungen::ZWECK),
                    ])
                    ->modalSubmitActionLabel('Erzeugen')
                    // Vorher die Mahnung des ersten Schuldners an die eigene Adresse (19.11.2026); der Dialog bleibt offen
                    ->extraModalFooterActions(fn (Action $action): array => [TestmailKnopf::fuss($action)])
                    ->action(function (array $data, array $arguments, Action $action): void {
                        $vorlagen = Vorlagenfelder::gewaehlt($data);
                        $stufe = filled($data['stufe'] ?? null) ? (int) $data['stufe'] : null;
                        if (TestmailKnopf::istTest($arguments)) {
                            TestmailKnopf::melden($vorlagen['email'] === null ? ['ok' => false, 'text' => 'Bitte zuerst eine E-Mail-Vorlage wählen.']
                                : app(Mahnungen::class)->testmail(TestmailKnopf::ich(), $vorlagen['email'], $stufe), $action);

                            return;
                        }
                        $ergebnis = null;
                        if ($this->regelnBeachten(function () use (&$ergebnis, $vorlagen, $stufe): void {
                            $ergebnis = app(Mahnungen::class)->erzeugen((int) Auth::id(), $vorlagen, $stufe);
                        }) && $ergebnis !== null) {
                            $n = Notification::make()->title("{$ergebnis['erzeugt']} Mahnungen erzeugt")
                                ->actions($ergebnis['erzeugt'] > 0 && Ausgangliste::canAccess() ? [Action::make('ausgang')->label('Zum Ausgang')->button()->url(Ausgangliste::getUrl())] : []);
                            if ($ergebnis['uebersprungen'] !== []) {
                                $n->warning()->body(count($ergebnis['uebersprungen']).' noch offen: '.implode('; ', array_slice($ergebnis['uebersprungen'], 0, 10))
                                    .(count($ergebnis['uebersprungen']) > 10 ? ' …' : ''))->persistent();
                            } else {
                                $n->success();
                            }
                            $n->send();
                            $this->resetTable();
                        }
                    }),
            ])
            ->recordActions([
                Action::make('ausbuchen')->label('Ausbuchen')->icon('heroicon-o-archive-box-x-mark')->link()->color('danger')
                    ->visible(fn (array $record): bool => $record['art'] === 'vorstand')
                    ->recht($recht)
                    ->modalDescription('Die offenen Forderungen werden nicht mehr eingefordert und nicht mehr gemahnt. Sie bleiben sichtbar; geht doch noch Geld ein, wird es ihnen zugeordnet. Ohne Beschluss gibt eine zweite Person die Ausbuchung frei, sofern die Freigabe eingeschaltet ist.')
                    ->schema([
                        Begruendungsfeld::grund(),
                        Select::make('beschluss')->label('Beschluss des Vorstands (optional)')->searchable()
                            ->options(fn (): array => app(Ausbuchungen::class)->beschluesse()),
                    ])
                    ->modalSubmitActionLabel('Ausbuchen')
                    ->action(function (array $data, array $record): void {
                        $beschluss = filled($data['beschluss'] ?? null) ? (int) $data['beschluss'] : null;
                        if ($this->regelnBeachten(function () use ($data, $record, $beschluss): void {
                            DB::transaction(function () use ($data, $record, $beschluss): void {
                                foreach ($record['forderung_ids'] as $id) {
                                    app(Ausbuchungen::class)->beantragen((int) Auth::id(), $id, (string) $data['grund'], $beschluss);
                                }
                            });
                        })) {
                            Notification::make()->success()->title('Ausbuchung vermerkt')->send();
                            $this->resetTable();
                        }
                    }),
                Action::make('freigeben')->label('Freigeben')->icon('heroicon-o-check')->link()
                    ->visible(fn (array $record): bool => $record['art'] === 'ausbuchung')
                    ->disabled(fn (array $record): bool => ! Gate::allows(Recht::AusbuchungFreigeben->value) || $record['beantragt_von_id'] === Auth::id())
                    ->tooltip(fn (array $record): ?string => $record['beantragt_von_id'] === Auth::id() ? 'Freigeben darf eine andere Person.' : (Rechtehinweis::hinweis(Recht::AusbuchungFreigeben))())
                    ->requiresConfirmation()->modalDescription('Die Forderung ist damit ausgebucht: Sie wird nicht mehr gemahnt oder eingezogen und zählt nicht mehr als offen.')
                    ->action(function (array $record): void {
                        $this->speichern(fn () => app(Ausbuchungen::class)->entscheiden((int) Auth::id(), (int) $record['ausbuchung_id'], true), 'Ausbuchung freigegeben');
                    }),
                Action::make('ablehnen')->label('Ablehnen')->icon('heroicon-o-x-mark')->link()->color('danger')
                    ->visible(fn (array $record): bool => $record['art'] === 'ausbuchung')
                    ->disabled(fn (array $record): bool => ! Gate::allows(Recht::AusbuchungFreigeben->value) || $record['beantragt_von_id'] === Auth::id())
                    ->schema([Textarea::make('bemerkung')->label('Grund der Ablehnung')->required()->rows(2)])
                    ->action(function (array $data, array $record): void {
                        $this->speichern(fn () => app(Ausbuchungen::class)->entscheiden((int) Auth::id(), (int) $record['ausbuchung_id'], false, (string) $data['bemerkung']), 'Ausbuchung abgelehnt');
                    }),
                Action::make('vermerken')->label('Ohne Nachricht vermerken')->icon('heroicon-o-phone')->link()
                    ->visible(fn (array $record): bool => $record['art'] === 'stufe')
                    ->recht($recht)
                    ->modalDescription('Zum Beispiel nach einem Anruf. Die Mahnung zählt als Stufe, es entsteht aber keine Nachricht.')
                    ->schema([TextInput::make('kommentar')->label('Wie gemahnt?')->required()->default('telefonisch erinnert')])
                    ->modalSubmitActionLabel('Vermerken')
                    ->action(function (array $data, array $record): void {
                        $this->speichern(fn () => app(Mahnungen::class)->vermerken((int) Auth::id(), $record['partner_id'], (int) $record['stufe_id'], (string) $data['kommentar']), 'Mahnung vermerkt');
                    }),
                Action::make('sperren')->label('Mahnsperre')->icon('heroicon-o-pause')->link()->color('gray')
                    ->visible(fn (array $record): bool => $record['art'] !== 'gesperrt')
                    ->recht($recht)
                    ->schema([
                        Gueltigkeitsfelder::ab('Ab')->default(now()->toDateString()),
                        DatePicker::make('bis')->label('bis einschließlich (leer = bis auf Weiteres)'),
                        Begruendungsfeld::grund(),
                    ])
                    ->modalSubmitActionLabel('Sperren')
                    ->action(function (array $data, array $record): void {
                        $this->speichern(fn () => app(Mahnungen::class)->sperren($record['partner_id'], (string) $data['ab'],
                            filled($data['bis'] ?? null) ? (string) $data['bis'] : null, (string) $data['grund']), 'Mahnsperre gesetzt');
                    }),
                Action::make('beenden')->label('Sperre beenden')->icon('heroicon-o-play')->link()
                    ->visible(fn (array $record): bool => $record['art'] === 'gesperrt')
                    ->recht($recht)
                    ->schema([
                        DatePicker::make('bis')->label('letzter gesperrter Tag')->required()->default(now()->subDay()->toDateString()),
                        TextInput::make('kommentar')->label('Kommentar (optional)'),
                    ])
                    ->modalSubmitActionLabel('Beenden')
                    ->action(function (array $data, array $record): void {
                        $this->speichern(fn () => app(Mahnungen::class)->sperreBeenden((int) $record['sperre_id'], (string) $data['bis'],
                            filled($data['kommentar'] ?? null) ? (string) $data['kommentar'] : null), 'Mahnsperre beendet');
                    }),
            ])
            ->toolbarActions($this->sammelaktionen($recht)));
    }

    /**
     * Dieselben Schritte wie in der Zeile, für alle markierten Zeilen (8.12.2026).
     *
     * @return list<BulkAction>
     */
    private function sammelaktionen(Recht $recht): array
    {
        $nurArt = fn (string $art, string $grund): \Closure => fn (array $zeile, \Closure $schritt): mixed => $zeile['art'] === $art ? $schritt() : Sammelaktion::ueberspringen($grund);
        $stufe = $nurArt('stufe', 'keine fällige Mahnstufe');
        $ausbuchung = $nurArt('ausbuchung', 'keine wartende Ausbuchung');
        $ausbuchungsrecht = fn (): bool => ! Gate::allows(Recht::AusbuchungFreigeben->value);
        // Eine Person steht mit mehreren Zeilen in der Liste; gesperrt wird sie einmal
        $gesperrt = [];

        return [
            Sammelaktion::fuerAlle('markierteMahnen', 'Mahnen …', function (Collection $zeilen, array $data): Sammelergebnis {
                $ergebnis = new Sammelergebnis(['Mahnung', 'Mahnungen'], 'erzeugt');
                $faelle = $zeilen->filter(fn (array $z): bool => $z['art'] === 'stufe');
                foreach ($zeilen->reject(fn (array $z): bool => $z['art'] === 'stufe') as $z) {
                    $ergebnis->uebersprungen((string) $z['name'], 'keine fällige Mahnstufe');
                }
                if ($faelle->isNotEmpty()) {
                    $erzeugt = app(Mahnungen::class)->erzeugen((int) Auth::id(), Vorlagenfelder::gewaehlt($data),
                        nur: array_values($faelle->map(fn (array $z): string => (string) $z['schluessel'])->all()));
                    $ergebnis->erledigt($erzeugt['erzeugt']);
                    foreach ($erzeugt['uebersprungen'] as $text) {
                        [$name, $grund] = array_pad(explode(': ', $text, 2), 2, '');
                        $ergebnis->uebersprungen($name, $grund);
                    }
                }

                return $ergebnis;
            }, fn (Sammelergebnis $e): array => $e->erledigt > 0 && Ausgangliste::canAccess()
                ? [Action::make('ausgang')->label('Zum Ausgang')->button()->url(Ausgangliste::getUrl())] : [])
                ->icon('heroicon-o-envelope')->recht($recht)
                ->modalHeading('Markierte mahnen')
                ->modalDescription('Je markiertem Schuldner entsteht eine Mahnung seiner fälligen Stufe nach der Kanalwahl. Sie wartet im Ausgang und geht erst nach der Freigabe hinaus.')
                ->schema(Vorlagenfelder::paar(Mahnungen::ZWECK))
                ->modalSubmitActionLabel('Erzeugen'),
            Sammelaktion::jeZeile('alleVermerken', 'Ohne Nachricht vermerken …', ['Mahnung', 'Mahnungen'], 'vermerkt',
                fn (array $z, array $data): mixed => $stufe($z, fn () => app(Mahnungen::class)->vermerken((int) Auth::id(), $z['partner_id'], (int) $z['stufe_id'], (string) $data['kommentar'])))
                ->icon('heroicon-o-phone')->color('gray')->recht($recht)
                ->schema([TextInput::make('kommentar')->label('Wie gemahnt?')->required()->default('telefonisch erinnert')])
                ->modalSubmitActionLabel('Vermerken'),
            Sammelaktion::jeZeile('alleSperren', 'Mahnsperre …', ['Mahnsperre', 'Mahnsperren'], 'gesetzt',
                function (array $z, array $data) use (&$gesperrt): void {
                    if ($z['art'] === 'gesperrt' || isset($gesperrt[$z['partner_id']])) {
                        Sammelaktion::ueberspringen('schon gesperrt');
                    }
                    $gesperrt[$z['partner_id']] = true;
                    app(Mahnungen::class)->sperren($z['partner_id'], (string) $data['ab'], filled($data['bis'] ?? null) ? (string) $data['bis'] : null, (string) $data['grund']);
                })
                ->icon('heroicon-o-pause')->color('gray')->recht($recht)
                ->schema([
                    Gueltigkeitsfelder::ab('Ab')->default(now()->toDateString()),
                    DatePicker::make('bis')->label('bis einschließlich (leer = bis auf Weiteres)'),
                    Begruendungsfeld::grund(),
                ])
                ->modalSubmitActionLabel('Sperren'),
            Sammelaktion::jeZeile('alleAusbuchen', 'Ausbuchen …', ['Fall', 'Fälle'], 'zur Ausbuchung vermerkt',
                fn (array $z, array $data): mixed => $nurArt('vorstand', 'kein Fall für den Vorstand')($z, function () use ($z, $data): void {
                    foreach ($z['forderung_ids'] as $id) {
                        app(Ausbuchungen::class)->beantragen((int) Auth::id(), $id, (string) $data['grund'], filled($data['beschluss'] ?? null) ? (int) $data['beschluss'] : null);
                    }
                }))
                ->icon('heroicon-o-archive-box-x-mark')->color('danger')->recht($recht)
                ->modalDescription('Nur Fälle für den Vorstand nach der letzten Stufe. Ohne Beschluss gibt eine zweite Person jede Ausbuchung frei, sofern die Freigabe eingeschaltet ist.')
                ->schema([
                    Begruendungsfeld::grund(),
                    Select::make('beschluss')->label('Beschluss des Vorstands (optional)')->searchable()
                        ->options(fn (): array => app(Ausbuchungen::class)->beschluesse()),
                ])
                ->modalSubmitActionLabel('Ausbuchen'),
            Sammelaktion::jeZeile('alleFreigeben', 'Ausbuchungen freigeben', ['Ausbuchung', 'Ausbuchungen'], 'freigegeben',
                fn (array $z): mixed => $ausbuchung($z, fn () => $z['beantragt_von_id'] === Auth::id() ? Sammelaktion::ueberspringen('selbst beantragt; freigeben darf eine andere Person')
                    : app(Ausbuchungen::class)->entscheiden((int) Auth::id(), (int) $z['ausbuchung_id'], true)))
                ->icon('heroicon-o-check')->disabled($ausbuchungsrecht)->requiresConfirmation()->modalDescription('Die Forderungen sind damit ausgebucht: Sie werden nicht mehr gemahnt oder eingezogen. Selbst beantragte bleiben aus.'),
            Sammelaktion::jeZeile('alleAblehnen', 'Ausbuchungen ablehnen …', ['Ausbuchung', 'Ausbuchungen'], 'abgelehnt',
                fn (array $z, array $data): mixed => $ausbuchung($z, fn () => $z['beantragt_von_id'] === Auth::id() ? Sammelaktion::ueberspringen('selbst beantragt; entscheiden darf eine andere Person')
                    : app(Ausbuchungen::class)->entscheiden((int) Auth::id(), (int) $z['ausbuchung_id'], false, (string) $data['bemerkung'])))
                ->icon('heroicon-o-x-mark')->color('danger')->disabled($ausbuchungsrecht)
                ->schema([Textarea::make('bemerkung')->label('Grund der Ablehnung')->required()->rows(2)]),
        ];
    }

    /** @return Collection<string, array{art: string, partner_id: int, name: string|null, was: string, betrag: string|null, text: string, ab: string|null, stufe_id: int|null, sperre_id: int|null, forderung_ids: list<int>, ausbuchung_id: int|null, beantragt_von_id: int|null}> */
    private function zeilen(): Collection
    {
        $mahnungen = app(Mahnungen::class);
        $zeilen = collect();
        foreach ($mahnungen->faellig() as $f) {
            $zeilen->put($f['schluessel'], [
                'schluessel' => $f['schluessel'],
                'art' => $f['art'],
                'partner_id' => $f['partner_id'],
                'name' => $f['name'],
                'was' => $f['stufe']['bezeichnung'] ?? 'Vorlage an den Vorstand',
                'betrag' => $f['betrag'],
                'text' => self::forderungstext($f),
                'ab' => $f['ab'],
                'stufe_id' => $f['stufe']['id'] ?? null,
                'sperre_id' => null,
                'forderung_ids' => array_column($f['forderungen'], 'id'),
                'ausbuchung_id' => null,
                'beantragt_von_id' => null,
            ]);
        }
        foreach ($mahnungen->aktiveSperren() as $s) {
            $zeilen->put('sperre-'.$s->id, [
                'art' => 'gesperrt',
                'partner_id' => (int) $s->partner_id,
                'name' => $s->name,
                'was' => 'Mahnsperre',
                'betrag' => null,
                'text' => $s->grund.' ('.Anzeige::datum($s->ab).($s->bis === null ? ' bis auf Weiteres' : ' bis '.Anzeige::datum($s->bis)).')',
                'ab' => null,
                'stufe_id' => null,
                'sperre_id' => (int) $s->id,
                'forderung_ids' => [],
                'ausbuchung_id' => null,
                'beantragt_von_id' => null,
            ]);
        }
        foreach (app(Ausbuchungen::class)->wartend() as $a) {
            $zeilen->put('ausbuchung-'.$a->id, [
                'art' => 'ausbuchung',
                'partner_id' => (int) $a->partner_id,
                'name' => $a->name,
                'was' => 'Ausbuchung freigeben',
                'betrag' => (string) $a->betrag,
                'text' => ($a->bezug ?? 'Forderung '.$a->forderung_id).': '.$a->grund.' (beantragt von '.$a->beantragt_von.')',
                'ab' => null,
                'stufe_id' => null,
                'sperre_id' => null,
                'forderung_ids' => [(int) $a->forderung_id],
                'ausbuchung_id' => (int) $a->id,
                'beantragt_von_id' => (int) $a->beantragt_von_id,
            ]);
        }

        return $zeilen;
    }

    /** @param  Fall  $f */
    private static function forderungstext(array $f): string
    {
        $teile = array_map(fn (array $x): string => ($x['bezug'] ?? 'Forderung '.$x['id']).' ('.Anzeige::euro($x['offen']).')', $f['forderungen']);

        return implode('; ', $teile).($f['letzte'] === null ? '' : ' · zuletzt: '.$f['letzte']);
    }
}
