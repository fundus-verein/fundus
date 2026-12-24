<?php

declare(strict_types=1);

namespace App\Filament\Tabelle;

use Illuminate\Support\Facades\Session;

/**
 * Blättern auf einer eigenen Seite, die aus einer Liste geöffnet wurde, zum Beispiel Mitgliederliste →
 * Partneransicht (26.11.2026, Entscheidung „Ja, auch auf der Partneransicht“). Die Liste merkt sich bei
 * jedem Zeichnen ihre Reihenfolge mit Filtern und Sortierung in der Sitzung; die Seite fragt nach dem
 * Nachbarn. In der Sitzung stehen nur Nummern, keine Namen.
 *
 * Gemerkt wird je Liste nur der letzte Stand. Wer zwei Browser-Reiter mit derselben Liste und anderen
 * Filtern offen hat, blättert in der zuletzt gezeichneten Reihenfolge; das ist gewollt einfach.
 */
final class Blaetterliste
{
    private const string SCHLUESSEL = 'fundus.blaetterliste.';

    /** @param  list<int>  $ids */
    public static function merken(string $liste, array $ids): void
    {
        Session::put(self::SCHLUESSEL.$liste, array_values(array_unique($ids)));
    }

    /** Nachbar von $id in der gemerkten Liste, oder null am Anfang, am Ende oder ohne gemerkte Liste */
    public static function nachbar(?string $liste, int $id, int $richtung): ?int
    {
        if ($liste === null || $liste === '') {
            return null;
        }
        $ids = Session::get(self::SCHLUESSEL.$liste);
        if (! is_array($ids)) {
            return null;
        }
        $stelle = array_search($id, $ids, true);
        $nachbar = is_int($stelle) ? ($ids[$stelle + $richtung] ?? null) : null;

        return is_int($nachbar) ? $nachbar : null;
    }

    /** Stelle und Länge für die Anzeige „12 von 340“; null, wenn die Seite nicht aus der Liste kam */
    public static function stelle(?string $liste, int $id): ?string
    {
        $ids = $liste === null ? null : Session::get(self::SCHLUESSEL.$liste);
        if (! is_array($ids)) {
            return null;
        }
        $stelle = array_search($id, $ids, true);

        return is_int($stelle) ? ($stelle + 1).' von '.count($ids) : null;
    }
}
