<?php

declare(strict_types=1);

namespace Tests\Feature\Postfach;

use App\Kommunikation\Vorlagen;
use App\Partner\Partnerverwaltung;
use App\Postfach\Postfachabruf;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Rückläufer und Abwesenheitsnotizen im Vereinspostfach (Fachkonzept 11.3, 11.6). Daten erfunden. */
final class ZustellfehlerTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private SpeicherPostfach $postfach;

    private int $partner;

    private int $nachricht;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-18 10:10');
        Storage::fake('dokumente');
        $this->postfach = new SpeicherPostfach;

        $schrift = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($schrift);

        $this->partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Eva', 'nachname' => 'Rueckl'], email: 'eva@example.org');
        $vorlage = app(Vorlagen::class)->anlegen('einladung_mv', 'email', '2026-01-01', 'Einladung', 'Einladung', 'Hallo {{briefanrede}}');
        $fassung = (int) DB::table('vorlage_fassung')->where('vorlage_id', $vorlage)->value('id');
        DB::transaction(function () use ($fassung): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Test');
            $this->nachricht = (int) DB::table('nachricht')->insertGetId([
                'partner_id' => $this->partner, 'zweck' => 'einladung_mv', 'kanal' => 'email', 'ziel' => 'eva@example.org',
                'vorlage_fassung_id' => $fassung, 'betreff' => 'Einladung', 'inhalt_html' => '<p>Hallo</p>', 'inhalt_text' => 'Hallo',
            ]);
            // Der Versand hat die Kennung des Servers gespeichert, hier mit spitzen Klammern
            DB::table('nachricht_zustellung')->insert(['nachricht_id' => $this->nachricht, 'ereignis' => 'versendet', 'message_id' => '<abc123@fundus.test>']);
        });
    }

    private function abrufen(): void
    {
        $this->assertNotNull(app(Postfachabruf::class)->abrufen($this->postfach, 'verein'));
    }

    private function unzustellbarSeit(): ?string
    {
        return DB::table('email_adresse_zustand as z')->join('email_adresse as a', 'a.id', '=', 'z.email_adresse_id')
            ->where('a.partner_id', $this->partner)->whereRaw('z.gueltig @> ?::date', ['2026-11-18'])->value('z.unzustellbar_seit');
    }

    #[Test]
    public function ein_endgueltiger_ruecklaeufer_markiert_die_adresse_und_die_nachricht(): void
    {
        $this->postfach->hinein(Testmail::zustellbericht('abc123@fundus.test', 'eva@example.org'));

        $this->abrufen();

        $mail = DB::table('eingangsmail')->sole();
        $this->assertSame('zustellfehler', $mail->art);
        $ereignis = DB::table('nachricht_zustellung')->where(['nachricht_id' => $this->nachricht, 'ereignis' => 'unzustellbar'])->sole();
        $this->assertStringContainsString('5.1.1', (string) $ereignis->detail);
        $this->assertStringContainsString('User unknown', (string) $ereignis->detail);
        $this->assertSame('2026-11-18', $this->unzustellbarSeit());
        // Der Rückläufer ist „Sonstiges“ und wartet nicht als neues Dokument auf Sichtung
        $dokument = DB::table('dokument')->where('id', $mail->dokument_id)->sole();
        $this->assertSame(['sonstiges', 'klassifiziert'], [$dokument->dokumentklasse, $dokument->status]);
    }

    #[Test]
    public function ein_zweiter_ruecklaeufer_zur_selben_nachricht_aendert_nichts_mehr(): void
    {
        $this->postfach->hinein(Testmail::zustellbericht('abc123@fundus.test', 'eva@example.org'));
        $this->postfach->hinein(Testmail::zustellbericht('abc123@fundus.test', 'eva@example.org', status: '5.2.2'));

        $this->abrufen();

        $this->assertSame(2, DB::table('eingangsmail')->where('art', 'zustellfehler')->count());
        $this->assertSame(1, DB::table('nachricht_zustellung')->where('ereignis', 'unzustellbar')->count());
        $this->assertSame(1, DB::table('email_adresse_zustand')->whereNotNull('unzustellbar_seit')->count());
    }

    #[Test]
    public function eine_vorlaeufige_verzoegerung_sperrt_nichts(): void
    {
        $this->postfach->hinein(Testmail::zustellbericht('abc123@fundus.test', 'eva@example.org', status: '4.2.2', aktion: 'delayed'));

        $this->abrufen();

        $this->assertSame('zustellfehler', DB::table('eingangsmail')->value('art'));
        $this->assertSame(0, DB::table('nachricht_zustellung')->where('ereignis', 'unzustellbar')->count());
        $this->assertNull($this->unzustellbarSeit());
    }

    #[Test]
    public function ein_bericht_zu_einer_unbekannten_nachricht_sperrt_nichts(): void
    {
        // Gefälschter Bericht: Die Kennung stammt nicht von Fundus, die Adresse im Bericht zählt nicht
        $this->postfach->hinein(Testmail::zustellbericht('geraten@fundus.test', 'eva@example.org'));

        $this->abrufen();

        $this->assertSame(0, DB::table('nachricht_zustellung')->where('ereignis', 'unzustellbar')->count());
        $this->assertNull($this->unzustellbarSeit());
    }

    #[Test]
    public function eine_mail_vom_postmaster_ohne_zustellbericht_bleibt_ein_fall_fuer_menschen(): void
    {
        $this->postfach->hinein(Testmail::roh(von: 'Mail Delivery System <MAILER-DAEMON@mx.example.net>', betreff: 'Warnung', kopf: ['In-Reply-To' => '<abc123@fundus.test>']));

        $this->abrufen();

        $this->assertSame('zustellfehler', DB::table('eingangsmail')->value('art'));
        $this->assertNull($this->unzustellbarSeit());
    }

    #[Test]
    public function abwesenheitsnotizen_und_automatik_werden_erkannt_und_sperren_nichts(): void
    {
        $this->postfach->hinein(Testmail::roh(messageId: '<a1@example.org>', betreff: 'Urlaub', kopf: ['Auto-Submitted' => 'auto-replied']));
        $this->postfach->hinein(Testmail::roh(messageId: '<a2@example.org>', betreff: 'Automatische Antwort: Einladung'));
        $this->postfach->hinein(Testmail::roh(messageId: '<a3@example.org>', betreff: 'Rundbrief', kopf: ['Precedence' => 'bulk']));
        $this->postfach->hinein(Testmail::roh(messageId: '<a4@example.org>', betreff: 'Frage', kopf: ['Auto-Submitted' => 'no']));

        $this->abrufen();

        $arten = DB::table('eingangsmail')->orderBy('message_id')->pluck('art', 'message_id')->all();
        $this->assertSame(['a1@example.org' => 'abwesenheit', 'a2@example.org' => 'abwesenheit', 'a3@example.org' => 'automatisch', 'a4@example.org' => 'normal'], $arten);
        // Nur die normale Mail wartet auf Sichtung
        $this->assertSame(1, DB::table('dokument')->where('status', 'neu')->count());
        $this->assertNull($this->unzustellbarSeit());
    }
}
