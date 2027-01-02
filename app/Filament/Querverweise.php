<?php

declare(strict_types=1);

namespace App\Filament;

use App\Berichte\Tabelle;
use App\Filament\Seiten\BeitraegeUndLastschrift\Zahlungseingangsliste;
use App\Filament\Seiten\Kassenbuch\Belegliste;
use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Filament\Seiten\Vorstand\Beschlussliste;
use App\Models\Kontoumsatz;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Links zwischen den Listen: vom Kontoumsatz zur Buchung, von der Buchung zum Beleg, vom Dokument
 * zum Partner und so weiter. Jede Methode gibt null zurück, wenn die angemeldete Person die
 * Zielseite nicht öffnen darf; dann steht dort nur der Text ohne Link.
 *
 * Ziel ist entweder das Fenster „Ansehen“ der Zielliste (`tableAction`) oder die Zielliste mit
 * einem Filter auf genau diesen Eintrag (`tableFilters`, siehe nurEintrag()).
 */
final class Querverweise
{
    public static function partner(?int $partnerId): ?string
    {
        return $partnerId !== null && PartnerAnsicht::canAccess() ? PartnerAnsicht::getUrl(['partner' => $partnerId]) : null;
    }

    public static function buchung(?int $buchungId): ?string
    {
        return $buchungId !== null && Buchungsliste::canAccess()
            ? Buchungsliste::getUrl(['tableAction' => 'ansehen', 'tableActionRecord' => $buchungId]) : null;
    }

    /** Alle Buchungen, denen der Beleg zugeordnet ist (das können mehrere sein, z. B. ein Kontoauszug) */
    public static function buchungenZumBeleg(int $belegId): ?string
    {
        return Buchungsliste::canAccess() ? Buchungsliste::getUrl(self::eintrag('beleg', $belegId)) : null;
    }

    /**
     * Vom gebuchten Kontoumsatz zur Zuordnung an eine Beitragsforderung (Beiträge & Lastschrift ›
     * Zahlungseingänge): der Dialog „Zuordnen“ öffnet sich gleich. Die Liste zeigt ab dem Buchungstag
     * alle Eingänge, damit auch einer ohne Vorschlag darin steht.
     */
    public static function zahlungszuordnung(int $umsatzId, string $buchungstag): ?string
    {
        return Zahlungseingangsliste::canAccess()
            ? Zahlungseingangsliste::getUrl(['alle' => 1, 'von' => $buchungstag, 'bis' => $buchungstag,
                'tableAction' => 'zuordnen', 'tableActionRecord' => $umsatzId]) : null;
    }

    /**
     * Nach „Korrigieren“ einer Buchung (10.5): die wieder offenen Umsätze zum Neubuchen. Bei einem Umsatz öffnet
     * sich gleich der Dialog „Umsatz buchen“, bei mehreren (z. B. Geldtransfer) zeigt die Liste genau diese.
     *
     * @param  list<int>  $umsatzIds
     */
    public static function neuBuchen(array $umsatzIds): ?string
    {
        if (! Kontoumsatzliste::canAccess() || $umsatzIds === []) {
            return null;
        }
        $filter = ['tableFilters' => ['umsaetze' => ['nrn' => implode(',', $umsatzIds)]]];

        return Kontoumsatzliste::getUrl(count($umsatzIds) === 1
            ? [...$filter, 'tableAction' => 'buchen', 'tableActionRecord' => $umsatzIds[0]] : $filter);
    }

    /**
     * Prüfpfad rückwärts (Fachkonzept 10.14): die Buchungen hinter einer Zelle eines Berichts, also das Kassenbuch gefiltert
     * auf das Geschäftsjahr und den Filter „Buchungszeilen“ (Sphären, Einnahme/Ausgabe, Kategorien). Über der Liste steht
     * dann die Summe der passenden Zeilen; sie ist dieselbe wie im Bericht.
     *
     * @param  list<string>  $sphaeren
     * @param  list<int>  $kategorien
     * @param  list<int>  $projekte  0 = ohne Projekt
     */
    public static function buchungszeilen(?int $jahrId, array $sphaeren = [], ?string $seite = null, array $kategorien = [],
        array $projekte = [], ?string $von = null, ?string $bis = null): ?string
    {
        if (! Buchungsliste::canAccess()) {
            return null;
        }
        $filter = ['zeilen' => array_filter(['sphaeren' => $sphaeren, 'seite' => $seite, 'kategorien' => $kategorien,
            'projekte' => $projekte, 'von' => $von, 'bis' => $bis],
            fn (mixed $wert): bool => $wert !== null && $wert !== [])];
        if ($jahrId !== null) {
            $filter['geschaeftsjahr_id'] = ['value' => $jahrId];
        }

        return Buchungsliste::getUrl(['tableFilters' => $filter]);
    }

    /**
     * Link einer Berichtszelle ({@see Tabelle::$verweise}): auf Buchungszeilen, Kontoumsätze, eine Buchung oder eine
     * gefilterte Liste ({@see Listenverweis}).
     * Null, wenn die Person die Zielseite nicht öffnen darf; dann bleibt die Zahl ohne Link.
     *
     * @param  array<string, mixed>  $verweis
     */
    public static function ausBericht(array $verweis): ?string
    {
        if (is_array($b = $verweis['buchungen'] ?? null)) {
            return self::buchungszeilen(isset($b['jahr']) ? (int) $b['jahr'] : null, array_values((array) ($b['sphaeren'] ?? [])),
                isset($b['seite']) ? (string) $b['seite'] : null, array_map(intval(...), array_values((array) ($b['kategorien'] ?? []))),
                array_map(intval(...), array_values((array) ($b['projekte'] ?? []))),
                isset($b['von']) ? (string) $b['von'] : null, isset($b['bis']) ? (string) $b['bis'] : null);
        }
        if (is_array($u = $verweis['umsaetze'] ?? null)) {
            return self::umsaetzeZumAuszug((int) $u['geldkonto'], (string) $u['von'], (string) $u['bis']);
        }
        if (is_numeric($id = $verweis['buchung'] ?? null)) {
            return self::buchung((int) $id);
        }
        // Gefilterte Liste (Statistik, 6.12.2026)
        if (is_array($l = $verweis['liste'] ?? null)) {
            return Listenverweis::ausDaten($l)?->url();
        }

        return null;
    }

