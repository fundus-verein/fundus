<?php

declare(strict_types=1);

namespace App\Support\Gueltigkeit;

use App\Support\Anzeige;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Eine zeitliche Reihe von Zuständen in einer Tabelle mit Gültigkeitszeit (Fachkonzept 3 und 5.3).
 *
 * Voraussetzungen an die Tabelle:
 *  - Spalte `id` (technischer Schlüssel der Zeile)
 *  - Spalte `gueltig` vom Typ daterange, halboffen [ab, bis), "bis" leer = offen
 *  - ein zeitlicher Schlüssel UNIQUE (<schlüsselspalten>, gueltig WITHOUT OVERLAPS),
 *    damit die DATENBANK Überschneidungen verhindert, auch wenn hier ein Fehler steckt
 *
 * Eine Reihe ist durch die Werte der Schlüsselspalten bestimmt, z. B.
 *     new Zeitreihe('parameter_wert', ['schluessel' => 'kassenbuch.festschreibungsfrist'])
 *
 * Die schreibenden Methoden müssen in einer Transaktion laufen, in der vorher
 * Kontext::vorgang() gesetzt wurde. So landet im Änderungsprotokoll, wer warum geändert hat.
 */
final class Zeitreihe
{
    private readonly ConnectionInterface $db;

    /** Vereinsparameter prüfen die Rückwirkung selbst, mit eigener Ausnahme (Entscheidung 19.11.2026) */
    private bool $rueckwirkungPruefen = true;

    /**
     * @param  string  $tabelle  Tabellenname
     * @param  array<string, scalar>  $schluessel  Spalte => Wert, bestimmt die Reihe
     */
    public function __construct(
        private readonly string $tabelle,
        private readonly array $schluessel,
        ?ConnectionInterface $db = null,
    ) {
        $this->db = $db ?? DB::connection();
        foreach ([$tabelle, ...array_keys($schluessel)] as $name) {
            self::pruefeName($name);
        }
    }

    /** Für Reihen, deren Dienst die Begründungspflicht bei Rückwirkung (3.8) selbst und anders prüft. */
    public function ohneRueckwirkungspruefung(): self
    {
        $this->rueckwirkungPruefen = false;

        return $this;
    }

    /**
     * Der Zustand, der am Stichtag gilt, oder null.
     *
     * @return \stdClass|null Zeile mit allen Spalten plus `ab` und `bis` als Text (bis = null: offen)
     */
    public function am(string $stichtag): ?\stdClass
    {
        [$bedingung, $werte] = $this->bedingung();

        return $this->db->selectOne(
            "select *, lower(gueltig)::text as ab, upper(gueltig)::text as bis
               from {$this->tabelle}
              where {$bedingung} and gueltig @> ?::date",
            [...$werte, $stichtag],
        );
    }

    /**
     * Alle Zustände der Reihe, zeitlich sortiert.
     *
     * @return list<\stdClass>
     */
    public function verlauf(): array
    {
        [$bedingung, $werte] = $this->bedingung();

        return array_values($this->db->select(
            "select *, lower(gueltig)::text as ab, upper(gueltig)::text as bis
               from {$this->tabelle}
              where {$bedingung}
              order by lower(gueltig)",
            $werte,
        ));
    }

    /**
     * Der Zustand, der am Stichtag gilt; gilt dort keiner, der nächste, der danach beginnt.
     *
     * Grundlage für rückwirkende Änderungen vor dem Beginn einer Reihe (z. B. Eintritt
     * vorverlegen): Nicht genannte Spalten übernehmen dann die Werte des ersten späteren Zustands.
     *
     * @return \stdClass|null Zeile wie bei am(); null, wenn ab dem Stichtag gar nichts mehr gilt
     */
    public function amOderDanach(string $stichtag): ?\stdClass
    {
        [$bedingung, $werte] = $this->bedingung();

        return $this->db->selectOne(
            "select *, lower(gueltig)::text as ab, upper(gueltig)::text as bis
               from {$this->tabelle}
              where {$bedingung} and gueltig && daterange(?::date, null)
              order by lower(gueltig)
              limit 1",
            [...$werte, $stichtag],
        );
    }

