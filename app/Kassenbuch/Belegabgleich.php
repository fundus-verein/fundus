<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Support\Anzeige;
use App\Support\Iban;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Beleg und Kontoumsatz zusammenbringen (Fachkonzept 10.6.1, 10.7 Schritt 4; 21.11.2026: Vorschläge von beiden
 * Seiten, Kategorie aus früheren Buchungen).
 *
 * Alles hier sind feste Regeln, keine KI. Fundus schlägt nur vor; verknüpft und gebucht wird erst, wenn die Kasse
 * bestätigt (I35).
 *
 * Passt ein Umsatz zu einem Beleg?
 *   - Der Betrag muss auf den Cent gleich sein (ohne Vorzeichen: eine Rechnung über 84,50 € passt zur Abbuchung -84,50 €).
 *   - Der Buchungstag liegt im Zeitfenster: eine Woche vor bis „kassenbuch.belegabgleich_tage“ nach dem Belegdatum
 *     (Lastschrift und Vorkasse können vor dem Rechnungsdatum abgebucht werden).
 *   - Dazu zählen Merkmale: Rechnungsnummer oder Zahlungsreferenz im Verwendungszweck (3), gleiche IBAN (3), Name des
 *     Ausstellers in der Gegenpartei (2), höchstens zwei Wochen Abstand (1).
 *   - Vorgeschlagen wird ab 2 Punkten. Nur Betrag und Zeitraum reichen allein nur, wenn es genau einen Kandidaten gibt;
 *     der Vorschlag sagt das dann ausdrücklich.
 *
 * Ein Umsatz, dessen Buchung schon einen Rechnungs- oder Quittungsbeleg hat, ist kein Kandidat mehr. Ein Kontoauszug
 * als Beleg zählt dabei nicht: Er belegt viele Buchungen, und die Rechnung kommt trotzdem noch dazu.
 */
final class Belegabgleich
{
    /** Eine Woche vor dem Belegdatum zählt immer mit (Lastschrift, Vorkasse) */
    private const int TAGE_DAVOR = 7;

    /** Ab so vielen Punkten ist es ein Vorschlag */
    private const int SCHWELLE = 2;

