<?php

declare(strict_types=1);

namespace App\Formulare;

/**
 * E-Mail-Adressen auf öffentlichen Seiten (Impressum, Datenschutzhinweise; Fachkonzept 15.4) nicht als Klartext ins HTML
 * schreiben, damit einfache Adress-Sammler sie nicht finden (27.11.2026).
 *
 * Warum kein Bild: Ein Bild braucht für Screenreader einen Alternativtext, den Sammler genauso lesen (WCAG 1.1.1), und die
 * Anbieterkennzeichnung verlangt eine schnelle elektronische Kontaktaufnahme (§ 5 DDG). Darum:
 *   - Im HTML steht „name [at] verein [punkt] de“ und die Adresse umgedreht und Base64-kodiert in data-adresse.
 *   - Das eigene Skript (resources/js/portal.js, emailschutz) setzt daraus im Browser einen anklickbaren mailto-Link.
 *   - Ohne JavaScript bleibt die lesbare Umschreibung stehen.
 * Namen und Postanschrift bleiben Text: Sie sind Pflichtangaben und ohnehin öffentlich; die Seiten tragen noindex.
 */
final class Emailschutz
{
    private const string MUSTER = '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/';

    /** HTML aus Textsatz::seite(): mailto-Links und bloße Adressen werden geschützt, alles andere bleibt unverändert. */
    public static function html(string $html): string
    {
        // Zuerst Links (<a href="mailto:…">…</a>), die CommonMark aus <adresse@…> oder [Text](mailto:…) macht
        $html = (string) preg_replace_callback('/<a href="mailto:([^"]+)"[^>]*>(.*?)<\/a>/is', function (array $treffer): string {
            $adresse = html_entity_decode($treffer[1], ENT_QUOTES | ENT_HTML5);
            // Umlaut-Adressen ließen sich nicht byteweise umdrehen; sie bleiben, wie sie sind (selten)
            if (preg_match('/[^\x21-\x7e]/', $adresse) === 1) {
                return $treffer[0];
            }
            $text = html_entity_decode(strip_tags($treffer[2]), ENT_QUOTES | ENT_HTML5);

            return self::geschuetzt($adresse, $text === $adresse ? null : $text);
        }, $html);

        // Dann bloße Adressen im Text, nie innerhalb eines Tags (Attribute, auch das eben gesetzte data-adresse)
        $teile = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        foreach ($teile as $i => $teil) {
            if (! str_starts_with($teil, '<')) {
                $teile[$i] = (string) preg_replace_callback(self::MUSTER, fn (array $t): string => self::geschuetzt($t[0]), $teil);
            }
        }

        return implode('', $teile);
    }

    /** Lesbare Umschreibung ohne @ und Punkte, z. B. „vorstand [at] verein [punkt] de“ */
    public static function umschrieben(string $adresse): string
    {
        return str_replace(['@', '.'], [' [at] ', ' [punkt] '], $adresse);
    }

    private static function geschuetzt(string $adresse, ?string $text = null): string
    {
        $kodiert = base64_encode(strrev($adresse));
        $anzeige = e($text ?? self::umschrieben($adresse));

        return '<span class="whitespace-nowrap" data-emailschutz="'.$kodiert.'"'.($text === null ? '' : ' data-text="1"').'>'.$anzeige.'</span>';
    }
}