    /**
     * Grundoperation 1: Fortschreiben ab Datum (Fachkonzept 5.3).
     *
     * Der Zustand, der am Stichtag gilt, endet am Stichtag; ein neuer Zustand mit den neuen
     * Werten beginnt dort. Beginnt der alte Zustand genau am Stichtag, wird er ersetzt.
     *
     * Rückwirkend nach vorne verschieben: Liegt der Stichtag vor dem nächsten Zustand und hat der
     * neue Zustand dieselben Werte wie dieser, wird kein zweiter, gleicher Zustand davorgesetzt,
     * sondern der spätere beginnt einfach früher (z. B. „Eintritt war schon am 01.03., nicht am
     * 01.06.“). Das ist eindeutig; deshalb wird dann auch nicht nach Folgezuständen gefragt.
     * Der alte Zeitraum verschwindet dabei nicht spurlos: Das Änderungsprotokoll hält die Zeile
     * vorher und nachher fest (Erfassungszeit, E-05). Ein eigenes „ungültig“-Kennzeichen in der
     * Tabelle braucht es dafür nicht.
     *
     * @param  array<string, mixed>  $werte  Spalte => neuer Wert (ohne Schlüsselspalten und gueltig)
     *
     * @throws FolgezustaendeVorhanden wenn es spätere Zustände gibt und $folge null ist
     */
    public function fortschreiben(string $ab, array $werte, ?Folgezustaende $folge = null): void
    {
        $this->mussInTransaktionSein();
        foreach (array_keys($werte) as $spalte) {
            self::pruefeName($spalte);
        }

        // Alle Zustände ab dem Stichtag lesen und für andere Schreiber sperren (FOR UPDATE)
        [$bedingung, $schluesselWerte] = $this->bedingung();
        $zeilen = $this->db->select(
            "select *, lower(gueltig)::text as ab, upper(gueltig)::text as bis
               from {$this->tabelle}
              where {$bedingung} and gueltig && daterange(?::date, null)
              order by lower(gueltig)
                for update",
            [...$schluesselWerte, $ab],
        );

        $aktuell = null;
        $folgen = [];
        foreach ($zeilen as $zeile) {
            if ($zeile->ab <= $ab) {
                $aktuell = $zeile;
            } else {
                $folgen[] = $zeile;
            }
        }

        // Rückwirkung braucht eine Begründung (3.8), aber nur, wenn sie etwas Bestehendes ändert. Gab es ab dem
        // Stichtag noch keinen Zustand, ist es eine erste Erfassung (wie bei den Vereinsparametern, 19.11.2026)
        if ($aktuell !== null || $folgen !== []) {
            $this->rueckwirkung($ab);
        }

        // Gleiche Werte wie der nächste Zustand: der beginnt einfach früher (siehe oben)
        $verlaengern = $folgen !== [] && $folge !== Folgezustaende::Ersetzen && self::gleich($werte, $folgen[0]);
        if ($verlaengern) {
            $folge = Folgezustaende::Erhalten;
        }

        if ($folgen !== [] && $folge === null) {
            throw new FolgezustaendeVorhanden(array_map(fn (\stdClass $z): string => $z->ab, $folgen));
        }

        // 1. Folgezustände entfernen (nur bei "ersetzen")
        if ($folge === Folgezustaende::Ersetzen) {
            foreach ($folgen as $zeile) {
                $this->db->delete("delete from {$this->tabelle} where id = ?", [$zeile->id]);
            }
        }

        // 2. Aktuellen Zustand am Stichtag enden lassen, oder ersetzen, wenn er genau dort beginnt
        if ($aktuell !== null && $aktuell->ab === $ab) {
            $this->db->delete("delete from {$this->tabelle} where id = ?", [$aktuell->id]);
        } elseif ($aktuell !== null) {
            $this->db->update(
                "update {$this->tabelle} set gueltig = daterange(lower(gueltig), ?::date) where id = ?",
                [$ab, $aktuell->id],
            );
        }

        // 3. Ende des neuen Zustands bestimmen
        $bis = match (true) {
            $folge === Folgezustaende::Ersetzen => null,
            $folgen !== [] => $folgen[0]->ab,          // bis zum Beginn des nächsten Folgezustands
            default => $aktuell?->bis,                 // wie bisher: befristet oder offen
        };

        if ($verlaengern) {
            // Erst jetzt, nachdem der aktuelle Zustand am Stichtag endet: sonst überschnitten sich beide
            $this->db->update(
                "update {$this->tabelle} set gueltig = daterange(?::date, upper(gueltig)) where id = ?",
                [$ab, $folgen[0]->id],
            );

            return;
        }

        $this->einfuegen($ab, $bis, $werte);
    }

