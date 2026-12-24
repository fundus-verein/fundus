<?php

declare(strict_types=1);

namespace App\Filament\Spaltenfilter;

use App\Datenschutz\GesperrtePersonen;
use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Bereiche\Kassenbuch;
use App\Filament\Bereiche\Spenden;
use App\Filament\Tabelle\FiltertNachPartner;
use App\Filament\Tabelle\FrischeZeilen;
use App\Filament\Tabelle\Spalte;
use App\Filament\Tabelle\Zeilenklick;
use App\Support\Suche\Suchmuster;
use Carbon\CarbonInterface;
use Closure;
use Filament\Actions\Action;
use Filament\Support\ArrayRecord;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as Abfrage;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;

/**
 * Spaltenfilter wie in Excel für eine Filament-Seite mit Tabelle (siehe Spaltenfilter). Die Seite
 * implementiert MitSpaltenfiltern und nennt in spaltenfilter() je Spalte den Filament-Filter dahinter.
 *
 * Beide öffentlichen Methoden ruft der Browser auf. Darum prüfen sie die Spalte gegen spaltenfilter()
 * und nehmen nur Werte an, die der Filter kennt; die eigentliche Einschränkung macht weiter der Filter
 * selbst (bei der Mitgliederliste Mitgliederfilter::pruefen).
 */
trait Spaltenfiltern
{
    use FrischeZeilen;
    use Listenexport;

    /**
     * Zustand der automatischen Spaltenfilter (Spaltenauswahl), Spalte => Auswahl. In der Adresse als
     * „spalten“, damit Lesezeichen und Links die gefilterte Liste öffnen.
     *
     * @var array<string, array<string, mixed>>
     */
    #[Url(as: 'spalten', except: [])]
    public array $spaltenauswahl = [];

    /** Datenquelle einer records()-Tabelle vor dem Filtern (mitSpaltenfiltern) */
    private ?Closure $spaltenQuelle = null;

    /** @var array<string, string>|null Spalte => Typ, je Anfrage einmal ermittelt */
    private ?array $spaltenTypen = null;

    /** @var Collection<array-key, mixed>|null Zeilen einer records()-Tabelle vor dem Filtern */
    private ?Collection $spaltenRohzeilen = null;

    /** Zählt das Menü einer Spalte gerade Werte? Dann bleiben gesperrte Personen ganz weg (gesperrteAusAbfrage) */
    private bool $zaehltWerte = false;

    /**
     * Am Ende von table(): richtet den Klick auf die Zeile ein (Zeilenklick) und hängt die automatischen Spaltenfilter an die Abfrage oder die Zeilen.
     * Jede Spalte bekommt einen Trichter. Spalten mit eigener Ergebnisspalte filtern über SQL (bzw. den
     * Zeilenwert), alle anderen (Beziehung „a.b“, berechnet) über den angezeigten Text.
     */
    protected function mitSpaltenfiltern(Table $table): Table
    {
        $this->leisteOrdnen($table);
        Zeilenklick::einrichten($table);
        // „Nur dieser Partner“ über die Adresse (Tabelle\NachPartner, V4)
        if ($this instanceof FiltertNachPartner) {
            $this->nachPartnerKnopf($table);
        }
        if ($table->hasQuery()) {
            return $table->modifyQueryUsing(function (Builder $query): Builder {
                if ($this instanceof FiltertNachPartner) {
                    $query = $this->nachPartnerAbfrage($query);
                }
                $query = $this->gesperrteAusAbfrage($query);
                $this->spaltenTypen ??= Spaltenauswahl::typenDerAbfrage($query->clone());
                $grund = $query->clone();
                Spaltenauswahl::abfrageEinschraenken($query, $grund, $this->gueltigeAuswahl(), $this->spaltenTypen);
                $anzeige = $this->anzeigeauswahl();
                if ($anzeige !== []) {
                    // Angezeigter Text gibt es nur in PHP: passende Schlüssel einmal ermitteln
                    $datensaetze = $grund->get();
                    foreach ($anzeige as $spalte => $zustand) {
                        $texte = $this->angezeigt($spalte, $datensaetze);
                        $passend = array_keys(array_filter($texte, fn (string $t): bool => Spaltenauswahl::passt($t, $zustand)));
                        $query->whereKey($passend);
                    }
                }

                return $query;
            });
        }
        $this->spaltenQuelle = $table->getDataSource();

        return $table->records(function (): Collection|LengthAwarePaginator {
            // Filament ruft das nur, wenn es seine Zeilen neu braucht (z. B. nach einer Aktion): dann
            // auch die Quelle neu lesen, nicht den Stand von vorher
            $this->spaltenRohzeilen = null;
            $this->spaltenTypen = null;

            return $this->zeilenSeite($this->zeilenSortieren($this->zeilenAuswaehlen($this->rohzeilen())));
        });
    }

