<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Lastschrift\Kontoaenderungen;
use App\Portal\Portalfunktionen;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;
use League\CommonMark\CommonMarkConverter;

/**
 * Aus einer Vorlage (Markdown mit Platzhaltern) wird der fertige Inhalt einer Nachricht
 * (technik/abwaegung-brief-mail-layout.md, Abschnitt 6 und 7).
 *
 * Reihenfolge: Zuerst werden die Bedingungen ({{#wenn name}} … {{/wenn}}) aufgelöst, dann wird das Markdown in HTML gesetzt, dann werden die Platzhalter durch die
 * HTML-maskierten Werte ersetzt. So kann ein Name wie „*Weber*“ oder „<b>“ nie als Formatierung
 * oder HTML wirken. HTML im Vorlagentext selbst wird maskiert, unsichere Links entfernt.
 * Der Textteil der E-Mail ist das Markdown mit eingesetzten Werten (Markdown ist lesbarer Text).
 */
final class Textsatz
{
    /** @param array<string, string> $werte */
    public static function betreff(string $betreff, array $werte): string
    {
        return trim(Platzhalter::ersetzen(Platzhalter::bedingungen($betreff, $werte), fn (string $name): string => $werte[$name] ?? ''));
    }

    /** @param array<string, string> $werte */
    public static function html(string $markdown, array $werte): string
    {
        $html = self::seite(Platzhalter::bedingungen($markdown, $werte));
        // Ein Platzhalter als Linkziel („[im Portal]({{portal_link}})“) kommt aus CommonMark URL-kodiert zurück und blieb so
        // stehen: Der Link führte ins Leere statt aufs Portal (4.12.2026). Eingesetzt wird nur eine http(s)-Adresse.
        $html = (string) preg_replace_callback('/href="%7B%7B([a-z0-9_]+)%7D%7D"/i', function (array $t) use ($werte): string {
            $ziel = trim($werte[$t[1]] ?? '');

            return 'href="'.(preg_match('~^https?://~i', $ziel) === 1 ? htmlspecialchars($ziel, ENT_QUOTES) : '').'"';
        }, $html);

        return Platzhalter::ersetzen($html, fn (string $name): string => nl2br(htmlspecialchars($werte[$name] ?? '', ENT_QUOTES), false));
    }

    /**
     * Markdown ohne Platzhalter als HTML (Impressum, Datenschutzhinweise, Einleitung eines Formulars). Ein einfacher Umbruch
     * bleibt eine neue Zeile, in E-Mail und Seite wie im Brief (Briefsatz) und im Texteditor.
     */
    public static function seite(string $markdown): string
    {
        return (string) new CommonMarkConverter(['html_input' => 'escape', 'allow_unsafe_links' => false, 'renderer' => ['soft_break' => "<br>\n"]])->convert($markdown);
    }

    /** @param array<string, string> $werte */
    public static function text(string $markdown, array $werte): string
    {
        // Maskierte Zeichen („\*“, aus quelltext() oder von Hand) sind im reinen Text das Zeichen selbst
        $markdown = (string) preg_replace('/\\\\([\\\\`*_{}\[\]<>()#+\-.!|~])/', '$1', Platzhalter::bedingungen($markdown, $werte));

        return trim(Platzhalter::ersetzen($markdown, fn (string $name): string => $werte[$name] ?? ''))."\n";
    }

    /**
     * Das Markdown mit eingesetzten Werten, zum Bearbeiten einer fertigen Nachricht (Nachrichtbearbeitung). Zeichen, die in
     * einem Wert als Formatierung wirken würden, sind maskiert: „*Weber*“ bleibt „*Weber*“.
     *
     * @param  array<string, string>  $werte
     */
    public static function quelltext(string $markdown, array $werte): string
    {
        return trim(Platzhalter::ersetzen(Platzhalter::bedingungen($markdown, $werte), function (string $name) use ($werte): string {
            $wert = (string) preg_replace('/[\\\\`*<\[]|(?<![\pL\pN])_|_(?![\pL\pN])/u', '\\\\$0', str_replace('{{', '{ {', $werte[$name] ?? ''));

            // Was am Zeilenanfang eine Liste, Überschrift oder ein Zitat eröffnen würde
            return (string) preg_replace(['/^(\s*)([#>+-])/m', '/^(\s*\d+)([.)])(?=\s)/m'], '$1\\\\$2', $wert);
        }));
    }

