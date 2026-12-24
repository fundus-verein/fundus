<?php

declare(strict_types=1);

namespace Tests\Feature\Vorstand;

use App\Gruppen\Gruppen;
use App\Kommunikation\Aussendungen;
use App\Kommunikation\Vorlagen;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Vorstand\Einladungsnachlauf;
use App\Vorstand\Versammlungen;
use App\Vorstand\Versammlungsantraege;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Brief nach unzustellbarer Einladung, Frist je Person und Anträge zur Versammlung (Fachkonzept 14.1). Daten erfunden. */
final class EinladungsnachlaufTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $mitglied;

    private int $versammlung;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        $konto = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($konto, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($konto);
        $art = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Ordentlich', true, true);
        $this->mitglied = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Eva', 'nachname' => 'Muster'],
            anschrift: ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim'], email: 'eva@example.org');
        app(Mitgliederverwaltung::class)->aufnehmen($this->mitglied, '2020-01-01', $art);
        $this->versammlung = app(Versammlungen::class)->anlegen('ordentlich', '2026-06-30', '19:00', 'Aula', 'praesenz', null, '2026-06-01');
    }

    private function einladen(): int
    {
        $v = app(Vorlagen::class);
        $vorlagen = ['email' => $v->anlegen('einladung_mv', 'email', '2026-01-01', 'Einladung MV', 'Einladung', "{{briefanrede}},\n\nwir laden ein."),
            'brief' => $v->anlegen('einladung_mv', 'brief', '2026-01-01', 'Einladung MV (Brief)', 'Einladung', "{{briefanrede}},\n\nwir laden ein.")];
        $gruppe = app(Gruppen::class)->anlegen('Alle', '2020-01-01');
        app(Gruppen::class)->aufnehmen($gruppe, [$this->mitglied], '2020-01-01');
        $mv = app(Versammlungen::class);
        $mv->topHinzufuegen($this->versammlung, 'Begrüßung');
        $aussendung = app(Aussendungen::class)->vorbereiten('einladung_mv', 'MV', ['gruppe' => $gruppe], $vorlagen, '2026-05-04', '2026-05-06', $this->versammlung);
        app(Aussendungen::class)->freigeben($aussendung);
        $mv->einladen($this->versammlung, $aussendung);

        return (int) DB::table('nachricht')->where('aussendung_id', $aussendung)->where('kanal', 'email')->value('id');
    }

    #[Test]
    public function nach_einer_unzustellbaren_einladung_entsteht_genau_ein_brief(): void
    {
        $mail = $this->einladen();
        $dienst = app(Einladungsnachlauf::class);
        $this->assertSame(0, $dienst->lauf());

        $this->travelTo('2026-05-20 10:00');
        Kontextpflicht::testaufbau(fn () => DB::table('nachricht_zustellung')->insert(['nachricht_id' => $mail, 'ereignis' => 'unzustellbar', 'zeitpunkt' => now(), 'detail' => 'Postfach unbekannt']));
        $this->assertTrue($dienst->liste($this->versammlung)[0]['gefaehrdet']);
        $this->assertSame(1, $dienst->lauf());
        $this->assertSame(0, $dienst->lauf());

        $brief = DB::table('nachricht')->where('partner_id', $this->mitglied)->where('kanal', 'brief')->first();
        $this->assertSame('einladung_mv', $brief?->zweck);
        $liste = $dienst->liste($this->versammlung);
        $this->assertFalse($liste[0]['gefaehrdet']);
        $this->assertSame(0, $dienst->fristgefaehrdet());
    }

    #[Test]
    public function ein_zu_spaeter_brief_gefaehrdet_die_frist(): void
    {
        $mail = $this->einladen();
        $this->travelTo('2026-06-25 10:00');
        Kontextpflicht::testaufbau(fn () => DB::table('nachricht_zustellung')->insert(['nachricht_id' => $mail, 'ereignis' => 'unzustellbar', 'zeitpunkt' => now(), 'detail' => 'Postfach unbekannt']));
        app(Einladungsnachlauf::class)->lauf();
        $this->assertSame(1, app(Einladungsnachlauf::class)->fristgefaehrdet());
    }

    #[Test]
    public function zugelassene_antraege_kommen_vor_der_einladung_auf_die_tagesordnung(): void
    {
        $dienst = app(Versammlungsantraege::class);
        $this->assertSame('2026-06-23', $dienst->frist($this->versammlung));
        $id = $dienst->stellen($this->versammlung, $this->mitglied, 'Neue Schaukel', 'Der Verein kauft eine Schaukel.', '2026-05-04');
        $dienst->zulassen($id, null);
        $this->assertSame('Antrag: Neue Schaukel', app(Versammlungen::class)->tagesordnung($this->versammlung)[0]->titel);
        $this->expectExceptionMessage('schon entschieden');
        $dienst->ablehnen($id, 'doch nicht');
    }

    #[Test]
    public function verspaetete_antraege_brauchen_eine_begruendung_und_nur_stimmberechtigte_stellen_antraege(): void
    {
        $dienst = app(Versammlungsantraege::class);
        $this->travelTo('2026-06-25 10:00');
        $id = $dienst->stellen($this->versammlung, $this->mitglied, 'Spät', 'Text', '2026-06-25');
        try {
            $dienst->zulassen($id, null);
            $this->fail();
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Fristende', $e->getMessage());
        }
        $dienst->zulassen($id, 'dringlich');
        $fremd = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Herr', 'vorname' => 'Udo', 'nachname' => 'Gast']);
        $this->expectExceptionMessage('stimmberechtigte Mitglieder');
        $dienst->stellen($this->versammlung, $fremd, 'X', 'Y', '2026-06-25');
    }
}
