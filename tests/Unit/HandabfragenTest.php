<?php

declare(strict_types=1);

namespace Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Keine neuen Handabfragen für Fragen, die eine zentrale Funktion beantwortet (E-53, Analyse 2.12.2026).
 *
 * Anlass: Der Partnername war an rund 110 Stellen von Hand gebaut, der offene Betrag einer Forderung an 18, die
 * geltende Anschrift an 10, jeweils mit abweichenden Regeln. Dieser Test liest den Quelltext unter app/ und sucht je
 * Baustein ein Muster der Handarbeit. Ein Treffer ist nur erlaubt, wenn die Datei als Ausnahme mit Grund dasteht oder
 * (nur beim Partnernamen) im Bestand, der noch umzustellen ist. Der Bestand darf nur sinken: Wer Stellen umstellt,
 * senkt die Zahl; wer neue schreibt, bekommt die Meldung, welche Funktion er nehmen soll.
 */
final class HandabfragenTest extends TestCase
{
    /** @var array<string, array{muster: string, nimm: string}> */
    private const array BAUSTEINE = [
        'forderung_stand' => [
            'muster' => "/from gutschrift \\w+ where \\w+\\.forderung_id|'datei_erzeugt',\\s*'eingereicht'|not in \\('verworfen',\\s*'gutgeschrieben'/i",
            'nimm' => 'die Sicht forderung_stand (offen, gutgeschrieben, gezahlt, ausgebucht, ausbuchung, laufstatus)',
        ],
        'partner_anschrift' => [
            'muster' => '/\banschrift_zustand\b/i',
            'nimm' => 'partner_anschrift(partner, tag[, zweck]) mit rang = 1',
        ],
        'partner_email' => [
            'muster' => '/\bemail_adresse_zustand\b/i',
            'nimm' => 'partner_email(partner, tag) mit rang = 1 bzw. partner_zur_email(adresse, tag)',
        ],
        'sepa_mandat_am' => [
            'muster' => "/sepa_mandat_zustand[^;\"']{0,200}status\\s*=\\s*'aktiv'/i",
            'nimm' => 'sepa_mandat_am(tag) mit nutzbar (aktiv und nicht verfallen)',
        ],
        'mitgliedschaft_am' => [
            'muster' => "/status in \\('aktiv',\\s*'ruhend'\\)/i",
            'nimm' => 'mitgliedschaft_am(tag) mit der Spalte mitglied oder ist_mitglied(partner, tag)',
        ],
        'partner_name' => [
            'muster' => "/(from|join)\\s+(personenname|organisationsname)\\b|table\\('(personenname|organisationsname)/i",
            'nimm' => 'die zentrale Funktion für den Partnernamen am Stichtag',
        ],
    ];

