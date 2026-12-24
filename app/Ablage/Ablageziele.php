<?php

declare(strict_types=1);

namespace App\Ablage;

/**
 * Welche Ablageziele eingerichtet sind (config/ablage.php, .env) und der Treiber dazu. Ein Ziel, das mit „/“
 * beginnt, ist ein Ordner im Dateisystem, sonst ein rclone-Pfad „remote:ordner“.
 */
class Ablageziele
{
    public const string DOKUMENTE = 'dokumente';

    public const string EXPORT = 'export';

    public const string IMPORT = 'import';

    public const array ALLE = [self::DOKUMENTE, self::EXPORT, self::IMPORT];

    public function eingerichtet(string $art): bool
    {
        return $this->ziel($art) !== null;
    }

    /** Das Ziel zur Anzeige, ohne Zugangsdaten (die stehen nie im Pfad) */
    public function ziel(string $art): ?string
    {
        if (! in_array($art, self::ALLE, true)) {
            throw new \InvalidArgumentException("Unbekanntes Ablageziel „{$art}“.");
        }
        $ziel = config("ablage.ziele.{$art}");

        return is_string($ziel) && trim($ziel) !== '' ? trim($ziel) : null;
    }

    public function treiber(string $art): ?Ablagetreiber
    {
        $ziel = $this->ziel($art);
        if ($ziel === null) {
            return null;
        }

        return str_starts_with($ziel, '/')
            ? new OrdnerTreiber($ziel)
            : new RcloneTreiber($ziel, (string) config('ablage.rclone', 'rclone'), (int) config('ablage.zeitlimit', 300));
    }
}
