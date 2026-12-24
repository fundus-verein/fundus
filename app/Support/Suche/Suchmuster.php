<?php

declare(strict_types=1);

namespace App\Support\Suche;

use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Eine Suchsprache für alle Suchfelder und Trichter (V14, 6.12.2026). Vorher baute jede Suche ihr `ilike`
 * selbst, „Müller“ fand „Mueller“ nicht, und Listen ließen sich nicht einfügen.
 *
 * | Eingabe             | Bedeutung                                                         |
 * |---------------------|-------------------------------------------------------------------|
 * | `wort`              | enthält, Schreibweise egal (ä = ae, ß = ss, Akzente, groß/klein)   |
 * | `wort1 wort2`       | beide Wörter (und)                                                |
 * | `"zwei Wörter"`     | genau diese Wortfolge                                             |
 * | `a; b` oder Zeilen  | eines davon (oder), z. B. Mitgliedsnummern aus Excel eingefügt    |
 * | `*`, `?`            | Muster über den Wert oder ein Wort darin: beliebig viele / ein Zeichen |
 * | `-wort`             | ohne                                                              |
 * | `=wert`             | genau gleich                                                      |
 * | `~wort`             | nur ähnliche (Tippfehler), Schärfe aus `suche.aehnlichkeit`       |
 * | `>100`, `1.1.2026..31.3.2026` | Bereich bei Zahl und Datum                              |
 * | `(leer)`            | ohne Angabe                                                       |
 *
 * Ähnliche Treffer kommen automatisch nachrangig dazu (6.12.2026, Karte 10:10): Ein Wort ab vier Buchstaben (ohne Ziffern) findet
 * auch ähnlich Geschriebenes (Schmitt → Schmidt), die genauen Treffer stehen aber oben (exaktSql() als Rang).
 *
 * Die Datenbank vergleicht über die Funktion suchform() (Migration 2027_05_02_100000), PHP über form(): beide
 * rechnen gleich.
 */
final class Suchmuster
{
    /** Ab dieser Länge sucht ein einfaches Wort auch ähnlich Geschriebenes */
    public const int AEHNLICH_AB = 4;

    /** Erlaubte Zeichen in Spaltennamen (spalte()) */
    private const array BEZEICHNERZEICHEN = ['a' => 'a', 'b' => 'b', 'c' => 'c', 'd' => 'd', 'e' => 'e', 'f' => 'f', 'g' => 'g', 'h' => 'h', 'i' => 'i', 'j' => 'j', 'k' => 'k', 'l' => 'l', 'm' => 'm', 'n' => 'n', 'o' => 'o', 'p' => 'p', 'q' => 'q', 'r' => 'r', 's' => 's', 't' => 't', 'u' => 'u', 'v' => 'v', 'w' => 'w', 'x' => 'x', 'y' => 'y', 'z' => 'z', '0' => '0', '1' => '1', '2' => '2', '3' => '3', '4' => '4', '5' => '5', '6' => '6', '7' => '7', '8' => '8', '9' => '9', '_' => '_', '.' => '.'];

    /** Längste ausgewertete Eingabe, wie das Suchfeld von Filament */
    private const int HOECHSTENS = 1000;

    private const string AUS = 'ÄÖÜÆŒÀÁÂÃÅĀĂĄÇĆČĎÈÉÊËĒĖĘĚÌÍÎÏĪĮŁÑŃŇÒÓÔÕØŌŐŘŚŠŞŤÙÚÛŮŪŰŲÝŸŽŹŻàáâãåāăąçćčďèéêëēėęěìíîïīįłñńňòóôõøōőřśšşťùúûůūűųýÿžźż';

    private const string IN = 'äöüæœAAAAAAAACCCDEEEEEEEEIIIIIILNNNOOOOOOORSSSTUUUUUUUYYZZZaaaaaaaacccdeeeeeeeeiiiiiilnnnooooooorssstuuuuuuuyyzzz';

    /** @var list<list<Suchteil>> Alternativen (oder), je Alternative die Teile (und) */
    private array $alternativen = [];

    private ?float $schwelle;

