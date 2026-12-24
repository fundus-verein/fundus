<?php

declare(strict_types=1);

namespace App\Filament;

use Filament\Forms\Components\Textarea;

/**
 * Textfeld für Texte, die als Markdown gesetzt werden (Vorlagen, Nachrichten, Rechtstexte, Einleitungen): schmale
 * Werkzeugleiste und sichtbare Formatierung, gespeichert wird weiter Markdown (25.11.2026). „Markdown“ schaltet auf
 * den Quelltext um; ein Text mit Formatierungen, die der Editor nicht kennt, bleibt von selbst im Quelltext
 * (resources/js/markdown). Der Server sieht ein gewöhnliches Textfeld.
 */
final class Markdownfeld extends Textarea
{
    protected string $view = 'filament.felder.markdown';
}
