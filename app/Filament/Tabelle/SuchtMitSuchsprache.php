<?php

declare(strict_types=1);

namespace App\Filament\Tabelle;

use App\Support\Suche\Suchmuster;
use Filament\Tables\Columns\Column;
use Illuminate\Database\Eloquent\Builder;

/**
 * Freitextsuche über der Liste mit der Suchsprache (V14, 6.12.2026): Schreibweise egal (ä = ae), `*` und `?`,
 * Listen mit `;`, `-ohne`, `=genau`, `~ähnlich`, ähnliche Treffer nachrangig.
 *
 * Gilt für Listen mit Abfrage (query). Spalten mit eigener Suchabfrage (searchable(query: …)) oder über eine Beziehung
 * („partner.name“) sucht Filament weiter selbst, mit dem Suchtext wie eingegeben; sie zählen als „oder“ dazu.
 * Listen aus Zeilen (records) suchen in ihrer Datenquelle, dort über Suchmuster::sql bzw. ::passt.
 */
trait SuchtMitSuchsprache
{
    /**
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    protected function applyGlobalSearchToTableQuery(Builder $query): Builder
    {
        $search = $this->getTableSearch();
        $muster = Suchmuster::aus($search);
        $table = $this->getTable();
        if ($muster === null || $search === null || $table->hasSearchUsingCallback()) {
            return $this->filamentSuche($query);
        }

        $spalten = [];
        $sonder = [];
        foreach ($table->getColumns() as $column) {
            if ($column->getCloneForRecord(null)->isHidden() || ! $column->isGloballySearchable()) {
                continue;
            }
            $namen = self::spaltenFuerSuche($column, $query);
            if ($namen === null) {
                $sonder[] = $column;

                continue;
            }
            array_push($spalten, ...$namen);
        }
        if ($spalten === [] && $sonder === []) {
            return $query;
        }

        $query->where(function (Builder $innen) use ($muster, $spalten, $sonder, $search, $table): void {
            $isFirst = true;
            if ($spalten !== []) {
                $innen->whereRaw(...$muster->sql($spalten));
                $isFirst = false;
            }
            foreach ($sonder as $column) {
                $column->applySearchConstraint($innen, $search, $isFirst);
            }
            $table->applyExtraSearchConstraints($innen, $search, $isFirst);
        });
        // Genaue Treffer vor ähnlichen (6.12.2026, Karte 10:10)
        if ($spalten !== [] && $muster->sucheAehnliche()) {
            [$exakt, $b] = $muster->sql($spalten, aehnliche: false);
            $query->orderByRaw("case when {$exakt} then 0 else 1 end", $b);
        }

        return $query;
    }

    /**
     * Die Suche von Filament (in der Seite als Alias eingebunden: InteractsWithTable::applyGlobalSearchToTableQuery)
     *
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    abstract protected function filamentSuche(Builder $query): Builder;

    /**
     * Qualifizierte Spaltennamen, die die Suchsprache selbst durchsucht; null, wenn Filament die Spalte suchen soll
     * (eigene Suchabfrage, Beziehung, ungewöhnlicher Name).
     *
     * @param  Builder<*>  $query
     * @return list<literal-string>|null
     */
    private static function spaltenFuerSuche(Column $column, Builder $query): ?array
    {
        // Filament hat keinen Getter für die eigene Suchabfrage; gelesen wird sie in der Spalte selbst
        $eigeneAbfrage = (fn (): bool => $this->searchQuery !== null)->call($column);
        if ($eigeneAbfrage || $column->hasRelationship($query->getModel())) {
            return null;
        }
        $namen = [];
        foreach ($column->getSearchColumns($query->getModel()) as $name) {
            $spalte = Suchmuster::spalte(str_contains($name, '.') ? $name : $query->getModel()->getTable().'.'.$name);
            if ($spalte === null) {
                return null;
            }
            $namen[] = $spalte;
        }

        return $namen;
    }
}
