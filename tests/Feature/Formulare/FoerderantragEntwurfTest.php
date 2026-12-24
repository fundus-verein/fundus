<?php

declare(strict_types=1);

namespace Tests\Feature\Formulare;

use App\Antraege\Antragsarten;
use App\Dokumente\Dokumente;
use App\Filament\Seiten\Vorstand\Antragsakte;
use App\Formulare\Anlagen;
use App\Formulare\Foerderantragsentwuerfe;
use App\Formulare\Formulareingaenge;
use App\Formulare\Formularschutz;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Förderantrag online: Entwurf speichern, Anlagen hochladen, einreichen (Fachkonzept 13.3, 15.4) */
final class FoerderantragEntwurfTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    /** Ein gültiges 1×1-PNG */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** @var list<array{an: string, text: string}> */
    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('dokumente');
        Storage::fake('formularanlagen');
        Event::listen(MessageSent::class, function (MessageSent $e): void {
            $an = $e->message->getTo();
            $this->mails[] = ['an' => $an === [] ? '' : $an[0]->getAddress(), 'text' => (string) $e->message->getHtmlBody()];
        });
        $this->parameter('formulare.foerderantrag_aktiv', true);
        $this->parameter('verein.impressum', "Förderverein Testschule e. V.\nMusterweg 1");
        $this->parameter('verein.datenschutzhinweise', 'Wir verarbeiten Ihre Angaben nur für den Antrag.');
    }

    private function parameter(string $schluessel, mixed $wert): void
    {
        DB::transaction(function () use ($schluessel, $wert): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen($schluessel, now()->toDateString(), $wert);
        });
    }

    /**
     * @param  array<string, mixed>  $ueberschreiben
     * @return array<string, mixed>
     */
    private function eingabe(array $ueberschreiben = []): array
    {
        return [
            'antragsteller_art' => 'organisation', 'organisation' => 'Grundschule am Park',
            'vorname' => 'Carla', 'nachname' => 'Lehrer', 'email' => 'Carla.Lehrer@Example.org',
            'antragsart_id' => app(Antragsarten::class)->id('projektfoerderung'),
            'titel' => 'Hochbeete für den Schulgarten', 'beschreibung' => 'Vier Hochbeete für die Klassen 3 und 4.',
            'betrag' => '1.234,50', 'datenschutz' => '1',
            Formularschutz::FALLENFELD => '',
            ...$ueberschreiben,
        ];
    }

    /**
     * Als Entwurf speichern, wie es ein Mensch im neuen Formular tut
     *
     * @param  array<string, mixed>  $ueberschreiben
     * @return TestResponse<Response>
     */
    private function entwurfSpeichern(array $ueberschreiben = []): TestResponse
    {
        $stempel = Formularschutz::zeitstempel();
        $this->travel(10)->seconds();

        return $this->post('/formulare/foerderantrag', $this->eingabe([Formularschutz::ZEITFELD => $stempel, 'aktion' => 'entwurf', ...$ueberschreiben]));
    }

    private function token(): string
    {
        $this->assertNotEmpty($this->mails, 'Es ging keine Mail raus');
        $letzte = array_slice($this->mails, -1)[0];
        $this->assertMatchesRegularExpression('#/formulare/foerderantrag/entwurf/[A-Za-z0-9]{48}#', $letzte['text']);

        return substr(Str::after($letzte['text'], '/formulare/foerderantrag/entwurf/'), 0, 48);
    }

    /** Entwurf anlegen (mit allen Pflichtangaben) und den Link zurückgeben */
    private function entwurf(): string
    {
        $this->entwurfSpeichern()->assertRedirect(route('formulare.entwurf-gesendet'));

        return $this->token();
    }

    /**
     * @param  array<string, mixed>  $ueberschreiben
     * @return array<string, mixed> Formularwerte der Entwurfsseite
     */
    private function seite(string $aktion, array $ueberschreiben = []): array
    {
        return $this->eingabe(['aktion' => $aktion, ...$ueberschreiben]);
    }

    private function pdf(string $name = 'angebot.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
    }

    private function png(string $name = 'foto.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, (string) base64_decode(self::PNG, true));
    }

    private function entwurfszeile(): \stdClass
    {
        return DB::table('formularentwurf')->orderByDesc('id')->firstOrFail();
    }

    #[Test]
    public function als_entwurf_speichern_braucht_nur_die_adresse_und_schickt_den_link(): void
    {
        $this->entwurfSpeichern(['titel' => '', 'beschreibung' => '', 'vorname' => '', 'nachname' => '', 'datenschutz' => ''])
            ->assertRedirect(route('formulare.entwurf-gesendet'));

        $entwurf = $this->entwurfszeile();
        $this->assertSame('carla.lehrer@example.org', $entwurf->email);
        $this->assertSame(0, DB::table('formulareingang')->count(), 'Beim Verein ist nichts eingegangen');
        $this->assertCount(1, $this->mails);
        $this->assertSame('carla.lehrer@example.org', $this->mails[0]['an']);
        $this->assertSame(hash('sha256', $this->token()), $entwurf->zugang_hash, 'Nur der Hash steht in der Datenbank');
        $this->assertSame('1234.50', json_decode($entwurf->angaben, true)['betrag']);
    }

    #[Test]
    public function ohne_gueltige_adresse_und_bei_automaten_entsteht_kein_entwurf(): void
    {
        $this->entwurfSpeichern(['email' => 'keine-adresse'])->assertSessionHasErrors(['email']);
        $this->entwurfSpeichern(['email' => 'x@example.org', Formularschutz::FALLENFELD => 'http://spam.example'])
            ->assertRedirect(route('formulare.gesendet'));

        $this->assertSame(0, DB::table('formularentwurf')->count());
        $this->assertSame([], $this->mails);
    }

    #[Test]
    public function je_adresse_hoechstens_drei_entwuerfe_und_keine_weitere_mail(): void
    {
        for ($i = 0; $i < Foerderantragsentwuerfe::HOECHSTENS_JE_ADRESSE + 1; $i++) {
            $this->entwurfSpeichern()->assertRedirect(route('formulare.entwurf-gesendet')); // die Antwort bleibt gleich
        }

        $this->assertSame(Foerderantragsentwuerfe::HOECHSTENS_JE_ADRESSE, DB::table('formularentwurf')->count());
        $this->assertCount(Foerderantragsentwuerfe::HOECHSTENS_JE_ADRESSE, $this->mails);
    }

    #[Test]
    public function der_link_oeffnet_den_entwurf_mit_den_gespeicherten_angaben(): void
    {
        $token = $this->entwurf();

        $this->get("/formulare/foerderantrag/entwurf/{$token}")->assertOk()
            ->assertSee('Hochbeete für den Schulgarten')->assertSee('Grundschule am Park')->assertSee('Antrag einreichen');
        $this->get('/formulare/foerderantrag/entwurf/'.str_repeat('a', 48))->assertStatus(410);

        $this->parameter('formulare.foerderantrag_aktiv', false);
        $this->get("/formulare/foerderantrag/entwurf/{$token}")->assertNotFound();
    }

    #[Test]
    public function weiterbearbeiten_aendert_die_angaben_nicht_die_adresse_und_verlaengert_die_frist(): void
    {
        $token = $this->entwurf();
        $bis = $this->entwurfszeile()->gueltig_bis;
        $this->travel(3)->days();

        $this->post("/formulare/foerderantrag/entwurf/{$token}", $this->seite('speichern', ['titel' => 'Neue Hochbeete', 'email' => 'fremd@example.org']))
            ->assertRedirect("/formulare/foerderantrag/entwurf/{$token}");

        $angaben = json_decode($this->entwurfszeile()->angaben, true);
        $this->assertSame('Neue Hochbeete', $angaben['titel']);
        $this->assertSame('carla.lehrer@example.org', $angaben['email'], 'Die bestätigte Adresse bleibt');
        $this->assertTrue(now()->parse($this->entwurfszeile()->gueltig_bis)->greaterThan(now()->parse($bis)->addDays(2)), 'Jedes Speichern verlängert die Frist');
    }

    #[Test]
    public function anlagen_hochladen_und_entfernen(): void
    {
        $token = $this->entwurf();

        $this->post("/formulare/foerderantrag/entwurf/{$token}", [...$this->seite('speichern'), 'anlagen' => [$this->pdf(), $this->png()]])
            ->assertSessionHasNoErrors();

        $anlagen = DB::table('formulareingang_anlage')->orderBy('id')->get();
        $this->assertSame(['angebot.pdf', 'foto.png'], $anlagen->pluck('dateiname')->all());
        $this->assertSame(['application/pdf', 'image/png'], $anlagen->pluck('mime')->all());
        foreach ($anlagen as $anlage) {
            Storage::disk('formularanlagen')->assertExists((string) $anlage->id);
        }
        $this->assertSame(0, DB::table('dokument')->count(), 'Noch nichts im DMS: Der Antrag ist nicht eingereicht');
        $this->get("/formulare/foerderantrag/entwurf/{$token}")->assertSee('angebot.pdf')->assertSee('foto.png');

        $erste = (int) DB::table('formulareingang_anlage')->orderBy('id')->value('id');
        $this->post("/formulare/foerderantrag/entwurf/{$token}", $this->seite("entfernen_{$erste}"))->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('formulareingang_anlage')->count());
        Storage::disk('formularanlagen')->assertMissing((string) $erste);
    }

    #[Test]
    public function falsche_typen_leere_und_zu_viele_dateien_werden_abgewiesen(): void
    {
        $token = $this->entwurf();
        $dienst = app(Foerderantragsentwuerfe::class);
        $pfad = fn (string $inhalt): string => (string) tap(tempnam(sys_get_temp_dir(), 'anlage'), fn (string $p) => file_put_contents($p, $inhalt));

        // der Typ kommt aus dem Inhalt, nicht aus der Endung
        $html = UploadedFile::fake()->createWithContent('scan.pdf', '<html><script>alert(1)</script></html>');
        $this->post("/formulare/foerderantrag/entwurf/{$token}", [...$this->seite('speichern'), 'anlagen' => [$html]])
            ->assertSessionHasErrors('anlagen');
        $this->assertSame(0, DB::table('formulareingang_anlage')->count());

        foreach ([[$pfad(''), 'leer'], [$pfad(str_repeat('x', 100)), 'Text']] as [$datei, $was]) {
            try {
                $dienst->anlageHinzufuegen($token, $datei, "{$was}.pdf");
                $this->fail("{$was} sollte scheitern");
            } catch (\DomainException) {
                $this->addToAssertionCount(1);
            }
        }

        $gross = $pfad("%PDF-1.4\n".str_repeat('0', Anlagen::MAX_BYTE));
        try {
            $dienst->anlageHinzufuegen($token, $gross, 'gross.pdf');
            $this->fail('Zu große Datei sollte scheitern');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('größer als', $e->getMessage());
        }

        $klein = $pfad("%PDF-1.4\n%%EOF\n");
        for ($i = 0; $i < Anlagen::MAX_ANLAGEN; $i++) {
            $dienst->anlageHinzufuegen($token, $klein, "a{$i}.pdf");
        }
        $this->expectException(\DomainException::class);
        $dienst->anlageHinzufuegen($token, $klein, 'zu-viel.pdf');
    }

    #[Test]
    public function einreichen_ohne_pflichtangaben_meldet_fehler_und_laesst_den_entwurf_stehen(): void
    {
        $token = $this->entwurf();

        $this->post("/formulare/foerderantrag/entwurf/{$token}", $this->seite('einreichen', ['titel' => '', 'datenschutz' => '']))
            ->assertSessionHasErrors(['titel', 'datenschutz']);

        $this->assertSame(0, DB::table('formulareingang')->count());
        $this->assertSame(1, DB::table('formularentwurf')->count());
    }

    #[Test]
    public function einreichen_macht_einen_bestaetigten_eingang_ohne_zweiten_link_und_legt_die_anlagen_im_dms_ab(): void
    {
        $token = $this->entwurf();
        $this->post("/formulare/foerderantrag/entwurf/{$token}", [...$this->seite('speichern'), 'anlagen' => [$this->pdf(), $this->png()]]);
        $dateien = DB::table('formulareingang_anlage')->pluck('id')->all();
        $mailsVorher = count($this->mails);

        $this->post("/formulare/foerderantrag/entwurf/{$token}", $this->seite('einreichen'))->assertRedirect(route('formulare.eingereicht'));

        $eingang = DB::table('formulareingang')->sole();
        $this->assertSame('bestaetigt', $eingang->status);
        $this->assertNotNull($eingang->dokument_id);
        $this->assertCount($mailsVorher, $this->mails, 'Kein zweiter Bestätigungslink');
        $this->assertSame(0, DB::table('formularentwurf')->count(), 'Der Entwurf ist weg');
        foreach ($dateien as $id) {
            Storage::disk('formularanlagen')->assertMissing((string) $id);
        }

        $anlagen = DB::table('formulareingang_anlage')->orderBy('id')->get();
        $this->assertCount(2, $anlagen);
        foreach ($anlagen as $anlage) {
            $this->assertNull($anlage->entwurf_id);
            $this->assertSame((int) $eingang->id, (int) $anlage->eingang_id);
            $dokument = DB::table('dokument')->where('id', $anlage->dokument_id)->sole();
            $this->assertSame('foerderantrag', $dokument->dokumentklasse);
            $this->assertSame('Portal', $dokument->eingangsweg);
            $version = DB::table('dokument_version')->where('dokument_id', $dokument->id)->sole();
            $this->assertSame($anlage->mime, $version->mime);
            Storage::disk('dokumente')->assertExists(Dokumente::ablagepfad($version->sha256));
        }

        // der Link gilt nicht mehr
        $this->get("/formulare/foerderantrag/entwurf/{$token}")->assertStatus(410);
        $this->get('/formulare/eingereicht')->assertOk()->assertSee('eingegangen');
    }

    #[Test]
    public function uebernehmen_haengt_angaben_und_anlagen_an_den_antrag(): void
    {
        $token = $this->entwurf();
        $this->post("/formulare/foerderantrag/entwurf/{$token}", [...$this->seite('speichern'), 'anlagen' => [$this->pdf()]]);
        $this->post("/formulare/foerderantrag/entwurf/{$token}", $this->seite('einreichen'));
        $eingang = DB::table('formulareingang')->sole();

        $antragId = app(Formulareingaenge::class)->alsAntragUebernehmen((int) $eingang->id, null, 'koerperschaft');

        $bezuege = DB::table('dokument_bezug')->where('antrag_id', $antragId)->orderBy('id');
        $this->assertSame(['betrifft', 'Anlage zu'], (clone $bezuege)->pluck('rolle')->all());
        $this->assertSame(
            [(int) $eingang->dokument_id, (int) DB::table('formulareingang_anlage')->value('dokument_id')],
            (clone $bezuege)->pluck('dokument_id')->map(fn (mixed $id): int => (int) $id)->all(),
        );

        // die Akte zeigt sie, mit Download
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Vorstand, '2020-01-01');
        $this->actingAs($user);
        Livewire::test(Antragsakte::class, ['antrag' => $antragId])
            ->assertSee('Dokumente zum Antrag')->assertSee('Anlage zum Förderantrag: angebot.pdf');
    }

    #[Test]
    public function abgelaufene_entwuerfe_werden_mit_den_dateien_geloescht(): void
    {
        $token = $this->entwurf();
        $this->post("/formulare/foerderantrag/entwurf/{$token}", [...$this->seite('speichern'), 'anlagen' => [$this->pdf()]]);
        $id = (int) DB::table('formulareingang_anlage')->value('id');
        $this->assertSame(0, app(Foerderantragsentwuerfe::class)->aufraeumen(), 'Ein frischer Entwurf bleibt');

        $this->travel(15)->days();

        $this->get("/formulare/foerderantrag/entwurf/{$token}")->assertStatus(410);
        $this->assertSame(1, app(Foerderantragsentwuerfe::class)->aufraeumen());
        $this->assertSame(0, DB::table('formularentwurf')->count());
        $this->assertSame(0, DB::table('formulareingang_anlage')->count());
        Storage::disk('formularanlagen')->assertMissing((string) $id);
    }

    #[Test]
    public function die_frist_ist_ein_vereinsparameter(): void
    {
        $this->parameter('formulare.entwurf_tage', 3);
        $this->entwurf();

        $dauer = now()->parse($this->entwurfszeile()->angelegt_am)->diffInDays(now()->parse($this->entwurfszeile()->gueltig_bis), true);
        $this->assertEqualsWithDelta(3, $dauer, 0.1);
    }

    #[Test]
    public function die_datenbank_schuetzt_eingereichte_anlagen_und_verlangt_genau_ein_ziel(): void
    {
        $token = $this->entwurf();
        $this->post("/formulare/foerderantrag/entwurf/{$token}", [...$this->seite('speichern'), 'anlagen' => [$this->pdf()]]);
        $this->post("/formulare/foerderantrag/entwurf/{$token}", $this->seite('einreichen'));
        $id = (int) DB::table('formulareingang_anlage')->value('id');

        foreach ([
            ['delete from formulareingang_anlage where id = ?', 'nie gelöscht'],
            ["update formulareingang_anlage set dateiname = 'x.pdf' where id = ?", 'nicht mehr geändert'],
        ] as [$sql, $teil]) {
            try {
                DB::transaction(fn () => DB::statement($sql, [$id]));
                $this->fail("Sollte scheitern: {$sql}");
            } catch (QueryException $e) {
                $this->assertStringContainsString($teil, $e->getMessage());
            }
        }

        // weder zu einem Entwurf noch zu einem Eingang gehörend, geht nicht
        try {
            DB::transaction(fn () => DB::statement("insert into formulareingang_anlage (dateiname, mime, groesse) values ('a.pdf', 'application/pdf', 5)"));
            $this->fail('Eine Anlage ohne Ziel sollte scheitern');
        } catch (QueryException $e) {
            $this->assertStringContainsString('formulareingang_anlage_entwurf_oder_eingang', $e->getMessage());
        }
    }

    #[Test]
    public function angaben_und_hash_des_entwurfs_stehen_nicht_im_aenderungsprotokoll(): void
    {
        $this->entwurf();

        $json = (string) DB::table('aenderungsprotokoll')->where('tabelle', 'formularentwurf')->orderByDesc('lfd_nr')->value('neu');
        $this->assertStringContainsString('carla.lehrer@example.org', $json);
        $this->assertStringNotContainsString('Hochbeete', $json);
        $this->assertStringNotContainsString($this->entwurfszeile()->zugang_hash, $json);
    }
}
