<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Rechnungen\Girocodeerzeugung;
use App\Support\Anzeige;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\ListBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\ListItem;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Extension\CommonMark\Node\Inline\Emphasis;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\CommonMark\Node\Inline\Strong;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\MarkdownParser;

/**
 * Brieftext als Datenstruktur für den Briefsatz (technik/abwaegung-brief-mail-layout.md, E-14).
 *
 * Das Markdown der Vorlage wird hier nicht in Satz-Quelltext übersetzt, sondern in Absätze, Listen
 * und Textstücke mit Auszeichnung (fett, kursiv, Link). Die Briefvorlage liest diese Struktur als
 * JSON; Werte bleiben dadurch Daten und können nie als Befehl wirken. Platzhalter werden erst in den
 * Textstücken ersetzt, also nach dem Markdown: Ein Name wie „*Weber*“ wird nicht kursiv.
 *
 * Ein einfacher Zeilenumbruch im Markdown bleibt im Brief ein Zeilenumbruch (Grußformel, Unterschrift).
 */
final class Briefsatz
{
    /**
     * Momentaufnahme eines Briefs für `nachricht.inhalt_satz`: Anschriftfeld, Ort und Datum, Betreff, Text.
     * `qr` sagt, ob der gedruckte Brief den Code „Post lieber per E-Mail?“ trägt (Umstellcodes::vorgesehen). Der Code
     * selbst entsteht erst im Briefstapel und steht nie in der Momentaufnahme.
     *
     * @param  list<array<string, mixed>>  $bloecke
     * @return array{anschrift: list<string>, plz: string, datum: string, betreff: string, bloecke: list<array<string, mixed>>, qr: bool, qr_email: bool, qr_mandat: bool}
     */
    public static function satz(int $partnerId, int $anschriftId, string $versandtag, string $betreff, array $bloecke): array
    {
        $ort = trim((string) app(Vereinsparameter::class)->wert('verein.ort', $versandtag));
        $angebot = app(Umstellcodes::class)->angebot($partnerId, $versandtag);
        $datum = Anzeige::datum($versandtag);

        return [
            'anschrift' => Anschriftfeld::zeilen($partnerId, $anschriftId, $versandtag),
            'plz' => (string) DB::table('anschrift_zustand')->where('anschrift_id', $anschriftId)->whereRaw('gueltig @> ?::date', [$versandtag])->value('plz'),
            'datum' => $ort === '' ? $datum : "{$ort}, {$datum}",
            'betreff' => $betreff,
            'bloecke' => $bloecke,
            'qr' => in_array(true, $angebot, true), 'qr_email' => $angebot['email'], 'qr_mandat' => $angebot['mandat'],
        ];
    }

    /**
     * GiroCode auf Mahnung und Pflichtschreiben (7.9), wenn der Verein ihn will: Betrag, Vereinskonto und Mitgliedsnummer
     * als Zweck. Pflichtschreiben nehmen, was die Person per Überweisung noch offen hat; wer per Lastschrift zahlt,
     * bekommt keinen Code. Der Inhalt steht im Satz, das Bild entsteht beim Setzen. Am Ende
     * des Zwecks steht ein Kennzeichen, damit die Statistik Zahlungen über den Code zählen kann (nur der Code trägt es).
     *
     * @param  array<string, string>  $zusatz
     * @return array{giro?: array{inhalt: string}}
     */
    public static function girocode(string $zweck, int $partnerId, array $zusatz, string $tag): array
    {
        $parameter = app(Vereinsparameter::class);
        $betrag = match (true) {
            ! self::traegtGirocode($zweck, $tag) => '',
            $zweck === 'mahnung' => str_replace(',', '.', (string) preg_replace('/[^0-9,]/', '', $zusatz['betrag'] ?? '')),
            default => Beitragsangaben::offenPerUeberweisung($partnerId),
        };
        if ($betrag === '') {
            return [];
        }
        $iban = Beitragsangaben::vereinskonto($tag);
        if ($iban === null) {
            return [];
        }
        $nr = DB::table('mitgliedschaft')->where('partner_id', $partnerId)->orderByDesc('id')->value('mitgliedsnummer');

        return ['giro' => ['inhalt' => Girocodeerzeugung::inhalt((string) ($parameter->wert('lastschrift.name_bei_bank', $tag) ?: $parameter->wert('verein.name', $tag)), $iban,
            number_format((float) $betrag, 2, '.', ''), 'Beitrag'.($zweck === 'mahnung' ? '' : ' '.Beitragsangaben::zeitraum($partnerId, $tag)).($nr === null ? '' : ($zweck === 'mahnung' ? '' : ',').' Mitglied '.$nr).' '.Girocodeerzeugung::KENNZEICHEN)]];
    }