    /** Wörter, die in fast jedem Firmennamen stehen und nichts unterscheiden */
    private const array FUELLWOERTER = ['gmbh', 'mbh', 'ag', 'kg', 'ohg', 'ug', 'gbr', 'e.v.', 'ev', 'eg', 'co', 'und', 'der', 'die', 'das', 'für', 'fuer', 'von'];

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /**
     * Kontoumsätze, die zu den Angaben eines Belegs passen, bester zuerst.
     *
     * @param  array{betrag?: ?string, belegdatum?: ?string, iban?: ?string, iban_suchwert?: ?string, rechnungsnummer?: ?string, zahlungsreferenz?: ?string, aussteller?: ?string}  $angaben
     * @return list<array{id: int, buchung_id: ?int, text: string, punkte: int, gruende: list<string>}>
     */
    public function umsaetze(array $angaben): array
    {
        $betrag = $angaben['betrag'] ?? null;
        $datum = $angaben['belegdatum'] ?? null;
        if ($betrag === null || $datum === null || Betrag::cent($betrag) === 0) {
            return [];
        }
        $cent = abs(Betrag::cent($betrag));
        $tage = $this->tage();

        $kandidaten = DB::table('kontoumsatz as k')
            ->leftJoin('buchung_kontoumsatz_gueltig as bk', 'bk.kontoumsatz_id', '=', 'k.id')
            ->whereRaw('abs(k.betrag) = ?', [Betrag::euro($cent)])
            ->whereRaw('k.buchungstag between ?::date - ?::integer and ?::date + ?::integer', [$datum, self::TAGE_DAVOR, $datum, $tage])
            ->where(fn ($q) => $q->whereNull('bk.buchung_id')->orWhereNotExists(fn ($u) => $u->from('belegverknuepfung as v')
                ->join('beleg as b', 'b.id', '=', 'v.beleg_id')
                ->whereColumn('v.buchung_id', 'bk.buchung_id')->whereNull('b.storniert_am')->where('b.belegart', '<>', 'kontoauszug')))
            ->orderBy('k.buchungstag')->limit(50)
            ->select(['k.id', 'k.buchungstag', 'k.betrag', 'k.gegenpartei_name', 'k.gegenpartei_iban_suchwert', 'k.verwendungszweck', 'bk.buchung_id'])
            // Bezeichnung des Kontos, wie sie am Buchungstag hieß
            ->selectRaw('(select z.bezeichnung from geldkonto_zustand z where z.geldkonto_id = k.geldkonto_id
                           order by z.gueltig @> k.buchungstag desc, lower(z.gueltig) desc limit 1) as konto')
            ->get()
            ->all();

        $ergebnis = [];
        foreach ($kandidaten as $k) {
            [$punkte, $gruende] = $this->bewerten($angaben, (string) $k->buchungstag, $datum, $k->gegenpartei_iban_suchwert, $k->gegenpartei_name, $k->verwendungszweck);
            $ergebnis[] = [
                'id' => (int) $k->id,
                'buchung_id' => $k->buchung_id === null ? null : (int) $k->buchung_id,
                'text' => implode(' · ', array_filter([
                    Anzeige::datum((string) $k->buchungstag), $k->konto, Anzeige::euro((string) $k->betrag),
                    $k->gegenpartei_name, $k->verwendungszweck === null ? null : mb_strimwidth((string) $k->verwendungszweck, 0, 60, '…'),
                    $k->buchung_id === null ? 'offen' : 'gebucht (Nr. '.$k->buchung_id.')',
                ])),
                'punkte' => $punkte,
                'gruende' => $gruende,
            ];
        }

        return $this->auswaehlen($ergebnis);
    }

    /**
     * Kontoumsätze zu einem erfassten Beleg (Belegliste).
     *
     * @return list<array{id: int, buchung_id: ?int, text: string, punkte: int, gruende: list<string>}>
     */
    public function umsaetzeZumBeleg(int $belegId): array
    {
        $beleg = DB::table('beleg')->where('id', $belegId)->first();
        if (! $beleg instanceof \stdClass || $beleg->storniert_am !== null || $beleg->betrag === null) {
            return [];
        }

        return $this->umsaetze([
            'betrag' => (string) $beleg->betrag,
            'belegdatum' => (string) $beleg->belegdatum,
            'iban_suchwert' => $beleg->iban_suchwert,
            'rechnungsnummer' => $beleg->rechnungsnummer,
            'aussteller' => $beleg->aussteller,
        ]);
    }

