<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Dokumente\Dokumente;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Erscheinungsbild des Vereins für Briefe: Briefkopf (Name, Kontakt, Logo) und Fußzeile (Anschrift,
 * Bank, Register, Steuer, Vertretung). Fachkonzept 5.4.0 und 11.3.
 *
 * Alles kommt aus Vereinsparametern mit „gilt ab“ (`verein.*`, `lastschrift.glaeubiger_id`). Der
 * Stichtag ist der Erstellungstag des Briefs: Ein neues Logo oder eine neue Anschrift gilt erst ab
 * ihrem Datum, ein früher erzeugter Brief behält seinen Stand (G6). Fehlende Angaben lassen den
 * Abschnitt einfach weg; ein Verein ohne Logo bekommt einen schlichten Briefkopf mit dem Namen.
 *
 * Die Satzvorlage (resources/typst) bekommt nur Daten: Texte als Zeilenlisten, das Logo als Datei
 * im Arbeitsordner des Laufs. Eine Datei, die kein Bild ist, kommt nie bis Typst.
 */
final class Erscheinungsbild
{
    /** Dateiendung je Bildtyp; mehr nimmt die Briefvorlage nicht an. */
    private const array BILDTYPEN = ['image/png' => 'png', 'image/jpeg' => 'jpg'];

    /** Höhe in Pixeln, auf die das Logo für Mails höchstens verkleinert wird (zweifache Anzeigegröße) */
    public const int MAIL_LOGO_HOEHE = 96;

    /**
     * Dateiname des eingebetteten Logos: „vereinslogo-<Dokumentversion>.png“. Die Mail verweist mit „cid:…“ darauf.
     * Weil die Version im Namen steht, weiß jede festgehaltene Mail (nachricht.inhalt_html) selbst, welches Logo
     * zu ihr gehört; ein später hochgeladenes Logo ändert sie nicht (G6).
     */
    public const string MAIL_LOGO_NAME = 'vereinslogo';

    /**
     * Daten für Briefkopf und Fußzeile.
     *
     * @return array{name: string, anschrift: list<string>, kontakt: list<string>, logo: string|null, logo_alt: string, akzent: string|null, spalten: list<list<string>>, vertretung: string, schrift: int}
     */
    public static function daten(string $tag): array
    {
        $p = app(Vereinsparameter::class);
        $text = fn (string $schluessel): string => trim((string) $p->wert($schluessel, $tag));

        $name = $text('verein.name');
        $anschrift = self::zeilen($text('verein.anschrift'));

        $kontakt = array_values(array_filter([
            $text('verein.telefon') === '' ? '' : 'Telefon '.$text('verein.telefon'),
            $text('verein.email'),
            $text('verein.website'),
        ]));

        $gericht = implode(', ', array_filter([$text('verein.registergericht'), $text('verein.registernummer')]));
        $spalten = array_values(array_filter([
            // Wer schreibt: Name, Anschrift, Sitz (nur wenn der Sitz nicht schon in der Anschrift steht)
            array_values(array_filter([
                $name, ...$anschrift,
                ($sitz = $text('verein.sitz')) !== '' && ! str_contains(implode(' ', $anschrift), $sitz) ? 'Sitz: '.$sitz : '',
            ])),
            // Wohin das Geld geht
            array_values(array_filter([
                ...self::zeilen($text('verein.bankverbindung')),
                ($id = $text('lastschrift.glaeubiger_id')) === '' ? '' : 'Gläubiger-ID '.$id,
            ])),
            // Was das Finanzamt und das Gericht sagen
            array_values(array_filter([
                $gericht,
                ($steuer = $text('verein.steuernummer')) === '' ? '' : 'Steuernummer '.$steuer,
                $text('verein.freistellung'),
            ])),
        ], fn (array $spalte): bool => $spalte !== []));

        $farbe = $text('verein.akzentfarbe');
        $logo = self::logo($tag);

        return [
            'name' => $name,
            'anschrift' => $anschrift,
            'kontakt' => $kontakt,
            'logo' => $logo === null ? null : 'logo.'.$logo['endung'],
            'logo_alt' => $text('verein.logo_alt') ?: $name,
            'akzent' => preg_match('/^#[0-9A-Fa-f]{6}$/', $farbe) === 1 ? $farbe : null,
            'spalten' => $spalten,
            'vertretung' => $text('verein.vertretung'),
            // Größe des Brieftextes in pt (10.12.2026: 12 pt Libertinus; seit der Hausschrift Inter, 13.12.2026,
            // Vorgabe 11 pt, die gleich groß wirkt). Die Leitplanken des Katalogs (10 bis 14) gelten auch hier, falls ein
            // Wert ohne sie in die Datenbank kam.
            'schrift' => max(10, min(14, (int) ($p->wert('verein.schriftgroesse', $tag) ?? 11))),
        ];
    }

    /**
     * Dateien, die neben die Vorlage in den Arbeitsordner kommen (Name → Inhalt).
     *
     * @return array<string, string>
     */
    public static function dateien(string $tag): array
    {
        $logo = self::logo($tag);

        return $logo === null ? [] : ['logo.'.$logo['endung'] => $logo['inhalt']];
    }

