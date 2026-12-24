<?php

declare(strict_types=1);

namespace App\Betrieb;

use App\Kassenbuch\Bankabruf;

/**
 * Betriebseinstellungen aus der .env, die im Echtbetrieb nicht bleiben dürfen (Audit 20.11.2026, B-09, B-10). Die
 * Anwendung kann sie nicht selbst ändern; sie warnt die Administration mit einem Band über jeder Seite.
 *
 *   B-09  MAIL_MAILER=log oder array: Mails gehen nicht hinaus, mit log stehen sie samt Anmelde- und Kennwortlinks im
 *         Log. Solange das gilt, bleibt das Mitgliederportal zu (App\Portal\Portalzugang::aktiv), weil es ohne Mail
 *         nicht funktioniert und Anmeldelinks sonst im Log lägen.
 *   B-10  Datenbank auf einem anderen Rechner ohne verschlüsselte, geprüfte Verbindung (DB_SSLMODE nicht verify-full
 *         oder verify-ca bzw. require): Im Compose-Netz auf demselben Host ist „prefer“ vertretbar, über ein Netz nicht.
 *
 * Dazu, für alle Angemeldeten: Der Hintergrunddienst meldet sich nicht (Hintergrunddienst, 7.12.2026). Wer die
 * Benutzer verwalten darf, sieht die Abhilfe auf dem Server, alle anderen die Bitte, die Administration zu informieren.
 * Ebenso der Bank-Container, wenn der Verein automatisch abruft (Bankabruf, 8.12.2026).
 */
final class Betriebshinweise
{
    /** Datenbank-Hosts im selben Rechner bzw. im Compose-Netz: dort genügt die Vorgabe */
    private const array LOKALE_DATENBANK = ['datenbank', 'localhost', '127.0.0.1', '::1', ''];

    /** Gilt die Anwendung als Echtbetrieb? Nur dort warnt Fundus (Test-VMs und Devcontainer nutzen log absichtlich). */
    public static function echtbetrieb(): bool
    {
        return app()->environment('production');
    }

    /** Kann Fundus E-Mails verschicken? */
    public static function mailEingerichtet(): bool
    {
        return ! in_array((string) config('mail.default'), ['log', 'array'], true);
    }

    /**
     * Was der Streifen über der Seite zeigt: der Hintergrunddienst für alle, die .env-Hinweise nur für die Administration.
     *
     * @return list<string>
     */
    public static function fuerSeite(bool $administration): array
    {
        if (! self::echtbetrieb()) {
            return [];
        }
        $hinweise = [];
        if (($stoerung = app(Hintergrunddienst::class)->stoerung()) !== null) {
            $hinweise[] = $stoerung['text'].' '.($administration ? $stoerung['abhilfe'] : 'Bitte die Administration informieren.');
        }
        if (($stoerung = app(Bankabruf::class)->stoerung()) !== null) {
            $hinweise[] = $stoerung['text'].' '.($administration ? $stoerung['abhilfe'] : 'Bitte die Administration informieren.');
        }

        return $administration ? [...$hinweise, ...self::alle()] : $hinweise;
    }

    /** @return list<string> */
    public static function alle(): array
    {
        if (! self::echtbetrieb()) {
            return [];
        }
        $hinweise = [];
        if (! self::mailEingerichtet()) {
            $hinweise[] = 'E-Mail ist nicht eingerichtet (MAIL_MAILER='.config('mail.default').'): Nichts geht hinaus, und mit „log“ stehen '
                .'Mails samt Anmelde- und Kennwortlinks im Log. Das Mitgliederportal bleibt so lange geschlossen. '
                .'Den Mail-Zugang in die .env eintragen (installation.md, Abschnitt Mail).';
        }
        $host = strtolower((string) config('database.connections.pgsql.host'));
        $ssl = strtolower((string) config('database.connections.pgsql.sslmode'));
        if (! in_array($host, self::LOKALE_DATENBANK, true) && ! str_starts_with($host, '/') && ! in_array($ssl, ['require', 'verify-ca', 'verify-full'], true)) {
            $hinweise[] = "Die Datenbank liegt auf „{$host}“, die Verbindung ist aber nicht sicher verschlüsselt (DB_SSLMODE={$ssl}). "
                .'Für eine Datenbank auf einem anderen Rechner DB_SSLMODE=verify-full eintragen (installation.md).';
        }

        return $hinweise;
    }
}
