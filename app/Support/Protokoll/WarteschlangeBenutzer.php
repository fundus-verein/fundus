<?php

declare(strict_types=1);

namespace App\Support\Protokoll;

use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/**
 * Gibt den Benutzer an die Warteschlange weiter, damit das Änderungsprotokoll auch bei Arbeiten im
 * Hintergrund sagt, wer sie ausgelöst hat (Backlog 3 Teil A, Fachkonzept 5.3).
 *
 * Ohne das schrieben Jobs (Versandwelle, Portalanfragen, Postfach, …) ohne Benutzer, denn der Benutzer
 * gilt nur für die Anfrage, die den Job anlegt (App\Http\Middleware\ProtokollBenutzer). Beim Anlegen
 * nimmt der Job die Kennung des Benutzers mit; beim Ausführen setzt der Arbeiter sie wieder.
 * Läuft ein Job ohne angemeldeten Benutzer (Zeitplan, Konsole), bleibt der Eintrag „System“ und
 * trägt als Quelle, was der Dienst setzt.
 *
 * Mit der synchronen Warteschlange (Tests, Entwicklung) läuft der Job mitten in der Anfrage: Danach
 * gilt wieder der Benutzer der Anfrage, nicht keiner.
 */
final class WarteschlangeBenutzer
{
    /** Name des Feldes in der Job-Nutzlast */
    public const string FELD = 'protokoll_benutzer';

    /** @var array<int, ?int> Benutzer vor dem Start je laufendem Job (Schlüssel: Objektnummer des Jobs; verschachtelt bei sync) */
    private static array $davor = [];

    public static function registrieren(): void
    {
        Queue::createPayloadUsing(fn (): array => Kontext::benutzerId() === null ? [] : [self::FELD => Kontext::benutzerId()]);

        Event::listen(JobProcessing::class, function (JobProcessing $ereignis): void {
            self::$davor[spl_object_id($ereignis->job)] = Kontext::benutzerId();
            $id = $ereignis->job->payload()[self::FELD] ?? null;
            Kontext::benutzer(is_int($id) ? $id : null);
        });
        // Fehler und Erfolg melden sich beide; nur das erste Ende eines Jobs stellt den Benutzer zurück
        $zurueck = function (JobProcessed|JobFailed|JobExceptionOccurred $ereignis): void {
            $nr = spl_object_id($ereignis->job);
            if (array_key_exists($nr, self::$davor)) {
                Kontext::benutzer(self::$davor[$nr]);
                unset(self::$davor[$nr]);
            }
        };
        Event::listen(JobProcessed::class, $zurueck);
        Event::listen(JobFailed::class, $zurueck);
        Event::listen(JobExceptionOccurred::class, $zurueck);
    }
}
