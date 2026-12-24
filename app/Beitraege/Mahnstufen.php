<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Support\Gueltigkeit\AnkerMitZustand;
use Illuminate\Support\Facades\DB;

/**
 * Katalog der Mahnstufen (Fachkonzept 7.7, 5.12): Regelliste des Vereins mit „gilt ab“. Je Stufe:
 * Bezeichnung, Reihenfolge und der Abstand in Tagen zur Fälligkeit bzw. zur vorigen Mahnung.
 *
 * Bisher setzte nur die Migration die Stufen; der Abstand ist aber ein fachlicher Wert und gehört
 * in die Hand des Vereins („konfigurierbar statt hart codiert“, AGENTS.md). Eine Stufe wird nie
 * gelöscht, nur beendet, weil Mahnungen auf sie verweisen (E-01).
 */
final class Mahnstufen extends AnkerMitZustand
{
    protected function anker(): string
    {
        return 'mahnstufe';
    }

    protected function zustandsspalten(): array
    {
        return ['bezeichnung', 'reihenfolge', 'abstand_tage'];
    }

    protected function bezeichnung(): string
    {
        return 'Mahnstufe';
    }

    public function anlegen(string $ab, string $bezeichnung, int $reihenfolge, int $abstandTage, ?string $kommentar = null): int
    {
        $basis = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(strtr(trim($bezeichnung),
            ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue']))), '_');
        $basis = $basis === '' ? 'stufe' : $basis;
        // Der Schlüssel ist fest und eindeutig; bei gleichem Namen wie eine frühere Stufe hängt eine Zahl an
        for ($n = 2, $schluessel = $basis; DB::table('mahnstufe')->where('schluessel', $schluessel)->exists(); $n++) {
            $schluessel = "{$basis}_{$n}";
        }

        return $this->neu(['schluessel' => $schluessel], $ab, [
            'bezeichnung' => trim($bezeichnung),
            'reihenfolge' => $reihenfolge,
            'abstand_tage' => $abstandTage,
        ], $kommentar);
    }

    /**
     * Stufen am Stichtag in Mahnreihenfolge.
     *
     * @return list<\stdClass>
     */
    public function liste(string $stichtag): array
    {
        $stufen = $this->gueltigAm($stichtag);
        usort($stufen, fn (\stdClass $a, \stdClass $b): int => (int) $a->reihenfolge <=> (int) $b->reihenfolge);

        return $stufen;
    }
}
