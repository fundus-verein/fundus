<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Antraege\Antraege;
use App\Antraege\Antragsarten;
use App\Antraege\Antragsstatus;
use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Einrichtung\Betriebsphase;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Kontoumsaetze;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\Mitgliedschaft;
use App\Models\Partner;
use App\Models\User;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use App\Support\Gueltigkeit\Rueckwirkung;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Aemter;
use App\Vorstand\Beschluesse;
use App\Vorstand\Besetzungen;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Benutzerkonten;
use App\Zugang\DemoAnmeldung;
use App\Zugang\Ersteinrichtung;
use App\Zugang\Rolle;
use App\Zugang\Rollenvergabe;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Demo-Daten zum Ausprobieren (Devcontainer, Codespaces). NIE in Produktion.
 *
 *     php artisan db:seed --class=DemoDatenSeeder
 *
 * Läuft über dieselben Dienste wie die echte Oberfläche (Ersteinrichtung, Rollenvergabe mit
 * Freigabe), damit auch das Änderungsprotokoll so aussieht wie im Betrieb.
 *
 * Kennwort = Kurzname (admin/admin, kasse/kasse …); zusammen mit AUTH_DEMO_ANMELDUNG=true
 * (App\Zugang\DemoAnmeldung) meldet man sich ohne zweiten Faktor mit dem Kurznamen an.
 * Die Konten entstehen nur einmal; läuft der Seeder erneut, setzt er nur die Kennwörter zurück.
 */
final class DemoDatenSeeder extends Seeder
{
    /** Kurznamen der Demo-Konten; Adresse <kurzname>@demo.fundus.test, Kennwort = Kurzname */
    public const array KONTEN = ['admin', 'vorsitz', 'kasse', 'schrift', 'pruefung'];

    public function run(Ersteinrichtung $ersteinrichtung, Rollenvergabe $vergabe, Partnerverwaltung $partner): void
    {
        if (app()->environment('production')) {
            throw new \RuntimeException('Demo-Daten gibt es nicht in Produktion.');
        }

        // Die Demo erzählt eine erfundene Vorgeschichte (Umzug, Kontowechsel, Kündigung), die weit zurückreicht;
        // die Begründungspflicht bei Rückwirkung (Fachkonzept 3.8) gilt für echte Änderungen, nicht für sie
        Rueckwirkung::ohnePruefung(fn () => $this->anlegen($ersteinrichtung, $vergabe, $partner));
    }

    private function anlegen(Ersteinrichtung $ersteinrichtung, Rollenvergabe $vergabe, Partnerverwaltung $partner): void
    {
        if ($ersteinrichtung->moeglich()) {
            $this->kontenUndRollen($ersteinrichtung, $vergabe);
        } else {
            foreach (User::whereIn('email', array_map(self::email(...), self::KONTEN))->get() as $user) {
                $this->kennwortSetzen($user);
            }
            $this->melden('Es gibt schon Rollen, Konten werden nicht noch einmal angelegt. Kennwörter zurückgesetzt (= Kurzname).');
        }

        // Eigener Schritt, damit ein bestehender Codespace nach einem Update die Partner auch bekommt
        // Die Demo-Konten haben eigene Personen; der Schritt prüft darum auf eine Demo-Person
        if (! DB::table('personenname')->where('vorname', 'Anna')->where('nachname', 'Weber')->exists()) {
            $this->partner($partner);
        }
        if (! DB::table('mitgliedschaft')->exists()) {
            $this->mitglieder($partner, app(Mitgliedsarten::class), app(Mitgliederverwaltung::class));
        }
        if (! DB::table('bankverbindung')->exists()) {
            $this->bankverbindungen(app(Bankverbindungen::class));
        }
        if (! DB::table('sepa_mandat')->exists()) {
            $this->mandate(app(Mandate::class));
        }
        if (! DB::table('beitragsart')->exists()) {
            $this->beitraege();
        }
        if (! DB::table('beitragsvereinbarung')->exists() && DB::table('beitragssatz')->exists()) {
            $this->beitragsvereinbarungen();
        }
        // Nur, wenn die Startwerte aus dem Muster da sind (Konten und Kategorien mit diesen Namen)
        if (! DB::table('kontoumsatz')->exists() && DB::table('geldkonto_zustand')->where('bezeichnung', 'Barkasse')->exists()) {
            $this->kassenbuch(app(Kontoumsaetze::class), app(Buchungen::class));
        }
        $this->demoIban();
        if (! DB::table('dokument')->exists()) {
            $this->dokumente(app(Dokumente::class));
        }
        if (! DB::table('beleg')->exists() && DB::table('buchung')->where('buchungstext', 'Kontoführung Januar')->exists()) {
            $this->belege(app(Belege::class));
        }
        if (! DB::table('gremium')->exists() && DB::table('partner')->exists()) {
            $this->vorstand();
        }
        if (DB::table('gremium')->where('art', 'vorstand')->exists() && ! DB::table('beschluss')->where('dauerwirkung', true)->exists()) {
            $this->entscheidungen();
        }
        if (! DB::table('antrag')->exists() && DB::table('gremium')->where('art', 'vorstand')->exists()) {
            $this->antraege();
        }
    }

