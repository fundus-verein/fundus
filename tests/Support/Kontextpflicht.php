<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * Kontextpflicht in den Tests (Migration 2027_04_19_100000_protokoll_kontextpflicht, E-07).
 *
 * 1. Die Verbindung setzt fundus.kontext_pflicht = 'an': Der Protokoll-Trigger lehnt jede Änderung ohne Vorgang ab.
 * 2. Jeder Test läuft in einer eigenen Transaktion (DatabaseTransactions), ein Dienst darin nur in einem
 *    Sicherungspunkt. Die Angaben zum Vorgang (set_config mit is_local) blieben darum nach dem Dienst bis zum Ende
 *    des Tests stehen und würden einen späteren Schreibzugriff ohne Vorgang verdecken. Im Betrieb enden sie mit der
 *    Transaktion des Dienstes. Das wird hier nachgestellt: Kehrt ein Commit auf die Ebene des Tests zurück, werden
 *    die Angaben geleert.
 */
final class Kontextpflicht
{
    /** Die Angaben, die Kontext::vorgang() nur für die Transaktion setzt */
    private const array VORGANG = ['aenderungsart', 'quelle', 'vorgang', 'bezug', 'kommentar'];

    public static function einschalten(): void
    {
        DB::select("select set_config('fundus.kontext_pflicht', 'an', false)");

        Event::listen(TransactionCommitted::class, function (TransactionCommitted $e): void {
            if ($e->connection->getName() === DB::getDefaultConnection() && $e->connection->transactionLevel() === 1) {
                self::vorgangLeeren($e->connection);
            }
        });
    }

    /** Wie das Ende einer Transaktion im Betrieb: Änderungsart, Quelle usw. sind danach leer */
    public static function vorgangLeeren(?ConnectionInterface $verbindung = null): void
    {
        $verbindung ??= DB::connection();
        try {
            self::setzen($verbindung, array_fill_keys(self::VORGANG, ''));
        } catch (QueryException) {
            // Die Transaktion ist schon abgebrochen (der Test prüft einen Datenbankfehler): nichts zu leeren, und der
            // eigentliche Fehler soll sichtbar bleiben
        }
    }

    /**
     * Testdaten anlegen, die im Betrieb ein Dienst mit eigenem Vorgang schreibt (z. B. Benutzerkonten aus der
     * Fabrik). Der Vorgang „Testaufbau“ gilt nur für diesen Schritt.
     *
     * @template T
     *
     * @param  callable(): T  $schritt
     * @return T
     */
    public static function testaufbau(callable $schritt): mixed
    {
        $verbindung = DB::connection();
        // Verschachtelt (z. B. ein Konto aus der Fabrik mitten im Testaufbau): danach gilt wieder der äußere Stand
        $spalten = implode(', ', array_map(fn (string $name): string => "coalesce(current_setting('fundus.{$name}', true), '') as {$name}", self::VORGANG));
        $vorher = array_map(strval(...), (array) $verbindung->selectOne("select {$spalten}"));
        self::setzen($verbindung, ['aenderungsart' => 'Ersterfassung', 'quelle' => 'Konsole', 'vorgang' => 'Testaufbau']);
        try {
            return $schritt();
        } finally {
            try {
                self::setzen($verbindung, $vorher);
            } catch (QueryException) {
                // Transaktion abgebrochen (der Test prüft einen Datenbankfehler): der eigentliche Fehler bleibt sichtbar
            }
        }
    }

    /**
     * Mehrere Angaben in EINER Abfrage setzen (nur für diese Transaktion). Fünf einzelne Abfragen nach jedem Dienst
     * kosteten die ganze Suite 6 bis 10 % Laufzeit (Messung 30.11.2026, docs/technik/ci-und-deploy.md).
     *
     * @param  array<string, string>  $werte
     */
    private static function setzen(ConnectionInterface $verbindung, array $werte): void
    {
        $aufrufe = implode(', ', array_fill(0, count($werte), 'set_config(?, ?, true)'));
        $bindungen = [];
        foreach ($werte as $name => $wert) {
            array_push($bindungen, 'fundus.'.$name, $wert);
        }
        $verbindung->select("select {$aufrufe}", $bindungen);
    }
}
