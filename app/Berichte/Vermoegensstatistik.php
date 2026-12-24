<?php

declare(strict_types=1);

namespace App\Berichte;

use App\Inventar\Inventarverzeichnis;
use App\Partner\Darstellung;
use Illuminate\Support\Facades\DB;

/**
 * Vermögensstatistik (Fachkonzept 16, 24.11.2026): woher das Geld des Vereins kam und wofür es verwendet wurde.
 *
 *   - Mittelfluss als Sankey: Herkunft (Einnahmen nach Kategorie oder Projekt, Fehlbetrag) → Sphäre → Verwendung
 *     (Ausgaben nach Kategorie oder Projekt, Überschuss),
 *   - Wasserfall vom Anfangs- zum Endbestand: Einnahmen und Ausgaben je Sphäre, übrige Bewegungen, Endbestand durch
 *     Rücklagen und zweckgebundene Spenden gebunden und frei (6.12.2026: Bestand nicht mehr als Durchlauf im
 *     Sankey; 10.12.2026: zweckgebundene Spenden getrennt, {@see Bindungen}),
 *   - über dem Sankey eine Kennzahlzeile „frei verfügbar am Anfang → am Ende“; Überschuss und Fehlbetrag im Sankey sind
 *     nach Rücklagen, zweckgebundenen Spenden und freiem Vermögen aufgeteilt (10.12.2026),
 *   - Geldvermögen je Monatsende als Säulen (Rücklagen, zweckgebundene Spenden, frei),
 *   - dieselben Zahlen als Tabellen (Sphären, Herkunft, Verwendung, Geldkonten, Monatsenden).
 *
 * Gerechnet wird wie im Bericht „Steuer und Finanzen“ (Steuerauswertung): aus den Buchungszeilen der vier Sphären,
 * Einnahme oder Ausgabe nach dem Vorzeichen (bei einem Storno dem der aufgehobenen Zeile), Kategorie mit der
 * Bezeichnung am Buchungstag. Geldtransfers zwischen eigenen Konten und durchlaufende Posten sind keine Sphäre und
 * fehlen darum. Was die Bestände sonst bewegt (ungebuchte Umsätze, Transfers zu nicht gewählten Konten, durchlaufende
 * Posten), steht als „Übrige Zu-/Abgänge“ im Wasserfall, damit Anfangs- und Endbestand mit den Kontoständen
 * übereinstimmen. Mit Filter auf Sphäre oder Projekt gibt es keinen Bestand (ein Projekt hat kein Konto) und darum
 * keinen Wasserfall.
 */
final class Vermoegensstatistik
{
    /** Farben der Sphären: feste Reihenfolge der kategorialen Palette, die Farbe folgt der Sphäre, nie dem Rang */
    public const array FARBEN = ['ideell' => '#2a78d6', 'vermoegensverwaltung' => '#eb6834', 'zweckbetrieb' => '#1baf7a', 'wirtschaftlich' => '#eda100'];

    private const string GRAU = '#8a8a85';

    private const string GEBUNDEN = '#6250d6';

    private const string FREI = '#1baf7a';

    /** Zweckgebundene Spenden: eigene Farbe neben Rücklagen (violett) und frei (grün) */
    private const string SPENDEN = '#c2417e';

    public function __construct(
        private readonly Bindungen $bindungen,
        private readonly Inventarverzeichnis $inventar,
    ) {}

    public function bericht(Vermoegensauswahl $a): Bericht
    {
        $namen = DB::table('sphaere')->pluck('bezeichnung', 'schluessel')->all();
        $sphaeren = $a->sphaeren === [] ? Steuerauswertung::SPHAEREN : array_values(array_intersect(Steuerauswertung::SPHAEREN, $a->sphaeren));
        $zeilen = $this->zeilen($a, $sphaeren);
        [$herkunft, $verwendung] = $this->posten($zeilen, $a);

        $konten = $this->konten($a);
        $anfang = round(array_sum(array_map(fn (\stdClass $k): float => (float) $k->anfang, $konten)), 2);
        $ende = round(array_sum(array_map(fn (\stdClass $k): float => (float) $k->ende, $konten)), 2);
        // Rücklagen und Spenden binden Geld des ganzen Vereins, nicht eines Kontos: gebunden/frei nur ohne Kontenfilter
        $mitBindung = $a->mitBestand() && $a->geldkonten === [];
        $vorher = (string) DB::scalar('select (?::date - 1)::text', [$a->von]);
        $bindungAnfang = $mitBindung ? $this->bindungen->stand($vorher, $anfang) : null;
        $bindungEnde = $mitBindung ? $this->bindungen->stand($a->bis, $ende) : null;
        $reihen = $this->reihen($a);

        $sankey = $this->sankey($a, $sphaeren, $namen, $herkunft, $verwendung, $bindungAnfang, $bindungEnde, $reihen !== []);
        // Ohne Bestand (Filter auf Sphäre oder Projekt) gibt es keinen Weg vom Anfangs- zum Endbestand
        $wasserfall = $a->mitBestand() ? $this->wasserfall($a, $sphaeren, $namen, $zeilen, $anfang, $ende, $bindungEnde, $reihen) : null;
        $monate = $this->monatsenden($a, $mitBindung);

        $tabellen = [
            $this->sphaerentabelle($a, $sphaeren, $namen, $zeilen),
            $this->postentabelle('Herkunft: Einnahmen nach '.($a->gliederung === Vermoegensauswahl::NACH_PROJEKT ? 'Projekt' : 'Kategorie'), $herkunft, $a, true),
            $this->postentabelle('Verwendung: Ausgaben nach '.($a->gliederung === Vermoegensauswahl::NACH_PROJEKT ? 'Projekt' : 'Kategorie'), $verwendung, $a, false),
            $this->kontentabelle($a, $konten, $bindungAnfang, $bindungEnde, $reihen),
            $this->monatstabelle($monate, $reihen),
        ];

        $saeulen = new Balkendiagramm('Geldvermögen je Monatsende',
            $reihen === [] ? [['Geldvermögen', self::FREI]] : array_map(fn (array $r): array => [$r[1], $r[2]], $reihen),
            array_map(fn (array $m): array => [$m['text'], $reihen === [] ? [$m['geld']] : self::teile($m['geld'], $m['bindung'], $reihen)], $monate));

        $zeitraum = Darstellung::datum($a->von).' – '.Darstellung::datum($a->bis);

        return new Bericht('vermoegen', 'Vermögensstatistik', $zeitraum, $tabellen, $this->hinweise($a, $bindungEnde),
            array_values(array_filter([$sankey, $wasserfall, $saeulen])));
    }

