<?php

declare(strict_types=1);

namespace App\Lastschrift;

use App\Kassenbuch\Betrag;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Lastschriftlauf, Schritt 7 (Fachkonzept 8.3, 7.5, I47): Sammelgutschrift zuordnen.
 *
 * Die Bank schreibt den eingereichten Lauf als Sammelgutschrift gut, je Sammelauftrag (Erst- und
 * Folgelastschrift) oder als eine Summe. Erst wenn dieser Kontoumsatz im Kassenbuch gebucht ist,
 * ordnet die Kasse ihn dem Lauf zu. Dann entsteht je eingezogener Position eine Zahlung, und der
 * Lauf ist „gutgeschrieben“: die Forderungen gelten als bezahlt.
 *
 * Die Gutschrift darf einen Sammelauftrag übersteigen: Wer im Banking einen Einzug von Hand
 * ergänzt (4.12.2026: 82 statt 81 Erstlastschriften, 50 € mehr), bekommt ihn in dieselbe
 * Sammelbuchung. Der Mehrbetrag bleibt als Rest am Umsatz und wird wie jeder andere Eingang einer
 * Forderung zugeordnet oder anders gebucht. Weniger als der Sammelauftrag geht nicht: Dann hat die
 * Bank Rückläufer verrechnet, und erst sind die Rücklastschriften zu klären (8.4).
 */
final class Sammelgutschriften
{
    /** Wie viele Tage nach der Einreichung eine Gutschrift als Vorschlag gilt. */
    private const int VORSCHLAG_TAGE = 30;

    /**
     * Gebuchte, noch nicht zugeordnete Eingänge auf dem Einzugskonto, deren Betrag zur Datei oder zu
     * einem ihrer Sammelaufträge passt oder ihn übersteigt (Mehrbetrag); passende zuerst.
     *
     * @return list<\stdClass> id, buchungstag, betrag, verwendungszweck, mehrbetrag (null, wenn er genau passt)
     */
    public function vorschlaege(int $laufId): array
    {
        $lauf = $this->eingereicht($laufId);
        if ($lauf['sequenzen'] === []) {
            return [];
        }
        $summen = array_values(array_unique([$lauf['summe'], ...array_values($lauf['sequenzen'])]));

        $liste = [];
        foreach (DB::select(
            'select u.id, u.buchungstag::text as buchungstag, u.betrag::text as betrag, u.verwendungszweck
               from kontoumsatz u
              where u.geldkonto_id = ? and u.betrag > 0 and u.buchungstag between ?::date and ?::date + ?::integer
                and exists (select from buchung_kontoumsatz_gueltig b where b.kontoumsatz_id = u.id)
                and not exists (select from zahlung z where z.kontoumsatz_id = u.id
                                 and z.aufgehoben_am is null)
              order by u.buchungstag, u.id',
            [$lauf['geldkonto_id'], $lauf['tag'], $lauf['tag'], self::VORSCHLAG_TAGE],
        ) as $u) {
            $betrag = Betrag::pruefen((string) $u->betrag);
            // Hinweis: Mehrbetrag über dem nächstkleineren Sammelauftrag (der übliche Fall: ein Einzug von Hand ergänzt).
            // Verbindlich teilt erst zuordnen() auf, mit allen gewählten Umsätzen zusammen.
            $ueber = array_filter(array_map(fn (string $s): int => Betrag::cent($betrag) - Betrag::cent($s), $lauf['sequenzen']), fn (int $c): bool => $c > 0);
            if (in_array($betrag, $summen, true)) {
                $u->mehrbetrag = null;
            } elseif ($ueber !== []) {
                $u->mehrbetrag = Betrag::euro(min($ueber));
            } else {
                continue;
            }
            $liste[] = $u;
        }
        usort($liste, fn (\stdClass $a, \stdClass $b): int => [$a->mehrbetrag !== null, $a->buchungstag, $a->id] <=> [$b->mehrbetrag !== null, $b->buchungstag, $b->id]);

        return $liste;
    }

