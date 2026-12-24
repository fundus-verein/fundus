<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Beitraege\Beitragseingaenge;
use App\Lastschrift\Ruecklastschriften;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Entgelt der Bank an einer Abbuchung als eigene Buchungszeile (Fachkonzept 8.4, Beispiel 1 in 10.4).
 *
 * Eine Rücklastschrift kommt als ein Umsatz: 27,13 € Rückbuchung, davon 25,00 € Beitrag und 2,13 € Entgelt.
 * Der Kontoauszug nennt das Entgelt (kontoumsatz.bankgebuehr), und bei einer Fundus-Lastschrift kennt Fundus
 * auch den eingezogenen Betrag. Daraus schlägt „Umsatz buchen“ zwei Zeilen vor (10.12.2026): den Betrag
 * ohne Entgelt mit der Kategorie der Beitragsart und das Entgelt mit der Kategorie aus dem Vereinsparameter
 * „kassenbuch.kategorie_bankgebuehr“ (Vorgabe „Bankgebühr; Bankgebühr Rücklastschrift“). Nur ein Vorschlag; die Kasse kann jede Zeile ändern (10.5).
 */
final class Bankgebuehren
{
    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Beitragseingaenge $beitraege,
    ) {}

    /**
     * Aufteilung einer Abbuchung in Betrag ohne Entgelt und Entgelt, beide negativ. Null bei Gutschriften,
     * ohne bekanntes Entgelt oder wenn das Entgelt nicht kleiner als die Abbuchung ist (dann bucht die Bank
     * es als eigenen Umsatz, und es gibt nichts aufzuteilen).
     *
     * @return array{betrag: string, gebuehr: string, kategorie: int|null, gebuehr_kategorie: int|null, ruecklastschrift: bool}|null
     */
    public function aufteilung(int $kontoumsatzId): ?array
    {
        // Die Ende-zu-Ende-Referenz einer Rückbuchung ist die der ursprünglichen Fundus-Lastschrift (FUNDUS-L{Lauf}-P{Position})
        $u = DB::selectOne(
            "select u.betrag::text as betrag, u.bankgebuehr::text as bankgebuehr, u.buchungstag::text as tag, u.rueckgabegrund,
                    p.betrag::text as eingezogen, p.forderung_id
               from kontoumsatz u
               left join lastschriftlauf_position p
                 on u.ende_zu_ende_referenz like 'FUNDUS-L%' and u.ende_zu_ende_referenz = 'FUNDUS-L' || p.lastschriftlauf_id || '-P' || p.id
              where u.id = ?",
            [$kontoumsatzId],
        );
        if ($u === null || ! str_starts_with((string) $u->betrag, '-')) {
            return null;
        }
        // Dieselbe Regel wie beim Erfassen der Rücklastschrift: das Entgelt laut Auszug, sonst die Differenz zum Einzug
        $gebuehr = $u->eingezogen === null ? ($u->bankgebuehr === null ? null : (string) $u->bankgebuehr) : Ruecklastschriften::gebuehr($u);
        if ($gebuehr === null || Betrag::cent($gebuehr) >= abs(Betrag::cent((string) $u->betrag))) {
            return null;
        }
        $tag = (string) $u->tag;

        return [
            'betrag' => Betrag::euro(Betrag::cent((string) $u->betrag) + Betrag::cent($gebuehr)),
            'gebuehr' => Betrag::euro(-Betrag::cent($gebuehr)),
            'kategorie' => $u->forderung_id === null ? null : $this->beitraege->kategorie((int) $u->forderung_id, $tag),
            'gebuehr_kategorie' => $this->kategorie($tag),
            // Rücklastschrift: eine Fundus-Lastschrift oder ein Rückgabegrund der Bank (auch bei Lastschriften aus dem Altsystem)
            'ruecklastschrift' => $u->forderung_id !== null || $u->rueckgabegrund !== null,
        ];
    }

    /**
     * Die Kategorie für Entgelte der Bank laut Vereinsparameter: die erste der Bezeichnungen (getrennt durch Semikolon),
     * die es am Tag gibt. Die Vorgabe nennt „Bankgebühr“ und die Kategorie aus dem Muster der Startwerte.
     */
    public function kategorie(string $tag): ?int
    {
        foreach (explode(';', (string) $this->parameter->wert('kassenbuch.kategorie_bankgebuehr', $tag)) as $name) {
            $id = trim($name) === '' ? null : DB::table('buchungskategorie_zustand')->where('bezeichnung', trim($name))
                ->whereRaw('gueltig @> ?::date', [$tag])->value('buchungskategorie_id');
            if ($id !== null) {
                return (int) $id;
            }
        }

        return null;
    }
}