    /**
     * Belege ohne Buchung zu mehreren Umsätzen, die zusammen eine Zahlung sind (Fachkonzept 10.7,
     * „Gemeinsam buchen“): Wegen eines Überweisungslimits geht eine Rechnung über 3.500 € als 1.500 € und
     * 2.000 € raus (24.11.2026). Gesucht wird darum mit der Summe der Beträge. Als Tag zählt der
     * letzte Umsatz, denn erst dann ist die Zahlung vollständig; Gegenpartei und Verwendungszweck kommen
     * ebenfalls vom letzten Umsatz.
     *
     * @param  list<int>  $umsatzIds
     * @return list<array{id: int, buchung_id: ?int, text: string, punkte: int, gruende: list<string>}>
     */
    public function belegeZuUmsaetzen(array $umsatzIds): array
    {
        $umsaetze = DB::table('kontoumsatz')->whereIn('id', $umsatzIds)->orderBy('buchungstag')->orderBy('id')->get();
        $u = $umsaetze->last();
        if (! $u instanceof \stdClass) {
            return [];
        }
        $summe = Betrag::euro((int) $umsaetze->sum(fn (\stdClass $umsatz): int => Betrag::cent((string) $umsatz->betrag)));
        $tage = $this->tage();
        $belege = DB::table('beleg as g')->join('belegart as a', 'a.schluessel', '=', 'g.belegart')
            ->whereNull('g.storniert_am')->whereNotNull('g.betrag')
            ->whereRaw('abs(g.betrag) = abs(?::numeric)', [$summe])
            ->whereRaw('g.belegdatum between ?::date - ?::integer and ?::date + ?::integer', [$u->buchungstag, $tage, $u->buchungstag, self::TAGE_DAVOR])
            ->whereNotExists(fn ($q) => $q->from('belegverknuepfung as v')->whereColumn('v.beleg_id', 'g.id'))
            ->orderByDesc('g.belegdatum')->limit(50)
            ->select(['g.id', 'g.belegdatum', 'g.aussteller', 'g.rechnungsnummer', 'g.iban_suchwert'])->selectRaw(Belege::ANZEIGE_SQL.' as anzeige')
            ->get()
            ->all();

        $ergebnis = [];
        foreach ($belege as $g) {
            [$punkte, $gruende] = $this->bewerten(
                ['iban_suchwert' => $g->iban_suchwert, 'rechnungsnummer' => $g->rechnungsnummer, 'aussteller' => $g->aussteller],
                (string) $u->buchungstag, (string) $g->belegdatum, $u->gegenpartei_iban_suchwert, $u->gegenpartei_name, $u->verwendungszweck,
            );
            $ergebnis[] = [
                'id' => (int) $g->id,
                'buchung_id' => null,
                'text' => (string) $g->anzeige,
                'punkte' => $punkte,
                'gruende' => $gruende,
            ];
        }

        return $this->auswaehlen($ergebnis);
    }

    /**
     * Belege zu einer Buchung: alles, was zu einem ihrer Umsätze oder zu ihrer Summe passt (Kassenbuch „Beleg zuordnen“).
     *
     * @return list<array{id: int, buchung_id: ?int, text: string, punkte: int, gruende: list<string>}>
     */
    public function belegeZurBuchung(int $buchungId): array
    {
        $alle = [];
        $umsaetze = array_values(array_map(intval(...), DB::table('buchung_kontoumsatz_gueltig')->where('buchung_id', $buchungId)->pluck('kontoumsatz_id')->all()));
        // Jeder Umsatz für sich und bei mehreren auch die Summe (gemeinsam gebuchte Teilzahlungen, 10.7)
        $gruppen = array_map(fn (int $umsatz): array => [$umsatz], $umsaetze);
        if (count($umsaetze) > 1) {
            $gruppen[] = $umsaetze;
        }
        foreach ($gruppen as $gruppe) {
            foreach ($this->belegeZuUmsaetzen($gruppe) as $treffer) {
                if (! isset($alle[$treffer['id']]) || $alle[$treffer['id']]['punkte'] < $treffer['punkte']) {
                    $alle[$treffer['id']] = $treffer;
                }
            }
        }
        usort($alle, fn (array $a, array $b): int => $b['punkte'] <=> $a['punkte']);

        return $alle;
    }

