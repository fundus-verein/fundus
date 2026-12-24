<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Kassenbuch\Geschaeftsjahrliste;
use App\Freigaben\Nachkontrolle;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Jahresabschluss;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Vereinsparameter\Vereinsparameter;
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

/** Jahresabschluss: offen → in Prüfung → abgeschlossen, mit Zweitfreigabe oder Nachkontrolle (Fachkonzept 10.8, I12, I63, I64) */
final class JahresabschlussTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Jahresabschluss $abschluss;

    private int $jahr;

    private int $giro;

    private int $beitrag;

    private int $kasse;

    private int $vorsitz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->abschluss = app(Jahresabschluss::class);
        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2025);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2025-01-01', 'Testgiro Abschluss');
        $this->beitrag = app(Buchungskategorien::class)->mitSphaere('2025-01-01', 'Testbeitrag Abschluss', Richtung::Einnahme, Sphaere::Ideell);
        $this->kasse = $this->konto('Kasse')->id;
        $this->vorsitz = $this->konto('Vorsitz')->id;
    }

    /** Ein gebuchter Umsatz; mit Beleg lässt sich die Buchung festschreiben (I18) */
    private function buchung(string $tag, bool $mitBeleg = true): int
    {
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, $tag, '24.00', ['verwendungszweck' => 'Beitrag (Test)']);
        $buchung = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, $tag, 'Beitrag (Test)', [$umsatz], [
            new Buchungszeile('24.00', $this->beitrag, Sphaere::Ideell),
        ]);
        if ($mitBeleg) {
            $belege = app(Belege::class);
            $belege->verknuepfen($belege->anlegen($this->jahr, 'bankmitteilung', $tag, ablageort: 'Ordner Bank'), $buchung);
        }

        return $buchung;
    }

    private function jahresstand(): string
    {
        return (string) DB::table('geschaeftsjahr')->where('id', $this->jahr)->value('status');
    }

    #[Test]
    public function abschluss_mit_zweitfreigabe(): void
    {
        $buchung = $this->buchung('2025-03-01');
        $ungebucht = app(Kontoumsaetze::class)->erfassen($this->giro, '2025-04-01', '12.00', ['verwendungszweck' => 'unklar (Test)']);

        // Erst zur Prüfung geben; ein ungebuchter Umsatz hält den Abschluss auf
        $this->expectDomain(fn () => $this->abschluss->beantragen($this->kasse, $this->jahr, 'Kassenprüfung (Test)'), 'nicht „in Prüfung“');
        $this->abschluss->pruefungBeginnen($this->jahr);
        $this->assertSame('in Prüfung', $this->jahresstand());
        $stand = $this->abschluss->vorbedingungen($this->jahr);
        $this->assertStringContainsString('1 Kontoumsätze', implode(' ', $stand['hindernisse']));
        $this->assertStringContainsString('1 Buchungen sind noch nicht festgeschrieben', implode(' ', $stand['hinweise']));
        $this->assertStringContainsString('Testgiro Abschluss', implode(' ', $stand['hinweise']));
        $this->expectDomain(fn () => $this->abschluss->beantragen($this->kasse, $this->jahr, 'Kassenprüfung (Test)'), 'noch nicht gebucht');

        // In Prüfung darf noch gebucht werden
        $spende = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2025-04-01', 'Spende (Test)', [$ungebucht], [new Buchungszeile('12.00', $this->beitrag, Sphaere::Ideell)]);
        app(Belege::class)->verknuepfen(app(Belege::class)->anlegen($this->jahr, 'bankmitteilung', '2025-04-01', ablageort: 'Ordner Bank'), $spende);
        $this->expectDomain(fn () => $this->abschluss->beantragen($this->kasse, $this->jahr, ' '), 'Grundlage');

        // Freigabe verlangt (Vorgabe): nur beantragt, das Jahr bleibt in Prüfung
        $this->assertSame(Jahresabschluss::BEANTRAGT, $this->abschluss->beantragen($this->kasse, $this->jahr, 'Kassenprüfung am 20.01.2026 ohne Beanstandung (Test)'));
        $this->assertSame('in Prüfung', $this->jahresstand());
        $this->expectDomain(fn () => $this->abschluss->beantragen($this->kasse, $this->jahr, 'noch einmal'), 'schon beantragt');
        $this->expectDomain(fn () => $this->abschluss->wiederOeffnen($this->jahr, 'Nacharbeit'), 'beantragt');
        $antrag = (int) $this->abschluss->offenerAntrag($this->jahr)?->id;
        $this->assertSame(0, $this->abschluss->zuEntscheiden($this->kasse));
        $this->assertSame(1, $this->abschluss->zuEntscheiden($this->vorsitz));

        // Nicht selbst freigeben (I63), auch nicht am Dienst vorbei
        $this->expectDomain(fn () => $this->abschluss->umsetzen($this->kasse, $antrag), 'andere Person');
        try {
            Kontextpflicht::testaufbau(fn () => DB::transaction(fn () => DB::table('geschaeftsjahr_aenderung')->where('id', $antrag)
                ->update(['entschieden_am' => now(), 'entscheidung' => 'umgesetzt', 'entschieden_von' => $this->kasse])));
            $this->fail('Selbst freigegeben am Dienst vorbei');
        } catch (QueryException $e) {
            $this->assertStringContainsString('vier_augen', $e->getMessage());
        }

        // Die zweite Person schließt ab: alles festgeschrieben, das Jahr ist zu
        $this->abschluss->umsetzen($this->vorsitz, $antrag);
        $this->assertSame('abgeschlossen', $this->jahresstand());
        $this->assertSame(0, DB::table('buchung')->where('geschaeftsjahr_id', $this->jahr)->where('status', 'erfasst')->count());
        $this->assertSame('festgeschrieben', DB::table('buchung')->where('id', $buchung)->value('status'));
        $this->assertSame('2 Buchungen festgeschrieben', DB::table('geschaeftsjahr_aenderung')->where('id', $antrag)->value('ergebnis'));
        $this->assertNull($this->abschluss->offenerAntrag($this->jahr));
        $this->assertNotContains('jahresabschluss', array_column(app(Nachkontrolle::class)->alle(), 'art'));

        // Abgeschlossen ist endgültig (I12): kein Buchen, kein Zurück, kein Löschen
        try {
            $this->buchung('2025-05-01');
            $this->fail('Buchung im abgeschlossenen Jahr');
        } catch (QueryException|\DomainException) {
            $this->addToAssertionCount(1);
        }
        foreach (["update geschaeftsjahr set status = 'offen' where id = ?", 'delete from geschaeftsjahr where id = ?'] as $sql) {
            try {
                Kontextpflicht::testaufbau(fn () => DB::transaction(fn () => DB::statement($sql, [$this->jahr])));
                $this->fail('Abgeschlossenes Jahr geändert: '.$sql);
            } catch (QueryException $e) {
                $this->assertStringContainsString('abgeschlossen', $e->getMessage());
            }
        }
    }

    #[Test]
    public function ohne_freigabe_sofort_und_in_der_nachkontrolle(): void
    {
        app(Vereinsparameter::class)->festlegen('freigabe.jahresabschluss', '2020-01-01', false, grundlage: 'Vorstandsbeschluss (Test)', kommentar: 'Test', heute: '2020-01-01');
        $this->buchung('2025-03-01');
        $this->abschluss->pruefungBeginnen($this->jahr);

        $this->assertSame(Jahresabschluss::SOFORT, $this->abschluss->beantragen($this->kasse, $this->jahr, 'Kassenprüfung (Test)'));
        $this->assertSame('abgeschlossen', $this->jahresstand());
        $eintrag = collect(app(Nachkontrolle::class)->alle())->firstWhere('art', 'jahresabschluss');
        $this->assertNotNull($eintrag);
        $this->assertStringContainsString('Geschäftsjahr 2025 abgeschlossen (1 Buchungen festgeschrieben)', (string) $eintrag->eckdaten);
    }

    #[Test]
    public function ohne_beleg_kein_abschluss_und_wieder_oeffnen(): void
    {
        app(Vereinsparameter::class)->festlegen('freigabe.jahresabschluss', '2020-01-01', false, grundlage: 'Vorstandsbeschluss (Test)', kommentar: 'Test', heute: '2020-01-01');
        $ohne = $this->buchung('2025-03-01', mitBeleg: false);
        $this->abschluss->pruefungBeginnen($this->jahr);

        $this->expectDomain(fn () => $this->abschluss->beantragen($this->kasse, $this->jahr, 'Kassenprüfung (Test)'), 'Nr. '.$ohne);
        // Alles zurückgerollt: kein Antrag, Jahr weiter in Prüfung
        $this->assertSame('in Prüfung', $this->jahresstand());
        $this->assertSame(0, DB::table('geschaeftsjahr_aenderung')->count());

        $this->expectDomain(fn () => $this->abschluss->wiederOeffnen($this->jahr, ' '), 'begründen');
        $this->abschluss->wiederOeffnen($this->jahr, 'Beleg fehlt noch (Test)');
        $this->assertSame('offen', $this->jahresstand());
    }

    /** Audit 22.12.2026, N8: Das Jahr 2027 ließ sich schon im Dezember 2026 zur Prüfung geben */
    #[Test]
    public function vor_dem_jahresende_weder_pruefung_noch_abschluss(): void
    {
        $dieses = (int) now()->format('Y');
        $laufend = app(Geschaeftsjahre::class)->anlegen($dieses);
        $text = "Das Jahr endet erst am 31.12.{$dieses}.";

        $this->expectDomain(fn () => $this->abschluss->pruefungBeginnen($laufend), $text);
        $this->assertContains($text, $this->abschluss->vorbedingungen($laufend)['hindernisse']);
        $this->expectDomain(fn () => $this->abschluss->beantragen($this->kasse, $laufend, 'Kassenprüfung (Test)'), $text);
        try {
            Kontextpflicht::testaufbau(fn () => DB::transaction(fn () => DB::table('geschaeftsjahr')->where('id', $laufend)->update(['status' => 'in Prüfung'])));
            $this->fail('Zu früh in Prüfung am Dienst vorbei');
        } catch (QueryException $e) {
            $this->assertStringContainsString('endet erst am 31.12.'.$dieses, $e->getMessage());
        }

        Filament::setCurrentPanel('verwaltung');
        $this->anmelden(Rolle::Kasse);
        Livewire::test(Geschaeftsjahrliste::class)
            ->assertActionDisabled(TestAction::make('pruefen')->table((string) $laufend))
            ->assertActionEnabled(TestAction::make('pruefen')->table((string) $this->jahr))
            ->assertSee($text);
    }

    #[Test]
    public function oberflaeche_beantragen_und_freigeben(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->buchung('2025-03-01');
        $schluessel = (string) $this->jahr;

        $this->anmelden(Rolle::Kasse);
        Livewire::test(Geschaeftsjahrliste::class)
            ->callAction(TestAction::make('pruefen')->table($schluessel))
            ->assertNotified('Geschäftsjahr ist in Prüfung')
            ->mountAction(TestAction::make('abschliessen')->table($schluessel))
            ->assertMountedActionModalSee(['endgültig', 'noch nicht festgeschrieben'])
            ->fillForm(['begruendung' => 'Kassenprüfung (Test)'])->callMountedAction()->assertHasNoActionErrors()
            ->assertNotified('Abschluss beantragt: Eine zweite Person mit dem Recht „Geschäftsjahr abschließen“ gibt ihn frei.')
            ->assertActionHidden(TestAction::make('abschlussFreigeben')->table($schluessel))
            ->assertActionVisible(TestAction::make('abschlussZurueckziehen')->table($schluessel));

        $this->anmelden(Rolle::Vorsitz);
        $liste = array_column(Arbeitslisten::fuer((int) auth()->id()), null, 'titel');
        $this->assertSame(1, $liste['Jahresabschluss freigeben']['anzahl']);
        Livewire::test(Geschaeftsjahrliste::class)
            ->assertActionHidden(TestAction::make('abschlussZurueckziehen')->table($schluessel))
            ->callAction(TestAction::make('abschlussFreigeben')->table($schluessel))
            ->assertNotified('Geschäftsjahr abgeschlossen');
        $this->assertSame('abgeschlossen', $this->jahresstand());
    }

    private function expectDomain(callable $aufruf, string $text): void
    {
        try {
            $aufruf();
            $this->fail('hätte abgelehnt werden müssen: '.$text);
        } catch (\DomainException $e) {
            $this->assertStringContainsString($text, $e->getMessage());
        }
    }
}