    /**
     * Kurze Absenderzeile über dem Anschriftfeld: „Name · Straße · PLZ Ort“, einzeilig (DIN 5008, Rücksendeangabe).
     * Ein langer Vereinsname passt mit der Anschrift nicht in 85 mm; dafür gibt es die eigene, kürzere Zeile
     * `verein.absenderzeile` (27.11.2026). Zeilenumbrüche aus der Anschrift werden zu „ · “.
     */
    public static function absender(string $tag): string
    {
        $p = app(Vereinsparameter::class);
        $eigene = self::zeilen((string) $p->wert('verein.absenderzeile', $tag));
        if ($eigene !== []) {
            return implode(' · ', $eigene);
        }
        $name = trim((string) $p->wert('verein.name', $tag));

        return implode(' · ', array_values(array_filter([$name, ...self::zeilen((string) $p->wert('verein.anschrift', $tag))])));
    }

    /**
     * Lässt sich der Inhalt vollständig als Bild lesen? Die Kopfzeile allein genügt nicht: Ein abgeschnittenes
     * PNG hat einen heilen Kopf und bricht erst beim Setzen ab. GD (im Image enthalten) liest das ganze Bild.
     */
    public static function istBild(string $inhalt): bool
    {
        return @imagecreatefromstring($inhalt) !== false;
    }

