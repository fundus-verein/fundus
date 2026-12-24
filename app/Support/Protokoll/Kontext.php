<?php

declare(strict_types=1);

namespace App\Support\Protokoll;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Kontext für das Änderungsprotokoll: Der Datenbank-Trigger liest daraus WER und WARUM.
 *
 * Zwei Lebensdauern (PostgreSQL set_config):
 *  - Der Benutzer gilt für die ganze Datenbankverbindung (is_local = false). Er wird pro
 *    Anfrage gesetzt und am Ende zurückgesetzt, damit nichts in eine wiederverwendete
 *    Verbindung (Warteschlange) durchsickert. Deshalb kein PgBouncer im Transaktionsmodus.
 *  - Die Angaben zum Vorgang (Änderungsart, Quelle, …) gelten nur für die laufende
 *    Transaktion (is_local = true). Ein Dienst setzt sie als Erstes in seiner Transaktion.
 *
 * Beispiel in einem Dienst:
 *
 *     DB::transaction(function () {
 *         Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, kommentar: 'Umzug laut Brief');
 *         // … schreiben …
 *     });
 */
final class Kontext
{
    /**
     * Vorgang, der für alle Dienste darunter gilt (siehe vorrang()).
     *
     * @var array{aenderungsart: Aenderungsart, quelle: Quelle, vorgang: string, bezug: ?string}|null
     */
    private static ?array $vorrang = null;

    /**
     * Wer wissen will, dass gerade geschrieben wird (z. B. die Reiterzähler, die danach neu zählen). Absichtlich nur
     * ein Rückruf ohne Daten: Der Kontext kennt die Oberfläche nicht (Anmeldung in AppServiceProvider).
     *
     * @var array<string, callable(): void>
     */
    private static array $beobachter = [];

    /**
     * Unter einem Namen, damit ein erneuter Start der Anwendung im selben Prozess (Tests, Arbeiter) ihn ersetzt statt verdoppelt.
     *
     * @param  callable(): void  $rueckruf
     */
    public static function beobachten(string $name, callable $rueckruf): void
    {
        self::$beobachter[$name] = $rueckruf;
    }

    /** Der zuletzt gesetzte Benutzer, damit Warteschlange und Konsole ihn weitergeben können, ohne die Datenbank zu fragen */
    private static ?int $benutzerId = null;

    /** Wer gerade als Benutzer im Kontext steht (null = niemand, der Eintrag gilt als „System“) */
    public static function benutzerId(): ?int
    {
        return self::$benutzerId;
    }

    public static function benutzer(?int $benutzerId, ?ConnectionInterface $verbindung = null): void
    {
        self::$benutzerId = $benutzerId;
        self::setzen($verbindung, ['benutzer_id' => $benutzerId === null ? '' : (string) $benutzerId], false);
    }

    /** Nur innerhalb einer Transaktion aufrufen, sonst ist der Kontext sofort wieder weg. */
    public static function vorgang(
        Aenderungsart $aenderungsart,
        Quelle $quelle,
        ?string $vorgang = null,
        ?string $bezug = null,
        ?string $kommentar = null,
        ?ConnectionInterface $verbindung = null,
    ): void {
        $verbindung ??= DB::connection();
        if ($verbindung->transactionLevel() === 0) {
            throw new \LogicException('Kontext::vorgang() muss innerhalb einer Transaktion aufgerufen werden.');
        }
        if ($aenderungsart->kommentarPflicht() && ($kommentar === null || trim($kommentar) === '')) {
            throw new \InvalidArgumentException("Bei der Änderungsart „{$aenderungsart->value}“ ist ein Kommentar Pflicht.");
        }

        if (self::$vorrang !== null) {
            // Ein übergeordneter Vorgang bestimmt Art, Quelle und Bezug; der Kommentar bleibt.
            ['aenderungsart' => $aenderungsart, 'quelle' => $quelle, 'vorgang' => $vorgang, 'bezug' => $bezug] = self::$vorrang;
        }

        foreach (self::$beobachter as $rueckruf) {
            $rueckruf();
        }

        self::setzen($verbindung, [
            'aenderungsart' => $aenderungsart->value,
            'quelle' => $quelle->value,
            'vorgang' => $vorgang ?? '',
            'bezug' => $bezug ?? '',
            'kommentar' => $kommentar ?? '',
        ], true);
    }

    /**
     * Einen Schritt unter einem übergeordneten Vorgang ausführen: Die Dienste darin schreiben wie
     * immer, im Änderungsprotokoll steht aber dieser Vorgang. Beispiel: Die Nacherfassung legt
     * Umsätze und Buchungen über Kontoumsaetze und Buchungen an, und das Protokoll zeigt
     * „Nacherfassung“ mit der Datei als Bezug statt „Ersterfassung“ (Fachkonzept 10.8 Schritt 3).
     *
     * @template T
     *
     * @param  callable(): T  $schritt
     * @return T
     */
    public static function vorrang(Aenderungsart $aenderungsart, Quelle $quelle, string $vorgang, ?string $bezug, callable $schritt): mixed
    {
        if (self::$vorrang !== null) {
            throw new \LogicException('Kontext::vorrang() lässt sich nicht verschachteln.');
        }
        self::$vorrang = ['aenderungsart' => $aenderungsart, 'quelle' => $quelle, 'vorgang' => $vorgang, 'bezug' => $bezug];
        try {
            return $schritt();
        } finally {
            self::$vorrang = null;
        }
    }

    /**
     * Der Vorgang, der in der laufenden Transaktion gesetzt ist (für Regeln, die davon abhängen, z. B. die
     * Begründungspflicht bei Rückwirkung). Außerhalb eines Vorgangs ist alles null.
     *
     * @return array{aenderungsart: ?Aenderungsart, quelle: ?Quelle, kommentar: ?string, bezug: ?string}
     */
    public static function aktuell(?ConnectionInterface $verbindung = null): array
    {
        $verbindung ??= DB::connection();
        $z = $verbindung->selectOne(
            "select current_setting('fundus.aenderungsart', true) as art, current_setting('fundus.quelle', true) as quelle,
                    current_setting('fundus.kommentar', true) as kommentar, current_setting('fundus.bezug', true) as bezug",
        );
        $text = fn (mixed $wert): ?string => is_string($wert) && $wert !== '' ? $wert : null;

        return [
            'aenderungsart' => Aenderungsart::tryFrom((string) $text($z->art)),
            'quelle' => Quelle::tryFrom((string) $text($z->quelle)),
            'kommentar' => $text($z->kommentar),
            'bezug' => $text($z->bezug),
        ];
    }

    /** @param  array<string, string>  $werte */
    private static function setzen(?ConnectionInterface $verbindung, array $werte, bool $nurTransaktion): void
    {
        // Alle Angaben in einer Abfrage: fünf einzelne kosteten je Vorgang 0,7 statt 0,2 ms (Audit 22.12.2026, P12)
        $verbindung ??= DB::connection();
        $bindungen = [];
        foreach ($werte as $name => $wert) {
            array_push($bindungen, 'fundus.'.$name, $wert, $nurTransaktion);
        }
        $verbindung->select('select '.implode(', ', array_fill(0, count($werte), 'set_config(?, ?, ?)')), $bindungen);
    }
}
