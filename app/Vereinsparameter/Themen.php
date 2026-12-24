<?php

declare(strict_types=1);

namespace App\Vereinsparameter;

/**
 * Ordnung der Vereinsparameter (Fachkonzept 5.12; 25.11.2026): Thema → Gruppe → Reihenfolge, statt Alphabet. Jeder
 * Parameter nennt im Katalog seine Gruppe und seinen Platz darin; welche Gruppen es gibt und in welchem Thema sie stehen, steht
 * hier. Die Ordnung gilt überall, wo Einrichtungswerte gezeigt werden (Einrichtung, Texte, Zahnrad der Fachseiten).
 *
 * „schalter“ nennt den Funktionsschalter, ohne den die Werte einer Gruppe nicht wirken; „selten“ heißt: eingeklappt.
 */
final class Themen
{
    /** @var array<string, array{titel: string, symbol: string, gruppen: array<string, array{titel: string, hinweis: string, schalter: ?string, selten: bool}>}> */
    public const array THEMEN = [
        'verein' => ['titel' => 'Vereinsdaten', 'symbol' => 'heroicon-o-building-office-2', 'gruppen' => [
            'name' => ['titel' => 'Name und Anschrift', 'hinweis' => 'Stehen im Briefkopf, in E-Mails und auf den öffentlichen Seiten.', 'schalter' => null, 'selten' => false],
            'register' => ['titel' => 'Register, Steuern, Geschäftsjahr', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'erscheinungsbild' => ['titel' => 'Logo, Farbe und Schrift', 'hinweis' => '', 'schalter' => null, 'selten' => false],
        ]],
        'funktionen' => ['titel' => 'Funktionen an/aus', 'symbol' => 'heroicon-o-power', 'gruppen' => [
            'funktionen' => ['titel' => 'Bereiche der Software', 'hinweis' => 'Ausgeschaltetes verschwindet aus Menüs und Einrichtung; Erfasstes bleibt erhalten.', 'schalter' => null, 'selten' => false],
            'formulare_schalter' => ['titel' => 'Öffentliche Formulare', 'hinweis' => 'Offen sind sie nur, wenn auch Impressum und Datenschutzhinweise stehen.', 'schalter' => null, 'selten' => false],
        ]],
        'mitglieder' => ['titel' => 'Mitglieder & Portal', 'symbol' => 'heroicon-o-users', 'gruppen' => [
            'mitgliedschaft' => ['titel' => 'Mitgliedschaft', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'austritt' => ['titel' => 'Kündigung, Streichung, Ausschluss', 'hinweis' => 'Nach der Satzung des Vereins.', 'schalter' => null, 'selten' => false],
            'portal' => ['titel' => 'Mitgliederportal', 'hinweis' => '', 'schalter' => 'portal.aktiv', 'selten' => false],
            'portal_funktionen' => ['titel' => 'Portal: was Mitglieder selbst tun können', 'hinweis' => 'Ausgeschaltetes verschwindet aus dem Portal; Erfasstes bleibt erhalten.', 'schalter' => 'portal.aktiv', 'selten' => false],
            'formulare' => ['titel' => 'Öffentliche Formulare: Fristen', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'adresspruefung' => ['titel' => 'Adressprüfung', 'hinweis' => '', 'schalter' => 'adresspruefung.aktiv', 'selten' => true],
            'altdaten' => ['titel' => 'Altdatenimport', 'hinweis' => 'Nur für die Übernahme aus einem Altsystem.', 'schalter' => null, 'selten' => true],
        ]],
        'beitrag' => ['titel' => 'Beiträge & Lastschrift', 'symbol' => 'heroicon-o-banknotes', 'gruppen' => [
            'beitrag' => ['titel' => 'Beiträge', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'glaeubiger' => ['titel' => 'Gläubigerangaben', 'hinweis' => 'Bei der Bank beantragt; eine Änderung braucht die zweite Person.', 'schalter' => null, 'selten' => false],
            'lastschrift' => ['titel' => 'Lastschrift', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'rechnung' => ['titel' => 'Rechnungen', 'hinweis' => '', 'schalter' => 'rechnung.aktiv', 'selten' => false],
        ]],
        'kasse' => ['titel' => 'Kassenbuch & Spenden', 'symbol' => 'heroicon-o-book-open', 'gruppen' => [
            'kassenbuch' => ['titel' => 'Kassenbuch', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'spenden' => ['titel' => 'Spenden und Zuwendungsbestätigungen', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'auslagen' => ['titel' => 'Auslagenerstattung', 'hinweis' => '', 'schalter' => 'auslagen.aktiv', 'selten' => false],
            'haushalt' => ['titel' => 'Haushaltsplan', 'hinweis' => '', 'schalter' => 'haushalt.aktiv', 'selten' => false],
            'steuergrenzen' => ['titel' => 'Steuerliche Grenzen', 'hinweis' => 'Ändern sich nur, wenn der Gesetzgeber sie ändert.', 'schalter' => null, 'selten' => true],
        ]],
        'vorstand' => ['titel' => 'Vorstand & Versammlung', 'symbol' => 'heroicon-o-scale', 'gruppen' => [
            'vorstand' => ['titel' => 'Vorstand', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'abstimmung' => ['titel' => 'Abstimmungen', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'versammlung' => ['titel' => 'Mitgliederversammlung', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'antrag' => ['titel' => 'Förderanträge', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'berichte' => ['titel' => 'Berichte', 'hinweis' => '', 'schalter' => null, 'selten' => false],
        ]],
        'post' => ['titel' => 'Post & Versand', 'symbol' => 'heroicon-o-envelope', 'gruppen' => [
            'anrede' => ['titel' => 'Anrede', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'ausgang' => ['titel' => 'Ausgang', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'codes' => ['titel' => 'QR-Codes und GiroCode auf Briefen', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'zusammenfassung' => ['titel' => 'Zusammenfassung „Zu erledigen“', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'postfach' => ['titel' => 'Vereinspostfach', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'versand' => ['titel' => 'Technik des Versands', 'hinweis' => 'Nur ändern, wenn der Mailserver es verlangt.', 'schalter' => null, 'selten' => true],
        ]],
        'dokumente' => ['titel' => 'Dokumente & Ablage', 'symbol' => 'heroicon-o-document-duplicate', 'gruppen' => [
            'stapel' => ['titel' => 'Stapel scannen und aufteilen', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'ki' => ['titel' => 'KI-Vorschläge', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'ablage' => ['titel' => 'Ablageplan', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'sicherung' => ['titel' => 'Lesbare Sicherung', 'hinweis' => '', 'schalter' => null, 'selten' => false],
        ]],
        'vereinsleben' => ['titel' => 'Vereinsleben', 'symbol' => 'heroicon-o-calendar-days', 'gruppen' => [
            'veranstaltungen' => ['titel' => 'Veranstaltungen', 'hinweis' => '', 'schalter' => 'veranstaltungen.aktiv', 'selten' => false],
            'inventar' => ['titel' => 'Inventar', 'hinweis' => '', 'schalter' => 'inventar.aktiv', 'selten' => false],
        ]],
        'nummern' => ['titel' => 'Nummern und Formate', 'symbol' => 'heroicon-o-hashtag', 'gruppen' => [
            'nummern' => ['titel' => 'Nummern und Formate', 'hinweis' => 'Gelten für neue Nummern; vergebene ändern sich nicht.', 'schalter' => null, 'selten' => false],
        ]],
        'freigaben' => ['titel' => 'Freigaben (Vier-Augen)', 'symbol' => 'heroicon-o-check-badge', 'gruppen' => [
            'freigaben' => ['titel' => 'Was eine zweite Person freigibt', 'hinweis' => '', 'schalter' => null, 'selten' => false],
        ]],
        'sicherheit' => ['titel' => 'Sicherheit & Betrieb', 'symbol' => 'heroicon-o-shield-check', 'gruppen' => [
            'anmeldung' => ['titel' => 'Anmeldung', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'protokoll' => ['titel' => 'Änderungsprotokoll', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'datenschutz' => ['titel' => 'Datenschutz und Export', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'betrieb' => ['titel' => 'Betrieb und Sicherung', 'hinweis' => '', 'schalter' => null, 'selten' => false],
        ]],
        'texte' => ['titel' => 'Texte', 'symbol' => 'heroicon-o-pencil-square', 'gruppen' => [
            'rechtliches' => ['titel' => 'Rechtliches', 'hinweis' => 'Stehen auf den öffentlichen Seiten und im Portal.', 'schalter' => null, 'selten' => false],
            'lastschrifttexte' => ['titel' => 'Lastschrift', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'brieftexte' => ['titel' => 'Briefe', 'hinweis' => '', 'schalter' => null, 'selten' => false],
            'automatik' => ['titel' => 'Automatische Nachrichten', 'hinweis' => 'Wann Fundus eine Nachricht vorschlägt.', 'schalter' => null, 'selten' => false],
            'kitexte' => ['titel' => 'Anweisungen an die KI', 'hinweis' => '', 'schalter' => null, 'selten' => true],
        ]],
    ];

    /** Das Thema einer Gruppe, null für unbekannte (steht dann nur unter „Alle Werte“) */
    public static function themaVon(string $gruppe): ?string
    {
        foreach (self::THEMEN as $thema => $t) {
            if (isset($t['gruppen'][$gruppe])) {
                return $thema;
            }
        }

        return null;
    }

    /** „Thema › Gruppe“, wie die Listen es zeigen */
    public static function pfad(string $gruppe): string
    {
        $thema = self::themaVon($gruppe);
        if ($thema === null) {
            return 'Ohne Thema';
        }
        $titel = self::THEMEN[$thema]['gruppen'][$gruppe]['titel'];

        return self::THEMEN[$thema]['titel'] === $titel ? $titel : self::THEMEN[$thema]['titel'].' › '.$titel;
    }

    /** Platz einer Gruppe in der Ordnung; unbekannte ans Ende */
    public static function rang(string $gruppe): int
    {
        $rang = array_search($gruppe, self::gruppen(), true);

        return $rang === false ? PHP_INT_MAX : (int) $rang;
    }

    /** @return list<string> alle Gruppen in Ordnung, oder die eines Themas */
    public static function gruppen(?string $thema = null): array
    {
        $themen = $thema === null ? self::THEMEN : array_intersect_key(self::THEMEN, [$thema => true]);

        return array_merge(...array_values(array_map(fn (array $t): array => array_keys($t['gruppen']), $themen)));
    }
}
