<?php

declare(strict_types=1);

namespace App\Protokoll;

use Illuminate\Support\Facades\DB;

/**
 * Was die Anzeige des Änderungsprotokolls über die Tabellen wissen muss, gelesen aus dem Datenbankkatalog statt
 * von Hand gepflegt (Fachkonzept 5.3): Damit gilt die lesbare Fassung für jede Tabelle, auch für künftige.
 *
 * - Schlüssel einer Zeitreihe: die Spalten der Bedingung `WITHOUT OVERLAPS` ohne `gueltig` (E-01). Gehören zwei
 *   Protokolleinträge einer Transaktion zu derselben Zeitreihe, sind sie ein Schritt („ab 04.12. gesperrt“).
 * - Verweise: welche Spalte auf welche Tabelle zeigt (Fremdschlüssel), damit statt „3012“ die Mandatsreferenz steht.
 * - Typ: Geldbeträge haben die Domäne `betrag` (E-44), Zeitpunkte `timestamptz`.
 *
 * Gelesen wird je Anfrage einmal, über pg_catalog (schneller als information_schema).
 */
final class Protokollschema
{
    /** @var array<string, array<string, string>>|null Tabelle => Spalte => Typ (Domäne, sonst Grundtyp) */
    private static ?array $spalten = null;

    /** @var array<string, array<string, string>>|null Tabelle => Spalte => Zieltabelle */
    private static ?array $verweise = null;

    /** @var array<string, list<list<string>>>|null Tabelle => Schlüssel der Zeitreihe (je Bedingung) */
    private static ?array $zeitreihen = null;

    /** Typ einer Spalte: „betrag“, „date“, „daterange“, „timestamptz“, „bool“, „int8“, „text“ …; null, wenn unbekannt */
    public static function typ(string $tabelle, string $spalte): ?string
    {
        return self::spalten()[FruehereTabellennamen::heute($tabelle)][$spalte] ?? null;
    }

    /** @return list<string> Spalten einer Tabelle in ihrer Reihenfolge */
    public static function spaltenVon(string $tabelle): array
    {
        return array_keys(self::spalten()[FruehereTabellennamen::heute($tabelle)] ?? []);
    }

    /** Auf welche Tabelle die Spalte verweist (Fremdschlüssel), sonst null */
    public static function verweis(string $tabelle, string $spalte): ?string
    {
        self::laden();

        return self::$verweise[FruehereTabellennamen::heute($tabelle)][$spalte] ?? null;
    }

    /** @return array<string, string> alle Verweise einer Tabelle: Spalte => Zieltabelle */
    public static function verweiseVon(string $tabelle): array
    {
        self::laden();

        return self::$verweise[FruehereTabellennamen::heute($tabelle)] ?? [];
    }

    /**
     * Die Spalten, die eine Zeitreihe ausmachen (ohne `gueltig`), oder null, wenn die Tabelle keine ist.
     *
     * Hat eine Tabelle mehrere Bedingungen (etwa „eine Bezeichnung je Tag“ neben „ein Zustand je Anker“), zählt die,
     * die auf den Anker zeigt: bei `x_zustand` die Spalte `x_id`, sonst die erste mit einem Verweis.
     *
     * @return list<string>|null
     */
    public static function zeitreihe(string $tabelle): ?array
    {
        self::laden();
        $tabelle = FruehereTabellennamen::heute($tabelle);
        $kandidaten = self::$zeitreihen[$tabelle] ?? [];
        if ($kandidaten === []) {
            return null;
        }
        $anker = str_ends_with($tabelle, '_zustand') ? substr($tabelle, 0, -8).'_id' : null;
        foreach ($kandidaten as $spalten) {
            if ($anker !== null && in_array($anker, $spalten, true)) {
                return $spalten;
            }
        }
        foreach ($kandidaten as $spalten) {
            foreach ($spalten as $s) {
                if (isset(self::$verweise[$tabelle][$s])) {
                    return $spalten;
                }
            }
        }

        return $kandidaten[0];
    }

    /**
     * Die Ankertabelle einer Zustandstabelle (`sepa_mandat_zustand` → `sepa_mandat`), wenn sie über `x_id` auf ihn zeigt.
     */
    public static function anker(string $tabelle): ?string
    {
        $tabelle = FruehereTabellennamen::heute($tabelle);
        if (! str_ends_with($tabelle, '_zustand')) {
            return null;
        }
        $anker = substr($tabelle, 0, -8);

        return self::verweis($tabelle, $anker.'_id') === $anker ? $anker : null;
    }

    /** Für Tests nach einer Migration im Test. */
    public static function vergessen(): void
    {
        self::$spalten = self::$verweise = self::$zeitreihen = null;
    }

    /** @return array<string, array<string, string>> */
    private static function spalten(): array
    {
        if (self::$spalten === null) {
            self::$spalten = [];
            $zeilen = DB::select(
                "select c.relname as tabelle, a.attname as spalte,
                        case when t.typtype = 'd' then t.typname else coalesce(b.typname, t.typname) end as typ
                   from pg_attribute a
                   join pg_class c on c.oid = a.attrelid
                   join pg_type t on t.oid = a.atttypid
                   left join pg_type b on b.oid = t.typbasetype
                  where c.relnamespace = current_schema()::regnamespace and c.relkind in ('r', 'p')
                    and a.attnum > 0 and not a.attisdropped
                  order by c.relname, a.attnum",
            );
            foreach ($zeilen as $z) {
                self::$spalten[(string) $z->tabelle][(string) $z->spalte] = (string) $z->typ;
            }
        }

        return self::$spalten;
    }

    private static function laden(): void
    {
        if (self::$verweise !== null && self::$zeitreihen !== null) {
            return;
        }
        self::$verweise = [];
        $zeilen = DB::select(
            "select c.conrelid::regclass::text as tabelle, a.attname as spalte, c.confrelid::regclass::text as ziel
               from pg_constraint c
               join pg_attribute a on a.attrelid = c.conrelid and a.attnum = c.conkey[1]
              where c.contype = 'f' and c.connamespace = current_schema()::regnamespace and cardinality(c.conkey) = 1",
        );
        foreach ($zeilen as $z) {
            self::$verweise[self::ohneSchema((string) $z->tabelle)][(string) $z->spalte] = self::ohneSchema((string) $z->ziel);
        }

        self::$zeitreihen = [];
        $zeilen = DB::select(
            "select c.conrelid::regclass::text as tabelle,
                    array_to_json(array(select a.attname from unnest(c.conkey) with ordinality k(nr, pos)
                                          join pg_attribute a on a.attrelid = c.conrelid and a.attnum = k.nr
                                         where a.attname <> 'gueltig' order by k.pos)) as spalten
               from pg_constraint c
              where c.conperiod and c.contype in ('p', 'u') and c.connamespace = current_schema()::regnamespace
              order by c.conname",
        );
        foreach ($zeilen as $z) {
            /** @var list<string> $spalten */
            $spalten = json_decode((string) $z->spalten, true, 4, JSON_THROW_ON_ERROR);
            self::$zeitreihen[self::ohneSchema((string) $z->tabelle)][] = $spalten;
        }
    }

    /** regclass schreibt das Schema nur, wenn es nicht im Suchpfad steht */
    private static function ohneSchema(string $name): string
    {
        $punkt = strrpos($name, '.');

        return $punkt === false ? $name : substr($name, $punkt + 1);
    }
}
