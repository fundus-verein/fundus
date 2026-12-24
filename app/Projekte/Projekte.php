<?php

declare(strict_types=1);

namespace App\Projekte;

use App\Support\Gueltigkeit\AnkerMitZustand;
use App\Support\Gueltigkeit\Folgezustaende;
use Illuminate\Support\Facades\DB;

/**
 * Projekte als Auswertungsdimension (Fachkonzept 10.11). Einziger Weg, auf dem Projekte
 * geschrieben werden. Laufzeit = Gültigkeit: Ein Projekt beginnt mit seinem ersten Zustand und
 * endet mit „beenden“; dazwischen ändern sich Bezeichnung, Verantwortlich oder Beschluss ab einem Datum.
 */
final class Projekte extends AnkerMitZustand
{
    public function __construct(private readonly Projektnummer $nummer) {}

    protected function anker(): string
    {
        return 'projekt';
    }

    protected function zustandsspalten(): array
    {
        return ['bezeichnung', 'art', 'verantwortlich_id', 'beschluss_id'];
    }

    protected function bezeichnung(): string
    {
        return 'Projekt';
    }

    /**
     * @param  string|null  $bis  erster Tag nach dem Ende der Laufzeit (halboffen), null = offen
     * @return int die ID des Projekts
     */
    public function anlegen(string $bezeichnung, Projektart $art, string $ab, ?string $bis = null, ?int $verantwortlichId = null, ?int $beschlussId = null): int
    {
        if ($bis !== null && $bis <= $ab) {
            throw new \DomainException('Das Ende der Laufzeit liegt vor ihrem Beginn.');
        }

        return DB::transaction(function () use ($bezeichnung, $art, $ab, $bis, $verantwortlichId, $beschlussId): int {
            $id = $this->neu([], $ab, [
                'bezeichnung' => self::pflicht($bezeichnung),
                'art' => $art->value,
                'verantwortlich_id' => $verantwortlichId,
                'beschluss_id' => $beschlussId,
            ]);
            if ($bis !== null) {
                $this->beenden($id, $bis);
            }

            return $id;
        });
    }

    public function aendern(int $id, string $ab, string $bezeichnung, Projektart $art, ?int $verantwortlichId, ?int $beschlussId, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        $this->fortschreiben($id, $ab, [
            'bezeichnung' => self::pflicht($bezeichnung),
            'art' => $art->value,
            'verantwortlich_id' => $verantwortlichId,
            'beschluss_id' => $beschlussId,
        ], $folge, $kommentar);
    }

    /**
     * Laufzeit eines Projekts: erster Beginn und Ende (erster Tag danach, null = offen).
     *
     * @return array{0: string, 1: ?string}|null
     */
    public function laufzeit(int $id): ?array
    {
        $z = DB::selectOne(
            'select min(lower(gueltig))::text as ab,
                    case when bool_or(upper_inf(gueltig)) then null else max(upper(gueltig))::text end as bis
               from projekt_zustand where projekt_id = ?',
            [$id],
        );

        return $z === null || $z->ab === null ? null : [(string) $z->ab, $z->bis];
    }

    /**
     * Alle Projekte für die Auswahl beim Buchen. Projekte, deren Laufzeit den Tag nicht enthält,
     * bleiben wählbar, tragen aber den Hinweis „außerhalb der Laufzeit“ (I27: Warnung, kein Fehler).
     *
     * @return array<int, string> Projekt-ID => „P-007 Schulfest 2027“
     */
    public function auswahl(?string $tag = null): array
    {
        $tag ??= now()->toDateString();
        $zeilen = DB::select(
            'select p.id, p.projektnummer,
                    (select z.bezeichnung from projekt_zustand z where z.projekt_id = p.id
                      order by (z.gueltig @> ?::date) desc, lower(z.gueltig) desc limit 1) as bezeichnung,
                    exists (select 1 from projekt_zustand z where z.projekt_id = p.id and z.gueltig @> ?::date) as laeuft
               from projekt p
              order by p.projektnummer desc',
            [$tag, $tag],
        );
        $auswahl = [];
        foreach ($zeilen as $z) {
            $auswahl[(int) $z->id] = $this->nummer->anzeigen((int) $z->projektnummer, $tag).' '.$z->bezeichnung
                .($z->laeuft ? '' : ' (außerhalb der Laufzeit)');
        }

        return $auswahl;
    }

    /** I27: Liegt der Tag außerhalb der Laufzeit des Projekts? */
    public function ausserhalbDerLaufzeit(int $id, string $tag): bool
    {
        return $this->am($id, $tag) === null;
    }

    /**
     * Projektabrechnung (10.10, 10.11): Summen der Buchungszeilen je Kategorie und Sphäre.
     * Stornos heben ihre Buchung auf, weil sie die Zeilen mit Projekt und umgekehrtem Vorzeichen
     * übernehmen; eine Stornozeile zählt darum in die Spalte der stornierten Zeile (eine stornierte
     * Ausgabe mindert die Ausgaben, statt als Einnahme zu erscheinen). Offene (nicht festgeschriebene) Buchungen zählen mit und werden gesondert ausgewiesen.
     *
     * @return list<\stdClass> mit kategorie, sphaere, einnahmen, ausgaben, ergebnis, offen (Cent-genaue Dezimaltexte)
     */
    public function abrechnung(int $id): array
    {
        return array_values(DB::select(
            "select k.bezeichnung as kategorie, z.sphaere,
                    coalesce(sum(z.betrag) filter (where z.betrag * (case when b.storno_von is null then 1 else -1 end) > 0), 0)::text as einnahmen,
                    coalesce(sum(z.betrag) filter (where z.betrag * (case when b.storno_von is null then 1 else -1 end) < 0), 0)::text as ausgaben,
                    coalesce(sum(z.betrag), 0)::text as ergebnis,
                    coalesce(sum(z.betrag) filter (where b.status <> 'festgeschrieben'), 0)::text as offen
               from buchung_zeile z
               join buchung b on b.id = z.buchung_id
               join lateral (select bezeichnung from buchungskategorie_zustand
                              where buchungskategorie_id = z.buchungskategorie_id
                              order by (gueltig @> b.buchungsdatum) desc, lower(gueltig) desc limit 1) k on true
              where z.projekt_id = ?
              group by k.bezeichnung, z.sphaere
              order by z.sphaere, k.bezeichnung",
            [$id],
        ));
    }

    private static function pflicht(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            throw new \DomainException('Das Projekt braucht eine Bezeichnung.');
        }

        return $text;
    }
}
