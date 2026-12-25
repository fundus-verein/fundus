<?php

declare(strict_types=1);

namespace App\Handbuch;

use App\Filament\Seiten;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Das Benutzerhandbuch (docs/handbuch/) in Fundus selbst (Fachkonzept 19.1; 20.11.2026).
 *
 * Quelle bleibt die Markdown-Datei im Repository: Sie wird im Pull Request zusammen mit der Maske geändert und auf
 * GitHub genauso gelesen. Fundus rendert sie nur. Darum gelten hier dieselben Anker wie auf GitHub
 * (Überschrift klein, Leerzeichen zu „-“, Umlaute bleiben, z. B. „vereinbarungen--mandate“).
 *
 * Angepasst wird beim Rendern:
 *  - Links „kapitel.md#anker“ zeigen auf die Handbuchseite in Fundus, Links auf Dateien außerhalb des Handbuchs
 *    (Screenshots-Anleitung für Mitwirkende) werden zu Text.
 *  - Bilder kommen über eine angemeldete Route (HandbuchBild), nur die hellen; die Dunkel-Quelle im <picture> fällt
 *    weg (20.11.2026: Screenshots nur hell).
 *
 * ZIELE ordnet jeder Seite der Verwaltung ihren Abschnitt zu. Das (?) neben dem Seitentitel zeigt ihn im Seitenpanel
 * (App\Filament\Handbuchhilfe, 26.11.2026), von dort geht es ins ganze Kapitel oder in ein eigenes Fenster. Ein
 * Test prüft, dass jede Seite ein Ziel hat und jeder Anker im Handbuch existiert.
 */
final class Handbuch
{
    /** Kapitel in der Reihenfolge des Inhaltsverzeichnisses (README); screenshots.md ist für Mitwirkende */
    public const array KAPITEL = [
        'README', 'grundlagen', 'mitglieder', 'beitraege-und-lastschrift', 'kassenbuch', 'spenden', 'vorstand',
        'antraege', 'versammlungen', 'vereinsleben', 'post-und-dokumente', 'einrichtung-und-verwaltung', 'portal', 'berichte',
    ];

