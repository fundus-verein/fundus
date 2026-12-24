<?php

declare(strict_types=1);

namespace App\Protokoll;

use App\Models\Protokolleintrag;
use App\Support\Protokoll\Aenderungsart;
use App\Zugang\Recht;
use Illuminate\Support\Facades\Gate;

/**
 * Fasst Protokolleinträge zu fachlichen Schritten zusammen (Fachkonzept 5.3, 8.12.2026).
 *
 * Der Trigger schreibt je Tabellenzeile einen Eintrag. Eine Änderung „ab Datum“ an einer Zeitreihe sind aber zwei:
 * Der bisherige Zustand endet (UPDATE), der neue beginnt (INSERT); am selben Tag ersetzt der neue den alten
 * (DELETE + INSERT). Einzeln gelesen stand dann „SEPA-Mandat angelegt“ da, obwohl ein bestehendes Mandat ab dem
 * 04.12. gesperrt wurde. Anlegen sind ebenfalls zwei Einträge (Anker und erster Zustand).
 *
 * Darum hier: Einträge derselben Transaktion zur selben Sache bilden eine Zeile. Die Sache ist der Anker einer
 * Zustandstabelle (`sepa_mandat_zustand.sepa_mandat_id` → `sepa_mandat`), der Schlüssel einer anderen Zeitreihe
 * (Bedingung WITHOUT OVERLAPS, etwa `mitgliedschaft_status.mitgliedschaft_id`) oder sonst die Zeile selbst. Was zu
 * einer Zeitreihe gehört, liest Protokollschema aus dem Katalog: Das gilt so auch für jede künftige Tabelle.
 *
 * Lässt sich ein Bündel nicht sicher deuten (etwa mehrere neue Zustände in einem Schritt), erscheint jeder Eintrag
 * für sich, lesbar beschriftet, aber ohne Deutung. Lieber eine Zeile mehr als eine falsche.
 */
final class Protokollzeilen
{
    /** Spalte eines Abschlusses (E-37) → Verb, wenn sie gefüllt wird: „Spende storniert“ statt „Spende geändert“ */
    private const array ABSCHLUESSE = [
        'storniert_am' => 'storniert', 'aufgehoben_am' => 'aufgehoben', 'geloescht_am' => 'gelöscht',
        'erledigt_am' => 'erledigt', 'entschieden_am' => 'entschieden', 'widerrufen_am' => 'widerrufen',
        'abgeschlossen_am' => 'abgeschlossen', 'festgeschrieben_am' => 'festgeschrieben', 'ausgezahlt_am' => 'ausgezahlt',
    ];

    /** Wie die Sache heißt, wenn der Status im Titel steht: „Mitgliedschaft beendet ab …“ statt „Mitgliedschaftsstatus …“ */
    private const array SACHE_MIT_STATUS = ['mitgliedschaft_status' => 'Mitgliedschaft'];

    /** Änderungsarten, bei denen ein erster Zustand „angelegt“ heißt; sonst „eingetragen ab“ */
    private const array ERSTERFASSUNG = [Aenderungsart::Ersterfassung, Aenderungsart::Import, Aenderungsart::Nacherfassung];

    private readonly Protokollbezuege $bezuege;

    private ?bool $bankdaten = null;

    private ?bool $geburtsdatum = null;

    /**
     * @param  int|null  $partner  im Verlauf eines Partners: Verweise auf ihn selbst sagen nichts und entfallen
     */
    public function __construct(private readonly ?int $partner = null, ?Protokollbezuege $bezuege = null)
    {
        $this->bezuege = $bezuege ?? new Protokollbezuege;
    }

