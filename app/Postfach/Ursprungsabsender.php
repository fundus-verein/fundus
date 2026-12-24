<?php

declare(strict_types=1);

namespace App\Postfach;

use App\Kommunikation\Korrespondenz;
use Illuminate\Support\Facades\DB;

/**
 * Wer hat eine Mail ursprünglich geschrieben? (5.12.2026)
 *
 * Kündigungen und andere Schreiben kommen oft an eine andere Adresse und werden an das Postfach des Vereins weitergeleitet.
 * Absender ist dann die weiterleitende Person, nicht das Mitglied. Diese Klasse findet den ursprünglichen Absender:
 *
 *   1. Hängt die Originalmail an (message/rfc822, „als Anlage weiterleiten“), steht er in ihrem Kopf.
 *   2. Sonst sucht sie im Text nach dem Block, den Mailprogramme beim Weiterleiten einfügen („-------- Weitergeleitete
 *      Nachricht --------“, „Forwarded message“, „Ursprüngliche Nachricht“, „Begin forwarded message“) und darin nach
 *      „Von:“ bzw. „From:“.
 *
 * Wie bei der Absenderzuordnung ist das ein Hinweis, keine Feststellung: Ein Text lässt sich beliebig schreiben. Darum
 * bestätigt ein Mensch die Zuordnung (Eingangsmails::partnerBestaetigen) und sieht dazu, ob die Adresse zum Partner passt.
 */
final class Ursprungsabsender
{
    /** Zeilen, mit denen Mailprogramme eine weitergeleitete Nachricht im Text einleiten */
    private const string MARKE = '/^[\s>*_-]*(-{2,}\s*)?(weitergeleitete nachricht|forwarded message|original message|urspr(ü|ue)ngliche nachricht|begin forwarded message|anfang der weitergeleiteten nachricht)\b.*$/imu';

    private const string VON = '/^[\s>*]*(von|from)\s*:\s*\**\s*(.+)$/imu';

    private const string ADRESSE = '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/u';

    /** Betreff einer Weiterleitung */
    private const string WEITERLEITUNG = '/^\s*(wg|fwd?|weitergeleitet)\s*:/iu';

    /**
     * Die Adresse des ursprünglichen Absenders, wenn die Mail eine Weiterleitung ist und er sich von $absender unterscheidet
     */
    public function adresse(Mailinhalt $inhalt, ?string $absender, string $betreff = ''): ?string
    {
        $absender = mb_strtolower(trim((string) $absender));
        $kandidat = null;
        if ($inhalt->original !== null && isset($inhalt->original->kopf['Von'])) {
            $kandidat = self::ersteAdresse($inhalt->original->kopf['Von']);
        } elseif (preg_match(self::MARKE, $inhalt->text, $marke, PREG_OFFSET_CAPTURE) === 1 || preg_match(self::WEITERLEITUNG, $betreff) === 1) {
            $ab = isset($marke[0]) ? (int) $marke[0][1] : 0;
            if (preg_match(self::VON, substr($inhalt->text, $ab), $von) === 1) {
                $kandidat = self::ersteAdresse($von[2]);
            }
        }

        return $kandidat === null || $kandidat === $absender ? null : $kandidat;
    }

    /**
     * Wer die Mail ursprünglich geschrieben hat: Adresse und, wenn bekannt, Name („Kim Muster <kim@…>“). Bei einer Weiterleitung
     * aus Originalmail bzw. „Von:“-Zeile, sonst aus dem Kopf der Mail. Für die Kündigung aus dem Posteingang (9.12.2026):
     * Ist die Adresse unbekannt, schlägt Fundus Mitglieder nach dem Namen vor.
     *
     * @return array{adresse: ?string, name: ?string, weitergeleitet: bool}|null null, wenn es die Mail nicht gibt
     */
    public function absender(int $mailId, int $userId): ?array
    {
        $mail = DB::table('eingangsmail')->where('id', $mailId)->first(['absender_adresse', 'absender_name', 'betreff']);
        $daten = $mail === null ? null : app(Korrespondenz::class)->eingangsmail($mailId, $userId);
        if ($mail === null || $daten === null) {
            return null;
        }
        $absender = $mail->absender_adresse === null ? null : mb_strtolower((string) $mail->absender_adresse);
        $ursprung = $this->adresse($daten['inhalt'], $absender, (string) $mail->betreff);
        if ($ursprung === null) {
            return ['adresse' => $absender, 'name' => self::name((string) $mail->absender_name), 'weitergeleitet' => false];
        }
        $zeile = $daten['inhalt']->original->kopf['Von'] ?? null;
        if ($zeile === null && preg_match(self::MARKE, $daten['inhalt']->text, $marke, PREG_OFFSET_CAPTURE) === 1
            && preg_match(self::VON, substr($daten['inhalt']->text, (int) $marke[0][1]), $von) === 1) {
            $zeile = $von[2];
        }

        return ['adresse' => $ursprung, 'name' => self::name((string) preg_replace('/[<\[(].*$/u', '', (string) $zeile)), 'weitergeleitet' => true];
    }

    /** Nur ein Name, keine Adresse; Anführungszeichen und Sternchen (Fettdruck) weg */
    private static function name(string $text): ?string
    {
        $name = trim(preg_replace(self::ADRESSE, '', $text) ?? '', " \t\n\r\0\x0B\"'*<>[]()");

        return mb_strlen($name) < 3 ? null : $name;
    }

    /**
     * Passt die Adresse zu einer heute gültigen E-Mail-Adresse des Partners?
     *
     * @return array{passt: bool, bekannt: list<string>}
     */
    public function vergleich(int $partnerId, string $adresse): array
    {
        $bekannt = array_values(array_unique(array_map(fn (\stdClass $z): string => mb_strtolower((string) $z->adresse),
            DB::select('select adresse from partner_email(?, current_date) order by rang', [$partnerId]))));

        return ['passt' => in_array(mb_strtolower($adresse), $bekannt, true), 'bekannt' => $bekannt];
    }

    /**
     * Ein Satz für Mailfenster und Einordnen: Passt der (ursprüngliche) Absender zum gewählten Partner? Null ohne Partner oder
     * ohne Absenderadresse.
     */
    public function hinweis(int $mailId, ?int $partnerId, int $userId): ?string
    {
        if ($partnerId === null) {
            return null;
        }
        $mail = DB::table('eingangsmail')->where('id', $mailId)->first(['absender_adresse', 'betreff']);
        $daten = $mail === null ? null : app(Korrespondenz::class)->eingangsmail($mailId, $userId);
        if ($mail === null || $daten === null) {
            return null;
        }
        $absender = $mail->absender_adresse === null ? null : mb_strtolower((string) $mail->absender_adresse);
        $ursprung = $this->adresse($daten['inhalt'], $absender, (string) $mail->betreff);
        $adresse = $ursprung ?? $absender;
        if ($adresse === null) {
            return null;
        }
        ['passt' => $passt, 'bekannt' => $bekannt] = $this->vergleich($partnerId, $adresse);
        $wer = $ursprung === null ? "Absender {$adresse}" : "Ursprünglicher Absender {$adresse} (weitergeleitet von {$absender})";

        return $passt ? "✓ {$wer} ist beim Partner hinterlegt."
            : "⚠ {$wer} ist beim Partner nicht hinterlegt".($bekannt === [] ? ' (keine E-Mail-Adresse bekannt).' : ' (bekannt: '.implode(', ', $bekannt).').');
    }

    private static function ersteAdresse(string $text): ?string
    {
        return preg_match(self::ADRESSE, $text, $treffer) === 1 ? mb_strtolower($treffer[0]) : null;
    }
}
