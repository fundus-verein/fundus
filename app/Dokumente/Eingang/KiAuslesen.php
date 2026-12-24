<?php

declare(strict_types=1);

namespace App\Dokumente\Eingang;

use App\Dokumente\Stapel\Stapelanalyse;
use App\Dokumente\Stapel\Stapelteilung;
use App\Jobs\DokumentMitKiLesen;
use App\Kassenbuch\Erkennung\Belegerkennung;
use App\Mitglieder\Aufnahmevorschlaege;
use Illuminate\Support\Facades\DB;

/**
 * „Mit KI auslesen“ auf Knopfdruck (Fachkonzept 11.9; 23.11.2026, Entscheidung „automatisch plus Knopf“).
 *
 * Neue Eingänge liest der Zeitplan ohnehin (Eingangserkennung, Belegerkennung, Aufnahmevorschläge). Der Knopf ist für
 * das, was dabei liegen blieb: ältere Dokumente (der Zeitplan nimmt nur die letzten 90 Tage), Eingänge, deren Lesen
 * scheiterte oder nach drei Fehlversuchen ohne Sprachmodell lief, und Dokumente, die vor dem Einschalten der KI kamen.
 *
 * Was gelesen wird, hängt vom Dokument ab:
 *   - im Eingang (keine Klasse), noch nicht gelesen: die ganze Eingangserkennung (Teilung, Klasse, danach Belegfelder);
 *   - im Eingang, schon gelesen und nicht übernommen: die Belegfelder jedes Teils mit Belegklasse neu;
 *   - Rechnung, E-Rechnung, Quittung ohne Beleg: die Belegfelder neu;
 *   - Beitrittserklärung ohne Partner: der Aufnahmevorschlag neu.
 * Der Knopf liest immer neu, auch wenn das Bildmodell im Eingang schon gelesen hat (E-43): Wer ihn drückt, will eine
 * frische Lesung, etwa nachdem ein Mensch die Teilung geändert hat.
 * Alles andere gibt nichts zu lesen und wird übersprungen. Ein schon übernommener Vorschlag bleibt, wie er ist (die
 * Datenbank lässt ihn nicht mehr ändern). Gelesen wird im Hintergrund (Warteschlange), weil ein Sprachmodell auf der
 * CPU je Dokument eine Minute und mehr braucht. Der Vorschlag ändert nichts, bevor ein Mensch speichert (I35).
 */
final class KiAuslesen
{
    public const string EINGANG = 'eingang';

    public const string TEILE = 'teile';

    public const string BELEG = 'beleg';

    public const string AUFNAHME = 'aufnahme';

    public function __construct(
        private readonly Eingangserkennung $eingang,
        private readonly Stapelanalyse $analyse,
        private readonly Stapelteilung $teilung,
        private readonly Belegerkennung $belege,
        private readonly Aufnahmevorschlaege $aufnahme,
        private readonly KiAuftraege $auftraege,
    ) {}

    /** Grob, ohne Abfrage: Kann es bei einem Dokument dieser Klasse etwas zu lesen geben? (für die Zeilenaktion) */
    public static function kommtInFrage(?string $dokumentklasse): bool
    {
        return $dokumentklasse === null || in_array($dokumentklasse, [...Belegerkennung::DOKUMENTKLASSEN, Aufnahmevorschlaege::DOKUMENTKLASSE], true);
    }

    /** Ist überhaupt ein Sprachmodell eingeschaltet (Eingang oder Aufnahme)? Sonst ist der Knopf ausgegraut. */
    public function bereit(): bool
    {
        $heute = now()->toDateString();

        return $this->analyse->kiBereit() || $this->aufnahme->bereit($heute);
    }

    /**
     * Was es an diesem Dokument zu lesen gibt, oder null.
     *
     * @return self::EINGANG|self::TEILE|self::BELEG|self::AUFNAHME|null
     */
    public function was(int $dokumentId): ?string
    {
        $dokument = DB::table('dokument')->where('id', $dokumentId)->first(['dokumentklasse']);
        $version = $this->letzteVersion($dokumentId);
        if (! $dokument instanceof \stdClass || $version === null || ! in_array($version->mime, Stapelanalyse::LESBAR, true)
            || DB::table('dokument_pdfschutz')->where('dokument_version_id', $version->id)->exists()) {
            return null;
        }
        $heute = now()->toDateString();

        if ($dokument->dokumentklasse === null) {
            $analyse = DB::table('stapelanalyse')->where('dokument_version_id', $version->id)->first(['uebernommen_am']);
            if (! $analyse instanceof \stdClass) {
                return $this->analyse->kiBereit() ? self::EINGANG : null;
            }

            return $analyse->uebernommen_am === null && $this->belege->kiBereit($heute) && $this->belegteile((int) $version->id) !== []
                ? self::TEILE : null;
        }
        if (in_array($dokument->dokumentklasse, Belegerkennung::DOKUMENTKLASSEN, true)) {
            return $this->belege->kiBereit($heute) && ! DB::table('beleg')->where('dokument_id', $dokumentId)->exists()
                && $this->belegOffen($dokumentId) ? self::BELEG : null;
        }
        if ($dokument->dokumentklasse === Aufnahmevorschlaege::DOKUMENTKLASSE) {
            return $this->aufnahme->bereit($heute) && ! DB::table('dokument_bezug')->where('dokument_id', $dokumentId)->exists()
                && ! DB::table('ki_vorschlag')->where('art', Aufnahmevorschlaege::ART)->where('dokument_version_id', $version->id)->whereNotNull('ergebnis')->exists()
                ? self::AUFNAHME : null;
        }

        return null;
    }