    /**
     * Seite der Verwaltung => „kapitel#anker“
     *
     * @var array<class-string, string>
     */
    public const array ZIELE = [
        Seiten\Start::class => 'grundlagen#startseite',
        Seiten\Profil::class => 'grundlagen#zusammenfassung-per-e-mail',
        Seiten\Handbuch::class => 'README',
        Seiten\Vertraulichkeit::class => 'einrichtung-und-verwaltung#verpflichtung-auf-vertraulichkeit',

        Seiten\Mitglieder\Mitgliederliste::class => 'mitglieder#mitgliederliste',
        Seiten\Mitglieder\Partnerliste::class => 'mitglieder#partner',
        Seiten\Mitglieder\PartnerAnsicht::class => 'mitglieder#partneransicht',
        Seiten\Mitglieder\Gruppenliste::class => 'mitglieder#gruppen',
        Seiten\Mitglieder\Gruppenmitglieder::class => 'mitglieder#gruppen',
        Seiten\Mitglieder\Merkmalsliste::class => 'mitglieder#merkmale',
        Seiten\Mitglieder\Partnerrollenliste::class => 'mitglieder#partnerrollen',
        Seiten\Mitglieder\NachAustrittliste::class => 'mitglieder#nach-austritt',
        Seiten\Mitglieder\Adressabgleichliste::class => 'mitglieder#adressabgleich',
        Seiten\Mitglieder\Mitgliedsartenliste::class => 'mitglieder#mitgliedsarten',
        Seiten\Mitglieder\Listenimportseite::class => 'mitglieder#listen-import',

        Seiten\BeitraegeUndLastschrift\Beitragssatzliste::class => 'beitraege-und-lastschrift#beitragssätze',
        Seiten\BeitraegeUndLastschrift\Beitragsvereinbarungsliste::class => 'beitraege-und-lastschrift#vereinbarungen--mandate',
        Seiten\BeitraegeUndLastschrift\Kontoaenderungsliste::class => 'beitraege-und-lastschrift#vereinbarungen--mandate',
        Seiten\BeitraegeUndLastschrift\Beitragslaufseite::class => 'beitraege-und-lastschrift#beitragslauf',
        Seiten\BeitraegeUndLastschrift\Beitragsklaerungsliste::class => 'beitraege-und-lastschrift#beitragslauf',
        Seiten\BeitraegeUndLastschrift\Lastschriftseite::class => 'beitraege-und-lastschrift#lastschrift',
        Seiten\BeitraegeUndLastschrift\Lastschriftlaufliste::class => 'beitraege-und-lastschrift#alle-läufe',
        Seiten\BeitraegeUndLastschrift\Zahlungseingangsliste::class => 'beitraege-und-lastschrift#zahlungseingänge',
        Seiten\BeitraegeUndLastschrift\Mahnungsliste::class => 'beitraege-und-lastschrift#mahnungen',
        Seiten\BeitraegeUndLastschrift\Forderungsliste::class => 'beitraege-und-lastschrift#forderungen',
        Seiten\BeitraegeUndLastschrift\Mahnstufenliste::class => 'beitraege-und-lastschrift#mahnstufen',

        Seiten\Kassenbuch\Kontoumsatzliste::class => 'kassenbuch#kontoumsätze',
        Seiten\Kassenbuch\Buchungsliste::class => 'kassenbuch#kassenbuch',
        Seiten\Kassenbuch\Aufteilungsschluesselliste::class => 'kassenbuch#steuerliche-sphären',
        Seiten\Kassenbuch\Belegliste::class => 'kassenbuch#belege',
        Seiten\Kassenbuch\Geldkontenliste::class => 'kassenbuch#geldkonten',
        Seiten\Kassenbuch\Kategorienliste::class => 'kassenbuch#kategorien-und-belegarten',
        Seiten\Kassenbuch\Belegartenliste::class => 'kassenbuch#kategorien-und-belegarten',
        Seiten\Kassenbuch\Projektliste::class => 'kassenbuch#projekte',
        Seiten\Kassenbuch\Ruecklagenliste::class => 'kassenbuch#rücklagen',
        Seiten\Kassenbuch\Kontoabgleichliste::class => 'kassenbuch#kontoabgleich',
        Seiten\Kassenbuch\Geschaeftsjahrliste::class => 'kassenbuch#abschluss',
        Seiten\Kassenbuch\Nachkontrollliste::class => 'kassenbuch#kassenprüfung',

        Seiten\Vorstand\Besetzungsliste::class => 'vorstand#besetzung-der-ämter',
        Seiten\Vorstand\Gremienliste::class => 'vorstand#gremien--ämter',
        Seiten\Vorstand\Checkliste::class => 'vorstand#nach-der-wahl',
        Seiten\Vorstand\Beschlussliste::class => 'vorstand#beschlüsse',
        Seiten\Vorstand\Abstimmungsliste::class => 'vorstand#abstimmungen',
        Seiten\Vorstand\Antragsliste::class => 'antraege#antragsliste',
        Seiten\Vorstand\Antragsakte::class => 'antraege#antragsakte',
        Seiten\Vorstand\Foerderstufenliste::class => 'antraege#förderstufen',
        Seiten\Vorstand\Versammlungsliste::class => 'versammlungen#versammlung-planen',
        Seiten\Vorstand\Versammlungsakte::class => 'versammlungen#versammlungsakte',
        Seiten\Vorstand\Stimmberechtigtenliste::class => 'versammlungen#stimmrecht-der-mv',

        Seiten\Mitglieder\Dublettenliste::class => 'mitglieder#dubletten-zusammenführen',
        Seiten\Mitglieder\GleicheEmailliste::class => 'mitglieder#gleiche-e-mail-und-gleiche-iban',
        Seiten\Mitglieder\GleicheIbanliste::class => 'mitglieder#gleiche-e-mail-und-gleiche-iban',
        Seiten\Mitglieder\Massenaenderungsseite::class => 'mitglieder#mehrere-mitglieder-auf-einmal-ändern',
        Seiten\Berichte\Haushaltsplanseite::class => 'berichte#haushaltsplan',
        Seiten\Vorstand\Regelwerkliste::class => 'vorstand#regelwerke',
        Seiten\Vorstand\Regelwerkakte::class => 'vorstand#regelwerke',
        Seiten\Vorstand\Regelwerkgegenueberstellung::class => 'vorstand#regelwerke',
        Seiten\Vorstand\Regelwerkparameterliste::class => 'vorstand#regelwerke',
        Seiten\Vorstand\Formularfassungsliste::class => 'vorstand#formularfassungen',
        Seiten\Vorstand\Themenliste::class => 'vorstand#themen',
        Seiten\Vorstand\Themenakte::class => 'vorstand#themen',
        Seiten\Vorstand\Aufgabenliste::class => 'vorstand#aufgaben',
        Seiten\Vorstand\Sitzungsliste::class => 'vorstand#sitzungen',
        Seiten\Vorstand\Sitzungsakte::class => 'vorstand#sitzungen',
        Seiten\Start\Wiedervorlagenliste::class => 'grundlagen#wiedervorlagen',
        Seiten\Start\Pflichtenkalenderliste::class => 'grundlagen#pflichtenkalender',
        Seiten\Mitglieder\Jubilaeumsliste::class => 'mitglieder#jubiläen-und-geburtstage',
        Seiten\BeitraegeUndLastschrift\Guthabenrueckzahlungsliste::class => 'beitraege-und-lastschrift#guthaben-zurückzahlen',
        Seiten\Vereinsleben\Veranstaltungsliste::class => 'vereinsleben#veranstaltungen',
        Seiten\Vereinsleben\Kalender::class => 'vereinsleben#kalender',
        Seiten\Vereinsleben\Veranstaltungsdruck::class => 'vereinsleben#veranstaltungen',
        Seiten\Vereinsleben\Anmeldeliste::class => 'vereinsleben#anmeldungen',
        Seiten\Vereinsleben\Helferplan::class => 'vereinsleben#helferplan',
        Seiten\Vereinsleben\Inventarliste::class => 'vereinsleben#inventar',
        Seiten\Vereinsleben\Anschaffungsliste::class => 'vereinsleben#inventar',
        Seiten\Vereinsleben\Bestandsliste::class => 'vereinsleben#inventar',
        Seiten\Vereinsleben\Bestandsbestaetigungsliste::class => 'vereinsleben#inventar',
        Seiten\Vereinsleben\Inventarverzeichnisdruck::class => 'vereinsleben#inventar',

        Seiten\PostUndDokumente\Dokumentliste::class => 'post-und-dokumente#dokumente',
        Seiten\PostUndDokumente\Dokumentklassenliste::class => 'post-und-dokumente#dokumentklassen-und-stichwörter',
        Seiten\PostUndDokumente\Stapelpruefung::class => 'post-und-dokumente#eingang-bearbeiten-teilen-klasse-setzen-anlegen',
        Seiten\PostUndDokumente\Maileingang::class => 'post-und-dokumente#e-mails-und-formulare',
        Seiten\PostUndDokumente\Formulareingangsliste::class => 'post-und-dokumente#e-mails-und-formulare',
        Seiten\PostUndDokumente\Vorlagenliste::class => 'post-und-dokumente#vorlagen-und-texte',
        Seiten\PostUndDokumente\Aussendungsliste::class => 'post-und-dokumente#aussendungen',
        Seiten\PostUndDokumente\Ausgangliste::class => 'post-und-dokumente#ausgang',
        Seiten\PostUndDokumente\Postausgangliste::class => 'post-und-dokumente#postausgang',
        Seiten\PostUndDokumente\AutomatischeNachrichten::class => 'post-und-dokumente#automatische-nachrichten',
        Seiten\PostUndDokumente\Briefstapelliste::class => 'post-und-dokumente#briefstapel',
        Seiten\PostUndDokumente\Portaldateiliste::class => 'post-und-dokumente#portal-dateien',
        Seiten\PostUndDokumente\Briefempfaenger::class => 'post-und-dokumente#briefstapel',

        Seiten\Verwaltung\Einrichtungsassistent::class => 'einrichtung-und-verwaltung#einrichtungsassistent-und-abnahme',
        Seiten\Verwaltung\Abnahme::class => 'einrichtung-und-verwaltung#einrichtungsassistent-und-abnahme',
        Seiten\Verwaltung\Einrichtung::class => 'einrichtung-und-verwaltung#einrichtung-vereinsparameter',
        Seiten\Verwaltung\Benutzer::class => 'einrichtung-und-verwaltung#benutzer-und-rollen',
        Seiten\Berichte\Statistikseite::class => 'berichte#statistik',
        Seiten\Berichte\Steuerseite::class => 'berichte#steuer-und-finanzen',
        Seiten\Berichte\Vermoegensseite::class => 'berichte#vermögen',
        Seiten\Berichte\Kassenpruefungsseite::class => 'berichte#kassenprüfung',
        Seiten\Berichte\Jahresberichtseite::class => 'berichte#jahresbericht',
        Seiten\Berichte\Systemstatistikseite::class => 'berichte#system',
        Seiten\Berichte\Pruefunterlagenseite::class => 'berichte#unterlagen',
        Seiten\Verwaltung\Rollen::class => 'einrichtung-und-verwaltung#benutzer-und-rollen',
        Seiten\Verwaltung\Rechte::class => 'einrichtung-und-verwaltung#rechte',
        Seiten\Verwaltung\Schnittstellenliste::class => 'einrichtung-und-verwaltung#schnittstellen',
        Seiten\Verwaltung\Aenderungsprotokoll::class => 'einrichtung-und-verwaltung#änderungsprotokoll',
        Seiten\Verwaltung\Anmeldeprotokoll::class => 'einrichtung-und-verwaltung#anmeldeprotokoll',
        Seiten\Mitglieder\Namensantragsliste::class => 'portal#meine-mitgliedschaft',
        Seiten\Kassenbuch\Auslagenliste::class => 'kassenbuch#auslagen',
        Seiten\Verwaltung\Sicherung::class => 'einrichtung-und-verwaltung#sicherung',
        Seiten\Verwaltung\Loeschliste::class => 'einrichtung-und-verwaltung#löschliste',
        Seiten\Verwaltung\LoeschlisteDokumente::class => 'einrichtung-und-verwaltung#löschliste',
        Seiten\Verwaltung\Betroffenenanfragenliste::class => 'einrichtung-und-verwaltung#betroffenenanfragen',
        Seiten\Verwaltung\Datenschutzinformationliste::class => 'einrichtung-und-verwaltung#datenschutzinformation',
        Seiten\Verwaltung\Datenschutzvorfallliste::class => 'einrichtung-und-verwaltung#datenschutzvorfälle',
        Seiten\Verwaltung\Zugriffsprotokoll::class => 'einrichtung-und-verwaltung#zugriffsprotokoll',
        Seiten\Verwaltung\Vereinsexportseite::class => 'einrichtung-und-verwaltung#vereins-export',
        Seiten\Rechnungen\Rechnungsliste::class => 'beitraege-und-lastschrift#rechnungen',
        Seiten\Rechnungen\Leistungsvereinbarungsliste::class => 'beitraege-und-lastschrift#rechnungen',
        Seiten\Rechnungen\Leistungsartenliste::class => 'beitraege-und-lastschrift#rechnungen',
        Seiten\Spenden\Spendenliste::class => 'spenden#spenden-erfassen',
        Seiten\Spenden\Dauerspendenliste::class => 'spenden#dauerspenden',
        Seiten\Spenden\Bestaetigungsliste::class => 'spenden#zuwendungsbestätigungen',
        Seiten\Spenden\Bescheidliste::class => 'spenden#bescheide',
        Seiten\Verwaltung\LoeschlisteAblage::class => 'einrichtung-und-verwaltung#löschliste-ablage',
    ];