    /**
     * @param  iterable<Protokolleintrag>  $eintraege  in beliebiger Reihenfolge
     * @return list<Protokollzeile> neueste zuerst
     */
    public function aus(iterable $eintraege): array
    {
        $liste = [];
        foreach ($eintraege as $e) {
            $liste[] = $e;
        }
        usort($liste, fn (Protokolleintrag $a, Protokolleintrag $b): int => $a->lfd_nr <=> $b->lfd_nr);

        // Alle Verweise vormerken, damit je Zieltabelle eine Abfrage reicht
        foreach ($liste as $e) {
            foreach ([$e->alt ?? [], $e->neu ?? []] as $zeile) {
                foreach ($zeile as $spalte => $wert) {
                    if (($ziel = Protokollschema::verweis($e->tabelle, (string) $spalte)) !== null) {
                        $this->bezuege->vormerken($ziel, $wert);
                    }
                }
            }
        }

        /** @var array<string, non-empty-list<Protokolleintrag>> $buendel */
        $buendel = [];
        foreach ($liste as $e) {
            $buendel[$e->transaktion.'|'.$this->sache($e)][] = $e;
        }

        $zeilen = [];
        foreach ($buendel as $teil) {
            array_push($zeilen, ...$this->deuten($teil));
        }
        usort($zeilen, fn (Protokollzeile $a, Protokollzeile $b): int => $b->letzter() <=> $a->letzter());

        return $zeilen;
    }

    /** Zu welcher Sache ein Eintrag gehört: Anker, Zeitreihe oder die Zeile selbst */
    private function sache(Protokolleintrag $e): string
    {
        $tabelle = FruehereTabellennamen::heute($e->tabelle);
        $zeile = $e->neu ?? $e->alt ?? [];
        $anker = Protokollschema::anker($tabelle);
        if ($anker !== null && isset($zeile[$anker.'_id'])) {
            return $anker.':'.$zeile[$anker.'_id'];
        }
        $schluessel = Protokollschema::zeitreihe($tabelle);
        if ($schluessel !== null) {
            return $tabelle.':'.implode(',', array_map(fn (string $s): string => (string) ($zeile[$s] ?? ''), $schluessel));
        }

        return $tabelle.':'.$e->datensatz;
    }

    /**
     * @param  non-empty-list<Protokolleintrag>  $teil  Einträge einer Transaktion zu einer Sache, älteste zuerst
     * @return list<Protokollzeile>
     */
    private function deuten(array $teil): array
    {
        $zeitreihe = [];
        $andere = [];
        foreach ($teil as $e) {
            if (Protokollschema::zeitreihe($e->tabelle) !== null) {
                $zeitreihe[] = $e;
            } else {
                $andere[] = $e;
            }
        }

        if ($zeitreihe === []) {
            return [$this->zeile($teil)];
        }
        if ($andere === []) {
            return $this->schritte($zeitreihe);
        }

        // Anker mit Zustand. Neu angelegt: eine Zeile mit den Feldern beider, weitere Zustände danach für sich.
        $anker = $andere[0];
        if ($anker->aktion === 'INSERT') {
            $inserts = array_values(array_filter($zeitreihe, fn (Protokolleintrag $e): bool => $e->aktion === 'INSERT'));
            $erster = $inserts[0] ?? null;
            $felder = $this->felder($anker->tabelle, null, $anker->neu, 'angelegt');
            $titel = Protokollanzeige::tabelle($anker->tabelle).' angelegt';
            if ($erster !== null) {
                array_push($felder, ...$this->felder($erster->tabelle, null, $erster->neu, 'angelegt'));
                $titel .= $this->zeitraumText($erster->neu['gueltig'] ?? null, ' ');
            }
            $rest = array_values(array_filter($zeitreihe, fn (Protokolleintrag $e): bool => $e !== $erster));

            return [new Protokollzeile($anker, $titel, 'angelegt', $felder, $this->nummern([$anker, $erster])),
                ...($rest === [] ? [] : $this->schritte($rest)),
                ...array_map(fn (Protokolleintrag $e): Protokollzeile => $this->zeile([$e]), array_slice($andere, 1))];
        }

        if (end($andere)->aktion === 'DELETE') {
            $letzter = end($zeitreihe);
            $felder = $this->felder($anker->tabelle, $anker->alt, null, 'geloescht');
            if ($letzter->alt !== null) {
                array_push($felder, ...$this->felder($letzter->tabelle, $letzter->alt, null, 'geloescht'));
            }

            return [new Protokollzeile($anker, Protokollanzeige::tabelle($anker->tabelle).' gelöscht', 'geloescht', $felder, $this->nummern($teil))];
        }

        // Anker geändert (etwa Erteilungstag korrigiert) und Zustand fortgeschrieben: beides für sich
        return [$this->zeile($andere), ...$this->schritte($zeitreihe)];
    }

