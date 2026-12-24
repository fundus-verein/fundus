<?php

declare(strict_types=1);

namespace App\Support\Pdf;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Ein gerade erzeugtes PDF (Briefvorschau, Briefstapel) kurz bereithalten, damit der Browser es selbst anzeigt,
 * statt es herunterzuladen (Wunsch 20.11.2026). Livewire kann Dateien nur als Download liefern; darum legt
 * die Seite das PDF hier ab und zeigt es über eine eigene Adresse (PdfVorschau) im Dialog an.
 *
 * Der Inhalt liegt verschlüsselt im Cache (Briefe enthalten Anschriften), gilt 30 Minuten und nur für die
 * Person, die ihn erzeugt hat. Wer den Schlüssel errät, sieht ohne dieselbe Anmeldung nichts.
 */
final class Vorschau
{
    private const int MINUTEN = 30;

    /** @return string Schlüssel für die Adresse der Vorschau */
    public static function ablegen(string $pdf, string $dateiname, int $userId): string
    {
        $schluessel = Str::random(40);
        Cache::put(self::cacheSchluessel($schluessel), [
            'user' => $userId,
            'dateiname' => $dateiname,
            'pdf' => Crypt::encryptString(base64_encode($pdf)),
        ], now()->addMinutes(self::MINUTEN));

        return $schluessel;
    }

    /** @return array{dateiname: string, pdf: string}|null null, wenn abgelaufen oder von jemand anderem */
    public static function holen(string $schluessel, int $userId): ?array
    {
        $eintrag = Cache::get(self::cacheSchluessel($schluessel));
        if (! is_array($eintrag) || ($eintrag['user'] ?? null) !== $userId) {
            return null;
        }

        return [
            'dateiname' => (string) $eintrag['dateiname'],
            'pdf' => (string) base64_decode(Crypt::decryptString((string) $eintrag['pdf']), true),
        ];
    }

    private static function cacheSchluessel(string $schluessel): string
    {
        return 'pdf-vorschau:'.$schluessel;
    }
}
