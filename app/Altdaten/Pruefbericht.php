<?php

declare(strict_types=1);

namespace App\Altdaten;

use App\Support\Csv;
use Carbon\CarbonImmutable;

/**
 * Ergebnis eines Importlaufs: was übernommen wurde, was nicht, und alles, was ein Mensch ansehen soll
 * (Fachkonzept 6.5, Ablauf Schritt 2, 3 und 5). Der Probelauf und der Echtlauf liefern denselben Bericht.
 */
final class Pruefbericht
{
    /** @var list<string> allgemeine Hinweise zur Datei und zu den Einstellungen */
    public array $allgemein = [];

    /** @var array<int, array{zeile: int, nummer: ?int, name: string, ergebnis: string, meldungen: list<Meldung>, werte: array<string, mixed>}> Zeile → Ergebnis, mit den Rohwerten für die anonymisierten Beispielzeilen */
    public array $zeilen = [];

    /** Zahlen für den Abgleich mit dem Altsystem (Schritt 5) */
    public int $mitgliederLautDatei = 0;

    public int $lastschriftzahlerLautDatei = 0;

    public string $beitragssummeLautDatei = '0.00';

    public int $mitgliederUebernommen = 0;

    /** Übernommene Mitglieder, deren Mitgliedschaft am Beitragsstart noch läuft (Gegenstück zu mitgliederLautDatei) */
    public int $laufendeUebernommen = 0;

    /** Beitragsvereinbarungen mit Lastschrift und Mandat (Gegenstück zu lastschriftzahlerLautDatei) */
    public int $lastschriftzahlerUebernommen = 0;

    /** Mandate, die wegen doppelter Referenz eine neue Referenz bekommen haben */
    public int $neueReferenzen = 0;

    public int $anonymUebernommen = 0;

    public int $schonVorhanden = 0;

    /** Zeilen, die als Dublette in der Mitgliedschaft einer anderen Zeile aufgegangen sind (Dubletten) */
    public int $zusammengefasst = 0;

    /** Mandate, die Fundus für Lastschriftzahler ohne Mandatsreferenz mit neuer Referenz ergänzt hat */
    public int $mandateErgaenzt = 0;

    /** Mitteilungen an Mitglieder im Ausgang (zusammengefasst oder Mandat ergänzt) */
    public int $mitteilungen = 0;

    public int $nichtUebernommen = 0;

    public int $mandateAngelegt = 0;

    /** davon wegen eines Austritts im Altsystem gleich widerrufen (Importregel 20.11.2026) */
    public int $mandateBeendet = 0;

    /** Notizen am Partner aus „Hinweis“ und nicht verwendbarem Kündigungsdatum */
    public int $notizenAngelegt = 0;

    public int $vereinbarungenAngelegt = 0;

    public string $beitragssummeUebernommen = '0.00';

    public ?int $naechsteMitgliedsnummer = null;

    /** @var list<array{zeile: int, nummer: int, name: string, referenz: string}> Mandate, die als Erstlastschrift laufen */
    public array $erstlastschriften = [];

    public int $folgelastschriften = 0;

    /** @var array<string, int> Austrittsdaten nach Tag und Monat („31.12.“ → Anzahl), zur Probe der Annahme „letzter Tag“ */
    public array $austrittstage = [];

    /** @var array<string, int> Austritts- bzw. Eintrittsjahr der nur anonym übernommenen Ehemaligen, für die Statistik */
    public array $anonymNachJahr = [];

    /** Beitragsstart (JJJJ-MM-TT): Stichtag des Abgleichs */
    public ?string $beitragsstart = null;

    /** @var list<string> Daten der Einstellungen (JJJJ-MM-TT), die die teilbare Fassung nicht verschiebt */
    public array $festeDaten = [];

    public function __construct(public readonly string $datei, public readonly bool $echt) {}

    /**
     * Ergebnis der Zeile vermerken: uebernommen, anonym, schon_vorhanden, zusammengefasst oder nicht_uebernommen.
     *
     * @param  array<string, mixed>  $werte  die Rohwerte der Exportzeile
     */
    public function zeile(int $zeile, ?int $nummer, string $name, string $ergebnis, array $werte = []): void
    {
        $this->zeilen[$zeile] = ['zeile' => $zeile, 'nummer' => $nummer, 'name' => $name, 'ergebnis' => $ergebnis, 'meldungen' => [], 'werte' => $werte];
    }

    /**
     * Die teilbare Fassung (Fachkonzept 6.5, Schritt 2): nur Zähler und je Prüfgrund anonymisierte
     * Beispielzeilen. Jeder Aufruf würfelt einen neuen Datumsversatz.
     */
    public function teilbar(?Anonymisierung $anonymisierung = null): string
    {
        return new TeilbareFassung($this, $anonymisierung ?? new Anonymisierung(festeDaten: $this->festeDaten))->markdown();
    }

