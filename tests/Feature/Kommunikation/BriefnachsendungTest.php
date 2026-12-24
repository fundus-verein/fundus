<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\PostUndDokumente\Postausgangliste;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Briefnachsendung;
use App\Kommunikation\Nachrichten;
use App\Kommunikation\PersoenlicheNachrichten;
use App\Kommunikation\Versand;
use App\Kommunikation\Versandwegwechsel;
use App\Kommunikation\Vorlagen;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Eine gesendete E-Mail noch einmal als Brief nachsenden (Fachkonzept 11.3; 10.12.2026). Daten erfunden. */
final class BriefnachsendungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $ich;

    private int $partner;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Mail::fake();
        $this->travelTo('2026-05-04 10:00');
        $this->ich = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($this->ich, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->ich);
        $v = app(Vorlagen::class);
        foreach (['email', 'brief'] as $kanal) {
            $v->anlegen('persoenlich', $kanal, '2026-01-01', 'Persönlich', '{{betreff}}', "{{briefanrede}},\n\n{{nachrichtentext}}");
        }
        $this->partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Eva', 'nachname' => 'Beispiel'],
            anschrift: ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim'], email: 'eva@example.org');
    }

    /** Persönliche Mail, freigegeben und versendet */
    private function versendeteMail(): int
    {
        $id = app(PersoenlicheNachrichten::class)->senden($this->partner, 'email', 'Ihr Helferdienst', 'danke für Ihre Hilfe.', sofort: true);
        app(Versand::class)->welle();
        $this->assertTrue(DB::table('nachricht_zustellung')->where('nachricht_id', $id)->where('ereignis', 'versendet')->exists());

        return $id;
    }

    private function unzustellbar(int $id): void
    {
        DB::transaction(function () use ($id): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Rückläufer (Test)');
            DB::table('nachricht_zustellung')->insert(['nachricht_id' => $id, 'ereignis' => 'unzustellbar', 'zeitpunkt' => now(), 'detail' => 'Postfach unbekannt']);
        });
    }

    #[Test]
    public function brief_mit_hinweis_landet_im_ausgang_und_die_mail_bleibt(): void
    {
        $mail = $this->versendeteMail();
        $vorher = (array) DB::table('nachricht')->where('id', $mail)->first();
        $dienst = app(Briefnachsendung::class);
        $m = $dienst->moeglich($mail);
        $this->assertNull($m['hindernis']);
        $this->assertStringContainsString('Testweg 1', (string) $m['ziel']);
        $this->assertFalse($m['unzustellbar']);

        $brief = $dienst->nachsenden($this->ich->id, $mail, hinweis: true, kommentar: 'Frau Beispiel liest keine Mails');
        $n = DB::table('nachricht')->where('id', $brief)->first();
        $this->assertNotNull($n);
        $this->assertSame(['brief', $mail, 'persoenlich', 'Ihr Helferdienst'], [$n->kanal, (int) $n->nachgesandt_von, $n->zweck, $n->betreff]);
        $this->assertStringContainsString('Testweg 1', (string) $n->ziel);
        // Hinweis über der Anrede, dann der Text der Mail
        // Datum: Tag des Versands laut Zustellereignis
        $tag = date('d.m.Y', (int) strtotime((string) DB::table('nachricht_zustellung')->where('nachricht_id', $mail)->value('zeitpunkt')));
        $this->assertStringStartsWith("*Dieses Schreiben haben wir Ihnen am {$tag} bereits per E-Mail an eva@example.org geschickt.*", (string) $n->quelltext);
        $this->assertStringContainsString('danke für Ihre Hilfe.', (string) $n->quelltext);
        $this->assertNotNull($n->inhalt_satz);
        // Im Ausgang, noch nicht freigegeben; die Mail ist unverändert
        $this->assertSame([$brief], array_map(fn (\stdClass $a): int => (int) $a->nachricht_id, app(Ausgang::class)->offen()));
        $this->assertEquals($vorher, (array) DB::table('nachricht')->where('id', $mail)->first());
        $this->assertSame('Frau Beispiel liest keine Mails', DB::table('aenderungsprotokoll')->where('tabelle', 'nachricht')
            ->where('datensatz', (string) $brief)->value('kommentar'));

        // Ein zweites Mal geht, der Dialog nennt den ersten
        $this->assertCount(1, $dienst->moeglich($mail)['schon']);

        // Ein nachsendender Brief wechselt im Ausgang nicht zur Mail
        $this->assertStringContainsString('bleibt ein Brief', (string) app(Versandwegwechsel::class)->moeglich($brief)['hindernis']);
    }

    #[Test]
    public function aus_der_briefvorlage_ohne_hinweis_und_regeln(): void
    {
        $v = app(Vorlagen::class);
        $mail = $v->anlegen('mahnung', 'email', '2026-01-01', 'Mahnung Mail', '{{mahnstufe}}', "{{briefanrede}},\n\nper Mail: {{betrag}}{{#wenn brief}} (Brief){{/wenn}}");
        $brief = $v->anlegen('mahnung', 'brief', '2026-01-01', 'Mahnung Brief', '{{mahnstufe}}', "{{briefanrede}},\n\nper Post: {{betrag}}{{#wenn brief}} (Brief){{/wenn}}");
        $id = DB::transaction(function () use ($mail, $brief): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Mahnung (Test)');
            $id = (int) app(Nachrichten::class)->erzeugen($this->partner, 'mahnung', ['email' => $mail, 'brief' => $brief], '2026-05-04',
                ['mahnstufe' => 'Zahlungserinnerung', 'betrag' => '24,00 €', 'forderungen' => 'Beitrag 2026: 24,00 €']);
            app(Ausgang::class)->ablegen($id, $this->ich->id);

            return $id;
        });
        $dienst = app(Briefnachsendung::class);
        // Noch im Ausgang: dort den Versandweg ändern
        $this->assertStringContainsString('noch nicht hinausgegangen', (string) $dienst->moeglich($id)['hindernis']);
        app(Ausgang::class)->freigeben($this->ich->id, [$id]);
        app(Versand::class)->welle();
        $this->unzustellbar($id);
        $this->assertTrue($dienst->moeglich($id)['unzustellbar']);

        // Unbearbeitet: neu aus der Brief-Vorlage des Zwecks mit den gespeicherten Werten
        $neu = $dienst->nachsenden($this->ich->id, $id, hinweis: false);
        $n = DB::table('nachricht')->where('id', $neu)->first();
        $this->assertNotNull($n);
        $this->assertSame(['mahnung', 'Zahlungserinnerung'], [$n->zweck, $n->betreff]);
        $this->assertStringContainsString('per Post: 24,00 € (Brief)', (string) $n->quelltext);
        $this->assertSame((int) $v->fassung($brief, '2026-05-04')?->id, (int) $n->vorlage_fassung_id);

        // Ohne Anschrift geht es nicht
        $ohne = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ohne', 'nachname' => 'Anschrift'], email: 'ohne@example.org');
        $ohneMail = app(PersoenlicheNachrichten::class)->senden($ohne, 'email', 'Hallo', 'Text.', sofort: true);
        app(Versand::class)->welle();
        $this->assertStringContainsString('keine gültige Anschrift', (string) $dienst->moeglich($ohneMail)['hindernis']);

        // Die Datenbank: nur ein Brief, nur nach einer Mail an dieselbe Person
        foreach (['Mail als Nachsendung' => fn () => DB::table('nachricht')->insert(['partner_id' => $this->partner, 'zweck' => 'persoenlich', 'kanal' => 'email',
            'ziel' => 'eva@example.org', 'betreff' => 'x', 'inhalt_html' => '<p>x</p>', 'inhalt_text' => 'x', 'nachgesandt_von' => $id]),
            'andere Person' => fn () => DB::table('nachricht')->insert(['partner_id' => $ohne, 'zweck' => 'persoenlich', 'kanal' => 'brief',
                'ziel' => 'x', 'betreff' => 'x', 'inhalt_text' => 'x', 'nachgesandt_von' => $id]),
        ] as $fall => $schreiben) {
            try {
                DB::transaction(function () use ($schreiben): void {
                    Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
                    $schreiben();
                });
                $this->fail($fall);
            } catch (QueryException $e) {
                $this->assertMatchesRegularExpression('/nachricht_nachsendung_als_brief|sendet nur eine E-Mail/', $e->getMessage(), $fall);
            }
        }
    }

    #[Test]
    public function knopf_im_fenster_am_partner_und_im_postausgang(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $mail = $this->versendeteMail();
        $this->unzustellbar($mail);

        // Am Partner: Fenster der Mail → „Als Brief nachsenden …“ → Dialog mit Anschrift, Hinweis bei Rückläufer vorbelegt
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->partner])
            ->mountAction('nachrichtAnsehen', ['id' => $mail])
            ->assertMountedActionModalSee('Als Brief nachsenden');
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->partner])
            ->mountAction('briefNachsenden', ['id' => $mail])
            ->assertMountedActionModalSee(['Testweg 1', 'In den Ausgang legen'])
            ->assertSchemaStateSet(['hinweis' => true])
            ->callMountedAction()
            ->assertNotified('Brief liegt im Ausgang');
        $this->assertSame(1, DB::table('nachricht')->where('nachgesandt_von', $mail)->count());

        // Im Postausgang dasselbe Fenster; die Mail nennt den nachgesandten Brief
        Livewire::test(Postausgangliste::class)
            ->mountAction(TestAction::make('ansehen')->table('n'.$mail))
            ->assertMountedActionModalSee(['Als Brief nachsenden', 'Nachgesandt']);

        // Ohne Recht kein Knopf und kein Nachsenden
        $datenschutz = $this->mitZweitemFaktor($this->konto('Datenschutz'));
        $this->aktiveRolle($datenschutz, Rolle::Datenschutz, '2020-01-01');
        $this->assertFalse(app(Briefnachsendung::class)->darf($datenschutz->id));
        $this->expectExceptionMessage('Dafür fehlt das Recht');
        app(Briefnachsendung::class)->nachsenden($datenschutz->id, $mail, false);
    }
}
