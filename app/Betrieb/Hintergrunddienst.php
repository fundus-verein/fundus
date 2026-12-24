<?php

declare(strict_types=1);

namespace App\Betrieb;

use App\Dokumente\Erkennung\KiDienststand;
use Illuminate\Support\Carbon;

/**
 * Läuft der Dienst „hintergrund“ (Zeitplan und Warteschlange, compose.yaml)? Anlass (7.12.2026): Auf der
 * Hauptinstallation stand der Container, und Mails im Ausgang blieben unbemerkt liegen. Die Verwaltung zeigt darum
 * einen roten Streifen, aber nur, wenn der Dienst sich nicht meldet (Betriebshinweise, Fachkonzept 18.2).
 *
 * Bewusst ohne Datenbank und ohne Docker-Zugriff (7.12.2026): Anwendung
 * und Hintergrund teilen sich das Volume „speicher“ (storage/app). Der Hintergrund berührt dort kleine Dateien, die
 * Anwendung liest nur deren Änderungszeit. Die Dateien wachsen nie und gehören nicht in die Sicherung.
 *
 *   - hintergrund.json: schreibt der Zeitplan jede Minute, mit dem, was der Hintergrund von der KI-Wahl sieht
 *     (eigene Umgebung im eigenen Container, KiDienststand, E-42).
 *   - warteschlange-<queue>.lebt: berührt jeder Arbeiter (queue:work) vor jedem Griff in die Warteschlange (Ereignis
 *     Looping, im Leerlauf alle 1–3 Sekunden), höchstens einmal je Minute. So braucht es keinen eigenen Prüfauftrag.
 */
final class Hintergrunddienst
{
    /** Der Zeitplan meldet sich jede Minute; nach fünf stillen Minuten steht er */
    public const int ZEITPLAN_STILL_NACH_MINUTEN = 5;

    /**
     * Ein Arbeiter meldet sich nur zwischen zwei Aufträgen. Der längste Auftrag darf 15 Minuten laufen (timeout 900 s,
     * etwa DokumentMitKiLesen); erst danach gilt die Warteschlange als stehend.
     */
    public const int WARTESCHLANGE_STILL_NACH_MINUTEN = 20;

    /** Die Arbeiter, die docker/frankenphp/hintergrund.sh startet (Wert von --queue) */
    public const array ARBEITER = ['eilig', 'eilig,default'];

    /** Ein Arbeiter läuft im Leerlauf alle 1–3 Sekunden eine Runde; berührt wird höchstens so oft */
    private const int ARBEITER_MELDET_ALLE_SEKUNDEN = 60;

    /** @var array<string, int> zuletzt berührt je Datei, nur im laufenden Prozess */
    private static array $zuletzt = [];

    public static function ordner(): string
    {
        return storage_path('app/betrieb');
    }

    public static function zeitplanDatei(): string
    {
        return self::ordner().'/hintergrund.json';
    }

