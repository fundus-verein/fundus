<?php

declare(strict_types=1);

namespace App\Berichte;

use App\Filament\Querverweise;
use App\Inventar\Inventarverzeichnis;
use App\Partner\Darstellung;
use App\Ruecklagen\Ruecklagen;
use App\Ruecklagen\Ruecklagenart;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Jahresberichte für Finanzamt und Kassenprüfung aus dem Kassenbuch (Fachkonzept 10.10, 10.14).
 *
 *   - Einnahmen-Ausgaben-Rechnung je Sphäre und Kategorie, bis zu drei Geschäftsjahre nebeneinander (das Finanzamt
 *     prüft die Gemeinnützigkeit meist für drei Jahre),
 *   - Vermögensübersicht (Kontoentwicklung je Geldkonto, davon durch Rücklagen gebunden, Inventar zum Stichtag),
 *   - Rücklagenspiegel (10.9, nur mit eingeschalteten Rücklagen) und Mittelverwendungsrechnung (Mittelverwendung),
 *   - Grenzen: Freigrenze wirtschaftlicher Geschäftsbetrieb, zeitnahe Mittelverwendung, Kleinunternehmer (10.16, Werte
 *     als Vereinsparameter mit „gilt ab“, gelesen am letzten Tag des Geschäftsjahres),
 *   - Vorjahreskorrekturen, durchlaufende Posten.
 *
 * Gerechnet wird aus den Buchungszeilen. Ob eine Zeile Einnahme oder Ausgabe ist, sagt ihr Vorzeichen; bei einem
 * Storno das Vorzeichen der aufgehobenen Zeile, damit ein Storno die Einnahme mindert, statt als Ausgabe zu zählen.
 * Die Sphäre ist die an der Zeile (Momentaufnahme, G6), die Kategorie heißt wie am Buchungstag.
 * Nicht festgeschriebene Buchungen zählen mit; der Bericht sagt dann, dass er vorläufig ist.
 */
final class Steuerauswertung
{
    /**
     * Ist eine Buchungszeile Einnahme? Ihr Vorzeichen, bei einem Storno das der aufgehobenen Zeile. Aliase: z = buchung_zeile,
     * b = buchung. Dieselbe Regel nutzt der Filter „Buchungszeilen“ im Kassenbuch, damit die Summe dort mit der
     * Berichtszeile übereinstimmt (Prüfpfad, Fachkonzept 10.14).
     */
    public const string EINNAHME_SQL = "(case when b.buchungsart = 'Storno' then -z.betrag else z.betrag end) > 0";