    /**
     * Ordnet die Kontoumsätze dem Lauf zu: je Position eine Zahlung, dann „gutgeschrieben“.
     *
     * @param  list<int>  $umsaetze  ein Umsatz für die ganze Datei oder einer je Sammelauftrag
     * @return int Anzahl der Zahlungen
     */
    public function zuordnen(int $userId, int $laufId, array $umsaetze, ?string $bemerkung = null): int
    {
        $umsaetze = array_values(array_unique($umsaetze));
        if ($umsaetze === []) {
            throw new \DomainException('Bitte den Kontoumsatz der Sammelgutschrift wählen.');
        }

        return DB::transaction(function () use ($userId, $laufId, $umsaetze, $bemerkung): int {
            DB::select("select pg_advisory_xact_lock(hashtext('lastschriftlauf'), (? % 2147483647)::integer)", [$laufId]);
            $lauf = $this->eingereicht($laufId);

            $betraege = [];
            foreach ($umsaetze as $id) {
                $u = DB::selectOne(
                    'select u.geldkonto_id, u.betrag::text as betrag,
                            exists (select from buchung_kontoumsatz_gueltig b where b.kontoumsatz_id = u.id) as gebucht
                       from kontoumsatz u where u.id = ?',
                    [$id],
                ) ?? throw new \DomainException("Den Kontoumsatz {$id} gibt es nicht.");
                if ((int) $u->geldkonto_id !== $lauf['geldkonto_id']) {
                    throw new \DomainException('Die Gutschrift muss auf dem Einzugskonto der Datei eingegangen sein.');
                }
                if ($u->gebucht !== true) {
                    throw new \DomainException('Die Sammelgutschrift erst im Kassenbuch buchen, dann zuordnen.');
                }
                $betraege[$id] = Betrag::pruefen((string) $u->betrag);
            }

            // Welcher Umsatz bezahlt welche Positionen: einer alles, sonst je Sammelauftrag einer
            $teile = self::aufteilen($lauf['summe'], $lauf['sequenzen'], $betraege);
            $zuordnung = [];
            foreach ($lauf['positionen'] as $p) {
                $zuordnung[(int) $p->id] = $teile['umsatz'][$p->sequenz] ?? $teile['umsatz']['gesamt'];
            }
            $mehr = [];
            foreach ($teile['mehrbetrag'] as $id => $euro) {
                $mehr[] = "Mehrbetrag {$euro} € aus Kontoumsatz {$id} bleibt offen";
            }
            $bemerkung = trim(implode('; ', $mehr).' '.($bemerkung ?? '')) ?: null;

            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Sammelgutschrift zuordnen', "Lastschriftlauf {$laufId}", $bemerkung);
            foreach ($lauf['positionen'] as $p) {
                DB::table('zahlung')->insert([
                    'forderung_id' => $p->forderung_id, 'kontoumsatz_id' => $zuordnung[(int) $p->id], 'betrag' => $p->betrag,
                    'zahlweg' => 'lastschrift', 'lastschriftlauf_position_id' => $p->id, 'zugeordnet_von' => $userId,
                ]);
            }
            DB::table('lastschriftlauf_ereignis')->insert([
                'lastschriftlauf_id' => $laufId, 'ereignis' => 'gutgeschrieben', 'von' => $userId,
                'bemerkung' => trim('Kontoumsatz '.implode(', ', $umsaetze).' '.($bemerkung ?? '')),
            ]);

            return count($lauf['positionen']);
        });
    }

