<?php

declare(strict_types=1);

namespace App\Formulare;

/**
 * Prüfung hochgeladener Anlagen aus den öffentlichen Formularen und dem Antragstellerzugang (Fachkonzept 13.3, 15.4).
 *
 * Dateien kommen von außen, also gilt: Der Typ wird am Inhalt erkannt (nicht an Endung oder Angabe des Browsers),
 * erlaubt sind nur PDF, JPEG und PNG (keine Office-Dateien, kein HTML, kein XML), und Anzahl und Größe sind begrenzt.
 */
final class Anlagen
{
    public const int MAX_ANLAGEN = 10;

    public const int MAX_BYTE = 10 * 1024 * 1024;

    public const int MAX_BYTE_GESAMT = 25 * 1024 * 1024;

    public const array ERLAUBTE_TYPEN = ['application/pdf', 'image/jpeg', 'image/png'];

    /**
     * Eine Datei prüfen.
     *
     * @return array{groesse: int, mime: string}
     *
     * @throws \DomainException mit einer Meldung für die Person, wenn die Datei nicht angenommen wird
     */
    public static function pruefen(string $pfad, string $dateiname): array
    {
        if (! is_file($pfad) || ! is_readable($pfad)) {
            throw new \DomainException('Die Datei „'.$dateiname.'“ ließ sich nicht lesen.');
        }
        $groesse = (int) filesize($pfad);
        if ($groesse === 0) {
            throw new \DomainException('Die Datei „'.$dateiname.'“ ist leer.');
        }
        if ($groesse > self::MAX_BYTE) {
            throw new \DomainException('Die Datei „'.$dateiname.'“ ist größer als '.intdiv(self::MAX_BYTE, 1024 * 1024).' MB.');
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($pfad);
        if (! in_array($mime, self::ERLAUBTE_TYPEN, true)) {
            throw new \DomainException('Die Datei „'.$dateiname.'“ ist weder PDF noch JPEG- oder PNG-Bild.');
        }

        return ['groesse' => $groesse, 'mime' => $mime];
    }

    /** Nur der Name, ohne Pfad und Steuerzeichen. */
    public static function dateiname(string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1f\x7f\/\\\\]+/u', '', basename(str_replace('\\', '/', $name))));

        return mb_substr($name === '' ? 'Anlage' : $name, 0, 200);
    }
}
