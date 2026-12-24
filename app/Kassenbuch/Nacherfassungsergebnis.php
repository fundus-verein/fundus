<?php

declare(strict_types=1);

namespace App\Kassenbuch;

/** Was die Nacherfassung gebucht hat bzw. buchen würde (Probelauf), und was zu klären bleibt. */
final readonly class Nacherfassungsergebnis
{
    /**
     * @param  int  $gebucht  Belege, die als Buchung angelegt wurden
     * @param  list<string>  $schonNacherfasst  Belegnummern aus einem früheren Lauf, übersprungen
     * @param  list<array{beleg: string, zeilen: list<int>, meldung: string}>  $klaerung  nicht gebucht
     * @param  int  $offeneUmsaetze  eingelesene Kontoumsätze im Geschäftsjahr ohne Buchung
     */
    public function __construct(
        public int $gebucht,
        public array $schonNacherfasst,
        public array $klaerung,
        public int $offeneUmsaetze,
    ) {}
}