    /** @return list<string> */
    private static function zeilen(string $text): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/\s*[·\n]\s*/u', $text) ?: [])));
    }

    /**
     * Das Logo für den Kopf einer E-Mail (5.4.0, 11.3: „klein für E-Mail-Kopf“): die am Tag gültige Fassung,
     * auf höchstens MAIL_LOGO_HOEHE Pixel Höhe verkleinert. Die Mail zeigt es mit 48 Pixeln; die doppelte
     * Auflösung bleibt auf hochauflösenden Bildschirmen scharf, und eine Rundmail an 1.000 Mitglieder trägt
     * nicht 1.000-mal das Druckoriginal mit. Die Verkleinerung folgt fest aus der Dokumentversion: Wer die
     * Version kennt (nachricht_anlage), bekommt immer dasselbe Bild.
     *
     * @return array{version_id: int, name: string, mime: string, inhalt: string}|null
     */
    public static function mailLogo(string $tag): ?array
    {
        $logo = self::logo($tag);

        return $logo === null ? null : self::mailLogoAus($logo['version_id'], $logo['endung'], $logo['inhalt']);
    }

    /**
     * Das am Tag gültige Logo für die Kopfzeile einer Webseite (Portal, öffentliche Formulare; 11.3), klein wie in der
     * E-Mail. Als data:-Adresse (die CSP erlaubt img-src data:), damit es keine eigene, öffentliche Route zu einem
     * Dokument der Ablage braucht (15.4).
     *
     * @return array{adresse: string, alt: string}|null
     */
    public static function webLogo(string $tag): ?array
    {
        $logo = self::mailLogo($tag);
        if ($logo === null) {
            return null;
        }
        $parameter = app(Vereinsparameter::class);

        return [
            'adresse' => 'data:'.$logo['mime'].';base64,'.base64_encode($logo['inhalt']),
            'alt' => trim((string) $parameter->wert('verein.logo_alt', $tag)) ?: (string) $parameter->wert('verein.name', $tag),
        ];
    }

    /** Kantenlänge des Browser-Symbols in Pixeln: zweifache Größe der üblichen 32 px, damit es scharf bleibt */
    public const int FAVICON_GROESSE = 64;

    /**
     * Das am Tag gültige Logo als Browser-Symbol (Favicon) für Portal und öffentliche Formulare (11.3, 26.11.2026): Mitglieder erkennen ihren Verein am Reiter. Die Verwaltung behält das Fundus-„F“, damit man
     * dort den Verwaltungsreiter vom Portalreiter unterscheidet. Ein Favicon ist quadratisch; ein breites Logo
     * wird darum mittig auf eine durchsichtige Fläche gesetzt statt verzerrt. Als data:-Adresse wie webLogo().
     */
    public static function favicon(string $tag): ?string
    {
        $logo = self::mailLogo($tag);
        $png = $logo === null ? null : self::quadrat($logo['inhalt'], self::FAVICON_GROESSE);

        return $png === null ? null : 'data:image/png;base64,'.base64_encode($png);
    }

    /**
     * Symbol der installierbaren Verwaltung (App\Http\Controllers\Verwaltung\AppSymbol, 30.11.2026): das am Tag
     * gültige Logo in voller Auflösung, mittig auf einer quadratischen Fläche. „maskable“ heißt: Das System darf es
     * rund oder als Kachel zuschneiden (Android, ChromeOS); dafür bekommt es einen weißen Grund und rundum 20 % Rand,
     * damit nichts vom Logo abgeschnitten wird. Ohne Logo null (dann gilt das Fundus-„F“).
     */
    public static function appSymbol(string $tag, int $groesse, bool $maskable = false): ?string
    {
        $logo = self::logo($tag);

        return $logo === null ? null : self::quadrat($logo['inhalt'], $groesse, $maskable ? 0.2 : 0.0, $maskable);
    }

    /** Bild verkleinert und mittig auf eine quadratische, durchsichtige (oder weiße) Fläche, als PNG; null bei unlesbarem Bild */
    private static function quadrat(string $inhalt, int $g, float $rand = 0.0, bool $weiss = false): ?string
    {
        $g = max(1, $g);
        $bild = @imagecreatefromstring($inhalt);
        if ($bild === false) {
            return null;
        }
        $innen = max(1, (int) round($g * (1 - 2 * $rand)));
        $breite = imagesx($bild);
        $hoehe = imagesy($bild);
        $faktor = min($innen / $breite, $innen / $hoehe);
        $b = max(1, (int) round($breite * $faktor));
        $h = max(1, (int) round($hoehe * $faktor));

        $flaeche = imagecreatetruecolor($g, $g);
        imagealphablending($flaeche, false);
        imagesavealpha($flaeche, true);
        imagefill($flaeche, 0, 0, $weiss ? (int) imagecolorallocate($flaeche, 255, 255, 255) : (int) imagecolorallocatealpha($flaeche, 0, 0, 0, 127));
        imagealphablending($flaeche, true);
        imagecopyresampled($flaeche, $bild, intdiv($g - $b, 2), intdiv($g - $h, 2), 0, 0, $b, $h, $breite, $hoehe);
        imagesavealpha($flaeche, true);

        ob_start();
        imagepng($flaeche, null, 9);

        return (string) ob_get_clean();
    }

    /**
     * Versionsnummer des am Tag gültigen Logos (Dokumentversion) oder null: Daraus entstehen ETag und Cache-Name der
     * App-Symbole, damit ein neues Logo ankommt.
     */
    public static function logoVersion(string $tag): ?int
    {
        return self::logo($tag)['version_id'] ?? null;
    }

    /**
     * Das Mail-Logo aus einer bestimmten Dokumentversion, z. B. der, die eine Nachricht bei ihrer Erzeugung festhielt.
     *
     * @return array{version_id: int, name: string, mime: string, inhalt: string}|null
     */
    public static function mailLogoAusVersion(int $versionId): ?array
    {
        $version = DB::table('dokument_version')->where('id', $versionId)->first();
        if ($version === null) {
            return null;
        }
        $endung = self::BILDTYPEN[(string) $version->mime] ?? null;
        $pfad = Dokumente::ablagepfad((string) $version->sha256);
        if ($endung === null || ! Dokumente::ablage()->exists($pfad)) {
            return null;
        }
        $inhalt = (string) Dokumente::ablage()->get($pfad);

        return self::istBild($inhalt) ? self::mailLogoAus($versionId, $endung, $inhalt) : null;
    }

    /** @return array{version_id: int, name: string, mime: string, inhalt: string} */
    private static function mailLogoAus(int $versionId, string $endung, string $inhalt): array
    {
        $mime = array_search($endung, self::BILDTYPEN, true) ?: 'image/png';
        $bild = @imagecreatefromstring($inhalt);
        if ($bild !== false && imagesy($bild) > self::MAIL_LOGO_HOEHE) {
            $klein = imagescale($bild, max(1, (int) round(imagesx($bild) * self::MAIL_LOGO_HOEHE / imagesy($bild))), self::MAIL_LOGO_HOEHE, IMG_BICUBIC);
            if ($klein !== false) {
                ob_start();
                if ($endung === 'png') {
                    imagealphablending($klein, false);
                    imagesavealpha($klein, true);
                    imagepng($klein, null, 9);
                } else {
                    imagejpeg($klein, null, 90);
                }
                $inhalt = (string) ob_get_clean();
            }
        }

        return ['version_id' => $versionId, 'name' => self::MAIL_LOGO_NAME.'-'.$versionId.'.'.$endung, 'mime' => $mime, 'inhalt' => $inhalt];
    }

    /**
     * Das Logo, das am Tag gilt: letzte Version des verknüpften Dokuments, nur PNG oder JPEG.
     * Ein fehlendes oder unlesbares Logo ist kein Fehler: Der Brief erscheint dann ohne Bild.
     *
     * @return array{version_id: int, endung: string, inhalt: string}|null
     */
    private static function logo(string $tag): ?array
    {
        $id = app(Vereinsparameter::class)->wert('verein.logo', $tag);
        $version = $id === null ? null : DB::table('dokument_version')->where('dokument_id', (int) $id)->orderByDesc('nummer')->first();
        $ablage = Dokumente::ablage();
        $pfad = $version === null ? null : Dokumente::ablagepfad((string) $version->sha256);
        $endung = $version === null ? null : (self::BILDTYPEN[(string) $version->mime] ?? null);

        if ($pfad === null || $endung === null || ! $ablage->exists($pfad)) {
            return null;
        }
        $inhalt = (string) $ablage->get($pfad);

        // Ein beschädigtes Bild würde jeden Brief zu Fall bringen (Typst bricht ab): dann lieber ohne Logo.
        return self::istBild($inhalt) ? ['version_id' => (int) $version->id, 'endung' => $endung, 'inhalt' => $inhalt] : null;
    }
}
