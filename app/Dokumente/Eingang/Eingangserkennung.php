<?php

declare(strict_types=1);

namespace App\Dokumente\Eingang;

use App\Dokumente\Stapel\Stapelanalyse;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Jeden neuen Eingang im Hintergrund lesen, damit „Eingang bearbeiten“ beim Öffnen schon Seiten, Teile und Arten zeigt
 * (Fachkonzept 11.7, 11.9; 21.11.2026).
 *
 * Dran ist die neueste Version eines Dokuments, das noch keine Art hat (Status „neu“), als PDF, Bild oder XML vorliegt,
 * nicht verschlüsselt ist, nicht selbst aus einem Stapel stammt und höchstens 90 Tage alt ist. Gelesen wird mit
 * {@see Stapelanalyse}; das Sprachmodell fragt sie nur, wenn es eingeschaltet ist (dokumente.ki_eingang).
 *
 * Fällt ein Dienst aus, steht der Lauf auf „fehler“ und wird später wiederholt (10 Minuten, dann doppelt so lange).
 * Ab dem dritten Versuch liest Fundus ohne Sprachmodell, damit ein ausgefallenes Modell den Eingang nicht aufhält.
 */
final class Eingangserkennung
{
    public const int HOECHSTZAHL_VERSUCHE = 5;

    /** Ab diesem Versuch ohne Sprachmodell */
    public const int OHNE_KI_AB_VERSUCH = 3;

    private const int HOECHSTENS_TAGE_ALT = 90;

    public function __construct(private readonly Stapelanalyse $analyse) {}

    /** @return list<int> Dokumentversionen, die jetzt dran sind */
    public function faellige(int $anzahl = 5): array
    {
        $ids = DB::table('dokument as d')
            ->join('dokument_version as v', 'v.dokument_id', '=', 'd.id')
            ->where('d.status', 'neu')->whereNull('d.dokumentklasse')
            ->whereIn('v.mime', Stapelanalyse::LESBAR)
            ->where('d.eingangsdatum', '>=', now()->subDays(self::HOECHSTENS_TAGE_ALT)->toDateString())
            ->whereRaw('v.nummer = (select max(nummer) from dokument_version where dokument_id = d.id)')
            // Eine Analyse ohne fertig_am hat nur die Seiten (Maske geöffnet, Lauf abgebrochen): dann noch lesen
            ->whereNotExists(fn ($query) => $query->from('stapelanalyse as a')->whereColumn('a.dokument_version_id', 'v.id')->whereNotNull('a.fertig_am'))
            ->whereNotExists(fn ($query) => $query->from('dokument_pdfschutz as s')->whereColumn('s.dokument_version_id', 'v.id'))
            ->whereNotExists(fn ($query) => $query->from('dokument_teil as t')->whereColumn('t.dokument_id', 'd.id'))
            ->where(fn ($query) => $query->whereNotExists(fn ($e) => $e->from('eingangserkennung as e')->whereColumn('e.dokument_version_id', 'v.id'))
                ->orWhereExists(fn ($e) => $e->from('eingangserkennung as e')->whereColumn('e.dokument_version_id', 'v.id')
                    ->where('e.status', '<>', 'fertig')->where('e.naechster_versuch', '<=', now())->where('e.versuche', '<', self::HOECHSTZAHL_VERSUCHE)))
            ->orderBy('v.id')->limit($anzahl)->pluck('v.id')->all();

        return array_values(array_map(intval(...), $ids));
    }

    /** @return int Zahl der gelesenen Eingänge */
    public function abarbeiten(int $anzahl = 5): int
    {
        $faellig = $this->faellige($anzahl);
        // Jeder Lauf als KI-Auftrag, damit die Dokumentliste „läuft“ zeigt (23.11.2026)
        $auftraege = app(KiAuftraege::class);
        $auftraege->aufraeumen();
        foreach ($faellig as $versionId) {
            $auftraege->zeitplan($versionId, fn (?int $auftrag) => $this->erkennen($versionId, auftrag: $auftrag));
        }

        return count($faellig);
    }