    /**
     * Schritte an einer Zeitreihe innerhalb einer Transaktion.
     *
     * @param  non-empty-list<Protokolleintrag>  $teil
     * @return list<Protokollzeile>
     */
    private function schritte(array $teil): array
    {
        $neu = array_values(array_filter($teil, fn (Protokolleintrag $e): bool => $e->aktion === 'INSERT'));
        if (count($neu) > 1) {
            // Mehrere Schritte in einer Transaktion (Import, Sammelaktion): Zeitreihe::fortschreiben beendet oder löscht
            // erst und legt dann den neuen Zustand an. Jeder Abschnitt bis einschließlich eines INSERT ist ein Schritt.
            $zeilen = [];
            $abschnitt = [];
            foreach ($teil as $e) {
                $abschnitt[] = $e;
                if ($e->aktion === 'INSERT') {
                    array_push($zeilen, ...$this->schritte($abschnitt));
                    $abschnitt = [];
                }
            }

            return $abschnitt === [] ? $zeilen : [...$zeilen, ...$this->schritte($abschnitt)];
        }
        if ($neu === []) {
            // Mehrere Änderungen an derselben Zeile (etwa erst beendet, dann Grund des Endes) sind ein Schritt
            $je = [];
            foreach ($teil as $e) {
                $je[$e->tabelle.':'.$e->datensatz][] = $e;
            }
            $zeilen = [];
            foreach ($je as $folge) {
                $erster = $folge[0];
                $letzter = end($folge);
                if (count($folge) > 1 && $erster->aktion === 'UPDATE' && $letzter->aktion === 'UPDATE') {
                    $gesamt = clone $erster;
                    $gesamt->neu = $letzter->neu;
                    $zeilen[] = $this->einzeln($gesamt, $this->nummern($folge));
                } else {
                    array_push($zeilen, ...array_map(fn (Protokolleintrag $e): Protokollzeile => $this->einzeln($e), $folge));
                }
            }

            return $zeilen;
        }

        $eintrag = $neu[0];
        $tabelle = $eintrag->tabelle;
        $gueltig = $eintrag->neu['gueltig'] ?? null;
        $ab = self::grenzen($gueltig)[0];

        // Der Zustand davor: endet genau am neuen Beginn (UPDATE) oder begann am selben Tag und wurde ersetzt (DELETE)
        $vorher = null;
        $verbraucht = [$eintrag];
        foreach ($teil as $e) {
            if ($e->aktion === 'UPDATE' && $ab !== null && self::grenzen($e->neu['gueltig'] ?? null)[1] === $ab && self::grenzen($e->alt['gueltig'] ?? null)[1] !== $ab) {
                $vorher = $e;
                break;
            }
        }
        if ($vorher === null) {
            foreach ($teil as $e) {
                if ($e->aktion === 'DELETE' && $ab !== null && self::grenzen($e->alt['gueltig'] ?? null)[0] === $ab) {
                    $vorher = $e;
                    break;
                }
            }
        }

        if ($vorher !== null) {
            $verbraucht[] = $vorher;
            $felder = $this->felder($tabelle, $vorher->alt, $eintrag->neu, 'geaendert');
            $status = $this->statusText($tabelle, $vorher->alt, $eintrag->neu);
            $titel = ($status ?? Protokollanzeige::tabelle($tabelle).' geändert').$this->zeitraumText($gueltig, ' ');
            $art = 'geaendert';
        } else {
            $felder = $this->felder($tabelle, null, $eintrag->neu, 'angelegt');
            $erst = in_array(Aenderungsart::tryFrom((string) $eintrag->aenderungsart), self::ERSTERFASSUNG, true);
            $titel = Protokollanzeige::tabelle($tabelle).($erst ? ' angelegt' : ' eingetragen').$this->zeitraumText($gueltig, ' ');
            $art = 'angelegt';
        }

        // Spätere Zustände, die der Schritt ersetzt hat (Folgezustände „ersetzen“, Zeitreihe::fortschreiben)
        $ersetzt = array_values(array_filter($teil, fn (Protokolleintrag $e): bool => $e->aktion === 'DELETE' && ! in_array($e, $verbraucht, true)
            && $ab !== null && (self::grenzen($e->alt['gueltig'] ?? null)[0] ?? '') > $ab));
        if ($ersetzt !== []) {
            $felder[] = ['feld' => 'gueltig', 'name' => 'Spätere Zustände', 'alt' => null, 'neu' => count($ersetzt).' ersetzt'];
            array_push($verbraucht, ...$ersetzt);
        }

        $zeilen = [new Protokollzeile($vorher ?? $eintrag, $titel, $art, $felder, $this->nummern($verbraucht))];
        foreach ($teil as $e) {
            if (! in_array($e, $verbraucht, true)) {
                $zeilen[] = $this->einzeln($e);
            }
        }

        return $zeilen;
    }

