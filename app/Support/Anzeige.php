<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Werte für Menschen lesbar machen: Datum, Zeitpunkt, Geld. Eine Stelle für alle Masken, Listen
 * und Texte, damit ein Format überall gleich aussieht (Tabellen-Baukasten, 20.11.2026). Vorher
 * hatte fast jede Liste ihre eigene Kopie.
 *
 * Leere Werte werden zu „–“, damit eine leere Zelle nicht wie ein vergessener Wert aussieht.
 */
final class Anzeige
{
    public const LEER = '–';

    /**
     * „20.11.2026“. Nimmt ISO-Text („2026-11-20“, auch mit Uhrzeit) oder ein Datumsobjekt.
     * $versatz verschiebt um Tage, z. B. -1 für das Ende eines halboffenen Zeitraums.
     */
    public static function datum(mixed $wert, int $versatz = 0): string
    {
        $zeit = self::zeit($wert);
        if ($zeit === null) {
            return self::LEER;
        }

        return $zeit->modify(sprintf('%+d day', $versatz))->format('d.m.Y');
    }

    /** „20.11.2026 10:34“ in der Zeitzone der Anwendung */
    public static function zeitpunkt(mixed $wert): string
    {
        return self::zeit($wert)?->format('d.m.Y H:i') ?? self::LEER;
    }

    /**
     * Ende eines halboffenen Zeitraums [ab, bis) (E-01) als letzter Tag, an dem er noch gilt;
     * ohne Ende $offen. In der Datenbank steht der erste Tag danach, angezeigt wird der letzte
     * Tag davor, wie man es im Verein sagt („bis 31.12.“).
     */
    public static function bis(mixed $wert, string $offen = 'offen'): string
    {
        return self::zeit($wert) === null ? $offen : self::datum($wert, -1);
    }

    /** „1.234,56 €“, Minus vorn */
    public static function euro(string|int|float|null $betrag): string
    {
        if ($betrag === null || $betrag === '') {
            return self::LEER;
        }

        return number_format((float) $betrag, 2, ',', '.').' €';
    }

    private static function zeit(mixed $wert): ?\DateTimeImmutable
    {
        if ($wert instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($wert)->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        }
        if (! is_string($wert) || trim($wert) === '') {
            return null;
        }
        $sekunden = strtotime($wert);

        return $sekunden === false ? null : (new \DateTimeImmutable('@'.$sekunden))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }
}
