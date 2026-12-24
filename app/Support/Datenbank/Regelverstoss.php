<?php

declare(strict_types=1);

namespace App\Support\Datenbank;

use Illuminate\Database\QueryException;

/**
 * Macht aus einer Ablehnung der Datenbank einen Satz, den man in der Oberfläche versteht.
 *
 * Regeln, die nie verletzt werden dürfen, prüft die Datenbank selbst (AGENTS.md › Integrität). Die
 * Trigger melden schon deutsch („Geschäftsjahr 2026 ist abgeschlossen (I12)“, das Kürzel nehmen wir weg). Reine Constraints
 * (CHECK, UNIQUE, Zeitüberschneidung, Fremdschlüssel, Pflichtwert) melden dagegen nur ihren Namen,
 * etwa „new row for relation "beleg" violates check constraint "beleg_betrag_check"“ (23.11.2026). Darum in dieser Reihenfolge:
 *
 *  1. eigener Satz aus `lang/de/datenbankregeln.php` (Abschnitt „regeln“), gepflegt für die
 *     Hauptmasken Kassenbuch, Beiträge und Mitglieder,
 *  2. Satz nach der Namensendung, die alle Zeitreihen gleich benennen (`_ohne_ueberschneidung`,
 *     `_mit_beginn`, `_vier_augen`),
 *  3. allgemeiner Satz je Fehlerart, mit Feld und, wo harmlos, dem eingegebenen Wert.
 *
 * Den technischen Namen der Regel behält das Ergebnis, damit eine Rückfrage ihn findet. Die Zeile
 * „DETAIL: Failing row contains (…)“ wird nie gezeigt: Sie enthält den ganzen Datensatz, auch
 * personenbezogene Felder (DSGVO Art. 32).
 */
