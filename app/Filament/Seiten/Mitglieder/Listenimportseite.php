<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Bereiche\Mitglieder;
use App\Filament\Dialogbreite;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Gruppen\Gruppen;
use App\Import\Listenimport;
use App\Merkmale\Merkmale;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Listen-Import (Fachkonzept 6.4, 18.3): eine Helfer- oder Spenderliste einlesen, Spalten zuordnen, prüfen, dann
 * importieren. Drei Schritte als Knöpfe oben; die Tabelle zeigt das Prüfprotokoll der letzten Prüfung bzw. des
 * Imports. Die Arbeit macht {@see Listenimport}.
 */
final class Listenimportseite extends Listenseite
{
    protected static ?string $cluster = Mitglieder::class;

    /** Kein eigener Reiter; erreichbar über „Liste importieren“ in der Partnerliste, wie die Dublettenprüfung */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Listen-Import';

    protected static ?string $slug = 'listen-import';

    protected static array $rechte = [Recht::MitgliedAendern];

    /** @var array{kopf: list<string>, zeilen: list<array{zeile: int, zellen: list<?string>}>}|null */
    public ?array $tabelle = null;

    public ?string $dateiname = null;

    /** @var array<string, mixed> Zuordnung und Auftrag der letzten Prüfung */
    public array $auftrag = [];

    /** @var list<array<string, mixed>> Prüfprotokoll */
    public array $ergebnis = [];

    public bool $importiert = false;

    public const array STATUS = ['gefunden' => 'gefunden', 'neu' => 'neu anlegen', 'unklar' => 'unklar', 'fehler' => 'Fehler', 'doppelt' => 'doppelt'];

