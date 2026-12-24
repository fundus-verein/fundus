<?php

declare(strict_types=1);

namespace App\Partner;

use Illuminate\Support\Facades\DB;

/**
 * Lesen: alles über einen Partner, mit Verlauf (Fachkonzept 5.3, „Stichtagsabfrage“).
 *
 * Die Oberfläche zeigt je Merkmalsgruppe den Wert zum Stichtag und darunter den ganzen
 * Verlauf, auch künftige Zustände (geplanter Umzug).
 */
final class Partnerauskunft
{
    /** Der Anker oder null, wenn es den Partner nicht gibt. */
    public function partner(int $id): ?\stdClass
    {
        return DB::selectOne('select id, partnernummer, typ, angelegt_am from partner where id = ?', [$id]);
    }

    /**
     * Verlauf einer Merkmalsgruppe, die direkt am Partner hängt (Name, Personendaten).
     *
     * @return list<\stdClass> Zeilen mit allen Spalten plus ab, bis (bis = null: offen)
     */
    public function verlauf(Merkmalsgruppe $gruppe, int $schluessel): array
    {
        return array_values(DB::select(
            "select *, lower(gueltig)::text as ab, upper(gueltig)::text as bis
               from {$gruppe->tabelle()} where {$gruppe->schluesselspalte()} = ? order by lower(gueltig)",
            [$schluessel],
        ));
    }

    /**
     * Anschriften, E-Mail-Adressen oder Telefonnummern eines Partners, je Anker mit Verlauf.
     *
     * @return list<array{id: int, art: ?string, verlauf: list<\stdClass>}>
     */
    public function anker(Merkmalsgruppe $gruppe, int $partnerId): array
    {
        [$tabelle, $artSpalte] = match ($gruppe) {
            Merkmalsgruppe::Anschrift => ['anschrift', 'art'],
            Merkmalsgruppe::Email => ['email_adresse', 'null::text'],
            Merkmalsgruppe::Telefon => ['telefonnummer', 'null::text'],
            default => throw new \InvalidArgumentException("{$gruppe->bezeichnung()} hat keinen eigenen Anker."),
        };

        $ergebnis = [];
        foreach (DB::select("select id, {$artSpalte} as art from {$tabelle} where partner_id = ? order by id", [$partnerId]) as $a) {
            $ergebnis[] = ['id' => (int) $a->id, 'art' => $a->art, 'verlauf' => $this->verlauf($gruppe, (int) $a->id)];
        }

        return $ergebnis;
    }

    /**
     * Der Zustand, der am Stichtag gilt, aus einem Verlauf.
     *
     * @param  list<\stdClass>  $verlauf  wie von verlauf() geliefert (mit ab, bis)
     */
    public static function am(array $verlauf, string $stichtag): ?\stdClass
    {
        return array_find($verlauf, fn (mixed $z): bool => $z->ab <= $stichtag && ($z->bis === null || $stichtag < $z->bis));
    }
}
