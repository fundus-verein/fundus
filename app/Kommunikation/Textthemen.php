<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Regelwerke\Formularfassungen;
use App\Support\Anzeige;
use App\Vereinsparameter\Werteliste;
use Illuminate\Support\Facades\DB;

/**
 * Alle Texte des Vereins in einer Ordnung (Fachkonzept 11.3; 25.11.2026): Vorlagen, Texte aus den Vereinsparametern und
 * Formulartexte, nach Thema statt nach Alphabet. Zu jedem Text steht, wo er erscheint und wann er verschickt wird. Die Texte
 * bleiben, wo sie gespeichert sind; hier kommen sie nur zusammen. Thema und Platz der Vorlagen stehen am
 * kommunikationszweck (gruppe, reihenfolge).
 */
final class Textthemen
{
    /** @var array<string, string> */
    public const array THEMEN = [
        'mitgliedschaft' => 'Mitgliedschaft', 'beitrag' => 'Beitrag & Lastschrift', 'geld' => 'Spenden & Rechnungen',
        'verein' => 'Verein & Versammlung', 'formulare' => 'Formulare', 'rechtliches' => 'Rechtliches', 'ki' => 'KI',
    ];

    /** @var array<string, string> */
    public const array SYMBOLE = [
        'mitgliedschaft' => 'heroicon-o-users', 'beitrag' => 'heroicon-o-banknotes', 'geld' => 'heroicon-o-gift', 'verein' => 'heroicon-o-megaphone',
        'formulare' => 'heroicon-o-clipboard-document-list', 'rechtliches' => 'heroicon-o-scale', 'ki' => 'heroicon-o-sparkles',
    ];

    /** @var array<string, string> Art des Textes in der Liste, zusätzlich zu den Kanälen der Vorlagen */
    public const array ARTEN = [...Vorlagen::ARTEN, 'seite' => 'Internetseite', 'briefcode' => 'Brief (QR-Code)', 'lastschrift' => 'Lastschrift', 'formular' => 'Formular', 'ki' => 'KI-Anweisung', 'anmeldung' => 'Anmeldung'];

    /** @var array<string, array{thema: string, art: string, wo: string}> Texte aus den Vereinsparametern */
    private const array WERTE = [
        'lastschrift.mandatstext' => ['thema' => 'beitrag', 'art' => 'lastschrift', 'wo' => 'SEPA-Mandat im Online-Mitgliedsantrag'],
        'lastschrift.verwendungszweck' => ['thema' => 'beitrag', 'art' => 'lastschrift', 'wo' => 'Kontoauszug des Mitglieds bei der Beitragslastschrift'],
        'kommunikation.qr_text' => ['thema' => 'verein', 'art' => 'briefcode', 'wo' => 'neben dem QR-Code „Post lieber per E-Mail?“ auf Briefen'],
        'kommunikation.qr_text_mandat' => ['thema' => 'verein', 'art' => 'briefcode', 'wo' => 'neben dem QR-Code auf Briefen an Selbstzahler'],
        'verein.impressum' => ['thema' => 'rechtliches', 'art' => 'seite', 'wo' => 'Seite „Impressum“, verlinkt unter jedem Formular und im Portal'],
        'verein.datenschutzhinweise' => ['thema' => 'rechtliches', 'art' => 'seite', 'wo' => 'Seite „Datenschutzhinweise“, verlinkt unter jedem Formular und im Portal'],
        'verein.vertraulichkeitsverpflichtung' => ['thema' => 'rechtliches', 'art' => 'anmeldung', 'wo' => 'bei der ersten Anmeldung in der Verwaltung und nach jeder neuen Fassung zu bestätigen'],
        'dokumente.ki_anweisung' => ['thema' => 'ki', 'art' => 'ki', 'wo' => 'KI liest Dokumente im Posteingang und bei der Aufnahme'],
        'berichte.jahresbericht_anweisung' => ['thema' => 'ki', 'art' => 'ki', 'wo' => 'KI-Entwurf des Jahresberichts'],
    ];

    /** @var array<string, string> Wo eine Vorlage eingesetzt wird, wenn kein Anlass der automatischen Nachrichten sie auslöst */
    private const array EINSATZ = [
        'uebernahme_mitteilung' => 'Aussendung nach der Übernahme aus dem Altsystem',
        'beitragsinformation' => 'Aussendung „Beitragsinformation“',
        'vorabankuendigung' => 'Beiträge & Lastschrift › Lastschriften, vor dem Einzug',
        'mahnung' => 'Beiträge & Lastschrift › Mahnungen',
        'ruecklastschrift' => 'Beiträge & Lastschrift › Lastschrift › Rücklastschriften klären › Anschreiben …',
        'mandat_erbitten' => 'Partneransicht und Vereinbarungen & Mandate › Neues Mandat erbitten …, bei verfallenem oder gesperrtem Mandat',
        'spendenaufruf' => 'Aussendung', 'rundbrief' => 'Aussendung',
        'spendendank' => 'Kassenbuch › Spenden, ab dem eingestellten Betrag',
        'zuwendungsbestaetigung' => 'Kassenbuch › Zuwendungsbestätigungen, Versand',
        'rechnung' => 'Rechnungen, Versand', 'auslagenbescheid' => 'Kassenbuch › Auslagen, Entscheidung',
        'einladung_mv' => 'Versammlungsakte › Einladung', 'veranstaltungseinladung' => 'Vereinsleben › Veranstaltungen, Einladung',
        'helfererinnerung' => 'automatisch vor dem Helferdienst', 'antragskorrespondenz' => 'Förderantrag, Rückfragen und Bescheid',
        'persoenlich' => 'Partneransicht › Mail oder Brief', 'antwort' => 'Posteingang › Antworten',
    ];