    /** Sphären, die in die Einnahmen-Ausgaben-Rechnung eingehen (10.5) */
    public const array SPHAEREN = ['ideell', 'vermoegensverwaltung', 'zweckbetrieb', 'wirtschaftlich'];

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Inventarverzeichnis $inventar,
        private readonly Ruecklagen $ruecklagen,
        private readonly Bindungen $bindungen,
    ) {}

    /**
     * @param  list<\stdClass>  $jahre  Geschäftsjahre (id, bezeichnung, beginn, ende, bis), das berichtete zuletzt
     */
    public function bericht(array $jahre): Bericht
    {
        if ($jahre === []) {
            throw new \DomainException('Es gibt noch kein Geschäftsjahr.');
        }
        $jahr = $jahre[array_key_last($jahre)];
        $summen = $this->summen(array_map(fn (\stdClass $j): int => (int) $j->id, $jahre));
        $namen = DB::table('sphaere')->pluck('bezeichnung', 'schluessel')->all();

        $tabellen = [$this->uebersicht($jahre, $summen, $namen)];
        foreach (self::SPHAEREN as $sphaere) {
            $tabellen[] = $this->sphaere($sphaere, (string) ($namen[$sphaere] ?? $sphaere), $jahre, $summen);
        }
        $tabellen[] = $this->vermoegen($jahr);
        if ($this->ruecklagen->eingeschaltet($jahr->ende)) {
            $tabellen[] = $this->ruecklagenspiegel($jahr);
        }
        [$grenzen, $warnungen] = $this->grenzen($jahre, $summen);
        $tabellen[] = $grenzen;
        $tabellen[] = $this->mittelverwendung($jahre);
        $tabellen[] = $this->korrekturen($jahr);
        $tabellen[] = $this->durchlaufend($jahr);

        $offen = (int) DB::scalar("select count(*) from buchung where geschaeftsjahr_id = ? and status <> 'festgeschrieben'", [$jahr->id]);
        $ohneBuchung = (int) DB::scalar(
            'select count(*) from kontoumsatz u where u.buchungstag between ?::date and ?::date
                and not exists (select from buchung_kontoumsatz bk join buchung b on b.id = bk.buchung_id
                                 where bk.kontoumsatz_id = u.id
                                   and not exists (select from buchung s where s.storno_von = b.id))',
            [$jahr->beginn, $jahr->ende],
        );
        $hinweise = $warnungen;
        if ($offen > 0) {
            array_unshift($hinweise, "Vorläufig: {$offen} Buchung(en) im Geschäftsjahr {$jahr->bezeichnung} sind noch nicht festgeschrieben.");
        }
        if ($ohneBuchung > 0) {
            array_unshift($hinweise, "Vorläufig: {$ohneBuchung} Kontoumsatz/-umsätze im Geschäftsjahr {$jahr->bezeichnung} sind noch nicht gebucht.");
        }

        // Zeitraum ist das berichtete Geschäftsjahr; die Vorjahre stehen nur zum Vergleich daneben
        return new Bericht('steuer', "Jahresbericht Finanzen {$jahr->bezeichnung}", (string) $jahr->bezeichnung, $tabellen, $hinweise);
    }

    /**
     * Summen je Geschäftsjahr, Sphäre, Kategorie und Seite (Einnahme/Ausgabe).
     *
     * @param  list<int>  $jahrIds
     * @return list<\stdClass> geschaeftsjahr_id, sphaere, kategorie, einnahme (bool), betrag, kategorie_ids (durch Komma getrennt,
     *                         für den Verweis auf die Buchungen; eine Bezeichnung kann zu mehreren Kategorien gehören)
     */
    public function summen(array $jahrIds): array
    {
        if ($jahrIds === []) {
            return [];
        }
        $platz = implode(', ', array_fill(0, count($jahrIds), '?'));

        return array_values(DB::select(
            "select b.geschaeftsjahr_id, z.sphaere, coalesce(kz.bezeichnung, 'Kategorie '||z.buchungskategorie_id) as kategorie,
                    ".self::EINNAHME_SQL." as einnahme,
                    sum(z.betrag)::text as betrag, string_agg(distinct z.buchungskategorie_id::text, ',') as kategorie_ids
               from buchung_zeile z
               join buchung b on b.id = z.buchung_id
               left join buchungskategorie_zustand kz on kz.buchungskategorie_id = z.buchungskategorie_id and kz.gueltig @> b.buchungsdatum
              where b.geschaeftsjahr_id in ({$platz})
              group by 1, 2, 3, 4
              order by 3",
            $jahrIds,
        ));
    }

    /**
     * Einnahmen einer oder mehrerer Sphären in einem Geschäftsjahr (positiv).
     *
     * @param  list<\stdClass>  $summen
     * @param  list<string>  $sphaeren
     */
    public static function einnahmen(array $summen, int $jahrId, array $sphaeren): float
    {
        $summe = 0.0;
        foreach ($summen as $s) {
            if ((int) $s->geschaeftsjahr_id === $jahrId && $s->einnahme && in_array($s->sphaere, $sphaeren, true)) {
                $summe += (float) $s->betrag;
            }
        }

        return round($summe, 2);
    }

    /**
     * Ausgaben einer Sphäre (negativ).
     *
     * @param  list<\stdClass>  $summen
     */
    public static function ausgaben(array $summen, int $jahrId, string $sphaere): float
    {
        $summe = 0.0;
        foreach ($summen as $s) {
            if ((int) $s->geschaeftsjahr_id === $jahrId && ! $s->einnahme && $s->sphaere === $sphaere) {
                $summe += (float) $s->betrag;
            }
        }

        return round($summe, 2);
    }

    /**
     * Buchungszeilen einschränken wie eine Zelle des Berichts (Aliase z und b, siehe EINNAHME_SQL). Leere Listen und
     * null schränken nicht ein. Projekte und Zeitraum braucht die Vermögensstatistik (Fachkonzept 16), deren Flüsse
     * ebenso auf die Buchungen dahinter verweisen.
     *
     * @param  list<string>  $sphaeren
     * @param  list<int>  $kategorien
     * @param  list<int>  $projekte  0 steht für „ohne Projekt“
     */
    public static function zeilenEinschraenken(QueryBuilder $query, array $sphaeren, ?bool $einnahme, array $kategorien,
        array $projekte = [], ?string $von = null, ?string $bis = null): QueryBuilder
    {
        return $query
            ->when($sphaeren !== [], fn (QueryBuilder $query): QueryBuilder => $query->whereIn('z.sphaere', $sphaeren))
            ->when($kategorien !== [], fn (QueryBuilder $query): QueryBuilder => $query->whereIn('z.buchungskategorie_id', $kategorien))
            ->when($projekte !== [], fn (QueryBuilder $query): QueryBuilder => $query->where(fn (QueryBuilder $query): QueryBuilder => $query
                ->whereIn('z.projekt_id', $projekte)
                ->when(in_array(0, $projekte, true), fn (QueryBuilder $query): QueryBuilder => $query->orWhereNull('z.projekt_id'))))
            ->when($von !== null, fn (QueryBuilder $query): QueryBuilder => $query->where('b.buchungsdatum', '>=', $von))
            ->when($bis !== null, fn (QueryBuilder $query): QueryBuilder => $query->where('b.buchungsdatum', '<=', $bis))
            ->when($einnahme !== null, fn (QueryBuilder $query): QueryBuilder => $query->whereRaw(($einnahme ? '' : 'not ').self::EINNAHME_SQL));
    }

    /**
     * Summe der Buchungszeilen eines Geschäftsjahres, eingeschränkt wie eine Berichtszelle. Ohne Jahr über alle Jahre.
     *
     * @param  list<string>  $sphaeren
     * @param  list<int>  $kategorien
     * @param  list<int>  $projekte
     */
    public static function zeilensumme(?int $jahrId, array $sphaeren, ?bool $einnahme, array $kategorien,
        array $projekte = [], ?string $von = null, ?string $bis = null): string
    {
        $query = DB::table('buchung_zeile as z')->join('buchung as b', 'b.id', '=', 'z.buchung_id')
            ->when($jahrId !== null, fn (QueryBuilder $query): QueryBuilder => $query->where('b.geschaeftsjahr_id', $jahrId));

        return (string) (self::zeilenEinschraenken($query, $sphaeren, $einnahme, $kategorien, $projekte, $von, $bis)->sum('z.betrag') ?: '0');
    }

    /**
     * Verweis einer Berichtszelle auf die Buchungen dahinter (Prüfpfad rückwärts, 10.14). Die Oberfläche macht daraus
     * einen Link ({@see Querverweise::ausBericht()}); PDF und Tabellenkalkulation lassen ihn weg.
     *
     * @param  list<string>  $sphaeren
     * @param  list<int>  $kategorien
     * @return array{buchungen: array{jahr: int, sphaeren: list<string>, seite: ?string, kategorien: list<int>}}
     */
    public static function verweis(int $jahrId, array $sphaeren, ?bool $einnahme = null, array $kategorien = []): array
    {
        return ['buchungen' => ['jahr' => $jahrId, 'sphaeren' => $sphaeren,
            'seite' => $einnahme === null ? null : ($einnahme ? 'einnahme' : 'ausgabe'), 'kategorien' => $kategorien]];
    }

    /**
     * @param  non-empty-list<\stdClass>  $jahre
     * @param  list<\stdClass>  $summen
     * @param  array<string, string>  $namen
     */
    private function uebersicht(array $jahre, array $summen, array $namen): Tabelle
    {
        $jahr = $jahre[array_key_last($jahre)];
        $vorjahre = array_slice($jahre, 0, -1);
        $zeilen = [];
        $verweise = [];
        $gesamt = array_fill(0, 3 + count($vorjahre), 0.0);
        // Jede Zahl verweist auf die Buchungszeilen dahinter: Einnahmen, Ausgaben, Ergebnis, Ergebnis der Vorjahre
        foreach (self::SPHAEREN as $sphaere) {
            $verweise[count($zeilen)] = self::uebersichtVerweise($jahr, $vorjahre, [$sphaere]);
            $ein = self::einnahmen($summen, (int) $jahr->id, [$sphaere]);
            $aus = self::ausgaben($summen, (int) $jahr->id, $sphaere);
            $zeile = [(string) ($namen[$sphaere] ?? $sphaere), $ein, $aus, round($ein + $aus, 2)];
            foreach ($vorjahre as $v) {
                $zeile[] = round(self::einnahmen($summen, (int) $v->id, [$sphaere]) + self::ausgaben($summen, (int) $v->id, $sphaere), 2);
            }
            foreach (array_slice($zeile, 1) as $i => $w) {
                $gesamt[$i] += (float) $w;
            }
            $zeilen[] = $zeile;
        }
        $verweise[count($zeilen)] = self::uebersichtVerweise($jahr, $vorjahre, self::SPHAEREN);
        $zeilen[] = ['Gesamt', ...array_map(fn (float $w): float => round($w, 2), $gesamt)];

        return new Tabelle(
            "Übersicht je Sphäre {$jahr->bezeichnung}",
            [['Sphäre', Tabelle::TEXT], ['Einnahmen', Tabelle::EURO], ['Ausgaben', Tabelle::EURO], ['Ergebnis', Tabelle::EURO],
                ...array_map(fn (\stdClass $v): array => ["Ergebnis {$v->bezeichnung}", Tabelle::EURO], $vorjahre)],
            $zeilen,
            [count($zeilen) - 1],
            'Grundlage der Erklärung für gemeinnützige Körperschaften. Ohne Geldtransfers zwischen eigenen Konten und ohne durchlaufende Posten.',
            verweise: $verweise,
        );
    }

    /**
     * Einnahmen und Ausgaben einer Sphäre je Kategorie, Jahre nebeneinander.
     *
     * @param  non-empty-list<\stdClass>  $jahre
     * @param  list<\stdClass>  $summen
     */
    private function sphaere(string $sphaere, string $name, array $jahre, array $summen): Tabelle
    {
        $zeilen = [];
        $summenzeilen = [];
        $verweise = [];
        // Spalte 1 … n sind die Jahre; jede Zahl verweist auf ihre Buchungszeilen (Prüfpfad, 10.14)
        foreach ([true => 'Einnahmen', false => 'Ausgaben'] as $einnahme => $seite) {
            $kategorien = [];
            $ids = [];
            foreach ($summen as $s) {
                if ($s->sphaere === $sphaere && (bool) $s->einnahme === (bool) $einnahme) {
                    $kategorien[(string) $s->kategorie][(int) $s->geschaeftsjahr_id] = ((float) ($kategorien[(string) $s->kategorie][(int) $s->geschaeftsjahr_id] ?? 0)) + (float) $s->betrag;
                    foreach (explode(',', (string) ($s->kategorie_ids ?? '')) as $id) {
                        if ($id !== '') {
                            $ids[(string) $s->kategorie][(int) $id] = (int) $id;
                        }
                    }
                }
            }
            ksort($kategorien);
            foreach ($kategorien as $kategorie => $jeJahr) {
                $verweise[count($zeilen)] = self::jahresVerweise($jahre, $sphaere, (bool) $einnahme, array_values($ids[$kategorie] ?? []));
                $zeilen[] = [$kategorie, ...array_map(fn (\stdClass $j): float => round((float) ($jeJahr[(int) $j->id] ?? 0), 2), $jahre)];
            }
            $summenzeilen[] = count($zeilen);
            $verweise[count($zeilen)] = self::jahresVerweise($jahre, $sphaere, (bool) $einnahme);
            $zeilen[] = ["Summe {$seite}", ...array_map(
                fn (\stdClass $j): float => $einnahme ? self::einnahmen($summen, (int) $j->id, [$sphaere]) : self::ausgaben($summen, (int) $j->id, $sphaere),
                $jahre,
            )];
        }
        $summenzeilen[] = count($zeilen);
        $verweise[count($zeilen)] = self::jahresVerweise($jahre, $sphaere, null);
        $zeilen[] = ['Ergebnis', ...array_map(
            fn (\stdClass $j): float => round(self::einnahmen($summen, (int) $j->id, [$sphaere]) + self::ausgaben($summen, (int) $j->id, $sphaere), 2),
            $jahre,
        )];

        return new Tabelle(
            $name,
            [['Kategorie', Tabelle::TEXT], ...array_map(fn (\stdClass $j): array => [$j->bezeichnung, Tabelle::EURO], $jahre)],
            $zeilen,
            $summenzeilen,
            verweise: $verweise,
        );
    }

    /**
     * Verweise einer Zeile der Übersicht: Einnahmen, Ausgaben, Ergebnis des Jahres, Ergebnis der Vorjahre.
     *
     * @param  list<\stdClass>  $vorjahre
     * @param  list<string>  $sphaeren
     * @return array<int, array<string, mixed>>
     */
    private static function uebersichtVerweise(\stdClass $jahr, array $vorjahre, array $sphaeren): array
    {
        $zellen = [
            1 => self::verweis((int) $jahr->id, $sphaeren, true),
            2 => self::verweis((int) $jahr->id, $sphaeren, false),
            3 => self::verweis((int) $jahr->id, $sphaeren),
        ];
        foreach ($vorjahre as $i => $v) {
            $zellen[4 + $i] = self::verweis((int) $v->id, $sphaeren);
        }

        return $zellen;
    }

    /**
     * Verweise einer Zeile mit den Jahren als Spalten 1 … n.
     *
     * @param  list<\stdClass>  $jahre
     * @param  list<int>  $kategorien
     * @return array<int, array<string, mixed>>
     */
    private static function jahresVerweise(array $jahre, string $sphaere, ?bool $einnahme, array $kategorien = []): array
    {
        $zellen = [];
        foreach ($jahre as $i => $j) {
            $zellen[1 + $i] = self::verweis((int) $j->id, [$sphaere], $einnahme, $kategorien);
        }

        return $zellen;
    }

    /** Kontoentwicklung je Geldkonto und Inventar zum Ende des Geschäftsjahres (10.9, 10.14) */
    private function vermoegen(\stdClass $jahr): Tabelle
    {
        $konten = DB::select(
            'select g.id,
                    (select z.bezeichnung from geldkonto_zustand z where z.geldkonto_id = g.id and z.gueltig && daterange(?::date, ?::date)
                      order by lower(z.gueltig) desc limit 1) as bezeichnung,
                    geldkonto_bestand(g.id, ?::date - 1)::text as anfang,
                    coalesce((select sum(u.betrag) from kontoumsatz u where u.geldkonto_id = g.id and u.betrag > 0 and u.buchungstag between ?::date and ?::date), 0)::text as zugang,
                    coalesce((select sum(u.betrag) from kontoumsatz u where u.geldkonto_id = g.id and u.betrag < 0 and u.buchungstag between ?::date and ?::date), 0)::text as abgang,
                    geldkonto_bestand(g.id, ?::date)::text as ende
               from geldkonto g
              order by g.id',
            [$jahr->beginn, $jahr->bis, $jahr->beginn, $jahr->beginn, $jahr->ende, $jahr->beginn, $jahr->ende, $jahr->ende],
        );
        $zeilen = [];
        $verweise = [];
        $summe = [0.0, 0.0, 0.0, 0.0];
        foreach ($konten as $k) {
            if ($k->bezeichnung === null) {
                continue;
            }
            // Zu- und Abgänge sind Summen der Kontoumsätze: Verweis auf die Umsätze des Kontos im Jahr, von dort zur Buchung
            $umsaetze = ['umsaetze' => ['geldkonto' => (int) $k->id, 'von' => (string) $jahr->beginn, 'bis' => (string) $jahr->ende]];
            $verweise[count($zeilen)] = [0 => $umsaetze, 2 => $umsaetze, 3 => $umsaetze];
            $werte = [(float) $k->anfang, (float) $k->zugang, (float) $k->abgang, (float) $k->ende];
            foreach ($werte as $i => $w) {
                $summe[$i] += $w;
            }
            $zeilen[] = [(string) $k->bezeichnung, ...$werte];
        }
        $zeilen[] = ['Geldvermögen', ...array_map(fn (float $w): float => round($w, 2), $summe)];
        $summenzeilen = [count($zeilen) - 1];
        // Rücklagen und zweckgebundene Spenden (10.9, 10.12.2026): welcher Teil des Geldvermögens gebunden und welcher
        // frei ist, gerechnet wie in der Vermögensstatistik
        $mitRuecklagen = $this->ruecklagen->eingeschaltet($jahr->ende);
        $anfang = $this->bindungen->stand((string) DB::scalar('select (?::date - 1)::text', [$jahr->beginn]), $summe[0]);
        $ende = $this->bindungen->stand((string) $jahr->ende, $summe[3]);
        $mitSpenden = $anfang['spenden'] != 0.0 || $ende['spenden'] != 0.0;
        if ($mitRuecklagen) {
            $zeilen[] = ['davon durch Rücklagen gebunden', $anfang['ruecklagen'], null, null, $ende['ruecklagen']];
        }
        if ($mitSpenden) {
            $zeilen[] = ['davon zweckgebundene Spenden, noch nicht verwendet', $anfang['spenden'], null, null, $ende['spenden']];
        }
        if ($mitRuecklagen || $mitSpenden) {
            $zeilen[] = ['davon frei verfügbar', $anfang['frei'], null, null, $ende['frei']];
        }
        $inventar = (float) $this->inventar->verzeichnis($jahr->ende)['summe_bestand'];
        if ($inventar !== 0.0) {
            $zeilen[] = ['Inventar (Anschaffungswerte)', null, null, null, $inventar];
            $summenzeilen[] = count($zeilen);
            $zeilen[] = ['Gesamtvermögen', null, null, null, round($summe[3] + $inventar, 2)];
        }

        return new Tabelle(
            'Vermögensübersicht zum '.Darstellung::datum($jahr->ende),
            [['Geldkonto', Tabelle::TEXT], ['Anfangsbestand', Tabelle::EURO], ['Zugänge', Tabelle::EURO], ['Abgänge', Tabelle::EURO], ['Endbestand', Tabelle::EURO]],
            $zeilen,
            $summenzeilen,
            'Bestände laut Kontoumsätzen in Fundus. '.($mitRuecklagen ? 'Rücklagen sind Zweckbindungen, keine Konten (Rücklagenspiegel). ' : '')
                .'Das Inventar steht mit dem Anschaffungswert ohne Abschreibung.',
            verweise: $verweise,
        );
    }

    /**
     * Steuerliche Grenzwerte (10.16) mit Bewertung. Gibt auch die Warnungen für den Kopf des Berichts zurück.
     *
     * @param  non-empty-list<\stdClass>  $jahre
     * @param  list<\stdClass>  $summen
     * @return array{0: Tabelle, 1: list<string>}
     */
    private function grenzen(array $jahre, array $summen): array
    {
        $jahr = $jahre[array_key_last($jahre)];
        $tag = $jahr->ende;
        $wgbGrenze = (float) $this->parameter->wert('kassenbuch.grenze_wgb', $tag);
        $schwelle = (int) $this->parameter->wert('kassenbuch.wgb_warnschwelle', $tag);
        $mvGrenze = (float) $this->parameter->wert('kassenbuch.grenze_mittelverwendung', $tag);
        $kuGrenze = (float) $this->parameter->wert('kassenbuch.grenze_kleinunternehmer', $tag);
        $kuVorjahrGrenze = (float) $this->parameter->wert('kassenbuch.grenze_kleinunternehmer_vorjahr', $tag);

        $wgb = self::einnahmen($summen, (int) $jahr->id, ['wirtschaftlich']);
        $alle = self::einnahmen($summen, (int) $jahr->id, self::SPHAEREN);
        $umsatz = self::einnahmen($summen, (int) $jahr->id, ['zweckbetrieb', 'wirtschaftlich']);
        $vorjahr = DB::selectOne(
            'select id, bezeichnung from geschaeftsjahr where upper(zeitraum) = ?::date', [$jahr->beginn],
        );
        $umsatzVorjahr = $vorjahr === null ? null
            : self::einnahmen($this->summen([(int) $vorjahr->id]), (int) $vorjahr->id, ['zweckbetrieb', 'wirtschaftlich']);

        $warnungen = [];
        $anteil = fn (?float $wert, float $grenze): ?float => $wert === null || $grenze <= 0 ? null : round(100 * $wert / $grenze, 1);
        $wgbAnteil = $anteil($wgb, $wgbGrenze);
        $wgbText = match (true) {
            $wgb > $wgbGrenze => 'überschritten: Körperschaft- und Gewerbesteuer prüfen',
            $wgbAnteil !== null && $wgbAnteil >= $schwelle => "Warnschwelle {$schwelle} % erreicht",
            default => 'unter der Freigrenze',
        };
        if ($wgb > $wgbGrenze || ($wgbAnteil !== null && $wgbAnteil >= $schwelle)) {
            $warnungen[] = 'Wirtschaftlicher Geschäftsbetrieb: '.number_format($wgb, 2, ',', '.').' € Einnahmen, '.$wgbText.'.';
        }
        $mvText = $alle > $mvGrenze ? 'darüber: zeitnahe Mittelverwendung nachweisen' : 'darunter: kein Nachweis der zeitnahen Mittelverwendung nötig';
        if ($alle > $mvGrenze) {
            $warnungen[] = 'Die Einnahmen liegen über der Grenze für die zeitnahe Mittelverwendung; eine Mittelverwendungsrechnung ist nötig.';
        }
        $kuText = $umsatz > $kuGrenze ? 'überschritten: Umsatzsteuer prüfen' : 'unter der Grenze';
        $kuVorjahrText = $umsatzVorjahr === null ? 'kein Vorjahr in Fundus'
            : ($umsatzVorjahr > $kuVorjahrGrenze ? 'überschritten: Kleinunternehmerregelung prüfen' : 'unter der Grenze');
        if ($umsatz > $kuGrenze || ($umsatzVorjahr !== null && $umsatzVorjahr > $kuVorjahrGrenze)) {
            $warnungen[] = 'Umsatzsteuer: Eine Kleinunternehmergrenze ist überschritten; bitte die Umsatzsteuerpflicht prüfen.';
        }

        $tabelle = new Tabelle(
            "Steuerliche Grenzen {$jahr->bezeichnung}",
            [['Grenze', Tabelle::TEXT], ['Einnahmen', Tabelle::EURO], ['Grenzwert', Tabelle::EURO], ['Anteil', Tabelle::PROZENT], ['Bewertung', Tabelle::TEXT]],
            [
                ['Freigrenze wirtschaftlicher Geschäftsbetrieb (§ 64 Abs. 3 AO)', $wgb, $wgbGrenze, $wgbAnteil, $wgbText],
                ['Zeitnahe Mittelverwendung (§ 55 Abs. 1 Nr. 5 AO), alle Einnahmen', $alle, $mvGrenze, $anteil($alle, $mvGrenze), $mvText],
                ['Kleinunternehmer laufendes Jahr (§ 19 UStG), Zweckbetrieb und wGB', $umsatz, $kuGrenze, $anteil($umsatz, $kuGrenze), $kuText],
                ['Kleinunternehmer Vorjahr'.($vorjahr === null ? '' : " ({$vorjahr->bezeichnung})"), $umsatzVorjahr, $kuVorjahrGrenze, $anteil($umsatzVorjahr, $kuVorjahrGrenze), $kuVorjahrText],
            ],
            [],
            'Grenzwerte aus den Vereinsparametern am '.Darstellung::datum($tag).'. Vereinfacht: Die Umsatzgrenzen zählen alle Einnahmen aus Zweckbetrieb und wirtschaftlichem Geschäftsbetrieb, ohne einzelne Steuerbefreiungen zu prüfen.',
        );

        return [$tabelle, $warnungen];
    }

    /**
     * Rücklagenspiegel (10.10): Anfangsstand, Bildung, Auflösung, Endstand je Rücklage mit den Beschlüssen des Jahres,
     * dazu die Empfehlung für die freie Rücklage (Höchstbetrag, 24.11.2026).
     */
    private function ruecklagenspiegel(\stdClass $jahr): Tabelle
    {
        $zeilen = [];
        $summe = [0.0, 0.0, 0.0, 0.0];
        foreach ($this->ruecklagen->spiegel($jahr->beginn, $jahr->ende) as $r) {
            $werte = [(float) $r->anfang, (float) $r->bildung, (float) $r->aufloesung, (float) $r->ende];
            foreach ($werte as $i => $w) {
                $summe[$i] += $w;
            }
            $zeilen[] = [(string) $r->bezeichnung, Ruecklagenart::from($r->art)->bezeichnung(), ...$werte, (string) ($r->beschluesse ?? '')];
        }
        $zeilen[] = ['Summe Rücklagen', null, ...array_map(fn (float $w): float => round($w, 2), $summe), null];
        $summenzeilen = [count($zeilen) - 1];
        $h = $this->ruecklagen->hoechstbetragFrei((int) $jahr->id);
        $zeilen[] = ['Freie Rücklage: noch möglich (§ 62 Abs. 1 Nr. 3 AO)', null, null, null, null, max(0.0, $h['moeglich']),
            $h['moeglich'] < 0 ? 'Höchstbetrag überschritten um '.number_format(-$h['moeglich'], 2, ',', '.').' €' : null];

        return new Tabelle(
            "Rücklagenspiegel {$jahr->bezeichnung}",
            [['Rücklage', Tabelle::TEXT], ['Art', Tabelle::TEXT], ['Anfangsstand', Tabelle::EURO], ['Bildung', Tabelle::EURO],
                ['Auflösung', Tabelle::EURO], ['Endstand', Tabelle::EURO], ['Beschlüsse', Tabelle::TEXT]],
            $zeilen,
            $summenzeilen,
            'Rücklagen nach § 62 AO sind Zweckbindungen, keine Konten. Eine Eröffnung (Stand aus der Zeit vor Fundus) zählt zum Anfangsstand, ein Storno zur Spalte der aufgehobenen Bewegung. '
                .Ruecklagen::rechnung($h),
        );
    }

    /**
     * Mittelverwendungsrechnung für die gezeigten Jahre, gerechnet über alle Geschäftsjahre in Fundus (Vortrag).
     *
     * @param  non-empty-list<\stdClass>  $jahre
     */
    private function mittelverwendung(array $jahre): Tabelle
    {
        $jahr = $jahre[array_key_last($jahre)];
        $alle = array_values(DB::select(
            'select id, bezeichnung, (upper(zeitraum) - 1)::text as ende from geschaeftsjahr where lower(zeitraum) <= ?::date order by lower(zeitraum)',
            [$jahr->beginn],
        ));
        $summen = $this->summen(array_map(fn (\stdClass $j): int => (int) $j->id, $alle));
        $werte = Mittelverwendung::rechnen($alle, $summen, $this->ruecklagen->eingeschaltet($jahr->ende) ? $this->ruecklagen->jeGeschaeftsjahr() : []);
        $pflicht = self::einnahmen($summen, (int) $jahr->id, self::SPHAEREN) > (float) $this->parameter->wert('kassenbuch.grenze_mittelverwendung', $jahr->ende);

        return Mittelverwendung::tabelle($jahre, $werte, $pflicht);
    }

    /** Korrekturen von Vorjahren (10.8): Vorjahreskorrekturen und Stornos von Buchungen früherer Jahre */
    private function korrekturen(\stdClass $jahr): Tabelle
    {
        $zeilen = DB::select(
            'select b.id, o.id as bezug_id, b.buchungsdatum::text as datum, b.buchungstext, o.buchungsdatum::text as bezug_datum, oj.bezeichnung as bezug_jahr,
                    o.buchungstext as bezug_text, s.bezeichnung as sphaere, sum(z.betrag)::text as betrag
               from buchung b
               join buchung o on o.id = coalesce(b.vorjahreskorrektur_von, b.storno_von)
               join geschaeftsjahr oj on oj.id = o.geschaeftsjahr_id
               join buchung_zeile z on z.buchung_id = b.id
               join sphaere s on s.schluessel = z.sphaere
              where b.geschaeftsjahr_id = ? and o.geschaeftsjahr_id <> b.geschaeftsjahr_id
              group by b.id, o.id, oj.bezeichnung, s.bezeichnung, s.reihenfolge
              order by b.buchungsdatum, b.id, s.reihenfolge',
            [$jahr->id],
        );

        return new Tabelle(
            "Korrekturen früherer Jahre im Geschäftsjahr {$jahr->bezeichnung}",
            [['Datum', Tabelle::TEXT], ['Buchung', Tabelle::TEXT], ['berichtigt', Tabelle::TEXT], ['Sphäre', Tabelle::TEXT], ['Betrag', Tabelle::EURO]],
            array_map(fn (\stdClass $z): array => [
                Darstellung::datum($z->datum), (string) $z->buchungstext,
                "{$z->bezug_jahr}: ".Darstellung::datum($z->bezug_datum).' '.$z->bezug_text, (string) $z->sphaere, (string) $z->betrag,
            ], $zeilen),
            verweise: array_map(fn (\stdClass $z): array => [1 => ['buchung' => (int) $z->id], 2 => ['buchung' => (int) $z->bezug_id]], $zeilen),
        );
    }

    /** Saldo der durchlaufenden Posten am Jahresende; er muss sich wieder auf 0 abbauen (10.5) */
    private function durchlaufend(\stdClass $jahr): Tabelle
    {
        $z = DB::selectOne(
            "select coalesce(sum(z.betrag) filter (where b.geschaeftsjahr_id = ?), 0)::text as bewegung,
                    coalesce(sum(z.betrag) filter (where b.buchungsdatum <= ?::date), 0)::text as saldo
               from buchung_zeile z join buchung b on b.id = z.buchung_id
              where z.sphaere = 'durchlaufend'",
            [$jahr->id, $jahr->ende],
        );

        return new Tabelle(
            'Durchlaufende Posten',
            [['', Tabelle::TEXT], ['Betrag', Tabelle::EURO]],
            [['Bewegung im Geschäftsjahr', (string) $z->bewegung], ['Offener Saldo am '.Darstellung::datum($jahr->ende), (string) $z->saldo]],
            [1],
            'Fremdes Geld (Pfand, Fehlüberweisungen); geht in keine Sphäre ein. Ein offener Saldo muss sich wieder auf 0 abbauen.',
            verweise: [0 => [1 => self::verweis((int) $jahr->id, ['durchlaufend'])]],
        );
    }
}