    /** Bilddateien, die die Route ausliefert: nur helle Screenshots aus docs/handbuch/bilder */
    public const string BILD_MUSTER = '[a-z0-9]+(?:-[a-z0-9]+)*\.png';

    /** @var array<string, array{titel: string, html: string, abschnitte: list<array{anker: string, titel: string, ebene: int, text: string}>}> */
    private array $gerendert = [];

    public static function ordner(): string
    {
        return base_path('docs/handbuch');
    }

    public static function gibtEs(string $kapitel): bool
    {
        return in_array($kapitel, self::KAPITEL, true) && is_file(self::ordner().'/'.$kapitel.'.md');
    }

    /**
     * Ziel einer Seite als [kapitel, anker]; ohne Eintrag der Anfang des Handbuchs
     *
     * @return array{0: string, 1: string}
     */
    public static function ziel(string $seite): array
    {
        [$kapitel, $anker] = array_pad(explode('#', self::ZIELE[$seite] ?? 'README', 2), 2, '');

        return [$kapitel, $anker];
    }

    /**
     * Inhaltsverzeichnis: je Kapitel Titel und Abschnitte (## und ###)
     *
     * @return list<array{kapitel: string, titel: string, abschnitte: list<array{anker: string, titel: string, ebene: int, text: string}>}>
     */
    public function inhalt(): array
    {
        $inhalt = [];
        foreach (self::KAPITEL as $kapitel) {
            if (self::gibtEs($kapitel)) {
                $k = $this->kapitel($kapitel);
                $inhalt[] = ['kapitel' => $kapitel, 'titel' => $k['titel'], 'abschnitte' => $k['abschnitte']];
            }
        }

        return $inhalt;
    }