    public function getSubheading(): string
    {
        if ($this->tabelle === null) {
            return 'Eine Liste (CSV, Excel, OpenDocument) Personen in Fundus zuordnen und sie in eine Gruppe aufnehmen, ein Merkmal setzen oder neu anlegen. Erst „Datei lesen“, dann „Zuordnen und prüfen“, dann „Importieren“.';
        }
        $zaehler = array_count_values(array_column($this->ergebnis, 'status'));

        return $this->dateiname.': '.count($this->tabelle['zeilen']).' Zeilen'.($this->ergebnis === [] ? '. Jetzt „Zuordnen und prüfen“.'
            : ' · '.implode(' · ', array_map(fn (int|string $s, int $n): string => $n.' '.(self::STATUS[$s] ?? $s), array_keys($zaehler), $zaehler))
                .($this->importiert ? ' · importiert' : ''));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('lesen')->label('Datei lesen …')->icon('heroicon-o-arrow-up-tray')->recht(Recht::MitgliedAendern)
                ->schema([FileUpload::make('datei')->label('Liste')->required()->storeFiles(false)->maxSize(10240)
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.oasis.opendocument.spreadsheet', 'application/vnd.ms-excel'])
                    ->erlaeuterung('Erste Zeile mit Überschriften, z. B. Vorname, Nachname, E-Mail. Höchstens '.Listenimport::HOECHSTENS_ZEILEN.' Zeilen.')])
                ->action(function (array $data): void {
                    $datei = collect(is_array($data['datei']) ? $data['datei'] : [$data['datei']])->first(fn (mixed $d): bool => $d instanceof TemporaryUploadedFile);
                    if (! $datei instanceof TemporaryUploadedFile) {
                        return;
                    }
                    $this->regelnBeachten(function () use ($datei): void {
                        // Endung mitgeben, der Leser unterscheidet CSV und Tabellendatei daran
                        $pfad = $datei->getRealPath().'.'.strtolower($datei->getClientOriginalExtension());
                        copy($datei->getRealPath(), $pfad);
                        try {
                            $this->tabelle = app(Listenimport::class)->lesen($pfad);
                        } finally {
                            @unlink($pfad);
                        }
                        $this->dateiname = $datei->getClientOriginalName();
                        $this->auftrag = ['zuordnung' => app(Listenimport::class)->zuordnungVorschlagen($this->tabelle['kopf'])];
                        $this->ergebnis = [];
                        $this->importiert = false;
                        $this->flushCachedTableRecords();
                    });
                }),
            Action::make('pruefen')->label('Zuordnen und prüfen …')->icon('heroicon-o-magnifying-glass')->recht(Recht::MitgliedAendern)
                ->disabled(fn (): bool => $this->tabelle === null || $this->importiert)
                ->modalWidth(Dialogbreite::NORMAL)
                ->schema(fn (): array => $this->pruefformular())
                ->vorbelegen(fn (): array => [...$this->auftrag['zuordnung'] ?? [], 'ab' => $this->auftrag['ab'] ?? now()->toDateString(),
                    'gruppe_id' => $this->auftrag['gruppe_id'] ?? null, 'merkmal_id' => $this->auftrag['merkmal_id'] ?? null,
                    'merkmal_wert' => $this->auftrag['merkmal_wert'] ?? null, 'neue_anlegen' => $this->auftrag['neue_anlegen'] ?? false])
                ->modalSubmitActionLabel('Prüfen')
                ->action(function (array $data): void {
                    $zuordnung = array_map(fn (mixed $i): ?int => $i === null || $i === '' ? null : (int) $i, array_intersect_key($data, Listenimport::FELDER));
                    $auftrag = ['gruppe_id' => filled($data['gruppe_id'] ?? null) ? (int) $data['gruppe_id'] : null,
                        'merkmal_id' => filled($data['merkmal_id'] ?? null) ? (int) $data['merkmal_id'] : null,
                        'merkmal_wert' => filled($data['merkmal_wert'] ?? null) ? (string) $data['merkmal_wert'] : null,
                        'neue_anlegen' => (bool) ($data['neue_anlegen'] ?? false)];
                    $ab = substr((string) $data['ab'], 0, 10);
                    $this->regelnBeachten(function () use ($zuordnung, $auftrag, $ab): void {
                        $this->ergebnis = app(Listenimport::class)->pruefen($this->gelesen(), $zuordnung, $auftrag, $ab);
                        $this->auftrag = ['zuordnung' => $zuordnung, 'ab' => $ab, ...$auftrag];
                        $this->flushCachedTableRecords();
                    });
                }),
            Action::make('importieren')->label('Importieren …')->icon('heroicon-o-check')->recht(Recht::MitgliedAendern)
                ->disabled(fn (): bool => $this->ergebnis === [] || $this->importiert)
                ->modalDescription(fn (): string => 'Übernommen werden die Zeilen „gefunden“ und „neu anlegen“, ab '.date('d.m.Y', (int) strtotime((string) ($this->auftrag['ab'] ?? 'today')))
                    .'. Unklare und fehlerhafte Zeilen bleiben liegen. Alles steht als ein Import im Änderungsprotokoll.')
                ->schema([TextInput::make('kommentar')->label('Woher stammt die Liste?')->required()->maxLength(200)->placeholder('z. B. Helferliste Sommerfest 2027')])
                ->action(function (array $data): void {
                    $this->regelnBeachten(function () use ($data): void {
                        $auftrag = array_intersect_key($this->auftrag, array_flip(['gruppe_id', 'merkmal_id', 'merkmal_wert', 'neue_anlegen']));
                        $e = app(Listenimport::class)->ausfuehren($this->gelesen(), (array) ($this->auftrag['zuordnung'] ?? []), $auftrag,
                            (string) $this->auftrag['ab'], (string) $this->dateiname, (string) $data['kommentar']);
                        $this->ergebnis = $e['zeilen'];
                        $this->importiert = true;
                        $this->flushCachedTableRecords();
                        Notification::make()->success()->title('Liste importiert')
                            ->body(implode(' · ', array_filter([$e['angelegt'] > 0 ? $e['angelegt'].' neu angelegt' : null, ($auftrag['gruppe_id'] ?? null) !== null ? $e['gruppe'].' in die Gruppe aufgenommen' : null,
                                ($auftrag['merkmal_id'] ?? null) !== null ? $e['merkmal'].' Merkmale gesetzt' : null, $e['liegen'] > 0 ? $e['liegen'].' Zeilen liegen geblieben' : null])))->send();
                    });
                }),
        ];
    }

    /** @return array{kopf: list<string>, zeilen: list<array{zeile: int, zellen: list<?string>}>} */
    private function gelesen(): array
    {
        return $this->tabelle ?? throw new \DomainException('Bitte zuerst eine Datei lesen.');
    }

    /** @return list<Component|Field> */
    private function pruefformular(): array
    {
        $spalten = $this->tabelle === null ? [] : array_map(fn (string $k, int $i): string => $k !== '' ? $k : 'Spalte '.($i + 1), $this->tabelle['kopf'], array_keys($this->tabelle['kopf']));
        $heute = now()->toDateString();

        return [
            Grid::make(5)->schema(array_map(fn (string $feld, string $label): Select => Select::make($feld)->label($label)->options($spalten)->placeholder('—'),
                array_keys(Listenimport::FELDER), Listenimport::FELDER))->columnSpanFull(),
            Grid::make(3)->columnSpanFull()->schema([
                Select::make('gruppe_id')->label('In Gruppe aufnehmen')->options(fn (): array => app(Gruppen::class)->auswahl($heute, true))->searchable()->placeholder('keine'),
                Select::make('merkmal_id')->label('Merkmal setzen')->placeholder('keines')
                    ->options(fn (): array => collect(app(Merkmale::class)->sichtbarAm($heute, 'person'))->mapWithKeys(fn (\stdClass $d): array => [$d->id => $d->bezeichnung])->all()),
                TextInput::make('merkmal_wert')->label('Fester Wert')->maxLength(200)->erlaeuterung('Leer: Wert aus der Spalte „Wert für das Merkmal“.'),
                Gueltigkeitsfelder::ab('Gilt ab'),
                Toggle::make('neue_anlegen')->label('Nicht Gefundene neu anlegen')->inline(false)
                    ->erlaeuterung('Nur ohne ähnlichen Eintrag; sonst bleibt die Zeile unklar.'),
            ]),
        ];
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (array $filters): Collection => collect($this->ergebnis)
                ->filter(fn (array $z): bool => ($filters['status']['value'] ?? null) === null || $z['status'] === $filters['status']['value'])
                ->mapWithKeys(fn (array $z): array => [(string) $z['zeile'] => [...$z, 'id' => $z['zeile']]]))
            ->columns([
                Spalte::kurz('zeile', 'Zeile', '4rem'),
                Spalte::partner('name', 'Name'),
                Spalte::status('status', 'Ergebnis', self::STATUS, ['gefunden' => 'success', 'neu' => 'info', 'unklar' => 'warning', 'fehler' => 'danger', 'doppelt' => 'gray']),
                Spalte::text('hinweis', 'Hinweis'),
                Spalte::text('merkmal', 'Merkmalswert'),
            ])
            ->filters([SelectFilter::make('status')->label('Ergebnis')->options(self::STATUS)])
            ->emptyStateHeading(fn (): string => $this->tabelle === null ? 'Noch keine Liste gelesen' : 'Noch nicht geprüft'));
    }
}
