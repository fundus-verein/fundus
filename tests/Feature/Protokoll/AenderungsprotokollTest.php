<?php

declare(strict_types=1);

namespace Tests\Feature\Protokoll;

use App\Support\Protokoll\Kontext;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Das Änderungsprotokoll (Fachkonzept 5.3, E-05): vollständig, mit Kontext,
 * unveränderlich, und Manipulationen fallen über die Hash-Kette auf.
 *
 * DatabaseTransactions: Jeder Test läuft in einer Transaktion, die am Ende
 * zurückgerollt wird. Die Datenbank bleibt für den nächsten Test sauber.
 */
final class AenderungsprotokollTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function eine_aenderung_landet_mit_wer_und_warum_im_protokoll(): void
    {
        Kontext::benutzer(42);

        app(Vereinsparameter::class)->festlegen(
            'kassenbuch.startjahr', '2027-01-01', 2027,
            kommentar: 'Beschluss des Vorstands', heute: '2026-11-17',
        );

        $eintrag = DB::selectOne("select * from aenderungsprotokoll where tabelle = 'parameter_wert' order by lfd_nr desc limit 1");
        $this->assertNotNull($eintrag);
        $this->assertSame('INSERT', $eintrag->aktion);
        $this->assertSame(42, $eintrag->benutzer_id);
        $this->assertSame('Fortschreibung', $eintrag->aenderungsart);
        $this->assertSame('Verwaltung', $eintrag->quelle);
        $this->assertSame('Beschluss des Vorstands', $eintrag->kommentar);
        $this->assertSame(2027, json_decode($eintrag->neu, true)['wert']);
    }

    #[Test]
    public function die_kette_ist_nach_aenderungen_intakt(): void
    {
        $parameter = app(Vereinsparameter::class);
        $parameter->festlegen('anmeldung.abmeldung_nach_minuten', '2026-12-01', 20, heute: '2026-11-17');
        $parameter->festlegen('anmeldung.abmeldung_nach_minuten', '2027-01-01', 15, heute: '2026-11-17');

        $pruefung = DB::selectOne('select * from protokoll_pruefen()');

        $this->assertNull($pruefung->erste_abweichung, 'Die Hash-Kette muss intakt sein.');
        $this->assertGreaterThan(0, $pruefung->eintraege);
        $this->assertSame(64, strlen($pruefung->letzter_hash));
    }

    #[Test]
    public function die_anwendung_kann_nicht_ins_protokoll_schreiben(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('permission denied');

        DB::insert("insert into aenderungsprotokoll (lfd_nr, tabelle, aktion, zeitpunkt, transaktion, vorher_hash, hash)
                    values (999999, 'x', 'INSERT', now(), 1, '\\x00', '\\x00')");
    }

    #[Test]
    public function auch_der_eigentuemer_kann_eintraege_nicht_aendern(): void
    {
        $this->alsEigentuemer(function ($owner): void {
            $this->expectException(QueryException::class);
            $this->expectExceptionMessage('nicht erlaubt');

            $owner->update("update aenderungsprotokoll set kommentar = 'gefälscht'");
        });
    }

    #[Test]
    public function eine_manipulation_am_trigger_vorbei_faellt_auf(): void
    {
        // Genau das, was ein Serverbetreiber mit vollen Rechten tun könnte (Review K3):
        // den Schutz abschalten und einen alten Eintrag ändern. Die Kette verrät es.
        $this->alsEigentuemer(function ($owner): void {
            $lfdNr = (int) $owner->scalar('select max(lfd_nr) from aenderungsprotokoll');
            $this->assertGreaterThan(0, $lfdNr, 'Der Katalogabgleich hat Einträge erzeugt.');

            $owner->statement('alter table aenderungsprotokoll disable trigger unveraenderlich');
            $owner->update("update aenderungsprotokoll set kommentar = 'nachträglich geändert' where lfd_nr = ?", [$lfdNr]);

            $pruefung = $owner->selectOne('select * from protokoll_pruefen()');
            $this->assertSame($lfdNr, $pruefung->erste_abweichung, 'Die Prüfung muss den geänderten Eintrag finden.');
        });
    }

    #[Test]
    public function truncate_auf_fachtabellen_ist_gesperrt(): void
    {
        $this->alsEigentuemer(function ($owner): void {
            $this->expectException(QueryException::class);
            $this->expectExceptionMessage('nicht erlaubt');

            $owner->statement('truncate parameter_wert');
        });
    }

    /**
     * Führt etwas als Eigentümer (fundus_owner) in einer eigenen Transaktion aus und rollt sie
     * IMMER zurück, damit Manipulationsversuche keine Spuren in der Testdatenbank hinterlassen.
     * Die Anwendungsverbindung darf dabei nichts gesperrt haben, sonst warten beide aufeinander.
     *
     * @param  callable(ConnectionInterface): void  $aktion
     */
    private function alsEigentuemer(callable $aktion): void
    {
        $owner = DB::connection('pgsql_owner');
        $owner->beginTransaction();
        try {
            $aktion($owner);
        } finally {
            $owner->rollBack();
        }
    }

    #[Test]
    public function der_trigger_sucht_den_letzten_eintrag_immer_ueber_den_index(): void
    {
        // Migration protokoll_tempo: Ohne die Einstellung liest jeder INSERT im Altdatenimport das ganze Protokoll.
        $einstellungen = DB::scalar("select array_to_string(proconfig, ',') from pg_proc where proname = 'protokolliere'");

        $this->assertStringContainsString('enable_seqscan=off', (string) $einstellungen);
    }
}