    public static function arbeiterDatei(string $queue): string
    {
        return self::ordner().'/warteschlange-'.trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($queue)), '-').'.lebt';
    }

    /** Zeitplan (routes/console.php, jede Minute): Lebenszeichen und was der Hintergrund von der KI sieht */
    public function zeitplanMelden(): void
    {
        $inhalt = json_encode(['ki' => app(KiDienststand::class)->sichtDiesesContainers()], JSON_THROW_ON_ERROR);
        self::ordnerAnlegen();
        // Erst in eine Nebendatei, dann umbenennen: Die Anwendung liest nie eine halb geschriebene Datei
        $neu = self::zeitplanDatei().'.neu';
        file_put_contents($neu, $inhalt);
        rename($neu, self::zeitplanDatei());
    }

    /**
     * Ereignis Looping des Arbeiters (AppServiceProvider). Darf den Arbeiter nie aufhalten: Fehler
     * beim Schreiben bleiben still, der Streifen zeigt sie dann ohnehin.
     */
    public static function arbeiterMelden(string $queue): void
    {
        $datei = self::arbeiterDatei($queue);
        $jetzt = time();
        if ((self::$zuletzt[$datei] ?? 0) > $jetzt - self::ARBEITER_MELDET_ALLE_SEKUNDEN) {
            return;
        }
        self::$zuletzt[$datei] = $jetzt;
        try {
            self::ordnerAnlegen();
            @touch($datei);
        } catch (\Throwable) {
            // nur Lebenszeichen
        }
    }

    /**
     * Inhalt von hintergrund.json mit „zeit“ (ISO 8601) aus der Änderungszeit.
     *
     * @return array<string, mixed>|null
     *
     * @phpstan-impure liest die Datei bei jedem Aufruf neu
     */
    public function zeitplanInhalt(): ?array
    {
        $zeit = self::geaendert(self::zeitplanDatei());
        if ($zeit === null) {
            return null;
        }
        $roh = @file_get_contents(self::zeitplanDatei());
        $daten = is_string($roh) ? json_decode($roh, true) : null;

        return is_array($daten) ? ['zeit' => Carbon::createFromTimestamp($zeit, config('app.timezone'))->toIso8601String()] + $daten : null;
    }

    /**
     * Was nicht läuft, als ein Satz für den Streifen; null, wenn alles läuft.
     *
     * @return array{text: string, abhilfe: string}|null
     *
     * @phpstan-impure liest die Dateien bei jedem Aufruf neu
     */
    public function stoerung(): ?array
    {
        $folgen = 'E-Mails, Exporte, der Postfachabruf und KI-Lesungen bleiben liegen.';
        $abhilfe = 'Auf dem Server mit „./fundus status“ nachsehen und mit „docker compose up -d hintergrund“ starten; '
            .'die Ursache steht in „docker compose logs hintergrund“.';

        $zeitplan = self::geaendert(self::zeitplanDatei());
        if ($zeitplan === null) {
            return ['text' => 'Der Hintergrunddienst hat sich noch nicht gemeldet. '.$folgen, 'abhilfe' => $abhilfe];
        }
        if ($zeitplan < now()->getTimestamp() - self::ZEITPLAN_STILL_NACH_MINUTEN * 60) {
            return ['text' => 'Der Hintergrunddienst läuft seit '.self::uhrzeit($zeitplan).' nicht. '.$folgen, 'abhilfe' => $abhilfe];
        }
        foreach (self::ARBEITER as $queue) {
            $arbeiter = self::geaendert(self::arbeiterDatei($queue));
            if ($arbeiter === null || $arbeiter < now()->getTimestamp() - self::WARTESCHLANGE_STILL_NACH_MINUTEN * 60) {
                return [
                    'text' => 'Die Warteschlange des Hintergrunddienstes ('.$queue.') '
                        .($arbeiter === null ? 'hat sich noch nicht gemeldet. ' : 'arbeitet seit '.self::uhrzeit($arbeiter).' nicht. ')
                        .'E-Mails, Exporte und KI-Lesungen bleiben liegen.',
                    'abhilfe' => $abhilfe,
                ];
            }
        }

        return null;
    }

    /** Änderungszeit einer Datei, ohne den Stat-Zwischenspeicher von PHP (langlebige Prozesse) */
    private static function geaendert(string $datei): ?int
    {
        clearstatcache(true, $datei);
        $zeit = @filemtime($datei);

        return is_int($zeit) ? $zeit : null;
    }

    private static function uhrzeit(int $zeit): string
    {
        $wann = Carbon::createFromTimestamp($zeit, config('app.timezone'));

        return $wann->isToday() ? $wann->format('H:i').' Uhr' : $wann->format('d.m.Y H:i').' Uhr';
    }

    private static function ordnerAnlegen(): void
    {
        if (! is_dir(self::ordner())) {
            @mkdir(self::ordner(), 0755, true);
        }
    }
}