    /** Ein Eintrag einer Zeitreihe für sich: beendet, wieder offen, Beginn verschoben, berichtigt, gelöscht */
    /** @param  list<int>|null  $nummern  wenn $e mehrere Einträge zusammenfasst */
    private function einzeln(Protokolleintrag $e, ?array $nummern = null): Protokollzeile
    {
        $tabelle = $e->tabelle;
        $name = Protokollanzeige::tabelle($tabelle);
        $nummer = $nummern ?? [(int) $e->lfd_nr];
        if ($e->aktion === 'INSERT') {
            $erst = in_array(Aenderungsart::tryFrom((string) $e->aenderungsart), self::ERSTERFASSUNG, true);

            return new Protokollzeile($e, $name.($erst ? ' angelegt' : ' eingetragen').$this->zeitraumText($e->neu['gueltig'] ?? null, ' '), 'angelegt',
                $this->felder($tabelle, null, $e->neu, 'angelegt'), $nummer);
        }
        if ($e->aktion === 'DELETE') {
            return new Protokollzeile($e, $name.' gelöscht'.$this->zeitraumText($e->alt['gueltig'] ?? null, ' '), 'geloescht',
                $this->felder($tabelle, $e->alt, null, 'geloescht'), $nummer);
        }

        $alt = $e->alt ?? [];
        $neu = $e->neu ?? [];
        $felder = $this->felder($tabelle, $alt, $neu, 'geaendert');
        [$altAb, $altBis] = self::grenzen($alt['gueltig'] ?? null);
        [$neuAb, $neuBis] = self::grenzen($neu['gueltig'] ?? null);
        $titel = $this->statusText($tabelle, $alt, $neu) ?? $name.' geändert';
        if (($alt['gueltig'] ?? null) !== ($neu['gueltig'] ?? null)) {
            if ($altAb === $neuAb && $altBis === null && $neuBis !== null) {
                $titel = ($this->statusText($tabelle, $alt, $neu) ?? $name).' beendet zum '.Protokollfelder::wert($tabelle, 'datum', self::vortag($neuBis));
            } elseif ($altAb === $neuAb && $altBis !== null && $neuBis === null) {
                $titel = ($this->statusText($tabelle, $alt, $neu) ?? $name).' wieder unbefristet';
            } else {
                $felder[] = ['feld' => 'gueltig', 'name' => 'Gilt', 'alt' => $this->text($tabelle, 'gueltig', $alt['gueltig'] ?? null),
                    'neu' => $this->text($tabelle, 'gueltig', $neu['gueltig'] ?? null)];
            }
        }

        return new Protokollzeile($e, $titel, 'geaendert', $felder, $nummer);
    }

