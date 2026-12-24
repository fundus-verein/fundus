<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Kassenbuch\Betrag;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Rückwirkende Änderungen am Beitrag (Fachkonzept 7.6).
 *
 * Für jedes Beitragsjahr mit einem ausgeführten, nicht stornierten Beitragslauf rechnet Fundus den
 * Beitrag mit den heutigen Daten neu (dieselben Regeln wie die Vorschau des Beitragslaufs) und
 * vergleicht je Mitgliedschaft mit dem, was erhoben ist: Forderungen aus Beitragslauf und Korrektur
 * im Beitragsjahr, minus ihre Gutschriften. Weicht beides ab, etwa nach einer rückwirkenden Befreiung,
 * einem nachgetragenen Eintritt oder einer geänderten Vereinbarung, ist das ein Klärungsfall.
 *
 * Die Kasse entscheidet je Fall:
 *   - Nachforderung: eine neue Forderung über die Differenz (Entstehungsgrund „korrektur“),
 *     Schuldner, Zahlweise und Mandat wie in der Neuberechnung, fällig sofort.
 *   - Erstattung: Gutschriften über die Differenz auf die offenen Forderungen des Jahres, jüngste
 *     zuerst. Was schon bezahlt ist, kommt über Zahlung aufheben und Guthaben (7.10) zurück.
 *   - Verzicht: es bleibt beim erhobenen Betrag, mit Begründung.
 *
 * Bestehende Forderungen werden nie verändert. Ein Verzicht zählt beim nächsten Vergleich wie die
 * Differenz, auf die verzichtet wurde; ändert sich der Beitrag danach noch einmal, entsteht ein
 * neuer Fall nur über den neuen Unterschied.
 *
 * Nicht verglichen werden Mitgliedschaften, für die die Neuberechnung keinen Betrag findet
 * (Problemfall ohne Forderung, z. B. fehlende Vereinbarung): Das klärt die Prüfliste des
 * Beitragslaufs. Ein anderer Schuldner bei gleichem Betrag ist kein Klärungsfall.
 *
 * Abgeschlossene Geschäftsjahre bleiben außen vor (22.12.2026): Sie sind geprüft und zu, und jedes Jahr mehr
 * kostete auf der Startseite rund 100 ms Rechenzeit. Wer dort doch nachsehen will, schaltet sie in der Liste zu.
 *
 * @phpstan-type Fall array{mitgliedschaft_id: int, partner_id: int, mitgliedsnummer: int|null, name: string|null,
 *     beitragsart_id: int, beitragsart: string, beitragsjahr: int, soll: string, ist: string, differenz: string,
 *     gruppe: string|null, hinweis: string|null, schuldner_partner_id: int|null, zahlweise: string|null, sepa_mandat_id: int|null}
 */
final class Beitragskorrekturen
{
    public const array ENTSCHEIDUNGEN = [
        'nachforderung' => 'Nachforderung',
        'erstattung' => 'Erstattung',
        'verzicht' => 'Verzicht',
    ];

    public function __construct(private readonly Beitragslauf $lauf) {}

    /**
     * Alle Klärungsfälle, nach Beitragsjahr (neueste zuerst) und Mitgliedsnummer.
     *
     * @param  bool  $auchAbgeschlossene  auch Beitragsjahre, deren Geschäftsjahr abgeschlossen ist
     * @return list<Fall>
     */
    public function faelle(bool $auchAbgeschlossene = false): array
    {
        $faelle = [];
        foreach ($this->zuPruefen($auchAbgeschlossene) as $l) {
            array_push($faelle, ...$this->faelleImJahr((int) $l->beitragsart_id, (int) $l->beitragsjahr, (string) $l->beitragsart));
        }

        return $faelle;
    }

    /**
     * Nur die Zahl der Klärungsfälle, für Startseite und Reiter: dieselbe Rechnung wie faelle(), aber ohne Namen.
     * Die Namen kosten je Beitragsjahr eine teure Abfrage (Messung 1.12.2026: rund die Hälfte der Zeit).
     */
    public function anzahl(): int
    {
        $anzahl = 0;
        foreach ($this->zuPruefen(false) as $l) {
            $anzahl += count($this->faelleImJahr((int) $l->beitragsart_id, (int) $l->beitragsjahr, (string) $l->beitragsart, mitNamen: false));
        }

        return $anzahl;
    }

