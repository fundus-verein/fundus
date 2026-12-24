<?php

declare(strict_types=1);

namespace App\Veranstaltungen;

use Carbon\CarbonImmutable;

/**
 * Kalenderdatei nach RFC 5545. Zeiten gehen in UTC hinaus, damit Sommer- und Winterzeit ohne eigene Zeitzonentabelle
 * stimmen; umgerechnet wird aus der Ortszeit des Vereins (config app.timezone).
 */
final class Ics
{
    /** @param  list<Termin>  $termine */
    public static function kalender(string $verein, array $termine): string
    {
        $zeilen = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Fundus//Kalender//DE', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::text($verein), 'REFRESH-INTERVAL;VALUE=DURATION:PT6H', 'X-PUBLISHED-TTL:PT6H'];
        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        $stempel = self::zeit(now()->toDateTimeString());
        foreach ($termine as $t) {
            $ende = $t->ende !== null && $t->ende > $t->beginn ? $t->ende : CarbonImmutable::parse($t->beginn)->addHours(2)->toDateTimeString();
            array_push($zeilen, 'BEGIN:VEVENT', 'UID:'.$t->schluessel.'@'.$host, 'DTSTAMP:'.$stempel, 'DTSTART:'.self::zeit($t->beginn), 'DTEND:'.self::zeit($ende),
                'SUMMARY:'.self::text(($t->abgesagt ? 'Abgesagt: ' : '').$t->titel));
            if ($t->ort !== null && trim($t->ort) !== '') {
                $zeilen[] = 'LOCATION:'.self::text($t->ort);
            }
            array_push($zeilen, 'STATUS:'.($t->abgesagt ? 'CANCELLED' : 'CONFIRMED'), 'END:VEVENT');
        }
        $zeilen[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::falten(...), $zeilen))."\r\n";
    }

    private static function zeit(string $ortszeit): string
    {
        return CarbonImmutable::parse($ortszeit, (string) config('app.timezone'))->utc()->format('Ymd\THis\Z');
    }

    private static function text(string $text): string
    {
        return str_replace(["\r\n", "\n", "\r"], '\n', str_replace(['\\', ';', ','], ['\\\\', '\;', '\,'], $text));
    }

    /** Höchstens 75 Bytes je Zeile, ohne ein Zeichen zu zerschneiden; Fortsetzungen beginnen mit einem Leerzeichen */
    private static function falten(string $zeile): string
    {
        $teile = [];
        $rest = $zeile;
        while (strlen($rest) > ($teile === [] ? 75 : 74)) {
            $stueck = mb_strcut($rest, 0, $teile === [] ? 75 : 74, 'UTF-8');
            $teile[] = $stueck;
            $rest = substr($rest, strlen($stueck));
        }
        $teile[] = $rest;

        return implode("\r\n ", $teile);
    }
}