    /**
     * Welche Bindungen der Bericht zeigt: Rücklagen nur mit eingeschaltetem Rücklagenmodul, zweckgebundene Spenden nur,
     * wenn es im Zeitraum welche gab; „frei verfügbar“ immer, sobald eine Bindung gezeigt wird. Ohne Bindung (oder mit
     * Kontenfilter) gibt es keine Aufteilung.
     *
     * @return list<array{0: string, 1: string, 2: string}> [Schlüssel in Bindungen::stand(), Bezeichnung, Farbe]
     */
    private function reihen(Vermoegensauswahl $a): array
    {
        if (! $a->mitBestand() || $a->geldkonten !== []) {
            return [];
        }
        $reihen = [];
        if ($this->bindungen->mitRuecklagen($a->bis)) {
            $reihen[] = ['ruecklagen', 'durch Rücklagen gebunden', self::GEBUNDEN];
        }
        $spenden = (bool) DB::scalar("select exists (select from spende where art = 'geld' and projekt_id is not null and storniert_am is null and datum <= ?::date)", [$a->bis]);
        if ($spenden) {
            $reihen[] = ['spenden', 'zweckgebundene Spenden, noch nicht verwendet', self::SPENDEN];
        }

        return $reihen === [] ? [] : [...$reihen, ['frei', 'frei verfügbar', self::FREI]];
    }

    /**
     * Ein Bestand aufgeteilt nach den Reihen, für gestapelte Säulen: Gebundenes nur bis zum Bestand, frei nie negativ.
     *
     * @param  array<string, float>  $stand
     * @param  list<array{0: string, 1: string, 2: string}>  $reihen
     * @return list<float>
     */
    private static function teile(float $geld, array $stand, array $reihen): array
    {
        $rest = max(0.0, $geld);
        $teile = [];
        foreach ($reihen as [$schluessel]) {
            $wert = $schluessel === 'frei' ? $rest : min((float) ($stand[$schluessel] ?? 0.0), $rest);
            $rest = round($rest - $wert, 2);
            $teile[] = round($wert, 2);
        }

        return $teile;
    }

    /**
     * Summen der Buchungszeilen je Sphäre, Posten (Kategorie oder Projekt) und Seite.
     *
     * @param  list<string>  $sphaeren
     * @return list<\stdClass> sphaere, posten (Bezeichnung), ids (Kategorie- bzw. Projekt-IDs mit Komma), einnahme, betrag
     */
    public function zeilen(Vermoegensauswahl $a, array $sphaeren): array
    {
        if ($sphaeren === []) {
            return [];
        }
        $nachProjekt = $a->gliederung === Vermoegensauswahl::NACH_PROJEKT;
        $posten = $nachProjekt ? "coalesce(pz.bezeichnung, case when z.projekt_id is null then 'ohne Projekt' else 'Projekt '||z.projekt_id end)"
            : "coalesce(kz.bezeichnung, 'Kategorie '||z.buchungskategorie_id)";
        $ids = $nachProjekt ? 'coalesce(z.projekt_id, 0)' : 'z.buchungskategorie_id';
        $query = DB::table('buchung_zeile as z')
            ->join('buchung as b', 'b.id', '=', 'z.buchung_id')
            ->leftJoin('buchungskategorie_zustand as kz', fn ($j) => $j->on('kz.buchungskategorie_id', '=', 'z.buchungskategorie_id')->whereRaw('kz.gueltig @> b.buchungsdatum'))
            // Projekt mit seiner jüngsten Bezeichnung: Ein Projekt heißt im Bericht immer gleich
            ->leftJoin(DB::raw('(select distinct on (projekt_id) projekt_id, bezeichnung from projekt_zustand order by projekt_id, upper(gueltig) desc nulls first) as pz'),
                'pz.projekt_id', '=', 'z.projekt_id')
            ->whereIn('z.sphaere', $sphaeren)
            ->when($a->nurFestgeschrieben, fn ($q) => $q->where('b.status', 'festgeschrieben'))
            ->when($a->geldkonten !== [], fn ($q) => $q->whereExists(fn ($u) => $u->selectRaw('1')->from('buchung_kontoumsatz as bk')
                ->join('kontoumsatz as u', 'u.id', '=', 'bk.kontoumsatz_id')
                ->whereColumn('bk.buchung_id', 'b.id')->whereIn('u.geldkonto_id', $a->geldkonten)));
        Steuerauswertung::zeilenEinschraenken($query, [], null, [], $a->projekte, $a->von, $a->bis);

        return array_values($query->selectRaw("z.sphaere, {$posten} as posten, string_agg(distinct ({$ids})::text, ',') as ids, "
            .Steuerauswertung::EINNAHME_SQL.' as einnahme, sum(z.betrag)::text as betrag')
            ->groupByRaw('1, 2, 4')->orderByRaw('2')->get()->all());
    }

    /**
     * Herkunft und Verwendung je Posten, kleine Posten unter „Sonstige“ zusammengefasst. Beträge positiv.
     *
     * @param  list<\stdClass>  $zeilen
     * @return array{0: array<string, array{text: string, ids: list<int>, je: array<string, float>}>, 1: array<string, array{text: string, ids: list<int>, je: array<string, float>}>}
     */
    private function posten(array $zeilen, Vermoegensauswahl $a): array
    {
        return [$this->seite($zeilen, true, $a), $this->seite($zeilen, false, $a)];
    }

