<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Ablage\Freigabepruefung;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Freigabeprüfung der externen Ablage (Fachkonzept 18.5, docs/technik/ablage.md): liest die Rechte des
 * Ablagekontos an jedem eingerichteten Ziel, ohne dort etwas anzulegen oder zu löschen. Läuft jede Nacht und nach
 * der Einrichtung von Hand. Endet mit Fehlercode, wenn eine Freigabe falsch ist.
 */
#[Signature('fundus:ablage-pruefen')]
#[Description('Rechte der externen Ablage prüfen (nur lesend)')]
final class AblagePruefen extends Command
{
    private const array NAMEN = ['dokumente' => 'Dokumentablage', 'export' => 'Vereins-Export', 'import' => 'Import-Ordner'];

    private const array ZEICHEN = ['ok' => '✔', 'hinweis' => '!', 'falsch' => '✖', 'nicht_pruefbar' => '–', 'nicht_erreichbar' => '?'];

    public function handle(Freigabepruefung $pruefung): int
    {
        $ergebnisse = $pruefung->allePruefen();
        if ($ergebnisse === []) {
            $this->line('Keine externe Ablage eingerichtet (FUNDUS_ABLAGE_* in der .env).');

            return self::SUCCESS;
        }
        foreach ($ergebnisse as $art => $ergebnis) {
            $this->line(self::ZEICHEN[$ergebnis['ergebnis']].' '.self::NAMEN[$art].': '.$ergebnis['meldung']
                .($ergebnis['rechte'] !== null ? " (Rechte: {$ergebnis['rechte']})" : ''));
        }

        return in_array('falsch', array_column($ergebnisse, 'ergebnis'), true) ? self::FAILURE : self::SUCCESS;
    }
}
