<?php

declare(strict_types=1);

namespace App\Adressen;

use App\Vereinsparameter\Vereinsparameter;

/**
 * Prüft eine erfasste Anschrift gegen das eigene Adressverzeichnis (Fachkonzept 18.7, E-55) und ordnet sie einer
 * Ergebnisgruppe zu. Ändert nie etwas: Das Ergebnis ist ein Vorschlag, über den ein Mensch entscheidet.
 *
 * Fundus misst selbst, wie ähnlich ein Eintrag des Verzeichnisses der erfassten Anschrift ist (0 bis 100): Straße 60,
 * Ort 25, Postleitzahl 15. Die Postleitzahl zählt am wenigsten, weil eine falsche PLZ zur richtigen Straße im richtigen
 * Ort nach 18.7 ein typischer „sicher abweichend“-Fall ist und kein Grund für Zweifel. Verglichen wird dabei in einer
 * vereinfachten Schreibweise („Hauptstr.“ = „Hauptstraße“, „Q7“ = „Q 7“), damit kleine Unterschiede nicht wie andere
 * Straßen aussehen. Welche Ähnlichkeit als „sicher“ gilt und ab wann ein Eintrag überhaupt zählt, legt der Verein fest
 * (Vereinsparameter, 5.12).
 *
 *   bestätigt          bester Treffer hat dieselbe Straße, PLZ und Ort (Abkürzung wie „str.“ zählt gleich)
 *   sicher abweichend  genau ein Treffer erreicht die Schwelle „sicher“, Schreibweise anders
 *   unsicher           Treffer ab der Schwelle „Treffer“, aber keiner eindeutig
 *   nicht gefunden     kein Treffer erreicht die Schwelle „Treffer“, oder das Haus fehlt in der Straße; mit Grund
 *   nicht geprüft      Anschrift im Ausland
 *
 * Gesucht wird in der Gegend der Anschrift: alle Straßen unter ihrer Postleitzahl und in ihrem Ort (auch als Ortsteil).
 * Steht die Straße dort genau so, reicht ein Indexzugriff. Sonst vergleicht Fundus mit allen Straßen der Gegend
 * (Tippfehler, andere Zusammenschreibung). Ist der Ort unbekannt, sucht es ähnliche Ortsnamen („Manheim“).
 */
final class Adressabgleich
{
    /**
     * Bis zu dieser Ähnlichkeit hebt der Abgleich Treffer auf, auch unter der Schwelle „Treffer“: Der Regler der
     * Abgleichliste kann sie dann ohne neuen Lauf zeigen (2.12.2026). Darunter ist es keine Anschrift mehr.
     */
    public const UNTERGRENZE = 40;

    /** So viele Treffer hebt der Abgleich je Anschrift höchstens auf */
    public const HOECHSTENS_KANDIDATEN = 5;

    public function __construct(
        private readonly Adressverzeichnis $verzeichnis,
        private readonly Vereinsparameter $parameter,
    ) {}

