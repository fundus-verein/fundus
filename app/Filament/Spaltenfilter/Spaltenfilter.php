<?php

declare(strict_types=1);

namespace App\Filament\Spaltenfilter;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Filter im Spaltenkopf wie in Excel (Trichter mit Auswahlliste, 20.11.2026). Ein Spaltenfilter
 * ist keine eigene Filterlogik, sondern nur eine zweite Oberfläche für einen Filament-Filter der Tabelle:
 * Er schreibt in denselben Zustand (`tableFilters`). Dadurch gelten Adresse, Chips „Aktive Filter“,
 * Filterfeld und gespeicherte Filter unverändert weiter.
 *
 * Drei Arten mit Filament-Filter (die Seite nennt ihn in spaltenfilter()):
 *   werte  Häkchenliste der vorhandenen Werte mit Anzahl; Filterzustand `values` (SelectFilter, mehrfach)
 *   text   Suchfeld „enthält“ mit Vorschau der passenden Werte; Filterzustand `text` (oder textFeld()), dazu optional „(leer)“
 *          über einen zweiten Mehrfach-Filter (z. B. „ohne“ mit dem Wert „email“)
 *   jahre  Jahr von–bis mit Anzahl je Jahr; Filterzustand `ab` und `bis`
 *
 * Dazu „automatisch“ (Spaltenauswahl) für alle anderen Tabellen: ohne Filament-Filter, die Art ergibt
 * sich aus dem Inhalt der Spalte.
 *
 * Werte und Anzahlen kommen aus der gefilterten Tabelle ohne den eigenen Filter, wie bei Excel:
 * Man sieht, was die anderen Filter übrig lassen.
 */
final class Spaltenfilter
{
    public const string WERTE = 'werte';

    public const string TEXT = 'text';

    public const string JAHRE = 'jahre';

    /** Ohne Filament-Filter: Art je nach Inhalt der Spalte, Zustand in Spaltenfiltern::$spaltenauswahl (Spaltenauswahl) */
    public const string AUTOMATISCH = 'automatisch';

    /**
     * @param  (Closure(Builder<Model>): array<int|string, array{0: string, 1: int}>)|null  $werte
     * @param  (Closure(string): string)|null  $beschriftung
     */
    private function __construct(
        public readonly string $art,
        public readonly string $filter,
        public readonly ?string $spalte = null,
        private readonly ?Closure $werte = null,
        private readonly ?Closure $beschriftung = null,
        /** @var literal-string|null */
        public readonly ?string $jahrAusdruck = null,
        public readonly ?string $leerFilter = null,
        public readonly ?string $leerWert = null,
        public readonly string $feld = 'text',
    ) {}

    /**
     * Häkchenliste. Ohne eigene Werte-Funktion werden die Werte der Ergebnisspalte `$spalte` gezählt und
     * mit `$beschriftung` lesbar gemacht.
     *
     * @param  (Closure(Builder<Model>): array<int|string, array{0: string, 1: int}>)|null  $werte  Wert => [Text, Anzahl]
     * @param  (Closure(string): string)|null  $beschriftung
     */
    public static function werte(string $filter, ?string $spalte = null, ?Closure $werte = null, ?Closure $beschriftung = null): self
    {
        return new self(self::WERTE, $filter, $spalte, $werte, $beschriftung);
    }

    /** Suchfeld „enthält“; die Vorschau zählt die Werte der Ergebnisspalte `$spalte`. */
    public static function text(string $filter, string $spalte): self
    {
        return new self(self::TEXT, $filter, $spalte);
    }

    /**
     * Jahr von–bis; `$jahrAusdruck` ist SQL über der Ergebnisspalte, z. B. `extract(year from t.eintritt::date)`.
     * Nur feste Ausdrücke aus dem Code (literal-string), nie Eingaben.
     *
     * @param  literal-string  $jahrAusdruck
     */
    public static function jahre(string $filter, string $jahrAusdruck): self
    {
        return new self(self::JAHRE, $filter, jahrAusdruck: $jahrAusdruck);
    }

    /** Automatischer Filter nach dem Inhalt der Spalte (Spaltenauswahl); für Tabellen ohne eigene Filter. */
    public static function automatisch(string $spalte): self
    {
        return new self(self::AUTOMATISCH, '', $spalte);
    }

    /** „(leer)“ anbieten: setzt `$wert` im Mehrfach-Filter `$filter` (z. B. „ohne“ → „email“). */
    public function leer(string $filter, string $wert): self
    {
        return new self($this->art, $this->filter, $this->spalte, $this->werte, $this->beschriftung, $this->jahrAusdruck, $filter, $wert, $this->feld);
    }

    /** Name des Textfelds im Filterzustand, wenn er nicht „text“ heißt (z. B. ältere Filter). */
    public function textFeld(string $feld): self
    {
        return new self($this->art, $this->filter, $this->spalte, $this->werte, $this->beschriftung, $this->jahrAusdruck, $this->leerFilter, $this->leerWert, $feld);
    }

    public function hatEigeneWerte(): bool
    {
        return $this->werte !== null;
    }

    /**
     * @param  Builder<Model>  $abfrage
     * @return array<int|string, array{0: string, 1: int}>
     */
    public function eigeneWerte(Builder $abfrage): array
    {
        return $this->werte === null ? [] : ($this->werte)($abfrage);
    }

    public function beschriften(string $wert): string
    {
        return $this->beschriftung === null ? $wert : ($this->beschriftung)($wert);
    }
}
