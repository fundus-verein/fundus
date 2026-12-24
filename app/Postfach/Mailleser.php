<?php

declare(strict_types=1);

namespace App\Postfach;

use ZBateson\MailMimeParser\Header\AddressHeader;
use ZBateson\MailMimeParser\Header\DateHeader;
use ZBateson\MailMimeParser\Header\IdHeader;
use ZBateson\MailMimeParser\IMessage;
use ZBateson\MailMimeParser\MailMimeParser;

/**
 * Liest eine rohe Mail (Kopf und Körper, wie der Server sie liefert) mit mail-mime-parser. Die
 * Bibliothek löst Kodierungen (Umlaute im Betreff, base64-Anhänge) auf; Fundus bewertet nur das
 * Ergebnis. Die Mail selbst bleibt unverändert als .eml im DMS, hier wird nichts umgeschrieben.
 */
final class Mailleser
{
    public function lesen(string $roh): Mail
    {
        $nachricht = new MailMimeParser()->parse($roh, false);

        $von = $nachricht->getHeader('From');
        $adresse = null;
        $name = null;
        if ($von instanceof AddressHeader) {
            $adresse = $this->saeubern((string) $von->getEmail());
            $name = $this->saeubern((string) $von->getPersonName());
        }

        $datum = $nachricht->getHeader('Date');
        $gesendet = null;
        if ($datum instanceof DateHeader) {
            $gesendet = self::zeitpunkt($datum->getDateTime());
        }

        $referenzen = $this->ids($nachricht, 'References');
        $antwortAuf = $this->ids($nachricht, 'In-Reply-To')[0] ?? null;
        // Manche Programme setzen nur References; der letzte Eintrag ist dann die Mail, auf die geantwortet wird
        $antwortAuf ??= $referenzen === [] ? null : $referenzen[array_key_last($referenzen)];

        $absender = $adresse === null ? null : mb_strtolower($adresse);
        $bericht = $this->zustellbericht($nachricht, $antwortAuf, $referenzen);

        return new Mail(
            messageId: $this->ids($nachricht, 'Message-ID')[0] ?? 'sha256:'.hash('sha256', $roh),
            absenderAdresse: $absender,
            absenderName: $name,
            betreff: $this->saeubern((string) ($nachricht->getHeaderValue('Subject') ?? '')) ?? '',
            gesendetAm: $gesendet,
            inAntwortAuf: $antwortAuf,
            referenzen: $referenzen,
            anhaenge: $this->anhaenge($nachricht),
            art: $bericht !== null || $this->vomPostmaster($absender) ? 'zustellfehler' : $this->artDerAutomatik($nachricht),
            zustellbericht: $bericht,
        );
    }

    /**
     * Ein Zustellbericht nach RFC 3464 (multipart/report mit message/delivery-status). Nur er darf
     * später eine Adresse als unzustellbar markieren; ein Rückläufer ohne diese Struktur bleibt
     * eine Mail vom Postmaster, die ein Mensch liest.
     *
     * @param  list<string>  $referenzen
     */
    private function zustellbericht(IMessage $nachricht, ?string $antwortAuf, array $referenzen): ?Zustellbericht
    {
        $status = $nachricht->getPartByMimeType('message/delivery-status');
        if ($status === null) {
            return null;
        }

        $empfaenger = [];
        $endgueltig = false;
        $codes = [];
        $gruende = [];
        // Je Empfänger ein Block, getrennt durch eine Leerzeile; der erste Block betrifft die Mail als Ganzes
        foreach (preg_split('/\R{2,}/', trim((string) $status->getContent())) ?: [] as $block) {
            $felder = self::felder($block);
            if (! isset($felder['final-recipient']) && ! isset($felder['original-recipient'])) {
                continue;
            }
            $aktion = strtolower($felder['action'] ?? '');
            $code = $felder['status'] ?? null;
            if ($aktion !== 'failed') {
                continue;
            }
            // Ohne Statuscode gilt „failed“ als endgültig; mit Code zählt nur 5.x.x
            if ($code === null || str_starts_with(trim($code), '5')) {
                $endgueltig = true;
                $adresse = preg_replace('/^[a-z]+;\s*/i', '', $felder['final-recipient'] ?? $felder['original-recipient'] ?? '');
                $adresse = mb_strtolower(trim((string) $adresse, " <>\t"));
                if ($adresse !== '') {
                    $empfaenger[] = $adresse;
                }
            }
            if ($code !== null) {
                $codes[] = trim($code);
            }
            if (isset($felder['diagnostic-code'])) {
                $gruende[] = preg_replace('/^[a-z]+;\s*/i', '', $felder['diagnostic-code']);
            }
        }

        // Die Kennung der Originalmail steht im angehängten Original oder im Kopf davon; viele Server setzen sie
        // zusätzlich als In-Reply-To
        $original = (string) ($nachricht->getPartByMimeType('message/rfc822')?->getContent()
            ?? $nachricht->getPartByMimeType('text/rfc822-headers')?->getContent() ?? '');
        $id = preg_match('/^Message-ID:\s*<?([^>\s]+)>?/mi', $original, $m) === 1 ? $m[1] : ($antwortAuf ?? ($referenzen === [] ? null : $referenzen[array_key_last($referenzen)]));

        $grund = trim(implode(' | ', array_unique($gruende)));

        return new Zustellbericht(
            urspruenglicheMessageId: $id,
            empfaenger: array_values(array_unique($empfaenger)),
            endgueltig: $endgueltig,
            status: $codes === [] ? null : $codes[0],
            grund: $grund === '' ? null : mb_substr($grund, 0, 500),
        );
    }