    /**
     * Eine Seite (Einnahmen oder Ausgaben) je Posten und Sphäre, absteigend nach Betrag, „Sonstige“ zuletzt.
     *
     * @param  list<\stdClass>  $zeilen
     * @return array<string, array{text: string, ids: list<int>, je: array<string, float>}>
     */
    private function seite(array $zeilen, bool $einnahme, Vermoegensauswahl $a): array
    {
        $posten = [];
        foreach ($zeilen as $z) {
            if ((bool) $z->einnahme !== $einnahme) {
                continue;
            }
            $name = (string) $z->posten;
            $sphaere = (string) $z->sphaere;
            $p = $posten[$name] ?? ['text' => $name, 'ids' => [], 'je' => []];
            $p['ids'] = array_values(array_unique([...$p['ids'], ...array_map(intval(...), explode(',', (string) $z->ids))]));
            $p['je'][$sphaere] = round(($p['je'][$sphaere] ?? 0.0) + ($einnahme ? (float) $z->betrag : -(float) $z->betrag), 2);
            $posten[$name] = $p;
        }

        $gesamt = array_reduce($posten, fn (float $summe, array $p): float => $summe + array_sum($p['je']), 0.0);
        $sonstige = ['text' => $einnahme ? 'Sonstige Einnahmen' : 'Sonstige Ausgaben', 'ids' => [], 'je' => []];
        foreach ($posten as $name => $p) {
            $summe = array_sum($p['je']);
            // Kleine Posten zusammenfassen; ein negativer Saldo (z. B. Erstattung größer als Einnahme) bleibt sichtbar
            if ($gesamt > 0 && $summe >= 0 && $summe / $gesamt * 100 < $a->sonstigeAb) {
                $sonstige['ids'] = [...$sonstige['ids'], ...$p['ids']];
                foreach ($p['je'] as $s => $w) {
                    $sonstige['je'][$s] = round(($sonstige['je'][$s] ?? 0.0) + $w, 2);
                }
                unset($posten[$name]);
            }
        }
        uasort($posten, fn (array $x, array $y): int => array_sum($y['je']) <=> array_sum($x['je']));
        if ($sonstige['je'] !== []) {
            $posten["\u{10FFFF}sonstige"] = $sonstige;
        }

        return $posten;
    }

