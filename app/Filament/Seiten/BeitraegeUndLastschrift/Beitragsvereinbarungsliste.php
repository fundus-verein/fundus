<?php

declare(strict_types=1);

namespace App\Filament\Seiten\BeitraegeUndLastschrift;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Concerns\HatStichtag;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Querverweise;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Tabelle\Spalte;
use App\Lastschrift\Mandatsbitten;
use App\Mitglieder\Mitgliedsnummer;
use App\Models\Mitgliedschaft;
use App\Support\Anzeige;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Database\Query\Builder as BuilderVertrag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;

/**
 * Reiter „Beiträge“ (Fachkonzept 7.1 bis 7.3): je laufender Mitgliedschaft die Beitragsvereinbarung
 * zu einer Beitragsart, wie sie am Stichtag gilt: Jahresbetrag (eigener oder laut Beitragssatz),
 * Rhythmus, Zahlweise, Mandat oder Befreiung. Mitgliedschaften ohne Vereinbarung
 * fallen auf (Filter „ohne Vereinbarung“); sie bekämen im Beitragslauf keine Forderung (7.4).
 * Die Regeln stehen in App\Beitraege\Beitragsvereinbarungen.
 */
final class Beitragsvereinbarungsliste extends Listenseite
{
    use HatStichtag;
    use ZeigtZaehler;

    protected static ?string $cluster = BeitraegeUndLastschrift::class;

    protected static ?string $navigationLabel = 'Vereinbarungen & Mandate';

    protected static ?string $title = 'Beiträge';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'beitraege';

    #[Url]
    public ?int $beitragsart = null;

    /**
     * Filter in der Adresse, damit die Partneransicht direkt auf eine Mitgliedschaft springen kann
     * (Querverweise::eintrag).
     *
     * @var array<string, mixed>|null
     */
    #[Url]
    public ?array $tableFilters = null;

    protected static array $rechte = [Recht::MitgliederSehen];

    public function mount(): void
    {
        // Vorgabe: die erste regelmäßige Beitragsart (beim Beispielverein gibt es nur den Mitgliedsbeitrag)
        $this->beitragsart ??= array_key_first($this->beitragsarten());
    }

    /** @var array<string, string|null> Beitragsart, Mitgliedsart und Tag => Mindestbetrag */
    private array $saetze = [];

