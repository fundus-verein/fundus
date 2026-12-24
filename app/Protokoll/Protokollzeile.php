<?php

declare(strict_types=1);

namespace App\Protokoll;

use App\Models\Protokolleintrag;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Quelle;

/**
 * Eine Zeile im Verlauf, wie Leser sie verstehen: ein fachlicher Schritt an einer Sache, etwa „SEPA-Mandat gesperrt
 * ab 04.12.2026“. Dahinter können mehrere Protokolleinträge stehen (Anker und Zustand, alter Zustand endet und neuer
 * beginnt); die Nummern stehen in $eintraege. Gebaut von Protokollzeilen.
 */
final readonly class Protokollzeile
{
    /**
     * @param  'angelegt'|'geaendert'|'geloescht'  $art  wie die Felder zu lesen sind: nur neu, alt → neu, nur alt
     * @param  list<array{feld: string, name: string, alt: ?string, neu: ?string}>  $felder
     * @param  list<int>  $eintraege  lfd_nr der zusammengefassten Protokolleinträge
     */
    public function __construct(
        public Protokolleintrag $eintrag,
        public string $was,
        public string $art,
        public array $felder,
        public array $eintraege,
    ) {}

    /** Die jüngste Nummer der zusammengefassten Einträge, zum Sortieren */
    public function letzter(): int
    {
        return $this->eintraege === [] ? (int) $this->eintrag->lfd_nr : max($this->eintraege);
    }

    public function wer(): string
    {
        return Erfassung::name($this->eintrag->benutzer_id) ?? 'System';
    }

    /** Der fachliche Vorgang („Rücklastschrift erfassen“), wenn er mehr sagt als die Zeile selbst */
    public function vorgang(): ?string
    {
        $vorgang = trim((string) $this->eintrag->vorgang);

        return $vorgang === '' ? null : $vorgang;
    }

    /**
     * Was in der Spalte „Grund“ steht: der Kommentar und die Art der Änderung, wenn sie etwas Besonderes ist
     * (Korrektur, Import, Zusammenführung …). „Ersterfassung“, „Fortschreibung“ und die Quelle „Verwaltung“ sind der
     * Normalfall und sagen nichts (8.12.2026).
     */
    public function grund(): ?string
    {
        $art = $this->eintrag->aenderungsart;
        $teile = [];
        if ($art !== null && ! in_array($art, [Aenderungsart::Ersterfassung->value, Aenderungsart::Fortschreibung->value], true)) {
            $teile[] = $art;
        }
        $quelle = $this->eintrag->quelle;
        if ($quelle !== null && $quelle !== Quelle::Verwaltung->value) {
            $teile[] = $quelle;
        }

        return $teile === [] ? null : implode(' · ', $teile);
    }

    public function kommentar(): ?string
    {
        $kommentar = trim((string) $this->eintrag->kommentar);

        return $kommentar === '' ? null : $kommentar;
    }

    /** Kurzfassung für eine Tabellenzelle: „Status: aktiv → gesperrt; Grund: …“, höchstens $felder Felder */
    public function kurz(int $felder = 3): string
    {
        $teile = array_map(fn (array $a): string => match ($this->art) {
            'angelegt' => "{$a['name']}: {$a['neu']}",
            'geloescht' => "{$a['name']}: {$a['alt']}",
            default => "{$a['name']}: ".($a['alt'] ?? '–').' → '.($a['neu'] ?? '–'),
        }, $this->felder);
        $mehr = count($teile) - $felder;

        return implode('; ', array_slice($teile, 0, $felder)).($mehr > 0 ? "; … (+{$mehr})" : '');
    }
}