    /**
     * Spalten mit einer Partner-ID, bei denen die ganze Zeile verschwindet, wenn die Person gesperrt ist (Art. 18,
     * Fachkonzept 17.3). Vorgabe: Handelt die Zeile von der Person (partner_id), fällt sie weg. In den Bereichen mit Geld
     * bleibt sie stehen, damit Summen stimmen; dort steht „gesperrte Person“. Ebenso, wenn die Person nur eine Angabe an
     * einer Sache ist (Verantwortliche einer Veranstaltung). Seiten mit anderer Regel überschreiben das.
     *
     * @return list<string>
     */
    protected function zeileFaelltWegBei(): array
    {
        return in_array(static::getCluster(), [BeitraegeUndLastschrift::class, Kassenbuch::class, Spenden::class], true) ? [] : ['partner_id'];
    }

    /**
     * Darf die Liste Zeilen weglassen, deren Text einen gesperrten Namen nennt (Dokumenttitel, Absender einer Mail)?
     * Nur in Listen über Personen und Post; große Listen wie das Änderungsprotokoll ersetzen den Namen stattdessen.
     */
    protected function zeileFaelltWegBeiText(): bool
    {
        return $this->zeileFaelltWegBei() !== [];
    }

    /** @return list<string> alle Spalten der Liste mit einer Partner-ID */
    private function partnerIdSpalten(): array
    {
        $spalten = ['partner_id', ...$this->zeileFaelltWegBei()];
        foreach ($this->getTable()->getColumns() as $spalte) {
            $spalten[] = Spalte::partnerIdSpalte($spalte);
        }

        return array_values(array_unique(array_filter($spalten)));
    }

    /** Wird gerade nach Text gesucht oder gefiltert? Dann darf ein Treffer nicht verraten, wer hinter dem Platzhalter steht. */
    private function suchtGerade(): bool
    {
        return $this->zaehltWerte || filled($this->getTableSearch()) || $this->spaltenauswahl !== []
            || array_filter($this->getTableColumnSearches()) !== [];
    }

    /**
     * Gesperrte Personen aus den Zeilen einer records()-Tabelle nehmen oder unkenntlich machen.
     *
     * @param  Collection<array-key, mixed>  $zeilen
     * @return Collection<array-key, mixed>
     */
    private function gesperrteAusZeilen(Collection $zeilen): Collection
    {
        $gesperrt = app(GesperrtePersonen::class);
        if ($gesperrt->ids() === []) {
            return $zeilen;
        }
        $weg = $this->zeileFaelltWegBei();
        // Die Suche läuft bei diesen Listen schon im Dienst, vor dem Unkenntlichmachen
        $sucht = filled($this->getTableSearch());
        $spalten = $this->partnerIdSpalten();

        return $zeilen
            ->reject(fn (mixed $z): bool => is_array($z) && array_any($spalten,
                fn (string $s): bool => $gesperrt->verborgen($z[$s] ?? null) && ($sucht || in_array($s, $weg, true))))
            ->map(fn (mixed $z): mixed => is_array($z) ? $this->zeileOhneGesperrte($z, $spalten, $gesperrt) : $z);
    }

    /**
     * Dasselbe für Listen mit Abfrage: Zeilen ausschließen, übrige nach dem Lesen unkenntlich machen.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private function gesperrteAusAbfrage(Builder $query): Builder
    {
        $gesperrt = app(GesperrtePersonen::class);
        $ids = $gesperrt->ids();
        if ($ids === []) {
            return $query;
        }
        $this->spaltenTypen ??= Spaltenauswahl::typenDerAbfrage($query->clone());
        $spalten = array_values(array_intersect($this->partnerIdSpalten(), array_keys($this->spaltenTypen)));
        $sucht = $this->suchtGerade();
        $weg = $sucht ? $spalten : array_values(array_intersect($this->zeileFaelltWegBei(), $spalten));
        $text = $sucht || $this->zeileFaelltWegBeiText();
        if ($weg !== [] || $text) {
            $namen = $text ? $gesperrt->eindeutigeNamen() : [];
            $query->whereKeyNot(self::ergebnis($query->clone())
                ->where(function (Abfrage $q) use ($weg, $ids, $namen): void {
                    foreach ($weg as $spalte) {
                        $q->orWhereIn('t.'.$spalte, $ids);
                    }
                    // Die ganze Ergebniszeile als Text: findet den Namen in jeder Spalte, ohne sie einzeln zu nennen
                    foreach ($namen as $name) {
                        $q->orWhereRaw('strpos(lower(t::text), lower(?)) > 0', [$name]);
                    }
                })->pluck('t.'.$query->getModel()->getKeyName())->all());
        }

        return $query->afterQuery(function (mixed $zeilen) use ($spalten, $gesperrt): void {
            foreach (is_iterable($zeilen) ? $zeilen : [] as $zeile) {
                if ($zeile instanceof Model) {
                    $zeile->setRawAttributes($this->zeileOhneGesperrte($zeile->getAttributes(), $spalten, $gesperrt), true);
                }
            }
        });
    }

    /**
     * @param  array<string, mixed>  $zeile
     * @param  list<string>  $spalten  Spalten mit Partner-ID
     * @return array<string, mixed>
     */
    private function zeileOhneGesperrte(array $zeile, array $spalten, GesperrtePersonen $gesperrt): array
    {
        foreach ($spalten as $id) {
            if ($gesperrt->verborgen($zeile[$id] ?? null)) {
                $zeile = $gesperrt->zeileMaskieren($zeile, (int) $zeile[$id]);
            }
        }

        return $gesperrt->texteMaskieren($zeile);
    }