    public function table(Table $table): Table
    {
        $recht = Recht::MitgliedAendern;
        $nummer = app(Mitgliedsnummer::class);

        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => $this->abfrage())
            ->defaultSort('sortiername')
            ->columns([
                Spalte::mitgliedsnummer(stichtag: fn (): string => $this->tag())->sortable(),
                // Name führt zur Partneransicht (Abkürzung A4, 28.11.2026); Spalte::partner prüft das Recht
                Spalte::partner('anzeigename', 'Name')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('sortiername', $direction === 'desc' ? 'desc' : 'asc'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => Mitgliedschaft::suche($query, $search)),
                TextColumn::make('mitgliedsart')->label('Mitgliedsart')->placeholder('–'),
                TextColumn::make('betrag')->label('Betrag je Jahr')->alignEnd()
                    ->state(fn (Mitgliedschaft $record): string => match (true) {
                        $record->getAttribute('vereinbarung_id') === null => 'keine Vereinbarung',
                        $record->getAttribute('befreiungsgrund') !== null => 'befreit',
                        default => Anzeige::euro($record->getAttribute('jahresbetrag') ?? $this->beitragssatz((int) $record->getAttribute('mitgliedsart_id')) ?? '0.00'),
                    })
                    ->badge(fn (Mitgliedschaft $record): bool => $record->getAttribute('vereinbarung_id') === null || $record->getAttribute('befreiungsgrund') !== null)
                    ->color(fn (Mitgliedschaft $record): ?string => match (true) {
                        $record->getAttribute('vereinbarung_id') === null => 'warning',
                        $record->getAttribute('befreiungsgrund') !== null => 'gray',
                        default => null,
                    })
                    ->tooltip(fn (Mitgliedschaft $record): ?string => $record->getAttribute('befreiungsgrund'))
                    ->description(fn (Mitgliedschaft $record): ?string => $record->getAttribute('vereinbarung_id') !== null
                        && $record->getAttribute('befreiungsgrund') === null && $record->getAttribute('jahresbetrag') === null ? 'laut Beitragssatz' : null),
                TextColumn::make('rhythmus')->label('Rhythmus')->placeholder('–')
                    ->formatStateUsing(fn (string $state): string => Beitragsvereinbarungen::RHYTHMEN[$state] ?? $state),
                TextColumn::make('zahlweise')->label('Zahlweise')->placeholder('–')
                    ->formatStateUsing(fn (string $state): string => Beitragsvereinbarungen::ZAHLWEISEN[$state] ?? $state)
                    // Bei Lastschrift das Mandat und sein Status am Stichtag; ohne aktives Mandat ein Klärungsfall (7.4)
                    ->description(fn (Mitgliedschaft $record): ?string => $record->getAttribute('zahlweise') !== 'lastschrift' ? null
                        : ($record->getAttribute('mandatsreferenz') === null ? 'ohne Mandat'
                            : $record->getAttribute('mandatsreferenz').($record->getAttribute('mandatsstatus') === 'aktiv' ? '' : ' ('.($record->getAttribute('mandatsstatus') ?? 'noch nicht erteilt').')')))
                    ->color(fn (Mitgliedschaft $record): ?string => $record->getAttribute('zahlweise') === 'lastschrift' && $record->getAttribute('mandatsstatus') !== 'aktiv' ? 'warning' : null),
                Spalte::datum('vereinbart_ab', 'Gilt seit'),
                // Bisher nur im Tooltip (Stammdatenfelder::ABDECKUNG, 30.11.2026): so auch filtern und exportieren
                Spalte::kurz('befreiungsgrund', 'Grund der Befreiung')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Querverweise::nurEintrag('mitgliedschaft', 'Mitgliedschaft (intern)', 'mitgliedschaft.id',
                    fn (int $nr): string => 'nur Mitgliedsnummer '.$nummer->anzeigen((int) (Mitgliedschaft::query()->whereKey($nr)->value('mitgliedsnummer') ?? 0), $this->tag())),
                SelectFilter::make('vereinbarung')->label('Vereinbarung')
                    ->options(['ohne' => 'ohne Vereinbarung', 'befreit' => 'befreit', 'zahlend' => 'zahlend', 'ohne_mandat' => 'Lastschrift ohne aktives Mandat', 'verfaellt_bald' => 'Mandat verfällt bald'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'ohne' => $query->whereNull('v.id'),
                        'ohne_mandat' => $query->where('z.zahlweise', 'lastschrift')
                            ->where(fn (Builder $query): Builder => $query->whereNull('smz.status')->orWhere('smz.status', '<>', 'aktiv')),
                        'verfaellt_bald' => tap($query, self::verfaelltBald(...)),
                        'befreit' => $query->whereNotNull('z.befreiungsgrund'),
                        'zahlend' => $query->whereNotNull('z.rhythmus'),
                        default => $query,
                    }),
            ])
            ->recordActions([
                Action::make('vereinbaren')->label('Vereinbaren')->icon('heroicon-o-plus')->link()
                    ->visible(fn (Mitgliedschaft $record): bool => $record->getAttribute('vereinbarung_id') === null)
                    ->recht($recht)
                    ->modalHeading(fn (Mitgliedschaft $record): string => 'Beitrag vereinbaren: '.$record->anzeigename)
                    ->schema(fn (Mitgliedschaft $record): array => Beitragsformular::felder((int) $record->partner_id, null))
                    ->vorbelegen(fn (Mitgliedschaft $record): array => Beitragsformular::vorbelegungNeu((int) $record->id, (int) $this->beitragsart, (int) $record->partner_id,
                        max($this->tag(), (string) ($record->eintritt ?? $this->tag()))))
                    ->action(fn (array $data, Mitgliedschaft $record) => $this->vereinbarungSpeichern($record, null, $data)),
                Action::make('aendern')->label('Ändern ab …')->icon('heroicon-o-pencil')->link()
                    ->visible(fn (Mitgliedschaft $record): bool => $record->getAttribute('vereinbarung_id') !== null)
                    ->recht($recht)
                    ->modalHeading(fn (Mitgliedschaft $record): string => 'Beitrag ändern: '.$record->anzeigename)
                    ->modalDescription('Die Änderung gilt ab dem Datum, meist ab dem nächsten Beitragszeitraum. Der bisherige Stand bleibt im Verlauf.')
                    ->schema(fn (Mitgliedschaft $record): array => Beitragsformular::felder((int) $record->partner_id, (int) $record->getAttribute('vereinbarung_id')))
                    // Mit Stichtag (z. B. aus dem Beitragslauf-Assistenten) ab diesem Tag, sonst ab heute
                    ->vorbelegen(fn (Mitgliedschaft $record): array => Beitragsformular::vorbelegungAendern((int) $record->getAttribute('vereinbarung_id'), $this->tag()))
                    ->action(fn (array $data, Mitgliedschaft $record) => $this->vereinbarungSpeichern($record, (int) $record->getAttribute('vereinbarung_id'), $data)),
                // Abkürzung A10 (28.11.2026): bei verfallenem oder gesperrtem Mandat in die Partneransicht des Zahlers,
                // dort öffnet sich gleich der Mail- oder Brief-Dialog mit der Vorlage „Bitte um ein neues SEPA-Mandat“
                // Als Symbol: Ein dritter Textknopf bricht die Zeile um (UI-Leitbild: dichte Tabellen)
                Action::make('mandatErbitten')->label('Neues Mandat erbitten …')->icon('heroicon-o-envelope')->iconButton()->color('warning')
                    ->visible(fn (Mitgliedschaft $record): bool => $record->getAttribute('zahlweise') === 'lastschrift'
                        && in_array($record->getAttribute('mandatsstatus'), Mandatsbitten::STAENDE, true)
                        && PartnerAnsicht::canAccess() && Gate::allows(Recht::BankdatenSehen->value))
                    ->recht(Recht::NachrichtSchreiben, 'Neues Mandat erbitten …')
                    ->url(fn (Mitgliedschaft $record): string => self::mandatsbitteUrl((int) $record->partner_id, (int) $record->getAttribute('sepa_mandat_id'))),
                Action::make('verlauf')->label('Verlauf')->icon('heroicon-o-clock')->link()->color('gray')
                    ->visible(fn (Mitgliedschaft $record): bool => $record->getAttribute('vereinbarung_id') !== null)
                    ->modalHeading(fn (Mitgliedschaft $record): string => 'Verlauf: '.$record->anzeigename)
                    ->modalContent(fn (Mitgliedschaft $record): HtmlString => $this->verlauf((int) $record->getAttribute('vereinbarung_id')))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Schließen'),
            ])
            ->headerActions([
                Action::make('beitragsartWaehlen')->label(fn (): string => 'Beitragsart: '.($this->beitragsarten()[$this->beitragsart] ?? 'keine'))
                    ->icon('heroicon-o-tag')->color('gray')
                    ->visible(fn (): bool => count($this->beitragsarten()) > 1)
                    ->schema([Select::make('beitragsart')->label('Beitragsart')->required()->options(fn (): array => $this->beitragsarten())])
                    ->vorbelegen(fn (): array => ['beitragsart' => $this->beitragsart])
                    ->action(function (array $data): void {
                        $this->beitragsart = (int) $data['beitragsart'];
                        $this->resetTable();
                    }),
                $this->stichtagAktion(),
            ])
            // Bitte um ein neues Mandat an alle markierten Zahler mit verfallenem oder gesperrtem Mandat (8.12.2026)
            ->toolbarActions([
                Sammelaktion::jeZeile('alleMandatErbitten', 'Neues Mandat erbitten', ['Bitte', 'Bitten'], 'in den Ausgang gelegt', function (Mitgliedschaft $m): void {
                    $mandat = (int) $m->getAttribute('sepa_mandat_id');
                    if ($m->getAttribute('zahlweise') !== 'lastschrift' || ! in_array($m->getAttribute('mandatsstatus'), Mandatsbitten::STAENDE, true)) {
                        Sammelaktion::ueberspringen('Mandat ist nicht verfallen oder gesperrt');
                    }
                    // An den Zahler, dem das Mandat gehört (nicht immer das Mitglied selbst)
                    app(Mandatsbitten::class)->senden($mandat, (int) DB::table('sepa_mandat')->where('id', $mandat)->value('partner_id'));
                }, fn (Mitgliedschaft $m): string => (string) $m->anzeigename)
                    ->icon('heroicon-o-envelope')->color('gray')->recht(Recht::NachrichtSchreiben)
                    ->disabled(fn (): bool => ! Gate::allows(Recht::BankdatenSehen->value))
                    ->requiresConfirmation()
                    ->modalDescription('Je markiertem Zahler mit verfallenem oder gesperrtem Mandat entsteht eine Mail oder ein Brief mit der Vorlage „Bitte um ein neues SEPA-Mandat“, ohne Portal mit der Papiervorlage als Anhang. Alle warten im Ausgang. Andere Zeilen bleiben aus.'),
            ])
            ->emptyStateHeading(fn (): string => $this->beitragsart === null ? 'Noch keine regelmäßige Beitragsart' : 'Keine laufenden Mitgliedschaften')
            ->emptyStateDescription(fn (): ?string => $this->beitragsart === null ? 'Erst unter Beiträge & Lastschrift › Beitragssätze eine Beitragsart (z. B. Mitgliedsbeitrag) und ihren Satz anlegen.' : null));
    }

    /**
     * Laufende Mitgliedschaften am Stichtag mit der Vereinbarung zur gewählten Beitragsart.
     *
     * @return Builder<Mitgliedschaft>
     */
    private function abfrage(): Builder
    {
        $tag = $this->tag();

        return Mitgliedschaft::zumStichtag($tag)
            ->whereIn('mitgliedschaft.status', ['beantragt', 'aktiv', 'ruhend'])
            ->leftJoin('beitragsvereinbarung as v', fn (JoinClause $j) => $j->on('v.mitgliedschaft_id', '=', 'mitgliedschaft.id')
                ->where('v.beitragsart_id', '=', $this->beitragsart ?? 0))
            ->leftJoin('beitragsvereinbarung_zustand as z', fn (JoinClause $j) => $j->on('z.beitragsvereinbarung_id', '=', 'v.id')
                ->whereRaw('z.gueltig @> ?::date', [$tag]))
            ->leftJoin('sepa_mandat as sm', 'sm.id', '=', 'z.sepa_mandat_id')
            ->leftJoin('sepa_mandat_zustand as smz', fn (JoinClause $j) => $j->on('smz.sepa_mandat_id', '=', 'sm.id')
                ->whereRaw('smz.gueltig @> ?::date', [$tag]))
            ->select('mitgliedschaft.*', 'v.id as vereinbarung_id', 'z.jahresbetrag', 'z.rhythmus', 'z.zahlweise',
                'z.befreiungsgrund', 'z.sepa_mandat_id', 'sm.mandatsreferenz', 'smz.status as mandatsstatus')
            ->selectRaw('lower(z.gueltig)::text as vereinbart_ab')
            ->selectRaw('(select a.mitgliedsart_id from mitgliedschaft_mitgliedsart a
                           where a.mitgliedschaft_id = mitgliedschaft.id and a.gueltig @> ?::date) as mitgliedsart_id', [$tag]);
    }

    /**
     * Jahresbetrag nach dem Beitragssatz der Mitgliedsart (Vereinbarung ohne eigenen Betrag), je Anfrage und Art einmal
     * gelesen statt je Zeile; dieselbe Regel wie Beitragsvereinbarungen::jahresbetragAm()
     */
    private function beitragssatz(int $mitgliedsart): ?string
    {
        $schluessel = $this->beitragsart.'|'.$mitgliedsart.'|'.$this->tag();
        if (! array_key_exists($schluessel, $this->saetze)) {
            $this->saetze[$schluessel] = app(Beitragssaetze::class)->am((int) $this->beitragsart, $mitgliedsart, $this->tag())?->mindestbetrag;
        }

        return $this->saetze[$schluessel];
    }

    /** @param  array<string, mixed>  $data */
    private function vereinbarungSpeichern(Mitgliedschaft $record, ?int $vereinbarungId, array $data): void
    {
        $zustand = Beitragsformular::zustand($data);
        $dienst = app(Beitragsvereinbarungen::class);
        $ok = $this->regelnBeachten(fn () => $vereinbarungId === null
            ? $dienst->vereinbaren((int) $record->id, (int) $this->beitragsart, (string) $data['ab'], $zustand, $data['kommentar'] ?? null)
            : $dienst->aendern($vereinbarungId, (string) $data['ab'], $zustand, Gueltigkeitsfelder::folgeAus($data['folge'] ?? null), $data['kommentar'] ?? null));
        if ($ok) {
            Notification::make()->success()->title('Gespeichert')->send();
            if ($vereinbarungId !== null) {
                Beitragsformular::nachAenderung($vereinbarungId, $data);
            }
        }
    }

    private function verlauf(int $vereinbarungId): HtmlString
    {
        $zeilen = '';
        foreach (app(Beitragsvereinbarungen::class)->verlauf($vereinbarungId) as $z) {
            $zeitraum = Anzeige::datum((string) $z->ab).' – '.($z->bis === null ? 'offen' : Anzeige::datum($z->bis.' -1 day'));
            $zeilen .= '<tr><td class="pe-4 py-1 whitespace-nowrap">'.e($zeitraum).'</td><td class="py-1">'.e(self::zustandText($z)).'</td></tr>';
        }

        return new HtmlString('<table class="text-sm w-full">'.$zeilen.'</table>');
    }

    /** Ein Zustand in einer Zeile; auch für die Partneransicht */
    public static function zustandText(\stdClass $z): string
    {
        if ($z->befreiungsgrund !== null) {
            return 'beitragsfrei: '.$z->befreiungsgrund;
        }

        return ($z->jahresbetrag === null ? 'laut Beitragssatz' : Anzeige::euro((string) $z->jahresbetrag).' je Jahr')
            .', '.(Beitragsvereinbarungen::RHYTHMEN[$z->rhythmus] ?? $z->rhythmus)
            .', '.(Beitragsvereinbarungen::ZAHLWEISEN[$z->zahlweise] ?? $z->zahlweise)
            .($z->sepa_mandat_id === null ? '' : ', Mandat '.DB::table('sepa_mandat')->where('id', $z->sepa_mandat_id)->value('mandatsreferenz'));
    }

    /**
     * Ziel von „Neues Mandat erbitten …“: die Partneransicht des Zahlers mit dem Mail- oder Brief-Dialog. Filament öffnet aus
     * einem Link nur Aktionen mit Dialog, darum gleich dieser statt des Knopfs an der Mandatszeile. Geht weder Mail noch
     * Brief (keine Vorlage, kein Weg), nur die Partneransicht; dort sagt der Knopf am Mandat, warum.
     */
    /**
     * Lastschriftzahler, deren Mandat in den nächsten Monaten verfällt (36 Monate ohne Lastschrift, 8.2). Wie viele Monate
     * vorher, sagt lastschrift.verfall_vorwarnung_monate; 0 = keine. Dieselbe Bedingung zählt die Arbeitsliste.
     *
     * Schränkt die übergebene Abfrage ein (Eloquent für die Liste, Query-Builder für die Arbeitsliste).
     *
     * @param  BuilderVertrag  $query  mit den Spalten der Liste (z = Beitragszustand, sm/smz = Mandat und sein Zustand)
     */
    public static function verfaelltBald(BuilderVertrag $query): void
    {
        $heute = now()->toDateString();
        $monate = (int) app(Vereinsparameter::class)->wert('lastschrift.verfall_vorwarnung_monate', $heute);

        $query->where('z.zahlweise', 'lastschrift')->whereIn('smz.status', ['aktiv', 'gesperrt'])
            ->whereRaw('sepa_mandat_verfaellt_am(sm.id) < (?::date + make_interval(months => ?))::date', [$heute, $monate]);
    }

    public static function mandatsbitteUrl(int $partnerId, int $mandatId): string
    {
        $kanal = app(Mandatsbitten::class)->kanal($partnerId, now()->toDateString())['kanal'];

        return PartnerAnsicht::getUrl(['partner' => $partnerId] + ($kanal === null ? [] : [
            'action' => $kanal === 'email' ? 'mailSchreiben' : 'briefSchreiben',
            'actionArguments' => ['zweck' => Mandatsbitten::ZWECK, 'mandat' => $mandatId],
        ]));
    }

    /** @return array<int, string> regelmäßige Beitragsarten am Stichtag */
    private function beitragsarten(): array
    {
        $liste = [];
        foreach (app(Beitragsarten::class)->gueltigAm($this->tag()) as $art) {
            if ($art->kategorie === 'regelmaessig') {
                $liste[(int) $art->id] = (string) $art->bezeichnung;
            }
        }

        return $liste;
    }
}
