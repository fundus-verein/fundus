<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Support\Gueltigkeit\AnkerMitZustand;

/**
 * Katalog der Beitragsarten (Fachkonzept 5.4.3, 7.2): Mitgliedsbeitrag, Aufnahmegebühr, Umlage …
 * mit „gilt ab“. Die Buchungskategorie ist der Vorschlag, wohin Beitragseingänge im Kassenbuch
 * gebucht werden.
 */
final class Beitragsarten extends AnkerMitZustand
{
    /** Kategorien laut 5.4.3; eine Umlage braucht später eine Satzungsgrundlage (I55). */
    public const array KATEGORIEN = ['regelmaessig' => 'regelmäßig', 'einmalig' => 'einmalig', 'umlage' => 'Umlage'];

    protected function anker(): string
    {
        return 'beitragsart';
    }

    protected function zustandsspalten(): array
    {
        return ['bezeichnung', 'kategorie', 'buchungskategorie_id'];
    }

    protected function bezeichnung(): string
    {
        return 'Beitragsart';
    }

    /** @return int die ID der neuen Beitragsart */
    public function anlegen(string $ab, string $bezeichnung, string $kategorie = 'regelmaessig', ?int $buchungskategorieId = null, ?string $kommentar = null): int
    {
        if (! array_key_exists($kategorie, self::KATEGORIEN)) {
            throw new \InvalidArgumentException("Unbekannte Kategorie {$kategorie}.");
        }

        return $this->neu([], $ab, [
            'bezeichnung' => trim($bezeichnung),
            'kategorie' => $kategorie,
            'buchungskategorie_id' => $buchungskategorieId,
        ], $kommentar);
    }
}
