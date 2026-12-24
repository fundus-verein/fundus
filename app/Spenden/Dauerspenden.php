<?php

declare(strict_types=1);

namespace App\Spenden;

use App\Support\Gueltigkeit\AnkerMitZustand;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Dauerspende ohne Mitgliedschaft (Fachkonzept 9.1, 5.4.5), gezahlt per Dauerauftrag. Bleibt eine Rate aus, gibt es
 * eine Wiedervorlage, nie eine Mahnung: Spenden sind freiwillig.
 */
final class Dauerspenden extends AnkerMitZustand
{
    /** @var array<string, string> */
    public const array RHYTHMEN = ['monatlich' => 'monatlich', 'vierteljaehrlich' => 'vierteljährlich', 'halbjaehrlich' => 'halbjährlich', 'jaehrlich' => 'jährlich'];

    private const array MONATE = ['monatlich' => 1, 'vierteljaehrlich' => 3, 'halbjaehrlich' => 6, 'jaehrlich' => 12];

    /** Tage, die ein Dauerauftrag später kommen darf, bevor die Rate als ausgeblieben gilt */
    private const int SPIELRAUM_TAGE = 14;

    protected function anker(): string
    {
        return 'spendenvereinbarung';
    }

    protected function zustandsspalten(): array
    {
        return ['betrag', 'rhythmus', 'status', 'projekt_id'];
    }

    protected function bezeichnung(): string
    {
        return 'Dauerspende';
    }

    public function vereinbaren(int $partnerId, string $ab, string $betrag, string $rhythmus, ?int $projektId, ?string $kommentar = null): int
    {
        return $this->neu(['partner_id' => $partnerId], $ab, ['betrag' => $betrag, 'rhythmus' => $rhythmus, 'status' => 'aktiv', 'projekt_id' => $projektId], $kommentar);
    }

    /** @return list<\stdClass> gültige Dauerspenden mit name, letzte (letzter Eingang) und ausgeblieben */
    public function liste(string $heute): array
    {
        return array_values(array_map(function (\stdClass $v) use ($heute): \stdClass {
            $basis = CarbonImmutable::parse((string) ($v->letzte ?? $v->beginn));
            $naechste = $v->letzte === null ? $basis : $basis->addMonthsNoOverflow(self::MONATE[$v->rhythmus]);
            $v->ausgeblieben = $v->status === 'aktiv' && $naechste->addDays(self::SPIELRAUM_TAGE)->toDateString() < $heute;

            return $v;
        }, DB::select(
            'select v.id, v.partner_id, z.betrag::text as betrag, z.rhythmus, z.status, z.projekt_id, lower(z.gueltig)::text as ab,
                    (select min(lower(x.gueltig))::text from spendenvereinbarung_zustand x where x.spendenvereinbarung_id = v.id) as beginn,
                    (select max(s.datum)::text from spende s where s.spendenvereinbarung_id = v.id and s.storniert_am is null) as letzte,
                    '.Spenden::NAME.' as name
               from spendenvereinbarung v join spendenvereinbarung_zustand z on z.spendenvereinbarung_id = v.id and z.gueltig @> ?::date
              order by v.id', [$heute])));
    }

    public function ausgeblieben(string $heute): int
    {
        return count(array_filter($this->liste($heute), fn (\stdClass $v): bool => $v->ausgeblieben));
    }
}
