<?php

declare(strict_types=1);

namespace App\Lastschrift;

use Carbon\CarbonImmutable;

/**
 * Bankarbeitstage für SEPA-Lastschriften (Fachkonzept 8.1): der TARGET2-Kalender der EZB. Geschlossen sind Samstag,
 * Sonntag, Neujahr, Karfreitag, Ostermontag, 1. Mai, 25. und 26. Dezember. Regionale Feiertage zählen für SEPA nicht.
 * Das ist eine gesetzte Regel des Zahlungsverkehrs, kein Vereinsparameter; der Vorlauf in Bankarbeitstagen ist einer.
 */
final class Bankarbeitstage
{
    public static function ist(string $tag): bool
    {
        $d = CarbonImmutable::parse($tag);
        if ($d->isWeekend()) {
            return false;
        }
        $ostern = self::ostersonntag($d->year);

        return ! in_array($d->format('m-d'), ['01-01', '05-01', '12-25', '12-26'], true)
            && ! $d->isSameDay($ostern->subDays(2)) && ! $d->isSameDay($ostern->addDay());
    }

    /** Der Tag selbst, wenn er ein Bankarbeitstag ist, sonst der nächste */
    public static function abHeute(string $tag): string
    {
        $d = CarbonImmutable::parse($tag);
        while (! self::ist($d->toDateString())) {
            $d = $d->addDay();
        }

        return $d->toDateString();
    }

    /** Letzter Tag, an dem eine Datei mit $vorlauf Bankarbeitstagen Vorlauf für den Termin bei der Bank sein muss */
    public static function spaetesteEinreichung(string $termin, int $vorlauf): string
    {
        $d = CarbonImmutable::parse($termin);
        for ($n = 0; $n < $vorlauf;) {
            $d = $d->subDay();
            if (self::ist($d->toDateString())) {
                $n++;
            }
        }

        return $d->toDateString();
    }

    /** Frühester Einzugstermin, den eine heute eingereichte Datei mit dem Vorlauf noch erreicht */
    public static function fruehesterTermin(string $heute, int $vorlauf): string
    {
        $d = CarbonImmutable::parse(self::abHeute(CarbonImmutable::parse($heute)->addDay()->toDateString()));
        while (self::spaetesteEinreichung($d->toDateString(), $vorlauf) < $heute) {
            $d = CarbonImmutable::parse(self::abHeute($d->addDay()->toDateString()));
        }

        return $d->toDateString();
    }

    /** Ostersonntag nach der Gaußschen Osterformel (ohne die PHP-Erweiterung calendar) */
    private static function ostersonntag(int $jahr): CarbonImmutable
    {
        $a = $jahr % 19;
        $b = intdiv($jahr, 100);
        $c = $jahr % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $monat = intdiv($h + $l - 7 * $m + 114, 31);
        $tag = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::createFromFormat('!Y-n-j', "{$jahr}-{$monat}-{$tag}") ?: throw new \LogicException("Ostersonntag {$jahr} nicht berechenbar.");
    }
}
