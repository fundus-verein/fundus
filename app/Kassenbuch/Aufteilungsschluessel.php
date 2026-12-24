<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Support\Gueltigkeit\AnkerMitZustand;
use App\Support\Gueltigkeit\Folgezustaende;

/**
 * Aufteilungsschlüssel (Fachkonzept 10.5): verteilt eine Buchung prozentual auf Sphären,
 * z. B. "Fest" für Standgebühren. Die Anteile sind zeitabhängig ("gilt ab"); beim Buchen gilt,
 * was am Buchungsdatum galt. Das Ergebnis ist immer nur ein Vorschlag.
 *
 * Die Datenbank prüft die Anteile selbst (Trigger pruefe_anteile): nur steuerliche Sphären,
 * jeder Anteil über 0, Summe genau 100.
 */
final class Aufteilungsschluessel extends AnkerMitZustand
{
    protected function anker(): string
    {
        return 'aufteilungsschluessel';
    }

    protected function zustandsspalten(): array
    {
        return ['bezeichnung', 'anteile'];
    }

    protected function bezeichnung(): string
    {
        return 'Aufteilungsschlüssel';
    }

    /**
     * @param  array<value-of<Sphaere>, int|float>  $anteile  Sphäre => Prozent, z. B. ['wirtschaftlich' => 60, 'ideell' => 40]
     */
    public function anlegen(string $ab, string $bezeichnung, array $anteile): int
    {
        return $this->neu([], $ab, ['bezeichnung' => $bezeichnung, 'anteile' => self::alsJson($anteile)]);
    }

    /**
     * Neue Anteile ab einem Datum.
     *
     * @param  array<value-of<Sphaere>, int|float>  $anteile
     */
    public function anteileAendern(int $id, string $ab, array $anteile, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        $this->fortschreiben($id, $ab, ['anteile' => self::alsJson($anteile)], $folge, $kommentar);
    }

    /**
     * Die Anteile, die am Stichtag gelten.
     *
     * @return array<string, float> Sphäre => Prozent
     */
    public function anteileAm(int $id, string $stichtag): array
    {
        $zustand = $this->am($id, $stichtag);
        if ($zustand === null) {
            throw new \DomainException("Aufteilungsschlüssel {$id} gilt am {$stichtag} nicht.");
        }

        /** @var array<string, int|float> $anteile */
        $anteile = json_decode((string) $zustand->anteile, true, flags: JSON_THROW_ON_ERROR);

        return array_map(floatval(...), $anteile);
    }

    /** @param  array<string, int|float>  $anteile */
    private static function alsJson(array $anteile): string
    {
        return json_encode($anteile, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }
}
