<?php

declare(strict_types=1);

namespace App\Postfach;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use ZBateson\MailMimeParser\Header\AddressHeader;
use ZBateson\MailMimeParser\Header\DateHeader;
use ZBateson\MailMimeParser\IMessage;
use ZBateson\MailMimeParser\MailMimeParser;
use ZBateson\MailMimeParser\Message\IMessagePart;

/**
 * Eine Mail aus dem Vereinspostfach zum Ansehen aufbereiten (Fachkonzept 11.6): Kopf, Text, HTML,
 * Anhänge, bei Rückläufern der Zustellbericht und die eingebettete Originalmail. Gelesen wird bei
 * jedem Ansehen aus der unveränderten .eml im DMS; gespeichert wird nichts.
 *
 * Sicherheit (TOMs, 21.11.2026): Eine fremde Mail ist
 * Fremdinhalt. Das HTML läuft dreifach gesichert:
 *  1. Ein Sanitizer (symfony/html-sanitizer, Erlaubnisliste) entfernt Skripte, Formulare, Rahmen,
 *     Ereignis-Attribute und jede Adresse außer http(s)/mailto bei Links und data: bei Bildern.
 *     Bilder von fremden Servern fallen damit weg (keine Zählpixel); eingebettete Bilder (cid:)
 *     setzt Fundus vorher selbst als data:-Adresse ein, nur echte Bildtypen.
 *  2. rahmen() setzt das Ergebnis in ein eigenes Dokument mit eigener CSP (nichts nachladen).
 *  3. Die Oberfläche zeigt es nur in einem iframe mit leerem `sandbox` (keine Skripte, keine
 *     Formulare, keine Popups, eigener Ursprung).
 */
final class Mailansicht
{
    /** Wie tief eingebettete Mails aufgelöst werden (Rückläufer mit Original: 1) */
    public const int TIEFE = 3;

    /** Größere eingebettete Bilder bleiben als Anhang stehen, statt das Dokument aufzublähen */
    public const int BILD_HOECHSTGROESSE = 2_000_000;

    private const string RAHMEN_CSP = "default-src 'none'; img-src data:; style-src 'unsafe-inline'";

    public function lesen(string $roh, int $tiefe = 0, string $vorsilbe = ''): Mailinhalt
    {
        $nachricht = new MailMimeParser()->parse($roh, false);

        $anhaenge = [];
        $bericht = [];
        $originalkopf = null;
        $original = null;
        foreach ($nachricht->getAllAttachmentParts() as $i => $teil) {
            $pfad = $vorsilbe.($i + 1);
            $mime = strtolower($teil->getContentType());
            if ($mime === 'message/delivery-status') {
                $bericht = $this->bericht((string) $teil->getContent());

                continue;
            }
            if ($mime === 'text/rfc822-headers') {
                $originalkopf = trim((string) $teil->getContent());

                continue;
            }
            if ($mime === 'message/rfc822' && $original === null && $tiefe < self::TIEFE) {
                $original = $this->lesen((string) $teil->getContent(), $tiefe + 1, $pfad.'.');
            }
            $anhaenge[] = [
                'pfad' => $pfad,
                'dateiname' => $this->dateiname($teil, $pfad),
                'mime' => $mime,
                'groesse' => strlen((string) $teil->getContent()),
                // Eine angehängte Mail ist nie „im Text“, auch wenn der Server keine Content-Disposition setzt
                'eingebettet' => $mime !== 'message/rfc822' && strtolower((string) $teil->getContentDisposition()) === 'inline',
            ];
        }

        $rohHtml = $nachricht->getHtmlContent();
        $html = null;
        $externeBilder = false;
        if ($rohHtml !== null && trim($rohHtml) !== '') {
            $externeBilder = preg_match('/<img\b[^>]*\bsrc\s*=\s*["\']?\s*(https?:)?\/\//i', $rohHtml) === 1;
            // Erst die eigenen eingebetteten Bilder einsetzen, dann bereinigen: Der Sanitizer kennt kein cid:
            $html = self::rahmen(self::bereinigen($this->bilderEinsetzen($nachricht, $rohHtml)));
        }
        $text = $nachricht->getTextContent();
        if ($text === null || trim($text) === '') {
            $text = $rohHtml === null ? '' : self::alsText($rohHtml);
        }

        return new Mailinhalt(
            kopf: $this->kopf($nachricht),
            text: trim(str_replace("\r\n", "\n", $text)),
            html: $html,
            externeBilder: $externeBilder,
            anhaenge: $anhaenge,
            bericht: $bericht,
            originalkopf: $originalkopf,
            original: $original,
        );
    }

