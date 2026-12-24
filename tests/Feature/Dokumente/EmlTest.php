<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Sammelablage;
use App\Dokumente\Sammelergebnis;
use App\Filament\Dokumentvorschau;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Models\Dokument;
use App\Partner\Partnerverwaltung;
use App\Postfach\Mailablage;
use App\Postfach\Postfachabruf;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Postfach\SpeicherPostfach;
use Tests\Feature\Postfach\Testmail;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * E-Mails (.eml) im DMS (Fachkonzept 11.6, 11.7, 24.11.2026): überall lesbar ansehen, hochladen wie
 * eine Mail aus dem Postfach, Anlagen als eigene Dokumente, jede Mail nur einmal. Daten erfunden.
 */
final class EmlTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    /** @var list<string> */
    private array $aufraeumen = [];

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        $this->travelTo('2027-02-10 10:00');
        $this->anmelden(Rolle::Schriftfuehrung, Rolle::Kasse);
    }

    protected function tearDown(): void
    {
        foreach ($this->aufraeumen as $pfad) {
            @unlink($pfad);
        }
        parent::tearDown();
    }

    private function datei(string $inhalt): string
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'eml');
        file_put_contents($pfad, $inhalt);

        return $this->aufraeumen[] = $pfad;
    }

    private static function rechnungsmail(string $messageId = '<rechnung-7@example.org>'): string
    {
        return Testmail::roh(von: 'Druckerei Beispiel <buchhaltung@example.org>', betreff: 'Ihre Rechnung Nr. 7', messageId: $messageId,
            text: 'Guten Tag, anbei die Rechnung für die Flyer.', anlagen: [
                ['name' => 'rechnung-7.pdf', 'typ' => 'application/pdf', 'inhalt' => Testmail::PDF],
                ['name' => 'agb.docx', 'typ' => 'application/msword', 'inhalt' => 'WORD'],
            ]);
    }

    /** @param list<array{pfad: string, name: string}> $dateien */
    private function hochladen(array $dateien, ?int $partner = null): Sammelergebnis
    {
        return app(Sammelablage::class)->ablegen($dateien, Eingangsweg::Upload, '2027-02-10', partnerId: $partner);
    }

    #[Test]
    public function eine_hochgeladene_eml_wird_wie_eine_mail_aus_dem_postfach_abgelegt(): void
    {
        $ergebnis = $this->hochladen([['pfad' => $this->datei(self::rechnungsmail()), 'name' => 'Rechnung.eml']]);

        $this->assertSame([], $ergebnis->uebersprungen);
        $mail = DB::table('eingangsmail')->where('message_id', 'rechnung-7@example.org')->sole();
        $this->assertSame(Mailablage::HOCHGELADEN, $mail->postfach);
        $this->assertNull($mail->uid);
        $this->assertSame('buchhaltung@example.org', $mail->absender_adresse);
        $this->assertSame([(int) $mail->dokument_id], $ergebnis->angelegt);

        // Die .eml bleibt das Original, unverändert und mit ihrem eigenen Typ
        $version = DB::table('dokument_version')->where('dokument_id', $mail->dokument_id)->sole();
        $this->assertSame(Dokumente::MAIL_TYP, $version->mime);
        $this->assertSame(hash('sha256', self::rechnungsmail()), $version->sha256);
        $dokument = DB::table('dokument')->where('id', $mail->dokument_id)->sole();
        $this->assertSame('E-Mail: Ihre Rechnung Nr. 7', $dokument->titel);
        $this->assertSame(Eingangsweg::Upload->value, $dokument->eingangsweg);

        // Die PDF-Anlage ist ein eigenes Dokument (Entscheidung „wie beim Postfach“), Word bleibt in der Mail
        $pdf = DB::table('eingangsmail_anlage')->where('eingangsmail_id', $mail->id)->where('dateiname', 'rechnung-7.pdf')->sole();
        $word = DB::table('eingangsmail_anlage')->where('eingangsmail_id', $mail->id)->where('dateiname', 'agb.docx')->sole();
        $this->assertNotNull($pdf->dokument_id);
        $this->assertNull($word->dokument_id);
        $this->assertStringContainsString('bleibt in der E-Mail erhalten', (string) $word->uebersprungen_grund);
    }

    #[Test]
    public function dieselbe_mail_gibt_es_nur_einmal_auch_aus_einem_anderen_programm_gesichert(): void
    {
        $this->hochladen([['pfad' => $this->datei(self::rechnungsmail()), 'name' => 'a.eml']]);
        // Andere Bytes (Thunderbird hängt eine Kopfzeile an), gleiche Message-ID
        $ergebnis = $this->hochladen([['pfad' => $this->datei("X-Mozilla-Status: 0001\r\n".self::rechnungsmail()), 'name' => 'b.eml']]);

        $this->assertSame([], $ergebnis->angelegt);
        $this->assertStringContainsString('gleiche Message-ID', $ergebnis->uebersprungen['b.eml']);
        $this->assertSame(1, DB::table('eingangsmail')->where('message_id', 'rechnung-7@example.org')->count());
    }

    #[Test]
    public function eine_mail_aus_dem_postfach_laesst_sich_nicht_noch_einmal_hochladen(): void
    {
        $postfach = new SpeicherPostfach;
        $postfach->hinein(self::rechnungsmail());
        app(Postfachabruf::class)->abrufen($postfach, 'verein');

        $ergebnis = $this->hochladen([['pfad' => $this->datei(self::rechnungsmail()), 'name' => 'gesichert.eml']]);

        $this->assertArrayHasKey('gesichert.eml', $ergebnis->uebersprungen);
    }

    #[Test]
    public function am_partner_hochgeladen_gilt_die_zuordnung_als_geprueft(): void
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Hochlade']);

        $this->hochladen([['pfad' => $this->datei(self::rechnungsmail()), 'name' => 'mail.eml']], $partner);

        $mail = DB::table('eingangsmail')->where('message_id', 'rechnung-7@example.org')->sole();
        $this->assertSame($partner, (int) $mail->partner_id);
        $this->assertSame('manuell', $mail->partner_quelle);
        $this->assertNotNull($mail->partner_geprueft_am);
        $this->assertTrue(DB::table('dokument_bezug')->where('dokument_id', $mail->dokument_id)->where('partner_id', $partner)->exists());
    }

    #[Test]
    public function eine_eml_auch_in_einer_zip_und_eine_textdatei_ist_keine_mail(): void
    {
        $zip = $this->datei('');
        $archiv = new \ZipArchive;
        $archiv->open($zip, \ZipArchive::OVERWRITE);
        $archiv->addFromString('Mails/rechnung.eml', self::rechnungsmail());
        $archiv->addFromString('notiz.eml', "Einkaufszettel\nMilch\n");
        $archiv->close();

        $ergebnis = $this->hochladen([['pfad' => $zip, 'name' => 'mails.zip']]);

        $this->assertCount(1, $ergebnis->angelegt);
        $this->assertTrue(DB::table('eingangsmail')->where('message_id', 'rechnung-7@example.org')->exists());
        $this->assertArrayHasKey('mails.zip › notiz.eml', $ergebnis->uebersprungen);
    }

    #[Test]
    public function erkennt_eine_mail_am_inhalt(): void
    {
        $this->assertTrue(Mailablage::istMail($this->datei(self::rechnungsmail()), 'x.eml'));
        $this->assertFalse(Mailablage::istMail($this->datei("Subject: nur eine Zeile\n\nText"), 'x.eml'));
    }

    #[Test]
    public function die_vorschau_zeigt_die_mail_statt_des_hinweises_fuer_xml(): void
    {
        $this->hochladen([['pfad' => $this->datei(self::rechnungsmail()), 'name' => 'Rechnung.eml']]);
        $mail = DB::table('eingangsmail')->where('message_id', 'rechnung-7@example.org')->sole();
        $pdf = (int) DB::table('eingangsmail_anlage')->where('eingangsmail_id', $mail->id)->whereNotNull('dokument_id')->value('dokument_id');

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table((int) $mail->dokument_id))
            ->assertMountedActionModalSee(['buchhaltung@example.org', 'Ihre Rechnung Nr. 7', 'anbei die Rechnung für die Flyer', 'rechnung-7.pdf', 'agb.docx', '(Dokument '.$pdf.')'])
            ->assertMountedActionModalDontSee('keine Vorschau');
    }

    #[Test]
    public function auch_eine_erledigte_mail_zeigt_sich_in_der_reinen_ansicht(): void
    {
        // 4.12.2026: Erledigte Dokumente öffnen die reine Ansicht (Dokumentliste::ansicht), und die kannte keine Mail
        $this->hochladen([['pfad' => $this->datei(self::rechnungsmail()), 'name' => 'Rechnung.eml']]);
        $dokument = (int) DB::table('eingangsmail')->where('message_id', 'rechnung-7@example.org')->value('dokument_id');
        app(Dokumente::class)->klassifizieren($dokument, 'sonstiges');
        $this->assertFalse((bool) Dokument::liste()->find($dokument)?->offen);

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($dokument))
            ->assertMountedActionModalSee(['Ihre Rechnung Nr. 7', 'anbei die Rechnung für die Flyer', 'Versionen', 'Weiterleiten']);
    }

    #[Test]
    public function antworten_ohne_partner_an_den_absender_mit_partner_an_den_partner(): void
    {
        // Ohne bestätigten Partner antwortet Fundus neutral an die Absenderadresse (18.12.2026)
        $this->hochladen([['pfad' => $this->datei(self::rechnungsmail()), 'name' => 'Rechnung.eml']]);
        $dokument = (int) DB::table('eingangsmail')->where('message_id', 'rechnung-7@example.org')->value('dokument_id');
        $ohne = Dokumentvorschau::mailknoepfe($dokument, Dokumente::MAIL_TYP);
        $this->assertSame(['mailAntworten', 'mailWeiterleiten', 'mailZuordnen'], array_map(fn ($a): ?string => $a->getName(), $ohne));
        $this->assertStringContainsString('tableAction=antwortenOhnePartner', (string) $ohne[0]->getUrl());

        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Hochlade']);
        $this->hochladen([['pfad' => $this->datei(self::rechnungsmail('<zwei@example.org>')), 'name' => 'z.eml']], $partner);
        $zweite = (int) DB::table('eingangsmail')->where('message_id', 'zwei@example.org')->value('dokument_id');
        $knoepfe = Dokumentvorschau::mailknoepfe($zweite, Dokumente::MAIL_TYP);
        $this->assertSame(['mailAntworten', 'mailWeiterleiten'], array_map(fn ($a): ?string => $a->getName(), $knoepfe));
        $this->assertStringContainsString('tableAction=antworten', (string) $knoepfe[0]->getUrl());
        // Kein Mail-Dokument: keine Knöpfe
        $this->assertSame([], Dokumentvorschau::mailknoepfe($zweite, 'application/pdf'));
    }
}
