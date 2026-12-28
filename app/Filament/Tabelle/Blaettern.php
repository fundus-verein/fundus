<?php

declare(strict_types=1);

namespace App\Filament\Tabelle;

use App\Filament\Tastatur;
use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Model;

/**
 * Blättern im Fenster einer Tabellenzeile (26.11.2026, Fachkonzept 19.2): Unten im Fenster stehen
 * ‹ und ›, die Tasten ← und → klicken sie. „Nächster“ heißt nächste Zeile der Liste, mit ihren Filtern und
 * ihrer Sortierung, auch über die Seitengrenze hinweg. Die Liste dahinter blättert mit, damit nach dem
 * Schließen die zuletzt gezeigte Zeile zu sehen ist.
 *
 * Nur für Fenster, die etwas zeigen (Ansehen). Fenster mit Formular bekommen es nicht: Blättern würde
 * ungespeicherte Eingaben verwerfen.
 *
 * Gebrauch auf einer Seite mit Spaltenfiltern:
 *   $this->mitBlaettern(Action::make('ansehen')->modalContent(...))
 * Weitere Knöpfe im Fenster (z. B. „Freigeben“ im Ausgang) kommen als Closure dazu und stehen vor ‹ ›. Sie lesen
 * ihre Zeile mit geoeffneteZeile(), nicht über $record (siehe blaetternZiel).
 */
trait Blaettern
{
    /** @var list<array{0: string, 1: Model|array<string, mixed>}>|null Zeilen der Liste, einmal je Anfrage (private: nicht im Livewire-Zustand) */
    private ?array $blaetternZeilen = null;

    /**
     * Fenster einer Zeile mit ‹ › unten; die Taste Enter auf einer markierten Zeile öffnet es
     *
     * @param  (\Closure(Model|array<string, mixed>|null): list<Action>)|null  $weitere  Knöpfe vor ‹ ›; bekommt die Zeile als Rückfall, solange das Fenster nicht offen ist (geoeffneteZeile)
     */
    protected function mitBlaettern(Action $fenster, ?\Closure $weitere = null): Action
    {
        $name = $fenster->getName() ?? 'ansehen';

        return Tastatur::markieren($fenster, 'oeffnen')
            // Sonst bekäme „‹“ den Fokus und zeigte beim Öffnen seinen Tooltip
            ->modalAutofocus(false)
            ->extraModalFooterActions(fn (Model|array|null $record): array => [...($weitere === null ? [] : $weitere($record)),
                $this->blaetternAktion($name, -1), $this->blaetternAktion($name, 1)]);
    }

    /**
     * Die Zeile, die das Fenster $fenster gerade zeigt, aus der Liste gelesen (mit Filtern und Sortierung).
     * Für Knöpfe im Fenster: $record wäre nach dem Blättern womöglich noch die vorige Zeile. Ist kein Fenster offen
     * (Prüfung eines Knopfs vorab), gilt $sonst.
     *
     * @param  Model|array<string, mixed>|null  $sonst
     * @return Model|array<string, mixed>|null
     */
    protected function geoeffneteZeile(string $fenster, Model|array|null $sonst = null): Model|array|null
    {
        $eigener = $this->blaetternGeoeffnet($fenster);
        if ($eigener === null) {
            return $sonst;
        }
        foreach ($this->blaetternZeilen ??= $this->alleZeilen() as [$schluessel, $zeile]) {
            if ($schluessel === $eigener) {
                return $zeile;
            }
        }

        return null;
    }

    /** Schlüssel der nächsten bzw. vorigen Zeile, für die es das Fenster gibt (für „… und nächste“) */
    protected function blaetternNachbar(string $fenster, int $richtung): ?string
    {
        return $this->blaetternZiel($fenster, $richtung)[0] ?? null;
    }

    /**
     * Das Fenster für die Zeile $schluessel zeigen, die Liste blättert mit. Liest die Zeilen neu: Nach „Freigeben und
     * nächste“ fehlt die eben erledigte Zeile, und die Stellen haben sich verschoben.
     */
    protected function blaetternOeffnen(string $fenster, string $schluessel): void
    {
        $this->blaetternZeilen = null;
        foreach ($this->blaetternZeilen = $this->alleZeilen() as $i => [$k]) {
            if ($k === $schluessel) {
                $this->blaetternZurSeite($i);
                break;
            }
        }
        $this->blaetternTabelleNeu();
        $this->replaceMountedAction($fenster, context: ['table' => true, 'recordKey' => $schluessel]);
    }