    /**
     * Eine Anlage zum Herunterladen, auch aus einer eingebetteten Mail („2.1“: erste Anlage der Mail in Anlage 2).
     *
     * @return ?array{dateiname: string, mime: string, inhalt: string}
     */
    public function anhang(string $roh, string $pfad): ?array
    {
        if (preg_match('/^\d+(\.\d+){0,'.self::TIEFE.'}$/', $pfad) !== 1) {
            return null;
        }
        $nummern = array_map('intval', explode('.', $pfad));
        $teil = null;
        foreach ($nummern as $stufe => $nummer) {
            if ($stufe > 0) {
                if ($teil === null || strtolower($teil->getContentType()) !== 'message/rfc822') {
                    return null;
                }
                $roh = (string) $teil->getContent();
            }
            $teil = new MailMimeParser()->parse($roh, false)->getAttachmentPart($nummer - 1);
        }
        if ($teil === null) {
            return null;
        }

        return ['dateiname' => $this->dateiname($teil, $pfad), 'mime' => strtolower($teil->getContentType()), 'inhalt' => (string) $teil->getContent()];
    }

    /** HTML einer fremden Mail auf eine Erlaubnisliste kürzen (siehe Klassenkommentar, Stufe 1) */
    public static function bereinigen(string $html): string
    {
        $einstellung = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            // Mailprogramme gestalten fast nur über style-Attribute; CSS kann im sandbox-Rahmen nichts ausführen,
            // und Nachladen (url(...)) verbietet die CSP des Rahmens
            ->allowAttribute('style', '*')
            // Tabellen-Layout älterer Mailprogramme
            ->allowAttribute('bgcolor', '*')->allowAttribute('align', '*')->allowAttribute('valign', '*')
            ->allowAttribute('border', '*')->allowAttribute('cellpadding', '*')->allowAttribute('cellspacing', '*')
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks(false)
            ->allowMediaSchemes(['data'])
            ->allowRelativeMedias(false)
            ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
            ->forceAttribute('a', 'target', '_blank')
            ->withMaxInputLength(5_000_000);

        return new HtmlSanitizer($einstellung)->sanitize($html);
    }

    /**
     * Ein eigenes HTML-Dokument für `srcdoc`, mit eigener CSP: nichts nachladen, keine Skripte (Stufe 2).
     * `img{max-width:100%}` hält breite Bilder eingehender Mails im Rahmen. Das Vereinslogo steht im Mailrahmen von Fundus
     * (mail/rahmen.blade.php) aber in einer Zelle mit width="1%"; dort ließ die Regel es auf null Breite schrumpfen, und
     * die Vorschau zeigte kein Logo, obwohl die Mail es trägt (27.11.2026). Darum gilt dort die Höhe aus dem Rahmen.
     */
    public static function rahmen(string $body): string
    {
        return '<!doctype html><html><head><meta charset="utf-8">'
            .'<meta http-equiv="Content-Security-Policy" content="'.self::RAHMEN_CSP.'">'
            .'<style>body{font-family:Inter,system-ui,sans-serif;font-size:14px;line-height:1.4;margin:.75rem;color:#111;background:#fff;overflow-wrap:anywhere}img{max-width:100%;height:auto}td[width="1%"]>img[height="48"]{max-width:none;width:auto;height:48px}table{max-width:100%}</style>'
            .'</head><body>'.$body.'</body></html>';
    }