    /**
     * Ergebnistabelle für Konsole und teilbare Fassung.
     *
     * @return list<array{string, int}>
     */
    public function ergebnis(): array
    {
        return [
            ['Mitglieder übernommen', $this->mitgliederUebernommen],
            ['Ehemalige nur anonym übernommen (Löschfrist abgelaufen)', $this->anonymUebernommen],
            ['Schon vorhanden (übersprungen)', $this->schonVorhanden],
            ['Zusammengefasst (dieselbe Person mehrfach Mitglied)', $this->zusammengefasst],
            ['Nicht übernommen (Fehler)', $this->nichtUebernommen],
            ['Mandate angelegt', $this->mandateAngelegt],
            ['davon mit neuer Referenz ergänzt (ohne Mandatsreferenz im Altsystem)', $this->mandateErgaenzt],
            ['davon wegen Austritt widerrufen', $this->mandateBeendet],
            ['Notizen am Partner', $this->notizenAngelegt],
            ['Beitragsvereinbarungen angelegt', $this->vereinbarungenAngelegt],
            ['Mitteilungen im Ausgang', $this->mitteilungen],
            ['Zeilen mit Klärungsbedarf', $this->zeilenMit(Meldung::KLAERUNG)],
        ];
    }

    /**
     * Abgleich mit dem Altsystem (Fachkonzept 6.5, Schritt 5), beide Seiten zum Beitragsstart gezählt: laufende
     * Mitglieder, Lastschriftzahler mit Mandat und Summe der Jahresbeiträge. Gleiche Tabelle in der Konsole und in
     * der teilbaren Fassung.
     *
     * @return list<array{string, int|string, int|string}>
     */
    public function abgleich(): array
    {
        $stichtag = $this->beitragsstart === null ? '' : ' am '.CarbonImmutable::parse($this->beitragsstart)->format('d.m.Y');

        return [
            ["laufende Mitglieder{$stichtag}", $this->mitgliederLautDatei, $this->laufendeUebernommen],
            ['Lastschriftzahler mit Mandat', $this->lastschriftzahlerLautDatei, $this->lastschriftzahlerUebernommen],
            ['Summe Jahresbeiträge (EUR)', $this->beitragssummeLautDatei, $this->beitragssummeUebernommen],
        ];
    }

    /** Woher eine Differenz im Abgleich kommt: Anzahl Zeilen je Grund, der sie erklärt. */
    public function abgleichErklaerung(): string
    {
        $gruende = $this->jeGrund();
        $teile = [];
        foreach (['lastschrift_ohne_mandat' => 'Lastschrift ohne Mandat', 'mandat_fehlt' => 'Mandat nicht angelegt', 'bankverbindung_fehlt' => 'Bankverbindung nicht angelegt', 'vereinbarung_fehlt' => 'Beitragsvereinbarung nicht angelegt'] as $code => $text) {
            $n = $gruende[Meldung::KLAERUNG][$code] ?? 0;
            if ($n > 0) {
                $teile[] = "{$text}: {$n}";
            }
        }
        if ($this->neueReferenzen > 0) {
            $teile[] = "Mandate mit neuer Referenz (doppelt im Altsystem): {$this->neueReferenzen}";
        }
        if ($this->mandateErgaenzt > 0) {
            $teile[] = "Mandate ergänzt (Lastschrift ohne Mandatsreferenz): {$this->mandateErgaenzt}";
        }
        $erklaerung = $teile === [] ? '' : 'Zum Abgleich der Lastschriftzahler: '.implode('; ', $teile).'.';
        if ($this->zusammengefasst > 0) {
            $erklaerung = trim($erklaerung." Laufende Mitglieder und Lastschriftzahler: {$this->zusammengefasst} Zeile(n) sind als Dublette in einer anderen Mitgliedschaft aufgegangen (Beitrag dort addiert).");
        }

        return $erklaerung;
    }

    public function melden(int $zeile, Meldung $meldung): void
    {
        $this->zeilen[$zeile]['meldungen'][] = $meldung;
    }

    /**
     * Anzahl der Meldungen je Stufe und Code, für die Zusammenfassung „Prüfliste je Grund“.
     *
     * @return array<string, array<string, int>> Stufe → Code → Anzahl Zeilen
     */
    public function jeGrund(): array
    {
        $summe = [];
        foreach ($this->zeilen as $z) {
            foreach ($z['meldungen'] as $m) {
                $summe[$m->stufe][$m->code] = ($summe[$m->stufe][$m->code] ?? 0) + 1;
            }
        }
        foreach ($summe as &$codes) {
            arsort($codes);
        }

        return $summe;
    }

    /** Zeilen mit mindestens einer Meldung der Stufe */
    public function zeilenMit(string $stufe): int
    {
        return count(array_filter($this->zeilen, fn (array $z): bool => array_filter($z['meldungen'], fn (Meldung $m): bool => $m->stufe === $stufe) !== []));
    }

    /**
     * Die Prüfliste als CSV (Semikolon, UTF-8 mit BOM, öffnet in Excel richtig): eine Zeile je Meldung,
     * damit sich die Daten im Altsystem oder in der Exportdatei gezielt nachbessern lassen.
     */
    public function alsCsv(): string
    {
        $strom = fopen('php://temp', 'r+');
        if ($strom === false) {
            throw new \RuntimeException('Zwischenspeicher nicht verfügbar.');
        }
        fputcsv($strom, ['Zeile', 'PersNr', 'Name', 'Ergebnis', 'Stufe', 'Grund', 'Meldung'], ';', '"', '');
        foreach ($this->zeilen as $z) {
            foreach ($z['meldungen'] as $m) {
                fputcsv($strom, array_map(fn (mixed $w): string => Csv::feld((string) $w), [$z['zeile'], $z['nummer'], $z['name'], $z['ergebnis'], $m->stufe, $m->code, $m->text]), ';', '"', '');
            }
        }
        rewind($strom);

        return "\xEF\xBB\xBF".stream_get_contents($strom);
    }
}
