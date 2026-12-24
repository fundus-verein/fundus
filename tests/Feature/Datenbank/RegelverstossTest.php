<?php

declare(strict_types=1);

namespace Tests\Feature\Datenbank;

use App\Kassenbuch\Belege;
use App\Kassenbuch\Geschaeftsjahre;
use App\Support\Datenbank\Regelverstoss;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Ablehnungen der Datenbank kommen als verständlicher Satz an (Regelverstoss, 23.11.2026).
 * Die Meldungen sind wörtlich so, wie PostgreSQL 18 sie liefert.
 */
final class RegelverstossTest extends TestCase
{
    use DatabaseTransactions;

    private static function ausnahme(string $code, string $text): QueryException
    {
        $pdo = new class($code, $text) extends \PDOException
        {
            public function __construct(string $code, string $text)
            {
                parent::__construct('SQLSTATE['.$code.']: '.$text);
                $this->code = $code;
                $this->errorInfo = [$code, 7, $text];
            }
        };

        return new QueryException('pgsql', 'insert …', [], $pdo);
    }

    private static function satz(string $code, string $text): string
    {
        $verstoss = Regelverstoss::aus(self::ausnahme($code, $text));
        self::assertNotNull($verstoss);

        return $verstoss->vollstaendig();
    }

    #[Test]
    public function ein_echter_check_der_datenbank_bekommt_den_eigenen_satz(): void
    {
        $jahr = app(Geschaeftsjahre::class)->anlegen(2027);

        try {
            app(Belege::class)->anlegen($jahr, 'kontoauszug', '2027-03-01', betrag: '0.00', ablageort: 'Ordner 2027');
            $this->fail('Die Datenbank hätte 0 € abweisen müssen.');
        } catch (QueryException $e) {
            $this->assertSame(
                'Der Betrag eines Belegs darf nicht 0 sein. Beim Kontoauszug, der viele Buchungen belegt, das Feld leer lassen. (Regel beleg_betrag_check)',
                Regelverstoss::aus($e)?->vollstaendig(),
            );
        }
    }

    #[Test]
    public function jeder_eigene_satz_gehoert_zu_einer_regel_die_es_gibt(): void
    {
        // Sonst stünde nach einer Umbenennung ein toter Satz im Katalog und die Maske zeigte wieder den Rückfalltext
        $vorhanden = DB::table('pg_constraint')->join('pg_namespace', 'pg_namespace.oid', '=', 'pg_constraint.connamespace')
            ->where('pg_namespace.nspname', 'fundus')->pluck('conname')->all();
        /** @var array<string, string> $saetze */
        $saetze = trans('datenbankregeln.regeln');

        $this->assertSame([], array_values(array_diff(array_keys($saetze), $vorhanden)));
    }

    #[Test]
    public function trigger_meldungen_bleiben_ohne_das_kuerzel(): void
    {
        $this->assertSame('Geschäftsjahr 2026 ist abgeschlossen.', self::satz('23514',
            "ERROR:  Geschäftsjahr 2026 ist abgeschlossen (I12).\nCONTEXT:  PL/pgSQL function beleg_schuetzen() line 12 at RAISE"));
    }

    #[Test]
    public function unbekannter_check_nennt_das_feld_aber_nie_die_zeile(): void
    {
        $satz = self::satz('23514', "ERROR:  new row for relation \"personendaten\" violates check constraint \"personendaten_geburtsort_check\"\n"
            .'DETAIL:  Failing row contains (5, Berta Beispiel, 1970-01-01, null).');

        $this->assertSame('Der Wert bei „Geburtsort“ ist hier nicht zulässig. (Regel personendaten_geburtsort_check)', $satz);
        $this->assertStringNotContainsString('Berta', $satz);
    }

    #[Test]
    public function doppelter_wert_nennt_feld_und_wert(): void
    {
        $this->assertSame('Einen Eintrag mit „Rechnungsnummer“ = „R-17“ gibt es schon. (Regel t_rechnungsnummer_key)', self::satz('23505',
            "ERROR:  duplicate key value violates unique constraint \"t_rechnungsnummer_key\"\nDETAIL:  Key (rechnungsnummer)=(R-17) already exists."));
    }

    #[Test]
    public function zeitreihen_ueberschneidung_und_gleiche_bezeichnung_im_zeitraum(): void
    {
        $this->assertStringStartsWith('Für diesen Zeitraum gibt es schon einen Stand.', self::satz('23P01',
            "ERROR:  conflicting key value violates exclusion constraint \"anschrift_zustand_ohne_ueberschneidung\"\n"
            .'DETAIL:  Key (anschrift_id, gueltig)=(4, [2026-03-01,)) conflicts with existing key (anschrift_id, gueltig)=(4, [2026-01-01,)).'));

        $this->assertSame('Einen Eintrag mit „Bezeichnung“ = „Girokonto“ gibt es im selben Zeitraum schon. (Regel x_bezeichnung_eindeutig)', self::satz('23P01',
            "ERROR:  conflicting key value violates exclusion constraint \"x_bezeichnung_eindeutig\"\n"
            .'DETAIL:  Key (bezeichnung, gueltig)=(Girokonto, [2026-03-01,)) conflicts with existing key (bezeichnung, gueltig)=(Girokonto, [2026-01-01,)).'));
    }

    #[Test]
    public function fremdschluessel_beim_loeschen_und_beim_anlegen(): void
    {
        $this->assertSame('Das wird noch verwendet (Beleg an einer Buchung) und lässt sich darum nicht löschen oder ändern. (Regel belegverknuepfung_beleg_id_fkey)', self::satz('23503',
            "ERROR:  update or delete on table \"beleg\" violates foreign key constraint \"belegverknuepfung_beleg_id_fkey\" on table \"belegverknuepfung\"\n"
            .'DETAIL:  Key (id)=(1) is still referenced from table "belegverknuepfung".'));

        $this->assertSame('Der gewählte Eintrag bei „Geldkonto“ existiert nicht (mehr). Bitte die Auswahl prüfen. (Regel kontoumsatz_geldkonto_id_fkey)', self::satz('23503',
            "ERROR:  insert or update on table \"kontoumsatz\" violates foreign key constraint \"kontoumsatz_geldkonto_id_fkey\"\n"
            .'DETAIL:  Key (geldkonto_id)=(99) is not present in table "geldkonto".'));
    }

    #[Test]
    public function fehlender_pflichtwert(): void
    {
        $this->assertSame('Pflichtangabe fehlt: „Buchungstext“.', self::satz('23502',
            "ERROR:  null value in column \"buchungstext\" of relation \"buchung\" violates not-null constraint\nDETAIL:  Failing row contains (…)."));
    }

    #[Test]
    public function deutsche_servermeldungen_werden_auch_erkannt(): void
    {
        $this->assertStringContainsString('(Regel beleg_betrag_check)', self::satz('23514',
            'FEHLER:  neue Zeile für Relation »beleg« verletzt Check-Constraint »beleg_betrag_check«'));
    }

    #[Test]
    public function andere_datenbankfehler_bleiben_fehler(): void
    {
        $this->assertNull(Regelverstoss::aus(self::ausnahme('42P01', 'ERROR:  relation "gibtsnicht" does not exist')));
    }
}
