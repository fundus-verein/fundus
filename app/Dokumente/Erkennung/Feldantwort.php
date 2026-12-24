<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

/**
 * Antwortform für das Auslesen von Feldern (Belege, Beitrittserklärungen; Fachkonzept 11.9).
 *
 * Jedes Feld kommt als { "wert": "…", "sicherheit": 0–100 }. Die Struktur steht wörtlich in der Anweisung und ist
 * zusätzlich als JSON-Schema erzwungen (Ollama `format`, Mistral `response_format`). Die Sicherheit ist die
 * Selbsteinschätzung des Modells: Fundus zeigt sie an, entscheidet aber nichts damit. Die festen Prüfungen danach
 * (Datum, Betrag, IBAN-Prüfziffer) gelten unabhängig davon.
 */
final class Feldantwort
{
    /**
     * Jedes Feld als Objekt aus Wert und Sicherheit.
     *
     * @param  array<string, array<string, mixed>>  $felder  Feldname => Schema des Werts (z. B. ['type' => 'string'])
     * @return array<string, mixed>
     */
    public static function schema(array $felder): array
    {
        $eigenschaften = [];
        foreach ($felder as $name => $wert) {
            $eigenschaften[$name] = [
                'type' => 'object',
                'properties' => ['wert' => $wert, 'sicherheit' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100]],
                'required' => ['wert', 'sicherheit'],
                'additionalProperties' => false,
            ];
        }

        return ['type' => 'object', 'properties' => $eigenschaften, 'required' => array_keys($felder), 'additionalProperties' => false];
    }

    /**
     * Die Struktur für die Anweisung, wörtlich mit allen Feldern, damit das Modell sie nicht erraten muss.
     *
     * @param  list<string>  $felder
     */
    public static function struktur(array $felder): string
    {
        $zeilen = array_map(fn (string $f): string => '  "'.$f.'": {"wert": "", "sicherheit": 0}', $felder);

        return "Antworte ausschließlich mit JSON in genau dieser Struktur, mit allen Feldern in dieser Reihenfolge:\n{\n"
            .implode(",\n", $zeilen)."\n}\n"
            ."- wert ist der Text des Feldes, leer (\"\"), wenn die Angabe fehlt oder unleserlich ist.\n"
            ."- sicherheit ist deine Einschätzung in Prozent (ganze Zahl 0 bis 100), dass wert genau so im Dokument steht und\n"
            ."  in das richtige Feld gehört: 90 bis 100 nur, wenn eindeutig und gut lesbar; 50 bis 89, wenn du raten oder\n"
            ."  Zeichen ergänzen musstest (z. B. unsichere Ziffern, Handschrift); unter 50, wenn es eher eine Vermutung ist;\n"
            .'  0, wenn wert leer ist. Schätze jedes Feld einzeln, nicht alle gleich.';
    }

    /**
     * Die Werte, flach wie früher (Feld => Text). Eine Antwort ohne Sicherheit (älteres Modell, Test) gilt auch.
     *
     * @param  array<string, mixed>  $roh
     * @return array<string, mixed>
     */
    public static function werte(array $roh): array
    {
        $werte = [];
        foreach ($roh as $feld => $inhalt) {
            $werte[$feld] = is_array($inhalt) && array_key_exists('wert', $inhalt) ? $inhalt['wert'] : $inhalt;
        }

        return $werte;
    }

    /**
     * Sicherheit je Feld in Prozent, nur für Felder mit Wert und Angabe.
     *
     * @param  array<string, mixed>  $roh
     * @return array<string, int>
     */
    public static function sicherheit(array $roh): array
    {
        $sicherheit = [];
        foreach ($roh as $feld => $inhalt) {
            if (is_array($inhalt) && is_numeric($inhalt['sicherheit'] ?? null) && is_string($inhalt['wert'] ?? null) && trim($inhalt['wert']) !== '') {
                $sicherheit[$feld] = max(0, min(100, (int) round((float) $inhalt['sicherheit'])));
            }
        }

        return $sicherheit;
    }
}
