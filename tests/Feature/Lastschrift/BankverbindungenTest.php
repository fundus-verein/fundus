<?php

declare(strict_types=1);

namespace Tests\Feature\Lastschrift;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Lastschrift\Bankverbindungen;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Bankverbindungen von Partnern (Fachkonzept 5.4.4, 8.2). Alle IBAN sind Testnummern mit gültiger Prüfziffer. */
final class BankverbindungenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const IBAN = 'DE89370400440532013000';

    private const IBAN_NEU = 'DE02120300000000202051';

    private Bankverbindungen $bank;

    private int $partner;

    protected function setUp(): void
    {
        parent::setUp();

        // Uhr festhalten: Die Tests arbeiten mit festen Daten rund um den 1.1.2027. Ohne feste Uhr werden sie rot,
        // sobald diese mehr als 30 Tage zurückliegen (Begründungspflicht bei Rückwirkung, Fachkonzept 3.8).
        $this->travelTo('2026-12-15 10:00');
        $this->bank = app(Bankverbindungen::class);
        $this->partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Tilda', 'nachname' => 'Kontotest']);
    }

    private function fehler(callable $aufruf): string
    {
        try {
            $aufruf();
        } catch (\DomainException $e) {
            return $e->getMessage();
        }
        $this->fail('Regel nicht gegriffen');
    }

    #[Test]
    public function anlegen_prueft_und_vereinheitlicht(): void
    {
        $id = $this->bank->anlegen($this->partner, '2026-01-01', ' Tilda Kontotest ', 'de89 3704 0044 0532 0130 00', 'cobade ffxxx');
        $v = $this->bank->am($id, '2026-01-01');
        $this->assertSame(['Tilda Kontotest', self::IBAN, 'COBADEFFXXX'], [$v?->kontoinhaber, $v?->iban, $v?->bic]);
        $this->assertSame('DE89 3704 0044 0532 0130 00', Bankverbindungen::ibanAnzeigen(self::IBAN));

        $this->assertStringContainsString('Prüfziffer', $this->fehler(fn () => $this->bank->anlegen($this->partner, '2026-01-01', 'Tilda Kontotest', 'DE89370400440532013001')));
        $this->assertStringContainsString('BIC', $this->fehler(fn () => $this->bank->anlegen($this->partner, '2026-01-01', 'Tilda Kontotest', self::IBAN_NEU, 'COBA')));
        $this->assertStringContainsString('Kontoinhaber', $this->fehler(fn () => $this->bank->anlegen($this->partner, '2026-01-01', str_repeat('x', 71), self::IBAN_NEU)));
        // „falls abweichend“: leer heißt, das Mitglied selbst ist Kontoinhaber
        $leer = $this->bank->anlegen($this->partner, '2026-01-01', '  ', self::IBAN_NEU);
        $this->assertNull($this->bank->am($leer, '2026-01-01')?->kontoinhaber);
        // Dieselbe IBAN nicht zweimal beim selben Partner
        $this->assertStringContainsString('schon erfasst', $this->fehler(fn () => $this->bank->anlegen($this->partner, '2027-01-01', 'Tilda Kontotest', self::IBAN)));
    }

    #[Test]
    public function kontowechsel_ist_eine_fortschreibung(): void
    {
        $id = $this->bank->anlegen($this->partner, '2026-01-01', 'Tilda Kontotest', self::IBAN);
        $this->bank->aendern($id, '2026-07-01', ['iban' => self::IBAN_NEU], kommentar: 'Rückwirkend nachgetragen (Test)');

        $this->assertSame(self::IBAN, $this->bank->am($id, '2026-06-30')?->iban);
        $neu = $this->bank->am($id, '2026-07-01');
        $this->assertSame([self::IBAN_NEU, 'Tilda Kontotest'], [$neu?->iban, $neu?->kontoinhaber], 'nicht genannte Angaben bleiben');
        $this->assertCount(2, $this->bank->fuerPartner($this->partner)[0]['verlauf']);

        $this->bank->beenden($id, '2027-01-01');
        $this->assertNull($this->bank->am($id, '2027-01-01'));
    }

    #[Test]
    public function datenbank_prueft_das_format(): void
    {
        $id = $this->bank->anlegen($this->partner, '2026-01-01', 'Tilda Kontotest', self::IBAN);

        // Die IBAN selbst ist verschlüsselt (E-08); die Datenbank prüft das Format des Suchwerts
        $this->expectException(QueryException::class);
        DB::table('bankverbindung_zustand')->where('bankverbindung_id', $id)->update(['iban_suchwert' => 'DE893704']);
    }

    #[Test]
    public function partneransicht_zeigt_bankdaten_nur_mit_recht(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $seite = fn () => Livewire::test(PartnerAnsicht::class, ['partner' => $this->partner]);

        // Kasse: sehen und ändern
        $this->anmelden(Rolle::Kasse);
        $seite()->assertSee('Bankverbindung</td>', false)
            ->callAction('bankverbindungHinzufuegen', ['ab' => '2026-01-01', 'kontoinhaber' => 'Tilda Kontotest', 'iban' => 'DE89 3704 0044 0532 0130 00'])
            ->assertHasNoActionErrors()
            ->assertNotified('Gespeichert');
        $id = (int) DB::table('bankverbindung')->where('partner_id', $this->partner)->value('id');
        // Gekürzt, voll erst nach „IBAN zeigen“; erst das zählt im Zugriffsprotokoll (26.11.2026)
        $vorher = DB::table('zugriffsprotokoll')->count();
        $seite()->assertSee('DE89 … 3000')->assertDontSee('DE89 3704 0044 0532 0130 00');
        $this->assertSame($vorher, DB::table('zugriffsprotokoll')->count());
        $seite()->call('ibanZeigen')->assertSee('DE89 3704 0044 0532 0130 00')
            ->callAction(TestAction::make('bankverbindungAendern')->arguments(['schluessel' => $id]), ['ab' => '2026-07-01', 'kontoinhaber' => 'Tilda Kontotest', 'iban' => self::IBAN_NEU, 'kommentar' => 'Rückwirkend nachgetragen (Test)'])
            ->assertHasNoActionErrors();
        $this->assertSame(self::IBAN_NEU, $this->bank->am($id, '2026-07-01')?->iban);
        $this->assertSame($vorher + 1, DB::table('zugriffsprotokoll')->count());

        // Schriftführung: Mitglieder ja, Bankdaten nein
        $this->anmelden(Rolle::Schriftfuehrung);
        $seite()->assertDontSee('Bankverbindung</td>', false)->assertDontSee('DE02 1203')
            ->assertActionHidden('bankverbindungHinzufuegen');
        $seite()->call('ibanZeigen')->assertForbidden();
    }
}
