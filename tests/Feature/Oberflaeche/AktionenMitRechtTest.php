<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * Audit 20.11.2026, B-06: Das Recht wird nur in der Oberfläche geprüft (->recht() am Knopf, canAccess()
 * an der Seite). Die Dienste dahinter prüfen fachliche Regeln, aber nicht, wer fragt. Eine Aktion ohne
 * eigene Sperre führt deshalb jede Person aus, die die Seite öffnen darf.
 *
 * Dieser Test liest den Quelltext: Jede Aktion mit ->action() trägt ->recht(), ->disabled(), ->visible(),
 * ->hidden() oder ->authorize(), oder sie steht unten als Ausnahme mit Grund. Eine neue Aktion ohne Sperre
 * fällt so beim Bauen auf und nicht erst im Betrieb.
 */
final class AktionenMitRechtTest extends TestCase
{
    /**
     * Aktionen, die ohne eigene Sperre richtig sind: Sie ändern nur die Anzeige oder prüfen selbst.
     *
     * @var array<string, string> Seite:Aktion => Grund
     */
    private const array AUSNAHMEN = [
        'Aussendungsliste:empfaenger' => 'Ansehen dürfen alle mit der Liste; Häkchen und Absenden gibt es nur mit empfaengerAenderbar() (Recht zum Freigeben), und Aussendungen::herausnehmen() prüft das Recht selbst',
        'Ausgangliste:alleFreigeben' => 'prüft selbst je Nachricht mit Ausgang::hindernis(): eigene Nachrichten oder Schreibrecht',
        'Ausgangliste:alleVerwerfen' => 'prüft selbst je Nachricht mit Ausgang::hindernis(): eigene Nachrichten oder Schreibrecht',
        'Formularfassungsliste:papier' => 'zeigt nur ein leeres Formular als PDF',
        'Jubilaeumsliste:jahr' => 'wählt nur das angezeigte Jahr',
        'Haushaltsplanseite:auswahl' => 'wählt nur Geschäftsjahr und Version der Anzeige',
        'Kalender:heute' => 'wählt nur den angezeigten Monat',
        'Kalender:weiter' => 'wählt nur den angezeigten Monat',
        'Kalender:zurueck' => 'wählt nur den angezeigten Monat',
        'Jahresberichtseite:jahr' => 'wählt nur das angezeigte Jahr',
        'Kassenpruefungsseite:jahr' => 'wählt nur das angezeigte Geschäftsjahr',
        'Statistikseite:jahr' => 'wählt nur das angezeigte Jahr',
        'Steuerseite:jahr' => 'wählt nur das angezeigte Geschäftsjahr',
        'Vermoegensseite:auswahl' => 'wählt nur Zeitraum und Filter der Anzeige; die Seite verlangt FinanzenSummenSehen',
        'Beitragslaufseite:auswahl' => 'wählt nur, welcher Lauf angezeigt wird',
        'Beitragslaufseite:neuPruefen' => 'rechnet die Prüfpunkte neu, schreibt nichts',
        'Bestandsbestaetigungsliste:jahr' => 'wählt nur das angezeigte Jahr',
        'Buchungsaktionen:stornoWechseln' => 'zeigt nur die andere Buchung im selben Fenster, wie Blättern',
        'Datenschutzvorfallliste:melden' => 'melden darf jede Person mit Zugang (Fachkonzept 17.8); sie sieht danach nichts vom Register',
        'Einrichtungsassistent:mailTesten' => 'Verbindungstest ohne Speichern; die Seite verlangt ein Einrichtungsrecht',
        'Listenexport:listeExportieren' => 'Lesen; exportiert nur, was die Liste der Person ohnehin zeigt, und protokolliert es (18.3)',
        'Mitgliederliste:filterLaden' => 'prüft selbst mit darfAnwenden(), sonst 403',
        'Mitgliederliste:filterLoeschen' => 'prüft selbst mit darfAendern(): eigene Filter, vereinsweite nur mit Recht',
        'Zahlungseingangsliste:ansicht' => 'wechselt nur die Ansicht',
        'Kontoaenderungsliste:ansicht' => 'wechselt nur die Ansicht (offene oder erledigte Anträge)',
        'LoeschlisteDokumente:ansicht' => 'wechselt nur die Ansicht (Löschliste oder Nachweise gelöschter Dokumente)',
        'Zahlungseingangsliste:zeitraum' => 'wählt nur den angezeigten Zeitraum',
        'ZeigtKorrespondenz:briefPdf' => 'Lesen; setzt den gespeicherten Brief als PDF, nur für Nachrichten, die die Seite zeigen darf (nachrichtPartner)',
        'Postausgangliste:weitergeleiteteMail' => 'Lesen; öffnet die weitergeleitete Eingangsmail, die nur zeigt, wer ihre Dokumentklasse sehen darf',
        'Portaldateiliste:ansehen' => 'Lesen; öffnet das Dokument im Fundus-Betrachter (ZeigtDokument), der nur zeigt, was die Dokumentklasse erlaubt',
        'Rechnungsliste:pdf' => 'Lesen; öffnet das Dokument im Fundus-Betrachter (ZeigtDokument), der nur zeigt, was die Dokumentklasse erlaubt',
        'Regelwerkakte:wortlaut' => 'Lesen; öffnet das Dokument im Fundus-Betrachter (ZeigtDokument), der nur zeigt, was die Dokumentklasse erlaubt',
        'ZeigtKorrespondenz:zurNachricht' => 'Lesen; wechselt vom Rückläufer zur gesendeten Nachricht',
    ];

