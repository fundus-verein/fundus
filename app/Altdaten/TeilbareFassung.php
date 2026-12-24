<?php

declare(strict_types=1);

namespace App\Altdaten;

/**
 * Teilbare Fassung des Prüfprotokolls (Fachkonzept 6.5, Schritt 2) als Markdown.
 *
 * Enthält nur Zähler, Wertetabellen der Klartext-Spalten, die Formen ausgewählter Spalten und je
 * Prüfgrund bis zu drei anonymisierte Beispielzeilen. Darf weitergegeben werden, etwa um Formatfragen
 * zum Altsystem zu klären. Was hier fehlt, steht in der vollständigen Prüfliste (--bericht).
 */
final class TeilbareFassung
{
    /** Überschriften wie im Export von FIRMA&VEREIN */
    public const array UEBERSCHRIFT = [
        'persnr' => 'PersNr', 'name' => 'Name', 'vorname' => 'Vorname', 'titel' => 'Titel', 'land' => 'Land', 'plz' => 'PLZ',
        'ort' => 'Ort', 'strasse' => 'Strasse', 'hausnr' => 'HausNr', 'strassehausnr' => 'StrasseHausNr', 'lieferantennr' => 'LieferantenNr',
        'hinweis' => 'Hinweis', 'briefanrede' => 'BriefAnrede', 'email' => 'eMail', 'kontoinhaber' => 'KontoInhaber', 'zahlmerkmal' => 'Zahlmerkmal',
        'iban' => 'IBAN', 'bic' => 'BIC', 'mandatsref' => 'MandatsRef', 'mandatsdat' => 'MandatsDat', 'betraege' => 'Beträge',
        'eintritt' => 'Eintritt', 'kuendigung' => 'Kündigung', 'austritt' => 'Austritt',
    ];

    /** Spalten, deren Form (nicht Wert) als Zählung erscheint: dort entstehen die meisten Formatfragen. */
    private const array FORMEN = ['persnr', 'plz', 'hausnr', 'iban', 'bic', 'mandatsref', 'mandatsdat', 'eintritt', 'kuendigung', 'austritt'];

    private const int BEISPIELE = 3;

    private const int HOECHSTENS_WERTE = 25;

    /** @var list<string> */
    private array $zeilen = [];

    public function __construct(private readonly Pruefbericht $bericht, private readonly Anonymisierung $anonym) {}

    public function markdown(): string
    {
        $b = $this->bericht;
        $this->zeilen = [];

        $this->z('# Prüfprotokoll Altdatenimport, teilbare Fassung');
        $this->z();
        $this->z(($b->echt ? 'Übernahme' : 'Probelauf').' aus FIRMA&VEREIN. Diese Fassung enthält keine personenbezogenen Daten und darf weitergegeben werden:');
        $this->z('Namen, Anschriften, E-Mail, Kontoinhaber, IBAN, BIC und Mandatsreferenz sind formerhaltend maskiert (Buchstaben → X/x, Ziffern → 9, Satz- und Leerzeichen bleiben),');
        $this->z('Mitgliedsnummern durch Ersatznummern (E1, E2 …) ersetzt, Datumsangaben um einen festen, nicht genannten Versatz in ganzen Jahren verschoben (Tag und Monat bleiben), Hinweistexte nur als Länge.');
        $this->z('Zahlmerkmal, Beträge und Land stehen im Klartext.');

        $this->abschnitt('Allgemein');
        foreach ($b->allgemein as $text) {
            $this->z('- '.$this->anonym->allgemein($text, $b->datei));
        }

        $this->abschnitt('Ergebnis');
        $this->tabelle(['Ergebnis', 'Anzahl'], $b->ergebnis());
        $this->z();
        $this->tabelle(['Abgleich', 'laut Datei', 'in Fundus'], $b->abgleich());
        $this->z();
        if ($b->abgleichErklaerung() !== '') {
            $this->z($b->abgleichErklaerung());
            $this->z();
        }
        $this->z("Mandate mit Folgelastschrift: {$b->folgelastschriften}; als Erstlastschrift (FRST): ".count($b->erstlastschriften).'.');
        if ($b->austrittstage !== []) {
            $tage = $b->austrittstage;
            arsort($tage);
            $this->z('Austrittsdaten nach Tag.Monat (nur Anzahl): '.implode(', ', array_map(fn (string $t, int $n): string => "{$t} → {$n}", array_keys($tage), array_values($tage))).'.');
        }

        $this->abschnitt('Werte im Klartext');
        foreach (Anonymisierung::KLARTEXT as $spalte) {
            $this->zaehlung(self::UEBERSCHRIFT[$spalte], fn (mixed $roh): ?string => $this->anonym->spalte($spalte, $roh), $spalte);
        }

        $this->abschnitt('Formen');
        $this->z('Wie die Werte aussehen, ohne die Werte selbst; Datumsangaben als Form des Originals.');
        $this->z();
        foreach (self::FORMEN as $spalte) {
            $this->zaehlung(self::UEBERSCHRIFT[$spalte], fn (mixed $roh): ?string => self::form($spalte, $roh), $spalte);
        }

        $this->pruefgruende();

        return rtrim(implode("\n", $this->zeilen))."\n";
    }

