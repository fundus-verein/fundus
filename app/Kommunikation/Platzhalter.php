<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Mitglieder\Mitgliedsnummer;
use App\Partner\Partnertyp;
use App\Support\Anzeige;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Platzhalter in Vorlagen (Fachkonzept 11.3): {{name}} im Markdown-Text und im Betreff.
 *
 * Welche es gibt, steht hier und nicht in der Datenbank, weil jeder Platzhalter Code braucht, der
 * seinen Wert ermittelt. Unbekannte Platzhalter lehnt Fundus beim Speichern einer Vorlage ab, damit
 * kein Brief mit „{{vornmae}}“ hinausgeht. Werte gelten am Versandtag (Name, Anrede, Nummer).
 *
 * Dazu kommen Platzhalter je Kommunikationszweck (JE_ZWECK). Ihre Werte liefert der Bereich, der die
 * Nachricht auslöst (z. B. der Lastschriftlauf für die Vorabankündigung), als Array Name => Text.
 *
 * Platzhalter liefern nur Werte, keine Sätze (23.11.2026): Den Text schreibt der Verein in der Vorlage. Was
 * vom Fall abhängt (gibt es ein Mandat, ist die Nachricht zugleich Vorabankündigung), wählt die Vorlage mit einer
 * Bedingung {{#wenn name}} … {{#sonst}} … {{/wenn}}; sie gilt, wenn der Wert nicht leer ist. Ja/Nein-Werte sind
 * dafür „ja“ oder leer. Ausnahmen sind Listen (Forderungen der Mahnung, Tagesordnung) und die Briefanrede.
 * Zahlweg und Beitrag der Person stehen überall zur Verfügung (Beitragsangaben), Beträge einer Rechnung nur dort.
 */
final class Platzhalter
{
    /** @var array<string, string> Name => Erklärung (für die Hilfe im Vorlagen-Editor) */
    public const KATALOG = [
        'briefanrede' => 'Anrede mit Name, z. B. „Sehr geehrte Frau Weber“ (eigene Briefanrede des Partners, sonst nach dem Vereinsparameter)',
        'vorname' => 'Vorname (bei Organisationen leer)',
        'nachname' => 'Nachname bzw. Name der Organisation',
        'name' => 'voller Name, z. B. „Dr. Anna Weber“ oder „Grundschule Nord“',
        'mitgliedsnummer' => 'Mitgliedsnummer im Format des Vereins (leer ohne Mitgliedschaft)',
        'verein' => 'Name des Vereins',
        'datum' => 'Versandtag, z. B. 04.05.2026',
        // Für die Kündigungsbestätigung (20.11.2026): der Tag, der in der Satzung „zum …“ heißt
        'mitglied_bis' => 'letzter Tag der Mitgliedschaft, z. B. 31.12.2026 (leer, solange kein Austritt erfasst ist)',
        // Eine Vorlage für beide Kanäle (25.11.2026): was nur im Brief oder nur in der E-Mail steht
        'brief' => '„ja“, wenn der Text als Brief kommt, in der E-Mail leer; für {{#wenn brief}} … {{#sonst}} … {{/wenn}}',
    ] + Beitragsangaben::KATALOG;

    /**
     * Werte eines Beitragseinzugs, die mehrere Zwecke gemeinsam haben. Ob die Nachricht zugleich Dauer-Vorabankündigung
     * ist, entscheidet Fundus (Fachkonzept 8.3); den Satz dazu schreibt die Vorlage mit {{#wenn dauerankuendigung}}.
     */
    private const EINZUG = [
        'betrag' => 'Betrag des Einzugs, z. B. 24,00 € (leer, wenn noch kein Einzug feststeht)',
        'faelligkeit' => 'Fälligkeitstag des (ersten) Einzugs, z. B. 01.12.2026 (leer, wenn noch kein Einzug feststeht)',
        'faelligkeit_jaehrlich' => 'Tag und Monat des jährlichen Einzugs, z. B. 01.12.',
        'dauerankuendigung' => '„ja“, wenn die Nachricht zugleich die Vorabankündigung für alle künftigen Einzüge ist, sonst leer; für {{#wenn dauerankuendigung}}',
    ];

    /** @var array<string, array<string, string>> Zweck => [Name => Erklärung] */
    public const JE_ZWECK = [
        'vorabankuendigung' => [
            'glaeubiger_id' => 'Gläubiger-Identifikationsnummer des Vereins',
            'mandatsreferenz' => 'Mandatsreferenz',
            'iban_gekuerzt' => 'belastetes Konto, gekürzt, z. B. DE89 **** 3000',
            'kontoinhaber' => 'Kontoinhaber des belasteten Kontos',
            'bisherige_mandatsreferenz' => 'bisherige Mandatsreferenz nach einer Änderung der Referenz (nur in der ersten Ankündigung danach, sonst leer)',
        ] + self::EINZUG,
        // Begrüßung bei der Aufnahme mit SEPA-Mandat (20.11.2026): bestätigt das Mandat und kündigt den Einzug an
        'mandatsbestaetigung' => [
            'glaeubiger_id' => 'Gläubiger-Identifikationsnummer des Vereins',
            'mandatsreferenz' => 'Mandatsreferenz',
            'erteilt_am' => 'Tag, an dem das Mandat erteilt wurde, z. B. 20.11.2026',
            'iban_gekuerzt' => 'belastetes Konto, gekürzt, z. B. DE89 **** 3000',
            'kontoinhaber' => 'Kontoinhaber des belasteten Kontos',
        ] + self::EINZUG,
        // Bestätigung eines Mandats aus der Partneransicht (21.11.2026); die Einzugswerte sind leer, wenn noch kein Beitrag darüber läuft
        'mandat_bestaetigung' => [
            'glaeubiger_id' => 'Gläubiger-Identifikationsnummer des Vereins',
            'mandatsreferenz' => 'Mandatsreferenz',
            'erteilt_am' => 'Tag, an dem das Mandat erteilt wurde, z. B. 20.11.2026',
            'iban_gekuerzt' => 'belastetes Konto, gekürzt, z. B. DE89 **** 3000',
            'kontoinhaber' => 'Kontoinhaber des belasteten Kontos',
        ] + self::EINZUG,
        // Begrüßung ohne laufenden Beitragseinzug (23.11.2026, Backlog 17); die Mandatswerte sind leer ohne aktives Mandat
        'begruessung' => [
            'mandatsreferenz' => 'Mandatsreferenz eines aktiven Beitragsmandats (leer ohne Mandat; für {{#wenn mandatsreferenz}})',
            'erteilt_am' => 'Tag, an dem das Mandat erteilt wurde (leer ohne Mandat)',
            'iban_gekuerzt' => 'belastetes Konto, gekürzt, z. B. DE89 **** 3000 (leer ohne Mandat)',
            'kontoinhaber' => 'Kontoinhaber des belasteten Kontos (leer ohne Mandat)',
            'glaeubiger_id' => 'Gläubiger-Identifikationsnummer des Vereins (leer ohne Mandat)',
        ] + self::EINZUG,
        // Weitere Anlässe (23.11.2026, Backlog 17, Teil B)
        'mandat_widerruf' => [
            'mandatsreferenz' => 'Mandatsreferenz',
            'widerruf_ab' => 'Tag, ab dem das Mandat widerrufen ist, z. B. 01.12.2026',
        ],
        // Bitte um ein neues Mandat (Abkürzung A10, 28.11.2026); die Werte setzt Fundus schon in den Entwurf
        'mandat_erbitten' => [
            'mandatsreferenz' => 'Mandatsreferenz des verfallenen oder gesperrten Mandats',
            'mandat_verfallen' => '„ja“, wenn das Mandat verfallen ist (36 Monate ohne Lastschrift), sonst leer; für {{#wenn mandat_verfallen}}',
            'portal_link' => 'Adresse im Mitgliederportal, unter der die Person ein Mandat erteilt (leer, wenn das Portal oder „Bankverbindung ändern“ dort aus ist)',
        ],
        'mandat_kontowechsel' => [
            'mandatsreferenz' => 'Mandatsreferenz',
            'wechsel_ab' => 'Tag, ab dem das neue Konto gilt',
            'iban_gekuerzt' => 'neues Konto, gekürzt, z. B. DE89 **** 3000',
            'kontoinhaber' => 'Kontoinhaber des neuen Kontos',
        ] + self::EINZUG,
        'beitragsaenderung' => [
            'jahresbeitrag' => 'neuer Beitrag, z. B. 30,00 € (leer, wenn beitragsfrei)',
            'rhythmus' => 'Zahlungsrhythmus des neuen Beitrags, z. B. „jährlich“ (leer, wenn beitragsfrei)',
            'beitragsfrei' => '„ja“, wenn kein Beitrag mehr anfällt, sonst leer; für {{#wenn beitragsfrei}}',
            'aenderung_ab' => 'Tag, ab dem der neue Beitrag gilt',
            'lastschrift' => '„ja“, wenn der Beitrag per Lastschrift über ein Mandat läuft, sonst leer; für {{#wenn lastschrift}}',
        ] + self::EINZUG,
        // Die Aussendung der Einladung bringt ihre Versammlung mit (aussendung.versammlung_id, Fachkonzept 14.1)
        // Mitteilung aus dem Altdatenimport (App\Altdaten\Uebernahme, 21.11.2026). Beide Texte sind leer, wenn sie nicht zutreffen
        'uebernahme_mitteilung' => [
            'bisherige_mitgliedsnummern' => 'bisherige Mitgliedsnummern, wenn mehrere Mitgliedschaften zu einer zusammengefasst wurden, z. B. „17, 243“ (sonst leer)',
            'jahresbeitrag' => 'Jahresbeitrag der Mitgliedschaft, z. B. 24,00 € (leer, wenn keiner bekannt ist)',
            'mandatsreferenz' => 'Mandatsreferenz des Lastschriftmandats (leer ohne Mandat; für {{#wenn mandatsreferenz}})',
            'iban_gekuerzt' => 'belastetes Konto, gekürzt, z. B. DE89 **** 3000 (leer ohne Mandat)',
            'glaeubiger_id' => 'Gläubiger-Identifikationsnummer des Vereins (leer ohne Mandat)',
            'mandatsreferenz_neu' => '„ja“, wenn Fundus die Mandatsreferenz neu vergeben hat, sonst leer',
            'entfallene_mandatsreferenzen' => 'Mandatsreferenzen zusammengefasster Mitgliedschaften, die entfallen, z. B. „M-17, M-243“ (sonst leer)',
            'bisherige_mandatsreferenz' => 'bisherige Mandatsreferenz, die nicht mehr gilt (sonst leer)',
        ] + self::EINZUG,
        'einladung_mv' => [
            'versammlung_art' => 'Art der Versammlung, z. B. „ordentliche Versammlung“',
            'versammlung_datum' => 'Tag der Versammlung mit Wochentag, z. B. „Dienstag, 30.06.2026“',
            'versammlung_beginn' => 'Beginn, z. B. „19:00 Uhr“',
            'versammlung_ort' => 'Ort der Versammlung',
            'versammlung_form' => 'Form: Präsenz, hybrid oder virtuell',
            'versammlung_zugang' => 'Zugangsweg bei Online-Teilnahme (leer bei einer Präsenzversammlung)',
            'tagesordnung' => 'die Tagesordnung, je Zeile ein Punkt („TOP 1: Begrüßung“)',
        ],
        'antwort' => [
            'antworttext' => 'der Text der Antwort, den die schreibende Person eingibt (Zeilenumbrüche bleiben erhalten)',
            'betreff_original' => 'Betreff der beantworteten Mail ohne „Re:“ und „AW:“',
        ],
        // Persönliche Nachricht aus der Partneransicht (PersoenlicheNachrichten): Betreff und Text schreibt man frei
        'persoenlich' => [
            'betreff' => 'der Betreff, den die schreibende Person eingibt',
            'nachrichtentext' => 'der Text, den die schreibende Person eingibt (Zeilenumbrüche bleiben erhalten)',
        ],
        'ausschluss' => [
            'ausschluss_begruendung' => 'Begründung aus dem Ausschlussverfahren',
        ],
        // Nach dem Zusammenführen (26.11.2026); nichts aus dem anderen Eintrag außer seiner Nummer
        'zusammenfuehrung_mitteilung' => [
            'bisherige_nummer' => 'frühere Mitgliedsnummer des zusammengeführten Eintrags, wenn dessen Mitgliedschaft schon vorher geendet hatte (sonst leer)',
            'beendete_mitgliedschaft' => 'Mitgliedsnummer der doppelten Mitgliedschaft, die mit dem Zusammenführen endet (sonst leer)',
            'mitglied_seit' => 'Eintritt der bleibenden Mitgliedschaft, z. B. 01.03.2015 (leer ohne Mitgliedschaft)',
            'gespeicherte_angaben' => 'fertige Liste der gespeicherten Angaben, je Zeile eine: Mitglied seit, Anschrift, E-Mail, Telefon, Lastschrift mit gekürzter IBAN und Mandatsreferenz; leere Angaben fehlen',
            'ergaenzt' => 'was aus dem anderen Eintrag übernommen wurde, z. B. „Ihre E-Mail-Adresse und Telefonnummer“ (sonst leer)',
        ],
        'mahnung' => [
            'mahnstufe' => 'Mahnstufe, z. B. „Zahlungserinnerung“ oder „1. Mahnung“',
            'betrag' => 'gemahnter Betrag insgesamt, z. B. 24,00 €',
            'forderungen' => 'die gemahnten Forderungen, je Zeile mit Fälligkeit und offenem Betrag',
        ],
        // Mitteilung zur Rücklastschrift (4.12.2026): Werte aus App\Lastschrift\Ruecklastschriftmitteilungen
        'ruecklastschrift' => [
            'rueckgabegrund' => 'Rückgabegrund der Bank im Klartext, z. B. „Konto erloschen“',
            'rueckgabetag' => 'Tag, an dem die Bank die Lastschrift zurückgegeben hat, z. B. 02.12.2026',
            'mandatsreferenz' => 'Mandatsreferenz der zurückgegebenen Lastschrift',
            'forderungen' => 'die wieder offenen Forderungen, je Zeile mit Fälligkeit und offenem Betrag',
            'betrag' => 'offener Betrag insgesamt, mit weiterbelasteter Gebühr, z. B. 27,00 €',
            'gebuehr' => 'weiterbelastete Gebühr der Bank, z. B. 3,00 € (leer ohne Weiterbelastung); für {{#wenn gebuehr}}',
            'konto_ungueltig' => '„ja“ bei fehlerhafter IBAN, erloschenem oder gesperrtem Konto oder Konto ohne Lastschrift (AC01, AC04, AC06, AG01), sonst leer',
            'widerspruch' => '„ja“, wenn der Zahler widersprochen hat oder das Mandat fehlt (MD01, MD06, MS02), sonst leer',
            'erneuter_einzug' => '„ja“ bei einem anderen Grund (z. B. fehlende Deckung), wenn das Mandat aktiv bleibt und der nächste Lauf erneut einzieht, sonst leer',
            'bitte_ueberweisen' => '„ja“ bei einem anderen Grund, wenn das Mandat gesperrt ist und nur die Überweisung bleibt, sonst leer',
            'portal_link' => 'Adresse im Mitgliederportal, unter der die Person ein neues Mandat erteilt (leer, wenn das Portal oder „Bankverbindung ändern“ dort aus ist)',
        ],
    ];

    /**
     * Zwecke mit eigenen Platzhaltern, die trotzdem als Aussendung laufen: Die Aussendung bringt den Bezug mit,
     * aus dem Fundus die Werte holt (bei der Einladung die Versammlung). Die übrigen Zwecke erzeugt der Bereich,
     * der sie auslöst.
     */
    public const MIT_BEZUG = ['einladung_mv'];

    private const MUSTER = '/\{\{\s*([a-z_]+)\s*\}\}/';

    /** Marken der Bedingungen: {{#wenn name}}, {{#sonst}}, {{/wenn}} (23.11.2026) */
    private const BEDINGUNG = '/\{\{\s*(#wenn|#sonst|\/wenn)\s*([a-z_]*)\s*\}\}/';

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Mitgliedsnummer $mitgliedsnummer,
    ) {}

    /**
     * Platzhalter, die im Text vorkommen, aber nicht im Katalog stehen.
     *
     * @return list<string>
     */
    public static function unbekannt(string $text, string $zweck): array
    {
        return array_values(array_unique(array_diff(self::namen($text), array_keys(self::fuer($zweck)))));
    }

    /**
     * Was an den Bedingungen einer Vorlage nicht stimmt, oder null: jede {{#wenn name}} braucht ein {{/wenn}},
     * {{#sonst}} höchstens einmal und nur darin, und jede andere Marke in doppelten geschweiften Klammern ist ein
     * Tippfehler (sonst ginge „{{#wen einzug}}“ wörtlich hinaus).
     */
    public static function bedingungsfehler(string $text): ?string
    {
        preg_match_all('/\{\{[^{}]*\}\}/', $text, $marken);
        foreach ($marken[0] as $marke) {
            if (preg_match(self::MUSTER, $marke) !== 1 && preg_match(self::BEDINGUNG, $marke) !== 1) {
                return "Unbekannte Marke {$marke}. Bedingungen schreibt man {{#wenn name}} … {{#sonst}} … {{/wenn}}.";
            }
        }
        preg_match_all(self::BEDINGUNG, $text, $treffer, PREG_SET_ORDER);
        $offen = [];   // je offener Bedingung: schon ein {{#sonst}}?
        foreach ($treffer as [, $art, $name]) {
            if ($art === '#wenn' && $name === '') {
                return '{{#wenn}} braucht den Namen eines Platzhalters, z. B. {{#wenn mandatsreferenz}}.';
            }
            if ($art !== '#wenn' && $name !== '') {
                return '{{'.$art.'}} steht ohne Namen.';
            }
            if ($art === '#wenn') {
                $offen[] = false;
            } elseif ($offen === []) {
                return '{{'.$art.'}} ohne vorheriges {{#wenn …}}.';
            } elseif ($art === '#sonst') {
                if (end($offen)) {
                    return 'Zwei {{#sonst}} in derselben Bedingung.';
                }
                $offen[array_key_last($offen)] = true;
            } else {
                array_pop($offen);
            }
        }

        return $offen === [] ? null : 'Zu jedem {{#wenn …}} fehlt noch ein {{/wenn}}.';
    }

    /** Markierte Lücke im Entwurf einer persönlichen Nachricht, z. B. ‹betrag› */
    public const string LUECKE = '/‹[a-z_]+›/u';

    /**
     * Text einer Anlassvorlage als Entwurf für eine persönliche Nachricht (27.11.2026, z. B. die Mitteilung zur
     * Zusammenführung von Hand nachbauen): Platzhalter, deren Wert nur der Anlass liefert (JE_ZWECK), werden zur
     * markierten Lücke ‹name›, die man selbst ausfüllt. Bedingungen auf solche Platzhalter behalten den Wenn-Teil, weil
     * der die Lücken zeigt; Bedingungen auf allgemeine Platzhalter (z. B. {{#wenn brief}}) bleiben stehen.
     */
    public static function luecken(string $text, string $zweck): string
    {
        $anlass = self::JE_ZWECK[$zweck] ?? [];
        if ($anlass === []) {
            return $text;
        }
        $teile = preg_split('/(\{\{\s*(?:#wenn|#sonst|\/wenn)\s*[a-z_]*\s*\}\})/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $ergebnis = '';
        $stapel = [];   // je offener Bedingung: [Anlass-Platzhalter?, im Sonst-Teil?]
        foreach ($teile as $i => $teil) {
            $sichtbar = ! in_array([true, true], $stapel, true);
            if ($i % 2 === 0) {
                $ergebnis .= $sichtbar ? $teil : '';

                continue;
            }
            preg_match(self::BEDINGUNG, $teil, $m);
            [$art, $name] = [$m[1] ?? '', $m[2] ?? ''];
            if ($art === '#wenn') {
                $stapel[] = [isset($anlass[$name]), false];
                $ergebnis .= $sichtbar && ! isset($anlass[$name]) ? $teil : '';
            } elseif ($stapel !== []) {
                [$istAnlass] = $art === '#sonst' ? end($stapel) : array_pop($stapel);
                if ($art === '#sonst') {
                    $stapel[array_key_last($stapel)][1] = true;
                }
                // Marke einer allgemeinen Bedingung bleibt, wenn sie selbst sichtbar ist
                $ergebnis .= ! $istAnlass && ! in_array([true, true], $stapel, true) ? $teil : '';
            } else {
                $ergebnis .= $teil;
            }
        }
        $bedingungenAufgeloest = $ergebnis !== $text;
        $ergebnis = (string) preg_replace_callback(self::MUSTER, fn (array $t): string => isset($anlass[$t[1]]) ? '‹'.$t[1].'›' : $t[0], $ergebnis);

        // Leerzeilen nur zusammenziehen, wo eine Bedingung wegfiel; sonst bleibt der Text, wie er ist
        return ! $bedingungenAufgeloest ? $ergebnis : (string) preg_replace('/\n{3,}/', "\n\n", $ergebnis);
    }

    /**
     * Werte eines Anlasses schon in den Entwurf einer persönlichen Nachricht setzen (Abkürzung A10, 28.11.2026: die
     * Bitte um ein neues Mandat kennt Mandatsreferenz und Portal-Link, bevor der Dialog aufgeht). Wie luecken(), nur dass
     * Platzhalter und Bedingungen des Zwecks mit den Werten aufgelöst werden statt zur Lücke zu werden; was nicht in
     * $werte steht, wird weiter zur Lücke ‹name›. Allgemeine Platzhalter ({{briefanrede}}) bleiben für das Erzeugen
     * stehen; die Bedingung {{#wenn brief}} löst sich mit, wenn $werte den Kanal als „brief“ mitbringt.
     *
     * @param  array<string, string>  $werte
     */
    public static function einsetzen(string $text, string $zweck, array $werte): string
    {
        // „brief“ darf mit, weil der Dialog den Kanal schon kennt; sonst stünde {{#wenn brief}} im Entwurf
        $anlass = array_intersect_key($werte, (self::JE_ZWECK[$zweck] ?? []) + ['brief' => '']);
        if ($anlass === []) {
            return self::luecken($text, $zweck);
        }
        $teile = preg_split('/(\{\{\s*(?:#wenn|#sonst|\/wenn)\s*[a-z_]*\s*\}\})/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $ergebnis = '';
        $stapel = [];   // je offener Bedingung: [Anlass-Wert?, sichtbar]
        foreach ($teile as $i => $teil) {
            if ($i % 2 === 0) {
                $ergebnis .= ! in_array(false, array_column($stapel, 1), true) ? $teil : '';

                continue;
            }
            preg_match(self::BEDINGUNG, $teil, $m);
            [$art, $name] = [$m[1] ?? '', $m[2] ?? ''];
            if ($art === '#wenn') {
                $eigen = array_key_exists($name, $anlass);
                $ergebnis .= ! $eigen && ! in_array(false, array_column($stapel, 1), true) ? $teil : '';
                $stapel[] = [$eigen, ! $eigen || trim($anlass[$name]) !== ''];
            } elseif ($stapel !== []) {
                [$eigen, $an] = $art === '#sonst' ? end($stapel) : array_pop($stapel);
                if ($art === '#sonst') {
                    $stapel[array_key_last($stapel)][1] = $eigen ? ! $an : true;
                }
                $ergebnis .= ! $eigen && ! in_array(false, array_column($stapel, 1), true) ? $teil : '';
            }
        }
        $ergebnis = (string) preg_replace_callback(self::MUSTER, fn (array $t): string => $anlass[$t[1]] ?? $t[0], $ergebnis);
        // Leerzeilen, die mit einer aufgelösten Bedingung übrig bleiben, zusammenziehen; danach der Rest als Lücken
        $ergebnis = (string) preg_replace('/\n{3,}/', "\n\n", (string) preg_replace('/^\n+|(?<=\n\n)\n+/', '', $ergebnis));

        return self::luecken($ergebnis, $zweck);
    }

    /**
     * Löst die Bedingungen auf: Der Teil nach {{#wenn name}} bleibt, wenn der Wert nicht leer ist, sonst der Teil nach
     * {{#sonst}}. Steht eine Marke allein in ihrer Zeile, verschwindet die Zeile mit ihr, damit keine Leerzeilen
     * übrig bleiben. Läuft vor dem Markdown-Satz, setzt aber keine Werte ein (das tut ersetzen() danach).
     *
     * @param  array<string, string>  $werte
     */
    public static function bedingungen(string $text, array $werte): string
    {
        if (preg_match(self::BEDINGUNG, $text) !== 1) {
            return $text;
        }
        $text = (string) preg_replace('/^[ \t]*(\{\{\s*(?:#wenn\s+[a-z_]+|#sonst|\/wenn)\s*\}\})[ \t]*(?:\r?\n|$)/m', '$1', $text);
        $teile = preg_split(self::BEDINGUNG, $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];

        $ergebnis = '';
        $stapel = [];   // je offener Bedingung: [Eltern sichtbar, Wert gesetzt, im Sonst-Teil]
        for ($i = 0; $i < count($teile); $i += 3) {
            if (self::sichtbar($stapel)) {
                $ergebnis .= $teile[$i];
            }
            $art = $teile[$i + 1] ?? null;
            if ($art === '#wenn') {
                $stapel[] = [self::sichtbar($stapel), trim($werte[$teile[$i + 2]] ?? '') !== '', false];
            } elseif ($art === '#sonst' && $stapel !== []) {
                [$eltern, $gesetzt] = array_pop($stapel);
                $stapel[] = [$eltern, $gesetzt, true];
            } elseif ($art === '/wenn') {
                array_pop($stapel);
            }
        }

        return (string) preg_replace('/\n{3,}/', "\n\n", $ergebnis);
    }

    /** @param  list<array{0: bool, 1: bool, 2: bool}>  $stapel  je offener Bedingung: [Eltern sichtbar, Wert gesetzt, im Sonst-Teil] */
    private static function sichtbar(array $stapel): bool
    {
        if ($stapel === []) {
            return true;
        }
        [$eltern, $gesetzt, $imSonst] = $stapel[array_key_last($stapel)];

        return $eltern && ($imSonst ? ! $gesetzt : $gesetzt);
    }

    /**
     * Alle Platzhalter, die eine Vorlage dieses Zwecks verwenden darf.
     *
     * @return array<string, string> Name => Erklärung
     */
    public static function fuer(string $zweck): array
    {
        return self::KATALOG + (self::JE_ZWECK[$zweck] ?? []);
    }

    /**
     * Welche der Platzhalter dieses Zwecks stehen im Text (für die Prüfung, ob ein Bezug nötig ist).
     *
     * @return list<string>
     */
    public static function verwendet(string $text, string $zweck): array
    {
        return array_values(array_intersect(array_unique(self::namen($text)), array_keys(self::JE_ZWECK[$zweck] ?? [])));
    }

    /**
     * Namen aller Platzhalter im Text, auch die in {{#wenn name}}.
     *
     * @return list<string>
     */
    private static function namen(string $text): array
    {
        preg_match_all(self::MUSTER, $text, $werte);
        preg_match_all('/\{\{\s*#wenn\s+([a-z_]+)\s*\}\}/', $text, $bedingungen);

        return [...$werte[1], ...$bedingungen[1]];
    }

    /**
     * Ersetzt jeden Platzhalter durch das Ergebnis von $wert(name). Endet der Wert auf einen Punkt („… e. V.“) und folgt im Text
     * der Satzpunkt, bleibt nur einer stehen.
     */
    public static function ersetzen(string $text, callable $wert): string
    {
        return (string) preg_replace_callback(rtrim(self::MUSTER, '/').'(\.(?!\.))?/', function (array $t) use ($wert): string {
            $w = (string) $wert($t[1]);

            return str_ends_with($w, '.') ? $w : $w.($t[2] ?? '');
        }, $text);
    }

    /**
     * Werte für einen Partner am Versandtag.
     *
     * @return array<string, string>
     */
    public function werte(int $partnerId, string $versandtag): array
    {
        $person = DB::selectOne(
            'select anrede, titel, vorname, nachname, namenszusatz, briefanrede from personenname where partner_id = ? and gueltig @> ?::date',
            [$partnerId, $versandtag]);
        $organisation = $person === null
            ? DB::selectOne('select name, briefanrede from organisationsname where partner_id = ? and gueltig @> ?::date', [$partnerId, $versandtag])
            : null;
        $mitgliedschaft = DB::table('mitgliedschaft')->where('partner_id', $partnerId)->orderByDesc('id')->first(['id', 'mitgliedsnummer']);
        $nummer = $mitgliedschaft?->mitgliedsnummer;
        // Erster Tag mit Status „beendet“; der Tag davor ist der letzte als Mitglied (halboffene Gültigkeit, E-01)
        $beendetAb = $mitgliedschaft === null ? null
            : DB::scalar('select mitgliedschaft_austritt(?)::text', [$mitgliedschaft->id]);

        $name = $person === null ? (string) ($organisation->name ?? '')
            : trim(implode(' ', array_filter([$person->titel, $person->vorname, $person->nachname, $person->namenszusatz])));

        return [
            'briefanrede' => $this->briefanrede($person, $versandtag, $organisation, $partnerId),
            'vorname' => (string) ($person->vorname ?? ''),
            'nachname' => $person === null ? (string) ($organisation->name ?? '') : (string) $person->nachname,
            'name' => $name,
            'mitgliedsnummer' => $nummer === null ? '' : $this->mitgliedsnummer->anzeigen((int) $nummer, $versandtag),
            'verein' => (string) $this->parameter->wert('verein.name', $versandtag),
            'datum' => Anzeige::datum($versandtag),
            'mitglied_bis' => $beendetAb === null ? '' : Anzeige::datum($beendetAb.' -1 day'),
            // Den Kanal kennt erst, wer setzt (Vorlagen::nachFassung)
            'brief' => '',
        ] + Beitragsangaben::werte($partnerId, $versandtag);
    }

    /**
     * Beispielwerte für die Vorschau ohne Empfänger; Platzhalter des Zwecks zeigen ihren Namen, Ja/Nein-Werte den üblichen Fall.
     *
     * @return array<string, string>
     */
    public function beispiel(string $versandtag, string $zweck): array
    {
        $eigene = [];
        foreach (self::JE_ZWECK[$zweck] ?? [] as $name => $erklaerung) {
            // Ja/Nein-Werte: die Vorschau zeigt den üblichen Fall (mit Lastschrift und Dauerankündigung, nicht beitragsfrei)
            $eigene[$name] = str_starts_with($erklaerung, '„ja“') ? (in_array($name, ['dauerankuendigung', 'lastschrift'], true) ? 'ja' : '') : '['.$name.']';
        }
        // Ein Link braucht eine echte Adresse: „[portal_link]“ ergab in Vorschau und Testmail einen kaputten Link, der
        // nicht aufs Portal unter PORTAL_URL führte (4.12.2026); gezeigt wird dieselbe Seite wie im echten Schreiben
        if (isset($eigene['portal_link'])) {
            $eigene['portal_link'] = route('portal.kontaktdaten').'#bank';
        }

        return $eigene + [
            'briefanrede' => 'Sehr geehrte Frau Muster',
            'vorname' => 'Erika',
            'nachname' => 'Muster',
            'name' => 'Erika Muster',
            'mitgliedsnummer' => $this->mitgliedsnummer->anzeigen(42, $versandtag),
            'verein' => (string) $this->parameter->wert('verein.name', $versandtag),
            'datum' => Anzeige::datum($versandtag),
            'mitglied_bis' => '31.12.'.substr($versandtag, 0, 4),
            'zahlt_per_lastschrift' => '', 'zahlt_selbst' => 'ja', 'beitrag_im_jahr' => '24,00 €', 'beitrag_offen' => '24,00 €', 'beitrag_teilweise_offen' => '', 'beitrag_zeitraum' => substr($versandtag, 0, 4),
            'konto_verein' => trim(chunk_split((string) Beitragsangaben::vereinskonto($versandtag), 4, ' ')),
        ];
    }

    /** Eigene Briefanrede vor der Regel; Organisationen und Personen ohne Anrede neutral */
    private function briefanrede(?\stdClass $person, string $versandtag, ?\stdClass $organisation = null, int $partnerId = 0): string
    {
        if ($person === null) {
            if (filled($organisation?->briefanrede)) {
                return trim((string) $organisation->briefanrede);
            }
            // Familie: „Sehr geehrte Familie <letztes Wort des Namens>“ (Fachkonzept 5.4.1)
            if ($organisation !== null && DB::table('partner')->where('id', $partnerId)->value('typ') === 'familie') {
                return 'Sehr geehrte Familie '.Partnertyp::familiennachname((string) $organisation->name);
            }

            return 'Sehr geehrte Damen und Herren';
        }
        if (filled($person->briefanrede)) {
            return trim((string) $person->briefanrede);
        }
        $nachname = trim(implode(' ', array_filter([$person->titel, $person->nachname])));
        $persoenlich = $this->parameter->wert('kommunikation.anrede_stil', $versandtag) === 'persönlich';

        return match ([$person->anrede, $persoenlich]) {
            ['Frau', false] => "Sehr geehrte Frau {$nachname}",
            ['Herr', false] => "Sehr geehrter Herr {$nachname}",
            ['Frau', true] => "Liebe {$person->vorname} {$person->nachname}",
            ['Herr', true] => "Lieber {$person->vorname} {$person->nachname}",
            // leer oder „Person“ (neutrale Anrede, Migration anrede_person)
            default => "Guten Tag {$person->vorname} {$person->nachname}",
        };
    }
}