    /**
     * Leiste über der Tabelle überall gleich (25.11.2026): links Stichtag, dann die Freitextsuche, rechts Filter,
     * Spalten und „Exportieren …“. Der Knopf „Stichtag“ kommt dafür aus den Kopfknöpfen in die Leiste; die Reihenfolge
     * macht das Theme (kompakt.blade.php, .fu-leiste-…).
     */
    private function leisteOrdnen(Table $table): void
    {
        $kopf = $table->getHeaderActions();
        $stichtag = array_values(array_filter($kopf, fn (mixed $a): bool => $a instanceof Action && $a->getName() === 'stichtag'));
        $leiste = $table->getToolbarActions();
        if ($stichtag !== []) {
            $table->headerActions(array_values(array_filter($kopf, fn (mixed $a): bool => ! in_array($a, $stichtag, true))));
            $stichtag[0]->extraAttributes(['class' => 'fu-leiste-stichtag'], merge: true);
        }
        $table->toolbarActions([...$stichtag, $this->suchhilfe(), ...$leiste, $this->exportAktion()->extraAttributes(['class' => 'fu-leiste-export'], merge: true)]);
    }

    /**
     * (i) gleich hinter dem Suchfeld: die Suchsprache in Kürze (V14, 6.12.2026). Nur Hinweis, kein Tab-Halt
     * (UI-Leitbild: Hilfe als Tooltip, nicht per Tab anspringbar).
     */
    private function suchhilfe(): Action
    {
        return Action::make('suchhilfe')->label('So wird gesucht')->hiddenLabel()->icon('heroicon-o-information-circle')->iconButton()->color('gray')
            ->tooltip('Schreibweise egal (ä = ae, ß = ss) · M??er, Schmi* · Liste: a; b oder Zeilen einfügen · -ohne · =genau · ~ähnlich · >100, 1.1.2026..31.3.2026 · (leer). Ähnliche Treffer stehen unter den genauen.')
            ->visible(fn (): bool => $this->getTable()->isSearchable())
            ->extraAttributes(['class' => 'fu-leiste-suchhilfe', 'tabindex' => '-1'], merge: true);
    }

    /**
     * Eine Seite der gefilterten und sortierten Zeilen. Filament teilt records()-Tabellen nur in
     * Seiten, wenn die Datenquelle einen Paginator liefert (HasRecords::getTableRecords); mit der
     * ganzen Sammlung schickte die Soll-Liste bei 1.000 Mitgliedern 10 MB HTML (ca. 9 s statt
     * 0,8 s). Geschnitten wird erst nach Filtern und Sortieren, damit Seite 2 die Fortsetzung der
     * sortierten Liste ist.
     *
     * @param  Collection<array-key, mixed>  $zeilen
     * @return Collection<array-key, mixed>|LengthAwarePaginator<array-key, mixed>
     */
    private function zeilenSeite(Collection $zeilen): Collection|LengthAwarePaginator
    {
        $proSeite = $this->getTableRecordsPerPage();
        if (! $this->getTable()->isPaginated() || ! is_numeric($proSeite) || (int) $proSeite < 1) {
            return $zeilen; // „Alle“ oder ohne Seiten
        }
        $proSeite = (int) $proSeite;
        // Nach einem Filter kann die gemerkte Seite hinter dem Ende liegen: dann die letzte zeigen
        $seite = min(max(1, (int) $this->getTablePage()), max(1, (int) ceil($zeilen->count() / $proSeite)));

        return new LengthAwarePaginator($zeilen->forPage($seite, $proSeite), $zeilen->count(), $proSeite, $seite,
            ['pageName' => $this->getTablePaginationPageName()]);
    }

