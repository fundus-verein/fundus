<?php

declare(strict_types=1);

namespace App\Berichte\Ki;

/**
 * Ein Sprachmodell, das aus Kennzahlen einen Text schreibt (Jahresbericht, Fachkonzept 10.14, 11.9). Anders als
 * App\Dokumente\Erkennung\Sprachmodell (Felder als JSON auslesen) kommt hier freier Text zurück.
 *
 * Das Ergebnis ist immer nur ein Vorschlag: Fundus speichert es neben dem Text des Vorstands, nie an seiner Stelle.
 */
interface Textmodell
{
    /** Ist der Dienst eingerichtet (Schlüssel bzw. Adresse in der .env)? */
    public function eingerichtet(): bool;

    /** Kurzbezeichnung für den Nachweis am Entwurf, z. B. „mistral:mistral-small-latest“ */
    public function verfahren(): string;

    /**
     * @param  string  $anweisung  Systemanweisung (Vereinsparameter berichte.jahresbericht_anweisung)
     * @param  string  $daten  die Kennzahlen als Text
     *
     * @throws \RuntimeException wenn der Dienst nicht antwortet oder ablehnt
     */
    public function schreiben(string $anweisung, string $daten): string;
}
