<?php

declare(strict_types=1);

namespace App\Filament\Ablauf;

use Filament\Schemas\Components\Html;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;

/**
 * Baukasten „Ablauf“ (24.11.2026): Jeder Vorgang, der
 * in Schritten abläuft (Beitragslauf, Lastschriftlauf, Abnahme, Einrichtung, Antrag, Versammlung,
 * Aussendung), zeigt sich gleich:
 *
 *   ① Schritt › ② Schritt › ③ Schritt          (Schrittleiste, erledigt / aktuell / offen)
 *   Nächster Schritt: was jetzt zu tun ist, und von wem.
 *   Wartet auf Freigabe durch eine zweite Person (nicht …).   (nur bei Vier Augen, I8/I63)
 *
 * Die Seite rechnet den Stand aus ihren eigenen Daten (Status, Ereignisse); der Baukasten zeichnet
 * ihn nur. Er entscheidet nichts und speichert nichts: Regeln stehen weiter in den Diensten und
 * in der Datenbank.
 */
final readonly class Ablaufstand
{
    /**
     * @param  list<Schritt>  $schritte
     * @param  string|null  $naechster  Was jetzt zu tun ist, in einem Satz mit Namen (wie Abnahmeschritt)
     * @param  string|null  $wartet  Hinweis auf die zweite Person; macht den Kasten gelb
     * @param  string|null  $ende  Der Vorgang ist ohne die restlichen Schritte beendet (verworfen, abgelehnt)
     * @param  string|null  $hinweis  Eine Zeile darunter (Ablehnungsgrund, Frist)
     */
    public function __construct(
        public array $schritte,
        public ?string $naechster = null,
        public ?string $wartet = null,
        public ?string $ende = null,
        public ?string $hinweis = null,
    ) {}

    /**
     * Die übliche lineare Kette: alles vor $aktuell ist erledigt, $aktuell ist der laufende Schritt,
     * alles danach offen. $aktuell jenseits des letzten Schritts heißt: alles erledigt. Mit $ende
     * entfallen die Schritte ab $aktuell.
     *
     * @param  list<string>  $bezeichnungen
     * @param  int  $aktuell  Index ab 0
     * @param  array<int, array{zusatz?: ?string, ton?: ?string, url?: ?string}>  $extras  je Index
     */
    public static function linear(array $bezeichnungen, int $aktuell, ?string $naechster = null, ?string $wartet = null,
        ?string $ende = null, ?string $hinweis = null, array $extras = []): self
    {
        $schritte = [];
        foreach ($bezeichnungen as $i => $bezeichnung) {
            $zustand = match (true) {
                $i < $aktuell => Schrittzustand::Erledigt,
                $ende !== null => Schrittzustand::Entfaellt,
                $i === $aktuell => Schrittzustand::Aktuell,
                default => Schrittzustand::Offen,
            };
            $e = $extras[$i] ?? [];
            $schritte[] = new Schritt($bezeichnung, $zustand, $e['zusatz'] ?? null, $e['ton'] ?? null, $e['url'] ?? null);
        }

        return new self($schritte, $naechster, $wartet, $ende, $hinweis);
    }

    /**
     * Der Satz für Vier Augen (I8, I63), überall gleich. Ohne Namen, wenn der Auslöser nicht bekannt ist.
     */
    public static function wartetAufZweitePerson(?string $ausloeser = null, bool $ichBinAusloeser = false): string
    {
        return 'Wartet auf Freigabe durch eine zweite Person'
            .($ichBinAusloeser ? ' (nicht durch dich, du hast ihn ausgelöst).' : ($ausloeser === null ? '.' : ' (nicht '.$ausloeser.').'));
    }

    /** Der laufende Schritt, für Tests und Kurzanzeigen. */
    public function aktuell(): ?Schritt
    {
        return array_find($this->schritte, fn (mixed $s): bool => $s->zustand === Schrittzustand::Aktuell);
    }

    /** Für Blade-Seiten: <x-ablauf …> gibt es nicht, die Seite bindet diese Ansicht ein. */
    public function ansicht(bool $kompakt = false): View
    {
        return view('filament.teile.ablauf', ['stand' => $this, 'kompakt' => $kompakt]);
    }

    /** Für Filament-Schemata (Seiten mit content()). */
    public function komponente(): Html
    {
        return Html::make(fn (): View => $this->ansicht());
    }

    /** Nur die Leiste, klein, etwa in einer Tabellenspalte. */
    public function kurz(): HtmlString
    {
        return new HtmlString($this->ansicht(kompakt: true)->render());
    }
}