    /**
     * Alle Zeilen in Filter und Sortierung der Liste, über alle Seiten hinweg, mit ihrem Schlüssel. Braucht das
     * Blättern im Fenster (App\Filament\Tabelle\Blaettern), damit „nächster“ dasselbe meint wie in der Liste.
     * Der Schlüssel kommt wie bei Filament aus getTableRecordKey, auch wenn die Abfrage verbindet.
     *
     * @return list<array{0: string, 1: Model|array<string, mixed>}>
     */
    protected function alleZeilen(): array
    {
        if ($this->getTable()->hasQuery()) {
            $abfrage = $this->getFilteredSortedTableQuery();

            return $abfrage === null ? [] : array_values($abfrage->get()
                ->map(fn (Model $zeile): array => [$this->getTableRecordKey($zeile), $zeile])->all());
        }
        $this->spaltenRohzeilen = null;

        return array_values($this->zeilenSortieren($this->zeilenAuswaehlen($this->rohzeilen()))
            ->map(fn (mixed $zeile, int|string $k): array => is_array($zeile)
                ? [(string) ($zeile[ArrayRecord::getKeyName()] ?? $k), $zeile] : [(string) $k, (array) $zeile])
            ->all());
    }

    /**
     * Zeilen einer records()-Tabelle nach allen gewählten Spaltenfiltern.
     *
     * @param  Collection<array-key, mixed>  $zeilen
     * @return Collection<array-key, mixed>
     */
    private function zeilenAuswaehlen(Collection $zeilen): Collection
    {
        $zeilen = Spaltenauswahl::zeilenFiltern($zeilen, $this->gueltigeAuswahl(), $this->spaltentypen());
        foreach ($this->anzeigeauswahl() as $spalte => $zustand) {
            $texte = $this->angezeigt($spalte, $zeilen);
            $zeilen = $zeilen->filter(fn (mixed $zeile, int|string $k): bool => Spaltenauswahl::passt($texte[$k] ?? '', $zustand));
        }

        return $zeilen;
    }

    /**
     * @param  Collection<array-key, mixed>  $zeilen
     * @return Collection<array-key, mixed>
     */
    private function zeilenSortieren(Collection $zeilen): Collection
    {
        $spalte = $this->getTableSortColumn();
        if ($spalte === null || $this->getTable()->getColumn($spalte) === null) {
            return $zeilen;
        }
        $typ = $this->spaltentypen()[$spalte] ?? null;
        // Spalten ohne Zeilenwert: nach dem Rohwert der Zelle (Datum als ISO), sonst nach dem Text
        $werte = $typ === null ? $this->angezeigt($spalte, $zeilen, roh: true) : [];

        return Spaltenauswahl::zeilenSortieren($zeilen,
            fn (mixed $zeile, int|string $k): mixed => $typ === null ? ($werte[$k] ?? null) : (is_array($zeile) ? ($zeile[$spalte] ?? null) : null),
            in_array($typ, ['zahl', 'bool'], true), $this->getTableSortDirection() === 'desc');
    }

    /**
     * Gewählte Filter auf Spalten ohne eigene Ergebnis- oder Zeilenspalte.
     *
     * @return array<string, array<string, mixed>>
     */
    private function anzeigeauswahl(): array
    {
        $typen = $this->spaltenTypen ?? ($this->getTable()->hasQuery() ? [] : $this->spaltentypen());

        return array_diff_key($this->gueltigeAuswahl(), $typen);
    }

    /**
     * Die Auswahl aus der Adresse, begrenzt auf Spalten mit automatischem Filter (Audit 20.11.2026, B-01).
     *
     * `$spaltenauswahl` kommt aus dem Browser (Adresse „spalten“ oder Livewire). Ohne diese Grenze ließe sich
     * nach jeder Spalte des Abfrage-Ergebnisses filtern, auch nach nicht angezeigten wie `users.password`:
     * Ob eine Zeile erscheint, verriete dann Zeichen für Zeichen ihren Inhalt. Spalten, die die Seite gerade
     * mit visible()/hidden() ausblendet, zählen ebenfalls nicht: Sie sind in dieser Ansicht nicht zu sehen,
     * also darf auch ihr Wert nicht über den Filter durchscheinen (vom Ein-/Ausblenden der Person abgesehen).
     *
     * @return array<string, array<string, mixed>>
     */
    private function gueltigeAuswahl(): array
    {
        $automatisch = array_filter(
            $this->spaltenfilter(),
            fn (Spaltenfilter $f, string $spalte): bool => $f->art === Spaltenfilter::AUTOMATISCH
                && $this->getTable()->getColumn($spalte)?->isHidden() === false,
            ARRAY_FILTER_USE_BOTH,
        );

        return array_filter(array_intersect_key($this->spaltenauswahl, $automatisch), is_array(...));
    }