    /**
     * @param  array<string, mixed>  $anschrift  Spalten von anschrift_zustand (strasse, hausnummer, plz, ort, land)
     */
    public function pruefen(array $anschrift, string $stichtag): Pruefergebnis
    {
        $land = strtoupper(self::bereinigt($anschrift['land'] ?? null) ?? 'DE');
        $ort = self::bereinigt($anschrift['ort'] ?? null);
        // „Uhldinger Str, 5“: ein Komma zwischen Straße und Nummer gehört nicht zum Namen (Abgleichliste 30.11.2026)
        $strasse = self::bereinigt(rtrim((string) self::bereinigt($anschrift['strasse'] ?? null), ' ,;'));
        if ($land !== 'DE') {
            return new Pruefergebnis(Abgleichergebnis::NichtGeprueft);
        }
        if ($ort === null || $strasse === null) {
            return new Pruefergebnis(Abgleichergebnis::NichtGefunden, grund: Fundgrund::Unvollstaendig);
        }

        $plz = self::bereinigt($anschrift['plz'] ?? null);
        $plz = $plz !== null && preg_match('/^\d{5}$/', $plz) === 1 ? $plz : null;
        $hausnummer = self::bereinigt($anschrift['hausnummer'] ?? null);
        $schwelleSicher = (int) $this->parameter->wert('adresspruefung.schwelle_sicher', $stichtag);
        $schwelleTreffer = (int) $this->parameter->wert('adresspruefung.schwelle_treffer', $stichtag);

        // Normalfall: Die Straße steht genau so in der Gegend. Sonst alle Straßen der Gegend, und ist der Ort
        // unbekannt, die ähnlich geschriebener Orte.
        $orte = self::orte($ort);
        $strassen = $this->verzeichnis->strasse($strasse, $plz, $orte);
        if ($strassen === []) {
            $strassen = $this->verzeichnis->gegend($plz, $orte);
        }
        if ($strassen === [] || ! self::ortBekannt($strassen, $ort, $orte)) {
            $aehnlich = $this->verzeichnis->aehnlicheOrte($ort);
            if ($aehnlich !== []) {
                $strassen = [...$strassen, ...$this->verzeichnis->gegend(null, $aehnlich)];
            }
        }
        if ($strassen === []) {
            return new Pruefergebnis(Abgleichergebnis::NichtGefunden, grund: Fundgrund::OrtUnbekannt);
        }

        $kandidaten = $this->kandidaten($strassen, $strasse, $hausnummer, $plz, $ort, $stichtag);
        $passend = array_values(array_filter($kandidaten, fn (array $k): bool => $k[1] >= $schwelleTreffer));
        // Die Hausnummer entscheidet (Abgleichliste 30.11.2026): Läuft eine Straße durch zwei Postleitzahlen, ist die
        // richtige die, in der es das Haus gibt. „Steubenstraße 60, 68199“ wird so zu 68163 statt „nicht gefunden“. Nur
        // im erfassten Ort: Teilen sich Orte eine Postleitzahl, wechselt die Hausnummer allein nicht den Ort.
        $imOrt = fn (Verzeichnisstrasse $z): bool => self::ortBekannt([$z], $ort, $orte);
        $mitHaus = array_values(array_filter($passend, fn (array $k): bool => $imOrt($k[2]) && $k[2]->kenntHaus($hausnummer) === true));
        if ($mitHaus !== [] && count($mitHaus) < count($passend)) {
            $passend = $mitHaus;
        }
        if ($passend === []) {
            $plzBekannt = $plz !== null && array_filter($strassen, fn (Verzeichnisstrasse $s): bool => $s->plz === $plz) !== [];
            $grund = $plzBekannt && ! self::ortBekannt($strassen, $ort, $orte) ? Fundgrund::PlzPasstNicht : Fundgrund::StrasseFehlt;

            return new Pruefergebnis(Abgleichergebnis::NichtGefunden, aehnlichkeit: $kandidaten[0][1] ?? 0, grund: $grund,
                kandidaten: self::aufzuheben([], $kandidaten));
        }

        [$bester, $wert, $zeile] = $passend[0];
        // Nur Abkürzung anders („Meerwiesenstr.“ = „Meerwiesenstraße“): bestätigt, denn das ist keine Korrektur wert
        // (19.11.2026). Zusammen- oder Getrenntschreibung anders („Trützschler Straße“) ist dagegen ein
        // Vorschlag, weil die Anschrift so auf Briefen falsch steht (30.11.2026).
        // Führt OpenStreetMap die Straße in mehreren Schreibweisen, ist jede davon richtig.
        $schreibweisen = array_map(self::schreibweise(...), $zeile->namen());
        if (in_array(self::schreibweise($strasse), $schreibweisen, true) && $bester->plz === $plz
            && self::vereinfacht($bester->ort) === self::vereinfacht($ort)) {
            // Die Straße stimmt, aber das Haus gibt es dort nicht (30.11.2026: klare Gründe). Eine Nummer, die es so
            // nicht geben kann (46028 aus einem Excel-Datum), ist zu klären; eine, die nur OpenStreetMap nicht kennt, steht
            // für sich (Fundgrund::bittePruefen).
            if ($zeile->kenntHaus($hausnummer) === false) {
                $grund = self::hausnummerPlausibel($hausnummer) ? Fundgrund::HausnummerFehlt : Fundgrund::HausnummerUnplausibel;

                return new Pruefergebnis(Abgleichergebnis::NichtGefunden, [$bester], $wert, $grund);
            }

            return new Pruefergebnis(Abgleichergebnis::Bestaetigt, [$bester], $wert);
        }

        $sicher = array_filter($passend, fn (array $k): bool => $k[1] >= $schwelleSicher);
        $gruppe = count($sicher) === 1 && $wert >= $schwelleSicher ? Abgleichergebnis::SicherAbweichend : Abgleichergebnis::Unsicher;
        $vorschlaege = $gruppe === Abgleichergebnis::SicherAbweichend ? [$bester] : array_map(fn (array $k): Kartenanschrift => $k[0], $passend);

        return new Pruefergebnis($gruppe, array_slice($vorschlaege, 0, 5), $wert, kandidaten: self::aufzuheben($passend, $kandidaten));
    }