    /**
     * Eine Grenze zwischen zwei Zuständen verschieben, oder den Beginn der Reihe (Fachkonzept 5.3,
     * Korrektur der Gültigkeitszeit). Beispiel: Die Mitgliedschaft wurde mit Eintritt 01.06.
     * erfasst, laut Aufnahmeantrag war es der 01.03. Dann beginnt der Zustand, der bisher am
     * 01.06. begann, am 01.03.; ein direkt davorliegender Zustand endet entsprechend früher.
     *
     * Wohin verschoben werden darf: nach hinten höchstens bis vor das Ende des Zustands selbst,
     * nach vorne höchstens bis hinter den Beginn des Vorgängers. Sonst würde ein Zustand leer;
     * dafür ist „fortschreiben“ mit „ersetzen“ da. Zwischen zwei Zuständen kann eine Lücke liegen
     * (z. B. Austritt und Wiedereintritt); dann bleibt der Vorgänger, wie er ist, und die Grenze
     * darf nicht in ihn hinein.
     *
     * @param  string  $bisher  Tag, an dem der Zustand bisher beginnt
     * @param  string  $neu  Tag, an dem er künftig beginnen soll
     */
    public function grenzeVerschieben(string $bisher, string $neu): void
    {
        $this->mussInTransaktionSein();
        if ($bisher === $neu) {
            return;
        }
        $this->rueckwirkung(min($bisher, $neu));

        [$zeilen, $index] = $this->zeilenGesperrt($bisher);
        $zustand = $zeilen[$index];
        $vorher = $zeilen[$index - 1] ?? null;
        $anschluss = $vorher !== null && $vorher->bis === $bisher;

        if ($zustand->bis !== null && $neu >= $zustand->bis) {
            throw new \DomainException('Der Eintrag gilt nur bis '.Anzeige::datum(self::vortag($zustand->bis)).'; er kann nicht erst danach beginnen.');
        }
        if ($vorher !== null && ($anschluss ? $neu <= $vorher->ab : $neu < (string) $vorher->bis)) {
            throw new \DomainException('Davor gilt schon ein anderer Eintrag (ab '.Anzeige::datum($vorher->ab).'). Dafür „ändern ab“ mit „ersetzen“ nehmen.');
        }

        // Reihenfolge so, dass sich nie zwei Zeilen überschneiden (WITHOUT OVERLAPS prüft sofort)
        $vorgaenger = fn () => $anschluss
            ? $this->db->update("update {$this->tabelle} set gueltig = daterange(lower(gueltig), ?::date) where id = ?", [$neu, $vorher->id])
            : null;
        $selbst = fn () => $this->db->update("update {$this->tabelle} set gueltig = daterange(?::date, upper(gueltig)) where id = ?", [$neu, $zustand->id]);
        if ($neu < $bisher) {
            $vorgaenger();
            $selbst();
        } else {
            $selbst();
            $vorgaenger();
        }
    }

    /**
     * Grundoperation 3: Beenden ab Datum (Fachkonzept 5.3). Ab dem Stichtag gilt nichts mehr.
     * Spätere Zustände bleiben unberührt; sie müssen bei Bedarf eigens beendet werden.
     */
    public function beenden(string $ab): void
    {
        $this->mussInTransaktionSein();
        $aktuell = $this->am($ab);
        if ($aktuell === null) {
            return;
        }
        $this->rueckwirkung($ab);
        if ($aktuell->ab === $ab) {
            $this->db->delete("delete from {$this->tabelle} where id = ?", [$aktuell->id]);

            return;
        }
        $this->db->update(
            "update {$this->tabelle} set gueltig = daterange(lower(gueltig), ?::date) where id = ?",
            [$ab, $aktuell->id],
        );
    }

    /**
     * Ein Beenden zurücknehmen (Fachkonzept 5.3, Korrektur; 23.11.2026): Der letzte
     * Zustand endet genau am Tag $endeteAm und danach kommt nichts mehr; dann gilt er wieder offen. Sonst bleibt alles,
     * wie es ist (false), z. B. wenn die Reihe schon früher oder aus anderem Grund endete.
     */
    public function wiederOeffnen(string $endeteAm): bool
    {
        $this->mussInTransaktionSein();
        [$bedingung, $werte] = $this->bedingung();
        $letzte = $this->db->selectOne(
            "select id, upper(gueltig)::text as bis from {$this->tabelle} where {$bedingung} order by lower(gueltig) desc limit 1 for update",
            $werte,
        );
        if ($letzte === null || $letzte->bis !== $endeteAm) {
            return false;
        }
        $this->rueckwirkung($endeteAm);
        $this->db->update("update {$this->tabelle} set gueltig = daterange(lower(gueltig), null) where id = ?", [$letzte->id]);

        return true;
    }

