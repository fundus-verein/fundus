<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Support\Anzeige;
use Illuminate\Support\Facades\DB;

/**
 * Anschriftfeld eines Briefs nach DIN 5008 (Fachkonzept 11.5): höchstens sechs Zeilen Anschriftzone,
 * Name mit Anrede („Herrn“ im Anschriftfeld), c/o, Straße, Zusatz, PLZ und Ort, im Ausland das Land in
 * Großbuchstaben. Werte am Versandtag; die Anschrift ist die, die die Kanalwahl gewählt hat.
 */
final class Anschriftfeld
{
    private const ZEILEN = 6;

    /** @return list<string> */
    public static function zeilen(int $partnerId, int $anschriftId, string $tag): array
    {
        $a = DB::selectOne('select * from anschrift_zustand where anschrift_id = ? and gueltig @> ?::date', [$anschriftId, $tag])
            ?? throw new \DomainException('Die Anschrift gilt am '.Anzeige::datum($tag).' nicht.');

        $zeilen = [
            ...self::name($partnerId, $tag),
            $a->c_o === null ? null : 'c/o '.$a->c_o,
            trim(($a->strasse ?? '').' '.($a->hausnummer ?? '')),
            $a->adresszusatz,
            trim(($a->plz ?? '').' '.$a->ort),
            $a->land === 'DE' ? null : mb_strtoupper(\Locale::getDisplayRegion('-'.$a->land, 'de') ?: $a->land),
        ];
        $zeilen = array_values(array_filter(array_map(fn (?string $z): string => trim((string) $z), $zeilen), fn (string $z): bool => $z !== ''));

        // Mehr als sechs Zeilen passen nicht ins Fenster: die Zeilen nach dem Namen (Zusatz, c/o) fallen zuerst weg
        while (count($zeilen) > self::ZEILEN) {
            array_splice($zeilen, 1, 1);
        }

        return $zeilen;
    }

    /** @return list<string|null> */
    private static function name(int $partnerId, string $tag): array
    {
        $p = DB::selectOne('select anrede, titel, vorname, nachname, namenszusatz from personenname where partner_id = ? and gueltig @> ?::date', [$partnerId, $tag]);
        if ($p !== null) {
            $anrede = match ($p->anrede) {
                'Herr' => 'Herrn',
                'Frau' => 'Frau',
                // leer oder „Person“: keine Anrede im Anschriftfeld
                default => null,
            };

            return [trim(implode(' ', array_filter([$anrede, $p->titel, $p->vorname, $p->namenszusatz, $p->nachname])))];
        }
        $o = DB::selectOne('select name, namenszusatz from organisationsname where partner_id = ? and gueltig @> ?::date', [$partnerId, $tag]);
        $name = $o->name ?? null;
        // Familie: „Familie“ vorangestellt, außer der freie Name beginnt schon so (z. B. „Familie Muster“)
        if ($name !== null && DB::table('partner')->where('id', $partnerId)->value('typ') === 'familie'
            && ! str_starts_with(mb_strtolower($name), 'familie')) {
            $name = 'Familie '.$name;
        }

        return [$name, $o->namenszusatz ?? null];
    }
}
