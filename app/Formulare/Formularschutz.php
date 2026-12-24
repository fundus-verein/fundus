<?php

declare(strict_types=1);

namespace App\Formulare;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/**
 * Spamschutz der öffentlichen Formulare ohne Drittdienst (Fachkonzept 15.4): kein externes Captcha,
 * keine Skripte von fremden Servern. Drei einfache Hürden, die Automaten meist reißen, Menschen nie:
 *
 *   1. Ein verstecktes Feld („Webseite“), das nur ein Automat ausfüllt.
 *   2. Ein verschlüsselter Zeitstempel im Formular: Wer das Formular schneller als in
 *      MINDESTSEKUNDEN absendet oder erst nach HOECHSTSTUNDEN, muss es noch einmal absenden. Verschlüsselt,
 *      damit ein Automat den Stempel nicht selbst herstellen kann.
 *   3. Die Begrenzung je Absender (Route „throttle“) und je E-Mail-Adresse ({@see Formulareingaenge}).
 *
 * Nur das versteckte Feld verwirft still: Wer es ausfüllt, bekommt dieselbe Antwort wie alle anderen („Wir haben
 * Ihnen eine E-Mail geschickt“), damit ein Automat nicht lernt, woran er gescheitert ist. An der Zeit scheitern
 * dagegen auch Menschen (Formular lange offen, ein Feld verbessert und sofort wieder abgeschickt). Sie bekommen ihr
 * ausgefülltes Formular zurück mit der Bitte, es noch einmal abzusenden (Audit 22.12.2026, N1).
 *
 * Bewusst in Kauf genommen (Sicherheitsprüfung 19.11.2026, N12): Ein Zeitstempel ist nicht an eine Sitzung
 * gebunden und lässt sich bis HOECHSTSTUNDEN lang wiederverwenden. Ein Automat, der das Formular einmal
 * abruft, kann damit mehrfach senden. Das bremst Hürde 3 (Drossel je Absender und je Adresse), und jeder
 * Eingang gilt erst nach Bestätigung per Link an die angegebene Adresse. Eine Bindung an die Sitzung brächte
 * kaum mehr Schutz, verlangte aber ein Cookie für das öffentliche Formular.
 */
final class Formularschutz
{
    public const string FALLENFELD = 'webseite';

    public const string ZEITFELD = 'zeitstempel';

    public const int MINDESTSEKUNDEN = 4;

    public const int HOECHSTSTUNDEN = 6;

    private const string ZU_LANGE_OFFEN = 'Das Formular war sehr lange offen, deshalb haben wir es noch nicht angenommen. Bitte senden Sie es noch einmal ab.';

    /**
     * Der Wert für das versteckte Zeitfeld, wenn das Formular angezeigt wird.
     *
     * Kommt das Formular mit einer Meldung zurück, zählt die Zeit seit dem ersten Öffnen weiter: Wer nur ein Feld
     * verbessert und sofort wieder absendet, scheitert nicht erneut. Ist diese Zeit abgelaufen, beginnt sie neu, und
     * zwar so, dass das erneute Absenden gleich gelingt.
     */
    public static function zeitstempel(): string
    {
        $jetzt = now()->getTimestamp();
        $bisher = self::geoeffnet(old(self::ZEITFELD));
        $beginn = match (true) {
            $bisher === null => $jetzt,
            $jetzt - $bisher > self::HOECHSTSTUNDEN * 3600 => $jetzt - self::MINDESTSEKUNDEN,
            default => $bisher,
        };

        return Crypt::encryptString((string) $beginn);
    }

    /** Hat ein Automat das versteckte Feld ausgefüllt? Dann passiert nichts, aber die Antwort sieht aus wie immer. */
    public static function istAutomat(Request $request): bool
    {
        return filled($request->input(self::FALLENFELD));
    }

    /**
     * Zu schnell, zu spät oder ohne gültigen Zeitstempel abgeschickt: zurück zum ausgefüllten Formular.
     *
     * @throws ValidationException
     */
    public static function zeitPruefen(Request $request): void
    {
        $geoeffnet = self::geoeffnet($request->input(self::ZEITFELD));
        $dauer = $geoeffnet === null ? null : now()->getTimestamp() - $geoeffnet;
        if ($dauer === null || $dauer < self::MINDESTSEKUNDEN) {
            throw self::nochEinmal($request, 'Das ging sehr schnell, deshalb haben wir das Formular noch nicht angenommen. Bitte senden Sie es noch einmal ab.');
        }
        if ($dauer > self::HOECHSTSTUNDEN * 3600) {
            throw self::nochEinmal($request, self::ZU_LANGE_OFFEN);
        }
    }

    /**
     * Die Sitzung ist abgelaufen, während das Formular offen war (SESSION_LIFETIME ist kürzer als HOECHSTSTUNDEN).
     * Statt der Fehlerseite 419 kommt das ausgefüllte Formular zurück. Angenommen wird dabei nichts.
     *
     * @return ValidationException|null null, wenn die Anfrage kein öffentliches Formular mit Zeitfeld ist
     */
    public static function sitzungAbgelaufen(Request $request): ?ValidationException
    {
        return $request->is('formulare/*') && $request->has(self::ZEITFELD) && ! self::istAutomat($request)
            ? self::nochEinmal($request, self::ZU_LANGE_OFFEN)
            : null;
    }

    /** Als Prüffehler, damit die Eingaben erhalten bleiben, die Bankdaten aber nicht (bootstrap/app.php, dontFlash) */
    private static function nochEinmal(Request $request, string $meldung): ValidationException
    {
        return ValidationException::withMessages([self::ZEITFELD => $meldung])->redirectTo($request->url());
    }

    /** Wann das Formular geöffnet wurde, oder null bei fehlendem oder gefälschtem Stempel */
    private static function geoeffnet(mixed $stempel): ?int
    {
        if (! is_string($stempel) || $stempel === '') {
            return null;
        }
        try {
            return (int) Crypt::decryptString($stempel);
        } catch (DecryptException) {
            return null;
        }
    }
}
