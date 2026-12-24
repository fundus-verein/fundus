<?php

declare(strict_types=1);

namespace App\Ablage;

/**
 * Ein Ablageziel (Fachkonzept 18.5): ein Ordner in einer Nextcloud, auf einem NAS oder im Dateisystem. Pfade sind
 * relativ zum Ziel und nutzen „/“. Wirft AblageNichtErreichbar, wenn das Ziel nicht antwortet; der nächste Lauf
 * versucht es dann erneut.
 */
interface Ablagetreiber
{
    /** Gibt es diese Datei auf dem Ziel schon? */
    public function existiert(string $pfad): bool;

    /**
     * Lokale Datei als neue Datei schreiben. Eine vorhandene Datei wird nie überschrieben (Fundus darf nur
     * schreiben, 21.11.2026); gibt es den Pfad schon mit anderem Inhalt, scheitert der Aufruf.
     */
    public function schreiben(string $lokal, string $pfad): void;

    /**
     * Alle Dateien unterhalb des Ziels, auch in Unterordnern.
     *
     * @return list<array{pfad: string, groesse: int}>
     */
    public function auflisten(): array;

    /** Datei vom Ziel in eine lokale Datei holen */
    public function holen(string $pfad, string $lokal): void;

    /** Datei auf dem Ziel löschen. Nur für den Import-Ordner: Dokumentablage und Export löscht Fundus nie. */
    public function loeschen(string $pfad): void;
}
