<?php

declare(strict_types=1);

namespace App\Datenschutz;

use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Recht;
use App\Zugang\Rechtspruefung;
use Illuminate\Support\Facades\DB;

/**
 * Bankverbindungen nach Ablauf der Frist löschen (Fachkonzept 17.4: SEPA-Mandat „solange genutzt, danach
 * 14 Monate“; E-35). Fällig ist eine Bankverbindung, wenn jedes Mandat, das sie je genutzt hat, widerrufen
 * oder verfallen ist und die Frist ab der letzten Lastschrift (sonst ab dem Ende des Mandats) abgelaufen ist
 * (Funktion bankverbindung_loeschbar_ab). Bankverbindungen ohne Mandat löscht die Anonymisierung der Person.
 *
 * Gelöscht wird, indem IBAN, BIC und Kontoinhaber in allen Zeitständen überschrieben werden; die Zeiträume
 * bleiben (I5 für die Vergangenheit). Die Einträge dazu im Änderungsprotokoll werden geschwärzt, ein
 * Nachweis ohne Inhalte bleibt (bankverbindung.geloescht_*, E-37). Das Mandat selbst (Referenz, Erteilung, Status)
 * bleibt, weil es in Lastschriftläufen (Bücher, 10 Jahre) steht.
 */
final class Bankdatenloeschung
{
    /** Ersatzwerte: erfüllen die Formatregeln, verraten aber nichts mehr */
    public const string IBAN = 'XX00GELOESCHT0000';

    public const string KONTOINHABER = 'gelöscht';

    /**
     * @return list<\stdClass> bankverbindung_id, partner_id, iban (gekürzt), mandate (Referenzen), faellig_ab
     */
    public function faellig(string $heute): array
    {
        return array_map(function (\stdClass $f): \stdClass {
            $f->iban = Iban::gekuerzt(Iban::entschluesseln($f->iban_verschluesselt));
            unset($f->iban_verschluesselt);

            return $f;
        }, array_values(DB::select(
            "select * from (
                select b.id as bankverbindung_id, b.partner_id, bankverbindung_loeschbar_ab(b.id)::text as faellig_ab,
                       (select z.iban_verschluesselt from bankverbindung_zustand z
                         where z.bankverbindung_id = b.id order by lower(z.gueltig) desc limit 1) as iban_verschluesselt,
                       (select string_agg(distinct m.mandatsreferenz, ', ') from sepa_mandat m
                          join sepa_mandat_zustand mz on mz.sepa_mandat_id = m.id where mz.bankverbindung_id = b.id) as mandate
                  from bankverbindung b
                 where b.geloescht_am is null
             ) f
             where faellig_ab <= ?
             order by faellig_ab, bankverbindung_id",
            [$heute],
        )));
    }

    /**
     * Alle fälligen Bankverbindungen löschen, oder nur die genannten, soweit sie noch fällig sind (Massenlöschung mit
     * Freigabe, App\Datenschutz\Massenloeschungen). Läuft auch in der Transaktion des Aufrufers.
     *
     * @param  list<int>|null  $nur  bankverbindung.id
     * @return int Zahl der gelöschten Bankverbindungen
     */
    public function loeschen(int $userId, string $heute, ?array $nur = null): int
    {
        Rechtspruefung::verlangen(Recht::LoeschlisteFreigeben, 'Dafür fehlt das Recht „Löschliste freigeben“.');
        $faellig = array_values(array_filter($this->faellig($heute), fn (\stdClass $f): bool => $nur === null || in_array((int) $f->bankverbindung_id, $nur, true)));
        if ($faellig === []) {
            return 0;
        }

        DB::transaction(function () use ($faellig, $userId): void {
            Kontext::vorgang(Aenderungsart::Anonymisierung, Quelle::Verwaltung, 'Bankdaten löschen', kommentar: 'Aufbewahrungsfrist SEPA-Mandat abgelaufen');
            foreach ($faellig as $f) {
                $this->ueberschreiben((int) $f->bankverbindung_id, $userId, 'Aufbewahrungsfrist SEPA-Mandat abgelaufen');
            }
        });

        return count($faellig);
    }

    /**
     * Überschreibt eine Bankverbindung in allen Zeitständen, hält den Nachweis fest und schwärzt ihre
     * Protokolleinträge. Läuft in der Transaktion und mit dem Kontext des Aufrufers.
     */
    public function ueberschreiben(int $bankverbindungId, int $userId, string $grund): void
    {
        DB::table('bankverbindung_zustand')->where('bankverbindung_id', $bankverbindungId)
            ->update(['iban_verschluesselt' => Iban::verschluesseln(self::IBAN), 'iban_suchwert' => Iban::suchwert(self::IBAN), 'bic' => null, 'kontoinhaber' => self::KONTOINHABER]);
        DB::table('bankverbindung')->where('id', $bankverbindungId)
            ->update(['geloescht_am' => DB::raw('now()'), 'geloescht_von' => $userId, 'loeschgrund' => $grund]);

        $ids = DB::table('bankverbindung_zustand')->where('bankverbindung_id', $bankverbindungId)->pluck('id')->map(fn ($id): string => (string) $id)->all();
        $nrn = DB::table('aenderungsprotokoll')->where('tabelle', 'bankverbindung_zustand')->whereIn('datensatz', $ids)->pluck('lfd_nr')->all();
        DB::scalar('select protokoll_schwaerzen_bankdaten(?, ?, ?::bigint[])', [
            (int) DB::table('bankverbindung')->where('id', $bankverbindungId)->value('partner_id'), $grund, '{'.implode(',', $nrn).'}',
        ]);
    }

    /**
     * Bankverbindungen einer Person, die noch nicht gelöscht sind, mit ihrem frühesten Löschtag
     * (null = ohne Mandat, oder ein Mandat ist noch aktiv oder gesperrt).
     *
     * @return list<\stdClass> bankverbindung_id, ab, mit_mandat
     */
    public function derPerson(int $partnerId): array
    {
        return $this->derPersonen([$partnerId])[$partnerId] ?? [];
    }

    /**
     * Wie derPerson() für viele Personen in einer Abfrage (Löschliste)
     *
     * @param  list<int>  $partnerIds
     * @return array<int, list<\stdClass>> Partner-ID => Bankverbindungen; ohne Bankverbindung kein Eintrag
     */
    public function derPersonen(array $partnerIds): array
    {
        $je = [];
        foreach (DB::select(
            'select b.partner_id, b.id as bankverbindung_id, bankverbindung_loeschbar_ab(b.id)::text as ab,
                    exists (select from sepa_mandat_zustand z where z.bankverbindung_id = b.id) as mit_mandat
               from bankverbindung b
              where b.partner_id = any (?::bigint[]) and b.geloescht_am is null
              order by b.id',
            ['{'.implode(',', $partnerIds).'}'],
        ) as $b) {
            $je[(int) $b->partner_id][] = $b;
        }

        return $je;
    }
}
