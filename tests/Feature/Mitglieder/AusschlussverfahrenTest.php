<?php

declare(strict_types=1);

namespace Tests\Feature\Mitglieder;

use App\Mitglieder\Ausschlussverfahren;
use App\Mitglieder\Mitgliederauskunft;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\MitgliedschaftNichtMoeglich;
use App\Mitglieder\Status;
use App\Partner\Partnerverwaltung;
use App\Vorstand\Beschluesse;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Ausschluss mit Anhörung, Beschluss und Berufung (Fachkonzept 6.2, I54). Daten erfunden. */
final class AusschlussverfahrenTest extends TestCase
{
    use DatabaseTransactions;

    private Ausschlussverfahren $verfahren;

    private int $mitglied;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-30 10:00');
        $this->verfahren = app(Ausschlussverfahren::class);
        $art = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Test ordentlich', stimmberechtigt: true, beitragspflichtig: true);
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Uwe', 'nachname' => 'Streit']);
        $this->mitglied = app(Mitgliederverwaltung::class)->aufnehmen($partner, '2020-01-01', $art);
    }

    private function beschluss(Gremienart $art, string $am): int
    {
        $gremien = app(Gremien::class);
        $gremium = $gremien->organ($art) ?? $gremien->anlegen($art, '2020-01-01', $art->bezeichnung(), $art === Gremienart::Vorstand ? 'V' : 'M');

        return app(Beschluesse::class)->erfassen($gremium, $am, 'sitzung', 'Ausschluss', 'Uwe Streit wird ausgeschlossen.');
    }

    private function stand(string $tag): ?Status
    {
        return app(Mitgliederauskunft::class)->statusAm($this->mitglied, $tag);
    }

    private function bisBeschluss(): void
    {
        $this->verfahren->einleiten($this->mitglied, '2026-06-01', 'Schädigt die Interessen des Vereins.');
        $this->verfahren->anhoeren($this->mitglied, '2026-06-10', 'Sieht das anders.');
        $this->verfahren->beschliessen($this->mitglied, $this->beschluss(Gremienart::Vorstand, '2026-06-20'), '2026-06-25');
    }

    #[Test]
    public function der_weg_bis_zum_ausschluss(): void
    {
        $this->bisBeschluss();

        $this->assertSame(Status::Aktiv, $this->stand('2026-06-24'));
        $this->assertSame(Status::Beendet, $this->stand('2026-06-25'));
        $this->assertSame('2026-06-15', DB::table('mitgliedschaft_ausschluss')->value('anhoerung_bis'));
    }

    #[Test]
    public function ohne_anhoerung_und_ohne_passenden_beschluss_geht_es_nicht(): void
    {
        $this->verfahren->einleiten($this->mitglied, '2026-06-01', 'Grund');
        foreach ([
            fn () => $this->verfahren->beschliessen($this->mitglied, $this->beschluss(Gremienart::Vorstand, '2026-06-20'), '2026-06-25'),
            fn () => $this->verfahren->anhoeren($this->mitglied, '2026-06-15', null),
            fn () => $this->verfahren->einleiten($this->mitglied, '2026-06-02', 'Noch einmal'),
        ] as $versuch) {
            try {
                $versuch();
                $this->fail('hätte scheitern müssen');
            } catch (MitgliedschaftNichtMoeglich) {
            }
        }
        $this->verfahren->anhoeren($this->mitglied, '2026-06-16', null);
        foreach ([[Gremienart::Mitgliederversammlung, '2026-06-20'], [Gremienart::Vorstand, '2026-06-10']] as [$art, $tag]) {
            try {
                $this->verfahren->beschliessen($this->mitglied, $this->beschluss($art, $tag), '2026-06-25');
                $this->fail('falscher Beschluss hätte scheitern müssen');
            } catch (MitgliedschaftNichtMoeglich) {
            }
        }
        $this->verfahren->einstellen($this->mitglied, '2026-06-20', 'Gütlich geeinigt');
        $this->assertNull($this->verfahren->aktuell($this->mitglied));
        // Auch eingestellt bleibt das Verfahren mit Grund sichtbar (Abgleich „Daten ohne Anzeige“)
        $verlauf = $this->verfahren->verlauf($this->mitglied);
        $this->assertNotSame([], $verlauf);
        $letztes = $verlauf[count($verlauf) - 1];
        $this->assertStringContainsString('eingestellt am 20.06.2026', $letztes['text']);
        $this->assertStringContainsString('Eingestellt am 20.06.2026: Gütlich geeinigt', (string) $letztes['vermerk']);
    }

    #[Test]
    public function die_datenbank_verlangt_das_verfahren(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('I54');
        app(Mitgliederverwaltung::class)->ausschliessen($this->mitglied, '2026-06-25', 'am Verfahren vorbei');
        DB::statement('SET CONSTRAINTS ausschlussregeln IMMEDIATE');
    }

    #[Test]
    public function erfolgreiche_berufung_laesst_die_mitgliedschaft_weiterlaufen(): void
    {
        $this->bisBeschluss();
        $this->verfahren->berufungEinlegen($this->mitglied, '2026-06-28');
        $this->assertTrue((bool) DB::table('mitgliedschaft_status')->where('mitgliedschaft_id', $this->mitglied)->where('status', 'beendet')->value('berufung_offen'));

        $this->verfahren->berufungEntscheiden($this->mitglied, true, $this->beschluss(Gremienart::Mitgliederversammlung, '2026-06-30'), 'MV hebt auf');
        $this->assertSame(Status::Aktiv, $this->stand('2026-06-25'));
        $this->assertSame('aufgehoben', DB::table('mitgliedschaft_ausschluss')->value('berufung_ergebnis'));
    }

    #[Test]
    public function bestaetigter_ausschluss_verliert_den_vermerk(): void
    {
        $this->bisBeschluss();
        $this->verfahren->berufungEinlegen($this->mitglied, '2026-06-28');
        $this->verfahren->berufungEntscheiden($this->mitglied, false, $this->beschluss(Gremienart::Mitgliederversammlung, '2026-06-30'), 'MV bestätigt');

        $this->assertSame(Status::Beendet, $this->stand('2026-06-25'));
        $this->assertFalse((bool) DB::table('mitgliedschaft_status')->where('mitgliedschaft_id', $this->mitglied)->where('status', 'beendet')->value('berufung_offen'));
    }
}