    /**
     * @param  bool  $mitKi  true: mit Sprachmodell auch nach drei Fehlversuchen („Mit KI auslesen“, App\Dokumente\Eingang\KiAuslesen)
     * @param  int|null  $auftrag  KI-Auftrag, an den das Lesen seinen Fortschritt meldet (Seite x von y, 26.11.2026)
     */
    public function erkennen(int $versionId, bool $mitKi = false, ?int $auftrag = null): void
    {
        $versuch = $this->beginnen($versionId);
        $start = hrtime(true);
        try {
            $this->analyse->analysieren($versionId, $mitKi || $versuch < self::OHNE_KI_AB_VERSUCH,
                $auftrag === null ? null : app(KiAuftraege::class)->melder($auftrag));
            $this->schreiben($versionId, [
                'status' => 'fertig',
                'verfahren' => (string) DB::table('stapelanalyse')->where('dokument_version_id', $versionId)->value('verfahren'),
                'fehler' => null,
                'naechster_versuch' => null,
                'dauer_ms' => intdiv(hrtime(true) - $start, 1_000_000),
            ]);
        } catch (\RuntimeException|\DomainException $e) {
            // Hat inzwischen jemand „Jetzt ohne KI lesen“ gewählt, gilt dessen Lesung; der Hintergrund ist dann fertig
            $vorhanden = DB::table('stapelanalyse')->where('dokument_version_id', $versionId)->whereNotNull('fertig_am')->value('verfahren');
            if ($vorhanden !== null) {
                $this->schreiben($versionId, [
                    'status' => 'fertig', 'verfahren' => (string) $vorhanden, 'fehler' => null, 'naechster_versuch' => null,
                    'dauer_ms' => intdiv(hrtime(true) - $start, 1_000_000),
                ]);

                return;
            }
            Log::warning('Eingang (Dokumentversion '.$versionId.') nicht lesbar: '.$e->getMessage());
            $this->schreiben($versionId, [
                'status' => 'fehler',
                'fehler' => mb_substr($e->getMessage(), 0, 500),
                // Eine nicht lesbare Datei (DomainException) wird nicht wiederholt
                'naechster_versuch' => $e instanceof \DomainException ? null : now()->addMinutes(10 * 2 ** max(0, $versuch - 1))->toIso8601String(),
                'dauer_ms' => intdiv(hrtime(true) - $start, 1_000_000),
            ]);
        }
    }

    /**
     * Stand eines Eingangs für die Eingangsmaske.
     *
     * @return array{status: string, fehler: ?string, verfahren: ?string}|null null: noch nicht angefangen
     */
    public function stand(int $versionId): ?array
    {
        $zeile = DB::table('eingangserkennung')->where('dokument_version_id', $versionId)->first(['status', 'fehler', 'verfahren']);

        return $zeile instanceof \stdClass
            ? ['status' => (string) $zeile->status, 'fehler' => $zeile->fehler, 'verfahren' => $zeile->verfahren]
            : null;
    }

    /** @return int die Nummer dieses Versuchs */
    private function beginnen(int $versionId): int
    {
        return DB::transaction(function () use ($versionId): int {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::System, 'Eingang lesen');
            $vorhanden = DB::table('eingangserkennung')->where('dokument_version_id', $versionId)->lockForUpdate()->value('versuche');
            // Bricht der Lauf hart ab (Speicher, Neustart), holt ihn der Zeitplan nach 30 Minuten wieder
            $werte = ['status' => 'in_arbeit', 'naechster_versuch' => now()->addMinutes(30)->toIso8601String()];
            if ($vorhanden === null) {
                DB::table('eingangserkennung')->insert($werte + ['dokument_version_id' => $versionId]);

                return 1;
            }
            $versuch = min(10, (int) $vorhanden + 1);
            DB::table('eingangserkennung')->where('dokument_version_id', $versionId)->update($werte + ['versuche' => $versuch, 'fehler' => null]);

            return $versuch;
        });
    }

    /** @param  array<string, mixed>  $werte */
    private function schreiben(int $versionId, array $werte): void
    {
        DB::transaction(function () use ($versionId, $werte): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::System, 'Eingang lesen');
            DB::table('eingangserkennung')->where('dokument_version_id', $versionId)->update($werte);
        });
    }
}
