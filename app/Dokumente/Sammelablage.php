<?php

declare(strict_types=1);

namespace App\Dokumente;

use App\Postfach\Mailablage;
use Illuminate\Support\Facades\DB;

/**
 * Mehrere Dateien auf einmal ablegen, auch ganze Ordner und ZIP-Dateien (Fachkonzept 11.7, 23.11.2026).
 *
 * Jede Datei wird ein eigenes Dokument im Eingang (oder gleich mit Art), jede mit eigener Transaktion: Eine Datei, die
 * nicht passt (falscher Typ, zu groß), hält die anderen nicht auf, sondern steht in der Meldung danach. Dieselbe Datei
 * schon einmal abgelegt? Sie wird trotzdem abgelegt und gemeldet (23.11.2026, Entscheidung).
 *
 * Eine ZIP-Datei wird entpackt und nicht selbst abgelegt; sie ist nur die Verpackung. Schutz beim Entpacken:
 *   - Zip-Slip: Die Namen in der ZIP werden nie als Pfad benutzt, nur für den Titel. Jede Datei landet unter einem
 *     selbst vergebenen Namen in einem eigenen, frischen Arbeitsordner.
 *   - Zip-Bombe: höchstens ZIP_HOECHSTDATEIEN Einträge und Hochladegrenzen::zip() entpackt (23.11.2026: 200 Dateien,
 *     250 MB). Gezählt werden die wirklich gelesenen Bytes, nicht die Angaben im Kopf der ZIP, die lügen können. Ein
 *     Eintrag mit auffällig hoher Packrate wird gar nicht erst gelesen.
 *   - Verschlüsselte Einträge und ZIPs in der ZIP werden nicht entpackt, nur gemeldet.
 *   - Welche Dateiart erlaubt ist, prüft wie immer Dokumente::ablegen am Inhalt (Dokumente::ERLAUBTE_TYPEN).
 *     E-Mails (.eml) gehen an die Mailablage (24.11.2026).
 *   - Versteckte Dateien und Beiwerk von macOS (.DS_Store, __MACOSX) werden still übergangen.
 */
final class Sammelablage
{
    /** Dateitypen einer ZIP-Datei, wie sie Browser und finfo melden */
    public const array ZIP_TYPEN = ['application/zip', 'application/x-zip-compressed'];

    /** Dateitypen, unter denen eine E-Mail (.eml) ankommt; ob es wirklich eine ist, prüft Mailablage::istMail am Inhalt */
    public const array MAIL_TYPEN = ['message/rfc822', 'text/plain'];

    /** Höchstens so viele Dateien in einer ZIP (23.11.2026) */
    public const int ZIP_HOECHSTDATEIEN = 200;

    /**
     * Ab dieser Packrate gilt ein Eintrag als Bombe. PDFs und Fotos packen sich kaum; Text und XML selten über 20:1.
     */
    public const int HOECHSTE_PACKRATE = 100;

    /** Trennzeichen zwischen Ordner und Dateiname im Titel (23.11.2026: Ordner vor den Titel) */
    public const string ORDNERTRENNER = ' › ';

    public function __construct(private readonly Dokumente $dokumente) {}

    /**
     * @param  list<array{pfad: string, name: string}>  $dateien  hochgeladene Dateien mit ursprünglichem Namen
     * @param  string|null  $titel  nur bei genau einer Datei (keine ZIP): eigener Titel statt des Dateinamens
     */
    public function ablegen(
        array $dateien,
        Eingangsweg $eingangsweg,
        string $eingangsdatum,
        ?string $dokumentklasse = null,
        ?int $partnerId = null,
        Bezugsrolle $rolle = Bezugsrolle::Betrifft,
        ?string $titel = null,
    ): Sammelergebnis {
        $ergebnis = new Sammelergebnis;
        $einzeln = count($dateien) === 1 && ! $this->istZip($dateien[0]['pfad']);
        foreach ($dateien as $datei) {
            if ($this->istZip($datei['pfad'])) {
                $this->zipAblegen($datei['pfad'], $datei['name'], $ergebnis, $eingangsweg, $eingangsdatum, $dokumentklasse, $partnerId, $rolle);

                continue;
            }
            $eigenerTitel = $einzeln && $titel !== null && trim($titel) !== '' ? trim($titel) : self::titel($datei['name']);
            $this->eineAblegen($datei['pfad'], basename($datei['name']), $eigenerTitel, $datei['name'], $ergebnis,
                $eingangsweg, $eingangsdatum, $dokumentklasse, $partnerId, $rolle);
        }

        return $ergebnis;
    }

