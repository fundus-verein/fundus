<?php

declare(strict_types=1);

namespace App\Dokumente;

/**
 * Wie groß eine hochgeladene Datei sein darf, an einer Stelle (Fachkonzept 11.7; Sicherheitsprüfung 19.11.2026, M7).
 *
 * Die Grenze je Dokument ist ein technischer Wert der Installation und kein Vereinsparameter: Sie hängt an Speicher,
 * Leitung und einem Reverse-Proxy davor, nicht an Satzung oder Beschluss. Darum steht sie in der .env
 * (FUNDUS_HOCHLADEN_MB, Vorgabe 100 MB; 30.11.2026, vorher fest 25 MB). Die übrigen Grenzen:
 *
 *   - E-Mail (.eml): wächst NICHT mit. Fundus liest eine Mail ganz in den Arbeitsspeicher (Mailablage, Mailleser),
 *     darum gilt dieselbe Grenze wie beim Abruf aus dem Postfach (POSTFACH_HOECHSTGROESSE_MB, Vorgabe 40, config/postfach.php).
 *     Dokumente dagegen werden gestreamt (hash_file, fopen), PDF-Werkzeuge laufen als eigene Prozesse, und übergroße
 *     Seiten fängt Stapel\Seitengroesse ab; sie vertragen eine höhere Grenze.
 *   - ZIP-Datei im Dialog „Dokumente ablegen“: 250 MB entpackt (23.11.2026), mindestens aber ein ganzes Dokument.
 *   - Eine Anfrage (Livewire, PHP): so groß wie die größte dieser Dateien. PHP lässt etwas mehr zu, damit die Meldung
 *     von Fundus kommt und nicht als leere Fehlerseite von PHP (docker/frankenphp/fundus.ini, start.sh).
 *
 * config/livewire.php ruft anfrage() mit den Werten aus env() auf, weil beim Laden der Konfiguration config() noch nicht
 * bereitsteht. Darum nehmen die Methoden ihre Grenzen in MB wahlweise als Argument.
 */
final class Hochladegrenzen
{
    /** Vorgabe je Dokument in MB, wenn die .env nichts sagt (30.11.2026; 25 MB waren in Einzelfällen zu wenig) */
    public const int VORGABE_MB = 100;

    /** Größte einstellbare Grenze je Dokument in MB: Schutz vor einem Tippfehler (2500 statt 250) */
    public const int HOECHSTENS_MB = 1024;

    /** Vorgabe für Mails in MB, wie config/postfach.php */
    public const int MAIL_VORGABE_MB = 40;

    /** ZIP-Datei: höchstens so viel entpackt (23.11.2026) */
    private const int ZIP_MB = 250;

    /** PHP: so viel MB mehr als Fundus, damit die Meldung von Fundus kommt (M7) */
    private const int PHP_ZUSCHLAG_DATEI_MB = 1;

    private const int PHP_ZUSCHLAG_ANFRAGE_MB = 5;

    /** Größtes Dokument in Byte */
    public static function dokument(?int $mb = null): int
    {
        return self::dokumentMb($mb) * 1024 * 1024;
    }

    /** Größte hochgeladene E-Mail (.eml) in Byte, wie beim Abruf aus dem Postfach */
    public static function mail(?int $mailMb = null): int
    {
        $mailMb ??= (int) config('postfach.hoechstgroesse_mb', self::MAIL_VORGABE_MB);

        return max(1, $mailMb) * 1024 * 1024;
    }

    /** Größte ZIP-Datei und zugleich höchstens so viel entpackt, in Byte */
    public static function zip(?int $mb = null): int
    {
        return max(self::ZIP_MB, self::dokumentMb($mb)) * 1024 * 1024;
    }

    /** Größte Datei, die überhaupt hochgeladen werden darf (Livewire), in Byte */
    public static function anfrage(?int $mb = null, ?int $mailMb = null): int
    {
        return max(self::dokument($mb), self::mail($mailMb), self::zip($mb));
    }

    /**
     * Die PHP-Einstellungen dazu, wie sie start.sh in die Umgebung gibt (fundus.ini liest sie mit ${…}).
     *
     * @return array{upload_max_filesize: string, post_max_size: string}
     */
    public static function phpIni(?int $mb = null, ?int $mailMb = null): array
    {
        $anfrageMb = intdiv(self::anfrage($mb, $mailMb), 1024 * 1024);

        return [
            'upload_max_filesize' => ($anfrageMb + self::PHP_ZUSCHLAG_DATEI_MB).'M',
            'post_max_size' => ($anfrageMb + self::PHP_ZUSCHLAG_ANFRAGE_MB).'M',
        ];
    }

    /** Byte in ganze MB, für Meldungen und Erläuterungen */
    public static function mb(int $bytes): int
    {
        return intdiv($bytes, 1024 * 1024);
    }

    /** Die Grenze je Dokument in MB, auf 1 bis HOECHSTENS_MB begrenzt */
    private static function dokumentMb(?int $mb): int
    {
        $mb ??= (int) config('hochladen.dokument_mb', self::VORGABE_MB);

        return max(1, min(self::HOECHSTENS_MB, $mb));
    }
}
