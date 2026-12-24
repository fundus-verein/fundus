<?php

declare(strict_types=1);

namespace App\Betrieb;

use Illuminate\Support\Facades\DB;

/**
 * Sicherungsläufe (Fachkonzept 18.2, docs/technik/sicherung.md): ./fundus sichern meldet jeden Lauf über
 * `php artisan fundus:sicherung-melden`, die Seite Verwaltung › Sicherung zeigt den Stand.
 *
 * Fundus selbst sichert nicht und löst auch keine Sicherung aus: Das Skript läuft auf dem Server außerhalb der
 * Container, und die Anwendung bekommt bewusst keinen Zugriff auf Docker oder den Server (19.11.2026,
 * Entscheidung). Hier steht nur, was das Skript berichtet hat.
 */
final class Sicherungslaeufe
{
    /**
     * Ab wann die letzte erfolgreiche Sicherung als überfällig gilt. Der Timer läuft jede Nacht
     * (scripts/sicherung/systemd); 36 Stunden lassen einen verspäteten Lauf zu, ein ausgefallener fällt am
     * nächsten Tag auf. Technischer Wert der Installation, kein Vereinsparameter: Er folgt dem Timer, nicht
     * einer Entscheidung des Vereins.
     */
    public const int UEBERFAELLIG_NACH_STUNDEN = 36;

    /**
     * @param  array{buendel?: ?string, groesse?: ?int, dokumente?: ?int, migrationen?: ?int, letzte_migration?: ?string, ausser_haus?: ?string, meldung?: ?string}  $angaben
     */
    public function melden(bool $erfolg, array $angaben): int
    {
        $text = fn (?string $wert): ?string => $wert === null || trim($wert) === '' ? null : mb_substr(trim($wert), 0, 2000);
        if (! $erfolg && $text($angaben['meldung'] ?? null) === null) {
            $angaben['meldung'] = 'ohne Meldung abgebrochen';
        }

        return (int) DB::table('sicherung_lauf')->insertGetId([
            // Uhr der Anwendung statt now() der Datenbank: Die meldet in einer langen Transaktion deren Beginn
            'zeitpunkt' => now(),
            'erfolg' => $erfolg,
            'buendel' => $text($angaben['buendel'] ?? null),
            'groesse' => $angaben['groesse'] ?? null,
            'dokumente' => $angaben['dokumente'] ?? null,
            'migrationen' => $angaben['migrationen'] ?? null,
            'letzte_migration' => $text($angaben['letzte_migration'] ?? null),
            'ausser_haus' => $text($angaben['ausser_haus'] ?? null),
            'meldung' => $text($angaben['meldung'] ?? null),
        ]);
    }

    /**
     * Der Stand für die Anzeige: letzte erfolgreiche Sicherung, ob sie überfällig ist, und ob ihr Migrationsstand
     * zu der laufenden Anwendung passt (nach einem Update ist die letzte Sicherung noch vom alten Stand).
     *
     * @return array{status: string, text: string, letzte: ?\stdClass, anwendung_migrationen: int, anwendung_letzte: ?string}
     */
    public function stand(): array
    {
        $letzte = DB::selectOne('select * from sicherung_lauf where erfolg order by zeitpunkt desc, id desc limit 1');
        $danachFehler = DB::table('sicherung_lauf')->where('erfolg', false)
            ->when($letzte !== null, fn ($query) => $query->where('zeitpunkt', '>', $letzte->zeitpunkt))->count();
        $dateien = self::migrationen();
        $anwendungLetzte = $dateien === [] ? null : end($dateien);

        [$status, $text] = match (true) {
            $letzte === null && $danachFehler > 0 => ['fehler', "Noch keine erfolgreiche Sicherung, {$danachFehler} fehlgeschlagene Läufe."],
            $letzte === null => ['fehlt', 'Noch keine Sicherung gemeldet. Ist die Sicherung eingerichtet (./fundus sichern einrichten)?'],
            $danachFehler > 0 => ['fehler', "Seit der letzten erfolgreichen Sicherung {$danachFehler} fehlgeschlagene Läufe."],
            now()->diffInHours($letzte->zeitpunkt, absolute: true) > self::UEBERFAELLIG_NACH_STUNDEN => ['ueberfaellig', 'Die letzte erfolgreiche Sicherung ist älter als '.self::UEBERFAELLIG_NACH_STUNDEN.' Stunden.'],
            $letzte->letzte_migration !== $anwendungLetzte => ['veraltet', 'Die letzte Sicherung hat einen anderen Migrationsstand als die laufende Anwendung (Update seitdem). Die nächste Sicherung gleicht das aus.'],
            default => ['ok', 'Die letzte Sicherung ist aktuell und passt zum Stand der Anwendung.'],
        };

        return ['status' => $status, 'text' => $text, 'letzte' => $letzte, 'anwendung_migrationen' => count($dateien), 'anwendung_letzte' => $anwendungLetzte];
    }

    /**
     * Die Migrationen, die diese Version der Anwendung mitbringt, in Reihenfolge. Die Tabelle `migrations` darf die
     * Anwendung nicht lesen (E-06); nach dem Start sind aber genau diese gelaufen (Dienst „migration“).
     *
     * @return list<string>
     */
    public static function migrationen(): array
    {
        $namen = array_map(fn (string $pfad): string => basename($pfad, '.php'), glob(database_path('migrations/*.php')) ?: []);
        sort($namen);

        return $namen;
    }
}
