<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Datenschutz\Verarbeitungssperren;
use App\Kommunikation\Einwilligungen;
use App\Kommunikation\Kanalwahl;
use App\Kommunikation\Kommunikationsvorgaben;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Anschriftenart;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Kanalwahl nach Fachkonzept 5.6 und den Beispielen aus 11.4. Alle Daten sind erfunden. */
final class KanalwahlTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Partnerverwaltung $partner;

    private Kanalwahl $wahl;

    private Kommunikationsvorgaben $vorgaben;

    private Einwilligungen $einwilligungen;

    protected function setUp(): void
    {
        parent::setUp();
        // Feste Uhr: Die Testdaten gelten ab November 2026; ohne sie bräuchten sie ab Dezember eine Begründung (Fachkonzept 3.8).
        $this->travelTo('2026-11-20 10:00');
        $this->partner = app(Partnerverwaltung::class);
        $this->wahl = app(Kanalwahl::class);
        $this->vorgaben = app(Kommunikationsvorgaben::class);
        $this->einwilligungen = app(Einwilligungen::class);
    }

    /** @param  array{ort: string, plz?: string, strasse?: string}|null  $anschrift */
    private function person(?string $email, ?array $anschrift = ['strasse' => 'Testweg', 'plz' => '68159', 'ort' => 'Mannheim'], bool $mitglied = true): int
    {
        $id = $this->partner->personAnlegen('2020-01-01', ['vorname' => 'Kim', 'nachname' => 'Kanaltest'], anschrift: $anschrift, email: $email);
        if ($mitglied) {
            $art = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Kanaltest-Art '.$id, true, true);
            app(Mitgliederverwaltung::class)->aufnehmen($id, '2020-01-01', $art);
        }

        return $id;
    }

    #[Test]
    public function beispiele_aus_dem_fachkonzept(): void
    {
        // Mitglied mit E-Mail, keine Vorgabe: alles per E-Mail
        $mitEmail = $this->person('kim@example.org');
        $weg = $this->wahl->fuer($mitEmail, 'beitragsinformation', '2027-01-15');
        $this->assertSame(['email', 'kim@example.org', false], [$weg->kanal, $weg->email, $weg->klaerung]);
        $this->assertSame(['Standardkanal: E-Mail'], $weg->begruendung);
        $this->assertSame('email', $this->wahl->fuer($mitEmail, 'rundbrief', '2027-01-15')->kanal, 'Rundbrief an Mitglieder ohne Einwilligung');

        // Mitglied ohne E-Mail mit allgemeiner Vorgabe „Brief“: Rechnung und MV per Brief, Rundbrief gar nicht
        $ohneEmail = $this->person(null);
        $this->vorgaben->setzen($ohneEmail, 'alle', '2020-01-01', 'brief');
        $weg = $this->wahl->fuer($ohneEmail, 'einladung_mv', '2027-01-15');
        $this->assertSame(['brief', 'Testweg, 68159 Mannheim', false], [$weg->kanal, $weg->anschrift, $weg->klaerung]);
        $this->assertSame(['Allgemeine Vorgabe: Brief'], $weg->begruendung);
        $weg = $this->wahl->fuer($ohneEmail, 'rundbrief', '2027-01-15');
        $this->assertNull($weg->kanal);
        $this->assertSame('nicht zustellbar', $weg->ausgeschlossen);

        // Firma: Rechnungen per Brief an die Rechnungsanschrift, alles andere per E-Mail
        $firma = $this->partner->organisationAnlegen('2020-01-01', ['name' => 'Kanaltest GmbH'], ['ort' => 'Mannheim', 'plz' => '68161', 'strasse' => 'Hauptsitz'], 'info@example.org');
        $rechnung = $this->partner->anschriftHinzufuegen($firma, Anschriftenart::Rechnungsanschrift, '2020-01-01', ['strasse' => 'Buchhaltung', 'plz' => '68163', 'ort' => 'Mannheim']);
        $this->vorgaben->setzen($firma, 'beitragsinformation', '2020-01-01', 'brief', anschriftId: $rechnung);
        $weg = $this->wahl->fuer($firma, 'beitragsinformation', '2026-12-01');
        $this->assertSame(['brief', $rechnung, 'Buchhaltung, 68163 Mannheim'], [$weg->kanal, $weg->anschriftId, $weg->anschrift]);
        $this->assertSame('email', $this->wahl->fuer($firma, 'einladung_mv', '2026-12-01')->kanal);

        // „Ab 01.01.2027 möchte Firma X Rechnungen nur noch per E-Mail“: die Vorgabe ist zeitabhängig
        $this->vorgaben->beenden($firma, 'beitragsinformation', '2027-01-01');
        $this->assertSame('email', $this->wahl->fuer($firma, 'beitragsinformation', '2027-01-15')->kanal);
        $this->assertSame('brief', $this->wahl->fuer($firma, 'beitragsinformation', '2026-12-31')->kanal);
    }

    #[Test]
    public function unzustellbare_email_faellt_auf_brief_zurueck(): void
    {
        $id = $this->person('alt@example.org');
        $email = (int) DB::table('email_adresse')->where('partner_id', $id)->value('id');
        $this->partner->fortschreiben(Merkmalsgruppe::Email, $email, '2026-11-01', ['unzustellbar_seit' => '2026-11-01']);

        $weg = $this->wahl->fuer($id, 'vorabankuendigung', '2026-11-20');
        $this->assertSame(['brief', true], [$weg->kanal, $weg->klaerung]);
        $this->assertSame(['Standardkanal: E-Mail', 'keine zustellbare E-Mail-Adresse', 'Rückfall auf Brief'], $weg->begruendung);

        // Rundbrief nur per E-Mail: kein Versand, aber zur Klärung markiert
        $weg = $this->wahl->fuer($id, 'rundbrief', '2026-11-20');
        $this->assertSame([null, true], [$weg->kanal, $weg->klaerung]);

        // Vor der Unzustellbarkeit ging die E-Mail noch
        $this->assertSame('email', $this->wahl->fuer($id, 'vorabankuendigung', '2026-10-31')->kanal);
    }

    #[Test]
    public function einwilligung_mit_double_opt_in(): void
    {
        $mitglied = $this->person('m@example.org');
        $interessent = $this->person('i@example.org', mitglied: false);

        // Spendenaufruf braucht immer eine Einwilligung, Rundbrief nur bei Nichtmitgliedern
        $this->assertSame('keine Einwilligung (Werbung und Spendenaufrufe)', $this->wahl->fuer($mitglied, 'spendenaufruf', '2027-01-15')->ausgeschlossen);
        $this->assertNull($this->wahl->fuer($interessent, 'rundbrief', '2027-01-15')->kanal);
        $this->assertSame('email', $this->wahl->fuer($interessent, 'einladung_mv', '2027-01-15')->kanal, 'Pflichtkommunikation braucht keine');

        // Häkchen im Formular reicht nicht: erst die Bestätigung macht die Werbe-Einwilligung wirksam (11.2)
        $this->einwilligungen->erteilen($mitglied, 'werbung', '2027-01-10', 'formular', 'Ich möchte Spendenaufrufe per E-Mail erhalten.');
        $this->assertNull($this->wahl->fuer($mitglied, 'spendenaufruf', '2027-01-15')->kanal);
        $this->einwilligungen->bestaetigen($mitglied, 'werbung', '2027-01-12');
        $this->assertSame('email', $this->wahl->fuer($mitglied, 'spendenaufruf', '2027-01-15')->kanal);
        $this->assertNull($this->wahl->fuer($mitglied, 'spendenaufruf', '2027-01-11')->kanal);

        // Widerruf ab einem Tag; die erteilte Einwilligung bleibt als Nachweis in der Geschichte
        $this->einwilligungen->widerrufen($mitglied, 'werbung', '2027-03-01', 'email');
        $this->assertNull($this->wahl->fuer($mitglied, 'spendenaufruf', '2027-03-01')->kanal);
        $this->assertSame(2, DB::table('einwilligung')->where('partner_id', $mitglied)->count());

        $stand = array_column($this->einwilligungen->fuerPartner($mitglied, '2027-02-01'), null, 'schluessel');
        $this->assertTrue($stand['werbung']->wirksam);
        $this->assertNull($stand['fotos']->erteilt);

        // Bestätigung gleich beim Erteilen (z. B. Anmeldung über das Portal mit bestätigter Adresse)
        $this->einwilligungen->erteilen($interessent, 'vereinsinformation', '2027-01-01', 'portal', 'Rundbrief erwünscht', bestaetigtAm: '2027-01-01');
        $this->assertSame('email', $this->wahl->fuer($interessent, 'rundbrief', '2027-01-15')->kanal);

        // Ohne Double-Opt-in (Fotos) gilt die Einwilligung sofort
        $this->einwilligungen->erteilen($interessent, 'fotos', '2027-01-01', 'schriftlich', 'Fotos dürfen veröffentlicht werden.');
        $this->assertTrue($this->einwilligungen->liegtVor($interessent, 'fotos', '2027-01-01'));
    }

    #[Test]
    public function verstorbene_und_portal(): void
    {
        $id = $this->person('v@example.org');
        $konto = $this->konto('Kanaltest')->id;
        DB::transaction(function () use ($konto, $id): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung);
            DB::table('benutzer_partner')->insert(['user_id' => $konto, 'partner_id' => $id, 'gueltig' => '[2026-01-01,)']);
        });
        $this->vorgaben->setzen($id, 'zuwendungsbestaetigung', '2026-01-01', 'portal');
        $this->assertSame('portal', $this->wahl->fuer($id, 'zuwendungsbestaetigung', '2026-06-01')->kanal);
        $this->assertSame(['Vorgabe für „Zuwendungsbestätigung“: Portal'], $this->wahl->fuer($id, 'zuwendungsbestaetigung', '2026-06-01')->begruendung);

        $this->partner->fortschreiben(Merkmalsgruppe::Personendaten, $id, '2026-07-01', ['sterbedatum' => '2026-07-01']);
        $weg = $this->wahl->fuer($id, 'einladung_mv', '2026-08-01');
        $this->assertSame([null, 'verstorben'], [$weg->kanal, $weg->ausgeschlossen]);
    }

    #[Test]
    public function viele_auf_einmal_ergibt_dasselbe_wie_einzeln(): void
    {
        // fuerViele() lädt die Daten aller Partner gemeinsam (Messung 1.12.2026); die Regeln sind dieselben wie bei fuer()
        $ids = [$this->person('kim@example.org'), $this->person(null), $this->person('i@example.org', mitglied: false), $this->person(null, null)];
        $this->vorgaben->setzen($ids[1], 'alle', '2020-01-01', 'brief');

        $firma = $this->partner->organisationAnlegen('2020-01-01', ['name' => 'Vieltest GmbH'], ['ort' => 'Mannheim', 'plz' => '68161', 'strasse' => 'Hauptsitz'], 'info@example.org');
        $rechnung = $this->partner->anschriftHinzufuegen($firma, Anschriftenart::Rechnungsanschrift, '2020-01-01', ['strasse' => 'Buchhaltung', 'plz' => '68163', 'ort' => 'Mannheim']);
        $this->vorgaben->setzen($firma, 'beitragsinformation', '2020-01-01', 'brief', anschriftId: $rechnung);
        $ids[] = $firma;

        $unzustellbar = $this->person('alt@example.org');
        $neu = $this->partner->emailHinzufuegen($unzustellbar, '2020-01-01', 'neu@example.org');
        $this->vorgaben->setzen($unzustellbar, 'alle', '2020-01-01', 'email', emailAdresseId: $neu);
        $alt = (int) DB::table('email_adresse')->where('partner_id', $unzustellbar)->where('id', '<>', $neu)->value('id');
        $this->partner->fortschreiben(Merkmalsgruppe::Email, $alt, '2026-11-01', ['unzustellbar_seit' => '2026-11-01']);
        $ids[] = $unzustellbar;

        $werbung = $this->person('w@example.org');
        $this->einwilligungen->erteilen($werbung, 'werbung', '2027-01-10', 'formular', 'Spendenaufrufe per E-Mail', bestaetigtAm: '2027-01-12');
        $this->einwilligungen->widerrufen($werbung, 'werbung', '2027-03-01', 'email');
        $ids[] = $werbung;

        $verstorben = $this->person('v@example.org');
        $this->partner->fortschreiben(Merkmalsgruppe::Personendaten, $verstorben, '2027-02-01', ['sterbedatum' => '2027-02-01']);
        $ids[] = $verstorben;

        $gesperrt = $this->person('g@example.org');
        app(Verarbeitungssperren::class)->sperren($gesperrt, '2027-01-01', 'kommunikation', 'widerspruch');
        $ids[] = $gesperrt;

        foreach (['2026-12-01', '2027-01-15', '2027-02-15', '2027-03-15'] as $tag) {
            foreach (array_keys($this->vorgaben->zwecke()) as $zweck) {
                $viele = app(Kanalwahl::class)->fuerViele($ids, $zweck, $tag);
                foreach ($ids as $id) {
                    $this->assertEquals(app(Kanalwahl::class)->fuer($id, $zweck, $tag), $viele[$id], "Partner {$id}, {$zweck}, {$tag}");
                }
            }
        }
        // Nach vorladen() fragt fuer() für diese Partner nicht mehr die Datenbank
        $wahl = app(Kanalwahl::class);
        $wahl->fuerViele($ids, 'einladung_mv', '2027-01-15');
        DB::enableQueryLog();
        DB::flushQueryLog();
        foreach ($ids as $id) {
            $wahl->fuer($id, 'einladung_mv', '2027-01-15');
        }
        $this->assertSame([], DB::getQueryLog());
    }

    #[Test]
    public function die_datenbank_prueft_kanal_und_adresse(): void
    {
        $id = $this->person('a@example.org');
        $fremd = $this->person('b@example.org');
        $fremdeAnschrift = (int) DB::table('anschrift')->where('partner_id', $fremd)->value('id');

        // Unzulässiger Kanal: freundliche Meldung im Dienst …
        try {
            $this->vorgaben->setzen($id, 'rundbrief', '2026-01-01', 'brief');
            $this->fail('Brief für den Rundbrief hätte abgelehnt werden müssen');
        } catch (\DomainException $e) {
            $this->assertSame('Für diesen Zweck ist nur E-Mail zulässig.', $e->getMessage());
        }

        // … und die Datenbank hält auch ohne den Dienst
        DB::transaction(function () use ($id, $fremdeAnschrift): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung);
            foreach ([
                ['rundbrief', 'brief', null],
                ['alle', 'brief', $fremdeAnschrift],
            ] as [$zweck, $kanal, $anschrift]) {
                try {
                    DB::transaction(fn () => DB::table('kommunikationsvorgabe')->insert([
                        'partner_id' => $id, 'kommunikationszweck' => $zweck, 'kanal' => $kanal, 'anschrift_id' => $anschrift, 'gueltig' => '[2026-01-01,)',
                    ]));
                    $this->fail("{$zweck}/{$kanal} hätte scheitern müssen");
                } catch (QueryException $e) {
                    $this->assertSame('23514', $e->getCode());
                }
            }
        });
    }
}