    /**
     * Die vollständige HTML-Mail: fester Rahmen mit Vereinsname, Logo rechts oben und Fuß, der Text in der Mitte
     * (Fachkonzept 5.4.0, 11.3). Name, Logo, Akzentfarbe und Fuß kommen aus dem Erscheinungsbild am Tag $tag
     * (Versand- bzw. Erstellungstag), wie bei Briefen. Das Logo steht als „cid:vereinslogo.png“ im HTML; wer die
     * Mail verschickt, bettet das Bild mit Mailanhaenge ein. Nichts wird von fremden Servern geladen (15.4).
     * Im Fuß stehen die Links auf Impressum und Datenschutzhinweise (15.4) und, bei Rundbrief, Einladung und
     * Spendenaufruf, der Abmeldelink (11.3); $zweck ist der Kommunikationszweck der Nachricht.
     */
    public static function email(string $html, string $betreff, string $tag, ?int $partnerId = null, ?string $zweck = null): string
    {
        $bild = Erscheinungsbild::daten($tag);
        $logo = Erscheinungsbild::mailLogo($tag);
        $fuss = array_values(array_filter([
            implode(' · ', array_filter([$bild['name'], ...$bild['anschrift']])),
            implode(' · ', $bild['kontakt']),
            $bild['vertretung'],
        ]));

        return view('mail.rahmen', [
            'inhalt' => $html, 'verein' => $bild['name'], 'betreff' => $betreff,
            'logo' => $logo === null ? null : 'cid:'.$logo['name'], 'logoAlt' => $bild['logo_alt'],
            'akzent' => $bild['akzent'], 'fuss' => $fuss === [] ? [$bild['name']] : $fuss, 'portal' => $partnerId === null ? null : self::portalLink($partnerId),
            'links' => self::fusslinks($partnerId, $zweck, $tag),
        ])->render();
    }

    /**
     * Links im Fuß jeder Mail (Fachkonzept 15.4, 11.3): Impressum und Datenschutzhinweise, wenn der Verein den Text
     * hinterlegt hat (sonst gäbe die Seite 404), und der Abmeldelink, wo die Nachricht einen braucht.
     *
     * @return list<array{0: string, 1: string}> Beschriftung, Adresse
     */
    public static function fusslinks(?int $partnerId, ?string $zweck, string $tag): array
    {
        $parameter = app(Vereinsparameter::class);
        $links = [];
        // Mit eingeschaltetem Portal unter dessen Adresse (eigene PORTAL_URL), damit Mails nicht den Host der Verwaltung nennen
        $bereich = self::pflichtseitenImPortal($tag) ? 'portal' : 'formulare';
        foreach (['verein.impressum' => ['Impressum', $bereich.'.impressum'], 'verein.datenschutzhinweise' => ['Datenschutzhinweise', $bereich.'.datenschutz']] as $schluessel => [$text, $route]) {
            $wert = $parameter->wert($schluessel, $tag);
            if (is_string($wert) && trim($wert) !== '') {
                $links[] = [$text, route($route)];
            }
        }
        $lastschrift = self::lastschriftLink($partnerId, $zweck, $tag);
        if ($lastschrift !== null) {
            $links[] = ['Beitrag bequem per Lastschrift? Hier Mandat erteilen', $lastschrift];
        }
        $abmelden = app(Abmeldelink::class)->fuer($partnerId, $zweck);
        if ($abmelden !== null) {
            $links[] = ['Diese E-Mails abbestellen', $abmelden];
        }

        return $links;
    }

    /** Dieselben Angaben für den Textteil der Mail: Portal-Link und Fusslinks, je eine Zeile, leer ohne Angaben */
    public static function fusstext(?int $partnerId, ?string $zweck, string $tag): string
    {
        $portal = $partnerId === null ? null : self::portalLink($partnerId);
        $zeilen = array_map(fn (array $l): string => $l[0].': '.$l[1], [...($portal === null ? [] : [['Zum Mitgliederportal', $portal]]), ...self::fusslinks($partnerId, $zweck, $tag)]);

        return $zeilen === [] ? '' : "\n".implode("\n", $zeilen)."\n";
    }

    /** Pflichtseiten in Mails unter der Portaladresse, wenn das Portal an ist (die Routen dort antworten sonst 404) */
    public static function pflichtseitenImPortal(string $tag): bool
    {
        return app(Vereinsparameter::class)->wert('portal.aktiv', $tag) === true;
    }

    /**
     * „Beitrag bequem per Lastschrift?“ im Fuß einer Mail mit Zweck an ein Mitglied, das selbst zahlt (27.11.2026).
     * Nur, wenn es im Portal auch geht: Portal und Funktion „Bankverbindung ändern“ an, Mandatstext da, kein offener
     * Antrag (Kontoaenderungen::fehltMandat). Systemmails (ohne Zweck) bekommen den Link nie.
     */
    public static function lastschriftLink(?int $partnerId, ?string $zweck, string $tag): ?string
    {
        if ($partnerId === null || $zweck === null
            || app(Vereinsparameter::class)->wert('kommunikation.lastschrift_hinweis_mail', $tag) !== true
            || self::portalLink($partnerId) === null
            || ! app(Portalfunktionen::class)->an('bank_aendern', $tag)
            || ! app(Kontoaenderungen::class)->fehltMandat($partnerId, $tag)) {
            return null;
        }

        return route('portal.kontaktdaten').'#bank';
    }

    /**
     * Link auf das Mitgliederportal für den Fuß der Mail (25.11.2026): nur, wenn es eingeschaltet ist und die Person
     * heute Mitglied ist; sonst null. Ohne Schlüssel: Anmelden muss sich die Person selbst.
     */
    public static function portalLink(int $partnerId): ?string
    {
        $heute = now()->toDateString();
        if (! app(Vereinsparameter::class)->wert('portal.aktiv', $heute)) {
            return null;
        }
        $mitglied = (bool) DB::scalar('select ist_mitglied(?, ?::date)', [$partnerId, $heute]);

        return $mitglied ? route('portal.start') : null;
    }
}
