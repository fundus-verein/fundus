<?php

declare(strict_types=1);

namespace App\Berichte;

use App\Filament\Listenverweis;
use App\Filament\Seiten\BeitraegeUndLastschrift\Forderungsliste;
use App\Filament\Seiten\BeitraegeUndLastschrift\Lastschriftlaufliste;
use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Filament\Seiten\Spenden\Bestaetigungsliste;
use App\Filament\Seiten\Spenden\Dauerspendenliste;
use App\Filament\Seiten\Spenden\Spendenliste;
use App\Filament\Seiten\Vereinsleben\Veranstaltungsliste;
use App\Filament\Seiten\Vorstand\Antragsliste;
use App\Filament\Seiten\Vorstand\Beschlussliste;
use App\Filament\Seiten\Vorstand\Versammlungsliste;
use App\Lastschrift\Lastschriftlaeufe;
use App\Mitglieder\Beendigungsgrund;
use App\Mitglieder\Mitgliederfilter;
use App\Partner\Darstellung;
use App\Zugang\Recht;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Statistik für Vorstand und Mitgliederversammlung (Fachkonzept 16; Backlog 15 „Mitglieder, Eintritte, Förderungen“).
 *
 * Alles wird aus den Zeitreihen zum Stichtag gerechnet (G1): Stichtag eines Jahres ist der 31.12., im laufenden
 * Jahr heute. Gezeigt werden drei Jahre nebeneinander (Mehrjahresvergleich) und für das gewählte Jahr die
 * Verteilungen. Es gibt nur Anzahlen und Summen, keine Namen.
 *
 * Mitgliederbestand: Mitgliedschaften im Status „aktiv“ oder „ruhend“ am Stichtag. Eintritt ist der erste Tag in
 * einem dieser Status, Austritt der erste Tag im Status „beendet“ („wirksam ab“). Endet eine doppelte Mitgliedschaft
 * durch Zusammenführen (Fachkonzept 6.4), ist das kein Austritt der Person: Sie steht in einer eigenen Zeile. Damit
 * gilt immer Bestand Vorjahr + Eintritte − Austritte − Zusammenführungen = Bestand; ein Austritt zum 31.12. zählt
 * dafür im Folgejahr und steht bis dahin als „Austritt zum Jahresende vorgemerkt“ (6.12.2026).
 *
 * Fast jede Zahl verweist auf die Liste, die genau diese Menge zeigt, mit gesetzten Filtern (Listenverweis; 6.12.2026). Die Filter zählen wie diese Klasse; ein Test vergleicht Zahl und Zeilen. Ohne Link bleiben Differenzen,
 * Quoten, Durchschnitte, Restgruppen und die Codes auf Briefen (Datenschutz).
 */
final class Statistik
{
    /** Bezeichnungen der Beendigungsgründe (Fachkonzept 6.2) */
    private const array GRUENDE = [
        'kuendigung' => 'Kündigung',
        'ausschluss' => 'Ausschluss',
        'tod' => 'Tod',
        'streichung' => 'Streichung',
        // Altdatenimport ohne Grund (beendenOhneGrund)
        'unbekannt' => 'unbekannt (Altsystem)',
    ];

    /** Altersgruppen bis einschließlich Obergrenze */
    private const array ALTERSGRUPPEN = [
        [17, 'unter 18'], [29, '18 bis 29'], [39, '30 bis 39'], [49, '40 bis 49'],
        [59, '50 bis 59'], [69, '60 bis 69'], [200, '70 und älter'],
    ];

    /** Beitragsstufen (Jahresbetrag) bis einschließlich Obergrenze */
    private const array BEITRAGSSTUFEN = [
        [10.22, 'bis 10,22 €'], [20.00, '10,23 bis 20 €'], [50.00, '20,01 bis 50 €'], [100.00, '50,01 bis 100 €'], [PHP_FLOAT_MAX, 'über 100 €'],
    ];

    private const array ZAHLWEISEN = ['lastschrift' => 'Lastschrift', 'ueberweisung' => 'Überweisung', 'bar' => 'bar'];

    /** Stichtag eines Jahres: 31.12., im laufenden (oder künftigen) Jahr heute */
    public static function stichtag(int $jahr, string $heute): string
    {
        return min("{$jahr}-12-31", $heute);
    }

    /**
     * @param  array{mitglieder?: bool, beitraege?: bool, lastschrift?: bool, spenden?: bool, foerderungen?: bool, vereinsleben?: bool}  $teile
     *                                                                                                                                           welche Teile die Person sehen darf
     */
    public function bericht(int $jahr, string $heute, array $teile): Bericht
    {
        $jahre = [$jahr - 2, $jahr - 1, $jahr];
        $tabellen = [];
        if ($teile['mitglieder'] ?? false) {
            $tabellen[] = $this->mitgliederentwicklung($jahre, $heute);
            $tabellen[] = $this->austrittsgruende($jahre, $heute);
            $stichtag = self::stichtag($jahr, $heute);
            $tabellen[] = $this->nachMitgliedsart($stichtag);
            $tabellen[] = $this->nachAlter($stichtag);
            $tabellen[] = $this->nachOrt($stichtag);
            $tabellen[] = $this->beitragsstruktur($stichtag);
        }
        if ($teile['beitraege'] ?? false) {
            $tabellen[] = $this->beitraege($jahre);
        }
        if ($teile['lastschrift'] ?? false) {
            $tabellen[] = $this->lastschrift($jahre);
        }
        if ($teile['spenden'] ?? false) {
            $tabellen[] = $this->spenden($jahre);
        }
        if ($teile['foerderungen'] ?? false) {
            $tabellen[] = $this->foerderungen($jahre);
            $tabellen[] = $this->foerderungenNachArt($jahr);
        }
        if ($teile['vereinsleben'] ?? false) {
            $tabellen[] = $this->vereinsleben($jahre, $heute);
        }

        if (($teile['mitglieder'] ?? false) || ($teile['beitraege'] ?? false)) {
            $tabellen[] = $this->briefcodes($jahre, (bool) ($teile['mitglieder'] ?? false), (bool) ($teile['beitraege'] ?? false));
        }

        $hinweise = [];
        if ("{$jahr}-12-31" > $heute) {
            $hinweise[] = "Das Jahr {$jahr} läuft noch: Stand ist heute, der ".Darstellung::datum($heute).'.';
        }

        return new Bericht('statistik', "Statistik {$jahr}", ($jahr - 2).'–'.$jahr, $tabellen, $hinweise);
    }

