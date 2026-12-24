<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Dokumente\Erkennung\KiDienststand;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Welche KI liest die Dokumente, und warum (Fachkonzept 11.9, E-42; 23.11.2026). Dasselbe wie der Kasten
 * „KI-Dienst“ in der Einrichtung, aber aus Sicht des Containers, in dem der Befehl läuft:
 *
 *     docker compose exec hintergrund php artisan fundus:ki-pruefen
 *     docker compose exec hintergrund php artisan fundus:ki-pruefen --testen   # ein Testaufruf an Mistral
 *
 * Meldet nichts für die Einrichtung (bis 7.12.2026 schon): Im Container „app“ aufgerufen, sähe das sonst aus, als lebe
 * der Hintergrund. Das macht nur sein Zeitplan (App\Betrieb\Hintergrunddienst).
 */
#[Signature('fundus:ki-pruefen {--testen : Einen Testaufruf an Mistral mit erfundenem Text schicken}')]
#[Description('Zeigen, ob Mistral oder das lokale Modell liest, und warum')]
final class KiPruefen extends Command
{
    public function handle(KiDienststand $dienst): int
    {
        $stand = $dienst->stand();
        $this->line('Bedingungen für Mistral:');
        foreach ($stand['bedingungen'] as $b) {
            $this->line(($b['erfuellt'] ? '  [ja]   ' : '  [nein] ').$b['text'].($b['erfuellt'] ? '' : PHP_EOL.'         → '.$b['abhilfe']));
        }
        $this->newLine();
        $this->info('Gewählt: '.$stand['gewaehlt']);
        $this->line('MISTRAL_API_KEY: '.$stand['schluessel'].' | Bildmodell: '.$stand['modell'].' | OCR nur im Rückfall: '.$stand['ocr_modell']);
        $this->line('Rückfall auf Ollama möglich: '.($stand['rueckfall_moeglich'] ? 'ja (KI_URL '.$stand['ki_url'].')' : 'nein (KI_URL leer)'));
        $this->line('Aufrufe an Mistral im Monat '.$stand['zaehler']['monat'].': '.$stand['zaehler']['aufrufe'].' mit '.$stand['zaehler']['seiten'].' Seiten (gezählt in diesem Container und der Weboberfläche gemeinsam)');
        $lernen = $stand['lernen'];
        $this->line('Lernende Erkennung: '.($lernen === null ? 'aus' : ($lernen['bereit'] ? 'schlägt vor' : 'lernt noch').', '
            .$lernen['seiten'].' Beispielseiten in '.$lernen['klassen'].' Klassen, Schlagwörter für '.$lernen['schlagwortklassen'].' Klassen, '
            .$lernen['richtig'].' von '.$lernen['vorschlaege'].' Vorschlägen richtig'));
        if ($stand['zuletzt_gelesen'] !== null) {
            $this->line('Jüngster Belegvorschlag gelesen mit: '.$stand['zuletzt_gelesen']);
        }
        if ($stand['letzter_rueckfall'] !== null) {
            $this->warn('Letzter Rückfall '.$stand['letzter_rueckfall']['zeit'].': '.$stand['letzter_rueckfall']['dienst'].' – '.$stand['letzter_rueckfall']['meldung']);
        }

        if ($this->option('testen')) {
            $test = $dienst->testen();
            $test['ok'] ? $this->info('Test: '.$test['meldung']) : $this->error('Test: '.$test['meldung']);

            return $test['ok'] ? self::SUCCESS : self::FAILURE;
        }

        return self::SUCCESS;
    }
}
