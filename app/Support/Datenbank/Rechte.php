<?php

declare(strict_types=1);

namespace App\Support\Datenbank;

use Illuminate\Support\Facades\DB;

/**
 * Rechte der Anwendungsrolle fundus_app auf Tabellen vergeben.
 *
 * Migrationen laufen als fundus_owner (Eigentümer). Die Anwendung arbeitet als
 * fundus_app und hat von sich aus auf KEINE Tabelle Zugriff. Jede Migration sagt
 * deshalb ausdrücklich, was die Anwendung mit einer neuen Tabelle tun darf.
 *
 * Warum so umständlich und nicht einfach "ALTER DEFAULT PRIVILEGES ... GRANT ALL"?
 * Weil es Tabellen gibt, die die Anwendung nur lesen darf (z. B. das
 * Änderungsprotokoll). Ein Recht, das ausdrücklich vergeben werden muss, wird
 * nicht aus Versehen vergeben.
 *
 * Beispiel in einer Migration:
 *
 *     Rechte::schreiben('geldkonto');          // lesen, anlegen, ändern, löschen
 *     Rechte::lesen('aenderungsprotokoll');    // nur lesen
 */
final class Rechte
{
    /** Rolle der laufenden Anwendung (siehe docker/postgres/rollen.sql). */
    public const ANWENDUNG = 'fundus_app';

    /**
     * Die Anwendung darf die Tabellen lesen und schreiben.
     *
     * @param  string  ...$tabellen  Tabellennamen ohne Schema
     */
    public static function schreiben(string ...$tabellen): void
    {
        foreach ($tabellen as $tabelle) {
            self::gewaehren('SELECT, INSERT, UPDATE, DELETE', $tabelle);
            self::sequenzenFreigeben($tabelle);
        }
    }

    /**
     * Die Anwendung darf Zeilen lesen und anfügen, aber nie ändern oder löschen
     * (z. B. für unveränderliche Ereignisse wie Kontoumsätze).
     */
    public static function anfuegen(string ...$tabellen): void
    {
        foreach ($tabellen as $tabelle) {
            self::gewaehren('SELECT, INSERT', $tabelle);
            self::sequenzenFreigeben($tabelle);
        }
    }

    /**
     * Die Anwendung darf Zeilen lesen, anfügen und fortführen, aber nie löschen: für Vorgänge und Register,
     * die Schritt für Schritt ergänzt werden und als Nachweis stehen bleiben (z. B. Datenschutzvorfall).
     */
    public static function fortfuehren(string ...$tabellen): void
    {
        foreach ($tabellen as $tabelle) {
            self::gewaehren('SELECT, INSERT, UPDATE', $tabelle);
            self::sequenzenFreigeben($tabelle);
        }
    }

    /**
     * Die Anwendung darf Zeilen lesen, anfügen und löschen, aber nie ändern: für reine Verknüpfungen
     * (z. B. Dokument ↔ Partner, Beleg ↔ Buchung), die man löst und neu setzt statt sie umzubiegen.
     */
    public static function verknuepfen(string ...$tabellen): void
    {
        foreach ($tabellen as $tabelle) {
            self::gewaehren('SELECT, INSERT, DELETE', $tabelle);
            self::sequenzenFreigeben($tabelle);
        }
    }

    /** Die Anwendung darf die Tabellen nur lesen. */
    public static function lesen(string ...$tabellen): void
    {
        foreach ($tabellen as $tabelle) {
            self::gewaehren('SELECT', $tabelle);
        }
    }

    private static function gewaehren(string $rechte, string $tabelle): void
    {
        DB::statement(sprintf(
            'GRANT %s ON TABLE %s TO %s',
            $rechte,
            self::bezeichner($tabelle),
            self::ANWENDUNG,
        ));
    }

    /**
     * Fortlaufende Nummern (bigserial/identity) brauchen ein eigenes Recht,
     * sonst scheitert jedes INSERT der Anwendung.
     */
    private static function sequenzenFreigeben(string $tabelle): void
    {
        $sequenzen = DB::select(
            "select s.relname as name
               from pg_class s
               join pg_depend d on d.objid = s.oid and d.deptype in ('a', 'i')
               join pg_class t on t.oid = d.refobjid
              where s.relkind = 'S' and t.relname = ? and t.relnamespace = 'fundus'::regnamespace",
            [$tabelle],
        );

        foreach ($sequenzen as $sequenz) {
            DB::statement(sprintf(
                'GRANT USAGE, SELECT ON SEQUENCE %s TO %s',
                self::bezeichner($sequenz->name),
                self::ANWENDUNG,
            ));
        }
    }

    /** Tabellennamen sicher in SQL einsetzen (nur Kleinbuchstaben, Ziffern, Unterstrich). */
    private static function bezeichner(string $name): string
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $name) !== 1) {
            throw new \InvalidArgumentException("Ungültiger Tabellenname: {$name}");
        }

        return 'fundus.'.$name;
    }
}
