<?php

declare(strict_types=1);

namespace App\Filament\Spaltenfilter;

use App\Support\Suche\Suchmuster;
use Carbon\CarbonInterface;
use Closure;
use Filament\Support\Contracts\HasLabel;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as Abfrage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Automatische Spaltenfilter (Spaltenfilter::automatisch): für Tabellen ohne eigene Filterdefinition.
 * Gefiltert wird nach dem, was in der Spalte steht, nicht über einen Filament-Filter. Der Zustand
 * steht in der Seite (Spaltenfiltern::$spaltenauswahl, in der Adresse als „spalten“), je Spalte:
 *
 *   ['art' => 'werte', 'werte' => list<string>]          Häkchen; '' heißt „(leer)“
 *   ['art' => 'text', 'text' => string, 'leer' => bool]   enthält; „(leer)“ = ohne Angabe
 *   ['art' => 'jahre', 'ab' => ?int, 'bis' => ?int]       Jahr von–bis (Datumsspalten)
 *
 * Zwei Quellen:
 *   Abfrage (Filament query()): Bedingung auf das Ergebnis der Grundabfrage als Unterabfrage, verknüpft
 *     über den Schlüssel. So gehen auch berechnete Spalten (Unterabfragen mit Alias), ohne dass man
 *     wissen muss, wie sie entstehen. Die Spaltentypen liest Fundus aus dem Ergebnis (PostgreSQL).
 *   Zeilen (Filament records()): Die Seite liefert Arrays; gefiltert wird in PHP.
 *
 * Welche Art eine Spalte bekommt, entscheidet sich beim ersten Öffnen des Menüs: Datum → Jahre,
 * höchstens MAX_WERTE verschiedene Werte → Häkchen, sonst Suchfeld.
 */
final class Spaltenauswahl
{
    public const int MAX_WERTE = 25;

    private const array DATUMSTYPEN = ['date', 'timestamp', 'timestamptz'];

    /**
     * Spalten des Abfrage-Ergebnisses mit ihrem PostgreSQL-Typ (ohne die Abfrage auszuführen: limit 0).
     *
     * @param  Builder<Model>  $abfrage
     * @return array<string, string>
     */
    public static function typenDerAbfrage(Builder $abfrage): array
    {
        $basis = self::ergebnis($abfrage)->limit(0);
        $verbindung = DB::connection();
        $befehl = $verbindung->getPdo()->prepare($basis->toSql());
        // Wie Laravel binden: Wahrheitswerte sonst als '' (ungültig für boolean)
        $verbindung->bindValues($befehl, $verbindung->prepareBindings($basis->getBindings()));
        $befehl->execute();
        $typen = [];
        for ($i = 0; $i < $befehl->columnCount(); $i++) {
            $meta = $befehl->getColumnMeta($i);
            if ($meta !== false) {
                $typen[(string) $meta['name']] = (string) ($meta['native_type'] ?? 'text');
            }
        }

        return $typen;
    }

    /**
     * Spalten der Zeilen mit einem groben Typ (date, bool, zahl, text), aus den ersten Zeilen.
     *
     * @param  Collection<array-key, mixed>  $zeilen
     * @return array<string, string>
     */
    public static function typenDerZeilen(Collection $zeilen): array
    {
        $typen = [];
        foreach ($zeilen->take(50) as $zeile) {
            if (! is_array($zeile)) {
                continue;
            }
            foreach ($zeile as $name => $wert) {
                if (! is_string($name) || ! ($wert === null || is_scalar($wert) || $wert instanceof \Stringable || $wert instanceof \BackedEnum)) {
                    continue;
                }
                $typ = match (true) {
                    $wert === null => null,
                    is_bool($wert) => 'bool',
                    is_int($wert) || is_float($wert) => 'zahl',
                    is_string($wert) && preg_match('/^\d{4}-\d{2}-\d{2}( |T|$)/', $wert) === 1 => 'date',
                    default => 'text',
                };
                if (! array_key_exists($name, $typen) || $typen[$name] === null) {
                    $typen[$name] = $typ;
                } elseif ($typ !== null && $typen[$name] !== $typ) {
                    $typen[$name] = 'text';
                }
            }
        }

        return array_map(fn (?string $t): string => $t ?? 'text', $typen);
    }