    /**
     * Die Dokumente zum Lesen in die Warteschlange stellen.
     *
     * @param  list<int>  $dokumentIds
     * @return array{angefordert: int, uebersprungen: int}
     */
    public function anfordern(array $dokumentIds): array
    {
        $angefordert = 0;
        foreach (array_unique($dokumentIds) as $id) {
            if ($this->was($id) !== null) {
                // Erst den Auftrag eintragen, damit die Liste sofort „wartet“ zeigt (23.11.2026)
                DokumentMitKiLesen::dispatch($id, $this->auftraege->anfordern($id));
                $angefordert++;
            }
        }

        return ['angefordert' => $angefordert, 'uebersprungen' => count(array_unique($dokumentIds)) - $angefordert];
    }

    /**
     * Im Hintergrund: das Dokument lesen (DokumentMitKiLesen). Was inzwischen nichts mehr zu lesen hat, bleibt liegen.
     *
     * @param  int|null  $auftrag  der KI-Auftrag, an den das Lesen eines Eingangs seinen Fortschritt meldet
     * @return self::EINGANG|self::TEILE|self::BELEG|self::AUFNAHME|null was gelesen wurde, null: nichts
     */
    public function lesen(int $dokumentId, ?int $auftrag = null): ?string
    {
        $version = $this->letzteVersion($dokumentId);
        $was = $version === null ? null : $this->was($dokumentId);
        if ($version === null || $was === null) {
            return null;
        }
        match ($was) {
            self::EINGANG => $this->eingang->erkennen((int) $version->id, mitKi: true, auftrag: $auftrag),
            self::TEILE => array_map(fn (array $seiten) => $this->belege->erstellen((int) $version->id, $seiten, frisch: true), $this->belegteile((int) $version->id)),
            self::BELEG => $this->belegLesen($dokumentId, (int) $version->id),
            self::AUFNAHME => $this->aufnahme->erstellen((int) $version->id, frisch: true),
        };

        return $was;
    }

    private function belegLesen(int $dokumentId, int $versionId): void
    {
        // Ein Teil eines Stapels hat seinen Vorschlag an den Seiten des Stapels (wie Belegerkennung::zumDokument)
        $teil = DB::table('dokument_teil')->where('dokument_id', $dokumentId)->first(['quelle_version_id', 'seiten']);
        if ($teil instanceof \stdClass) {
            $this->belege->erstellen((int) $teil->quelle_version_id, self::seitenliste((string) $teil->seiten), frisch: true);

            return;
        }
        $this->belege->erstellen($versionId, frisch: true);
    }

    /** Hat der Vorschlag zum Beleg noch kein Ergebnis (sonst lässt die Datenbank ihn nicht mehr ändern)? */
    private function belegOffen(int $dokumentId): bool
    {
        $vorschlag = $this->belege->zumDokument($dokumentId);

        return $vorschlag === null || ! DB::table('ki_vorschlag')->where('art', Belegerkennung::ART)->where('id', $vorschlag['id'])->whereNotNull('ergebnis')->exists();
    }

    /**
     * Seiten der Teile eines gelesenen Eingangs, die eine Belegklasse haben und deren Vorschlag noch offen ist.
     *
     * @return list<list<int>>
     */
    private function belegteile(int $versionId): array
    {
        $teile = [];
        foreach ($this->teilung->teile($versionId) as $teil) {
            if (! in_array($teil->dokumentklasse, Belegerkennung::DOKUMENTKLASSEN, true)) {
                continue;
            }
            $fertig = DB::table('ki_vorschlag')->where('art', Belegerkennung::ART)->where('dokument_version_id', $versionId)
                ->whereRaw('seiten = ?::integer[]', ['{'.implode(',', $teil->seiten).'}'])->whereNotNull('ergebnis')->exists();
            if (! $fertig) {
                $teile[] = $teil->seiten;
            }
        }

        return $teile;
    }

    private function letzteVersion(int $dokumentId): ?\stdClass
    {
        $version = DB::table('dokument_version')->where('dokument_id', $dokumentId)->orderByDesc('nummer')->first(['id', 'mime']);

        return $version instanceof \stdClass ? $version : null;
    }

    /** @return list<int> aus „{1,2,3}“ */
    private static function seitenliste(string $seiten): array
    {
        return array_values(array_map(intval(...), array_filter(explode(',', trim($seiten, '{}')), fn (string $s): bool => $s !== '')));
    }
}