    /**
     * Ein Kapitel als HTML samt Titel und Abschnitten
     *
     * @return array{titel: string, html: string, abschnitte: list<array{anker: string, titel: string, ebene: int, text: string}>}
     */
    public function kapitel(string $kapitel): array
    {
        if (! self::gibtEs($kapitel)) {
            $kapitel = 'README';
        }

        return $this->gerendert[$kapitel] ??= $this->rendern($kapitel);
    }

    /**
     * Ein Abschnitt als HTML: von seiner Überschrift bis vor die nächste Überschrift derselben oder einer höheren Ebene,
     * also mit seinen Unterabschnitten. Ohne passenden Anker das ganze Kapitel.
     */
    public function abschnittHtml(string $kapitel, string $anker): string
    {
        $html = $this->kapitel($kapitel)['html'];
        if ($anker === '') {
            return $html;
        }
        $teile = preg_split('/(?=<h[1-6] id="[^"]*">)/', $html) ?: [];
        $ebene = null;
        $abschnitt = '';
        foreach ($teile as $teil) {
            $kopf = preg_match('/^<h([1-6]) id="([^"]*)">/', $teil, $m) === 1 ? ['ebene' => (int) $m[1], 'anker' => html_entity_decode($m[2])] : null;
            if ($ebene === null) {
                if ($kopf !== null && $kopf['anker'] === $anker) {
                    $ebene = $kopf['ebene'];
                    $abschnitt = $teil;
                }

                continue;
            }
            if ($kopf !== null && $kopf['ebene'] <= $ebene) {
                break;
            }
            $abschnitt .= $teil;
        }

        return $ebene === null ? $html : $abschnitt;
    }

