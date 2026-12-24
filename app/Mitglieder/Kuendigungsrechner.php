<?php

declare(strict_types=1);

namespace App\Mitglieder;

use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;

/**
 * Schlägt vor, ab wann eine Kündigung wirkt (Fachkonzept 6.2).
 *
 * Maßgeblich sind Frist und Termin, die am Tag des Eingangs gelten (Vereinsparameter
 * mitgliedschaft.kuendigungsfrist_monate und mitgliedschaft.kuendigungstermin, laut Satzung).
 *
 * Rechnung nach §§ 187, 188 BGB: Die Frist beginnt am Tag nach dem Eingang und endet mit dem
 * Tag, der im Fristmonat dieselbe Zahl hat wie der Eingangstag (gibt es ihn nicht, am
 * Monatsletzten). Die Mitgliedschaft endet am ersten Termin, der nicht vor dem Fristende liegt.
 * Zurückgegeben wird der erste Tag OHNE Mitgliedschaft, weil Zeiträume in Fundus halboffen
 * sind ([ab, bis)): „beendet ab 01.01.“ heißt Mitglied bis einschließlich 31.12.
 *
 * Beispiel „3 Monate zum Jahresende“ (Geschäftsjahr = Kalenderjahr):
 *   Eingang 30.09.2026 → Frist endet 30.12.2026 → Mitglied bis 31.12.2026 → beendet ab 01.01.2027
 *   Eingang 01.10.2026 → Frist endet 01.01.2027 → zu spät für 2026 → beendet ab 01.01.2028
 *
 * Der Vorschlag lässt sich beim Erfassen ändern (z. B. wenn der Vorstand früher entlässt).
 */
final class Kuendigungsrechner
{
    public function __construct(private readonly Vereinsparameter $parameter) {}

    /** Erster Tag ohne Mitgliedschaft, als JJJJ-MM-TT. */
    public function beendetAb(string $eingangAm): string
    {
        $eingang = CarbonImmutable::parse($eingangAm)->startOfDay();
        $monate = (int) $this->parameter->wert('mitgliedschaft.kuendigungsfrist_monate', $eingang->toDateString());
        $termin = Kuendigungstermin::from((string) $this->parameter->wert('mitgliedschaft.kuendigungstermin', $eingang->toDateString()));

        // Fristende (§ 188 Abs. 2 und 3 BGB): addMonthsNoOverflow landet am Monatsletzten, wenn
        // es den Tag nicht gibt (30.11. + 3 Monate = 28.02.)
        $fristende = $eingang->addMonthsNoOverflow($monate);

        // Die Mitgliedschaft muss mindestens bis einschließlich Fristende laufen, also ist der
        // erste freie Tag frühestens der Tag danach; von dort zur nächsten Terminsgrenze.
        $fruehestens = $fristende->addDay();

        return $this->naechsteGrenze($termin, $fruehestens, $eingang)->toDateString();
    }

    /**
     * Erster Tag des nächsten Geschäftsjahres nach dem Stichtag, als JJJJ-MM-TT. Als „beendet ab“
     * heißt das: Mitglied bis zum Ende des Geschäftsjahres, in dem der Stichtag liegt.
     * Für die Schnellaktion „Kündigen zum GJ-Ende“; ob die Frist dafür reicht, sagt beendetAb().
     */
    public function geschaeftsjahresende(string $stichtag): string
    {
        $tag = CarbonImmutable::parse($stichtag)->startOfDay();

        return $this->naechsterGeschaeftsjahresbeginn($tag->addDay(), $tag)->toDateString();
    }

    /** Lesbare Regel für die Oberfläche, z. B. „3 Monate zum Ende des Geschäftsjahres“. */
    public function regel(string $stichtag): string
    {
        $monate = (int) $this->parameter->wert('mitgliedschaft.kuendigungsfrist_monate', $stichtag);
        $termin = Kuendigungstermin::from((string) $this->parameter->wert('mitgliedschaft.kuendigungstermin', $stichtag));
        $frist = match ($monate) {
            0 => 'ohne Frist',
            1 => '1 Monat',
            default => $monate.' Monate',
        };

        return $frist.' '.$termin->bezeichnung();
    }

    /**
     * Erster Tag einer neuen Periode (Monat, Quartal, Geschäftsjahr), der nicht vor $tag liegt.
     * „Jederzeit“: jeder Tag ist eine Grenze.
     */
    private function naechsteGrenze(Kuendigungstermin $termin, CarbonImmutable $tag, CarbonImmutable $eingang): CarbonImmutable
    {
        return match ($termin) {
            Kuendigungstermin::Jederzeit => $tag,
            Kuendigungstermin::Monatsende => $tag->day === 1 ? $tag : $tag->startOfMonth()->addMonth(),
            Kuendigungstermin::Quartalsende => $tag->equalTo($tag->startOfQuarter()) ? $tag : $tag->startOfQuarter()->addQuarter(),
            Kuendigungstermin::Geschaeftsjahresende => $this->naechsterGeschaeftsjahresbeginn($tag, $eingang),
        };
    }

    private function naechsterGeschaeftsjahresbeginn(CarbonImmutable $tag, CarbonImmutable $eingang): CarbonImmutable
    {
        // "MM-TT", z. B. "01-01" oder "08-01" bei einem Schuljahr als Geschäftsjahr
        $monatstag = (string) $this->parameter->wert('verein.geschaeftsjahr_beginn', $eingang->toDateString());
        [$monat, $tagImMonat] = array_map('intval', explode('-', $monatstag));

        $beginn = CarbonImmutable::create($tag->year, $monat, $tagImMonat);
        if ($beginn === null) {
            throw new \LogicException("Ungültiger Beginn des Geschäftsjahres: {$monatstag}");
        }

        return $beginn->lessThan($tag) ? $beginn->addYear() : $beginn;
    }
}
