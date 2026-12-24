<?php

declare(strict_types=1);

namespace Tests\Feature\Postfach;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\PostUndDokumente\Maileingang;
use App\Kommunikation\Korrespondenz;
use App\Kommunikation\Vorlagen;
use App\Partner\Partnerverwaltung;
use App\Postfach\Postfachabruf;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Korrespondenz am Partner: gesendete und eingegangene Mails ansehen (Fachkonzept 11.3, 11.6). Daten erfunden. */
final class KorrespondenzTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $eva;

    private int $nachricht;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->travelTo('2026-11-18 10:10');
        Storage::fake('dokumente');
        $this->anmelden(Rolle::Schriftfuehrung, Rolle::Mitgliederverwaltung);

        $this->eva = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Eva', 'nachname' => 'Rueckl'], email: 'eva@example.org');
        $vorlage = app(Vorlagen::class)->anlegen('einladung_mv', 'email', '2026-01-01', 'Einladung', 'Einladung', 'Hallo {{briefanrede}}');
        $fassung = (int) DB::table('vorlage_fassung')->where('vorlage_id', $vorlage)->value('id');
        DB::transaction(function () use ($fassung): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Test');
            $this->nachricht = (int) DB::table('nachricht')->insertGetId([
                'partner_id' => $this->eva, 'zweck' => 'einladung_mv', 'kanal' => 'email', 'ziel' => 'eva@example.org',
                'vorlage_fassung_id' => $fassung, 'betreff' => 'Einladung zur Versammlung',
                'inhalt_html' => '<p>Liebe Eva, <script>x()</script>wir laden ein.</p>', 'inhalt_text' => 'Liebe Eva, wir laden ein.',
                'erzeugt_am' => '2026-11-18 09:00:00+01',
            ]);
            DB::table('nachricht_zustellung')->insert(['nachricht_id' => $this->nachricht, 'ereignis' => 'versendet', 'message_id' => '<abc123@fundus.test>']);
        });

        $postfach = new SpeicherPostfach;
        // Eine Antwort von Eva (ordnet Fundus nach der Absenderadresse zu) und ein Rückläufer vom Mail-Server
        $postfach->hinein(Testmail::roh(von: 'Eva Rueckl <eva@example.org>', betreff: 'Frage zur Einladung', messageId: '<frage@example.org>',
            text: 'Kann ich jemanden mitbringen?', anlagen: [['name' => 'notiz.docx', 'typ' => 'application/msword', 'inhalt' => 'WORD']]));
        $postfach->hinein(MailansichtTest::ruecklaeuferMitOriginal());
        app(Postfachabruf::class)->abrufen($postfach, 'verein');
    }

    private function mail(string $messageId): int
    {
        return (int) DB::table('eingangsmail')->where('message_id', $messageId)->value('id');
    }

    #[Test]
    public function der_verlauf_zeigt_gesendet_eingegangen_und_den_ruecklaeufer(): void
    {
        $verlauf = app(Korrespondenz::class)->verlauf($this->eva, (int) auth()->id());

        $this->assertSame(
            [['ein', 'Undelivered Mail Returned to Sender', 'Rückläufer'], ['ein', 'Frage zur Einladung', null], ['aus', 'Einladung zur Versammlung', 'unzustellbar']],
            array_map(fn (\stdClass $e): array => [$e->richtung, $e->betreff, $e->stand], $verlauf),
        );
        // Der Rückläufer kommt vom Mail-Server, gehört aber über die Message-ID zur Nachricht an Eva
        $this->assertSame($this->nachricht, (int) DB::table('eingangsmail')->where('id', $this->mail('bericht-voll@mx.example.net'))->value('nachricht_id'));
    }

    #[Test]
    public function wer_die_dokumentklasse_nicht_sehen_darf_sieht_keine_eingangsmails(): void
    {
        $this->anmelden(Rolle::Datenschutz);

        $this->assertSame(['aus'], array_column(app(Korrespondenz::class)->verlauf($this->eva, (int) auth()->id()), 'richtung'));
        $this->assertNull(app(Korrespondenz::class)->eingangsmail($this->mail('frage@example.org'), (int) auth()->id()));
        $this->get(route('filament.verwaltung.eingangsmail.anhang', ['mail' => $this->mail('frage@example.org'), 'pfad' => '1']))->assertNotFound();
    }

    #[Test]
    public function eine_anlage_kommt_nur_als_download(): void
    {
        $antwort = $this->get(route('filament.verwaltung.eingangsmail.anhang', ['mail' => $this->mail('frage@example.org'), 'pfad' => '1']));

        $antwort->assertOk();
        $this->assertSame('WORD', $antwort->getContent());
        $this->assertSame('application/octet-stream', $antwort->headers->get('Content-Type'));
        $this->assertStringStartsWith('attachment; filename="notiz.docx"', (string) $antwort->headers->get('Content-Disposition'));
        $this->assertStringContainsString('sandbox', (string) $antwort->headers->get('Content-Security-Policy'));
        $this->get(route('filament.verwaltung.eingangsmail.anhang', ['mail' => $this->mail('frage@example.org'), 'pfad' => '5']))->assertNotFound();
    }

    #[Test]
    public function eine_veraenderte_mail_wird_nicht_angezeigt(): void
    {
        $sha = (string) DB::table('dokument_version as v')->join('eingangsmail as e', 'e.dokument_id', '=', 'v.dokument_id')
            ->where('e.id', $this->mail('frage@example.org'))->value('v.sha256');
        Storage::disk('dokumente')->put(substr($sha, 0, 2).'/'.substr($sha, 2, 2).'/'.$sha, 'manipuliert');

        $this->expectException(\DomainException::class);
        app(Korrespondenz::class)->eingangsmail($this->mail('frage@example.org'), (int) auth()->id());
    }

    #[Test]
    public function am_partner_lassen_sich_nachricht_und_ruecklaeufer_ansehen(): void
    {
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->eva, 'reiter' => 'kommunikation'])
            ->assertSee('Frage zur Einladung')
            ->mountAction('nachrichtAnsehen', ['id' => $this->nachricht])
            ->assertMountedActionModalSee('eva@example.org')
            ->assertMountedActionModalSee(['unzustellbar (Rückläufer)', 'Rückläufer (Status 5.1.1): 550 5.1.1 User unknown'])
            // Das eigene HTML steht im sandbox-Rahmen, ohne Skript ausführen zu können; der Text daneben
            ->assertMountedActionModalSeeHtml('sandbox=""')
            ->assertMountedActionModalSee('Liebe Eva, wir laden ein.')
            ->assertMountedActionModalSee('Rückläufer ansehen');

        Livewire::test(PartnerAnsicht::class, ['partner' => $this->eva, 'reiter' => 'kommunikation'])
            ->mountAction('eingangsmailAnsehen', ['id' => $this->mail('bericht-voll@mx.example.net')])
            ->assertMountedActionModalSee('Zustellbericht des Mail-Servers')
            ->assertMountedActionModalSee('550 5.1.1 User unknown')
            ->assertMountedActionModalSee('Einladung zur Versammlung')
            ->assertMountedActionModalSee('tagesordnung.pdf')
            ->assertMountedActionModalSee('Gesendete Nachricht ansehen');
    }

    #[Test]
    public function eine_fremde_nachricht_zeigt_der_partner_nicht(): void
    {
        $ben = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ben', 'nachname' => 'Anders']);

        Livewire::test(PartnerAnsicht::class, ['partner' => $ben, 'reiter' => 'kommunikation'])
            ->mountAction('nachrichtAnsehen', ['id' => $this->nachricht])
            ->assertMountedActionModalDontSee('Liebe Eva')
            ->assertMountedActionModalSee('gehört nicht zu diesem Partner');
    }

    #[Test]
    public function im_maileingang_laesst_sich_eine_mail_ansehen(): void
    {
        Livewire::test(Maileingang::class)
            ->mountAction(TestAction::make('ansehen')->table($this->mail('frage@example.org')))
            ->assertMountedActionModalSee('Kann ich jemanden mitbringen?')
            ->assertMountedActionModalSee('notiz.docx')
            ->assertMountedActionModalDontSee('Gesendete Nachricht ansehen');
    }
}
