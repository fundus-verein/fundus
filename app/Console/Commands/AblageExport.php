<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Ablage\AblageNichtErreichbar;
use App\Ablage\Exportablage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Lesbare Sicherung (Fachkonzept 18.4, 18.5): den Vereins-Export in die externe Ablage legen, wenn er nach
 * ablage.export_rhythmus fällig ist. Zeitplan jede Nacht; `--jetzt` legt sofort einen an.
 */
#[Signature('fundus:ablage-export {--jetzt : auch wenn noch nicht fällig}')]
#[Description('Vereins-Export in die externe Ablage legen, wenn fällig')]
final class AblageExport extends Command
{
    public function handle(Exportablage $ablage): int
    {
        $heute = now()->toDateString();
        if (! $this->option('jetzt') && ! $ablage->faellig($heute)) {
            $this->line('Kein Export fällig.');

            return self::SUCCESS;
        }
        try {
            $id = $ablage->ablegen($heute);
        } catch (AblageNichtErreichbar $e) {
            $this->error('Ablage nicht erreichbar: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->line($id === null ? 'Keine Exportablage eingerichtet (FUNDUS_ABLAGE_EXPORT).' : "Export {$id} abgelegt.");

        return self::SUCCESS;
    }
}