    /**
     * Was der Massenabgleich je Anschrift aufhebt: die passenden Treffer, dahinter die schwächeren bis zur Untergrenze.
     * Die Liste bleibt absteigend sortiert, weil alle schwächeren unter der Schwelle „Treffer“ liegen.
     *
     * @param  list<array{0: Kartenanschrift, 1: int, 2: Verzeichnisstrasse}>  $passend
     * @param  list<array{0: Kartenanschrift, 1: int, 2: Verzeichnisstrasse}>  $kandidaten
     * @return list<array{0: Kartenanschrift, 1: int}>
     */
    private static function aufzuheben(array $passend, array $kandidaten): array
    {
        $schwaecher = array_filter($kandidaten, fn (array $k): bool => $k[1] >= self::UNTERGRENZE && ! in_array($k, $passend, true)
            && ($passend === [] || $k[1] < min(array_column($passend, 1))));

        return array_slice(array_map(fn (array $k): array => [$k[0], $k[1]], [...$passend, ...$schwaecher]), 0, self::HOECHSTENS_KANDIDATEN);
    }

    /**
     * Unter welchen Namen der Ort im Verzeichnis stehen kann: wie erfasst, und bei „Mannheim-Neckarau“ oder
     * „Mannheim Neckarau“ auch Ort und Ortsteil einzeln.
     *
     * @return list<string>
     */
    private static function orte(string $ort): array
    {
        $teile = preg_split('/\s*[-\/]\s*|\s+/u', $ort) ?: [];

        return array_values(array_unique(array_filter([$ort, ...(count($teile) > 1 ? $teile : [])], fn (string $t): bool => mb_strlen($t) >= 2)));
    }

