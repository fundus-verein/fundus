<?php

declare(strict_types=1);

namespace Tests\Feature\Datenschutz;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Das Protokoll bleibt unveränderlich; geschwärzt wird nur über protokoll_schwaerzen() (E-35).
 * Alle Versuche laufen als Eigentümer in einer Transaktion, die immer zurückgerollt wird.
 */
final class ProtokollSchwaerzenTest extends TestCase
{
    #[Test]
    public function anwendung_darf_das_protokoll_nicht_aendern(): void
    {
        $this->expectException(QueryException::class);
        DB::update("update aenderungsprotokoll set neu = '{\"geschwaerzt\": true}' where lfd_nr = 1");
    }

    #[Test]
    public function auch_der_eigentuemer_nur_mit_nachweis_und_in_genau_der_form(): void
    {
        $this->alsEigentuemer(function (ConnectionInterface $owner): void {
            // Ohne Eintrag in protokoll_schwaerzung
            $this->scheitert($owner, "update aenderungsprotokoll set alt = case when alt is null then null else '{\"geschwaerzt\": true}'::jsonb end,
                neu = case when neu is null then null else '{\"geschwaerzt\": true}'::jsonb end, kommentar = null, bezug = null where lfd_nr = 1");
        });
        $this->alsEigentuemer(function (ConnectionInterface $owner): void {
            // Mit Nachweis, aber verfälscht statt geschwärzt
            // Ein Partner nur für den Nachweis; die Transaktion wird zurückgerollt
            $partner = $owner->scalar("insert into partner (typ) values ('person') returning id");
            $owner->insert('insert into protokoll_schwaerzung (partner_id, grund, lfd_nrn) values (?, ?, ?)', [$partner, 'Test', '{1}']);
            $this->scheitert($owner, "update aenderungsprotokoll set neu = '{\"wert\": \"anders\"}' where lfd_nr = 1");
        });
        $this->alsEigentuemer(function (ConnectionInterface $owner): void {
            $this->scheitert($owner, 'delete from aenderungsprotokoll where lfd_nr = 1');
        });
    }

    private function scheitert(ConnectionInterface $owner, string $sql): void
    {
        try {
            $owner->statement($sql);
            $this->fail('hätte scheitern müssen: '.$sql);
        } catch (QueryException $e) {
            $this->assertStringContainsString('nicht erlaubt', $e->getMessage());
        }
    }

    /** @param  callable(ConnectionInterface): void  $aktion */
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
}
