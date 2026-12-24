<?php

declare(strict_types=1);

namespace App\Zugang;

use App\Berichte\Pruefzeitraum;
use Illuminate\Support\Facades\DB;

/**
 * Wer darf was an welchem Tag? (Fachkonzept 4.2)
 *
 * Die Rechte einer Person sind die Summe ihrer Rollen an diesem Tag. Beides hängt an der Zeit:
 * die Rollenzuweisung (gewählt bis …) und die Rechtematrix (gilt ab …). Nur aktive, also
 * freigegebene Zuweisungen zählen; ein offener Antrag gibt noch kein Recht.
 *
 * Das Ergebnis wird je Anfrage gemerkt (scoped im Container), weil die Oberfläche oft fragt.
 */
final class Berechtigungen
{
    /** @var array<string, list<string>> */
    private array $rollen = [];

    /** @var array<string, list<Recht>> */
    private array $rechte = [];

    /**
     * Schlüssel der Rollen am Stichtag. Text statt App\Zugang\Rolle, weil der Verein eigene Rollen anlegen kann
     * (Fachkonzept 4.3); die festen Rollen vergleicht man mit Rolle::X->value.
     *
     * @return list<string>
     */
    public function rollenAm(int $userId, string $datum): array
    {
        return $this->rollen["{$userId}@{$datum}"] ??= array_values(array_map(
            fn (\stdClass $z): string => (string) $z->rolle,
            DB::select(
                "select distinct z.rolle, r.reihenfolge
                   from rolle_zuweisung z join rolle r on r.schluessel = z.rolle
                  where z.user_id = ? and z.status = 'aktiv' and z.gueltig @> ?::date
                  order by r.reihenfolge",
                [$userId, $datum],
            ),
        ));
    }

    /** @return list<Recht> */
    public function rechteAm(int $userId, string $datum): array
    {
        return $this->rechte["{$userId}@{$datum}"] ??= array_values(array_map(
            fn (\stdClass $z): Recht => Recht::from($z->recht),
            DB::select(
                "select distinct rr.recht, re.reihenfolge
                   from rolle_zuweisung z
                   join rolle_recht rr on rr.rolle = z.rolle and rr.gueltig @> ?::date
                   join recht re on re.schluessel = rr.recht
                  where z.user_id = ? and z.status = 'aktiv' and z.gueltig @> ?::date
                  order by re.reihenfolge",
                [$datum, $userId, $datum],
            ),
        ));
    }

    public function darf(int $userId, Recht $recht, string $datum): bool
    {
        return in_array($recht, $this->rechteAm($userId, $datum), true);
    }

    /**
     * Hat die Person an dem Tag irgendeine Verwaltungsrolle? Dann darf sie in die Verwaltung,
     * und dann ist der zweite Faktor Pflicht (17.5, I42). Jede vergebene Rolle ist eine Verwaltungsrolle.
     */
    public function istVerwaltungskonto(int $userId, string $datum): bool
    {
        return $this->rollenAm($userId, $datum) !== [];
    }

    /** Nach einer Änderung an Rollen in derselben Anfrage neu lesen. */
    public function vergessen(): void
    {
        $this->rollen = [];
        $this->rechte = [];
        // Die Prüfungszeiträume der Berichte hängen an denselben Rollenzuweisungen
        app(Pruefzeitraum::class)->vergessen();
    }
}
