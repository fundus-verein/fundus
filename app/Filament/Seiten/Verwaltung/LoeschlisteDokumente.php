<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Datenschutz\Dokumentloeschung;
use App\Dokumente\Sichtbarkeit;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Verwaltung;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Tabelle\Spalte;
use App\Partner\Darstellung;
use App\Protokoll\Erfassung;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

/**
 * Reiter „Löschliste Dokumente“ (Fachkonzept 17.4, 11.7): Dokumente nach Ablauf ihrer Aufbewahrungsfrist,
 * je mit „jetzt löschbar“ oder „gesperrt, weil …“. Löschen entfernt Bezüge, Versionen und Dateien und
 * schwärzt die Einträge im Änderungsprotokoll (E-35). Recht „Löschliste freigeben“.
 * Den Titel sieht nur, wer die Dokumentklasse sehen darf; sonst stehen nur Art und Eingang da.
 */
final class LoeschlisteDokumente extends Listenseite
{
    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Löschliste Dokumente';

    protected static ?string $title = 'Löschliste Dokumente';

    protected static ?int $navigationSort = 11;

    /** Reiter im Menü „Datenschutz“ rechts (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Datenschutz;

    protected static ?string $slug = 'loeschliste-dokumente';

    /** Ansicht „Gelöscht“: Nachweise gelöschter Dokumente statt der Löschliste (Abgleich „Daten ohne Anzeige“) */
    #[Url]
    public bool $geloeschte = false;

    protected static array $rechte = [Recht::LoeschlisteFreigeben];

    public function getSubheading(): string
    {
        return 'Dokumente, deren Aufbewahrungsfrist nach ihrer Dokumentklasse abgelaufen ist. Löschen lässt sich nicht rückgängig machen.';
    }