    /** Lesbarer Text aus HTML, wenn die Mail keinen Textteil hat (Umschalter „Text“) */
    public static function alsText(string $html): string
    {
        $html = (string) preg_replace('#<(script|style|head)\b.*?</\1>#is', '', $html);
        $html = (string) preg_replace('#<br\s*/?>#i', "\n", $html);
        $html = (string) preg_replace('#</(p|div|tr|li|h[1-6]|table)>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace("/\n{3,}/", "\n\n", (string) preg_replace('/[ \t]+/', ' ', $text)));
    }

    /** @return array<string, string> */
    private function kopf(IMessage $nachricht): array
    {
        $kopf = [];
        foreach (['From' => 'Von', 'To' => 'An', 'Cc' => 'Kopie'] as $name => $titel) {
            $feld = $nachricht->getHeader($name);
            $wert = $feld instanceof AddressHeader ? $feld->getDecodedValue() : (string) $nachricht->getHeaderValue($name);
            if (trim($wert) !== '') {
                $kopf[$titel] = trim($wert);
            }
        }
        $datum = $nachricht->getHeader('Date');
        if ($datum instanceof DateHeader && $datum->getDateTime() !== null) {
            $kopf['Datum'] = \DateTimeImmutable::createFromInterface($datum->getDateTime())
                ->setTimezone(new \DateTimeZone((string) config('app.timezone')))->format('d.m.Y H:i');
        }
        $kopf['Betreff'] = trim((string) ($nachricht->getHeaderValue('Subject') ?? '')) ?: '(ohne Betreff)';

        return $kopf;
    }

    /**
     * Je Empfänger ein Block (RFC 3464); der erste Block betrifft die Mail als Ganzes und fällt weg.
     *
     * @return list<array{empfaenger: string, ergebnis: string, status: ?string, grund: ?string}>
     */
    private function bericht(string $inhalt): array
    {
        $liste = [];
        foreach (preg_split('/\R{2,}/', trim($inhalt)) ?: [] as $block) {
            $felder = Mailleser::felder($block);
            $empfaenger = $felder['final-recipient'] ?? $felder['original-recipient'] ?? null;
            if ($empfaenger === null) {
                continue;
            }
            $status = isset($felder['status']) ? trim($felder['status']) : null;
            $liste[] = [
                'empfaenger' => trim((string) preg_replace('/^[a-z0-9-]+;\s*/i', '', $empfaenger), " <>\t"),
                'ergebnis' => match (strtolower($felder['action'] ?? '')) {
                    'failed' => $status !== null && str_starts_with($status, '4') ? 'vorläufig gescheitert' : 'nicht zugestellt',
                    'delayed' => 'verzögert, der Server versucht es weiter',
                    'delivered' => 'zugestellt',
                    'relayed', 'expanded' => 'weitergeleitet',
                    default => $felder['action'] ?? 'unbekannt',
                },
                'status' => $status,
                'grund' => isset($felder['diagnostic-code']) ? (string) preg_replace('/^[a-z]+;\s*/i', '', $felder['diagnostic-code']) : null,
            ];
        }

        return $liste;
    }

    /** cid:-Bilder der Mail selbst als data:-Adresse einsetzen; alles andere bleibt leer */
    private function bilderEinsetzen(IMessage $nachricht, string $html): string
    {
        return (string) preg_replace_callback('/\bsrc\s*=\s*(["\']?)cid:([^"\'\s>]+)\1/i', function (array $treffer) use ($nachricht): string {
            $teil = $nachricht->getPartByContentId(html_entity_decode($treffer[2]));
            $mime = $teil === null ? '' : strtolower($teil->getContentType());
            $inhalt = $teil === null ? '' : (string) $teil->getContent();
            if (! in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true) || $inhalt === '' || strlen($inhalt) > self::BILD_HOECHSTGROESSE) {
                return 'src=""';
            }

            return 'src="data:'.$mime.';base64,'.base64_encode($inhalt).'"';
        }, $html);
    }

    private function dateiname(IMessagePart $teil, string $pfad): string
    {
        $name = trim((string) $teil->getFilename());
        if ($name === '') {
            return strtolower($teil->getContentType()) === 'message/rfc822' ? 'mail-'.$pfad.'.eml' : 'anlage-'.$pfad;
        }

        // Nur der Name, nie ein Pfad; Steuerzeichen raus (Content-Disposition)
        return mb_substr((string) preg_replace('/[\x00-\x1F\x7F"\\\\\/]/u', '_', basename(str_replace('\\', '/', $name))), 0, 200);
    }
}