    #[Test]
    public function jede_ausfuehrende_aktion_hat_eine_sperre_oder_steht_als_ausnahme_mit_grund_da(): void
    {
        [$ohne, $anzahl] = $this->aktionenOhneSperre();

        // Schutz gegen einen Test, der nichts mehr findet (etwa nach einem Umbau der Schreibweise)
        $this->assertGreaterThan(200, $anzahl, 'Der Test findet kaum noch Aktionen; liest er noch richtig?');

        $this->assertSame(
            [],
            array_values(array_diff($ohne, array_keys(self::AUSNAHMEN))),
            'Diese Aktionen führen etwas aus, haben aber keine Sperre. Bitte ->recht(Recht::…) ergänzen oder, '
            .'wenn die Aktion nur die Anzeige ändert, mit Grund in AUSNAHMEN eintragen.',
        );
    }

    #[Test]
    public function die_ausnahmeliste_enthaelt_keine_erledigten_eintraege(): void
    {
        [$ohne] = $this->aktionenOhneSperre();

        $this->assertSame([], array_values(array_diff(array_keys(self::AUSNAHMEN), $ohne)), 'Diese Ausnahmen gibt es nicht mehr; bitte streichen.');
    }

    /** @return array{list<string>, int} Aktionen ohne Sperre als "Seite:Aktion", Zahl aller ausführenden Aktionen */
    private function aktionenOhneSperre(): array
    {
        $ohne = [];
        $anzahl = 0;
        $dateien = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Filament'), FilesystemIterator::SKIP_DOTS));

        /** @var SplFileInfo $datei */
        foreach ($dateien as $datei) {
            if ($datei->getExtension() !== 'php') {
                continue;
            }
            $text = (string) file_get_contents($datei->getPathname());
            preg_match_all('/\b\w*Action::make\(\'([^\']+)\'\)/', $text, $treffer, PREG_OFFSET_CAPTURE);

            foreach ($treffer[0] as $nummer => [$kopf, $ab]) {
                $kette = $this->aufrufkette($text, $ab + strlen($kopf));
                if (! str_contains($kette, '->action(')) {
                    continue;
                }
                $anzahl++;
                if (preg_match('/->(recht|disabled|visible|hidden|authorize)\(/', $kette) !== 1) {
                    $ohne[] = $datei->getBasename('.php').':'.$treffer[1][$nummer][0];
                }
            }
        }
        sort($ohne);

        return [$ohne, $anzahl];
    }

    /** Der Text ab make(...) bis zum Ende der Aufrufkette: bis zum Komma, Semikolon oder zur schließenden Klammer davor. */
    private function aufrufkette(string $text, int $ab): string
    {
        $tiefe = 0;
        $laenge = strlen($text);
        for ($stelle = $ab; $stelle < $laenge; $stelle++) {
            $zeichen = $text[$stelle];
            if (in_array($zeichen, ['(', '[', '{'], true)) {
                $tiefe++;
            } elseif (in_array($zeichen, [')', ']', '}'], true)) {
                if (--$tiefe < 0) {
                    break;
                }
            } elseif ($tiefe === 0 && ($zeichen === ';' || $zeichen === ',')) {
                break;
            }
        }

        return substr($text, $ab, $stelle - $ab);
    }
}
