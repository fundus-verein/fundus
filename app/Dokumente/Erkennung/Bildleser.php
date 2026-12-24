<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

use App\Dokumente\Stapel\Seitengroesse;

/**
 * Seitenbilder direkt an ein Bildmodell von Mistral (Fachkonzept 11.9, E-42, E-43; 23.11.2026). Wie im Vision-Test auf der
 * Entwicklungs-VM liest das Modell Druck und Handschrift selbst; eine eigene Texterkennung entfällt.
 *
 * Die Bilder gehen als JPEG (längste Kante höchstens 1.600 Pixel, reicht für Handschrift und hält die Anfrage klein)
 * im Aufruf mit, die Antwort ist JSON nach dem übergebenen Schema (structured outputs, strikt). Nur mit Schlüssel und
 * eingestelltem Dienst ({@see KiDienstwahl}); die Wahl trifft der Aufrufer.
 */
final class Bildleser
{
    /** Längste Kante eines Seitenbilds in Pixeln */
    public const int MAX_KANTE = 1600;

    public function eingerichtet(): bool
    {
        return MistralVerbindung::eingerichtet();
    }

    public function verfahren(): string
    {
        return 'mistral-bild:'.$this->modell();
    }

    /**
     * @param  list<string>  $bilder  Pfade zu Seitenbildern (PNG oder JPEG), in Seitenreihenfolge
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     *
     * @throws \RuntimeException wenn Mistral nicht antwortet oder Unbrauchbares liefert
     */
    public function lesen(string $anweisung, string $frage, array $bilder, array $schema): array
    {
        $inhalt = [['type' => 'text', 'text' => $frage]];
        foreach ($bilder as $bild) {
            $inhalt[] = ['type' => 'image_url', 'image_url' => 'data:image/jpeg;base64,'.base64_encode(self::alsJpeg($bild))];
        }

        return MistralVerbindung::chatJson($this->modell(), $anweisung, $inhalt, $schema, count($bilder),
            zeitgrenze: max(120, (int) config('services.mistral.zeitgrenze', 90)));
    }

    /** Ein Seitenbild als JPEG, längste Kante höchstens MAX_KANTE */
    public static function alsJpeg(string $pfad): string
    {
        $bild = @imagecreatefromstring((string) file_get_contents($pfad));
        if ($bild === false) {
            throw new \DomainException('Das Seitenbild lässt sich nicht lesen.');
        }
        $bild = Seitengroesse::verkleinern($bild, self::MAX_KANTE);
        ob_start();
        imagejpeg($bild, null, 80);

        return (string) ob_get_clean();
    }

    private function modell(): string
    {
        return MistralVerbindung::modell('felder_modell', 'mistral-medium-latest');
    }
}
