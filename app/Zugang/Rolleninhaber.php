<?php

declare(strict_types=1);

namespace App\Zugang;

use Illuminate\Support\Facades\DB;

/**
 * Wer hat an einem Tag eine bestimmte Rolle? Für Meldungen an Rollen statt an feste Adressen,
 * z. B. den täglichen Prüfwert (Fachkonzept 5.3) und die Nachkontrolle (I64).
 *
 * Die Vereinsparameter nennen Empfänger mit fachlichen Namen („Vorsitz“, „Kassenprüfung“ …);
 * diese Klasse übersetzt sie in Rollen. Gemeldet wird an die Anmelde-Adresse des Kontos. Nur
 * Verwaltungskonten haben Rollen; deren Adresse lässt sich nicht im Portal ändern, nur in der
 * Verwaltung mit Zwei-Faktor-Anmeldung (App\Portal\EigeneEmail, Sicherheitsprüfung 19.11.2026, M1).
 */
final class Rolleninhaber
{
    /** Fachlicher Empfängername (Vereinsparameter) → Rollen */
    private const EMPFAENGER = [
        'Vorsitz' => [Rolle::Vorsitz],
        'Stellvertretung' => [Rolle::StellvVorsitz],
        'Kassenprüfung' => [Rolle::Kassenpruefung],
        // Der Vorstand nach § 26 BGB und der erweiterte Vorstand: alle Vorstandsrollen aus 4.1
        'Vorstand' => [Rolle::Vorsitz, Rolle::StellvVorsitz, Rolle::Vorstand, Rolle::Kasse, Rolle::Schriftfuehrung],
    ];

    /**
     * @param  list<string>  $empfaenger  fachliche Namen, z. B. ['Vorsitz', 'Kassenprüfung']
     * @return list<Rolle>
     */
    public static function rollen(array $empfaenger): array
    {
        $rollen = [];
        foreach ($empfaenger as $name) {
            foreach (self::EMPFAENGER[$name] ?? throw new \InvalidArgumentException("Unbekannter Empfänger „{$name}“.") as $rolle) {
                $rollen[$rolle->value] = $rolle;
            }
        }

        return array_values($rollen);
    }

    /**
     * Konten, die am Tag eine der Rollen aktiv innehaben und nicht gesperrt sind.
     *
     * @param  list<Rolle>  $rollen
     * @return list<object{id: int, name: string, email: string}>
     */
    public function konten(array $rollen, string $datum): array
    {
        if ($rollen === []) {
            return [];
        }

        return array_values(array_map(
            fn (\stdClass $k): object => (object) ['id' => (int) $k->id, 'name' => (string) $k->name, 'email' => (string) $k->email],
            DB::select(
                'select distinct u.id, u.name, u.email
                   from users u
                   join rolle_zuweisung z on z.user_id = u.id
                  where z.status = \'aktiv\' and z.gueltig @> ?::date
                    and z.rolle = any(?::text[])
                    and (u.gesperrt_ab is null or u.gesperrt_ab > now())
                  order by u.id',
                [$datum, '{'.implode(',', array_map(fn (Rolle $r): string => $r->value, $rollen)).'}'],
            ),
        ));
    }
}