    /** Titel eines Abschnitts, ohne passenden Anker leer */
    public function abschnittTitel(string $kapitel, string $anker): string
    {
        foreach ($this->kapitel($kapitel)['abschnitte'] as $a) {
            if ($a['anker'] === $anker) {
                return $a['titel'];
            }
        }

        return '';
    }

    /**
     * Volltextsuche über alle Abschnitte, ohne Beachtung der Groß- und Kleinschreibung
     *
     * @return list<array{kapitel: string, kapiteltitel: string, anker: string, titel: string, auszug: string}>
     */
    public function suchen(string $suche): array
    {
        $suche = trim($suche);
        if (mb_strlen($suche) < 3) {
            return [];
        }
        $treffer = [];
        foreach ($this->inhalt() as $k) {
            foreach ($k['abschnitte'] as $a) {
                $stelle = mb_stripos($a['titel'].' '.$a['text'], $suche);
                if ($stelle === false) {
                    continue;
                }
                $text = $a['titel'].' '.$a['text'];
                $beginn = max(0, $stelle - 60);
                $treffer[] = [
                    'kapitel' => $k['kapitel'], 'kapiteltitel' => $k['titel'], 'anker' => $a['anker'], 'titel' => $a['titel'],
                    'auszug' => ($beginn > 0 ? '… ' : '').mb_substr($text, $beginn, 180).' …',
                ];
            }
        }

        return $treffer;
    }

