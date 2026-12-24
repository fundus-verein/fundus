<?php

declare(strict_types=1);

namespace App\Filament;

use App\Kommunikation\Anlaesse;
use App\Kommunikation\Anlassnachrichten;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Html;

/**
 * Häkchen oder Hinweis für die Nachricht eines Anlasses in einem Dialog und die Meldung danach (Fachkonzept 11.3;
 * 23.11.2026, Backlog 17). Gemeinsam für Mitgliedschaft, Mandat und Beitragsvereinbarung, damit jeder Dialog
 * die Einstellung aus App\Kommunikation\Anlaesse gleich zeigt.
 */
final class Anlassfelder
{
    /**
     * Häkchen bei „anbieten“ und „vorschlagen“ (vorbelegt über vorbelegt()), ein Hinweis bei „automatisch“, nichts bei
     * „aus“. $grund sagt, warum die Nachricht nicht entstehen kann (z. B. keine Vorlage); dann ist das Häkchen grau.
     *
     * @return list<Field|Html>
     */
    public static function felder(string $anlass, string $feld, string $label, string $was, ?string $grund): array
    {
        $anlaesse = app(Anlaesse::class);
        if ($anlaesse->haekchen($anlass)) {
            return [Toggle::make($feld)->label($label)->disabled($grund !== null)
                ->erlaeuterung($grund === null ? $was.' Sie liegt danach im Ausgang und geht erst nach der Freigabe hinaus.' : 'Geht noch nicht: '.$grund.'.')];
        }
        if ($anlaesse->automatisch($anlass)) {
            return [Html::make('<div class="fu-hinweis">'.e($grund === null
                ? $was.' Sie kommt nach dem Speichern automatisch in den Ausgang.'
                : 'Keine automatische Nachricht: '.$grund.'.').'</div>')];
        }

        return [];
    }

    /**
     * Ein Feld für einen Zweck aus Anlassnachrichten, mit dem Grund aus nichtMoeglich()
     *
     * @return list<Field|Html>
     */
    public static function fuerZweck(string $anlass, string $zweck, string $label, string $was): array
    {
        return self::felder($anlass, 'nachricht', $label, $was, app(Anlassnachrichten::class)->nichtMoeglich($zweck));
    }

    /**
     * Vorbelegung des Häkchens „nachricht“
     *
     * @return array{nachricht: bool}
     */
    public static function vorbelegt(string $anlass): array
    {
        return ['nachricht' => app(Anlaesse::class)->vorbelegt($anlass)];
    }

    /**
     * Nach dem Speichern: die Nachricht erzeugen, wenn der Anlass sie verlangt, und das Ergebnis melden.
     *
     * @param  array<string, mixed>  $data
     * @param  callable(): array{nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}  $erzeugen
     */
    public static function nachSpeichern(string $anlass, array $data, callable $erzeugen, string $erfolg): void
    {
        if (! app(Anlaesse::class)->gewuenscht($anlass, (bool) ($data['nachricht'] ?? false))) {
            return;
        }
        $ergebnis = $erzeugen();
        if ($ergebnis['hinweis'] !== null) {
            Notification::make()->warning()->title($ergebnis['hinweis'])->persistent()->send();

            return;
        }
        Notification::make()->success()->title($erfolg.($ergebnis['angekuendigt'] ? ' Sie gilt nach der Freigabe als Vorabankündigung.' : ''))->send();
    }
}