    /**
     * Beitragsart „Mitgliedsbeitrag“ und der Mindestbeitrag des Beispielvereins (10,22 € je Jahr) für
     * die Mitgliedsart „Mitglied“, wie in der Oberfläche: Der Vorsitz beantragt, der Administrator
     * setzt um (Vier-Augen, 5.12 Regel 8).
     */
    /**
     * Beitragsvereinbarungen der Demo-Mitglieder, ab 2026 (Beginn des Beitragssatzes). Wie beim
     * Beispielverein wählt jedes Mitglied seinen Beitrag selbst (Beitragsmodell „frei“). Je ein Fall:
     * eigener Betrag mit Lastschrift, Überweisung bei ruhender Mitgliedschaft, befreites
     * Ehrenmitglied; die beantragte Mitgliedschaft der Bäckerei bleibt ohne Vereinbarung.
     */
    private function beitragsvereinbarungen(): void
    {
        $parameter = app(Vereinsparameter::class);
        if ($parameter->wert('beitrag.modell', '2026-01-01') !== 'frei') {
            $parameter->festlegen('beitrag.modell', '2015-01-01', 'frei',
                grundlage: 'Demo: Beitragsordnung § 1 (erfunden)', kommentar: 'Demodaten wie Beispielverein');
        }
        $art = app(Beitragsarten::class)->idZurBezeichnung('Mitgliedsbeitrag', '2026-01-01');
        if ($art === null) {
            return;
        }
        $ab = '2026-01-01';
        $mitgliedschaft = fn (string $name): ?int => Mitgliedschaft::zumStichtag($ab)
            ->where('anzeigename', $name)->whereIn('status', ['aktiv', 'ruhend'])->value('id');
        $v = app(Beitragsvereinbarungen::class);
        foreach ([
            ['Anna Weber-Schmidt', ['befreiungsgrund' => 'Ehrenmitglied laut Beschluss der Mitgliederversammlung']],
            ['Dr. Jonas Brenner', ['jahresbetrag' => '36.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift']],
            ['Mia Yıldız', ['jahresbetrag' => '12.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']],
            ['Karl Altmann', ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift']],
        ] as [$name, $zustand]) {
            if (($id = $mitgliedschaft($name)) !== null) {
                // Lastschrift über das Beitragsmandat des Mitglieds, falls es eines gibt (8.2)
                if (($zustand['zahlweise'] ?? null) === 'lastschrift') {
                    $partner = (int) DB::table('mitgliedschaft')->where('id', $id)->value('partner_id');
                    $zustand['sepa_mandat_id'] = DB::table('sepa_mandat')->where(['partner_id' => $partner, 'zweck' => 'beitrag'])->value('id');
                }
                $v->vereinbaren((int) $id, $art, $ab, $zustand, 'Demo');
            }
        }
        $this->melden('Demo-Beitragsvereinbarungen angelegt (Bereich Mitglieder › Beiträge).');
    }

    private function beitraege(): void
    {
        $kategorie = app(Buchungskategorien::class)->idZurBezeichnung('Mitgliedsbeiträge', '2027-01-01');
        $art = app(Beitragsarten::class)->anlegen('2015-01-01', 'Mitgliedsbeitrag', 'regelmaessig', $kategorie, 'Demo');
        $mitglied = app(Mitgliedsarten::class)->idZurBezeichnung('Mitglied', now()->toDateString());
        $vorsitz = User::query()->where('email', self::email('vorsitz'))->first();
        $admin = User::query()->where('email', self::email('admin'))->first();
        if ($mitglied === null || $vorsitz === null || $admin === null) {
            return;
        }
        $saetze = app(Beitragssaetze::class);
        if ($saetze->festlegen($vorsitz->id, $art, $mitglied, '2026-01-01', '10.22', '24.00', 'Demo: Beitragsordnung § 2') === Beitragssaetze::BEANTRAGT) {
            $saetze->umsetzen($admin->id, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }
    }

    /**
     * Belege für Finanzen › Belege und das Festschreiben: ein Kontoauszug (Papier) an der
     * gebuchten Kontoführung, damit sie sich festschreiben lässt; ein Eigenbeleg der Kasse zum
     * Kuchenverkauf, den der Vorsitz bestätigen kann; die Demo-Rechnung als Beleg ohne Buchung.
     */
    private function belege(Belege $belege): void
    {
        $jahr = (int) DB::table('geschaeftsjahr')->whereRaw("zeitraum @> '2027-01-01'::date")->value('id');
        $buchung = fn (string $text): int => (int) DB::table('buchung')->where('buchungstext', $text)->value('id');

        // Wie in der Oberfläche: Die Kasse legt an (der Eigenbeleg braucht eine zweite Person)
        Auth::setUser(User::query()->where('email', self::email('kasse'))->firstOrFail());
        try {
            $auszug = $belege->anlegen($jahr, 'kontoauszug', '2027-01-31', 'Demo-Bank', ablageort: 'Ordner Kontoauszüge 2027');
            $belege->verknuepfen($auszug, $buchung('Kontoführung Januar'));

            $eigen = $belege->eigenbelegAnlegen($jahr, '2027-02-14', 'Katrin Kühn', '350.00',
                'Kuchenverkauf am Elternabend ohne Kasse; gezählt von zwei Personen');
            $belege->verknuepfen($eigen, $buchung('Kuchenverkauf Elternabend'));

            $rechnung = DB::table('dokument')->where('titel', 'like', 'Rechnung Bäckerei Krause%')->value('id');
            if ($rechnung !== null) {
                // Mit erfundener Bankverbindung (Beispiel-IBAN), damit „Bezahlen“ einen GiroCode zeigt (10.6.2)
                $belege->anlegen($jahr, 'rechnung', '2027-01-20', 'Bäckerei Krause', '84.50', (int) $rechnung,
                    rechnungsnummer: 'R-2027-0815', iban: 'DE70670505050012345678', zahlungsreferenz: 'Kundennr. 4711');
            }
        } finally {
            Auth::forgetUser();
        }

        $this->melden('Demo-Belege: Kontoauszug (festschreibbar), Eigenbeleg (wartet auf Bestätigung), Rechnung ohne Buchung.');
    }

    /**
     * Drei erfundene Dokumente für Post & Dokumente › Dokumente: eine Rechnung (klassifiziert),
     * ein gescannter Kassenbeleg ohne Sichtkontrolle und ein Brief, der noch keine Art hat.
     */
    private function dokumente(Dokumente $d): void
    {
        $ablegen = function (string $titel, array $zeilen, Eingangsweg $weg, string $eingang, ?string $art) use ($d): int {
            $pfad = (string) tempnam(sys_get_temp_dir(), 'demo');
            file_put_contents($pfad, self::pdf(array_values($zeilen)));
            try {
                return $d->ablegen($pfad, Str::slug($titel).'.pdf', $titel, $weg, $eingang, $art);
            } finally {
                unlink($pfad);
            }
        };

        $ablegen('Rechnung Bäckerei Krause 01/2027', ['Bäckerei Krause', 'Rechnung Nr. 2027-017', 'Kuchen für das Schulfest', 'Betrag: 84,50 EUR'],
            Eingangsweg::Upload, '2027-01-20', 'rechnung');
        $ablegen('Quittung Getränkemarkt Schulfest', ['Getränkemarkt am Ring', 'Quittung', 'Getränke Schulfest', 'Betrag: 46,20 EUR bar'],
            Eingangsweg::Scan, '2027-01-22', 'quittung');
        $brief = $ablegen('Brief ohne Zuordnung', ['Sehr geehrte Damen und Herren,', 'bitte ändern Sie meine Anschrift.', 'Mit freundlichen Grüßen'],
            Eingangsweg::Scan, '2027-01-25', null);
        if ($weber = DB::table('personenname')->where('nachname', 'Weber-Schmidt')->value('partner_id')) {
            $d->partnerBezug($brief, (int) $weber);
        }
        $this->melden('Drei Demo-Dokumente angelegt (Post & Dokumente › Dokumente).');
    }

    /**
     * Eine kleine, gültige PDF-Seite mit ein paar Textzeilen, ohne Bibliothek. Nur für Demo-Daten.
     *
     * @param  list<string>  $zeilen
     */
    public static function pdf(array $zeilen): string
    {
        $text = 'BT /F1 14 Tf 72 760 Td 18 TL';
        foreach ($zeilen as $zeile) {
            $latin = (string) mb_convert_encoding($zeile, 'Windows-1252', 'UTF-8');
            $text .= ' ('.strtr($latin, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']).') Tj T*';
        }
        $text .= ' ET';

        $objekte = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($text)." >>\nstream\n{$text}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];
        $pdf = "%PDF-1.4\n";
        $positionen = [];
        foreach ($objekte as $i => $objekt) {
            $positionen[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$objekt}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objekte) + 1)."\n0000000000 65535 f \n";
        foreach ($positionen as $position) {
            $pdf .= sprintf("%010d 00000 n \n", $position);
        }

        return $pdf.'trailer'."\n<< /Size ".(count($objekte) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /**
     * Ein paar erfundene Umsätze 2027 für die Reiter Finanzen › Kontoumsätze und › Kassenbuch:
     * zwei gebucht, der Rest offen zum Ausprobieren (Beitrag buchen, Bareinzahlung als Geldtransfer).
     */
    private function kassenbuch(Kontoumsaetze $u, Buchungen $b): void
    {
        $konto = fn (string $name): int => (int) DB::table('geldkonto_zustand')->where('bezeichnung', $name)->value('geldkonto_id');
        $kategorie = fn (string $name): int => (int) DB::table('buchungskategorie_zustand')->where('bezeichnung', $name)->value('buchungskategorie_id');
        $giro = $konto('Girokonto');
        $kasse = $konto('Barkasse');

        $u->erfassen($giro, '2027-01-15', '24.00', ['gegenpartei_name' => 'Karl Altmann', 'verwendungszweck' => 'Mitgliedsbeitrag 2027']);
        $gebuehr = $u->erfassen($giro, '2027-01-31', '-4.90', ['gegenpartei_name' => 'Demo-Bank', 'verwendungszweck' => 'Kontoführung Januar']);
        $kuchen = $u->erfassen($kasse, '2027-02-14', '350.00', ['verwendungszweck' => 'Kuchenverkauf Elternabend']);
        $u->erfassen($kasse, '2027-02-15', '-300.00', ['verwendungszweck' => 'Bareinzahlung auf Girokonto']);
        $u->erfassen($giro, '2027-02-15', '300.00', ['gegenpartei_name' => 'Förderverein', 'verwendungszweck' => 'Bareinzahlung']);

        $b->erfassen(Buchungsart::EinnahmeAusgabe, '2027-01-31', 'Kontoführung Januar', [$gebuehr],
            $b->vorschlag($kategorie('Kontoführung'), '-4.90', '2027-01-31'));
        $b->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-14', 'Kuchenverkauf Elternabend', [$kuchen],
            $b->vorschlag($kategorie('Verkauf Speisen und Getränke'), '350.00', '2027-02-14'));

        $this->melden('Demo-Kassenbuch 2027: 5 Umsätze, 2 davon gebucht.');
    }

    /**
     * Erfundene IBAN am Demo-Girokonto (Beispiel-IBAN aus Dokumentationen), passend zu
     * resources/muster/kontoauszug-demo-maerz-2027.xml. Damit lässt sich unter Finanzen ›
     * Kontoumsätze › „Kontoauszug einlesen“ ausprobieren. Eigener Schritt, damit ein bestehender
     * Codespace die IBAN nach einem Update auch bekommt.
     */
    private function demoIban(): void
    {
        $iban = 'DE02120300000000202051';
        $giro = DB::table('geldkonto_zustand')->where('bezeichnung', 'Girokonto')->whereNull('iban')
            ->orderByDesc(DB::raw('lower(gueltig)'))->first(['geldkonto_id', DB::raw('lower(gueltig) as ab')]);
        if ($giro === null || DB::table('geldkonto_zustand')->where('iban', $iban)->exists()) {
            return;
        }
        app(Geldkonten::class)->fortschreiben((int) $giro->geldkonto_id, (string) $giro->ab, ['iban' => $iban], kommentar: 'Demo');
        $this->melden('Demo-Girokonto hat eine IBAN; Kontoauszug zum Ausprobieren: resources/muster/kontoauszug-demo-maerz-2027.xml');
    }

    private function kontenUndRollen(Ersteinrichtung $ersteinrichtung, Rollenvergabe $vergabe): void
    {

        // Administrator und Vorsitz wie bei einer echten Installation (E-29)
        $e = $ersteinrichtung->einrichten(
            'Lena Brandt', self::email('admin'), 'admin',
            'Thomas Vogt', self::email('vorsitz'), '2026-03-15', 'Demo: Wahl in der MV vom 14.03.2026',
        );
        $admin = $e['administrator'];
        $vorsitz = $e['vorsitz'] ?? throw new \LogicException('Die Demo legt den Vorsitz mit an.');
        $this->kennwortSetzen($vorsitz);

        // Die Demo zeigt eine laufende Installation: Einrichtung vorlegen und vom Vorsitz abnehmen lassen (E-38),
        // damit die Freigaben der Demo wie im Normalbetrieb gelten.
        $phase = app(Betriebsphase::class);
        $phase->vorlegen($admin->id);
        $phase->abnehmen($vorsitz->id, 'Demo: Abnahme der Einrichtung');

        $kasse = $this->konto('Katrin Kühn', 'kasse');
        $schrift = $this->konto('Aylin Yılmaz', 'schrift');
        $pruefung = $this->konto('Ole Frank', 'pruefung');

        // Der Administrator beantragt, der Vorsitz gibt frei
        foreach ([[$kasse, Rolle::Kasse], [$kasse, Rolle::Vorstand], [$schrift, Rolle::Schriftfuehrung]] as [$person, $rolle]) {
            $vergabe->freigeben($vergabe->beantragen($admin->id, $person->id, $rolle, '2026-03-15', begruendung: 'Demo'), $vorsitz->id);
        }
        // Ein offener Antrag, damit es im Reiter „Rollen“ etwas freizugeben gibt
        $vergabe->beantragen($admin->id, $pruefung->id, Rolle::Kassenpruefung, '2027-03-01', '2028-03-01',
            ['2026-01-01', '2027-01-01'], 'Demo: Wahl als Kassenprüfer für 2026');

        // Kassenbuch-Startwerte aus dem Muster (Geldkonten, Kategorien, Geschäftsjahr 2027)
        Artisan::call('fundus:kassenbuch-startwerte', ['--muster' => true]);

        $this->melden('Demo-Konten angelegt: '.implode(', ', self::KONTEN).' (Kennwort = Kurzname)');
    }

    /**
     * Ein paar Partner mit Geschichte (Umzug, Namensänderung, geplanter Umzug), damit Liste,
     * Stichtag und Verlauf etwas zu zeigen haben. Alle Namen und Adressen sind erfunden.
     */
    private function partner(Partnerverwaltung $p): void
    {
        $weber = $p->personAnlegen('2019-09-01', ['anrede' => 'Frau', 'vorname' => 'Anna', 'nachname' => 'Weber'],
            '1984-05-17', ['strasse' => 'Q 7', 'hausnummer' => '24', 'plz' => '68161', 'ort' => 'Mannheim'],
            'anna.weber@example.org', '0621 1234567');
        // Heirat und Umzug: ab dem Datum gilt der neue Wert, vorher bleibt der alte sichtbar
        $p->fortschreiben(Merkmalsgruppe::Personenname, $weber, '2024-06-15', ['nachname' => 'Weber-Schmidt'], kommentar: 'Heirat');
        $anschrift = DB::table('anschrift')->where('partner_id', $weber)->value('id');
        $p->fortschreiben(Merkmalsgruppe::Anschrift, (int) $anschrift, '2025-04-01',
            ['strasse' => 'Lange Rötterstraße', 'hausnummer' => '10', 'plz' => '68167'], kommentar: 'Umzug');

        $brenner = $p->personAnlegen('2021-02-10', ['anrede' => 'Herr', 'titel' => 'Dr.', 'vorname' => 'Jonas', 'nachname' => 'Brenner'],
            '1979-11-03', ['strasse' => 'N 3', 'hausnummer' => '15', 'plz' => '68161', 'ort' => 'Mannheim'], 'j.brenner@example.org');
        // Ein angekündigter Umzug in der Zukunft
        $anschrift = DB::table('anschrift')->where('partner_id', $brenner)->value('id');
        $p->fortschreiben(Merkmalsgruppe::Anschrift, (int) $anschrift, now()->addMonths(2)->startOfMonth()->toDateString(),
            ['strasse' => 'Hauptstraße', 'hausnummer' => '5', 'plz' => '69117', 'ort' => 'Heidelberg'], kommentar: 'Umzug angekündigt');

        $p->personAnlegen('2023-08-20', ['vorname' => 'Mia', 'nachname' => 'Yıldız', 'briefanrede' => 'Liebe Familie Yıldız'],
            '1991-06-22', ['strasse' => 'Neckarauer Straße', 'hausnummer' => '88a', 'plz' => '68199', 'ort' => 'Mannheim']);

        $p->organisationAnlegen('2020-01-01', ['name' => 'Grundschule am Park', 'rechtsform' => 'öffentliche Schule'],
            ['strasse' => 'Parkring', 'hausnummer' => '1', 'plz' => '68159', 'ort' => 'Mannheim'], 'sekretariat@schule.example.org');
        $p->organisationAnlegen('2022-05-01', ['name' => 'Bäckerei Krause', 'rechtsform' => 'GmbH', 'registernummer' => 'HRB 12345'],
            ['strasse' => 'Breite Straße', 'hausnummer' => '3', 'plz' => '68161', 'ort' => 'Mannheim']);

        $this->melden('Demo-Partner angelegt (Bereich Mitglieder › Partner).');
    }

    /**
     * Mitgliedsarten und Mitgliedschaften mit typischen Verläufen: aktiv, ruhend, gekündigt
     * (wirkt zum Jahresende), offener Aufnahmeantrag, Wiedereintritt nach Austritt.
     * Läuft auch in einem Codespace, der die Demo-Partner schon hat; dann werden sie über den
     * Namen gefunden.
     */
    private function mitglieder(Partnerverwaltung $p, Mitgliedsarten $arten, Mitgliederverwaltung $m): void
    {
        $mitglied = $arten->idZurBezeichnung('Mitglied', now()->toDateString())
            ?? $arten->anlegen('2015-01-01', 'Mitglied', stimmberechtigt: true, beitragspflichtig: true);
        $ehren = $arten->idZurBezeichnung('Ehrenmitglied', now()->toDateString())
            ?? $arten->anlegen('2015-01-01', 'Ehrenmitglied', stimmberechtigt: true, beitragspflichtig: false, erlaubtFuer: 'person', imAntragWaehlbar: false);

        // Kündigung wie beim Beispielverein: ohne Frist zum Ende des Geschäftsjahres, eine Kündigung im
        // Dezember gilt also noch für das laufende Jahr (17.11.2026). Die Plattform-Vorgabe
        // bleibt „3 Monate“ (Annahme); im Betrieb legt der Verein den Wert laut Satzung fest.
        $parameter = app(Vereinsparameter::class);
        if ($parameter->wert('mitgliedschaft.kuendigungsfrist_monate', now()->toDateString()) !== 0) {
            $parameter->festlegen('mitgliedschaft.kuendigungsfrist_monate', '2015-01-01', 0,
                grundlage: 'Demo: Satzung § 5 (erfunden)', kommentar: 'Demodaten wie Beispielverein');
        }

        $id = fn (string $name): ?int => Partner::zumStichtag(now()->toDateString())->get()->firstWhere('anzeigename', $name)?->id;
        $heute = now()->toDateString();

        if ($weber = $id('Anna Weber-Schmidt')) {
            $mg = $m->aufnehmen($weber, '2019-09-01', $mitglied, bezug: 'Aufnahmeantrag vom 28.08.2019');
            $m->artWechseln($mg, '2026-01-01', $ehren, kommentar: 'Ehrenmitglied laut Beschluss der Mitgliederversammlung');
        }
        if ($brenner = $id('Dr. Jonas Brenner')) {
            $mg = $m->aufnehmen($brenner, '2021-02-10', $mitglied);
            // Kündigung heute eingegangen: Fundus rechnet das Austrittsdatum aus Frist und Termin
            $m->kuendigen($mg, $heute, bezug: 'Brief, heute eingegangen');
        }
        if ($yildiz = $id('Mia Yıldız')) {
            $mg = $m->aufnehmen($yildiz, '2023-09-01', $mitglied);
            $m->ruhenLassen($mg, '2025-09-01', bezug: 'Auslandsjahr');
        }
        if ($krause = $id('Bäckerei Krause')) {
            $m->aufnehmen($krause, $heute, $mitglied, nurBeantragt: true, bezug: 'Aufnahmeantrag per E-Mail');
        }

        // Austritt und Jahre später Wiedereintritt: zwei Mitgliedschaften am selben Partner
        $altmann = $p->personAnlegen('2016-01-01', ['anrede' => 'Herr', 'vorname' => 'Karl', 'nachname' => 'Altmann'],
            '1958-02-14', ['strasse' => 'Seckenheimer Straße', 'hausnummer' => '40', 'plz' => '68165', 'ort' => 'Mannheim']);
        $erste = $m->aufnehmen($altmann, '2016-01-01', $mitglied);
        $m->kuendigen($erste, '2021-09-01', bezug: 'Umzug nach Hamburg');
        $m->aufnehmen($altmann, '2025-03-01', $mitglied, bezug: 'Wiedereintritt nach Rückkehr');

        $this->melden('Demo-Mitglieder angelegt (Bereich Mitglieder › Mitglieder).');
    }

    /**
     * Gremien, Ämter und eine Vorstandswahl (Vorstand & Anträge, Fachkonzept 12.1). Gewählt 2024 für
     * zwei Jahre: Weber-Schmidt (Vorsitz) ist seit März 2026 „im Amt bis zur Neuwahl“. Die Kasse
     * wurde im April 2026 neu gewählt: Brenner scheidet mit der Annahme durch Altmann aus, und für
     * Altmann steht die Checkliste nach der Wahl offen.
     */
    private function vorstand(): void
    {
        $gremien = app(Gremien::class);
        $aemter = app(Aemter::class);
        $vorstand = $gremien->anlegen(Gremienart::Vorstand, '2016-01-01', 'Vorstand', 'V');
        $mv = $gremien->anlegen(Gremienart::Mitgliederversammlung, '2016-01-01', 'Mitgliederversammlung', 'M');
        $pruefung = $gremien->anlegen(Gremienart::Kassenpruefung, '2016-01-01', 'Kassenprüfung', 'KP');
        $vorsitz = $aemter->anlegen($vorstand, '2016-01-01', 'Vorsitz', vertretungsberechtigt: true, reihenfolge: 1);
        $aemter->anlegen($vorstand, '2016-01-01', 'stellv. Vorsitz', vertretungsberechtigt: true, reihenfolge: 2);
        $kasse = $aemter->anlegen($vorstand, '2016-01-01', 'Kasse', vertretungsberechtigt: true, reihenfolge: 3);
        $aemter->anlegen($vorstand, '2016-01-01', 'Schriftführung', vertretungsberechtigt: false, reihenfolge: 4);
        $beisitz = $aemter->anlegen($vorstand, '2016-01-01', 'Beisitz', vertretungsberechtigt: false, einzeln: false, reihenfolge: 9);
        $aemter->anlegen($pruefung, '2016-01-01', 'Kassenprüfung', vertretungsberechtigt: false, einzeln: false);

        $person = fn (string $nachname): int => (int) DB::table('personenname')->where('nachname', $nachname)->value('partner_id');
        $beschluesse = app(Beschluesse::class);
        $besetzungen = app(Besetzungen::class);

        $wahl = $beschluesse->erfassen($mv, '2024-03-10', 'sitzung', 'Wahl des Vorstands',
            'Gewählt für zwei Jahre: Anna Weber-Schmidt (Vorsitz), Dr. Jonas Brenner (Kasse), Mia Yıldız (Beisitz).', '31 Ja, 0 Nein, 2 Enthaltungen', erledigt: true);
        $besetzungen->besetzen($vorsitz, $person('Weber-Schmidt'), '2024-03-10', '2026-03-10', beschlussId: $wahl);
        $besetzungen->besetzen($kasse, $person('Brenner'), '2024-03-10', '2026-03-10', beschlussId: $wahl);
        $besetzungen->besetzen($beisitz, $person('Yıldız'), '2024-03-10', '2026-03-10', beschlussId: $wahl);
        // Die Checkliste von 2024 ist längst abgearbeitet
        foreach (DB::table('amtswechsel_aufgabe')->pluck('id') as $aufgabe) {
            $besetzungen->aufgabeErledigen((int) $aufgabe, 'erledigt', '2024-04-15');
        }

        $nachwahl = $beschluesse->erfassen($mv, '2026-04-18', 'sitzung', 'Wahl: Kasse',
            'Karl Altmann wird für die Amtszeit bis 17.04.2028 in das Amt „Kasse“ gewählt.', '28 Ja, 1 Nein, 0 Enthaltungen', erledigt: true);
        $besetzungen->besetzen($kasse, $person('Altmann'), '2026-04-20', '2028-04-18', beschlussId: $nachwahl);

        $this->melden('Demo-Vorstand angelegt (Bereich Vorstand & Anträge).');
    }

    /**
     * Bankverbindungen für Lastschriften (Fachkonzept 8.2) mit bekannten Beispiel-IBANs aus
     * Dokumentationen, keine echten Konten. Bei Brenner ein Kontowechsel als Fortschreibung.
     */
    private function bankverbindungen(Bankverbindungen $bank): void
    {
        $id = fn (string $name): ?int => Partner::zumStichtag(now()->toDateString())->get()->firstWhere('anzeigename', $name)?->id;
        if ($brenner = $id('Dr. Jonas Brenner')) {
            $konto = $bank->anlegen($brenner, '2021-02-10', 'Jonas Brenner', 'DE89370400440532013000', kommentar: 'Demo: Aufnahmeantrag');
            $bank->aendern($konto, '2024-04-01', ['iban' => 'DE02120300000000202051', 'bic' => 'BYLADEM1001'], kommentar: 'Demo: Kontowechsel laut Schreiben');
        }
        if ($altmann = $id('Karl Altmann')) {
            $bank->anlegen($altmann, '2025-03-01', 'Karl Altmann', 'DE02500105170137075030', kommentar: 'Demo: Wiedereintritt');
        }
        $this->melden('Demo-Bankverbindungen angelegt (Partneransicht, nur mit „Bankdaten sehen“, z. B. als kasse).');
    }

    /** SEPA-Mandate (Fachkonzept 8.2) zu den Demo-Bankverbindungen: eines übernommen, eines gesperrt. */
    private function mandate(Mandate $mandate): void
    {
        $konto = fn (string $iban): ?\stdClass => DB::table('bankverbindung_zustand as z')->join('bankverbindung as b', 'b.id', '=', 'z.bankverbindung_id')
            ->where('z.iban_suchwert', Iban::suchwert($iban))->select('b.id', 'b.partner_id')->first();
        // Übernommenes Mandat mit Referenz aus dem Altsystem; der Kontowechsel 2024 ändert sie nicht
        if ($b = $konto('DE89370400440532013000')) {
            $mandate->erteilen((int) $b->partner_id, (int) $b->id, '2021-02-10', 'Aufnahmeantrag Fassung 01/2020 (Demo)', referenz: 'ALT-0042',
                uebernahmeGenutzt: true, uebernahmeLetzteNutzung: '2025-12-01', kommentar: 'Demo: Übernahme aus dem Altsystem');
        }
        if ($b = $konto('DE02500105170137075030')) {
            $id = $mandate->erteilen((int) $b->partner_id, (int) $b->id, '2025-03-01', 'Beitrittserklärung Fassung 03/2024 (Demo)');
            $mandate->sperren($id, '2026-10-01', 'Rücklastschrift: Konto erloschen (Demo)');
        }
        $this->melden('Demo-SEPA-Mandate angelegt (Partneransicht von Brenner und Altmann, nur mit „Bankdaten sehen“).');
    }

    /**
     * Entscheidungsdatenbank (12.4): eine Fahrtkostenregelung mit Dauerwirkung, die 2027 durch einen
     * neuen Beschluss geändert wird (Beschlusskette), und eine Förderung, deren Umsetzung noch offen ist.
     */
    private function entscheidungen(): void
    {
        $vorstand = (int) DB::table('gremium')->where('art', 'vorstand')->value('id');
        $b = app(Beschluesse::class);
        $alt = $b->erfassen($vorstand, '2026-01-20', 'sitzung', 'Fahrtkosten für Vereinsfahrten',
            'Fahrten im Auftrag des Vereins werden mit 0,30 € je km erstattet.', '4 Ja, 0 Nein, 0 Enthaltungen',
            dauerwirkung: true, regelungAb: '2026-02-01', schlagworte: ['Erstattung', 'Fahrtkosten']);
        $b->erfassen($vorstand, '2026-10-05', 'sitzung', 'Förderung Schulgarten Grundschule am Park',
            'Der Vorstand bewilligt 1.500 € für Hochbeete im Schulgarten.', '5 Ja, 0 Nein, 1 Enthaltung',
            betrag: '1500.00', haushaltsposten: 'Projektförderung', schlagworte: ['Projektförderung', 'Schule']);
        $b->erfassen($vorstand, '2026-11-10', 'umlauf', 'Fahrtkosten ab 2027',
            'Ab 01.01.2027 werden Fahrten im Auftrag des Vereins mit 0,35 € je km erstattet.', '5 Ja, 0 Nein, 0 Enthaltungen',
            dauerwirkung: true, regelungAb: '2027-01-01', schlagworte: ['Erstattung', 'Fahrtkosten'],
            verweise: [['bezug_id' => $alt, 'art' => 'aendert']]);

        $this->melden('Demo-Beschlüsse angelegt (Vorstand & Anträge › Beschlüsse).');
    }

    /**
     * Drei Förderanträge (Fachkonzept 13): die Grundschule mit offener Rückfrage in der Beratung, eine
     * Elterninitiative (Nichtmitglied) frisch eingegangen und ein bewilligter Antrag mit Beschluss, dazu das
     * Konto der Schule für die Auszahlung.
     */
    private function antraege(): void
    {
        $antraege = app(Antraege::class);
        $arten = app(Antragsarten::class);
        $schule = (int) DB::table('organisationsname')->where('name', 'Grundschule am Park')->value('partner_id');
        $vorstand = (int) DB::table('gremium')->where('art', 'vorstand')->value('id');
        $weber = DB::table('personenname')->where('nachname', 'Weber')->value('partner_id');

        $leseecke = $antraege->erfassen($schule, $arten->id('projektfoerderung'), '2026-10-12', 'koerperschaft', 'Leseecke in der Bücherei',
            'Sitzsäcke, Regal und Teppich für eine Leseecke in der Schulbücherei.', '850.00', 'Klassen 1 bis 4',
            '2026-11-01', '2026-12-18', "Sitzsäcke 6 × 60 € = 360 €\nRegal 290 €\nTeppich 200 €", $weber === null ? null : (int) $weber);
        $antraege->statusWechseln($leseecke, Antragsstatus::InVorpruefung);
        $antraege->statusWechseln($leseecke, Antragsstatus::InBeratung, 'Empfänger und Zweck zulässig');
        $antraege->notiz($leseecke, 'Die Bücherei hat schon Regale. Fragen, ob das Regal wirklich nötig ist.');
        $antraege->rueckfrageStellen($leseecke, 'Wird das Regal zusätzlich gebraucht, oder ersetzt es ein vorhandenes?', '2026-11-04');

        $initiative = app(Partnerverwaltung::class)->personAnlegen('2026-11-05', ['vorname' => 'Lea', 'nachname' => 'Sommer'],
            email: 'lea.sommer@example.org', kommentar: 'Antragstellerin');
        $antraege->erfassen($initiative, $arten->id('kleinfoerderung'), '2026-11-05', 'einzelperson_gruppe', 'Zutaten für den Backtag',
            'Die Elterninitiative backt mit der 3b Plätzchen für den Adventsbasar.', '120.00', 'Klasse 3b');

        $zirkus = $antraege->erfassen($schule, $arten->id('projektfoerderung'), '2026-09-01', 'koerperschaft', 'Zirkusprojektwoche',
            'Zuschuss zum Honorar des Zirkuspädagogen für die Projektwoche.', '1500.00', 'alle Klassen', '2026-10-05', '2026-10-09');
        $antraege->statusWechseln($zirkus, Antragsstatus::InVorpruefung);
        $antraege->statusWechseln($zirkus, Antragsstatus::InBeratung);
        $antraege->entscheiden($zirkus, 'teilbewilligt', $vorstand, '2026-09-15', 'sitzung', '1200.00',
            'Hinweis auf die Förderung im Elternbrief', '2026-12-31', abstimmungsergebnis: '5 Ja, 0 Nein, 0 Enthaltungen');
        $antraege->statusWechseln($zirkus, Antragsstatus::ZusageVersandt);
        // Konto des Schulträgers für die Auszahlung per Überweisungsdatei (13.7, A9); Beispiel-IBAN aus Dokumentationen
        app(Bankverbindungen::class)->anlegen($schule, '2026-09-01', 'Schulträger Grundschule am Park', 'DE75512108001245126199', kommentar: 'Demo: Konto für Förder-Auszahlungen');

        $this->melden('Demo-Anträge angelegt (Vorstand & Anträge › Anträge).');
    }

    public static function email(string $kurzname): string
    {
        return $kurzname.'@'.DemoAnmeldung::DOMAIN;
    }

    /** Kurzname = Teil der Adresse vor dem @ = Kennwort */
    private static function kurzname(User $user): string
    {
        return strstr($user->email, '@', true) ?: $user->email;
    }

    /** Konto mit eigener Person: Jedes Konto gehört zu einer Person (18.11.2026) */
    private function konto(string $name, string $kurzname): User
    {
        return DB::transaction(function () use ($name, $kurzname): User {
            // Vorgang vor dem ersten Schreiben: auch das Konto selbst gehört dazu (Kontextpflicht, E-07)
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Konsole, 'Demo: Konto anlegen');
            $user = User::create(['name' => $name, 'email' => self::email($kurzname), 'password' => $kurzname]);
            $partnerId = app(Partnerverwaltung::class)->personAnlegen('2026-03-15', Benutzerkonten::namensteile($name),
                email: self::email($kurzname), quelle: Quelle::Konsole, kommentar: 'Demo-Konto');
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Konsole, 'Demo: Konto einer Person zuordnen');
            DB::insert("insert into benutzer_partner (user_id, partner_id, gueltig) values (?, ?, daterange('2026-03-15', null))", [$user->id, $partnerId]);

            return $user;
        });
    }

    private function kennwortSetzen(User $user): void
    {
        DB::transaction(function () use ($user): void {
            Kontext::vorgang(
                Aenderungsart::Ersterfassung, Quelle::Konsole, 'Demo: Kennwort setzen',
            );
            $user->password = self::kurzname($user);
            $user->save();
        });
    }

    private function melden(string $text): void
    {
        $this->command?->info($text);
    }
}
