<?php

declare(strict_types=1);

namespace Tests\Feature\Lastschrift;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** SEPA-Mandate (Fachkonzept 5.4.4, 8.2, I5, I14). IBAN sind bekannte Beispielnummern. */
final class MandateTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Mandate $mandate;

    private Bankverbindungen $bank;

    private int $partner;

    private int $konto;

    protected function setUp(): void
    {
        parent::setUp();

        // Uhr festhalten: Die Tests arbeiten mit festen Daten rund um den 1.1.2027. Ohne feste Uhr werden sie rot,
        // sobald diese mehr als 30 Tage zurückliegen (Begründungspflicht bei Rückwirkung, Fachkonzept 3.8).
        $this->travelTo('2026-12-15 10:00');
        $this->mandate = app(Mandate::class);
        $this->bank = app(Bankverbindungen::class);
        $this->partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ruth', 'nachname' => 'Mandatstest']);
        $this->konto = $this->bank->anlegen($this->partner, '2026-01-01', 'Ruth Mandatstest', 'DE89370400440532013000');
    }

    private function erteilen(string $am = '2026-02-01', ?string $referenz = null, ?int $konto = null, ?int $partner = null): int
    {
        return $this->mandate->erteilen($partner ?? $this->partner, $konto ?? $this->konto, $am, 'Beitrittserklärung Fassung 03/2024 (Test)', referenz: $referenz);
    }

    /** @return string Meldung des Verstoßes */
    private function verstoss(callable $aufruf): string
    {
        try {
            DB::transaction(fn () => $aufruf());
        } catch (\DomainException|QueryException $e) {
            return $e->getMessage();
        }
        $this->fail('Regel nicht gegriffen');
    }

    #[Test]
    public function referenz_wird_vergeben_und_nie_doppelt(): void
    {
        $erstes = $this->erteilen();
        $zweites = $this->erteilen();
        [$a, $b] = [DB::table('sepa_mandat')->where('id', $erstes)->value('mandatsreferenz'), DB::table('sepa_mandat')->where('id', $zweites)->value('mandatsreferenz')];
        $this->assertMatchesRegularExpression('/^MANDAT-\d{6}$/', $a);
        $this->assertNotSame($a, $b);

        // Übernommene Referenz bleibt unverändert, aber nie doppelt (I14)
        $this->erteilen(referenz: 'ALT-4711');
        $this->assertStringContainsString('gibt es schon', $this->verstoss(fn () => $this->erteilen(referenz: 'ALT-4711')));
        // SEPA-Zeichensatz
        $this->assertStringContainsString('sepa_mandat_mandatsreferenz_check', $this->verstoss(fn () => $this->erteilen(referenz: 'Müller#1')));
    }

    #[Test]
    public function aktiv_nur_mit_gueltiger_bankverbindung_des_zahlungspflichtigen(): void
    {
        // Erteilt vor Beginn der Bankverbindung (I5)
        $this->assertStringContainsString('I5', $this->verstoss(fn () => $this->erteilen('2025-12-01')));

        // Konto eines anderen Partners: anderer Inhaber braucht ein eigenes Mandat
        $andere = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Otto', 'nachname' => 'Mandatstest']);
        $fremdesKonto = $this->bank->anlegen($andere, '2026-01-01', 'Otto Mandatstest', 'DE02120300000000202051');
        $this->assertStringContainsString('neues Mandat', $this->verstoss(fn () => $this->erteilen(konto: $fremdesKonto)));

        // Die genutzte Bankverbindung lässt sich nicht beenden, solange das Mandat aktiv ist
        $mandat = $this->erteilen();
        $this->assertStringContainsString('I5', $this->verstoss(fn () => $this->bank->beenden($this->konto, '2027-01-01')));

        // Kontowechsel desselben Inhabers: neue Bankverbindung, Referenz bleibt, dann geht das Beenden
        $neu = $this->bank->anlegen($this->partner, '2026-12-01', 'Ruth Mandatstest', 'DE02500105170137075030');
        $this->mandate->kontoWechseln($mandat, '2027-01-01', $neu);
        $this->bank->beenden($this->konto, '2027-01-01');
        $this->assertSame($neu, (int) $this->mandate->am($mandat, '2027-01-01')?->bankverbindung_id);
        $this->assertSame($this->konto, (int) $this->mandate->am($mandat, '2026-12-31')?->bankverbindung_id);
    }

    #[Test]
    public function sperren_entsperren_widerrufen(): void
    {
        $mandat = $this->erteilen();
        $this->assertStringContainsString('Grund', $this->verstoss(fn () => $this->mandate->sperren($mandat, '2026-05-01', ' ')));

        $this->mandate->sperren($mandat, '2026-05-01', 'Rücklastschrift: Konto erloschen (Test)', kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->mandate->entsperren($mandat, '2026-06-01', kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->mandate->widerrufen($mandat, '2026-09-01', 'Widerruf per Schreiben (Test)', kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->assertSame(['aktiv', 'gesperrt', 'aktiv', 'widerrufen'], array_column($this->mandate->verlauf($mandat), 'status'));

        // Widerrufen ist endgültig
        $this->assertStringContainsString('neues Mandat', $this->verstoss(fn () => $this->mandate->entsperren($mandat, '2026-10-01')));
    }

    #[Test]
    public function irrtuemlicher_widerruf_laesst_sich_als_korrektur_zuruecknehmen(): void
    {
        $mandat = $this->erteilen();
        $this->mandate->sperren($mandat, '2026-05-01', 'Rücklastschrift (Test)', kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->mandate->widerrufen($mandat, '2026-09-01', 'Widerruf per Schreiben (Test)', kommentar: 'Rückwirkend nachgetragen (Test)');

        // Ohne Begründung nicht
        $this->assertStringContainsString('begründen', $this->verstoss(fn () => $this->mandate->widerrufZuruecknehmen($mandat, ' ', '2026-11-21')));

        $ab = $this->mandate->widerrufZuruecknehmen($mandat, 'Irrtümlich beim falschen Mitglied erfasst (Test)', '2026-11-21');
        $this->assertSame('2026-09-01', $ab);
        // Wieder wie vorher: gesperrt, durchgehend in einer Zeile, offen
        $verlauf = $this->mandate->verlauf($mandat);
        $this->assertSame(['aktiv', 'gesperrt'], array_column($verlauf, 'status'));
        $this->assertNull($verlauf[1]->bis);
        $this->assertSame('Rücklastschrift (Test)', $verlauf[1]->grund);

        // Im Änderungsprotokoll als Korrektur mit Begründung
        $eintrag = DB::table('aenderungsprotokoll')->where('tabelle', 'sepa_mandat_zustand')->orderByDesc('lfd_nr')->first(['aenderungsart', 'kommentar']);
        $this->assertSame(['Korrektur', 'Irrtümlich beim falschen Mitglied erfasst (Test)'], [$eintrag?->aenderungsart, $eintrag?->kommentar]);

        // Nichts mehr zurückzunehmen
        $this->assertStringContainsString('nicht widerrufen', $this->verstoss(fn () => $this->mandate->widerrufZuruecknehmen($mandat, 'noch einmal (Test)', '2026-11-21')));
    }

    #[Test]
    public function widerruf_bleibt_bei_verfall_und_ohne_bankverbindung(): void
    {
        // Verfallen: erteilt 2026-02-01, nie genutzt, verfällt am 2029-02-01
        $mandat = $this->erteilen();
        $this->mandate->widerrufen($mandat, '2026-09-01', 'Widerruf (Test)', kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->assertStringContainsString('verfallen', $this->verstoss(fn () => $this->mandate->widerrufZuruecknehmen($mandat, 'Irrtum (Test)', '2029-02-01')));

        // Bankverbindung gilt ab dem Widerrufstag nicht mehr (I5)
        $this->bank->beenden($this->konto, '2026-10-01', 'Konto aufgelöst (Test)');
        $this->assertStringContainsString('I5', $this->verstoss(fn () => $this->mandate->widerrufZuruecknehmen($mandat, 'Irrtum (Test)', '2026-11-21')));
        $this->assertSame('widerrufen', $this->mandate->am($mandat, '2026-09-01')?->status);
    }

    #[Test]
    public function uebernommenes_mandat_ohne_bekannte_nutzung_verfaellt_fruehestens_36_monate_nach_der_uebernahme(): void
    {
        // Import: 2020 unterschrieben, im Altsystem ohne Referenz eingezogen, die Bank kennt die neue Referenz nicht
        $konto = $this->bank->anlegen($this->partner, '2020-09-07', 'Ruth Mandatstest', 'DE02120300000000202051');
        $mandat = $this->mandate->erteilen($this->partner, $konto, '2020-09-07', 'Altsystem (Test)', uebernahmeGenutzt: false);
        $uebernahme = (string) DB::selectOne("select ((angelegt_am at time zone 'Europe/Berlin')::date + interval '36 months')::date::text as tag from sepa_mandat where id = ?", [$mandat])?->tag;
        $this->assertSame($uebernahme, $this->mandate->verfaelltAm($mandat));

        // Ein irrtümlicher Widerruf lässt sich darum zurücknehmen (vorher: „am 07.09.2023 verfallen“)
        $this->mandate->widerrufen($mandat, '2026-11-21', 'Widerruf (Test)');
        $this->mandate->widerrufZuruecknehmen($mandat, 'Irrtum (Test)', '2026-11-21');
        $this->assertSame('aktiv', $this->mandate->am($mandat, '2026-11-21')?->status);

        // Aus der Verwaltung erfasst: weiter ab der Unterschrift
        $this->assertSame('2023-09-07', $this->mandate->verfaelltAm($this->mandate->erteilen($this->partner, $konto, '2020-09-07', 'Papier (Test)')));
    }

    #[Test]
    public function partneransicht_erfasst_und_sperrt_mandate_nur_mit_recht(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $seite = fn () => Livewire::test(PartnerAnsicht::class, ['partner' => $this->partner]);

        $this->anmelden(Rolle::Kasse);
        $seite()->assertSee('SEPA-Mandat</td>', false)
            ->callAction('mandatErteilen', ['erteilt_am' => '2026-02-01', 'bankverbindung' => $this->konto, 'zweck' => 'beitrag',
                'mandatsart' => 'wiederkehrend', 'erteilungsweg' => 'papier', 'fassung' => 'Beitrittserklärung (Test)'])
            ->assertHasNoActionErrors()
            ->assertNotified('Gespeichert');
        $id = (int) DB::table('sepa_mandat')->where('partner_id', $this->partner)->value('id');
        $seite()->assertSee((string) DB::table('sepa_mandat')->where('id', $id)->value('mandatsreferenz'))
            ->callAction(TestAction::make('mandatStatus')->arguments(['schluessel' => $id, 'status' => 'gesperrt']), ['ab' => '2026-05-01', 'grund' => 'Rücklastschrift (Test)', 'kommentar' => 'Rückwirkend nachgetragen (Test)'])
            ->assertHasNoActionErrors();
        $this->assertSame('gesperrt', $this->mandate->am($id, '2026-05-01')?->status);

        // Irrtümlichen Widerruf zurücknehmen: Kassenprüfung sieht den Knopf ausgegraut, die Kasse darf es
        $this->mandate->widerrufen($id, '2026-09-01', 'Widerruf (Test)', kommentar: 'Rückwirkend nachgetragen (Test)');
        $zuruecknehmen = TestAction::make('mandatWiderrufZuruecknehmen')->arguments(['schluessel' => $id]);
        $pruefer = $this->mitZweitemFaktor($this->konto('Prüfer Mandatstest'));
        $this->aktiveRolle($pruefer, Rolle::Kassenpruefung, bezug: '[2026-01-01,2027-01-01)');
        $this->actingAs($pruefer);
        $seite()->assertSee('Widerruf zurücknehmen')->assertActionDisabled($zuruecknehmen);
        $this->anmelden(Rolle::Kasse);
        $seite()->callAction($zuruecknehmen, ['kommentar' => ''])->assertHasActionErrors(['kommentar' => 'required']);
        $seite()->callAction($zuruecknehmen, ['kommentar' => 'Irrtümlich erfasst (Test)'])->assertHasNoActionErrors()->assertNotified('Gespeichert');
        $this->assertSame('gesperrt', $this->mandate->am($id, '2026-09-01')?->status);
        $seite()->assertDontSee('Widerruf zurücknehmen');

        // Schriftführung sieht keine Bankdaten, also auch keine Mandate
        $this->anmelden(Rolle::Schriftfuehrung);
        // (an der Mandatsreferenz, weil der Zweck „Bitte um ein neues SEPA-Mandat“ im Reiter Kommunikation steht)
        $seite()->assertDontSee((string) DB::table('sepa_mandat')->where('id', $id)->value('mandatsreferenz'))->assertActionHidden('mandatErteilen');
    }

    /** Statuswechsel ohne Folgefrage (8.12.2026): spätere Zustände mit gleicher Ausgangslage ziehen mit, ein Widerruf bleibt */
    #[Test]
    public function sperre_zieht_ueber_spaetere_kontowechsel_bis_zum_widerruf(): void
    {
        Carbon::setTestNow('2026-05-01 10:00:00'); // alles in der Zukunft: ohne Begründungspflicht für Rückwirkung (3.8)
        $id = $this->erteilen();
        $neu = $this->bank->anlegen($this->partner, '2026-01-01', 'Ruth Mandatstest', 'DE12500105170648489890');
        DB::transaction(function () use ($id, $neu): void {
            $this->mandate->kontoWechseln($id, '2026-11-01', $neu);
            $this->mandate->widerrufen($id, '2027-01-01', 'Kündigung zum Jahresende (Test)');
        });

        // Kontowechsel rückwirkend vor einem schon eingetragenen Widerruf: geht ohne Rückfrage
        DB::transaction(fn () => $this->mandate->sperren($id, '2026-06-01', 'Rücklastschrift AC04 (Test)'));
        $verlauf = array_map(fn (\stdClass $z): array => [$z->ab, $z->status, (int) $z->bankverbindung_id], $this->mandate->verlauf($id));
        $this->assertSame([
            ['2026-02-01', 'aktiv', $this->konto],
            ['2026-06-01', 'gesperrt', $this->konto],
            ['2026-11-01', 'gesperrt', $neu],
            ['2027-01-01', 'widerrufen', $neu],
        ], $verlauf);

        // Entsperren ebenso: bis zum Widerruf
        DB::transaction(fn () => $this->mandate->entsperren($id, '2026-07-01'));
        $this->assertSame(['aktiv', 'aktiv', 'widerrufen'], array_slice(array_column($this->mandate->verlauf($id), 'status'), 2));
    }
}
