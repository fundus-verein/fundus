<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Process;

/**
 * Welcher Stand des Codes läuft gerade? Für die Anzeige unten in der Seitenleiste.
 *
 * Quellen, in dieser Reihenfolge:
 *  1. config('app.commit') und config('app.release'): im Docker-Image beim Bau gesetzt
 *     (Build-Args FUNDUS_COMMIT und FUNDUS_VERSION, siehe Dockerfile und CI). Das Image enthält
 *     kein .git-Verzeichnis, deshalb muss der Stand so hinein.
 *  2. Git selbst (Devcontainer, lokale Entwicklung): Commit aus `git rev-parse`, Release aus
 *     `git describe --tags --exact-match`, also nur, wenn genau dieser Commit ein Tag hat.
 *
 * Ein Release gibt es erst, wenn ein Tag v1.2.3 gesetzt wird; bis dahin zeigt Fundus nur den
 * Commit. Git wird je Prozess höchstens einmal gefragt (Ergebnis bleibt im Speicher).
 */
final class Version
{
    private const string REPOSITORY = 'https://github.com/fundus-verein/fundus';

    /** @var array{commit: ?string, release: ?string}|null */
    private static ?array $stand = null;

    /** Voller Commit-Hash (40 Zeichen) oder null, wenn unbekannt. */
    public static function commit(): ?string
    {
        return self::stand()['commit'];
    }

    /**
     * Das GitHub-Repository in genau diesem Stand, oder null, wenn der Commit unbekannt ist. Ein noch
     * nicht gepushter Commit (lokale Entwicklung) führt bei GitHub ins Leere.
     */
    public static function quellcodeUrl(): ?string
    {
        $commit = self::commit();

        return $commit === null ? null : self::REPOSITORY.'/tree/'.$commit;
    }

    /** Kurzform des Commits für die Anzeige (7 Zeichen, wie bei GitHub). */
    public static function commitKurz(): ?string
    {
        $commit = self::commit();

        return $commit === null ? null : substr($commit, 0, 7);
    }

    /** Release-Bezeichnung wie „v1.2.0“ oder null. */
    public static function release(): ?string
    {
        return self::stand()['release'];
    }

    /** Für Tests: gespeicherten Stand verwerfen. */
    public static function vergessen(): void
    {
        self::$stand = null;
    }

    /** @return array{commit: ?string, release: ?string} */
    private static function stand(): array
    {
        if (self::$stand !== null) {
            return self::$stand;
        }

        $commit = self::leerZuNull(config('app.commit'));
        $release = self::leerZuNull(config('app.release'));

        // Nur wenn der Bau nichts mitgegeben hat, Git fragen
        if ($commit === null) {
            $commit = self::git(['rev-parse', 'HEAD']);
            $release ??= $commit === null ? null : self::git(['describe', '--tags', '--exact-match', 'HEAD']);
        }

        // Nur einen echten Hash annehmen (schützt die Anzeige vor Unsinn aus der Umgebung)
        if ($commit !== null && preg_match('/^[0-9a-f]{7,40}$/', $commit) !== 1) {
            $commit = null;
        }

        return self::$stand = ['commit' => $commit, 'release' => $release];
    }

    /** @param  list<string>  $argumente */
    private static function git(array $argumente): ?string
    {
        if (! is_dir(base_path('.git')) && ! is_file(base_path('.git'))) {
            return null;
        }

        try {
            $ergebnis = Process::path(base_path())->timeout(2)->run(['git', ...$argumente]);
        } catch (\Throwable) {
            return null; // kein git installiert o. Ä.
        }

        return $ergebnis->successful() ? self::leerZuNull($ergebnis->output()) : null;
    }

    private static function leerZuNull(mixed $wert): ?string
    {
        $text = is_string($wert) ? trim($wert) : '';

        return $text === '' ? null : $text;
    }
}
