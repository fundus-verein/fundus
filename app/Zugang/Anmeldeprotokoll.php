<?php

declare(strict_types=1);

namespace App\Zugang;

use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Schreibt das Anmeldeprotokoll (Fachkonzept 17.5): wer sich wann von wo angemeldet hat,
 * Fehlversuche und Sperren. Die Anwendung kann nur anfügen, nie ändern.
 *
 * Gespeichert wird nur, was zum Erkennen von Missbrauch nötig ist. Die E-Mail-Adresse steht nur
 * bei Fehlversuchen drin (bei Erfolg reicht die Konto-Kennung).
 *
 * Gelöscht wird nur über `aufraeumen()` nach der Frist aus dem Vereinsparameter
 * `anmeldung.protokoll_aufbewahren_tage` (17.4; Sicherheitsprüfung 19.11.2026, M10). Die Datenbankfunktion
 * `anmeldeprotokoll_aufraeumen` hält selbst mindestens sieben Tage ein.
 */
final class Anmeldeprotokoll
{
    public function __construct(private readonly Request $anfrage) {}

    public function eintragen(Anmeldeereignis $ereignis, ?int $userId = null, ?string $email = null): void
    {
        DB::insert(
            'insert into anmeldeprotokoll (ereignis, user_id, email, ip, user_agent) values (?, ?, ?, ?::inet, ?)',
            [
                $ereignis->value,
                $userId,
                $email === null ? null : mb_substr($email, 0, 320),
                $this->anfrage->ip(),
                mb_substr((string) $this->anfrage->userAgent(), 0, 500) ?: null,
            ],
        );
    }

    /** Einträge löschen, die älter als die Aufbewahrungsfrist sind; liefert die Anzahl. */
    public function aufraeumen(): int
    {
        $tage = (int) app(Vereinsparameter::class)->wert('anmeldung.protokoll_aufbewahren_tage', now()->toDateString());
        $zeile = DB::selectOne('select anmeldeprotokoll_aufraeumen(?) as anzahl', [$tage]);

        return (int) $zeile->anzahl;
    }
}