    /** Will der Verein zu diesem Zweck einen GiroCode? */
    private static function traegtGirocode(string $zweck, string $tag): bool
    {
        $parameter = app(Vereinsparameter::class);

        return match ($zweck) {
            'mahnung' => $parameter->wert('kommunikation.girocode_mahnung', $tag) === true,
            'rechnung' => false,
            default => match ($parameter->wert('kommunikation.girocode_selbstzahler', $tag)) {
                'beitragsinformation' => $zweck === 'beitragsinformation',
                'pflichtschreiben' => DB::table('kommunikationszweck')->where('schluessel', $zweck)->where('pflicht', true)->exists(),
                default => false,
            },
        };
    }

    /**
     * Für die Vorschau einer Vorlage ohne Empfänger: ein Code an derselben Stelle, mit ungültiger IBAN, damit niemand danach überweist.
     *
     * @return array{giro?: array{inhalt: string}}
     */
    public static function girocodeBeispiel(string $zweck, string $tag): array
    {
        return self::traegtGirocode($zweck, $tag) ? ['giro' => ['inhalt' => Girocodeerzeugung::inhalt('Muster, bitte nicht überweisen', 'DE00000000000000000000', '24.00', 'Muster')]] : [];
    }

    /**
     * Bild zum GiroCode für den Arbeitsordner von Typst; ersetzt den Inhalt im Satz durch den Dateinamen.
     *
     * @param  array<string, mixed>  $satz
     * @return array<string, string>
     */
    public static function girodatei(array &$satz, string $name): array
    {
        $inhalt = is_array($satz['giro'] ?? null) ? ($satz['giro']['inhalt'] ?? null) : null;
        if (! is_string($inhalt)) {
            $satz['giro'] = false;

            return [];
        }
        $satz['giro'] = ['datei' => $name];

        return [$name => Girocodeerzeugung::svg($inhalt)];
    }

    /**
     * Kopf- und Fußdaten, die jeder Brief der Vorlage resources/typst braucht (Absenderzeile, Briefkopf,
     * Fußzeile). Die zugehörigen Bilddateien liefert dateien().
     *
     * @return array{verein: string, absender: string, kopf: array<string, mixed>, erstellt: string}
     */
    public static function rahmen(string $tag): array
    {
        return [
            'verein' => (string) app(Vereinsparameter::class)->wert('verein.name', $tag),
            'absender' => Erscheinungsbild::absender($tag),
            'kopf' => Erscheinungsbild::daten($tag),
            'erstellt' => Anzeige::datum($tag),
        ];
    }

    /**
     * Bilddateien des Erscheinungsbilds (Logo) für den Arbeitsordner von Typst.
     *
     * @return array<string, string>
     */
    public static function dateien(string $tag): array
    {
        return Erscheinungsbild::dateien($tag);
    }

    /**
     * Ein einzelner Brief als PDF, mit derselben Vorlage wie der Briefstapel (Vorschau, E-14).
     *
     * @param  array<string, mixed>  $satz  wie von satz() oder aus `nachricht.inhalt_satz`
     * @param  list<int>  $anlagen  Dokumentversionen, deren PDF-Seiten hinter den Brief kommen (Anhaenge::fuerBrief)
     * @param  list<array{pfad: string, name: string}>  $ungespeichert  noch nicht abgelegte PDF-Dateien (Vorschau im Dialog)
     */
    public static function pdf(array $satz, string $titel, string $tag, array $anlagen = [], array $ungespeichert = []): string
    {
        $beilagen = app(Anhaenge::class)->fuerBrief($anlagen, $ungespeichert);
        $satz['anlagen'] = $beilagen['satz'];
        $giro = self::girodatei($satz, 'giro.svg');
        // Außerhalb des Briefstapels nie ein echter Code: Vorschau und Verlauf zeigen an seiner Stelle ein graues Feld
        $satz['qr'] = ($satz['qr'] ?? false) === true ? app(Umstellcodes::class)->platzhalter($tag, (bool) ($satz['qr_email'] ?? true), (bool) ($satz['qr_mandat'] ?? false)) : false;

        return Typst::pdf('brief.typ', ['titel' => $titel, ...self::rahmen($tag), 'brief' => $satz],
            [...self::dateien($tag), ...$beilagen['dateien'], ...$giro], pdfA: $beilagen['satz'] === []);
    }