    /** Je Stufe und Grund: Anzahl und bis zu drei Beispielzeilen mit verschiedenen Meldungen. */
    private function pruefgruende(): void
    {
        $titel = [Meldung::FEHLER => 'Fehler (Zeile nicht oder nur teilweise übernommen)', Meldung::KLAERUNG => 'Prüfliste (übernommen, bitte ansehen)', Meldung::HINWEIS => 'Hinweise'];
        $gruende = $this->bericht->jeGrund();
        foreach ($titel as $stufe => $ueberschrift) {
            if (! isset($gruende[$stufe])) {
                continue;
            }
            $this->abschnitt($ueberschrift);
            foreach ($gruende[$stufe] as $code => $anzahl) {
                $this->z("### {$code} ({$anzahl} ".($anzahl === 1 ? 'Zeile' : 'Zeilen').')');
                $this->z();
                foreach ($this->beispiele($stufe, $code) as $nr => $beispiel) {
                    $this->z('Beispiel '.($nr + 1).': '.$beispiel['meldung']);
                    $this->z();
                    $this->tabelle(['Spalte', 'Wert (anonymisiert)'], $beispiel['werte']);
                    $this->z();
                }
            }
        }
    }

    /** @return list<array{meldung: string, werte: list<array{string, string}>}> */
    private function beispiele(string $stufe, string $code): array
    {
        $gefunden = [];
        foreach ($this->bericht->zeilen as $z) {
            foreach ($z['meldungen'] as $m) {
                if ($m->stufe !== $stufe || $m->code !== $code) {
                    continue;
                }
                $text = $this->anonym->meldung($m->text, $z['werte']);
                if (isset($gefunden[$text])) {
                    continue;
                }
                $werte = [];
                foreach (self::UEBERSCHRIFT as $spalte => $name) {
                    $wert = $this->anonym->spalte($spalte, $z['werte'][$spalte] ?? null);
                    if ($wert !== null) {
                        $werte[] = [$name, $wert];
                    }
                }
                $gefunden[$text] = ['meldung' => $text, 'werte' => $werte];
                if (count($gefunden) >= self::BEISPIELE) {
                    return array_values($gefunden);
                }
            }
        }

        return array_values($gefunden);
    }

    /** Form eines Wertes für die Zählung: maskiert, Datumsangaben als Form des Originaltexts. */
    private static function form(string $spalte, mixed $roh): ?string
    {
        if (is_int($roh) || is_float($roh)) {
            return in_array($spalte, Anonymisierung::DATUM, true) ? '(Datumszelle aus Excel)' : Anonymisierung::maske((string) Bereinigung::text($roh)).' (Zahl)';
        }
        if ($roh instanceof \DateTimeInterface) {
            return '(Datumswert)';
        }
        $text = Bereinigung::text($roh);

        return $text === null ? null : Anonymisierung::maske($text);
    }

    /** @param  \Closure(mixed): ?string  $darstellung */
    private function zaehlung(string $name, \Closure $darstellung, string $spalte): void
    {
        $anzahl = [];
        $leer = 0;
        foreach ($this->bericht->zeilen as $z) {
            $wert = $darstellung($z['werte'][$spalte] ?? null);
            if ($wert === null) {
                $leer++;
            } else {
                $anzahl[$wert] = ($anzahl[$wert] ?? 0) + 1;
            }
        }
        arsort($anzahl);
        $zeilen = [];
        foreach (array_slice($anzahl, 0, self::HOECHSTENS_WERTE, true) as $wert => $n) {
            $zeilen[] = [(string) $wert, $n];
        }
        if (count($anzahl) > self::HOECHSTENS_WERTE) {
            $zeilen[] = ['… '.(count($anzahl) - self::HOECHSTENS_WERTE).' weitere', array_sum(array_slice($anzahl, self::HOECHSTENS_WERTE))];
        }
        if ($leer > 0) {
            $zeilen[] = ['(leer)', $leer];
        }
        $this->tabelle([$name, 'Zeilen'], $zeilen);
        $this->z();
    }

    private function abschnitt(string $titel): void
    {
        $this->z();
        $this->z("## {$titel}");
        $this->z();
    }

    /**
     * @param  list<string>  $kopf
     * @param  list<list<int|string>>  $zeilen
     */
    private function tabelle(array $kopf, array $zeilen): void
    {
        $zelle = fn (int|string $w): string => str_replace(['|', "\n"], ['\\|', ' '], (string) $w);
        $this->z('| '.implode(' | ', array_map($zelle, $kopf)).' |');
        $this->z('|'.str_repeat(' --- |', count($kopf)));
        foreach ($zeilen as $zeile) {
            $this->z('| '.implode(' | ', array_map($zelle, $zeile)).' |');
        }
    }

    private function z(string $text = ''): void
    {
        $this->zeilen[] = $text;
    }
}