    /**
     * Steht der erfasste Ort (oder einer seiner Teile) unter den gefundenen Straßen als Ort oder Ortsteil?
     *
     * @param  list<Verzeichnisstrasse>  $strassen
     * @param  list<string>  $orte
     */
    private static function ortBekannt(array $strassen, string $ort, array $orte): bool
    {
        $namen = array_map(self::vereinfacht(...), [$ort, ...$orte]);
        foreach ($strassen as $s) {
            if (in_array(self::vereinfacht($s->ort), $namen, true) || ($s->ortsteil !== null && in_array(self::vereinfacht($s->ortsteil), $namen, true))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Straßen der Gegend als Kandidaten mit Ähnlichkeit, bester zuerst.
     *
     * Eine fremde Straße ist kein Vorschlag, auch wenn PLZ und Ort passen: Unter der Schwelle „Straßenname“ fällt sie
     * weg (19.11.2026: „Meerwiesenstr.“ ergab Draisstraße).
     *
     * @param  list<Verzeichnisstrasse>  $strassen
     * @return list<array{0: Kartenanschrift, 1: int, 2: Verzeichnisstrasse}>
     */
    private function kandidaten(array $strassen, string $strasse, ?string $hausnummer, ?string $plz, string $ort, string $stichtag): array
    {
        $schwelleStrasse = (int) $this->parameter->wert('adresspruefung.schwelle_strasse', $stichtag) / 100;
        $schwelleSicher = (int) $this->parameter->wert('adresspruefung.schwelle_sicher', $stichtag);
        $schwelleTreffer = (int) $this->parameter->wert('adresspruefung.schwelle_treffer', $stichtag);
        $kandidaten = [];
        foreach ($strassen as $zeile) {
            $schluessel = "{$zeile->name}|{$zeile->plz}|{$zeile->ort}";
            if (isset($kandidaten[$schluessel])) {
                continue;
            }
            $gleich = max(array_map(fn (string $name): float => self::strassengleichheit($strasse, $name), $zeile->namen()));
            $karte = $zeile->kartenanschrift($hausnummer);
            if ($gleich >= $schwelleStrasse) {
                $kandidaten[$schluessel] = [$karte, $this->aehnlichkeit($strasse, $plz, $ort, $karte), $zeile];
            } elseif (array_filter($zeile->namen(), fn (string $name): bool => self::abgekuerzt($strasse, $name)) !== []) {
                // „Bgm.-Werner-Weick-Straße“, „Fr.-Ebert-Straße“: abgekürzte Wörter, sonst gleich; zählt wie gleich
                $kandidaten[$schluessel] = [$karte, $this->aehnlichkeit($zeile->name, $plz, $ort, $karte), $zeile];
            } elseif (array_filter($zeile->namen(), fn (string $name): bool => self::teilname($strasse, $name)) !== []) {
                // „Marxstraße“ für Karl-Marx-Straße, „Carl-Zimmermann“ ohne Endung: nur ein Vorschlag, nie „sicher“
                $kandidaten[$schluessel] = [$karte, min($schwelleSicher - 1, $this->aehnlichkeit($zeile->name, $plz, $ort, $karte)), $zeile];
            } elseif (array_filter($zeile->namen(), fn (string $name): bool => self::kurzMitTippfehler($strasse, $name)) !== []) {
                // „Papu-Straße“ für Pápa-Straße: bei kurzen Namen wiegt ein Buchstabe zu viel für die Schwelle; nie „sicher“
                $kandidaten[$schluessel] = [$karte, min($schwelleSicher - 1, $this->aehnlichkeit($zeile->name, $plz, $ort, $karte)), $zeile];
            } elseif ($gleich >= $schwelleStrasse - 0.25) {
                // Straßenname unter der Schwelle: kein Treffer, aber aufgehoben für den Regler der Abgleichliste (2.12.2026). Seine Ähnlichkeit liegt darum immer unter der Schwelle „Treffer“, je weiter weg, desto tiefer.
                $abstand = (int) round(($schwelleStrasse - $gleich) * 50);
                $kandidaten[$schluessel] = [$karte, min($this->aehnlichkeit($strasse, $plz, $ort, $karte), $schwelleTreffer - 1 - $abstand), $zeile];
            }
        }
        usort($kandidaten, fn (array $a, array $b): int => $b[1] <=> $a[1]);

        return $kandidaten;
    }

    /**
     * Schreibweise einer Straße, in der nur Abkürzung, Groß- und Kleinschreibung, Umlaute und Satzzeichen nicht
     * zählen: „Meerwiesenstr.“ = „Meerwiesenstraße“, „Q7“ = „Q 7“. Anders als vereinfacht() bleiben Leerzeichen und
     * Bindestriche zwischen Wörtern stehen: „Trützschler Straße“ ≠ „Trützschlerstraße“ ≠ „Trützschler-Straße“.
     */
    public static function schreibweise(?string $text): string
    {
        $text = mb_strtolower(trim($text ?? ''));
        $text = strtr($text, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $text = (string) preg_replace('/str(\.|asse)?(?=[\s\-.]|$)/u', 'strasse', $text);
        // Mannheimer Quadrate: „Q 7“ und „Q7“ sind dieselbe Anschrift
        $text = (string) preg_replace('/(?<=[a-z])\s+(?=\d)/', '', $text);
        $text = (string) preg_replace(['/\s*-\s*/', '/\s+/'], ['-', ' '], $text);

        return trim((string) preg_replace('/[^a-z0-9 \-]/', '', $text));
    }

    /** Text ohne Rand-Leerzeichen und doppelte Leerzeichen; leer wird null */
    public static function bereinigt(mixed $wert): ?string
    {
        if (! is_scalar($wert)) {
            return null;
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $wert));

        return $text === '' ? null : $text;
    }

    /**
     * Vereinfachte Schreibweise für den Vergleich: klein, ohne Umlaute und ß, „str.“ als
     * „strasse“, ohne Leer- und Satzzeichen. „Q 7“ und „Q7“ sind damit gleich, ebenso
     * „Hauptstr.“ und „Hauptstraße“.
     */
    public static function vereinfacht(?string $text): string
    {
        $text = mb_strtolower($text ?? '');
        $text = strtr($text, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        // Andere Akzente fallen weg wie im Schlüssel des Verzeichnisses (30.11.2026: „Papa-Straße“ fand die
        // Pápa-Straße in Schwetzingen nicht, weil „á“ samt Buchstabe verschwand). Die Schreibweise behält sie: Fehlt der
        // Akzent, ist die richtige Schreibweise ein Vorschlag.
        $text = (string) preg_replace('/\p{Mn}/u', '', (string) \Normalizer::normalize($text, \Normalizer::FORM_D));
        // „Zweite Rheinstraße“ heißt in Ketsch „II. Rheinstraße“ (Abgleichliste 30.11.2026)
        $text = (string) preg_replace_callback('/^(erste|zweite|dritte|vierte|fuenfte)r?\s+/u',
            fn (array $t): string => ['erste' => 'i', 'zweite' => 'ii', 'dritte' => 'iii', 'vierte' => 'iv', 'fuenfte' => 'v'][$t[1]].' ', $text);
        $text = (string) preg_replace('/str(\.|asse)?(?=[\s\-.,]|$)/u', 'strasse', $text);

        return (string) preg_replace('/[^a-z0-9]/', '', $text);
    }

    private function aehnlichkeit(?string $strasse, ?string $plz, string $ort, Kartenanschrift $karte): int
    {
        $strassenwert = self::strassengleichheit($strasse, $karte->strasse);

        // Fehlt die PLZ auf einer Seite, ist das weder Beleg noch Widerspruch: halb.
        $plzwert = $plz === null || $karte->plz === null ? 0.5 : ($plz === $karte->plz ? 1.0 : 0.0);

        // „Mannheim-Neckarau“ oder der Ortsteil allein passen zu Ort Mannheim, Ortsteil Neckarau.
        $ortEinfach = self::vereinfacht($ort);
        $kartenort = self::vereinfacht($karte->ort);
        $ortswert = match (true) {
            $ortEinfach === $kartenort => 1.0,
            $kartenort !== '' && str_starts_with($ortEinfach, $kartenort) => 0.9,
            $karte->ortsteil !== null && $ortEinfach === self::vereinfacht($karte->ortsteil) => 0.9,
            default => self::gleichheit($ortEinfach, $kartenort),
        };

        return (int) round(100 * (0.6 * $strassenwert + 0.15 * $plzwert + 0.25 * $ortswert));
    }

    /**
     * Kann die Hausnummer so stimmen? Eine Zahl bis vier Stellen, ein Buchstabe, ein Bereich oder Bruch („5a“, „12-14“,
     * „38/1“). Was nicht passt, ist meist ein Erfassungsfehler: „46028“ war ein Excel-Datum, „0.25“ eine Uhrzeit
     * (Abgleichliste 30.11.2026).
     */
    public static function hausnummerPlausibel(?string $hausnummer): bool
    {
        return $hausnummer === null || preg_match('/^[1-9]\d{0,3}\s*[a-z]?(\s*[-\/]\s*[1-9]?\d{0,3}\s*[a-z]?)?$/iu', trim($hausnummer)) === 1;
    }

    /**
     * Wörter einer Straße für den Vergleich mit Abkürzungen: klein, Umlaute ausgeschrieben, „Str.“ als „strasse“,
     * getrennt an Leerzeichen und Bindestrichen. Ein Wort mit Punkt am Ende ist eine Abkürzung und bleibt mit Punkt.
     *
     * @return list<string>
     */
    private static function woerter(string $text): array
    {
        $text = mb_strtolower($text);
        $text = strtr($text, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $text = (string) preg_replace('/str(\.|asse)?(?=[\s\-.,]|$)/u', 'strasse ', $text);
        $woerter = preg_split('/[\s\-]+/u', trim($text), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $woerter = array_map(fn (string $w): string => (string) preg_replace('/[^a-z0-9.]/', '', $w), $woerter);

        // Getrennt Geschriebenes („Hans Sachs Straße“) und Zusammengeschriebenes („Hauptstraße“) gleich behandeln:
        // Endungen werden eigene Wörter
        $ergebnis = [];
        foreach ($woerter as $w) {
            if (preg_match('/^(.+?)(strasse|weg|platz|allee|ring|gasse)$/', $w, $t) === 1 && ! str_ends_with($w, '.')) {
                array_push($ergebnis, $t[1], $t[2]);
            } elseif ($w !== '' && $w !== '.') {
                $ergebnis[] = $w;
            }
        }

        return $ergebnis;
    }

    /** Bekannte Abkürzungen in Straßennamen, die nicht einfach der Anfang des Worts sind */
    private const ABKUERZUNGEN = ['bgm.' => 'buergermeister', 'bürgerm.' => 'buergermeister', 'st.' => 'sankt'];

    /**
     * Passt eine Straße mit abgekürzten Wörtern zum Namen im Verzeichnis? „Bgm.-Werner-Weick-Straße“ =
     * „Bürgermeister-Werner-Weick-Straße“, „F.-Böttger Straße“ = „Friedrich-Böttger-Straße“, „Schefflenzer.“ =
     * „Schefflenzer Straße“ (Abgleichliste 30.11.2026). Jedes abgekürzte Wort muss der Anfang des Worts an derselben
     * Stelle sein, alle anderen gleich; fehlt am Ende nur die Endung („Straße“), passt es auch.
     */
    public static function abgekuerzt(string $eingabe, string $name): bool
    {
        // Bekannte Abkürzungen gelten auch ohne Punkt („Bgm-Werner-Weick-Straße“)
        $e = array_map(fn (string $w): string => isset(self::ABKUERZUNGEN[$w.'.']) ? $w.'.' : $w, self::woerter($eingabe));
        $n = self::woerter($name);
        if (array_filter($e, fn (string $w): bool => str_ends_with($w, '.')) === []) {
            return false;
        }
        if (count($e) === count($n) - 1 && in_array(end($n), ['strasse', 'weg', 'platz', 'allee', 'ring', 'gasse'], true)) {
            array_pop($n);
        }
        if (count($e) !== count($n)) {
            return false;
        }
        foreach ($e as $i => $wort) {
            if (! str_ends_with($wort, '.')) {
                if ($wort !== $n[$i]) {
                    return false;
                }

                continue;
            }
            $anfang = self::ABKUERZUNGEN[$wort] ?? rtrim($wort, '.');
            if ($anfang === '' || ! str_starts_with($n[$i], $anfang)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Ist die Eingabe ein Teil des Namens im Verzeichnis? „Marxstraße“ in „Karl-Marx-Straße“, „Carl-Zimmermann“ in
     * „Carl-Zimmermann-Straße“, „Hochstätt“ in „Hochstättstraße“ (Abgleichliste 30.11.2026). Nur ab sechs Zeichen,
     * damit „Weg“ oder „Ring“ nicht zu jeder Straße passen.
     */
    public static function teilname(string $eingabe, string $name): bool
    {
        $e = self::vereinfacht($eingabe);
        $n = self::vereinfacht($name);

        return strlen($e) >= 6 && $e !== $n && (str_starts_with($n, $e) || str_ends_with($n, $e));
    }

    /**
     * Kurzer Name mit genau einem Tippfehler bei gleicher Endung: „Papu-Straße“ ↔ „Pápa-Straße“ (30.11.2026).
     * Bei vier Buchstaben kostet ein Fehler 25 % und fiele unter die Schwelle „Straßenname“; die Schwelle zu senken
     * brächte bei langen Namen falsche Treffer. Darum nur bis sechs Buchstaben vor der Endung und ab drei.
     */
    public static function kurzMitTippfehler(string $eingabe, string $name): bool
    {
        [$kernE, $endungE] = self::strassenteile(self::vereinfacht($eingabe));
        [$kernN, $endungN] = self::strassenteile(self::vereinfacht($name));
        $laenge = max(strlen($kernE), strlen($kernN));

        return $endungE === $endungN && $laenge >= 3 && $laenge <= 6 && levenshtein($kernE, $kernN) === 1;
    }

    /**
     * Ähnlichkeit zweier Straßennamen (0 bis 1), ohne die Endung zu zählen.
     *
     * Die gemeinsame Endung „strasse“ machte ganz verschiedene Namen ähnlich: „Meerwiesenstraße“ und
     * „Draisstraße“ kamen auf 59 %. Verglichen wird darum der Name davor; eine andere Endung
     * („weg“ statt „straße“) kostet nur ein Zehntel.
     */
    public static function strassengleichheit(?string $a, ?string $b): float
    {
        [$kernA, $endungA] = self::strassenteile(self::vereinfacht($a));
        [$kernB, $endungB] = self::strassenteile(self::vereinfacht($b));
        // Ohne erkennbare Endung auf einer Seite (Tippfehler „Seitenwek“, Quadrat „Q 7“) ganz vergleichen.
        if ($endungA === '' || $endungB === '') {
            return self::gleichheit($kernA.$endungA, $kernB.$endungB);
        }

        return self::gleichheit($kernA, $kernB) * ($endungA === $endungB ? 1.0 : 0.9);
    }

    /** @return array{string, string} Name und Endung einer vereinfachten Straße („meerwiesen“, „strasse“) */
    private static function strassenteile(string $vereinfacht): array
    {
        return preg_match('/^(.+?)(strasse|weg|platz|allee|ring|gasse|ufer|damm|pfad|steig|graben|chaussee)$/', $vereinfacht, $teile) === 1
            ? [$teile[1], $teile[2]]
            : [$vereinfacht, ''];
    }

    /** 1 = gleich, 0 = nichts gemeinsam; nach der Zahl der Tippfehler (Levenshtein) */
    private static function gleichheit(string $a, string $b): float
    {
        if ($a === $b) {
            return 1.0;
        }
        $laenge = max(strlen($a), strlen($b));
        if ($laenge === 0 || $a === '' || $b === '') {
            return 0.0;
        }

        return max(0.0, 1 - levenshtein(substr($a, 0, 255), substr($b, 0, 255)) / $laenge);
    }
}
