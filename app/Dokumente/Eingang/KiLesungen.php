<?php

declare(strict_types=1);

namespace App\Dokumente\Eingang;

use Illuminate\Support\Facades\DB;

/**
 * Was das Bildmodell im Eingang je Schriftstück gelesen hat, gemerkt in `ki_lesung` (Fachkonzept 11.9, E-43; 23.11.2026).
 *
 * Gefunden wird ein Schriftstück über seine erste Seite: Ein Teil des Eingangs gehört zu der Lesung, deren
 * Seitenbereich die erste Seite des Teils enthält. So passt es auch, wenn eine leere Seite am Anfang weggelassen
 * wurde oder ein Mensch die Teilung danach leicht verschoben hat.
 */
final class KiLesungen
{
    /** Nach so vielen Tagen löscht der Zeitplan die Lesungen (wie die Frist für Vorschläge im Eingang) */
    public const int AUFBEWAHREN_TAGE = 90;

    /**
     * Die Lesungen eines Eingangs speichern; eine frühere Lesung derselben Version wird ersetzt.
     *
     * @param  list<array{erste_seite: int, letzte_seite: int, dokumentklasse: ?string, titel: ?string, beleg: array<string, mixed>, aufnahme: array<string, mixed>}>  $schriftstuecke
     */
    public function speichern(int $versionId, array $schriftstuecke, string $verfahren): void
    {
        DB::transaction(function () use ($versionId, $schriftstuecke, $verfahren): void {
            DB::table('ki_lesung')->where('dokument_version_id', $versionId)->delete();
            foreach ($schriftstuecke as $s) {
                DB::table('ki_lesung')->insert([
                    'dokument_version_id' => $versionId,
                    'erste_seite' => $s['erste_seite'],
                    'letzte_seite' => $s['letzte_seite'],
                    'dokumentklasse' => $s['dokumentklasse'],
                    'titel' => $s['titel'],
                    'antwort' => json_encode(['beleg' => $s['beleg'], 'aufnahme' => $s['aufnahme']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'verfahren' => $verfahren,
                ]);
            }
        });
    }

    /**
     * Die Lesung zu einem Teil eines Eingangs.
     *
     * @return array{titel: ?string, dokumentklasse: ?string, beleg: array<string, mixed>, aufnahme: array<string, mixed>, verfahren: string}|null
     */
    public function zuSeite(int $versionId, int $seite): ?array
    {
        $zeile = DB::table('ki_lesung')->where('dokument_version_id', $versionId)
            ->where('erste_seite', '<=', $seite)->where('letzte_seite', '>=', $seite)->first();

        return $zeile instanceof \stdClass ? self::form($zeile) : null;
    }

    /**
     * Die Lesung zu einem abgelegten Dokument: als Teil eines Eingangs über dessen Seiten, sonst die eigene erste Seite.
     *
     * @return array{titel: ?string, dokumentklasse: ?string, beleg: array<string, mixed>, aufnahme: array<string, mixed>, verfahren: string}|null
     */
    public function zuVersion(int $versionId): ?array
    {
        $teil = DB::table('dokument_teil as t')->join('dokument_version as v', 'v.dokument_id', '=', 't.dokument_id')
            ->where('v.id', $versionId)->first(['t.quelle_version_id', 't.seiten']);
        if ($teil instanceof \stdClass) {
            $erste = (int) explode(',', trim((string) $teil->seiten, '{}'))[0];

            return $this->zuSeite((int) $teil->quelle_version_id, max(1, $erste));
        }

        return $this->zuSeite($versionId, 1);
    }

    /** Ältere Lesungen löschen (Zeitplan, täglich) */
    public function aufraeumen(): int
    {
        return DB::table('ki_lesung')->where('gelesen_am', '<', now()->subDays(self::AUFBEWAHREN_TAGE))->delete();
    }

    /** @return array{titel: ?string, dokumentklasse: ?string, beleg: array<string, mixed>, aufnahme: array<string, mixed>, verfahren: string} */
    private static function form(\stdClass $zeile): array
    {
        $antwort = json_decode((string) $zeile->antwort, true);
        $antwort = is_array($antwort) ? $antwort : [];

        return [
            'titel' => $zeile->titel,
            'dokumentklasse' => $zeile->dokumentklasse,
            'beleg' => is_array($antwort['beleg'] ?? null) ? $antwort['beleg'] : [],
            'aufnahme' => is_array($antwort['aufnahme'] ?? null) ? $antwort['aufnahme'] : [],
            'verfahren' => (string) $zeile->verfahren,
        ];
    }
}
