<?php

declare(strict_types=1);

namespace App\Spenden;

use App\Beitraege\Guthaben;
use App\Kassenbuch\Betrag;
use App\Kommunikation\Dokumentversand;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Support\Suche\Suchmuster;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Spenden erfassen (Fachkonzept 9.1). Eine Geldspende entsteht aus einer Buchungszeile im Kassenbuch (dort ist das
 * Geld nachweislich eingegangen) oder aus einem umgewidmeten Guthaben, eine Aufwandsspende aus einem angenommenen
 * Verzicht (10.13). Korrektur nur als Storno mit Grund.
 */
final class Spenden
{
    public function __construct(private readonly Vereinsparameter $parameter) {}

    /** @var array<string, string> */
    public const array ARTEN = ['geld' => 'Geld', 'sach' => 'Sache', 'aufwand' => 'Aufwand'];

    /** @var array<string, string> */
    public const array VERMOEGEN = ['privat' => 'Privatvermögen', 'betrieb' => 'Betriebsvermögen', 'keine_angabe' => 'keine Angabe trotz Nachfrage'];

    /** Name zur Person der Zeile „v“ bzw. „s“ als SQL (aktueller, sonst letzter) */
    public const string NAME = '(select pn.anzeigename from partner_name_am(v.partner_id, current_date) pn)';