    /** @var array<string, array<string, string>> Baustein => Datei unter app/ => Grund */
    private const array AUSNAHMEN = [
        'forderung_stand' => [
            'Portal/EigeneBeitraege.php' => 'Termin des Laufs, der die Forderung bindet; die Beträge kommen aus dem Mitgliedskonto',
            'Beitraege/Mitgliedskonto.php' => 'liest die Gründe der Gutschriften als Liste, nicht den Betrag',
            'Filament/Ablauf/Lastschriftablauf.php' => 'Schritte der Ablaufanzeige, keine Abfrage',
            'Kommunikation/Freigaberuecknahme.php' => 'Stand des Laufs zur Vorabankündigung (Datei schon erzeugt?), kein Betrag einer Forderung',
        ],
        'partner_anschrift' => [
            'Adressen/Adressabgleich.php' => 'prüft jede einzelne Anschrift, nicht die geltende',
            'Adressen/Kartenanschrift.php' => 'nur Kommentar (Spalten der Tabelle)',
            'Adressen/Massenabgleich.php' => 'prüft jede einzelne Anschrift, nicht die geltende',
            'Adressen/Pruefergebnis.php' => 'prüft jede einzelne Anschrift, nicht die geltende',
            'Adressen/Strassenschreibweise.php' => 'prüft jede einzelne Anschrift, nicht die geltende',
            'Datenschutz/Anonymisierung.php' => 'schreibt: leert alle Anschriften',
            'Datenschutz/PersoenlicherExport.php' => 'ganze Geschichte aller Anschriften (Art. 15 DSGVO)',
            'Filament/Seiten/Mitglieder/Adressabgleichliste.php' => 'Ergebnis je geprüfter Anschrift',
            'Filament/Seiten/Mitglieder/Kommunikationsschritte.php' => 'Tabellenname für eine bestimmte, ausgewählte Anschrift',
            'Import/Listenimport.php' => 'sucht Partner über irgendeine Anschrift mit der PLZ',
            'Kommunikation/Anschriftfeld.php' => 'Anschrift mit bekannter ID (aus der Kanalwahl)',
            'Kommunikation/Briefsatz.php' => 'Anschrift mit bekannter ID (aus der Kanalwahl)',
            'Listen/Stammdatenfelder.php' => 'Zuordnung der Spalten im Feldkatalog (ABDECKUNG), keine Abfrage',
            'Models/Adressabgleichergebnis.php' => 'Ergebnis je geprüfter Anschrift',
            'Models/Partner.php' => 'Suche über alle Anschriften, auch frühere',
            'Partner/Merkmalsgruppe.php' => 'Tabellenname der Merkmalsgruppe',
            'Partner/Partnerverwaltung.php' => 'schreibt die Zeitreihe',
            'Partner/Zusammenfuehrung.php' => 'schreibt: übernimmt alle Anschriften',
            'Portal/EigeneKontaktdaten.php' => 'zeigt im Portal alle eigenen Anschriften',
            'Protokoll/Protokollanzeige.php' => 'Tabellenname im Änderungsprotokoll',
            'Protokoll/Protokollbezuege.php' => 'benennt eine bestimmte Anschrift aus dem Protokoll, nicht die geltende',
            'Protokoll/Protokollsuche.php' => 'Tabellenname im Änderungsprotokoll',
        ],
        'partner_email' => [
            'Datenschutz/Anonymisierung.php' => 'schreibt: leert alle Adressen',
            'Datenschutz/GesperrtePersonen.php' => 'alle Adressen, auch frühere, zum Unkenntlichmachen',
            'Datenschutz/PersoenlicherExport.php' => 'ganze Geschichte aller Adressen (Art. 15 DSGVO)',
            'Filament/Seiten/Mitglieder/Kommunikationsschritte.php' => 'Tabellenname für eine bestimmte, ausgewählte Adresse',
            'Listen/Stammdatenfelder.php' => 'Zuordnung der Spalten im Feldkatalog (ABDECKUNG), keine Abfrage',
            'Models/Partner.php' => 'Suche über alle Adressen, auch frühere',
            'Partner/Gemeinsamkeiten.php' => 'vergleicht alle Adressen aller Partner',
            'Partner/Merkmalsgruppe.php' => 'Tabellenname der Merkmalsgruppe',
            'Partner/Zusammenfuehrung.php' => 'schreibt: übernimmt alle Adressen',
            'Protokoll/Protokollanzeige.php' => 'Tabellenname im Änderungsprotokoll',
            'Protokoll/Protokollbezuege.php' => 'benennt eine bestimmte Adresse aus dem Protokoll, nicht die geltende',
            'Protokoll/Protokollsuche.php' => 'Tabellenname im Änderungsprotokoll',
        ],
        'sepa_mandat_am' => [
            'Altdaten/Uebernahme.php' => 'Übernahme aus dem Altsystem: Status zum Termin der Vorabankündigung',
            'Beitraege/NachAustritt.php' => 'Mandate, die nach dem Austritt weiterlaufen (offener letzter Zustand), nicht ein Stichtag',
            'Datenschutz/Datenschutzinformation.php' => 'wer als Kontoinhaber betroffen ist, nicht ob eingezogen werden darf',
        ],
        'mitgliedschaft_am' => [
            'Berichte/Statistik.php' => 'Eintritte über die ganze Geschichte, kein Stichtag',
            'Filament/Seiten/Berichte/Statistikseite.php' => 'frühestes Jahr über die ganze Geschichte, kein Stichtag',
            'Mitglieder/Statusanzeige.php' => 'Anzeigetext je Statuszeile',
        ],
        'partner_name' => [
            'Datenschutz/GesperrtePersonen.php' => 'alle Schreibweisen, auch frühere Namen, zum Unkenntlichmachen',
            'Filament/Seiten/PostUndDokumente/Formulareingangsliste.php' => 'sucht die Organisation zu einem Namen aus der Schnittstelle, nicht den Namen eines Partners',
        ],
    ];

