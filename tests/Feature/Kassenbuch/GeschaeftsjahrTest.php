<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Geschäftsjahr, Eröffnungssalden, Belegnummern (Fachkonzept 10.6, 10.8) */
final class GeschaeftsjahrTest extends TestCase
{
    use DatabaseTransactions;

    private Geschaeftsjahre $jahre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->jahre = app(Geschaeftsjahre::class);
    }

    #[Test]
    public function kalenderjahr_als_vorgabe(): void
    {
        $id = $this->jahre->anlegen(2027);

        $jahr = $this->jahre->zumDatum('2027-12-31');
        $this->assertNotNull($jahr);
        $this->assertSame($id, (int) $jahr->id);
        $this->assertSame('2027', $jahr->bezeichnung);
        $this->assertSame('2027-01-01', $jahr->beginn);
        $this->assertSame('2027-12-31', $jahr->ende);
        $this->assertSame('offen', $jahr->status);
        $this->assertNull($this->jahre->zumDatum('2028-01-01'));
    }

    #[Test]
    public function abweichendes_geschaeftsjahr_aus_dem_vereinsparameter(): void
    {
        app(Vereinsparameter::class)->festlegen('verein.geschaeftsjahr_beginn', '2027-01-01', '07-01', grundlage: 'Satzung § 11', heute: '2026-11-17');
        $this->jahre->anlegen(2027);

        $jahr = $this->jahre->zumDatum('2028-06-30');
        $this->assertSame('2027/28', $jahr?->bezeichnung);
        $this->assertSame('2027-07-01', $jahr->beginn);
    }

    #[Test]
    public function geschaeftsjahre_ueberschneiden_sich_nie(): void
    {
        $this->jahre->anlegen(2027);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('geschaeftsjahr_ohne_ueberschneidung');
        DB::transaction(fn () => DB::insert("insert into geschaeftsjahr (bezeichnung, zeitraum) values ('x', '[2027-06-01,2028-06-01)')"));
    }

    #[Test]
    public function belegnummern_sind_fortlaufend_im_vereinsformat(): void
    {
        $id = $this->jahre->anlegen(2027);

        $nummern = Kontextpflicht::testaufbau(fn (): array => DB::transaction(fn (): array => [
            $this->jahre->naechsteBelegnummer($id),
            $this->jahre->naechsteBelegnummer($id),
        ]));

        $this->assertSame(['2027-0001', '2027-0002'], $nummern);
    }

    #[Test]
    public function eine_zurueckgerollte_transaktion_verbraucht_keine_nummer(): void
    {
        $id = $this->jahre->anlegen(2027);

        try {
            DB::transaction(function () use ($id): void {
                $this->jahre->naechsteBelegnummer($id);
                throw new \RuntimeException('Beleg konnte nicht gespeichert werden');
            });
        } catch (\RuntimeException) {
        }

        Kontextpflicht::testaufbau(fn () => $this->assertSame('2027-0001', DB::transaction(fn (): string => $this->jahre->naechsteBelegnummer($id)), 'Lückenlos (I20)'));
    }

    #[Test]
    public function nummern_werden_nie_zurueckgegeben(): void
    {
        $id = $this->jahre->anlegen(2027);
        Kontextpflicht::testaufbau(fn () => DB::transaction(fn () => $this->jahre->naechsteBelegnummer($id)));

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('nie zurückgegeben');
        DB::update('update belegnummernkreis set letzte_nummer = 0 where geschaeftsjahr_id = ?', [$id]);
    }

    #[Test]
    public function format_mit_platzhaltern(): void
    {
        $this->assertSame('2027-0042', Geschaeftsjahre::formatieren('{jahr}-{nummer:4}', 2027, 42));
        $this->assertSame('B2027/7', Geschaeftsjahre::formatieren('B{jahr}/{nummer}', 2027, 7));
    }

    #[Test]
    public function eroeffnungssalden_nur_im_ersten_jahr(): void
    {
        $konten = app(Geldkonten::class);
        $giro = $konten->anlegen(Kontoart::Girokonto, '2027-01-01', 'Girokonto');
        $erstes = $this->jahre->anlegen(2027);
        $zweites = $this->jahre->anlegen(2028);

        $this->jahre->eroeffnungssaldo($erstes, $giro, '59483.78', 'Kontoauszug 12/2026');
        $this->assertSame('59483.78', DB::table('eroeffnungssaldo')->where('geschaeftsjahr_id', $erstes)->value('betrag'));

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('nur im ersten Geschäftsjahr');
        $this->jahre->eroeffnungssaldo($zweites, $giro, '1.00', 'Test');
    }

    #[Test]
    public function barkasse_nie_negativ(): void
    {
        $kasse = app(Geldkonten::class)->anlegen(Kontoart::Barkasse, '2027-01-01', 'Barkasse');
        $jahr = $this->jahre->anlegen(2027);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('keinen negativen Bestand');
        $this->jahre->eroeffnungssaldo($jahr, $kasse, '-5.00', 'Zählprotokoll');
    }
}