    /**
     * Welcher Umsatz welchen Teil des Laufs bezahlt (rein rechnerisch, darum statisch und einzeln prüfbar).
     *
     * Zuerst gilt, was auf den Cent passt: ein Umsatz über die ganze Datei, sonst je Sammelauftrag einer.
     * Übrige Umsätze decken den einen offenen Sammelauftrag, den sie übersteigen (ein einziger Umsatz über
     * der Dateisumme die ganze Datei); der Unterschied ist ihr Mehrbetrag. Passt mehr als einer, ist das nicht
     * eindeutig, und Fundus fragt nach, statt zu raten.
     *
     * @param  array<string, string>  $sequenzen  Summe je Sammelauftrag (FRST, RCUR …)
     * @param  array<int, string>  $betraege  Betrag je gewähltem Umsatz
     * @return array{umsatz: array<string, int>, mehrbetrag: array<int, string>} Umsatz je Sammelauftrag oder 'gesamt'; Mehrbetrag je Umsatz
     *
     * @throws \DomainException
     */
    public static function aufteilen(string $summe, array $sequenzen, array $betraege): array
    {
        if (count($betraege) === 1 && reset($betraege) === $summe) {
            return ['umsatz' => ['gesamt' => (int) array_key_first($betraege)], 'mehrbetrag' => []];
        }
        $offen = $sequenzen;
        $umsatz = [];
        $rest = [];
        foreach ($betraege as $id => $betrag) {
            $sequenz = array_search($betrag, $offen, true);
            if ($sequenz === false) {
                $rest[$id] = $betrag;

                continue;
            }
            unset($offen[$sequenz]);
            $umsatz[(string) $sequenz] = $id;
        }

        // Kleinere zuerst: Sie lassen weniger Sammelaufträge zu und machen so die größeren eindeutig
        asort($rest, SORT_NUMERIC);
        $mehrbetrag = [];
        foreach ($rest as $id => $betrag) {
            // Ein einziger Umsatz über der Dateisumme deckt die ganze Datei; ein Sammelauftrag allein ließe den anderen offen
            $ziele = count($betraege) === 1 && Betrag::cent($summe) < Betrag::cent($betrag)
                ? ['gesamt' => $summe]
                : array_filter($offen, fn (string $s): bool => Betrag::cent($s) < Betrag::cent($betrag));
            if ($ziele === []) {
                throw new \DomainException(sprintf('Der Umsatz über %s € ist kleiner als der offene Sammelauftrag bzw. die Datei (%s €). Hat die Bank Rückläufer verrechnet, zuerst die Rücklastschriften klären.',
                    $betrag, $summe));
            }
            if (count($ziele) > 1) {
                throw new \DomainException(sprintf('Der Umsatz über %s € ist größer als mehrere Sammelaufträge (%s). Bitte die Gutschriften je Sammelauftrag zusammen wählen.',
                    $betrag, implode(', ', array_keys($ziele))));
            }
            $ziel = (string) array_key_first($ziele);
            if ($ziel === 'gesamt') {
                $offen = [];
            } else {
                unset($offen[$ziel]);
            }
            $umsatz[$ziel] = $id;
            $mehrbetrag[$id] = Betrag::euro(Betrag::cent($betrag) - Betrag::cent($ziele[$ziel]));
        }
        if ($offen !== []) {
            throw new \DomainException('Für den Sammelauftrag '.implode(', ', array_keys($offen)).' fehlt noch die Gutschrift.');
        }

        return ['umsatz' => $umsatz, 'mehrbetrag' => $mehrbetrag];
    }

    /**
     * Stand eines eingereichten Laufs: Einzugskonto, Tag, Positionen, Summe gesamt und je Sequenz.
     *
     * @return array{geldkonto_id: int, tag: string, summe: string, sequenzen: array<string, string>, positionen: list<\stdClass>}
     */
    private function eingereicht(int $laufId): array
    {
        $kopf = DB::selectOne(
            "select lastschriftlauf_status(l.id) as status, d.geldkonto_id,
                    (select e.tag::text from lastschriftlauf_ereignis e where e.lastschriftlauf_id = l.id and e.ereignis = 'eingereicht' order by e.id desc limit 1) as tag
               from lastschriftlauf l
               left join lateral (select geldkonto_id from lastschriftdatei where lastschriftlauf_id = l.id order by id desc limit 1) d on true
              where l.id = ?",
            [$laufId],
        ) ?? throw new \DomainException("Lastschriftlauf {$laufId} gibt es nicht.");
        if ($kopf->status !== 'eingereicht') {
            throw new \DomainException('Eine Sammelgutschrift lässt sich nur einem eingereichten Lauf zuordnen, der noch nicht gutgeschrieben ist.');
        }
        $positionen = array_values(DB::select(
            'select p.id, p.forderung_id, p.betrag::text as betrag, p.sequenz from lastschriftlauf_position p
              where p.lastschriftlauf_id = ? and lastschriftposition_bindet(p.id) order by p.id',
            [$laufId],
        ));
        $cent = ['gesamt' => 0];
        foreach ($positionen as $p) {
            $cent[(string) $p->sequenz] = ($cent[(string) $p->sequenz] ?? 0) + Betrag::cent((string) $p->betrag);
            $cent['gesamt'] += Betrag::cent((string) $p->betrag);
        }
        $gesamt = $cent['gesamt'];
        unset($cent['gesamt']);

        return [
            'geldkonto_id' => (int) $kopf->geldkonto_id,
            'tag' => (string) $kopf->tag,
            'summe' => Betrag::euro($gesamt),
            'sequenzen' => array_map(fn (int $c): string => Betrag::euro($c), $cent),
            'positionen' => $positionen,
        ];
    }
}
