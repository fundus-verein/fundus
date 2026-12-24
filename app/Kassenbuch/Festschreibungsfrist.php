<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Festschreibungsfrist (Fachkonzept 10.8, I50): Eine Buchung muss spätestens am Ende des
 * Folgemonats festgeschrieben sein, damit die Aufzeichnungen zeitgerecht sind (GoBD). Wie viele
 * Folgemonate, sagt der Vereinsparameter kassenbuch.festschreibungsfrist_monate am Buchungsdatum
 * (Leitplanke 0 bis 1).
 *
 * Was darüber liegt, ist eine Warnung, keine Sperre: Festschreiben geht weiterhin, und die
 * Arbeitsliste „Festschreibung überfällig“ zeigt, was ansteht.
 */
final class Festschreibungsfrist
{
    /** @var array<string, string> Ablauf je Monat des Buchungsdatums, damit eine Liste nicht für jede Zeile neu fragt */
    private array $jeMonat = [];

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /** Letzter Tag, an dem die Buchung noch rechtzeitig festgeschrieben wird. */
    public function ablauf(string $buchungsdatum): string
    {
        $monat = substr($buchungsdatum, 0, 7);
        if (! isset($this->jeMonat[$monat])) {
            $monate = (int) $this->parameter->wert('kassenbuch.festschreibungsfrist_monate', $buchungsdatum);
            $this->jeMonat[$monat] = date('Y-m-t', (int) strtotime($monat.'-01 +'.$monate.' month'));
        }

        return $this->jeMonat[$monat];
    }

    public function istUeberfaellig(string $buchungsdatum, string $status, string $heute): bool
    {
        return $status === 'erfasst' && $this->ablauf($buchungsdatum) < $heute;
    }

    /**
     * Erfasste Buchungen, deren Frist vor heute abgelaufen ist, älteste zuerst.
     *
     * @return list<int>
     */
    public function ueberfaellig(string $heute): array
    {
        return array_values(DB::table('buchung')->where('status', 'erfasst')->orderBy('buchungsdatum')->orderBy('id')
            ->get(['id', 'buchungsdatum'])
            ->filter(fn (\stdClass $b): bool => $this->ablauf((string) $b->buchungsdatum) < $heute)
            ->map(fn (\stdClass $b): int => (int) $b->id)->all());
    }
}
