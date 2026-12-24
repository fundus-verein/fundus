<?php

declare(strict_types=1);

namespace App\Rechnungen;

use App\Support\Gueltigkeit\AnkerMitZustand;

/** Was der Verein außer Beiträgen berechnet (Fachkonzept 7.9). */
final class Leistungsarten extends AnkerMitZustand
{
    /** @var array<string, string> */
    public const array KATEGORIEN = ['sponsoring' => 'Sponsoring', 'anzeige' => 'Anzeige', 'standgebuehr' => 'Standgebühr', 'verkauf' => 'Verkauf',
        'weiterbelastung' => 'Weiterbelastung', 'sonstiges' => 'Sonstiges'];

    protected function anker(): string
    {
        return 'leistungsart';
    }

    protected function zustandsspalten(): array
    {
        return ['bezeichnung', 'buchungskategorie_id', 'steuersatz', 'steuerhinweis'];
    }

    protected function bezeichnung(): string
    {
        return 'Leistungsart';
    }

    public function anlegen(string $kategorie, string $ab, string $bezeichnung, string $steuersatz, ?string $steuerhinweis, ?int $buchungskategorieId): int
    {
        if ((float) $steuersatz === 0.0 && blank($steuerhinweis)) {
            throw new \DomainException('Ohne Umsatzsteuer bitte den Befreiungshinweis angeben.');
        }

        return $this->neu(['kategorie' => $kategorie], $ab, ['bezeichnung' => trim($bezeichnung), 'buchungskategorie_id' => $buchungskategorieId,
            'steuersatz' => $steuersatz, 'steuerhinweis' => blank($steuerhinweis) ? null : trim((string) $steuerhinweis)]);
    }

    /** @return array<int, string> */
    public function auswahl(string $tag): array
    {
        $auswahl = [];
        foreach ($this->gueltigAm($tag) as $a) {
            $auswahl[(int) $a->id] = (string) $a->bezeichnung;
        }

        return $auswahl;
    }
}
