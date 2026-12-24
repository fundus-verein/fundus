<?php

declare(strict_types=1);

namespace Tests\Feature\Datenbank;

use App\Partner\Anschriftenart;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Zentrale Abfragefunktionen und -sichten (Analyse 2.12.2026, E-53): Die Regel steht einmal in der Datenbank, und
 * PostgreSQL bettet sie in die aufrufende Abfrage ein. Eine skalare SQL-Funktion mit Unterabfrage täte das nie.
 */
final class AbfragefunktionenTest extends TestCase
{
    use DatabaseTransactions;

    /** Funktion bzw. Sicht => Abfrage, deren Plan keinen „Function Scan“ enthalten darf */
    private const array EINGEBETTET = [
        'forderung_stand' => 'select f.id from forderung f join forderung_stand s on s.forderung_id = f.id where s.offen > 0',
        'partner_anschrift' => 'select p.id, a.ort from partner p left join lateral partner_anschrift(p.id, current_date) a on a.rang = 1',
        'partner_email' => 'select p.id, e.adresse from partner p left join lateral partner_email(p.id, current_date) e on e.rang = 1',
        'sepa_mandat_am' => 'select f.id from forderung f join sepa_mandat_am(current_date) m on m.sepa_mandat_id = f.sepa_mandat_id where m.nutzbar',
        'partner_zur_email' => "select p.id from partner p join partner_zur_email('a@example.org', current_date) e on e.partner_id = p.id",
        'partner_rollen_am' => 'select r.bezeichnung from partner_rollen_am(current_date) r where r.partner_id = 1',
    ];

    #[Test]
    public function die_anwendung_darf_sie_nutzen_und_postgresql_bettet_sie_ein(): void
    {
        foreach (self::EINGEBETTET as $name => $abfrage) {
            $recht = (bool) DB::scalar(
                "select coalesce((select has_function_privilege('fundus_app', p.oid, 'EXECUTE') from pg_proc p
                                    join pg_namespace n on n.oid = p.pronamespace where n.nspname = 'fundus' and p.proname = ?),
                                 has_table_privilege('fundus_app', 'fundus.' || ?, 'SELECT'))",
                [$name, $name],
            );
            $this->assertTrue($recht, $name);
            $plan = implode("\n", array_map(fn (\stdClass $z): string => (string) array_values((array) $z)[0], DB::select('explain '.$abfrage)));
            $this->assertStringNotContainsString('Function Scan', $plan, $name);
        }
    }

    #[Test]
    public function partner_anschrift_nimmt_die_postanschrift_zuerst_rechnungen_die_rechnungsanschrift(): void
    {
        $verwaltung = app(Partnerverwaltung::class);
        $p = $verwaltung->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Anschrifttest']);
        $verwaltung->anschriftHinzufuegen($p, Anschriftenart::Wohnanschrift, '2020-01-01', ['strasse' => 'Wohnweg', 'hausnummer' => '1', 'plz' => '68159', 'ort' => 'Mannheim']);
        $verwaltung->anschriftHinzufuegen($p, Anschriftenart::Rechnungsanschrift, '2020-01-01', ['strasse' => 'Rechnungsweg', 'hausnummer' => '2', 'plz' => '69117', 'ort' => 'Heidelberg']);

        $erste = fn (string $tag, string $zweck = 'post'): ?string => DB::scalar(
            'select a.strasse from partner_anschrift(?, ?::date, ?) a where a.rang = 1', [$p, $tag, $zweck]);
        $this->assertSame('Wohnweg', $erste('2021-01-01'), 'Ohne Postanschrift gilt die Wohnanschrift');
        $this->assertSame('Rechnungsweg', $erste('2021-01-01', 'rechnung'));

        $verwaltung->anschriftHinzufuegen($p, Anschriftenart::Postanschrift, '2022-01-01', ['strasse' => 'Postfachweg', 'hausnummer' => '3', 'plz' => '68161', 'ort' => 'Mannheim']);
        $this->assertSame('Wohnweg', $erste('2021-12-31'), 'Die Postanschrift gilt erst ab ihrem Tag');
        $this->assertSame('Postfachweg', $erste('2022-01-01'));
        $this->assertSame('Wohnweg', $erste('2022-01-01', 'wohn'));
        $this->assertSame(3, (int) DB::scalar('select count(*) from partner_anschrift(?, ?::date)', [$p, '2022-01-01']));
        $this->assertNull($erste('2019-12-31'));
    }

    #[Test]
    public function partner_email_nimmt_die_versandadresse_der_kanalwahl_und_findet_den_partner_zur_adresse(): void
    {
        Carbon::setTestNow('2022-03-01 10:00:00');
        $verwaltung = app(Partnerverwaltung::class);
        $p = $verwaltung->personAnlegen('2022-01-01', ['vorname' => 'Ida', 'nachname' => 'Mailtest']);
        $alt = $verwaltung->emailHinzufuegen($p, '2022-01-01', 'ida.alt@example.org');
        $neu = $verwaltung->emailHinzufuegen($p, '2022-02-01', 'ida.neu@example.org');

        $erste = fn (string $tag): ?string => DB::scalar('select adresse from partner_email(?, ?::date) where rang = 1', [$p, $tag]);
        $this->assertSame('ida.alt@example.org', $erste('2022-01-15'));
        $this->assertSame('ida.neu@example.org', $erste('2022-02-15'), 'Ohne Bestätigung gilt die neueste');

        $verwaltung->fortschreiben(Merkmalsgruppe::Email, $alt, '2022-02-15', ['bestaetigt_am' => '2022-02-15'], kommentar: 'Test');
        $this->assertSame('ida.alt@example.org', $erste('2022-02-20'), 'Bestätigte vor unbestätigten');
        $verwaltung->fortschreiben(Merkmalsgruppe::Email, $alt, '2022-02-25', ['unzustellbar_seit' => '2022-02-25'], kommentar: 'Test');
        $this->assertSame('ida.neu@example.org', $erste('2022-02-26'), 'Zustellbare vor unzustellbaren');
        $this->assertFalse((bool) DB::scalar('select zustellbar from partner_email(?, ?::date) where email_adresse_id = ?', [$p, '2022-02-26', $alt]));

        $this->assertSame([$p], array_map(intval(...), array_column(DB::select('select partner_id from partner_zur_email(?, ?::date)', [' IDA.NEU@example.org ', '2022-02-26']), 'partner_id')));
        $this->assertSame([], DB::select('select partner_id from partner_zur_email(?, ?::date)', ['ida.neu@example.org', '2022-01-15']));
        $this->assertSame($neu, (int) DB::scalar('select email_adresse_id from partner_zur_email(?, ?::date)', ['ida.neu@example.org', '2022-02-26']));
        Carbon::setTestNow();
    }
}
