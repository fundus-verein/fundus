<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Gruppen\Gruppen;
use App\Jobs\GesendeteMailAblegen;
use App\Jobs\VersandWelle;
use App\Kommunikation\Aussendungen;
use App\Kommunikation\Versand;
use App\Kommunikation\Vorlagen;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** E-Mail-Versand in Wellen mit Zustellereignissen (Fachkonzept 11.3). Daten erfunden. */
final class VersandTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $schrift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        $this->schrift = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($this->schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->schrift);
    }

    /** @param  list<string>  $adressen */
    private function aussendung(array $adressen, string $versandtag = '2026-05-04'): int
    {
        $vorlage = app(Vorlagen::class)->anlegen('einladung_mv', 'email', '2026-01-01', 'Einladung', 'Einladung zur MV', "{{briefanrede}},\n\nwir laden **herzlich** ein.");
        $partner = [];
        foreach ($adressen as $i => $adresse) {
            $id = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Eva', 'nachname' => 'Versand'.$i], email: $adresse);
            app(Mitgliederverwaltung::class)->aufnehmen($id, '2020-01-01', app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Art '.$i.$adresse, true, true));
            $partner[] = $id;
        }
        $gruppe = app(Gruppen::class)->anlegen('Versandtest', '2020-01-01');
        app(Gruppen::class)->aufnehmen($gruppe, $partner, '2020-01-01');
        $id = app(Aussendungen::class)->vorbereiten('einladung_mv', 'MV', ['gruppe' => $gruppe], ['email' => $vorlage], '2026-05-04', $versandtag);
        app(Aussendungen::class)->freigeben($id);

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
    public function freigabe_versendet_die_momentaufnahme(): void
    {
        $id = $this->aussendung(['eva@example.org']);

        $mails = $this->postausgang();
        $this->assertCount(1, $mails);
        $this->assertSame('Einladung zur MV', $mails[0]->getSubject());
        $this->assertSame('eva@example.org', $mails[0]->getTo()[0]->getAddress());
        $this->assertStringContainsString('<strong>herzlich</strong>', (string) $mails[0]->getHtmlBody());
        $this->assertStringContainsString('<!DOCTYPE html>', (string) $mails[0]->getHtmlBody(), 'mit Rahmen, wie gespeichert');
        $this->assertStringStartsWith('Sehr geehrte Frau Versand0,', (string) $mails[0]->getTextBody());
        $this->assertSame(['versendet' => 1, 'fehlgeschlagen' => 0, 'offen' => 0], app(Versand::class)->stand($id));
        $this->assertFalse(app(Versand::class)->stehtAus());
    }

    #[Test]
    public function jede_versendete_mail_bekommt_eine_kopie_im_postfach(): void
    {
        // Mailer, der als eingerichtet gilt, und ein Postfach: Jede Mail der Welle stellt einen Ablageauftrag ein (11.3)
        config(['postfach.host' => 'imap.example.org', 'postfach.gesendet_ablegen' => true, 'mail.mailers.versuch' => ['transport' => 'array'], 'mail.default' => 'versuch']);
        Queue::fake([GesendeteMailAblegen::class]);

        $id = $this->aussendung(['a@example.org', 'b@example.org']);

        // Der Versand zählt als erfolgreich, ganz gleich, wie die Ablage später ausgeht
        $this->assertSame(['versendet' => 2, 'fehlgeschlagen' => 0, 'offen' => 0], app(Versand::class)->stand($id));
        Queue::assertPushed(GesendeteMailAblegen::class, 2);
        Queue::assertPushed(GesendeteMailAblegen::class, fn (GesendeteMailAblegen $a): bool => str_contains($a->roh, 'Subject: Einladung zur MV'));
    }

    #[Test]
    public function kuenftiger_versandtag_wartet(): void
    {
        $id = $this->aussendung(['eva@example.org'], '2026-05-10');
        $this->assertSame([], $this->postausgang());
        $this->assertSame(['versendet' => 0, 'fehlgeschlagen' => 0, 'offen' => 1], app(Versand::class)->stand($id));

        $this->travelTo('2026-05-10 06:00');
        $this->assertSame(1, app(Versand::class)->welle());
    }

    #[Test]
    public function kuenftige_aussendung_blockiert_keine_einzelnachricht(): void
    {
        // Ein verzögerter Job hielte die Einmal-Sperre der Welle bis zum Versandtag (Scan 19.11.2026)
        Queue::fake();
        $this->aussendung(['eva@example.org'], '2026-05-10');
        Queue::assertNotPushed(VersandWelle::class);

        // Am Versandtag stößt der Zeitplan an, vorher nicht
        $this->befehl('fundus:nachrichten-versenden', ['--nur-anstossen' => true])->assertSuccessful();
        Queue::assertNotPushed(VersandWelle::class);
        $this->travelTo('2026-05-10 06:00');
        $this->befehl('fundus:nachrichten-versenden', ['--nur-anstossen' => true])->assertSuccessful();
        Queue::assertPushed(VersandWelle::class, 1);
    }

    #[Test]
    public function wellen_und_fehlversuche(): void
    {
        Queue::fake();
        app(Vereinsparameter::class)->festlegen('kommunikation.versand_welle', '2026-01-01', 2, kommentar: 'Test', heute: '2026-05-04');
        $id = $this->aussendung(['a@example.org', 'b@example.org', 'c@example.org']);
        Queue::assertPushed(VersandWelle::class);

        $versand = app(Versand::class);
        $this->assertSame(2, $versand->welle());
        $this->assertTrue($versand->stehtAus());
        $this->assertSame(1, $versand->welle());
        $this->assertSame(0, $versand->welle());

        // Eine Adresse, die der Mailer ablehnt: drei Versuche, dann gilt sie als fehlgeschlagen
        DB::transaction(function () use ($id): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
            $n = (array) DB::table('nachricht')->where('aussendung_id', $id)->first();
            unset($n['id'], $n['erzeugt_am'], $n['aussendung_id']);
            DB::table('nachricht')->insert(['ziel' => 'keine adresse'] + $n);
        });
        foreach ([0, 0, 0] as $erwartet) {
            $this->assertSame($erwartet, $versand->welle());
        }
        $this->assertFalse($versand->stehtAus());
        $this->assertSame(3, DB::table('nachricht_zustellung')->where('ereignis', 'fehlgeschlagen')->count());
        $this->assertCount(3, $this->postausgang());
    }

    #[Test]
    public function die_datenbank_verhindert_doppelten_versand(): void
    {
        $this->aussendung(['eva@example.org']);
        $nachricht = (int) DB::table('nachricht')->value('id');

        $this->expectException(QueryException::class);
        DB::transaction(function () use ($nachricht): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Test');
            DB::table('nachricht_zustellung')->insert(['nachricht_id' => $nachricht, 'ereignis' => 'versendet']);
        });
    }

    /** @param  array<string, mixed>  $parameter */
    private function befehl(string $befehl, array $parameter = []): PendingCommand
    {
        $lauf = $this->artisan($befehl, $parameter);
        $this->assertInstanceOf(PendingCommand::class, $lauf);

        return $lauf;
    }
}
