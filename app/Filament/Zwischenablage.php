<?php

declare(strict_types=1);

namespace App\Filament;

use App\Dokumente\Dokumente;
use App\Dokumente\Hochladegrenzen;
use App\Dokumente\Sammelablage;
use Filament\Forms\Components\FileUpload;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Hochladen in Formularen (Dokumente, Belege): Filament legt die Datei zuerst in eine private
 * Zwischenablage, der Dienst übernimmt sie von dort in die Dokumentablage (11.7). Danach wird
 * die Zwischenablage immer geleert, auch wenn der Dienst ablehnt; sonst blieben Kopien liegen,
 * die keiner Sichtbarkeitsregel unterliegen.
 *
 * Nach Erfolg wird erst gelöscht, wenn die umgebende Transaktion festgeschrieben ist: Rollt sie
 * zurück, weil ein späterer Schritt im selben Dialog scheitert, bleibt die Datei für den nächsten Versuch.
 *
 * Ausnahme: Lehnt der Dienst ab und der Dialog bleibt offen (Halt, siehe MeldetRegelverstoesse),
 * bleibt die Datei liegen, damit „Speichern“ nach der Korrektur ohne neues Hochladen klappt.
 * Wird der Dialog dann abgebrochen, räumt der nächste Aufruf liegengebliebene Dateien weg, die
 * älter als ein Tag sind.
 */
final class Zwischenablage
{
    public const string ORDNER = 'hochladen';

    /** So lange darf eine Datei nach einem abgelehnten Speichern liegen bleiben. */
    private const int LIEGEN_SEKUNDEN = 24 * 3600;

    public static function feld(string $name = 'datei'): FileUpload
    {
        return FileUpload::make($name)->label('Datei')
            ->disk('local')->directory(self::ORDNER)->visibility('private')
            ->storeFileNamesIn('dateiname')
            ->acceptedFileTypes(Dokumente::ERLAUBTE_TYPEN)
            ->maxSize(intdiv(Hochladegrenzen::dokument(), 1024))
            ->erlaeuterung('PDF, JPEG, PNG, TIFF oder XML (E-Rechnung), höchstens '.intdiv(Hochladegrenzen::dokument(), 1024 * 1024).' MB.');
    }

    /**
     * Mehrere Dateien auf einmal, auch ganze Ordner (per Ziehen) und ZIP-Dateien (Dokumentliste, 23.11.2026).
     * Eine ZIP-Datei darf so groß sein wie ihr entpackter Inhalt (Hochladegrenzen::zip()); jede andere Datei
     * prüft Dokumente beim Ablegen wie gewohnt auf ihre Höchstgröße.
     */
    public static function mehrere(string $name = 'dateien'): FileUpload
    {
        return FileUpload::make($name)->label('Dateien')->multiple()->maxParallelUploads(4)
            ->disk('local')->directory(self::ORDNER)->visibility('private')
            ->storeFileNamesIn('dateinamen')
            // E-Mails (.eml, 24.11.2026): Browser melden sie als message/rfc822, die Erkennung am Server oft nur als Text.
            // Ob eine Textdatei wirklich eine Mail ist, prüft die Sammelablage am Inhalt; sonst lehnt Dokumente sie ab.
            ->acceptedFileTypes([...Dokumente::ERLAUBTE_TYPEN, ...Sammelablage::ZIP_TYPEN, ...Sammelablage::MAIL_TYPEN])
            ->maxSize(intdiv(Hochladegrenzen::zip(), 1024))
            ->erlaeuterung('Eine oder mehrere Dateien, auch einen ganzen Ordner hierher ziehen. PDF, JPEG, PNG, TIFF, XML '
                .'(E-Rechnung) oder E-Mail (.eml), je höchstens '.intdiv(Hochladegrenzen::dokument(), 1024 * 1024).' MB. Eine ZIP-Datei wird entpackt '
                .'(höchstens '.Sammelablage::ZIP_HOECHSTDATEIEN.' Dateien, '.intdiv(Hochladegrenzen::zip(), 1024 * 1024).' MB).');
    }

    /**
     * Die hochgeladenen Dateien (Feld mehrere()) an einen Schritt geben und die Zwischenablage danach leeren.
     *
     * @param  array<string, mixed>  $data  Formulardaten mit „dateien“ und „dateinamen“
     * @param  callable(list<array{pfad: string, name: string}>): mixed  $schritt
     */
    public static function mitDateien(array $data, callable $schritt): mixed
    {
        $zwischen = Storage::disk('local');
        $namen = is_array($data['dateinamen'] ?? null) ? $data['dateinamen'] : [];
        $dateien = array_values(array_map('strval', is_array($data['dateien'] ?? null) ? $data['dateien'] : []));
        self::aufraeumen($dateien);
        $liste = array_map(fn (string $datei): array => [
            'pfad' => $zwischen->path($datei),
            'name' => (string) ($namen[$datei] ?? basename($datei)),
        ], $dateien);
        try {
            $ergebnis = $schritt($liste);
        } catch (Halt $halt) {
            throw $halt;
        } catch (\Throwable $fehler) {
            $zwischen->delete($dateien);
            throw $fehler;
        }
        DB::afterCommit(fn () => $zwischen->delete($dateien));

        return $ergebnis;
    }

    /**
     * Die hochgeladene Datei an einen Schritt geben und die Zwischenablage danach leeren.
     *
     * @param  array<string, mixed>  $data  Formulardaten mit „datei“ und „dateiname“
     * @param  callable(string, string): mixed  $schritt  bekommt Pfad und ursprünglichen Dateinamen
     */
    public static function mitDatei(array $data, callable $schritt): mixed
    {
        $datei = (string) $data['datei'];
        $zwischen = Storage::disk('local');
        self::aufraeumen([$datei]);
        try {
            $ergebnis = $schritt($zwischen->path($datei), (string) ($data['dateiname'] ?? basename($datei)));
        } catch (Halt $halt) {
            throw $halt;   // Dialog bleibt offen: Datei für den nächsten Versuch behalten
        } catch (\Throwable $fehler) {
            $zwischen->delete($datei);
            throw $fehler;
        }
        // Erst löschen, wenn die umgebende Transaktion wirklich durch ist. Scheitert danach noch etwas im
        // selben Dialog (z. B. eine Regel beim Speichern des Logos als Vereinsparameter), rollt die Datenbank
        // zurück, und die Datei muss für den nächsten Versuch noch da sein. Ohne Transaktion sofort.
        DB::afterCommit(fn () => $zwischen->delete($datei));

        return $ergebnis;
    }

    /**
     * Dateien aus abgebrochenen Dialogen löschen, die älter als ein Tag sind.
     *
     * @param  list<string>  $ausser  Dateien, die gerade verarbeitet werden
     */
    public static function aufraeumen(array $ausser): void
    {
        $zwischen = Storage::disk('local');
        foreach ($zwischen->files(self::ORDNER) as $datei) {
            if (! in_array($datei, $ausser, true) && $zwischen->lastModified($datei) < time() - self::LIEGEN_SEKUNDEN) {
                $zwischen->delete($datei);
            }
        }
    }
}
