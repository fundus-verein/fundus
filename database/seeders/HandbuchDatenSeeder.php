<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Ablage\Ablagelaeufe;
use App\Ablage\AblageLoeschliste;
use App\Ablage\Ablageziele;
use App\Adressen\Massenabgleich;
use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragslauf;
use App\Beitraege\Beitragsvereinbarungen;
use App\Betrieb\Hintergrunddienst;
use App\Dokumente\Dokumente;
use App\Dokumente\Dokumentklassen;
use App\Dokumente\Eingang\Eingangserkennung;
use App\Dokumente\Eingang\KiAuftraege;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Erkennung\MistralTexterkenner;
use App\Dokumente\Erkennung\Sprachmodell;
use App\Dokumente\Erkennung\Texterkenner;
use App\Dokumente\Stapel\Pdfwerkzeug;
use App\Gruppen\Gruppen;
use App\Haushalt\Haushaltsplaene;
use App\Inventar\Inventarverzeichnis;
use App\Inventar\Verbleib;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Belegzuordnung;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Erkennung\Belegerkennung;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoauszuege;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\PdfKontoauszuege;
use App\Kassenbuch\Sphaere;
use App\Kommunikation\Aussendungen;
use App\Kommunikation\Briefsatz;
use App\Kommunikation\Briefstapel;
use App\Kommunikation\Erscheinungsbild;
use App\Kommunikation\Mustertexte;
use App\Kommunikation\PersoenlicheNachrichten;
use App\Kommunikation\Typst;
use App\Kommunikation\Umstellcodes;
use App\Kommunikation\Versand;
use App\Kommunikation\Vorlagen;
use App\Lastschrift\Bankarbeitstage;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Lastschriftlaeufe;
use App\Lastschrift\Mandate;
use App\Merkmale\Datentyp;
use App\Merkmale\Merkmale;
use App\Merkmale\Merkmalswerte;
use App\Mitglieder\Anredevorschlag;
use App\Mitglieder\Aufnahmevorschlaege;
use App\Mitglieder\GespeicherteFilter;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\User;
use App\Partner\Partnerrollen;
use App\Partner\Partnerverwaltung;
use App\Portal\Portaldateien;
use App\Portal\Portalzugang;
use App\Postfach\Eingangsmails;
use App\Postfach\Mailablage;
use App\Postfach\Postfachabruf;
use App\Postfach\Postfachtreiber;
use App\Projekte\Projektart;
use App\Projekte\Projekte;
use App\Regelwerke\Regelwerke;
use App\Ruecklagen\Ruecklagen;
use App\Ruecklagen\Ruecklagenart;
use App\Schnittstellen\Foerderantragseingang;
use App\Schnittstellen\Foerderantragsformat;
use App\Schnittstellen\Schnittstellen;
use App\Spenden\Spenden;
use App\Support\Gueltigkeit\Rueckwirkung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Veranstaltungen\Anmeldungen;
use App\Veranstaltungen\Dienste;
use App\Veranstaltungen\Veranstaltungen;
use App\Veranstaltungen\Veranstaltungsart;
use App\Veranstaltungen\Zielgruppe;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Abstimmungen;
use App\Vorstand\Sitzungen;
use App\Vorstand\Themen;
use App\Vorstand\Versammlungen;
use App\Wiedervorlagen\Wiedervorlagen;
use App\Zugang\Recht;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Testdaten für das Benutzerhandbuch (docs/handbuch/) und seine Screenshots. NIE in Produktion.
 *
 *     php artisan db:seed --class=HandbuchDatenSeeder
 *
 * Baut auf den Demo-Daten auf (DemoDatenSeeder) und füllt die Bereiche, die dort leer bleiben:
 * mehr Mitglieder mit Beiträgen und Mandaten, Gruppen, Merkmale, Vorlagen, Beitragslauf,
 * Veranstaltungen mit Helferplan, Inventar, eine geplante Mitgliederversammlung, eine offene
 * Abstimmung, ein Projekt und Korrespondenz mit Antwort und Rückläufer. Alle Namen, Anschriften und Kontonummern sind erfunden.
 *
 * Deterministisch: feste Listen statt Zufall, damit die Screenshots bei jedem Lauf dieselben Namen
 * und Beträge zeigen. Nur Termine, die in der Zukunft liegen müssen (Versammlung, Veranstaltungen),
 * rechnet der Seeder vom heutigen Tag aus, wie es die Demo-Daten auch tun. Er gehört auf eine
 * frische Datenbank (scripts/handbuch/daten-aufsetzen.sh); läuft er ein zweites Mal, legt er nichts
 * doppelt an.
 */
final class HandbuchDatenSeeder extends Seeder
{
    /**
     * Erfundene Mitglieder: Anrede, Vorname, Nachname, Geburtsjahr, Straße, Hausnummer, PLZ, Eintritt,
     * Jahresbeitrag (null = Mindestbeitrag), Zahlweise.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: int, 4: string, 5: string, 6: string, 7: string, 8: ?string, 9: string}>
     */
    /** Letzter Beitragseinzug im Altsystem vor Fundus (erfunden) */
    private const string LETZTER_EINZUG_ALTSYSTEM = '2025-12-01';

    private const array MITGLIEDER = [
        ['Frau', 'Sabine', 'Hoffmann', 1981, 'Meerfeldstraße', '12', '68163', '2017-09-01', '30.00', 'lastschrift'],
        ['Herr', 'Markus', 'Hoffmann', 1979, 'Meerfeldstraße', '12', '68163', '2017-09-01', '30.00', 'lastschrift'],
        ['Frau', 'Elif', 'Demir', 1986, 'Waldhofstraße', '81', '68169', '2019-10-15', '24.00', 'lastschrift'],
        ['Herr', 'Thomas', 'Becker', 1975, 'Max-Joseph-Straße', '7', '68167', '2018-02-01', '50.00', 'lastschrift'],
        ['Frau', 'Julia', 'Schneider', 1988, 'Rheinhäuserstraße', '23', '68165', '2020-09-15', '24.00', 'ueberweisung'],
        ['Herr', 'Paul', 'Wagner', 1983, 'Friedrichsring', '4', '68161', '2021-01-01', '12.00', 'lastschrift'],
        ['Frau', 'Katharina', 'Fischer', 1990, 'Augartenstraße', '56', '68165', '2021-09-01', '36.00', 'lastschrift'],
        ['Herr', 'Lukas', 'Richter', 1985, 'Käfertaler Straße', '102', '68167', '2022-03-01', '24.00', 'lastschrift'],
        ['Frau', 'Fatima', 'Haddad', 1987, 'Mittelstraße', '19', '68169', '2022-09-01', null, 'ueberweisung'],
        ['Herr', 'Stefan', 'Klein', 1972, 'Lindenhofstraße', '33', '68163', '2015-11-01', '60.00', 'lastschrift'],
        ['Frau', 'Nina', 'Wolf', 1992, 'Schwetzinger Straße', '140', '68165', '2023-09-01', '24.00', 'lastschrift'],
        ['Herr', 'Andreas', 'Neumann', 1980, 'Hafenstraße', '9', '68159', '2023-10-01', '24.00', 'ueberweisung'],
        ['Frau', 'Laura', 'Schwarz', 1989, 'Langstraße', '45', '68169', '2024-01-15', '18.00', 'lastschrift'],
        ['Herr', 'Jan', 'Zimmermann', 1984, 'Seckenheimer Landstraße', '210', '68163', '2024-09-01', '24.00', 'lastschrift'],
        ['Frau', 'Olga', 'Krüger', 1977, 'Relaisstraße', '61', '68219', '2024-09-15', null, 'lastschrift'],
        ['Herr', 'Mehmet', 'Aydın', 1982, 'Neckarauer Straße', '150', '68199', '2025-01-01', '30.00', 'lastschrift'],
        ['Frau', 'Sophie', 'Hartmann', 1991, 'Collinistraße', '8', '68161', '2025-09-01', '24.00', 'lastschrift'],
        ['Herr', 'Daniel', 'Lange', 1986, 'Rheindammstraße', '27', '68163', '2025-09-15', '15.00', 'ueberweisung'],
        ['Frau', 'Miriam', 'Werner', 1993, 'Pflügersgrundstraße', '14', '68169', '2026-01-15', '24.00', 'lastschrift'],
        ['Herr', 'Tobias', 'Schmitt', 1987, 'Speyerer Straße', '3', '68163', '2026-02-01', '24.00', 'lastschrift'],
    ];

    /** Zugang zum Mitgliederportal für die Screenshots (scripts/handbuch/screenshots.cjs) */
    public const string PORTAL_EMAIL = 'sabine.hoffmann@example.org';

    public const string PORTAL_KENNWORT = 'handbuch-portal';

    /** Kurzname des Kontos, mit dem ein Schritt arbeitet (wie in der Oberfläche) */
    private const string VORSITZ = 'vorsitz';

    private const string KASSE = 'kasse';

    private const string SCHRIFT = 'schrift';

    /** Aussteller der Demo-Quittung und Gegenpartei ihrer Kartenzahlung */
    public const string GETRAENKEMARKT = 'Getränkemarkt am Ring';

    /** Empfänger der wegen des Überweisungslimits geteilten Förderung („Gemeinsam buchen“, 24.11.2026) */
    public const string GRUNDSCHULE = 'Grundschule am Park';

