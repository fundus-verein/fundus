<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

use Illuminate\Support\Facades\DB;

/**
 * Prüft einen gelesenen Text gegen die Erkennungsregeln des Vereins (Tabelle erkennungsregel).
 *
 * Verglichen wird ohne Rücksicht auf Groß-/Kleinschreibung, Leerzeichen, Zeilenumbrüche und
 * Satzzeichen, denn die Texterkennung verändert genau diese Dinge am häufigsten („Beitritts-
 * erklärung“ über zwei Zeilen). Bei mehreren Treffern gewinnt, was im Text zuerst steht: Der Titel
 * eines Vordrucks steht oben, ein Verweis auf andere Formulare weiter unten.
 *
 * Eine Regel macht nur einen Vorschlag; der Mensch bestätigt (I35).
 */
final class Erkennungsregeln
{
    /** @var list<array{art: string, stichwort: string, muster: string}>|null */
    private ?array $regeln = null;

    public function treffer(string $text): ?Regeltreffer
    {
        $text = self::vereinfachen($text);
        if ($text === '') {
            return null;
        }

        $bester = null;
        $position = PHP_INT_MAX;
        foreach ($this->regeln() as $regel) {
            $stelle = mb_strpos($text, $regel['muster']);
            if ($stelle === false) {
                continue;
            }
            if ($stelle < $position || ($stelle === $position && $bester !== null && mb_strlen($regel['muster']) > mb_strlen($bester['muster']))) {
                $bester = $regel;
                $position = $stelle;
            }
        }

        return $bester === null ? null : new Regeltreffer($bester['art'], $bester['stichwort']);
    }

    /** Nur Buchstaben und Ziffern, klein geschrieben */
    public static function vereinfachen(string $text): string
    {
        return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', $text));
    }

    /** @return list<array{art: string, stichwort: string, muster: string}> */
    private function regeln(): array
    {
        if ($this->regeln === null) {
            $this->regeln = [];
            $zeilen = DB::table('erkennungsregel as r')->join('dokumentklasse as a', 'a.schluessel', '=', 'r.dokumentklasse')
                ->where('r.aktiv', true)->where('a.aktiv', true)->where('a.nur_ordnung', false)->orderBy('r.id')
                ->get(['r.dokumentklasse', 'r.stichwort']);
            foreach ($zeilen as $zeile) {
                $muster = self::vereinfachen((string) $zeile->stichwort);
                if ($muster !== '') {
                    $this->regeln[] = ['art' => (string) $zeile->dokumentklasse, 'stichwort' => (string) $zeile->stichwort, 'muster' => $muster];
                }
            }
        }

        return $this->regeln;
    }
}
