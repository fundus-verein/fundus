<?php

declare(strict_types=1);

namespace Tests\Feature\Partner;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragslauf;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Beitraege\Mitgliedskonto;
use App\Filament\Seiten\Mitglieder\Dublettenliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Kommunikation\Mustertexte;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\Mitgliedsnummer;
use App\Partner\Partnerverwaltung;
use App\Partner\Zusammenfuehrung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Zusammenführen, wenn beide Einträge Mitglied sind (Fachkonzept 6.4, 26.11.2026): doppelte Mitgliedschaft endet,
 * Beitrag nach Wahl (Summe vorbelegt), früherer Eintritt gilt, Notiz am Ziel, Mitteilung über den Ausgang. Daten erfunden.
 */
final class ZusammenfuehrungMitgliedschaftTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $art;

    private int $mitgliedsart;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 10:00:00');
        Filament::setCurrentPanel('verwaltung');
        $this->art = app(Beitragsarten::class)->anlegen('2010-01-01', 'Testbeitrag');
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Testmitglied', true, true);
        foreach (['beitrag.modell' => 'frei', 'beitrag.rhythmen' => ['jaehrlich']] as $schluessel => $wert) {
            app(Vereinsparameter::class)->festlegen($schluessel, '2010-01-01', $wert, grundlage: 'Vorstandsbeschluss (Test)', kommentar: 'Test', heute: '2010-01-01');
        }
        $antrag = $this->mitZweitemFaktor($this->konto('Antrag'));
        $this->aktiveRolle($antrag, Rolle::Vorsitz);
        $umsetzung = $this->mitZweitemFaktor($this->konto('Umsetzung'));
        $this->aktiveRolle($umsetzung, Rolle::Vorsitz);
        $saetze = app(Beitragssaetze::class);
        if ($saetze->festlegen($antrag->id, $this->art, $this->mitgliedsart, '2010-01-01', '10.00', null, 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            $saetze->umsetzen($umsetzung->id, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }
        $user = $this->mitZweitemFaktor($this->konto('Verwaltung'));
        foreach ([Rolle::Vorsitz, Rolle::Mitgliederverwaltung, Rolle::Kasse] as $rolle) {
            $this->aktiveRolle($user, $rolle);
        }
        $this->actingAs($user);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{partner: int, mitgliedschaft: int, vereinbarung: int} */
    private function mitglied(string $vorname, string $eintritt, string $betrag, ?string $email = null): array
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen($eintritt, ['vorname' => $vorname, 'nachname' => 'Doppelt'], null, null, $email);
        $mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($partner, $eintritt, $this->mitgliedsart);
        $vereinbarung = app(Beitragsvereinbarungen::class)->vereinbaren($mitgliedschaft, $this->art, $eintritt,
            ['jahresbetrag' => $betrag, 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);

        return ['partner' => $partner, 'mitgliedschaft' => $mitgliedschaft, 'vereinbarung' => $vereinbarung];
    }

    #[Test]
    public function beide_mitglied_summe_frueherer_eintritt_und_notiz(): void
    {
        $ziel = $this->mitglied('Erika', '2020-03-01', '24.00');
        $alt = $this->mitglied('Erika', '2018-01-01', '30.00', 'erika@example.org');

        app(Zusammenfuehrung::class)->mitFolgen($alt['partner'], $ziel['partner'], 'Eltern je Kind einmal Mitglied');

        // Doppelte Mitgliedschaft endet heute, Grund „Zusammenführung“ (kein Austritt), ihre Vereinbarung auch
        $ende = DB::table('mitgliedschaft_status')->where('mitgliedschaft_id', $alt['mitgliedschaft'])->where('status', 'beendet')->sole();
        $this->assertSame(['zusammenfuehrung', '2026-11-18'], [$ende->beendigungsgrund, DB::scalar('select lower(?::daterange)::text', [$ende->gueltig])]);
        $this->assertNull(app(Beitragsvereinbarungen::class)->am($alt['vereinbarung'], '2026-11-18'));
        // Summe schon ab Beginn des laufenden Jahres, weil der Beitrag der Dublette ab da entfällt; früherer Eintritt beim Ziel
        $this->assertSame('54.00', app(Beitragsvereinbarungen::class)->jahresbetragAm($ziel['vereinbarung'], '2026-01-01'));
        $this->assertSame('24.00', app(Beitragsvereinbarungen::class)->jahresbetragAm($ziel['vereinbarung'], '2025-12-31'));
        $this->assertSame('2018-01-01', app(Zusammenfuehrung::class)->vergleich($ziel['partner'], '2026-11-18')['eintritt']);
        $notiz = (string) DB::table('notiz')->where('partner_id', $ziel['partner'])->value('text');
        $this->assertStringContainsString('Eintritt von 01.03.2020 auf 01.01.2018 vorverlegt', $notiz);
        $this->assertStringContainsString('ab 01.01.2026 54,00 € (Summe beider Beiträge)', $notiz);
        $this->assertSame([$ziel['partner'], $alt['partner']], app(Zusammenfuehrung::class)->alle($alt['partner']));
    }

    #[Test]
    public function beitrag_der_dublette_entfaellt_rueckwirkend_solange_nichts_eingezogen_ist(): void
    {
        $ziel = $this->mitglied('Erika', '2020-03-01', '24.00');
        $alt = $this->mitglied('Erika', '2021-01-01', '30.00');
        // Der Beitragslauf 2026 hat beiden eine Forderung gestellt, bezahlt ist noch nichts (27.11.2026)
        app(Beitragslauf::class)->ausfuehren((int) auth()->id(), $this->art, 2026, null);
        $forderung = (int) DB::table('forderung')->where('mitgliedschaft_id', $alt['mitgliedschaft'])->value('id');

        app(Zusammenfuehrung::class)->mitFolgen($alt['partner'], $ziel['partner'], 'doppelt', beitrag: 'ziel');

        // Vereinbarung der Dublette ab Beginn 2026 befreit, Forderung 2026 voll gutgeschrieben, Ziel unverändert
        $this->assertNotNull(app(Beitragsvereinbarungen::class)->am($alt['vereinbarung'], '2026-01-01')?->befreiungsgrund);
        $this->assertSame('30.00', app(Beitragsvereinbarungen::class)->jahresbetragAm($alt['vereinbarung'], '2025-12-31'));
        $this->assertSame('30.00', (string) DB::table('gutschrift')->where('forderung_id', $forderung)->sum('betrag'));
        $this->assertSame('erstattung', DB::table('beitragskorrektur')->where('mitgliedschaft_id', $alt['mitgliedschaft'])->value('entscheidung'));
        $this->assertSame(0, DB::table('gutschrift')->join('forderung as f', 'f.id', '=', 'gutschrift.forderung_id')->where('f.mitgliedschaft_id', $ziel['mitgliedschaft'])->count());
        $this->assertStringContainsString('Beitrag 2026 der Mitgliedschaft', (string) DB::table('notiz')->where('partner_id', $ziel['partner'])->value('text'));
    }

    #[Test]
    public function offener_posten_der_dublette_geht_auf_den_bleibenden_eintrag_ueber(): void
    {
        $ziel = $this->mitglied('Erika', '2020-03-01', '24.00');
        $alt = $this->mitglied('Erika', '2021-01-01', '30.00');
        // Ein alter offener Posten 2024, den das Erlassen nicht erfasst (kein Lauf 2024; 30.11.2026)
        Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test', 'Test');
        $alteForderung = (int) DB::selectOne("insert into forderung (schuldner_partner_id, mitgliedschaft_id, beitragsart_id, leistungszeitraum, betrag, faellig_am, entstehungsgrund, zahlweise, bezug)
            values (?, ?, ?, daterange('2024-01-01', '2025-01-01'), 30.00, '2024-03-01', 'korrektur', 'ueberweisung', 'Testbeitrag 2024') returning id",
            [$alt['partner'], $alt['mitgliedschaft'], $this->art])->id;
        $this->assertStringContainsString('Testbeitrag 2024 30,00 €', implode(', ', app(Zusammenfuehrung::class)->hindernisse($alt['partner'])));

        app(Zusammenfuehrung::class)->mitFolgen($alt['partner'], $ziel['partner'], 'doppelt', beitrag: 'ziel');

        // Gutschrift bei der Dublette, gleicher Rest als neue Forderung mit dem bleibenden Eintrag als Schuldner
        $this->assertSame('30.00', (string) DB::table('gutschrift')->where('forderung_id', $alteForderung)->sum('betrag'));
        $neu = DB::table('forderung')->where('schuldner_partner_id', $ziel['partner'])->where('bezug', 'like', 'Übertrag%')->sole();
        $this->assertSame(['30.00', $alt['mitgliedschaft'], '2026-11-18'], [(string) $neu->betrag, (int) $neu->mitgliedschaft_id, (string) $neu->faellig_am]);
        $this->assertSame('0.00', app(Mitgliedskonto::class)->fuerPartner($alt['partner'], '2026-11-18')['saldo']);
        $this->assertSame('30.00', app(Mitgliedskonto::class)->fuerPartner($ziel['partner'], '2026-11-18')['saldo']);
        $this->assertTrue(DB::table('notiz')->where('partner_id', $ziel['partner'])->where('text', 'like', '%Testbeitrag 2024%übernommen%')->exists());
    }

    #[Test]
    public function vorverlegter_eintritt_laesst_keine_luecke_vor_der_vereinbarung_des_ziels(): void
    {
        // Wie bei 27.11.2026: Der bleibende Eintrag ist erst seit Februar Mitglied, die Dublette seit Jahren
        $ziel = $this->mitglied('Sophie', '2026-02-28', '15.00');
        $alt = $this->mitglied('Sophie', '2023-04-25', '12.00');

        app(Zusammenfuehrung::class)->mitFolgen($alt['partner'], $ziel['partner'], 'doppelt');

        // Eintritt 2023, Vereinbarung des Ziels gilt ab Jahresbeginn 2026 (Summe), damit der Beitragslauf 2026 sie findet
        $this->assertSame('27.00', app(Beitragsvereinbarungen::class)->jahresbetragAm($ziel['vereinbarung'], '2026-01-01'));
        $position = collect(app(Beitragslauf::class)->vorschau($this->art, 2026)['positionen'])->firstWhere('mitgliedschaft_id', $ziel['mitgliedschaft']);
        $this->assertNotNull($position);
        $this->assertNotSame('problemfall', $position['gruppe'], implode(', ', $position['probleme']));
        $this->assertSame('27.00', $position['jahresbetrag']);
    }

    #[Test]
    public function summe_gilt_schon_im_laufenden_jahr_mit_nachforderung_beim_ziel(): void
    {
        $ziel = $this->mitglied('Erika', '2020-03-01', '24.00');
        $alt = $this->mitglied('Erika', '2021-01-01', '30.00');
        app(Beitragslauf::class)->ausfuehren((int) auth()->id(), $this->art, 2026, null);

        app(Zusammenfuehrung::class)->mitFolgen($alt['partner'], $ziel['partner'], 'doppelt');

        // 27.11.2026: Dublette 2026 erstattet, Ziel zahlt 2026 schon die Summe; der Unterschied wird nachgefordert
        $this->assertSame('54.00', app(Beitragsvereinbarungen::class)->jahresbetragAm($ziel['vereinbarung'], '2026-01-01'));
        $nach = DB::table('forderung')->where('mitgliedschaft_id', $ziel['mitgliedschaft'])->where('entstehungsgrund', 'korrektur')->sole();
        $this->assertSame('30.00', (string) $nach->betrag);
        $this->assertSame(['erstattung', 'nachforderung'], DB::table('beitragskorrektur')->whereIn('mitgliedschaft_id', [$alt['mitgliedschaft'], $ziel['mitgliedschaft']])->orderBy('id')->pluck('entscheidung')->all());
        $this->assertStringContainsString('um 30,00 € nachgefordert', (string) DB::table('notiz')->where('partner_id', $ziel['partner'])->value('text'));
    }

    #[Test]
    public function der_hoehere_beitrag_und_nur_der_uebernommene_als_mitglied_geht_nicht(): void
    {
        $ziel = $this->mitglied('Erika', '2020-03-01', '24.00');
        $alt = $this->mitglied('Erika', '2021-01-01', '30.00');
        app(Zusammenfuehrung::class)->mitFolgen($alt['partner'], $ziel['partner'], 'doppelt', beitrag: 'hoeher');
        $this->assertSame('30.00', app(Beitragsvereinbarungen::class)->jahresbetragAm($ziel['vereinbarung'], '2026-11-18'));
        // Späterer Eintritt des übernommenen Eintrags: Eintritt bleibt
        $this->assertSame('2020-03-01', app(Zusammenfuehrung::class)->vergleich($ziel['partner'], '2026-11-18')['eintritt']);

        $mitglied = $this->mitglied('Hans', '2020-01-01', '24.00');
        $kein = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Hans', 'nachname' => 'Doppelt']);
        $this->expectExceptionMessage('laufende Mitgliedschaft');
        app(Zusammenfuehrung::class)->mitFolgen($mitglied['partner'], $kein, 'doppelt');
    }

    #[Test]
    public function dialog_zeigt_beide_eintraege_und_legt_die_mitteilung_in_den_ausgang(): void
    {
        app(Mustertexte::class)->uebernehmen(['zusammenfuehrung_mitteilung'], '2026-01-01');
        $ziel = $this->mitglied('Erika', '2020-03-01', '24.00', 'erika@example.org');
        $alt = $this->mitglied('Erika', '2018-01-01', '30.00', 'erika@example.org');

        Livewire::test(Dublettenliste::class)
            ->mountAction(TestAction::make('zusammenfuehren')->table("{$ziel['partner']}-{$alt['partner']}"))
            ->assertMountedActionModalSee(['Eintritt', '01.03.2020', '01.01.2018', '24,00 €', '30,00 €', 'Welcher Beitrag gilt danach?', 'Person benachrichtigen'])
            ->assertSchemaStateSet(['ziel' => $ziel['partner'], 'beitrag' => 'summe'], 'mountedActionSchema0')
            ->setActionData(['mitteilen' => true, 'grund' => 'zweimal angelegt'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Zusammengeführt');

        $n = DB::table('nachricht')->where('partner_id', $ziel['partner'])->where('zweck', 'zusammenfuehrung_mitteilung')->sole();
        $this->assertTrue(DB::table('nachricht_ausgang')->where('nachricht_id', $n->id)->exists());
        $text = (string) $n->inhalt_text;
        $this->assertStringContainsString('zweimal geführt', $text);
        $this->assertStringContainsString('Mitglied seit: 01.01.2018', $text);
        $this->assertStringContainsString('E-Mail: erika@example.org', $text);
        $this->assertStringContainsString('54,00 €', $text);
        $this->assertStringNotContainsString('{{', $text);
    }

    #[Test]
    public function mitteilung_laesst_sich_nachholen(): void
    {
        app(Mustertexte::class)->uebernehmen(['zusammenfuehrung_mitteilung'], '2026-01-01');
        $ziel = $this->mitglied('Erika', '2020-03-01', '24.00', 'erika@example.org');
        $alt = $this->mitglied('Erika', '2018-01-01', '30.00', 'erika@example.org');
        app(Zusammenfuehrung::class)->mitFolgen($alt['partner'], $ziel['partner'], 'Häkchen vergessen');
        $this->assertFalse(DB::table('nachricht')->where('zweck', 'zusammenfuehrung_mitteilung')->exists());
        $nummer = app(Mitgliedsnummer::class)->anzeigen((int) DB::table('mitgliedschaft')->where('id', $alt['mitgliedschaft'])->value('mitgliedsnummer'), '2026-11-18');

        Livewire::test(PartnerAnsicht::class, ['partner' => $ziel['partner']])
            ->callAction('zusammenfuehrungMitteilen')
            ->assertNotified('Mitteilung liegt im Ausgang');

        $n = DB::table('nachricht')->where('partner_id', $ziel['partner'])->where('zweck', 'zusammenfuehrung_mitteilung')->sole();
        $this->assertTrue(DB::table('nachricht_ausgang')->where('nachricht_id', $n->id)->exists());
        $this->assertStringContainsString('Mitglied seit: 01.01.2018', (string) $n->inhalt_text);
        $this->assertStringContainsString($nummer, (string) $n->inhalt_text, 'Die beendete doppelte Mitgliedschaft wird genannt');
    }
}
