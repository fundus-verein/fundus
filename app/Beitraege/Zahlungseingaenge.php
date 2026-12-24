<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Kassenbuch\Betrag;
use App\Mitglieder\Mitgliedsnummer;
use App\Support\Anzeige;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Zahlungsabgleich für Überweisungen und Barzahlungen (Fachkonzept 7.5, E-34).
 *
 * Grundlage ist das Kassenbuch: Ein Eingang wird dort wie jeder Umsatz gebucht. Hier ordnet die
 * Kasse ihn einer oder mehreren offenen Forderungen zu; dabei entsteht je Forderung eine
 * Zahlung. Fundus schlägt Forderungen vor, gewichtet nach Mitgliedsnummer im Verwendungszweck,
 * IBAN des Zahlers (Bankverbindung des Schuldners), Name und passendem Betrag. Zugeordnet wird nur
 * auf Bestätigung. Eingänge aus festgeschriebenen Buchungen bekommen keinen Vorschlag mehr: Wer festschreibt,
 * hat die Buchung geprüft, und was dann nicht zugeordnet ist, ist meist keine Beitragszahlung (z. B. eine Spende
 * auf „Förderung Schulleben“). Von Hand zuordnen geht weiter, weil die Zuordnung die Buchung nicht ändert
 * (Fachkonzept 7.5; 10.12.2026). Teilzahlungen gehen (Betrag kleiner als offen); was übrig bleibt, bleibt
 * am Umsatz offen. Überzahlungen (Guthaben oder Spende nach Rückfrage) folgen.
 *
 * Eine falsche Zuordnung wird mit Grund aufgehoben, nie geändert.
 */
