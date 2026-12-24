<?php

declare(strict_types=1);

namespace Tests\Feature\Vereinsparameter;

use App\Vereinsparameter\Parameteraenderungen;
use App\Vereinsparameter\ParameterUngueltig;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Vereinsparameter über die Oberfläche ändern, finanzielle mit Vier-Augen-Freigabe (Fachkonzept 5.12 Regel 8, I63, I64) */
final class ParameteraenderungenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Parameteraenderungen $aenderungen;

    private Vereinsparameter $parameter;

    private int $vorsitz;

    private int $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->aenderungen = app(Parameteraenderungen::class);
        $this->parameter = app(Vereinsparameter::class);

        // Zwei verschiedene Personen mit dem Recht „Vereinsparameter ändern“
        $vorsitz = $this->konto('Vorsitz');
        $this->aktiveRolle($vorsitz, Rolle::Vorsitz);
        $this->vorsitz = $vorsitz->id;
        $admin = $this->konto('Admin');
        $this->aktiveRolle($admin, Rolle::Administrator);
        $this->admin = $admin->id;
    }

    private function heute(): string
    {
        return now()->toDateString();
    }

    #[Test]
    public function nicht_finanzieller_parameter_gilt_sofort(): void
    {
        $ergebnis = $this->aenderungen->aendern($this->vorsitz, 'anmeldung.abmeldung_nach_minuten', $this->heute(), 60);

        $this->assertSame(Parameteraenderungen::SOFORT, $ergebnis);
        $this->assertSame(60, $this->parameter->wert('anmeldung.abmeldung_nach_minuten', $this->heute()));
        $this->assertSame(0, DB::table('parameter_aenderung')->count(), 'Nicht finanziell: kein Antrag nötig.');
    }

    #[Test]
    public function finanzieller_parameter_wartet_auf_eine_zweite_person(): void
    {
        $vorher = $this->parameter->wert('freigabe.lastschriftlauf', $this->heute());

        $ergebnis = $this->aenderungen->aendern($this->vorsitz, 'freigabe.lastschriftlauf', $this->heute(), false, kommentar: 'Vorstandsbeschluss');
        $this->assertSame(Parameteraenderungen::BEANTRAGT, $ergebnis);
        $this->assertSame($vorher, $this->parameter->wert('freigabe.lastschriftlauf', $this->heute()), 'Vor der Freigabe gilt der alte Wert.');

        $antrag = (int) DB::table('parameter_aenderung')->value('id');

        // I63: nicht dieselbe Person
        try {
            $this->aenderungen->umsetzen($this->vorsitz, $antrag);
            $this->fail('Selbst umsetzen darf nicht gehen.');
        } catch (ParameterUngueltig $e) {
            $this->assertStringContainsString('andere Person', $e->getMessage());
        }

        $this->aenderungen->umsetzen($this->admin, $antrag);
        $this->assertFalse($this->parameter->wert('freigabe.lastschriftlauf', $this->heute()));
        $this->assertSame(['umgesetzt', $this->admin], [
            DB::table('parameter_aenderung')->where('id', $antrag)->value('status'),
            (int) DB::table('parameter_aenderung')->where('id', $antrag)->value('entschieden_von'),
        ]);
    }

    #[Test]
    public function die_datenbank_verhindert_selbst_freigeben_und_umschreiben(): void
    {
        $this->aenderungen->aendern($this->vorsitz, 'freigabe.auszahlung', $this->heute(), false);
        $antrag = DB::table('parameter_aenderung')->sole();

        $this->assertDatenbankLehntAb('23514', fn () => DB::update(
            "update parameter_aenderung set status = 'umgesetzt', entschieden_von = beantragt_von, entschieden_am = now() where id = ?", [$antrag->id],
        ));
        $this->assertDatenbankLehntAb('23514', fn () => DB::update("update parameter_aenderung set wert = 'true' where id = ?", [$antrag->id]));
        $this->assertDatenbankLehntAb('23514', fn () => DB::delete('delete from parameter_aenderung where id = ?', [$antrag->id]));
        // Je Parameter nur ein offener Antrag
        $this->assertDatenbankLehntAb('23505', fn () => $this->aenderungen->aendern($this->admin, 'freigabe.auszahlung', $this->heute(), true));
    }

    #[Test]
    public function freigabe_abgeschaltet_gilt_sofort_mit_nachkontrolle(): void
    {
        // Abschalten der Freigabe selbst braucht noch die zweite Person
        $this->aenderungen->aendern($this->vorsitz, 'freigabe.finanzielle_parameter', $this->heute(), false);
        $this->aenderungen->umsetzen($this->admin, (int) DB::table('parameter_aenderung')->value('id'));

        $ergebnis = $this->aenderungen->aendern($this->vorsitz, 'kassenbuch.festschreibungsfrist_monate', $this->heute(), 0);

        $this->assertSame(Parameteraenderungen::SOFORT, $ergebnis);
        $this->assertSame(0, $this->parameter->wert('kassenbuch.festschreibungsfrist_monate', $this->heute()));
        $this->assertTrue((bool) DB::table('parameter_aenderung')->where('schluessel', 'kassenbuch.festschreibungsfrist_monate')
            ->where('status', 'umgesetzt')->value('ohne_zweitfreigabe'), 'I64: für die Nachkontrolle gekennzeichnet');
    }

    #[Test]
    public function glaeubigerangaben_folgen_der_freigabe_bankverbindung_des_vereins(): void
    {
        // Prüfziffer wie bei der IBAN, ohne den Geschäftsbereich (Beispielnummer der Bundesbank)
        foreach (['DE97ZZZ09999999999', 'de98zzz09999999999', 'DE98 ZZZ 0999'] as $falsch) {
            try {
                $this->aenderungen->aendern($this->vorsitz, 'lastschrift.glaeubiger_id', $this->heute(), $falsch);
                $this->fail("{$falsch} angenommen");
            } catch (ParameterUngueltig $e) {
                $this->assertMatchesRegularExpression('/Gläubiger-ID stimmt nicht|erwartete Format/', $e->getMessage());
            }
        }

        // Freigabe „finanzielle Parameter“ aus, „Bankverbindung des Vereins“ an: Gläubiger-ID wartet trotzdem
        $this->aenderungen->aendern($this->vorsitz, 'freigabe.finanzielle_parameter', $this->heute(), false);
        $this->aenderungen->umsetzen($this->admin, (int) DB::table('parameter_aenderung')->value('id'));
        $this->assertSame(Parameteraenderungen::BEANTRAGT,
            $this->aenderungen->aendern($this->vorsitz, 'lastschrift.glaeubiger_id', $this->heute(), 'DE98ZZZ09999999999'));
        $this->assertNull($this->parameter->wert('lastschrift.glaeubiger_id', $this->heute()));
        $this->aenderungen->umsetzen($this->admin, (int) DB::table('parameter_aenderung')->where('schluessel', 'lastschrift.glaeubiger_id')->value('id'));
        $this->assertSame('DE98ZZZ09999999999', $this->parameter->wert('lastschrift.glaeubiger_id', $this->heute()));
    }

    #[Test]
    public function ungueltige_antraege_werden_schon_beim_beantragen_abgewiesen(): void
    {
        $this->expectException(ParameterUngueltig::class);
        $this->expectExceptionMessage('Obergrenze');

        $this->aenderungen->aendern($this->vorsitz, 'kassenbuch.festschreibungsfrist_monate', $this->heute(), 5);
    }

    #[Test]
    public function ablehnen_mit_grund_und_zurueckziehen_nur_den_eigenen(): void
    {
        $this->aenderungen->aendern($this->vorsitz, 'freigabe.ausbuchung', $this->heute(), false);
        $antrag = (int) DB::table('parameter_aenderung')->value('id');

        try {
            $this->aenderungen->zurueckziehen($this->admin, $antrag);
            $this->fail('Fremden Antrag zurückziehen darf nicht gehen.');
        } catch (ParameterUngueltig) {
        }
        $this->aenderungen->ablehnen($this->admin, $antrag, 'Kein Beschluss');
        $this->assertSame('abgelehnt', DB::table('parameter_aenderung')->where('id', $antrag)->value('status'));

        // Danach ist der Weg für einen neuen Antrag frei, und den eigenen darf man zurückziehen
        $this->aenderungen->aendern($this->vorsitz, 'freigabe.ausbuchung', $this->heute(), false);
        $neu = (int) DB::table('parameter_aenderung')->where('status', 'beantragt')->value('id');
        $this->aenderungen->zurueckziehen($this->vorsitz, $neu);
        $this->assertSame('zurueckgezogen', DB::table('parameter_aenderung')->where('id', $neu)->value('status'));
    }

    #[Test]
    public function ohne_recht_keine_aenderung(): void
    {
        $kasse = $this->konto('Kasse');
        $this->aktiveRolle($kasse, Rolle::Kasse);

        $this->expectException(ParameterUngueltig::class);
        $this->aenderungen->aendern($kasse->id, 'anmeldung.abmeldung_nach_minuten', $this->heute(), 60);
    }

    private function assertDatenbankLehntAb(string $code, callable $schritt): void
    {
        try {
            DB::transaction(fn () => $schritt());
            $this->fail("Die Datenbank hätte ablehnen müssen ({$code}).");
        } catch (QueryException $e) {
            $this->assertSame($code, $e->getCode());
        }
    }
}
