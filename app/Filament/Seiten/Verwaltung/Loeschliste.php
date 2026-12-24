<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Datenschutz\Anonymisierung;
use App\Datenschutz\Loeschliste as Liste;
use App\Datenschutz\Massenloeschungen;
use App\Datenschutz\Merkmalsloeschung;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Verwaltung;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Tabelle\Spalte;
use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigaben;
use App\Partner\Darstellung;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * Reiter „Löschliste“ (Fachkonzept 17.4, I68): Personen nach Ablauf der Aufbewahrungsfrist, je mit
 * „jetzt löschbar“ oder „gesperrt, weil …“. Nur mit „Löschliste freigeben“ (Vorsitz, Datenschutz).
 * „Anonymisieren …“ löscht die Stammdaten einer löschbaren Person über alle Zeitstände und schwärzt die
 * zugehörigen Einträge im Änderungsprotokoll (17.4 Nr. 3, E-35). Das lässt sich nicht rückgängig machen.
 */
final class Loeschliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Löschliste';

    protected static ?string $title = 'Löschliste';

    protected static ?int $navigationSort = 10;

    /** Reiter im Menü „Datenschutz“ rechts (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Datenschutz;

    protected static ?string $slug = 'loeschliste';

    protected static array $rechte = [Recht::LoeschlisteFreigeben];

    /** Langer Erklärtext und zwei breite Knöpfe: Knöpfe bei schmalem Fenster unter den Text (filament/teile/kompakt.blade.php) */
    public function getPageClasses(): array
    {
        return ['fu-kopf-umbrechen'];
    }

    public function getSubheading(): string
    {
        return 'Wessen Aufbewahrungsfrist abgelaufen ist (Fristen im Katalog der Aufbewahrungsklassen). '
            .'Gesperrte Personen werden wieder löschbar, sobald der Grund entfällt. Anonymisieren lässt sich nicht rückgängig machen.';
    }

    /**
     * Sammellöschungen (5.4.1, 17.4): Bankdaten nach Frist und abgelaufene Merkmalswerte auf einmal. Verlangt der
     * Verein eine Zweitfreigabe (freigabe.massenloeschung, I63), wird beantragt: Der Antrag hält fest, welche
     * Datensätze heute fällig sind; die zweite Person löscht genau diese (soweit noch fällig). Sonst wird gleich
     * gelöscht, und der Vorgang steht in der Nachkontrolle (I64).
     */
    protected function getHeaderActions(): array
    {
        $heute = now()->toDateString();
        $dienst = app(Massenloeschungen::class);
        $offen = collect($dienst->offene())->keyBy('art');

        return [
            $this->sammelloeschung('bankdatenLoeschen', 'bankdaten', count($dienst->faellig('bankdaten', $heute)), $offen->has('bankdaten'),
                'heroicon-o-credit-card',
                'Bankverbindungen, deren SEPA-Mandate alle widerrufen oder verfallen sind und deren letzte Lastschrift '
                .'mehr als 14 Monate zurückliegt: IBAN, BIC und Kontoinhaber werden überschrieben und im Änderungsprotokoll '
                .'geschwärzt. Mandatsreferenz und Lastschriftläufe bleiben. Das lässt sich nicht rückgängig machen.'),
            $this->sammelloeschung('merkmalswerteLoeschen', 'merkmalswerte', count(app(Merkmalsloeschung::class)->faellig($heute)), $offen->has('merkmalswerte'),
                'heroicon-o-trash',
                'Beendete Werte freier Merkmale, deren Aufbewahrungsfrist (Klasse der Merkmalsdefinition) abgelaufen ist, '
                .'werden gelöscht und im Änderungsprotokoll geschwärzt. Laufende Werte bleiben. Das lässt sich nicht rückgängig machen.'),
            Action::make('massenloeschungEntscheiden')->label('Löschanträge entscheiden ('.$offen->count().')')
                ->icon('heroicon-o-check-badge')->color('warning')
                ->visible($offen->isNotEmpty())
                ->modalDescription('Eine Sammellöschung gibt eine zweite Person frei. Gelöscht werden die Datensätze, die beim Antrag fällig waren und es noch sind.')
                ->schema([
                    Select::make('antrag')->label('Antrag')->required()
                        ->options(fn (): array => $offen->mapWithKeys(fn (\stdClass $a): array => [$a->id => Massenloeschungen::ARTEN[$a->art].': '.$a->anzahl
                            .' Datensätze (von '.$a->wer.', '.Anzeige::datum(substr((string) $a->beantragt_am, 0, 10)).': '.$a->begruendung.')'])->all()),
                    Radio::make('entscheidung')->label('Entscheidung')->required()->live()->inline()
                        ->options(['umsetzen' => 'Freigeben und löschen', 'ablehnen' => 'Ablehnen', 'zurueckziehen' => 'Eigenen Antrag zurückziehen']),
                    Begruendungsfeld::grund('Steht im Antrag und im Änderungsprotokoll.')
                        ->visible(fn (Get $get): bool => $get('entscheidung') === 'ablehnen'),
                ])
                ->modalSubmitActionLabel('Entscheiden')
                ->action(function (array $data) use ($dienst, $heute): void {
                    $titel = null;
                    $this->regelnBeachten(function () use ($data, $dienst, $heute, &$titel): void {
                        $ich = (int) auth()->id();
                        $antrag = (int) $data['antrag'];
                        $titel = match ($data['entscheidung']) {
                            'umsetzen' => 'Freigegeben und gelöscht: '.$dienst->umsetzen($ich, $antrag, $heute),
                            'ablehnen' => $this->mitErgebnis(fn () => $dienst->ablehnen($ich, $antrag, (string) ($data['grund'] ?? '')), 'Antrag abgelehnt'),
                            default => $this->mitErgebnis(fn () => $dienst->zurueckziehen($ich, $antrag), 'Antrag zurückgezogen'),
                        };
                    });
                    if ($titel !== null) {
                        Notification::make()->success()->title($titel)->send();
                    }
                }),
        ];
    }

    private function sammelloeschung(string $name, string $art, int $faellig, bool $beantragt, string $icon, string $text): Action
    {
        $freigabe = app(Freigaben::class)->verlangt(Freigabeaktion::Massenloeschung, now()->toDateString());

        return Action::make($name)->label(Massenloeschungen::ARTEN[$art].' löschen ('.$faellig.')')
            ->icon($icon)->color('danger')->disabled($faellig === 0 || $beantragt)
            ->tooltip($beantragt ? 'Ein Antrag wartet auf Freigabe („Löschanträge entscheiden“).' : null)
            ->modalDescription($text.($freigabe ? ' Der Verein verlangt dafür eine Zweitfreigabe: Gelöscht wird erst, wenn eine zweite Person freigibt.' : ''))
            ->schema([Begruendungsfeld::korrektur(null)->default('Aufbewahrungsfrist abgelaufen')])
            ->modalSubmitActionLabel($freigabe ? 'Beantragen' : 'Löschen')
            ->action(function (array $data) use ($art): void {
                $stand = null;
                $this->regelnBeachten(function () use ($data, $art, &$stand): void {
                    $stand = app(Massenloeschungen::class)->beantragen((int) auth()->id(), $art, now()->toDateString(), (string) $data['begruendung']);
                });
                if ($stand !== null) {
                    Notification::make()->success()->title($stand[0] === Massenloeschungen::SOFORT
                        ? 'Gelöscht: '.$stand[1].' ('.Massenloeschungen::ARTEN[$art].')'
                        : 'Beantragt: '.$stand[1].' ('.Massenloeschungen::ARTEN[$art].'); eine zweite Person gibt die Löschung frei')->send();
                }
            });
    }

    private function mitErgebnis(callable $schritt, string $titel): string
    {
        $schritt();

        return $titel;
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (array $filters): Collection => collect(app(Liste::class)->am(now()->toDateString()))
                ->filter(fn (\stdClass $k): bool => match ($filters['stand']['value'] ?? null) {
                    'loeschbar' => $k->gruende === [],
                    'gesperrt' => $k->gruende !== [],
                    default => true,
                })
                ->mapWithKeys(fn (\stdClass $k): array => [(string) $k->partner_id => [
                    ...(array) $k,
                    'stand' => $k->gruende === [] ? 'jetzt löschbar' : 'gesperrt',
                    'grund' => $k->gruende === [] ? null : 'gesperrt, weil '.implode('; ', $k->gruende),
                ]]))
            ->columns([
                // Link nur, wenn die Person die Partneransicht sehen darf (Rolle Datenschutz meist nicht); prüft Querverweise::partner
                Spalte::partner('name', 'Name'),
                TextColumn::make('anlass')->label('Anlass'),
                Spalte::datum('frist_ab', 'Frist ab'),
                Spalte::datum('faellig_ab', 'Löschbar seit'),
                Spalte::status('stand', 'Stand')
                    ->color(fn (string $state): string => $state === 'gesperrt' ? 'warning' : 'success'),
                Spalte::text('grund', 'Hinderungsgrund'),
            ])
            ->recordActions([
                Action::make('anonymisieren')->label('Anonymisieren …')->icon('heroicon-o-eye-slash')->color('danger')->link()
                    ->visible(fn (array $record): bool => $record['gruende'] === [])
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record): string => $record['name'].' anonymisieren')
                    ->modalDescription('Name, Geburtsdatum, Anschriften, E-Mail-Adressen, Telefonnummern, freie Merkmale, Einwilligungen und '
                        .'Kommunikationsvorgaben werden über alle Zeitstände gelöscht, die zugehörigen Einträge im Änderungsprotokoll geschwärzt. '
                        .'Mitgliedschaften, Beiträge und Buchungen bleiben ohne Namen stehen. Das lässt sich nicht rückgängig machen.')
                    ->schema([Begruendungsfeld::grund()])
                    ->vorbelegen(fn (array $record): array => ['grund' => 'Aufbewahrungsfrist abgelaufen ('.$record['anlass'].', löschbar seit '.Darstellung::datum($record['faellig_ab']).')'])
                    ->modalSubmitActionLabel('Endgültig anonymisieren')
                    ->action(function (array $data, array $record): void {
                        $anzahl = 0;
                        if ($this->regelnBeachten(function () use ($data, $record, &$anzahl): void {
                            $anzahl = app(Anonymisierung::class)->anonymisieren((int) $record['partner_id'], (string) $data['grund'], now()->toDateString());
                        })) {
                            Notification::make()->success()->title('Anonymisiert')->body($anzahl.' Einträge im Änderungsprotokoll geschwärzt.')->send();
                        }
                    }),
            ])
            ->filters([
                SelectFilter::make('stand')->label('Stand')->options(['loeschbar' => 'jetzt löschbar', 'gesperrt' => 'gesperrt']),
            ])
            ->emptyStateHeading('Niemand auf der Löschliste')
            ->emptyStateDescription('Für keine Person ist die Aufbewahrungsfrist abgelaufen.'));
    }
}
