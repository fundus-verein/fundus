<?php

declare(strict_types=1);

namespace App\Protokoll;

use Illuminate\Support\Facades\DB;

/**
 * Frühere Namen umbenannter Tabellen für das Lesen des Änderungsprotokolls (E-46).
 *
 * Das Protokoll wird nie geändert (E-05): Ein Eintrag von vor einer Umbenennung trägt in `tabelle` weiter den
 * alten Namen, etwa `rollenzuweisung` statt `rolle_zuweisung`. Wer Einträge nach Tabellenname sucht, fragt darum
 * mit `mit()` nach dem neuen Namen samt allen früheren. Die Zuordnung steht in `protokoll_tabellenname`, die die
 * Migration der Umbenennung füllt.
 */
final class FruehereTabellennamen
{
    /** @var array<string, string>|null alter Name => neuer Name, je Anfrage einmal gelesen */
    private static ?array $zuordnung = null;

    /**
     * Die genannten Tabellen und alle ihre früheren Namen.
     *
     * @return list<string>
     */
    public static function mit(string ...$tabellen): array
    {
        $namen = $tabellen;
        foreach (self::zuordnung() as $alt => $neu) {
            if (in_array($neu, $tabellen, true)) {
                $namen[] = $alt;
            }
        }

        return array_values(array_unique($namen));
    }

    /** Der heutige Name einer Tabelle, wie er in einem älteren Protokolleintrag stehen kann. */
    public static function heute(string $tabelle): string
    {
        return self::zuordnung()[$tabelle] ?? $tabelle;
    }

    /** Für Tests, die die Zuordnung ändern. */
    public static function vergessen(): void
    {
        self::$zuordnung = null;
    }

    /** @return array<string, string> */
    private static function zuordnung(): array
    {
        return self::$zuordnung ??= DB::table('protokoll_tabellenname')->pluck('neu', 'alt')
            ->mapWithKeys(fn (mixed $neu, mixed $alt): array => [(string) $alt => (string) $neu])->all();
    }
}
