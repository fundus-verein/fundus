<?php

declare(strict_types=1);

namespace App\Vereinsparameter;

use App\Lastschrift\GlaeubigerId;
use App\Support\Anzeige;
use App\Support\Farbkontrast;

/**
 * Datentypen von Vereinsparametern und ihre Prüfung (Fachkonzept 5.12, „Werttyp“).
 *
 * Leitplanken (in der Parameterdefinition, JSON):
 *   Zahlen und Beträge: {"min": …, "max": …}
 *   Auswahl:            {"werte": ["a", "b", …]}
 *   Mehrfachauswahl:    {"werte": ["a", "b", …]}; der Wert ist eine Liste daraus, mindestens ein Eintrag,
 *                       ohne Doppelte, in der Reihenfolge der Leitplanken (z. B. erlaubte Rhythmen, 7.3)
 *   Text:               {"max_laenge": …, "muster": "<regulärer Ausdruck>", "pruefung": "glaeubiger_id" | "kontrast"}
 * Beträge werden als Text mit Punkt und genau zwei Nachkommastellen gespeichert ("10.22"),
 * damit keine Rundungsfehler durch Gleitkommazahlen entstehen.
 */
enum Werttyp: string
{
    case Betrag = 'Betrag';
    case Ganzzahl = 'Ganzzahl';
    case Tage = 'Tage';
    case Monate = 'Monate';
    case Datum = 'Datum';
    case Monatstag = 'Monatstag';   // z. B. "01-01" für den Beginn des Geschäftsjahres
    case JaNein = 'Ja/Nein';
    case Auswahl = 'Auswahl';
    case Mehrfachauswahl = 'Mehrfachauswahl';
    case Text = 'Text';
    case VerweisPartner = 'Verweis auf Partner';
    case VerweisDokument = 'Verweis auf Dokument';

    /**
     * Auswahlwerte, die gespeichert anders heißen als angezeigt. Die übrigen sind schon lesbar („mit Austritt“).
     *
     * @var array<string, string>
     */
    private const array WORTE = [
        'jaehrlich' => 'jährlich', 'halbjaehrlich' => 'halbjährlich', 'vierteljaehrlich' => 'vierteljährlich',
        'ungeklaert' => 'ungeklärt', 'kleinunternehmer' => 'Kleinunternehmer',
        'auf_wunsch' => 'auf Wunsch', 'gar_nicht' => 'gar nicht',
        'monatsende' => 'Monatsende', 'quartalsende' => 'Quartalsende', 'geschaeftsjahresende' => 'Ende des Geschäftsjahres',
        'vorstand' => 'Vorstand', 'mitgliederversammlung' => 'Mitgliederversammlung',
        'ab_folgequartal' => 'ab dem folgenden Quartal', 'jahresbeginn' => 'Jahresbeginn', 'faelligkeit' => 'Fälligkeit',
        'beitragsinformation' => 'Beitragsinformation', 'pflichtschreiben' => 'Pflichtschreiben',
    ];

    /** Ein Auswahlwert, wie die Oberfläche ihn nennt: „geschaeftsjahresende“ → „Ende des Geschäftsjahres“ */
    public static function wort(string $wert): string
    {
        return self::WORTE[$wert] ?? $wert;
    }

