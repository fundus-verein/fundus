<?php

declare(strict_types=1);

namespace App\Betrieb;

use App\Models\User;
use App\Postfach\Postfachtreiber;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;

/**
 * „Mail-Verbindung testen“ im Einrichtungsassistenten (19.11.2026): prüft den Versand (SMTP), das
 * Vereinspostfach (IMAP) und schickt auf Wunsch eine Testmail.
 *
 * Die Testmail geht ausschließlich an die Adresse des angemeldeten Kontos. Es gibt bewusst kein Feld für einen
 * anderen Empfänger („Testversand an eigenes Profil und nicht mehr“): Ein Test soll nie aus Versehen an
 * Mitglieder gehen, und niemand soll Fundus als Versender an beliebige Adressen benutzen können.
 *
 * Der Zugang steht in der .env (E-16); hier wird nichts gespeichert.
 */
final class Mailpruefung
{
    /** Ergebnis je Prüfung: geklappt, Fehler oder nicht eingerichtet */
    public const string OK = 'ok';

    public const string FEHLER = 'fehler';

    public const string AUS = 'aus';

    /** @return array{status: string, text: string} */
    public function versand(): array
    {
        $mailer = (string) config('mail.default');
        if (in_array($mailer, ['log', 'array'], true)) {
            return ['status' => self::AUS, 'text' => "Versand: nicht eingerichtet (MAIL_MAILER={$mailer}); E-Mails landen nur im Protokoll."];
        }
        try {
            $transport = Mail::mailer()->getSymfonyTransport();
            if (! $transport instanceof SmtpTransport) {
                return ['status' => self::OK, 'text' => "Versand: Mailer „{$mailer}“ ohne Verbindungsprüfung; die Testmail zeigt, ob er zustellt."];
            }
            // Verbindung aufbauen, TLS aushandeln und anmelden, ohne etwas zu senden
            $transport->start();
            $transport->stop();
        } catch (\Throwable $e) {
            return ['status' => self::FEHLER, 'text' => 'Versand (SMTP '.config('mail.mailers.smtp.host').'): '.self::kurz($e)];
        }

        return ['status' => self::OK, 'text' => 'Versand (SMTP '.config('mail.mailers.smtp.host').'): Anmeldung erfolgreich.'];
    }

    /** @return array{status: string, text: string} */
    public function postfach(): array
    {
        if (blank(config('postfach.host'))) {
            return ['status' => self::AUS, 'text' => 'Vereinspostfach: nicht eingerichtet (POSTFACH_HOST fehlt); Fundus holt keine Mails ab.'];
        }
        try {
            $treiber = app(Postfachtreiber::class);
            $anzahl = count($treiber->eingang());
            $gesendet = (bool) config('postfach.gesendet_ablegen') ? $treiber->gesendetOrdner() : null;
            $treiber->schliessen();
        } catch (\Throwable $e) {
            return ['status' => self::FEHLER, 'text' => 'Vereinspostfach (IMAP '.config('postfach.host').'): '.self::kurz($e)];
        }
        $text = 'Vereinspostfach (IMAP '.config('postfach.host')."): Anmeldung erfolgreich, {$anzahl} Mails im Eingang.";

        // Kopie gesendeter Mails (11.3): Ohne Gesendet-Ordner scheitert jede Ablage, das soll hier schon auffallen
        if (! (bool) config('postfach.gesendet_ablegen')) {
            return ['status' => self::OK, 'text' => $text.' Kopien gesendeter Mails: ausgeschaltet.'];
        }
        if ($gesendet === null) {
            return ['status' => self::FEHLER, 'text' => $text.' Kopien gesendeter Mails: kein Ordner „Gesendet“ gefunden, bitte POSTFACH_ORDNER_GESENDET setzen.'];
        }

        return ['status' => self::OK, 'text' => $text." Kopien gesendeter Mails gehen nach „{$gesendet}“."];
    }

    /**
     * Testmail an das angemeldete Konto, sofort (nicht über die Warteschlange), damit der Fehler gleich sichtbar ist.
     *
     * @return array{status: string, text: string}
     */
    public function testmail(User $user): array
    {
        $an = $user->email;
        try {
            Mail::raw(
                "Diese Testmail hat {$user->name} in Fundus über „Mail-Verbindung testen“ ausgelöst.\n\n"
                ."Sie geht nur an die eigene Adresse des Kontos. Kommt sie an, funktioniert der Versand.\n\n"
                .'Versendet: '.now()->format('d.m.Y H:i').' Uhr über '.config('mail.default').'.',
                fn (Message $m) => $m->to($an)->subject('Fundus: Testmail'),
            );
        } catch (\Throwable $e) {
            return ['status' => self::FEHLER, 'text' => "Testmail an {$an}: ".self::kurz($e)];
        }

        if (in_array((string) config('mail.default'), ['log', 'array'], true)) {
            return ['status' => self::AUS, 'text' => "Testmail an {$an} nur ins Protokoll geschrieben: Der Versand ist nicht eingerichtet."];
        }

        return ['status' => self::OK, 'text' => "Testmail an {$an} abgeschickt. Bitte im Posteingang (auch im Spam-Ordner) nachsehen."];
    }

    /** Fehlermeldung ohne Stacktrace und ohne Kennwort, auf eine Zeile gekürzt */
    private static function kurz(\Throwable $e): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', $e->getMessage()));
        foreach (array_filter([config('mail.mailers.smtp.password'), config('postfach.kennwort')]) as $geheim) {
            $text = str_replace((string) $geheim, '***', $text);
        }

        return mb_strimwidth($text === '' ? $e::class : $text, 0, 300, ' …');
    }
}
