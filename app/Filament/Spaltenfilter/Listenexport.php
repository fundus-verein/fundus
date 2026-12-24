<?php

declare(strict_types=1);

namespace App\Filament\Spaltenfilter;

use App\Berichte\Bericht;
use App\Berichte\Berichtsausgabe;
use App\Berichte\Tabelle;
use App\Listen\Exportvorlagen;
use App\Protokoll\Zugriffe;
use App\Support\Anzeige;
use App\Support\Csv;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\Column;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * „Exportieren …“ an jeder Liste (Fachkonzept 18.3): XLSX, ODS, CSV, PDF mit Spaltenauswahl und Exportvorlagen. Exportiert
 * wird, was die Person auf dem Bildschirm sieht: dieselben Spalten, Filter und dieselbe Sortierung, alle Seiten.
 * Bankdaten (IBAN) sind ausgeschlossen. Jeder Export steht im Zugriffsprotokoll.
 */
trait Listenexport
{
    protected function exportAktion(): Action
    {
        return Action::make('listeExportieren')->label('Exportieren …')->icon('heroicon-o-arrow-down-tray')->color('gray')->link()
            ->modalHeading('Liste exportieren')
            ->modalDescription(fn (): string => count($this->exportDatensaetze()).' Zeilen, wie gerade gefiltert und sortiert. Der Export wird protokolliert.')
            ->schema(fn (): array => [
                Select::make('vorlage')->label('Exportvorlage')->placeholder('keine')->live()
                    ->options(fn (): array => app(Exportvorlagen::class)->auswahl((int) auth()->id(), static::class))
                    ->afterStateUpdated(function (mixed $state, Set $set): void {
                        $spalten = $state === null ? null : app(Exportvorlagen::class)->spalten((int) auth()->id(), (int) $state);
                        if ($spalten !== null) {
                            $set('spalten', array_values(array_intersect($spalten, array_keys($this->exportSpalten()))));
                        }
                    }),
                Select::make('format')->label('Format')->required()->default('xlsx')
                    ->options(['xlsx' => 'Excel (XLSX)', 'ods' => 'OpenDocument (ODS)', 'csv' => 'CSV (Semikolon, Excel-kompatibel)', 'pdf' => 'PDF']),
                CheckboxList::make('spalten')->label('Spalten')->required()->columns(2)->options($this->exportSpalten())->default(array_values(array_diff(array_keys($this->exportSpalten()), array_keys($this->exportZusatz())))),
                TextInput::make('zweck')->label('Zweck')->maxLength(200)->required(fn (): bool => $this->exportZweckNoetig())
                    ->erlaeuterung('Pflicht ab der eingestellten Zahl von Zeilen. Steht im Zugriffsprotokoll.'),
                TextInput::make('empfaenger')->label('Geht an (optional)')->maxLength(200)->erlaeuterung('Für die Mitteilung an Empfänger (Art. 19 DSGVO).'),
                TextInput::make('speichern')->label('Als Vorlage speichern (optional)')->maxLength(80)->placeholder('z. B. Telefonliste Helfer'),
            ])
            ->action(fn (array $data): ?StreamedResponse => $this->listeHerunterladen($data));
    }

    /** @return array<string, string> Spalte => Überschrift; nur sichtbare, ohne Bankdaten */
    private function exportSpalten(): array
    {
        $spalten = [];
        foreach ($this->getTable()->getColumns() as $name => $spalte) {
            if ($spalte->isHidden() || str_contains(mb_strtolower((string) $name), 'iban')) {
                continue;
            }
            $label = $spalte->getLabel();
            $spalten[(string) $name] = trim(strip_tags($label instanceof Htmlable ? $label->toHtml() : (string) $label)) ?: (string) $name;
        }

        return $spalten + $this->exportZusatz();
    }

