<?php

declare(strict_types=1);

namespace Tests\Feature\Postfach;

use App\Dokumente\Dokumente;
use App\Filament\Querverweise;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Filament\Seiten\PostUndDokumente\Maileingang;
use App\Kommunikation\Vorlagen;
use App\Partner\Partnerverwaltung;
use App\Postfach\Eingangsmails;
use App\Postfach\Postfachabruf;
use App\Postfach\Postfachtreiber;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Post & Dokumente › E-Mails: Zuordnung prüfen und berichtigen (Fachkonzept 11.6) */
final class MaileingangTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $anna;

    private int $ben;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        $verwaltung = app(Partnerverwaltung::class);
        $this->anna = $verwaltung->personAnlegen('2020-01-01', ['vorname' => 'Anna', 'nachname' => 'Müller'], email: 'anna@example.org');
        $this->ben = $verwaltung->personAnlegen('2020-01-01', ['vorname' => 'Ben', 'nachname' => 'Schmidt']);
    }

    /** Eine Mail von Anna kommt an; zurück kommt die ID der Eingangsmail */
    private function mailVonAnna(string $messageId = '<a1@example.org>'): int
    {
        $postfach = new SpeicherPostfach;
        $postfach->hinein(Testmail::roh(messageId: $messageId, anlagen: [['name' => 'r.pdf', 'typ' => 'application/pdf', 'inhalt' => Testmail::PDF]]));
        app(Postfachabruf::class)->abrufen($postfach, 'verein');

        return (int) DB::table('eingangsmail')->where('message_id', trim($messageId, '<>'))->value('id');
    }

    #[Test]
    public function der_vorschlag_wird_bestaetigt(): void
    {
        $mail = $this->mailVonAnna();

        app(Eingangsmails::class)->partnerBestaetigen($mail);

        $zeile = DB::table('eingangsmail')->where('id', $mail)->sole();
        $this->assertSame('Absenderadresse', $zeile->partner_quelle, 'Die Quelle bleibt: Fundus hat vorgeschlagen, ein Mensch hat bestätigt');
        $this->assertNotNull($zeile->partner_geprueft_am);
        $this->expectException(\DomainException::class);
        app(Eingangsmails::class)->partnerBestaetigen($mail);
    }

    #[Test]
    public function markierte_bestaetigen_und_zuordnen(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $a = $this->mailVonAnna('<a1@example.org>');
        $b = $this->mailVonAnna('<a2@example.org>');
        $postfach = new SpeicherPostfach;
        $postfach->hinein(Testmail::roh(von: 'Fremd <fremd@example.net>', messageId: '<f1@example.net>'));
        app(Postfachabruf::class)->abrufen($postfach, 'verein');
        $fremd = (int) DB::table('eingangsmail')->where('message_id', 'f1@example.net')->value('id');

        // Ohne Partner wird übersprungen, die Vorschläge sind bestätigt
        Livewire::test(Maileingang::class)->selectTableRecords([$a, $b, $fremd])
            ->callAction(TestAction::make('alleBestaetigen')->table()->bulk())->assertNotified('2 Mails bestätigt');
        $this->assertSame(2, DB::table('eingangsmail')->whereNotNull('partner_geprueft_am')->count());

        Livewire::test(Maileingang::class)->selectTableRecords([$fremd])
            ->callAction(TestAction::make('alleZuordnen')->table()->bulk(), ['partner_id' => $this->ben])->assertNotified('1 Mail zugeordnet');
        $this->assertSame($this->ben, (int) DB::table('eingangsmail')->where('id', $fremd)->value('partner_id'));
    }

    #[Test]
    public function eine_mail_ohne_partner_laesst_sich_nicht_bestaetigen(): void
    {
        $postfach = new SpeicherPostfach;
        $postfach->hinein(Testmail::roh(von: 'Fremd <fremd@example.net>'));
        app(Postfachabruf::class)->abrufen($postfach, 'verein');

        $this->expectException(\DomainException::class);
        app(Eingangsmails::class)->partnerBestaetigen((int) DB::table('eingangsmail')->value('id'));
    }

    #[Test]
    public function ein_anderer_partner_braucht_eine_begruendung_und_nimmt_die_bezuege_mit(): void
    {
        $mail = $this->mailVonAnna();
        $dokumente = [
            (int) DB::table('eingangsmail')->where('id', $mail)->value('dokument_id'),
            (int) DB::table('eingangsmail_anlage')->where('eingangsmail_id', $mail)->value('dokument_id'),
        ];
        $this->assertSame(2, DB::table('dokument_bezug')->where('partner_id', $this->anna)->count());

        try {
            app(Eingangsmails::class)->partnerZuordnen($mail, $this->ben);
            $this->fail('Ohne Begründung nicht erlaubt');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Kommentar', $e->getMessage());
        }

        app(Eingangsmails::class)->partnerZuordnen($mail, $this->ben, 'Ben schreibt vom Konto seiner Mutter');

        $zeile = DB::table('eingangsmail')->where('id', $mail)->sole();
        $this->assertSame([$this->ben, 'manuell'], [(int) $zeile->partner_id, $zeile->partner_quelle]);
        $this->assertNotNull($zeile->partner_geprueft_am);
        $this->assertSame(0, DB::table('dokument_bezug')->where('partner_id', $this->anna)->whereIn('dokument_id', $dokumente)->count());
        $this->assertSame(2, DB::table('dokument_bezug')->where('partner_id', $this->ben)->whereIn('dokument_id', $dokumente)->count());
    }

    #[Test]
    public function eine_mail_ohne_partner_wird_ohne_begruendung_zugeordnet(): void
    {
        $postfach = new SpeicherPostfach;
        $postfach->hinein(Testmail::roh(von: 'Fremd <fremd@example.net>'));
        app(Postfachabruf::class)->abrufen($postfach, 'verein');
        $mail = (int) DB::table('eingangsmail')->value('id');

        app(Eingangsmails::class)->partnerZuordnen($mail, $this->ben);

        $this->assertSame($this->ben, (int) DB::table('eingangsmail')->where('id', $mail)->value('partner_id'));
    }

    #[Test]
    public function die_datenbank_verlangt_zu_jedem_partner_eine_quelle(): void
    {
        $mail = $this->mailVonAnna();

        $this->expectException(QueryException::class);
        DB::table('eingangsmail')->where('id', $mail)->update(['partner_quelle' => null]);
    }

    #[Test]
    public function absender_und_betreff_lassen_sich_nicht_nachtraeglich_aendern(): void
    {
        $mail = $this->mailVonAnna();

        $this->expectException(QueryException::class);
        DB::table('eingangsmail')->where('id', $mail)->update(['betreff' => 'Etwas anderes']);
    }

    #[Test]
    public function die_liste_zeigt_absender_partner_und_zuordnung(): void
    {
        $this->mailVonAnna();
        $this->anmelden(Rolle::Schriftfuehrung);

        Livewire::test(Maileingang::class)
            ->assertSee('Rechnung Dezember')
            ->assertSee('Anna Müller')
            ->assertSee('Vorschlag, ungeprüft')
            ->assertSee('1 von 1');
    }

    #[Test]
    public function die_liste_bestaetigt_den_vorschlag_und_ordnet_neu_zu(): void
    {
        $mail = $this->mailVonAnna();
        $this->anmelden(Rolle::Schriftfuehrung);

        Livewire::test(Maileingang::class)
            ->callAction(TestAction::make('bestaetigen')->table($mail))
            ->assertHasNoActionErrors();
        $this->assertNotNull(DB::table('eingangsmail')->where('id', $mail)->value('partner_geprueft_am'));

        Livewire::test(Maileingang::class)
            ->callAction(TestAction::make('zuordnen')->table($mail), ['partner_id' => $this->ben, 'begruendung' => 'Falscher Absender'])
            ->assertHasNoActionErrors();
        $this->assertSame($this->ben, (int) DB::table('eingangsmail')->where('id', $mail)->value('partner_id'));
    }

    /**
     * Partner direkt im Mailfenster zuordnen (5.12.2026, W5), mit Absenderprüfung (W6): Speichern mit dem Vorschlag
     * bestätigt ihn, ein anderer Partner braucht eine Begründung.
     */
    #[Test]
    public function der_partner_wird_im_mailfenster_bestaetigt_oder_geaendert(): void
    {
        $mail = $this->mailVonAnna();
        $this->anmelden(Rolle::Schriftfuehrung);

        Livewire::test(Maileingang::class)
            ->mountAction(TestAction::make('ansehen')->table($mail))
            ->assertSchemaStateSet(['partner_id' => $this->anna])
            ->assertMountedActionModalSee('ist beim Partner hinterlegt')
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertNotNull(DB::table('eingangsmail')->where('id', $mail)->value('partner_geprueft_am'));

        Livewire::test(Maileingang::class)
            ->mountAction(TestAction::make('ansehen')->table($mail))
            ->setActionData(['partner_id' => $this->ben])
            ->assertMountedActionModalSee('nicht hinterlegt')
            ->callMountedAction()
            ->assertHasActionErrors(['begruendung']);

        Livewire::test(Maileingang::class)
            ->callAction(TestAction::make('ansehen')->table($mail), ['partner_id' => $this->ben, 'begruendung' => 'Falscher Absender'])
            ->assertHasNoActionErrors();
        $this->assertSame($this->ben, (int) DB::table('eingangsmail')->where('id', $mail)->value('partner_id'));
    }

    /** Antworten wie eine Mail am Partner (1.12.2026): Vorlage, Anrede und Gruß im Text, Vorschau über dem Dialog */
    #[Test]
    public function antworten_bringt_vorlage_anrede_gruss_und_vorschau(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        app(Vorlagen::class)->anlegen('antwort', 'email', '2026-01-01', 'Antwort', 'Re: {{betreff_original}}', "{{briefanrede}},\n\n{{antworttext}}\n\nIhr Förderverein");
        $mail = $this->mailVonAnna();
        app(Eingangsmails::class)->partnerBestaetigen($mail);
        $betreff = 'Re: '.DB::table('eingangsmail')->where('id', $mail)->value('betreff');

        Livewire::test(Maileingang::class)
            ->mountAction(TestAction::make('antworten')->table($mail))
            ->assertSchemaStateSet(['betreff' => $betreff, 'text' => "{{briefanrede}},\n\n‹antworttext›\n\nIhr Förderverein"])
            ->setActionData(['text' => "{{briefanrede}},\n\ndas klären wir.\n\nIhr Förderverein"])
            ->callMountedAction(['vorschau' => true])
            ->assertActionMounted([TestAction::make('antworten')->table($mail), TestAction::make('mailAnsicht')]);
        $this->assertSame(0, DB::table('nachricht')->count(), 'die Vorschau erzeugt nichts');

        Livewire::test(Maileingang::class)
            ->callAction(TestAction::make('antworten')->table($mail), ['text' => "{{briefanrede}},\n\ndas klären wir.\n\nIhr Förderverein"])
            ->assertHasNoActionErrors();
        $text = (string) DB::table('nachricht')->where(['eingangsmail_id' => $mail, 'zweck' => 'antwort'])->value('inhalt_text');
        $this->assertStringContainsString('das klären wir.', $text);
        $this->assertStringNotContainsString('{{briefanrede}}', $text);
    }

    /** ←/→ bzw. ‹ › im Fenster „Ansehen“ (28.11.2026, T1): in der Reihenfolge der Liste, neueste zuerst */
    #[Test]
    public function ansehen_blaettert_durch_die_liste(): void
    {
        $erste = (string) $this->mailVonAnna('<a1@example.org>');
        $zweite = (string) $this->mailVonAnna('<a2@example.org>');
        $this->anmelden(Rolle::Schriftfuehrung);

        Livewire::test(Maileingang::class)
            ->assertSeeHtml('data-fundus-taste="oeffnen"')
            ->assertActionDisabled([TestAction::make('ansehen')->table($zweite), TestAction::make('vorige')])
            ->callAction([TestAction::make('ansehen')->table($zweite), TestAction::make('naechste')])
            ->assertActionMounted(TestAction::make('ansehen')->table($erste))
            ->assertMountedActionModalSee('Rechnung Dezember');
    }

    /** Genau ein PDF-Anhang: „Anhang einordnen“ öffnet gleich dessen Einordnen-Fenster (28.11.2026, A13) */
    #[Test]
    public function ein_einziger_pdf_anhang_laesst_sich_aus_der_zeile_einordnen(): void
    {
        $mail = $this->mailVonAnna();
        $anhang = (int) DB::table('eingangsmail_anlage')->where('eingangsmail_id', $mail)->value('dokument_id');
        $this->assertGreaterThan(0, $anhang);
        $postfach = new SpeicherPostfach;
        $postfach->hinein(Testmail::roh(messageId: '<zwei@example.org>', anlagen: [
            ['name' => 'a.pdf', 'typ' => 'application/pdf', 'inhalt' => Testmail::PDF],
            ['name' => 'b.pdf', 'typ' => 'application/pdf', 'inhalt' => Testmail::PDF."\n% b"],
        ]));
        app(Postfachabruf::class)->abrufen($postfach, 'verein');
        $zwei = (int) DB::table('eingangsmail')->where('message_id', 'zwei@example.org')->value('id');
        $this->anmelden(Rolle::Schriftfuehrung);

        Livewire::test(Maileingang::class)
            ->assertActionVisible(TestAction::make('anhangEinordnen')->table($mail))
            ->assertActionHasLabel(TestAction::make('anhangEinordnen')->table($mail), 'Anhang einordnen')
            ->assertActionHasUrl(TestAction::make('anhangEinordnen')->table($mail), (string) Querverweise::dokument($anhang))
            ->assertActionHidden(TestAction::make('anhangEinordnen')->table($zwei));

        // Schon eingeordnet: nur noch ansehen
        app(Dokumente::class)->klassifizieren($anhang, 'protokoll');
        Livewire::test(Maileingang::class)
            ->assertActionHasLabel(TestAction::make('anhangEinordnen')->table($mail), 'Anhang ansehen');
    }

    #[Test]
    public function ohne_recht_ist_die_seite_gesperrt(): void
    {
        $this->anmelden(Rolle::Datenschutz);

        $this->assertFalse(Maileingang::canAccess());
    }

    #[Test]
    public function der_kopf_meldet_drei_fehlgeschlagene_abrufe(): void
    {
        config(['postfach.host' => '127.0.0.1', 'postfach.name' => 'verein']);
        $this->anmelden(Rolle::Schriftfuehrung);
        $postfach = new SpeicherPostfach;
        $postfach->verbindungScheitert = new \RuntimeException('Anmeldung abgelehnt');
        for ($i = 0; $i < 3; $i++) {
            app(Postfachabruf::class)->abrufen($postfach, 'verein');
        }

        Livewire::test(Maileingang::class)->assertSee('Die letzten drei Abrufe sind fehlgeschlagen');
    }

    #[Test]
    public function der_knopf_ruft_sofort_ab_und_meldet_das_ergebnis(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        config(['postfach.host' => 'test']);
        $postfach = new SpeicherPostfach;
        $postfach->hinein(Testmail::roh(messageId: '<knopf1@example.org>'));
        $postfach->hinein(Testmail::roh(messageId: '<knopf2@example.org>'));
        $this->app->instance(Postfachtreiber::class, $postfach);
        $laeufe = DB::table('postfach_lauf')->count();

        Livewire::test(Maileingang::class)
            ->assertActionEnabled('abrufen')
            ->callAction('abrufen')
            ->assertNotified('2 neue Mails');

        $this->assertSame(2, DB::table('eingangsmail')->whereIn('message_id', ['knopf1@example.org', 'knopf2@example.org'])->count());
        $this->assertSame($laeufe + 1, DB::table('postfach_lauf')->count(), 'Der Knopf schreibt einen Lauf ins Laufprotokoll wie der Zeitplan');
    }

    #[Test]
    public function ohne_postfach_ist_der_knopf_ausgegraut(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        config(['postfach.host' => null]);

        Livewire::test(Maileingang::class)->assertActionDisabled('abrufen');
    }

    #[Test]
    public function laeuft_schon_ein_abruf_tut_der_knopf_nichts(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        config(['postfach.host' => 'test']);
        $this->app->instance(Postfachtreiber::class, new SpeicherPostfach);
        $laeufe = DB::table('postfach_lauf')->count();
        // Den geplanten Lauf nachstellen: eine zweite Verbindung hält die Sperre des Postfachs (Advisory-Locks
        // gelten je Verbindung, in derselben Verbindung ließe sich die Sperre ein zweites Mal nehmen)
        config(['database.connections.zweite' => config('database.connections.'.config('database.default'))]);
        $sperre = ['postfach_abruf:'.config('postfach.name')];
        DB::connection('zweite')->select('select pg_advisory_lock(hashtext(?))', $sperre);
        try {
            Livewire::test(Maileingang::class)->callAction('abrufen')->assertNotified('Ein Abruf läuft gerade');
        } finally {
            DB::connection('zweite')->select('select pg_advisory_unlock(hashtext(?))', $sperre);
            DB::disconnect('zweite');
        }
        $this->assertSame($laeufe, DB::table('postfach_lauf')->count(), 'Kein zweiter Lauf neben dem laufenden');
    }

    #[Test]
    public function die_dokumentliste_beginnt_im_eingang_und_ruft_dort_ab(): void
    {
        // 8.12.2026: ohne Reiter in der Adresse steht die Dokumentliste im Eingang, mit demselben Knopf wie hier
        $this->anmelden(Rolle::Schriftfuehrung);
        config(['postfach.host' => 'test']);
        $postfach = new SpeicherPostfach;
        $postfach->hinein(Testmail::roh(messageId: '<eingang1@example.org>'));
        $this->app->instance(Postfachtreiber::class, $postfach);

        Livewire::test(Dokumentliste::class)
            ->assertSet('activeTab', 'eingang')
            ->assertActionVisible(TestAction::make('abrufen')->table())
            ->callAction(TestAction::make('abrufen')->table())
            ->assertNotified('1 neue Mail');
        $this->assertSame(1, DB::table('eingangsmail')->where('message_id', 'eingang1@example.org')->count());

        Livewire::test(Dokumentliste::class, ['activeTab' => 'alle'])
            ->assertActionHidden(TestAction::make('abrufen')->table());
    }
}
