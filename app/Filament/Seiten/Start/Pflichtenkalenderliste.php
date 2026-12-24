<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Start;

use App\Filament\Begruendungsfeld;
use App\Filament\Listenseite;
use App\Filament\Seiten\Start;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Wiedervorlagedialog;
use App\Support\Anzeige;
use App\Wiedervorlagen\Pflichtenkalender;
use App\Wiedervorlagen\Wiedervorlagen;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * Start › Pflichtenkalender (Fachkonzept 12.2; 3.12.2026): Abgabe-, Melde- und Zahlungspflichten eines Vereins
 * zum Ankreuzen. „Übernehmen …“ legt eine Wiedervorlage an (Dialog wie überall, vorbelegt aus dem Katalog), „Nicht mehr
 * nötig …“ lässt sie mit Grund entfallen. Dritter Unterreiter der Startseite, ohne eigenen Eintrag in der Seitenleiste.
 */
final class Pflichtenkalenderliste extends Listenseite
{
    protected static ?string $title = 'Pflichtenkalender';

    protected static ?string $slug = 'start/pflichten';

    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Start::canAccess();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Html::make(fn (): string => Start::unterreiter(self::class)),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        $gesperrt = fn (): bool => ! Wiedervorlagen::darfSchreiben();
        $uebernommen = fn (array $record): bool => $record['wiedervorlage_id'] !== null;

        return $this->mitSpaltenfiltern($table
            ->records(fn (array $filters): Collection => collect(app(Pflichtenkalender::class)->liste())
                ->filter(fn (array $p): bool => match ($filters['auswahl']['value'] ?? null) {
                    'uebernommen' => $p['wiedervorlage_id'] !== null,
                    'offen' => $p['wiedervorlage_id'] === null,
                    default => true,
                })
                ->mapWithKeys(fn (array $p): array => [$p['schluessel'] => self::zeile($p)]))
            ->filters([
                SelectFilter::make('auswahl')->label('Zeigen')->placeholder('alle')
                    ->options(['uebernommen' => 'übernommen', 'offen' => 'nicht übernommen']),
            ])
            ->columns([
                TextColumn::make('bereich')->label('Bereich'),
                TextColumn::make('titel')->label('Pflicht')->weight('medium')->wrap()
                    ->description(fn (array $record): string => $record['erklaerung']),
                TextColumn::make('rhythmus')->label('Erinnerung'),
                TextColumn::make('bei_uns')->label('Bei uns')->wrap()->html()
                    ->color(fn (array $record): ?string => $record['wiedervorlage_id'] === null ? 'gray' : null),
                TextColumn::make('link')->label('Mehr')->placeholder('–')
                    ->formatStateUsing(fn (): string => 'Behörde ↗')->url(fn (array $record): ?string => $record['link'], shouldOpenInNewTab: true),
            ])
            ->recordActions([
                Action::make('uebernehmen')->label('Übernehmen …')->icon('heroicon-o-plus')->link()
                    ->visible(fn (array $record): bool => ! $uebernommen($record))->disabled($gesperrt)
                    ->modalHeading(fn (array $record): string => 'Übernehmen: '.$record['titel'])
                    ->modalDescription('Daraus wird eine Wiedervorlage. Datum und Zuständigkeit sind ein Vorschlag.')
                    ->schema(Wiedervorlagedialog::felder(bearbeiten: true))
                    ->vorbelegen(fn (array $record): array => app(Pflichtenkalender::class)->vorschlag($record['schluessel'], now()->toDateString()))
                    ->modalSubmitActionLabel('Übernehmen')
                    ->action(fn (array $data, array $record) => $this->speichern(
                        fn () => app(Pflichtenkalender::class)->uebernehmen($record['schluessel'], $data), 'Übernommen')),
                Action::make('entfaellt')->label('Nicht mehr nötig …')->modalSubmitActionLabel('Als nicht mehr nötig vermerken')->icon('heroicon-o-x-mark')->iconButton()->color('gray')
                    ->visible($uebernommen)->disabled($gesperrt)
                    ->modalDescription('Die Wiedervorlage entfällt, eine Wiederholung endet damit.')
                    ->schema([Begruendungsfeld::grund()])
                    ->action(fn (array $data, array $record) => $this->speichern(
                        fn () => app(Wiedervorlagen::class)->entfaellt((int) $record['wiedervorlage_id'], (string) $data['grund']))),
            ])
            // Bei der Einrichtung viele Pflichten auf einmal übernehmen, mit den Vorschlägen des Katalogs (8.12.2026)
            ->toolbarActions([
                Sammelaktion::jeZeile('alleUebernehmen', 'Übernehmen …', ['Pflicht', 'Pflichten'], 'übernommen', function (array $z, array $data) use ($uebernommen): void {
                    if ($uebernommen($z)) {
                        Sammelaktion::ueberspringen('schon übernommen');
                    }
                    $kalender = app(Pflichtenkalender::class);
                    $vorschlag = $kalender->vorschlag($z['schluessel'], now()->toDateString());
                    $kalender->uebernehmen($z['schluessel'], filled($data['zustaendig'] ?? null) ? ['zustaendig' => $data['zustaendig']] + $vorschlag : $vorschlag);
                })->icon('heroicon-o-plus')->disabled($gesperrt)
                    ->modalDescription('Je markierter Pflicht entsteht eine Wiedervorlage mit Datum und Wiederholung aus dem Katalog. Ändern lässt sich jede danach unter Wiedervorlagen.')
                    ->schema([Select::make('zustaendig')->label('Zuständig')->placeholder('wie vorgeschlagen')->searchable()
                        ->options(fn (): array => Wiedervorlagedialog::zustaendige(false))])
                    ->modalSubmitActionLabel('Übernehmen'),
            ])
            ->paginated(false)
            ->emptyStateHeading('Keine Pflichten'));
    }

    /**
     * @param  array<string, mixed>  $p
     * @return array<string, mixed>
     */
    private static function zeile(array $p): array
    {
        $rhythmus = match (true) {
            $p['termin'] === null => 'bei Anlass',
            $p['wiederholung'] !== null => Wiedervorlagen::WIEDERHOLUNG[$p['wiederholung']].' ab '.self::tagMonat((string) $p['termin']),
            default => 'am '.self::tagMonat((string) $p['termin']),
        };
        $beiUns = $p['wiedervorlage_id'] === null
            ? 'nicht übernommen'
            : e('nächste '.($p['datum'] !== null ? Anzeige::datum((string) $p['datum']) : 'ohne Datum').' · '.$p['wer'])
                .' · <a class="underline" href="'.e(Wiedervorlagenliste::getUrl(['tableFilters' => ['auswahl' => ['value' => 'alle']]])).'">Wiedervorlagen</a>';
        if ($p['erledigt_am'] !== null) {
            $beiUns .= '<br><span class="text-xs">zuletzt erledigt '.e(Anzeige::datum((string) $p['erledigt_am'])).'</span>';
        }

        return $p + ['rhythmus' => $rhythmus, 'bei_uns' => $beiUns];
    }

    /** „03-01“ → „1.3.“ */
    private static function tagMonat(string $termin): string
    {
        [$monat, $tag] = array_map('intval', explode('-', $termin));

        return $tag.'.'.$monat.'.';
    }
}
