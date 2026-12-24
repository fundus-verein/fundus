<?php

declare(strict_types=1);

namespace App\Dokumente\Eingang;

use App\Models\Dokument;
use Carbon\CarbonImmutable;

/**
 * Was die Spalte „KI“ der Dokumentliste zu einem Dokument zeigt (Fachkonzept 11.9; 23.11.2026: Laufbalken je
 * Dokument, ob die KI gelaufen ist und ob es neue Vorschläge gibt). Reine Ableitung aus Dokument::KI_AUFTRAG,
 * KI_VORSCHLAG und KI_NEU, ohne eigene Abfrage, damit die Liste je Zeile nichts nachlädt.
 *
 * Reihenfolge: Ein Auftrag, der wartet oder läuft, geht vor; dann ein abgebrochener Auftrag (sonst stünde ein
 * abgestürzter Vorschlag ewig auf „in Arbeit“); dann der Stand der Vorschläge selbst (Zeitplan, ältere Läufe).
 *
 * Der Balken zeigt den echten Fortschritt, wenn der Lauf ihn meldet (26.11.2026):
 * „Texterkennung: Seite 12 von 23“. Ohne Meldung (ältere Läufe, „Mit KI auslesen“ eines Einzeldokuments) ist er
 * geschätzt: Er wächst mit der Zeit seit Beginn gegen die typische Dauer der letzten Läufe und bleibt bei 95 % stehen.
 * Abgebrochen ist ein Lauf erst, wenn er KiAuftraege::ABGEBROCHEN_NACH Sekunden lang kein Lebenszeichen gegeben hat.
 */
final readonly class KiStatus
{
    public const string WARTET = 'wartet';

    public const string LAEUFT = 'läuft';

    public const string FEHLER = 'Fehler';

    public const string GELESEN = 'gelesen';

    public const string NICHTS = 'nichts zu lesen';

    public const string OHNE = '–';

    /**
     * @param  int|null  $prozent  Fortschritt (gemeldet oder geschätzt); null bei „läuft“ ohne Beginn (Balken ohne Stand)
     * @param  string|null  $stand  kurzer gemeldeter Stand neben dem Balken, z. B. „12/23“
     */
    public function __construct(
        public string $zustand,
        public string $text,
        public ?string $hinweis = null,
        public ?int $prozent = null,
        public bool $vorschlag = false,
        public bool $neu = false,
        public ?string $stand = null,
        public bool $geschaetzt = true,
    ) {}

    public static function zu(Dokument $dokument, int $typischeDauer, ?CarbonImmutable $jetzt = null): self
    {
        $jetzt ??= CarbonImmutable::now();
        $auftrag = $dokument->ki_auftrag;
        $vorschlag = $dokument->ki_vorschlag ?? [];
        $offen = ($vorschlag['offen'] ?? false) === true;
        $neu = $offen && $dokument->ki_neu;
        $mit = fn (string $zustand, string $text, ?string $hinweis = null, ?int $prozent = null): self => new self($zustand, $text, $hinweis, $prozent, $offen, $neu);

        $status = $auftrag['status'] ?? null;
        if ($status === 'wartet') {
            $platz = (int) ($auftrag['platz'] ?? 0);

            return $mit(self::WARTET, $platz > 0 ? 'wartet (Platz '.$platz.')' : 'wartet',
                'Steht in der Warteschlange des Hintergrunddienstes; die Dokumente werden nacheinander gelesen.');
        }
        if ($status === 'laeuft' && is_string($auftrag['begonnen'] ?? null)) {
            $sekunden = max(0, $jetzt->getTimestamp() - CarbonImmutable::parse($auftrag['begonnen'])->getTimestamp());
            $zuletzt = is_string($auftrag['lebenszeichen'] ?? null) ? CarbonImmutable::parse($auftrag['lebenszeichen']) : CarbonImmutable::parse($auftrag['begonnen']);
            if ($jetzt->getTimestamp() - $zuletzt->getTimestamp() >= KiAuftraege::ABGEBROCHEN_NACH) {
                return $mit(self::FEHLER, 'Fehler', KiAuftraege::ABBRUCH);
            }
            $gesamt = (int) ($auftrag['gesamt'] ?? 0);
            if ($gesamt > 0) {
                // Gemeldeter Fortschritt: der Schritt, wie weit, und seit wann es läuft
                $fertig = min($gesamt, max(0, (int) ($auftrag['fertig'] ?? 0)));
                $schritt = is_string($auftrag['schritt'] ?? null) ? $auftrag['schritt'] : 'Lesen';

                return new self(self::LAEUFT, 'läuft', $schritt.': '.$fertig.' von '.$gesamt.' fertig, seit '.self::dauer($sekunden).'.',
                    (int) floor(100 * $fertig / $gesamt), $offen, $neu, $fertig.'/'.$gesamt, false);
            }
            $prozent = min(95, (int) round(100 * $sekunden / max(1, $typischeDauer)));

            return $mit(self::LAEUFT, 'läuft', 'Seit '.self::dauer($sekunden).'; üblich sind etwa '.$typischeDauer.' s (geschätzt).', $prozent);
        }
        if ($status === 'fehler') {
            return $mit(self::FEHLER, 'Fehler', (string) ($auftrag['fehler'] ?? ''));
        }
        if (($vorschlag['laeuft'] ?? false) === true) {
            return $mit(self::LAEUFT, 'läuft', 'Der Hintergrund liest das Dokument gerade.');
        }
        if (is_string($vorschlag['fehler'] ?? null)) {
            $naechster = is_string($vorschlag['naechster'] ?? null)
                ? ' Neuer Versuch ab '.CarbonImmutable::parse($vorschlag['naechster'])->timezone(config('app.timezone'))->format('d.m. H:i').' Uhr.' : '';

            return $mit(self::FEHLER, 'Fehler', $vorschlag['fehler'].$naechster);
        }
        if (($vorschlag['gelesen'] ?? false) === true || $status === 'fertig') {
            return $mit(self::GELESEN, 'gelesen', $offen ? 'Der Vorschlag ist noch nicht übernommen: „Ansehen“ öffnet ihn vorbelegt.' : null);
        }
        if ($status === 'nichts') {
            return $mit(self::NICHTS, 'nichts zu lesen', 'Beim Start gab es nichts mehr zu lesen, z. B. weil der Vorschlag schon übernommen war.');
        }

        return $mit(self::OHNE, '–');
    }

    /** 75 s als „1 min 15 s“, kürzere als „40 s“ */
    private static function dauer(int $sekunden): string
    {
        return $sekunden < 60 ? $sekunden.' s' : intdiv($sekunden, 60).' min'.($sekunden % 60 > 0 ? ' '.($sekunden % 60).' s' : '');
    }
}
