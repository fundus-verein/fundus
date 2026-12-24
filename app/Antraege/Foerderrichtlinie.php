<?php

declare(strict_types=1);

namespace App\Antraege;

use App\Haushalt\Haushaltsplaene;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Regeln der Förderrichtlinie (Fachkonzept 13.8, 13.9), soweit Fundus sie beim Entscheiden prüft:
 * Zählung je Förderstufe (Stückelungsschutz), Fördervolumen des Jahres und Frist für den
 * Verwendungsnachweis. Die Stufen selbst stehen im Katalog `Foerderstufen`.
 *
 * Das Volumen ist ein Vereinsparameter in der Fassung vom Tag der Entscheidung. Ohne Wert gibt es
 * keine Grenze. Wird es nicht neu festgelegt, gilt der Vorjahreswert weiter, weil ein
 * Vereinsparameter bis zur nächsten Änderung gilt.
 */
final class Foerderrichtlinie
{
    public function __construct(private readonly Vereinsparameter $parameter) {}

    /** Fördervolumen des Jahres oder null (keine Grenze); maßgeblich ist der Wert am Stichtag */
    public function volumen(string $stichtag): ?string
    {
        // Gilt ein Haushaltsplan mit Fördervolumen, rechnen Haushalt und Förderung mit derselben Zahl (10.12, 13.8)
        $plan = app(Haushaltsplaene::class)->foerdervolumen($stichtag);
        if ($plan !== null) {
            return $plan;
        }
        $wert = $this->parameter->wert('foerderung.jahresvolumen', $stichtag);

        return $wert === null ? null : (string) $wert;
    }

    /**
     * Summe der Bewilligungen mit Beschlussdatum im Jahr. Aufgehobene Beschlüsse zählen nicht,
     * auch nicht, wenn die Aufhebung erst künftig wirkt: Das Geld ist dann schon wieder frei.
     */
    public function bewilligt(int $jahr): string
    {
        $summe = $this->bewilligungen($jahr)->sum('e.betrag');

        return self::betrag(self::cent((string) $summe));
    }

    /** Noch verfügbar im Jahr des Stichtags, oder null ohne Volumen */
    public function verfuegbar(string $stichtag): ?string
    {
        $volumen = $this->volumen($stichtag);

        return $volumen === null ? null
            : self::betrag(self::cent($volumen) - self::cent($this->bewilligt((int) substr($stichtag, 0, 4))));
    }

    /**
     * Fördermittelübersicht (13.7): Summe der freigegebenen Auszahlungen mit Auszahlungstag im Jahr,
     * gleich aus welchem Bewilligungsjahr.
     */
    public function ausgezahlt(int $jahr): string
    {
        $summe = DB::table('antrag_auszahlung as a')
            ->where('a.freigabe_ergebnis', 'freigegeben')
            ->whereRaw('extract(year from a.ausgezahlt_am) = ?', [$jahr])
            ->sum('a.betrag');

        return self::betrag(self::cent((string) $summe));
    }

    /** Bewilligungen eines Antragstellers in einer Förderstufe mit Beschlussdatum im Jahr */
    public function anzahl(int $antragstellerId, int $foerderstufeId, int $jahr): int
    {
        return $this->bewilligungen($jahr)->join('antrag as a', 'a.id', '=', 'e.antrag_id')
            ->where('a.antragsteller_id', $antragstellerId)->where('e.foerderstufe_id', $foerderstufeId)
            ->count();
    }

    /**
     * Frist für den Verwendungsnachweis, wenn niemand eine angibt: so viele Monate nach dem Ende des
     * Vorhabens (letzter Tag des Zeitraums), ohne Zeitraum nach dem Beschlusstag.
     */
    public function nachweisfrist(int $monate, ?string $vorhabenEnde, string $gefasstAm): string
    {
        $basis = $vorhabenEnde !== null && $vorhabenEnde > $gefasstAm ? $vorhabenEnde : $gefasstAm;

        return Carbon::parse($basis)->addMonthsNoOverflow($monate)->toDateString();
    }

    private function bewilligungen(int $jahr): Builder
    {
        return DB::table('antrag_entscheidung as e')->join('beschluss as b', 'b.id', '=', 'e.beschluss_id')
            ->whereNotNull('e.betrag')
            ->whereRaw('extract(year from b.gefasst_am) = ?', [$jahr])
            ->whereNotExists(fn ($query) => $query->from('beschluss_zustand as z')
                ->whereColumn('z.beschluss_id', 'b.id')->where('z.status', 'aufgehoben'));
    }

    /** Beträge als ganze Cent vergleichen, ohne Rundungsfehler von float */
    public static function cent(string $betrag): int
    {
        return (int) round((float) $betrag * 100);
    }

    public static function betrag(int $cent): string
    {
        return number_format($cent / 100, 2, '.', '');
    }
}