    /**
     * Mittelfluss ohne Bestand (6.12.2026): Einnahmen → Sphäre → Ausgaben. Was eine Sphäre mehr ausgibt als
     * einnimmt, kommt als „Fehlbetrag aus dem Vermögen“ von links, ein Überschuss geht nach rechts „ins Vermögen“.
     * Wie aus dem Anfangs- der Endbestand wird, zeigt der Wasserfall daneben; so dominiert der Bestand das Bild nicht.
     *
     * Mit Bindungen (10.12.2026) teilen sich Überschuss und Fehlbetrag nach dem, was sich im Zeitraum an
     * Rücklagen und offenen zweckgebundenen Spenden geändert hat: Was die Bindungen wachsen ließ, geht aus dem Überschuss
     * „in Rücklagen“ bzw. „in zweckgeb. Spenden“, der Rest „ins freie Vermögen“; was sie schrumpfen ließ, deckt zuerst den
     * Fehlbetrag. Auf die Sphären verteilt sich das anteilig zu ihrem Überschuss bzw. Fehlbetrag (eine Rechengröße).
     * Was darüber hinaus zwischen gebunden und frei wechselte, nennt die Kennzahlzeile als Umschichtung.
     *
     * @param  list<string>  $sphaeren
     * @param  array<string, string>  $namen
     * @param  array<string, array{text: string, ids: list<int>, je: array<string, float>}>  $herkunft
     * @param  array<string, array{text: string, ids: list<int>, je: array<string, float>}>  $verwendung
     * @param  array{ruecklagen: float, spenden: float, frei: float}|null  $anfang  Bindungen am Vortag des Zeitraums, null ohne Aufteilung
     * @param  array{ruecklagen: float, spenden: float, frei: float}|null  $ende
     * @param  bool  $aufteilen  Überschuss und Fehlbetrag aufteilen; nur, wenn es Rücklagen oder zweckgebundene Spenden gibt
     */
    private function sankey(Vermoegensauswahl $a, array $sphaeren, array $namen, array $herkunft, array $verwendung, ?array $anfang = null, ?array $ende = null, bool $aufteilen = false): Sankey
    {
        $sankey = new Sankey('Mittelfluss '.Darstellung::datum($a->von).' – '.Darstellung::datum($a->bis), 3);
        $verweis = fn (string $sphaere, bool $einnahme, array $ids): array => ['buchungen' => [
            'sphaeren' => [$sphaere], 'seite' => $einnahme ? 'einnahme' : 'ausgabe',
            'kategorien' => $a->gliederung === Vermoegensauswahl::NACH_KATEGORIE ? $ids : [],
            'projekte' => $a->gliederung === Vermoegensauswahl::NACH_PROJEKT ? $ids : $a->projekte,
            'von' => $a->von, 'bis' => $a->bis,
        ]];
        // Ein Posten trägt die Farbe seiner Sphäre, wenn er nur eine hat; sonst grau
        $farbe = fn (array $p): string => count($p['je']) === 1 ? (self::FARBEN[array_key_first($p['je'])] ?? self::GRAU) : self::GRAU;

        // Ergebnis je Sphäre; ein negativer Saldo eines Postens (mehr erstattet als eingenommen) ist kein Fluss, er
        // steckt im Netto der Sphäre
        $netto = array_fill_keys($sphaeren, 0.0);
        foreach ($herkunft as $p) {
            foreach ($p['je'] as $s => $w) {
                $netto[$s] += $w;
            }
        }
        foreach ($verwendung as $p) {
            foreach ($p['je'] as $s => $w) {
                $netto[$s] -= $w;
            }
        }
        $ueberschuss = round(array_sum(array_map(fn (float $n): float => max(0.0, round($n, 2)), $netto)), 2);
        $fehlbetrag = round(array_sum(array_map(fn (float $n): float => max(0.0, -round($n, 2)), $netto)), 2);
        $aufteilung = $anfang !== null && $ende !== null ? self::aufteilung($anfang, $ende, $ueberschuss, $fehlbetrag) : null;
        $strom = $aufteilung !== null
            ? self::strom($anfang, $ende, $aufteilung, $ueberschuss, $fehlbetrag, $aufteilen) : null;
        $mitBindung = $aufteilung !== null && $aufteilen;

        foreach ($herkunft as $k => $p) {
            $sankey->knoten('e:'.$k, $p['text'], 0, $farbe($p));
        }
        if ($strom !== null) {
            // Vermögensstrom (11.12.2026): Schichten am Vortag des Zeitraums links unten, am Ende rechts unten
            $vorher = Darstellung::datum((string) DB::scalar('select (?::date - 1)::text', [$a->von]));
            foreach ($strom['schichten'] as $art => $schicht) {
                $sankey->knoten('anfang:'.$art, $schicht['text'].' '.$vorher, 0, $schicht['farbe']);
            }
            if ($strom['uebrige'] > 0) {
                $sankey->knoten('uebrig:zu', 'Übrige Zugänge', 0, self::GRAU, neben: true);
            }
        } else {
            if ($mitBindung) {
                $sankey->knoten('fehl:ruecklagen', 'Aus Rücklagen aufgelöst', 0, self::GEBUNDEN, neben: true);
                $sankey->knoten('fehl:spenden', 'Aus zweckgeb. Spenden', 0, self::SPENDEN, neben: true);
            }
            $sankey->knoten('fehl', $mitBindung ? 'Aus freiem Vermögen' : 'Fehlbetrag aus dem Vermögen', 0, $mitBindung ? self::FREI : self::GRAU, neben: true);
        }
        foreach ($sphaeren as $s) {
            $sankey->knoten('s:'.$s, (string) ($namen[$s] ?? $s), 1, self::FARBEN[$s] ?? self::GRAU);
        }
        foreach ($verwendung as $k => $p) {
            $sankey->knoten('a:'.$k, $p['text'], 2, $farbe($p));
        }
        if ($strom !== null) {
            if ($strom['uebrige'] < 0) {
                $sankey->knoten('uebrig:ab', 'Übrige Abgänge', 2, self::GRAU, neben: true);
            }
            foreach ($strom['schichten'] as $art => $schicht) {
                $sankey->knoten('ende:'.$art, $schicht['text'].' '.Darstellung::datum($a->bis), 2, $schicht['farbe']);
            }
        } else {
            if ($mitBindung) {
                $sankey->knoten('ueber:ruecklagen', 'In Rücklagen gebunden', 2, self::GEBUNDEN, neben: true);
                $sankey->knoten('ueber:spenden', 'In zweckgeb. Spenden', 2, self::SPENDEN, neben: true);
            }
            $sankey->knoten('ueber', $mitBindung ? 'Ins freie Vermögen' : 'Überschuss ins Vermögen', 2, $mitBindung ? self::FREI : self::GRAU, neben: true);
        }

        // Einnahmen → Sphäre (Band in der Farbe der Sphäre), Sphäre → Ausgaben
        foreach ($herkunft as $k => $p) {
            foreach ($p['je'] as $s => $w) {
                $sankey->fluss('e:'.$k, 's:'.$s, $w, $verweis($s, true, $p['ids']), self::FARBEN[$s] ?? null);
            }
        }
        foreach ($verwendung as $k => $p) {
            foreach ($p['je'] as $s => $w) {
                $sankey->fluss('s:'.$s, 'a:'.$k, $w, $verweis($s, false, $p['ids']));
            }
        }
        // Fehlbetrag und Überschuss je Sphäre; mit Bindungen anteilig auf Rücklagen, Spenden und frei verteilt
        $quelle = fn (string $art): string => $strom !== null ? 'anfang:'.$art : ($art === 'frei' ? 'fehl' : 'fehl:'.$art);
        $ziel = fn (string $art): string => $strom !== null ? 'ende:'.$art : ($art === 'frei' ? 'ueber' : 'ueber:'.$art);
        $arten = $mitBindung || $strom !== null ? ['ruecklagen', 'spenden'] : [];
        foreach ($sphaeren as $s) {
            foreach (['fehl' => [max(0.0, -round($netto[$s], 2)), $fehlbetrag], 'ueber' => [max(0.0, round($netto[$s], 2)), $ueberschuss]] as $seite => [$betrag, $gesamt]) {
                // Anteilig: jede Sphäre trägt so viel zu jeder Bindung bei, wie ihr Anteil am Überschuss bzw. Fehlbetrag ist
                $rest = $betrag;
                foreach ($arten as $art) {
                    $teil = $gesamt > 0 && $aufteilung !== null ? round($betrag * $aufteilung[$seite][$art] / $gesamt, 2) : 0.0;
                    $rest -= $teil;
                    $seite === 'fehl' ? $sankey->fluss($quelle($art), 's:'.$s, $teil, null, self::FARBEN[$s] ?? null)
                        : $sankey->fluss('s:'.$s, $ziel($art), $teil);
                }
                $seite === 'fehl' ? $sankey->fluss($quelle('frei'), 's:'.$s, $rest, null, self::FARBEN[$s] ?? null)
                    : $sankey->fluss('s:'.$s, $ziel('frei'), $rest);
            }
        }
        if ($strom !== null) {
            // Der Bestand, der durch den Zeitraum läuft: gestaucht, sonst beherrschte er das Bild (6.12.2026)
            $durchlauf = array_sum(array_column($strom['schichten'], 'durchlauf'));
            foreach ($strom['schichten'] as $art => $schicht) {
                $sankey->fluss('anfang:'.$art, 'ende:'.$art, $schicht['durchlauf'], null, $schicht['farbe'],
                    $durchlauf > 0 ? $schicht['durchlauf'] / $durchlauf : null);
            }
            // Umschichtung zwischen frei und gebunden außerhalb des Mittelflusses, maßstäblich
            foreach ($strom['umschichtung'] as [$von, $nach, $betrag]) {
                $sankey->fluss('anfang:'.$von, 'ende:'.$nach, $betrag, null, $strom['schichten'][$nach]['farbe']);
            }
            $sankey->fluss('uebrig:zu', 'ende:frei', $strom['uebrige']);
            $sankey->fluss('anfang:frei', 'uebrig:ab', -$strom['uebrige']);
        }
        // Die Kennzahl „frei verfügbar“ steht immer, wenn es einen Bestand des ganzen Vereins gibt
        if ($anfang !== null && $ende !== null) {
            $sankey->kopfzeilen(self::kennzahlen($a, $anfang, $ende, $strom === null ? $aufteilung : null));
        }

        return $sankey;
    }

