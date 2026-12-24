<?php

declare(strict_types=1);

namespace App\Mitglieder;

use App\Dokumente\Erkennung\Sprachmodell;

/**
 * Die Anrede („Frau“ oder „Herr“) aus dem Vornamen ableiten (Fachkonzept 6.2, 11.9; 22.11.2026). Gebraucht
 * wird sie, wenn auf der Beitrittserklärung keine Anrede angekreuzt ist.
 *
 * Es ist ein Vorschlag wie alles aus der KI-Vorbelegung: Die Maske markiert das Feld, ein Mensch bestätigt oder
 * ändert es. Bei uneindeutigen Vornamen (Kim, Andrea in Italien, Initialen) bleibt das Feld leer: Eine falsche
 * Anrede im Brief ist schlimmer als eine fehlende. „Person“ schlägt das Modell nie vor, denn ein Vorname sagt
 * darüber nichts.
 *
 * Gefragt wird nur der Vorname, nie Nachname, Anschrift oder Konto. Das Modell läuft auf dem eigenen Server.
 */
final class Anredevorschlag
{
    private const string ANWEISUNG = <<<'TXT'
        Du bekommst den Vornamen einer Person. Sage, mit welcher Anrede man sie im Deutschen üblicherweise anspricht.
        - "Frau" für einen üblicherweise weiblichen Vornamen, "Herr" für einen üblicherweise männlichen.
        - Sind es mehrere Vornamen, zählt der erste.
        - Ist der Vorname uneindeutig (für beide Geschlechter üblich, unbekannt, eine Abkürzung oder ein Buchstabe), antworte mit "". Rate nicht.
        TXT;

    public function __construct(private readonly Sprachmodell $modell) {}

    /**
     * @return ?string „Frau“, „Herr“ oder null, wenn der Vorname nichts Sicheres hergibt
     *
     * @throws \RuntimeException wenn das Modell nicht antwortet
     */
    public function vorschlagen(string $vorname): ?string
    {
        $vorname = trim((string) preg_replace('/\s+/u', ' ', $vorname));
        if ($vorname === '') {
            return null;
        }
        $antwort = $this->modell->auslesen(self::ANWEISUNG, $vorname, self::schema());
        $anrede = is_string($antwort['anrede'] ?? null) ? trim($antwort['anrede']) : '';

        return in_array($anrede, ['Frau', 'Herr'], true) ? $anrede : null;
    }

    /** @return array<string, mixed> */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['anrede' => ['type' => 'string', 'enum' => ['Frau', 'Herr', '']]],
            'required' => ['anrede'],
            'additionalProperties' => false,
        ];
    }
}