    /**
     * @param  array<string, string>  $werte
     * @return list<array<string, mixed>> Blöcke: {art: absatz|ueberschrift|liste, …}
     */
    public static function bloecke(string $markdown, array $werte): array
    {
        $umgebung = new Environment(['html_input' => 'escape', 'allow_unsafe_links' => false]);
        $umgebung->addExtension(new CommonMarkCoreExtension);
        $dokument = new MarkdownParser($umgebung)->parse(Platzhalter::bedingungen($markdown, $werte));

        $bloecke = [];
        foreach ($dokument->children() as $block) {
            $b = self::block($block, $werte);
            if ($b !== null) {
                $bloecke[] = $b;
            }
        }

        return $bloecke;
    }

    /**
     * @param  array<string, string>  $werte
     * @return array<string, mixed>|null
     */
    private static function block(Node $block, array $werte): ?array
    {
        return match (true) {
            $block instanceof Paragraph => ['art' => 'absatz', 'teile' => self::teile($block, $werte)],
            $block instanceof Heading => ['art' => 'ueberschrift', 'teile' => self::teile($block, $werte)],
            $block instanceof ListBlock => [
                'art' => 'liste',
                'nummeriert' => $block->getListData()->type === ListBlock::TYPE_ORDERED,
                'start' => (int) ($block->getListData()->start ?? 1),
                'punkte' => array_map(fn (Node $punkt): array => self::punkt($punkt, $werte), iterator_to_array($block->children(), false)),
            ],
            // Zitate, Codeblöcke, Trennlinien: als einfacher Absatz mit dem enthaltenen Text
            default => ($t = trim(self::klartext($block, $werte))) === '' ? null : ['art' => 'absatz', 'teile' => [['text' => $t]]],
        };
    }

    /**
     * Ein Listenpunkt: seine Absätze hintereinander, getrennt durch einen Zeilenumbruch.
     *
     * @param  array<string, string>  $werte
     * @return list<array<string, mixed>>
     */
    private static function punkt(Node $punkt, array $werte): array
    {
        $teile = [];
        if ($punkt instanceof ListItem) {
            foreach ($punkt->children() as $kind) {
                if ($teile !== []) {
                    $teile[] = ['umbruch' => true];
                }
                $teile = [...$teile, ...self::teile($kind, $werte)];
            }
        }

        return $teile;
    }

    /**
     * Textstücke eines Blocks mit ihrer Auszeichnung.
     *
     * @param  array<string, string>  $werte
     * @param  array{fett?: bool, kursiv?: bool, link?: string}  $stil
     * @return list<array<string, mixed>>
     */
    private static function teile(Node $knoten, array $werte, array $stil = []): array
    {
        $teile = [];
        foreach ($knoten->children() as $kind) {
            $neu = match (true) {
                $kind instanceof Text, $kind instanceof Code => [['text' => self::einsetzen($kind->getLiteral(), $werte)] + $stil],
                $kind instanceof Newline => [['umbruch' => true]],
                $kind instanceof Strong => self::teile($kind, $werte, ['fett' => true] + $stil),
                $kind instanceof Emphasis => self::teile($kind, $werte, ['kursiv' => true] + $stil),
                $kind instanceof Link => self::teile($kind, $werte, ['link' => $kind->getUrl()] + $stil),
                default => self::teile($kind, $werte, $stil),
            };
            $teile = [...$teile, ...$neu];
        }

        return $teile;
    }

    /** @param array<string, string> $werte */
    private static function klartext(Node $knoten, array $werte): string
    {
        $text = '';
        foreach ($knoten->iterator() as $kind) {
            if ($kind instanceof Text || $kind instanceof Code) {
                $text .= self::einsetzen($kind->getLiteral(), $werte);
            } elseif ($kind instanceof Newline) {
                $text .= "\n";
            }
        }

        return $text;
    }

    /** @param array<string, string> $werte */
    private static function einsetzen(string $text, array $werte): string
    {
        return Platzhalter::ersetzen($text, fn (string $name): string => $werte[$name] ?? '');
    }
}