    public function table(Table $table): Table
    {
        $sichtbarkeit = app(Sichtbarkeit::class);
        $userId = (int) Auth::id();

        if ($this->geloeschte) {
            return $this->geloeschteTabelle($table);
        }

        return $this->mitSpaltenfiltern($table
            ->records(fn (array $filters): Collection => collect(app(Dokumentloeschung::class)->am(now()->toDateString()))
                ->filter(fn (\stdClass $d): bool => match ($filters['stand']['value'] ?? null) {
                    'loeschbar' => $d->gruende === [],
                    'gesperrt' => $d->gruende !== [],
                    default => true,
                })
                ->mapWithKeys(fn (\stdClass $d): array => [(string) $d->id => [
                    ...(array) $d,
                    'titel' => $sichtbarkeit->darfDokumentSehen($userId, (int) $d->id) ? $d->titel : 'Dokument '.$d->id,
                    'stand' => $d->gruende === [] ? 'jetzt löschbar' : 'gesperrt',
                    'grund' => $d->gruende === [] ? null : 'gesperrt, weil es '.implode('; ', $d->gruende),
                ]]))
            ->columns([
                Spalte::text('titel', 'Dokument'),
                TextColumn::make('art')->label('Art'),
                Spalte::datum('eingangsdatum', 'Eingang'),
                Spalte::datum('loeschbar_ab', 'Löschbar seit'),
                Spalte::status('stand', 'Stand')
                    ->color(fn (string $state): string => $state === 'gesperrt' ? 'warning' : 'success'),
                Spalte::text('grund', 'Hinderungsgrund'),
            ])
            ->recordActions([
                Action::make('loeschen')->label('Löschen …')->icon('heroicon-o-trash')->color('danger')->link()
                    ->visible(fn (array $record): bool => $record['gruende'] === [])
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record): string => $record['titel'].' löschen')
                    ->modalDescription('Das Dokument mit allen Versionen, Dateien und Bezügen wird gelöscht, die Einträge im Änderungsprotokoll '
                        .'werden geschwärzt. Ein Nachweis ohne Titel bleibt (Art, Eingang, Grund). Das lässt sich nicht rückgängig machen.')
                    ->schema([Begruendungsfeld::grund()])
                    ->vorbelegen(fn (array $record): array => ['grund' => 'Aufbewahrungsfrist abgelaufen ('.$record['art'].', löschbar seit '.Darstellung::datum($record['loeschbar_ab']).')'])
                    ->modalSubmitActionLabel('Endgültig löschen')
                    ->action(function (array $data, array $record): void {
                        $this->speichern(fn () => app(Dokumentloeschung::class)->loeschen((int) $record['id'], (string) $data['grund'], now()->toDateString()), 'Dokument gelöscht');
                    }),
            ])
            ->filters([
                SelectFilter::make('stand')->label('Stand')->options(['loeschbar' => 'jetzt löschbar', 'gesperrt' => 'gesperrt']),
            ])
            ->headerActions([$this->ansichtWechseln()])
            // Läuft eine Frist ab, betrifft das oft viele Dokumente einer Klasse auf einmal (8.12.2026)
            ->toolbarActions([
                Sammelaktion::jeZeile('alleLoeschen', 'Löschen …', ['Dokument', 'Dokumente'], 'gelöscht', fn (array $z, array $data) => $z['gruende'] !== []
                    ? Sammelaktion::ueberspringen((string) $z['grund'])
                    : app(Dokumentloeschung::class)->loeschen((int) $z['id'], trim((string) $data['grund']).' ('.$z['art'].', löschbar seit '.Darstellung::datum($z['loeschbar_ab']).')', now()->toDateString()))
                    ->icon('heroicon-o-trash')->color('danger')
                    ->requiresConfirmation()->modalHeading('Markierte Dokumente löschen')
                    ->modalDescription('Jedes markierte, jetzt löschbare Dokument wird mit allen Versionen, Dateien und Bezügen gelöscht, die Einträge im Änderungsprotokoll werden geschwärzt. '
                        .'Je Dokument bleibt ein Nachweis ohne Titel. Gesperrte bleiben stehen. Das lässt sich nicht rückgängig machen.')
                    ->schema([Begruendungsfeld::grund('Fundus hängt je Dokument Klasse und Tag an, seit dem es löschbar ist.')])
                    ->vorbelegen(['grund' => 'Aufbewahrungsfrist abgelaufen'])
                    ->modalSubmitActionLabel('Endgültig löschen'),
            ])
            ->emptyStateHeading('Kein Dokument auf der Löschliste')
            ->emptyStateDescription('Für kein Dokument ist die Aufbewahrungsfrist abgelaufen.'));
    }

    /**
     * Nachweise gelöschter Dokumente. Wer gelöscht hat, steht nur im Änderungsprotokoll und erscheint darum nur
     * mit dem Recht „Änderungsprotokoll sehen“ (App\Protokoll\Erfassung).
     */
    private function geloeschteTabelle(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(function (): Collection {
                $nachweise = app(Dokumentloeschung::class)->geloescht();
                $wer = Erfassung::ausProtokoll('dokument_loeschung', array_map(fn (\stdClass $n): int => (int) $n->dokument_id, $nachweise));

                return collect($nachweise)->mapWithKeys(fn (\stdClass $n): array => [(string) $n->dokument_id => [
                    ...(array) $n,
                    'id' => (int) $n->dokument_id,
                    'geloescht_von' => $wer[(string) $n->dokument_id]['angelegt_von'] ?? null,
                ]]);
            })
            ->columns([
                TextColumn::make('id')->label('Dokument')->formatStateUsing(fn (int $state): string => 'Dokument '.$state),
                TextColumn::make('art')->label('Klasse'),
                Spalte::datum('eingangsdatum', 'Eingang'),
                TextColumn::make('versionen')->label('Versionen')->alignEnd(),
                Spalte::zeitpunkt('geloescht_am', 'Gelöscht')
                    ->description(fn (array $record): string => $record['anlass'] === 'eingang' ? 'im Eingang' : 'nach Ablauf der Frist')
                    ->erlaeuterung(fn (array $record): ?string => $record['geloescht_von'] === null ? null : Erfassung::vermerk('Gelöscht', $record['geloescht_von'], $record['geloescht_am'], uhrzeit: true)),
                Spalte::text('grund', 'Grund'),
            ])
            ->headerActions([$this->ansichtWechseln()])
            ->emptyStateHeading('Noch kein Dokument gelöscht')
            ->emptyStateDescription('Hier steht für jedes gelöschte Dokument ein Nachweis ohne Titel: Klasse, Eingang, Versionen, Grund und Zeitpunkt.'));
    }

    private function ansichtWechseln(): Action
    {
        return Action::make('ansicht')->label(fn (): string => $this->geloeschte ? 'Löschliste zeigen' : 'Gelöschte zeigen')
            ->icon('heroicon-o-funnel')->color('gray')
            ->action(function (): void {
                $this->geloeschte = ! $this->geloeschte;
                $this->resetTable();
            });
    }
}
