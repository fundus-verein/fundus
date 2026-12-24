<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Kassenbuch\Betrag;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Support\Anzeige;
use Illuminate\Support\Facades\DB;

/**
 * Beitragseingang in einem Zug buchen und zuordnen (Fachkonzept 7.5, 10.7; 28.11.2026).
 *
 * Bisher erschien „Beitrag zuordnen“ erst nach dem Buchen. Passt ein offener Eingang eindeutig zu einer offenen
 * Forderung, schlägt der Dialog „Umsatz buchen“ die Zuordnung gleich mit vor, und die Kategorie der Beitragsart
 * ist vorbelegt. Gebucht und zugeordnet wird in einer Transaktion: Scheitert die Zuordnung, gibt es auch keine Buchung.
 *
 * Eindeutig heißt: Es gibt genau einen Vorschlag, oder der beste hat mehr Punkte als der zweite
 * (Zahlungseingaenge::vorschlaege, gewichtet nach Mitgliedsnummer, Rechnungsnummer, IBAN, Name und Betrag).
 * Zugeordnet wird höchstens, was an der Forderung offen ist; eine Überzahlung bleibt als Rest am Eingang.
 */
final class Beitragseingaenge
{
    public function __construct(
        private readonly Zahlungseingaenge $eingaenge,
        private readonly Buchungen $buchungen,
    ) {}

    /**
     * Der eindeutige Vorschlag für einen offenen Eingang, sonst null.
     *
     * @return array{forderung_id: int, text: string, offen: string, betrag: string, kategorie: int|null, ueberzahlt: bool}|null
     */
    public function vorschlag(int $kontoumsatzId): ?array
    {
        $u = DB::selectOne('select betrag::text as betrag, buchungstag::text as tag from kontoumsatz where id = ?', [$kontoumsatzId]);
        if ($u === null || Betrag::cent((string) $u->betrag) <= 0) {
            return null;
        }
        $vorschlaege = $this->eingaenge->vorschlaege($kontoumsatzId, 2);
        if ($vorschlaege === [] || (isset($vorschlaege[1]) && $vorschlaege[1]['punkte'] >= $vorschlaege[0]['punkte'])) {
            return null;
        }
        $v = $vorschlaege[0];
        $betrag = Betrag::cent((string) $u->betrag);

        return [
            'forderung_id' => $v['forderung_id'],
            'text' => $v['text'],
            'offen' => $v['offen'],
            'betrag' => Betrag::euro(min($betrag, Betrag::cent($v['offen']))),
            'kategorie' => $this->kategorie($v['forderung_id'], (string) $u->tag),
            'ueberzahlt' => $betrag > Betrag::cent($v['offen']),
        ];
    }

    /** Buchungskategorie der Beitragsart einer Forderung am Tag (Vorschlag der Beitragsart, 5.4), sonst null */
    public function kategorie(int $forderungId, string $tag): ?int
    {
        $id = DB::selectOne(
            'select z.buchungskategorie_id from forderung f
               join beitragsart_zustand z on z.beitragsart_id = f.beitragsart_id and z.gueltig @> ?::date
              where f.id = ?',
            [$tag, $forderungId],
        )?->buchungskategorie_id;

        return $id === null ? null : (int) $id;
    }

    /**
     * Den gebuchten Eingang der Forderung zuordnen (nach Buchungen::erfassen in derselben Transaktion).
     *
     * @return int die ID der Zahlung
     */
    public function zuordnen(int $userId, int $kontoumsatzId, int $forderungId): int
    {
        $rest = (string) DB::selectOne('select (betrag - kontoumsatz_vergeben(id))::text as rest from kontoumsatz where id = ?', [$kontoumsatzId])?->rest;
        $betrag = Betrag::euro(min(Betrag::cent($rest), Betrag::cent($this->eingaenge->offenerBetrag($forderungId))));
        if (Betrag::cent($betrag) <= 0) {
            throw new \DomainException('An dieser Forderung ist nichts mehr offen.');
        }

        return $this->eingaenge->zuordnen($userId, $kontoumsatzId, $forderungId, $betrag);
    }

    /**
     * Sammelaktion „Als Beitrag buchen“: Jeder Eingang mit eindeutigem Vorschlag wird mit der Kategorie seiner Beitragsart
     * gebucht und zugeordnet, jeder in eigener Transaktion. Übersprungen wird, was nicht eindeutig ist, eine Überzahlung
     * (darüber entscheidet die Kasse: Guthaben oder Spende, 7.10) und was keine Kategorie hat.
     *
     * @param  list<int>  $kontoumsatzIds
     * @return array{gebucht: list<int>, uebersprungen: array<int, string>} Kontoumsatz => Grund
     */
    public function alleBuchen(int $userId, array $kontoumsatzIds): array
    {
        $gebucht = [];
        $uebersprungen = [];
        foreach (array_values(array_unique($kontoumsatzIds)) as $id) {
            $u = DB::selectOne(
                'select u.betrag::text as betrag, u.buchungstag::text as tag, u.verwendungszweck, u.gegenpartei_name,
                        exists (select from buchung_kontoumsatz_gueltig b where b.kontoumsatz_id = u.id) as gebucht
                   from kontoumsatz u where u.id = ?',
                [$id],
            );
            $v = $u === null ? null : $this->vorschlag($id);
            $kategorie = $v['kategorie'] ?? null;
            if ($u === null || $v === null || $kategorie === null || $v['ueberzahlt'] || $u->gebucht === true) {
                $uebersprungen[$id] = match (true) {
                    $u === null => 'gibt es nicht',
                    $u->gebucht === true => 'schon gebucht',
                    Betrag::cent((string) $u->betrag) <= 0 => 'keine Einnahme',
                    $v === null => 'kein eindeutiger Vorschlag',
                    $v['ueberzahlt'] => 'mehr als offen ('.Anzeige::euro($v['offen']).'), bitte einzeln buchen',
                    default => 'Beitragsart ohne Buchungskategorie',
                };

                continue;
            }
            try {
                DB::transaction(function () use ($userId, $id, $u, $v, $kategorie): void {
                    $this->buchungen->erfassen(Buchungsart::EinnahmeAusgabe, (string) $u->tag,
                        mb_substr((string) ($u->verwendungszweck ?? $u->gegenpartei_name ?? 'Beitrag'), 0, 200), [$id],
                        $this->buchungen->vorschlag($kategorie, (string) $u->betrag, (string) $u->tag));
                    $this->zuordnen($userId, $id, $v['forderung_id']);
                });
                $gebucht[] = $id;
            } catch (\DomainException $e) {
                $uebersprungen[$id] = $e->getMessage();
            }
        }

        return ['gebucht' => $gebucht, 'uebersprungen' => $uebersprungen];
    }
}