    /**
     * Kopfzeilen eines Blocks als Namen (klein) und Werte; Fortsetzungszeilen werden angehängt.
     *
     * @return array<string, string>
     */
    public static function felder(string $block): array
    {
        $felder = [];
        $name = null;
        foreach (preg_split('/\R/', $block) ?: [] as $zeile) {
            if (preg_match('/^([A-Za-z-]+):\s*(.*)$/', $zeile, $m) === 1) {
                $name = strtolower($m[1]);
                $felder[$name] = trim($m[2]);
            } elseif ($name !== null && preg_match('/^\s+\S/', $zeile) === 1) {
                $felder[$name] .= ' '.trim($zeile);
            }
        }

        return $felder;
    }

    private function vomPostmaster(?string $absender): bool
    {
        return $absender !== null && preg_match('/^(mailer-daemon|postmaster)@/', $absender) === 1;
    }

    /** Abwesenheitsnotiz oder sonstige Automatik, erkennbar an den Kopfzeilen nach RFC 3834 */
    private function artDerAutomatik(IMessage $nachricht): string
    {
        $automatisch = strtolower(trim((string) $nachricht->getHeaderValue('Auto-Submitted', '')));
        $vorrang = strtolower(trim((string) $nachricht->getHeaderValue('Precedence', '')));
        $betreff = trim((string) ($nachricht->getHeaderValue('Subject') ?? ''));

        if (str_starts_with($automatisch, 'auto-replied') || $vorrang === 'auto_reply'
            || $nachricht->getHeader('X-Autoreply') !== null || $nachricht->getHeader('X-Autorespond') !== null
            || preg_match('/^(automatische antwort|abwesenheit|auto-?reply|automatic reply|out of office)\b/iu', $betreff) === 1) {
            return 'abwesenheit';
        }
        if (($automatisch !== '' && $automatisch !== 'no') || in_array($vorrang, ['bulk', 'junk', 'list'], true)) {
            return 'automatisch';
        }

        return 'normal';
    }

    /** @return list<string> */
    private function ids(IMessage $nachricht, string $kopf): array
    {
        $eintrag = $nachricht->getHeader($kopf);
        if (! $eintrag instanceof IdHeader) {
            return [];
        }

        return array_values(array_filter(
            array_map(fn (string $id): string => $this->saeubern($id) ?? '', $eintrag->getIds()),
            fn (string $id): bool => $id !== '',
        ));
    }

    /** @return list<Mailanhang> */
    private function anhaenge(IMessage $nachricht): array
    {
        $liste = [];
        $nummer = 0;
        foreach ($nachricht->getAllAttachmentParts() as $teil) {
            $nummer++;
            $liste[] = new Mailanhang(
                // Anlagen ohne Namen (z. B. angehängte Mails) bekommen einen, damit sie sich ablegen lassen
                dateiname: $this->saeubern((string) $teil->getFilename()) ?? 'anlage-'.$nummer,
                mime: $this->saeubern((string) $teil->getContentType()),
                inhalt: (string) $teil->getContent(),
                eingebettet: strtolower((string) $teil->getContentDisposition()) === 'inline',
            );
        }

        return $liste;
    }

    /**
     * Ohne NUL-Bytes und nur gültiges UTF-8 (Fuzzing 30.11.2026, F2/F10): PDO schneidet einen Parameter am NUL still ab
     * (aus „erika@example.org\0.evil“ wurde „erika@example.org“), und im text[]-Literal der Referenzen blieb danach das
     * Anführungszeichen offen. Ungültige Bytes aus rohen 8-Bit-Köpfen werden ersetzt statt die Mail abzulehnen.
     */
    private function saeubern(string $wert): ?string
    {
        $wert = trim(str_replace("\0", '', mb_scrub($wert, 'UTF-8')));

        return $wert === '' ? null : $wert;
    }

    /**
     * Der Sendezeitpunkt, wenn er sich speichern lässt (Fuzzing 30.11.2026, F2). PostgreSQL kennt kein Jahr 0 und
     * keinen Zeitzonenversatz über ±15:59; eine Mail mit „Date: … 0000“ oder „+2027“ scheiterte deshalb beim Speichern,
     * blieb beim Abruf für immer im Posteingang und ließ sich auch nicht hochladen. Ein zu großer Versatz wird nach UTC
     * umgerechnet (derselbe Zeitpunkt), ein unbrauchbares Jahr ist kein Grund, die Mail abzulehnen: Er fehlt dann.
     */
    private static function zeitpunkt(mixed $zeit): ?\DateTimeImmutable
    {
        if (! $zeit instanceof \DateTimeInterface) {
            return null;
        }
        $zeit = \DateTimeImmutable::createFromInterface($zeit);
        if (abs($zeit->getOffset()) >= 16 * 3600) {
            $zeit = $zeit->setTimezone(new \DateTimeZone('UTC'));
        }
        $jahr = (int) $zeit->setTimezone(new \DateTimeZone('UTC'))->format('Y');

        return $jahr >= 1 && $jahr <= 9999 && (int) $zeit->format('Y') >= 1 ? $zeit : null;
    }
}