    /**
     * Prüft einen Wert gegen Typ und Leitplanken.
     *
     * @param  array<string, mixed>  $leitplanken
     * @return string|null Fehlermeldung oder null, wenn alles passt
     */
    public function pruefe(mixed $wert, array $leitplanken): ?string
    {
        $typFehler = match ($this) {
            self::Betrag => is_string($wert) && preg_match('/^-?\d+\.\d{2}$/', $wert) === 1 ? null : 'Betrag erwartet, z. B. "10.22"',
            self::Ganzzahl, self::Tage, self::Monate, self::VerweisPartner, self::VerweisDokument => is_int($wert) ? null : 'ganze Zahl erwartet',
            self::Datum => is_string($wert) && self::istDatum($wert) ? null : 'Datum JJJJ-MM-TT erwartet',
            self::Monatstag => is_string($wert) && preg_match('/^\d{2}-\d{2}$/', $wert) === 1 && checkdate((int) substr($wert, 0, 2), (int) substr($wert, 3, 2), 2001) ? null : 'Monat und Tag MM-TT erwartet',
            self::JaNein => is_bool($wert) ? null : 'ja oder nein erwartet',
            self::Auswahl, self::Text => is_string($wert) ? null : 'Text erwartet',
            // Leer nur mit der Leitplanke „leer_erlaubt“, etwa „Zusammenfassung wöchentlich für“: keine Rolle (11.3)
            self::Mehrfachauswahl => is_array($wert) && array_is_list($wert) && ($wert !== [] || ($leitplanken['leer_erlaubt'] ?? false) === true)
                && array_filter($wert, is_string(...)) === $wert
                ? null : 'Liste mit mindestens einem Eintrag erwartet',
        };
        if ($typFehler !== null) {
            return $typFehler;
        }

        // Leitplanken
        if (in_array($this, [self::Betrag, self::Ganzzahl, self::Tage, self::Monate], true)) {
            $zahl = $this === self::Betrag ? (float) $wert : $wert;
            if (isset($leitplanken['min']) && $zahl < $leitplanken['min']) {
                return "Wert unter der Untergrenze {$leitplanken['min']}";
            }
            if (isset($leitplanken['max']) && $zahl > $leitplanken['max']) {
                return "Wert über der Obergrenze {$leitplanken['max']}";
            }
        }
        if ($this === self::Auswahl && ! in_array($wert, $leitplanken['werte'] ?? [], true)) {
            return 'Wert ist nicht in der Auswahl: '.implode(', ', array_map(self::wort(...), $leitplanken['werte'] ?? []));
        }
        if ($this === self::Mehrfachauswahl) {
            /** @var list<string> $wert */
            $erlaubt = $leitplanken['werte'] ?? [];
            $fremd = array_diff($wert, $erlaubt);
            if ($fremd !== []) {
                return 'Nicht in der Auswahl: '.implode(', ', $fremd).'. Erlaubt: '.implode(', ', $erlaubt);
            }
            // Eine Reihenfolge, damit gleiche Auswahl gleich gespeichert wird (Verlauf, Vergleich)
            if ($wert !== array_values(array_intersect($erlaubt, $wert))) {
                return 'Einträge doppelt oder nicht in der Reihenfolge der Auswahl: '.implode(', ', $erlaubt);
            }
        }
        if ($this === self::Text) {
            if (isset($leitplanken['max_laenge']) && mb_strlen((string) $wert) > $leitplanken['max_laenge']) {
                return "Text länger als {$leitplanken['max_laenge']} Zeichen";
            }
            if (isset($leitplanken['muster']) && preg_match('/'.$leitplanken['muster'].'/u', (string) $wert) !== 1) {
                return 'Text hat nicht das erwartete Format';
            }
            // Prüfziffern, die ein Muster nicht abbilden kann
            if (($leitplanken['pruefung'] ?? null) === 'glaeubiger_id' && ! GlaeubigerId::gueltig((string) $wert)) {
                return 'Gläubiger-ID stimmt nicht: Prüfziffer oder Aufbau passen nicht (Beispiel DE98ZZZ09999999999)';
            }
            // Lesbar auf weißem Grund (WCAG 2.1 AA, 1.4.3), z. B. für die Akzentfarbe
            if (($leitplanken['pruefung'] ?? null) === 'kontrast' && preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $wert) === 1
                && ($verhaeltnis = Farbkontrast::verhaeltnis((string) $wert)) < Farbkontrast::AA) {
                return 'Farbe zu hell: Auf weißem Grund erreicht sie nur '.number_format($verhaeltnis, 1, ',', '').' : 1, lesbar ist Text ab 4,5 : 1 (WCAG 2.1 AA). Bitte einen dunkleren Ton wählen.';
            }
        }

        return null;
    }

    /** Lesbare Anzeige für die Oberfläche, z. B. „10,22 €“, „01.01.“, „ja“. */
    public function anzeigen(mixed $wert): string
    {
        if ($wert === null) {
            return 'nicht festgelegt';
        }

        return match (true) {
            $this === self::Betrag && is_string($wert) => Anzeige::euro($wert),
            $this === self::Monatstag && is_string($wert) && strlen($wert) === 5 => substr($wert, 3, 2).'.'.substr($wert, 0, 2).'.',
            $this === self::Datum && is_string($wert) && self::istDatum($wert) => Anzeige::datum($wert),
            $this === self::VerweisDokument && is_int($wert) => 'Dokument Nr. '.$wert,
            $this === self::Tage && is_int($wert) => $wert.($wert === 1 ? ' Tag' : ' Tage'),
            $this === self::Monate && is_int($wert) => $wert.($wert === 1 ? ' Monat' : ' Monate'),
            is_bool($wert) => $wert ? 'ja' : 'nein',
            $this === self::Mehrfachauswahl && is_array($wert) => implode(', ', array_map(fn (mixed $w): string => self::wort((string) $w), $wert)),
            $this === self::Auswahl && is_string($wert) => self::wort($wert),
            is_array($wert) => (string) json_encode($wert, JSON_UNESCAPED_UNICODE),
            is_scalar($wert) => (string) $wert,
            default => '',
        };
    }

    private static function istDatum(string $wert): bool
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $wert);

        return $d !== false && $d->format('Y-m-d') === $wert;
    }
}
