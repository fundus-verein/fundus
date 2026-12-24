<?php

declare(strict_types=1);

namespace App\Filament;

use App\Mitglieder\MitgliedschaftNichtMoeglich;
use App\Partner\PartnerNichtMoeglich;
use App\Support\Datenbank\Regelverstoss;
use App\Support\Gueltigkeit\FolgezustaendeVorhanden;
use App\Zugang\RollenvergabeNichtMoeglich;
use Illuminate\Database\QueryException;

/**
 * Übersetzt die fachliche Ablehnung eines Dienstes oder eine verletzte Datenbankregel in einen lesbaren Satz. Gemeinsam
 * für die Meldung einer einzelnen Aktion (MeldetRegelverstoesse) und für die Liste „übersprungen“ einer Sammelaktion
 * (Sammelaktion, 8.12.2026: wiederverwendbar bauen). Alles andere ist ein Programmfehler und bleibt einer.
 */
final class Ablehnung
{
    public static function text(\Throwable $e): ?string
    {
        return match (true) {
            $e instanceof RollenvergabeNichtMoeglich, $e instanceof PartnerNichtMoeglich, $e instanceof MitgliedschaftNichtMoeglich,
            $e instanceof \DomainException => $e->getMessage(),
            // Dialoge mit Folgefrage (Gueltigkeitsfelder::folge) kommen hier nicht an; alle anderen Abläufe entscheiden selbst.
            // Landet die Ausnahme doch hier, fehlt die Frage im Dialog: dann nicht auf ein Feld verweisen, das es nicht gibt
            // (8.12.2026), sondern sagen, wie es weitergeht.
            $e instanceof FolgezustaendeVorhanden => $e->getMessage().' Dieser Schritt kann nicht selbst entscheiden, ob sie bleiben. Bitte den Eintrag selbst über „Ändern ab …“ bearbeiten; dort fragt Fundus nach.',
            // CHECK, UNIQUE, Zeitüberschneidung, Fremdschlüssel, Pflichtwert: als Satz statt „violates check constraint …“
            $e instanceof QueryException => Regelverstoss::aus($e)?->vollstaendig(),
            default => null,
        };
    }
}
