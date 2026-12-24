<?php

declare(strict_types=1);

namespace Tests\Feature\Postfach;

use App\Filament\Seiten\PostUndDokumente\Ausgangliste;
use App\Filament\Seiten\PostUndDokumente\Maileingang;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Korrespondenz;
use App\Kommunikation\Nachrichtbearbeitung;
use App\Kommunikation\Nachrichten;
use App\Kommunikation\Versand;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Postfach\Postfachabruf;
use App\Postfach\Weiterleitungen;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Eine eingegangene Mail weiterleiten (Fachkonzept 11.6, 24.11.2026): an Benutzer, Partner
 * oder freie Adresse, unverändert als .eml-Anlage, erst nach der Freigabe im Ausgang. Seit 2.12.2026 ist eine Weiterleitung
 * eine `nachricht` mit dem Zweck `weiterleitung` (Datenmodell-Durchsicht, Befund 3). Daten erfunden.
 */
final class WeiterleitungenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $schrift;

    private int $mail;

    private string $roh;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->travelTo('2026-11-24 10:10');
        Storage::fake('dokumente');
        $this->schrift = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($this->schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->schrift);

        $this->roh = Testmail::roh(von: 'Druckerei Beispiel <buchhaltung@example.org>', betreff: 'Ihre Rechnung Nr. 7', messageId: '<w1@example.org>',
            text: 'Anbei die Rechnung.', anlagen: [['name' => 'rechnung-7.pdf', 'typ' => 'application/pdf', 'inhalt' => Testmail::PDF]]);
        $postfach = new SpeicherPostfach;
        $postfach->hinein($this->roh);
        app(Postfachabruf::class)->abrufen($postfach, 'verein');
        $this->mail = (int) DB::table('eingangsmail')->where('message_id', 'w1@example.org')->value('id');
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

    /** Freigeben und den Versandlauf anstoßen, den die Anwendung nach dem Commit startet (in Tests gibt es keinen Commit) */
    private function freigebenUndVersenden(int $von, int $id): void
    {
        app(Ausgang::class)->freigeben($von, [$id]);
        app(Versand::class)->welle();
    }

    private function zweitePersonNoetig(): void
    {
        app(Vereinsparameter::class)->festlegen('kommunikation.ausgang_zweite_person', '2026-01-01', true, kommentar: 'Test', heute: '2026-01-01');
    }

    #[Test]
    public function die_mail_geht_erst_nach_der_freigabe_unveraendert_als_anlage_hinaus(): void
    {
        $dienst = app(Weiterleitungen::class);
        $id = $dienst->anlegen($this->mail, 'steuerberater@example.net', null, null, "Bitte prüfen.\nDanke", $this->schrift->id);

        $this->assertCount(0, $this->postausgang(), 'Vor der Freigabe geht nichts hinaus');
        $this->assertSame(1, app(Ausgang::class)->anzahlOffen());

        $this->freigebenUndVersenden($this->schrift->id, $id);

        $mails = $this->postausgang();
        $this->assertCount(1, $mails);
        $this->assertSame(['steuerberater@example.net'], array_map(fn ($a): string => $a->getAddress(), $mails[0]->getTo()));
        $this->assertSame('WG: Ihre Rechnung Nr. 7', $mails[0]->getSubject());
        $text = (string) $mails[0]->getTextBody();
        $this->assertStringContainsString("Bitte prüfen.\nDanke", $text);
        $this->assertStringContainsString('Von: Druckerei Beispiel <buchhaltung@example.org>', $text);
        $anlagen = $mails[0]->getAttachments();
        $this->assertCount(1, $anlagen);
        $this->assertSame('message/rfc822', $anlagen[0]->getMediaType().'/'.$anlagen[0]->getMediaSubtype());
        $this->assertSame($this->roh, $anlagen[0]->getBody(), 'Das Original geht Byte für Byte weiter');

        $n = DB::table('nachricht')->where('id', $id)->sole();
        $this->assertSame(['weiterleitung', null, null, $this->mail], [$n->zweck, $n->partner_id, $n->vorlage_fassung_id, $n->eingangsmail_id]);
        $this->assertSame('freigegeben', DB::table('nachricht_ausgang')->where('nachricht_id', $id)->value('entscheidung'));
        $this->assertSame(['versendet'], DB::table('nachricht_zustellung')->where('nachricht_id', $id)->pluck('ereignis')->all());
        $this->assertSame('versendet', DB::selectOne('select stand from nachricht_stand(?, current_date, 3)', [$id])->stand);
        $this->assertSame(0, app(Ausgang::class)->anzahlOffen());
    }

    #[Test]
    public function mit_zweiter_person_gibt_eine_andere_frei(): void
    {
        $this->zweitePersonNoetig();
        $dienst = app(Weiterleitungen::class);
        $id = $dienst->anlegen($this->mail, 'steuerberater@example.net', null, null, null, $this->schrift->id);

        try {
            app(Ausgang::class)->freigeben($this->schrift->id, [$id]);
            $this->fail('Eigene Weiterleitung darf nicht selbst freigegeben werden');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('zweite Person', $e->getMessage());
        }

        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Schriftfuehrung, '2020-01-01');
        $this->freigebenUndVersenden($kasse->id, $id);
        $this->assertCount(1, $this->postausgang());
    }

    #[Test]
    public function sofort_freigeben_geht_nur_ohne_zweite_person(): void
    {
        $dienst = app(Weiterleitungen::class);
        $dienst->anlegen($this->mail, 'steuerberater@example.net', null, null, null, $this->schrift->id, sofort: true);
        app(Versand::class)->welle();
        $this->assertCount(1, $this->postausgang());

        $this->zweitePersonNoetig();
        $this->expectExceptionMessage('zweite Person');
        $dienst->anlegen($this->mail, 'steuerberater@example.net', null, null, null, $this->schrift->id, sofort: true);
    }

    #[Test]
    public function verworfen_geht_nichts_hinaus(): void
    {
        $dienst = app(Weiterleitungen::class);
        $id = $dienst->anlegen($this->mail, 'steuerberater@example.net', null, null, null, $this->schrift->id);
        app(Ausgang::class)->verwerfen($this->schrift->id, [$id], 'falscher Empfänger');
        app(Versand::class)->welle();

        $this->assertCount(0, $this->postausgang());
        $this->assertSame('verworfen', DB::table('nachricht_ausgang')->where('nachricht_id', $id)->value('entscheidung'));
        $this->expectExceptionMessage('schon entschieden');
        app(Ausgang::class)->freigeben($this->schrift->id, [$id]);
    }

    #[Test]
    public function das_ziel_kommt_vom_benutzer_partner_oder_der_eingabe(): void
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Weiter'], email: 'ida@example.org');
        $ohne = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ole', 'nachname' => 'Ohnemail']);

        $this->assertSame($this->schrift->email, Weiterleitungen::ziel(null, $this->schrift->id, null));
        $this->assertSame('ida@example.org', Weiterleitungen::ziel($partner, null, null));
        $this->assertSame('x@example.net', Weiterleitungen::ziel(null, null, ' x@example.net '));
        $this->expectExceptionMessage('keine gültige E-Mail-Adresse');
        Weiterleitungen::ziel($ohne, null, null);
    }

    #[Test]
    public function betreff_bekommt_genau_ein_wg(): void
    {
        $this->assertSame('WG: Rechnung', Weiterleitungen::betreff('Fwd: WG: Rechnung'));
        $this->assertSame('WG: (ohne Betreff)', Weiterleitungen::betreff(''));
    }

    #[Test]
    public function an_einen_partner_steht_die_weiterleitung_in_seinem_verlauf(): void
    {
        // 2.12.2026: Weiterleitung an einen Partner gehört in seinen Kommunikationsverlauf und in die Auskunft (Art. 15)
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Weiter'], email: 'ida@example.org');
        $id = app(Weiterleitungen::class)->anlegen($this->mail, 'ida@example.org', $partner, null, null, $this->schrift->id);

        $verlauf = app(Nachrichten::class)->verlauf($partner);
        $this->assertSame([[$id, 'weiterleitung', 'im Ausgang']], array_map(fn (\stdClass $n): array => [(int) $n->id, $n->zweck, $n->ausgang], $verlauf));
        $eintrag = app(Korrespondenz::class)->nachricht($id, $partner, $this->schrift->id);
        $this->assertNotNull($eintrag);
        $this->assertSame($this->mail, (int) $eintrag['nachricht']->eingangsmail_id, 'Die Ansicht bietet die weitergeleitete Mail an');
    }

    #[Test]
    public function im_ausgang_laesst_sich_der_begleittext_bearbeiten(): void
    {
        // Seit der Zusammenlegung (2.12.2026) geht Bearbeiten im Ausgang auch bei Weiterleitungen
        $id = app(Weiterleitungen::class)->anlegen($this->mail, 'steuerberater@example.net', null, null, 'Bitte prüfen.', $this->schrift->id);
        $bearbeitung = app(Nachrichtbearbeitung::class);
        $this->assertSame(['WG: Ihre Rechnung Nr. 7', 'Bitte prüfen.'], [$bearbeitung->entwurf($id)['betreff'], $bearbeitung->entwurf($id)['text']]);

        $bearbeitung->speichern($this->schrift->id, $id, 'WG: Rechnung 7', 'Bitte bis Freitag prüfen.');

        $n = DB::table('nachricht')->where('id', $id)->sole();
        $this->assertSame(['WG: Rechnung 7', 'Bitte bis Freitag prüfen.'], [$n->betreff, $n->quelltext]);
        $this->assertStringContainsString("Bitte bis Freitag prüfen.\n\n-------- Weitergeleitete Nachricht --------", (string) $n->inhalt_text);
        $this->assertSame(1, DB::table('nachricht_anlage')->where('nachricht_id', $id)->count(), 'Die .eml bleibt dran');
    }

    #[Test]
    public function die_datenbank_verlangt_zur_weiterleitung_eine_eingangsmail(): void
    {
        $this->expectException(QueryException::class);
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Test');
            DB::table('nachricht')->insert(['zweck' => 'weiterleitung', 'kanal' => 'email', 'ziel' => 'x@example.net', 'betreff' => 'WG: x',
                'inhalt_html' => 'x', 'inhalt_text' => 'x', 'erstellt_von' => $this->schrift->id]);
        });
    }

    #[Test]
    public function die_datenbank_verlangt_eine_mailadresse(): void
    {
        $this->expectException(QueryException::class);
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Test');
            DB::table('nachricht')->insert(['zweck' => 'weiterleitung', 'kanal' => 'email', 'ziel' => 'kein ziel', 'betreff' => 'WG: x',
                'inhalt_html' => 'x', 'inhalt_text' => 'x', 'erstellt_von' => $this->schrift->id, 'eingangsmail_id' => $this->mail]);
        });
    }

    #[Test]
    public function im_maileingang_weiterleiten_und_im_ausgang_freigeben(): void
    {
        Livewire::test(Maileingang::class)
            ->callAction(TestAction::make('weiterleiten')->table($this->mail), [
                'an' => 'adresse', 'adresse' => 'steuerberater@example.net', 'begleittext' => 'Zur Info',
            ])
            ->assertHasNoFormErrors();

        $w = DB::table('nachricht')->where('zweck', 'weiterleitung')->sole();
        $this->assertSame(['steuerberater@example.net', 'Zur Info', null, null], [$w->ziel, $w->quelltext, $w->partner_id, $w->user_id]);
        $this->assertSame(1, DB::table('nachricht_anlage')->where('nachricht_id', $w->id)->count(), 'Die .eml hängt als Anlage');

        Livewire::test(Ausgangliste::class)
            ->assertSee(['WG: Ihre Rechnung Nr. 7', 'steuerberater@example.net'])
            ->callAction(TestAction::make('freigeben')->table((string) $w->id));
        app(Versand::class)->welle();

        $this->assertCount(1, $this->postausgang());
    }
}
