<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Kommunikation\Beitragsangaben;
use Illuminate\Support\Facades\DB;

/**
 * Wer noch eine Beitragsinformation braucht (Fachkonzept 7.4 Schritt 5, 11.3; 27.11.2026).
 *
 * Lastschriftzahler erfahren Betrag und Termin aus der Vorabankündigung (8.3). Wer selbst überweist, bekommt nach dem
 * Beitragslauf die Beitragsinformation mit Betrag, Vereinskonto und Verwendungszweck. Offen ist sie für jeden Schuldner
 * einer offenen Beitragsforderung zur Überweisung, der seit dem Entstehen dieser Forderung weder eine
 * Beitragsinformation noch eine Mahnung bekommen hat (eine im Ausgang verworfene Nachricht zählt nicht). Die Forderung
 * ist offen wie in Beitragsangaben: Betrag abzüglich Gutschriften und nicht aufgehobener Zahlungen; Rechnungen und
 * Rücklastschriftgebühren haben ihr eigenes Schreiben.
 *
 * Abgeleitet, nicht gespeichert: Sobald die Nachricht erzeugt oder die Forderung bezahlt ist, fällt der Schuldner
 * heraus. Gefragt wird nach dem Schuldner, nicht nach der Mitgliedschaft, damit auch ein abweichender Zahler ohne
 * eigene Mitgliedschaft sein Schreiben bekommt.
 */
final class Beitragsinformationen
{
    /**
     * Schuldner (Partner-IDs), die noch eine Beitragsinformation brauchen, aufsteigend
     *
     * @return list<int>
     */
    public function offen(): array
    {
        return array_values(array_map(fn (\stdClass $z): int => (int) $z->partner_id, DB::select(
            'select distinct f.schuldner_partner_id as partner_id from forderung f where '.self::bedingung().' order by 1')));
    }

    public function anzahl(): int
    {
        return (int) DB::scalar('select count(distinct f.schuldner_partner_id) from forderung f where '.self::bedingung());
    }

    /** Braucht dieser Partner noch eine Beitragsinformation? */
    public function brauchtNoch(int $partnerId): bool
    {
        return DB::table('forderung as f')->where('f.schuldner_partner_id', $partnerId)->whereRaw(self::bedingung())->exists();
    }

    /**
     * Bedingung über der Zeile `forderung f`: offene Beitragsforderung zur Überweisung, seit ihrem Entstehen ohne
     * Beitragsinformation oder Mahnung (Zweck Mahnungen::ZWECK)
     *
     * @return literal-string
     */
    private static function bedingung(): string
    {
        return Beitragsangaben::OFFEN_ZUR_UEBERWEISUNG."
            and not exists (select 1 from nachricht n left join nachricht_ausgang a on a.nachricht_id = n.id
                where n.partner_id = f.schuldner_partner_id and n.zweck in ('beitragsinformation', 'mahnung')
                  and n.erzeugt_am >= f.angelegt_am and a.entscheidung is distinct from 'verworfen')";
    }
}
