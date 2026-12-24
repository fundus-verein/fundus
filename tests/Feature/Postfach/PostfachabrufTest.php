<?php

declare(strict_types=1);

namespace Tests\Feature\Postfach;

use App\Dokumente\Dokumente;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use App\Postfach\Abruf;
use App\Postfach\Postfachabruf;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Vereinspostfach abrufen (Fachkonzept 11.6, I36): Mails als Dokumente, doppelt nie, Partner nur als Vorschlag */
final class PostfachabrufTest extends TestCase
{
    use DatabaseTransactions;

    private SpeicherPostfach $postfach;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        $this->postfach = new SpeicherPostfach;
    }

    private function abrufen(): Abruf
    {
        $ergebnis = app(Postfachabruf::class)->abrufen($this->postfach, 'verein');
        $this->assertNotNull($ergebnis);

        return $ergebnis;
    }

    #[Test]
    public function eine_mail_wird_als_dokument_mit_ihren_anlagen_uebernommen(): void
    {
        $this->postfach->hinein(Testmail::roh(anlagen: [
            ['name' => 'rechnung.pdf', 'typ' => 'application/pdf', 'inhalt' => Testmail::PDF],
            ['name' => 'brief.docx', 'typ' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'inhalt' => str_repeat('PK', 40)],
            ['name' => 'logo.png', 'typ' => 'image/png', 'inhalt' => str_repeat('x', 500), 'eingebettet' => true],
        ]));

        $ergebnis = $this->abrufen();

        $this->assertSame([1, 0, 0, null], [$ergebnis->neu, $ergebnis->doppelt, $ergebnis->fehlgeschlagen, $ergebnis->fehler]);
        // Die Mail liegt nach der Übernahme im Ordner „übernommen“, nicht mehr im Eingang
        $this->assertSame([], $this->postfach->eingang);
        $this->assertCount(1, $this->postfach->uebernommen);
        $this->assertTrue($this->postfach->geschlossen);

        $mail = DB::table('eingangsmail')->sole();
        $this->assertSame('m1@example.org', $mail->message_id);
        $this->assertSame('anna@example.org', $mail->absender_adresse);
        $this->assertSame('Anna Müller', $mail->absender_name);
        $this->assertSame('Rechnung Dezember', $mail->betreff);
        $this->assertSame(4711, (int) $mail->uid_validity);
        $this->assertSame('normal', $mail->art);
        $this->assertNull($mail->partner_id);

        // Die Mail selbst: ein Dokument mit Eingangsweg „E-Mail“, als .eml abgelegt, Status „neu“
        $dokument = DB::table('dokument')->where('id', $mail->dokument_id)->sole();
        $this->assertSame('E-Mail', $dokument->eingangsweg);
        $this->assertSame('neu', $dokument->status);
        $version = DB::table('dokument_version')->where('dokument_id', $dokument->id)->sole();
        $this->assertSame('message/rfc822', $version->mime);
        $this->assertSame('rechnung-dezember.eml', $version->dateiname);
        Storage::disk('dokumente')->assertExists(Dokumente::ablagepfad((string) $version->sha256));

        // Das PDF ist ein eigenes Dokument; Word und das kleine eingebettete Bild bleiben nur in der .eml
        $anhaenge = DB::table('eingangsmail_anlage')->where('eingangsmail_id', $mail->id)->orderBy('id')->get()->all();
        $this->assertCount(3, $anhaenge);
        $this->assertNotNull($anhaenge[0]->dokument_id);
        $this->assertSame('E-Mail', DB::table('dokument')->where('id', $anhaenge[0]->dokument_id)->value('eingangsweg'));
        $this->assertNull($anhaenge[1]->dokument_id);
        $this->assertStringContainsString('bleibt in der E-Mail erhalten', (string) $anhaenge[1]->uebersprungen_grund);
        $this->assertNull($anhaenge[2]->dokument_id);
        $this->assertStringContainsString('Signatur', (string) $anhaenge[2]->uebersprungen_grund);

        // Der Lauf steht im Laufprotokoll
        $lauf = DB::table('postfach_lauf')->sole();
        $this->assertSame([1, 0, 0], [(int) $lauf->neu, (int) $lauf->doppelt, (int) $lauf->fehlgeschlagen]);
    }

    #[Test]
    public function dieselbe_mail_entsteht_nie_zweimal(): void
    {
        // Zweimal im Eingang (z. B. weil das Verschieben beim ersten Mal scheiterte), gleiche Message-ID
        $this->postfach->hinein(Testmail::roh());
        $this->postfach->hinein(Testmail::roh());

        $ergebnis = $this->abrufen();

        $this->assertSame([1, 1], [$ergebnis->neu, $ergebnis->doppelt]);
        $this->assertSame(1, DB::table('eingangsmail')->count());
        // Auch die doppelte Mail wird aus dem Eingang geräumt, sonst käme sie bei jedem Lauf wieder
        $this->assertSame([], $this->postfach->eingang);
    }

    #[Test]
    public function ein_zweiter_lauf_findet_nichts_mehr_und_legt_nichts_an(): void
    {
        $this->postfach->hinein(Testmail::roh());
        $this->abrufen();
        $dokumente = DB::table('dokument')->count();

        $zweiter = $this->abrufen();

        $this->assertSame([0, 0], [$zweiter->neu, $zweiter->doppelt]);
        $this->assertSame($dokumente, DB::table('dokument')->count());
    }

    #[Test]
    public function eine_mail_ohne_message_id_wird_ueber_ihre_pruefsumme_erkannt(): void
    {
        $roh = Testmail::roh(messageId: null);
        $this->postfach->hinein($roh);
        $this->postfach->hinein($roh);

        $ergebnis = $this->abrufen();

        $this->assertSame([1, 1], [$ergebnis->neu, $ergebnis->doppelt]);
        $this->assertSame('sha256:'.hash('sha256', $roh), DB::table('eingangsmail')->value('message_id'));
    }

    #[Test]
    public function der_absender_wird_einem_partner_vorgeschlagen_und_gilt_als_ungeprueft(): void
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Anna', 'nachname' => 'Müller'], email: 'Anna@Example.org');
        $this->postfach->hinein(Testmail::roh(anlagen: [['name' => 'r.pdf', 'typ' => 'application/pdf', 'inhalt' => Testmail::PDF]]));

        $this->abrufen();

        // Groß-/Kleinschreibung der Adresse spielt keine Rolle
        $mail = DB::table('eingangsmail')->sole();
        $this->assertSame($partner, (int) $mail->partner_id);
        $this->assertSame('Absenderadresse', $mail->partner_quelle);
        $this->assertNull($mail->partner_geprueft_am, 'Absender lassen sich fälschen: Die Zuordnung ist ungeprüft');
        // Mail und PDF hängen am Partner und erscheinen in seinen Dokumenten
        $this->assertSame(2, DB::table('dokument_bezug')->where('partner_id', $partner)->count());
    }

    #[Test]
    public function eine_adresse_mehrerer_partner_wird_keinem_zugeordnet(): void
    {
        $verwaltung = app(Partnerverwaltung::class);
        $verwaltung->personAnlegen('2020-01-01', ['vorname' => 'Anna', 'nachname' => 'Müller'], email: 'familie@example.org');
        $verwaltung->personAnlegen('2020-01-01', ['vorname' => 'Ben', 'nachname' => 'Müller'], email: 'familie@example.org');
        $this->postfach->hinein(Testmail::roh(von: 'Familie <familie@example.org>'));

        $this->abrufen();

        $this->assertNull(DB::table('eingangsmail')->value('partner_id'));
    }

    #[Test]
    public function ein_unbekannter_absender_bleibt_unbekannt(): void
    {
        $this->postfach->hinein(Testmail::roh(von: 'Unbekannt <niemand@example.net>'));

        $this->abrufen();

        $this->assertNull(DB::table('eingangsmail')->value('partner_id'));
        $this->assertNull(DB::table('eingangsmail')->value('partner_quelle'));
    }

    #[Test]
    public function eine_beendete_adresse_zaehlt_nicht(): void
    {
        $verwaltung = app(Partnerverwaltung::class);
        $partner = $verwaltung->personAnlegen('2020-01-01', ['vorname' => 'Anna', 'nachname' => 'Müller'], email: 'alt@example.org');
        $email = (int) DB::table('email_adresse')->where('partner_id', $partner)->value('id');
        $verwaltung->beenden(Merkmalsgruppe::Email, $email, '2025-01-01', kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->postfach->hinein(Testmail::roh(von: 'Anna <alt@example.org>'));

        $this->abrufen();

        $this->assertNull(DB::table('eingangsmail')->value('partner_id'));
    }

    #[Test]
    public function der_fadenbezug_wird_gespeichert(): void
    {
        $this->postfach->hinein(Testmail::roh(kopf: [
            'In-Reply-To' => '<frage@fundus.test>',
            'References' => '<a@fundus.test> <frage@fundus.test>',
        ]));

        $this->abrufen();

        $mail = DB::table('eingangsmail')->sole();
        $this->assertSame('frage@fundus.test', $mail->in_antwort_auf);
        $this->assertSame('{a@fundus.test,frage@fundus.test}', $mail->referenzen);
    }

    #[Test]
    public function eine_zu_grosse_mail_bleibt_im_eingang_und_haelt_die_anderen_nicht_auf(): void
    {
        config(['postfach.hoechstgroesse_mb' => 1]);
        $gross = $this->postfach->hinein(Testmail::roh(messageId: '<gross@example.org>', anlagen: [
            ['name' => 'scan.pdf', 'typ' => 'application/pdf', 'inhalt' => str_repeat('x', 1_500_000)],
        ]));
        $klein = $this->postfach->hinein(Testmail::roh(messageId: '<klein@example.org>'));

        $ergebnis = $this->abrufen();

        $this->assertSame([1, 1], [$ergebnis->neu, $ergebnis->fehlgeschlagen]);
        $this->assertSame([$gross], array_keys($this->postfach->eingang));
        $this->assertArrayHasKey($klein, $this->postfach->uebernommen);
        $this->assertNull($ergebnis->fehler, 'Ein Fehler einer Mail ist kein Fehler des Laufs');
    }

    #[Test]
    public function eine_mail_die_sich_nicht_lesen_laesst_bleibt_im_eingang(): void
    {
        $kaputt = $this->postfach->hinein(Testmail::roh(messageId: '<kaputt@example.org>'));
        $gut = $this->postfach->hinein(Testmail::roh(messageId: '<gut@example.org>'));
        $this->postfach->holenScheitert[$kaputt] = new \RuntimeException('Server hat die Verbindung beendet');

        $ergebnis = $this->abrufen();

        $this->assertSame([1, 1], [$ergebnis->neu, $ergebnis->fehlgeschlagen]);
        $this->assertSame([$kaputt], array_keys($this->postfach->eingang));
        $this->assertArrayHasKey($gut, $this->postfach->uebernommen);
    }

    /** Fuzzing 30.11.2026 (F2): Diese Mails scheiterten bei jedem Abruf in der Datenbank und blieben für immer im Eingang */
    #[Test]
    public function ungewoehnliche_koepfe_werden_trotzdem_uebernommen(): void
    {
        $roh = fn (string $id, string $kopf): string => "From: a@example.org\r\nSubject: Test\r\nMessage-ID: <{$id}@example.org>\r\n{$kopf}\r\n\r\nText";
        $this->postfach->hinein($roh('jahr0', 'Date: Sat, 1 Jan 0000 00:00:00 +0000'));
        $this->postfach->hinein($roh('zone', 'Date: Sun, 1 Feb 2026 00:00:00 +2027'));
        $this->postfach->hinein($roh('nul', "References: <a@b> <c@\0d>"));

        $ergebnis = $this->abrufen();

        $this->assertSame([3, 0], [$ergebnis->neu, $ergebnis->fehlgeschlagen]);
        $this->assertSame([], array_keys($this->postfach->eingang));
        $this->assertSame('{a@b,c@d}', DB::table('eingangsmail')->where('message_id', 'nul@example.org')->value('referenzen'));
    }

    #[Test]
    public function ein_fehler_des_postfachs_wird_im_laufprotokoll_festgehalten(): void
    {
        $this->postfach->verbindungScheitert = new \RuntimeException('Die Anmeldung am Postfach ist fehlgeschlagen.');

        $ergebnis = $this->abrufen();

        $this->assertSame('Die Anmeldung am Postfach ist fehlgeschlagen.', $ergebnis->fehler);
        $lauf = DB::table('postfach_lauf')->sole();
        $this->assertSame('Die Anmeldung am Postfach ist fehlgeschlagen.', $lauf->fehler);
        $this->assertTrue($this->postfach->geschlossen);
    }

    #[Test]
    public function uebernommene_mails_werden_nach_der_frist_aus_dem_postfach_geraeumt(): void
    {
        $this->postfach->aufraeumenLiefert = 3;

        $ergebnis = $this->abrufen();

        $this->assertSame(3, $ergebnis->aufgeraeumt);
        // Vorgabe 90 Tage: Stichtag ist 90 Tage vor heute, Mitternacht
        $this->assertCount(1, $this->postfach->aufgeraeumtVor);
        $this->assertSame(now()->subDays(90)->toDateString(), $this->postfach->aufgeraeumtVor[0]->format('Y-m-d'));
    }

    #[Test]
    public function null_tage_heisst_nie_loeschen(): void
    {
        app(Vereinsparameter::class)->festlegen('postfach.uebernommen_aufbewahrung_tage', '2026-01-01', 0, kommentar: 'Test', heute: now()->toDateString());

        $this->abrufen();

        $this->assertSame([], $this->postfach->aufgeraeumtVor);
    }
}