    /** Ein Beschluss, gleich im Ansehen-Fenster der Beschlussliste (Verknüpfungen V8/V9, 6.12.2026) */
    public static function beschluss(int $beschlussId): ?string
    {
        return Beschlussliste::canAccess()
            ? Beschlussliste::getUrl(['tableAction' => 'ansehen', 'tableActionRecord' => $beschlussId]) : null;
    }

    public static function kontoumsatz(int $umsatzId): ?string
    {
        return Kontoumsatzliste::canAccess() ? Kontoumsatzliste::getUrl(self::eintrag('nr', $umsatzId)) : null;
    }

    /**
     * Die Umsätze eines Kontoauszugs: Kontoumsatzliste, gefiltert auf das Konto und die Tage des Auszugs (23.11.2026).
     * Über Konto und Datum statt über den Auszug, damit auch von Hand erfasste Umsätze dieser Tage daneben stehen.
     */
    public static function umsaetzeZumAuszug(int $geldkontoId, string $von, string $bis): ?string
    {
        return Kontoumsatzliste::canAccess() ? Kontoumsatzliste::getUrl(['tableFilters' => [
            'geldkonto_id' => ['value' => $geldkontoId],
            'zeitraum' => ['von' => $von, 'bis' => $bis],
        ]]) : null;
    }

    /**
     * Vom Kontoumsatz oder der Buchung zurück zur Datei der Bank: das Fenster „Ansehen“ des Dokuments „Kontoauszug“,
     * aus dem der Umsatz eingelesen wurde. Liegt der Umsatz im Zeitraum eines PDF-Auszugs, führt der Weg dorthin: Das ist
     * das Papier der Bank, und es zeigt dieselben Umsätze (10.7). Null, wenn es beides nicht gibt.
     */
    public static function auszugZumUmsatz(int $umsatzId): ?string
    {
        $umsatz = Kontoumsatz::liste()->whereKey($umsatzId)->first();
        $dokumentId = $umsatz->pdf_dokument_id ?? $umsatz?->auszug_dokument_id;

        return $dokumentId !== null ? self::dokument($dokumentId) : null;
    }

    public static function beleg(int $belegId): ?string
    {
        return Belegliste::canAccess() ? Belegliste::getUrl(self::eintrag('nr', $belegId)) : null;
    }

    /** Belegliste mit gleich geöffnetem Fenster „Bezahlen“ (GiroCode, 10.6.2) */
    public static function belegBezahlen(int $belegId): ?string
    {
        return Belegliste::canAccess()
            ? Belegliste::getUrl([...self::eintrag('nr', $belegId), 'tableAction' => 'bezahlen', 'tableActionRecord' => $belegId]) : null;
    }

    public static function dokument(int $dokumentId): ?string
    {
        return Dokumentliste::canAccess()
            ? Dokumentliste::getUrl(['tableAction' => 'ansehen', 'tableActionRecord' => $dokumentId]) : null;
    }

    /**
     * Filter „nur dieser Eintrag“ für eine Liste. Er hat ein Zahlenfeld, damit er in der Adresse
     * steht und sich im Filtermenü wieder leeren lässt; die Anzeige oben sagt, was gefiltert ist.
     *
     * @param  string  $spalte  z. B. 'kontoumsatz.id'
     * @param  \Closure(int): string  $anzeige  Text für den Hinweis über der Tabelle
     * @param  (\Closure(Builder<covariant \Illuminate\Database\Eloquent\Model>, int): Builder<covariant \Illuminate\Database\Eloquent\Model>)|null  $abfrage  statt „Spalte = Nr.“
     */
    public static function nurEintrag(string $name, string $label, string $spalte, \Closure $anzeige, ?\Closure $abfrage = null): Filter
    {
        return Filter::make($name)
            ->schema([TextInput::make('nr')->label($label)->integer()])
            ->query(function (Builder $query, array $data) use ($spalte, $abfrage): Builder {
                $nr = $data['nr'] ?? null;
                if (! is_numeric($nr)) {
                    return $query;
                }

                return $abfrage !== null ? $abfrage($query, (int) $nr) : $query->where($spalte, (int) $nr);
            })
            ->indicateUsing(fn (array $data): ?string => is_numeric($data['nr'] ?? null) ? $anzeige((int) $data['nr']) : null);
    }

    /**
     * Eine Liste gefiltert auf einen Partner (?partner=…, Tabelle\NachPartner): seine Spenden, Mahnungen, Zahlungseingänge,
     * Buchungen, Post … Null, wenn die Person die Liste nicht öffnen darf.
     *
     * @param  class-string<Page>  $seite
     * @param  array<string, mixed>  $weitere
     */
    public static function nurPartner(string $seite, int $partnerId, array $weitere = []): ?string
    {
        return $seite::canAccess() ? $seite::getUrl(['partner' => $partnerId, ...$weitere]) : null;
    }

    /** @return array{tableFilters: array<string, array{nr: int}>} */
    private static function eintrag(string $filter, int $nr): array
    {
        return ['tableFilters' => [$filter => ['nr' => $nr]]];
    }
}
