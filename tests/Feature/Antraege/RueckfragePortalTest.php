<?php

declare(strict_types=1);

namespace Tests\Feature\Antraege;

use App\Antraege\Antraege;
use App\Antraege\Antragsarten;
use App\Antraege\Antragsstatus;
use App\Antraege\Rueckfragezugang;
use App\Filament\Seiten\Vorstand\Antragsakte;
use App\Partner\Partnerverwaltung;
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
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Antragstellerzugang: Rückfrage per E-Mail-Link beantworten, auch als Nichtmitglied (Fachkonzept 13.5, 15.3) */
final class RueckfragePortalTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    /** @var list<array{an: string, text: string}> */
    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('dokumente');
        Event::listen(MessageSent::class, function (MessageSent $e): void {
            $an = $e->message->getTo();
            $this->mails[] = ['an' => $an === [] ? '' : $an[0]->getAddress(), 'text' => (string) $e->message->getHtmlBody()];
        });
    }

    private function antrag(?string $email = 'Schule@Example.org'): int
    {
        $schule = app(Partnerverwaltung::class)->organisationAnlegen('2026-01-01', ['name' => 'Grundschule Portal'], null, $email);
        $id = app(Antraege::class)->erfassen($schule, app(Antragsarten::class)->id('projektfoerderung'), now()->toDateString(), 'koerperschaft',
            'Werkbank', 'Eine Werkbank für den Werkraum.', '600.00');
        app(Antraege::class)->statusWechseln($id, Antragsstatus::InVorpruefung, null);

        return $id;
    }

    /**
     * Rückfrage stellen und den Link verschicken, wie es die Antragsakte tut; zurück kommen Rückfrage-ID und Link
     *
     * @return array{0: int, 1: string}
     */
    private function rueckfrage(int $antrag): array
    {
        $rueckfrage = app(Antraege::class)->rueckfrageStellen($antrag, 'Gibt es ein zweites Angebot?', now()->toDateString());
        $this->assertTrue(app(Rueckfragezugang::class)->versenden($rueckfrage));
        $text = array_slice($this->mails, -1)[0]['text'];
        $this->assertMatchesRegularExpression('#/formulare/rueckfrage/[A-Za-z0-9]{48}#', $text);

        return [$rueckfrage, substr(Str::after($text, '/formulare/rueckfrage/'), 0, 48)];
    }

    private function pdf(string $name = 'angebot.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
    }

    #[Test]
    public function die_rueckfrage_geht_mit_link_an_die_adresse_des_antragstellers(): void
    {
        [$rueckfrage, $token] = $this->rueckfrage($this->antrag());

        $this->assertSame('schule@example.org', $this->mails[0]['an']);
        $this->assertStringContainsString('Gibt es ein zweites Angebot?', $this->mails[0]['text']);
        $zugang = DB::table('rueckfrage')->where('id', $rueckfrage)->sole();
        $this->assertSame(hash('sha256', $token), $zugang->zugang_hash, 'Nur der Hash steht in der Datenbank');
        $json = (string) DB::table('aenderungsprotokoll')->where('tabelle', 'rueckfrage')->where('aktion', 'UPDATE')->orderByDesc('lfd_nr')->value('neu');
        $this->assertStringNotContainsString($zugang->zugang_hash, $json);
    }

    #[Test]
    public function ohne_adresse_gibt_es_keinen_link(): void
    {
        $rueckfrage = app(Antraege::class)->rueckfrageStellen($this->antrag(null), 'Frage?', now()->toDateString());

        $this->assertFalse(app(Rueckfragezugang::class)->versenden($rueckfrage));
        $this->assertSame([], $this->mails);
        $this->assertSame(0, DB::table('rueckfrage')->whereNotNull('zugang_versendet_am')->count());
    }

    #[Test]
    public function der_link_zeigt_nur_diese_rueckfrage_und_antwortet_erst_per_post(): void
    {
        [, $token] = $this->rueckfrage($this->antrag());

        $this->get("/formulare/rueckfrage/{$token}")->assertOk()->assertSee('Gibt es ein zweites Angebot?')->assertSee('Werkbank')->assertSee('Antwort senden');
        $this->assertSame(0, DB::table('rueckfrage_antwort')->count(), 'Ansehen ändert nichts');
        $this->get('/formulare/rueckfrage/'.str_repeat('a', 48))->assertStatus(410);
    }

    #[Test]
    public function die_antwort_mit_anlagen_geht_als_portal_antwort_ein_und_oeffnet_den_antrag_wieder(): void
    {
        $antrag = $this->antrag();
        [$rueckfrage, $token] = $this->rueckfrage($antrag);
        $this->assertSame(Antragsstatus::Unvollstaendig, app(Antraege::class)->status($antrag));

        $this->post("/formulare/rueckfrage/{$token}", ['antwort' => 'Ja, siehe Anlage.', 'anlagen' => [$this->pdf()]])
            ->assertRedirect("/formulare/rueckfrage/{$token}");

        $antwort = DB::table('rueckfrage_antwort')->where('rueckfrage_id', $rueckfrage)->sole();
        $this->assertTrue($antwort->ueber_portal);
        $this->assertNull($antwort->erfasst_von);
        $this->assertSame(Antragsstatus::InVorpruefung, app(Antraege::class)->status($antrag));
        $this->assertNull(DB::table('antrag_status')->where('antrag_id', $antrag)->orderByDesc('id')->value('durch'));

        $dokument = DB::table('rueckfrage_antwort_anlage')->where('antwort_id', $antwort->id)->sole();
        $bezug = DB::table('dokument_bezug')->where('dokument_id', $dokument->dokument_id)->sole();
        $this->assertSame($antrag, (int) $bezug->antrag_id);
        $this->assertSame('Anlage zu', $bezug->rolle);
        $this->assertSame('foerderantrag', DB::table('dokument')->where('id', $dokument->dokument_id)->value('dokumentklasse'));
        $this->assertSame('Portal', DB::table('aenderungsprotokoll')->where('tabelle', 'rueckfrage_antwort')->orderByDesc('lfd_nr')->value('quelle'));

        // der Link zeigt die Antwort, aber lässt keine zweite zu
        $this->get("/formulare/rueckfrage/{$token}")->assertOk()->assertSee('Ja, siehe Anlage.')->assertSee('angebot.pdf')->assertDontSee('Antwort senden');
        $this->post("/formulare/rueckfrage/{$token}", ['antwort' => 'Nochmal'])->assertSessionHasErrors('antwort');
        $this->assertSame(1, DB::table('rueckfrage_antwort')->count());
    }

    #[Test]
    public function leere_antwort_falsche_dateien_und_abgelaufener_link_werden_abgewiesen(): void
    {
        [, $token] = $this->rueckfrage($this->antrag());

        $this->post("/formulare/rueckfrage/{$token}", ['antwort' => ''])->assertSessionHasErrors('antwort');
        $html = UploadedFile::fake()->createWithContent('scan.pdf', '<html><script>alert(1)</script></html>');
        $this->post("/formulare/rueckfrage/{$token}", ['antwort' => 'Ja', 'anlagen' => [$html]])->assertSessionHasErrors('antwort');
        $this->assertSame(0, DB::table('rueckfrage_antwort')->count(), 'Nichts gespeichert, auch keine Antwort ohne ihre Datei');
        $this->assertSame(0, DB::table('dokument')->count());

        $tage = (int) app(Vereinsparameter::class)->wert('antrag.rueckfrage_link_tage', now()->toDateString());
        $this->travel($tage + 1)->days();
        $this->get("/formulare/rueckfrage/{$token}")->assertOk()->assertSee('Dieser Link gilt nicht mehr')->assertDontSee('Antwort senden');
        $this->post("/formulare/rueckfrage/{$token}", ['antwort' => 'Zu spät'])->assertSessionHasErrors('antwort');
        $this->assertSame(0, DB::table('rueckfrage_antwort')->count());
    }

    #[Test]
    public function die_datenbank_haelt_zugang_und_portalantwort_fest(): void
    {
        [$rueckfrage] = $this->rueckfrage($this->antrag());

        try {
            DB::transaction(function () use ($rueckfrage): void {
                Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
                DB::table('rueckfrage')->where('id', $rueckfrage)->update(['zugang_hash' => str_repeat('a', 64)]);
            });
            $this->fail('Ein zweiter Zugang je Rückfrage sollte scheitern');
        } catch (QueryException $e) {
            $this->assertStringContainsString('schon gesetzt', $e->getMessage());
        }

        try {
            DB::transaction(function () use ($rueckfrage): void {
                Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
                DB::table('rueckfrage_antwort')->insert(['rueckfrage_id' => $rueckfrage, 'antwort' => 'x', 'eingegangen_am' => now()->toDateString(),
                    'erfasst_von' => $this->konto('Person')->id, 'ueber_portal' => true]);
            });
            $this->fail('Eine Portalantwort mit Erfasser sollte scheitern');
        } catch (QueryException $e) {
            $this->assertStringContainsString('rueckfrage_antwort_portal_ohne_benutzer', $e->getMessage());
        }
    }

    #[Test]
    public function die_antragsakte_zeigt_antwort_anlagen_und_zustellung(): void
    {
        $antrag = $this->antrag();
        [, $token] = $this->rueckfrage($antrag);
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Vorstand, '2020-01-01');
        $this->actingAs($user);

        Livewire::test(Antragsakte::class, ['antrag' => $antrag])->assertSee('Antwortlink per E-Mail zugestellt');

        $this->post("/formulare/rueckfrage/{$token}", ['antwort' => 'Ja, liegt bei.', 'anlagen' => [$this->pdf()]]);
        Livewire::test(Antragsakte::class, ['antrag' => $antrag])
            ->assertSee('Ja, liegt bei.')->assertSee('vom Antragsteller online')->assertSee('angebot.pdf');
    }
}
