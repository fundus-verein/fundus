<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Rechnungen\Girocodeerzeugung;
use Illuminate\Mail\Message;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Was beim Verschicken einer E-Mail an Dateien mitgeht (Fachkonzept 5.4.0, 11.3, 15.4):
 *
 *  - das Vereinslogo als eingebettetes Bild. Der Rahmen (Textsatz::email) verweist mit „cid:vereinslogo-<Version>.png“
 *    darauf; hier wird genau diese Dokumentversion verkleinert eingebettet. So lädt keine Mail ein Bild von einem
 *    Server nach (kein Zählpixel, keine Warnung „Bilder blockiert“), und die festgehaltene Mail zeigt immer ihr Logo.
 *  - die Anhänge (Anlagen::teile), als normale Dateianhänge.
 *
 * Für die Vorschau im Browser gibt es kein „cid:“: Dort steht das Logo als data:-Adresse (die CSP erlaubt img-src data:).
 */
final class Mailanhaenge
{
    /** Erkennt den Logo-Verweis im HTML: Dokumentversion und Endung */
    private const string LOGO_MUSTER = '/cid:'.Erscheinungsbild::MAIL_LOGO_NAME.'-(\d+)\.(png|jpg)/';

    /**
     * Logo einbetten (falls die Mail darauf verweist) und Anhänge anhängen.
     *
     * @param  list<array{name: string, mime: string, inhalt: string}>  $anlagen
     */
    public static function anhaengen(Message $m, string $html, array $anlagen = []): void
    {
        $logo = self::logo($html);
        if ($logo !== null) {
            $m->embedData($logo['inhalt'], $logo['name'], $logo['mime']);
        }
        foreach (self::girocodes($html) as $code) {
            $m->embedData($code['inhalt'], $code['name'], 'image/png');
        }
        foreach ($anlagen as $anlage) {
            $m->attachData($anlage['inhalt'], $anlage['name'], ['mime' => $anlage['mime']]);
        }
    }

    /** Wie anhaengen(), für Laravels Benachrichtigungen (MailMessage::withSymfonyMessage), nur das Logo */
    public static function symfony(Email $mail, string $html): void
    {
        $logo = self::logo($html);
        if ($logo !== null) {
            $mail->addPart(new DataPart($logo['inhalt'], $logo['name'], $logo['mime'])->asInline());
        }
    }

    /** Die Mail für die Vorschau im Browser: Logo als data:-Adresse statt Content-ID */
    public static function fuerBrowser(string $html): string
    {
        foreach (self::girocodes($html) as $code) {
            $html = str_replace('cid:'.$code['name'], 'data:image/png;base64,'.base64_encode($code['inhalt']), $html);
        }
        $logo = self::logo($html);
        if ($logo === null) {
            return $html;
        }

        return (string) preg_replace(self::LOGO_MUSTER, 'data:'.$logo['mime'].';base64,'.base64_encode($logo['inhalt']), $html);
    }

    /**
     * GiroCodes der Mail (Girocodeerzeugung::mailblock): Das Bild entsteht aus dem Inhalt, der am Bild steht, beim Versand und in
     * jeder Vorschau neu. Gespeichert wird kein Bild, und nichts wird nachgeladen.
     *
     * @return list<array{name: string, inhalt: string}>
     */
    private static function girocodes(string $html): array
    {
        $codes = [];
        preg_match_all('/data-girocode="([A-Za-z0-9+\/=]+)"/', $html, $treffer);
        foreach (array_unique($treffer[1]) as $kodiert) {
            $inhalt = (string) base64_decode($kodiert, true);
            $name = Girocodeerzeugung::bildname($inhalt);
            if (str_starts_with($inhalt, "BCD\n") && str_contains($html, 'cid:'.$name)) {
                $codes[] = ['name' => $name, 'inhalt' => Girocodeerzeugung::png($inhalt)];
            }
        }

        return $codes;
    }

    /** @return array{version_id: int, name: string, mime: string, inhalt: string}|null */
    private static function logo(string $html): ?array
    {
        return preg_match(self::LOGO_MUSTER, $html, $treffer) === 1 ? Erscheinungsbild::mailLogoAusVersion((int) $treffer[1]) : null;
    }
}