final class Zahlungseingaenge
{
    /** Ob der Umsatz u in einer festgeschriebenen, nicht stornierten Buchung steckt (SQL-Ausdruck) */
    private const FESTGESCHRIEBEN = "exists (select from buchung_kontoumsatz_gueltig bk join buchung b on b.id = bk.buchung_id
                                              where bk.kontoumsatz_id = u.id and b.status = 'festgeschrieben')";

    public function __construct(
        private readonly Mitgliedsnummer $nummer,
    ) {}

    /**
     * Gebuchte Eingänge mit noch nicht zugeordnetem Rest, neueste zuerst; mit $auchZugeordnete
     * auch die schon ganz zugeordneten (um eine Zuordnung aufzuheben).
     *
     * @return list<\stdClass> id, geldkonto, kontoart, buchungstag, betrag, rest, gegenpartei_name, gegenpartei_iban, verwendungszweck, festgeschrieben
     */
    public function offen(string $von, string $bis, bool $auchZugeordnete = false): array
    {
        return array_map(function (\stdClass $u): \stdClass {
            $u->gegenpartei_iban = Iban::entschluesseln($u->gegenpartei_iban_verschluesselt);
            unset($u->gegenpartei_iban_verschluesselt);
            $u->festgeschrieben = (bool) $u->festgeschrieben;

            return $u;
        }, array_values(DB::select(
            'select * from (
                select u.id, z.bezeichnung as geldkonto, g.kontoart, u.buchungstag::text as buchungstag, u.betrag::text as betrag,
                       (u.betrag - kontoumsatz_vergeben(u.id))::text as rest,
                       u.gegenpartei_name, u.gegenpartei_iban_verschluesselt, u.gegenpartei_iban_suchwert, u.verwendungszweck,
                       '.self::FESTGESCHRIEBEN.' as festgeschrieben
                  from kontoumsatz u
                  join geldkonto g on g.id = u.geldkonto_id
                  join geldkonto_zustand z on z.geldkonto_id = g.id and z.gueltig @> u.buchungstag
                 where u.betrag > 0 and u.buchungstag between ?::date and ?::date
                   and exists (select from buchung_kontoumsatz_gueltig b where b.kontoumsatz_id = u.id)
             ) e where e.rest::numeric > 0 or ?::boolean
             order by e.buchungstag desc, e.id desc',
            [$von, $bis, $auchZugeordnete],
        )));
    }

    /**
     * Offene Forderungen als Vorschlag für einen Eingang, die wahrscheinlichste zuerst; keine bei festgeschriebener Buchung.
     *
     * @return list<array{forderung_id: int, text: string, offen: string, punkte: int, gruende: list<string>}>
     */
    public function vorschlaege(int $kontoumsatzId, int $hoechstens = 10): array
    {
        $u = DB::selectOne(
            'select u.id, u.buchungstag::text as buchungstag, u.verwendungszweck, u.gegenpartei_name, u.gegenpartei_iban_suchwert,
                    (u.betrag - kontoumsatz_vergeben(u.id))::text as rest, '.self::FESTGESCHRIEBEN.' as festgeschrieben
               from kontoumsatz u where u.id = ?',
            [$kontoumsatzId],
        ) ?? throw new \DomainException("Den Kontoumsatz {$kontoumsatzId} gibt es nicht.");

        return (bool) $u->festgeschrieben ? [] : $this->bewerten($u, $this->offeneForderungen(now()->toDateString()), $hoechstens);
    }

    /**
     * Wie viele Vorschläge es je offenem Eingang gibt (für die Liste und die Arbeitsliste).
     *
     * @param  list<\stdClass>  $eingaenge  aus offen()
     * @return array<int, list<array{forderung_id: int, text: string, offen: string, punkte: int, gruende: list<string>}>> kontoumsatz_id => Vorschläge
     */
    public function vorschlaegeFuer(array $eingaenge, int $hoechstens = 3): array
    {
        if ($eingaenge === []) {
            return [];
        }
        $forderungen = $this->offeneForderungen(now()->toDateString());
        $ergebnis = [];
        foreach ($eingaenge as $u) {
            $ergebnis[(int) $u->id] = $u->festgeschrieben ? [] : $this->bewerten($u, $forderungen, $hoechstens);
        }

        return $ergebnis;
    }

    /**
     * Gegenrichtung zu vorschlaege(): offene Eingänge (gebucht, mit Rest), die zu einer Forderung passen, der wahrscheinlichste
     * zuerst; ohne Hinweis nach Datum. Eingänge aus festgeschriebenen Buchungen stehen ohne Punkte dabei (nur von Hand,
     * siehe oben). Für „Zahlung zuordnen …“ am Mitgliedskonto (Verknüpfungen V5, 6.12.2026):
     * „Ich habe am 3.11. überwiesen“ ohne Suche in der Liste. Bewertet wird wie in vorschlaege().
     *
     * @return list<array{kontoumsatz_id: int, text: string, rest: string, punkte: int, gruende: list<string>}>
     */
    public function eingaengeFuer(int $forderungId, int $hoechstens = 30): array
    {
        $forderung = array_values(array_filter($this->offeneForderungen(now()->toDateString()), fn (\stdClass $f): bool => (int) $f->id === $forderungId));
        if ($forderung === []) {
            return [];
        }
        $liste = [];
        foreach ($this->offen(now()->subMonths(18)->toDateString(), now()->toDateString()) as $u) {
            $v = $u->festgeschrieben ? null : ($this->bewerten($u, $forderung, 1)[0] ?? null);
            $liste[] = [
                'kontoumsatz_id' => (int) $u->id,
                'text' => Anzeige::datum((string) $u->buchungstag).' · '.($u->gegenpartei_name ?? 'unbekannt').' · '.Anzeige::euro((string) $u->rest)
                    .($u->verwendungszweck ? ' · '.mb_strimwidth((string) $u->verwendungszweck, 0, 60, '…') : ''),
                'rest' => Betrag::pruefen((string) $u->rest),
                'punkte' => $v['punkte'] ?? 0,
                'gruende' => $v['gruende'] ?? [],
            ];
        }
        usort($liste, fn (array $a, array $b): int => $b['punkte'] <=> $a['punkte']);

        return array_slice($liste, 0, $hoechstens);
    }

    /**
     * Offene Forderungen zur Auswahl von Hand, gefiltert nach Name, Mitgliedsnummer oder Bezug.
     *
     * @return array<int, string> forderung_id => Text mit offenem Betrag
     */
    public function suchen(string $suche, int $hoechstens = 30): array
    {
        $tag = now()->toDateString();
        $suche = self::flach($suche);
        $liste = [];
        foreach ($this->offeneForderungen($tag) as $f) {
            $text = $this->text($f, $tag);
            if ($suche !== '' && ! str_contains(self::flach($text), $suche)) {
                continue;
            }
            $liste[(int) $f->id] = $text.' (offen '.Betrag::pruefen((string) $f->offen).' €)';
            if (count($liste) >= $hoechstens) {
                break;
            }
        }

        return $liste;
    }

    /** Offener Betrag einer Forderung (Betrag minus Gutschriften, gültige Zahlungen und wirksame Ausbuchung, Sicht forderung_stand). */
    public function offenerBetrag(int $forderungId): string
    {
        return Betrag::pruefen((string) DB::selectOne(
            'select offen::text as offen from forderung_stand where forderung_id = ?',
            [$forderungId],
        )?->offen);
    }

    /**
     * @param  list<\stdClass>  $forderungen
     * @return list<array{forderung_id: int, text: string, offen: string, punkte: int, gruende: list<string>}>
     */
    private function bewerten(\stdClass $u, array $forderungen, int $hoechstens): array
    {
        $tag = now()->toDateString();
        $zweck = self::flach((string) $u->verwendungszweck);
        $zahler = self::flach((string) $u->gegenpartei_name);
        $rest = Betrag::cent((string) $u->rest);

        $vorschlaege = [];
        foreach ($forderungen as $f) {
            $punkte = 0;
            $gruende = [];
            if ($f->mitgliedsnummer !== null && $zweck !== '') {
                $nummer = self::flach($this->nummer->anzeigen((int) $f->mitgliedsnummer, $tag));
                if ($nummer !== '' && preg_match('/(^| )'.preg_quote($nummer, '/').'($| )/', $zweck) === 1) {
                    $punkte += 50;
                    $gruende[] = 'Mitgliedsnummer im Verwendungszweck';
                }
            }
            if ($f->rechnungsnummer !== null && $zweck !== '' && str_contains(' '.$zweck.' ', ' '.self::flach((string) $f->rechnungsnummer).' ')) {
                $punkte += 50;
                $gruende[] = 'Rechnungsnummer im Verwendungszweck';
            }
            if ($u->gegenpartei_iban_suchwert !== null && in_array($u->gegenpartei_iban_suchwert, (array) json_decode((string) $f->ibans, true), true)) {
                $punkte += 30;
                $gruende[] = 'IBAN des Zahlers';
            }
            $nachname = self::flach((string) $f->nachname);
            if ($nachname !== '' && (($zahler !== '' && preg_match('/(^| )'.preg_quote($nachname, '/').'($| )/', $zahler) === 1)
                || ($zweck !== '' && preg_match('/(^| )'.preg_quote($nachname, '/').'($| )/', $zweck) === 1))) {
                $punkte += 15;
                $gruende[] = 'Name';
            }
            if ($punkte === 0) {
                continue;
            }
            if (Betrag::cent((string) $f->offen) === $rest) {
                $punkte += 10;
                $gruende[] = 'Betrag passt';
            }
            $vorschlaege[] = [
                'forderung_id' => (int) $f->id,
                'text' => $this->text($f, $tag),
                'offen' => Betrag::pruefen((string) $f->offen),
                'punkte' => $punkte,
                'gruende' => $gruende,
            ];
        }
        usort($vorschlaege, fn (array $a, array $b): int => [$b['punkte'], $a['forderung_id']] <=> [$a['punkte'], $b['forderung_id']]);

        return array_slice($vorschlaege, 0, $hoechstens);
    }

    private function text(\stdClass $f, string $tag): string
    {
        return trim(($f->mitgliedsnummer === null ? '' : $this->nummer->anzeigen((int) $f->mitgliedsnummer, $tag).' ')
            .$f->name.', '.$f->bezug.', fällig '.Anzeige::datum((string) $f->faellig_am));
    }

    /**
     * Ordnet einen Teil des Eingangs einer Forderung zu.
     *
     * @return int die ID der Zahlung
     */
    public function zuordnen(int $userId, int $kontoumsatzId, int $forderungId, string $betrag, ?string $kommentar = null): int
    {
        $betrag = Betrag::pruefen($betrag);
        if (Betrag::cent($betrag) <= 0) {
            throw new \DomainException('Der Betrag ist größer als null.');
        }

        return DB::transaction(function () use ($userId, $kontoumsatzId, $forderungId, $betrag, $kommentar): int {
            $u = DB::selectOne(
                'select g.kontoart, exists (select from buchung_kontoumsatz_gueltig b where b.kontoumsatz_id = u.id) as gebucht
                   from kontoumsatz u join geldkonto g on g.id = u.geldkonto_id where u.id = ?',
                [$kontoumsatzId],
            ) ?? throw new \DomainException("Den Kontoumsatz {$kontoumsatzId} gibt es nicht.");
            if ($u->gebucht !== true) {
                throw new \DomainException('Den Eingang zuerst im Kassenbuch buchen, dann zuordnen.');
            }
            // Lastschriften laufen über den Lastschriftlauf (Sammelgutschrift, I47), nicht über diese Zuordnung
            if (DB::table('forderung_stand')->where('forderung_id', $forderungId)->whereNotNull('laufstatus')->exists()) {
                throw new \DomainException('Diese Forderung steht in einem offenen Lastschriftlauf.');
            }

            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Zahlung zuordnen', "Kontoumsatz {$kontoumsatzId}", $kommentar);

            return (int) DB::selectOne(
                'insert into zahlung (forderung_id, kontoumsatz_id, betrag, zahlweg, zugeordnet_von) values (?, ?, ?, ?, ?) returning id',
                [$forderungId, $kontoumsatzId, $betrag, $u->kontoart === 'Barkasse' ? 'bar' : 'ueberweisung', $userId],
            )->id;
        });
    }

    /** Hebt eine falsche Zuordnung mit Grund auf; Lastschriftzahlungen gehen über die Rücklastschrift. */
    public function aufheben(int $userId, int $zahlungId, string $grund): void
    {
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        DB::transaction(function () use ($userId, $zahlungId, $grund): void {
            $z = DB::selectOne('select zahlweg, z.aufgehoben_am is not null as aufgehoben from zahlung z where z.id = ?', [$zahlungId])
                ?? throw new \DomainException("Die Zahlung {$zahlungId} gibt es nicht.");
            if ($z->zahlweg === 'lastschrift') {
                throw new \DomainException('Eine Lastschriftzahlung wird als Rücklastschrift erfasst (Beiträge & Lastschrift › Lastschrift).');
            }
            if ($z->aufgehoben === true) {
                throw new \DomainException('Diese Zuordnung ist schon aufgehoben.');
            }
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Zahlung aufheben', "Zahlung {$zahlungId}", trim($grund));
            DB::table('zahlung')->where('id', $zahlungId)
                ->update(['aufgehoben_am' => DB::raw('now()'), 'aufgehoben_von' => $userId, 'aufhebungsgrund' => trim($grund)]);
        });
    }

    /**
     * Zuordnungen der genannten Eingänge.
     *
     * @param  list<int>  $kontoumsatzIds
     * @return array<int, list<\stdClass>> Kontoumsatz => id, forderung_id, betrag, zahlweg, guthaben_id, bezug, schuldner_partner_id, aufgehoben
     */
    public function zuordnungen(array $kontoumsatzIds): array
    {
        return self::jeUmsatz(DB::select(
            'select z.kontoumsatz_id, z.id, z.forderung_id, z.betrag::text as betrag, z.zahlweg, z.guthaben_id, f.bezug, f.schuldner_partner_id,
                    z.aufgehoben_am is not null as aufgehoben, z.aufgehoben_am, z.aufgehoben_von, z.aufhebungsgrund
               from zahlung z join forderung f on f.id = z.forderung_id where z.kontoumsatz_id = any (?::bigint[]) order by z.id',
            ['{'.implode(',', $kontoumsatzIds).'}'],
        ));
    }

    /**
     * Was aus einem Eingang geworden ist, kurz für die Buchungsansicht im Kassenbuch (27.11.2026): der noch nicht
     * zugeordnete Rest und je gültiger Zahlung und je Guthaben ein Text wie „Erika Muster, Beitrag 2027: 30,00 €“.
     * Null bei Ausgängen; die werden nie einer Forderung zugeordnet.
     *
     * @return array{rest: string, texte: list<string>}|null
     */
    public function stand(int $kontoumsatzId): ?array
    {
        $tag = now()->toDateString();
        $u = DB::selectOne('select (u.betrag - kontoumsatz_vergeben(u.id))::text as rest, u.betrag > 0 as eingang from kontoumsatz u where u.id = ?', [$kontoumsatzId]);
        if ($u === null || $u->eingang !== true) {
            return null;
        }
        $name = "coalesce((select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = %1\$s and n.gueltig @> ?::date),
                          (select o.name from organisationsname o where o.partner_id = %1\$s and o.gueltig @> ?::date))";
        $texte = array_map(fn (\stdClass $z): string => trim($z->name.', '.$z->bezug, ', ').': '.Anzeige::euro($z->betrag), DB::select(
            'select f.bezug, z.betrag::text as betrag, '.sprintf($name, 'f.schuldner_partner_id').' as name
               from zahlung z join forderung f on f.id = z.forderung_id
              where z.kontoumsatz_id = ? and z.aufgehoben_am is null and z.guthaben_id is null order by z.id',
            [$tag, $tag, $kontoumsatzId],
        ));
        foreach (DB::select('select g.betrag::text as betrag, '.sprintf($name, 'g.partner_id').' as name
               from guthaben g where g.kontoumsatz_id = ? and g.aufgehoben_am is null order by g.id', [$tag, $tag, $kontoumsatzId]) as $g) {
            $texte[] = 'Guthaben '.$g->name.': '.Anzeige::euro($g->betrag);
        }

        return ['rest' => Betrag::pruefen((string) $u->rest), 'texte' => array_values($texte)];
    }

    /**
     * Guthaben aus den genannten Eingängen (Überzahlung, 7.10).
     *
     * @param  list<int>  $kontoumsatzIds
     * @return array<int, list<\stdClass>> Kontoumsatz => id, partner_id, betrag, rest, aufgehoben (mit _am, _von, aufhebungsgrund)
     */
    public function guthaben(array $kontoumsatzIds): array
    {
        return self::jeUmsatz(DB::select(
            'select g.kontoumsatz_id, g.id, g.partner_id, g.betrag::text as betrag, guthaben_rest(g.id)::text as rest,
                    g.aufgehoben_am is not null as aufgehoben, g.aufgehoben_am, g.aufgehoben_von, g.aufhebungsgrund
               from guthaben g where g.kontoumsatz_id = any (?::bigint[]) order by g.id',
            ['{'.implode(',', $kontoumsatzIds).'}'],
        ));
    }

    /**
     * @param  array<int, \stdClass>  $zeilen
     * @return array<int, list<\stdClass>>
     */
    private static function jeUmsatz(array $zeilen): array
    {
        $je = [];
        foreach ($zeilen as $z) {
            $je[(int) $z->kontoumsatz_id][] = $z;
        }

        return $je;
    }

    /**
     * Offene Forderungen mit Schuldnername, Nachname, Mitgliedsnummer und den IBANs des Schuldners.
     *
     * @return list<\stdClass>
     */
    private function offeneForderungen(string $tag): array
    {
        return array_values(DB::select(
            "select * from (
                select f.id, f.bezug, f.faellig_am::text as faellig_am, ms.mitgliedsnummer,
                       (select r.nummer from rechnung r where r.forderung_id = f.id) as rechnungsnummer,
                       s.offen::text as offen,
                       coalesce((select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = f.schuldner_partner_id and n.gueltig @> ?::date),
                                (select o.name from organisationsname o where o.partner_id = f.schuldner_partner_id and o.gueltig @> ?::date)) as name,
                       coalesce((select n.nachname from personenname n where n.partner_id = f.schuldner_partner_id and n.gueltig @> ?::date),
                                (select o.name from organisationsname o where o.partner_id = f.schuldner_partner_id and o.gueltig @> ?::date)) as nachname,
                       coalesce((select json_agg(distinct bz.iban_suchwert) from bankverbindung b join bankverbindung_zustand bz on bz.bankverbindung_id = b.id
                                  where b.partner_id = f.schuldner_partner_id), '[]')::text as ibans
                  from forderung f join forderung_stand s on s.forderung_id = f.id left join mitgliedschaft ms on ms.id = f.mitgliedschaft_id
                 where s.laufstatus is null
             ) o where o.offen::numeric > 0 order by o.faellig_am, o.id",
            [$tag, $tag, $tag, $tag],
        ));
    }

    /** Kleinbuchstaben, Umlaute ausgeschrieben, nur Buchstaben, Ziffern und Leerzeichen. */
    private static function flach(string $text): string
    {
        $text = mb_strtolower(strtr($text, ['Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']));

        return trim((string) preg_replace('/[^0-9a-z]+/', ' ', $text));
    }
}
