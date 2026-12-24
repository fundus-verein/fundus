<?php

declare(strict_types=1);

namespace App\Protokoll;

use App\Support\Anzeige;
use App\Zugang\Recht;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Wer hat wann etwas angelegt, entschieden oder geändert: ein Muster für die ganze Oberfläche
 * (Abgleich „Daten ohne Anzeige“, 26.11.2026).
 *
 * Viele Tabellen halten einen Abschluss als Spalten (`…_am`, `…_von`, `…grund`, E-44). Die zeigt die
 * Oberfläche einheitlich als „Aufgehoben von Erika Muster am 03.04.2027: Grund“, meist als (i)-Tooltip
 * (`->erlaeuterung(...)`). Wo keine Spalte da ist, steht die Erfassungszeit nur im Änderungsprotokoll
 * (E-01: Erfassungszeit nicht in den Tabellen); dann liest `ausProtokoll()` bzw. `gesetzt()` sie dort,
 * über den Index (tabelle, datensatz) und mit früheren Tabellennamen (E-46).
 *
 * Nur lesen. Neue `_von`-Spalten werden dafür nicht angelegt, vorhandene nicht gelöscht. Was aus dem Protokoll kommt,
 * sieht nur, wer das Recht „Änderungsprotokoll sehen“ hat (wie „zuletzt geändert“ in der Partneransicht); ohne das
 * Recht liefern `ausProtokoll()` und `gesetzt()` nichts.
 */
final class Erfassung
{
    /** @var array<int, string> Benutzernamen je Anfrage */
    private static array $namen = [];

    /**
     * „Aufgehoben von Erika Muster am 03.04.2027: Grund“. Ohne Person, Zeitpunkt und Grund: null.
     *
     * @param  string  $was  wie der Satz beginnt, z. B. „Aufgehoben“, „Geprüft“; leer für „von … am …“
     */
    public static function vermerk(string $was, int|string|null $von, mixed $am = null, ?string $grund = null, bool $uhrzeit = false): ?string
    {
        $name = self::name($von);
        $grund = $grund === null ? null : trim($grund);
        if ($name === null && blank($am) && blank($grund)) {
            return null;
        }
        $teile = array_filter([
            $was === '' ? null : $was,
            $name === null ? null : 'von '.$name,
            blank($am) ? null : 'am '.($uhrzeit ? Anzeige::zeitpunkt($am) : Anzeige::datum($am)),
        ]);
        $satz = implode(' ', $teile);

        return blank($grund) ? $satz : ($satz === '' ? (string) $grund : $satz.': '.$grund);
    }

    /** Anzeigename eines Benutzerkontos; ein gelöschtes Konto heißt „Benutzer 7“. */
    public static function name(int|string|null $userId): ?string
    {
        if ($userId === null || $userId === '') {
            return null;
        }
        $id = (int) $userId;
        if (! array_key_exists($id, self::$namen)) {
            $name = DB::table('users')->where('id', $id)->value('name');
            self::$namen[$id] = is_string($name) && $name !== '' ? $name : 'Benutzer '.$id;
        }

        return self::$namen[$id];
    }

    /** Für Tests, die Benutzer umbenennen. */
    public static function vergessen(): void
    {
        self::$namen = [];
    }

    /**
     * Angelegt und zuletzt geändert je Datensatz, aus dem Änderungsprotokoll.
     *
     * @param  list<int|string>  $ids
     * @return array<array-key, array{angelegt_von: int|null, angelegt_am: string|null, geaendert_von: int|null, geaendert_am: string|null}> Schlüssel ist der Datensatz (numerisch als Zahl)
     */
    public static function ausProtokoll(string $tabelle, array $ids): array
    {
        if ($ids === [] || ! self::darfProtokoll()) {
            return [];
        }
        $zeilen = DB::select(
            "select datensatz,
                    (array_agg(benutzer_id order by lfd_nr) filter (where aktion = 'INSERT'))[1] as angelegt_von,
                    min(zeitpunkt) filter (where aktion = 'INSERT') as angelegt_am,
                    (array_agg(benutzer_id order by lfd_nr desc) filter (where aktion = 'UPDATE'))[1] as geaendert_von,
                    max(zeitpunkt) filter (where aktion = 'UPDATE') as geaendert_am
               from aenderungsprotokoll
              where tabelle = any (?::text[]) and datensatz = any (?::text[])
              group by datensatz",
            [self::feld(FruehereTabellennamen::mit($tabelle)), self::feld(array_map(strval(...), $ids))],
        );

        $ergebnis = [];
        foreach ($zeilen as $z) {
            $ergebnis[(string) $z->datensatz] = [
                'angelegt_von' => $z->angelegt_von === null ? null : (int) $z->angelegt_von,
                'angelegt_am' => $z->angelegt_am,
                'geaendert_von' => $z->geaendert_von === null ? null : (int) $z->geaendert_von,
                'geaendert_am' => $z->geaendert_am,
            ];
        }

        return $ergebnis;
    }

    /**
     * Wer eine Spalte zuletzt gefüllt hat und wann, aus dem Änderungsprotokoll: für Abschlüsse, die nur `…_am`
     * oder nur einen Grund als Spalte haben (z. B. „eingestellt“). Ein Eintrag zählt, wenn die Spalte danach
     * gefüllt ist und vorher leer war (beim Anlegen: gleich gefüllt).
     *
     * @param  list<int|string>  $ids
     * @return array<array-key, array{von: int|null, am: string}> Schlüssel ist der Datensatz
     */
    public static function gesetzt(string $tabelle, array $ids, string $spalte): array
    {
        if ($ids === [] || ! self::darfProtokoll()) {
            return [];
        }
        $zeilen = DB::select(
            "select distinct on (datensatz) datensatz, benutzer_id, zeitpunkt
               from aenderungsprotokoll
              where tabelle = any (?::text[]) and datensatz = any (?::text[]) and aktion in ('INSERT', 'UPDATE')
                and jsonb_typeof(neu -> ?) not in ('null') and (alt is null or jsonb_typeof(alt -> ?) is null or jsonb_typeof(alt -> ?) = 'null')
              order by datensatz, lfd_nr desc",
            [self::feld(FruehereTabellennamen::mit($tabelle)), self::feld(array_map(strval(...), $ids)), $spalte, $spalte, $spalte],
        );

        $ergebnis = [];
        foreach ($zeilen as $z) {
            $ergebnis[(string) $z->datensatz] = ['von' => $z->benutzer_id === null ? null : (int) $z->benutzer_id, 'am' => (string) $z->zeitpunkt];
        }

        return $ergebnis;
    }

    private static function darfProtokoll(): bool
    {
        return Gate::allows(Recht::ProtokollSehen->value);
    }

    /** @param  list<string>  $werte */
    private static function feld(array $werte): string
    {
        return '{'.implode(',', array_map(fn (string $w): string => '"'.addcslashes($w, '"\\').'"', $werte)).'}';
    }
}
