<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Kassenbuch\Aufteilungsschluessel;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Geldkonten, Sphären, Aufteilungsschlüssel, Kategorien (Fachkonzept 5.4.11, 10.5, 10.9) */
final class StammdatenTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function die_sphaeren_sind_ein_fester_katalog(): void
    {
        $inDb = DB::table('sphaere')->orderBy('reihenfolge')->pluck('schluessel')->all();
        $imCode = array_map(fn (Sphaere $s): string => $s->value, Sphaere::cases());
        $this->assertSame($imCode, $inDb, 'Enum und Tabelle müssen übereinstimmen.');

        foreach (Sphaere::cases() as $sphaere) {
            $this->assertSame($sphaere->steuerlich(), (bool) DB::table('sphaere')->where('schluessel', $sphaere->value)->value('steuerlich'));
        }

        // Die Anwendung darf den Katalog nicht ändern
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('permission denied');
        DB::table('sphaere')->insert(['schluessel' => 'neu', 'bezeichnung' => 'Neu', 'steuerlich' => true, 'reihenfolge' => 7]);
    }

    #[Test]
    public function geldkonto_anlegen_und_umbenennen_mit_gilt_ab(): void
    {
        // Feste Uhr: Sonst liegt der Stichtag unten irgendwann über 30 Tage zurück, und Fundus verlangt eine Begründung (3.8)
        $this->travelTo('2027-01-15 10:00');
        $konten = app(Geldkonten::class);
        $giro = $konten->anlegen(Kontoart::Girokonto, '2027-01-01', 'Girokonto', iban: 'DE02 1203 0000 0000 2020 51', bank: 'Hausbank');
        $konten->fortschreiben($giro, '2027-07-01', ['bezeichnung' => 'Girokonto Hausbank']);

        $this->assertSame('Girokonto', $konten->am($giro, '2027-06-30')?->bezeichnung);
        $neu = $konten->am($giro, '2027-07-01');
        $this->assertSame('Girokonto Hausbank', $neu?->bezeichnung);
        $this->assertSame('DE02120300000000202051', $neu->iban, 'Nicht genannte Felder bleiben, IBAN ohne Leerzeichen.');
        $this->assertSame('Girokonto', $neu->kontoart);
        $this->assertCount(2, $konten->verlauf($giro));
    }

    #[Test]
    public function zwei_konten_mit_gleicher_bezeichnung_am_selben_tag_gehen_nicht(): void
    {
        // Die Excel-Vorlage braucht eindeutige Texte in den Auswahllisten
        $konten = app(Geldkonten::class);
        $konten->anlegen(Kontoart::Barkasse, '2027-01-01', 'Barkasse');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('geldkonto_bezeichnung_eindeutig');
        $konten->anlegen(Kontoart::Barkasse, '2027-03-01', 'Barkasse');
    }

    #[Test]
    public function nach_dem_beenden_ist_die_bezeichnung_wieder_frei(): void
    {
        $konten = app(Geldkonten::class);
        $alt = $konten->anlegen(Kontoart::Tagesgeld, '2027-01-01', 'Tagesgeld');
        $konten->beenden($alt, '2027-04-01', 'Konto aufgelöst');
        $neu = $konten->anlegen(Kontoart::Tagesgeld, '2027-04-01', 'Tagesgeld');

        $this->assertSame([$alt], array_column($konten->gueltigAm('2027-03-31'), 'id'));
        $this->assertSame([$neu], array_column($konten->gueltigAm('2027-04-01'), 'id'));
    }

    #[Test]
    public function aufteilungsschluessel_mit_anteilen_ab_datum(): void
    {
        $schluessel = app(Aufteilungsschluessel::class);
        $fest = $schluessel->anlegen('2027-01-01', 'Fest', ['wirtschaftlich' => 60, 'ideell' => 40]);
        $schluessel->anteileAendern($fest, '2027-09-01', ['wirtschaftlich' => 75.5, 'ideell' => 24.5], kommentar: 'Beschluss B-2027-08');

        $this->assertEquals(['wirtschaftlich' => 60.0, 'ideell' => 40.0], $schluessel->anteileAm($fest, '2027-06-15'));
        $this->assertEquals(['wirtschaftlich' => 75.5, 'ideell' => 24.5], $schluessel->anteileAm($fest, '2027-09-01'));
        $this->assertSame('Fest', $schluessel->am($fest, '2027-09-01')?->bezeichnung);
    }

    #[Test]
    public function anteile_muessen_100_prozent_ergeben(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('ergeben 90');
        app(Aufteilungsschluessel::class)->anlegen('2027-01-01', 'Kaputt', ['wirtschaftlich' => 50, 'ideell' => 40]);
    }

    #[Test]
    public function anteile_nur_auf_steuerliche_sphaeren(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('keine steuerliche Sphäre');
        app(Aufteilungsschluessel::class)->anlegen('2027-01-01', 'Kaputt', ['neutral' => 50, 'ideell' => 50]);
    }

    #[Test]
    public function kategorie_schlaegt_sphaere_oder_schluessel_vor_und_wechselt_ab_datum(): void
    {
        $fest = app(Aufteilungsschluessel::class)->anlegen('2027-01-01', 'Fest', ['wirtschaftlich' => 50, 'ideell' => 50]);
        $kategorien = app(Buchungskategorien::class);

        $zinsen = $kategorien->mitSphaere('2027-01-01', 'Zinserträge', Richtung::Einnahme, Sphaere::Vermoegensverwaltung);
        $stand = $kategorien->mitSchluessel('2027-01-01', 'Standgebühr', Richtung::Ausgabe, $fest);
        $kategorien->sphaereAendern($stand, '2027-06-01', Sphaere::Wirtschaftlich, kommentar: 'nur noch Verkaufsstände');

        $this->assertSame('vermoegensverwaltung', $kategorien->am($zinsen, '2027-03-01')?->standard_sphaere);
        $vorher = $kategorien->am($stand, '2027-05-31');
        $this->assertNull($vorher?->standard_sphaere);
        $this->assertSame($fest, (int) $vorher?->standard_aufteilungsschluessel_id);
        $nachher = $kategorien->am($stand, '2027-06-01');
        $this->assertSame('wirtschaftlich', $nachher?->standard_sphaere);
        $this->assertNull($nachher->standard_aufteilungsschluessel_id);
    }

    #[Test]
    public function kategorie_braucht_genau_einen_vorschlag(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('buchungskategorie_ein_vorschlag');

        // An den Diensten vorbei: beide Felder leer
        Kontextpflicht::testaufbau(fn () => DB::transaction(function (): void {
            $id = DB::selectOne('insert into buchungskategorie default values returning id')->id;
            DB::insert("insert into buchungskategorie_zustand (buchungskategorie_id, gueltig, bezeichnung, richtung) values (?, '[2027-01-01,)', 'Leer', 'beides')", [$id]);
        }));
    }

    #[Test]
    public function jede_aenderung_steht_im_protokoll(): void
    {
        $konten = app(Geldkonten::class);
        $id = $konten->anlegen(Kontoart::Barkasse, '2027-01-01', 'Barkasse Feste');
        $konten->fortschreiben($id, '2027-02-01', ['bezeichnung' => 'Barkasse'], kommentar: 'kürzer');

        $eintraege = DB::table('aenderungsprotokoll')
            ->where('tabelle', 'geldkonto_zustand')
            ->orderBy('lfd_nr')
            ->get(['aktion', 'aenderungsart', 'kommentar']);

        // Ersterfassung, dann Fortschreibung: alter Zustand gekürzt (UPDATE) + neuer Zustand (INSERT)
        $this->assertSame(['INSERT', 'UPDATE', 'INSERT'], $eintraege->pluck('aktion')->all());
        $this->assertSame(['Ersterfassung', 'Fortschreibung', 'Fortschreibung'], $eintraege->pluck('aenderungsart')->all());
        $this->assertSame('kürzer', $eintraege->last()?->kommentar);
    }
}
