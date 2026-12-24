<?php

declare(strict_types=1);

namespace App\Altdaten;

/**
 * Eine Zeile im Import-Prüfbericht (Fachkonzept 6.5, Ablauf Schritt 2 und 3).
 *
 * Drei Stufen, damit die Liste nicht von Kleinigkeiten überschwemmt wird:
 *   fehler    der Datensatz (oder der betroffene Teil) wird nicht übernommen; ohne Korrektur fehlt etwas
 *   klaerung  wird übernommen, aber ein Mensch soll hinsehen (Prüfliste)
 *   hinweis   nur zur Information, z. B. „Postleitzahl aufgefüllt“
 *
 * Der Code gruppiert gleichartige Meldungen für die Zusammenfassung („Anzahl Prüfliste je Grund“).
 */
final readonly class Meldung
{
    public const string FEHLER = 'fehler';

    public const string KLAERUNG = 'klaerung';

    public const string HINWEIS = 'hinweis';

    public function __construct(
        public string $stufe,
        public string $code,
        public string $text,
    ) {}

    public static function fehler(string $code, string $text): self
    {
        return new self(self::FEHLER, $code, $text);
    }

    public static function klaerung(string $code, string $text): self
    {
        return new self(self::KLAERUNG, $code, $text);
    }

    public static function hinweis(string $code, string $text): self
    {
        return new self(self::HINWEIS, $code, $text);
    }
}