    /**
     * Eingabe aus dem Browser prüfen. null = Filter der Spalte entfernen.
     *
     * @param  array<string, mixed>  $roh
     * @return array<string, mixed>|null
     */
    public static function bereinigen(array $roh, string $art): ?array
    {
        switch ($art) {
            case Spaltenfilter::WERTE:
                $werte = array_values(array_unique(array_map(fn (mixed $w): string => mb_substr(is_scalar($w) ? (string) $w : '', 0, 200),
                    array_slice((array) ($roh['werte'] ?? []), 0, 500))));

                return $werte === [] ? null : ['art' => $art, 'werte' => $werte];
            case Spaltenfilter::TEXT:
                // Eingefügte Listen (Mitgliedsnummern aus Excel) dürfen länger sein (Suchsprache V14)
                $text = mb_substr(trim(is_scalar($roh['text'] ?? null) ? (string) $roh['text'] : ''), 0, 1000);
                $leer = ($roh['leer'] ?? false) === true;

                return $text === '' && ! $leer ? null : ['art' => $art, 'text' => $text, 'leer' => $leer];
            case Spaltenfilter::JAHRE:
                $ab = self::jahr($roh['ab'] ?? null);
                $bis = self::jahr($roh['bis'] ?? null);
                if ($ab !== null && $bis !== null && $ab > $bis) {
                    [$ab, $bis] = [$bis, $ab];
                }

                return $ab === null && $bis === null ? null : ['art' => $art, 'ab' => $ab, 'bis' => $bis];
            default:
                return null;
        }
    }

    /**
     * Abfrage auf die gewählten Werte einschränken: Schlüssel in (Schlüssel der Grundabfrage, deren
     * Spalte passt), je gefilterter Spalte eine Unterabfrage. `$grund` ist die Abfrage vor dieser
     * Einschränkung.
     *
     * @param  Builder<Model>  $abfrage
     * @param  Builder<Model>  $grund
     * @param  array<string, array<string, mixed>>  $auswahl
     * @param  array<string, string>  $typen
     * @return Builder<Model>
     */
    public static function abfrageEinschraenken(Builder $abfrage, Builder $grund, array $auswahl, array $typen): Builder
    {
        $schluessel = $abfrage->getModel()->getKeyName();
        if (! isset($typen[$schluessel])) {
            return $abfrage;
        }
        foreach (array_intersect_key($auswahl, $typen) as $spalte => $zustand) {
            $passend = self::werteDer($grund, $spalte, $schluessel)->select('u.schluessel');
            self::bedingung($passend, $zustand, $typen[$spalte]);
            $abfrage->whereIn($abfrage->getModel()->qualifyColumn($schluessel), $passend);
        }

        return $abfrage;
    }

    /**
     * Werte einer Spalte mit Anzahl für das Menü (Abfrage).
     *
     * @param  Builder<Model>  $abfrage  ohne den Filter dieser Spalte
     * @return array{art: string, werte: list<array{wert: string, text: string, anzahl: int}>, leer: int, weitere: int}
     */
    public static function abfrageZaehlen(Builder $abfrage, string $spalte, string $typ, ?string $art, string $suche, ?Column $column): array
    {
        $leer = self::werteDer($abfrage, $spalte)->where(fn (Abfrage $q) => $q->whereNull('u.wert')->orWhereRaw("u.wert::text = ''"))->count();

        if (in_array($typ, self::DATUMSTYPEN, true)) {
            $werte = [];
            foreach (self::werteDer($abfrage, $spalte)->selectRaw('extract(year from u.wert)::int as jahr, count(*) as anzahl')
                ->whereNotNull('u.wert')->groupBy('jahr')->orderByDesc('jahr')->get() as $z) {
                $werte[] = ['wert' => (string) $z->jahr, 'text' => (string) $z->jahr, 'anzahl' => (int) $z->anzahl];
            }

            return ['art' => Spaltenfilter::JAHRE, 'werte' => $werte, 'leer' => $leer, 'weitere' => 0];
        }

        $gruppen = self::werteDer($abfrage, $spalte)->selectRaw('u.wert::text as text, count(*) as anzahl')
            ->whereNotNull('u.wert')->whereRaw("u.wert::text <> ''")
            ->when(Suchmuster::aus($suche) !== null, fn (Abfrage $q) => $q->whereRaw(...(new Suchmuster($suche))->sql('u.wert', self::suchtyp($typ))))
            ->groupBy('text');
        $art ??= DB::query()->fromSub($gruppen, 'g')->count() <= self::MAX_WERTE ? Spaltenfilter::WERTE : Spaltenfilter::TEXT;
        $zeilen = $gruppen->orderByDesc('anzahl')->orderBy('text')->limit($art === Spaltenfilter::WERTE ? 500 : 31)->get();

        $werte = [];
        foreach ($zeilen as $z) {
            $werte[] = ['wert' => (string) $z->text, 'text' => self::beschriften((string) $z->text, $typ, $column), 'anzahl' => (int) $z->anzahl];
        }

        return self::liste($art, $werte, $leer);
    }