    /**
     * Angezeigter Text (oder Rohwert zum Sortieren) einer Spalte je Datensatz, Schlüssel wie in der
     * Tabelle (Modell: Primärschlüssel, Zeilen: Schlüssel der Sammlung).
     *
     * @param  iterable<array-key, mixed>  $datensaetze
     * @return array<array-key, string>
     */
    private function angezeigt(string $spalte, iterable $datensaetze, bool $roh = false): array
    {
        $column = $this->getTable()->getColumn($spalte);
        if ($column === null) {
            return [];
        }
        $texte = [];
        foreach ($datensaetze as $k => $datensatz) {
            if (! $datensatz instanceof Model && ! is_array($datensatz)) {
                continue;
            }
            $zustand = $column->record($datensatz)->getState();
            $schluessel = $datensatz instanceof Model ? $datensatz->getKey() : $k;
            if (! is_int($schluessel) && ! is_string($schluessel)) {
                continue;
            }
            $texte[$schluessel] = match (true) {
                $roh && $zustand instanceof CarbonInterface => $zustand->format('Y-m-d H:i:s'),
                $roh && (is_int($zustand) || is_float($zustand)) => sprintf('%020.4f', $zustand + 1e15),
                default => Spaltenauswahl::anzeige($column, $zustand),
            };
        }

        return $texte;
    }

    /**
     * Vorgabe: ein automatischer Filter je Spalte. Seiten mit eigenen Filtern (Mitgliederliste)
     * überschreiben das; Ausnahmen über ohneSpaltenfilter().
     *
     * @return array<string, Spaltenfilter>
     */
    public function spaltenfilter(): array
    {
        $filter = [];
        foreach (array_keys($this->getTable()->getColumns()) as $name) {
            if (! in_array($name, $this->ohneSpaltenfilter(), true)) {
                $filter[$name] = Spaltenfilter::automatisch($name);
            }
        }

        return $filter;
    }

    /**
     * Sortierknopf im Kopf: Filament-Spalten mit sortable(), bei records()-Tabellen zusätzlich jede
     * Spalte mit automatischem Filter (dort sortiert mitSpaltenfiltern die Zeilen selbst).
     */
    public function spalteSortierbar(Column $column): bool
    {
        return $column->isSortable()
            || (! $this->getTable()->hasQuery() && ($this->spaltenfilter()[$column->getName()] ?? null)?->art === Spaltenfilter::AUTOMATISCH);
    }

    /** @return list<string> Spalten ohne Trichter (z. B. lange Texte, Knöpfe) */
    protected function ohneSpaltenfilter(): array
    {
        return [];
    }

    /** @return array<string, string> */
    private function spaltentypen(): array
    {
        if ($this->spaltenTypen === null) {
            if ($this->getTable()->hasQuery()) {
                // Der Abfrage-Haken aus mitSpaltenfiltern liest die Typen dabei aus
                $this->getTable()->getQuery();
            } else {
                $this->spaltenTypen = Spaltenauswahl::typenDerZeilen($this->rohzeilen());
            }
        }

        return $this->spaltenTypen ?? [];
    }

    /** @return Collection<array-key, mixed> */
    private function rohzeilen(): Collection
    {
        if ($this->spaltenRohzeilen !== null || $this->spaltenQuelle === null) {
            return $this->spaltenRohzeilen ?? collect();
        }
        // Dieselben Werte, die Filament der Datenquelle gibt (HasRecords::getTableRecords)
        $zeilen = $this->getTable()->evaluate($this->spaltenQuelle, [
            'columnSearches' => fn (): array => $this->getTableColumnSearches(),
            'filters' => fn (): ?array => $this->tableFilters,
            'page' => fn (): int|string => $this->getTablePage(),
            'recordsPerPage' => fn (): int|string|null => $this->getTableRecordsPerPage(),
            'search' => fn (): ?string => $this->getTableSearch(),
            'sort' => fn (): array => [$this->getTableSortColumn(), $this->getTableSortDirection()],
            'sortColumn' => fn (): ?string => $this->getTableSortColumn(),
            'sortDirection' => fn (): ?string => $this->getTableSortDirection(),
        ]);

        $zeilen = $zeilen instanceof Collection ? $zeilen : collect(is_array($zeilen) ? $zeilen : []);
        if ($this instanceof FiltertNachPartner) {
            $zeilen = $this->nachPartnerZeilen($zeilen);
        }
        $zeilen = $this->gesperrteAusZeilen($zeilen);

        // Schlüssel wie Filament (HasRecords::getTableRecords): Zellen brauchen ihn schon beim Filtern
        return $this->spaltenRohzeilen = $zeilen->map(function (mixed $zeile, int|string $k): mixed {
            if (is_array($zeile)) {
                $zeile[ArrayRecord::getKeyName()] ??= (string) $k;
            }

            return $zeile;
        });
    }

