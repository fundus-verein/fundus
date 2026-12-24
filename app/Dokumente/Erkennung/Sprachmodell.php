<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

/**
 * Felder aus einem gelesenen Text ziehen (Fachkonzept 11.9 Stufe 3, E-15). Eine Schnittstelle, damit Tests
 * ohne Modell auskommen und später ein anderer Dienst (z. B. ein EU-Anbieter nach E-15) möglich bleibt.
 *
 * Das Ergebnis ist immer nur ein Vorschlag: Wer es nutzt, prüft es danach selbst (Datum, IBAN, Beträge)
 * und legt es einem Menschen vor (I35).
 */
interface Sprachmodell
{
    /** Ist ein Modell eingerichtet? Ohne gibt es keine Vorschläge, und alles andere läuft wie immer. */
    public function eingerichtet(): bool;

    /** Verfahren und Modell für den Nachweis am Vorschlag, z. B. „ollama:qwen3:4b“ */
    public function verfahren(): string;

    /**
     * @param  string  $anweisung  was zu tun ist (Systemanweisung)
     * @param  string  $text  der gelesene Text des Dokuments
     * @param  array<string, mixed>  $schema  JSON-Schema der Antwort; das Modell antwortet genau in dieser Form
     * @return array<string, mixed> die Antwort als Daten
     *
     * @throws \RuntimeException wenn der Dienst nicht antwortet oder keine passende Antwort gibt
     */
    public function auslesen(string $anweisung, string $text, array $schema): array;
}