    /**
     * @param  Collection<array-key, mixed>  $zeilen
     * @param  array<string, array<string, mixed>>  $auswahl
     * @param  array<string, string>  $typen
     * @return Collection<array-key, mixed>
     */
    public static function zeilenFiltern(Collection $zeilen, array $auswahl, array $typen): Collection
    {
        $auswahl = array_intersect_key($auswahl, $typen);
        if ($auswahl === []) {
            return $zeilen;
        }

        return $zeilen->filter(function (mixed $zeile) use ($auswahl): bool {
            return array_all($auswahl, fn (mixed $zustand, mixed $spalte): bool => self::passt(is_array($zeile) ? ($zeile[$spalte] ?? null) : null, $zustand));
        });
    }

    /**
     * Zeilen sortieren (records()-Tabellen sortiert Filament nicht selbst). Zahlen nach Wert, alles
     * andere natürlich ohne Groß-/Kleinschreibung (ISO-Daten damit richtig); leere Werte immer zuletzt.
     *
     * @param  Collection<array-key, mixed>  $zeilen
     * @param  Closure(mixed, array-key): mixed  $wert  Sortierwert einer Zeile
     * @return Collection<array-key, mixed>
     */
    public static function zeilenSortieren(Collection $zeilen, Closure $wert, bool $zahl, bool $absteigend): Collection
    {
        $leer = $zeilen->filter(fn (mixed $zeile, int|string $k): bool => self::text($wert($zeile, $k)) === '');
        $sortiert = $zeilen->diffKeys($leer)->sortBy(
            fn (mixed $zeile, int|string $k): string|float => $zahl ? (float) self::text($wert($zeile, $k)) : self::text($wert($zeile, $k)),
            $zahl ? SORT_NUMERIC : SORT_NATURAL | SORT_FLAG_CASE, $absteigend);

        return $sortiert->concat($leer)->values();
    }

    /**
     * Werte einer Spalte mit Anzahl für das Menü (Zeilen).
     *
     * @param  Collection<array-key, mixed>  $zeilen  ohne den Filter dieser Spalte
     * @return array{art: string, werte: list<array{wert: string, text: string, anzahl: int}>, leer: int, weitere: int}
     */
    public static function zeilenZaehlen(Collection $zeilen, string $spalte, string $typ, ?string $art, string $suche, ?Column $column): array
    {
        $anzahl = [];
        $leer = 0;
        foreach ($zeilen as $zeile) {
            $wert = self::text(is_array($zeile) ? ($zeile[$spalte] ?? null) : null);
            if ($wert === '') {
                $leer++;

                continue;
            }
            $schluessel = $typ === 'date' ? substr($wert, 0, 4) : $wert;
            $anzahl[$schluessel] = ($anzahl[$schluessel] ?? 0) + 1;
        }

        if ($typ === 'date') {
            krsort($anzahl);
            $werte = [];
            foreach ($anzahl as $jahr => $n) {
                $werte[] = ['wert' => (string) $jahr, 'text' => (string) $jahr, 'anzahl' => $n];
            }

            return ['art' => Spaltenfilter::JAHRE, 'werte' => $werte, 'leer' => $leer, 'weitere' => 0];
        }

        $art ??= count($anzahl) <= self::MAX_WERTE ? Spaltenfilter::WERTE : Spaltenfilter::TEXT;
        if ($suche !== '') {
            $muster = new Suchmuster($suche);
            $anzahl = array_filter($anzahl, fn (int $n, int|string $w): bool => $muster->passt([(string) $w]), ARRAY_FILTER_USE_BOTH);
        }
        arsort($anzahl);
        $werte = [];
        foreach (array_slice($anzahl, 0, $art === Spaltenfilter::WERTE ? 500 : 31, true) as $wert => $n) {
            $werte[] = ['wert' => (string) $wert, 'text' => self::beschriften((string) $wert, $typ, $column), 'anzahl' => $n];
        }

        return self::liste($art, $werte, $leer);
    }