    /** @return array<array-key, Model|array<string, mixed>> */
    private function exportDatensaetze(): array
    {
        $zeilen = $this->getTable()->hasQuery()
            ? ($this->getFilteredSortedTableQuery()?->get()->all() ?? [])
            : $this->zeilenSortieren($this->zeilenAuswaehlen($this->rohzeilen()))->all();

        return array_filter($zeilen, fn (mixed $z): bool => $z instanceof Model || is_array($z));
    }

    /**
     * Weitere Spalten, die nicht in der Tabelle stehen (z. B. freie Merkmale); Seiten überschreiben das.
     *
     * @return array<string, string>
     */
    protected function exportZusatz(): array
    {
        return [];
    }

    /**
     * @param  list<Model|array<string, mixed>>  $datensaetze
     * @return list<string>
     */
    protected function exportZusatzwerte(string $name, array $datensaetze): array
    {
        return array_fill(0, count($datensaetze), '');
    }

    /**
     * Vor dem Lesen der Zeilen für den Export: Seiten, die Spalten nur bei Bedarf abfragen (Stammdatenfelder), holen hier
     * die gewählten dazu, auch ausgeblendete.
     *
     * @param  list<string>  $spalten
     */
    protected function exportVorbereiten(array $spalten): void {}

    private function exportZweckNoetig(): bool
    {
        return count($this->exportDatensaetze()) > (int) app(Vereinsparameter::class)->wert('export.zweck_ab_personen', now()->toDateString());
    }

    /** @param  array<string, mixed>  $data */
    private function listeHerunterladen(array $data): ?StreamedResponse
    {
        $angeboten = $this->exportSpalten();
        // Reihenfolge wie auf dem Bildschirm; die Auswahl kommt aus dem Browser, darum nur angebotene Spalten
        $namen = array_values(array_filter(array_keys($angeboten), fn (string $n): bool => in_array($n, (array) $data['spalten'], true)));
        if ($namen === []) {
            Notification::make()->danger()->title('Bitte mindestens eine Spalte wählen')->send();

            return null;
        }
        if ($this->exportZweckNoetig() && blank($data['zweck'] ?? null)) {
            Notification::make()->danger()->title('Bitte den Zweck angeben')->send();

            return null;
        }
        if (filled($data['speichern'] ?? null)) {
            app(Exportvorlagen::class)->speichern((int) auth()->id(), static::class, (string) $data['speichern'], $namen);
        }
        $this->exportVorbereiten($namen);
        $datensaetze = $this->exportDatensaetze();
        $arten = [];
        $zeilen = [];
        foreach ($namen as $i => $name) {
            $spalte = $this->getTable()->getColumn($name);
            if ($spalte === null && array_key_exists($name, $this->exportZusatz())) {
                $arten[$i] = Tabelle::TEXT;
                foreach ($this->exportZusatzwerte($name, array_values($datensaetze)) as $z => $wert) {
                    $zeilen[$z][$i] = $wert;
                }

                continue;
            }
            if ($spalte === null) {
                continue;
            }
            [$arten[$i], $werte] = $this->exportWerte($spalte, $datensaetze);
            foreach ($werte as $z => $wert) {
                $zeilen[$z][$i] = $wert;
            }
        }
        $titel = trim(strip_tags((string) ($this->getTitle() instanceof Htmlable ? $this->getTitle()->toHtml() : $this->getTitle())));
        $heute = now()->toDateString();
        $bericht = new Bericht('liste-'.(string) preg_replace('/[^a-z0-9]+/', '-', mb_strtolower(class_basename(static::class))), $titel, Anzeige::datum($heute), [
            new Tabelle($titel, array_map(fn (string $n, int $i): array => [$angeboten[$n], $arten[$i] ?? Tabelle::TEXT], $namen, array_keys($namen)), array_values($zeilen)),
        ], [$this->exportAuswahl(count($datensaetze))], liste: true);
        $format = (string) $data['format'];
        try {
            $inhalt = match ($format) {
                'pdf' => app(Berichtsausgabe::class)->pdf($bericht, $heute),
                'csv' => $this->exportCsv($bericht),
                default => app(Berichtsausgabe::class)->tabelle($bericht, $format, $heute),
            };
        } catch (\DomainException|\RuntimeException|\InvalidArgumentException $e) {
            Notification::make()->danger()->title('Der Export ließ sich nicht erzeugen')->body($e->getMessage())->send();

            return null;
        }
        Zugriffe::export((int) auth()->id(), 'Liste „'.$titel.'“ ('.$format.')', null, count($datensaetze), $data['zweck'] ?? null, $data['empfaenger'] ?? null);

        return response()->streamDownload(function () use ($inhalt): void {
            echo $inhalt;
        }, $bericht->dateiname().'.'.$format);
    }

