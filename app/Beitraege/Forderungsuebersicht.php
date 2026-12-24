<?php

declare(strict_types=1);

namespace App\Beitraege;

use Illuminate\Support\Facades\DB;

/**
 * Alle Forderungen auf einen Blick (Beiträge & Lastschrift › Forderungen; 6.12.2026): Offene-Posten-Liste der
 * Kasse und Ziel der Links aus der Statistik („Beiträge und Forderungen“, Fachkonzept 7.8, 16). Gerechnet wird mit der
 * zentralen Sicht `forderung_stand` (E-53), damit Liste, Mitgliedskonto und Statistik dieselben Beträge zeigen.
 *
 * Stand einer Forderung: „offen“, solange nach Gutschriften, Zahlungen und Ausbuchung etwas übrig ist; sonst
 * „ausgebucht“ (mit wirksamer Ausbuchung), „gutgeschrieben“ (nur durch Gutschrift erledigt) oder „bezahlt“.
 */
final class Forderungsuebersicht
{
    /** Woher eine Forderung kommt (Prüfung forderung_entstehungsgrund_check) */
    public const array ENTSTEHUNG = [
        'beitragslauf' => 'Beitragslauf', 'aufnahme' => 'Aufnahme', 'umlage' => 'Umlage', 'korrektur' => 'Korrektur',
        'ruecklastschriftgebuehr' => 'Rücklastschriftgebühr', 'rechnung' => 'Rechnung',
    ];

    public const array STAND = ['offen' => 'offen', 'bezahlt' => 'bezahlt', 'gutgeschrieben' => 'gutgeschrieben', 'ausgebucht' => 'ausgebucht'];

    /** Welche Bewegung eine Forderung hat (Filter „mit“, Zeilen der Statistik) */
    public const array MIT = ['zahlung' => 'mit Zahlung', 'gutschrift' => 'mit Gutschrift', 'ausbuchung' => 'mit Ausbuchung'];

    /** Stand als SQL über f (forderung) und s (forderung_stand) */
    private const string STAND_SQL = "case when s.offen > 0 then 'offen' when s.ausgebucht > 0 then 'ausgebucht'
        when s.gezahlt = 0 and s.gutgeschrieben > 0 then 'gutgeschrieben' else 'bezahlt' end";

    /**
     * @param  int|null  $faelligImJahr  Jahr der Fälligkeit (wie die Statistik)
     * @param  list<string>  $stand  Werte aus STAND, leer = alle
     * @param  string|null  $mit  Schlüssel aus MIT
     * @param  list<string>  $entstehung  Werte aus ENTSTEHUNG, leer = alle
     * @return list<\stdClass>
     */
    public function liste(?int $faelligImJahr = null, array $stand = [], ?string $mit = null, array $entstehung = []): array
    {
        $bedingungen = [];
        $werte = [];
        if ($faelligImJahr !== null) {
            $bedingungen[] = 'f.faellig_am between make_date(?, 1, 1) and make_date(?, 12, 31)';
            array_push($werte, $faelligImJahr, $faelligImJahr);
        }
        if (($stand = array_values(array_intersect($stand, array_keys(self::STAND)))) !== []) {
            $bedingungen[] = '('.self::STAND_SQL.') = any(?::text[])';
            $werte[] = '{'.implode(',', $stand).'}';
        }
        $bedingungen[] = match ($mit) {
            'zahlung' => 's.gezahlt <> 0',
            'gutschrift' => 's.gutgeschrieben <> 0',
            'ausbuchung' => 's.ausgebucht <> 0',
            default => 'true',
        };
        if (($entstehung = array_values(array_intersect($entstehung, array_keys(self::ENTSTEHUNG)))) !== []) {
            $bedingungen[] = 'f.entstehungsgrund = any(?::text[])';
            $werte[] = '{'.implode(',', $entstehung).'}';
        }

        return array_values(DB::select(
            'select f.id, f.schuldner_partner_id as partner_id, (select pn.anzeigename from partner_name_am(f.schuldner_partner_id, current_date) pn) as name,
                    f.entstehungsgrund, f.bezug, f.faellig_am::text as faellig_am, f.zahlweise, f.betrag::text as betrag,
                    s.gezahlt::text as gezahlt, s.gutgeschrieben::text as gutgeschrieben, s.ausgebucht::text as ausgebucht, s.offen::text as offen,
                    '.self::STAND_SQL.' as stand
               from forderung f join forderung_stand s on s.forderung_id = f.id
              where '.implode(' and ', $bedingungen).'
              order by f.faellig_am desc, f.id desc',
            $werte,
        ));
    }
}
