<?php

declare(strict_types=1);

namespace Tests\Feature\Veranstaltungen;

use App\Partner\Partnerverwaltung;
use App\Veranstaltungen\Anmeldestatus;
use App\Veranstaltungen\Anmeldungen;
use App\Veranstaltungen\Dienste;
use App\Veranstaltungen\Veranstaltungen;
use App\Veranstaltungen\Veranstaltungsart;
use App\Veranstaltungen\Zielgruppe;
use App\Veranstaltungen\Zusagestatus;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Veranstaltungen und Helferplanung (Fachkonzept 5.4.12, 14.2): Verschiebung als Fortschreibung,
 * Absage mit Grund, Warteliste bei erreichter Grenze, Dienste mit Bedarf und Zusagen.
 * Alle Daten sind erfunden.
 */
final class VeranstaltungenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Veranstaltungen $veranstaltungen;

    private Anmeldungen $anmeldungen;

    private Dienste $dienste;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-04-01 10:00:00');
        $this->veranstaltungen = app(Veranstaltungen::class);
        $this->anmeldungen = app(Anmeldungen::class);
        $this->dienste = app(Dienste::class);
        $konto = $this->mitZweitemFaktor($this->konto('Schriftführung'));
        $this->aktiveRolle($konto, Rolle::Schriftfuehrung);
        $this->actingAs($konto);
    }

    private function person(string $vorname): int
    {
        return app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => $vorname, 'nachname' => 'Beispiel']);
    }

    private function schulfest(?int $grenze = null): int
    {
        return $this->veranstaltungen->anlegen([
            'bezeichnung' => 'Schulfest 2027',
            'art' => Veranstaltungsart::Fest,
            'beginn' => '2027-06-12 14:00',
            'ende' => '2027-06-12 18:00',
            'ort' => 'Schulhof',
            'zielgruppe' => Zielgruppe::Oeffentlich,
            'anmeldung_erforderlich' => $grenze !== null,
            'teilnehmergrenze' => $grenze,
        ]);
    }

    #[Test]
    public function verschiebung_ist_fortschreibung_und_alte_planung_bleibt_im_verlauf(): void
    {
        $id = $this->schulfest();
        $this->travelTo('2027-05-02 09:00:00');
        $this->veranstaltungen->aendern($id, [
            'bezeichnung' => 'Schulfest 2027',
            'art' => Veranstaltungsart::Fest,
            'beginn' => '2027-06-19 14:00',
            'ende' => '2027-06-19 18:00',
            'ort' => 'Schulhof',
            'zielgruppe' => Zielgruppe::Oeffentlich,
            'anmeldung_erforderlich' => false,
        ]);

        // Der Verlauf kommt aus dem Änderungsprotokoll, neueste Planung zuerst (E-37)
        $verlauf = $this->veranstaltungen->verlauf($id);
        $this->assertCount(2, $verlauf);
        $this->assertSame('2027-06-19T14:00:00', $verlauf[0]['stand']->beginn);
        $this->assertSame('2027-06-12T14:00:00', $verlauf[1]['stand']->beginn);
        $this->assertSame('2027-06-19 14:00:00', $this->veranstaltungen->lesen($id)?->beginn);
    }

    #[Test]
    public function absage_braucht_grund_und_sperrt_weitere_aenderungen(): void
    {
        $id = $this->schulfest(100);

        try {
            $this->veranstaltungen->absagen($id, '  ');
            $this->fail('Absage ohne Grund');
        } catch (\DomainException) {
        }
        $this->veranstaltungen->absagen($id, 'Unwetterwarnung');
        $this->assertTrue($this->veranstaltungen->lesen($id)?->abgesagt);

        $this->expectException(\DomainException::class);
        $this->anmeldungen->anmelden($id, $this->person('Anna'));
    }

    #[Test]
    public function datenbank_verlangt_grund_bei_absage_und_grenze_nur_mit_anmeldung(): void
    {
        $id = $this->schulfest();
        foreach ([
            "update veranstaltung set abgesagt = true where id = {$id}",
            "update veranstaltung set teilnehmergrenze = 10 where id = {$id}",
        ] as $sql) {
            DB::beginTransaction();
            try {
                DB::statement($sql);
                $this->fail('Die Datenbank hätte ablehnen müssen: '.$sql);
            } catch (QueryException $e) {
                $this->assertStringContainsString('check', strtolower($e->getMessage()));
            } finally {
                DB::rollBack();
            }
        }
    }

    #[Test]
    public function warteliste_bei_erreichter_grenze_und_nachruecken_nur_mit_platz(): void
    {
        $id = $this->schulfest(3);
        $anna = $this->person('Anna');
        $ben = $this->person('Ben');
        $cleo = $this->person('Cleo');

        $this->assertSame(Anmeldestatus::Angemeldet, $this->anmeldungen->anmelden($id, $anna, 2));
        $this->assertSame(Anmeldestatus::Warteliste, $this->anmeldungen->anmelden($id, $ben, 2));
        $this->assertSame(Anmeldestatus::Angemeldet, $this->anmeldungen->anmelden($id, $cleo, 1));
        $this->assertSame(0, $this->anmeldungen->freiePlaetze($id));

        $benAnmeldung = (int) DB::table('veranstaltung_anmeldung')->where('partner_id', $ben)->value('id');
        try {
            $this->anmeldungen->nachruecken($benAnmeldung);
            $this->fail('Nachrücken ohne Platz');
        } catch (\DomainException) {
        }

        $annaAnmeldung = (int) DB::table('veranstaltung_anmeldung')->where('partner_id', $anna)->value('id');
        $this->anmeldungen->abmelden($annaAnmeldung, 'krank');
        $this->assertSame(2, $this->anmeldungen->freiePlaetze($id));
        $this->anmeldungen->nachruecken($benAnmeldung);
        $this->assertSame(Anmeldestatus::Angemeldet, $this->anmeldungen->status($benAnmeldung));

        // Erneut anmelden nach Abmeldung: neues Ereignis an derselben Anmeldung, jetzt Warteliste
        $this->assertSame(Anmeldestatus::Warteliste, $this->anmeldungen->anmelden($id, $anna, 1));
        $this->assertCount(3, $this->anmeldungen->verlauf($annaAnmeldung));
    }

    #[Test]
    public function doppelte_anmeldung_wird_abgelehnt_und_teilnahme_abgehakt(): void
    {
        $id = $this->schulfest(50);
        $anna = $this->person('Anna');
        $this->anmeldungen->anmelden($id, $anna);
        try {
            $this->anmeldungen->anmelden($id, $anna);
            $this->fail('Doppelte Anmeldung');
        } catch (\DomainException) {
        }
        $anmeldung = (int) DB::table('veranstaltung_anmeldung')->where('partner_id', $anna)->value('id');
        $this->anmeldungen->teilgenommen($anmeldung);
        $this->assertSame(Anmeldestatus::Teilgenommen, $this->anmeldungen->status($anmeldung));
        $this->assertSame(1, $this->anmeldungen->belegt($id));
    }

    #[Test]
    public function dienste_mit_bedarf_zusagen_und_absagen(): void
    {
        $id = $this->schulfest();
        $kuchen = $this->dienste->anlegen($id, 'Kuchenstand', '2027-06-12 14:00', '2027-06-12 16:00', 3);
        $aufbau = $this->dienste->anlegen($id, 'Aufbau', '2027-06-12 12:00', '2027-06-12 14:00', 2);
        $anna = $this->person('Anna');
        $ben = $this->person('Ben');

        $this->dienste->zusagen($kuchen, $anna);
        $this->dienste->zusagen($kuchen, $ben);
        $this->dienste->absagen($kuchen, $ben, 'Termin');
        $this->dienste->erschienen($kuchen, $anna);

        $plan = $this->dienste->zurVeranstaltung($id);
        $this->assertSame(['Aufbau', 'Kuchenstand'], array_map(fn (\stdClass $d): string => $d->bezeichnung, $plan));
        $this->assertSame(1, (int) $plan[1]->besetzt);
        $this->assertSame(Zusagestatus::Erschienen, $this->dienste->zusagestatus($kuchen, $anna));

        $this->dienste->streichen($aufbau);
        $this->assertCount(1, $this->dienste->zurVeranstaltung($id));
        $this->assertTrue((bool) DB::table('dienst')->where('id', $aufbau)->value('gestrichen'), 'gestrichen, nicht gelöscht');
    }

    #[Test]
    public function zeitfenster_muss_stimmen(): void
    {
        $id = $this->schulfest();
        $this->expectException(\DomainException::class);
        $this->dienste->anlegen($id, 'Abbau', '2027-06-12 18:00', '2027-06-12 17:00', 2);
    }
}