    /**
     * Wie sich Überschuss und Fehlbetrag auf Rücklagen, zweckgebundene Spenden und freies Vermögen verteilen.
     * Wachsende Bindungen kommen aus dem Überschuss (höchstens so viel, wie er hergibt), schrumpfende decken den
     * Fehlbetrag (höchstens so viel, wie er braucht). Der Rest ist eine Umschichtung zwischen gebunden und frei.
     *
     * @param  array{ruecklagen: float, spenden: float, frei: float}  $anfang
     * @param  array{ruecklagen: float, spenden: float, frei: float}  $ende
     * @return array{ueber: array{ruecklagen: float, spenden: float}, fehl: array{ruecklagen: float, spenden: float}, gebunden: float, freigegeben: float}
     *                                                                                                                                                     „gebunden“ = aus freiem Vermögen früherer Zeiträume gebunden, „freigegeben“ = Bindungen frei geworden
     */
    public static function aufteilung(array $anfang, array $ende, float $ueberschuss, float $fehlbetrag): array
    {
        $ergebnis = ['ueber' => ['ruecklagen' => 0.0, 'spenden' => 0.0], 'fehl' => ['ruecklagen' => 0.0, 'spenden' => 0.0], 'gebunden' => 0.0, 'freigegeben' => 0.0];
        $ueberRest = $ueberschuss;
        $fehlRest = $fehlbetrag;
        foreach (['ruecklagen', 'spenden'] as $art) {
            $aenderung = round($ende[$art] - $anfang[$art], 2);
            if ($aenderung > 0) {
                $teil = min($aenderung, $ueberRest);
                $ergebnis['ueber'][$art] = round($teil, 2);
                $ergebnis['gebunden'] = round($ergebnis['gebunden'] + $aenderung - $teil, 2);
                $ueberRest -= $teil;
            } elseif ($aenderung < 0) {
                $teil = min(-$aenderung, $fehlRest);
                $ergebnis['fehl'][$art] = round($teil, 2);
                $ergebnis['freigegeben'] = round($ergebnis['freigegeben'] - $aenderung - $teil, 2);
                $fehlRest -= $teil;
            }
        }

        return $ergebnis;
    }

    /**
     * Der Vermögensstrom unter dem Mittelfluss (11.12.2026, Skizze B2): je Schicht (frei, zweckgebundene Spenden,
     * Rücklagen) der Stand am Vortag und am Ende, was davon unverändert durchläuft (gestaucht gezeichnet), und was
     * zwischen den Schichten außerhalb des Mittelflusses wechselt. Was die Konten sonst bewegt hat (ungebuchte Umsätze,
     * Transfers, durchlaufende Posten), geht als „übrige Zu-/Abgänge“ in die freie Schicht, damit die Stände stimmen.
     * Null, wenn ein Stand negativ ist oder mehr abfließt, als da war: Dann zeigt das Sankey nur Fehlbetrag und
     * Überschuss wie bisher.
     *
     * @param  array{ruecklagen: float, spenden: float, frei: float}  $anfang
     * @param  array{ruecklagen: float, spenden: float, frei: float}  $ende
     * @param  array{ueber: array{ruecklagen: float, spenden: float}, fehl: array{ruecklagen: float, spenden: float}, gebunden: float, freigegeben: float}  $aufteilung
     * @param  bool  $mitBindung  Rücklagen oder zweckgebundene Spenden zeigen; sonst eine Schicht „Geldvermögen“
     * @return array{schichten: array<string, array{text: string, farbe: string, durchlauf: float}>, umschichtung: list<array{0: string, 1: string, 2: float}>, uebrige: float}|null
     */
    public static function strom(array $anfang, array $ende, array $aufteilung, float $ueberschuss, float $fehlbetrag, bool $mitBindung): ?array
    {
        $summe = fn (array $stand): float => $stand['ruecklagen'] + $stand['spenden'] + $stand['frei'];
        $uebrige = round($summe($ende) - $summe($anfang) - ($ueberschuss - $fehlbetrag), 2);
        $umschichtung = [];
        $durchlauf = [];
        $ausFrei = 0.0;
        $insFrei = 0.0;
        foreach (['ruecklagen', 'spenden'] as $art) {
            $aenderung = round($ende[$art] - $anfang[$art], 2);
            $gebunden = round(max(0.0, $aenderung) - $aufteilung['ueber'][$art], 2);
            $frei = round(max(0.0, -$aenderung) - $aufteilung['fehl'][$art], 2);
            if ($gebunden > 0) {
                $umschichtung[] = ['frei', $art, $gebunden];
                $ausFrei += $gebunden;
            }
            if ($frei > 0) {
                $umschichtung[] = [$art, 'frei', $frei];
                $insFrei += $frei;
            }
            $durchlauf[$art] = round($anfang[$art] - $aufteilung['fehl'][$art] - max(0.0, $frei), 2);
        }
        $fehlFrei = $fehlbetrag - $aufteilung['fehl']['ruecklagen'] - $aufteilung['fehl']['spenden'];
        $durchlauf['frei'] = round($anfang['frei'] - $fehlFrei - $ausFrei - max(0.0, -$uebrige), 2);

        foreach ([$anfang, $ende, $durchlauf] as $werte) {
            if (min($werte) < 0) {
                return null;
            }
        }
        $schichten = ['frei' => ['text' => $mitBindung ? 'Frei verfügbar' : 'Geldvermögen', 'farbe' => self::FREI, 'durchlauf' => $durchlauf['frei']]];
        if ($mitBindung && ($anfang['spenden'] > 0 || $ende['spenden'] > 0)) {
            $schichten['spenden'] = ['text' => 'Projektspenden', 'farbe' => self::SPENDEN, 'durchlauf' => $durchlauf['spenden']];
        }
        if ($mitBindung && ($anfang['ruecklagen'] > 0 || $ende['ruecklagen'] > 0)) {
            $schichten['ruecklagen'] = ['text' => 'Rücklagen', 'farbe' => self::GEBUNDEN, 'durchlauf' => $durchlauf['ruecklagen']];
        }

        return ['schichten' => $schichten, 'umschichtung' => array_values(array_filter($umschichtung,
            fn (array $u): bool => isset($schichten[$u[0]], $schichten[$u[1]]))), 'uebrige' => $uebrige];
    }

