<?php

declare(strict_types=1);

namespace App\Zugang;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Rechteprüfung im Dienst selbst, nicht nur in der Oberfläche (Audit 20.11.2026, B-06).
 *
 * Die Oberfläche sperrt Knöpfe ohne Recht (Rechtehinweis, AktionenMitRechtTest). Die heiklen Dienste mit schreibender
 * Wirkung (Festschreiben und Storno, Geschäftsjahr, Beitrags- und Lastschriftlauf, Löschen und Anonymisieren) prüfen das Recht hier
 * ein zweites Mal. So schreibt auch ein künftiger Einstieg ohne ->recht() (neuer Knopf, Portal, Befehl) nicht ungeprüft.
 *
 * Wer fragt, ist die in der Verwaltung angemeldete Person (Guard „web“). Das Portal hat einen eigenen Guard und damit
 * hier kein Recht. Dienste, die eine Person als $userId mitbekommen (Lastschrift, Löschliste), bekommen von der
 * Oberfläche immer die angemeldete; geprüft wird trotzdem die angemeldete Person, denn sie handelt.
 *
 * Ohne angemeldete Person ist nur ein Aufruf aus der Konsole erlaubt: Befehle, Zeitplan, Warteschlange, Seeder und
 * Tests. Das sind Systemvorgänge, die jemand mit Zugang zum Server angestoßen hat. Eine Web-Anfrage ohne Anmeldung
 * in der Verwaltung (etwa aus dem Portal oder einem öffentlichen Formular) wird abgewiesen.
 *
 * Bei fehlendem Recht wirft die Prüfung RechtFehlt (ein DomainException): Die Oberfläche zeigt die Meldung wie jede
 * andere fachliche Ablehnung (MeldetRegelverstoesse).
 */
final class Rechtspruefung
{
    /**
     * @param  Recht|list<Recht>  $recht  mehrere: eines davon genügt
     */
    public static function verlangen(Recht|array $recht, string $meldung): void
    {
        $person = Auth::guard('web')->user();
        if ($person === null) {
            if (app()->runningInConsole()) {
                return;
            }
            throw new RechtFehlt($meldung);
        }
        $rechte = array_map(fn (Recht $r): string => $r->value, is_array($recht) ? $recht : [$recht]);
        if (! Gate::forUser($person)->any($rechte)) {
            throw new RechtFehlt($meldung);
        }
    }
}
