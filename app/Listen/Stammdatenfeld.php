<?php

declare(strict_types=1);

namespace App\Listen;

use App\Zugang\Recht;

/**
 * Ein Feld des Feldkatalogs (Stammdatenfelder): wie es in einer Liste heißt, woher sein Wert zum Stichtag
 * kommt und wer es sehen darf.
 *
 * $sql bekommt die Spalte mit der Partner-ID ($p, z. B. `partner.id`) und die mit der Mitgliedschafts-ID ($m, in der
 * Partnerliste `null::bigint`) und gibt eine Unterabfrage aus festem SQL zurück (nie Eingaben). Jedes `?` darin ist der
 * Stichtag; hat das Feld einen $wert (Zweck einer Einwilligung, Merkmal), ist es das erste `?`.
 */
final readonly class Stammdatenfeld
{
    public const string TEXT = 'text';

    public const string DATUM = 'datum';

    public const string GELD = 'geld';

    /**
     * @param  \Closure(string, string): string  $sql
     */
    public function __construct(
        public string $schluessel,
        public string $bezeichnung,
        public string $gruppe,
        public \Closure $sql,
        public string $art = self::TEXT,
        /** Nur in der Mitgliederliste (braucht die Mitgliedschaft) */
        public bool $nurMitgliedschaft = false,
        /** Nötiges Recht zum Sehen; null = wer die Liste sieht */
        public Recht|string|null $recht = null,
        public ?string $wert = null,
        /** Darf in gespeicherte Filter (und damit in Aussendungen und regelbasierte Gruppen) */
        public bool $speicherbar = true,
    ) {}
}
