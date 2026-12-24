<?php

declare(strict_types=1);

namespace App\Zugang;

use App\Kommunikation\Mailanhaenge;
use App\Kommunikation\Textsatz;
use App\Vereinsparameter\Vereinsparameter;
use Filament\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Symfony\Component\Mime\Email;

/**
 * E-Mail mit dem Link zum Kennwort (neues Konto, „Kennwort vergessen“).
 *
 * Ersetzt die englische Laravel-Vorlage („Reset Password Notification“) durch einen deutschen Text im festen
 * Mail-Rahmen von Fundus (resources/views/mail/rahmen.blade.php, keine externen Bilder, 15.4). Der Text sagt
 * ausdrücklich, dass nur der zuletzt verschickte Link gilt: Laravel speichert je Konto genau einen, und ein
 * zweiter Link macht den ersten ungültig (19.11.2026: Zurücksetzen scheiterte mit dem älteren Link).
 *
 * Filament holt die Nachricht über den Container (`app(ResetPassword::class)`); der AppServiceProvider bindet
 * diese Klasse dafür ein.
 */
class KennwortNachricht extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $verein = (string) (app(Vereinsparameter::class)->wert('verein.name', now()->toDateString()) ?? config('app.name'));
        $minuten = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);
        $betreff = 'Kennwort für Fundus setzen';
        $url = e($this->url);
        $inhalt = '<p>Guten Tag,</p>'
            .'<p>für dein Konto in der Vereinsverwaltung wurde ein Link zum Setzen des Kennworts angefordert. '
            .'Mit dem Knopf legst du dein neues Kennwort fest:</p>'
            .'<p style="margin: 20px 0;"><a href="'.$url.'" style="background: #2563eb; color: #ffffff; padding: 10px 18px; border-radius: 4px; text-decoration: none; font-weight: bold;">Kennwort jetzt setzen</a></p>'
            .'<p>Der Link gilt '.$minuten.' Minuten und nur einmal. <strong>Forderst du einen weiteren Link an, gilt nur noch der neueste</strong>; '
            .'ältere Links funktionieren dann nicht mehr.</p>'
            .'<p>Hast du nichts angefordert, kannst du diese E-Mail löschen. Dein bisheriges Kennwort bleibt dann gültig.</p>'
            .'<p style="font-size: 12px; color: #71717a;">Falls der Knopf nicht geht, kopiere diese Adresse in den Browser:<br>'
            .'<span style="word-break: break-all;">'.$url.'</span></p>';

        $html = Textsatz::email($inhalt, $betreff, now()->toDateString());

        return (new MailMessage)
            ->subject($betreff.' – '.$verein)
            ->view('mail.fertig', ['html' => $html])
            // Logo rechts oben als eingebettetes Bild, wie bei jeder Vereinsmail (Mailanhaenge)
            ->withSymfonyMessage(fn (Email $mail) => Mailanhaenge::symfony($mail, $html));
    }
}