    /**
     * Buchungen, die ein Beleg noch belegen kann (10.7 Schritt 4), z. B. alle Buchungen eines Kontos im Zeitraum eines
     * Kontoauszugs. Ohne Storno und stornierte Buchungen, ohne die schon mit diesem Beleg verknüpften; nach Datum.
     *
     * @return array<int, string> Buchung → „Datum · Text · Betrag · Belege“
     */
    public function buchungenZumBeleg(int $belegId, ?int $geldkontoId, string $von, string $bis): array
    {
        $zeilen = DB::table('buchung as b')
            ->where('b.buchungsart', '<>', 'Storno')
            ->whereNotExists(fn ($query) => $query->from('buchung as s')->whereColumn('s.storno_von', 'b.id'))
            ->whereBetween('b.buchungsdatum', [$von, $bis])
            ->when($geldkontoId !== null, fn ($query) => $query->whereExists(fn ($unter) => $unter->from('buchung_kontoumsatz as bk')
                ->join('kontoumsatz as u', 'u.id', '=', 'bk.kontoumsatz_id')
                ->whereColumn('bk.buchung_id', 'b.id')->where('u.geldkonto_id', $geldkontoId)))
            ->whereNotExists(fn ($query) => $query->from('belegverknuepfung as v')->whereColumn('v.buchung_id', 'b.id')->where('v.beleg_id', $belegId))
            ->orderBy('b.buchungsdatum')->orderBy('b.id')
            ->limit(300)
            ->selectRaw("b.id, b.buchungsdatum, b.buchungstext,
                (select sum(u.betrag) from buchung_kontoumsatz bk join kontoumsatz u on u.id = bk.kontoumsatz_id where bk.buchung_id = b.id) as betrag,
                (select string_agg(g.belegnummer, ', ' order by g.belegnummer) from belegverknuepfung v join beleg g on g.id = v.beleg_id
                  where v.buchung_id = b.id and g.storniert_am is null) as belege")
            ->get();

        $auswahl = [];
        foreach ($zeilen as $z) {
            $auswahl[(int) $z->id] = implode(' · ', array_filter([
                Anzeige::datum($z->buchungsdatum),
                mb_strimwidth((string) $z->buchungstext, 0, 60, '…'),
                $z->betrag !== null ? Anzeige::euro($z->betrag) : null,
                $z->belege !== null ? 'Belege: '.$z->belege : 'ohne Beleg',
            ]));
        }

        return $auswahl;
    }

    /**
     * Kategorie aus früheren Buchungen (21.11.2026): die Kategorie, die bei Buchungen an dieselbe IBAN oder mit
     * einem Beleg desselben Ausstellers am häufigsten gewählt wurde (bei Gleichstand die zuletzt gewählte). Sie muss am
     * Stichtag noch gelten. Ohne Vorgeschichte null; dann darf das Sprachmodell vorschlagen.
     */
    public function kategorieAusVorgeschichte(?string $iban, ?string $aussteller, string $stichtag): ?int
    {
        $suchwert = $iban === null || trim($iban) === '' ? null : Iban::suchwert(Geldkonten::ibanOhneLeerzeichen($iban));
        $name = $aussteller === null || trim($aussteller) === '' ? null : mb_strtolower(trim($aussteller));
        if ($suchwert === null && $name === null) {
            return null;
        }

        $zeile = DB::selectOne(
            "select z.buchungskategorie_id as id, count(*) as anzahl, max(b.buchungsdatum) as zuletzt
               from buchung_zeile z
               join buchung b on b.id = z.buchung_id
               join buchungskategorie_zustand kz on kz.buchungskategorie_id = z.buchungskategorie_id and kz.gueltig @> ?::date
              where b.buchungsart <> 'Storno'
                and not exists (select 1 from buchung s where s.storno_von = b.id)
                and (exists (select 1 from buchung_kontoumsatz_gueltig bk join kontoumsatz k on k.id = bk.kontoumsatz_id
                              where bk.buchung_id = b.id and ?::text is not null and k.gegenpartei_iban_suchwert = ?)
                     or exists (select 1 from belegverknuepfung v join beleg g on g.id = v.beleg_id
                                 where v.buchung_id = b.id and g.storniert_am is null
                                   and ((?::text is not null and g.iban_suchwert = ?) or (?::text is not null and lower(btrim(g.aussteller)) = ?))))
              group by z.buchungskategorie_id
              order by anzahl desc, zuletzt desc
              limit 1",
            [$stichtag, $suchwert, $suchwert, $suchwert, $suchwert, $name, $name],
        );

        return $zeile === null ? null : (int) $zeile->id;
    }

    /**
     * Warnungen vor dem Anlegen eines Belegs (10.6.1): doppelte Rechnung und geänderte IBAN. Beides ist ein Hinweis,
     * kein Ausschluss; die Kasse entscheidet.
     *
     * @param  array{betrag?: ?string, belegdatum?: ?string, iban?: ?string, rechnungsnummer?: ?string, aussteller?: ?string}  $angaben
     * @return list<string>
     */
    public function warnungen(array $angaben, ?int $ohneBelegId = null): array
    {
        $warnungen = [];
        $iban = isset($angaben['iban']) && trim((string) $angaben['iban']) !== '' ? Geldkonten::ibanOhneLeerzeichen((string) $angaben['iban']) : null;
        $suchwert = $iban === null ? null : Iban::suchwert($iban);
        $aussteller = isset($angaben['aussteller']) && trim((string) $angaben['aussteller']) !== '' ? trim((string) $angaben['aussteller']) : null;
        $nummer = isset($angaben['rechnungsnummer']) && trim((string) $angaben['rechnungsnummer']) !== '' ? trim((string) $angaben['rechnungsnummer']) : null;

        $belege = DB::table('beleg')->whereNull('storniert_am')->when($ohneBelegId !== null, fn ($q) => $q->where('id', '<>', $ohneBelegId));

        if ($nummer !== null) {
            $doppelt = (clone $belege)->whereRaw('lower(btrim(rechnungsnummer)) = lower(?)', [$nummer])
                ->where(fn ($q) => $q->when($suchwert !== null, fn ($q) => $q->orWhere('iban_suchwert', $suchwert))
                    ->when($aussteller !== null, fn ($q) => $q->orWhereRaw('lower(btrim(aussteller)) = lower(?)', [$aussteller]))
                    ->when($suchwert === null && $aussteller === null, fn ($q) => $q->orWhereRaw('true')))
                ->value('belegnummer');
            if ($doppelt !== null) {
                $warnungen[] = 'Doppelte Rechnung? Beleg '.$doppelt.' hat dieselbe Rechnungsnummer „'.$nummer.'“.';
            }
        }
        if ($suchwert !== null && isset($angaben['betrag'], $angaben['belegdatum'])) {
            $gleich = (clone $belege)->where('iban_suchwert', $suchwert)
                ->whereRaw('abs(betrag) = abs(?::numeric)', [$angaben['betrag']])
                ->whereRaw('belegdatum between ?::date - 30 and ?::date + 30', [$angaben['belegdatum'], $angaben['belegdatum']])
                ->when($nummer !== null, fn ($q) => $q->where(fn ($q) => $q->whereNull('rechnungsnummer')->orWhereRaw('lower(btrim(rechnungsnummer)) <> lower(?)', [$nummer])))
                ->value('belegnummer');
            if ($gleich !== null) {
                $warnungen[] = 'Doppelte Rechnung? Beleg '.$gleich.' hat denselben Betrag an dieselbe IBAN innerhalb von 30 Tagen.';
            }
        }

        // Geänderte IBAN: Früher ging Geld desselben Ausstellers an eine andere IBAN (Schutz vor Rechnungsbetrug)
        if ($suchwert !== null && $aussteller !== null) {
            $frueherBeleg = (clone $belege)->whereRaw('lower(btrim(aussteller)) = lower(?)', [$aussteller])
                ->whereNotNull('iban_suchwert')->where('iban_suchwert', '<>', $suchwert)->exists();
            $frueherUmsatz = DB::table('kontoumsatz')->where('betrag', '<', 0)->whereNotNull('gegenpartei_iban_suchwert')
                ->whereRaw('lower(btrim(gegenpartei_name)) = lower(?)', [$aussteller])
                ->whereNotExists(fn ($q) => $q->from('kontoumsatz as k2')->whereColumn('k2.gegenpartei_name', 'kontoumsatz.gegenpartei_name')
                    ->where('k2.gegenpartei_iban_suchwert', $suchwert))
                ->exists();
            if ($frueherBeleg || $frueherUmsatz) {
                $warnungen[] = 'Geänderte IBAN: An „'.$aussteller.'“ ging bisher Geld an eine andere IBAN. Bitte vor der Zahlung beim Aussteller nachfragen (nicht über die Angaben auf dieser Rechnung).';
            }
        }

        return $warnungen;
    }

    /**
     * @param  array{iban?: ?string, iban_suchwert?: ?string, rechnungsnummer?: ?string, zahlungsreferenz?: ?string, aussteller?: ?string}  $beleg
     * @return array{0: int, 1: list<string>}
     */
    private function bewerten(array $beleg, string $buchungstag, string $belegdatum, ?string $ibanSuchwert, ?string $gegenpartei, ?string $zweck): array
    {
        $punkte = 0;
        $gruende = [];
        $zweckKurz = self::kurz((string) $zweck);
        foreach (['rechnungsnummer' => 'Rechnungsnummer', 'zahlungsreferenz' => 'Zahlungsreferenz'] as $feld => $name) {
            $wert = self::kurz((string) ($beleg[$feld] ?? ''));
            if (strlen($wert) >= 3 && $zweckKurz !== '' && str_contains($zweckKurz, $wert)) {
                $punkte += 3;
                $gruende[] = $name.' im Verwendungszweck';
                break;
            }
        }
        $suchwert = $beleg['iban_suchwert'] ?? (isset($beleg['iban']) && trim((string) $beleg['iban']) !== '' ? Iban::suchwert(Geldkonten::ibanOhneLeerzeichen((string) $beleg['iban'])) : null);
        if ($suchwert !== null && $ibanSuchwert !== null && hash_equals($suchwert, $ibanSuchwert)) {
            $punkte += 3;
            $gruende[] = 'gleiche IBAN';
        }
        if ($this->namePasst($beleg['aussteller'] ?? null, $gegenpartei)) {
            $punkte += 2;
            $gruende[] = 'Name passt';
        }
        if (abs((int) ((strtotime($buchungstag) - strtotime($belegdatum)) / 86400)) <= 14) {
            $punkte += 1;
            $gruende[] = 'zeitnah';
        }

        return [$punkte, $gruende];
    }

    /**
     * Ab der Schwelle vorschlagen; ist sonst genau ein Kandidat da, ihn mit dem Hinweis „nur Betrag und Zeitraum“.
     *
     * @param  list<array{id: int, buchung_id: ?int, text: string, punkte: int, gruende: list<string>}>  $ergebnis
     * @return list<array{id: int, buchung_id: ?int, text: string, punkte: int, gruende: list<string>}>
     */
    private function auswaehlen(array $ergebnis): array
    {
        $vorschlaege = array_values(array_filter($ergebnis, fn (array $e): bool => $e['punkte'] >= self::SCHWELLE));
        if ($vorschlaege === [] && count($ergebnis) === 1) {
            $einziger = $ergebnis[0];
            $einziger['gruende'] = ['nur Betrag und Zeitraum passen'];

            return [$einziger];
        }
        usort($vorschlaege, fn (array $a, array $b): int => $b['punkte'] <=> $a['punkte']);

        return $vorschlaege;
    }

    /** Mindestens ein unterscheidendes Wort des Ausstellers (4+ Zeichen) steht im Namen der Gegenpartei */
    private function namePasst(?string $aussteller, ?string $gegenpartei): bool
    {
        if ($aussteller === null || $gegenpartei === null || trim($aussteller) === '' || trim($gegenpartei) === '') {
            return false;
        }
        $gegen = mb_strtolower($gegenpartei);

        return array_any(preg_split('/[\s,.;:()\/&+-]+/u', mb_strtolower($aussteller)) ?: [], fn (string $wort): bool => mb_strlen($wort) >= 4 && ! in_array($wort, self::FUELLWOERTER, true) && str_contains($gegen, $wort));
    }

    /** Nur Buchstaben und Ziffern, klein: „RE-2027/0042“ findet sich auch als „RE20270042“ im Verwendungszweck */
    private static function kurz(string $text): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($text));
    }

    private function tage(): int
    {
        return (int) $this->parameter->wert('kassenbuch.belegabgleich_tage', now()->toDateString());
    }
}