    /**
     * @param  list<array{wert: string, text: string, anzahl: int}>  $werte
     * @return array{art: string, werte: list<array{wert: string, text: string, anzahl: int}>, leer: int, weitere: int}
     */
    private static function liste(string $art, array $werte, int $leer): array
    {
        if ($art === Spaltenfilter::WERTE) {
            usort($werte, fn (array $a, array $b): int => strnatcasecmp($a['text'], $b['text']));
            // „(leer)“ als eigener Haken, wie in Excel
            if ($leer > 0) {
                $werte[] = ['wert' => '', 'text' => '(leer)', 'anzahl' => $leer];
            }

            return ['art' => $art, 'werte' => $werte, 'leer' => $leer, 'weitere' => 0];
        }
        $weitere = max(0, count($werte) - 30);

        return ['art' => $art, 'werte' => array_slice($werte, 0, 30), 'leer' => $leer, 'weitere' => $weitere];
    }

    /**
     * Bedingung auf u.wert (werteDer). Nur feste SQL-Texte; Werte gehen als Parameter.
     *
     * @param  array<string, mixed>  $zustand
     */
    private static function bedingung(Abfrage $q, array $zustand, string $typ): void
    {
        $istLeer = fn (Abfrage $l) => $l->whereNull('u.wert')->orWhereRaw("u.wert::text = ''");
        switch ($zustand['art'] ?? null) {
            case Spaltenfilter::WERTE:
                $werte = array_values(array_filter((array) $zustand['werte'], fn (string $w): bool => $w !== ''));
                $mitLeer = in_array('', (array) $zustand['werte'], true);
                $q->where(function (Abfrage $w) use ($werte, $mitLeer, $istLeer): void {
                    if ($werte !== []) {
                        $w->orWhereRaw('u.wert::text = any(?::text[])', ['{'.implode(',', array_map(fn (string $x): string => '"'.addcslashes($x, '"\\').'"', $werte)).'}']);
                    }
                    if ($mitLeer) {
                        $w->orWhere($istLeer);
                    }
                });
                break;
            case Spaltenfilter::TEXT:
                $q->where(function (Abfrage $w) use ($zustand, $istLeer, $typ): void {
                    // Suchsprache (V14): *, ?, Listen mit ;, -ohne, =genau, ~ähnlich, Bereiche; im Trichter ohne automatisch Ähnliche
                    if ($zustand['text'] !== '') {
                        $w->orWhereRaw(...(new Suchmuster((string) $zustand['text']))->sql('u.wert', self::suchtyp($typ), aehnliche: false));
                    }
                    if ($zustand['leer'] === true) {
                        $w->orWhere($istLeer);
                    }
                });
                break;
            case Spaltenfilter::JAHRE:
                if (in_array($typ, self::DATUMSTYPEN, true)) {
                    $q->when($zustand['ab'] !== null, fn (Abfrage $w) => $w->whereRaw('extract(year from u.wert) >= ?', [$zustand['ab']]))
                        ->when($zustand['bis'] !== null, fn (Abfrage $w) => $w->whereRaw('extract(year from u.wert) <= ?', [$zustand['bis']]));
                }
                break;
        }
    }

    /** @param  array<string, mixed>  $zustand */
    public static function passt(mixed $wert, array $zustand): bool
    {
        $text = self::text($wert);

        return match ($zustand['art'] ?? null) {
            Spaltenfilter::WERTE => in_array($text, (array) $zustand['werte'], true),
            Spaltenfilter::TEXT => ($zustand['leer'] === true && $text === '')
                || ($zustand['text'] !== '' && (new Suchmuster((string) $zustand['text']))->passt([$text], aehnliche: false)),
            Spaltenfilter::JAHRE => $text !== ''
                && ($zustand['ab'] === null || (int) substr($text, 0, 4) >= $zustand['ab'])
                && ($zustand['bis'] === null || (int) substr($text, 0, 4) <= $zustand['bis']),
            default => true,
        };
    }

