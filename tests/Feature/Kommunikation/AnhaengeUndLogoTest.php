<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Gruppen\Gruppen;
use App\Kommunikation\Anhaenge;
use App\Kommunikation\Aussendungen;
use App\Kommunikation\Briefstapel;
use App\Kommunikation\Erscheinungsbild;
use App\Kommunikation\Mailanhaenge;
use App\Kommunikation\PersoenlicheNachrichten;
use App\Kommunikation\Systemnachricht;
use App\Kommunikation\Textsatz;
use App\Kommunikation\Typst;
use App\Kommunikation\Versand;
use App\Kommunikation\Vorlagen;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Once;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mime\Email;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Logo im Mailkopf und Anhänge an Mails und Briefen (Fachkonzept 5.4.0, 11.3, 11.5; 20.11.2026). Daten erfunden.
 */
final class AnhaengeUndLogoTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        Storage::fake('local');
        $this->travelTo('2026-05-04 10:00');
        $konto = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($konto, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($konto);
    }

    /** Ein PNG in der gewünschten Größe, als Datei; liefert den Pfad */
    private function png(int $breite, int $hoehe): string
    {
        $bild = imagecreatetruecolor(max(1, $breite), max(1, $hoehe));
        imagefill($bild, 0, 0, (int) imagecolorallocate($bild, 31, 95, 139));
        $pfad = (string) tempnam(sys_get_temp_dir(), 'logo');
        imagepng($bild, $pfad);

        return $pfad;
    }

    /** Ein echtes PDF mit $seiten Seiten, gesetzt mit Typst (wie es auch der Briefstapel liest) */
    private function pdf(int $seiten, string $titel = 'Tagesordnung'): string
    {
        $quelle = '= '.$titel.str_repeat("\n#pagebreak()\nweiter", $seiten - 1);
        $pfad = (string) tempnam(sys_get_temp_dir(), 'anlage');
        file_put_contents($pfad, Typst::pdf('anlage-test.typ', [], ['anlage-test.typ' => $quelle]));

        return $pfad;
    }

    private function dokument(string $pfad, string $name, string $art = 'schriftverkehr'): int
    {
        return app(Dokumente::class)->ablegen($pfad, $name, pathinfo($name, PATHINFO_FILENAME), Eingangsweg::Upload, '2026-05-04', $art);
    }

    private function logoSetzen(): int
    {
        $logo = $this->dokument($this->png(600, 240), 'logo.png', 'erscheinungsbild');
        app(Vereinsparameter::class)->festlegen('verein.logo', '2026-01-01', $logo, kommentar: 'Test', heute: '2026-05-04');

        return (int) DB::table('dokument_version')->where('dokument_id', $logo)->value('id');
    }

    private function person(?string $email = 'eva@example.org'): int
    {
        return app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Eva', 'nachname' => 'Beispiel'],
            anschrift: ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim'], email: $email);
    }

    private function persoenlicheVorlagen(): void
    {
        foreach (['email', 'brief'] as $kanal) {
            app(Vorlagen::class)->anlegen('persoenlich', $kanal, '2026-01-01', 'Persönlich', '{{betreff}}', "{{briefanrede}},\n\n{{nachrichtentext}}");
        }
    }

    /** @return list<Email> */
    private function postausgang(): array
    {
        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $mails = [];
        foreach ($transport->messages() as $gesendet) {
            $mail = $gesendet->getOriginalMessage();
            $this->assertInstanceOf(Email::class, $mail);
            $mails[] = $mail;
        }

        return $mails;
    }

    /** @return array<string, string> Dateiname => inline|attachment */
    private static function teile(Email $mail): array
    {
        $teile = [];
        foreach ($mail->getAttachments() as $teil) {
            $teile[(string) $teil->getFilename()] = $teil->getPreparedHeaders()->getHeaderBody('Content-Disposition');
        }

        return $teile;
    }

    #[Test]
    public function das_logo_steht_rechts_oben_und_wird_eingebettet_nicht_nachgeladen(): void
    {
        $version = $this->logoSetzen();
        $html = Textsatz::email('<p>Hallo</p>', 'Betreff', '2026-05-04');

        // Die Mail verweist auf die Dokumentversion des Logos; vor dem Logo gab es keins
        $this->assertStringContainsString('src="cid:vereinslogo-'.$version.'.png"', $html);
        $this->assertStringNotContainsString('cid:', Textsatz::email('<p>Hallo</p>', 'Betreff', '2025-12-31'));
        $this->assertDoesNotMatchRegularExpression('/src="https?:/', $html, 'nichts von einem Server');

        // Für die Mail verkleinert: 96 Pixel hoch statt 240
        $logo = Erscheinungsbild::mailLogoAusVersion($version);
        $this->assertNotNull($logo);
        $this->assertSame([240, 96], array_slice((array) getimagesizefromstring($logo['inhalt']), 0, 2));

        // Im Browser (Vorschau) als data:-Adresse
        $this->assertStringContainsString('src="data:image/png;base64,', Mailanhaenge::fuerBrowser($html));

        // Systemmails bekommen denselben Rahmen und das Logo als eingebettetes Bild
        app(Systemnachricht::class)->sofort('eva@example.org', 'Ihr Anmeldelink', 'portal.mail.anmeldelink', ['link' => 'https://fundus.example/x', 'minuten' => 15]);
        $mail = $this->postausgang()[0];
        $this->assertStringContainsString('Jetzt anmelden', (string) $mail->getHtmlBody());
        $this->assertSame(['vereinslogo-'.$version.'.png'], array_keys(self::teile($mail)));
        $this->assertStringStartsWith('inline', self::teile($mail)['vereinslogo-'.$version.'.png']);
    }

    #[Test]
    public function persoenliche_mail_mit_hochgeladenem_und_gewaehltem_anhang(): void
    {
        $this->logoSetzen();
        $this->persoenlicheVorlagen();
        $partner = $this->person();
        $satzung = $this->dokument($this->pdf(2, 'Satzung'), 'Satzung.pdf');
        $neu = app(Anhaenge::class)->ablegen([['pfad' => $this->pdf(1), 'name' => 'Tagesordnung.pdf']], $partner);

        $id = app(PersoenlicheNachrichten::class)->senden($partner, 'email', 'Unterlagen', "{{briefanrede}},\n\nanbei die Unterlagen.", null, [$satzung, ...$neu], $neu, sofort: true);

        // Momentaufnahme: genau diese Versionen in dieser Reihenfolge
        $this->assertSame(['Satzung.pdf', 'Tagesordnung.pdf'], DB::table('nachricht_anlage')->join('dokument_version', 'dokument_version.id', '=', 'nachricht_anlage.dokument_version_id')
            ->where('nachricht_id', $id)->orderBy('reihenfolge')->pluck('dateiname')->all());
        // Hochgeladenes ist ein Dokument der Ablage mit Bezug zur Person
        $this->assertTrue(DB::table('dokument_bezug')->where(['dokument_id' => $neu[0], 'partner_id' => $partner])->exists());

        app(Versand::class)->welle();
        $teile = self::teile($this->postausgang()[0]);
        $this->assertStringStartsWith('attachment', $teile['Satzung.pdf']);
        $this->assertStringStartsWith('attachment', $teile['Tagesordnung.pdf']);
        $this->assertCount(3, $teile, 'zwei Anhänge und das Logo');
    }

    #[Test]
    public function anhaenge_nur_was_man_sehen_darf_und_nicht_zu_gross(): void
    {
        $this->persoenlicheVorlagen();
        $partner = $this->person();
        // Einen Kontoauszug sieht die Schriftführung nicht
        $auszug = $this->dokument($this->pdf(1, 'Auszug'), 'Auszug.pdf', 'kontoauszug');
        try {
            app(PersoenlicheNachrichten::class)->senden($partner, 'email', 'Test', 'Text', null, [$auszug]);
            $this->fail('Ein nicht sichtbares Dokument hätte abgelehnt werden müssen.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('nicht sehen', $e->getMessage());
        }

        // Zusammen höchstens so groß wie der Vereinsparameter (hier 1 MB)
        app(Vereinsparameter::class)->festlegen('kommunikation.anhaenge_hoechstgroesse_mb', '2026-01-01', 1, kommentar: 'Test', heute: '2026-05-04');
        $gross = (string) tempnam(sys_get_temp_dir(), 'gross');
        file_put_contents($gross, $this->pdfInhalt().str_repeat('%', 1_200_000));
        $dok = $this->dokument($gross, 'Gross.pdf');
        $this->expectExceptionMessage('höchstens 1 MB');
        app(PersoenlicheNachrichten::class)->senden($partner, 'email', 'Test', 'Text', null, [$dok]);
    }

    private function pdfInhalt(): string
    {
        return (string) file_get_contents($this->pdf(1));
    }

    #[Test]
    public function brief_nimmt_nur_pdf_und_der_briefstapel_druckt_sie_dahinter(): void
    {
        $this->persoenlicheVorlagen();
        $partner = $this->person();
        $bild = $this->dokument($this->png(10, 10), 'Foto.png');
        try {
            app(PersoenlicheNachrichten::class)->senden($partner, 'brief', 'Urkunde', 'anbei.', null, [$bild]);
            $this->fail('Ein Bild an einem Brief hätte abgelehnt werden müssen.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('nur PDF', $e->getMessage());
        }

        $anlage = $this->dokument($this->pdf(2), 'Tagesordnung.pdf');
        $id = app(PersoenlicheNachrichten::class)->senden($partner, 'brief', 'Einladung', 'anbei die Tagesordnung.', null, [$anlage], sofort: true);

        // Auch die Datenbank lässt an einem Brief nur PDF zu
        try {
            DB::transaction(fn () => DB::table('nachricht_anlage')->insert([
                'nachricht_id' => $id, 'dokument_version_id' => DB::table('dokument_version')->where('dokument_id', $bild)->value('id'), 'reihenfolge' => 2,
            ]));
            $this->fail('Die Datenbank hätte das Bild abweisen müssen.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('nur PDF', $e->getMessage());
        }

        $stapel = app(Briefstapel::class)->erstellen(null);
        $pdf = (string) tempnam(sys_get_temp_dir(), 'stapel');
        file_put_contents($pdf, app(Briefstapel::class)->datei($stapel));
        // Liste zum Abhaken (1) + Brief (1) + zwei Seiten Anlage
        $this->assertMatchesRegularExpression('/^Pages:\s+4$/m', Process::run(['pdfinfo', $pdf])->output());
    }

    #[Test]
    public function aussendung_nimmt_die_festen_anhaenge_der_vorlage_und_briefe_nur_die_pdf(): void
    {
        $satzung = $this->dokument($this->pdf(1, 'Satzung'), 'Satzung.pdf');
        $foto = $this->dokument($this->png(10, 10), 'Foto.png');
        $email = app(Vorlagen::class)->anlegen('einladung_mv', 'email', '2026-01-01', 'Einladung', 'Einladung', '{{briefanrede}}', [$satzung, $foto]);
        $brief = app(Vorlagen::class)->anlegen('einladung_mv', 'brief', '2026-01-01', 'Einladung', 'Einladung', '{{briefanrede}}', [$satzung]);

        $art = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Mitglied', true, true);
        $mitMail = $this->person();
        $ohneMail = $this->person(email: null);
        foreach ([$mitMail, $ohneMail] as $p) {
            app(Mitgliederverwaltung::class)->aufnehmen($p, '2020-01-01', $art);
        }
        $gruppe = app(Gruppen::class)->anlegen('Alle', '2020-01-01');
        app(Gruppen::class)->aufnehmen($gruppe, [$mitMail, $ohneMail], '2020-01-01');

        $aussendung = app(Aussendungen::class)->vorbereiten('einladung_mv', 'MV', ['gruppe' => $gruppe], ['email' => $email, 'brief' => $brief], '2026-05-04', '2026-05-04');
        $this->assertCount(2, app(Anhaenge::class)->derAussendung($aussendung), 'feste Anhänge beider Vorlagen, jedes Dokument einmal');

        app(Aussendungen::class)->freigeben($aussendung);
        $anzahl = fn (string $kanal): int => DB::table('nachricht_anlage')->join('nachricht', 'nachricht.id', '=', 'nachricht_anlage.nachricht_id')
            ->where(['nachricht.aussendung_id' => $aussendung, 'nachricht.kanal' => $kanal])->count();
        $this->assertSame(2, $anzahl('email'));
        $this->assertSame(1, $anzahl('brief'), 'Briefempfänger bekommen nur das PDF');
    }

    #[Test]
    public function mail_dialog_belegt_die_festen_anhaenge_der_vorlage_vor(): void
    {
        $satzung = $this->dokument($this->pdf(1, 'Satzung'), 'Satzung.pdf');
        app(Vorlagen::class)->anlegen('persoenlich', 'email', '2026-01-01', 'Persönlich', '{{betreff}}', "{{briefanrede}},\n\n{{nachrichtentext}}", [$satzung]);
        $partner = $this->person();
        Filament::setCurrentPanel('verwaltung');

        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->mountAction('mailSchreiben')
            ->assertSchemaStateSet(['anhaenge' => [$satzung]])
            ->setActionData(['betreff' => 'Satzung', 'text' => 'anbei.'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame(1, DB::table('nachricht_anlage')->count());
    }

    #[Test]
    public function portal_und_formulare_zeigen_das_logo_nur_wenn_eines_gilt(): void
    {
        $this->withViewErrors([]);
        $this->assertNull(Erscheinungsbild::webLogo('2026-05-04'));
        $this->assertStringNotContainsString('<img', $this->blade('<x-portal-rahmen>x</x-portal-rahmen>')->__toString());

        $this->logoSetzen();

        $this->assertNull(Erscheinungsbild::webLogo('2025-12-31'), 'Das Logo gilt erst ab 2026');
        foreach (['portal', 'formular'] as $rahmen) {
            $this->blade("<x-{$rahmen}-rahmen>x</x-{$rahmen}-rahmen>")->assertSee('<img src="data:image/png;base64,', false);
        }
    }

    #[Test]
    public function favicon_im_portal_ist_das_logo_quadratisch_die_verwaltung_behaelt_das_f(): void
    {
        $this->withViewErrors([]);
        $this->assertNull(Erscheinungsbild::favicon('2026-05-04'));
        $this->blade('<x-portal-rahmen>x</x-portal-rahmen>')->assertSee('favicon.svg', false);

        $this->logoSetzen();

        // 600 × 240 wird mittig in ein durchsichtiges Quadrat gesetzt, nicht verzerrt
        $favicon = (string) Erscheinungsbild::favicon('2026-05-04');
        $this->assertStringStartsWith('data:image/png;base64,', $favicon);
        $bild = imagecreatefromstring((string) base64_decode(substr($favicon, strlen('data:image/png;base64,'))));
        $this->assertNotFalse($bild);
        $this->assertSame([64, 64], [imagesx($bild), imagesy($bild)]);
        $this->assertSame(127, (imagecolorat($bild, 0, 0) >> 24) & 0x7F, 'Rand durchsichtig');
        $this->assertSame(0, (imagecolorat($bild, 32, 32) >> 24) & 0x7F, 'Mitte deckend');

        foreach (['portal', 'formular'] as $rahmen) {
            $this->blade("<x-{$rahmen}-rahmen>x</x-{$rahmen}-rahmen>")
                ->assertSee('<link rel="icon" href="data:image/png;base64,', false)
                ->assertDontSee('favicon.svg', false);
        }

        // Verwaltung: Logo oben links neben „Fundus“, Favicon bleibt das Fundus-Symbol
        $this->get('/verwaltung')->assertOk()
            ->assertSee('<img src="data:image/png;base64,', false)
            ->assertSee('favicon.svg', false);
    }

    #[Test]
    public function anmeldeseite_der_verwaltung_zeigt_das_logo_wenn_eines_gilt(): void
    {
        auth()->logout();
        $this->get('/verwaltung/login')->assertOk()->assertSee('Fundus')->assertDontSee('<img src="data:image/png', false);

        $this->logoSetzen();
        // once() hält die Marke je Anfrage fest; im Test laufen beide Anfragen im selben Prozess
        Once::flush();

        $this->get('/verwaltung/login')->assertOk()->assertSee('<img src="data:image/png;base64,', false);
    }
}
