<?php

declare(strict_types=1);

namespace App\Filament;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Zahl der offenen Punkte je Reiter (Fachkonzept 19.2; 25.11.2026). Quelle sind die Arbeitslisten der Startseite: Jede
 * Liste zählt für den Reiter, auf den ihr Link führt. Damit nicht jede Seite alle Listen neu zählt, gilt das Ergebnis je
 * Konto 30 Sekunden; die Startseite zählt immer frisch und erneuert es.
 *
 * Ist der Stand älter, zeigt die Seite ihn trotzdem und zählt erst nach dem Senden der Antwort neu (app()->terminating;
 * FrankenPHP schickt die Antwort vorher ab). Vorher rechnete die nächste beliebige Seite alles neu und wartete darauf
 * (Messung 1.12.2026: bis 1,9 s, mal auf dieser, mal auf jener Seite). Nur ohne jeden Stand wird sofort gezählt.
 *
 * Schreibt die Person selbst etwas (jede Änderung läuft über Kontext::vorgang), verwirft veraltet() ihren Stand, und die
 * Reiter zählen beim Neuzeichnen nach dem Klick sofort frisch (30.11.2026). Was andere ändern, sieht man nach gut 30 Sekunden.
 */
final class Reiterzaehler
{
    private const int SEKUNDEN = 30;

    /** So lange darf ein veralteter Stand noch gezeigt werden, während im Hintergrund neu gezählt wird */
    private const int AUFHEBEN = 3600;

    /** Teilmengen einer anderen Liste desselben Reiters: im Hinweis genannt, nicht doppelt gezählt */
    private const array TEILMENGEN = ['Festschreibung überfällig', 'Buchungen ohne Beleg'];

    /** @return list<array{titel: string, anzahl: int}> */
    public static function listen(string $adresse): array
    {
        $konto = Auth::id();
        if ($konto === null || config('app.reiterzaehler') !== true) {
            return [];
        }
        $konto = (int) $konto;
        // Je Anfrage einmal aus dem Cache; an der Anfrage gemerkt, nicht statisch, damit nichts die Anfrage überlebt
        $merkmal = request()->attributes;
        $stand = $merkmal->get(self::schluessel($konto));
        if (! is_array($stand)) {
            $gespeichert = Cache::get(self::schluessel($konto));
            if (is_array($gespeichert) && is_array($gespeichert['stand'] ?? null)) {
                $stand = $gespeichert['stand'];
                if (now()->getTimestamp() - (int) ($gespeichert['um'] ?? 0) >= self::SEKUNDEN) {
                    self::nachDerAntwortZaehlen($konto);
                }
            } else {
                $stand = self::nachPfad(self::zaehlen($konto));
                self::speichern($konto, $stand);
            }
            $merkmal->set(self::schluessel($konto), $stand);
        }

        return $stand[self::pfad($adresse)] ?? [];
    }

    /** Stand der angemeldeten Person verwerfen, im Zwischenspeicher und an dieser Anfrage: Sie zählt beim nächsten Zeichnen frisch. */
    public static function veraltet(): void
    {
        $konto = Auth::id();
        if (! is_int($konto)) {
            return;
        }
        request()->attributes->remove(self::schluessel($konto));
        Cache::forget(self::schluessel($konto));
    }

    public static function anzahl(string $adresse): int
    {
        return array_sum(array_map(fn (array $l): int => in_array($l['titel'], self::TEILMENGEN, true) ? 0 : $l['anzahl'], self::listen($adresse)));
    }

    /** @param  list<array{titel: string, anzahl: int, url: string}>  $listen  frisch gezählt, von der Startseite */
    public static function erneuern(int $konto, array $listen): void
    {
        $stand = self::nachPfad($listen);
        request()->attributes->set(self::schluessel($konto), $stand);
        self::speichern($konto, $stand);
    }

    /** Je Anfrage höchstens einmal, und erst nachdem die Antwort beim Browser ist */
    private static function nachDerAntwortZaehlen(int $konto): void
    {
        $merkmal = 'reiterzaehler-nachher:'.$konto;
        if (request()->attributes->has($merkmal)) {
            return;
        }
        request()->attributes->set($merkmal, true);
        app()->terminating(function () use ($konto): void {
            self::speichern($konto, self::nachPfad(self::zaehlen($konto)));
        });
    }

    /** @param  array<string, list<array{titel: string, anzahl: int}>>  $stand */
    private static function speichern(int $konto, array $stand): void
    {
        Cache::put(self::schluessel($konto), ['stand' => $stand, 'um' => now()->getTimestamp()], self::AUFHEBEN);
    }

    /**
     * Ein Fehler beim Zählen darf keine Seite verhindern; er wird gemeldet, und die Zähler fehlen.
     *
     * @return list<array{titel: string, anzahl: int, url: string}>
     */
    private static function zaehlen(int $konto): array
    {
        try {
            return Arbeitslisten::fuer($konto);
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * @param  list<array{titel: string, anzahl: int, url: string}>  $listen
     * @return array<string, list<array{titel: string, anzahl: int}>>
     */
    private static function nachPfad(array $listen): array
    {
        $ergebnis = [];
        foreach ($listen as $l) {
            if ($l['anzahl'] > 0) {
                $ergebnis[self::pfad($l['url'])][] = ['titel' => $l['titel'], 'anzahl' => $l['anzahl']];
            }
        }

        return $ergebnis;
    }

    private static function pfad(string $adresse): string
    {
        return trim((string) parse_url($adresse, PHP_URL_PATH), '/');
    }

    private static function schluessel(int $konto): string
    {
        return 'reiterzaehler:'.$konto.':'.now()->toDateString();
    }
}
