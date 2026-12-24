<?php

declare(strict_types=1);

namespace App\Ruecklagen;

use App\Berichte\Steuerauswertung;
use App\Kassenbuch\Geschaeftsjahre;
use App\Partner\Darstellung;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\AnkerMitZustand;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Rücklagen nach § 62 AO (Fachkonzept 10.9). Einziger Weg, auf dem Rücklagen geschrieben werden.
 *
 * Eine Rücklage ist eine Zweckbindung, kein Konto: Geld bewegt sich nur im Kassenbuch. Hier steht, welcher Teil des
 * Vermögens wofür gebunden ist. Der Stand ist die Summe der Bewegungen (Eröffnung, Bildung, Auflösung, Storno).
 *
 * Was das Gesetz verlangt, prüft Fundus als Warnung, nicht als Sperre, weil die Kasse die Lage oft besser kennt
 * (Vorgaben aus dem Plan, 24.11.2026):
 *   - Bildung spätestens bis zum Ende des zweiten Jahres nach dem Zufluss (§ 62 Abs. 2 AO),
 *   - freie Rücklage höchstens bis zum Höchstbetrag (§ 62 Abs. 1 Nr. 3 AO), den Fundus auch als Betrag vorschlägt,
 *   - zusammen nicht mehr gebunden als Geld vorhanden ist,
 *   - Zweckrücklage nicht über „Verwendung geplant bis“ hinaus stehen lassen (Arbeitsliste).
 * Was nie verletzt sein darf (Vorzeichen, Beschluss bei Bildung, kein negativer Stand), prüft die Datenbank.
 */
final class Ruecklagen extends AnkerMitZustand
{
    /** § 62 Abs. 1 Nr. 3 AO: ein Drittel des Überschusses aus der Vermögensverwaltung … */
    public const float ANTEIL_VERMOEGENSVERWALTUNG = 1 / 3;

