<?php

declare(strict_types=1);

namespace Tests\Feature\Zugang;

use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Rollen, Rechte und die Rechtematrix mit Leitplanken (Fachkonzept 4.1–4.3) */
final class RechtematrixTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    #[Test]
    public function enums_und_tabellen_stimmen_ueberein(): void
    {
        $this->assertSame(
            array_map(fn (Rolle $r): string => $r->value, Rolle::cases()),
            DB::table('rolle')->where('eigene', false)->orderBy('reihenfolge')->pluck('schluessel')->all(),
        );
        $this->assertSame(
            array_map(fn (Recht $r): string => $r->value, Recht::cases()),
            DB::table('recht')->orderBy('reihenfolge')->pluck('schluessel')->all(),
        );
    }

    #[Test]
    public function auch_die_anwendung_kommt_nicht_an_den_leitplanken_vorbei(): void
    {
        // Seit die Matrix änderbar ist (App\Zugang\Rechtematrix), schreibt die Anwendung rolle_recht; die Leitplanken bleiben
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('keinen Zugang zu Fachdaten');
        DB::insert("insert into rolle_recht (rolle, recht, gueltig) values ('betreiber', 'abstimmen', daterange('2027-01-01', null))");
    }

    #[Test]
    public function pruefrollen_bekommen_kein_schreibendes_recht(): void
    {
        // Als Eigentümer (wie eine spätere Migration oder die Matrix-Pflege) – die Leitplanke greift trotzdem.
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('Prüfrolle');
        DB::connection('pgsql_owner')->insert(
            "insert into rolle_recht (rolle, recht, gueltig) values ('kassenpruefung', 'kassenbuch_buchen', daterange('2027-01-01', null))",
        );
    }

    #[Test]
    public function administrator_und_betreiber_bekommen_keine_fachdaten(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('keinen Zugang zu Fachdaten');
        DB::connection('pgsql_owner')->insert(
            "insert into rolle_recht (rolle, recht, gueltig) values ('administrator', 'mitglieder_sehen', daterange('2027-01-01', null))",
        );
    }

    #[Test]
    public function rechte_sind_die_summe_der_rollen_am_stichtag(): void
    {
        $projektleitung = $this->konto('Projektleitung');
        $this->aktiveRolle($projektleitung, Rolle::Kasse, '2026-01-01');
        $this->aktiveRolle($projektleitung, Rolle::Vorstand, '2026-01-01', '2027-01-01');
        $b = app(Berechtigungen::class);

        $this->assertTrue($b->darf($projektleitung->id, Recht::KassenbuchBuchen, '2026-06-01'));
        $this->assertTrue($b->darf($projektleitung->id, Recht::Abstimmen, '2026-06-01'), 'über die Rolle Vorstand');
        $this->assertFalse($b->darf($projektleitung->id, Recht::Abstimmen, '2027-01-01'), 'Vorstandsamt endet');
        $this->assertTrue($b->darf($projektleitung->id, Recht::KassenbuchBuchen, '2027-01-01'));
        $this->assertFalse($b->darf($projektleitung->id, Recht::KassenbuchBuchen, '2025-12-31'), 'vor der Wahl');
        $this->assertSame([Rolle::Kasse->value], $b->rollenAm($projektleitung->id, '2027-03-01'));
    }

    #[Test]
    public function administrator_allein_sieht_keine_fachdaten(): void
    {
        $admin = $this->konto('Admin');
        $this->aktiveRolle($admin, Rolle::Administrator);
        $rechte = app(Berechtigungen::class)->rechteAm($admin->id, '2026-06-01');

        $this->assertSame([Recht::VereinsparameterAendern, Recht::BenutzerVerwalten], $rechte);
    }
}
