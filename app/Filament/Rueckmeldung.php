<?php

declare(strict_types=1);

namespace App\Filament;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Cache;

/**
 * Rückmeldung aus dem Hintergrund an eine Person der Verwaltung (Fachkonzept 19.2 „Massenaktionen mit Fortschritt“).
 *
 * Ein Job (z. B. der Adressabgleich) läuft ohne Browser und kann darum keinen Hinweis direkt zeigen. Er legt die
 * Meldung hier für die Person ab, die ihn gestartet hat; die Middleware RueckmeldungenZeigen holt sie beim nächsten
 * Seitenaufruf oder Livewire-Aufruf dieser Person ab und zeigt sie als Hinweis oben rechts. Ist die Person gerade
 * nicht angemeldet, sieht sie die Meldung nach dem nächsten Anmelden.
 *
 * Warum kein Glockensymbol (Filament-Datenbankbenachrichtigungen): Die Verwaltung hat seit #315 keine Kopfzeile mehr,
 * in der die Glocke stünde, und eine eigene Tabelle lohnt für kurzlebige Hinweise nicht. Die Meldungen liegen im
 * Zwischenspeicher (CACHE_STORE, in Betrieb die Datenbank) und verfallen nach 30 Tagen. Sie enthalten keine
 * personenbezogenen Daten Dritter, nur Zahlen und einen Link.
 */
final class Rueckmeldung
{
    /** So lange wartet eine Meldung auf ihre Person */
    private const TAGE = 30;

    /** Höchstens so viele Meldungen je Person; ältere fallen weg, damit eine vergessene Schleife nichts aufstaut */
    private const HOECHSTENS = 10;

    public static function fuer(int $userId, string $titel, string $text, ?string $url = null, string $art = 'success'): void
    {
        Cache::lock(self::schluessel($userId).'.sperre', 5)->block(5, function () use ($userId, $titel, $text, $url, $art): void {
            $liste = self::liste($userId);
            $liste[] = ['titel' => $titel, 'text' => $text, 'url' => $url, 'art' => $art];
            Cache::put(self::schluessel($userId), array_slice($liste, -self::HOECHSTENS), now()->addDays(self::TAGE));
        });
    }

    /** Alle wartenden Meldungen der Person als Hinweis zeigen und dabei entfernen. */
    public static function zeigen(int $userId): void
    {
        // Erst ohne Sperre nachsehen: Bei fast jedem Aufruf liegt nichts an.
        if (self::liste($userId) === []) {
            return;
        }
        $liste = Cache::pull(self::schluessel($userId));
        foreach (is_array($liste) ? $liste : [] as $meldung) {
            $hinweis = Notification::make()->title($meldung['titel'])->body($meldung['text'])->status($meldung['art'])->persistent();
            if (is_string($meldung['url'] ?? null)) {
                $hinweis->actions([Action::make('oeffnen')->label('Öffnen')->url($meldung['url'])->button()]);
            }
            $hinweis->send();
        }
    }

    /** @return list<array{titel: string, text: string, url: ?string, art: string}> */
    private static function liste(int $userId): array
    {
        $liste = Cache::get(self::schluessel($userId));

        return is_array($liste) ? array_values($liste) : [];
    }

    private static function schluessel(int $userId): string
    {
        return "rueckmeldung.{$userId}";
    }
}
