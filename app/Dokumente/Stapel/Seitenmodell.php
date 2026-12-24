<?php

declare(strict_types=1);

namespace App\Dokumente\Stapel;

use App\Dokumente\Erkennung\Sprachmodell;

/**
 * Das lokale Sprachmodell fragt, wo in einem Eingang ein neues Schriftstück beginnt und welche Art es ist
 * (Fachkonzept 11.9; 21.11.2026).
 *
 * Gefragt wird nur für Seiten mit Inhalt, deren Titel keine Erkennungsregel getroffen hat: der Titel ist sicherer und geht vor.
 * Das Ergebnis ist nur ein Hinweis am Seitenvorschlag; der Mensch sieht und ändert ihn in „Eingang bearbeiten“ (I35).
 *
 * Damit die Frage auf der CPU bezahlbar bleibt (qwen3:4b, 5–6 Tokens/s), geht von jeder Seite nur der Anfang mit,
 * höchstens 15 Seiten auf einmal. Der Seitenanfang trägt fast immer, was ein neues Schriftstück verrät:
 * Briefkopf, Anrede, „Rechnung“, „Seite 1 von 2“.
 */
final class Seitenmodell
{
    public const int SEITEN_JE_FRAGE = 15;

    public const int ZEICHEN_JE_SEITE = 600;

    /** Antwort des Modells, wenn keine Art passt */
    public const string UNBEKANNT = 'unbekannt';

    public function __construct(private readonly Sprachmodell $modell) {}

    public function eingerichtet(): bool
    {
        return $this->modell->eingerichtet();
    }

    public function verfahren(): string
    {
        return $this->modell->verfahren();
    }

    /**
     * @param  array<int, string>  $texte  gelesener Text je Seitennummer, in Seitenreihenfolge
     * @param  array<string, string>  $arten  Dokumentklassen: Schlüssel => Bezeichnung
     * @param  (callable(int $fertig, int $gesamt): void)|null  $fortschritt  vor jeder Frage an das Modell
     * @return array<int, array{beginnt: bool, art: string|null}> je gefragter Seite
     *
     * @throws \RuntimeException wenn das Modell nicht antwortet; der Aufrufer versucht es später noch einmal
     */
    public function hinweise(array $texte, array $arten, ?callable $fortschritt = null): array
    {
        $ergebnis = [];
        $vorherige = null;
        $fragen = array_chunk($texte, self::SEITEN_JE_FRAGE, true);
        foreach ($fragen as $nummer => $teil) {
            if ($fortschritt !== null) {
                $fortschritt($nummer, count($fragen));
            }
            $antwort = $this->modell->auslesen($this->anweisung($arten), $this->frage($teil, $vorherige), self::schema(array_keys($arten)));
            $seiten = is_array($antwort['seiten'] ?? null) ? $antwort['seiten'] : [];
            foreach ($seiten as $angabe) {
                if (! is_array($angabe) || ! is_int($angabe['seite'] ?? null) || ! array_key_exists($angabe['seite'], $teil)) {
                    continue;
                }
                $art = is_string($angabe['dokumentklasse'] ?? null) && isset($arten[$angabe['dokumentklasse']]) ? $angabe['dokumentklasse'] : null;
                $ergebnis[$angabe['seite']] = ['beginnt' => ($angabe['neues_schriftstueck'] ?? false) === true, 'art' => $art];
            }
            $vorherige = array_key_last($teil);
        }

        return $ergebnis;
    }

    /**
     * @param  list<string>  $schluessel
     * @return array<string, mixed>
     */
    public static function schema(array $schluessel): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'seiten' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'seite' => ['type' => 'integer'],
                            'neues_schriftstueck' => ['type' => 'boolean'],
                            'dokumentklasse' => ['type' => 'string', 'enum' => [...$schluessel, self::UNBEKANNT]],
                        ],
                        'required' => ['seite', 'neues_schriftstueck', 'dokumentklasse'],
                    ],
                ],
            ],
            'required' => ['seiten'],
        ];
    }

    /** @param  array<string, string>  $arten */
    private function anweisung(array $arten): string
    {
        $liste = implode("\n", array_map(fn (string $schluessel, string $bezeichnung): string => "- {$schluessel}: {$bezeichnung}", array_keys($arten), $arten));

        return <<<TEXT
            Du bekommst den Anfang mehrerer gescannter Seiten aus dem Posteingang eines Vereins, in Seitenreihenfolge.
            Entscheide für jede Seite:
            - neues_schriftstueck: true, wenn auf dieser Seite ein neues Schriftstück beginnt (neuer Briefkopf, neuer Absender,
              neue Anrede, „Seite 1“), false, wenn sie die vorige Seite fortsetzt.
            - dokumentklasse: die Art des Schriftstücks, zu dem die Seite gehört, aus dieser Liste, sonst „unbekannt“:
            {$liste}
            Antworte für jede Seite genau einmal mit ihrer Seitennummer.
            TEXT;
    }

    /** @param  array<int, string>  $teil */
    private function frage(array $teil, ?int $vorherige): string
    {
        $text = $vorherige !== null ? "(Seite {$vorherige} gehört zur vorigen Frage.)\n\n" : '';
        foreach ($teil as $seite => $inhalt) {
            $anfang = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $inhalt)), 0, self::ZEICHEN_JE_SEITE);
            $text .= "=== Seite {$seite} ===\n".($anfang !== '' ? $anfang : '(kein Text lesbar)')."\n\n";
        }

        return rtrim($text);
    }
}