    /** Titel aus dem Namen: ohne Endung, Ordner davor (a/b/Rechnung.pdf → „a › b › Rechnung“) */
    public static function titel(string $name): string
    {
        $teile = array_values(array_filter(
            explode('/', str_replace('\\', '/', $name)),
            fn (string $teil): bool => trim($teil) !== '' && $teil !== '.' && $teil !== '..',
        ));
        if ($teile === []) {
            return 'Dokument';
        }
        $letzter = array_pop($teile);
        $ohneEndung = (string) preg_replace('/\.[A-Za-z0-9]{1,5}$/', '', $letzter);
        $teile[] = trim($ohneEndung) !== '' ? $ohneEndung : $letzter;
        $titel = trim(implode(self::ORDNERTRENNER, array_map(fn (string $t): string => trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $t)), $teile)));

        // Die Spalte titel hat keine Grenze, die Oberfläche erlaubt 200 Zeichen; von vorn kürzen, der Dateiname zählt mehr
        return mb_strlen($titel) > 200 ? '…'.mb_substr($titel, -199) : $titel;
    }

    private function istZip(string $pfad): bool
    {
        return in_array((string) (new \finfo(FILEINFO_MIME_TYPE))->file($pfad), self::ZIP_TYPEN, true);
    }

    private function eineAblegen(
        string $pfad,
        string $dateiname,
        string $titel,
        string $anzeigename,
        Sammelergebnis $ergebnis,
        Eingangsweg $eingangsweg,
        string $eingangsdatum,
        ?string $dokumentklasse,
        ?int $partnerId,
        Bezugsrolle $rolle,
    ): void {
        try {
            // Eine E-Mail (.eml) legt die Mailablage ab wie eine aus dem Postfach: die .eml als Original, die Anlagen
            // als eigene Dokumente (24.11.2026). Doppelt heißt dort: dieselbe Message-ID, und dann entsteht nichts.
            if (Mailablage::istMail($pfad, $dateiname)) {
                $ergebnis->angelegt[] = app(Mailablage::class)->hochladen($pfad, $eingangsdatum, $eingangsweg, $dokumentklasse, $partnerId, $rolle);

                return;
            }
            $doppelt = $this->dokumente->mitGleicherDatei($pfad);
            $id = DB::transaction(function () use ($pfad, $dateiname, $titel, $eingangsweg, $eingangsdatum, $dokumentklasse, $partnerId, $rolle): int {
                $id = $this->dokumente->ablegen($pfad, $dateiname, $titel, $eingangsweg, $eingangsdatum, $dokumentklasse);
                if ($partnerId !== null) {
                    $this->dokumente->partnerBezug($id, $partnerId, $rolle);
                }

                return $id;
            });
            $ergebnis->angelegt[] = $id;
            if ($doppelt !== []) {
                $ergebnis->doppelt[$anzeigename] = $doppelt;
            }
        } catch (\DomainException $fehler) {
            $ergebnis->uebersprungen[$anzeigename] = $fehler->getMessage();
        }
    }

    private function zipAblegen(
        string $pfad,
        string $zipName,
        Sammelergebnis $ergebnis,
        Eingangsweg $eingangsweg,
        string $eingangsdatum,
        ?string $dokumentklasse,
        ?int $partnerId,
        Bezugsrolle $rolle,
    ): void {
        $zip = new \ZipArchive;
        if (filesize($pfad) > Hochladegrenzen::zip()) {
            $ergebnis->uebersprungen[$zipName] = 'Die ZIP-Datei ist größer als '.self::mb(Hochladegrenzen::zip()).' MB.';

            return;
        }
        if ($zip->open($pfad, \ZipArchive::RDONLY) !== true) {
            $ergebnis->uebersprungen[$zipName] = 'Die ZIP-Datei lässt sich nicht öffnen.';

            return;
        }
        $arbeitsordner = sys_get_temp_dir().'/fundus-zip-'.bin2hex(random_bytes(8));
        mkdir($arbeitsordner, 0700);
        try {
            // Gezählt werden Dateien, nicht Ordner und Beiwerk; die Zahl der Einträge selbst ist zusätzlich begrenzt
            $dateien = 0;
            for ($i = 0; $i < min($zip->numFiles, 10 * self::ZIP_HOECHSTDATEIEN); $i++) {
                $name = (string) $zip->getNameIndex($i);
                $dateien += str_ends_with($name, '/') || self::beiwerk($name) ? 0 : 1;
            }
            if ($dateien > self::ZIP_HOECHSTDATEIEN || $zip->numFiles > 10 * self::ZIP_HOECHSTDATEIEN) {
                $ergebnis->uebersprungen[$zipName] = 'Die ZIP-Datei enthält mehr als '.self::ZIP_HOECHSTDATEIEN.' Dateien. Bitte in kleinere ZIP-Dateien aufteilen.';

                return;
            }
            $gelesen = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $eintrag = $zip->statIndex($i);
                if ($eintrag === false) {
                    continue;
                }
                $name = self::lesbar((string) $eintrag['name']);
                $anzeige = $zipName.' › '.$name;
                if (str_ends_with($name, '/') || self::beiwerk($name)) {
                    continue;
                }
                if ($eintrag['encryption_method'] !== 0) {
                    $ergebnis->uebersprungen[$anzeige] = 'Verschlüsselt; bitte ohne Kennwort packen.';

                    continue;
                }
                if (preg_match('/\.zip$/i', $name) === 1) {
                    $ergebnis->uebersprungen[$anzeige] = 'Eine ZIP in der ZIP wird nicht entpackt; bitte einzeln hochladen.';

                    continue;
                }
                $groesse = (int) $eintrag['size'];
                if ($groesse > Hochladegrenzen::dokument()) {
                    $ergebnis->uebersprungen[$anzeige] = 'Die Datei ist größer als '.self::mb(Hochladegrenzen::dokument()).' MB.';

                    continue;
                }
                if ($groesse > 1024 * 1024 && $groesse > self::HOECHSTE_PACKRATE * max(1, (int) $eintrag['comp_size'])) {
                    $ergebnis->uebersprungen[$anzeige] = 'Ungewöhnlich stark gepackt; aus Sicherheitsgründen nicht entpackt.';

                    continue;
                }
                $ziel = $arbeitsordner.'/eintrag-'.$i;
                $bytes = $this->entpacken($zip, $i, $ziel, min(Hochladegrenzen::dokument(), Hochladegrenzen::zip() - $gelesen));
                if ($bytes === null) {
                    // Mehr Daten, als der Kopf angab, oder die Summe ist erreicht: hier aufhören
                    $ergebnis->uebersprungen[$anzeige] = $gelesen + Hochladegrenzen::dokument() >= Hochladegrenzen::zip()
                        ? 'Zusammen mehr als '.self::mb(Hochladegrenzen::zip()).' MB entpackt; der Rest der ZIP-Datei wurde nicht gelesen.'
                        : 'Die Datei ist größer als '.self::mb(Hochladegrenzen::dokument()).' MB.';
                    @unlink($ziel);
                    if ($gelesen + Hochladegrenzen::dokument() >= Hochladegrenzen::zip()) {
                        break;
                    }

                    continue;
                }
                $gelesen += $bytes;
                $this->eineAblegen($ziel, basename($name), self::titel($name), $anzeige, $ergebnis,
                    $eingangsweg, $eingangsdatum, $dokumentklasse, $partnerId, $rolle);
                @unlink($ziel);
            }
        } finally {
            $zip->close();
            foreach (glob($arbeitsordner.'/*') ?: [] as $rest) {
                @unlink($rest);
            }
            @rmdir($arbeitsordner);
        }
    }

    /** Einen Eintrag in eine Datei schreiben, höchstens $grenze Bytes. null = Grenze überschritten. */
    private function entpacken(\ZipArchive $zip, int $index, string $ziel, int $grenze): ?int
    {
        $quelle = $zip->getStreamIndex($index);
        if ($quelle === false) {
            return null;
        }
        $senke = fopen($ziel, 'xb');
        if ($senke === false) {
            fclose($quelle);

            return null;
        }
        $bytes = 0;
        try {
            while (! feof($quelle)) {
                $stueck = fread($quelle, 1024 * 1024);
                if ($stueck === false) {
                    return null;
                }
                $bytes += strlen($stueck);
                if ($bytes > $grenze) {
                    return null;
                }
                fwrite($senke, $stueck);
            }
        } finally {
            fclose($quelle);
            fclose($senke);
        }

        return $bytes;
    }

    /** Namen in ZIPs von Windows sind oft nicht UTF-8 (Codepage 850) */
    private static function lesbar(string $name): string
    {
        return mb_check_encoding($name, 'UTF-8') ? $name : (string) mb_convert_encoding($name, 'UTF-8', 'CP850');
    }

    /** Versteckte Dateien und Beiwerk von macOS und Windows */
    private static function beiwerk(string $name): bool
    {
        $basis = basename($name);

        return str_starts_with($name, '__MACOSX/') || str_starts_with($basis, '.') || in_array(strtolower($basis), ['thumbs.db', 'desktop.ini'], true);
    }

    private static function mb(int $bytes): int
    {
        return intdiv($bytes, 1024 * 1024);
    }
}