    /**
     * Kennzahlzeile über dem Sankey (10.12.2026): frei verfügbar am Anfang und am Ende, was gebunden ist, und
     * eine Umschichtung zwischen gebunden und frei, die nicht aus dem Überschuss oder in den Fehlbetrag lief.
     *
     * @param  array{ruecklagen: float, spenden: float, frei: float}  $anfang
     * @param  array{ruecklagen: float, spenden: float, frei: float}  $ende
     * @param  array{gebunden: float, freigegeben: float}|null  $aufteilung
     * @return list<string>
     */
    private static function kennzahlen(Vermoegensauswahl $a, array $anfang, array $ende, ?array $aufteilung): array
    {
        $differenz = round($ende['frei'] - $anfang['frei'], 2);
        $zeilen = ['Frei verfügbar: '.self::euro($anfang['frei']).' am '.Darstellung::datum((string) DB::scalar('select (?::date - 1)::text', [$a->von]))
            .' → '.self::euro($ende['frei']).' am '.Darstellung::datum($a->bis)
            .' ('.($differenz >= 0 ? '+' : '−').self::euro(abs($differenz)).')'];
        $gebunden = [];
        if ($ende['ruecklagen'] != 0.0 || $anfang['ruecklagen'] != 0.0) {
            $gebunden[] = 'Rücklagen '.self::euro($ende['ruecklagen']);
        }
        if ($ende['spenden'] != 0.0 || $anfang['spenden'] != 0.0) {
            $gebunden[] = 'zweckgebundene Spenden '.self::euro($ende['spenden']);
        }
        if ($gebunden !== []) {
            $zeilen[] = 'Gebunden am '.Darstellung::datum($a->bis).': '.implode(', ', $gebunden);
        }
        $umschichtung = [];
        if (($aufteilung['gebunden'] ?? 0.0) > 0) {
            $umschichtung[] = self::euro($aufteilung['gebunden']).' aus freiem Vermögen gebunden';
        }
        if (($aufteilung['freigegeben'] ?? 0.0) > 0) {
            $umschichtung[] = self::euro($aufteilung['freigegeben']).' Bindungen frei geworden';
        }
        if ($umschichtung !== []) {
            $zeilen[] = 'Außerhalb des Mittelflusses umgeschichtet: '.implode(', ', $umschichtung).'.';
        }

        return $zeilen;
    }

    /** Betrag mit echtem Minuszeichen wie im Wasserfall */
    private static function euro(float $betrag): string
    {
        return ($betrag < 0 ? '−' : '').Sankey::euro(abs($betrag));
    }

    /**
     * Wasserfall vom Anfangs- zum Endbestand (6.12.2026): Einnahmen und Ausgaben je Sphäre, dann was die Konten
     * sonst bewegt hat (ungebuchte Umsätze, Transfers zu nicht gewählten Konten, durchlaufende Posten), damit die
     * Säulen genau bei den Kontoständen ankommen. Den Endbestand teilen Rücklagen und zweckgebundene Spenden in gebunden
     * und frei.
     *
     * @param  list<string>  $sphaeren
     * @param  array<string, string>  $namen
     * @param  list<\stdClass>  $zeilen
     * @param  array{ruecklagen: float, spenden: float, frei: float}|null  $bindung  null = ohne Aufteilung gebunden/frei
     * @param  list<array{0: string, 1: string, 2: string}>  $reihen
     */
    private function wasserfall(Vermoegensauswahl $a, array $sphaeren, array $namen, array $zeilen, float $anfang, float $ende, ?array $bindung, array $reihen): Wasserfall
    {
        $ein = $aus = array_fill_keys($sphaeren, 0.0);
        foreach ($zeilen as $z) {
            if ($z->einnahme) {
                $ein[$z->sphaere] += (float) $z->betrag;
            } else {
                $aus[$z->sphaere] += (float) $z->betrag;
            }
        }
        $verweis = fn (string $sphaere, string $seite): array => ['buchungen' => [
            'sphaeren' => [$sphaere], 'seite' => $seite, 'kategorien' => [], 'projekte' => $a->projekte, 'von' => $a->von, 'bis' => $a->bis,
        ]];

        $wasserfall = new Wasserfall('Vom Anfangs- zum Endbestand '.Darstellung::datum($a->von).' – '.Darstellung::datum($a->bis));
        $wasserfall->summe("Anfangsbestand\n".Darstellung::datum($a->von), $anfang);
        foreach ($sphaeren as $s) {
            $wasserfall->veraenderung("Einnahmen\n".($namen[$s] ?? $s), $ein[$s], self::FARBEN[$s] ?? self::GRAU, $verweis($s, 'einnahme'));
        }
        foreach ($sphaeren as $s) {
            $wasserfall->veraenderung("Ausgaben\n".($namen[$s] ?? $s), $aus[$s], self::FARBEN[$s] ?? self::GRAU, $verweis($s, 'ausgabe'));
        }
        $differenz = round($ende - ($anfang + array_sum($ein) + array_sum($aus)), 2);
        $wasserfall->veraenderung(($differenz > 0 ? 'Übrige Zugänge' : 'Übrige Abgänge')."\nnicht gebucht,\nTransfers", $differenz, self::GRAU);
        $teile = $bindung === null || $reihen === [] ? [] : self::teile($ende, $bindung, $reihen);
        $wasserfall->summe("Endbestand\n".Darstellung::datum($a->bis), $ende, array_map(
            fn (array $r, float $wert): array => [$r[1], $wert, $r[2]], $reihen === [] || $teile === [] ? [] : $reihen, $teile));

        return $wasserfall;
    }

