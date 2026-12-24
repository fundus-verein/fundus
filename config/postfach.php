<?php

declare(strict_types=1);
use App\Dokumente\Hochladegrenzen;

/*
|--------------------------------------------------------------------------
| E-Mail-Postfach des Vereins (Fachkonzept 11.6, E-16)
|--------------------------------------------------------------------------
|
| Der Zugang ist Betriebseinstellung und steht in der .env, nicht in der Datenbank: Das Kennwort
| gehört zur Installation, nicht zu den Vereinsdaten, und ein Wiederherstellen der Datenbank auf
| einem anderen Server soll nie zufällig das echte Postfach abrufen (Staging nutzt Mailpit und ein
| Testpostfach, nie das echte, technische Konzeption 5.6).
|
| Fachliche Werte (Aufbewahrungsdauer im Ordner „übernommen“) sind Vereinsparameter (5.12).
|
| Ohne POSTFACH_HOST ist die Anbindung aus: Fundus ruft nichts ab und meldet das auch nicht als Fehler.
*/

return [
    // Name des Postfachs in Fundus; je Verein sind mehrere denkbar (11.6), bisher ist es eines
    'name' => env('POSTFACH_NAME', 'verein'),

    'host' => env('POSTFACH_HOST'),
    'port' => (int) env('POSTFACH_PORT', 993),

    // ssl (Port 993, üblich), starttls (Port 143) oder keine. „keine“ nur für Tests im geschlossenen Netz.
    'verschluesselung' => env('POSTFACH_VERSCHLUESSELUNG', 'ssl'),
    'zertifikat_pruefen' => (bool) env('POSTFACH_ZERTIFIKAT_PRUEFEN', true),

    // App-Kennwort des Postfachs, nicht das Hauptkennwort (technische Konzeption 5.6)
    'benutzer' => env('POSTFACH_BENUTZER'),
    'kennwort' => env('POSTFACH_KENNWORT'),

    // Wo neue Mails liegen und wohin Fundus sie nach der Übernahme verschiebt. Das Postfach bleibt so
    // für Menschen lesbar; geleert wird der Übernommen-Ordner nach der Frist des Vereinsparameters.
    'ordner_eingang' => env('POSTFACH_ORDNER_EINGANG', 'INBOX'),
    'ordner_uebernommen' => env('POSTFACH_ORDNER_UEBERNOMMEN', 'uebernommen'),

    // Kopie jeder versendeten Mail in den Ordner „Gesendet“ des Vereinspostfachs legen (IMAP APPEND, 21.11.2026): Der Mailserver tut das beim Versand über SMTP nicht von selbst, im Webmailer fehlte sonst die
    // ausgehende Post. Wer einen Server hat, der die Kopie schon selbst ablegt, schaltet es aus (sonst doppelt).
    // Ohne Ordnernamen sucht Fundus den Gesendet-Ordner selbst (Kennzeichen \Sent, RFC 6154, sonst üblicher Name).
    'gesendet_ablegen' => (bool) env('POSTFACH_GESENDET_ABLEGEN', true),
    'ordner_gesendet' => env('POSTFACH_ORDNER_GESENDET', ''),

    // Größere Mails (samt Anhängen) holt Fundus nicht ab: Sie würden den Arbeitsspeicher sprengen.
    // Der Lauf meldet sie als Fehler; wer sie braucht, lädt sie im Postfach herunter und legt die Datei hoch.
    'hoechstgroesse_mb' => (int) env('POSTFACH_HOECHSTGROESSE_MB', Hochladegrenzen::MAIL_VORGABE_MB),
];
