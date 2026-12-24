<?php

declare(strict_types=1);

namespace App\Filament\Seiten\BeitraegeUndLastschrift;

use App\Beitraege\Forderungsuebersicht;
use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Filterbausteine;
use App\Filament\Tabelle\FiltertNachPartner;
use App\Filament\Tabelle\NachPartner;
use App\Filament\Tabelle\Spalte;
use App\Zugang\Recht;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Liste „Forderungen“ (Fachkonzept 7.8; 6.12.2026): alle Forderungen mit Zahlungen, Gutschriften, Ausbuchungen und
 * offenem Rest. Vorbelegt sind die offenen (Offene-Posten-Liste); die Statistik verlinkt mit Fälligkeitsjahr und Stand.
 * Bearbeitet wird eine Forderung weiter am Partner (Reiter „Beiträge“), Mahnungen unter „Mahnungen“. Kein eigener
 * Reiter: Ein zehnter Reiter bricht die Leiste von Beiträge & Lastschrift auf 1366 px in zwei Zeilen um; erreichbar
 * über „Alle Forderungen“ unter Mahnungen und Zahlungseingänge und über die Links der Statistik.
 */
final class Forderungsliste extends Listenseite implements FiltertNachPartner
{
    use NachPartner;

    protected static ?string $cluster = BeitraegeUndLastschrift::class;

    protected static ?string $navigationLabel = 'Forderungen';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Forderungen';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'forderungen';

    /** Namen und offene Beträge aller Schuldner: wie die Mahnungen nur mit Mitgliederliste und Finanzsummen */
    public static function canAccess(): bool
    {
        return Gate::allows(Recht::MitgliederSehen->value) && Gate::allows(Recht::FinanzenSummenSehen->value);
    }

    public function getSubheading(): string
    {
        return 'Alle Forderungen mit Zahlungen, Gutschriften und Ausbuchungen. Ändern, gutschreiben und ausbuchen am Partner (Reiter „Beiträge“).';
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (array $filters): Collection => collect(app(Forderungsuebersicht::class)->liste(
                is_numeric($filters['faellig']['value'] ?? null) ? (int) $filters['faellig']['value'] : null,
                array_values(array_map('strval', (array) ($filters['stand']['values'] ?? []))),
                is_string($filters['mit']['value'] ?? null) ? $filters['mit']['value'] : null,
                array_values(array_map('strval', (array) ($filters['entstehung']['values'] ?? []))),
            ))->mapWithKeys(fn (\stdClass $f): array => [(string) $f->id => (array) $f]))
            ->columns([
                Spalte::partner('name', 'Schuldner'),
                ...Spalte::zweizeilig(
                    Spalte::kurz('bezug', 'Wofür'),
                    TextColumn::make('entstehungsgrund')->label('Entstanden durch')
                        ->formatStateUsing(fn (string $state): string => Forderungsuebersicht::ENTSTEHUNG[$state] ?? $state),
                ),
                Spalte::datum('faellig_am', 'Fällig')->sortable(),
                Spalte::geld('betrag', 'Betrag'),
                Spalte::geld('gezahlt', 'Gezahlt'),
                Spalte::geld('gutgeschrieben', 'Gutschrift')->toggleable(),
                Spalte::geld('ausgebucht', 'Ausgebucht')->toggleable(),
                Spalte::geld('offen', 'Offen'),
                Spalte::status('stand', 'Stand', Forderungsuebersicht::STAND, fn (string $state): string => match ($state) {
                    'offen' => 'warning', 'ausgebucht' => 'gray', default => 'success',
                }),
                TextColumn::make('zahlweise')->label('Zahlweise')->placeholder('–')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('faellig')->label('Fällig im Jahr')->options(fn (): array => Filterbausteine::jahre('forderung', 'faellig_am')),
                // Vorbelegt „offen“: die Offene-Posten-Liste; Links aus der Statistik setzen den Stand selbst
                SelectFilter::make('stand')->label('Stand')->multiple()->options(Forderungsuebersicht::STAND)->default(['offen']),
                SelectFilter::make('mit')->label('Bewegung')->options(Forderungsuebersicht::MIT),
                SelectFilter::make('entstehung')->label('Entstanden durch')->multiple()->options(Forderungsuebersicht::ENTSTEHUNG),
            ])
            ->defaultSort('faellig_am', 'desc')
            ->emptyStateHeading('Keine Forderungen')
            ->emptyStateDescription('Mit dem Filter „Stand“ lassen sich auch bezahlte und ausgebuchte zeigen.'));
    }
}