    /** ‹ bzw. ›: öffnet dasselbe Fenster für die vorige bzw. nächste Zeile */
    protected function blaetternAktion(string $fenster, int $richtung): Action
    {
        $text = $richtung < 0 ? 'Voriger Eintrag (Taste ←)' : 'Nächster Eintrag (Taste →)';

        return Tastatur::markieren(Action::make($richtung < 0 ? 'vorige' : 'naechste'), $richtung < 0 ? 'vorige' : 'naechste')
            ->label($text)->tooltip($text)->iconButton()->color('gray')
            ->icon($richtung < 0 ? 'heroicon-o-chevron-left' : 'heroicon-o-chevron-right')
            ->disabled(fn (Model|array|null $record): bool => $this->blaetternZiel($fenster, $richtung, $record) === null)
            ->action(function (Model|array|null $record) use ($fenster, $richtung): void {
                $ziel = $this->blaetternZiel($fenster, $richtung, $record);
                if ($ziel === null) {
                    return;
                }
                $this->blaetternZurSeite($ziel[1]);
                $this->blaetternTabelleNeu();
                $this->replaceMountedAction($fenster, context: ['table' => true, 'recordKey' => $ziel[0]]);
            });
    }

    /**
     * Nachbarzeile in der Liste. Zeilen, für die es das Fenster nicht gibt (unsichtbar), überspringt es.
     *
     * Die eigene Zeile kommt aus dem geöffneten Fenster (mountedActions), nicht aus $record: Filament merkt sich
     * die Knöpfe unten im Fenster samt Datensatz und zeichnete nach dem Blättern sonst den alten Stand. $record nur,
     * wenn kein Fenster offen ist (Prüfung eines Knopfs ohne geöffnetes Fenster).
     *
     * @param  Model|array<string, mixed>|null  $record
     * @return array{0: string, 1: int}|null Schlüssel und Stelle der Nachbarzeile
     */
    private function blaetternZiel(string $fenster, int $richtung, Model|array|null $record = null): ?array
    {
        $eigener = $this->blaetternGeoeffnet($fenster) ?? ($record === null ? null : $this->getTableRecordKey($record));
        if ($eigener === null) {
            return null;
        }
        $zeilen = $this->blaetternZeilen ??= $this->alleZeilen();
        $stelle = null;
        foreach ($zeilen as $i => [$schluessel]) {
            if ($schluessel === $eigener) {
                $stelle = $i;
                break;
            }
        }
        if ($stelle === null) {
            return null;
        }
        $aktion = $this->getTable()->getAction($fenster);
        for ($i = $stelle + $richtung; isset($zeilen[$i]); $i += $richtung) {
            if ($aktion === null || (clone $aktion)->record($zeilen[$i][1])->isVisible()) {
                return [$zeilen[$i][0], $i];
            }
        }

        return null;
    }

    /** Schlüssel der Zeile, die das geöffnete Fenster $fenster zeigt, oder null */
    private function blaetternGeoeffnet(string $fenster): ?string
    {
        $eigener = null;
        foreach ($this->mountedActions ?? [] as $geoeffnet) {
            if (($geoeffnet['name'] ?? null) === $fenster && isset($geoeffnet['context']['recordKey'])) {
                $eigener = (string) $geoeffnet['context']['recordKey'];
            }
        }

        return $eigener;
    }

    /**
     * Filament baut die Knöpfe unten im Fenster einmal je Anfrage und hängt ihnen den Datensatz von damals an
     * (CanOpenModal::getModalFooterActions, prepareModalAction). Beim Blättern bleibt es dieselbe Anfrage und dasselbe
     * Fenster: „Herunterladen“ oder „Freigeben“ meinten sonst noch die vorige Zeile. Darum vor dem Wechsel die Tabelle
     * samt ihren Knöpfen neu bauen, wie Filament es zu Beginn jeder Anfrage tut (InteractsWithTable::bootedInteractsWithTable).
     */
    private function blaetternTabelleNeu(): void
    {
        $this->table = $this->table($this->makeTable());
    }

    /** Die Liste auf die Seite mit der Zeile stellen; records()-Tabellen finden ihre Zeile nur auf der aktuellen Seite */
    private function blaetternZurSeite(int $stelle): void
    {
        $proSeite = $this->getTableRecordsPerPage();
        if ($this->getTable()->isPaginated() && is_numeric($proSeite) && (int) $proSeite > 0) {
            $seite = intdiv($stelle, (int) $proSeite) + 1;
            if ($seite !== (int) $this->getTablePage()) {
                $this->setPage($seite);
            }
        }
        $this->flushCachedTableRecords();
    }
}