    /** … und 10 % der sonstigen zeitnah zu verwendenden Mittel. Gesetzliche Werte, unverändert seit 2000. */
    public const float ANTEIL_SONSTIGE = 0.10;

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Geschaeftsjahre $geschaeftsjahre,
    ) {}

    protected function anker(): string
    {
        return 'ruecklage';
    }

    protected function zustandsspalten(): array
    {
        return ['bezeichnung', 'zweck', 'projekt_id', 'beschluss_id', 'verwendung_bis'];
    }

    protected function bezeichnung(): string
    {
        return 'Rücklage';
    }

    /** Funktionsschalter (5.12): Ausgeschaltet bleibt alles Erfasste erhalten, Fundus zeigt Rücklagen aber nicht an. */
    public function eingeschaltet(?string $stichtag = null): bool
    {
        return (bool) $this->parameter->wert('kassenbuch.ruecklagen_aktiv', $stichtag ?? now()->toDateString());
    }

    /**
     * @param  string|null  $verwendungBis  bei Zweckrücklagen Pflicht: bis wann die Mittel verwendet sein sollen
     * @return int die ID der Rücklage
     */
    public function anlegen(Ruecklagenart $art, string $bezeichnung, string $zweck, string $ab, ?int $projektId = null, ?int $beschlussId = null, ?string $verwendungBis = null): int
    {
        return $this->neu(['art' => $art->value], $ab, self::zustand($art, $bezeichnung, $zweck, $projektId, $beschlussId, $verwendungBis));
    }

    public function aendern(int $id, string $ab, string $bezeichnung, string $zweck, ?int $projektId, ?int $beschlussId, ?string $verwendungBis, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        $this->fortschreiben($id, $ab, self::zustand($this->art($id), $bezeichnung, $zweck, $projektId, $beschlussId, $verwendungBis), $folge, $kommentar);
    }

    public function art(int $id): Ruecklagenart
    {
        return Ruecklagenart::from((string) DB::scalar('select art from ruecklage where id = ?', [$id]));
    }

    /**
     * Stand aus der Zeit vor Fundus übernehmen (10.8: „je Rücklage der Stand als Eröffnungsbewegung mit Verweis auf den
     * ursprünglichen Beschluss“). Liegt der Beschluss nicht in Fundus, genügt ein Nachweis als Text.
     */
    public function eroeffnen(int $id, string $stichtag, string $betrag, ?int $beschlussId, ?string $nachweis): void
    {
        $this->bewegen($id, Bewegungsart::Eroeffnung, $stichtag, self::positiv($betrag), $beschlussId, $nachweis, 'Eröffnungsstand erfassen');
    }

    /**
     * Mittel binden. Der Stichtag bestimmt das Geschäftsjahr, aus dessen Mitteln gebildet wird (meist sein letzter Tag,
     * auch wenn der Vorstand erst im Folgejahr beschließt).
     *
     * @return list<string> Warnungen (gespeichert wird trotzdem)
     */
    public function bilden(int $id, string $stichtag, string $betrag, int $beschlussId, ?string $begruendung = null): array
    {
        $jahr = $this->geschaeftsjahre->zumDatum($stichtag);
        if ($jahr === null) {
            throw new \DomainException('Für den '.Darstellung::datum($stichtag).' gibt es kein Geschäftsjahr. Ein Stand aus der Zeit vor Fundus wird als Eröffnung erfasst.');
        }
        $betrag = self::positiv($betrag);
        $this->bewegen($id, Bewegungsart::Bildung, $stichtag, $betrag, $beschlussId, $begruendung, 'Rücklage bilden');

        $warnungen = [];
        $gefasst = (string) DB::scalar('select gefasst_am::text from beschluss where id = ?', [$beschlussId]);
        $frist = (string) DB::scalar("select (?::date + interval '2 years')::date::text", [$jahr->ende]);
        if ($gefasst > $frist) {
            $warnungen[] = "Mittel aus {$jahr->bezeichnung} durften nur bis zum ".Darstellung::datum($frist).' einer Rücklage zugeführt werden (§ 62 Abs. 2 AO); der Beschluss ist vom '.Darstellung::datum($gefasst).'.';
        }
        if ($this->art($id) === Ruecklagenart::Frei) {
            $hoechst = $this->hoechstbetragFrei((int) $jahr->id);
            if ($hoechst['moeglich'] < 0) {
                $warnungen[] = "Die freie Rücklage aus {$jahr->bezeichnung} liegt ".Anzeige::euro(-$hoechst['moeglich']).' über dem Höchstbetrag nach § 62 Abs. 1 Nr. 3 AO.';
            }
        }
        $gebunden = $this->gebunden($stichtag);
        $geld = (float) DB::scalar('select coalesce(sum(geldkonto_bestand(id, ?::date)), 0) from geldkonto', [$stichtag]);
        if ($gebunden > $geld) {
            $warnungen[] = 'Die Rücklagen ('.Anzeige::euro($gebunden).') sind am '.Darstellung::datum($stichtag).' höher als das Geldvermögen ('.Anzeige::euro($geld).').';
        }

        return $warnungen;
    }

    /**
     * Bindung aufheben: weil die Mittel für den Zweck ausgegeben wurden (die Ausgabe steht im Kassenbuch) oder weil der
     * Zweck entfallen ist. Bei Wegfall braucht es einen Beschluss; die Mittel sind dann wieder zeitnah zu verwenden.
     *
     * @param  string  $betrag  positiv; gespeichert wird er mit Minus
     */
    public function aufloesen(int $id, Bewegungsart $art, string $stichtag, string $betrag, ?int $beschlussId, ?string $begruendung = null): void
    {
        if (! in_array($art, [Bewegungsart::AufloesungVerwendung, Bewegungsart::AufloesungWegfall], true)) {
            throw new \InvalidArgumentException('Auflösen geht nur wegen Verwendung oder Wegfall.');
        }
        if ($art === Bewegungsart::AufloesungWegfall && $beschlussId === null) {
            throw new \DomainException('Entfällt der Zweck, entscheidet der Vorstand: Bitte den Beschluss wählen.');
        }
        $this->bewegen($id, $art, $stichtag, '-'.self::positiv($betrag), $beschlussId, $begruendung, 'Rücklage auflösen');
    }

    /** Eine falsch erfasste Bewegung aufheben (G5: nie ändern, nie löschen). */
    public function stornieren(int $bewegungId, string $begruendung): void
    {
        if (trim($begruendung) === '') {
            throw new \DomainException('Ein Storno braucht eine Begründung.');
        }
        $b = DB::selectOne('select * from ruecklage_bewegung where id = ?', [$bewegungId]);
        if ($b === null) {
            throw new \DomainException('Die Bewegung gibt es nicht.');
        }
        if (DB::table('ruecklage_bewegung')->where('storno_von', $bewegungId)->exists()) {
            throw new \DomainException('Die Bewegung ist schon storniert.');
        }
        DB::transaction(function () use ($b, $begruendung): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Rücklagenbewegung stornieren', kommentar: $begruendung);
            DB::insert(
                "insert into ruecklage_bewegung (ruecklage_id, art, stichtag, betrag, storno_von, begruendung, erfasst_von)
                 values (?, 'storno', ?, -?::numeric, ?, ?, ?)",
                [$b->ruecklage_id, $b->stichtag, $b->betrag, $b->id, trim($begruendung), Auth::id()],
            );
        });
    }

    /** Stand am Ende eines Tages, als Dezimaltext */
    public function stand(int $id, string $stichtag): string
    {
        return (string) DB::scalar('select ruecklage_stand(?, ?::date)::text', [$id, $stichtag]);
    }

    /** Summe aller Rücklagen am Ende eines Tages */
    public function gebunden(string $stichtag): float
    {
        return round((float) DB::scalar('select coalesce(sum(betrag), 0) from ruecklage_bewegung where stichtag <= ?::date', [$stichtag]), 2);
    }

    /**
     * Bewegungen einer Rücklage, älteste zuerst, mit Beschlussnummer und ob sie storniert ist.
     *
     * @return list<\stdClass> id, art, stichtag, betrag, beschluss, begruendung, storniert, storno_von
     */
    public function bewegungen(int $id): array
    {
        return array_values(DB::select(
            'select r.id, r.art, r.stichtag::text, r.betrag::text, bs.nummer as beschluss, r.begruendung, r.storno_von,
                    exists (select from ruecklage_bewegung s where s.storno_von = r.id) as storniert
               from ruecklage_bewegung r left join beschluss bs on bs.id = r.beschluss_id
              where r.ruecklage_id = ? order by r.stichtag, r.id',
            [$id],
        ));
    }

    /**
     * Vorschlag beim Auflösen wegen Verwendung (24.11.2026, Entscheidung „Vorschlag aus Projektausgaben“): Ist die
     * Rücklage einem Projekt zugeordnet, die Ausgaben des Projekts seit der ersten Bindung bis zum Stichtag, abzüglich
     * dessen, was deswegen schon aufgelöst ist, höchstens der Stand. Ohne Projekt null (die Kasse trägt den Betrag ein).
     */
    public function vorschlagAufloesung(int $id, string $stichtag): ?string
    {
        $projektId = $this->amOderDanach($id, $stichtag)->projekt_id ?? $this->am($id, now()->toDateString())->projekt_id ?? null;
        $beginn = DB::scalar("select min(stichtag)::text from ruecklage_bewegung where ruecklage_id = ? and art in ('eroeffnung', 'bildung')", [$id]);
        if ($projektId === null || $beginn === null) {
            return null;
        }
        $ausgaben = -(float) DB::scalar(
            'select coalesce(sum(z.betrag), 0) from buchung_zeile z join buchung b on b.id = z.buchung_id
              where z.projekt_id = ? and b.buchungsdatum between ?::date and ?::date and not '.Steuerauswertung::EINNAHME_SQL,
            [$projektId, $beginn, $stichtag],
        );
        $schonAufgeloest = -(float) DB::scalar(
            "select coalesce(sum(r.betrag), 0) from ruecklage_bewegung r left join ruecklage_bewegung o on o.id = r.storno_von
              where r.ruecklage_id = ? and coalesce(o.art, r.art) = 'aufloesung_verwendung'",
            [$id],
        );
        $vorschlag = min((float) $this->stand($id, $stichtag), max(0.0, $ausgaben - $schonAufgeloest));

        return number_format(round($vorschlag, 2), 2, '.', '');
    }

    /**
     * Höchstbetrag der freien Rücklage für ein Geschäftsjahr (§ 62 Abs. 1 Nr. 3 AO, AEAO zu § 62 Nr. 9 und 10):
     * ein Drittel des Überschusses aus der Vermögensverwaltung plus 10 % der sonstigen zeitnah zu verwendenden Mittel
     * (Einnahmen des ideellen Bereichs, Überschüsse aus Zweckbetrieb und wirtschaftlichem Geschäftsbetrieb; Verluste
     * zählen als 0). Was in einem Jahr nicht ausgeschöpft ist, darf in den zwei folgenden Jahren nachgeholt werden.
     * Fundus verbraucht dabei die ältesten Beträge zuerst, damit nichts verfällt. Jahre vor Fundus zählen nicht.
     *
     * 24.11.2026: Fundus gibt eine Empfehlung. „moeglich“ ist der Betrag, den die Maske beim Bilden
     * einer freien Rücklage vorschlägt; negativ heißt überschritten.
     *
     * @return array{jahr: string, vermoegensverwaltung: float, sonstige: float, basis: float, nachholung: float, gebildet: float, moeglich: float}
     */
    public function hoechstbetragFrei(int $geschaeftsjahrId): array
    {
        $jahre = DB::select(
            'select id, bezeichnung from geschaeftsjahr where lower(zeitraum) <= (select lower(zeitraum) from geschaeftsjahr where id = ?) order by lower(zeitraum)',
            [$geschaeftsjahrId],
        );
        $summen = app(Steuerauswertung::class)->summen(array_values(array_map(fn (\stdClass $j): int => (int) $j->id, $jahre)));
        $gebildet = [];
        foreach (DB::select(
            "select g.id as jahr, sum(r.betrag) as betrag
               from ruecklage_bewegung r
               join ruecklage a on a.id = r.ruecklage_id and a.art = 'frei'
               left join ruecklage_bewegung o on o.id = r.storno_von
               join geschaeftsjahr g on g.zeitraum @> r.stichtag
              where coalesce(o.art, r.art) = 'bildung'
              group by g.id",
        ) as $z) {
            $gebildet[(int) $z->jahr] = (float) $z->betrag;
        }

        $toepfe = [];
        $ergebnis = null;
        foreach ($jahre as $i => $j) {
            $id = (int) $j->id;
            $vv = max(0.0, Steuerauswertung::einnahmen($summen, $id, ['vermoegensverwaltung']) + Steuerauswertung::ausgaben($summen, $id, 'vermoegensverwaltung'));
            $sonstige = Steuerauswertung::einnahmen($summen, $id, ['ideell'])
                + max(0.0, Steuerauswertung::einnahmen($summen, $id, ['zweckbetrieb']) + Steuerauswertung::ausgaben($summen, $id, 'zweckbetrieb'))
                + max(0.0, Steuerauswertung::einnahmen($summen, $id, ['wirtschaftlich']) + Steuerauswertung::ausgaben($summen, $id, 'wirtschaftlich'));
            $anteilVv = round($vv * self::ANTEIL_VERMOEGENSVERWALTUNG, 2);
            $anteilSonstige = round($sonstige * self::ANTEIL_SONSTIGE, 2);
            // Nur die Töpfe der zwei Vorjahre bleiben nachholbar
            $toepfe = array_filter($toepfe, fn (int $k): bool => $k >= $i - 2, ARRAY_FILTER_USE_KEY);
            $nachholung = round(array_sum($toepfe), 2);
            $toepfe[$i] = $anteilVv + $anteilSonstige;
            $verbrauch = $gebildet[$id] ?? 0.0;
            $verfuegbar = array_sum($toepfe);
            foreach (array_keys($toepfe) as $k) {
                $weg = min($toepfe[$k], max(0.0, $verbrauch));
                $toepfe[$k] -= $weg;
                $verbrauch -= $weg;
            }
            if ($id === $geschaeftsjahrId) {
                $ergebnis = [
                    'jahr' => (string) $j->bezeichnung,
                    'vermoegensverwaltung' => $anteilVv,
                    'sonstige' => $anteilSonstige,
                    'basis' => round($anteilVv + $anteilSonstige, 2),
                    'nachholung' => $nachholung,
                    'gebildet' => round($gebildet[$id] ?? 0.0, 2),
                    'moeglich' => round($verfuegbar - ($gebildet[$id] ?? 0.0), 2),
                ];
            }
        }
        if ($ergebnis === null) {
            throw new \DomainException('Das Geschäftsjahr gibt es nicht.');
        }

        return $ergebnis;
    }

    /**
     * Die Rechnung zum Höchstbetrag als Satz, für das (i) in der Maske und den Rücklagenspiegel
     *
     * @param  array{jahr: string, vermoegensverwaltung: float, sonstige: float, basis: float, nachholung: float, gebildet: float, moeglich: float}  $h
     */
    public static function rechnung(array $h): string
    {
        return "Höchstbetrag {$h['jahr']}: ⅓ des Überschusses aus der Vermögensverwaltung (".Anzeige::euro($h['vermoegensverwaltung'])
            .') plus 10 % der übrigen Mittel ('.Anzeige::euro($h['sonstige']).')'
            .($h['nachholung'] > 0 ? ', dazu nicht ausgeschöpft aus den zwei Vorjahren '.Anzeige::euro($h['nachholung']) : '')
            .'; schon gebildet '.Anzeige::euro($h['gebildet']).'.';
    }

    /**
     * Zweckrücklagen, deren geplante Verwendung vorbei ist, die aber noch Mittel binden (Arbeitsliste auf der Startseite):
     * Das Finanzamt erwartet, dass sie verwendet oder aufgelöst werden.
     *
     * @return list<int> IDs
     */
    public function ueberfaellig(string $heute): array
    {
        return array_values(array_map(fn (\stdClass $z): int => (int) $z->id, DB::select(
            "select r.id from ruecklage r
               join ruecklage_zustand z on z.ruecklage_id = r.id and z.gueltig @> ?::date
              where r.art = 'zweck' and z.verwendung_bis < ?::date and ruecklage_stand(r.id, ?::date) > 0",
            [$heute, $heute, $heute],
        )));
    }

    /**
     * Rücklagenspiegel eines Geschäftsjahres (10.10): je Rücklage Anfangsstand, Bildung, Auflösung, Endstand und die
     * Beschlüsse der Bewegungen im Jahr. Ein Storno zählt zur Spalte der aufgehobenen Bewegung, eine Eröffnung zum
     * Anfangsstand (sie ist der Stand aus der Zeit vor Fundus).
     *
     * @return list<\stdClass> id, bezeichnung, art, anfang, bildung, aufloesung, ende, beschluesse
     */
    public function spiegel(string $beginn, string $ende): array
    {
        return array_values(DB::select(
            "with b as (
                 select r.ruecklage_id, r.stichtag, r.betrag, coalesce(o.art, r.art) as art, r.beschluss_id
                   from ruecklage_bewegung r left join ruecklage_bewegung o on o.id = r.storno_von
             )
             select a.id, a.art,
                    (select z.bezeichnung from ruecklage_zustand z where z.ruecklage_id = a.id
                      order by (z.gueltig @> ?::date) desc, lower(z.gueltig) desc limit 1) as bezeichnung,
                    coalesce(sum(b.betrag) filter (where b.stichtag < ?::date or b.art = 'eroeffnung'), 0)::text as anfang,
                    coalesce(sum(b.betrag) filter (where b.stichtag >= ?::date and b.art = 'bildung'), 0)::text as bildung,
                    coalesce(sum(b.betrag) filter (where b.stichtag >= ?::date and b.art like 'aufloesung%'), 0)::text as aufloesung,
                    coalesce(sum(b.betrag), 0)::text as ende,
                    string_agg(distinct bs.nummer, ', ') filter (where b.stichtag >= ?::date) as beschluesse
               from ruecklage a
               join b on b.ruecklage_id = a.id and b.stichtag <= ?::date
               left join beschluss bs on bs.id = b.beschluss_id
              group by a.id, a.art
              order by a.art, bezeichnung",
            [$ende, $beginn, $beginn, $beginn, $beginn, $ende],
        ));
    }

    /**
     * Zuführungen und Auflösungen je Geschäftsjahr, für die Mittelverwendungsrechnung. Eröffnungen zählen nicht: Sie
     * binden Mittel aus der Zeit vor Fundus.
     *
     * @return array<int, array{zufuehrung: float, aufloesung: float}> Geschäftsjahr-ID => Beträge (Auflösung negativ)
     */
    public function jeGeschaeftsjahr(): array
    {
        $ergebnis = [];
        foreach (DB::select(
            "select g.id as jahr,
                    coalesce(sum(r.betrag) filter (where coalesce(o.art, r.art) = 'bildung'), 0) as zufuehrung,
                    coalesce(sum(r.betrag) filter (where coalesce(o.art, r.art) like 'aufloesung%'), 0) as aufloesung
               from ruecklage_bewegung r
               left join ruecklage_bewegung o on o.id = r.storno_von
               join geschaeftsjahr g on g.zeitraum @> r.stichtag
              group by g.id",
        ) as $z) {
            $ergebnis[(int) $z->jahr] = ['zufuehrung' => round((float) $z->zufuehrung, 2), 'aufloesung' => round((float) $z->aufloesung, 2)];
        }

        return $ergebnis;
    }

    private function bewegen(int $id, Bewegungsart $art, string $stichtag, string $betrag, ?int $beschlussId, ?string $begruendung, string $vorgang): void
    {
        DB::transaction(function () use ($id, $art, $stichtag, $betrag, $beschlussId, $begruendung, $vorgang): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, $vorgang, kommentar: $begruendung);
            DB::insert(
                'insert into ruecklage_bewegung (ruecklage_id, art, stichtag, betrag, beschluss_id, begruendung, erfasst_von) values (?, ?, ?, ?, ?, ?, ?)',
                [$id, $art->value, $stichtag, $betrag, $beschlussId, self::leerAlsNull($begruendung), Auth::id()],
            );
        });
    }

    /** @return array<string, mixed> */
    private static function zustand(Ruecklagenart $art, string $bezeichnung, string $zweck, ?int $projektId, ?int $beschlussId, ?string $verwendungBis): array
    {
        if (trim($bezeichnung) === '' || trim($zweck) === '') {
            throw new \DomainException('Die Rücklage braucht Bezeichnung und Zweck.');
        }
        if ($art === Ruecklagenart::Zweck && ($verwendungBis === null || $verwendungBis === '')) {
            throw new \DomainException('Eine Zweckrücklage braucht eine Zeitvorstellung: Bis wann sollen die Mittel verwendet sein?');
        }

        return [
            'bezeichnung' => trim($bezeichnung),
            'zweck' => trim($zweck),
            'projekt_id' => $projektId,
            'beschluss_id' => $beschlussId,
            'verwendung_bis' => $verwendungBis === '' ? null : $verwendungBis,
        ];
    }

    private static function positiv(string $betrag): string
    {
        $betrag = trim(str_replace(',', '.', $betrag));
        if (! is_numeric($betrag) || (float) $betrag <= 0) {
            throw new \DomainException('Der Betrag muss größer als 0 sein.');
        }

        return number_format(round((float) $betrag, 2), 2, '.', '');
    }

    private static function leerAlsNull(?string $text): ?string
    {
        return $text === null || trim($text) === '' ? null : trim($text);
    }
}