    /**
     * Werte einer Spalte: Beträge bleiben Zahlen, alles andere ist der angezeigte Text.
     *
     * @param  array<array-key, Model|array<string, mixed>>  $datensaetze
     * @return array{0: string, 1: list<string|int|float|null>}
     */
    private function exportWerte(Column $spalte, array $datensaetze): array
    {
        $texte = [];
        $zahlen = [];
        $betrag = true;
        foreach ($datensaetze as $satz) {
            $zustand = $spalte->record($satz)->getState();
            $text = $zustand instanceof CarbonInterface && ! $spalte->isSortable() ? $zustand->format('d.m.Y') : Spaltenauswahl::anzeige($spalte, $zustand);
            $texte[] = $text;
            $zahlen[] = is_numeric($zustand) ? (float) $zustand : null;
            $betrag = $betrag && ($text === '' || (str_ends_with($text, '€') && is_numeric($zustand)));
        }
        if ($betrag && array_filter($texte, fn (string $t): bool => $t !== '') !== []) {
            return [Tabelle::EURO, $zahlen];
        }

        return [Tabelle::TEXT, $texte];
    }

    /** Auswahl in Klartext (6.4, 18.3) */
    private function exportAuswahl(int $treffer): string
    {
        $teile = [];
        if (filled($this->getTableSearch())) {
            $teile[] = 'Suche „'.$this->getTableSearch().'“';
        }
        foreach (array_keys($this->gueltigeAuswahl()) as $name) {
            $teile[] = 'gefiltert nach '.($this->exportSpalten()[$name] ?? $name);
        }
        foreach ($this->getTable()->getFilterIndicators() as $hinweis) {
            $label = $hinweis->getLabel();
            $teile[] = strip_tags($label instanceof Htmlable ? $label->toHtml() : (string) $label);
        }
        if ($this->getTableSortColumn() !== null) {
            $teile[] = 'sortiert nach '.($this->exportSpalten()[$this->getTableSortColumn()] ?? $this->getTableSortColumn());
        }
        $seite = property_exists($this, 'stichtag') && filled($this->stichtag) ? 'Stichtag '.Anzeige::datum($this->stichtag).', ' : '';

        return $seite.'erzeugt am '.now()->format('d.m.Y H:i').' von '.(auth()->user()->name ?? 'unbekannt').'. Auswahl: '
            .($teile === [] ? 'alle' : implode('; ', $teile)).' ('.$treffer.' Treffer).';
    }

    private function exportCsv(Bericht $bericht): string
    {
        $h = fopen('php://temp', 'r+') ?: throw new \RuntimeException('Kein Zwischenspeicher.');
        $tabelle = $bericht->tabellen[0];
        fputcsv($h, array_column($tabelle->spalten, 0), ';', '"', '');
        foreach ($tabelle->zeilen as $zeile) {
            fputcsv($h, array_map(function (string|int|float|null $w): string {
                if (is_float($w)) {
                    return number_format($w, 2, ',', '');
                }

                return is_string($w) ? Csv::feld($w) : (string) $w;
            }, $zeile), ';', '"', '');
        }
        rewind($h);

        return "\xEF\xBB\xBF".stream_get_contents($h);
    }
}
