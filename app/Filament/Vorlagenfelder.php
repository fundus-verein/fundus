<?php

declare(strict_types=1);

namespace App\Filament;

use App\Kommunikation\Vorlagen;
use Filament\Forms\Components\Select;

/**
 * Vorlagenpaar „Vorlage E-Mail / Vorlage Brief“ für Massenschreiben, einmal gebaut (Analyse Dialoge 1.12.2026). Vorher
 * hatten Mahnung, Vorabankündigung und Aussendung je eine eigene Kopie von vorlagen().
 *
 *  - auswahl($zweck, $kanal): heute gültige Vorlagen eines Zwecks, die den Kanal bedienen (Vorlagen::passt)
 *  - paar($zweck):            beide Felder, vorbelegt mit der ersten passenden Vorlage
 *  - gewaehlt($data):         die Wahl als ['email' => ?int, 'brief' => ?int], wie die Dienste sie erwarten
 */
final class Vorlagenfelder
{
    /** @return array<int, string> */
    public static function auswahl(?string $zweck, string $kanal): array
    {
        return collect(app(Vorlagen::class)->liste(now()->toDateString()))
            ->filter(fn (\stdClass $v): bool => $v->zweck === $zweck && Vorlagen::passt((string) $v->kanal, $kanal))
            ->mapWithKeys(fn (\stdClass $v): array => [(int) $v->id => (string) $v->bezeichnung])->all();
    }

    /** Eine Mahnung ohne Konto lässt offen, wohin die Person überweisen soll (Audit 22.12.2026, N4) */
    public const string OHNE_KONTO = 'Vereinskonto fehlt im Text';

    /** Warnung am Auswahlfeld, wenn der gewählten Mahnvorlage das Konto fehlt; was zu tun ist, steht im Tooltip */
    private static function mitKontohinweis(Select $feld): Select
    {
        $ohne = fn (mixed $state): bool => filled($state) && collect(app(Vorlagen::class)->liste(now()->toDateString()))
            ->contains(fn (\stdClass $v): bool => (int) $v->id === (int) $state && $v->ohne_konto);

        return $feld->live()->hint(fn (mixed $state): ?string => $ohne($state) ? self::OHNE_KONTO : null)->hintColor('warning')
            ->hintIcon(fn (mixed $state): ?string => $ohne($state) ? 'heroicon-m-exclamation-triangle' : null,
                'In dieser Vorlage steht nicht, wohin überwiesen werden soll. Unter Post & Dokumente › Texte den Platzhalter {{konto_verein}} ergänzen.');
    }

    /** @return array{Select, Select} */
    public static function paar(string $zweck, string $email = 'email', string $brief = 'brief'): array
    {
        return [
            self::mitKontohinweis(Select::make($email)->label('Vorlage E-Mail')->options(fn (): array => self::auswahl($zweck, 'email'))
                ->default(fn (): ?int => array_key_first(self::auswahl($zweck, 'email')))),
            self::mitKontohinweis(Select::make($brief)->label('Vorlage Brief')->options(fn (): array => self::auswahl($zweck, 'brief'))
                ->default(fn (): ?int => array_key_first(self::auswahl($zweck, 'brief')))),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{email: ?int, brief: ?int}
     */
    public static function gewaehlt(array $data, string $email = 'email', string $brief = 'brief'): array
    {
        return [
            'email' => filled($data[$email] ?? null) ? (int) $data[$email] : null,
            'brief' => filled($data[$brief] ?? null) ? (int) $data[$brief] : null,
        ];
    }
}
