<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Models\Buchung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Storno (Fachkonzept 10.8): Gegenbuchung mit Verweis, Umsatz wieder offen, Neubuchung (I16) */
final class StornoTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Buchungen $buchungen;

    private Kontoumsaetze $umsaetze;

    private int $jahr;

    private int $giro;

    private int $beitrag;

    private int $gebuehr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buchungen = app(Buchungen::class);
        $this->umsaetze = app(Kontoumsaetze::class);

        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $kategorien = app(Buchungskategorien::class);
        $this->beitrag = $kategorien->mitSphaere('2027-01-01', 'Testbeitrag', Richtung::Einnahme, Sphaere::Ideell);
        $this->gebuehr = $kategorien->mitSphaere('2027-01-01', 'Testgebühr', Richtung::Ausgabe, Sphaere::Vermoegensverwaltung);

        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $this->actingAs($kasse);
    }

    /**
     * Rücklastschrift mit zwei Zeilen, mit Beleg festgeschrieben.
     *
     * @return array{0: int, 1: int} [Buchung, Umsatz]
     */
    private function festgeschrieben(): array
    {
        $umsatz = $this->umsaetze->erfassen($this->giro, '2027-02-14', '-22.13', ['verwendungszweck' => 'RUECKLASTSCHRIFT']);
        $buchung = $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-14', 'Rücklastschrift', [$umsatz], [
            new Buchungszeile('-20.00', $this->beitrag, Sphaere::Ideell),
            new Buchungszeile('-2.13', $this->gebuehr, Sphaere::Ideell),   // falsche Sphäre, wird storniert
        ]);
        $belege = app(Belege::class);
        $belege->verknuepfen($belege->anlegen($this->jahr, 'bankmitteilung', '2027-02-14', ablageort: 'Ordner Bank'), $buchung);
        $this->buchungen->festschreiben([$buchung]);

        return [$buchung, $umsatz];
    }

    #[Test]
    public function storno_hebt_auf_und_der_umsatz_wird_neu_gebucht(): void
    {
        [$buchung, $umsatz] = $this->festgeschrieben();
        $this->assertSame([], $this->umsaetze->klaerungsliste());

        $storno = $this->buchungen->stornieren($buchung, '2027-03-01', 'Gebühr gehört zur Vermögensverwaltung');

        $kopf = DB::table('buchung')->where('id', $storno)->sole();
        $this->assertSame([Buchungsart::Storno->value, 'festgeschrieben', $buchung], [$kopf->buchungsart, $kopf->status, (int) $kopf->storno_von]);
        $this->assertSame(['20.00', '2.13'], DB::table('buchung_zeile')->where('buchung_id', $storno)->orderBy('id')->pluck('betrag')->all());
        $this->assertSame(1, DB::table('belegverknuepfung')->where('buchung_id', $storno)->count(), 'das Storno übernimmt den Beleg');

        // Der Umsatz ist wieder offen (I16) und wird richtig neu gebucht
        $this->assertSame([$umsatz], array_map(fn (\stdClass $u): int => (int) $u->id, $this->umsaetze->klaerungsliste()));
        $neu = $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-01', 'Rücklastschrift', [$umsatz], [
            new Buchungszeile('-20.00', $this->beitrag, Sphaere::Ideell),
            new Buchungszeile('-2.13', $this->gebuehr, Sphaere::Vermoegensverwaltung),
        ]);
        $this->assertSame([], $this->umsaetze->klaerungsliste());

        // Die stornierte Buchung bleibt unverändert und mit ihrem Umsatz verbunden
        $this->assertTrue(DB::table('buchung_kontoumsatz')->where(['buchung_id' => $buchung, 'kontoumsatz_id' => $umsatz])->exists());
        $this->assertSame($storno, Buchung::liste()->findOrFail($buchung)->storniert_durch);

        // Den Umsatz zusätzlich in eine dritte Buchung zu stecken, scheitert (I16)
        $andererUmsatz = $this->umsaetze->erfassen($this->giro, '2027-03-05', '5.00');
        $dritte = $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-05', 'Beitrag', [$andererUmsatz], [
            new Buchungszeile('5.00', $this->beitrag, Sphaere::Ideell),
        ]);
        $this->assertNotSame($neu, $dritte);
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('I16');
        DB::transaction(fn () => DB::table('buchung_kontoumsatz')->insert(['buchung_id' => $dritte, 'kontoumsatz_id' => $umsatz]));
    }

    #[Test]
    public function nur_festgeschriebene_und_nur_einmal(): void
    {
        $umsatz = $this->umsaetze->erfassen($this->giro, '2027-02-14', '10.00');
        $erfasst = $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-14', 'Beitrag', [$umsatz], [
            new Buchungszeile('10.00', $this->beitrag, Sphaere::Ideell),
        ]);
        try {
            $this->buchungen->stornieren($erfasst, '2027-03-01', 'Test');
            $this->fail('Eine erfasste Buchung wird verworfen, nicht storniert.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('verworfen', $e->getMessage());
        }

        [$buchung] = $this->festgeschrieben();
        $storno = $this->buchungen->stornieren($buchung, '2027-03-01', 'Test');
        foreach ([$buchung, $storno] as $id) {
            try {
                $this->buchungen->stornieren($id, '2027-03-02', 'noch einmal');
                $this->fail('Doppeltes Storno oder Storno eines Stornos hätte scheitern müssen.');
            } catch (\DomainException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    #[Test]
    public function die_datenbank_verlangt_genau_die_umgekehrten_zeilen(): void
    {
        [$buchung] = $this->festgeschrieben();

        // Am Dienst vorbei: ein Storno mit nur einer Zeile
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('umgekehrtem Vorzeichen');
        Kontextpflicht::testaufbau(fn () => DB::transaction(function () use ($buchung): void {
            $id = (int) DB::table('buchung')->insertGetId([
                'geschaeftsjahr_id' => $this->jahr, 'buchungsdatum' => '2027-03-01', 'buchungsart' => 'Storno',
                'buchungstext' => 'halbes Storno', 'storno_von' => $buchung,
            ]);
            DB::table('buchung_zeile')->insert(['buchung_id' => $id, 'betrag' => '20.00', 'buchungskategorie_id' => $this->beitrag, 'sphaere' => 'ideell']);
            DB::table('belegverknuepfung')->insert(['beleg_id' => DB::table('beleg')->value('id'), 'buchung_id' => $id]);
            DB::table('buchung')->where('id', $id)->update(['status' => 'festgeschrieben', 'festgeschrieben_am' => now()]);
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        }));
    }

    #[Test]
    public function kasse_storniert_in_der_oberflaeche(): void
    {
        Filament::setCurrentPanel('verwaltung');
        [$buchung] = $this->festgeschrieben();

        Livewire::test(Buchungsliste::class)
            ->callAction(TestAction::make('stornieren')->table(Buchung::liste()->findOrFail($buchung)), [
                'buchungsdatum' => '2027-03-01',
                'begruendung' => 'falsche Sphäre',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Storniert');

        $storno = (int) DB::table('buchung')->where('storno_von', $buchung)->value('id');
        $this->assertSame('Storno zu Nr. '.$buchung.': falsche Sphäre',
            DB::table('buchung')->where('id', $storno)->value('buchungstext'));

        // Beide verweisen aufeinander: in der Liste und im Fenster „Ansehen“
        Livewire::test(Buchungsliste::class)
            ->assertTableColumnStateSet('status', 'festgeschrieben', Buchung::liste()->findOrFail($buchung))
            ->assertTableColumnFormattedStateSet('status', 'storniert durch Nr. '.$storno, Buchung::liste()->findOrFail($buchung))
            ->assertTableColumnStateSet('storno_von', $buchung, Buchung::liste()->findOrFail($storno));
        Livewire::withQueryParams(['tableAction' => 'ansehen', 'tableActionRecord' => $buchung])->test(Buchungsliste::class)
            ->call('loadTable')->call('mountDefaultActions')
            ->assertMountedActionModalSee('Storniert durch Nr. '.$storno)
            // Kein Sprung mehr, sondern Wechsel im selben Fenster (24.11.2026)
            ->assertMountedActionModalSee('stornoWechseln');
    }
}