    /** Spaltentyp der Datenbank → Art der Bereichssuche (`>100`, `1.1.2026..31.3.2026`) */
    private static function suchtyp(string $typ): string
    {
        return match (true) {
            in_array($typ, self::DATUMSTYPEN, true) => 'datum',
            in_array($typ, ['numeric', 'int2', 'int4', 'int8', 'float4', 'float8', 'betrag', 'zahl'], true) => 'zahl',
            default => 'text',
        };
    }

    private static function text(mixed $wert): string
    {
        return match (true) {
            $wert === null => '',
            is_bool($wert) => $wert ? '1' : '0',
            $wert instanceof \BackedEnum => (string) $wert->value,
            is_scalar($wert) || $wert instanceof \Stringable => trim((string) $wert),
            default => '',
        };
    }

    /**
     * Text, wie ihn eine Zelle zeigt (für Spalten, deren Inhalt Filament erst berechnet: Beziehungen,
     * getStateUsing). Mehrere Werte (Liste, Abzeichen) werden mit Komma verbunden.
     */
    public static function anzeige(Column $column, mixed $zustand): string
    {
        if (is_iterable($zustand)) {
            $teile = [];
            foreach ($zustand as $teil) {
                $teile[] = self::anzeige($column, $teil);
            }

            return implode(', ', array_filter($teile, fn (string $t): bool => $t !== ''));
        }
        if ($zustand === null || $zustand === '') {
            return '';
        }
        if ($zustand instanceof HasLabel) {
            $label = $zustand->getLabel();

            return is_string($label) ? $label : self::text($zustand);
        }
        if ($column instanceof TextColumn) {
            try {
                $text = $column->formatState($zustand);
                if (is_scalar($text) || $text instanceof \Stringable) {
                    return trim(html_entity_decode(strip_tags((string) $text)));
                }
            } catch (\Throwable) {
                // Formatierung ohne passenden Datensatz: dann der Rohwert
            }
        }
        if (is_bool($zustand)) {
            return $zustand ? 'ja' : 'nein';
        }
        if ($zustand instanceof CarbonInterface) {
            return $zustand->format('d.m.Y');
        }

        return self::text($zustand);
    }

    /** Wert so beschriften, wie ihn die Spalte zeigt (Formatierung der Spalte, sonst roh). */
    private static function beschriften(string $wert, string $typ, ?Column $column): string
    {
        if ($typ === 'bool') {
            return in_array($wert, ['1', 'true'], true) ? 'ja' : 'nein';
        }
        if ($column instanceof TextColumn) {
            try {
                $text = $column->formatState($wert);
                if (is_scalar($text) || $text instanceof \Stringable) {
                    return strip_tags((string) $text);
                }
            } catch (\Throwable) {
                // Formatierung braucht den Datensatz; dann der Rohwert
            }
        }

        return $wert;
    }

    /**
     * @param  Builder<Model>  $abfrage
     */
    private static function ergebnis(Builder $abfrage): Abfrage
    {
        // toBase() kann die Abfrage der Tabelle selbst liefern: erst kopieren, dann Sortierung entfernen
        $basis = clone $abfrage->toBase();
        $basis->orders = [];
        $basis->limit = null;
        $basis->offset = null;

        return DB::query()->fromSub($basis, 't');
    }

    /**
     * Spalte des Ergebnisses als „u.wert“ (optional mit Schlüssel „u.schluessel“). Der Spaltenname steht
     * nur in select(), so dass alle weiteren Bedingungen mit festem SQL auskommen.
     *
     * @param  Builder<Model>  $abfrage
     */
    private static function werteDer(Builder $abfrage, string $spalte, ?string $schluessel = null): Abfrage
    {
        $felder = ['t.'.$spalte.' as wert'];
        if ($schluessel !== null) {
            $felder[] = 't.'.$schluessel.' as schluessel';
        }

        return DB::query()->fromSub(self::ergebnis($abfrage)->select($felder), 'u');
    }

    private static function jahr(mixed $wert): ?int
    {
        return is_numeric($wert) && (int) $wert >= 1800 && (int) $wert <= 2200 ? (int) $wert : null;
    }
}
