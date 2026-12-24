<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\Mitglieder\Partnerliste;
use App\Filament\Seiten\PostUndDokumente\Briefstapelliste;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Briefstapel;
use App\Kommunikation\Kommunikationsvorgaben;
use App\Kommunikation\PersoenlicheNachrichten;
use App\Kommunikation\Vorlagen;
use App\Partner\Partnerverwaltung;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Persönliche Mail oder persönlicher Brief aus der Partneransicht (Fachkonzept 11.3, 20.11.2026). Daten erfunden. */
final class PersoenlicheNachrichtenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private PersoenlicheNachrichten $dienst;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo('2026-05-04 10:00');
        $this->dienst = app(PersoenlicheNachrichten::class);
        $user = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($user, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($user);
    }

    private function vorlagen(): void
    {
        $v = app(Vorlagen::class);
        foreach (['email', 'brief'] as $kanal) {
            $v->anlegen('persoenlich', $kanal, '2026-01-01', 'Persönlich', '{{betreff}}', "{{briefanrede}},\n\n{{nachrichtentext}}\n\nViele Grüße");
        }
    }

    private function person(?string $email = 'eva@example.org'): int
    {
        return app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Eva', 'nachname' => 'Beispiel'],
            anschrift: ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim'], email: $email);
    }

    #[Test]
    public function mail_mit_freiem_text_in_der_vorlage_des_vereins(): void
    {
        $this->vorlagen();
        $id = $this->dienst->senden($this->person(), 'email', 'Ihr Helferdienst', "{{briefanrede}},\n\ndanke für Ihre Hilfe.\n\nBis bald!");

        $n = DB::table('nachricht')->where('id', $id)->first();
        $this->assertInstanceOf(\stdClass::class, $n);
        $this->assertSame(['persoenlich', 'email', 'eva@example.org', 'Ihr Helferdienst'], [$n->zweck, $n->kanal, $n->ziel, $n->betreff]);
        $this->assertStringContainsString("Sehr geehrte Frau Beispiel,\n\ndanke für Ihre Hilfe.", $n->inhalt_text);
        $this->assertNull($n->aussendung_id);
    }

    #[Test]
    public function nachricht_und_wiedervorlage_an_markierte_aus_der_partnerliste(): void
    {
        $this->vorlagen();
        $mitMail = $this->person();
        $ohneWeg = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Otto', 'nachname' => 'Ohneweg']);
        $vorlage = (int) DB::table('vorlage')->where('zweck', 'persoenlich')->where('kanal', 'email')->value('id');
        Filament::setCurrentPanel('verwaltung');

        // Testmail an mich mit den Werten der ersten markierten Person; erzeugt nichts
        Livewire::test(Partnerliste::class)->selectTableRecords([$mitMail])
            ->callAction(TestAction::make('nachrichtAnMarkierte')->table()->bulk()->arguments(['testmail' => true]), ['vorlage' => $vorlage, 'betreff' => 'Probe', 'text' => 'Probe'])
            ->assertNotified('Testmail');
        $this->assertSame(0, DB::table('nachricht')->count());

        // Je Person nach Kanalwahl; wer nicht erreichbar ist, wird mit Grund übersprungen
        Livewire::test(Partnerliste::class)->selectTableRecords([$mitMail, $ohneWeg])
            ->callAction(TestAction::make('nachrichtAnMarkierte')->table()->bulk(), ['vorlage' => $vorlage, 'betreff' => 'Klassenvertretung', 'text' => "{{briefanrede}},\n\nbitte vormerken."])
            ->assertHasNoFormErrors()
            ->assertNotified('1 Nachricht erstellt');
        $n = DB::table('nachricht')->where('partner_id', $mitMail)->first();
        $this->assertInstanceOf(\stdClass::class, $n);
        $this->assertSame(['email', 'Klassenvertretung'], [$n->kanal, $n->betreff]);
        $this->assertSame(0, DB::table('nachricht')->where('partner_id', $ohneWeg)->count());
        $this->assertSame(1, DB::table('nachricht_ausgang')->where('nachricht_id', $n->id)->count(), 'wartet im Ausgang');

        Livewire::test(Partnerliste::class)->selectTableRecords([$mitMail, $ohneWeg])
            ->callAction(TestAction::make('wiedervorlageMarkierte')->table()->bulk(), ['titel' => 'Nachfassen', 'datum' => '2026-05-11', 'zustaendig' => 'u:'.auth()->id()])
            ->assertNotified('2 Wiedervorlagen angelegt');
        $this->assertEqualsCanonicalizing([$mitMail, $ohneWeg], DB::table('wiedervorlage')->where('titel', 'Nachfassen')->pluck('partner_id')->map(fn ($id): int => (int) $id)->all());
    }

    #[Test]
    public function die_kasse_schreibt_und_druckt_datenschutz_nicht(): void
    {
        $this->vorlagen();
        $partner = $this->person();
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse, '2020-01-01');
        $this->actingAs($kasse);
        $id = $this->dienst->senden($partner, 'brief', 'Ihr Beitrag', 'bitte melden Sie sich.');
        app(Ausgang::class)->freigeben($kasse->id, [$id]);
        $zweiter = $this->dienst->senden($partner, 'brief', 'Noch einer', 'zweiter Brief.');
        app(Ausgang::class)->freigeben($kasse->id, [$zweiter]);
        // Ein einzelner Brief lässt sich ansehen und gleich drucken, der andere wartet weiter
        Filament::setCurrentPanel('verwaltung');
        Livewire::test(Briefstapelliste::class)->assertOk()->assertSee('Ihr Beitrag')
            ->callAction(TestAction::make('ansehen')->table('b'.$id));
        Livewire::test(Briefstapelliste::class)->callAction(TestAction::make('drucken')->table('b'.$id));
        $this->assertSame([$zweiter], array_map(fn (\stdClass $b): int => (int) $b->id, app(Briefstapel::class)->wartend()));

        $pruefung = $this->mitZweitemFaktor($this->konto('Datenschutz'));
        $this->aktiveRolle($pruefung, Rolle::Datenschutz, '2020-01-01');
        $this->actingAs($pruefung);
        $this->expectExceptionMessage('Nachrichten an einzelne Personen schreiben');
        $this->dienst->senden($partner, 'email', 'Nein', 'Text');
    }

    #[Test]
    public function brief_kommt_zu_den_einzelbriefen_auch_wenn_die_person_mails_bekommt(): void
    {
        $this->vorlagen();
        $partner = $this->person();
        $id = $this->dienst->senden($partner, 'brief', 'Urkunde', 'anbei Ihre Urkunde.');

        $this->assertSame('brief', DB::table('nachricht')->where('id', $id)->value('kanal'));
        // Erst im Ausgang (21.11.2026), nach der Freigabe bei den Einzelbriefen
        $this->assertArrayNotHasKey('einzel', app(Briefstapel::class)->offeneQuellen());
        app(Ausgang::class)->freigeben((int) auth()->id(), [$id]);
        $this->assertSame(1, app(Briefstapel::class)->offeneQuellen()['einzel']['briefe']);
        $this->assertStringStartsWith('%PDF-', $this->dienst->briefVorschau($partner, 'Urkunde', 'anbei Ihre Urkunde.'));
    }

    #[Test]
    public function ohne_adresse_oder_vorlage_gibt_es_einen_hinweis_statt_eines_anderen_kanals(): void
    {
        $partner = $this->person(email: null);
        try {
            $this->dienst->senden($partner, 'email', 'Test', 'Text');
            $this->fail('Ohne Vorlage hätte es abgelehnt werden müssen.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Mustertexte', $e->getMessage());
        }

        $this->vorlagen();
        $this->assertSame('keine zustellbare E-Mail-Adresse', $this->dienst->weg($partner, 'email')->ausgeschlossen);
        $this->expectException(\DomainException::class);
        $this->dienst->senden($partner, 'email', 'Test', 'Text');
    }

    #[Test]
    public function die_vorgabe_bestimmt_nur_die_adresse_nicht_den_kanal(): void
    {
        $this->vorlagen();
        $partner = $this->person();
        app(Kommunikationsvorgaben::class)->setzen($partner, 'alle', '2026-01-01', 'brief', null, null, Folgezustaende::Erhalten);

        $this->assertSame('email', $this->dienst->weg($partner, 'email')->kanal);
        $this->assertSame('brief', $this->dienst->weg($partner, 'brief')->kanal);
    }

    #[Test]
    public function knoepfe_mail_und_brief_in_der_partneransicht(): void
    {
        $this->vorlagen();
        $partner = $this->person();
        Filament::setCurrentPanel('verwaltung');

        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->mountAction('mailSchreiben')
            // Ausgangstext: Vorlage „Persönliche Nachricht“ mit leerem Betreff und Anrede/Gruß im Text
            ->assertSchemaStateSet(['vorlage' => $this->dienst->vorlage('email'), 'betreff' => '', 'text' => "{{briefanrede}},\n\n\n\nViele Grüße"])
            ->setActionData(['betreff' => 'Hallo', 'text' => "{{briefanrede}},\n\nkurze Frage."])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->callAction('briefSchreiben', data: ['betreff' => 'Hallo', 'text' => 'kurze Frage.'], arguments: ['vorschau' => true])
            ->assertActionMounted(['briefSchreiben', 'pdfAnsicht']);

        // Die Mail hat jetzt auch eine Vorschau (27.11.2026), über dem offenen Dialog
        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->callAction('mailSchreiben', data: ['betreff' => 'Hallo', 'text' => "{{briefanrede}},\n\nkurze Frage."], arguments: ['vorschau' => true])
            ->assertActionMounted(['mailSchreiben', 'mailAnsicht']);

        $this->assertSame(1, DB::table('nachricht')->where(['partner_id' => $partner, 'zweck' => 'persoenlich'])->count(), 'die Vorschau erzeugt nichts');
    }

    #[Test]
    public function vorlage_waehlen_fuellt_den_text_und_die_nachricht_traegt_ihren_zweck(): void
    {
        $this->vorlagen();
        $kuendigung = app(Vorlagen::class)->anlegen('kuendigungsbestaetigung', 'email', '2026-01-01', 'Kündigungsbestätigung',
            'Bestätigung Ihrer Kündigung', "{{briefanrede}},\n\nIhre Mitgliedschaft endet mit Ablauf des {{mitglied_bis}}.");
        // Auch Anlassvorlagen sind wählbar (27.11.2026), ihre Anlasswerte werden zur Lücke
        app(Vorlagen::class)->anlegen('mahnung', 'email', '2026-01-01', 'Mahnung', '{{mahnstufe}}', '{{forderungen}}');
        $this->assertSame(['Persönlich', 'Kündigungsbestätigung', 'Mahnung'], array_values($this->dienst->auswahl('email')));

        $partner = $this->person();
        Filament::setCurrentPanel('verwaltung');
        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->mountAction('mailSchreiben')
            ->fillForm(['vorlage' => $kuendigung])
            ->assertSchemaStateSet(['betreff' => 'Bestätigung Ihrer Kündigung', 'text' => "{{briefanrede}},\n\nIhre Mitgliedschaft endet mit Ablauf des {{mitglied_bis}}."])
            ->setActionData(['text' => "{{briefanrede}},\n\nschade! Mitglied bis {{mitglied_bis}}."])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $n = DB::table('nachricht')->where('partner_id', $partner)->first();
        $this->assertInstanceOf(\stdClass::class, $n);
        $this->assertSame('kuendigungsbestaetigung', $n->zweck);
        $this->assertSame($kuendigung, (int) DB::table('vorlage_fassung')->where('id', $n->vorlage_fassung_id)->value('vorlage_id'));
        $this->assertStringContainsString("Sehr geehrte Frau Beispiel,\n\nschade! Mitglied bis .", $n->inhalt_text, 'ohne Austritt bleibt {{mitglied_bis}} leer');
    }

    #[Test]
    public function platzhalter_aus_anderen_bereichen_lehnt_die_einzelnachricht_ab(): void
    {
        $this->vorlagen();
        $this->expectExceptionMessage('Unbekannte Platzhalter: {{betrag}}');
        $this->dienst->senden($this->person(), 'email', 'Beitrag', 'Ihr Beitrag: {{betrag}}');
    }

    #[Test]
    public function anlassvorlage_bringt_luecken_und_sendet_erst_ausgefuellt(): void
    {
        $this->vorlagen();
        // Wie die Mitteilung zur Zusammenführung: Anlasswerte, eine Bedingung darauf und eine allgemeine Bedingung
        $id = app(Vorlagen::class)->anlegen('zusammenfuehrung_mitteilung', 'email', '2026-01-01', 'Zusammenführung', 'Ihre Daten',
            "{{briefanrede}},\n\n{{#wenn bisherige_nummer}}Ihre alte Nummer {{bisherige_nummer}} entfällt.{{#sonst}}Nichts ändert sich.{{/wenn}}\n\n{{#wenn brief}}Per Post.{{#sonst}}Per Mail.{{/wenn}}");
        $entwurf = $this->dienst->entwurf($id);
        $this->assertSame("{{briefanrede}},\n\nIhre alte Nummer ‹bisherige_nummer› entfällt.\n\n{{#wenn brief}}Per Post.{{#sonst}}Per Mail.{{/wenn}}", $entwurf['text']);

        $partner = $this->person();
        // Die Vorschau zeigt die Lücke, erst das Erstellen verlangt sie ausgefüllt
        $this->assertStringContainsString('‹bisherige_nummer›', $this->dienst->mailVorschau($partner, $entwurf['betreff'], $entwurf['text'], $id)['text']);
        try {
            $this->dienst->senden($partner, 'email', $entwurf['betreff'], $entwurf['text'], $id);
            $this->fail('Mit offener Lücke darf nichts hinausgehen');
        } catch (\DomainException $e) {
            $this->assertSame('Bitte erst die Lücken im Text ausfüllen: ‹bisherige_nummer›.', $e->getMessage());
        }

        $nachricht = $this->dienst->senden($partner, 'email', $entwurf['betreff'], str_replace('‹bisherige_nummer›', '1042', $entwurf['text']), $id);
        $n = DB::table('nachricht')->where('id', $nachricht)->first();
        $this->assertInstanceOf(\stdClass::class, $n);
        $this->assertSame('zusammenfuehrung_mitteilung', $n->zweck);
        $this->assertStringContainsString("Ihre alte Nummer 1042 entfällt.\n\nPer Mail.", $n->inhalt_text);
    }
}
