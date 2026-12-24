<?php

declare(strict_types=1);

namespace App\Kassenbuch\Tabellenformat;

/**
 * Inhalt einer eingelesenen Kassenbuch-Tabelle, noch ohne fachliche Prüfung.
 * Werte sind vereinheitlicht: Datum als JJJJ-MM-TT, Betrag als Dezimaltext mit Punkt ("-12.50").
 */
final readonly class GeleseneTabelle
{
    /**
     * @param  array<string, string>  $info  Beschriftung => Wert aus dem Blatt "Info"
     * @param  list<array{zeile: int, werte: array<string, string|null>, fehler: list<string>}>  $zeilen
     *                                                                                                    je Zeile die Nummer im Blatt, die Werte je Spaltenkennung und Lesefehler (z. B. "kein Datum")
     */
    public function __construct(
        public int $formatversion,
        public string $geschaeftsjahr,
        public array $info,
        public array $zeilen,
    ) {}
}
