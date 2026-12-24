<?php

declare(strict_types=1);

namespace Tests\Feature\Spenden;

use App\Beitraege\Guthaben;
use App\Beitraege\Guthabenrueckzahlungen;
use App\Filament\Seiten\Spenden\Bescheidliste;
use App\Filament\Seiten\Spenden\Bestaetigungsliste;
use App\Filament\Seiten\Spenden\Spendenliste;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sammelueberweisungen;
use App\Kassenbuch\Sphaere;
use App\Kommunikation\Dokumentversand;
use App\Kommunikation\Vorlagen;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Spenden\Bescheide;
use App\Spenden\Spenden;
use App\Spenden\Zuwendungsbestaetigungen;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Elektronische Bestätigung, Dank, Versand und Überweisungsdatei (Fachkonzept 9.1, 9.2, 10.13, 7.10). Daten erfunden. */
final class VersandTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $kasse;

    private int $ida;

    private int $giro;

    private int $spende;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        $this->travelTo('2026-06-10 10:00');
        app(Geschaeftsjahre::class)->anlegen(2026);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2026-01-01', 'Testgiro', iban: 'DE89370400440532013000');
        $kategorie = app(Buchungskategorien::class)->mitSphaere('2026-01-01', 'Testspenden', Richtung::Einnahme, Sphaere::Ideell);
        $this->ida = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Ida', 'nachname' => 'Spende'], anschrift: ['strasse' => 'Testweg', 'hausnummer' => '1', 'plz' => '68159', 'ort' => 'Mannheim'], email: 'ida@example.org');
        $this->kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($this->kasse, Rolle::Kasse, '2020-01-01');
        $this->actingAs($this->kasse);
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2026-05-01', '500.00');
        $buchung = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2026-05-01', 'Spende', [$umsatz], [new Buchungszeile('500.00', $kategorie, Sphaere::Ideell)]);
        $this->spende = app(Spenden::class)->ausBuchung((int) DB::table('buchung_zeile')->where('buchung_id', $buchung)->value('id'), $this->ida);
        $this->parameter('spenden.bestaetigung_freigegeben', true);
        $schrift = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($schrift);
        $v = app(Vorlagen::class);
        foreach (['zuwendungsbestaetigung', 'spendendank'] as $zweck) {
            $v->anlegen($zweck, 'email', '2026-01-01', $zweck, 'Betreff', "{{briefanrede}},\n\nText.");
        }
        $this->actingAs($this->kasse);
    }

    private function parameter(string $schluessel, mixed $wert): void
    {
        app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Beschluss (Test)', kommentar: 'Test', heute: '2020-01-01');
    }

    #[Test]
    public function elektronisch_nur_nach_anzeige_beim_finanzamt_und_dann_mit_versand(): void
    {
        $dienst = app(Zuwendungsbestaetigungen::class);
        $this->parameter('spenden.bestaetigung_elektronisch', true);
        app(Bescheide::class)->erfassen('freistellung', 'Mannheim', '38/1', '2025-01-01', '2023', 'Förderung der Erziehung', null);
        $papier = $dienst->einzeln($this->spende);
        $this->assertSame('papier', DB::table('zuwendungsbestaetigung')->where('id', $papier)->value('form'));
        $dienst->stornieren($papier, 'Test');
        app(Bescheide::class)->erfassen('freistellung', 'Mannheim', '38/1', '2026-01-01', '2024', 'Förderung der Erziehung', '2026-02-01');
        $id = $dienst->einzeln($this->spende);
        $b = DB::table('zuwendungsbestaetigung')->where('id', $id)->first() ?? $this->fail();
        $this->assertSame('elektronisch', $b->form);
        // Die Bescheidliste zeigt den Tag der Anzeige, die Bestätigungsliste wer ausgestellt hat (Abgleich „Daten ohne Anzeige“)
        Filament::setCurrentPanel('verwaltung');
        Livewire::test(Bescheidliste::class)->assertSee('Maschinell angezeigt')->assertSee('01.02.2026')->assertSee('Erfasst von Kasse');
        Livewire::test(Bestaetigungsliste::class)->assertSee('Ausgestellt von Kasse')->assertSee('Storniert von Kasse');
        $dienst->versenden($id);
        $this->assertTrue(Dokumentversand::versendet((int) $b->dokument_id));
        $this->assertSame(1, DB::table('nachricht_ausgang')->count());
        $this->expectExceptionMessage('storniert');
        $dienst->versenden($papier);
    }

    #[Test]
    public function der_dank_wird_vorgeschlagen_und_verschwindet_nach_dem_danken(): void
    {
        $dienst = app(Spenden::class);
        $this->assertSame(0, $dienst->ohneDank());
        $this->parameter('spenden.dank_ab', '100.00');
        $this->assertSame(1, $dienst->ohneDank());
        $dienst->danken($this->spende);
        $this->assertSame(0, $dienst->ohneDank());
        $this->assertSame('spendendank', DB::table('nachricht')->value('zweck'));
    }

    #[Test]
    public function markierte_spenden_danken_bestaetigen_und_versenden(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->parameter('spenden.bestaetigung_elektronisch', true);
        app(Bescheide::class)->erfassen('freistellung', 'Mannheim', '38/1', '2026-01-01', '2024', 'Förderung der Erziehung', '2026-02-01');
        $zeile = [(string) $this->spende];

        Livewire::test(Spendenliste::class)->selectTableRecords($zeile)
            ->callAction(TestAction::make('alleDanken')->table()->bulk())->assertNotified('1 Dank in den Ausgang gelegt');
        // Ein zweites Mal wird übersprungen, nichts geht doppelt
        Livewire::test(Spendenliste::class)->selectTableRecords($zeile)
            ->callAction(TestAction::make('alleDanken')->table()->bulk())->assertNotified('Nichts in den Ausgang gelegt');
        $this->assertSame(1, DB::table('nachricht')->where('zweck', 'spendendank')->count());

        Livewire::test(Spendenliste::class)->selectTableRecords($zeile)
            ->callAction(TestAction::make('alleBestaetigen')->table()->bulk())->assertNotified('1 Bestätigung ausgestellt');
        $id = (string) DB::table('zuwendungsbestaetigung')->value('id');

        Livewire::test(Bestaetigungsliste::class)->selectTableRecords([$id])
            ->callAction(TestAction::make('alleVersenden')->table()->bulk())->assertNotified('1 Bestätigung in den Ausgang gelegt');
        Livewire::test(Bestaetigungsliste::class)->selectTableRecords([$id])
            ->callAction(TestAction::make('alleVersenden')->table()->bulk())->assertNotified('Nichts in den Ausgang gelegt');
        $this->assertSame(1, DB::table('nachricht')->where('zweck', 'zuwendungsbestaetigung')->count());
    }

    #[Test]
    public function jede_auszahlung_steht_in_hoechstens_einer_ueberweisungsdatei(): void
    {
        $this->parameter('lastschrift.name_bei_bank', 'Testverein e. V.');
        $umsatz = (int) DB::table('kontoumsatz')->value('id');
        $guthaben = app(Guthaben::class)->vermerken($this->kasse->id, $umsatz, $this->ida, '20.00');
        $r = app(Guthabenrueckzahlungen::class)->beantragen($guthaben, '20.00', 'Ida Spende', 'DE89370400440532013000');
        $vorsitz = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($vorsitz, Rolle::Vorsitz, '2020-01-01');
        $this->actingAs($vorsitz);
        app(Guthabenrueckzahlungen::class)->entscheiden($r, true);
        $this->actingAs($this->kasse);
        $dienst = app(Sammelueberweisungen::class);
        $this->assertSame(['r'.$r], array_keys($dienst->offene()));
        $datei = $dienst->erzeugen(['r'.$r]);
        $xml = simplexml_load_string($datei['xml']);
        $this->assertNotFalse($xml);
        $this->assertStringContainsString('<InstdAmt Ccy="EUR">20.00</InstdAmt>', $datei['xml']);
        $this->assertSame([], $dienst->offene());
        $dienst->verwerfen((int) DB::table('ueberweisungsdatei')->value('id'), 'nicht eingereicht');
        $this->assertCount(1, $dienst->offene());
        $this->expectExceptionMessage('offene Auszahlungen');
        $dienst->erzeugen(['a999']);
    }
}