    public function __construct(string $eingabe, ?float $aehnlichkeit = null)
    {
        $this->schwelle = $aehnlichkeit;
        $eingabe = mb_substr(trim($eingabe), 0, self::HOECHSTENS);
        foreach (preg_split('/\s*[;\r\n]+\s*/u', $eingabe) ?: [] as $alternative) {
            $teile = [];
            preg_match_all('/(-?[=~]?"[^"]*"?)|(\S+)/u', $alternative, $treffer);
            foreach ($treffer[0] as $wort) {
                $teil = Suchteil::aus($wort);
                if ($teil !== null) {
                    $teile[] = $teil;
                }
            }
            if ($teile !== []) {
                $this->alternativen[] = $teile;
            }
        }
    }

    /** Null bei leerer Eingabe: dann gibt es nichts einzuschränken */
    public static function aus(?string $eingabe, ?float $aehnlichkeit = null): ?self
    {
        $muster = new self((string) $eingabe, $aehnlichkeit);

        return $muster->leer() ? null : $muster;
    }

    public function leer(): bool
    {
        return $this->alternativen === [];
    }

    /**
     * Spaltenname aus einer Tabellendefinition (Filament-Spalte) als festen SQL-Ausdruck freigeben. Die Namen stehen im
     * Code, nicht in der Eingabe; geprüft wird trotzdem streng auf „name“ oder „tabelle.name“, sonst null.
     *
     * @return literal-string|null
     */
    public static function spalte(string $name): ?string
    {
        if (preg_match('/^[a-z_][a-z0-9_]*(\.[a-z_][a-z0-9_]*)?$/', $name) !== 1) {
            return null;
        }
        // Zeichen für Zeichen aus der festen Liste zusammensetzen: So bleibt der Ausdruck nachweislich aus dem Code
        $ausdruck = '';
        foreach (str_split($name) as $zeichen) {
            $ausdruck .= self::BEZEICHNERZEICHEN[$zeichen];
        }

        return $ausdruck;
    }

