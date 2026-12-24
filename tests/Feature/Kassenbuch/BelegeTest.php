<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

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
use App\Models\User;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Belege, Belegpflicht und Festschreiben (Fachkonzept 10.6, 10.8; I18, I19, I20, I63, I64) */
final class BelegeTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Belege $belege;

    private Buchungen $buchungen;

    private int $jahr;

    private int $giro;

    private int $beitrag;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        $this->belege = app(Belege::class);
        $this->buchungen = app(Buchungen::class);

        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $this->beitrag = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Testbeitrag', Richtung::Einnahme, Sphaere::Ideell);
        // Festschreiben prüft das Recht im Dienst (Audit B-06): angemeldet als Kasse
        $this->anmelden(Rolle::Kasse);
    }

    private function buchung(string $betrag = '30.00', string $datum = '2027-03-01'): int
    {
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, $datum, $betrag);

        return $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, $datum, 'Testbeitrag', [$umsatz], [
            new Buchungszeile($betrag, $this->beitrag, Sphaere::Ideell),
        ]);
    }

    private function papierbeleg(): int
    {
        return $this->belege->anlegen($this->jahr, 'quittung', '2027-03-01', 'Testladen', '30.00', ablageort: 'Ordner 2027, Fach 3');
    }

    private function buchungsstatus(int $buchungId): string
    {
        return (string) DB::table('buchung')->where('id', $buchungId)->value('status');
    }

    #[Test]
    public function belegnummern_laufen_je_geschaeftsjahr_fortlaufend(): void
    {
        $erster = $this->papierbeleg();
        $zweiter = $this->papierbeleg();

        $this->assertSame(['2027-0001', '2027-0002'], DB::table('beleg')->whereIn('id', [$erster, $zweiter])
            ->orderBy('id')->pluck('belegnummer')->all());
    }

    #[Test]
    public function ohne_beleg_laesst_sich_nicht_festschreiben(): void
    {
        $buchung = $this->buchung();

        try {
            $this->buchungen->festschreiben([$buchung]);
            $this->fail('Die Datenbank hätte das verhindern müssen (I18).');
        } catch (QueryException $e) {
            $this->assertStringContainsString('I18', $e->getMessage());
        }
        $this->assertSame('erfasst', $this->buchungsstatus($buchung));
    }

    #[Test]
    public function mit_beleg_festgeschrieben_ist_die_buchung_samt_belegen_fest(): void
    {
        $buchung = $this->buchung();
        $beleg = $this->papierbeleg();
        $this->belege->verknuepfen($beleg, $buchung);

        $this->assertSame(1, $this->buchungen->festschreiben([$buchung]));
        $zeile = DB::table('buchung')->where('id', $buchung)->sole();
        $this->assertSame(['festgeschrieben', (int) auth()->id()], [$zeile->status, (int) $zeile->festgeschrieben_von]);

        // Der Ordner darf umziehen, der Inhalt des Belegs bleibt (I19)
        $this->belege->berichtigen($beleg, ['ablageort' => 'Archiv Keller'], 'Ordner umgezogen');
        $this->assertSame('Archiv Keller', DB::table('beleg')->where('id', $beleg)->value('ablageort'));

        // Ein später eintreffender Kontoauszug kommt noch dazu
        $this->belege->verknuepfen($this->belege->anlegen($this->jahr, 'kontoauszug', '2027-03-31', ablageort: 'Auszüge 2027'), $buchung);

        foreach ([
            'Betrag ändern' => fn () => $this->belege->berichtigen($beleg, ['betrag' => '31.00'], 'Tippfehler'),
            'Verknüpfung lösen' => fn () => $this->belege->loesen($beleg, $buchung, 'falscher Beleg'),
        ] as $was => $versuch) {
            try {
                $versuch();
                $this->fail("{$was}: Die Datenbank hätte das verhindern müssen (I19).");
            } catch (QueryException $e) {
                $this->assertStringContainsString('I19', $e->getMessage(), $was);
            }
        }
    }

    #[Test]
    public function ein_beleg_wird_nie_geloescht_und_storniert_behaelt_er_seine_nummer(): void
    {
        $beleg = $this->papierbeleg();

        try {
            DB::transaction(fn () => DB::table('beleg')->where('id', $beleg)->delete());
            $this->fail('Löschen hätte scheitern müssen.');
        } catch (QueryException $e) {
            $this->assertContains($e->getCode(), ['42501', '23514']);   // kein Recht oder Trigger (I20)
        }

        $buchung = $this->buchung();
        $this->belege->verknuepfen($beleg, $buchung);
        try {
            $this->belege->stornieren($beleg, 'doppelt erfasst');
            $this->fail('Ein verknüpfter Beleg lässt sich nicht stornieren.');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }

        $this->belege->loesen($beleg, $buchung, 'falscher Beleg');
        $this->belege->stornieren($beleg, 'doppelt erfasst');
        $this->assertSame('2027-0001', DB::table('beleg')->where('id', $beleg)->value('belegnummer'));

        $this->expectException(QueryException::class);
        $this->belege->verknuepfen($beleg, $buchung);
    }

    #[Test]
    public function eigenbeleg_mit_freigabe_bestaetigt_eine_zweite_person(): void
    {
        $kasse = (int) auth()->id();
        $buchung = $this->buchung();
        $beleg = $this->belege->eigenbelegAnlegen($this->jahr, '2027-03-01', 'Testperson', '30.00', 'Quittung verloren');
        $this->belege->verknuepfen($beleg, $buchung);

        // unbestätigt zählt der Eigenbeleg nicht (I18)
        try {
            $this->buchungen->festschreiben([$buchung]);
            $this->fail('Ein unbestätigter Eigenbeleg reicht nicht (I18).');
        } catch (QueryException $e) {
            $this->assertStringContainsString('I18', $e->getMessage());
        }

        // nicht durch dieselbe Person, weder im Dienst noch am Dienst vorbei (I63)
        try {
            $this->belege->eigenbelegBestaetigen($beleg);
            $this->fail('Die eigene Bestätigung hätte scheitern müssen.');
        } catch (\DomainException) {
        }
        try {
            DB::transaction(fn () => DB::table('beleg')->where('id', $beleg)->update(['bestaetigt_von' => $kasse, 'bestaetigt_am' => now()]));
            $this->fail('Die Datenbank hätte die eigene Bestätigung verhindern müssen.');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }

        $this->actingAs($this->konto('Vorsitz'));
        $this->belege->eigenbelegBestaetigen($beleg);
        // Festschreiben tut wieder die Kasse (Recht „Kassenbuch buchen“)
        $this->actingAs(User::query()->findOrFail($kasse));
        $this->buchungen->festschreiben([$buchung]);
        $this->assertSame('festgeschrieben', $this->buchungsstatus($buchung));
    }

    #[Test]
    public function eigenbeleg_ohne_freigabe_gilt_sofort_mit_kennzeichen(): void
    {
        app(Vereinsparameter::class)->festlegen('freigabe.eigenbeleg', '2027-01-01', false, heute: '2026-11-17');
        $buchung = $this->buchung();
        $beleg = $this->belege->eigenbelegAnlegen($this->jahr, '2027-03-01', 'Testperson', '30.00', 'Parkautomat ohne Quittung');
        $this->belege->verknuepfen($beleg, $buchung);

        $this->buchungen->festschreiben([$buchung]);

        $this->assertTrue((bool) DB::table('beleg')->where('id', $beleg)->value('ohne_zweitfreigabe'));
        $this->assertSame('festgeschrieben', $this->buchungsstatus($buchung));
    }

    #[Test]
    public function beleg_mit_datei_legt_ein_eingeordnetes_dokument_an_und_ein_dokument_ist_hoechstens_ein_beleg(): void
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'beleg');
        file_put_contents($pfad, "%PDF-1.4\n% Testrechnung\n%%EOF\n");
        try {
            $beleg = $this->belege->mitDateiAnlegen($this->jahr, 'rechnung', '2027-03-01', $pfad, 'rechnung.pdf', aussteller: 'Testladen', betrag: '84.50');
        } finally {
            unlink($pfad);
        }

        $dokument = (int) DB::table('beleg')->where('id', $beleg)->value('dokument_id');
        $this->assertSame('rechnung', DB::table('dokument')->where('id', $dokument)->value('dokumentklasse'));

        $this->expectException(QueryException::class);
        $this->belege->anlegen($this->jahr, 'rechnung', '2027-03-01', dokumentId: $dokument);
    }

    #[Test]
    public function verworfene_buchung_gibt_ihre_belege_frei(): void
    {
        $buchung = $this->buchung();
        $beleg = $this->papierbeleg();
        $this->belege->verknuepfen($beleg, $buchung);

        $this->buchungen->verwerfen($buchung, 'falsch gebucht');

        $this->assertFalse(DB::table('belegverknuepfung')->where('beleg_id', $beleg)->exists());
        $this->assertTrue(DB::table('beleg')->where('id', $beleg)->exists());
    }
}