    /**
     * Einnahmen im Kassenbuch, die noch keine Spende sind; nicht stornierte zuerst die neuesten.
     *
     * @return array<int, string>
     */
    public function buchungszeilen(?string $suche = null): array
    {
        // Suchsprache (V14) über Buchungstext, Zeilentext und Kategorie
        [$suchSql, $suchWerte] = Suchmuster::aus($suche)?->sql(['b.buchungstext', 'z.text',
            '(select string_agg(k.bezeichnung, \' \') from buchungskategorie_zustand k where k.buchungskategorie_id = z.buchungskategorie_id)']) ?? ['true', []];

        return collect(DB::select(
            "select z.id, b.buchungsdatum::text as tag, z.betrag::text as betrag, coalesce(z.text, b.buchungstext) as text,
                    (select k.bezeichnung from buchungskategorie_zustand k where k.buchungskategorie_id = z.buchungskategorie_id and k.gueltig @> b.buchungsdatum) as kategorie
               from buchung_zeile z join buchung b on b.id = z.buchung_id
              where z.betrag > 0 and b.buchungsart = 'Einnahme/Ausgabe' and not exists (select from buchung g where g.storno_von = b.id)
                and not exists (select from spende s where s.buchung_zeile_id = z.id and s.storniert_am is null)
                and {$suchSql}
              order by b.buchungsdatum desc, z.id desc limit 100", $suchWerte))
            ->mapWithKeys(fn (\stdClass $z): array => [(int) $z->id => Anzeige::datum($z->tag).', '.Anzeige::euro($z->betrag).', '.$z->kategorie.': '.$z->text])->all();
    }

    /**
     * IDs der Buchungskategorien, die als Spende gelten (Vereinsparameter „spenden.kategorien“, Bezeichnungen mit Semikolon).
     * Mit einer solchen Kategorie fragt „Umsatz buchen“ gleich nach Spender und Zweckbindung (28.11.2026).
     *
     * @return list<int>
     */
    public function kategorien(string $tag): array
    {
        $namen = array_values(array_filter(array_map('trim', explode(';', (string) $this->parameter->wert('spenden.kategorien', $tag))),
            fn (string $name): bool => $name !== ''));

        return $namen === [] ? [] : array_values(DB::table('buchungskategorie_zustand')->whereIn('bezeichnung', $namen)
            ->whereRaw('gueltig @> ?::date', [$tag])->pluck('buchungskategorie_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    /**
     * Wer hat wohl gespendet? Zuerst die Person früherer Spenden von derselben IBAN, dann die Inhaberin einer Bankverbindung mit
     * dieser IBAN (nur eindeutig), zuletzt frühere Spenden unter demselben Namen der Gegenpartei. Nur ein Vorschlag (I35).
     */
    public function spenderVorschlag(int $kontoumsatzId): ?int
    {
        $u = DB::selectOne('select gegenpartei_iban_suchwert as iban, gegenpartei_name as name from kontoumsatz where id = ?', [$kontoumsatzId]);
        if ($u === null) {
            return null;
        }
        $frueher = fn (string $spalte, string $wert): ?int => ($id = DB::table('spende as s')
            ->join('buchung_kontoumsatz as bk', fn ($j) => $j->whereRaw('bk.buchung_id = (select z.buchung_id from buchung_zeile z where z.id = s.buchung_zeile_id)'))
            ->join('kontoumsatz as k', 'k.id', '=', 'bk.kontoumsatz_id')
            ->whereNull('s.storniert_am')->whereNotNull('s.partner_id')->where('k.id', '<>', $kontoumsatzId)->where('k.'.$spalte, $wert)
            ->orderByDesc('s.datum')->orderByDesc('s.id')->value('s.partner_id')) === null ? null : (int) $id;
        if ($u->iban !== null) {
            if (($id = $frueher('gegenpartei_iban_suchwert', (string) $u->iban)) !== null) {
                return $id;
            }
            $inhaber = DB::table('bankverbindung as b')->join('bankverbindung_zustand as z', 'z.bankverbindung_id', '=', 'b.id')
                ->where('z.iban_suchwert', $u->iban)->distinct()->pluck('b.partner_id');
            if ($inhaber->count() === 1) {
                return (int) $inhaber->first();
            }
        }

        return filled($u->name) ? $frueher('gegenpartei_name', (string) $u->name) : null;
    }

    /**
     * Mit dem Buchen gleich die Spende(n): je Einnahmezeile der Buchung mit Spendenkategorie eine Geldspende (wie ausBuchung).
     *
     * @return list<int> die IDs der Spenden
     */
    public function zurBuchung(int $buchungId, ?int $partnerId, ?int $projektId = null): array
    {
        $tag = (string) DB::table('buchung')->where('id', $buchungId)->value('buchungsdatum');
        $zeilen = DB::table('buchung_zeile')->where('buchung_id', $buchungId)->where('betrag', '>', 0)
            ->whereIn('buchungskategorie_id', $this->kategorien($tag))->orderBy('id')->pluck('id');

        return array_values($zeilen->map(fn (mixed $zeile): int => $this->ausBuchung((int) $zeile, $partnerId, $projektId))->all());
    }

    /**
     * Einnahmezeilen einer Buchung, die noch keine Spende sind (für „Spende erfassen“ im Fenster der Buchung).
     *
     * @return array<int, string>
     */
    public function offeneZeilen(int $buchungId): array
    {
        return collect(DB::select(
            "select z.id, z.betrag::text as betrag, coalesce(z.text, b.buchungstext) as text,
                    (select k.bezeichnung from buchungskategorie_zustand k where k.buchungskategorie_id = z.buchungskategorie_id and k.gueltig @> b.buchungsdatum) as kategorie
               from buchung_zeile z join buchung b on b.id = z.buchung_id
              where b.id = ? and z.betrag > 0 and b.buchungsart = 'Einnahme/Ausgabe'
                and not exists (select from buchung g where g.storno_von = b.id)
                and not exists (select from spende s where s.buchung_zeile_id = z.id and s.storniert_am is null)
              order by z.id", [$buchungId]))
            ->mapWithKeys(fn (\stdClass $z): array => [(int) $z->id => Anzeige::euro($z->betrag).', '.$z->kategorie.': '.$z->text])->all();
    }

    public function ausBuchung(int $buchungszeileId, ?int $partnerId, ?int $projektId = null, ?int $vereinbarungId = null, ?string $bemerkung = null): int
    {
        $z = DB::selectOne('select z.betrag::text as betrag, z.projekt_id, b.buchungsdatum::text as tag from buchung_zeile z join buchung b on b.id = z.buchung_id where z.id = ?', [$buchungszeileId])
            ?? throw new \DomainException('Diese Buchungszeile gibt es nicht.');
        if (! array_key_exists($buchungszeileId, $this->buchungszeilenVon($buchungszeileId))) {
            throw new \DomainException('Diese Buchung ist keine offene Einnahme oder schon als Spende erfasst.');
        }
        if ($vereinbarungId !== null && (int) DB::table('spendenvereinbarung')->where('id', $vereinbarungId)->value('partner_id') !== $partnerId) {
            throw new \DomainException('Die Dauerspende gehört einer anderen Person.');
        }

        return $this->anlegen(['partner_id' => $partnerId, 'art' => 'geld', 'betrag' => $z->betrag, 'datum' => $z->tag, 'projekt_id' => $projektId ?? $z->projekt_id,
            'spendenvereinbarung_id' => $vereinbarungId, 'buchung_zeile_id' => $buchungszeileId, 'bemerkung' => $bemerkung]);
    }

    public function sachspende(int $partnerId, string $datum, string $wert, string $sache, string $wertnachweis, string $vermoegen, ?int $projektId = null): int
    {
        if (Betrag::cent($wert) <= 0) {
            throw new \DomainException('Der Wert muss größer als 0 sein.');
        }

        return $this->anlegen(['partner_id' => $partnerId, 'art' => 'sach', 'betrag' => $wert, 'datum' => $datum, 'projekt_id' => $projektId,
            'sache' => trim($sache), 'wertnachweis' => trim($wertnachweis), 'vermoegen' => $vermoegen]);
    }

    /** @return array<int, string> angenommene Verzichte, die noch keine Spende sind */
    public function verzichte(): array
    {
        return DB::table('auslagenantrag as a')->where('a.art', 'verzicht')->where('a.ergebnis', 'freigegeben')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('spende as s')->whereColumn('s.auslagenantrag_id', 'a.id')->whereNull('s.storniert_am'))
            ->orderBy('a.id')->get(['a.id', 'a.entschieden_am'])
            ->mapWithKeys(fn (\stdClass $a): array => [(int) $a->id => 'Auslagenantrag '.$a->id.' vom '.Anzeige::datum($a->entschieden_am)])->all();
    }

    public function ausVerzicht(int $auslagenantragId): int
    {
        if (! array_key_exists($auslagenantragId, $this->verzichte())) {
            throw new \DomainException('Dieser Verzicht ist nicht angenommen oder schon erfasst.');
        }
        $a = DB::selectOne('select a.partner_id, a.entschieden_am::date::text as tag, (select sum(p.betrag::numeric)::text from auslagenantrag_position p where p.auslagenantrag_id = a.id) as summe
                              from auslagenantrag a where a.id = ?', [$auslagenantragId]);

        return $this->anlegen(['partner_id' => $a->partner_id, 'art' => 'aufwand', 'betrag' => $a->summe, 'datum' => $a->tag, 'auslagenantrag_id' => $auslagenantragId]);
    }

    /** Guthaben als Spende umwidmen (7.10): nur nach Rückfrage bei der Person, darum mit Begründung. */
    public function ausGuthaben(int $guthabenId, string $begruendung): int
    {
        if (trim($begruendung) === '') {
            throw new \DomainException('Bitte festhalten, wann und wie die Person der Umwidmung zugestimmt hat.');
        }

        return DB::transaction(function () use ($guthabenId, $begruendung): int {
            $g = DB::selectOne('select g.partner_id, g.betrag::text as betrag, guthaben_rest(g.id)::text as rest, g.aufgehoben_am, u.buchungstag::text as tag
                                  from guthaben g join kontoumsatz u on u.id = g.kontoumsatz_id where g.id = ?', [$guthabenId]) ?? throw new \DomainException('Dieses Guthaben gibt es nicht.');
            if ($g->aufgehoben_am !== null || Betrag::cent((string) $g->rest) !== Betrag::cent((string) $g->betrag)) {
                throw new \DomainException('Umwidmen geht nur für ein ganzes Guthaben, von dem noch nichts verrechnet ist.');
            }
            app(Guthaben::class)->aufheben((int) Auth::id(), $guthabenId, 'Als Spende umgewidmet: '.trim($begruendung));

            return $this->anlegen(['partner_id' => $g->partner_id, 'art' => 'geld', 'betrag' => $g->betrag, 'datum' => $g->tag, 'guthaben_id' => $guthabenId, 'bemerkung' => trim($begruendung)]);
        });
    }

    /** Dank nach Vorlage in den Ausgang (9.1) */
    public function danken(int $id): void
    {
        $partner = DB::table('spende')->where('id', $id)->whereNull('storniert_am')->value('partner_id') ?? throw new \DomainException('Einer anonymen oder stornierten Spende lässt sich nicht danken.');
        app(Dokumentversand::class)->inAusgang((int) $partner, 'spendendank', []);
    }

    /** Geldspenden der letzten 90 Tage ab dem eingestellten Betrag ohne Dank (Arbeitsliste) */
    public function ohneDank(): int
    {
        $ab = $this->parameter->wert('spenden.dank_ab', now()->toDateString());

        return $ab === null ? 0 : count(array_filter($this->liste(), fn (\stdClass $s): bool => $s->partner_id !== null && $s->storniert_am === null && ! $s->gedankt
            && Betrag::cent((string) $s->betrag) >= Betrag::cent((string) $ab) && $s->datum >= now()->subDays(90)->toDateString()));
    }

    public function stornieren(int $id, string $grund): void
    {
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        DB::transaction(function () use ($id, $grund): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Spende stornieren', kommentar: trim($grund));
            if (DB::table('spende')->where('id', $id)->whereNull('storniert_am')->update(['storniert_am' => now(), 'storniert_von' => Auth::id(), 'storno_grund' => trim($grund)]) === 0) {
                throw new \DomainException('Diese Spende ist schon storniert.');
            }
            app(Verrechnungen::class)->aufheben($id, trim($grund));
        });
    }

    /**
     * Alle Spenden, neueste zuerst; mit Partner nur dessen Spenden (Partneransicht, Abkürzung A7).
     *
     * @return list<\stdClass>
     */
    public function liste(?int $partnerId = null): array
    {
        return array_values(DB::select(
            'select v.*, '.self::NAME.' as name, (select pz.bezeichnung from projekt_zustand pz where pz.projekt_id = v.projekt_id order by lower(pz.gueltig) desc limit 1) as projekt,
                    (select a.nummer from zuwendungsbestaetigung_position p join zuwendungsbestaetigung a on a.id = p.zuwendungsbestaetigung_id
                      where p.spende_id = v.id and a.storniert_am is null) as bestaetigung,
                    exists (select 1 from nachricht n left join nachricht_ausgang a on a.nachricht_id = n.id where n.partner_id = v.partner_id and n.zweck = \'spendendank\' and n.erzeugt_am >= v.erfasst_am and a.entscheidung is distinct from \'verworfen\') as gedankt
               , (select x.buchung_id from spende_verrechnung x where x.spende_id = v.id and not exists (select from buchung b where b.storno_von = x.buchung_id)) as verrechnung
               , (select z.buchung_id from buchung_zeile z where z.id = v.buchung_zeile_id) as buchung_id
               from spende v where ?::bigint is null or v.partner_id = ?::bigint order by v.datum desc, v.id desc', [$partnerId, $partnerId]));
    }

    /** @return array<int, string> */
    private function buchungszeilenVon(int $id): array
    {
        return DB::select("select z.id from buchung_zeile z join buchung b on b.id = z.buchung_id where z.id = ? and z.betrag > 0 and b.buchungsart = 'Einnahme/Ausgabe'
                             and not exists (select from buchung g where g.storno_von = b.id)
                             and not exists (select from spende s where s.buchung_zeile_id = z.id and s.storniert_am is null)", [$id]) === [] ? [] : [$id => ''];
    }

    /** @param  array<string, mixed>  $werte */
    private function anlegen(array $werte): int
    {
        return DB::transaction(function () use ($werte): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Spende erfassen');

            return (int) DB::table('spende')->insertGetId($werte + ['erfasst_von' => Auth::id()]);
        });
    }
}
