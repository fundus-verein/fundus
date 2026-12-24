<?php

declare(strict_types=1);

namespace App\Filament;

use Filament\Pages\Page;

/**
 * Link auf eine Liste mit gesetzten Filtern (6.12.2026; generischer Baustein statt eines Links je Stelle).
 *
 * Ein Verweis ist nur Daten (Seite, Filter, Stichtag, Spaltenfilter, weitere Adressteile) und lässt sich darum in
 * einer Berichtstabelle ablegen ({@see \App\Berichte\Tabelle::$verweise}, Schlüssel „liste“) und erst beim Anzeigen
 * in eine Adresse verwandeln. Die Adresse gibt es nur, wenn die angemeldete Person die Zielliste öffnen darf
 * ({@see self::url()}); sonst bleibt die Zahl ohne Link.
 *
 *     Listenverweis::auf(Mitgliederliste::class)->stichtag('2026-12-31')->filter('status', ['values' => ['ruhend']])
 *
 * Filter, die eine Liste von sich aus vorbelegt (z. B. „kommend“ in den Veranstaltungen), setzt ein Link mit
 * {@see self::ohne()} ausdrücklich leer: Sobald die Adresse Filter nennt, gelten nur diese.
 */
final class Listenverweis
{
    /** @var array<string, array<string, mixed>> */
    private array $filter = [];

    /** @var array<string, array<string, mixed>> Spaltenfilter im Kopf der Tabelle (Adresse „spalten“) */
    private array $spalten = [];

    /** @var array<string, scalar> weitere Adressteile der Seite (#[Url]-Eigenschaften, z. B. „ansicht“) */
    private array $parameter = [];

    /** @param class-string<Page> $seite */
    private function __construct(private readonly string $seite) {}

    /** @param class-string<Page> $seite */
    public static function auf(string $seite): self
    {
        return new self($seite);
    }

    /** Stichtag der Liste (HatStichtag) */
    public function stichtag(string $tag): self
    {
        return $this->parameter('stichtag', $tag);
    }

    /**
     * Zustand eines Tabellenfilters, wie Filament ihn führt: SelectFilter `['value' => …]`, mehrfach `['values' => […]]`,
     * eigene Filter mit ihren Feldern, z. B. `['von' => …, 'bis' => …]` ({@see Tabelle\Filterbausteine}).
     *
     * @param  array<string, mixed>  $zustand
     */
    public function filter(string $name, array $zustand): self
    {
        $this->filter[$name] = $zustand;

        return $this;
    }

    /**
     * Mehrere Filter auf einmal, z. B. aus Mitgliederfilter::zuTabellenfiltern().
     *
     * @param  array<string, array<string, mixed>>  $filter
     */
    public function filterAlle(array $filter): self
    {
        foreach ($filter as $name => $zustand) {
            $this->filter($name, $zustand);
        }

        return $this;
    }

    /** Ein SelectFilter mit einem Wert */
    public function wert(string $name, string|int $wert): self
    {
        return $this->filter($name, ['value' => (string) $wert]);
    }

    /**
     * Ein SelectFilter mit Mehrfachauswahl
     *
     * @param  list<string|int>  $werte
     */
    public function werte(string $name, array $werte): self
    {
        return $this->filter($name, ['values' => array_map('strval', $werte)]);
    }

    /**
     * Vorbelegten Filter der Liste aufheben (z. B. „offen“, „kommend“). Leerer Text statt null: null fiele beim Bauen
     * der Adresse weg, und die Liste setzte ihre Vorgabe wieder.
     */
    public function ohne(string $name): self
    {
        return $this->filter($name, ['value' => '']);
    }

    /**
     * Spaltenfilter im Kopf einer Tabelle (Spaltenfiltern): Häkchen auf Werte
     *
     * @param  array<string>  $werte
     */
    public function spalteWerte(string $spalte, array $werte): self
    {
        $this->spalten[$spalte] = ['art' => 'werte', 'werte' => array_values($werte)];

        return $this;
    }

    /** Spaltenfilter im Kopf einer Tabelle: Jahre einer Datumsspalte */
    public function spalteJahre(string $spalte, int $ab, ?int $bis = null): self
    {
        $this->spalten[$spalte] = ['art' => 'jahre', 'ab' => $ab, 'bis' => $bis ?? $ab];

        return $this;
    }

    /** Weitere Adressteile, die die Seite selbst liest (#[Url]) */
    public function parameter(string $name, string|int|bool $wert): self
    {
        $this->parameter[$name] = $wert;

        return $this;
    }

    /** Adresse der Liste mit diesen Filtern; null, wenn die Person die Liste nicht öffnen darf. */
    public function url(): ?string
    {
        if (! is_subclass_of($this->seite, Page::class) || ! $this->seite::canAccess()) {
            return null;
        }

        return $this->seite::getUrl([
            ...$this->parameter,
            ...($this->filter === [] ? [] : ['tableFilters' => $this->filter]),
            ...($this->spalten === [] ? [] : ['spalten' => $this->spalten]),
        ]);
    }

    /**
     * Als Daten für Tabelle::$verweise (Berichte werden auch ins PDF und nach XLSX geschrieben, dort ohne Link).
     *
     * @return array{seite: class-string<Page>, filter: array<string, array<string, mixed>>, spalten: array<string, array<string, mixed>>, parameter: array<string, scalar>}
     */
    public function alsDaten(): array
    {
        return ['seite' => $this->seite, 'filter' => $this->filter, 'spalten' => $this->spalten, 'parameter' => $this->parameter];
    }

    /** @param array<string, mixed> $daten aus alsDaten() */
    public static function ausDaten(array $daten): ?self
    {
        $seite = $daten['seite'] ?? null;
        if (! is_string($seite) || ! is_subclass_of($seite, Page::class)) {
            return null;
        }
        $verweis = new self($seite);
        $verweis->filter = is_array($daten['filter'] ?? null) ? $daten['filter'] : [];
        $verweis->spalten = is_array($daten['spalten'] ?? null) ? $daten['spalten'] : [];
        $verweis->parameter = is_array($daten['parameter'] ?? null) ? $daten['parameter'] : [];

        return $verweis;
    }
}