    /**
     * Codes auf Briefen (11.4, 7.9; 25.11.2026): nur Anzahlen je Jahr, nie wer. Zahlungen erkennt die Statistik am
     * Kennzeichen, das nur der GiroCode in den Verwendungszweck setzt; Banken brechen den Text um, darum ohne Leerzeichen.
     * Darum auch keine Links auf Listen (6.12.2026: aus Datenschutzgründen nicht sinnvoll).
     *
     * @param  list<int>  $jahre
     */
    public function briefcodes(array $jahre, bool $umstellung, bool $zahlungen): Tabelle
    {
        $spalten = [
            ...($umstellung ? [
                'Briefe mit persönlichem Code' => 'select count(*) from umstellcode where extract(year from erzeugt_am) = j.jahr',
                'Seite zum Code geöffnet' => 'select coalesce(sum(anzahl), 0) from umstellcode_aufruf where jahr = j.jahr',
                'auf E-Mail umgestellt' => 'select count(*) from umstellcode where extract(year from eingeloest_am) = j.jahr',
                'Lastschrift darüber beantragt' => 'select count(*) from bankverbindung_aenderung where umstellcode_id is not null and extract(year from eingegangen_am) = j.jahr',
            ] : []),
            ...($zahlungen ? [
                'Zahlungen über den GiroCode' => "select count(*) from kontoumsatz where betrag::numeric > 0 and rueckgabegrund is null
                    and regexp_replace(verwendungszweck, '\s', '', 'g') ~* 'Beitrag.*viaQR' and extract(year from buchungstag) = j.jahr",
            ] : []),
        ];
        $titel = array_keys($spalten);
        $werte = $spalten === [] ? [] : $this->jeJahr($jahre, null, 'select '.implode(', ', array_map(
            fn (int $i, string $sql): string => "({$sql}) as w{$i}", array_keys($titel), array_values($spalten))));
        $zeilen = [];
        foreach ($titel as $i => $t) {
            $zeilen[] = [$t, ...array_map(fn (int $j): int => (int) $werte[$j]->{"w{$i}"}, $jahre)];
        }

        return new Tabelle(
            'Codes auf Briefen',
            [['', Tabelle::TEXT], ...array_map(fn (int $j): array => [(string) $j, Tabelle::ANZAHL], $jahre)],
            $zeilen,
            hinweis: 'Nur Anzahlen. Öffnungen und Zahlungen über den GiroCode zählen erst, seit Fundus sie erfasst; mehrfaches Öffnen zählt je Browsersitzung einmal.',
        );
    }

    /** Anzahl der Mitglieder (aktiv und ruhend) am Ende des Tages */
    public function bestand(string $tag): int
    {
        return (int) DB::scalar(
            'select count(*) from mitgliedschaft_am(?::date) where mitglied',
            [$tag],
        );
    }