    /**
     * Den Zustand, der an diesem Tag beginnt, zurücknehmen, als hätte es ihn nie gegeben (Fachkonzept 5.3,
     * Korrektur). Der direkt anschließende Vorgänger gilt dann wieder so lange wie der zurückgenommene
     * Zustand, bei einem offenen Zustand also wieder offen. Beispiel: Ein Mandat wurde ab 01.09. irrtümlich
     * als widerrufen erfasst; danach ist es wieder durchgehend aktiv, in einer Zeile statt zweien.
     *
     * Ohne direkten Vorgänger (erster Zustand oder Lücke davor) geht das nicht, weil dann unklar wäre, was
     * gelten soll; dafür ist „fortschreiben“ da. Das Änderungsprotokoll hält beide Zeilen vorher fest (E-05).
     *
     * @return \stdClass der Vorgänger, wie er jetzt gilt
     */
    public function zuruecknehmen(string $ab): \stdClass
    {
        $this->mussInTransaktionSein();
        $this->rueckwirkung($ab);

        [$zeilen, $index] = $this->zeilenGesperrt($ab);
        $zustand = $zeilen[$index];
        $vorher = $zeilen[$index - 1] ?? null;
        if ($vorher === null || $vorher->bis !== $ab) {
            throw new \DomainException('Vor dem '.Anzeige::datum($ab).' gilt kein Eintrag, der dann weitergelten könnte.');
        }

        // Erst löschen, dann verlängern: sonst überschnitten sich beide Zeilen (WITHOUT OVERLAPS prüft sofort)
        $this->db->delete("delete from {$this->tabelle} where id = ?", [$zustand->id]);
        $this->db->update(
            "update {$this->tabelle} set gueltig = daterange(lower(gueltig), ?::date) where id = ?",
            [$zustand->bis, $vorher->id],
        );

        return $this->am($vorher->ab) ?? throw new \LogicException('Vorgänger nach dem Zurücknehmen nicht gefunden.');
    }

    /**
     * Hat die Zeile genau diese Werte? Verglichen wird als Text, weil die Datenbank Zahlen und
     * Wahrheitswerte anders zurückgibt, als sie hineingegeben werden.
     *
     * @param  array<string, mixed>  $werte
     */
    private static function gleich(array $werte, \stdClass $zeile): bool
    {
        return array_all($werte, fn (mixed $wert, string $spalte): bool => property_exists($zeile, $spalte) && self::alsText($wert) === self::alsText($zeile->{$spalte}));
    }

    private static function alsText(mixed $wert): ?string
    {
        return match (true) {
            $wert === null => null,
            is_bool($wert) => $wert ? 't' : 'f',
            is_scalar($wert) || $wert instanceof \Stringable => (string) $wert,
            default => json_encode($wert, JSON_THROW_ON_ERROR),
        };
    }

    /** Fachkonzept 3.8 Regel 3, siehe Rueckwirkung */
    private function rueckwirkung(string $ab): void
    {
        if ($this->rueckwirkungPruefen) {
            Rueckwirkung::imVorgangPruefen($ab, ucfirst(str_replace('_', ' ', $this->tabelle)));
        }
    }

    private static function vortag(string $iso): string
    {
        return date('Y-m-d', (int) strtotime($iso.' -1 day'));
    }

    /** @param  array<string, mixed>  $werte */
    private function einfuegen(string $ab, ?string $bis, array $werte): void
    {
        $alle = [...$this->schluessel, ...$werte];
        $spalten = implode(', ', array_keys($alle));
        $platzhalter = implode(', ', array_fill(0, count($alle), '?'));

        $this->db->insert(
            "insert into {$this->tabelle} ({$spalten}, gueltig) values ({$platzhalter}, daterange(?::date, ?::date))",
            [...array_values($alle), $ab, $bis],
        );
    }

    /** @return array{0: string, 1: list<scalar>} */
    private function bedingung(): array
    {
        $teile = array_map(fn (string $spalte): string => "{$spalte} = ?", array_keys($this->schluessel));

        return [implode(' and ', $teile), array_values($this->schluessel)];
    }

    private function mussInTransaktionSein(): void
    {
        if ($this->db->transactionLevel() === 0) {
            throw new \LogicException('Zeitreihe: Schreiben nur innerhalb einer Transaktion (mit Kontext::vorgang()).');
        }
    }

    private static function pruefeName(string $name): void
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $name) !== 1) {
            throw new \InvalidArgumentException("Ungültiger Spalten- oder Tabellenname: {$name}");
        }
    }

    /**
     * Alle Zeilen der Reihe, für die Änderung gesperrt (for update), und die Stelle der Zeile, die am Tag beginnt.
     *
     * @return array{0: list<\stdClass>, 1: int}
     */
    private function zeilenGesperrt(string $beginn): array
    {
        [$bedingung, $werte] = $this->bedingung();
        $zeilen = array_values($this->db->select(
            "select id, lower(gueltig)::text as ab, upper(gueltig)::text as bis
               from {$this->tabelle}
              where {$bedingung}
              order by lower(gueltig)
                for update",
            $werte,
        ));
        $index = array_find_key($zeilen, fn (\stdClass $zeile): bool => $zeile->ab === $beginn)
            ?? throw new \DomainException('Am '.Anzeige::datum($beginn).' beginnt hier kein Eintrag.');

        return [$zeilen, $index];
    }
}
