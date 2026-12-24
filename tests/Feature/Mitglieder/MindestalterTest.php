<?php

declare(strict_types=1);

namespace Tests\Feature\Mitglieder;

use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\MitgliedschaftNichtMoeglich;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Mindestalter für die Mitgliedschaft (Fachkonzept 6.1, I70; Satzung des Beispielvereins) */
final class MindestalterTest extends TestCase
{
    use DatabaseTransactions;

    private Mitgliederverwaltung $mitglieder;

    private int $ordentlich;

    protected bool $mindestalterAbWerk = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mitglieder = app(Mitgliederverwaltung::class);
        $this->ordentlich = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Test ordentlich', stimmberechtigt: true, beitragspflichtig: true);
    }

    private function mindestalter(int $jahre, string $ab = '2020-01-01'): void
    {
        app(Vereinsparameter::class)->festlegen('mitgliedschaft.mindestalter', $ab, $jahre, grundlage: 'Satzung § 5 Abs. 1', kommentar: 'Test', heute: $ab);
    }

    private function person(?string $geburtsdatum): int
    {
        return app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Eva', 'nachname' => 'Jung'], geburtsdatum: $geburtsdatum);
    }

    /** Vorgabe 18 (22.12.2026): Ein Verein, der nichts einstellt, nimmt keine Kinder als Mitglied auf */
    #[Test]
    public function ab_werk_gilt_achtzehn(): void
    {
        $this->assertSame(18, app(Vereinsparameter::class)->wert('mitgliedschaft.mindestalter', '2026-03-01'));

        $this->expectException(MitgliedschaftNichtMoeglich::class);
        $this->expectExceptionMessage('jünger als das Mindestalter von 18 Jahren');
        $this->mitglieder->aufnehmen($this->person('2015-01-01'), '2026-03-01', $this->ordentlich);
    }

    #[Test]
    public function ohne_mindestalter_wird_jeder_aufgenommen(): void
    {
        $this->mindestalter(0);
        $id = $this->mitglieder->aufnehmen($this->person('2015-01-01'), '2026-03-01', $this->ordentlich);
        $this->assertGreaterThan(0, $id);
    }

    #[Test]
    public function eine_juengere_person_wird_abgewiesen_und_am_geburtstag_aufgenommen(): void
    {
        $this->mindestalter(18);

        // 17 Jahre und 364 Tage am Eintrittstag
        try {
            $this->mitglieder->aufnehmen($this->person('2008-03-02'), '2026-03-01', $this->ordentlich);
            $this->fail('Eine 17-Jährige darf nicht aufgenommen werden.');
        } catch (MitgliedschaftNichtMoeglich $e) {
            $this->assertStringContainsString('jünger als das Mindestalter von 18 Jahren', $e->getMessage());
        }

        // Am 18. Geburtstag selbst ist die Person volljährig
        $id = $this->mitglieder->aufnehmen($this->person('2008-03-01'), '2026-03-01', $this->ordentlich);
        $this->assertGreaterThan(0, $id);
    }

    #[Test]
    public function ohne_geburtsdatum_wird_bei_eingestelltem_mindestalter_nicht_aufgenommen(): void
    {
        $this->mindestalter(18);

        $this->expectException(MitgliedschaftNichtMoeglich::class);
        $this->expectExceptionMessage('Das Geburtsdatum fehlt');
        $this->mitglieder->aufnehmen($this->person(null), '2026-03-01', $this->ordentlich);
    }

    #[Test]
    public function organisationen_haben_kein_alter(): void
    {
        $this->mindestalter(18);
        $firma = app(Partnerverwaltung::class)->organisationAnlegen('2020-01-01', ['name' => 'Bäckerei Muster']);
        $art = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Test Fördermitglied', stimmberechtigt: false, beitragspflichtig: true, erlaubtFuer: 'organisation');

        $this->assertGreaterThan(0, $this->mitglieder->aufnehmen($firma, '2026-03-01', $art));
    }

    #[Test]
    public function auch_das_annehmen_eines_antrags_prueft_das_alter_am_aufnahmetag(): void
    {
        $this->mindestalter(0);
        // Der Antrag kam, als es noch kein Mindestalter gab; später stellt der Verein 18 Jahre ein
        $antrag = $this->mitglieder->aufnehmen($this->person('2008-04-01'), '2026-03-10', $this->ordentlich, nurBeantragt: true);
        $this->mindestalter(18, '2026-03-15');

        $this->expectException(MitgliedschaftNichtMoeglich::class);
        $this->mitglieder->annehmen($antrag, '2026-03-20');
    }

    #[Test]
    public function beim_import_bleiben_altmitglieder_wie_sie_sind(): void
    {
        $this->mindestalter(18);
        $id = $this->mitglieder->aufnehmen($this->person('2015-01-01'), '2026-03-01', $this->ordentlich, quelle: Quelle::Import);
        $this->assertGreaterThan(0, $id);
    }
}
