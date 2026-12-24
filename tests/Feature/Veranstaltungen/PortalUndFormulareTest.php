<?php

declare(strict_types=1);

namespace Tests\Feature\Veranstaltungen;

use App\Datenschutz\Loeschliste;
use App\Filament\Seiten\PostUndDokumente\Ausgangliste;
use App\Filament\Seiten\PostUndDokumente\Formulareingangsliste;
use App\Filament\Seiten\PostUndDokumente\Postausgangliste;
use App\Filament\Seiten\Vereinsleben\Kalender;
use App\Formulare\Anfrageformulare;
use App\Formulare\Formulareingaenge;
use App\Formulare\Formularschutz;
use App\Formulare\Kontaktantworten;
use App\Kommunikation\Nachrichtbearbeitung;
use App\Kommunikation\Versand;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\Dienst;
use App\Models\Postausgangeintrag;
use App\Partner\Partnerverwaltung;
use App\Portal\EigeneVeranstaltungen;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Veranstaltungen\Anmeldestatus;
use App\Veranstaltungen\Dienste;
use App\Veranstaltungen\Helfererinnerung;
use App\Veranstaltungen\Veranstaltungen;
use App\Veranstaltungen\Veranstaltungsart;
use App\Veranstaltungen\Zielgruppe;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Portal, Erinnerung, Kalender und die kurzen öffentlichen Formulare (Fachkonzept 14.2, 15.1). Daten erfunden. */
final class PortalUndFormulareTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    /** @var list<array{an: string, betreff: string, text: string}> */
    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('dokumente');
        $this->travelTo('2026-05-04 10:00');
        Event::listen(MessageSent::class, function (MessageSent $e): void {
            $an = $e->message->getTo();
            $this->mails[] = ['an' => $an === [] ? '' : $an[0]->getAddress(), 'betreff' => (string) $e->message->getSubject(), 'text' => (string) $e->message->getHtmlBody()];
        });
        $this->parameter('verein.impressum', 'Förderverein');
        $this->parameter('verein.datenschutzhinweise', 'Hinweise');
        foreach (['kontakt', 'spende', 'veranstaltung'] as $f) {
            $this->parameter("formulare.{$f}_aktiv", true);
        }
        $konto = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($konto, Rolle::Vorsitz, '2020-01-01');
        $this->actingAs($konto);
    }

    private function parameter(string $schluessel, mixed $wert): void
    {
        DB::transaction(function () use ($schluessel, $wert): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Test');
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Test', kommentar: 'Test', heute: '2020-01-01');
        });
    }

    private function person(string $name): int
    {
        return app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Eva', 'nachname' => $name], email: strtolower($name).'@example.org');
    }

    private function mitglied(string $name): int
    {
        $id = $this->person($name);
        app(Mitgliederverwaltung::class)->aufnehmen($id, '2020-01-01', app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Art '.$name, true, true));

        return $id;
    }

    private function fest(Zielgruppe $zielgruppe = Zielgruppe::Oeffentlich, ?int $grenze = 3, string $tag = '2026-05-20'): int
    {
        return app(Veranstaltungen::class)->anlegen(['bezeichnung' => 'Sommerfest', 'art' => Veranstaltungsart::Fest, 'beginn' => $tag.' 14:00', 'ende' => $tag.' 18:00',
            'zielgruppe' => $zielgruppe, 'anmeldung_erforderlich' => true, 'teilnehmergrenze' => $grenze]);
    }

    /** @param array<string, string> $eingabe */
    private function absenden(string $adresse, array $eingabe): int
    {
        $this->get($adresse)->assertOk();
        $stempel = Formularschutz::zeitstempel();
        $this->travel(10)->seconds();
        $this->post($adresse, ['vorname' => 'Gerd', 'nachname' => 'Gast', 'email' => 'gast@example.org', 'datenschutz' => '1', Formularschutz::ZEITFELD => $stempel, ...$eingabe])
            ->assertSessionHasNoErrors()->assertRedirect(route('formulare.gesendet'));
        preg_match('#bestaetigen/([A-Za-z0-9]{48})#', $this->letzteMail(), $t);

        return (int) app(Formulareingaenge::class)->bestaetigen($t[1] ?? '');
    }

    private function letzteMail(): string
    {
        return $this->mails === [] ? '' : $this->mails[count($this->mails) - 1]['text'];
    }

    #[Test]
    public function mitglieder_melden_sich_an_und_uebernehmen_dienste(): void
    {
        $eva = $this->mitglied('Muster');
        $fremd = $this->person('Fremd');
        $fest = $this->fest(Zielgruppe::Mitglieder);
        $dienst = app(Dienste::class)->anlegen($fest, 'Kuchenstand', '2026-05-20 14:00', '2026-05-20 16:00', 1);
        $eigene = app(EigeneVeranstaltungen::class);

        $this->assertSame([], $eigene->liste($fremd));
        $this->assertSame(Anmeldestatus::Angemeldet, $eigene->anmelden($eva, $fest, 2));
        $eigene->dienstUebernehmen($eva, $dienst);
        $liste = $eigene->liste($eva);
        $this->assertSame(1, $liste[0]['frei']);
        $this->assertTrue($liste[0]['dienste'][0]['eigen']);

        try {
            $eigene->dienstUebernehmen($this->mitglied('Zweit'), $dienst);
            $this->fail();
        } catch (\DomainException $e) {
            $this->assertStringContainsString('voll besetzt', $e->getMessage());
        }
        $eigene->dienstAbsagen($eva, $dienst);
        $eigene->abmelden($eva, $fest);
        $this->assertNull($eigene->liste($eva)[0]['status']);
        $this->expectExceptionMessage('gibt es nicht');
        $eigene->anmelden($fremd, $fest, 1);
    }

    #[Test]
    public function die_erinnerung_kommt_einmal_und_nach_einer_verschiebung_neu(): void
    {
        $eva = $this->mitglied('Muster');
        $fest = $this->fest();
        $dienst = app(Dienste::class)->anlegen($fest, 'Kuchenstand', '2026-05-20 14:00', '2026-05-20 16:00', 1);
        app(Dienste::class)->zusagen($dienst, $eva);
        $lauf = app(Helfererinnerung::class);
        $this->assertSame(0, $lauf->lauf());
        $this->travelTo('2026-05-19 10:00');
        $this->assertSame(1, $lauf->lauf());
        $this->assertSame(0, $lauf->lauf());
        $this->assertStringContainsString('Kuchenstand', $this->letzteMail());
        // Der Helferplan zeigt, wer wann erinnert wurde (Abgleich „Daten ohne Anzeige“)
        $this->assertMatchesRegularExpression('/ am \d\d\.\d\d\.\d{4} \d\d:\d\d$/', (string) Dienst::zurVeranstaltung((int) DB::table('dienst')->where('id', $dienst)->value('veranstaltung_id'), '2026-05-19')->first()?->erinnert);
        app(Dienste::class)->aendern($dienst, 'Kuchenstand', '2026-05-20 15:00', '2026-05-20 17:00', 1);
        $this->assertSame(1, $lauf->lauf());
        $this->parameter('veranstaltungen.erinnerung_tage', 0);
        app(Dienste::class)->aendern($dienst, 'Kuchenstand', '2026-05-20 15:30', '2026-05-20 17:00', 1);
        $this->assertSame(0, $lauf->lauf());
    }

    #[Test]
    public function ein_gast_meldet_sich_oeffentlich_an_und_mit_dem_link_wieder_ab(): void
    {
        $fest = $this->fest(grenze: 2);
        $this->get(route('formulare.veranstaltung', ['veranstaltung' => $this->fest(Zielgruppe::Mitglieder)]))->assertNotFound();
        $eingang = $this->absenden(route('formulare.veranstaltung', ['veranstaltung' => $fest]), ['personen' => '2']);
        $this->assertNull(DB::table('formulareingang')->where('id', $eingang)->value('dokument_id'));
        Livewire::test(Formulareingangsliste::class)->assertOk()->assertSee('Gerd Gast');

        $this->assertSame(Anmeldestatus::Angemeldet, app(Formulareingaenge::class)->alsAnmeldungUebernehmen($eingang, null));
        preg_match('#href="([^"]*abmelden[^"]*)"#', $this->letzteMail(), $t);
        $link = html_entity_decode($t[1] ?? '');
        $this->get($link)->assertOk()->assertSee('wirklich abmelden');
        $this->post($link)->assertOk()->assertSee('Sie sind abgemeldet');
        $this->get(explode('?', $link)[0])->assertForbidden();

        // Nach der Frist: Löschliste und Formulareingang
        $gast = (int) DB::table('formulareingang')->where('id', $eingang)->value('partner_id');
        $this->assertNotContains($gast, array_column(app(Loeschliste::class)->am('2026-08-17'), 'partner_id'));
        $this->assertContains($gast, array_column(app(Loeschliste::class)->am('2026-08-18'), 'partner_id'));
        $this->travelTo('2026-09-01 10:00');
        app(Formulareingaenge::class)->aufraeumen();
        $this->assertFalse(DB::table('formulareingang')->where('id', $eingang)->exists());
        $this->assertSame(0, DB::table('aenderungsprotokoll')->where('tabelle', 'formulareingang')->whereRaw("coalesce(neu::text, '') || coalesce(alt::text, '') like '%gast@example.org%'")->count());
    }

    #[Test]
    public function eine_volle_veranstaltung_fuehrt_auf_die_warteliste(): void
    {
        $fest = $this->fest(grenze: 1);
        $eingang = $this->absenden(route('formulare.veranstaltung', ['veranstaltung' => $fest]), ['personen' => '2']);
        $this->assertSame(Anmeldestatus::Warteliste, app(Formulareingaenge::class)->alsAnmeldungUebernehmen($eingang, null));
        $this->assertStringContainsString('Warteliste', $this->letzteMail());
    }

    #[Test]
    public function markierte_eingaenge_erledigen_und_ablehnen(): void
    {
        $eins = (string) $this->absenden(route('formulare.kontakt'), ['titel' => 'Frage 1', 'beschreibung' => 'Wann?']);
        $zwei = (string) $this->absenden(route('formulare.kontakt'), ['titel' => 'Frage 2', 'beschreibung' => 'Wo?']);
        $spam = (string) $this->absenden(route('formulare.kontakt'), ['titel' => 'Gewinnspiel', 'beschreibung' => 'Klick hier']);
        Filament::setCurrentPanel('verwaltung');

        Livewire::test(Formulareingangsliste::class)->selectTableRecords([$eins, $zwei])
            ->callAction(TestAction::make('alleErledigt')->table()->bulk())->assertNotified('2 Anfragen erledigt');
        $this->assertSame('uebernommen', DB::table('formulareingang')->where('id', $zwei)->value('status'));

        Livewire::test(Formulareingangsliste::class)->selectTableRecords([$spam])
            ->callAction(TestAction::make('alleAblehnen')->table()->bulk(), ['grund' => 'Spam (Test)'])->assertNotified('1 Eingang abgelehnt');
        $this->assertSame('abgelehnt', DB::table('formulareingang')->where('id', $spam)->value('status'));
    }

    #[Test]
    public function kontakt_und_spende_gehen_ein_und_werden_von_menschen_uebernommen(): void
    {
        $kontakt = $this->absenden(route('formulare.kontakt'), ['titel' => 'Frage', 'beschreibung' => 'Wann ist das Fest?']);
        app(Formulareingaenge::class)->kontaktErledigen($kontakt);
        $this->assertSame('uebernommen', DB::table('formulareingang')->where('id', $kontakt)->value('status'));

        $spende = $this->absenden(route('formulare.spende'), ['betrag' => '1.050,00', 'bescheinigung' => '1', 'strasse' => 'Weg', 'hausnummer' => '1', 'plz' => '68159', 'ort' => 'Mannheim']);
        $this->assertSame('1050.00', json_decode((string) DB::table('formulareingang')->where('id', $spende)->value('angaben'), true)['betrag']);
        $partner = app(Formulareingaenge::class)->alsSpendeUebernehmen($spende, null);
        $this->assertTrue(DB::table('anschrift')->where('partner_id', $partner)->exists());
        // Ein erledigter Eingang mit Dokument wird nie gelöscht
        $this->expectException(QueryException::class);
        DB::table('formulareingang')->where('id', $spende)->delete();
    }

    #[Test]
    public function die_antwort_auf_eine_kontaktanfrage_geht_ueber_den_ausgang_ohne_partner(): void
    {
        // 1.12.2026 „Über Fundus, auch ohne Partner“: statt mailto ein Dialog, Freigabe im Ausgang, Versandwelle
        $kontakt = $this->absenden(route('formulare.kontakt'), ['titel' => 'Frage zum Fest', 'beschreibung' => 'Wann ist das Fest?']);
        $partnerVorher = DB::table('partner')->count();

        Livewire::test(Formulareingangsliste::class)
            ->mountTableAction('antworten', (string) $kontakt)
            ->assertTableActionDataSet(['betreff' => 'Re: Frage zum Fest', 'erledigt' => true])
            ->setTableActionData(['text' => "Guten Tag Gerd Gast,\n\ndas Fest ist am **20. Mai**.\n\nViele Grüße"])
            ->callMountedTableAction(['vorschau' => true])
            ->assertMountedActionModalSee('Vorschau');
        $this->assertSame(0, DB::table('nachricht')->where('zweck', 'kontaktantwort')->count(), 'Die Vorschau speichert nichts');

        Livewire::test(Formulareingangsliste::class)
            ->callTableAction('antworten', (string) $kontakt, ['text' => "Guten Tag Gerd Gast,\n\ndas Fest ist am **20. Mai**.\n\nViele Grüße"])
            ->assertHasNoTableActionErrors();
        $antwort = (int) DB::table('nachricht')->where(['zweck' => 'kontaktantwort', 'formulareingang_id' => $kontakt])->value('id');
        $this->assertSame('uebernommen', DB::table('formulareingang')->where('id', $kontakt)->value('status'), 'Anfrage damit erledigt');
        $this->assertSame($partnerVorher, DB::table('partner')->count(), 'Kein Partner nötig');

        // Im Ausgang bearbeitbar wie jede Nachricht (seit der Zusammenlegung 2.12.2026)
        app(Nachrichtbearbeitung::class)->speichern((int) auth()->id(), $antwort, 'Re: Frage zum Fest',
            "Guten Tag Gerd Gast,\n\ndas Fest ist am **20. Mai** ab 15 Uhr.\n\nViele Grüße");
        $this->assertStringContainsString('ab 15 Uhr', (string) DB::table('nachricht')->where('id', $antwort)->value('inhalt_html'));

        // Wartet im Ausgang; ohne Freigabe geht nichts hinaus
        $vorher = count($this->mails);
        app(Versand::class)->welle();
        $this->assertCount($vorher, $this->mails);
        Livewire::test(Ausgangliste::class)
            ->assertCanSeeTableRecords([(string) $antwort])
            ->callTableAction('freigeben', (string) $antwort)
            ->assertNotified('Freigegeben');
        app(Versand::class)->welle();
        $this->assertCount($vorher + 1, $this->mails);
        $mail = $this->mails[$vorher];
        $this->assertSame('gast@example.org', $mail['an']);
        $this->assertSame('Re: Frage zum Fest', $mail['betreff']);
        $this->assertStringContainsString('<strong>20. Mai</strong>', $mail['text']);
        $this->assertSame(['versendet'], array_column(app(Kontaktantworten::class)->zumEingang($kontakt), 'stand'));

        // Auch im Postausgang, mit Stand und Ansicht (Durchsicht Datenmodell 2.12.2026: fehlte dort)
        $zeile = Postausgangeintrag::liste()->where('nachricht_id', $antwort)->firstOrFail();
        $this->assertSame(['n'.$antwort, 'gast@example.org', 'Re: Frage zum Fest', 'Antwort auf eine Kontaktanfrage', 'versendet'],
            [$zeile->schluessel, $zeile->empfaenger, $zeile->betreff, $zeile->art, $zeile->stand]);
        Livewire::test(Postausgangliste::class)
            ->assertCanSeeTableRecords(['n'.$antwort])
            ->mountTableAction('ansehen', 'n'.$antwort)
            ->assertMountedActionModalSee(['gast@example.org', 'versendet', '20. Mai']);

        // Antworten nur auf Kontaktanfragen, auch in der Datenbank
        $spende = $this->absenden(route('formulare.spende'), ['betrag' => '10,00']);
        $this->expectException(QueryException::class);
        DB::table('nachricht')->insert(['zweck' => 'kontaktantwort', 'kanal' => 'email', 'ziel' => 'gast@example.org', 'formulareingang_id' => $spende,
            'betreff' => 'Re', 'inhalt_html' => '<p>Danke</p>', 'inhalt_text' => 'Danke', 'erstellt_von' => auth()->id()]);
    }

    #[Test]
    public function die_spende_braucht_fuer_die_bescheinigung_eine_anschrift(): void
    {
        $this->assertTrue(Anfrageformulare::pruefer('spende', ['vorname' => 'A', 'nachname' => 'B', 'email' => 'a@example.org', 'betrag' => '5', 'bescheinigung' => '1', 'datenschutz' => '1'])->errors()->has('strasse'));
        $this->assertFalse(Anfrageformulare::pruefer('spende', ['vorname' => 'A', 'nachname' => 'B', 'email' => 'a@example.org', 'betrag' => '5', 'datenschutz' => '1'])->fails());
        $this->parameter('formulare.spende_aktiv', false);
        $this->get(route('formulare.spende'))->assertNotFound();
    }

    #[Test]
    public function der_kalender_zeigt_den_monat(): void
    {
        $this->fest();
        Livewire::test(Kalender::class)->assertOk()->assertSee('Sommerfest')->callAction('weiter')->assertDontSee('Sommerfest');
    }
}
