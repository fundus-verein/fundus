<?php

declare(strict_types=1);

namespace App\Support\Gueltigkeit;

use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\KommentarFehlt;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;

/**
 * Fachkonzept 3.8 Regel 3: Eine Änderung, die mehr als die Schwelle (Vereinsparameter
 * aenderung.rueckwirkung_begruendung_ab_tagen, Vorgabe 30 Tage) in die Vergangenheit reicht,
 * braucht einen Kommentar.
 *
 * Bis 20.11.2026 prüfte das nur Vereinsparameter::pruefen; alle übrigen Zeitreihen ließen eine Rückwirkung
 * um ein Jahr ohne Begründung zu. Jetzt prüft Zeitreihe es bei jedem Fortschreiben, Beenden und Verschieben
 * selbst, und die Oberfläche fragt die Begründung schon im Dialog ab (Zeitreihenaktionen).
 *
 * Nicht geprüft wird, was keine Änderung an etwas Bestehendem ist oder aus einer Quelle kommt, die selbst
 * belegt ist: Ersterfassung, Import, Nacherfassung, Softwareupdate, System, Portal. Korrekturen haben ohnehin
 * Pflicht. Ein Bezug (Beschluss, Brief) zählt als Begründung.
 */
final class Rueckwirkung
{
    public const string SCHWELLE = 'aenderung.rueckwirkung_begruendung_ab_tagen';

    /** Nur für erfundene Vorgeschichten (Demo-Daten), siehe ohnePruefung() */
    private static bool $aus = false;

    /**
     * Einen Schritt ohne diese Prüfung ausführen. Nur für den DemoDatenSeeder: Er erzählt eine erfundene Vorgeschichte
     * mit Umzug, Kontowechsel und Kündigung, die naturgemäß weit zurückreicht. Fachlicher Code nutzt das nie.
     *
     * @template T
     *
     * @param  callable(): T  $schritt
     * @return T
     */
    public static function ohnePruefung(callable $schritt): mixed
    {
        self::$aus = true;
        try {
            return $schritt();
        } finally {
            self::$aus = false;
        }
    }

    /** Verlangt eine Änderung ab diesem Tag eine Begründung? Für Dialoge, die das Feld live zur Pflicht machen. */
    public static function begruendungNoetig(?string $ab, ?string $heute = null): bool
    {
        if ($ab === null || $ab === '' || strtotime($ab) === false) {
            return false;
        }
        $heute ??= CarbonImmutable::today()->toDateString();

        return self::tageZurueck($ab, $heute) > self::schwelle($heute);
    }

    /** @throws KommentarFehlt */
    public static function pruefen(string $ab, ?string $kommentar, string $was, ?string $heute = null): void
    {
        $heute ??= CarbonImmutable::today()->toDateString();
        if (($kommentar === null || trim($kommentar) === '') && self::begruendungNoetig($ab, $heute)) {
            throw new KommentarFehlt(sprintf(
                '%s: Die Änderung wirkt %d Tage zurück (ab %s) und braucht deshalb eine Begründung.',
                $was, self::tageZurueck($ab, $heute), Anzeige::datum($ab),
            ));
        }
    }

    /**
     * Prüfung aus dem laufenden Vorgang: Art, Quelle und Kommentar stehen im Protokoll-Kontext der Transaktion.
     *
     * @throws KommentarFehlt
     */
    public static function imVorgangPruefen(string $ab, string $was): void
    {
        if (self::$aus) {
            return;
        }
        $vorgang = Kontext::aktuell();
        // Nur Änderungen aus der Verwaltung: Im Portal gibt es kein Kommentarfeld, und Portal-Änderungen gelten ab heute
        // oder kommen als Antrag, den die Verwaltung umsetzt
        if (! in_array($vorgang['aenderungsart'], [Aenderungsart::Fortschreibung, Aenderungsart::Beendigung], true)
            || $vorgang['quelle'] !== Quelle::Verwaltung) {
            return;
        }
        // Ein Bezug (Beschluss, eingegangener Brief) belegt die Rückwirkung ebenso wie ein Kommentar
        self::pruefen($ab, $vorgang['kommentar'] ?? $vorgang['bezug'], $was);
    }

    public static function schwelle(string $heute): int
    {
        return (int) app(Vereinsparameter::class)->wert(self::SCHWELLE, $heute);
    }

    private static function tageZurueck(string $ab, string $heute): int
    {
        return (int) CarbonImmutable::parse($ab)->diffInDays(CarbonImmutable::parse($heute), false);
    }
}
