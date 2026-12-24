<?php

declare(strict_types=1);

namespace App\Ablage;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Import-Ordner (Fachkonzept 11.6, 18.5; 21.11.2026): Ein Ordner in der Nextcloud, in den man Dateien ohne
 * Ordnung legt, etwa Scans vom Handy oder vom Kopierer. Fundus holt sie alle fünf Minuten ab und legt sie wie eine
 * Anlage aus dem Postfach in den Posteingang (Status „neu“). Geschützte PDFs entsperrt der DMS-Kern, Stapel teilt
 * man wie beim Scan über „Stapel aufteilen“.
 *
 * Danach löscht Fundus die Datei im Import-Ordner; hier, und nur hier, darf das Ablagekonto löschen. Erst nach
 * dem Ablegen, damit nichts verloren geht. Eine Datei, die Fundus schon hat (gleiche Prüfsumme), wird nicht
 * doppelt abgelegt; eine, die sich nicht ablegen lässt (Word, ZIP, zu groß), bleibt liegen und wird gemeldet.
 */
final class Importordner
{
    /** Dateien je Lauf; der Rest kommt fünf Minuten später */
    private const int JE_LAUF = 100;

    public function __construct(
        private readonly Ablageziele $ziele,
        private readonly Dokumente $dokumente,
        private readonly Ablagelaeufe $laeufe,
    ) {}

    /** @return int abgelegte Dateien; -1, wenn kein Import-Ordner eingerichtet ist */
    public function abholen(): int
    {
        $treiber = $this->ziele->treiber(Ablageziele::IMPORT);
        if ($treiber === null) {
            return -1;
        }

        $beginn = now();
        try {
            $dateien = $treiber->auflisten();
        } catch (AblageNichtErreichbar $e) {
            $this->laeufe->eintragen(Ablageziele::IMPORT, $beginn, false, 0, $e->getMessage());

            return 0;
        }

        $abgelegt = 0;
        $bearbeitet = 0;
        $fehler = [];
        foreach (array_slice($this->neue($dateien), 0, self::JE_LAUF) as $datei) {
            try {
                if ($this->eine($treiber, $datei['pfad'])) {
                    $abgelegt++;
                }
                $bearbeitet++;
            } catch (AblageNichtErreichbar $e) {
                $this->laeufe->eintragen(Ablageziele::IMPORT, $beginn, false, $abgelegt, $e->getMessage());

                return $abgelegt;
            } catch (\Throwable $e) {
                report($e);
                $fehler[] = basename($datei['pfad']).': '.$e->getMessage();
            }
        }
        if ($bearbeitet > 0 || $fehler !== []) {
            $this->laeufe->eintragen(Ablageziele::IMPORT, $beginn, $fehler === [], $abgelegt, $fehler === [] ? null : implode(' · ', array_slice($fehler, 0, 5)));
        }

        return $abgelegt;
    }

    /** @return list<\stdClass> die letzten gesehenen Dateien für die Anzeige */
    public function zuletzt(int $anzahl = 20): array
    {
        return array_values(DB::select('select * from import_datei order by gefunden_am desc, id desc limit ?', [$anzahl]));
    }

    /**
     * Dateien ohne die, die schon einmal abgewiesen wurden und unverändert liegen (gleicher Name und gleiche Größe):
     * Sie sollen nicht alle fünf Minuten neu geholt werden. Versteckte Dateien (Nextcloud, macOS) zählen nicht.
     *
     * @param  list<array{pfad: string, groesse: int}>  $dateien
     * @return list<array{pfad: string, groesse: int}>
     */
    private function neue(array $dateien): array
    {
        $abgewiesen = DB::table('import_datei')->where('ergebnis', 'abgewiesen')->get(['dateiname', 'groesse'])
            ->map(fn (\stdClass $z): string => $z->dateiname."\0".$z->groesse)->flip()->all();

        return array_values(array_filter($dateien, fn (array $d): bool => ! str_starts_with(basename($d['pfad']), '.')
            && ! isset($abgewiesen[$d['pfad']."\0".$d['groesse']])));
    }

    /** @return bool ob ein neues Dokument entstand */
    private function eine(Ablagetreiber $treiber, string $pfad): bool
    {
        $lokal = tempnam(sys_get_temp_dir(), 'fundus-import-');
        if ($lokal === false) {
            throw new \RuntimeException('Kein Platz für eine Zwischendatei.');
        }
        chmod($lokal, 0600);   // kann personenbezogene Daten enthalten
        try {
            $treiber->holen($pfad, $lokal);
            $sha256 = (string) hash_file('sha256', $lokal);
            $groesse = (int) filesize($lokal);

            // Schon da? Dann nicht doppelt ablegen, aber aus dem Ordner nehmen
            if (DB::table('dokument_version')->where('sha256', $sha256)->exists()) {
                $this->eintragen($pfad, $sha256, $groesse, 'doppelt', null, 'Diese Datei liegt schon in Fundus.');
                $treiber->loeschen($pfad);

                return false;
            }

            try {
                $dokumentId = Kontext::vorrang(
                    Aenderungsart::Ersterfassung, Quelle::System, 'Datei aus dem Import-Ordner übernehmen', 'import:'.$sha256,
                    fn (): int => DB::transaction(function () use ($lokal, $pfad, $sha256, $groesse): int {
                        Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Datei aus dem Import-Ordner übernehmen', 'import:'.$sha256);
                        $id = $this->dokumente->ablegen($lokal, basename($pfad), mb_substr('Import: '.basename($pfad), 0, 200),
                            Eingangsweg::Importordner, now()->toDateString(), quelle: Quelle::System);
                        $this->eintragen($pfad, $sha256, $groesse, 'übernommen', $id, null);

                        return $id;
                    }),
                );
            } catch (\DomainException $e) {
                // Typ nicht erlaubt oder zu groß: liegen lassen, melden, nicht wieder holen
                $this->eintragen($pfad, $sha256, $groesse, 'abgewiesen', null, $e->getMessage());

                return false;
            }

            // Erst nach dem Commit löschen: Scheitert das, liegt die Datei beim nächsten Mal als „doppelt“ da
            $treiber->loeschen($pfad);

            return $dokumentId > 0;
        } finally {
            @unlink($lokal);
        }
    }

    private function eintragen(string $pfad, string $sha256, int $groesse, string $ergebnis, ?int $dokumentId, ?string $grund): void
    {
        DB::table('import_datei')->insert([
            'dateiname' => mb_substr($pfad, 0, 500), 'sha256' => $sha256, 'groesse' => $groesse, 'gefunden_am' => now(),
            'ergebnis' => $ergebnis, 'dokument_id' => $dokumentId, 'grund' => $grund === null ? null : mb_substr($grund, 0, 500),
        ]);
    }
}
