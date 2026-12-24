<?php

declare(strict_types=1);

namespace Tests\Feature\Lastschrift;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Lastschrift\Vorabankuendigungen;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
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

/**
 * Erteilung eines SEPA-Mandats und Vorabankündigung korrigieren (Fachkonzept 8.2, 8.3; 27.11.2026): eigene Zeile mit
 * Begründung, der Anker nur zusammen mit ihr, die Ankündigung selbst bleibt. IBAN sind bekannte Beispielnummern.
 */
final class MandatKorrekturTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Mandate $mandate;

    private int $partner;

    private int $konto;

    private int $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-27 10:00:00');
        $user = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($user, Rolle::Kasse, '2020-01-01');
        $this->actingAs($user);
        $this->user = (int) $user->id;
        $this->mandate = app(Mandate::class);
        $this->partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ruth', 'nachname' => 'Korrekturtest']);
        $this->konto = app(Bankverbindungen::class)->anlegen($this->partner, '2026-01-01', 'Ruth Korrekturtest', 'DE89370400440532013000');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function mandat(string $am = '2026-03-01'): int
    {
        return $this->mandate->erteilen($this->partner, $this->konto, $am, 'Beitrittserklärung Fassung 03/2024 (Test)');
    }

    #[Test]
    public function erteilung_korrigieren_mit_begruendung_und_eigener_zeile(): void
    {
        $id = $this->mandat();

        // Früher: der erste Zustand folgt dem neuen Erteilungstag
        $this->mandate->erteilungKorrigieren($id, '2026-02-15', 'online', 'Datum laut unterschriebenem Formular');
        $m = DB::table('sepa_mandat')->where('id', $id)->first();
        $this->assertInstanceOf(\stdClass::class, $m);
        $this->assertSame(['2026-02-15', 'online'], [(string) $m->erteilt_am, $m->erteilungsweg]);
        $this->assertSame('2026-02-15', $this->mandate->verlauf($id)[0]->ab);
        $k = DB::table('sepa_mandat_aenderung')->where('sepa_mandat_id', $id)->sole();
        $this->assertSame(['2026-03-01', '2026-02-15', 'papier', 'online', $this->user],
            [(string) $k->erteilt_am_alt, (string) $k->erteilt_am, $k->erteilungsweg_alt, $k->erteilungsweg, (int) $k->geaendert_von]);
        $this->assertSame('Datum laut unterschriebenem Formular', $this->mandate->erteilungskorrekturen($id)[0]->begruendung);

        // Später: wieder zurück, der Zustand auch
        $this->mandate->erteilungKorrigieren($id, '2026-04-01', 'papier', 'doch erst im April unterschrieben');
        $this->assertSame('2026-04-01', $this->mandate->verlauf($id)[0]->ab);
        $this->assertCount(2, $this->mandate->erteilungskorrekturen($id));

        // Vor dem Beginn der Bankverbindung (01.01.2026): erteilt früher, aktiv erst ab dem bisherigen Tag (I5)
        $this->mandate->erteilungKorrigieren($id, '2025-12-10', 'papier', 'Formular schon im Dezember unterschrieben');
        $this->assertSame('2025-12-10', (string) DB::table('sepa_mandat')->where('id', $id)->value('erteilt_am'));
        $this->assertSame('2026-04-01', $this->mandate->verlauf($id)[0]->ab);
    }

    #[Test]
    public function ohne_begruendung_in_der_zukunft_oder_unveraendert_geht_es_nicht(): void
    {
        $id = $this->mandat();
        foreach ([
            fn () => $this->mandate->erteilungKorrigieren($id, '2026-02-01', 'papier', ' '),
            fn () => $this->mandate->erteilungKorrigieren($id, '2026-12-01', 'papier', 'Zukunft'),
            fn () => $this->mandate->erteilungKorrigieren($id, '2026-03-01', 'papier', 'nichts geändert'),
        ] as $aufruf) {
            try {
                $aufruf();
                $this->fail('Regel nicht gegriffen');
            } catch (\DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function die_datenbank_laesst_den_anker_nur_mit_korrekturzeile_aendern(): void
    {
        $id = $this->mandat();
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('nur mit einer begründeten Korrektur');
        DB::transaction(function () use ($id): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Test', kommentar: 'am Dienst vorbei');
            DB::table('sepa_mandat')->where('id', $id)->update(['erteilt_am' => '2026-02-01']);
        });
    }

    #[Test]
    public function ankuendigung_korrigieren_neue_zeile_und_es_gilt_die_juengste(): void
    {
        $id = $this->mandat();
        $ankuendigung = DB::transaction(function () use ($id): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');

            return (int) DB::table('vorabankuendigung')->insertGetId(['sepa_mandat_id' => $id, 'bankverbindung_id' => $this->konto, 'art' => 'dauer',
                'betrag' => '24.00', 'termin' => '2026-12-01', 'angekuendigt_am' => '2026-11-20', 'kanal' => 'brief', 'ziel' => 'Testweg 1, 68159 Mannheim',
                'nachricht' => 'Dauerankündigung (Test)', 'vermerkt_von' => $this->user]);
        });
        $dienst = app(Vorabankuendigungen::class);

        $dienst->korrigieren($this->user, $ankuendigung, '2026-03-01', 'anders', 'persönlich', 'stand schon auf der Beitrittserklärung');
        $letzte = $dienst->standFuerMandat($id, '2026-11-27')['letzte'];
        $this->assertInstanceOf(\stdClass::class, $letzte);
        $this->assertSame(['2026-03-01', 'anders', 'persönlich', true], [$letzte->angekuendigt_am, $letzte->kanal, $letzte->ziel, (bool) $letzte->korrigiert]);
        $this->assertSame('2026-11-20', (string) DB::table('vorabankuendigung')->where('id', $ankuendigung)->value('angekuendigt_am'), 'die Ankündigung selbst bleibt');

        $dienst->korrigieren($this->user, $ankuendigung, '2026-03-02', 'portal', null, 'doch im Portal');
        $letzte = $dienst->standFuerMandat($id, '2026-11-27')['letzte'];
        $this->assertInstanceOf(\stdClass::class, $letzte);
        $this->assertSame(['2026-03-02', 'portal', null], [$letzte->angekuendigt_am, $letzte->kanal, $letzte->ziel]);

        // Nach dem Einzug angekündigt geht nicht
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('vor dem Einzug');
        $dienst->korrigieren($this->user, $ankuendigung, '2026-12-02', 'brief', 'Testweg 1', 'falsch');
    }

    #[Test]
    public function korrektur_ueber_die_partneransicht(): void
    {
        $id = $this->mandat();
        Filament::setCurrentPanel('verwaltung');
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->partner])
            ->callAction(TestAction::make('mandatErteilungKorrigieren')->arguments(['schluessel' => $id]),
                ['erteilt_am' => '2026-02-20', 'erteilungsweg' => 'papier', 'begruendung' => 'Tippfehler beim Erfassen'])
            ->assertHasNoActionErrors();
        $this->assertSame('2026-02-20', (string) DB::table('sepa_mandat')->where('id', $id)->value('erteilt_am'));
    }
}
