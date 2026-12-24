<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Kassenbuch\Betrag;
use App\Vereinsparameter\Vereinsparameter;
use App\Vereinsparameter\Werttyp;
use Illuminate\Support\Facades\DB;

/**
 * Was der Beitragslauf für eine Beitragsart und ein Beitragsjahr zeigt (Fachkonzept 7.4): vor dem Lauf die
 * gerechnete Vorschau, danach die gespeicherte Momentaufnahme mit denselben Gruppen und Summen.
 *
 * Die Seite „Beitragslauf“ zeigt beides gleich an; der Unterschied (gerechnet oder gespeichert) steckt nur hier.
 *
 * @phpstan-import-type Position from Beitragslauf
 * @phpstan-import-type Vorschau from Beitragslauf
 *
 * @phpstan-type Stand array{von: string, bis: string, lauf: \stdClass|null, positionen: list<Position>,
 *     gruppen: array<string, array{anzahl: int, forderungen: int, summe: string}>, anzahl: int, anzahl_forderungen: int, summe: string}
 */
final class Beitragslaufstand
{
    /** Vereinsparameter, mit denen der Lauf rechnet (Beitragslauf::vorschau), in der Reihenfolge der Anzeige */
    public const array PARAMETER = ['verein.geschaeftsjahr_beginn', 'beitrag.modell', 'beitrag.rhythmen', 'beitrag.anteilig_bei_eintritt', 'beitrag.faelligkeit_monate'];

    public function __construct(
        private readonly Beitragslauf $lauf,
        private readonly Vereinsparameter $parameter,
    ) {}

    /**
     * Womit der Lauf rechnet, zu Beginn des Beitragsjahres ($von): die Vereinsparameter und der Beitragssatz je
     * beitragspflichtiger Mitgliedsart. Was fehlt, ist markiert; der Lauf hätte dann Problemfälle.
     *
     * @return array{parameter: list<array{schluessel: string, bezeichnung: string, wert: string, fehlt: bool}>,
     *     saetze: list<array{mitgliedsart_id: int, bezeichnung: string, mindestbetrag: string|null}>}
     */
    public function grundlagen(int $beitragsartId, string $von): array
    {
        $parameter = [];
        foreach (DB::table('parameter_definition')->whereIn('schluessel', self::PARAMETER)->get(['schluessel', 'bezeichnung', 'werttyp']) as $d) {
            $wert = $this->parameter->wert((string) $d->schluessel, $von);
            $parameter[array_search($d->schluessel, self::PARAMETER, true)] = [
                'schluessel' => (string) $d->schluessel,
                'bezeichnung' => (string) $d->bezeichnung,
                'wert' => Werttyp::from((string) $d->werttyp)->anzeigen($wert),
                'fehlt' => $wert === null,
            ];
        }
        ksort($parameter);

        $saetze = [];
        foreach (DB::select(
            'select ma.mitgliedsart_id, ma.bezeichnung, bs.mindestbetrag::text as mindestbetrag
               from mitgliedsart_zustand ma
               left join beitragssatz bs on bs.mitgliedsart_id = ma.mitgliedsart_id and bs.beitragsart_id = ? and bs.gueltig @> ?::date
              where ma.gueltig @> ?::date and ma.beitragspflichtig
              order by ma.bezeichnung', [$beitragsartId, $von, $von]) as $s) {
            $saetze[] = ['mitgliedsart_id' => (int) $s->mitgliedsart_id, 'bezeichnung' => (string) $s->bezeichnung,
                'mindestbetrag' => $s->mindestbetrag === null ? null : (string) $s->mindestbetrag];
        }

        return ['parameter' => array_values($parameter), 'saetze' => $saetze];
    }

    /**
     * Ohne Beitragsart ein leerer Stand; vorschau ist nur gesetzt, solange der Lauf nicht ausgeführt ist.
     *
     * @return array{stand: Stand, vorschau: Vorschau|null}
     */
    public function ermitteln(?int $beitragsartId, int $jahr): array
    {
        [$von, $bis] = $this->lauf->zeitraum($jahr);
        if ($beitragsartId === null) {
            $leer = ['anzahl' => 0, 'forderungen' => 0, 'summe' => '0.00'];

            return ['vorschau' => null, 'stand' => ['von' => $von->toDateString(), 'bis' => $bis->toDateString(), 'lauf' => null, 'positionen' => [],
                'gruppen' => array_map(fn (): array => $leer, Beitragslauf::GRUPPEN), 'anzahl' => 0, 'anzahl_forderungen' => 0, 'summe' => '0.00']];
        }

        $laufId = $this->lauf->ausgefuehrt($beitragsartId, $jahr);
        if ($laufId === null) {
            $v = $this->lauf->vorschau($beitragsartId, $jahr);

            return ['vorschau' => $v, 'stand' => [...$v, 'lauf' => null]];
        }

        $lauf = collect($this->lauf->laeufe())->firstWhere('id', $laufId);
        $positionen = $this->lauf->momentaufnahme($laufId);
        $gruppen = [];
        foreach (Beitragslauf::GRUPPEN as $schluessel => $_) {
            $teil = array_values(array_filter($positionen, fn (array $p): bool => $p['gruppe'] === $schluessel));
            $plaene = array_merge(...array_column($teil, 'forderungen'));
            $gruppen[$schluessel] = ['anzahl' => count($teil), 'forderungen' => count($plaene),
                'summe' => Betrag::euro(array_sum(array_map(fn (array $f): int => Betrag::cent($f['betrag']), $plaene)))];
        }

        return ['vorschau' => null, 'stand' => [
            'von' => $von->toDateString(), 'bis' => $bis->toDateString(), 'lauf' => $lauf, 'positionen' => $positionen, 'gruppen' => $gruppen,
            'anzahl' => (int) $lauf?->anzahl_mitgliedschaften, 'anzahl_forderungen' => (int) $lauf?->anzahl_forderungen, 'summe' => (string) $lauf?->summe,
        ]];
    }
}