    /**
     * Geldkonten mit Anfang, Zugängen, Abgängen und Ende im Zeitraum (wie die Vermögensübersicht der Steuerauswertung).
     *
     * @return list<\stdClass> id, bezeichnung, anfang, zugang, abgang, ende
     */
    private function konten(Vermoegensauswahl $a): array
    {
        $konten = DB::select(
            'select g.id,
                    (select z.bezeichnung from geldkonto_zustand z where z.geldkonto_id = g.id and z.gueltig && daterange(?::date, ?::date, \'[]\')
                      order by lower(z.gueltig) desc limit 1) as bezeichnung,
                    geldkonto_bestand(g.id, ?::date - 1)::text as anfang,
                    coalesce((select sum(u.betrag) from kontoumsatz u where u.geldkonto_id = g.id and u.betrag > 0 and u.buchungstag between ?::date and ?::date), 0)::text as zugang,
                    coalesce((select sum(u.betrag) from kontoumsatz u where u.geldkonto_id = g.id and u.betrag < 0 and u.buchungstag between ?::date and ?::date), 0)::text as abgang,
                    geldkonto_bestand(g.id, ?::date)::text as ende
               from geldkonto g
              order by g.id',
            [$a->von, $a->bis, $a->von, $a->von, $a->bis, $a->von, $a->bis, $a->bis],
        );

        return array_values(array_filter($konten, fn (\stdClass $k): bool => $k->bezeichnung !== null
            && ($a->geldkonten === [] || in_array((int) $k->id, $a->geldkonten, true))));
    }

    /**
     * Geldvermögen (gewählte Konten) je Monatsende im Zeitraum, höchstens 24 Säulen (sonst jedes zweite, dritte … Monatsende).
     *
     * @return list<array{text: string, stichtag: string, geld: float, bindung: array{ruecklagen: float, spenden: float, frei: float}}>
     */
    private function monatsenden(Vermoegensauswahl $a, bool $mitBindung): array
    {
        $tage = array_map(fn (\stdClass $t): string => (string) $t->tag, DB::select(
            "select least((date_trunc('month', m) + interval '1 month - 1 day')::date, ?::date)::text as tag
               from generate_series(date_trunc('month', ?::date), ?::date, interval '1 month') as m",
            [$a->bis, $a->von, $a->bis],
        ));
        $schritt = (int) ceil(count($tage) / 24);
        if ($schritt > 1) {
            $letzter = $tage[array_key_last($tage)];
            $tage = array_values(array_filter($tage, fn (string $t, int $i): bool => ($i + 1) % $schritt === 0, ARRAY_FILTER_USE_BOTH));
            if (end($tage) !== $letzter) {
                $tage[] = $letzter;
            }
        }
        $konten = $a->geldkonten === [] ? DB::table('geldkonto')->pluck('id')->map(intval(...))->all() : $a->geldkonten;

        return array_values(array_map(function (string $tag) use ($konten, $mitBindung): array {
            $geld = $konten === [] ? 0.0 : (float) DB::scalar(
                'select coalesce(sum(geldkonto_bestand(id, ?::date)), 0) from geldkonto where id = any(?::bigint[])',
                [$tag, '{'.implode(',', $konten).'}'],
            );

            $stand = $mitBindung ? $this->bindungen->stand($tag, $geld) : ['ruecklagen' => 0.0, 'spenden' => 0.0, 'frei' => round($geld, 2)];

            return ['text' => substr(Darstellung::datum($tag), 3), 'stichtag' => $tag, 'geld' => round($geld, 2), 'bindung' => $stand];
        }, $tage));
    }

    /**
     * @param  list<string>  $sphaeren
     * @param  array<string, string>  $namen
     * @param  list<\stdClass>  $zeilen
     */
    private function sphaerentabelle(Vermoegensauswahl $a, array $sphaeren, array $namen, array $zeilen): Tabelle
    {
        $daten = [];
        $verweise = [];
        $summe = [0.0, 0.0];
        foreach ($sphaeren as $s) {
            $ein = $aus = 0.0;
            foreach ($zeilen as $z) {
                if ($z->sphaere === $s) {
                    $z->einnahme ? $ein += (float) $z->betrag : $aus += (float) $z->betrag;
                }
            }
            $basis = ['sphaeren' => [$s], 'kategorien' => [], 'projekte' => $a->projekte, 'von' => $a->von, 'bis' => $a->bis];
            $verweise[count($daten)] = [1 => ['buchungen' => [...$basis, 'seite' => 'einnahme']], 2 => ['buchungen' => [...$basis, 'seite' => 'ausgabe']],
                3 => ['buchungen' => [...$basis, 'seite' => null]]];
            $daten[] = [(string) ($namen[$s] ?? $s), round($ein, 2), round($aus, 2), round($ein + $aus, 2)];
            $summe[0] += $ein;
            $summe[1] += $aus;
        }
        $daten[] = ['Gesamt', round($summe[0], 2), round($summe[1], 2), round($summe[0] + $summe[1], 2)];

        return new Tabelle('Mittelfluss je Sphäre', [['Sphäre', Tabelle::TEXT], ['Einnahmen', Tabelle::EURO], ['Ausgaben', Tabelle::EURO], ['Ergebnis', Tabelle::EURO]],
            $daten, [count($daten) - 1], 'Wie „Steuer und Finanzen“, aber für den gewählten Zeitraum und die Filter.', verweise: $verweise);
    }

    /** @param  array<string, array{text: string, ids: list<int>, je: array<string, float>}>  $posten */
    private function postentabelle(string $titel, array $posten, Vermoegensauswahl $a, bool $einnahme): Tabelle
    {
        $gesamt = array_sum(array_map(fn (array $p): float => array_sum($p['je']), $posten));
        $daten = [];
        $verweise = [];
        foreach ($posten as $p) {
            $summe = round(array_sum($p['je']), 2);
            $verweise[count($daten)] = [1 => ['buchungen' => [
                'sphaeren' => $a->sphaeren, 'seite' => $einnahme ? 'einnahme' : 'ausgabe',
                'kategorien' => $a->gliederung === Vermoegensauswahl::NACH_KATEGORIE ? $p['ids'] : [],
                'projekte' => $a->gliederung === Vermoegensauswahl::NACH_PROJEKT ? $p['ids'] : $a->projekte,
                'von' => $a->von, 'bis' => $a->bis]]];
            $daten[] = [$p['text'], $summe, $gesamt > 0 ? round($summe / $gesamt * 100, 1) : null];
        }
        $daten[] = ['Gesamt', round($gesamt, 2), $gesamt > 0 ? 100.0 : null];

        return new Tabelle($titel, [['Posten', Tabelle::TEXT], ['Betrag', Tabelle::EURO], ['Anteil', Tabelle::PROZENT]], $daten, [count($daten) - 1],
            'Posten unter '.number_format($a->sonstigeAb, 1, ',', '.').' % der Seite stehen zusammen unter „Sonstige“.', verweise: $verweise);
    }

    /**
     * @param  list<\stdClass>  $konten
     * @param  array{ruecklagen: float, spenden: float, frei: float}|null  $anfang
     * @param  array{ruecklagen: float, spenden: float, frei: float}|null  $ende
     * @param  list<array{0: string, 1: string, 2: string}>  $reihen
     */
    private function kontentabelle(Vermoegensauswahl $a, array $konten, ?array $anfang, ?array $ende, array $reihen): Tabelle
    {
        $daten = [];
        $verweise = [];
        $summe = [0.0, 0.0, 0.0, 0.0];
        foreach ($konten as $k) {
            $umsaetze = ['umsaetze' => ['geldkonto' => (int) $k->id, 'von' => $a->von, 'bis' => $a->bis]];
            $verweise[count($daten)] = [2 => $umsaetze, 3 => $umsaetze];
            $werte = [(float) $k->anfang, (float) $k->zugang, (float) $k->abgang, (float) $k->ende];
            foreach ($werte as $i => $w) {
                $summe[$i] += $w;
            }
            $daten[] = [(string) $k->bezeichnung, ...$werte];
        }
        $daten[] = ['Geldvermögen', ...array_map(fn (float $w): float => round($w, 2), $summe)];
        $fett = [count($daten) - 1];
        if ($anfang !== null && $ende !== null) {
            foreach ($reihen as [$schluessel, $text]) {
                $daten[] = ['davon '.$text, $anfang[$schluessel], null, null, $ende[$schluessel]];
            }
        }
        if ($a->mitBestand() && $a->geldkonten === []) {
            $inventar = (float) $this->inventar->verzeichnis($a->bis)['summe_bestand'];
            if ($inventar !== 0.0) {
                $daten[] = ['Inventar (Anschaffungswerte)', null, null, null, $inventar];
                $fett[] = count($daten);
                $daten[] = ['Gesamtvermögen', null, null, null, round($summe[3] + $inventar, 2)];
            }
        }

        return new Tabelle('Geldkonten', [['Geldkonto', Tabelle::TEXT], ['Anfangsbestand', Tabelle::EURO], ['Zugänge', Tabelle::EURO], ['Abgänge', Tabelle::EURO], ['Endbestand', Tabelle::EURO]],
            $daten, $fett, 'Bestände laut Kontoumsätzen, Zu- und Abgänge einschließlich Transfers zwischen eigenen Konten.', verweise: $verweise);
    }

    /**
     * @param  list<array{text: string, stichtag: string, geld: float, bindung: array{ruecklagen: float, spenden: float, frei: float}}>  $monate
     * @param  list<array{0: string, 1: string, 2: string}>  $reihen
     */
    private function monatstabelle(array $monate, array $reihen): Tabelle
    {
        $kurz = ['ruecklagen' => 'Rücklagen', 'spenden' => 'zweckgeb. Spenden', 'frei' => 'frei'];
        $spalten = [['Stichtag', Tabelle::TEXT], ['Geldvermögen', Tabelle::EURO],
            ...array_map(fn (array $r): array => [$kurz[$r[0]], Tabelle::EURO], $reihen)];

        return new Tabelle('Geldvermögen je Monatsende', $spalten, array_map(fn (array $m): array => [Darstellung::datum($m['stichtag']), $m['geld'],
            ...array_map(fn (array $r): float => $m['bindung'][$r[0]], $reihen)], $monate));
    }

    /**
     * @param  array{ruecklagen: float, spenden: float, frei: float}|null  $bindung
     * @return list<string>
     */
    private function hinweise(Vermoegensauswahl $a, ?array $bindung): array
    {
        $hinweise = [];
        if (! $a->nurFestgeschrieben) {
            $offen = (int) DB::scalar("select count(*) from buchung where buchungsdatum between ?::date and ?::date and status <> 'festgeschrieben'", [$a->von, $a->bis]);
            if ($offen > 0) {
                $hinweise[] = "Vorläufig: {$offen} Buchung(en) im Zeitraum sind noch nicht festgeschrieben und zählen mit.";
            }
        }
        if (! $a->mitBestand()) {
            $hinweise[] = 'Mit Filter auf Sphäre oder Projekt fehlt der Weg vom Anfangs- zum Endbestand: Ein Projekt hat kein eigenes Konto.';
        }
        if ($a->geldkonten !== []) {
            $hinweise[] = 'Nur Buchungen mit einem Umsatz auf den gewählten Konten. Die Links auf die Buchungen filtern nicht nach Konto.';
        }
        if ($bindung !== null && $bindung['frei'] < 0) {
            $hinweise[] = 'Rücklagen und zweckgebundene Spenden sind zusammen höher als das Geldvermögen zum Ende des Zeitraums.';
        }

        return $hinweise;
    }
}