    /** @return list<\stdClass> ausgeführte Läufe, deren Jahr verglichen wird */
    private function zuPruefen(bool $auchAbgeschlossene): array
    {
        return array_values(array_filter($this->lauf->laeufe(),
            fn (\stdClass $l): bool => $l->storniert_am === null && ($auchAbgeschlossene || $l->jahr_abgeschlossen !== true)));
    }

    /**
     * Entscheidet einen Klärungsfall. $differenz ist die Differenz, die die Kasse gesehen hat; hat
     * sich der Fall seitdem geändert, wird nichts gebucht.
     *
     * @return int die ID der Beitragskorrektur
     *
     * @throws \DomainException wenn es den Fall nicht (mehr) gibt oder die Entscheidung nicht passt
     */
    public function entscheiden(int $userId, int $mitgliedschaftId, int $beitragsartId, int $jahr, string $entscheidung, string $grund, string $differenz): int
    {
        $grund = trim($grund);
        if ($grund === '') {
            throw new \DomainException('Eine Korrektur braucht eine Begründung.');
        }
        if (! isset(self::ENTSCHEIDUNGEN[$entscheidung])) {
            throw new \DomainException("Unbekannte Entscheidung: {$entscheidung}");
        }

        return DB::transaction(function () use ($userId, $mitgliedschaftId, $beitragsartId, $jahr, $entscheidung, $grund, $differenz): int {
            // Zwei gleichzeitige Entscheidungen über denselben Fall warten aufeinander
            DB::select("select pg_advisory_xact_lock(hashtext('beitragskorrektur'), (?::bigint % 2147483647)::integer)", [$mitgliedschaftId]);
            $fall = $this->fall($mitgliedschaftId, $beitragsartId, $jahr)
                ?? throw new \DomainException('Für dieses Mitglied und Jahr gibt es keinen Unterschied (mehr); bitte die Liste neu laden.');
            if (Betrag::cent($fall['differenz']) !== Betrag::cent(Betrag::pruefen($differenz))) {
                throw new \DomainException("Der Unterschied hat sich inzwischen geändert ({$fall['differenz']} €); bitte die Liste neu laden.");
            }
            $cent = Betrag::cent($fall['differenz']);
            if ($entscheidung === 'nachforderung' && $cent < 0) {
                throw new \DomainException('Der neu berechnete Beitrag ist niedriger; hier passt Erstattung oder Verzicht.');
            }
            if ($entscheidung === 'erstattung' && $cent > 0) {
                throw new \DomainException('Der neu berechnete Beitrag ist höher; hier passt Nachforderung oder Verzicht.');
            }

            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung,
                self::ENTSCHEIDUNGEN[$entscheidung]." Beitrag {$jahr}", "Mitgliedschaft {$mitgliedschaftId}", $grund);

            $forderung = $entscheidung === 'nachforderung' ? $this->nachfordern($fall, $grund) : null;
            $id = (int) DB::selectOne(
                'insert into beitragskorrektur (mitgliedschaft_id, beitragsart_id, beitragsjahr, soll, ist, entscheidung, grund, forderung_id, entschieden_von)
                 values (?, ?, ?, ?, ?, ?, ?, ?, ?) returning id',
                [$mitgliedschaftId, $beitragsartId, $jahr, $fall['soll'], $fall['ist'], $entscheidung, $grund, $forderung, $userId],
            )->id;
            if ($entscheidung === 'erstattung') {
                $this->gutschreiben($id, $fall, -$cent, $grund, $userId);
            }

            return $id;
        });
    }

    /**
     * Die Entscheidungen zu einer Mitgliedschaft, neueste zuerst.
     *
     * @return list<\stdClass>
     */
    public function entscheidungen(int $mitgliedschaftId): array
    {
        return array_values(DB::select(
            'select k.id, k.beitragsjahr, k.soll::text as soll, k.ist::text as ist, k.entscheidung, k.grund, k.forderung_id,
                    k.entschieden_am, u.name as entschieden_von
               from beitragskorrektur k join users u on u.id = k.entschieden_von
              where k.mitgliedschaft_id = ? order by k.id desc',
            [$mitgliedschaftId],
        ));
    }

    /**
     * Der Klärungsfall einer Mitgliedschaft in einem Jahr, oder null (auch für die Zusammenführung, die den Beitrag
     * der doppelten Mitgliedschaft gleich erstattet)
     *
     * @return Fall|null
     */
    public function fall(int $mitgliedschaftId, int $beitragsartId, int $jahr): ?array
    {
        $laufen = DB::selectOne('select exists (select from beitragslauf l where l.beitragsart_id = ? and l.beitragsjahr = ?
                                   and l.storniert_am is null) as ja', [$beitragsartId, $jahr]);
        if ($laufen?->ja !== true) {
            return null;
        }
        foreach ($this->faelleImJahr($beitragsartId, $jahr, '', $mitgliedschaftId) as $f) {
            return $f;
        }

        return null;
    }

    /** @return list<Fall> */
    private function faelleImJahr(int $beitragsartId, int $jahr, string $beitragsart, ?int $nur = null, bool $mitNamen = true): array
    {
        $v = $this->lauf->vorschau($beitragsartId, $jahr, $mitNamen);

        // Soll je Mitgliedschaft aus der Neuberechnung
        $soll = [];
        $positionen = [];
        foreach ($v['positionen'] as $p) {
            if ($nur !== null && $p['mitgliedschaft_id'] !== $nur) {
                continue;
            }
            // Ohne Betrag nicht vergleichbar: das klärt die Prüfliste des Beitragslaufs
            if ($p['gruppe'] === 'problemfall' && $p['forderungen'] === []) {
                $positionen[$p['mitgliedschaft_id']] = null;

                continue;
            }
            $soll[$p['mitgliedschaft_id']] = array_sum(array_map(fn (array $f): int => Betrag::cent($f['betrag']), $p['forderungen']));
            $positionen[$p['mitgliedschaft_id']] = $p;
        }

        // Ist je Mitgliedschaft: Forderungen des Jahres minus Gutschriften, Verzichte als angenommen
        $ist = [];
        $istZeilen = DB::select(
            "select m.id as mitgliedschaft_id, m.partner_id, m.mitgliedsnummer,
                    coalesce((select sum(f.betrag - s.gutgeschrieben)
                                from forderung f join forderung_stand s on s.forderung_id = f.id
                               where f.mitgliedschaft_id = m.id and f.beitragsart_id = ? and f.entstehungsgrund in ('beitragslauf', 'korrektur')
                                 and f.leistungszeitraum && daterange(?::date, ?::date)), 0)
                  + coalesce((select sum(k.soll - k.ist) from beitragskorrektur k
                               where k.mitgliedschaft_id = m.id and k.beitragsart_id = ? and k.beitragsjahr = ? and k.entscheidung = 'verzicht'), 0) as ist
               from mitgliedschaft m
              where (?::bigint is null or m.id = ?)
                and (exists (select from forderung f where f.mitgliedschaft_id = m.id and f.beitragsart_id = ?
                              and f.entstehungsgrund in ('beitragslauf', 'korrektur') and f.leistungszeitraum && daterange(?::date, ?::date))
                     or m.id = any(?::bigint[]))",
            [$beitragsartId, $v['von'], $v['bis'], $beitragsartId, $jahr, $nur, $nur, $beitragsartId, $v['von'], $v['bis'],
                '{'.implode(',', array_keys($soll)).'}'],
        );
        $stamm = [];
        foreach ($istZeilen as $z) {
            $ist[(int) $z->mitgliedschaft_id] = Betrag::cent(Betrag::pruefen((string) $z->ist));
            $stamm[(int) $z->mitgliedschaft_id] = $z;
        }

        $faelle = [];
        foreach ($ist as $id => $istCent) {
            if (array_key_exists($id, $positionen) && $positionen[$id] === null) {
                continue;
            }
            $sollCent = $soll[$id] ?? 0;
            if ($sollCent === $istCent) {
                continue;
            }
            $p = $positionen[$id] ?? null;
            $faelle[] = [
                'mitgliedschaft_id' => $id,
                'partner_id' => (int) $stamm[$id]->partner_id,
                'mitgliedsnummer' => $stamm[$id]->mitgliedsnummer === null ? null : (int) $stamm[$id]->mitgliedsnummer,
                'name' => $mitNamen ? ($p['name'] ?? $this->name((int) $stamm[$id]->partner_id)) : null,
                'beitragsart_id' => $beitragsartId,
                'beitragsart' => $beitragsart,
                'beitragsjahr' => $jahr,
                'soll' => Betrag::euro($sollCent),
                'ist' => Betrag::euro($istCent),
                'differenz' => Betrag::euro($sollCent - $istCent),
                'gruppe' => $p['gruppe'] ?? null,
                'hinweis' => $p === null ? 'im Beitragsjahr nicht mehr beitragspflichtig (z. B. Mitgliedschaft rückwirkend beendet)'
                    : (implode('; ', array_filter([$p['befreiungsgrund'], ...$p['hinweise']])) ?: null),
                'schuldner_partner_id' => $p['schuldner_partner_id'] ?? null,
                'zahlweise' => $p['zahlweise'] ?? null,
                'sepa_mandat_id' => $p['sepa_mandat_id'] ?? null,
            ];
        }
        usort($faelle, fn (array $a, array $b): int => [$a['mitgliedsnummer'] ?? PHP_INT_MAX, $a['mitgliedschaft_id']] <=> [$b['mitgliedsnummer'] ?? PHP_INT_MAX, $b['mitgliedschaft_id']]);

        return $faelle;
    }

    /** @param Fall $fall */
    private function nachfordern(array $fall, string $grund): int
    {
        [$von, $bis] = $this->lauf->zeitraum($fall['beitragsjahr']);
        $art = (string) DB::scalar('select bezeichnung from beitragsart_zustand where beitragsart_id = ? and gueltig @> ?::date',
            [$fall['beitragsart_id'], $von->toDateString()]);

        return (int) DB::selectOne(
            "insert into forderung (schuldner_partner_id, mitgliedschaft_id, beitragsart_id, leistungszeitraum, betrag, faellig_am,
                 entstehungsgrund, zahlweise, sepa_mandat_id, bezug)
             values (?, ?, ?, daterange(?::date, ?::date), ?, ?, 'korrektur', ?, ?, ?) returning id",
            [$fall['schuldner_partner_id'] ?? $fall['partner_id'], $fall['mitgliedschaft_id'], $fall['beitragsart_id'], $von->toDateString(), $bis->toDateString(),
                $fall['differenz'], now()->toDateString(), $fall['zahlweise'], $fall['zahlweise'] === 'lastschrift' ? $fall['sepa_mandat_id'] : null,
                "Korrektur {$art} {$fall['beitragsjahr']}: {$grund}"],
        )->id;
    }

    /**
     * Verteilt eine Erstattung auf die offenen Forderungen des Jahres, jüngste zuerst. Forderungen in
     * einem Lastschriftlauf bleiben außen vor (erst den Lauf verwerfen oder die Gutschrift abwarten).
     *
     * @param  Fall  $fall
     */
    private function gutschreiben(int $korrekturId, array $fall, int $cent, string $grund, int $userId): void
    {
        [$von, $bis] = $this->lauf->zeitraum($fall['beitragsjahr']);
        $forderungen = DB::select(
            "select f.id, s.offen::text as offen
               from forderung f join forderung_stand s on s.forderung_id = f.id
              where f.mitgliedschaft_id = ? and f.beitragsart_id = ? and f.entstehungsgrund in ('beitragslauf', 'korrektur')
                and f.leistungszeitraum && daterange(?::date, ?::date)
                and s.laufstatus is null
              order by f.faellig_am desc, f.id desc",
            [$fall['mitgliedschaft_id'], $fall['beitragsart_id'], $von->toDateString(), $bis->toDateString()],
        );

        $rest = $cent;
        $plan = [];
        foreach ($forderungen as $f) {
            $offen = Betrag::cent(Betrag::pruefen((string) $f->offen));
            if ($offen <= 0 || $rest === 0) {
                continue;
            }
            $teil = min($offen, $rest);
            $plan[(int) $f->id] = $teil;
            $rest -= $teil;
        }
        if ($rest > 0) {
            throw new \DomainException('Offen sind nur noch '.Betrag::euro($cent - $rest).' € von '.Betrag::euro($cent).' €; der Rest ist bezahlt oder im Einzug. '
                .'Bezahltes kommt über „Zahlung aufheben“ und Guthaben zurück; danach erneut erstatten oder für den Rest verzichten.');
        }
        foreach ($plan as $forderungId => $teil) {
            DB::insert('insert into gutschrift (forderung_id, betrag, grund, beitragskorrektur_id, erstellt_von) values (?, ?, ?, ?, ?)',
                [$forderungId, Betrag::euro($teil), 'Erstattung: '.$grund, $korrekturId, $userId]);
        }
    }

    private function name(int $partnerId): ?string
    {
        $tag = now()->toDateString();

        return DB::selectOne(
            'select coalesce(
                (select concat_ws(\' \', n.vorname, n.nachname) from personenname n where n.partner_id = ? and n.gueltig @> ?::date),
                (select o.name from organisationsname o where o.partner_id = ? and o.gueltig @> ?::date)) as name',
            [$partnerId, $tag, $partnerId, $tag],
        )?->name;
    }
}
