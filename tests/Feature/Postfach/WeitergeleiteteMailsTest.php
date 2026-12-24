<?php

declare(strict_types=1);

namespace Tests\Feature\Postfach;

use App\Kommunikation\Anlassnachrichten;
use App\Kommunikation\Vorlagen;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Postfach\Antworten;
use App\Postfach\Eingangsmails;
use App\Postfach\Mailansicht;
use App\Postfach\Postfachabruf;
use App\Postfach\Ursprungsabsender;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Weitergeleitete Mails (5.12.2026): Kündigungen kommen oft an eine andere Adresse und werden ans Vereinspostfach
 * weitergeleitet. Fundus erkennt den ursprünglichen Absender, prüft ihn gegen die Adressen des Partners und beantwortet die
 * Mail mit dem Zweck der gewählten Vorlage an die Adresse, die Fundus vom Partner kennt. Daten erfunden.
 */
final class WeitergeleiteteMailsTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $schrift;

    private SpeicherPostfach $postfach;

    private int $anna;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-18 10:10');
        Storage::fake('dokumente');
        $this->postfach = new SpeicherPostfach;
        $this->schrift = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($this->schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->schrift);

        $this->anna = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Anna', 'nachname' => 'Müller'], email: 'anna@example.org');
    }

    private function empfangen(string $roh): int
    {
        $this->postfach->hinein($roh);
        $this->assertNotNull(app(Postfachabruf::class)->abrufen($this->postfach, 'verein'));

        return (int) DB::table('eingangsmail')->orderByDesc('id')->value('id');
    }

    /** Weitergeleitet als Text, wie Thunderbird oder Outlook es tun */
    private static function textweiterleitung(): string
    {
        return Testmail::roh(von: 'Sekretariat <sekretariat@schule.example>', betreff: 'WG: Kündigung', messageId: '<w1@schule.example>',
            text: "Zur Info.\n\n-------- Weitergeleitete Nachricht --------\nBetreff: Kündigung\nVon: Anna Müller <Anna@Example.org>\nAn: sekretariat@schule.example\n\nHiermit kündige ich meine Mitgliedschaft.");
    }

    #[Test]
    public function der_ursprungliche_absender_kommt_aus_dem_weitergeleiteten_text(): void
    {
        $inhalt = app(Mailansicht::class)->lesen(self::textweiterleitung());

        $this->assertSame('anna@example.org', app(Ursprungsabsender::class)->adresse($inhalt, 'sekretariat@schule.example', 'WG: Kündigung'));
        // Eine gewöhnliche Mail hat keinen anderen Ursprung
        $this->assertNull(app(Ursprungsabsender::class)->adresse(app(Mailansicht::class)->lesen(Testmail::roh()), 'anna@example.org'));
    }

    #[Test]
    public function der_ursprungliche_absender_kommt_aus_der_angehaengten_originalmail(): void
    {
        $original = Testmail::roh(von: 'Anna Müller <anna@example.org>', betreff: 'Kündigung', messageId: '<o1@example.org>', text: 'Ich kündige.');
        $roh = Testmail::roh(von: 'Sekretariat <sekretariat@schule.example>', betreff: 'Fwd: Kündigung', text: 'Siehe Anlage.',
            anlagen: [['name' => 'Kuendigung.eml', 'typ' => 'message/rfc822', 'inhalt' => $original]]);

        $inhalt = app(Mailansicht::class)->lesen($roh);

        $this->assertSame('anna@example.org', app(Ursprungsabsender::class)->adresse($inhalt, 'sekretariat@schule.example', 'Fwd: Kündigung'));
    }

    #[Test]
    public function eine_weiterleitung_wird_dem_partner_des_ursprunglichen_absenders_vorgeschlagen_und_geprueft(): void
    {
        $id = $this->empfangen(self::textweiterleitung());

        $this->assertSame($this->anna, (int) DB::table('eingangsmail')->where('id', $id)->value('partner_id'));
        $this->assertSame('✓ Ursprünglicher Absender anna@example.org (weitergeleitet von sekretariat@schule.example) ist beim Partner hinterlegt.',
            app(Ursprungsabsender::class)->hinweis($id, $this->anna, (int) $this->schrift->id));

        $ben = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ben', 'nachname' => 'Brandt'], email: 'ben@example.org');
        $this->assertSame('⚠ Ursprünglicher Absender anna@example.org (weitergeleitet von sekretariat@schule.example) ist beim Partner nicht hinterlegt (bekannt: ben@example.org).',
            app(Ursprungsabsender::class)->hinweis($id, $ben, (int) $this->schrift->id));
    }

    #[Test]
    public function die_bestaetigung_geht_als_antwort_mit_eigenem_zweck_an_die_adresse_des_partners(): void
    {
        $id = $this->empfangen(self::textweiterleitung());
        app(Eingangsmails::class)->partnerBestaetigen($id);
        $vorlage = app(Vorlagen::class)->anlegen('kuendigungsbestaetigung', 'email', '2026-01-01', 'Kündigungsbestätigung', 'Ihre Kündigung', "{{briefanrede}},\n\nwir bestätigen.");

        $entwurf = app(Antworten::class)->entwurf($id, $vorlage);
        $this->assertSame('Re: Kündigung', $entwurf['betreff'], 'WG: fällt weg');
        $nachricht = app(Antworten::class)->senden($id, $entwurf['betreff'], $entwurf['text'], $vorlage);

        $zeile = DB::table('nachricht')->where('id', $nachricht)->sole();
        $this->assertSame(['kuendigungsbestaetigung', 'anna@example.org', $id, $this->anna],
            [$zeile->zweck, $zeile->ziel, (int) $zeile->eingangsmail_id, (int) $zeile->partner_id], 'Zweck der Vorlage, Adresse aus Fundus, nicht die weiterleitende');

        $this->expectExceptionMessage('schon beantwortet');
        app(Antworten::class)->senden($id, 'Re: x', 'Noch einmal', $vorlage);
    }

    #[Test]
    public function betrifft_beim_einordnen_setzt_auch_den_partner_der_mail(): void
    {
        $id = $this->empfangen(Testmail::roh(von: 'Unbekannt <wer@anders.example>', messageId: '<u1@anders.example>'));
        $dokument = (int) DB::table('eingangsmail')->where('id', $id)->value('dokument_id');
        $this->assertNull(DB::table('eingangsmail')->where('id', $id)->value('partner_id'));

        app(Eingangsmails::class)->ausEinordnen($dokument, $this->anna);

        $mail = DB::table('eingangsmail')->where('id', $id)->sole();
        $this->assertSame($this->anna, (int) $mail->partner_id);
        $this->assertNotNull($mail->partner_geprueft_am, 'Ein Mensch hat gewählt: damit bestätigt');

        // Eine bestätigte Zuordnung ändert Einordnen nicht still
        $ben = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ben', 'nachname' => 'Brandt']);
        app(Eingangsmails::class)->ausEinordnen($dokument, $ben);
        $this->assertSame($this->anna, (int) DB::table('eingangsmail')->where('id', $id)->value('partner_id'));
    }

    /** Auch die automatische Kündigungsbestätigung (Anlass „kuendigung“ auf automatisch) antwortet auf die Kündigungsmail */
    #[Test]
    public function die_automatische_bestaetigung_antwortet_auf_die_mail(): void
    {
        $id = $this->empfangen(self::textweiterleitung());
        app(Eingangsmails::class)->partnerBestaetigen($id);
        app(Vorlagen::class)->anlegen('kuendigungsbestaetigung', 'email', '2026-01-01', 'Kündigungsbestätigung', 'Ihre Kündigung', "{{briefanrede}},\n\nwir bestätigen.");

        $ergebnis = app(Anlassnachrichten::class)->kuendigungsbestaetigung((int) $this->schrift->id, $this->anna, eingangsmailId: $id);

        $zeile = DB::table('nachricht')->where('id', $ergebnis['nachricht_id'])->sole();
        $this->assertSame(['kuendigungsbestaetigung', 'email', 'anna@example.org', $id, 'w1@schule.example'],
            [$zeile->zweck, $zeile->kanal, $zeile->ziel, (int) $zeile->eingangsmail_id, $zeile->in_antwort_auf]);
    }
}