final readonly class Regelverstoss
{
    /** check_violation, exclusion_violation (auch UNIQUE … WITHOUT OVERLAPS), unique_violation, foreign_key_violation, not_null_violation */
    private const ARTEN = ['23514', '23P01', '23505', '23503', '23502'];

    /** Werte dieser Spalten zeigen wir nie, auch nicht bei „gibt es schon“: Schlüssel, Hashes, Verschlüsseltes */
    private const VERBORGEN = '/(_id|_suchwert|_verschluesselt|_hash|^id)$/';

    private function __construct(
        public string $text,
        /** Name des Constraints, null bei einer Trigger-Meldung (die ist schon verständlich) */
        public ?string $regel = null,
    ) {}

    /** null, wenn es keine Regel der Datenbank war (dann ist es ein echter Fehler und soll sichtbar knallen) */
    public static function aus(QueryException $e): ?self
    {
        $art = (string) $e->getCode();
        if (! in_array($art, self::ARTEN, true)) {
            return null;
        }

        [$meldung, $detail] = self::zerlegen((string) ($e->errorInfo[2] ?? $e->getMessage()));
        $namen = self::bezeichner($meldung);

        return match (true) {
            $art === '23514' && preg_match('/check constraint|Check-Constraint/i', $meldung) === 1 && count($namen) >= 2 => self::regel($namen[1], $namen[0], $detail, $art),
            in_array($art, ['23505', '23P01'], true) && preg_match('/constraint|Constraint/', $meldung) === 1 && $namen !== [] => self::regel($namen[0], null, $detail, $art),
            $art === '23502' && $namen !== [] => new self('Pflichtangabe fehlt: „'.self::spalte($namen[0]).'“.'),
            $art === '23503' && count($namen) >= 2 => self::regel($namen[1], $namen[0], $detail, $art, verweisVon: $namen[2] ?? null),
            // Ein Trigger hat mit diesem Code abgelehnt und schon einen lesbaren Satz geliefert
            default => new self(self::ohneKuerzel($meldung)),
        };
    }

    /**
     * Die Trigger nennen die Regel aus dem Fachkonzept dazu („… ist abgeschlossen (I12)“). Das hilft beim Entwickeln, in der
     * Oberfläche nicht (Audit 22.12.2026, N16).
     */
    public static function ohneKuerzel(string $text): string
    {
        $kuerzel = '(?:(?:Fachkonzept |Regel )?(?:[IGEO]-?\d{1,3}|\d{1,2}\.\d{1,2}))';

        return (string) preg_replace("/ \({$kuerzel}(?:(?:, | und ){$kuerzel})*\)/u", '', $text);
    }

    /** Der Satz für die Meldung, technischer Name in Klammern dahinter */
    public function vollstaendig(): string
    {
        return $this->regel === null ? $this->text : $this->text.' (Regel '.$this->regel.')';
    }

    private static function regel(string $regel, ?string $tabelle, ?string $detail, string $art, ?string $verweisVon = null): self
    {
        /** @var array<string, string> $saetze */
        $saetze = (array) trans('datenbankregeln.regeln');
        if (isset($saetze[$regel])) {
            return new self($saetze[$regel], $regel);
        }

        [$spalten, $werte] = self::schluessel($detail);

        $text = match (true) {
            str_ends_with($regel, '_ohne_ueberschneidung') => 'Für diesen Zeitraum gibt es schon einen Stand. Bitte ein anderes „gültig ab“ wählen oder den vorhandenen Stand fortschreiben.',
            str_ends_with($regel, '_mit_beginn') => 'Ein Stand braucht ein „gültig ab“-Datum.',
            str_ends_with($regel, '_vier_augen') => 'Das muss eine andere Person bestätigen als die, die es angelegt oder beantragt hat (Vier-Augen-Prinzip).',
            $art === '23505', $art === '23P01' => self::schonVorhanden($spalten, $werte, zeitraum: $art === '23P01'),
            $art === '23503' && $verweisVon !== null => 'Das wird noch verwendet ('.self::tabelle($verweisVon).') und lässt sich darum nicht löschen oder ändern.',
            $art === '23503' => 'Der gewählte Eintrag'.($spalten === [] ? '' : ' bei „'.self::spalte($spalten[0]).'“').' existiert nicht (mehr). Bitte die Auswahl prüfen.',
            default => self::wertUnzulaessig($regel, $tabelle),
        };

        return new self($text, $regel);
    }

    /**
     * @param  list<string>  $spalten
     * @param  list<string>|null  $werte
     */
    private static function schonVorhanden(array $spalten, ?array $werte, bool $zeitraum): string
    {
        // Die Gültigkeitsspalte nennt man nicht, sie ist der Grund für „im selben Zeitraum“
        $paare = [];
        foreach ($spalten as $i => $spalte) {
            if (in_array($spalte, ['gueltig', 'zeitraum'], true)) {
                continue;
            }
            $wert = $werte[$i] ?? null;
            $paare[] = $wert === null || preg_match(self::VERBORGEN, $spalte) === 1 || mb_strlen($wert) > 60
                ? '„'.self::spalte($spalte).'“'
                : '„'.self::spalte($spalte).'“ = „'.$wert.'“';
        }

        $was = $paare === [] ? 'Diesen Eintrag' : 'Einen Eintrag mit '.implode(' und ', $paare);

        return $was.' gibt es '.($zeitraum ? 'im selben Zeitraum ' : '').'schon.';
    }

    private static function wertUnzulaessig(string $regel, ?string $tabelle): string
    {
        // Automatisch benannt: <tabelle>_<spalte>_check. Nur dann kennen wir das Feld.
        if ($tabelle !== null && str_starts_with($regel, $tabelle.'_') && str_ends_with($regel, '_check')) {
            $spalte = substr($regel, strlen($tabelle) + 1, -strlen('_check'));
            if ($spalte !== '') {
                return 'Der Wert bei „'.self::spalte($spalte).'“ ist hier nicht zulässig.';
            }
        }

        return 'Die Angaben passen nicht zu einer Regel '.($tabelle === null ? '' : 'für „'.self::tabelle($tabelle).'“ ').'und wurden nicht gespeichert.';
    }

    /** @return array{0: string, 1: string|null} erste Zeile ohne „ERROR:“, Zeile „DETAIL:“ */
    private static function zerlegen(string $roh): array
    {
        $meldung = trim((string) preg_replace('/^(SQLSTATE\[\w+\]:[^:]*:\s*\d+\s*)?(ERROR|FEHLER):\s*/', '', $roh));
        $detail = preg_match('/(?:DETAIL):\s*(.+)$/m', $meldung, $treffer) === 1 ? trim($treffer[1]) : null;
        $meldung = trim((string) preg_replace('/\s*(DETAIL|CONTEXT|HINT|TIPP|ZUSAMMENHANG)\s*:.*$/s', '', $meldung));

        return [$meldung, $detail];
    }

    /** @return list<string> Namen in Anführungszeichen, englisch "x" oder deutsch »x« */
    private static function bezeichner(string $meldung): array
    {
        preg_match_all('/["»]([^"«]+)["«]/u', $meldung, $treffer);

        return $treffer[1];
    }

    /** @return array{0: list<string>, 1: list<string>|null} „Key (a, b)=(x, y)“ → Spalten, Werte (null, wenn nicht eindeutig zu trennen) */
    private static function schluessel(?string $detail): array
    {
        if ($detail === null || preg_match('/\(([^)]*)\)=\((.*?)\)(?: |«|$)/u', $detail, $treffer) !== 1) {
            return [[], null];
        }
        $spalten = array_map(trim(...), explode(',', $treffer[1]));
        $werte = array_map(trim(...), explode(', ', $treffer[2]));

        return [$spalten, count($werte) === count($spalten) ? $werte : null];
    }

    private static function spalte(string $spalte): string
    {
        /** @var array<string, string> $namen */
        $namen = (array) trans('datenbankregeln.spalten');

        return $namen[$spalte] ?? ucfirst(str_replace('_', ' ', $spalte));
    }

    private static function tabelle(string $tabelle): string
    {
        /** @var array<string, string> $namen */
        $namen = (array) trans('datenbankregeln.tabellen');

        return $namen[$tabelle] ?? ucfirst(str_replace('_', ' ', $tabelle));
    }
}
