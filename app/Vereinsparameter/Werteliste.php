<?php

declare(strict_types=1);

namespace App\Vereinsparameter;

use App\Support\Anzeige;
use App\Support\Suche\Suchmuster;
use Illuminate\Support\Facades\DB;

/**
 * Die Vereinsparameter mit ihrem Stand von heute, in der Ordnung von Themen (Thema, Gruppe, Reihenfolge). Grundlage der
 * Einrichtung, der Seite „Texte“ und des Zahnrads auf den Fachseiten.
 *
 * @phpstan-type Zeile array{schluessel: string, bereich: string, gruppe: string, pfad: string, bezeichnung: string, erklaerung: string, werttyp: string, leitplanken: array<string, mixed>, grundlage_erforderlich: string, finanziell: bool, pflicht: bool, wert_roh: mixed, wert: string, ab: ?string, herkunft: string, eigener: bool, vorgabe_leer: bool, abweichend: bool, fehlt: bool, geplant: ?string, antrag_id: ?int, antrag_von: ?int, antrag_grundlage: ?string, antrag: ?string}
 */
final class Werteliste
{
    /**
     * Eine Zeile je Parameter, Schlüssel = Parameterschlüssel.
     *
     * @param  list<string>|null  $gruppen  null: alle
     * @param  list<string>|null  $schluessel  nur diese Parameter
     * @return array<string, Zeile>
     */
    public function zeilen(?string $suche = null, ?string $bereich = null, ?array $gruppen = null, ?array $schluessel = null): array
    {
        $json = fn (?array $liste): ?string => $liste === null ? null : json_encode(array_values($liste), JSON_THROW_ON_ERROR);
        // Suchsprache (V14) über Bezeichnung, Erklärung und Schlüssel
        [$suchSql, $suchWerte] = Suchmuster::aus($suche)?->sql(['d.bezeichnung', 'd.erklaerung', 'd.schluessel']) ?? ['true', []];
        $werte = DB::select(
            "select d.schluessel, d.bereich, d.gruppe, d.reihenfolge, d.bezeichnung, d.erklaerung, d.werttyp, d.leitplanken::text as leitplanken,
                    d.vorgabe::text as vorgabe, d.grundlage_erforderlich, d.finanziell, d.pflicht,
                    w.wert::text as wert, lower(w.gueltig)::text as ab, w.herkunft, w.wert is distinct from d.vorgabe as anders,
                    (select row_to_json(k)::text from (select z.wert, lower(z.gueltig) as ab from parameter_wert z
                      where z.schluessel = d.schluessel and lower(z.gueltig) > current_date
                      order by lower(z.gueltig) limit 1) k) as geplant,
                    a.id as antrag_id, a.wert::text as antrag_wert, a.ab::text as antrag_ab, a.beantragt_von as antrag_von,
                    a.grundlage as antrag_grundlage
               from parameter_definition d
               left join parameter_wert w on w.schluessel = d.schluessel and w.gueltig @> current_date
               left join parameter_aenderung a on a.schluessel = d.schluessel and a.status = 'beantragt'
              where (?::text is null or d.bereich = ?)
                and (?::jsonb is null or d.gruppe in (select jsonb_array_elements_text(?::jsonb)))
                and (?::jsonb is null or d.schluessel in (select jsonb_array_elements_text(?::jsonb)))
                and {$suchSql}",
            [$bereich, $bereich, $json($gruppen), $json($gruppen), $json($schluessel), $json($schluessel), ...$suchWerte],
        );
        usort($werte, fn (\stdClass $a, \stdClass $b): int => [Themen::rang($a->gruppe), $a->reihenfolge, $a->bezeichnung] <=> [Themen::rang($b->gruppe), $b->reihenfolge, $b->bezeichnung]);

        $zeilen = [];
        foreach ($werte as $p) {
            $typ = Werttyp::from($p->werttyp);
            $roh = $p->wert ?? $p->vorgabe;
            $wert = $roh === null ? null : json_decode($roh, true, flags: JSON_THROW_ON_ERROR);
            $geplant = $p->geplant === null ? null : json_decode($p->geplant, true, flags: JSON_THROW_ON_ERROR);
            $leer = $wert === null || (is_string($wert) && trim($wert) === '');
            $zeilen[$p->schluessel] = [
                'schluessel' => $p->schluessel,
                'bereich' => $p->bereich,
                'gruppe' => $p->gruppe,
                'pfad' => Themen::pfad($p->gruppe),
                'bezeichnung' => $p->bezeichnung,
                'erklaerung' => $p->erklaerung,
                'werttyp' => $p->werttyp,
                'leitplanken' => json_decode($p->leitplanken, true, flags: JSON_THROW_ON_ERROR),
                'grundlage_erforderlich' => $p->grundlage_erforderlich,
                'finanziell' => (bool) $p->finanziell,
                'pflicht' => (bool) $p->pflicht,
                'wert_roh' => $wert,
                'wert' => $typ->anzeigen($wert),
                'ab' => $p->ab,
                'herkunft' => $p->wert === null ? 'Plattform-Vorgabe' : $p->herkunft,
                'eigener' => $p->wert !== null,
                'vorgabe_leer' => $p->vorgabe === null || in_array(trim((string) $p->vorgabe), ['null', '""'], true),
                'abweichend' => $p->wert !== null && (bool) $p->anders,
                'fehlt' => (bool) $p->pflicht && $leer,
                'geplant' => $geplant === null ? null
                    : 'ab '.Anzeige::datum($geplant['ab']).': '.$typ->anzeigen($geplant['wert']),
                'antrag_id' => $p->antrag_id === null ? null : (int) $p->antrag_id,
                'antrag_von' => $p->antrag_von === null ? null : (int) $p->antrag_von,
                'antrag_grundlage' => $p->antrag_grundlage,
                'antrag' => $p->antrag_id === null ? null
                    : $typ->anzeigen(json_decode($p->antrag_wert, true, flags: JSON_THROW_ON_ERROR)).' ab '.Anzeige::datum($p->antrag_ab),
            ];
        }

        return $zeilen;
    }

    /** @return Zeile|null */
    public function zeile(string $schluessel): ?array
    {
        return $this->zeilen(schluessel: [$schluessel])[$schluessel] ?? null;
    }
}