    /** Gegenpartei mit langem Namen, damit Breitenprüfung und Bilder echte Textlängen zeigen (24.11.2026) */
    public const string STADTWERKE = 'Stadtwerke Musterstadt Energie- und Wasserversorgung GmbH & Co. KG';

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new \RuntimeException('Handbuch-Daten gibt es nicht in Produktion.');
        }

        $this->call(DemoDatenSeeder::class);

        // Wie die Demo erzählen auch diese Daten eine Vorgeschichte mit Daten in der Vergangenheit
        Rueckwirkung::ohnePruefung(function (): void {
            $this->schalterEin();
            if (! DB::table('personenname')->where('nachname', 'Hoffmann')->where('vorname', 'Sabine')->exists()) {
                $this->mitglieder();
            }
            if (! DB::table('merkmalsdefinition')->exists()) {
                $this->merkmale();
            }
            if (! DB::table('gruppe')->exists()) {
                $this->gruppen();
            }
            if (! DB::table('vorlage')->exists()) {
                $this->vorlagen();
            }
            if (! DB::table('beitragslauf')->exists()) {
                $this->beitragslauf();
            }
            if (! DB::table('projekt')->exists()) {
                $this->projekte();
            }
            if (! DB::table('ruecklage')->exists() && DB::table('projekt')->exists()) {
                $this->ruecklagen();
            }
            if (! DB::table('veranstaltung')->exists()) {
                $this->veranstaltungen();
            }
            if (! DB::table('inventargegenstand')->exists()) {
                $this->inventar();
            }
            if (! DB::table('versammlung')->exists()) {
                $this->versammlung();
            }
            if (! DB::table('aussendung')->where('zweck', 'beitragsinformation')->exists()) {
                $this->beitragsinformation();
            }
            if (! DB::table('abstimmung')->exists()) {
                $this->abstimmung();
            }
            if (! User::query()->where('email', self::PORTAL_EMAIL)->exists()) {
                $this->portal();
            }
            if (! DB::table('ablage_lauf')->exists()) {
                $this->ablage();
            }
            if (! DB::table('nachricht_ausgang')->exists()) {
                $this->ausgang();
            }
            if (! DB::table('ki_vorschlag')->where('art', 'aufnahme')->exists()) {
                $this->aufnahmevorschlag();
            }
            if (! DB::table('eingangsmail')->exists()) {
                $this->korrespondenz();
            }
            if (! DB::table('eingangserkennung')->exists()) {
                $this->eingang();
            }
            if (! DB::table('eingangsmail')->where('postfach', Mailablage::HOCHGELADEN)->exists()) {
                $this->hochgeladeneMail();
            }
            if (! DB::table('kontoauszug')->exists()) {
                $this->kontoauszug();
            }
            if (! DB::table('dokument_bezug')->whereNotNull('buchung_id')->exists()
                && DB::table('buchung')->where('buchungstext', 'Kuchenverkauf Elternabend')->exists()) {
                $this->anlageZurBuchung();
            }
            if (! DB::table('buchung')->whereNotNull('beschreibung')->exists()
                && DB::table('buchung')->where('buchungstext', 'Kontoführung Januar')->exists()) {
                $this->doppelterBeleg();
            }
            if (! DB::table('buchung')->where('buchungstext', 'Kontoführung März')->exists() && DB::table('kontoauszug')->exists()) {
                $this->auszugGebucht();
            }
            if (! DB::table('kontoumsatz')->where('gegenpartei_name', self::GETRAENKEMARKT)->exists()) {
                $this->kartenzahlung();
            }
            if (! DB::table('kontoumsatz')->where('gegenpartei_name', self::STADTWERKE)->exists()) {
                $this->langeTexte();
            }
            if (! DB::table('kontoumsatz')->where('gegenpartei_name', self::GRUNDSCHULE)->exists()) {
                $this->geteilteUeberweisung();
            }
            if (! DB::table('spende')->whereNotNull('projekt_id')->exists() && DB::table('projekt')->exists()) {
                $this->zweckgebundeneSpende();
            }
            if (! DB::table('eroeffnungssaldo')->exists()) {
                $this->eroeffnungssaldo();
            }
            if (! DB::table('dokument')->where('titel', 'Quittung Bäckerei Sommerfest')->exists()) {
                $this->festgeschriebeneQuittung();
            }
            if (! DB::table('thema')->exists()) {
                $this->vorstandsarbeit();
            }
            // Zuletzt, damit der offene Lauf die übrigen Beispiele (Zahlungseingänge, Mahnungen) nicht verändert
            if (! DB::table('lastschriftlauf')->exists()) {
                $this->lastschriftlauf();
            }
            // Nach dem Lastschriftlauf, damit er und die Nummern der übrigen Beispiele gleich bleiben
            if (! DB::table('personenname')->where(['vorname' => 'Jonas', 'nachname' => 'Zeller'])->exists()) {
                $this->doppeltGefuehrt();
            }
            // Rollen und Ordnungsklassen (18.12.2026) nach allen Dokumenten und Ämtern
            if (! DB::table('partner_rolle')->exists()) {
                $this->rollenUndKlassen();
            }
            // Ganz am Ende, damit das Adressverzeichnis alle Anschriften der übrigen Beispiele kennt
            if (! DB::table('adressabgleich_lauf')->exists()) {
                $this->adressabgleich();
            }
            // Danach, damit die Nummern der übrigen Dokumente gleich bleiben
            if (! DB::table('schnittstelle')->exists()) {
                $this->schnittstelle();
            }
        });
    }

    /**
     * Ein fertiger Adressabgleich für das Bild „Mitglieder › Adressabgleich“ (Fachkonzept 18.7, E-55). Der Abgleich läuft
     * wirklich durch Fundus, gegen ein kleines, erfundenes Adressverzeichnis statt des OpenStreetMap-Auszugs: Es kennt
     * jede Anschrift der Handbuch-Daten, außer dem Friedrichsring (dort mit anderer Postleitzahl, also „sicher
     * abweichend“) und der Rheinhäuserstraße (fehlt: „Straße gibt es in Mannheim nicht“). Dazu ein paar Straßen für
     * die Vorschläge beim Eingeben.
     */
    private function adressabgleich(): void
    {
        $strassen = [
            ['68163', 'Mannheim', 'Lindenhof', 'Lindenhofplatz', '1,12'],
            ['68239', 'Mannheim', 'Seckenheim', 'Lindenstraße', '3,12'],
        ];
        $anschriften = DB::select("SELECT DISTINCT strasse, hausnummer, plz, ort FROM anschrift_zustand
            WHERE land = 'DE' AND strasse IS NOT NULL AND plz IS NOT NULL ORDER BY strasse, plz");
        foreach ($anschriften as $a) {
            $strasse = (string) $a->strasse;
            if ($strasse === 'Rheinhäuserstraße') {
                continue;
            }
            $plz = $strasse === 'Friedrichsring' ? '68165' : (string) $a->plz;
            $strassen[] = [$plz, (string) $a->ort, null, $strasse, mb_strtolower(str_replace(' ', '', (string) $a->hausnummer))];
        }
        // Je Postleitzahl, Ort und Straße eine Zeile mit allen Hausnummern, wie beim Laden aus dem Auszug
        $zeilen = [];
        foreach ($strassen as [$plz, $ort, $ortsteil, $name, $nummern]) {
            $zeile = $zeilen[$plz.'|'.$ort.'|'.$name] ?? ['plz' => $plz, 'ort' => $ort, 'ortsteil' => $ortsteil, 'name' => $name, 'nummern' => []];
            $zeile['nummern'] = array_merge($zeile['nummern'], array_filter(explode(',', $nummern)));
            $zeilen[$plz.'|'.$ort.'|'.$name] = $zeile;
        }
        DB::select("SELECT adressverzeichnis_leeren('a'), adressverzeichnis_leeren('b')");
        $anzahl = 0;
        foreach ($zeilen as $zeile) {
            $nummern = array_values(array_unique($zeile['nummern']));
            sort($nummern);
            $anzahl += count($nummern);
            DB::insert('INSERT INTO adressverzeichnis_strasse (bestand, plz, ort, ortsteil, name, hausnummern) VALUES (?, ?, ?, ?, ?, ?)',
                ['a', $zeile['plz'], $zeile['ort'], $zeile['ortsteil'], $zeile['name'], implode(',', $nummern)]);
        }
        DB::update("UPDATE adressverzeichnis SET aktiv = 'a', quelle = 'Handbuch-Daten (erfunden)', stand = '2026-11-29',
            geladen_am = now(), strassen = ?, hausnummern = ?, lauf_seit = NULL, lauf_fehler = NULL, lauf_fehler_am = NULL",
            [count($zeilen), $anzahl]);

        $this->als(self::SCHRIFT, function (User $user): void {
            $abgleich = app(Massenabgleich::class);
            $lauf = $abgleich->starten(now()->toDateString(), $user->id);
            while ($abgleich->weiter($lauf) > 0) {
                // je Schritt 100 Anschriften, bis alle geprüft sind
            }
        });

        $this->melden('Handbuch: Adressverzeichnis und Adressabgleich mit einer Abweichung und einer nicht gefundenen Straße.');
    }

    /**
     * Eine doppelt geführte Person und ein Familienkonto (Fachkonzept 6.4, 26.11.2026) für die Bilder
     * „Zusammenführen“ und „Dieses Konto nutzen auch“: Jonas Zeller ist zweimal Mitglied, beide Male per Lastschrift vom
     * selben Konto (wie Eltern, die je Kind einmal beigetreten sind); Marie Zeller zahlt ebenfalls von diesem Konto. Jonas
     * und Marie teilen eine Familienadresse, für die Stammdatenpflege „Gleiche E-Mail“ (30.11.2026).
     */
    private function doppeltGefuehrt(): void
    {
        $partner = app(Partnerverwaltung::class);
        $mitglieder = app(Mitgliederverwaltung::class);
        $bank = app(Bankverbindungen::class);
        $mandate = app(Mandate::class);
        $vereinbarungen = app(Beitragsvereinbarungen::class);
        $art = (int) app(Mitgliedsarten::class)->idZurBezeichnung('Mitglied', now()->toDateString());
        $beitragsart = app(Beitragsarten::class)->idZurBezeichnung('Mitgliedsbeitrag', '2026-01-01');
        if ($beitragsart === null) {
            return;
        }
        $anschrift = ['strasse' => 'Zeppelinstraße', 'hausnummer' => '12', 'plz' => '68169', 'ort' => 'Mannheim'];
        $konto = self::iban(900);

        $this->als(self::SCHRIFT, function () use ($partner, $mitglieder, $bank, $mandate, $vereinbarungen, $art, $beitragsart, $anschrift, $konto): void {
            // Der zweite Jonas stammt aus dem Altbestand, ohne Geburtsdatum und E-Mail; nur dort prüft Fundus kein Mindestalter
            $personen = [
                ['anrede' => 'Herr', 'vorname' => 'Jonas', 'geburt' => '1984-05-17', 'email' => 'familie.zeller@example.org', 'eintritt' => '2016-09-01', 'betrag' => '12.00', 'inhaber' => null],
                ['anrede' => 'Herr', 'vorname' => 'Jonas', 'geburt' => null, 'email' => null, 'eintritt' => '2021-04-01', 'betrag' => '24.00', 'inhaber' => null],
                ['anrede' => 'Frau', 'vorname' => 'Marie', 'geburt' => '1986-02-03', 'email' => 'familie.zeller@example.org', 'eintritt' => '2022-09-01', 'betrag' => '12.00', 'inhaber' => 'Jonas Zeller'],
            ];
            foreach ($personen as $p) {
                $id = $partner->personAnlegen($p['eintritt'], ['anrede' => $p['anrede'], 'vorname' => $p['vorname'], 'nachname' => 'Zeller'], $p['geburt'], $anschrift, $p['email']);
                $mitgliedschaft = $mitglieder->aufnehmen($id, $p['eintritt'], $art, bezug: 'Aufnahmeantrag (Handbuch)', quelle: $p['geburt'] === null ? Quelle::Import : Quelle::Verwaltung);
                // Alle drei zahlen per Lastschrift vom selben Konto (Familienkonto, Dublette über die IBAN)
                $bankverbindung = $bank->anlegen($id, $p['eintritt'], $p['inhaber'], $konto, kommentar: 'Handbuch');
                $zustand = [
                    'jahresbetrag' => $p['betrag'], 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift',
                    // Aus dem Altsystem übernommen wie bei den übrigen Handbuch-Mitgliedern, damit es nicht künstlich verfällt
                    'sepa_mandat_id' => $mandate->erteilen($id, $bankverbindung, $p['eintritt'], 'Beitrittserklärung Fassung 03/2024 (Handbuch)',
                        uebernahmeGenutzt: true, uebernahmeLetzteNutzung: self::LETZTER_EINZUG_ALTSYSTEM),
                ];
                $vereinbarungen->vereinbaren($mitgliedschaft, $beitragsart, max($p['eintritt'], '2026-01-01'), $zustand, 'Handbuch');
            }
        });
        $this->melden('Handbuch: Jonas Zeller doppelt geführt, Marie Zeller zahlt vom selben Konto und teilt die E-Mail-Adresse.');
    }

    /**
     * Ein eingelesener Kontoauszug (camt, März 2027) für die Bilder „Kontoauszug ansehen“ und die Kontoumsätze (10.7, 11.7):
     * die Musterdatei aus resources/muster, passend zur Demo-IBAN des Girokontos.
     */
    private function kontoauszug(): void
    {
        $this->als(self::KASSE, function (): void {
            $ergebnis = app(Kontoauszuege::class)->einlesen(resource_path('muster/kontoauszug-demo-maerz-2027.xml'), 'kontoauszug-demo-maerz-2027.xml');
            $this->melden('Handbuch: Kontoauszug März 2027 eingelesen ('.$ergebnis['neu'].' Umsätze).');
        });
        $this->pdfKontoauszug();
    }

    /** Derselbe Monat als PDF der Bank, noch nicht geprüft: für das Bild „Kontoauszug prüfen“ (10.7) */
    private function pdfKontoauszug(): void
    {
        $this->als(self::KASSE, function (): void {
            $pfad = (string) tempnam(sys_get_temp_dir(), 'handbuch');
            file_put_contents($pfad, DemoDatenSeeder::pdf([
                'Demo-Bank', 'Kontoauszug 3/2027', 'Girokonto 202051, DE02 1203 0000 0000 2020 51', '',
                'Kontostand am 28.02.2027, Auszug Nr. 2          7.080,50', '',
                '01.03.2027   Paula Demo, Mitgliedsbeitrag          24,00', '01.03.2027   Sammelgutschrift          72,00',
                '04.03.2027   Rücklastschrift          -27,00', '10.03.2027   Familie Beispiel, Spende          50,00',
                '31.03.2027   Kontoführung März          -4,90', '',
                'Kontostand am 31.03.2027 um 20:05 Uhr          7.194,60',
            ]));
            try {
                app(PdfKontoauszuege::class)->hochladen($pfad, 'auszug-2027-03.pdf');
            } finally {
                @unlink($pfad);
            }
        });
    }

    /**
     * Ein Schreiben als Anlage (kein Beleg) an der Buchung „Kuchenverkauf Elternabend“ (11.7, 23.11.2026), für die
     * Bilder „Buchung ansehen“ (Weitere Dokumente) und „Dokument anhängen“.
     */
    private function anlageZurBuchung(): void
    {
        $this->als(self::KASSE, function (): void {
            $dokumente = app(Dokumente::class);
            $pfad = (string) tempnam(sys_get_temp_dir(), 'handbuch');
            file_put_contents($pfad, DemoDatenSeeder::pdf(['Absprache mit der Schulleitung', 'Kuchenverkauf am Elternabend in der Aula,',
                'Erlös für den Förderverein (erfunden).']));
            try {
                $dokument = $dokumente->ablegen($pfad, 'absprache-kuchenverkauf.pdf', 'Absprache Kuchenverkauf mit der Schulleitung',
                    Eingangsweg::Upload, '2027-02-10', 'schriftverkehr');
            } finally {
                unlink($pfad);
            }
            $buchung = (int) DB::table('buchung')->where('buchungstext', 'Kuchenverkauf Elternabend')->value('id');
            $dokumente->buchungBezug($dokument, $buchung);
        });
        $this->melden('Handbuch: Schreiben als Anlage am Kuchenverkauf.');
    }

    /**
     * Dieselbe Gebührenaufstellung zweimal als Beleg an „Kontoführung Januar“ (24.11.2026), mit Erklärung in den
     * Informationen zur Buchung, für die Bilder „Kassenbuch“ (⚠, Sprechblase) und „Buchung mit Informationen“ (10.7, 11.7).
     */
    private function doppelterBeleg(): void
    {
        $this->als(self::KASSE, function (): void {
            $belege = app(Belege::class);
            $buchung = (int) DB::table('buchung')->where('buchungstext', 'Kontoführung Januar')->value('id');
            $jahr = (int) DB::table('buchung')->where('id', $buchung)->value('geschaeftsjahr_id');
            $pfad = (string) tempnam(sys_get_temp_dir(), 'handbuch');
            file_put_contents($pfad, DemoDatenSeeder::pdf(['Demo-Bank (erfunden)', 'Entgeltaufstellung Januar 2027', 'Kontoführung 4,90 EUR']));
            try {
                $nummern = [];
                foreach (['entgelte-januar.pdf', 'entgelte-januar (1).pdf'] as $name) {
                    $beleg = $belege->mitDateiAnlegen($jahr, 'rechnung', '2027-01-31', $pfad, $name, aussteller: 'Demo-Bank',
                        beschreibung: 'Entgeltaufstellung Januar');
                    $belege->verknuepfen($beleg, $buchung);
                    $nummern[] = (string) DB::table('beleg')->where('id', $beleg)->value('belegnummer');
                }
            } finally {
                unlink($pfad);
            }
            app(Buchungen::class)->beschreiben($buchung, "Beleg {$nummern[1]} ist dieselbe Entgeltaufstellung wie {$nummern[0]}, "
                .'versehentlich zweimal hochgeladen. Kein Storno nötig, gebucht ist der Betrag nur einmal.');
        });
        $this->melden('Handbuch: Entgeltaufstellung doppelt an „Kontoführung Januar“, mit Informationen zur Buchung.');
    }

    /**
     * Die Kontoführung März aus dem eingelesenen Auszug, gebucht mit der Entgeltaufstellung als PDF-Beleg (24.11.2026),
     * für die Bilder „Kontoumsatz im Buchungsfenster“ (Bankangaben und Auszug) und „Beleg im Buchungsfenster“ (10.7).
     */
    private function auszugGebucht(): void
    {
        $this->als(self::KASSE, function (): void {
            $umsatz = (int) DB::table('kontoumsatz')->whereNotNull('kontoauszug_id')->where('verwendungszweck', 'like', 'Kontoführung März%')->value('id');
            if ($umsatz === 0) {
                return;
            }
            $kategorie = (int) DB::table('buchungskategorie_zustand')->where('bezeichnung', 'Kontoführung')->value('buchungskategorie_id');
            $buchungen = app(Buchungen::class);
            $buchung = $buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-31', 'Kontoführung März', [$umsatz],
                $buchungen->vorschlag($kategorie, '-4.90', '2027-03-31'));
            $jahr = (int) DB::table('buchung')->where('id', $buchung)->value('geschaeftsjahr_id');
            $pfad = (string) tempnam(sys_get_temp_dir(), 'handbuch');
            file_put_contents($pfad, DemoDatenSeeder::pdf(['Demo-Bank (erfunden)', 'Entgeltaufstellung März 2027', 'Kontoführung 4,90 EUR']));
            try {
                $belege = app(Belege::class);
                $belege->verknuepfen($belege->mitDateiAnlegen($jahr, 'rechnung', '2027-03-31', $pfad, 'entgelte-maerz.pdf',
                    aussteller: 'Demo-Bank', betrag: '4.90', beschreibung: 'Entgeltaufstellung März'), $buchung);
            } finally {
                unlink($pfad);
            }
        });
        $this->melden('Handbuch: Kontoführung März aus dem Auszug gebucht, mit Entgeltaufstellung als Beleg.');
    }

    /**
     * Die Zahlung zur Demo-Quittung „Getränkemarkt Schulfest“ (46,20 €). Die KI liest auf der Quittung 64,20 €; erst
     * nach dem Berichtigen des Betrags bietet der Einordnen-Dialog diesen Umsatz an (10.6.1, Bild
     * „post-dokument-einordnen-umsatz“).
     */
    private function kartenzahlung(): void
    {
        $this->als(self::KASSE, function (): void {
            $giro = (int) DB::table('geldkonto_zustand')->where('bezeichnung', 'Girokonto')->value('geldkonto_id');
            app(Kontoumsaetze::class)->erfassen($giro, '2027-01-22', '-46.20', [
                'gegenpartei_name' => self::GETRAENKEMARKT, 'verwendungszweck' => 'Kartenzahlung Schulfest',
            ]);
            $this->melden('Handbuch: Kartenzahlung an den Getränkemarkt erfasst.');
        });
    }

    /**
     * Eine Förderung über 3.500 €, wegen des Überweisungslimits der Bank in zwei Überweisungen an zwei Tagen, und die
     * Kostenaufstellung der Schule als Beleg ohne Buchung: für das Bild „Gemeinsam buchen“ (10.7, 24.11.2026).
     */
    private function geteilteUeberweisung(): void
    {
        $this->als(self::KASSE, function (): void {
            $giro = (int) DB::table('geldkonto_zustand')->where('bezeichnung', 'Girokonto')->value('geldkonto_id');
            $jahr = (int) DB::table('geschaeftsjahr')->whereRaw("zeitraum @> '2027-02-22'::date")->value('id');
            if ($giro === 0 || $jahr === 0) {
                return;
            }
            $umsaetze = app(Kontoumsaetze::class);
            $umsaetze->erfassen($giro, '2027-02-22', '-1500.00', ['gegenpartei_name' => self::GRUNDSCHULE, 'verwendungszweck' => 'Förderung Schulgarten Teil 1']);
            $umsaetze->erfassen($giro, '2027-02-23', '-2000.00', ['gegenpartei_name' => self::GRUNDSCHULE, 'verwendungszweck' => 'Förderung Schulgarten Teil 2']);
            app(Belege::class)->anlegen($jahr, 'rechnung', '2027-02-18', self::GRUNDSCHULE, '3500.00',
                ablageort: 'Ordner 2027', rechnungsnummer: 'SG-2027-01');
            $this->melden('Handbuch: Förderung Schulgarten als zwei Teilüberweisungen erfasst.');
        });
    }

    /**
     * Ein Eröffnungssaldo für das Girokonto (11.12.2026): Ohne ihn war das Geldvermögen der Demo kleiner als die
     * eröffneten Rücklagen und damit „frei verfügbar“ negativ; dann kann die Vermögensstatistik den Vermögensstrom nicht
     * zeigen.
     */
    private function eroeffnungssaldo(): void
    {
        $this->als(self::KASSE, function (): void {
            $giro = (int) DB::table('geldkonto_zustand')->where('bezeichnung', 'Girokonto')->value('geldkonto_id');
            $jahr = (int) DB::table('geschaeftsjahr')->orderByRaw('lower(zeitraum)')->value('id');
            if ($giro === 0 || $jahr === 0) {
                return;
            }
            app(Geschaeftsjahre::class)->eroeffnungssaldo($jahr, $giro, '9800.00', 'Kontoauszug zum Jahresbeginn (Demo)');
        });
        $this->melden('Handbuch: Eröffnungssaldo 9.800 € für das Girokonto.');
    }

    /**
     * Eine zweckgebundene Spende für die Leseecke der Bücherei, zum Teil schon ausgegeben (10.12.2026): Die
     * Vermögensstatistik zeigt den Rest als „zweckgebundene Spenden, noch nicht verwendet“ neben den Rücklagen.
     */
    private function zweckgebundeneSpende(): void
    {
        $this->als(self::KASSE, function (): void {
            $giro = (int) DB::table('geldkonto_zustand')->where('bezeichnung', 'Girokonto')->value('geldkonto_id');
            $spenden = (int) DB::table('buchungskategorie_zustand')->where('bezeichnung', 'Spenden')->value('buchungskategorie_id');
            $foerderung = (int) DB::table('buchungskategorie_zustand')->where('bezeichnung', 'Projektförderung')->value('buchungskategorie_id');
            $spender = (int) DB::table('personenname')->where(['vorname' => 'Thomas', 'nachname' => 'Becker'])->value('partner_id');
            if ($giro === 0 || $spenden === 0 || $foerderung === 0) {
                return;
            }
            $leseecke = app(Projekte::class)->anlegen('Leseecke Bücherei', Projektart::Spendenaktion, '2027-01-01');
            $umsaetze = app(Kontoumsaetze::class);
            $buchungen = app(Buchungen::class);
            $buchung = $buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-10', 'Spende Leseecke', [
                $umsaetze->erfassen($giro, '2027-02-10', '600.00', ['gegenpartei_name' => 'Thomas Becker', 'verwendungszweck' => 'Spende Leseecke Bücherei']),
            ], [new Buchungszeile('600.00', $spenden, Sphaere::Ideell, projekt: $leseecke)]);
            $zeile = (int) DB::table('buchung_zeile')->where('buchung_id', $buchung)->value('id');
            app(Spenden::class)->ausBuchung($zeile, $spender === 0 ? null : $spender, $leseecke);
            $buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-04', 'Sitzsäcke Leseecke', [
                $umsaetze->erfassen($giro, '2027-03-04', '-180.00', ['gegenpartei_name' => 'Möbelhaus Muster', 'verwendungszweck' => 'Rechnung 2027-311 Sitzsäcke']),
            ], [new Buchungszeile('-180.00', $foerderung, Sphaere::Ideell, projekt: $leseecke)]);
        });
        $this->melden('Handbuch: zweckgebundene Spende „Leseecke Bücherei“ (600 €, davon 180 € ausgegeben).');
    }

    /**
     * Eine Quittung, deren Barausgabe schon festgeschrieben ist (24.11.2026), für das Bild „Eingeordnete Dokumente
     * ändern“ (11.7): Klasse und Belegangaben sind gesperrt, bis „Buchung stornieren und neu erfassen“ eingeschaltet ist.
     */
    private function festgeschriebeneQuittung(): void
    {
        $this->als(self::KASSE, function (): void {
            $kasse = (int) DB::table('geldkonto_zustand')->where('bezeichnung', 'Barkasse')->value('geldkonto_id');
            $kategorie = (int) DB::table('buchungskategorie_zustand')->where('bezeichnung', 'Verkauf Speisen und Getränke')->value('buchungskategorie_id');
            if ($kasse === 0 || $kategorie === 0) {
                return;
            }
            $pfad = (string) tempnam(sys_get_temp_dir(), 'handbuch');
            file_put_contents($pfad, DemoDatenSeeder::pdf(['Bäckerei Sonnenschein (erfunden)', 'Quittung', '40 Brötchen Sommerfest', 'Betrag: 38,40 EUR bar']));
            try {
                $belege = app(Belege::class);
                $jahr = (int) DB::table('geschaeftsjahr')->whereRaw("zeitraum @> '2027-02-20'::date")->value('id');
                $beleg = $belege->mitDateiAnlegen($jahr, 'quittung', '2027-02-20', $pfad, 'quittung-baeckerei.pdf',
                    aussteller: 'Bäckerei Sonnenschein', betrag: '38.40', beschreibung: 'Brötchen Sommerfest');
                app(Dokumente::class)->titelAendern((int) DB::table('beleg')->where('id', $beleg)->value('dokument_id'),
                    'Quittung Bäckerei Sommerfest');
                $umsatz = app(Kontoumsaetze::class)->erfassen($kasse, '2027-02-20', '-38.40', ['verwendungszweck' => 'Brötchen Sommerfest']);
                $buchung = app(Belegzuordnung::class)->zuordnen($beleg, $umsatz, $kategorie, 'Brötchen Sommerfest');
                app(Buchungen::class)->festschreiben([$buchung]);
            } finally {
                unlink($pfad);
            }
        });
        $this->melden('Handbuch: Quittung Bäckerei Sommerfest mit festgeschriebener Barausgabe.');
    }

    /**
     * Zwei Umsätze mit so langen Texten, wie sie Banken liefern, einer davon gebucht (24.11.2026): Die kurzen
     * Demo-Texte ließen die Listen schmaler aussehen, als sie mit echten Daten sind. So prüft
     * scripts/handbuch/breite-pruefen.cjs die Breite bei 1280 px mit realistischen Längen.
     */
    private function langeTexte(): void
    {
        $this->als(self::KASSE, function (): void {
            $giro = (int) DB::table('geldkonto_zustand')->where('bezeichnung', 'Girokonto')->value('geldkonto_id');
            $kategorie = (int) DB::table('buchungskategorie_zustand')->where('bezeichnung', 'Standgebühren und Miete Feste')->value('buchungskategorie_id');
            $umsaetze = app(Kontoumsaetze::class);
            $strom = $umsaetze->erfassen($giro, '2027-02-26', '-128.40', [
                'gegenpartei_name' => self::STADTWERKE,
                'verwendungszweck' => 'SEPA-BASISLASTSCHRIFT Abschlag Strom Vereinsheim Februar 2027 Vertragskonto 4711-0815 Mandat SWM-2027-000123 Glaeubiger-ID DE98ZZZ09999999999',
            ]);
            $umsaetze->erfassen($giro, '2027-03-02', '216.00', [
                'gegenpartei_name' => 'Elternbeirat der Grundschule am Musterpark – Klassenkasse 4b',
                'verwendungszweck' => 'SAMMELUEBERWEISUNG Mitgliedsbeitraege 2027 Familien Beispiel, Muster, Musterfrau, Probe, Test und Demo (6 x 36,00 EUR)',
            ]);
            $buchungen = app(Buchungen::class);
            $buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-26',
                'Stromabschlag Vereinsheim Februar 2027 (Abschlagszahlung laut Vertrag)', [$strom],
                $buchungen->vorschlag($kategorie, '-128.40', '2027-02-26'));
            $this->melden('Handbuch: zwei Umsätze mit langen Texten, einer gebucht.');
        });
    }

    /**
     * Erfundene Vereinsangaben und eingeschaltete Funktionen (5.12): Veranstaltungen, Inventar, Portal
     * und die öffentlichen Formulare. Die Gläubiger-ID ist die Test-ID aus den Beispielen der Bundesbank.
     */
    private function schalterEin(): void
    {
        $parameter = app(Vereinsparameter::class);
        foreach ([
            'verein.name' => 'Förderverein der Grundschule am Park e. V.',
            'verein.anschrift' => 'Parkring 1, 68159 Mannheim',
            'verein.ort' => 'Mannheim',
            'verein.email' => 'vorstand@foerderverein.example.org',
            'verein.registergericht' => 'Amtsgericht Mannheim',
            'verein.registernummer' => 'VR 999999',
            'verein.bankverbindung' => 'Demo-Bank, IBAN DE02 1203 0000 0000 2020 51',
            'lastschrift.glaeubiger_id' => 'DE98ZZZ09999999999',
            'lastschrift.name_bei_bank' => 'Foerderverein Grundschule am Park',
            // Ohne Impressum und Datenschutzhinweise bleiben die öffentlichen Formulare zu (15.4)
            'verein.impressum' => "Förderverein der Grundschule am Park e. V.\nParkring 1, 68159 Mannheim\n(erfundene Angaben für das Handbuch)",
            'verein.datenschutzhinweise' => 'Erfundener Platzhalter für das Handbuch: Hier stehen die Datenschutzhinweise des Vereins.',
            'veranstaltungen.aktiv' => true,
            'inventar.aktiv' => true,
            'portal.aktiv' => true,
            // Das Handbuch zeigt alle Portalfunktionen, auch die ab Werk ausgeschalteten (15.2, 27.11.2026)
            'portal.kuendigung' => true,
            'portal.versammlung_antraege' => true,
            'formulare.mitgliedsantrag_aktiv' => true,
            'formulare.foerderantrag_aktiv' => true,
            'formulare.spende_aktiv' => true,
            'formulare.kontakt_aktiv' => true,
            'haushalt.aktiv' => true,
            'vorstand.benachrichtigungen' => false,
            // Adressprüfung an, damit das Suchfeld im Portal erscheint (Aufnahme portal-adresssuche); dazu das Verzeichnis unten
            'adresspruefung.aktiv' => true,
        ] as $schluessel => $wert) {
            if ($parameter->wert($schluessel, now()->toDateString()) !== $wert) {
                $this->als(self::VORSITZ, fn () => $parameter->festlegen($schluessel, '2015-01-01', $wert,
                    grundlage: 'Handbuch-Daten (erfunden)', kommentar: 'Handbuch-Daten'));
            }
        }
        if ($parameter->wert('verein.logo', now()->toDateString()) === null) {
            $this->als(self::VORSITZ, function () use ($parameter): void {
                $parameter->festlegen('verein.logo', '2015-01-01', $this->logoAblegen(), grundlage: 'Handbuch-Daten (erfunden)', kommentar: 'Handbuch-Daten');
            });
        }
    }

    /**
     * Eine gescannte Beitrittserklärung mit fertigem KI-Vorschlag (Fachkonzept 11.9, E-15), für das Bild „Als Mitglied
     * aufnehmen“. Ollama gibt es beim Erzeugen der Bilder nicht: Texterkennung und Sprachmodell sind hier fest
     * verdrahtet und liefern die (erfundenen) Angaben, die auf dem gezeichneten Vordruck stehen. Prüfung und Speichern
     * laufen wie im Betrieb über App\Mitglieder\Aufnahmevorschlaege.
     */
    private function aufnahmevorschlag(): void
    {
        // Vorher einschalten: „Anrede aus dem Vornamen“ gilt schon beim Erstellen des Vorschlags
        $this->als(self::VORSITZ, function (): void {
            foreach (['dokumente.ki_vorbelegung', 'dokumente.ki_anrede'] as $schluessel) {
                app(Vereinsparameter::class)->festlegen($schluessel, '2015-01-01', true, grundlage: 'Handbuch-Daten (erfunden)', kommentar: 'Handbuch-Daten');
            }
        });
        $zeilen = ['Beitrittserklaerung', 'Foerderverein der Grundschule am Park e. V.', '', 'Frau Lea Sommerfeld, geb. 03.07.1988',
            'Lindenhofstrasse 12, 68163 Mannheim', 'lea.sommerfeld@example.org', 'Eintritt zum 01.01.2027, Beitrag 30,00 EUR im Jahr',
            'SEPA-Lastschriftmandat: IBAN DE12 5001 0517 0648 4898 90', 'Mannheim, 18.11.2026  (Unterschrift)'];
        $bild = imagecreatetruecolor(620, 300);
        imagefill($bild, 0, 0, (int) imagecolorallocate($bild, 255, 255, 255));
        foreach ($zeilen as $i => $zeile) {
            imagestring($bild, $i === 0 ? 5 : 4, 24, 20 + $i * 30, $zeile, (int) imagecolorallocate($bild, 20, 20, 20));
        }
        $pfad = (string) tempnam(sys_get_temp_dir(), 'scan');
        imagepng($bild, $pfad);

        $this->als(self::SCHRIFT, function () use ($pfad): void {
            try {
                $dokument = app(Dokumente::class)->ablegen($pfad, 'Beitrittserklaerung-Sommerfeld.png', 'Beitrittserklärung Sommerfeld',
                    Eingangsweg::Scan, now()->toDateString(), Aufnahmevorschlaege::DOKUMENTKLASSE);
            } finally {
                unlink($pfad);
            }
            $antwort = [
                'anrede' => '', 'titel' => '', 'vorname' => 'Lea', 'nachname' => 'Sommerfeld', 'geburtsdatum' => '1988-07-03',
                'email' => 'lea.sommerfeld@example.org', 'telefon' => '', 'strasse' => 'Lindenhofstraße', 'hausnummer' => '12',
                'adresszusatz' => '', 'plz' => '68163', 'ort' => 'Mannheim', 'land' => 'DE', 'ab' => now()->addMonth()->startOfMonth()->toDateString(),
                'jahresbetrag' => '30,00', 'zahlweise' => 'lastschrift', 'iban' => 'DE12 5001 0517 0648 4898 90', 'bic' => '',
                'kontoinhaber' => '', 'erteilt_am' => now()->subDays(3)->toDateString(),
            ];
            $modell = new class($antwort) implements Sprachmodell
            {
                /** @param  array<string, mixed>  $antwort */
                public function __construct(private readonly array $antwort) {}

                public function eingerichtet(): bool
                {
                    return true;
                }

                public function verfahren(): string
                {
                    return 'ollama:qwen3:4b';
                }

                public function auslesen(string $anweisung, string $text, array $schema): array
                {
                    // Auf dem Vordruck ist keine Anrede angekreuzt: die Frage nach dem Vornamen beantwortet das „Modell“ mit Frau
                    return array_keys((array) ($schema['properties'] ?? [])) === ['anrede'] ? ['anrede' => 'Frau'] : $this->antwort;
                }
            };
            $text = new class implements Texterkenner
            {
                public function lesen(string $bild): string
                {
                    return 'Beitrittserklärung (Handbuch)';
                }
            };
            $vorschlaege = new Aufnahmevorschlaege($modell, $text, new MistralTexterkenner, new Anredevorschlag($modell), app(Pdfwerkzeug::class), app(Vereinsparameter::class));
            $vorschlaege->erstellen((int) DB::table('dokument_version')->where('dokument_id', $dokument)->value('id'));
        });
        $this->melden('Handbuch: Beitrittserklärung mit KI-Vorschlag.');
    }

    /**
     * Ein gescannter Eingang mit drei Seiten für „Eingang bearbeiten“ (Fachkonzept 10.6.1, 11.7, 11.9): eine zweiseitige
     * Rechnung mit GiroCode und ein Schreiben ohne Code. Ollama gibt es beim Erzeugen der Bilder nicht: Texterkennung
     * und Sprachmodell sind fest verdrahtet und antworten, was auf den gezeichneten Seiten steht. Lesen, Prüfen und
     * Speichern laufen wie im Betrieb über Eingangserkennung und Belegerkennung. Alle Angaben sind erfunden.
     */
    private function eingang(): void
    {
        $this->als(self::VORSITZ, fn () => app(Vereinsparameter::class)->festlegen('dokumente.ki_eingang', '2015-01-01', true,
            grundlage: 'Handbuch-Daten (erfunden)', kommentar: 'Handbuch-Daten'));
        $datum = now()->subDays(6);
        $giro = "BCD\n002\n1\nSCT\n\nPapierhaus Beispiel GmbH\nDE89370400440532013000\nEUR84.50\n\n\nRechnung RE-2026-0815\n";
        $seiten = [
            [['Papierhaus Beispiel GmbH', 'Musterallee 5, 68161 Mannheim', '', 'Rechnung RE-2026-0815', 'Datum: '.$datum->format('d.m.Y'), '',
                '50 Bogen Tonpapier, bunt          32,00 EUR', '20 Scheren fuer Kinder           39,01 EUR', 'zzgl. 19 % USt                   13,49 EUR',
                'Gesamt                           84,50 EUR', '', 'Bitte ueberweisen Sie auf DE89 3704 0044 0532 0130 00'], $giro],
            [['Papierhaus Beispiel GmbH - Seite 2 von 2', '', 'Allgemeine Geschaeftsbedingungen', 'Lieferung frei Haus ab 50 EUR.'], null],
            [['Stadt Mannheim, Fachbereich Bildung', '', 'Nutzung der Turnhalle am Schulfest', '', 'Sehr geehrte Damen und Herren,',
                'gern bestaetigen wir die Nutzung der Turnhalle ...'], null],
        ];
        $pfad = (string) tempnam(sys_get_temp_dir(), 'eingang');
        file_put_contents($pfad, self::scanAlsPdf($seiten));

        $this->als(self::KASSE, function () use ($pfad, $datum): void {
            try {
                $dokument = app(Dokumente::class)->ablegen($pfad, 'Scan-Posteingang.pdf', 'Scan Posteingang', Eingangsweg::Scan, now()->toDateString());
            } finally {
                unlink($pfad);
            }
            app()->instance(Texterkenner::class, new class implements Texterkenner
            {
                public function lesen(string $bild): string
                {
                    return 'Papierhaus Beispiel GmbH Rechnung RE-2026-0815';
                }
            });
            app()->instance(Sprachmodell::class, new class($datum->toDateString()) implements Sprachmodell
            {
                public function __construct(private readonly string $datum) {}

                public function eingerichtet(): bool
                {
                    return true;
                }

                public function verfahren(): string
                {
                    return 'ollama:qwen3:4b';
                }

                public function auslesen(string $anweisung, string $text, array $schema): array
                {
                    if (isset($schema['properties']['seiten'])) {
                        return ['seiten' => [
                            ['seite' => 1, 'neues_schriftstueck' => true, 'dokumentklasse' => 'rechnung'],
                            ['seite' => 2, 'neues_schriftstueck' => false, 'dokumentklasse' => 'rechnung'],
                            ['seite' => 3, 'neues_schriftstueck' => true, 'dokumentklasse' => 'schriftverkehr'],
                        ]];
                    }

                    // Die Quittung aus den Demo-Daten (Bild „Ansehen und einordnen“) bekommt ihre eigenen Angaben
                    // Antwort je Feld mit Sicherheit (Feldantwort): der Betrag der Quittung liegt unter der Schwelle. Die KI
                    // vertauscht dabei die Ziffern (64,20 statt 46,20): Bild „Kontoumsatz zum berichtigten Betrag“
                    $f = fn (string $wert, int $sicherheit): array => ['wert' => $wert, 'sicherheit' => $wert === '' ? 0 : $sicherheit];

                    return str_contains($text, 'Getränkemarkt')
                        ? ['aussteller' => $f(HandbuchDatenSeeder::GETRAENKEMARKT, 92), 'belegdatum' => $f('', 0), 'betrag' => $f('64,20', 64),
                            'rechnungsnummer' => $f('', 0), 'iban' => $f('', 0), 'zahlungsreferenz' => $f('', 0), 'kategorie' => $f('', 0)]
                        : ['aussteller' => $f('Papierhaus Beispiel GmbH', 97), 'belegdatum' => $f($this->datum, 95), 'betrag' => $f('84,50', 96),
                            'rechnungsnummer' => $f('RE-2026-0815', 90), 'iban' => $f('', 0), 'zahlungsreferenz' => $f('', 0), 'kategorie' => $f('', 0)];
                }
            });
            $version = (int) DB::table('dokument_version')->where('dokument_id', $dokument)->value('id');
            app(Eingangserkennung::class)->erkennen($version);
            app(Belegerkennung::class)->erstellen($version, [1, 2]);
            // Danach die Quittung, mit dem Text, den die Texterkennung auf ihr fände
            app()->instance(Texterkenner::class, new class implements Texterkenner
            {
                public function lesen(string $bild): string
                {
                    return 'Getränkemarkt am Ring Quittung Getränke Schulfest Betrag: 46,20 EUR bar';
                }
            });
            app(Belegerkennung::class)->abarbeiten();
        });
        app()->forgetInstance(Texterkenner::class);
        app()->forgetInstance(Sprachmodell::class);
        $this->kiAuftraege();
        $this->melden('Handbuch: Eingang mit Rechnung und Schreiben, gelesen.');
    }

    /**
     * Für die Spalte „KI“ der Dokumentliste (Fachkonzept 11.9), sichtbar im Reiter Eingang: je ein Auftrag, der wartet,
     * einer, der seit einer halben Minute läuft, und einer mit Fehler. Die Quittung (Reiter Alle) ist oben schon gelesen
     * worden und zeigt „gelesen“ mit Vorschlag und neu. Die Meldung ist erfunden.
     */
    private function kiAuftraege(): void
    {
        $auftraege = app(KiAuftraege::class);
        $id = fn (string $titel): ?int => ($wert = DB::table('dokument')->where('titel', 'like', $titel)->value('id')) === null ? null : (int) $wert;

        if (($mail = $id('E-Mail: Re: Helferabend%')) !== null) {
            $auftraege->anfordern($mail);
        }
        if (($scan = $id('Scan Posteingang')) !== null) {
            $auftraege->beginnen($auftraege->anfordern($scan));
            DB::table('ki_auftrag')->where('dokument_id', $scan)->update(['begonnen_am' => now()->subSeconds(30)]);
        }
        if (($brief = $id('Brief ohne Zuordnung')) !== null) {
            $auftrag = $auftraege->anfordern($brief);
            $auftraege->beginnen($auftrag);
            $auftraege->abschliessen($auftrag, 'fehler', 'Mistral ist gerade überlastet (HTTP 429). Bitte später erneut auslesen.');
        }
        // Kasten „KI-Dienst“ der Einrichtung: der Hintergrund hat sich gemeldet (sonst jede Minute im Zeitplan)
        app(Hintergrunddienst::class)->zeitplanMelden();
    }

    /**
     * Seiten als „Scan“: je Seite ein Bild mit Textzeilen und optional einem QR-Code oben rechts, als PDF aus JPEG-Bildern
     * wie aus dem Scanner.
     *
     * @param  list<array{0: list<string>, 1: ?string}>  $seiten
     */
    private static function scanAlsPdf(array $seiten): string
    {
        [$breite, $hoehe] = [1240, 1754];
        $jpegs = [];
        foreach ($seiten as [$zeilen, $qr]) {
            $bild = imagecreatetruecolor($breite, $hoehe);
            $weiss = (int) imagecolorallocate($bild, 255, 255, 255);
            $schwarz = (int) imagecolorallocate($bild, 20, 20, 20);
            imagefill($bild, 0, 0, $weiss);
            $schrift = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
            foreach ($zeilen as $i => $zeile) {
                if (is_file($schrift)) {
                    imagettftext($bild, $i === 0 ? 34 : 24, 0, 140, 520 + $i * 64, $schwarz, $schrift, $zeile);
                } else {
                    imagestring($bild, 5, 140, 500 + $i * 40, $zeile, $schwarz);
                }
            }
            if ($qr !== null) {
                $matrix = Encoder::encode($qr, ErrorCorrectionLevel::M(), 'UTF-8', null, false)->getMatrix();
                $modul = 6;
                $x0 = $breite - ($matrix->getWidth() + 8) * $modul - 120;
                // oben rechts, wo Fundus zuerst nach einem Code sucht
                $y0 = 80;
                for ($y = 0; $y < $matrix->getHeight(); $y++) {
                    for ($x = 0; $x < $matrix->getWidth(); $x++) {
                        if ($matrix->get($x, $y) === 1) {
                            $px = $x0 + ($x + 4) * $modul;
                            $py = $y0 + ($y + 4) * $modul;
                            imagefilledrectangle($bild, $px, $py, $px + $modul - 1, $py + $modul - 1, $schwarz);
                        }
                    }
                }
            }
            ob_start();
            imagejpeg($bild, null, 90);
            $jpegs[] = (string) ob_get_clean();
        }

        $objekte = [1 => '<< /Type /Catalog /Pages 2 0 R >>'];
        $kinder = array_map(fn (int $i): string => (3 + 3 * $i).' 0 R', array_keys($jpegs));
        $objekte[2] = '<< /Type /Pages /Kids ['.implode(' ', $kinder).'] /Count '.count($jpegs).' >>';
        foreach ($jpegs as $i => $jpeg) {
            [$seite, $inhalt, $bild] = [3 + 3 * $i, 4 + 3 * $i, 5 + 3 * $i];
            $objekte[$seite] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /XObject << /Bild {$bild} 0 R >> >> /Contents {$inhalt} 0 R >>";
            $strom = 'q 595.28 0 0 841.89 0 0 cm /Bild Do Q';
            $objekte[$inhalt] = '<< /Length '.strlen($strom)." >>\nstream\n{$strom}\nendstream";
            $objekte[$bild] = "<< /Type /XObject /Subtype /Image /Width {$breite} /Height {$hoehe} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($jpeg)." >>\nstream\n{$jpeg}\nendstream";
        }
        $pdf = "%PDF-1.4\n";
        $versatz = [];
        foreach ($objekte as $nummer => $inhalt) {
            $versatz[$nummer] = strlen($pdf);
            $pdf .= "{$nummer} 0 obj\n{$inhalt}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objekte) + 1)."\n0000000000 65535 f \n";
        foreach ($versatz as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }

        return $pdf.'trailer << /Size '.(count($objekte) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /** Ein erfundenes Logo (drei Kreise), mit GD gezeichnet, als Dokument „Erscheinungsbild“; für Briefe und Mails */
    private function logoAblegen(): int
    {
        $bild = imagecreatetruecolor(240, 240);
        imagesavealpha($bild, true);
        imagefill($bild, 0, 0, (int) imagecolorallocatealpha($bild, 0, 0, 0, 127));
        foreach ([[90, 95, [13, 148, 136]], [150, 95, [245, 158, 11]], [120, 150, [59, 130, 246]]] as [$x, $y, [$r, $g, $b]]) {
            imagefilledellipse($bild, $x, $y, 110, 110, (int) imagecolorallocatealpha($bild, $r, $g, $b, 30));
        }
        $pfad = (string) tempnam(sys_get_temp_dir(), 'logo');
        imagepng($bild, $pfad);
        try {
            return app(Dokumente::class)->ablegen($pfad, 'logo.png', 'Vereinslogo', Eingangsweg::Upload, '2015-01-01', 'erscheinungsbild');
        } finally {
            unlink($pfad);
        }
    }

    /**
     * Zwanzig weitere Mitglieder mit Beitragsvereinbarung; wer per Lastschrift zahlt, bekommt
     * Bankverbindung und SEPA-Mandat. Die IBANs sind erfunden, aber prüfziffernrichtig.
     */
    private function mitglieder(): void
    {
        $partner = app(Partnerverwaltung::class);
        $mitglieder = app(Mitgliederverwaltung::class);
        $bank = app(Bankverbindungen::class);
        $mandate = app(Mandate::class);
        $vereinbarungen = app(Beitragsvereinbarungen::class);
        $art = (int) app(Mitgliedsarten::class)->idZurBezeichnung('Mitglied', now()->toDateString());
        $beitragsart = app(Beitragsarten::class)->idZurBezeichnung('Mitgliedsbeitrag', '2026-01-01');

        $this->als(self::SCHRIFT, function () use ($partner, $mitglieder, $bank, $mandate, $vereinbarungen, $art, $beitragsart): void {
            foreach (self::MITGLIEDER as $nr => [$anrede, $vorname, $nachname, $jahr, $strasse, $hausnummer, $plz, $eintritt, $betrag, $zahlweise]) {
                $email = self::email($vorname, $nachname);
                $id = $partner->personAnlegen($eintritt, ['anrede' => $anrede, 'vorname' => $vorname, 'nachname' => $nachname],
                    sprintf('%d-%02d-%02d', $jahr, ($nr % 12) + 1, ($nr * 7 % 27) + 1),
                    ['strasse' => $strasse, 'hausnummer' => $hausnummer, 'plz' => $plz, 'ort' => 'Mannheim'],
                    $nr % 5 === 4 ? null : $email);
                $mitgliedschaft = $mitglieder->aufnehmen($id, $eintritt, $art, bezug: 'Aufnahmeantrag (Handbuch)');

                if ($beitragsart === null) {
                    continue;
                }
                $ab = max($eintritt, '2026-01-01');
                $zustand = ['jahresbetrag' => $betrag ?? '10.22', 'rhythmus' => 'jaehrlich', 'zahlweise' => $zahlweise];
                if ($zahlweise === 'lastschrift') {
                    $konto = $bank->anlegen($id, $eintritt, "{$vorname} {$nachname}", self::iban(100 + $nr), kommentar: 'Handbuch');
                    // Wer vor Fundus eingetreten ist, zahlte schon per Lastschrift aus dem Altsystem: Mandat übernommen,
                    // zuletzt genutzt mit dem Beitrag 2025. Sonst verfiele es nach 36 Monaten ohne Lastschrift (8.2), und
                    // der Beitragslauf zeigte lauter künstliche Problemfälle (8.12.2026). Ausnahme: Stefan Klein
                    // bleibt ohne Nutzung, als Beispiel für ein verfallenes Mandat.
                    $altsystem = $eintritt < self::LETZTER_EINZUG_ALTSYSTEM && $nachname !== 'Klein';
                    $zustand['sepa_mandat_id'] = $mandate->erteilen($id, $konto, $eintritt, 'Beitrittserklärung Fassung 03/2024 (Handbuch)',
                        uebernahmeGenutzt: $altsystem ? true : null, uebernahmeLetzteNutzung: $altsystem ? self::LETZTER_EINZUG_ALTSYSTEM : null);
                }
                $vereinbarungen->vereinbaren($mitgliedschaft, $beitragsart, $ab, $zustand, 'Handbuch');
            }

            // Ein paar typische Verläufe für Liste und Stichtag
            $id = fn (string $vorname, string $nachname): int => (int) DB::table('personenname')
                ->where(['vorname' => $vorname, 'nachname' => $nachname])->value('partner_id');
            $mitgliedschaft = fn (int $partnerId): int => (int) DB::table('mitgliedschaft')->where('partner_id', $partnerId)->value('id');
            $mitglieder->ruhenLassen($mitgliedschaft($id('Andreas', 'Neumann')), '2026-03-01', bezug: 'Elternzeit');
            $mitglieder->kuendigen($mitgliedschaft($id('Paul', 'Wagner')), '2026-10-12', bezug: 'E-Mail vom 12.10.2026: Kind hat die Schule verlassen');
            // Rücklastschrift im Herbst: Die Bank meldet das Konto als erloschen, das Mandat ist gesperrt (8.4). Der
            // Beitragslauf des Folgejahres zeigt den Fall im Prüfschritt mit Grund.
            $mandate->sperren((int) DB::table('sepa_mandat')->where('partner_id', $id('Thomas', 'Becker'))->value('id'), '2026-11-03',
                'Rücklastschrift AC04: Konto erloschen', 'Handbuch: Rückgabe laut Kontoauszug');
        });

        $this->melden('Handbuch: 20 weitere Mitglieder mit Beitrag, Bankverbindung und Mandat.');
    }

    /** Zwei Merkmale: eines für Personen (Helferbereitschaft), eines mit Auswahl (Klassenstufe des Kindes). */
    private function merkmale(): void
    {
        $merkmale = app(Merkmale::class);
        $werte = app(Merkmalswerte::class);
        $this->als(self::SCHRIFT, function () use ($merkmale, $werte): void {
            $helfer = $merkmale->anlegen('Hilft bei Festen', Datentyp::JaNein, 'person', '2015-01-01', Recht::MitgliederSehen->value,
                'mitgliedsunterlage', imPortal: true, erlaeuterung: 'Darf für den Helferplan angesprochen werden');
            $klasse = $merkmale->anlegen('Klassenstufe Kind', Datentyp::Auswahl, 'person', '2015-01-01', Recht::MitgliederSehen->value,
                'mitgliedsunterlage', ['1', '2', '3', '4'], erlaeuterung: 'Für Aussendungen an einzelne Klassenstufen');
            foreach ([['Sabine', 'Hoffmann', '2'], ['Elif', 'Demir', '1'], ['Julia', 'Schneider', '4'], ['Katharina', 'Fischer', '3'],
                ['Nina', 'Wolf', '1'], ['Laura', 'Schwarz', '2'], ['Sophie', 'Hartmann', '1'], ['Miriam', 'Werner', '1']] as [$vorname, $nachname, $stufe]) {
                $partnerId = (int) DB::table('personenname')->where(['vorname' => $vorname, 'nachname' => $nachname])->value('partner_id');
                $werte->setzen($partnerId, $klasse, '2026-09-01', $stufe);
                if (in_array($nachname, ['Hoffmann', 'Demir', 'Fischer', 'Wolf', 'Hartmann'], true)) {
                    $werte->setzen($partnerId, $helfer, '2026-09-01', true);
                }
            }
        });
        $this->melden('Handbuch: Merkmale „Hilft bei Festen“ und „Klassenstufe Kind“.');
    }

    private function gruppen(): void
    {
        $gruppen = app(Gruppen::class);
        $this->als(self::SCHRIFT, function () use ($gruppen): void {
            $partner = fn (array $namen): array => array_values(array_map(fn (array $n): int => (int) DB::table('personenname')
                ->where(['vorname' => $n[0], 'nachname' => $n[1]])->value('partner_id'), $namen));

            $fest = $gruppen->anlegen('Festausschuss', '2024-01-01', 'Plant Schulfest und Basar');
            $gruppen->aufnehmen($fest, $partner([['Sabine', 'Hoffmann']]), '2024-01-01', 'Leitung');
            $gruppen->aufnehmen($fest, $partner([['Elif', 'Demir'], ['Katharina', 'Fischer'], ['Nina', 'Wolf'], ['Thomas', 'Becker']]), '2024-01-01');

            $garten = $gruppen->anlegen('AG Schulgarten', '2025-03-01', 'Pflege der Beete und Arbeitseinsätze');
            $gruppen->aufnehmen($garten, $partner([['Stefan', 'Klein']]), '2025-03-01', 'Ansprechpartner');
            $gruppen->aufnehmen($garten, $partner([['Lukas', 'Richter'], ['Olga', 'Krüger'], ['Mehmet', 'Aydın']]), '2025-03-01');
        });
        $this->melden('Handbuch: Gruppen „Festausschuss“ und „AG Schulgarten“.');
    }

    /**
     * Alle Mustertexte als Vorlagen übernehmen, wie mit dem Knopf „Mustertexte übernehmen“. Die Begrüßung bekommt
     * die (erfundene) Satzung als festen Anhang (Fachkonzept 11.3), damit Vorlagen und Dialoge Anhänge zeigen.
     */
    private function vorlagen(): void
    {
        $this->als(self::SCHRIFT, function (): void {
            $muster = app(Mustertexte::class);
            $muster->uebernehmen(array_keys($muster->fehlende()), '2026-01-01');

            $pfad = (string) tempnam(sys_get_temp_dir(), 'handbuch');
            file_put_contents($pfad, DemoDatenSeeder::pdf(['Satzung des Fördervereins der Grundschule am Park e. V.', '(Beispiel für das Handbuch)', '', '§ 1 Name und Sitz', '§ 2 Zweck', '§ 3 Mitgliedschaft']));
            try {
                $satzung = app(Dokumente::class)->ablegen($pfad, 'satzung.pdf', 'Satzung', Eingangsweg::Upload, '2026-01-01', 'sonstiges');
            } finally {
                unlink($pfad);
            }
            $vorlagen = app(Vorlagen::class);
            foreach (DB::table('vorlage')->where('zweck', 'mandatsbestaetigung')->pluck('id') as $id) {
                $f = DB::table('vorlage_fassung')->where('vorlage_id', $id)->orderByDesc('gilt_ab')->first();
                if ($f !== null) {
                    $vorlagen->neueFassung((int) $id, '2026-06-01', (string) $f->bezeichnung, (string) $f->betreff, (string) $f->text, 'Satzung als festen Anhang', [$satzung]);
                }
            }
        });
        $this->melden('Handbuch: Mustertexte als Vorlagen übernommen, Satzung als fester Anhang der Begrüßung.');
    }

    /**
     * Zwei persönliche Nachrichten der Schriftführung, die im Ausgang auf die Freigabe warten (Fachkonzept 11.3),
     * damit die Seite „Ausgang“ etwas zu zeigen hat: eine Mail und ein Brief.
     */
    private function ausgang(): void
    {
        $partner = fn (string $vorname, string $nachname): int => (int) DB::table('personenname')
            ->where('vorname', $vorname)->where('nachname', $nachname)->value('partner_id');
        $this->als(self::SCHRIFT, function () use ($partner): void {
            $dienst = app(PersoenlicheNachrichten::class);
            $dienst->senden($partner('Sabine', 'Hoffmann'), 'email', 'Danke für den Kuchenverkauf',
                "{{briefanrede}},\n\nvielen Dank für Ihre Hilfe beim Kuchenverkauf am Sommerfest. Der Erlös geht an die Schulbibliothek.");
            $dienst->senden($partner('Thomas', 'Becker'), 'brief', 'Ihre Spendenbescheinigung',
                "{{briefanrede}},\n\nanbei erhalten Sie Ihre Zuwendungsbestätigung für das vergangene Jahr.");
        });
        // Ein Brief mit bekanntem Code für das Bild der Seite dahinter (11.4): E-Mail und Lastschrift stehen noch aus.
        // Der Brief darf schon einen Code aus dem Briefstapel der Einladung haben; seit E-51 hat ein Brief je Druck einen.
        $nachricht = DB::selectOne("select n.id, n.partner_id from nachricht n where n.kanal = 'brief' and exists (
                select from mitgliedschaft m join beitragsvereinbarung v on v.mitgliedschaft_id = m.id join beitragsvereinbarung_zustand z on z.beitragsvereinbarung_id = v.id
                 where m.partner_id = n.partner_id and z.zahlweise <> 'lastschrift' and z.gueltig @> current_date) order by n.id limit 1");
        if ($nachricht !== null) {
            DB::transaction(function () use ($nachricht): void {
                Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Handbuch-Daten');
                DB::table('umstellcode')->insert(['nachricht_id' => $nachricht->id, 'partner_id' => $nachricht->partner_id, 'code_hash' => Umstellcodes::hash('K7M2Q-9XRTB'), 'gueltig_bis' => now()->addYear()->toDateString()]);
            });
        }
        $this->melden('Handbuch: zwei persönliche Nachrichten im Ausgang.');
    }

    /**
     * Eine als .eml hochgeladene Rechnungsmail (Fachkonzept 11.7, 24.11.2026) für das Bild
     * „post-dokument-eml“: Die Druckerei schickte die Rechnung für die Flyer an die private Adresse der Kasse; die
     * Kasse sicherte die Mail aus ihrem Mailprogramm und legte sie ab. Die PDF-Anlage wird eigenes Dokument, die AGB
     * (Word) bleiben in der Mail. Alles erfunden.
     */
    private function hochgeladeneMail(): void
    {
        $rechnung = self::scanAlsPdf([[['Druckerei Beispiel', 'Rechnung Nr. 7', 'Flyer Sommerfest, 500 Stück', 'Betrag: 89,00 €'], null]]);
        $roh = implode("\r\n", [
            'From: Druckerei Beispiel <buchhaltung@druckerei.example.org>', 'To: Kasse <kasse.privat@example.org>',
            'Subject: Ihre Rechnung Nr. 7', 'Date: '.now()->subDays(2)->setTime(9, 14)->toRfc2822String(),
            'Message-ID: <rechnung-7@druckerei.example.org>', 'MIME-Version: 1.0', 'Content-Type: multipart/mixed; boundary="TEIL"', '',
            '--TEIL', 'Content-Type: text/html; charset=utf-8', '',
            '<p>Guten Tag,</p><p>vielen Dank für Ihren Auftrag. Anbei erhalten Sie die Rechnung für die <b>500 Flyer zum Sommerfest</b>. '
                .'Bitte überweisen Sie den Betrag innerhalb von 14 Tagen.</p><p>Mit freundlichen Grüßen<br>Ihre Druckerei Beispiel</p>'
                .'<p><img src="https://druckerei.example.org/logo.png" alt="Logo"></p>',
            '--TEIL', 'Content-Type: application/pdf; name="rechnung-7.pdf"', 'Content-Disposition: attachment; filename="rechnung-7.pdf"',
            'Content-Transfer-Encoding: base64', '', chunk_split(base64_encode($rechnung)),
            '--TEIL', 'Content-Type: application/msword; name="agb.doc"', 'Content-Disposition: attachment; filename="agb.doc"',
            'Content-Transfer-Encoding: base64', '', base64_encode('AGB (erfunden)'),
            '--TEIL--', '',
        ]);
        $pfad = (string) tempnam(sys_get_temp_dir(), 'handbuch-eml-');
        file_put_contents($pfad, $roh);
        try {
            $this->als(self::KASSE, fn () => app(Mailablage::class)->hochladen($pfad, now()->toDateString()));
        } finally {
            @unlink($pfad);
        }
        $this->melden('Handbuch: hochgeladene Rechnungsmail der Druckerei mit PDF-Anlage.');
    }

    /**
     * Korrespondenz mit Elif Demir für „Korrespondenz am Partner“ und „Mails ansehen“ (Fachkonzept 11.3, 11.6):
     * zwei gesendete Mails, eine Antwort mit Anlage und ein Rückläufer mit der Originalmail. Die Mails kommen
     * aus einem Postfach im Speicher und laufen durch den echten Abruf, wie aus dem Vereinspostfach.
     */
    private function korrespondenz(): void
    {
        $elif = (int) DB::table('personenname')->where('vorname', 'Elif')->where('nachname', 'Demir')->value('partner_id');
        $adresse = self::email('Elif', 'Demir');
        [$einladung, $bescheinigung] = $this->als(self::SCHRIFT, function () use ($elif): array {
            $dienst = app(PersoenlicheNachrichten::class);

            return [
                $dienst->senden($elif, 'email', 'Helferabend am Freitag',
                    "{{briefanrede}},\n\nam Freitag treffen sich alle Helferinnen und Helfer des Sommerfests um 19 Uhr in der Mensa. Wir freuen uns auf Sie.", sofort: true),
                $dienst->senden($elif, 'email', 'Ihre Zuwendungsbestätigung',
                    "{{briefanrede}},\n\nanbei erhalten Sie Ihre Zuwendungsbestätigung für das vergangene Jahr.", sofort: true),
            ];
        });
        app(Versand::class)->welle();
        $kennung = fn (int $nachricht): string => trim((string) DB::table('nachricht_zustellung')
            ->where(['nachricht_id' => $nachricht, 'ereignis' => 'versendet'])->value('message_id'), '<>');

        $antwort = implode("\r\n", [
            'From: Elif Demir <'.$adresse.'>', 'To: verein@example.org', 'Subject: Re: Helferabend am Freitag',
            'Date: '.now()->toRfc2822String(), 'Message-ID: <antwort-helferabend@example.org>',
            'In-Reply-To: <'.$kennung($einladung).'>', 'MIME-Version: 1.0', 'Content-Type: multipart/mixed; boundary="TEIL"', '',
            '--TEIL', 'Content-Type: text/html; charset=utf-8', '',
            '<p>Hallo zusammen,</p><p>ich komme gern und bringe <b>zwei Bleche Kuchen</b> mit. Anbei meine Liste, wer noch was mitbringt.</p><p>Viele Grüße<br>Elif Demir</p>',
            '--TEIL', 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet; name="Kuchenliste.xlsx"',
            'Content-Disposition: attachment; filename="Kuchenliste.xlsx"', 'Content-Transfer-Encoding: base64', '', base64_encode('Kuchenliste (erfunden)'),
            '--TEIL--', '',
        ]);
        $original = implode("\r\n", [
            'From: Förderverein <verein@example.org>', 'To: '.$adresse, 'Subject: Ihre Zuwendungsbestätigung',
            'Date: '.now()->toRfc2822String(), 'Message-ID: <'.$kennung($bescheinigung).'>', 'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=utf-8', '', 'Liebe Frau Demir, anbei erhalten Sie Ihre Zuwendungsbestätigung für das vergangene Jahr.',
        ]);
        $ruecklaeufer = implode("\r\n", [
            'From: Mail Delivery System <MAILER-DAEMON@mx.example.net>', 'To: verein@example.org',
            'Subject: Undelivered Mail Returned to Sender', 'Date: '.now()->toRfc2822String(),
            'Message-ID: <ruecklaeufer-bescheinigung@mx.example.net>', 'Auto-Submitted: auto-replied', 'MIME-Version: 1.0',
            'Content-Type: multipart/report; report-type=delivery-status; boundary="BERICHT"', '',
            '--BERICHT', 'Content-Type: text/plain; charset=utf-8', '', 'Die Nachricht konnte nicht zugestellt werden: Das Postfach ist gesperrt.',
            '--BERICHT', 'Content-Type: message/delivery-status', '', 'Reporting-MTA: dns; mx.example.net', '',
            'Final-Recipient: rfc822; '.$adresse, 'Action: failed', 'Status: 5.2.1', 'Diagnostic-Code: smtp; 550 5.2.1 Mailbox disabled', '',
            '--BERICHT', 'Content-Type: message/rfc822', '', $original, '', '--BERICHT--', '',
        ]);

        // Eine Frage, die die Verwaltung beantworten kann (Bild post-e-mail-antworten, 1.12.2026)
        $frage = implode("\r\n", [
            'From: Katharina Fischer <'.self::email('Katharina', 'Fischer').'>', 'To: verein@example.org', 'Subject: Frage zum Mitgliedsbeitrag',
            'Date: '.now()->toRfc2822String(), 'Message-ID: <frage-beitrag@example.org>', 'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=utf-8', '', 'Hallo, wann wird der Beitrag für dieses Jahr eingezogen? Viele Grüße, Katharina Fischer',
        ]);

        // Kündigung von einer Adresse, die Fundus nicht kennt (Bild post-dokument-kuendigung, 9.12.2026): Der Dialog
        // schlägt Lukas Richter nach dem Namen vor und bietet an, die neue Adresse zu hinterlegen
        $kuendigung = implode("\r\n", [
            'From: Lukas Richter <lukas.r@web.example>', 'To: verein@example.org', 'Subject: Kündigung meiner Mitgliedschaft',
            'Date: '.now()->toRfc2822String(), 'Message-ID: <kuendigung-richter@web.example>', 'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=utf-8', '', "Hallo,\n\nhiermit kündige ich meine Mitgliedschaft im Förderverein zum Ende des Jahres.\n\nViele Grüße\nLukas Richter",
        ]);

        app(Postfachabruf::class)->abrufen(new class([$antwort, $ruecklaeufer, $frage, $kuendigung]) implements Postfachtreiber
        {
            /** @param  list<string>  $mails */
            public function __construct(private readonly array $mails) {}

            public function uidValidity(): int
            {
                return 1;
            }

            public function eingang(): array
            {
                return array_keys(array_fill(1, count($this->mails), true));
            }

            public function groesse(int $uid): int
            {
                return strlen($this->mails[$uid - 1]);
            }

            public function holen(int $uid): string
            {
                return $this->mails[$uid - 1];
            }

            public function uebernehmen(int $uid): void {}

            public function aufraeumen(\DateTimeImmutable $vor): int
            {
                return 0;
            }

            public function gesendetOrdner(): ?string
            {
                return null;
            }

            public function gesendetAblegen(string $roh, \DateTimeInterface $versendet): string
            {
                return '';
            }

            public function schliessen(): void {}
        }, 'verein');
        // Die Zuordnung der Frage ist geprüft, damit „Antworten“ geht
        $this->als(self::SCHRIFT, fn () => app(Eingangsmails::class)->partnerBestaetigen(
            (int) DB::table('eingangsmail')->where('message_id', 'frage-beitrag@example.org')->value('id')));
        $this->melden('Handbuch: Korrespondenz mit Elif Demir (Antwort und Rückläufer), Frage von Katharina Fischer.');
    }

    /** Beitragslauf für das laufende Jahr 2026, damit Lastschrift, Zahlungseingänge und Mahnungen etwas zu zeigen haben. */
    private function beitragslauf(): void
    {
        $art = app(Beitragsarten::class)->idZurBezeichnung('Mitgliedsbeitrag', '2026-01-01');
        if ($art === null) {
            return;
        }
        $this->als(self::KASSE, fn (User $kasse) => app(Beitragslauf::class)->ausfuehren($kasse->id, $art, 2026, 'Handbuch'));
        $this->melden('Handbuch: Beitragslauf 2026 ausgeführt.');
    }

    /**
     * Ein Lastschriftlauf, den die Kasse erstellt hat und der auf die Freigabe durch eine zweite Person
     * wartet: Die Seite Lastschrift öffnet ihn, die Startseite des Vorsitzes zeigt „Lastschriftläufe freigeben“.
     */
    private function lastschriftlauf(): void
    {
        // Einzugstermine fallen auf Bankarbeitstage (8.1): in zwei Wochen oder am nächsten Bankarbeitstag danach
        $termin = Bankarbeitstage::abHeute(now()->addWeeks(2)->toDateString());
        $this->als(self::KASSE, fn (User $kasse) => app(Lastschriftlaeufe::class)->erstellen($kasse->id, $termin, $termin, 'Handbuch'));
        $this->melden('Handbuch: Lastschriftlauf erstellt, Freigabe offen.');
    }

    private function projekte(): void
    {
        $this->als(self::KASSE, function (): void {
            $projekte = app(Projekte::class);
            $projekte->anlegen('Schulgarten', Projektart::Foerderprojekt, '2026-03-01');
            $projekte->anlegen('Schulfest '.now()->addYear()->year, Projektart::Veranstaltung, now()->startOfYear()->addYear()->toDateString());
        });
        $this->melden('Handbuch: Projekte „Schulgarten“ und Schulfest.');
    }

    /**
     * Rücklagen (Fachkonzept 10.9): Stände aus der Zeit vor Fundus als Eröffnung, eine Zweckrücklage mit Projekt, eine
     * überfällige Zweckrücklage (Arbeitsliste, rote Frist) und eine freie Rücklage, für die Fundus den Höchstbetrag empfiehlt.
     */
    private function ruecklagen(): void
    {
        $this->als(self::KASSE, function (): void {
            $r = app(Ruecklagen::class);
            $nachweis = 'Excel-Kassenbuch 2025, Blatt Rücklagen';
            $garten = (int) DB::table('projekt_zustand')->where('bezeichnung', 'Schulgarten')->value('projekt_id');
            $hochbeete = $r->anlegen(Ruecklagenart::Zweck, 'Hochbeete Schulgarten', 'Hochbeete und Werkzeug für den Schulgarten', '2025-12-31', $garten, verwendungBis: '2027-12-31');
            $r->eroeffnen($hochbeete, '2025-12-31', '1500.00', null, $nachweis);
            $beamer = $r->anlegen(Ruecklagenart::Wiederbeschaffung, 'Beamer Aula', 'Ersatz des Beamers in der Aula', '2025-12-31');
            $r->eroeffnen($beamer, '2025-12-31', '800.00', null, $nachweis);
            $zirkus = $r->anlegen(Ruecklagenart::Zweck, 'Zirkuswoche', 'Zuschuss zur Zirkusprojektwoche', '2025-12-31', verwendungBis: '2026-07-31');
            $r->eroeffnen($zirkus, '2025-12-31', '400.00', null, $nachweis);
            $frei = $r->anlegen(Ruecklagenart::Frei, 'Freie Rücklage', 'Sicherung der Vereinsarbeit', '2025-12-31');
            $r->eroeffnen($frei, '2025-12-31', '2000.00', null, $nachweis);
        });
        $this->melden('Handbuch: vier Rücklagen mit Eröffnungsstand, eine davon überfällig.');
    }

    /**
     * Drei Veranstaltungen in den nächsten Wochen: ein Fest mit Helferplan, ein Infoabend mit
     * Anmeldung und Teilnehmergrenze, ein Arbeitseinsatz für eine Gruppe.
     */
    private function veranstaltungen(): void
    {
        $tag = fn (int $wochen): CarbonImmutable => CarbonImmutable::now()->startOfWeek()->addWeeks($wochen)->addDays(5); // Samstag
        $partner = fn (string $vorname, string $nachname): int => (int) DB::table('personenname')
            ->where(['vorname' => $vorname, 'nachname' => $nachname])->value('partner_id');

        $this->als(self::SCHRIFT, function () use ($tag, $partner): void {
            $veranstaltungen = app(Veranstaltungen::class);
            $dienste = app(Dienste::class);
            $anmeldungen = app(Anmeldungen::class);

            $basar = $tag(3)->format('Y-m-d');
            $fest = $veranstaltungen->anlegen([
                'bezeichnung' => 'Winterbasar', 'art' => Veranstaltungsart::Fest,
                'beginn' => "{$basar} 14:00", 'ende' => "{$basar} 18:00", 'ort' => 'Aula der Grundschule am Park',
                'verantwortlich_id' => $partner('Sabine', 'Hoffmann'), 'zielgruppe' => Zielgruppe::Oeffentlich,
                'anmeldung_erforderlich' => false,
            ]);
            $aufbau = $dienste->anlegen($fest, 'Aufbau', "{$basar} 12:00", "{$basar} 14:00", 4);
            $kuchen = $dienste->anlegen($fest, 'Kuchenstand', "{$basar} 14:00", "{$basar} 16:00", 3);
            $kasse = $dienste->anlegen($fest, 'Kasse', "{$basar} 14:00", "{$basar} 18:00", 2);
            $dienste->anlegen($fest, 'Abbau', "{$basar} 18:00", "{$basar} 19:30", 4);
            foreach ([[$aufbau, 'Thomas', 'Becker'], [$aufbau, 'Markus', 'Hoffmann'], [$kuchen, 'Elif', 'Demir'],
                [$kuchen, 'Nina', 'Wolf'], [$kuchen, 'Katharina', 'Fischer'], [$kasse, 'Sabine', 'Hoffmann']] as [$dienst, $vorname, $nachname]) {
                $dienste->zusagen($dienst, $partner($vorname, $nachname));
            }

            $abend = $tag(1)->subDays(2)->format('Y-m-d'); // Donnerstag
            $vortrag = $veranstaltungen->anlegen([
                'bezeichnung' => 'Elternabend Medienkompetenz', 'art' => Veranstaltungsart::Infoabend,
                'beginn' => "{$abend} 19:30", 'ende' => "{$abend} 21:00", 'ort' => 'Musiksaal',
                'zielgruppe' => Zielgruppe::Mitglieder, 'anmeldung_erforderlich' => true, 'teilnehmergrenze' => 12,
            ]);
            foreach ([['Julia', 'Schneider', 2], ['Laura', 'Schwarz', 1], ['Sophie', 'Hartmann', 2], ['Miriam', 'Werner', 2],
                ['Jan', 'Zimmermann', 1], ['Fatima', 'Haddad', 2], ['Tobias', 'Schmitt', 2], ['Olga', 'Krüger', 1]] as [$vorname, $nachname, $personen]) {
                $anmeldungen->anmelden($vortrag, $partner($vorname, $nachname), $personen);
            }

            $einsatz = $tag(5)->format('Y-m-d');
            $gruppe = (int) DB::table('gruppe_zustand')->where('bezeichnung', 'AG Schulgarten')->value('gruppe_id');
            $veranstaltungen->anlegen([
                'bezeichnung' => 'Arbeitseinsatz Schulgarten', 'art' => Veranstaltungsart::Arbeitseinsatz,
                'beginn' => "{$einsatz} 10:00", 'ende' => "{$einsatz} 13:00", 'ort' => 'Schulgarten',
                'verantwortlich_id' => $partner('Stefan', 'Klein'), 'zielgruppe' => Zielgruppe::Gruppe,
                'anmeldung_erforderlich' => false, 'gruppe_id' => $gruppe ?: null,
            ]);
        });
        $this->melden('Handbuch: Winterbasar mit Helferplan, Elternabend mit Anmeldungen, Arbeitseinsatz.');
    }

    /** Ein kleines Inventar: in Nutzung, an die Schule überlassen, kurz verliehen. */
    private function inventar(): void
    {
        $this->als(self::KASSE, function (): void {
            $inventar = app(Inventarverzeichnis::class);
            $schule = (int) DB::table('organisationsname')->where('name', 'Grundschule am Park')->value('partner_id');
            $becker = (int) DB::table('personenname')->where(['vorname' => 'Thomas', 'nachname' => 'Becker'])->value('partner_id');

            $inventar->aufnehmen('Faltpavillon 3 × 6 m', '2022-04-20', '389.00', null, '2022-04-20', 'Lager Keller');
            $inventar->aufnehmen('Waffeleisen (2 Stück)', '2023-11-10', '119.80', null, '2023-11-10', 'Küche Aula');
            $beamer = $inventar->aufnehmen('Beamer mit Leinwand', '2024-02-05', '649.00', null, '2024-02-05', 'Lehrerzimmer');
            $inventar->ueberlassen($beamer, '2024-02-06', Verbleib::Ueberlassen, $schule, 'Musiksaal');
            $tische = $inventar->aufnehmen('Bierzeltgarnituren (6 Sätze)', '2025-05-15', '540.00', null, '2025-05-15', 'Lager Keller');
            $inventar->ueberlassen($tische, now()->subDays(3)->toDateString(), Verbleib::Verliehen, $becker,
                rueckgabeBis: now()->addDays(4)->toDateString());
        });
        $this->melden('Handbuch: Inventar mit vier Gegenständen.');
    }

    /**
     * Eine ordentliche Mitgliederversammlung in gut acht Wochen mit Tagesordnung. Eingeladen wird wie in der
     * Oberfläche über eine Aussendung an einen vereinsweiten Filter „Alle Mitglieder“ (E-Mail, sonst Brief),
     * damit Aussendungen, Briefstapel und Portal etwas zu zeigen haben.
     */
    private function versammlung(): void
    {
        $datum = CarbonImmutable::now()->addWeeks(8)->startOfWeek()->addDays(2); // Mittwoch
        $id = $this->als(self::VORSITZ, function () use ($datum): int {
            $mv = app(Versammlungen::class);
            $id = $mv->anlegen('ordentlich', $datum->format('Y-m-d'), '19:30', 'Aula der Grundschule am Park', 'hybrid',
                'Videokonferenz, Zugang kommt mit der Einladung', $datum->subWeeks(2)->format('Y-m-d'));
            foreach ([
                ['Begrüßung und Feststellung der Beschlussfähigkeit', null],
                ['Bericht des Vorstands', 'Rückblick auf das Schuljahr und die geförderten Projekte'],
                ['Bericht der Kasse und der Kassenprüfung', null],
                ['Entlastung des Vorstands', null],
                ['Wahl der Kassenprüfung', 'Zwei Personen für zwei Jahre'],
                ['Verschiedenes', null],
            ] as [$titel, $beschreibung]) {
                $mv->topHinzufuegen($id, $titel, $beschreibung);
            }

            return $id;
        });

        $this->als(self::SCHRIFT, function (User $schrift) use ($id): void {
            $heute = now()->toDateString();
            $filter = app(GespeicherteFilter::class)->anlegen('Alle Mitglieder', ['status' => ['aktiv', 'ruhend']], '2015-01-01',
                'Aktive und ruhende Mitgliedschaften, z. B. für die Einladung zur Mitgliederversammlung');
            $vorlage = fn (string $kanal): ?int => app(Vorlagen::class)->jeKanal('einladung_mv')[$kanal] ?? null;
            $aussendungen = app(Aussendungen::class);
            $aussendung = $aussendungen->vorbereiten('einladung_mv', 'Einladung zur Mitgliederversammlung', ['filter' => $filter],
                ['email' => $vorlage('email'), 'brief' => $vorlage('brief')], $heute, $heute, $id);
            $aussendungen->freigeben($aussendung);
            app(Versammlungen::class)->einladen($id, $aussendung);
            // Die Briefe der Einladung liegen als Stapel bereit, noch nicht gedruckt: zeigt „Aktualisieren“ (11.5, E-51)
            app(Briefstapel::class)->erstellen($aussendung);
        });
        $this->melden('Handbuch: Mitgliederversammlung mit Tagesordnung geplant, eingeladen, Briefstapel erstellt.');
    }

    /**
     * Die Beitragsinformation an alle, die überweisen, vorbereitet und noch nicht freigegeben (Fachkonzept 7.4 Schritt 5,
     * 11.3): zeigt die Empfängerauswahl „offener Beitrag“ und einen herausgenommenen Empfänger mit Begründung.
     */
    private function beitragsinformation(): void
    {
        $this->als(self::SCHRIFT, function (): void {
            $heute = now()->toDateString();
            $vorlagen = app(Vorlagen::class)->jeKanal('beitragsinformation');
            $aussendungen = app(Aussendungen::class);
            $id = $aussendungen->vorbereiten('beitragsinformation', 'Beitragsinformation '.now()->year, ['beitrag_offen' => true],
                ['email' => $vorlagen['email'] ?? null, 'brief' => $vorlagen['brief'] ?? null], $heute, $heute);
            $erster = DB::table('aussendung_empfaenger')->where('aussendung_id', $id)->orderBy('partner_id')->value('partner_id');
            if ($erster !== null) {
                $aussendungen->herausnehmen($id, [(int) $erster], 'hat beim Sommerfest bar bezahlt');
            }
        });
        $this->melden('Handbuch: Beitragsinformation an Überweiser vorbereitet, ein Empfänger herausgenommen.');
    }

    /** Eine Umlaufabstimmung im Vorstand, die noch läuft. */
    private function abstimmung(): void
    {
        $vorstand = (int) DB::table('gremium')->where('art', 'vorstand')->value('id');
        if ($vorstand === 0) {
            return;
        }
        $this->als(self::VORSITZ, fn () => app(Abstimmungen::class)->eroeffnen($vorstand, 'umlauf', 'Neuer Faltpavillon',
            'Der Vorstand beschließt, einen zweiten Faltpavillon für bis zu 450 € anzuschaffen.', now()->subDays(2)->toDateString()));
        $this->melden('Handbuch: offene Umlaufabstimmung im Vorstand.');
    }

    /** Themen, Aufgaben, Sitzung, Regelwerk, Haushaltsplan und Wiedervorlagen für die Bilder (12.2, 12.5, 10.12, 6.4) */
    private function vorstandsarbeit(): void
    {
        $vorstand = (int) DB::table('gremium')->where('art', 'vorstand')->value('id');
        if ($vorstand === 0) {
            return;
        }
        $id = fn (string $name): int => (int) DB::table('users')->where('email', 'like', $name.'@%')->value('id');
        $this->als(self::VORSITZ, function () use ($vorstand, $id): void {
            $thema = app(Themen::class)->anlegen('Spielgeräte für den Schulhof', 'Die Schule wünscht sich eine Kletterwand. Was können wir beitragen, und bis wann?', null);
            app(Themen::class)->beitrag($thema, 'Ein erstes Angebot liegt bei 4.800 €. Wir sollten zwei weitere einholen.');
            app(Themen::class)->anlegen('Helferfest im Sommer', null, null);
            // Aufgaben des Vorstands sind Wiedervorlagen mit „nur Vorstand“ (1.12.2026)
            $wiedervorlagen = app(Wiedervorlagen::class);
            $wiedervorlagen->anlegen(['titel' => 'Zwei Vergleichsangebote Kletterwand einholen', 'zustaendig' => 'u:'.$id('vorsitz'), 'datum' => now()->addDays(2)->toDateString(), 'thema_id' => $thema]);
            $wiedervorlagen->anlegen(['titel' => 'Protokoll der letzten Sitzung verteilen', 'zustaendig' => 'u:'.$id('schrift'), 'datum' => now()->subDays(3)->toDateString(), 'vorstand' => true]);
            $sitzungen = app(Sitzungen::class);
            $sitzung = $sitzungen->anlegen($vorstand, now()->addWeeks(1)->setTime(19, 30)->format('Y-m-d H:i:s'), 'Lehrerzimmer', false);
            $sitzungen->punkt($sitzung, 'Begrüßung und Protokoll der letzten Sitzung');
            $sitzungen->punkt($sitzung, 'Spielgeräte für den Schulhof', $thema);
            $sitzungen->punkt($sitzung, 'Verschiedenes');

            // Satzung mit Textebene in zwei Fassungen, damit die Gegenüberstellung (12.5) etwas zeigt
            $pfad = (string) tempnam(sys_get_temp_dir(), 'satzung');
            file_put_contents($pfad, self::satzungPdf(false));
            $dokument = app(Dokumente::class)->ablegen($pfad, 'satzung.pdf', 'Satzung (erfunden)', Eingangsweg::Upload, '2015-01-01', 'sonstiges');
            $regelwerke = app(Regelwerke::class);
            $satzung = $regelwerke->anlegen('satzung', 'Satzung', 'mitgliederversammlung', true);
            $fassung = $regelwerke->fassung($satzung, $dokument, null);
            $regelwerke->beschliessen($fassung, '2015-06-01', null, 'Gründungsversammlung, TOP 3', '2015-04-20');
            $regelwerke->eintragen($fassung, '2015-07-01');
            file_put_contents($pfad, self::satzungPdf(true));
            $entwurf = app(Dokumente::class)->ablegen($pfad, 'satzung-entwurf.pdf', 'Satzung, Entwurf (erfunden)', Eingangsweg::Upload, now()->toDateString(), 'sonstiges');
            $regelwerke->fassung($satzung, $entwurf, '§ 3 Beiträge per Lastschrift, § 5 Vorstand um Beisitz erweitert, § 7 Online-Versammlung');
            file_put_contents($pfad, "%PDF-1.4\n% Elternbrief (erfunden)\n%%EOF\n");
            $brief = app(Dokumente::class)->ablegen($pfad, 'elternbrief.pdf', 'Elternbrief (erfunden)', Eingangsweg::Upload, now()->toDateString(), 'schriftverkehr');
            app(Portaldateien::class)->veroeffentlichen($brief, 'Elternbrief zum Winterbasar', 'Ablauf, Aufbau und Kuchenliste', true, now()->toDateString(), null);
            // Wiedervorlagen für Startseite und Liste (6.4): überfällig an einer Person, heute an einem Antrag, mit Rolle und Wiederholung
            $wiedervorlagen->anlegen(['titel' => 'Freistellungsbescheid läuft ab, Steuererklärung abgeben', 'zustaendig' => 'u:'.$id('vorsitz'), 'datum' => now()->addMonths(2)->toDateString(),
                'pflicht' => 'steuererklaerung_gemeinnuetzigkeit']); // aus dem Pflichtenkalender (12.2)
            $partner = DB::table('personenname')->where('nachname', 'Brandt')->value('partner_id') ?? DB::table('mitgliedschaft')->orderBy('id')->value('partner_id');
            if ($partner !== null) {
                $wiedervorlagen->anlegen(['titel' => 'Nachweis Studium läuft ab, neuen anfordern', 'zustaendig' => 'u:'.$id('vorsitz'), 'datum' => now()->subDays(3)->toDateString(), 'partner_id' => (int) $partner]);
            }
            $antrag = DB::table('antrag')->orderByDesc('id')->value('id');
            if ($antrag !== null) {
                $wiedervorlagen->anlegen(['titel' => 'Bei der Rückfrage zum Antrag nachhaken', 'zustaendig' => 'u:'.$id('vorsitz'), 'datum' => now()->toDateString(), 'antrag_id' => (int) $antrag]);
            }
            $wiedervorlagen->anlegen(['titel' => 'Kassenprüfung terminieren', 'zustaendig' => 'r:vorsitz', 'datum' => now()->addDays(40)->toDateString(), 'wiederholung' => 'jaehrlich',
                'bemerkung' => 'Zwei Wochen vor der Mitgliederversammlung']);
        });
        $this->als(self::KASSE, function (): void {
            $jahr = DB::table('geschaeftsjahr')->value('id');
            if ($jahr === null) {
                return;
            }
            $plan = app(Haushaltsplaene::class);
            $entwurf = $plan->entwurf((int) $jahr);
            $kategorien = array_flip($plan->kategorien(now()->toDateString()));
            foreach ([['Mitgliedsbeiträge', '1800', '0'], ['Verkauf Speisen und Getränke', '600', '0'], ['Kontoführung', '0', '60'], ['Projektförderung', '0', '1500']] as [$name, $ein, $aus]) {
                if (isset($kategorien[$name])) {
                    $plan->ansatz($entwurf, null, $kategorien[$name], null, $ein, $aus, $name === 'Projektförderung', null);
                }
            }
        });
        $this->melden('Handbuch: Themen, Aufgaben, Sitzung, Satzung, Haushaltsplan-Entwurf, Wiedervorlage.');
    }

    /** Sabine Hoffmann registriert sich im Mitgliederportal, wie über den Link aus der E-Mail. */
    private function portal(): void
    {
        $partner = DB::table('personenname')->where(['vorname' => 'Sabine', 'nachname' => 'Hoffmann'])->value('partner_id');
        if ($partner === null) {
            return;
        }
        app(Portalzugang::class)->registrieren((int) $partner, self::PORTAL_EMAIL, self::PORTAL_KENNWORT);
        $this->melden('Handbuch: Portalzugang '.self::PORTAL_EMAIL.' (Kennwort '.self::PORTAL_KENNWORT.').');
    }

    /**
     * Externe Ablage (18.5) für die Seiten Sicherung und Löschliste Ablage: je Weg ein erfolgreicher Lauf, eine
     * abgewiesene Datei im Import-Ordner und ein alter Vereins-Export auf der Löschliste. Betriebstabellen ohne
     * Änderungsprotokoll, darum direkt geschrieben; die Dateien selbst gibt es nicht.
     */
    private function ablage(): void
    {
        $vor = now()->subMonths(13)->startOfMonth();
        $export = (int) DB::table('vereinsexport')->insertGetId([
            'stichtag' => $vor->toDateString(), 'ordner' => $vor->toDateString(), 'dateien' => 187, 'groesse' => 2_400_000,
            'pruefsumme' => hash('sha256', 'handbuch'), 'erstellt_am' => $vor->copy()->setTime(3, 15),
        ]);
        app(AblageLoeschliste::class)->vormerken(Ablageziele::EXPORT, $vor->toDateString(),
            'Vereins-Export außerhalb der 12 Generationen', vereinsexportId: $export);
        app(AblageLoeschliste::class)->vormerken(Ablageziele::DOKUMENTE, 'Mitglieder/2019/2019-03-01 Kündigung - 17 Beispiel, Bernd.pdf',
            'Dokument in Fundus gelöscht: Frist abgelaufen');

        $laeufe = app(Ablagelaeufe::class);
        foreach ([Ablageziele::DOKUMENTE => 12, Ablageziele::EXPORT => 187, Ablageziele::IMPORT => 2] as $art => $dateien) {
            // Erfundene Läufe: Die Meldung sagt es, damit niemand sie für echte Übertragungen hält (25.11.2026)
            $laeufe->eintragen($art, now()->subMinutes(20), true, $dateien, 'Demo-Daten, nichts übertragen.');
        }
        // Freigabeprüfung (18.5): zwei Ziele passen, beim Export erlaubt die Freigabe noch Teilen (Hinweis, keine Arbeitsliste)
        foreach ([
            Ablageziele::DOKUMENTE => ['ok', 'Lesen, Erstellen', 'Freigabe passt: Fundus kann neue Dateien anlegen, aber nichts ändern oder löschen.'],
            Ablageziele::EXPORT => ['hinweis', 'Lesen, Erstellen, Teilen', 'Die Freigabe erlaubt Teilen. Fundus braucht das nicht; besser abwählen.'],
            Ablageziele::IMPORT => ['ok', 'Lesen, Erstellen, Bearbeiten, Löschen', 'Freigabe passt: Fundus kann Dateien holen und danach löschen.'],
        ] as $art => [$ergebnis, $rechte, $meldung]) {
            DB::table('ablage_pruefung')->insert(['art' => $art, 'zeitpunkt' => now()->startOfDay()->setTime(3, 10), 'ergebnis' => $ergebnis, 'rechte' => $rechte, 'meldung' => $meldung]);
        }
        DB::table('import_datei')->insert([
            'dateiname' => 'Protokoll Vorstand.docx', 'sha256' => hash('sha256', 'handbuch-import'), 'groesse' => 18_000,
            'ergebnis' => 'abgewiesen', 'grund' => 'Dateien vom Typ „application/vnd.openxmlformats-officedocument.wordprocessingml.document“ lassen sich nicht ablegen. Erlaubt sind PDF, JPEG, PNG, TIFF und XML (E-Rechnung).',
        ]);
        $this->melden('Handbuch: externe Ablage mit Läufen, Freigabeprüfung und Löschliste.');
    }

    /**
     * Partnerrollen und eine Ordnungsklasse (18.12.2026): Elif Demir ist Lehrerin, Lukas Richter war Schüler,
     * die Quittungen vom Schulfest tragen das Schlagwort „Sommerfest 2027“.
     */
    private function rollenUndKlassen(): void
    {
        $person = fn (string $vorname, string $nachname): int => (int) DB::table('personenname')
            ->where(['vorname' => $vorname, 'nachname' => $nachname])->value('partner_id');
        $this->als(self::SCHRIFT, function () use ($person): void {
            $rollen = app(Partnerrollen::class);
            $rollen->geben($person('Elif', 'Demir'), 'lehrkraft', '2024-08-01');
            $rollen->geben($person('Lukas', 'Richter'), 'schueler', '2018-08-01', '2024-07-01');
        });
        $this->als(self::KASSE, function (User $ich): void {
            $sommerfest = app(Dokumentklassen::class)->ordnungsklasseAnlegen('Sommerfest 2027', 'Veranstaltungen');
            $quittungen = DB::table('dokument')->where('dokumentklasse', 'quittung')->where('status', '<>', 'neu')
                ->orderBy('id')->limit(2)->pluck('id');
            foreach ($quittungen as $id) {
                app(Dokumente::class)->weitereKlassenSetzen((int) $id, [$sommerfest], (int) $ich->id);
            }
        });
        $this->melden('Handbuch: Rollen Lehrer/in und Schüler/in, Ordnungsklasse „Sommerfest 2027“.');
    }

    /**
     * Schnittstelle der Förderideen-Plattform mit einem bewilligten Antrag im Eingangskorb (Fachkonzept 13.3; Bilder
     * „Verwaltung › Schnittstellen“ und „Post › Formulare: mit Beschluss übernehmen“). Der Antrag kommt wirklich durch
     * die Schnittstelle, nur ohne HTTP.
     */
    private function schnittstelle(): void
    {
        $id = $this->als('admin', fn (): int => app(Schnittstellen::class)->anlegen('Förderideen-Plattform', erlaubteAdressen: ['203.0.113.0/24']));
        $schnittstelle = DB::table('schnittstelle')->where('id', $id)->first() ?? throw new \RuntimeException('Schnittstelle fehlt');
        [$status] = app(Foerderantragseingang::class)->einreichen($schnittstelle, [
            'schema' => Foerderantragsformat::SCHEMA,
            'externe_id' => '2026-K7M2-Q4TX',
            'antragsart' => 'sachfoerderung',
            'titel' => 'Zwei Mikroskope für die Biologie-AG',
            'beschreibung' => 'Zwei zusätzliche Mikroskope, damit in der Biologie-AG und im Unterricht mehr Gruppen gleichzeitig arbeiten können.',
            'begruendung' => 'Die AG ist auf 24 Kinder gewachsen; ein Mikroskop reicht nicht mehr.',
            'eingegangen_am' => now()->subDays(20)->toDateString(),
            'link' => 'https://ideen.example.org/antrag/2026-K7M2-Q4TX',
            'antragsteller' => ['name' => 'Beispiel-Gymnasium, Fachschaft Biologie', 'empfaengerart' => 'koerperschaft', 'ort' => 'Mannheim'],
            'ansprechpartner' => ['vorname' => 'Miriam', 'nachname' => 'Lehmann', 'email' => 'miriam.lehmann@example.org', 'rolle' => 'lehrkraft'],
            'betrag_beantragt' => '1240.00',
            'beschluss' => ['ergebnis' => 'bewilligt', 'betrag' => '1240.00', 'gefasst_am' => now()->subDays(2)->toDateString(), 'verfahren' => 'umlauf',
                'stimmen' => ['ja' => 2, 'nein' => 0, 'enthaltung' => 1, 'stimmberechtigt' => 3]],
            'auszahlung' => ['weg' => 'ueberweisung', 'kontoinhaber' => 'Stadt Mannheim', 'iban' => self::iban(901), 'verwendungszweck' => 'Beispiel-Gymnasium Biologie'],
        ], []);
        if ($status !== 201) {
            throw new \RuntimeException("Förderantrag über die Schnittstelle abgewiesen ($status)");
        }
        app(Schnittstellen::class)->benutzt($id, '203.0.113.5');
        $this->melden('Handbuch: Schnittstelle Förderideen-Plattform mit einem bewilligten Antrag im Eingangskorb.');
    }

    /**
     * Führt einen Schritt als Demo-Konto aus, damit Rechteprüfung und Änderungsprotokoll wie in der
     * Oberfläche greifen.
     *
     * @template T
     *
     * @param  callable(User): T  $schritt
     * @return T
     */
    private function als(string $kurzname, callable $schritt): mixed
    {
        $user = User::query()->where('email', DemoDatenSeeder::email($kurzname))->firstOrFail();
        Auth::setUser($user);
        try {
            return $schritt($user);
        } finally {
            Auth::forgetUser();
        }
    }

    private static function email(string $vorname, string $nachname): string
    {
        $ascii = strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT', "{$vorname}.{$nachname}"));

        return preg_replace('/[^a-z.]/', '', $ascii).'@example.org';
    }

    /**
     * Eine erfundene, prüfziffernrichtige deutsche IBAN zur Bankleitzahl 120 300 00 (Beispielbank der
     * Demo-Daten). Die Kontonummer ergibt sich aus der laufenden Nummer, damit jeder Lauf dieselbe IBAN liefert.
     */
    private static function iban(int $nr): string
    {
        $bban = '12030000'.sprintf('%010d', 1000000000 + $nr * 7919);
        // Prüfziffer nach ISO 7064 (Mod 97-10): BBAN + „DE00“ als Zahlen, DE = 1314
        $rest = 0;
        foreach (str_split($bban.'131400') as $ziffer) {
            $rest = ($rest * 10 + (int) $ziffer) % 97;
        }

        return sprintf('DE%02d%s', 98 - $rest, $bban);
    }

    private function melden(string $text): void
    {
        $this->command?->info($text);
    }

    /** Erfundene Kurzsatzung als PDF mit Textebene; $neu = Entwurf mit Änderungen in § 3, § 5 und § 7 */
    private static function satzungPdf(bool $neu): string
    {
        $paragraphen = [
            '§ 1 Name und Sitz' => 'Der Verein führt den Namen „Förderverein der Grundschule am Park e. V.“ und hat seinen Sitz in Mannheim.',
            '§ 2 Zweck' => 'Zweck des Vereins ist die Förderung der Erziehung und Bildung an der Grundschule am Park.',
            '§ 3 Beiträge' => $neu
                ? 'Die Mitglieder zahlen einen Jahresbeitrag, dessen Höhe die Mitgliederversammlung festsetzt. Er wird im ersten Quartal per Lastschrift eingezogen.'
                : 'Die Mitglieder zahlen einen Jahresbeitrag, dessen Höhe die Mitgliederversammlung festsetzt. Er ist bis zum 31. März zu überweisen.',
            '§ 4 Mitgliederversammlung' => 'Die Mitgliederversammlung tritt einmal im Jahr zusammen. Sie wird vom Vorstand mit einer Frist von zwei Wochen schriftlich einberufen.',
            '§ 5 Vorstand' => $neu
                ? 'Der Vorstand besteht aus der oder dem Vorsitzenden, der Kassenwartin oder dem Kassenwart, der Schriftführung und bis zu zwei Beisitzenden.'
                : 'Der Vorstand besteht aus der oder dem Vorsitzenden, der Kassenwartin oder dem Kassenwart und der Schriftführung.',
            '§ 6 Auflösung' => 'Bei Auflösung des Vereins fällt das Vermögen an die Stadt Mannheim, die es für die Grundschule am Park zu verwenden hat.',
        ];
        if ($neu) {
            $paragraphen['§ 7 Online-Versammlung'] = 'Der Vorstand kann bestimmen, dass Mitglieder ohne Anwesenheit am Versammlungsort an der Mitgliederversammlung teilnehmen.';
        }
        $text = '# Satzung'.($neu ? ' (Entwurf)' : '')."\n\n";
        foreach ($paragraphen as $titel => $absatz) {
            $text .= "## {$titel}\n\n{$absatz}\n\n";
        }

        return Typst::pdf('protokoll.typ', ['titel' => 'Satzung', 'verein' => 'Förderverein der Grundschule am Park e. V.', 'kopf' => Erscheinungsbild::daten(now()->toDateString()),
            'bloecke' => Briefsatz::bloecke($text, []), 'fassung' => 'Satzung', 'unterschriften' => []],
            Erscheinungsbild::dateien(now()->toDateString()));
    }
}