    /**
     * Einträge einer Tabelle ohne Zeitreihe zu einer Zeile: angelegt (auch wenn danach noch geändert), gelöscht,
     * oder geändert, dann mit dem Verb des Abschlusses („storniert“).
     *
     * @param  non-empty-list<Protokolleintrag>  $teil
     */
    private function zeile(array $teil): Protokollzeile
    {
        $erster = $teil[0];
        $letzter = end($teil);
        $tabelle = $erster->tabelle;
        $name = Protokollanzeige::tabelle($tabelle);
        $nummern = $this->nummern($teil);

        if ($letzter->aktion === 'DELETE') {
            $alt = $erster->aktion === 'INSERT' ? $erster->neu : $erster->alt;

            return new Protokollzeile($erster, $name.' gelöscht', 'geloescht', $this->felder($tabelle, $alt, null, 'geloescht'), $nummern);
        }
        if ($erster->aktion === 'INSERT') {
            return new Protokollzeile($erster, $name.' angelegt', 'angelegt', $this->felder($tabelle, null, $letzter->neu, 'angelegt'), $nummern);
        }

        $alt = $erster->alt ?? [];
        $neu = $letzter->neu ?? [];
        $verb = 'geändert';
        foreach (self::ABSCHLUESSE as $spalte => $abschluss) {
            if (($alt[$spalte] ?? null) === null && ($neu[$spalte] ?? null) !== null) {
                $verb = $abschluss;
                break;
            }
        }
        $felder = $this->felder($tabelle, $alt, $neu, 'geaendert');
        if (array_key_exists('gueltig', $neu) && ($alt['gueltig'] ?? null) !== $neu['gueltig']) {
            $felder[] = ['feld' => 'gueltig', 'name' => 'Gilt', 'alt' => $this->text($tabelle, 'gueltig', $alt['gueltig'] ?? null), 'neu' => $this->text($tabelle, 'gueltig', $neu['gueltig'])];
        }

        return new Protokollzeile($erster, $this->statusText($tabelle, $alt, $neu) ?? $name.' '.$verb, 'geaendert', $felder, $nummern);
    }

    /**
     * Die Felder einer Zeile, lesbar. Beim Anlegen alle gefüllten (ohne Leer-Vorgaben wie „nein“), beim Ändern nur
     * die geänderten. Der Zeitraum steht im Titel, der eigene Anker und der Partner des Verlaufs entfallen.
     *
     * @param  array<string, mixed>|null  $alt
     * @param  array<string, mixed>|null  $neu
     * @param  'angelegt'|'geaendert'|'geloescht'  $art
     * @return list<array{feld: string, name: string, alt: ?string, neu: ?string}>
     */
    private function felder(string $tabelle, ?array $alt, ?array $neu, string $art): array
    {
        $alt ??= [];
        $neu ??= [];
        $spalten = Protokollschema::spaltenVon($tabelle);
        $namen = array_values(array_unique([...array_intersect($spalten, [...array_keys($alt), ...array_keys($neu)]), ...array_keys($alt), ...array_keys($neu)]));
        $anker = Protokollschema::anker($tabelle);

        $liste = [];
        foreach ($namen as $spalte) {
            $spalte = (string) $spalte;
            if (! Protokollfelder::zeigen($spalte) || $spalte === 'gueltig' || ($anker !== null && $spalte === $anker.'_id')) {
                continue;
            }
            $vorher = $alt[$spalte] ?? null;
            $nachher = $neu[$spalte] ?? null;
            if ($this->partner !== null && Protokollschema::verweis($tabelle, $spalte) === 'partner'
                && (string) ($nachher ?? $vorher) === (string) $this->partner && ($vorher === null || $vorher === $nachher)) {
                continue;
            }
            if ($art === 'geaendert' && $vorher === $nachher) {
                continue;
            }
            $wert = $art === 'geloescht' ? $vorher : $nachher;
            if ($art !== 'geaendert' && ($wert === null || $wert === '' || $wert === false || $wert === [])) {
                continue;
            }
            $liste[] = [
                'feld' => $spalte,
                'name' => Protokollfelder::name($spalte),
                'alt' => $art === 'angelegt' ? null : $this->text($tabelle, $spalte, $vorher),
                'neu' => $art === 'geloescht' ? null : $this->text($tabelle, $spalte, $nachher),
            ];
        }

        return $liste;
    }

