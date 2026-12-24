<?php

declare(strict_types=1);

namespace App\Adressen;

use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Stand des Adressverzeichnisses für die Verwaltung (Fachkonzept 18.7, E-55; 30.11.2026). Gezeigt in der Einrichtung (Mitglieder › Adressprüfung)
 * und über der Liste des Adressabgleichs.
 *
 * Laden und Anzeige laufen in verschiedenen Containern (Hintergrund, Anwendung). Darum steht der Ladelauf in der
 * Steuerzeile der Datenbank (adressverzeichnis.lauf_*), nicht im Prozess.
 */
final readonly class Adressverzeichnisstand
{
    /** Uhrzeit des nächtlichen Ladeversuchs (routes/console.php) */
    public const LADEZEIT = '04:10';

    /** Läuft ein Lauf länger, ist der Hintergrund wahrscheinlich mittendrin neu gestartet */
    private const LAUF_HOECHSTENS_STUNDEN = 6;

    public function __construct(private Vereinsparameter $parameter) {}

    /**
     * @return array{eingeschaltet: bool, eingerichtet: bool, quelle: ?string, geladen: bool, stand: ?string,
     *     geladen_am: ?string, strassen: int, hausnummern: int, laeuft: bool, haengt: bool, lauf_seit: ?string,
     *     lauf_zeilen: int, fehler: ?string, fehler_am: ?string, naechster_lauf: ?string, bereit: bool}
     */
    public function stand(?string $tag = null): array
    {
        $tag ??= now()->toDateString();
        $quelle = Adressverzeichnisladung::quelle();
        $z = DB::selectOne(
            'SELECT v.*, EXISTS (SELECT 1 FROM adressverzeichnis_strasse s WHERE s.bestand = v.aktiv) AS gefuellt
               FROM adressverzeichnis v WHERE v.id = 1'
        );
        $text = fn (string $spalte): ?string => is_scalar($z->{$spalte} ?? null) ? (string) $z->{$spalte} : null;
        $laufSeit = $text('lauf_seit');
        $geladenAm = $text('geladen_am');
        $geladen = $z !== null && $z->aktiv !== null && (bool) $z->gefuellt;
        $eingeschaltet = $this->parameter->wert('adresspruefung.aktiv', $tag) === true;

        return [
            'eingeschaltet' => $eingeschaltet,
            'eingerichtet' => $quelle !== null,
            'quelle' => $quelle === null ? null : Adressverzeichnisladung::ohneZugangsdaten($quelle),
            'geladen' => $geladen,
            'stand' => $text('stand'),
            'geladen_am' => $geladenAm,
            'strassen' => (int) ($z->strassen ?? 0),
            'hausnummern' => (int) ($z->hausnummern ?? 0),
            'laeuft' => $laufSeit !== null,
            'haengt' => $laufSeit !== null && Carbon::parse($laufSeit)->lt(now()->subHours(self::LAUF_HOECHSTENS_STUNDEN)),
            'lauf_seit' => $laufSeit,
            'lauf_zeilen' => (int) ($z->lauf_zeilen ?? 0),
            'fehler' => $text('lauf_fehler'),
            'fehler_am' => $text('lauf_fehler_am'),
            'naechster_lauf' => $quelle === null || ! $eingeschaltet ? null : $this->naechsterLauf($geladen ? $geladenAm : null),
            'bereit' => $eingeschaltet && $geladen,
        ];
    }

    /**
     * Soll der Zeitplan heute Nacht nachsehen, ob ein Ladelauf fällig ist? Nur mit Quelle und eingeschalteter
     * Adressprüfung: Eine neue Installation lädt die gut 2 GB erst, wenn der Verein die Prüfung will (4.12.2026).
     */
    public function ladenErwuenscht(?string $tag = null): bool
    {
        return Adressverzeichnisladung::quelle() !== null
            && $this->parameter->wert('adresspruefung.aktiv', $tag ?? now()->toDateString()) === true;
    }

    /** Kurz für eine Zeile: „Stand 29.11.2026, 1.660.442 Straßen, 20.189.311 Hausnummern“ oder was fehlt */
    public function kurz(?string $tag = null): string
    {
        $s = $this->stand($tag);
        $zahl = fn (int $n): string => number_format($n, 0, ',', '.');
        $teile = [];
        if ($s['geladen']) {
            $teile[] = 'Stand '.($s['stand'] !== null ? Carbon::parse($s['stand'])->format('d.m.Y') : 'unbekannt')
                .", {$zahl($s['strassen'])} Straßen, {$zahl($s['hausnummern'])} Hausnummern";
        } else {
            $teile[] = $s['eingerichtet'] ? 'noch nicht geladen' : 'nicht eingerichtet (ADRESSVERZEICHNIS_QUELLE leer)';
        }
        if ($s['laeuft']) {
            $teile[] = $s['haengt'] ? 'Ladelauf hängt seit '.self::zeit($s['lauf_seit']) : 'lädt gerade ('.$zahl($s['lauf_zeilen']).' Zeilen gelesen)';
        } elseif ($s['fehler'] !== null) {
            $teile[] = 'letzter Ladeversuch gescheitert';
        }

        return 'Adressverzeichnis: '.implode(' · ', $teile);
    }

    /** Wann der Hintergrund das nächste Mal lädt: beim ersten Mal heute Nacht, sonst einen Monat nach dem letzten Laden */
    private function naechsterLauf(?string $geladenAm): string
    {
        [$stunde, $minute] = array_map('intval', explode(':', self::LADEZEIT));
        $frueheste = $geladenAm === null ? now() : Carbon::parse($geladenAm)->addMonthNoOverflow();
        $lauf = $frueheste->copy()->setTime($stunde, $minute);
        if ($lauf->lt($frueheste)) {
            $lauf->addDay();
        }
        if ($lauf->lt(now())) {
            $lauf = now()->setTime($stunde, $minute);
            if ($lauf->lt(now())) {
                $lauf->addDay();
            }
        }

        return $lauf->toIso8601String();
    }

    public static function zeit(?string $iso): string
    {
        return $iso === null ? '–' : Carbon::parse($iso)->timezone((string) config('app.timezone'))->format('d.m.Y H:i');
    }
}
