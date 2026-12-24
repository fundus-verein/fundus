<?php

declare(strict_types=1);

namespace Tests\Feature\Postfach;

use App\Datenschutz\PersoenlicherExport;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Nachrichten;
use App\Kommunikation\Vorlagen;
use App\Models\User;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use App\Postfach\Antworten;
use App\Postfach\Eingangsmails;
use App\Postfach\Postfachabruf;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Antworten aus dem Vereinspostfach mit Fadenbezug (Fachkonzept 11.3, 11.6). Daten erfunden. */
final class AntwortenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $schrift;

    private SpeicherPostfach $postfach;

    private int $partner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-18 10:10');
        Storage::fake('dokumente');
        $this->postfach = new SpeicherPostfach;
        $this->schrift = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($this->schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->schrift);

        $this->partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Anna', 'nachname' => 'Müller'], email: 'anna@example.org');
    }

    private function vorlageAnlegen(): void
    {
        app(Vorlagen::class)->anlegen('antwort', 'email', '2026-01-01', 'Antwort', 'Re: {{betreff_original}}', "{{briefanrede}},\n\n{{antworttext}}\n\nIhr Förderverein");
    }

    /** Die Mail kommt an, der Partner wird nach der Absenderadresse vorgeschlagen; $bestaetigt: ein Mensch hat ihn bestätigt */
    private function mailEmpfangen(string $roh, bool $bestaetigt = true): int
    {
        $this->postfach->hinein($roh);
        $this->assertNotNull(app(Postfachabruf::class)->abrufen($this->postfach, 'verein'));
        $id = (int) DB::table('eingangsmail')->orderByDesc('id')->value('id');
        if ($bestaetigt) {
            app(Eingangsmails::class)->partnerBestaetigen($id);
        }

        return $id;
    }

    /** @return list<Email> */
    private function postausgang(): array
    {
        /** @var TransportInterface&ArrayTransport $transport */
        $transport = app('mailer')->getSymfonyTransport();
        $mails = [];
        foreach ($transport->messages() as $gesendet) {
            $mail = $gesendet->getOriginalMessage();
            $this->assertInstanceOf(Email::class, $mail);
            $mails[] = $mail;
        }

        return $mails;
    }

    #[Test]
    public function testmail_der_antwort_geht_nur_an_mich_und_erzeugt_keine_nachricht(): void
    {
        $this->vorlageAnlegen();
        $id = $this->mailEmpfangen(Testmail::roh(betreff: 'AW: Frage zum Beitrag', messageId: '<m7@example.org>'));

        $entwurf = app(Antworten::class)->entwurf($id, (int) app(Antworten::class)->vorlage());
        $ergebnis = app(Antworten::class)->testmail($id, $entwurf['betreff'], str_replace('‹antworttext›', "Guten Tag,\ndas klären wir.", $entwurf['text']), $this->schrift);

        $this->assertTrue($ergebnis['ok'], $ergebnis['text']);
        $mails = $this->postausgang();
        $this->assertCount(1, $mails);
        $this->assertSame([$this->schrift->email], array_map(fn ($a): string => $a->getAddress(), $mails[0]->getTo()));
        $this->assertSame('[Test] Re: Frage zum Beitrag', $mails[0]->getSubject());
        $this->assertStringContainsString('das klären wir.', (string) $mails[0]->getTextBody());
        $this->assertSame(0, DB::table('nachricht')->count());
    }

    #[Test]
    public function die_antwort_geht_mit_fadenbezug_an_den_partner(): void
    {
        $this->vorlageAnlegen();
        $id = $this->mailEmpfangen(Testmail::roh(betreff: 'AW: Frage zum Beitrag', messageId: '<m5@example.org>', kopf: ['References' => '<m1@example.org> <m4@example.org>']));

        $nachricht = app(Antworten::class)->senden($id, 'Re: Frage zum Beitrag', "{{briefanrede}},\n\nGuten Tag,\ndas klären wir.\n\nIhr Förderverein");

        $zeile = DB::table('nachricht')->where('id', $nachricht)->sole();
        $this->assertSame(['antwort', 'email', 'anna@example.org', $id], [$zeile->zweck, $zeile->kanal, $zeile->ziel, (int) $zeile->eingangsmail_id]);
        $this->assertSame('Re: Frage zum Beitrag', $zeile->betreff, 'Re:/AW: der Vorlage wird nicht verdoppelt');
        $this->assertSame('m5@example.org', $zeile->in_antwort_auf);

        // Die Antwort liegt erst im Ausgang (21.11.2026) und geht mit der Freigabe hinaus
        $this->assertCount(0, $this->postausgang());
        app(Ausgang::class)->freigeben((int) auth()->id(), [$nachricht]);
        $mails = $this->postausgang();
        $this->assertCount(1, $mails);
        $kopf = $mails[0]->getHeaders();
        $this->assertSame('<m5@example.org>', $kopf->get('In-Reply-To')?->getBodyAsString());
        $this->assertSame('<m1@example.org> <m4@example.org> <m5@example.org>', $kopf->get('References')?->getBodyAsString());
        $this->assertStringContainsString('das klären wir.', (string) $mails[0]->getTextBody());
        $this->assertStringContainsString("Guten Tag,<br>\ndas klären wir.", (string) $mails[0]->getHtmlBody(), 'Zeilenumbrüche der Eingabe bleiben erhalten');
        // Die Antwort steht im Kommunikationsverlauf des Partners
        $this->assertSame(1, DB::table('nachricht')->where(['partner_id' => $this->partner, 'zweck' => 'antwort'])->count());
    }

    #[Test]
    public function eine_ungepruefte_zuordnung_geht_nicht_an_die_adresse_des_partners(): void
    {
        $this->vorlageAnlegen();
        $id = $this->mailEmpfangen(Testmail::roh(), bestaetigt: false);

        $this->expectExceptionMessage('keinen bestätigten Partner');
        app(Antworten::class)->senden($id, 'Re: Hallo', 'Hallo');
    }

    #[Test]
    public function ohne_partner_geht_die_antwort_neutral_an_den_absender_im_faden(): void
    {
        $id = $this->mailEmpfangen(Testmail::roh(von: 'Kim Neu <kim.neu@example.net>', betreff: 'AW: Sommerfest', messageId: '<n1@example.net>'), bestaetigt: false);
        $antworten = app(Antworten::class);

        $entwurf = $antworten->ohnePartnerEntwurf($id);
        $this->assertSame(['Re: Sommerfest', 'kim.neu@example.net'], [$entwurf['betreff'], $entwurf['an']]);
        $this->assertStringStartsWith('Guten Tag Kim Neu,', $entwurf['text']);
        $this->assertStringNotContainsString('{{', $entwurf['text'], 'keine Platzhalter');

        // Ohne Partner setzt Fundus keine Daten ein (18.12.2026): ein Platzhalter bleibt leer
        $nachricht = $antworten->ohnePartnerSenden($id, $entwurf['betreff'], "Guten Tag Kim Neu,\n\ngern helfen wir.\nNummer: {{mitgliedsnummer}}");
        $zeile = DB::table('nachricht')->where('id', $nachricht)->sole();
        $this->assertNull($zeile->partner_id);
        $this->assertNull($zeile->vorlage_fassung_id);
        $this->assertSame(['antwort', 'email', 'kim.neu@example.net', $id, 'n1@example.net'], [$zeile->zweck, $zeile->kanal, $zeile->ziel, (int) $zeile->eingangsmail_id, $zeile->in_antwort_auf]);
        $this->assertStringContainsString('gern helfen wir.', (string) $zeile->inhalt_text);
        $this->assertStringNotContainsString('{{', (string) $zeile->inhalt_text);

        // Erst im Ausgang, dann mit der Freigabe im Faden hinaus
        $this->assertCount(0, $this->postausgang());
        app(Ausgang::class)->freigeben((int) auth()->id(), [$nachricht]);
        $mails = $this->postausgang();
        $this->assertCount(1, $mails);
        $this->assertSame(['kim.neu@example.net'], array_map(fn ($a): string => $a->getAddress(), $mails[0]->getTo()));
        $this->assertSame('<n1@example.net>', $mails[0]->getHeaders()->get('In-Reply-To')?->getBodyAsString());

        $this->expectExceptionMessage('schon beantwortet');
        $antworten->ohnePartnerSenden($id, 'Re: x', 'Noch einmal');
    }

    #[Test]
    public function die_antwort_ohne_partner_steht_spaeter_im_verlauf_des_partners(): void
    {
        $id = $this->mailEmpfangen(Testmail::roh(), bestaetigt: false);
        $nachricht = app(Antworten::class)->ohnePartnerSenden($id, 'Re: Rechnung', 'Danke, ist angekommen.');
        app(Eingangsmails::class)->partnerBestaetigen($id);

        $verlauf = app(Nachrichten::class)->verlauf($this->partner);
        $this->assertContains($nachricht, array_map(fn (\stdClass $n): int => (int) $n->id, $verlauf));
        $export = app(PersoenlicherExport::class)->daten($this->partner)['Nachrichten'];
        $this->assertContains('Re: Rechnung', array_column($export, 'betreff'));
    }

    #[Test]
    public function mit_bestaetigtem_partner_gibt_es_keine_antwort_ohne_partner(): void
    {
        $id = $this->mailEmpfangen(Testmail::roh());

        $this->expectExceptionMessage('bestätigten Partner');
        app(Antworten::class)->ohnePartnerSenden($id, 'Re: x', 'Hallo');
    }

    #[Test]
    public function die_datenbank_laesst_eine_antwort_ohne_partner_nur_ohne_vorlage_zu(): void
    {
        $this->vorlageAnlegen();
        $id = $this->mailEmpfangen(Testmail::roh(), bestaetigt: false);
        $fassung = (int) DB::table('vorlage_fassung')->value('id');

        $this->expectException(QueryException::class);
        DB::transaction(function () use ($fassung, $id): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Test');
            DB::table('nachricht')->insert([
                'zweck' => 'antwort', 'kanal' => 'email', 'ziel' => 'anna@example.org', 'eingangsmail_id' => $id,
                'vorlage_fassung_id' => $fassung, 'betreff' => 'x', 'inhalt_html' => '<p>x</p>', 'inhalt_text' => 'x',
            ]);
        });
    }

    #[Test]
    public function auf_automatik_und_rueckklaeufer_antwortet_fundus_nicht(): void
    {
        $this->vorlageAnlegen();
        $id = $this->mailEmpfangen(Testmail::roh(kopf: ['Auto-Submitted' => 'auto-replied']));

        $this->expectExceptionMessage('antwortet Fundus nicht');
        app(Antworten::class)->senden($id, 'Re: Hallo', 'Hallo');
    }

    #[Test]
    public function jede_mail_wird_hoechstens_einmal_beantwortet(): void
    {
        $this->vorlageAnlegen();
        $id = $this->mailEmpfangen(Testmail::roh());
        app(Antworten::class)->senden($id, 'Re: x', 'Erste Antwort');

        $this->expectExceptionMessage('schon beantwortet');
        app(Antworten::class)->senden($id, 'Re: x', 'Zweite Antwort');
    }

    #[Test]
    public function ohne_vorlage_sagt_fundus_was_fehlt(): void
    {
        $id = $this->mailEmpfangen(Testmail::roh());

        $this->expectExceptionMessage('E-Mail-Vorlage für den Zweck „Antwort auf eine E-Mail“');
        app(Antworten::class)->senden($id, 'Re: Hallo', 'Hallo');
    }

    #[Test]
    public function eine_unzustellbare_adresse_wird_nicht_angeschrieben(): void
    {
        $this->vorlageAnlegen();
        $id = $this->mailEmpfangen(Testmail::roh());
        $anker = (int) DB::table('email_adresse')->where('partner_id', $this->partner)->value('id');
        app(Partnerverwaltung::class)->fortschreiben(Merkmalsgruppe::Email, $anker, '2026-11-18', ['unzustellbar_seit' => '2026-11-18']);

        $this->expectExceptionMessage('keine E-Mail-Adresse');
        app(Antworten::class)->senden($id, 'Re: Hallo', 'Hallo');
    }

    #[Test]
    public function der_entwurf_bringt_anrede_gruss_und_re_betreff(): void
    {
        $this->vorlageAnlegen();
        $id = $this->mailEmpfangen(Testmail::roh(betreff: 'AW: Re: Frage zum Beitrag'));

        $entwurf = app(Antworten::class)->entwurf($id, (int) app(Antworten::class)->vorlage());

        $this->assertSame('Re: Frage zum Beitrag', $entwurf['betreff']);
        $this->assertSame("{{briefanrede}},\n\n‹antworttext›\n\nIhr Förderverein", $entwurf['text'], 'Anrede und Gruß stehen da, der eigene Text ist eine Lücke');
    }

    #[Test]
    public function jede_e_mail_vorlage_taugt_als_ausgangstext_die_nachricht_bleibt_eine_antwort(): void
    {
        $this->vorlageAnlegen();
        $andere = app(Vorlagen::class)->anlegen('persoenlich', 'email', '2026-01-01', 'Persönliche Nachricht', '{{betreff}}', "{{briefanrede}},\n\n{{nachrichtentext}}\n\nViele Grüße");
        $id = $this->mailEmpfangen(Testmail::roh(betreff: 'Frage zum Beitrag'));

        $auswahl = app(Antworten::class)->auswahl();
        $this->assertSame((int) app(Antworten::class)->vorlage(), array_key_first($auswahl), '„Antwort auf E-Mail“ steht vorne');
        $this->assertArrayHasKey($andere, $auswahl);

        $entwurf = app(Antworten::class)->entwurf($id, $andere);
        $this->assertSame('Re: Frage zum Beitrag', $entwurf['betreff'], 'der Betreff bleibt „Re: …“');
        $this->assertStringContainsString('Viele Grüße', $entwurf['text']);

        $nachricht = app(Antworten::class)->senden($id, $entwurf['betreff'], str_replace("\n\n\n\n", "\n\nDas klären wir.\n\n", $entwurf['text']), $andere);
        $zeile = DB::table('nachricht')->where('id', $nachricht)->sole();
        $this->assertSame(['antwort', $id, 'Re: Frage zum Beitrag'], [$zeile->zweck, (int) $zeile->eingangsmail_id, $zeile->betreff]);
        $this->assertStringContainsString('Sehr geehrte Frau Müller', (string) $zeile->inhalt_text, 'Platzhalter im eigenen Text werden ersetzt');
        $this->assertStringContainsString('Das klären wir.', (string) $zeile->inhalt_text);
    }

    #[Test]
    public function eine_luecke_im_text_haelt_die_antwort_auf(): void
    {
        $this->vorlageAnlegen();
        $id = $this->mailEmpfangen(Testmail::roh());

        $this->expectExceptionMessage('Lücken');
        app(Antworten::class)->senden($id, 'Re: x', 'Betrag: ‹betrag›');
    }

    #[Test]
    public function die_datenbank_verlangt_zu_einer_antwort_ihre_mail(): void
    {
        $this->vorlageAnlegen();
        $fassung = (int) DB::table('vorlage_fassung')->value('id');

        $this->expectException(QueryException::class);
        DB::transaction(function () use ($fassung): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Test');
            DB::table('nachricht')->insert([
                'partner_id' => $this->partner, 'zweck' => 'antwort', 'kanal' => 'email', 'ziel' => 'anna@example.org',
                'vorlage_fassung_id' => $fassung, 'betreff' => 'x', 'inhalt_html' => '<p>x</p>', 'inhalt_text' => 'x',
            ]);
        });
    }

    #[Test]
    public function eine_antwort_auf_eine_nachricht_von_fundus_wird_erkannt(): void
    {
        $fassung = app(Vorlagen::class)->anlegen('einladung_mv', 'email', '2026-01-01', 'Einladung', 'Einladung', 'Hallo');
        $nachricht = 0;
        DB::transaction(function () use ($fassung, &$nachricht): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Test');
            $nachricht = (int) DB::table('nachricht')->insertGetId([
                'partner_id' => $this->partner, 'zweck' => 'einladung_mv', 'kanal' => 'email', 'ziel' => 'anna@example.org',
                'vorlage_fassung_id' => (int) DB::table('vorlage_fassung')->where('vorlage_id', $fassung)->value('id'),
                'betreff' => 'Einladung', 'inhalt_html' => '<p>Hallo</p>', 'inhalt_text' => 'Hallo',
            ]);
            DB::table('nachricht_zustellung')->insert(['nachricht_id' => $nachricht, 'ereignis' => 'versendet', 'message_id' => '<abc123@fundus.test>']);
        });

        $this->postfach->hinein(Testmail::roh(messageId: '<r1@example.org>', kopf: ['In-Reply-To' => '<abc123@fundus.test>']));
        $this->postfach->hinein(Testmail::roh(messageId: '<r2@example.org>', kopf: ['In-Reply-To' => '<unbekannt@example.org>']));
        $this->assertNotNull(app(Postfachabruf::class)->abrufen($this->postfach, 'verein'));

        $this->assertSame($nachricht, (int) DB::table('eingangsmail')->where('message_id', 'r1@example.org')->value('nachricht_id'));
        $this->assertNull(DB::table('eingangsmail')->where('message_id', 'r2@example.org')->value('nachricht_id'));
    }
}
