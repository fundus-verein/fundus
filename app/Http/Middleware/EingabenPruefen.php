<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Weist Eingaben mit NUL-Byte oder ungültigem UTF-8 ab, bevor sie Validierung, Dienste oder Datenbank erreichen
 * (Fuzzing 30.11.2026, F1 und F10).
 *
 * Warum an einer Stelle: PostgreSQL nimmt in text kein NUL an und in jsonb kein \u0000, PDO schneidet Parameter am
 * NUL sogar still ab, und Laravels Datumsregeln werfen bei NUL einen ValueError. Jede dieser Stellen endete für
 * einen anonymen Besucher der öffentlichen Formulare mit Fehler 500. Kein Mensch tippt ein NUL-Byte oder schickt
 * ungültiges UTF-8 aus einem Browserformular; wer es tut, bekommt eine schlichte 400 statt eines Serverfehlers.
 *
 * Geprüft werden Schlüssel und Werte aller Eingaben (Formular, Query, JSON, also auch Livewire). Hochgeladene
 * Dateien sind keine Eingaben in diesem Sinn; ihr Inhalt darf binär sein.
 */
final class EingabenPruefen
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! self::sauber($request->query->all()) || ! self::sauber($request->request->all())
            || ($request->isJson() && ! self::sauber($request->json()->all()))) {
            abort(400, 'Die Eingabe enthält ungültige Zeichen.');
        }

        return $next($request);
    }

    /** Keine NUL-Bytes, nur gültiges UTF-8, auch in Schlüsseln und verschachtelten Listen. */
    public static function sauber(mixed $wert): bool
    {
        if (is_array($wert)) {
            foreach ($wert as $schluessel => $teil) {
                if (! self::sauber((string) $schluessel) || ! self::sauber($teil)) {
                    return false;
                }
            }

            return true;
        }

        return ! is_string($wert) || (! str_contains($wert, "\0") && mb_check_encoding($wert, 'UTF-8'));
    }
}
