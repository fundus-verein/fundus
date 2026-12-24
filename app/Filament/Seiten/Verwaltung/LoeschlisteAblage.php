<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Ablage\AblageLoeschliste;
use App\Ablage\Ablageziele;
use App\Filament\Bereiche\Verwaltung;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Tabelle\Spalte;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Reiter „Löschliste Ablage“ (Fachkonzept 18.5, 17.4; 21.11.2026): Fundus darf in der externen Ablage
 * (Nextcloud) nichts löschen. Was dort weg muss, weil das Dokument in Fundus gelöscht wurde oder ein Vereins-Export
 * aus den Generationen fällt, steht hier mit Pfad. Ein Mensch löscht es in der Nextcloud und hakt hier ab; danach
 * bleibt nur der Nachweis (wann, wer), der Pfad mit möglichem Namen wird geleert. Recht „Löschliste freigeben“.
 */
final class LoeschlisteAblage extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Löschliste Ablage';

    protected static ?string $title = 'Löschliste Ablage';

    protected static ?int $navigationSort = 12;

    /** Reiter im Menü „Datenschutz“ rechts (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Datenschutz;

    protected static ?string $slug = 'loeschliste-ablage';

    protected static array $rechte = [Recht::LoeschlisteFreigeben];

    public function getSubheading(): string
    {
        return 'Dateien und Ordner, die in der externen Ablage von Hand gelöscht werden müssen. Fundus selbst darf dort nicht löschen.';
    }

    public function table(Table $table): Table
    {
        $ziele = app(Ablageziele::class);

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(AblageLoeschliste::class)->offen())
                ->mapWithKeys(fn (\stdClass $e): array => [(string) $e->id => [
                    'id' => (int) $e->id,
                    'ablage' => $e->ziel === Ablageziele::EXPORT ? 'Vereins-Export' : 'Dokumente',
                    'ort' => ($ziele->ziel((string) $e->ziel) ?? '(nicht mehr eingerichtet)').' › '.$e->pfad,
                    'pfad' => (string) $e->pfad,
                    'art' => $e->ziel === Ablageziele::EXPORT ? 'ganzer Ordner' : 'Datei',
                    'grund' => (string) $e->grund,
                    'seit' => substr((string) $e->angefordert_am, 0, 10),
                ]]))
            ->columns([
                Spalte::status('ablage', 'Ablage'),
                Spalte::text('pfad', 'Pfad')->tooltip(fn (array $record): string => $record['ort']),
                Spalte::text('art', 'Was'),
                Spalte::text('grund', 'Grund'),
                Spalte::datum('seit', 'Seit'),
            ])
            ->recordActions([
                Action::make('erledigt')->label('Gelöscht')->icon('heroicon-o-check')->link()
                    ->recht(Recht::LoeschlisteFreigeben, sonst: 'Als gelöscht abhaken')
                    ->requiresConfirmation()
                    ->modalHeading('In der Ablage gelöscht?')
                    ->modalDescription(fn (array $record): string => "Bitte zuerst in der Ablage löschen: {$record['ort']}"
                        .($record['art'] === 'ganzer Ordner' ? ' (den ganzen Ordner)' : '').'. Danach abhaken; Fundus vermerkt Zeit und Namen und leert den Pfad.')
                    ->modalSubmitActionLabel('Ist gelöscht')
                    ->action(function (array $record): void {
                        if ($this->regelnBeachten(fn () => app(AblageLoeschliste::class)->erledigt((int) $record['id'], (int) Auth::id()))) {
                            $this->flushCachedTableRecords();
                            Notification::make()->success()->title('Abgehakt')->send();
                        }
                    }),
            ])
            // Ein ganzer Ordner ist in der Ablage mit einem Klick gelöscht; abhaken dann auch auf einmal (8.12.2026)
            ->toolbarActions([
                Sammelaktion::jeZeile('alleErledigt', 'Gelöscht', ['Eintrag', 'Einträge'], 'abgehakt',
                    fn (array $z) => app(AblageLoeschliste::class)->erledigt((int) $z['id'], (int) Auth::id()), fn (array $z): string => (string) $z['pfad'])
                    ->icon('heroicon-o-check')->recht(Recht::LoeschlisteFreigeben)
                    ->requiresConfirmation()->modalHeading('In der Ablage gelöscht?')
                    ->modalDescription('Bitte zuerst alle markierten Dateien und Ordner in der Ablage löschen. Danach abhaken; Fundus vermerkt Zeit und Namen und leert die Pfade.')
                    ->modalSubmitActionLabel('Sind gelöscht'),
            ])
            ->emptyStateHeading('Nichts zu löschen')
            ->emptyStateDescription('In der externen Ablage muss gerade nichts von Hand gelöscht werden.'));
    }
}