    /**
     * Menü einer automatischen Spalte: Werte ohne den eigenen Filter.
     *
     * @return array{art: string, werte: list<array{wert: string, text: string, anzahl: int}>, leer: int, weitere: int}
     */
    private function automatischZaehlen(string $spalte, string $suche): array
    {
        $typ = $this->spaltentypen()[$spalte] ?? null;
        $art = $this->spaltenauswahl[$spalte]['art'] ?? null;
        $art = is_string($art) ? $art : null;
        $column = $this->getTable()->getColumn($spalte);
        $vorher = $this->spaltenauswahl;
        unset($this->spaltenauswahl[$spalte]);
        $this->zaehltWerte = true;
        try {
            if ($this->getTable()->hasQuery()) {
                $abfrage = $this->getFilteredTableQuery() ?? throw new \LogicException('Tabelle ohne Abfrage');
                if ($typ !== null) {
                    return Spaltenauswahl::abfrageZaehlen($abfrage, $spalte, $typ, $art, $suche, $column);
                }
                $datensaetze = $abfrage->get();
            } else {
                $datensaetze = $this->zeilenAuswaehlen($this->rohzeilen());
                if ($typ !== null) {
                    return Spaltenauswahl::zeilenZaehlen($datensaetze, $spalte, $typ, $art, $suche, $column);
                }
            }
            // Spalte ohne eigenen Wert: nach dem angezeigten Text zählen
            $texte = collect($this->angezeigt($spalte, $datensaetze))->map(fn (string $t): array => ['text' => $t]);

            return Spaltenauswahl::zeilenZaehlen($texte, 'text', 'text', $art, $suche, null);
        } finally {
            $this->zaehltWerte = false;
            $this->spaltenauswahl = $vorher;
        }
    }

    /**
     * Werte für das geöffnete Menü, aus der Tabelle mit allen anderen Filtern und der Suche, aber ohne
     * den eigenen Filter (wie Excel). `#[Renderless]`: Das Öffnen des Menüs zeichnet die Tabelle nicht neu.
     *
     * @return array{art?: string, werte: list<array{wert: string, text: string, anzahl: int}>, leer?: int, weitere?: int}
     */
    #[Renderless]
    public function spaltenfilterWerte(string $spalte, string $suche = ''): array
    {
        $filter = $this->spaltenfilterVon($spalte);
        if ($filter->art === Spaltenfilter::AUTOMATISCH) {
            return $this->automatischZaehlen($spalte, mb_substr(trim($suche), 0, 100));
        }
        $abfrage = $this->abfrageOhne($filter);

        return match ($filter->art) {
            Spaltenfilter::WERTE => ['werte' => $this->werteZaehlen($filter, $abfrage)],
            Spaltenfilter::TEXT => $this->texteZaehlen($filter, $abfrage, mb_substr(trim($suche), 0, 100)),
            default => ['werte' => $this->jahreZaehlen($filter, $abfrage)],
        };
    }