    /** Ein Wert lesbar: Verweis über Protokollbezuege, IBAN gekürzt nur mit Recht, sonst Protokollfelder */
    public function text(string $tabelle, string $spalte, mixed $wert): ?string
    {
        if ($wert === null || $wert === '') {
            return null;
        }
        if ($spalte === 'iban_verschluesselt') {
            $this->bankdaten ??= Gate::allows(Recht::BankdatenSehen->value);

            return $this->bankdaten ? (Protokollbezuege::ibanGekuerzt($wert) ?? '(nicht lesbar)') : '(nicht angezeigt)';
        }
        if ($spalte === 'geburtsdatum') {
            $this->geburtsdatum ??= Gate::allows(Recht::GeburtsdatumSehen->value);
            if (! $this->geburtsdatum) {
                return '(nicht angezeigt)';
            }
        }
        $ziel = Protokollschema::verweis($tabelle, $spalte);
        if ($ziel !== null && ! is_array($wert)) {
            return $this->bezuege->text($ziel, $wert);
        }

        return Protokollfelder::wert($tabelle, $spalte, $wert);
    }

    /**
     * „SEPA-Mandat gesperrt“, „Mitgliedschaft beendet“: wenn sich der Status ändert, ist er das Wichtigste.
     *
     * @param  array<string, mixed>|null  $alt
     * @param  array<string, mixed>|null  $neu
     */
    private function statusText(string $tabelle, ?array $alt, ?array $neu): ?string
    {
        $vorher = $alt['status'] ?? null;
        $nachher = $neu['status'] ?? null;
        if (! is_string($nachher) || $vorher === $nachher) {
            return null;
        }
        $sache = self::SACHE_MIT_STATUS[FruehereTabellennamen::heute($tabelle)] ?? Protokollanzeige::tabelle($tabelle);

        return $sache.' '.(Protokollfelder::code($tabelle, 'status', $nachher) ?? $nachher);
    }

    /** „ab 04.12.2026“ oder „vom 04.12.2026 bis 17.12.2026“, mit Trenner davor; leer ohne Zeitraum */
    private function zeitraumText(mixed $gueltig, string $trenner): string
    {
        [$ab, $bis] = self::grenzen($gueltig);
        if ($ab === null) {
            return '';
        }
        $von = Protokollfelder::wert('', 'datum', $ab);

        return $trenner.($bis === null ? 'ab '.$von : 'vom '.$von.' bis '.Protokollfelder::wert('', 'datum', self::vortag($bis)));
    }

    /**
     * Beginn und Ende (ausschließlich) eines daterange-Texts „[2026-12-04,2026-12-18)“
     *
     * @return array{0: ?string, 1: ?string}
     */
    private static function grenzen(mixed $gueltig): array
    {
        if (! is_string($gueltig) || preg_match('/^[\[(](\d{4}-\d{2}-\d{2})?,(\d{4}-\d{2}-\d{2})?[\])]$/', $gueltig, $t) !== 1) {
            return [null, null];
        }

        return [($t[1] ?? '') === '' ? null : $t[1], ($t[2] ?? '') === '' ? null : $t[2]];
    }

    private static function vortag(string $tag): string
    {
        return (new \DateTimeImmutable($tag))->modify('-1 day')->format('Y-m-d');
    }

    /**
     * @param  array<int, Protokolleintrag|null>  $eintraege
     * @return list<int>
     */
    private function nummern(array $eintraege): array
    {
        $nummern = [];
        foreach ($eintraege as $e) {
            if ($e !== null) {
                $nummern[] = (int) $e->lfd_nr;
            }
        }
        sort($nummern);

        return $nummern;
    }
}