    /**
     * Noch umzustellen; darf nur sinken. Den Partnernamen stellt ein eigener Umbau um (Datenmodell-Durchsicht 1.12.2026).
     *
     * @var array<string, array<string, int>> Baustein => Datei => Treffer
     */
    private const array BESTAND = [
        'partner_name' => [
            'Ablage/Ablageplan.php' => 4,
            'Beitraege/Ausbuchungen.php' => 2,
            'Beitraege/Beitragskorrekturen.php' => 2,
            'Beitraege/Guthaben.php' => 6,
            'Beitraege/Mahnungen.php' => 4,
            'Beitraege/Mitgliedskonto.php' => 2,
            'Beitraege/NachAustritt.php' => 2,
            'Beitraege/Zahlungseingaenge.php' => 6,
            'Datenschutz/Datenschutzinformation.php' => 1,
            'Datenschutz/PersoenlicherExport.php' => 2,
            'Filament/Seiten/Mitglieder/Adressabgleichliste.php' => 2,
            'Filament/Seiten/PostUndDokumente/Briefempfaenger.php' => 2,
            'Filament/Seiten/Vorstand/Abstimmungsliste.php' => 2,
            'Import/Listenimport.php' => 6,
            'Kommunikation/Anschriftfeld.php' => 2,
            'Kommunikation/Aussendungen.php' => 2,
            'Kommunikation/Briefstapel.php' => 6,
            'Kommunikation/Platzhalter.php' => 2,
            'Kommunikation/Umstellcodes.php' => 2,
            'Listen/Stammdatenfelder.php' => 11,
            'Mitglieder/Anlaesse.php' => 1,
            'Models/Adressabgleichergebnis.php' => 2,
            'Models/Dokument.php' => 2,
            'Models/Eingangsmail.php' => 2,
            'Models/Partner.php' => 2,
            'Partner/Dublettensuche.php' => 1,
            'Partner/Gemeinsamkeiten.php' => 2,
            'Portal/EigeneMitgliedschaft.php' => 3,
            'Vorstand/Abstimmungen.php' => 2,
            'Vorstand/Besetzungen.php' => 2,
            'Vorstand/GeboreneStimmberechtigte.php' => 4,
            'Vorstand/Versammlungen.php' => 2,
            'Vorstand/Versammlungsergebnisse.php' => 4,
        ],
    ];

    #[Test]
    public function neue_handabfragen_nehmen_die_zentrale_funktion(): void
    {
        $treffer = $this->treffer();
        $fehler = [];
        foreach (self::BAUSTEINE as $baustein => ['nimm' => $nimm]) {
            foreach ($treffer[$baustein] as $datei => $anzahl) {
                $erlaubt = isset(self::AUSNAHMEN[$baustein][$datei]) ? PHP_INT_MAX : (self::BESTAND[$baustein][$datei] ?? 0);
                if ($anzahl > $erlaubt) {
                    $fehler[] = "app/{$datei}: {$anzahl}× von Hand statt {$nimm}";
                }
            }
        }

        $this->assertSame([], $fehler, 'Bitte die zentrale Funktion nehmen (E-53). Ist die Handabfrage wirklich nötig '
            .'(Schreiben, ganze Geschichte, eine bestimmte Zeile), die Datei mit Grund in AUSNAHMEN eintragen.');
    }

    #[Test]
    public function ausnahmen_und_bestand_sind_aktuell(): void
    {
        $treffer = $this->treffer();
        $veraltet = [];
        foreach (self::AUSNAHMEN as $baustein => $dateien) {
            foreach (array_keys($dateien) as $datei) {
                if (! isset($treffer[$baustein][$datei])) {
                    $veraltet[] = "{$baustein}: Ausnahme app/{$datei} trifft nichts mehr, bitte streichen";
                }
            }
        }
        foreach (self::BESTAND as $baustein => $dateien) {
            foreach ($dateien as $datei => $anzahl) {
                $jetzt = $treffer[$baustein][$datei] ?? 0;
                if ($jetzt < $anzahl) {
                    $veraltet[] = "{$baustein}: Bestand app/{$datei} von {$anzahl} auf {$jetzt} senken";
                }
            }
        }

        $this->assertSame([], $veraltet);
    }

    /** @return array<string, array<string, int>> Baustein => Datei unter app/ => Zahl der Treffer */
    private function treffer(): array
    {
        $app = dirname(__DIR__, 2).'/app/';
        $ergebnis = array_fill_keys(array_keys(self::BAUSTEINE), []);
        $dateien = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($app, FilesystemIterator::SKIP_DOTS));

        /** @var SplFileInfo $datei */
        foreach ($dateien as $datei) {
            if ($datei->getExtension() !== 'php') {
                continue;
            }
            $text = (string) file_get_contents($datei->getPathname());
            $name = substr($datei->getPathname(), strlen($app));
            foreach (self::BAUSTEINE as $baustein => ['muster' => $muster]) {
                $anzahl = preg_match_all($muster, $text);
                if ($anzahl > 0) {
                    $ergebnis[$baustein][$name] = $anzahl;
                }
            }
        }

        return $ergebnis;
    }
}