    /** Einheitliche Schreibweise wie suchform() in der Datenbank */
    public static function form(string $text): string
    {
        $text = mb_strtolower(self::uebersetzen($text));

        return strtr($text, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe']);
    }

    /**
     * Bedingung über eine oder mehrere SQL-Ausdrücke als Text, für eigene SQL-Abfragen: Ein Teil passt, wenn er in
     * einem der Ausdrücke passt. $typ steuert Bereiche (`>100`, `1.1.2026..31.3.2026`): text, zahl oder datum.
     * Die Ausdrücke kommen aus dem Code (Spaltennamen), nie aus der Eingabe; Werte gehen als Bindungen.
     *
     * @param  literal-string|list<literal-string>  $ausdruecke
     * @return array{0: literal-string, 1: list<mixed>}
     */
    public function sql(string|array $ausdruecke, string $typ = 'text', bool $aehnliche = true): array
    {
        $ausdruecke = (array) $ausdruecke;

        return $this->verbinden(function (Suchteil $t, array &$b) use ($ausdruecke, $typ, $aehnliche): string {
            $oder = [];
            foreach ($ausdruecke as $a) {
                $oder[] = 'coalesce('.$this->teilSql($t, $a, $typ, $aehnliche, $b).', false)';
            }

            return '('.implode(' or ', $oder).')';
        });
    }

    /**
     * Bedingung über eine Unterabfrage mit einer Spalte `wert`, z. B. alle Namen, Orte und E-Mail-Adressen eines
     * Partners: Ein Teil passt, wenn einer der Werte passt.
     *
     * @param  literal-string  $werte
     * @param  list<mixed>  $bindungen
     * @return array{0: literal-string, 1: list<mixed>}
     */
    public function werteSql(string $werte, array $bindungen = [], bool $aehnliche = true): array
    {
        return $this->verbinden(function (Suchteil $t, array &$b) use ($werte, $bindungen, $aehnliche): string {
            array_push($b, ...$bindungen);
            $innen = $this->teilSql($t, 'w.wert', 'text', $aehnliche, $b);

            return "exists (select 1 from ({$werte}) w where {$innen})";
        });
    }

    /**
     * Schränkt eine Abfrage ein und stellt genaue Treffer vor ähnliche (6.12.2026: ähnliche nachrangig).
     * Mit $werte statt Ausdrücken: Unterabfrage mit Spalte `wert` (werteSql).
     *
     * @template T of QueryBuilder|EloquentBuilder<*>
     *
     * @param  T  $abfrage
     * @param  literal-string|list<literal-string>  $ausdruecke
     * @param  literal-string|null  $werte
     * @param  list<mixed>  $bindungen  zur Unterabfrage $werte
     * @return T
     */
    public function anwenden(QueryBuilder|EloquentBuilder $abfrage, string|array $ausdruecke = [], string $typ = 'text', ?string $werte = null, array $bindungen = []): QueryBuilder|EloquentBuilder
    {
        [$sql, $b] = $werte === null ? $this->sql($ausdruecke, $typ) : $this->werteSql($werte, $bindungen);
        $abfrage->whereRaw($sql, $b);
        if ($this->sucheAehnliche()) {
            [$exakt, $eb] = $werte === null ? $this->sql($ausdruecke, $typ, false) : $this->werteSql($werte, $bindungen, false);
            $abfrage->orderByRaw("case when {$exakt} then 0 else 1 end", $eb);
        }

        return $abfrage;
    }

    /**
     * Passt einer der Werte (PHP, für Listen aus Zeilen)? Mit ähnlichen.
     *
     * @param  iterable<mixed>  $werte
     */
    public function passt(iterable $werte, bool $aehnliche = true): bool
    {
        $werte = array_map(fn (mixed $w): ?string => $w === null ? null : (is_scalar($w) ? (string) $w : null), [...$werte]);
        foreach ($this->alternativen as $teile) {
            $alle = true;
            foreach ($teile as $t) {
                $einer = false;
                foreach ($werte as $w) {
                    if ($this->teilPasst($t, $w, $aehnliche)) {
                        $einer = true;
                        break;
                    }
                }
                if ($einer === $t->negiert) {
                    $alle = false;
                    break;
                }
            }
            if ($alle) {
                return true;
            }
        }

        return false;
    }

    /** @param  iterable<mixed>  $werte */
    public function exakt(iterable $werte): bool
    {
        return $this->passt($werte, false);
    }

    /** Kann die Suche ähnliche Treffer bringen? Nur dann lohnt der Rang. */
    public function sucheAehnliche(): bool
    {
        foreach ($this->alternativen as $teile) {
            foreach ($teile as $t) {
                if ($t->art === 'unscharf' || $this->automatischAehnlich($t)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  \Closure(Suchteil, list<mixed>&): literal-string  $teil
     * @return array{0: literal-string, 1: list<mixed>}
     */
    private function verbinden(\Closure $teil): array
    {
        $b = [];
        $oder = [];
        foreach ($this->alternativen as $teile) {
            $und = [];
            foreach ($teile as $t) {
                $bedingung = $teil($t, $b);
                $und[] = $t->negiert ? 'not '.$bedingung : $bedingung;
            }
            $oder[] = '('.implode(' and ', $und).')';
        }

        return ['('.implode(' or ', $oder ?: ['true']).')', $b];
    }

    /**
     * @param  literal-string  $ausdruck
     * @param  list<mixed>  $b
     * @return literal-string
     */
    private function teilSql(Suchteil $t, string $ausdruck, string $typ, bool $aehnliche, array &$b): string
    {
        $form = "suchform(({$ausdruck})::text)";
        if ($t->art === 'bereich' && in_array($typ, ['zahl', 'datum'], true)) {
            $grenzen = $t->bereich($typ);
            if ($grenzen !== null) {
                $cast = $typ === 'zahl' ? 'numeric' : 'date';
                $teile = [];
                foreach ([['>=', $grenzen[0]], ['<=', $grenzen[1]]] as [$op, $wert]) {
                    if ($wert !== null) {
                        $teile[] = "({$ausdruck})::{$cast} {$op} ?::{$cast}";
                        $b[] = $wert;
                    }
                }
                foreach ([['>', $grenzen[2]], ['<', $grenzen[3]]] as [$op, $wert]) {
                    if ($wert !== null) {
                        $teile[] = "({$ausdruck})::{$cast} {$op} ?::{$cast}";
                        $b[] = $wert;
                    }
                }

                return '('.implode(' and ', $teile ?: ['true']).')';
            }
        }

        switch ($t->art) {
            case 'leer':
                return "(({$ausdruck}) is null or ({$ausdruck})::text = '')";
            case 'genau':
                $b[] = $t->wert;

                return "{$form} = ?";
            case 'muster':
                // Über den ganzen Wert oder ein ganzes Wort darin: „Schmi*“ findet „Ina Schmidt“
                array_push($b, $t->likeMuster(), '% '.$t->likeMuster().' %');

                return "({$form} like ? or (' ' || {$form} || ' ') like ?)";
            case 'unscharf':
                array_push($b, $t->wert, $this->schwelle());

                return "word_similarity(?, {$form}) >= ?";
            default:
                $b[] = '%'.addcslashes($t->wert, '%_\\').'%';
                if (! $aehnliche || ! $this->automatischAehnlich($t)) {
                    return "{$form} like ?";
                }
                array_push($b, $t->wert, $this->schwelle());

                return "({$form} like ? or word_similarity(?, {$form}) >= ?)";
        }
    }

    private function teilPasst(Suchteil $t, ?string $wert, bool $aehnliche): bool
    {
        if ($t->art === 'leer') {
            return $wert === null || trim($wert) === '';
        }
        if ($wert === null) {
            return false;
        }
        $form = self::form($wert);

        return match ($t->art) {
            'genau' => $form === $t->wert,
            'muster' => preg_match($t->regex(), $form) === 1,
            'unscharf' => self::aehnlichkeit($t->wert, $form) >= $this->schwelle(),
            'bereich' => $t->bereichPasst($wert),
            default => str_contains($form, $t->wert)
                || ($aehnliche && $this->automatischAehnlich($t) && self::aehnlichkeit($t->wert, $form) >= $this->schwelle()),
        };
    }

    private function automatischAehnlich(Suchteil $t): bool
    {
        // Nur Wörter: Nummern, Beträge und Daten sind entweder gleich oder falsch (2027-0002 ist nicht „ähnlich“ 2027-0001)
        return $t->art === 'enthaelt' && ! $t->negiert && ! $t->wortfolge && mb_strlen($t->wert) >= self::AEHNLICH_AB
            && preg_match('/\d/', $t->wert) !== 1;
    }

    private function schwelle(): float
    {
        return $this->schwelle ??= ((int) app(Vereinsparameter::class)->wert('suche.aehnlichkeit', now()->toDateString())) / 100;
    }

    /**
     * Ähnlichkeit wie word_similarity() von pg_trgm: Anteil der Trigramme des Suchworts, die in einem Wort des Textes
     * vorkommen (bestes Wort). Genau genug, um in PHP-Listen dieselben Treffer zu liefern wie die Datenbank.
     */
    public static function aehnlichkeit(string $suchwort, string $text): float
    {
        $such = self::trigramme($suchwort);
        if ($such === []) {
            return 0.0;
        }
        $beste = 0.0;
        foreach (preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $wort) {
            $gemeinsam = count(array_intersect_key($such, self::trigramme($wort)));
            $beste = max($beste, $gemeinsam / count($such));
        }

        return $beste;
    }

    /** @return array<string, true> */
    private static function trigramme(string $text): array
    {
        $liste = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $wort) {
            $zeichen = mb_str_split('  '.$wort.' ');
            for ($i = 0; $i + 2 < count($zeichen); $i++) {
                $liste[$zeichen[$i].$zeichen[$i + 1].$zeichen[$i + 2]] = true;
            }
        }

        return $liste;
    }

    private static function uebersetzen(string $text): string
    {
        static $tabelle = null;
        $tabelle ??= array_combine(mb_str_split(self::AUS), mb_str_split(self::IN));

        return strtr($text, $tabelle);
    }
}
