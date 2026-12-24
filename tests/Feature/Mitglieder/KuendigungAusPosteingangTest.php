<?php

declare(strict_types=1);

namespace Tests\Feature\Mitglieder;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Mitglieder\Kuendigungseingang;
use App\Mitglieder\Kuendigungsrechner;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\MitgliedschaftNichtMoeglich;
use App\Partner\Partnerverwaltung;
use App\Postfach\Postfachabruf;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Postfach\SpeicherPostfach;
use Tests\Feature\Postfach\Testmail;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Kündigungen aus dem Posteingang (9.12.2026): Austritt zum Ende des laufenden Geschäftsjahres geht immer, auch wenn
 * die Satzungsfrist nicht mehr reicht (Vermerk im Protokoll), und spätere Einträge blockieren nicht (Fachkonzept 6.2, 5.3).
 */
final class KuendigungAusPosteingangTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $art;

    private int $mitgliedsart;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-09 10:00:00');
        $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Postbeitrag');
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Postmitglied', true, true);
        $p = app(Vereinsparameter::class);
        // Bewusst 3 Monate Frist: Eine Kündigung im Dezember reichte laut Satzung erst zum Ende des nächsten Jahres
        foreach (['beitrag.modell' => 'frei', 'beitrag.rhythmen' => ['jaehrlich'], 'mitgliedschaft.kuendigungsfrist_monate' => 3,
            'mitgliedschaft.kuendigungstermin' => 'geschaeftsjahresende'] as $schluessel => $wert) {
            $p->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Satzung (Test)', kommentar: 'Test', heute: '2020-01-01');
        }
        $antrag = $this->konto('Antrag');
        $this->aktiveRolle($this->mitZweitemFaktor($antrag), Rolle::Vorsitz);
        $umsetzung = $this->konto('Umsetzung');
        $this->aktiveRolle($this->mitZweitemFaktor($umsetzung), Rolle::Vorsitz);
        $saetze = app(Beitragssaetze::class);
        if ($saetze->festlegen($antrag->id, $this->art, $this->mitgliedsart, '2026-01-01', '10.22', null, 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            $saetze->umsetzen($umsetzung->id, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{partner: int, mitgliedschaft: int, vereinbarung: int, mandat: int, konto: int} */
    private function mitglied(string $nachname): array
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Kim', 'nachname' => $nachname], email: 'kim.'.mb_strtolower($nachname).'@example.org');
        $konto = app(Bankverbindungen::class)->anlegen($partner, '2026-01-01', 'Kim '.$nachname, 'DE89370400440532013000');
        $mandat = app(Mandate::class)->erteilen($partner, $konto, '2026-01-01', 'Beitrittserklärung (Test)');
        $mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($partner, '2026-01-01', $this->mitgliedsart);
        $vereinbarung = app(Beitragsvereinbarungen::class)->vereinbaren($mitgliedschaft, $this->art, '2026-01-01', [
            'jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift', 'sepa_mandat_id' => $mandat,
        ]);

        return ['partner' => $partner, 'mitgliedschaft' => $mitgliedschaft, 'vereinbarung' => $vereinbarung, 'mandat' => $mandat, 'konto' => $konto];
    }

    private function statusAm(int $mitgliedschaft, string $tag): ?string
    {
        return DB::table('mitgliedschaft_status')->where('mitgliedschaft_id', $mitgliedschaft)->whereRaw('gueltig @> ?::date', [$tag])->value('status');
    }

    #[Test]
    public function ende_des_laufenden_geschaeftsjahres_geht_trotz_frist_ohne_kommentar_und_steht_im_protokoll(): void
    {
        $m = $this->mitglied('Frist');
        $v = app(Mitgliederverwaltung::class);

        $this->assertSame('2028-01-01', app(Kuendigungsrechner::class)->beendetAb('2026-12-09'));
        $this->assertSame('2027-01-01', $v->kuendigen($m['mitgliedschaft'], '2026-12-09', '2027-01-01', folgenErledigen: true));

        $this->assertSame('aktiv', $this->statusAm($m['mitgliedschaft'], '2026-12-31'));
        $this->assertSame('beendet', $this->statusAm($m['mitgliedschaft'], '2027-01-01'));
        $this->assertTrue(DB::table('aenderungsprotokoll')->where('kommentar', 'like', '%Austritt zum Ende des laufenden GJ trotz Frist (laut Satzung erst mit Ablauf des 31.12.2027)%')->exists());
    }

    #[Test]
    public function ein_anderes_frueheres_datum_braucht_weiter_einen_kommentar(): void
    {
        $m = $this->mitglied('Mitte');

        $this->expectException(MitgliedschaftNichtMoeglich::class);
        app(Mitgliederverwaltung::class)->kuendigen($m['mitgliedschaft'], '2026-12-09', '2027-07-01');
    }

    #[Test]
    public function spaetere_eintraege_blockieren_die_kuendigung_zum_jahresende_nicht(): void
    {
        $m = $this->mitglied('Spaeter');
        $zweitesKonto = app(Bankverbindungen::class)->anlegen($m['partner'], '2026-01-01', 'Kim Spaeter', 'DE02120300000000202051');
        $andereArt = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Postmitglied ermäßigt', true, true);
        // Schon erfasst, alles nach dem Austritt: neuer Betrag ab März, Artwechsel ab Januar, Kontowechsel ab Februar, Ruhen ab Juni
        app(Beitragsvereinbarungen::class)->aendern($m['vereinbarung'], '2027-03-01', ['jahresbetrag' => '36.00'], Folgezustaende::Erhalten);
        app(Mitgliederverwaltung::class)->artWechseln($m['mitgliedschaft'], '2027-01-01', $andereArt, Folgezustaende::Erhalten);
        app(Mandate::class)->kontoWechseln($m['mandat'], '2027-02-01', $zweitesKonto);
        app(Mitgliederverwaltung::class)->ruhenLassen($m['mitgliedschaft'], '2027-06-01');

        app(Mitgliederverwaltung::class)->kuendigen($m['mitgliedschaft'], '2026-12-09', '2027-01-01', folgenErledigen: true);

        $this->assertSame('beendet', $this->statusAm($m['mitgliedschaft'], '2027-01-01'));
        $this->assertSame('beendet', $this->statusAm($m['mitgliedschaft'], '2027-07-01'));
        $this->assertSame('2027-01-01', DB::table('beitragsvereinbarung_zustand')->where('beitragsvereinbarung_id', $m['vereinbarung'])->max(DB::raw('upper(gueltig)::text')));
        $this->assertSame('widerrufen', DB::table('sepa_mandat_zustand')->where('sepa_mandat_id', $m['mandat'])->whereRaw('gueltig @> ?::date', ['2027-03-01'])->value('status'));
        $this->assertNull(DB::table('mitgliedschaft_mitgliedsart')->where('mitgliedschaft_id', $m['mitgliedschaft'])->whereRaw('gueltig @> ?::date', ['2027-01-01'])->value('mitgliedsart_id'));
    }

    /** Mail ins Vereinspostfach und abrufen; liefert das Dokument der .eml */
    private function mailEmpfangen(string $von, string $messageId): int
    {
        Storage::fake('dokumente');
        $postfach = new SpeicherPostfach;
        $postfach->hinein(Testmail::roh(von: $von, betreff: 'Kündigung', messageId: $messageId, text: 'Hiermit kündige ich meine Mitgliedschaft.'));
        $this->assertNotNull(app(Postfachabruf::class)->abrufen($postfach, 'verein'));

        return (int) DB::table('eingangsmail')->orderByDesc('id')->value('dokument_id');
    }

    private function anmelden(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Post'));
        $this->aktiveRolle($user, Rolle::Schriftfuehrung);
        $this->actingAs($user);
    }

    #[Test]
    public function kuendigung_von_unbekannter_adresse_wird_nach_namen_vorgeschlagen_zugeordnet_und_die_adresse_hinterlegt(): void
    {
        $m = $this->mitglied('Neumann');
        $this->anmelden();
        $dokument = $this->mailEmpfangen('Kim Neumann <Kim.Neu@web.example>', '<k1@web.example>');

        $vorschlag = app(Kuendigungseingang::class)->vorschlaege($dokument, (int) auth()->id());
        $this->assertSame(['kim.neu@web.example', 'Kim Neumann', null], [$vorschlag['adresse'], $vorschlag['name'], $vorschlag['partner_id']]);
        $this->assertArrayHasKey($m['partner'], $vorschlag['nach_name']);

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($dokument))
            ->setActionData(['dokumentklasse' => 'kuendigung', 'partner_id' => $m['partner']])
            ->assertMountedActionModalSee('„kim.neu@web.example“ beim Mitglied hinterlegen')
            // 3 Monate Frist: laut Satzung erst Ende 2027, vorbelegt ist trotzdem das laufende Geschäftsjahr
            ->assertMountedActionModalSee('Laut Satzung (3 Monate zum Ende des Geschäftsjahres): bis 31.12.2027')
            ->assertSchemaStateSet(['zeitpunkt' => 'gj', 'email_hinterlegen' => true, 'eingang_am' => '2026-12-09'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('beendet', $this->statusAm($m['mitgliedschaft'], '2027-01-01'));
        $this->assertSame('aktiv', $this->statusAm($m['mitgliedschaft'], '2026-12-31'));
        $this->assertTrue(app(Kuendigungseingang::class)->bekannt($m['partner'], 'kim.neu@web.example'));
        $this->assertTrue(app(Kuendigungseingang::class)->bekannt($m['partner'], 'kim.neumann@example.org'), 'die bisherige Adresse bleibt');
        $this->assertSame('widerrufen', DB::table('sepa_mandat_zustand')->where('sepa_mandat_id', $m['mandat'])->whereRaw('gueltig @> ?::date', ['2027-01-01'])->value('status'));
        $this->assertSame($m['partner'], (int) DB::table('eingangsmail')->where('dokument_id', $dokument)->whereNotNull('partner_geprueft_am')->value('partner_id'));
    }

    #[Test]
    public function bekannte_adresse_ist_vorbelegt_und_eine_zweite_kuendigung_wird_nur_eingeordnet(): void
    {
        $m = $this->mitglied('Doppelt');
        $this->anmelden();
        app(Mitgliederverwaltung::class)->kuendigen($m['mitgliedschaft'], '2026-12-01', '2027-01-01');
        $dokument = $this->mailEmpfangen('Kim Doppelt <kim.doppelt@example.org>', '<k2@example.org>');

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($dokument))
            ->setActionData(['dokumentklasse' => 'kuendigung'])
            ->assertSchemaStateSet(['partner_id' => $m['partner']])
            ->assertMountedActionModalSee('Schon gekündigt: Mitglied bis einschließlich 31.12.2026. Das Schreiben wird nur eingeordnet.')
            ->assertMountedActionModalDontSee('beim Mitglied hinterlegen')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('kuendigung', DB::table('dokument')->where('id', $dokument)->value('dokumentklasse'));
        $this->assertSame(1, DB::table('mitgliedschaft_status')->where('mitgliedschaft_id', $m['mitgliedschaft'])->where('status', 'beendet')->count());
    }
}
