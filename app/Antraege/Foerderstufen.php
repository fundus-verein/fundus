<?php

declare(strict_types=1);

namespace App\Antraege;

use App\Support\Anzeige;
use App\Support\Gueltigkeit\AnkerMitZustand;
use Illuminate\Support\Facades\DB;

/**
 * Katalog der Förderstufen (Fachkonzept 13.9, 5.12): eine frei definierbare Regelliste des Vereins
 * mit „gilt ab“ (Entscheidung 18.11.2026). Je Stufe: Obergrenze je Vorhaben (leer = ohne
 * Grenze), ob eine berechtigte Person allein entscheiden darf, Höchstzahl je Antragsteller und Jahr
 * (Stückelungsschutz) und die Frist für den Verwendungsnachweis.
 *
 * Plattform-Vorgabe ist der Vorschlag aus 13.9 (Klein-, Regel-, Großförderung). Eine Stufe wird nie
 * gelöscht, nur beendet, weil Entscheidungen auf sie verweisen.
 */
final class Foerderstufen extends AnkerMitZustand
{
    protected function anker(): string
    {
        return 'foerderstufe';
    }

    protected function zustandsspalten(): array
    {
        return ['bezeichnung', 'bis_betrag', 'einzelentscheidung', 'hoechstzahl_jahr', 'nachweis_frist_monate'];
    }

    protected function bezeichnung(): string
    {
        return 'Förderstufe';
    }

    public function anlegen(string $ab, string $bezeichnung, ?string $bisBetrag, bool $einzelentscheidung, ?int $hoechstzahlJahr,
        int $nachweisFristMonate, ?string $kommentar = null): int
    {
        $schluessel = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(strtr(trim($bezeichnung),
            ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue']))), '_');
        // Der Schlüssel ist fest und eindeutig; bei gleichem Namen wie eine frühere Stufe hängt eine Zahl an
        $basis = $schluessel === '' ? 'stufe' : $schluessel;
        for ($n = 2, $schluessel = $basis; DB::table('foerderstufe')->where('schluessel', $schluessel)->exists(); $n++) {
            $schluessel = "{$basis}_{$n}";
        }

        return $this->neu(['schluessel' => $schluessel], $ab, [
            'bezeichnung' => trim($bezeichnung),
            'bis_betrag' => $bisBetrag,
            'einzelentscheidung' => $einzelentscheidung,
            'hoechstzahl_jahr' => $hoechstzahlJahr,
            'nachweis_frist_monate' => $nachweisFristMonate,
        ], $kommentar);
    }

    /**
     * Stufen am Stichtag, aufsteigend nach Obergrenze, die ohne Grenze zuletzt.
     *
     * @return list<\stdClass>
     */
    public function liste(string $stichtag): array
    {
        $stufen = $this->gueltigAm($stichtag);
        usort($stufen, fn (\stdClass $a, \stdClass $b): int => [$a->bis_betrag === null, (float) $a->bis_betrag]
            <=> [$b->bis_betrag === null, (float) $b->bis_betrag]);

        return $stufen;
    }

    /** Die Stufe mit der kleinsten Obergrenze, die den Betrag umfasst, in der Fassung am Eingangstag */
    public function fuer(string $betrag, string $eingangAm): \stdClass
    {
        foreach ($this->liste($eingangAm) as $stufe) {
            if ($stufe->bis_betrag === null || Foerderrichtlinie::cent($betrag) <= Foerderrichtlinie::cent((string) $stufe->bis_betrag)) {
                return $stufe;
            }
        }

        throw new \DomainException('Für '.Anzeige::euro($betrag).' gibt es keine Förderstufe. Bitte die Förderstufen ergänzen.');
    }
}