    public function __construct(
        private readonly Vorlagen $vorlagen,
        private readonly Anlaesse $anlaesse,
        private readonly Werteliste $werte,
        private readonly Formularfassungen $formulare,
        private readonly Mustertexte $mustertexte,
    ) {}

    /**
     * @return array<string, array<string, mixed>> Schlüssel => Zeile: art (vorlage, wert, formular), thema, kanal, bezeichnung, betreff, wo, stand …
     */
    public function liste(string $stichtag, ?string $thema = null): array
    {
        $herkunft = $this->mustertexte->herkunft();
        $zeilen = [];
        foreach ($this->vorlagen->liste($stichtag) as $v) {
            $anlaesse = array_filter(Anlaesse::KATALOG, fn (array $a): bool => in_array($v->zweck, $a['zwecke'], true));
            $zeilen[(string) $v->id] = [
                ...(array) $v, 'art' => 'vorlage', 'thema' => $v->gruppe, 'herkunft' => $herkunft[(int) $v->id] ?? Mustertexte::HERKUNFT_EIGEN,
                // Eigene Vorlagen nutzt Fundus nie von selbst, sie stehen nur zur Auswahl (5.12.2026)
                'wo' => $v->eigen ? 'Eigene Vorlage ('.$v->zweck_bezeichnung.'): Auswahl in Mail, Brief und Antworten' : ($anlaesse === [] ? (self::EINSATZ[$v->zweck] ?? '') : implode(' · ', array_map(
                    fn (string $anlass, array $a): string => $a['bezeichnung'].': '.Anlaesse::MODI[$this->anlaesse->modus($anlass, $stichtag)], array_keys($anlaesse), $anlaesse))),
                'parameter' => $v->eigen ? [] : array_column($anlaesse, 'parameter'),
                'stand' => "Fassung {$v->version}, ab ".Anzeige::datum($v->gilt_ab).((int) $v->anhaenge === 0 ? '' : ', '.$v->anhaenge.((int) $v->anhaenge === 1 ? ' Anhang' : ' Anhänge')),
            ];
        }
        $werte = $this->werte->zeilen(schluessel: array_keys(self::WERTE));
        foreach (self::WERTE as $schluessel => $w) {
            if (! isset($werte[$schluessel])) {
                continue;
            }
            $z = $werte[$schluessel];
            $zeilen['wert:'.$schluessel] = [
                'art' => 'wert', 'schluessel' => $schluessel,
                // Ohne Vorgabe der Software ist der Text vom Verein selbst; ein leerer Text gehört niemandem
                'herkunft' => blank($z['wert_roh']) ? null : (! $z['abweichend'] ? Mustertexte::HERKUNFT_MUSTER : ($z['vorgabe_leer'] ? Mustertexte::HERKUNFT_EIGEN : Mustertexte::HERKUNFT_GEAENDERT)), 'thema' => $w['thema'], 'kanal' => $w['art'], 'bezeichnung' => $z['bezeichnung'],
                'betreff' => str($z['wert'])->squish()->limit(110)->toString(), 'wo' => $w['wo'], 'anhaenge' => 0,
                'stand' => $z['antrag'] !== null ? 'offener Antrag' : ($z['geplant'] !== null ? 'geplant '.mb_substr($z['geplant'], 0, 13) : ($z['eigener'] ? 'ab '.Anzeige::datum((string) $z['ab']) : 'Text der Software')),
                'leer' => blank($z['wert_roh']),
            ];
        }
        foreach (Formularfassungen::ARTEN as $art => $titel) {
            $f = $this->formulare->am($art, $stichtag);
            $zeilen['formular:'.$art] = [
                'art' => 'formular', 'herkunft' => $f === null ? Mustertexte::HERKUNFT_MUSTER : Mustertexte::HERKUNFT_GEAENDERT, 'thema' => 'formulare', 'kanal' => 'formular', 'bezeichnung' => $titel,
                'betreff' => str((string) ($f->einleitung ?? $f->erklaerung ?? 'Text der Software'))->squish()->limit(110)->toString(),
                'wo' => 'öffentliches Formular und Papiervorlage, Einleitung und Erklärung', 'anhaenge' => 0,
                'stand' => $f === null ? 'Text der Software' : "Fassung {$f->nummer}, ab ".Anzeige::datum((string) $f->gilt_ab),
            ];
        }

        // Stabil nach Thema; innerhalb eines Themas die Reihenfolge von oben
        $rang = array_flip(array_keys(self::THEMEN));
        uasort($zeilen, fn (array $a, array $b): int => ($rang[$a['thema']] ?? 99) <=> ($rang[$b['thema']] ?? 99));

        return $thema === null ? $zeilen : array_filter($zeilen, fn (array $z): bool => $z['thema'] === $thema);
    }

    /** @return array<string, string> Zwecke für Auswahllisten, in der Ordnung der Themen */
    public static function zwecke(): array
    {
        $rang = array_flip(array_keys(self::THEMEN));

        // Ohne „alle“ und ohne die Zwecke ohne Vorlage (Weiterleitung, Kontaktantwort): für sie gibt es keine Vorlage
        return DB::table('kommunikationszweck')->where('schluessel', '<>', 'alle')->whereNotIn('schluessel', Nachrichten::OHNE_VORLAGE)
            ->get(['schluessel', 'bezeichnung', 'gruppe', 'reihenfolge'])
            ->sortBy(fn (\stdClass $z): array => [$rang[$z->gruppe] ?? 99, $z->reihenfolge, $z->bezeichnung])
            ->mapWithKeys(fn (\stdClass $z): array => [(string) $z->schluessel => (string) $z->bezeichnung])->all();
    }
}
