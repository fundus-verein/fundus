<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

/**
 * Mehrere Seitenbilder lesen, gleichzeitig, wenn der Texterkenner das kann ({@see MehrfachTexterkenner}), sonst
 * nacheinander. Die Zahl der gleichzeitigen Seiten ist der Vereinsparameter dokumente.texterkennung_gleichzeitig.
 */
final class Texterkennung
{
    /**
     * @param  array<int, string>  $bilder  Seitennummer => Pfad
     * @param  (callable(int $fertig, int $gesamt, int $seite, string $text): void)|null  $fortschritt  nach jeder Seite, mit ihrem Text (die Stapelanalyse schreibt sie gleich weg)
     * @return array<int, string>
     */
    public static function mehrere(Texterkenner $erkenner, array $bilder, int $gleichzeitig, ?callable $fortschritt = null): array
    {
        if ($erkenner instanceof MehrfachTexterkenner) {
            return $erkenner->mehrereLesen($bilder, $gleichzeitig, $fortschritt);
        }
        $texte = [];
        foreach ($bilder as $seite => $bild) {
            $texte[$seite] = $erkenner->lesen($bild);
            if ($fortschritt !== null) {
                $fortschritt(count($texte), count($bilder), $seite, $texte[$seite]);
            }
        }

        return $texte;
    }
}