    /**
     * Auswahl aus dem Menü übernehmen. Erwartet je nach Art
     *   werte: ['werte' => list<string>] (leer = alle)
     *   text:  ['text' => string, 'leer' => bool]
     *   jahre: ['ab' => ?int, 'bis' => ?int]
     *
     * @param  array<string, mixed>  $auswahl
     */
    public function spaltenfilterSetzen(string $spalte, array $auswahl): void
    {
        $filter = $this->spaltenfilterVon($spalte);
        if ($filter->art === Spaltenfilter::AUTOMATISCH) {
            $art = $auswahl['art'] ?? null;
            $neu = is_string($art) ? Spaltenauswahl::bereinigen($auswahl, $art) : null;
            if ($neu === null) {
                unset($this->spaltenauswahl[$spalte]);
            } else {
                $this->spaltenauswahl[$spalte] = $neu;
            }
            $this->flushCachedTableRecords();
            $this->resetPage();

            return;
        }
        $zustand = $this->tableFilters ?? [];

        switch ($filter->art) {
            case Spaltenfilter::WERTE:
                $erlaubt = array_map('strval', array_keys($this->filamentFilter($filter->filter)->getOptions()));
                $werte = array_values(array_intersect($erlaubt, array_map('strval', (array) ($auswahl['werte'] ?? []))));
                $zustand[$filter->filter]['values'] = $werte;
                break;
            case Spaltenfilter::TEXT:
                $zustand[$filter->filter][$filter->feld] = mb_substr(trim((string) ($auswahl['text'] ?? '')), 0, 100) ?: null;
                if ($filter->leerFilter !== null && $filter->leerWert !== null) {
                    $leer = array_values(array_diff(array_map('strval', (array) ($zustand[$filter->leerFilter]['values'] ?? [])), [$filter->leerWert]));
                    if (($auswahl['leer'] ?? false) === true) {
                        $leer[] = $filter->leerWert;
                    }
                    $zustand[$filter->leerFilter]['values'] = $leer;
                }
                break;
            default:
                $ab = self::jahrOderNull($auswahl['ab'] ?? null);
                $bis = self::jahrOderNull($auswahl['bis'] ?? null);
                if ($ab !== null && $bis !== null && $ab > $bis) {
                    [$ab, $bis] = [$bis, $ab];
                }
                $zustand[$filter->filter] = ['ab' => $ab, 'bis' => $bis];
        }

        $this->tableFilters = $zustand;
        // Wie „Filter anwenden“ im Filterfeld: Feld und Tabelle zeigen denselben Stand
        if ($this->getTable()->hasDeferredFilters()) {
            $this->tableDeferredFilters = $zustand;
        }
        $this->handleTableFilterUpdates();
    }

    /** @return array<string, mixed> */
    public function spaltenfilterZustand(string $spalte): array
    {
        $filter = $this->spaltenfilterVon($spalte);
        if ($filter->art === Spaltenfilter::AUTOMATISCH) {
            $a = $this->spaltenauswahl[$spalte] ?? [];

            return ['aktiv' => $a !== [], 'art' => $a['art'] ?? null, 'werte' => $a['werte'] ?? [], 'text' => $a['text'] ?? '',
                'leer' => $a['leer'] ?? false, 'leerWaehlbar' => true, 'ab' => $a['ab'] ?? null, 'bis' => $a['bis'] ?? null];
        }
        $f = $this->tableFilters[$filter->filter] ?? [];

        switch ($filter->art) {
            case Spaltenfilter::WERTE:
                $werte = array_values(array_map('strval', (array) ($f['values'] ?? [])));

                return ['aktiv' => $werte !== [], 'werte' => $werte];
            case Spaltenfilter::TEXT:
                $text = (string) ($f[$filter->feld] ?? '');
                $leer = $filter->leerFilter !== null
                    && in_array($filter->leerWert, array_map('strval', (array) ($this->tableFilters[$filter->leerFilter]['values'] ?? [])), true);

                return ['aktiv' => $text !== '' || $leer, 'text' => $text, 'leer' => $leer, 'leerWaehlbar' => $filter->leerFilter !== null];
            default:
                $ab = self::jahrOderNull($f['ab'] ?? null);
                $bis = self::jahrOderNull($f['bis'] ?? null);

                return ['aktiv' => $ab !== null || $bis !== null, 'ab' => $ab, 'bis' => $bis];
        }
    }

    private function spaltenfilterVon(string $spalte): Spaltenfilter
    {
        return $this->spaltenfilter()[$spalte] ?? abort(404);
    }

    private function filamentFilter(string $name): SelectFilter
    {
        $filter = $this->getTable()->getFilter($name);
        if (! $filter instanceof SelectFilter) {
            throw new \LogicException("Spaltenfilter „{$name}“ braucht einen SelectFilter.");
        }

        return $filter;
    }

    /**
     * Gefilterte Tabelle ohne den eigenen Filter (und ohne das eigene „(leer)“). Der Zustand wird nur
     * für das Bauen der Abfrage getauscht; die Filter-Closures laufen dabei sofort.
     *
     * @return Builder<Model>
     */
    private function abfrageOhne(Spaltenfilter $filter): Builder
    {
        $vorher = $this->tableFilters;
        $ohne = $vorher ?? [];
        $ohne[$filter->filter] = match ($filter->art) {
            Spaltenfilter::WERTE => ['values' => []],
            Spaltenfilter::TEXT => [$filter->feld => null],
            default => ['ab' => null, 'bis' => null],
        };
        if ($filter->leerFilter !== null) {
            $ohne[$filter->leerFilter]['values'] = array_values(array_diff((array) ($ohne[$filter->leerFilter]['values'] ?? []), [$filter->leerWert]));
        }
        $this->tableFilters = $ohne;
        $this->zaehltWerte = true;
        try {
            return $this->getFilteredTableQuery() ?? throw new \LogicException('Tabelle ohne Abfrage');
        } finally {
            $this->zaehltWerte = false;
            $this->tableFilters = $vorher;
        }
    }