    /** @return array{titel: string, html: string, abschnitte: list<array{anker: string, titel: string, ebene: int, text: string}>} */
    private function rendern(string $kapitel): array
    {
        $markdown = (string) file_get_contents(self::ordner().'/'.$kapitel.'.md');

        $umgebung = new Environment([
            // Die Quelle liegt im Repository und wird im Pull Request geprüft; <picture> darin ist gewollt
            'html_input' => 'allow',
            'allow_unsafe_links' => false,
            'heading_permalink' => [
                'apply_id_to_heading' => true, 'insert' => 'none', 'id_prefix' => '', 'fragment_prefix' => '',
                'min_heading_level' => 1, 'max_heading_level' => 3,
            ],
        ]);
        $umgebung->addExtension(new CommonMarkCoreExtension);
        $umgebung->addExtension(new GithubFlavoredMarkdownExtension);
        $umgebung->addExtension(new HeadingPermalinkExtension);
        $html = (string) new MarkdownConverter($umgebung)->convert($markdown);

        return [
            'titel' => preg_match('/<h1 id="[^"]*">(.*?)<\/h1>/s', $html, $t) === 1 ? self::reinerText($t[1]) : $kapitel,
            'html' => $this->anpassen($html),
            'abschnitte' => $this->abschnitte($html),
        ];
    }

    /** Links auf Kapitel und Bilder auf Fundus umbiegen, die Dunkel-Quelle entfernen */
    private function anpassen(string $html): string
    {
        $html = (string) preg_replace('/\s*<source[^>]*prefers-color-scheme:\s*dark[^>]*>/i', '', $html);

        // Breite und Höhe mitgeben: So steht das Layout vor dem Laden der Bilder, und der Sprung zum Abschnitt trifft
        $html = (string) preg_replace_callback('/src="bilder\/('.self::BILD_MUSTER.')"/', function (array $m): string {
            $datei = self::ordner().'/bilder/'.$m[1];
            $groesse = is_file($datei) ? getimagesize($datei) : false;

            return 'src="'.e(route('filament.verwaltung.handbuch.bild', ['datei' => $m[1]])).'"'
                .($groesse !== false ? ' width="'.$groesse[0].'" height="'.$groesse[1].'"' : '');
        }, $html);

        return (string) preg_replace_callback('/<a href="([A-Za-z0-9-]+)\.md(#[^"]*)?"([^>]*)>(.*?)<\/a>/s', function (array $m): string {
            if (! self::gibtEs($m[1])) {
                return '<span>'.$m[4].'</span>';
            }

            return '<a href="'.e(Seiten\Handbuch::getUrl(['kapitel' => $m[1]])).$m[2].'"'.$m[3].'>'.$m[4].'</a>';
        }, $html);
    }

    /**
     * Abschnitte (## und ###) mit dem Anker aus dem gerenderten HTML und ihrem Text für die Suche
     *
     * @return list<array{anker: string, titel: string, ebene: int, text: string}>
     */
    private function abschnitte(string $html): array
    {
        $teile = preg_split('/(<h[1-3] id="[^"]*">.*?<\/h[1-3]>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $abschnitte = [];
        $text = [];
        foreach ($teile as $teil) {
            if (preg_match('/^<h([1-3]) id="([^"]*)">(.*?)<\/h[1-3]>$/s', $teil, $m) === 1) {
                if ($m[1] !== '1') {
                    $abschnitte[] = ['anker' => html_entity_decode($m[2]), 'titel' => self::reinerText($m[3]), 'ebene' => (int) $m[1]];
                    $text[] = '';
                }
            } elseif ($text !== []) {
                $text[array_key_last($text)] = self::reinerText($teil);
            }
        }

        return array_map(fn (array $a, string $t): array => [...$a, 'text' => $t], $abschnitte, $text);
    }

    /** HTML zu einer Zeile Text */
    private static function reinerText(string $html): string
    {
        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));
    }
}
