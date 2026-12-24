<?php

declare(strict_types=1);

namespace Tests\Feature\Vereinsparameter;

use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigaben;
use App\Vereinsparameter\Herkunft;
use App\Vereinsparameter\ParameterUngueltig;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Regeln aus Fachkonzept 5.12 */
final class VereinsparameterTest extends TestCase
{
    use DatabaseTransactions;

    private Vereinsparameter $parameter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parameter = app(Vereinsparameter::class);
    }

    #[Test]
    public function ohne_eigenen_wert_gilt_die_plattform_vorgabe(): void
    {
        $this->assertSame(1, $this->parameter->wert('kassenbuch.festschreibungsfrist_monate', '2027-01-15'));
        $this->assertSame('{jahr}-{nummer:4}', $this->parameter->wert('kassenbuch.belegnummer_format', '2027-01-15'));
        $this->assertNull($this->parameter->wert('kassenbuch.startjahr', '2027-01-15'), 'Ohne Vorgabe muss der Verein festlegen.');
    }

    #[Test]
    public function der_stichtag_des_vorgangs_entscheidet(): void
    {
        // Regel 1 und 3: zukünftige Änderung ist der Normalfall
        $this->parameter->festlegen('anmeldung.abmeldung_nach_minuten', '2027-01-01', 15, heute: '2026-11-17');

        $this->assertSame(30, $this->parameter->wert('anmeldung.abmeldung_nach_minuten', '2026-12-31'), 'Vorher gilt die Vorgabe');
        $this->assertSame(15, $this->parameter->wert('anmeldung.abmeldung_nach_minuten', '2027-01-01'));
    }

    #[Test]
    public function die_reihe_wird_je_anfrage_einmal_gelesen_und_beim_festlegen_frisch(): void
    {
        // Messung 1.12.2026: Listen fragen denselben Parameter je Zeile oder je Buchungsdatum ab
        $this->parameter->festlegen('anmeldung.abmeldung_nach_minuten', '2027-01-01', 15, heute: '2026-11-17');
        $this->assertSame($this->parameter, app(Vereinsparameter::class), 'Eine Instanz je Anfrage (scoped)');

        DB::enableQueryLog();
        DB::flushQueryLog();
        foreach (['2026-06-01', '2026-12-31', '2027-01-01', '2027-06-30', '2030-01-01'] as $tag) {
            $this->parameter->wert('anmeldung.abmeldung_nach_minuten', $tag);
        }
        $abfragen = count(array_filter(DB::getQueryLog(), fn (array $q): bool => str_contains($q['query'], 'parameter_wert')));
        $this->assertSame(1, $abfragen, 'Die ganze Reihe einmal lesen, Stichtage im Speicher auflösen');

        // Audit 22.12.2026, P8: Andere Schlüssel sind mitgeladen, auch solche ohne eigenen Wert
        DB::flushQueryLog();
        $this->parameter->vergessen();
        $this->parameter->wert('verein.name', '2027-01-01');
        $this->parameter->wert('kassenbuch.festschreibungsfrist_monate', '2027-01-01');
        $this->parameter->istFinanziell('beitrag.modell');
        $this->assertCount(2, DB::getQueryLog(), 'Alle Definitionen und alle Werte mit je einer Abfrage');

        // Grenzen halboffen [ab, bis): am Tag vor dem Wechsel der alte, am Wechseltag der neue Wert
        $this->assertSame(30, $this->parameter->wert('anmeldung.abmeldung_nach_minuten', '2026-12-31'));
        $this->assertSame(15, $this->parameter->wert('anmeldung.abmeldung_nach_minuten', '2027-01-01'));

        // festlegen() verwirft den gemerkten Stand
        $this->parameter->festlegen('anmeldung.abmeldung_nach_minuten', '2028-01-01', 20, heute: '2026-11-17', kommentar: 'Test');
        $this->assertSame(15, $this->parameter->wert('anmeldung.abmeldung_nach_minuten', '2027-12-31'));
        $this->assertSame(20, $this->parameter->wert('anmeldung.abmeldung_nach_minuten', '2028-01-01'));
    }

    #[Test]
    public function werte_ausserhalb_der_leitplanken_werden_abgewiesen(): void
    {
        // Regel 6: Die GoBD-Leitplanke erlaubt höchstens Ende des Folgemonats
        $this->expectException(ParameterUngueltig::class);
        $this->expectExceptionMessage('Obergrenze');

        $this->parameter->festlegen('kassenbuch.festschreibungsfrist_monate', '2027-01-01', 3, heute: '2026-11-17');
    }

    #[Test]
    public function falscher_typ_wird_abgewiesen(): void
    {
        $this->expectException(ParameterUngueltig::class);

        $this->parameter->festlegen('freigabe.lastschriftlauf', '2027-01-01', 'nein', heute: '2026-11-17');
    }

    #[Test]
    public function satzungsparameter_brauchen_eine_grundlage(): void
    {
        // Regel 5
        $this->expectException(ParameterUngueltig::class);
        $this->expectExceptionMessage('Grundlage erforderlich');

        $this->parameter->festlegen('verein.geschaeftsjahr_beginn', '2027-01-01', '07-01', heute: '2026-11-17');
    }

    #[Test]
    public function mit_grundlage_geht_es(): void
    {
        $this->parameter->festlegen('verein.geschaeftsjahr_beginn', '2027-01-01', '01-01', grundlage: 'Satzung Fassung 3, § 11', heute: '2026-11-17');

        $this->assertSame('01-01', $this->parameter->wert('verein.geschaeftsjahr_beginn', '2027-06-01'));
    }

    #[Test]
    public function starke_rueckwirkung_braucht_eine_begruendung(): void
    {
        // 3.8: Schwelle ist selbst ein Parameter (Vorgabe 30 Tage). Gilt, sobald der Verein schon einen eigenen Wert hat.
        $this->parameter->festlegen('anmeldung.abmeldung_nach_minuten', '2026-11-17', 25, heute: '2026-11-17');

        $this->expectException(ParameterUngueltig::class);
        $this->expectExceptionMessage('Begründung');

        $this->parameter->festlegen('anmeldung.abmeldung_nach_minuten', '2026-01-01', 20, heute: '2026-11-17');
    }

    #[Test]
    public function der_erste_eigene_wert_darf_ohne_begruendung_rueckwirkend_gelten(): void
    {
        // Ersteinrichtung: Vorher galt nur die Plattform-Vorgabe, die Rückwirkung weicht von nichts Eigenem ab
        $this->parameter->festlegen('anmeldung.abmeldung_nach_minuten', '2026-01-01', 20, heute: '2026-11-17');
        $this->assertSame(20, $this->parameter->wert('anmeldung.abmeldung_nach_minuten', '2026-01-01'));

        // Eine übernommene Vorgabe zählt nicht als eigener Wert
        $this->parameter->festlegen('anmeldung.kennwort_mindestlaenge', '2026-11-17', $this->parameter->wert('anmeldung.kennwort_mindestlaenge', '2026-11-17'),
            Herkunft::VorgabeUebernommen, heute: '2026-11-17');
        $this->parameter->pruefen('anmeldung.kennwort_mindestlaenge', '2026-01-01', $this->parameter->wert('anmeldung.kennwort_mindestlaenge', '2026-11-17'), heute: '2026-11-17');

        // Danach gilt die Begründungspflicht wieder
        $this->expectException(ParameterUngueltig::class);
        $this->expectExceptionMessage('Begründung');
        $this->parameter->festlegen('anmeldung.abmeldung_nach_minuten', '2025-06-01', 25, heute: '2026-11-17');
    }

    #[Test]
    public function unbekannte_parameter_werden_gemeldet(): void
    {
        $this->expectException(ParameterUngueltig::class);
        $this->expectExceptionMessage('Unbekannter Vereinsparameter');

        $this->parameter->wert('gibt.es.nicht', '2027-01-01');
    }

    #[Test]
    public function freigaben_sind_je_aktion_und_ab_datum_einstellbar(): void
    {
        $freigaben = app(Freigaben::class);

        // Plattform-Vorgabe: überall an
        $this->assertTrue($freigaben->verlangt(Freigabeaktion::Lastschriftlauf, '2026-12-31'));

        // Beispielverein: Lastschriftlauf ab 2027 ohne Zweitfreigabe (Fachkonzept 21.1 Nr. 49)
        $this->parameter->festlegen('freigabe.lastschriftlauf', '2027-01-01', false, kommentar: 'Beim Verein unüblich', heute: '2026-11-17');

        $this->assertTrue($freigaben->verlangt(Freigabeaktion::Lastschriftlauf, '2026-12-31'));
        $this->assertFalse($freigaben->verlangt(Freigabeaktion::Lastschriftlauf, '2027-01-01'));
        $this->assertTrue($freigaben->verlangt(Freigabeaktion::Eigenbeleg, '2027-01-01'));

        // I63: nie dieselbe Person
        $this->assertFalse($freigaben->darfFreigeben(7, 7));
        $this->assertTrue($freigaben->darfFreigeben(7, 8));
    }

    #[Test]
    public function jede_freigabeaktion_hat_einen_parameter_im_katalog(): void
    {
        foreach (Freigabeaktion::cases() as $aktion) {
            $this->assertIsBool($this->parameter->wert($aktion->parameter(), '2027-01-01'), $aktion->parameter());
        }
    }

    #[Test]
    public function die_ehrenamtspauschale_ist_ohne_beschluss_aus(): void
    {
        // Beispielverein: keine Pauschalen; der Schalter bleibt für andere Vereine (Fachkonzept 10.13)
        $this->assertFalse(app(Vereinsparameter::class)->wert('kassenbuch.ehrenamtspauschale', '2027-01-01'));
    }
}