    /**
     * @param  Builder<Model>  $abfrage
     */
    private static function ergebnis(Builder $abfrage): Abfrage
    {
        $basis = $abfrage->toBase();
        $basis->orders = [];

        return DB::query()->fromSub($basis, 't');
    }

    /**
     * @param  Builder<Model>  $abfrage
     * @return list<array{wert: string, text: string, anzahl: int}>
     */
    private function werteZaehlen(Spaltenfilter $filter, Builder $abfrage): array
    {
        if ($filter->hatEigeneWerte()) {
            $gezaehlt = $filter->eigeneWerte($abfrage);
        } else {
            $gezaehlt = [];
            foreach (self::ergebnis($abfrage)->select('t.'.$filter->spalte.' as wert')->selectRaw('count(*) as anzahl')
                ->whereNotNull('t.'.$filter->spalte)->groupBy('wert')->get() as $z) {
                $gezaehlt[(string) $z->wert] = [$filter->beschriften((string) $z->wert), (int) $z->anzahl];
            }
        }
        // Ausgewählte Werte, die gerade niemand hat, bleiben sichtbar (sonst ließe sich das Häkchen nicht entfernen)
        $optionen = $this->filamentFilter($filter->filter)->getOptions();
        foreach ((array) ($this->tableFilters[$filter->filter]['values'] ?? []) as $wert) {
            $text = $optionen[$wert] ?? null;
            $gezaehlt[(string) $wert] ??= [is_string($text) ? $text : $filter->beschriften((string) $wert), 0];
        }
        $liste = [];
        foreach ($gezaehlt as $wert => [$text, $anzahl]) {
            $liste[] = ['wert' => (string) $wert, 'text' => $text, 'anzahl' => $anzahl];
        }
        usort($liste, fn (array $a, array $b): int => strnatcasecmp($a['text'], $b['text']));

        return $liste;
    }

    /**
     * Vorschau zum Suchfeld: die häufigsten passenden Werte (höchstens 30), dazu wie viele es sonst noch
     * gibt und wie viele Zeilen leer sind.
     *
     * @param  Builder<Model>  $abfrage
     * @return array{werte: list<array{wert: string, text: string, anzahl: int}>, leer: int, weitere: int}
     */
    private function texteZaehlen(Spaltenfilter $filter, Builder $abfrage, string $suche): array
    {
        $spalte = 't.'.$filter->spalte;
        // Unter festem Namen „v.wert“, damit die Suchsprache (V14) nur feste Ausdrücke ins SQL schreibt
        $passend = DB::query()->fromSub(self::ergebnis($abfrage)->select($spalte.' as wert')->whereNotNull($spalte)->where($spalte, '<>', ''), 'v')
            ->when(Suchmuster::aus($suche) !== null, fn (Abfrage $q) => $q->whereRaw(...(new Suchmuster($suche))->sql('v.wert')));
        $gruppen = (clone $passend)->select('v.wert')->selectRaw('count(*) as anzahl')->groupBy('v.wert')
            ->orderByDesc('anzahl')->orderBy('v.wert')->limit(31)->get();
        $werte = [];
        foreach ($gruppen->take(30) as $z) {
            $werte[] = ['wert' => (string) $z->wert, 'text' => (string) $z->wert, 'anzahl' => (int) $z->anzahl];
        }
        $weitere = $gruppen->count() > 30 ? (clone $passend)->distinct()->count('v.wert') - 30 : 0;
        $leer = self::ergebnis($abfrage)->where(fn (Abfrage $q) => $q->whereNull($spalte)->orWhere($spalte, ''))->count();

        return ['werte' => $werte, 'leer' => $leer, 'weitere' => $weitere];
    }

    /**
     * @param  Builder<Model>  $abfrage
     * @return list<array{wert: string, text: string, anzahl: int}>
     */
    private function jahreZaehlen(Spaltenfilter $filter, Builder $abfrage): array
    {
        $liste = [];
        foreach (self::ergebnis($abfrage)->selectRaw("({$filter->jahrAusdruck})::int as jahr, count(*) as anzahl")
            ->whereRaw("({$filter->jahrAusdruck}) is not null")->groupBy('jahr')->orderByDesc('jahr')->get() as $z) {
            $liste[] = ['wert' => (string) $z->jahr, 'text' => (string) $z->jahr, 'anzahl' => (int) $z->anzahl];
        }

        return $liste;
    }

    private static function jahrOderNull(mixed $wert): ?int
    {
        return is_numeric($wert) && (int) $wert >= 1800 && (int) $wert <= 2200 ? (int) $wert : null;
    }
}
