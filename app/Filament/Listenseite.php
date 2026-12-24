<?php

declare(strict_types=1);

namespace App\Filament;

use App\Filament\Concerns\MeldetRegelverstoesse;
use App\Filament\Spaltenfilter\MitSpaltenfiltern;
use App\Filament\Spaltenfilter\Spaltenfiltern;
use App\Filament\Tabelle\SuchtMitSuchsprache;
use App\Support\Gueltigkeit\AnkerMitZustand;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Concerns\InteractsWithTable;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/**
 * Rahmen jeder Listenseite: eine Tabelle mit Spaltenfiltern, verständliche Meldungen bei
 * Regelverstößen und Zugang über Rechte. Vorher stand dieses Gerüst in rund 90 Seiten einzeln
 * (Analyse Entschlackung 27.11.2026); jetzt ändert man es an einer Stelle, wie die Spalten in
 * der Tabellen-Fabrik (App\Filament\Tabelle\Spalte).
 *
 * Eine Seite setzt $rechte; wer eines davon hat, sieht sie. Braucht eine Seite eine andere Regel
 * (z. B. zwei Rechte zugleich), überschreibt sie canAccess(). Braucht sie mehr als die Tabelle,
 * überschreibt sie content().
 */
abstract class Listenseite extends Page implements MitSpaltenfiltern
{
    use InteractsWithTable;
    use MeldetRegelverstoesse;
    use Spaltenfiltern;
    use SuchtMitSuchsprache {
        SuchtMitSuchsprache::applyGlobalSearchToTableQuery insteadof InteractsWithTable;
        InteractsWithTable::applyGlobalSearchToTableQuery as filamentSuche;
    }

    /** @var list<Recht> Eines davon genügt für den Zugang */
    protected static array $rechte = [];

    /**
     * Filter stehen in der Adresse (?tableFilters[…]=…), in jeder Liste: So führen Links aus Berichten und von der
     * Startseite auf eine gefilterte Liste ({@see Listenverweis}, 6.12.2026), und eine gefilterte Liste lässt sich
     * als Lesezeichen merken.
     *
     * @var array<string, mixed>|null
     */
    #[Url]
    public ?array $tableFilters = null;

    public static function canAccess(): bool
    {
        if (static::$rechte === []) {
            return parent::canAccess();
        }

        return array_any(static::$rechte, fn (Recht $recht): bool => Gate::allows($recht->value));
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    /**
     * „Beenden …“ für einen Eintrag mit Gültigkeitszeit, überall gleich: Man tippt den letzten Tag MIT
     * Gültigkeit (20.11.2026, Gueltigkeitsfelder::letzterTag), dazu den Anlass. $beenden bekommt
     * den Datensatz, den ersten Tag ohne Gültigkeit (halboffen, E-01), den Anlass und alle Formulardaten
     * (für $zusatz, z. B. den Grund beim Ende eines Amts).
     *
     * @param  \Closure(mixed, string, ?string, array<string, mixed>): mixed  $beenden
     * @param  list<Component>  $zusatz  Felder zwischen Datum und Anlass
     */
    protected function beendenAktion(
        \Closure $beenden,
        string|\Closure|null $beschreibung = null,
        ?Textarea $anlass = null,
        string $erfolg = 'Gespeichert',
        string $name = 'beenden',
        array $zusatz = [],
        string $label = 'Beenden …',
        string $datum = 'Gültig bis einschließlich',
    ): Action {
        return Action::make($name)->label($label)->icon('heroicon-o-stop')->link()->color('danger')
            ->modalDescription($beschreibung)
            ->schema([Gueltigkeitsfelder::letzterTag($datum), ...$zusatz, $anlass ?? Gueltigkeitsfelder::anlass(beenden: true)])
            ->vorbelegen(['ab' => now()->toDateString()])
            ->modalSubmitActionLabel(rtrim($label, ' …'))
            ->action(fn (array $data, mixed $record) => $this->speichern(
                fn () => $beenden($record, (string) $data['ab'], filled($data['kommentar'] ?? null) ? (string) $data['kommentar'] : null, $data), $erfolg,
            ));
    }

    /**
     * „Ändern ab …“ für einen Eintrag mit Gültigkeitszeit, das Gegenstück zu beendenAktion(): die Felder des
     * Eintrags (mit „Gilt ab“, vorbelegt mit heute), die Frage nach schon erfassten späteren Einträgen
     * (Fachkonzept 5.3) und der Anlass, der bei weiter Rückwirkung Pflicht wird (3.8). Vorher baute jede
     * Katalogliste diesen Dialog selbst (Analyse Dialoge 1.12.2026).
     *
     * @param  list<Component>|\Closure(mixed): list<Component>  $felder  mit Gueltigkeitsfelder::ab()
     * @param  \Closure(mixed, string, array<string, mixed>, ?Folgezustaende, ?string): mixed  $aendern  Datensatz, ab, Formulardaten, Folge, Anlass
     * @param  (\Closure(mixed): array<string, mixed>)|null  $werte  Vorbelegung aus dem Datensatz; ohne: der Datensatz selbst. Ein „ab“ darin gewinnt.
     * @param  (\Closure(callable): mixed)|null  $speichern  statt speichern(), z. B. mit Warnungen
     * @param  (\Closure(\stdClass): string)|null  $folgeText  wie ein späterer Zustand in der Folgefrage heißt (sonst die Bezeichnung)
     */
    protected function aendernAbAktion(
        AnkerMitZustand $dienst,
        array|\Closure $felder,
        \Closure $aendern,
        ?\Closure $werte = null,
        string|\Closure|null $beschreibung = null,
        ?Textarea $anlass = null,
        string $label = 'Ändern ab …',
        string $name = 'aendern',
        ?\Closure $speichern = null,
        ?\Closure $folgeText = null,
    ): Action {
        $werte ??= fn (mixed $record): array => is_array($record) ? $record : $record->toArray();
        $speichern ??= fn (callable $schritt) => $this->speichern($schritt);

        return Action::make($name)->label($label)->icon('heroicon-o-pencil')->link()
            ->modalDescription($beschreibung)
            ->schema(fn (mixed $record): array => [
                ...($felder instanceof \Closure ? $felder($record) : $felder),
                Gueltigkeitsfelder::folgeImVerlauf($dienst, self::eintragId($record), $folgeText),
                $anlass ?? Gueltigkeitsfelder::anlass(),
            ])
            ->vorbelegen(fn (mixed $record): array => ['ab' => now()->toDateString(), ...$werte($record)])
            ->action(fn (array $data, mixed $record) => $speichern(fn () => $aendern(
                $record, (string) $data['ab'], $data, Gueltigkeitsfelder::folgeAus($data),
                filled($data['kommentar'] ?? null) ? (string) $data['kommentar'] : null,
            )));
    }

    /** Schlüssel eines Tabelleneintrags, ob Feld-Array (records()) oder Eloquent-Modell */
    protected static function eintragId(mixed $record): int
    {
        return (int) (is_array($record) ? $record['id'] : $record->getKey());
    }
}