    /** @param list<int> $jahre */
    public function mitgliederentwicklung(array $jahre, string $heute): Tabelle
    {
        $zeilen = ['Mitglieder am Ende des Vorjahres', 'Eintritte', 'Austritte (wirksam im Jahr)', 'Zusammenführungen (Dubletten)',
            'Mitglieder am Stichtag', 'davon ruhend', 'davon Austritt zum Jahresende vorgemerkt', 'Veränderung zum Vorjahr'];
        // Eine Abfrage für alle Jahre (Messung 6.12.2026). Eintritt = erster Tag aktiv/ruhend; beendete Mitgliedschaften
        // getrennt nach echtem Austritt und Zusammenführung; vorgemerkt = noch Mitglied, Ende schon erfasst (meist
        // Kündigung) bis einschließlich Austritt zum 31.12.: zählt erst als Austritt, wenn es wirkt, im laufenden Jahr
        // also oft erst im Folgejahr.
        $daten = $this->jeJahr($jahre, $heute, "select
                (select count(*) from mitgliedschaft_am(make_date(j.jahr - 1, 12, 31)) where mitglied) as vorher,
                (select count(*) from (select min(lower(gueltig)) as beginn from mitgliedschaft_status
                   where status in ('aktiv', 'ruhend') group by mitgliedschaft_id) e where e.beginn between j.von and j.bis) as eintritte,
                (select count(*) from mitgliedschaft_status where status = 'beendet' and beendigungsgrund <> 'zusammenfuehrung'
                   and lower(gueltig) between j.von and j.bis) as austritte,
                (select count(*) from mitgliedschaft_status where status = 'beendet' and beendigungsgrund = 'zusammenfuehrung'
                   and lower(gueltig) between j.von and j.bis) as zusammenfuehrungen,
                m.jetzt, m.ruhend,
                (select count(*) from mitgliedschaft_status where status = 'beendet' and beendigungsgrund <> 'zusammenfuehrung'
                   and lower(gueltig) > j.bis and lower(gueltig) <= make_date(j.jahr + 1, 1, 1)) as vorgemerkt
              from (select count(*) filter (where mitglied) as jetzt, count(*) filter (where status = 'ruhend') as ruhend
                      from mitgliedschaft_am(j.bis)) m");
        $werte = array_fill_keys($zeilen, []);
        foreach ($jahre as $jahr) {
            $d = $daten[$jahr];
            $werte['Mitglieder am Ende des Vorjahres'][] = (int) $d->vorher;
            $werte['Eintritte'][] = (int) $d->eintritte;
            $werte['Austritte (wirksam im Jahr)'][] = (int) $d->austritte;
            $werte['Zusammenführungen (Dubletten)'][] = (int) $d->zusammenfuehrungen;
            $werte['Mitglieder am Stichtag'][] = (int) $d->jetzt;
            $werte['davon ruhend'][] = (int) $d->ruhend;
            $werte['davon Austritt zum Jahresende vorgemerkt'][] = (int) $d->vorgemerkt;
            $werte['Veränderung zum Vorjahr'][] = (int) $d->jetzt - (int) $d->vorher;
        }

        return new Tabelle(
            'Mitgliederentwicklung',
            [['', Tabelle::TEXT], ...array_map(fn (int $j): array => [(string) $j, Tabelle::ANZAHL], $jahre)],
            array_map(fn (string $z): array => [$z, ...$werte[$z]], $zeilen),
            [4],
            'Stichtag ist der 31.12., im laufenden Jahr heute. Ein Austritt zum 31.12. zählt im Folgejahr, weil das Mitglied am 31.12. noch dazugehört; '
            .'bis dahin steht er unter „Austritt zum Jahresende vorgemerkt“. Zusammenführungen beenden eine doppelte Mitgliedschaft derselben Person und sind kein Austritt.',
            verweise: $this->verweiseJeJahr($jahre, function (int $jahr) use ($heute): array {
                $bis = self::stichtag($jahr, $heute);
                $von = "{$jahr}-01-01";

                return [
                    0 => self::mitglieder(($jahr - 1).'-12-31', ['status' => ['aktiv', 'ruhend']]),
                    1 => self::mitglieder($bis, ['eintritt_ab' => $jahr, 'eintritt_bis' => $jahr]),
                    2 => self::mitglieder($bis, ['ende_von' => $von, 'ende_bis' => $bis, 'grund' => self::austrittsgruendeOhneZusammenfuehrung()]),
                    3 => self::mitglieder($bis, ['ende_von' => $von, 'ende_bis' => $bis, 'grund' => [Beendigungsgrund::Zusammenfuehrung->value]]),
                    4 => self::mitglieder($bis, ['status' => ['aktiv', 'ruhend']]),
                    5 => self::mitglieder($bis, ['status' => ['ruhend']]),
                    6 => self::mitglieder($bis, ['ende_von' => date('Y-m-d', (int) strtotime($bis.' +1 day')), 'ende_bis' => ($jahr + 1).'-01-01',
                        'grund' => self::austrittsgruendeOhneZusammenfuehrung()]),
                ];
            }),
        );
    }

    /** @param list<int> $jahre */
    public function austrittsgruende(array $jahre, string $heute): Tabelle
    {
        // Gründe sind Konstanten dieser Klasse, keine Eingabe
        $daten = $this->jeJahr($jahre, $heute, 'select '.implode(', ', array_map(
            fn (string $grund): string => "count(*) filter (where beendigungsgrund = '{$grund}') as {$grund}", array_keys(self::GRUENDE)))
            ." from mitgliedschaft_status where status = 'beendet' and lower(gueltig) between j.von and j.bis");
        $zeilen = [];
        foreach (self::GRUENDE as $grund => $bezeichnung) {
            $zeilen[] = [$bezeichnung, ...array_map(fn (int $j): int => (int) $daten[$j]->{$grund}, $jahre)];
        }

        return new Tabelle('Austritte nach Grund', [['Grund', Tabelle::TEXT], ...array_map(fn (int $j): array => [(string) $j, Tabelle::ANZAHL], $jahre)], $zeilen,
            verweise: $this->verweiseJeJahr($jahre, fn (int $jahr): array => array_map(
                fn (string $grund): array => self::mitglieder(self::stichtag($jahr, $heute),
                    ['ende_von' => "{$jahr}-01-01", 'ende_bis' => self::stichtag($jahr, $heute), 'grund' => [$grund]]),
                array_keys(self::GRUENDE))));
    }

    public function nachMitgliedsart(string $stichtag): Tabelle
    {
        $zeilen = DB::select(
            "select coalesce(mz.bezeichnung, 'ohne Mitgliedsart') as art, mz.mitgliedsart_id as id, count(*) as anzahl
               from mitgliedschaft_am(?::date) m
               left join mitgliedsart_zustand mz on mz.mitgliedsart_id = m.mitgliedsart_id and mz.gueltig @> ?::date
              where m.mitglied
              group by 1, 2 order by 3 desc, 1",
            [$stichtag, $stichtag],
        );
        $verweise = [];
        foreach ($zeilen as $z) {
            $verweise[(string) $z->art] = self::mitglieder($stichtag, $z->id === null
                ? ['status' => ['aktiv', 'ruhend'], 'ohne' => ['mitgliedsart']] : ['status' => ['aktiv', 'ruhend'], 'mitgliedsart' => [(int) $z->id]]);
        }

        return $this->verteilung('Mitglieder nach Mitgliedsart am '.Darstellung::datum($stichtag), 'Mitgliedsart',
            array_map(fn (\stdClass $z): array => [(string) $z->art, (int) $z->anzahl], $zeilen), verweise: $verweise, stichtag: $stichtag);
    }

    public function nachAlter(string $stichtag): Tabelle
    {
        $zeilen = DB::select(
            'select p.typ, extract(year from age(?::date, d.geburtsdatum))::int as alter
               from mitgliedschaft_am(?::date) m
               join partner p on p.id = m.partner_id
               left join personendaten d on d.partner_id = p.id and d.gueltig @> ?::date
              where m.mitglied',
            [$stichtag, $stichtag, $stichtag],
        );
        $zaehler = array_fill_keys([...array_column(self::ALTERSGRUPPEN, 1), 'ohne Geburtsdatum', 'Organisationen'], 0);
        foreach ($zeilen as $z) {
            if ($z->typ === 'organisation') {
                $zaehler['Organisationen']++;
            } elseif ($z->alter === null) {
                $zaehler['ohne Geburtsdatum']++;
            } else {
                foreach (self::ALTERSGRUPPEN as [$bis, $name]) {
                    if ((int) $z->alter <= $bis) {
                        $zaehler[$name]++;
                        break;
                    }
                }
            }
        }

        $verweise = ['ohne Geburtsdatum' => self::mitglieder($stichtag, ['status' => ['aktiv', 'ruhend'], 'ohne' => ['geburtsdatum']]),
            'Organisationen' => self::mitglieder($stichtag, ['status' => ['aktiv', 'ruhend'], 'typ' => 'organisation'])];
        $von = 0;
        // Ohne das Recht auf das Geburtsdatum bleiben die Altersgruppen Summen ohne Link: Die Liste verriete das Alter
        foreach (Gate::allows(Recht::GeburtsdatumSehen->value) ? self::ALTERSGRUPPEN : [] as [$bis, $name]) {
            $verweise[$name] = self::mitglieder($stichtag, ['status' => ['aktiv', 'ruhend'], 'alter_von' => $von > 0 ? $von : null, 'alter_bis' => $bis < 200 ? $bis : null]);
            $von = $bis + 1;
        }

        return $this->verteilung('Mitglieder nach Alter am '.Darstellung::datum($stichtag), 'Altersgruppe',
            array_map(fn (string $k, int $v): array => [$k, $v], array_keys($zaehler), $zaehler), weglassenWennNull: ['ohne Geburtsdatum', 'Organisationen'],
            verweise: $verweise, stichtag: $stichtag);
    }

    /** Die zehn häufigsten Orte der Wohnanschrift (sonst Postanschrift), der Rest zusammengefasst */
    public function nachOrt(string $stichtag): Tabelle
    {
        $zeilen = DB::select(
            "select coalesce(a.ort, 'ohne Anschrift') as ort, count(*) as anzahl
               from mitgliedschaft_am(?::date) m
               left join lateral partner_anschrift(m.partner_id, ?::date, 'wohn') a on a.rang = 1
              where m.mitglied
              group by 1 order by 2 desc, 1",
            [$stichtag, $stichtag],
        );
        $liste = array_map(fn (\stdClass $z): array => [(string) $z->ort, (int) $z->anzahl], $zeilen);
        if (count($liste) > 11) {
            $rest = array_sum(array_column(array_slice($liste, 10), 1));
            $liste = [...array_slice($liste, 0, 10), ['übrige Orte', $rest]];
        }

        // „übrige Orte“ und „ohne Anschrift“ bleiben ohne Link (keine einzelne Ortsangabe)
        $verweise = [];
        foreach ($liste as [$ort]) {
            if ($ort !== 'übrige Orte' && $ort !== 'ohne Anschrift') {
                $verweise[$ort] = self::mitglieder($stichtag, ['status' => ['aktiv', 'ruhend'], 'wohnort' => $ort]);
            }
        }

        return $this->verteilung('Mitglieder nach Wohnort am '.Darstellung::datum($stichtag), 'Ort', $liste, verweise: $verweise, stichtag: $stichtag);
    }

    /** Gewählte Jahresbeträge und Zahlweisen (Fachkonzept 7.2: frei wählbar ab Mindestbeitrag) */
    public function beitragsstruktur(string $stichtag): Tabelle
    {
        $zeilen = DB::select(
            'select bz.jahresbetrag::float as betrag, bz.zahlweise, bz.befreiungsgrund is not null as befreit
               from mitgliedschaft_am(?::date) m
               join beitragsvereinbarung b on b.mitgliedschaft_id = m.mitgliedschaft_id
               join beitragsvereinbarung_zustand bz on bz.beitragsvereinbarung_id = b.id and bz.gueltig @> ?::date
              where m.mitglied',
            [$stichtag, $stichtag],
        );
        $stufen = array_fill_keys([...array_column(self::BEITRAGSSTUFEN, 1), 'befreit'], [0, 0.0]);
        $zahlweisen = array_fill_keys(array_values(self::ZAHLWEISEN), 0);
        foreach ($zeilen as $z) {
            if ($z->befreit) {
                $stufen['befreit'][0]++;

                continue;
            }
            $betrag = (float) $z->betrag;
            foreach (self::BEITRAGSSTUFEN as [$bis, $name]) {
                if ($betrag <= $bis + 0.0001) {
                    $stufen[$name][0]++;
                    $stufen[$name][1] += $betrag;
                    break;
                }
            }
            $zahlweisen[self::ZAHLWEISEN[$z->zahlweise] ?? (string) $z->zahlweise] = ($zahlweisen[self::ZAHLWEISEN[$z->zahlweise] ?? (string) $z->zahlweise] ?? 0) + 1;
        }
        $liste = [];
        foreach ($stufen as $name => [$anzahl, $summe]) {
            $liste[] = [$name, $anzahl, $name === 'befreit' ? null : round($summe, 2)];
        }
        foreach ($zahlweisen as $name => $anzahl) {
            $liste[] = ['Zahlweise '.$name, $anzahl, null];
        }
        $zahlend = array_sum(array_map(fn (array $s): int => $s[0], array_diff_key($stufen, ['befreit' => 0])));
        $summe = array_sum(array_map(fn (array $s): float => $s[1], $stufen));
        $liste[] = ['Durchschnitt je zahlendem Mitglied', $zahlend, $zahlend > 0 ? round($summe / $zahlend, 2) : null];
        // Stufen als Jahresbeitrag von–bis (Grenzen wie BEITRAGSSTUFEN), befreit und Zahlweisen über die Zahlweise
        $verweise = [];
        $von = null;
        foreach (self::BEITRAGSSTUFEN as $i => [$bis, $name]) {
            $verweise[$i] = [1 => self::mitglieder($stichtag, ['status' => ['aktiv', 'ruhend'], 'beitrag_von' => $von,
                'beitrag_bis' => $bis === PHP_FLOAT_MAX ? null : number_format($bis, 2, '.', '')])];
            $von = number_format($bis + 0.01, 2, '.', '');
        }
        $verweise[count(self::BEITRAGSSTUFEN)] = [1 => self::mitglieder($stichtag, ['status' => ['aktiv', 'ruhend'], 'zahlweise' => ['befreit']])];
        foreach (array_keys(self::ZAHLWEISEN) as $i => $zahlweise) {
            $verweise[count(self::BEITRAGSSTUFEN) + 1 + $i] = [1 => self::mitglieder($stichtag, ['status' => ['aktiv', 'ruhend'], 'zahlweise' => [$zahlweise]])];
        }

        return new Tabelle('Beitragsstruktur am '.Darstellung::datum($stichtag),
            [['Jahresbeitrag', Tabelle::TEXT], ['Mitglieder', Tabelle::ANZAHL], ['Summe je Jahr', Tabelle::EURO]],
            $liste, [count($liste) - 1],
            'Vereinbarte Jahresbeträge laut Beitragsvereinbarung am Stichtag; ein Mitglied mit mehreren Beitragsarten zählt je Beitragsart.',
            verweise: $verweise);
    }

    /**
     * Beiträge Soll und Ist je Jahr der Fälligkeit (Fachkonzept 7.8): Soll, Gutschriften, Zahlungen, Ausbuchungen, offen.
     * Stand heute: Eine Zahlung im Folgejahr mindert das Offene des Fälligkeitsjahres.
     *
     * @param  list<int>  $jahre
     */
    public function beitraege(array $jahre): Tabelle
    {
        $zeilen = ['Forderungen (Soll)', 'Gutschriften', 'Zahlungen', 'Ausbuchungen', 'Offen'];
        $daten = $this->jeJahr($jahre, null,
            'select coalesce(sum(f.betrag), 0)::text as soll,
                    coalesce(sum(s.gutgeschrieben), 0)::text as gutschriften,
                    coalesce(sum(s.gezahlt), 0)::text as zahlungen,
                    coalesce(sum(s.ausgebucht), 0)::text as ausgebucht
               from forderung f join forderung_stand s on s.forderung_id = f.id where extract(year from f.faellig_am) = j.jahr');
        $werte = array_fill_keys($zeilen, []);
        foreach ($jahre as $jahr) {
            $z = $daten[$jahr];
            $werte['Forderungen (Soll)'][] = (string) $z->soll;
            $werte['Gutschriften'][] = (string) $z->gutschriften;
            $werte['Zahlungen'][] = (string) $z->zahlungen;
            $werte['Ausbuchungen'][] = (string) $z->ausgebucht;
            $werte['Offen'][] = number_format((float) $z->soll - (float) $z->gutschriften - (float) $z->zahlungen - (float) $z->ausgebucht, 2, '.', '');
        }

        return new Tabelle('Beiträge und Forderungen (Soll und Ist)',
            [['nach Jahr der Fälligkeit', Tabelle::TEXT], ...array_map(fn (int $j): array => [(string) $j, Tabelle::EURO], $jahre)],
            array_map(fn (string $z): array => [$z, ...$werte[$z]], $zeilen), [4],
            'Alle Forderungen (Beiträge, Umlagen, Gebühren, Rechnungen) nach dem Jahr ihrer Fälligkeit, Zahlungen bis heute.',
            verweise: $this->verweiseJeJahr($jahre, function (int $jahr): array {
                $liste = fn (): Listenverweis => Listenverweis::auf(Forderungsliste::class)->wert('faellig', $jahr)->werte('stand', []);

                return [
                    0 => ['liste' => $liste()->alsDaten()],
                    1 => ['liste' => $liste()->wert('mit', 'gutschrift')->alsDaten()],
                    2 => ['liste' => $liste()->wert('mit', 'zahlung')->alsDaten()],
                    3 => ['liste' => $liste()->wert('mit', 'ausbuchung')->alsDaten()],
                    4 => ['liste' => $liste()->werte('stand', ['offen'])->alsDaten()],
                ];
            }));
    }

    /** @param list<int> $jahre */
    public function lastschrift(array $jahre): Tabelle
    {
        $zeilen = ['Lastschriftläufe', 'Lastschriften', 'Summe', 'Rücklastschriften', 'Rücklastschriftquote'];
        $daten = $this->jeJahr($jahre, null,
            "select count(distinct l.id) as laeufe, count(p.id) as positionen, coalesce(sum(p.betrag), 0)::text as summe,
                    count(r.id) as rueck
               from lastschriftlauf l
               join lastschriftlauf_position p on p.lastschriftlauf_id = l.id and p.ausgeschlossen_am is null
               left join ruecklastschrift r on r.lastschriftlauf_position_id = p.id
              where extract(year from l.faelligkeit) = j.jahr and lastschriftlauf_status(l.id) <> 'verworfen'");
        $werte = array_fill_keys($zeilen, []);
        foreach ($jahre as $jahr) {
            $z = $daten[$jahr];
            $werte['Lastschriftläufe'][] = (int) $z->laeufe;
            $werte['Lastschriften'][] = (int) $z->positionen;
            $werte['Summe'][] = (string) $z->summe;
            $werte['Rücklastschriften'][] = (int) $z->rueck;
            $werte['Rücklastschriftquote'][] = (int) $z->positionen > 0 ? round(100 * (int) $z->rueck / (int) $z->positionen, 1) : null;
        }

        return new Tabelle('Lastschrift',
            [['nach Jahr der Fälligkeit', Tabelle::TEXT], ...array_map(fn (int $j): array => [(string) $j, Tabelle::ANZAHL], $jahre)],
            array_map(fn (string $z): array => [$z, ...$werte[$z]], $zeilen), [],
            'Läufe ohne verworfene; ausgeschlossene Positionen zählen nicht.',
            [2 => Tabelle::EURO, 4 => Tabelle::PROZENT],
            $this->verweiseJeJahr($jahre, function (int $jahr): array {
                $verweis = ['liste' => Listenverweis::auf(Lastschriftlaufliste::class)->wert('jahr', $jahr)
                    ->werte('status', array_values(array_diff(array_keys(Lastschriftlaeufe::STATUS), ['verworfen'])))->alsDaten()];

                return [0 => $verweis, 1 => $verweis, 2 => $verweis, 3 => $verweis];
            }),
        );
    }

    /**
     * Spenden und Zuwendungsbestätigungen (Fachkonzept 9, 16): nur Anzahlen und Summen, nie wer. Stornierte zählen nicht.
     * Spenden nach Spendendatum, Bestätigungen nach Ausstellungstag; eine Sammelbestätigung für 2026 im Januar 2027
     * zählt also 2027.
     *
     * @param  list<int>  $jahre
     */
    public function spenden(array $jahre): Tabelle
    {
        $zeilen = ['Spenden', 'Spenderinnen und Spender', 'Geldspenden', 'Sachspenden', 'Aufwandsspenden', 'Spenden gesamt',
            'davon zweckgebunden (Projekt)', 'Dauerspenden am Jahresende', 'Zuwendungsbestätigungen', 'bestätigte Summe'];
        $daten = $this->jeJahr($jahre, null,
            "select s.*, b.*,
                    (select count(*) from spendenvereinbarung_zustand where gueltig @> make_date(j.jahr, 12, 31) and status = 'aktiv') as dauer
               from (select count(*) as anzahl, count(distinct partner_id) as personen,
                            coalesce(sum(betrag) filter (where art = 'geld'), 0)::text as geld,
                            coalesce(sum(betrag) filter (where art = 'sach'), 0)::text as sach,
                            coalesce(sum(betrag) filter (where art = 'aufwand'), 0)::text as aufwand,
                            coalesce(sum(betrag), 0)::text as gesamt,
                            coalesce(sum(betrag) filter (where projekt_id is not null), 0)::text as projekt
                       from spende where storniert_am is null and extract(year from datum) = j.jahr) s,
                    (select count(*) as bestaetigungen, coalesce(sum(betrag), 0)::text as bestaetigt
                       from zuwendungsbestaetigung where storniert_am is null and extract(year from ausgestellt_am) = j.jahr) b");
        $werte = array_fill_keys($zeilen, []);
        foreach ($jahre as $jahr) {
            $s = $daten[$jahr];
            $werte['Spenden'][] = (int) $s->anzahl;
            $werte['Spenderinnen und Spender'][] = (int) $s->personen;
            $werte['Geldspenden'][] = (string) $s->geld;
            $werte['Sachspenden'][] = (string) $s->sach;
            $werte['Aufwandsspenden'][] = (string) $s->aufwand;
            $werte['Spenden gesamt'][] = (string) $s->gesamt;
            $werte['davon zweckgebunden (Projekt)'][] = (string) $s->projekt;
            $werte['Dauerspenden am Jahresende'][] = (int) $s->dauer;
            $werte['Zuwendungsbestätigungen'][] = (int) $s->bestaetigungen;
            $werte['bestätigte Summe'][] = (string) $s->bestaetigt;
        }

        return new Tabelle('Spenden und Zuwendungsbestätigungen',
            [['', Tabelle::TEXT], ...array_map(fn (int $j): array => [(string) $j, Tabelle::ANZAHL], $jahre)],
            array_map(fn (string $z): array => [$z, ...$werte[$z]], $zeilen), [],
            'Spenden nach Spendendatum, Bestätigungen nach Ausstellungstag; stornierte zählen nicht. Anonyme Spenden zählen bei den Spenden, nicht bei den Personen.',
            [2 => Tabelle::EURO, 3 => Tabelle::EURO, 4 => Tabelle::EURO, 5 => Tabelle::EURO, 6 => Tabelle::EURO, 9 => Tabelle::EURO],
            $this->verweiseJeJahr($jahre, function (int $jahr): array {
                $spenden = fn (): Listenverweis => Listenverweis::auf(Spendenliste::class)->spalteJahre('datum', $jahr)->spalteWerte('stand', ['erfasst']);
                $bestaetigungen = ['liste' => Listenverweis::auf(Bestaetigungsliste::class)->spalteJahre('ausgestellt_am', $jahr)
                    ->spalteWerte('stand', ['gültig', 'zu berichtigen'])->alsDaten()];

                return [
                    0 => ['liste' => $spenden()->alsDaten()],
                    1 => ['liste' => $spenden()->alsDaten()],
                    2 => ['liste' => $spenden()->spalteWerte('art', ['geld'])->alsDaten()],
                    3 => ['liste' => $spenden()->spalteWerte('art', ['sach'])->alsDaten()],
                    4 => ['liste' => $spenden()->spalteWerte('art', ['aufwand'])->alsDaten()],
                    5 => ['liste' => $spenden()->alsDaten()],
                    6 => ['liste' => $spenden()->wert('zweck', 'gebunden')->alsDaten()],
                    7 => ['liste' => Listenverweis::auf(Dauerspendenliste::class)->stichtag("{$jahr}-12-31")
                        ->spalteWerte('stand', ['aktiv', 'Rate ausgeblieben'])->alsDaten()],
                    8 => $bestaetigungen,
                    9 => $bestaetigungen,
                ];
            }),
        );
    }

    /** @param list<int> $jahre */
    public function foerderungen(array $jahre): Tabelle
    {
        $zeilen = ['Anträge eingegangen', 'beantragt', 'Bewilligungen', 'bewilligt', 'Ablehnungen', 'ausgezahlt'];
        $daten = $this->jeJahr($jahre, null,
            "select (select count(*) from antrag where jahr = j.jahr) as eingang,
                    (select coalesce(sum(v.betrag), 0)::text from antrag a
                       join antrag_version v on v.antrag_id = a.id and v.version = 1 where a.jahr = j.jahr) as beantragt,
                    e.*,
                    (select coalesce(sum(betrag), 0)::text from antrag_auszahlung
                      where freigabe_ergebnis = 'freigegeben' and extract(year from ausgezahlt_am) = j.jahr) as ausgezahlt
               from (select count(*) filter (where e.ergebnis in ('bewilligt', 'teilbewilligt')) as bewilligungen,
                            coalesce(sum(e.betrag) filter (where e.ergebnis in ('bewilligt', 'teilbewilligt')), 0)::text as bewilligt,
                            count(*) filter (where e.ergebnis = 'abgelehnt') as ablehnungen
                       from antrag_entscheidung e join beschluss b on b.id = e.beschluss_id
                      where extract(year from b.gefasst_am) = j.jahr) e");
        $werte = array_fill_keys($zeilen, []);
        foreach ($jahre as $jahr) {
            $z = $daten[$jahr];
            $werte['Anträge eingegangen'][] = (int) $z->eingang;
            $werte['beantragt'][] = (string) $z->beantragt;
            $werte['Bewilligungen'][] = (int) $z->bewilligungen;
            $werte['bewilligt'][] = (string) $z->bewilligt;
            $werte['Ablehnungen'][] = (int) $z->ablehnungen;
            $werte['ausgezahlt'][] = (string) $z->ausgezahlt;
        }

        return new Tabelle('Förderungen (Fördermittelbericht)',
            [['', Tabelle::TEXT], ...array_map(fn (int $j): array => [(string) $j, Tabelle::ANZAHL], $jahre)],
            array_map(fn (string $z): array => [$z, ...$werte[$z]], $zeilen), [],
            'Eingang nach Antragsjahr, Bewilligung nach Beschlussdatum, Auszahlung nach Auszahlungstag (nur freigegebene).',
            [1 => Tabelle::EURO, 3 => Tabelle::EURO, 5 => Tabelle::EURO],
            $this->verweiseJeJahr($jahre, fn (int $jahr): array => [
                0 => self::antraege(['jahr' => $jahr]),
                1 => self::antraege(['jahr' => $jahr]),
                2 => self::antraege(['entschieden' => $jahr, 'ergebnis' => 'bewilligt']),
                3 => self::antraege(['entschieden' => $jahr, 'ergebnis' => 'bewilligt']),
                4 => self::antraege(['entschieden' => $jahr, 'ergebnis' => 'abgelehnt']),
                5 => self::antraege(['ausgezahlt' => $jahr]),
            ]),
        );
    }

    public function foerderungenNachArt(int $jahr): Tabelle
    {
        $zeilen = DB::select(
            "select coalesce(az.bezeichnung, 'ohne Art') as art, aa.id,
                    count(distinct a.id) filter (where a.jahr = ?) as eingang,
                    coalesce((select sum(e.betrag) from antrag_entscheidung e join beschluss b on b.id = e.beschluss_id join antrag a2 on a2.id = e.antrag_id
                               where a2.antragsart_id = aa.id and e.ergebnis in ('bewilligt', 'teilbewilligt') and extract(year from b.gefasst_am) = ?), 0)::text as bewilligt,
                    coalesce((select sum(x.betrag) from antrag_auszahlung x join antrag a3 on a3.id = x.antrag_id
                               where a3.antragsart_id = aa.id and x.freigabe_ergebnis = 'freigegeben' and extract(year from x.ausgezahlt_am) = ?), 0)::text as ausgezahlt
               from antragsart aa
               left join antragsart_zustand az on az.antragsart_id = aa.id and az.gueltig @> ?::date
               left join antrag a on a.antragsart_id = aa.id
              group by aa.id, az.bezeichnung order by 1",
            [$jahr, $jahr, $jahr, "{$jahr}-12-31"],
        );
        $zeilen = array_values(array_filter($zeilen, fn (\stdClass $z): bool => (int) $z->eingang > 0 || (float) $z->bewilligt !== 0.0 || (float) $z->ausgezahlt !== 0.0));
        $liste = array_map(fn (\stdClass $z): array => [(string) $z->art, (int) $z->eingang, (string) $z->bewilligt, (string) $z->ausgezahlt], $zeilen);
        $verweise = array_map(fn (\stdClass $z): array => [
            1 => self::antraege(['jahr' => $jahr, 'art' => (int) $z->id]),
            2 => self::antraege(['entschieden' => $jahr, 'ergebnis' => 'bewilligt', 'art' => (int) $z->id]),
            3 => self::antraege(['ausgezahlt' => $jahr, 'art' => (int) $z->id]),
        ], $zeilen);
        if ($liste !== []) {
            $liste[] = ['Summe', array_sum(array_column($liste, 1)),
                number_format(array_sum(array_map('floatval', array_column($liste, 2))), 2, '.', ''),
                number_format(array_sum(array_map('floatval', array_column($liste, 3))), 2, '.', '')];
        }

        return new Tabelle("Förderungen {$jahr} nach Antragsart",
            [['Antragsart', Tabelle::TEXT], ['Anträge', Tabelle::ANZAHL], ['bewilligt', Tabelle::EURO], ['ausgezahlt', Tabelle::EURO]],
            $liste, $liste === [] ? [] : [count($liste) - 1], verweise: $verweise);
    }

    /** @param list<int> $jahre */
    public function vereinsleben(array $jahre, string $heute): Tabelle
    {
        $zeilen = ['Veranstaltungen', 'Mitgliederversammlungen', 'Vorstandsbeschlüsse'];
        $daten = $this->jeJahr($jahre, $heute,
            "select (select count(*) from veranstaltung where not abgesagt and beginn::date between j.von and j.bis) as veranstaltungen,
                    (select count(*) from versammlung where status = 'durchgefuehrt' and datum between j.von and j.bis) as versammlungen,
                    (select count(*) from beschluss b join gremium g on g.id = b.gremium_id
                      where g.art = 'vorstand' and b.gefasst_am between j.von and j.bis) as beschluesse");
        $werte = [
            'Veranstaltungen' => array_map(fn (int $j): int => (int) $daten[$j]->veranstaltungen, $jahre),
            'Mitgliederversammlungen' => array_map(fn (int $j): int => (int) $daten[$j]->versammlungen, $jahre),
            'Vorstandsbeschlüsse' => array_map(fn (int $j): int => (int) $daten[$j]->beschluesse, $jahre),
        ];

        return new Tabelle('Vereinsleben',
            [['', Tabelle::TEXT], ...array_map(fn (int $j): array => [(string) $j, Tabelle::ANZAHL], $jahre)],
            array_map(fn (string $z): array => [$z, ...$werte[$z]], $zeilen), [],
            'Veranstaltungen ohne abgesagte, mit Beginn im Jahr.',
            verweise: $this->verweiseJeJahr($jahre, function (int $jahr) use ($heute): array {
                $von = "{$jahr}-01-01";
                $bis = self::stichtag($jahr, $heute);

                return [
                    0 => ['liste' => Listenverweis::auf(Veranstaltungsliste::class)->ohne('zeit')
                        ->filter('zeitraum', ['von' => $von, 'bis' => $bis])->wert('abgesagt', 'nein')->alsDaten()],
                    1 => ['liste' => Listenverweis::auf(Versammlungsliste::class)->spalteJahre('datum', $jahr)->spalteWerte('status', ['durchgefuehrt'])->alsDaten()],
                    2 => ['liste' => Listenverweis::auf(Beschlussliste::class)->filter('gefasst', ['von' => $von, 'bis' => $bis])->wert('gremienart', 'vorstand')->alsDaten()],
                ];
            }));
    }

    /**
     * Eine Abfrage für mehrere Jahre statt einer je Jahr und Kennzahl (Messung 6.12.2026: 89 Abfragen für den Bericht).
     * `$select` ist eine Unterabfrage, die je Jahr genau eine Zeile liefert und `j.jahr`, `j.von` (1.1.) und `j.bis`
     * (Stichtag: 31.12., im laufenden Jahr heute) nutzen darf. Sie kommt nur aus dieser Klasse, nie aus einer Eingabe.
     *
     * @param  list<int>  $jahre
     * @return array<int, \stdClass> je Jahr die Zeile
     */
    private function jeJahr(array $jahre, ?string $heute, string $select): array
    {
        $zeilen = DB::select(
            "select j.jahr, x.* from (select jahr, make_date(jahr, 1, 1) as von, least(make_date(jahr, 12, 31), ?::date) as bis
                                        from unnest(?::int[]) as jahr) j
               cross join lateral ({$select}) x",
            [$heute ?? '9999-12-31', '{'.implode(',', array_map(intval(...), $jahre)).'}'],
        );
        $ergebnis = [];
        foreach ($zeilen as $z) {
            $ergebnis[(int) $z->jahr] = $z;
        }

        return $ergebnis;
    }

    /**
     * Verteilung mit Anteil in Prozent und Summenzeile.
     *
     * @param  array<int, array{0: string, 1: int}>  $liste
     * @param  list<string>  $weglassenWennNull
     * @param  array<string, array<string, mixed>>  $verweise  je Bezeichnung der Verweis der Anzahl
     * @param  string|null  $stichtag  für den Verweis der Summenzeile (alle Mitglieder am Stichtag)
     */
    private function verteilung(string $titel, string $kopf, array $liste, array $weglassenWennNull = [], array $verweise = [], ?string $stichtag = null): Tabelle
    {
        $liste = array_values(array_filter($liste, fn (array $z): bool => $z[1] > 0 || ! in_array($z[0], $weglassenWennNull, true)));
        $summe = array_sum(array_column($liste, 1));
        $zeilen = array_map(fn (array $z): array => [$z[0], $z[1], $summe > 0 ? round(100 * $z[1] / $summe, 1) : null], $liste);
        $zeilen[] = ['Summe', $summe, $summe > 0 ? 100.0 : null];
        $zellverweise = [];
        foreach ($liste as $i => [$bezeichnung]) {
            if (isset($verweise[$bezeichnung])) {
                $zellverweise[$i] = [1 => $verweise[$bezeichnung]];
            }
        }
        if ($stichtag !== null) {
            $zellverweise[count($zeilen) - 1] = [1 => self::mitglieder($stichtag, ['status' => ['aktiv', 'ruhend']])];
        }

        return new Tabelle($titel, [[$kopf, Tabelle::TEXT], ['Mitglieder', Tabelle::ANZAHL], ['Anteil', Tabelle::PROZENT]], $zeilen, [count($zeilen) - 1],
            verweise: $zellverweise);
    }

    /**
     * Verweise einer Tabelle mit Jahren als Spalten: je Jahr die Verweise je Zeile → [Zeile][Spalte].
     *
     * @param  list<int>  $jahre
     * @param  \Closure(int): array<int, array<string, mixed>>  $jeJahr
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function verweiseJeJahr(array $jahre, \Closure $jeJahr): array
    {
        $verweise = [];
        foreach ($jahre as $spalte => $jahr) {
            foreach ($jeJahr($jahr) as $zeile => $verweis) {
                $verweise[$zeile][$spalte + 1] = $verweis;
            }
        }

        return $verweise;
    }

    /**
     * Mitgliederliste zum Stichtag mit den Kriterien des Mitgliederfilters. Der Status steht immer drin (leer = alle),
     * sonst griffe die Vorgabe „laufend“ der Liste.
     *
     * @param  array<string, mixed>  $definition
     * @return array{liste: array<string, mixed>}
     */
    private static function mitglieder(string $stichtag, array $definition): array
    {
        $filter = array_filter(Mitgliederfilter::zuTabellenfiltern($definition),
            fn (array $zustand, string $name): bool => $name === 'status' || array_filter($zustand, fn (mixed $w): bool => $w !== null && $w !== []) !== [],
            ARRAY_FILTER_USE_BOTH);

        return ['liste' => Listenverweis::auf(Mitgliederliste::class)->stichtag($stichtag)->filterAlle($filter)->alsDaten()];
    }

    /**
     * Antragsliste mit allen Anträgen (statt der Vorgabe „offen“) und den Filtern.
     *
     * @param  array<string, int|string>  $filter  Name => Wert der Auswahlfilter
     * @return array{liste: array<string, mixed>}
     */
    private static function antraege(array $filter): array
    {
        $verweis = Listenverweis::auf(Antragsliste::class)->ohne('ansicht');
        foreach ($filter as $name => $wert) {
            $verweis->wert($name, $wert);
        }

        return ['liste' => $verweis->alsDaten()];
    }

    /** @return list<string> Gründe eines echten Austritts (ohne Zusammenführung, Fachkonzept 6.4) */
    private static function austrittsgruendeOhneZusammenfuehrung(): array
    {
        return array_values(array_diff(array_column(Beendigungsgrund::cases(), 'value'), [Beendigungsgrund::Zusammenfuehrung->value]));
    }
}
