<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Ablage\Ablagelaeufe;
use App\Ablage\AblageLoeschliste;
use App\Ablage\Ablageziele;
use App\Ablage\Dokumentspiegel;
use App\Ablage\Exportablage;
use App\Ablage\Freigabepruefung;
use App\Ablage\Importordner;
use App\Betrieb\Sicherungslaeufe;
use App\Betrieb\Sicherungstests;
use App\Filament\Bereiche\Verwaltung;
use App\Filament\Concerns\MeldetRegelverstoesse;
use App\Filament\Concerns\ZeigtZaehler;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Reiter „Sicherung“ (Fachkonzept 18.2, docs/technik/sicherung.md): ob und wann zuletzt gesichert wurde, mit
 * welchem Migrationsstand, und die letzten Läufe. Die Sicherung selbst macht ./fundus sichern auf dem Server; hier steht,
 * was es gemeldet hat (App\Betrieb\Sicherungslaeufe). Auslösen kann man sie hier bewusst nicht (19.11.2026).
 * Darunter der Stand der externen Ablage (Nextcloud, 18.5): Dokumentablage, Vereins-Export, Import-Ordner, je mit dem
 * Ergebnis der Freigabeprüfung. „Freigaben prüfen“ liest die Rechte sofort, nur lesend (25.11.2026).
 *
 * Sehen darf, wer Benutzer verwaltet (Administration, Betrieb) oder die Protokolle sieht (Prüfung).
 */
final class Sicherung extends Page
{
    use MeldetRegelverstoesse;
    use ZeigtZaehler;

    /** Wie viele Läufe die Liste zeigt: gut sechs Wochen bei einem Lauf je Nacht */
    private const int LAEUFE = 45;

    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Sicherung';

    protected static ?string $title = 'Sicherung';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'sicherung';

    protected string $view = 'filament.seiten.sicherung';

    public static function canAccess(): bool
    {
        return Gate::allows(Recht::BenutzerVerwalten->value) || Gate::allows(Recht::ProtokollSehen->value);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'stand' => app(Sicherungslaeufe::class)->stand(),
            'laeufe' => DB::select('select * from sicherung_lauf order by zeitpunkt desc, id desc limit ?', [self::LAEUFE]),
            // Externe Ablage (18.5): Stand je Ziel, letzte Läufe, zuletzt gesehene Dateien im Import-Ordner
            'ablage' => [
                'Dokumentablage' => app(Dokumentspiegel::class)->stand(),
                'Vereins-Export' => app(Exportablage::class)->stand(),
                'Import-Ordner' => app(Ablagelaeufe::class)->stand(Ablageziele::IMPORT),
            ],
            'freigaben' => [
                'Dokumentablage' => app(Freigabepruefung::class)->letzte(Ablageziele::DOKUMENTE),
                'Vereins-Export' => app(Freigabepruefung::class)->letzte(Ablageziele::EXPORT),
                'Import-Ordner' => app(Freigabepruefung::class)->letzte(Ablageziele::IMPORT),
            ],
            'ablageLaeufe' => DB::select('select * from ablage_lauf order by beginn desc, id desc limit 15'),
            'importe' => app(Importordner::class)->zuletzt(10),
            'tests' => app(Sicherungstests::class)->liste(),
            'testStand' => array_map(fn (string $art): array => ['letzter' => app(Sicherungstests::class)->letzter($art), 'ueberfaellig' => app(Sicherungstests::class)->ueberfaellig($art)], array_combine(array_keys(Sicherungstests::ARTEN), array_keys(Sicherungstests::ARTEN))),
            'loeschlisteOffen' => app(AblageLoeschliste::class)->anzahlOffen(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            // Nur lesend: fragt die Rechte ab, legt auf dem Ziel nichts an und löscht nichts (18.5)
            Action::make('freigabenPruefen')->label('Freigaben prüfen')->icon('heroicon-o-shield-check')->recht(Recht::BenutzerVerwalten)
                ->tooltip('Liest die Rechte des Ablagekontos an jedem Ziel. Legt nichts an und löscht nichts.')
                ->action(function (): void {
                    $ergebnisse = app(Freigabepruefung::class)->allePruefen();
                    $falsch = count(array_filter($ergebnisse, fn (array $e): bool => $e['ergebnis'] === 'falsch'));
                    match (true) {
                        $ergebnisse === [] => Notification::make()->info()->title('Keine externe Ablage eingerichtet')->send(),
                        $falsch > 0 => Notification::make()->danger()->title($falsch === 1 ? 'Eine Freigabe ist falsch' : "{$falsch} Freigaben sind falsch")->body('Hinweise in der Spalte „Freigabe“.')->send(),
                        default => Notification::make()->success()->title('Freigaben geprüft')->send(),
                    };
                }),
            Action::make('test')->label('Test erfassen')->icon('heroicon-o-clipboard-document-check')->recht(Recht::BenutzerVerwalten)
                ->modalDescription('Wiederherstellungstest: eine Sicherung probeweise zurückspielen. Ausfalltest: die Vertretung tut das ohne den Betreiber, nur mit dem Notfallhandbuch.')
                ->schema([
                    Select::make('art')->label('Art')->required()->options(Sicherungstests::ARTEN),
                    DatePicker::make('am')->label('Am')->required()->maxDate(now()),
                    Select::make('ergebnis')->label('Ergebnis')->required()->options(Sicherungstests::ERGEBNISSE),
                    TextInput::make('beteiligt')->label('Wer war beteiligt?')->required()->maxLength(200),
                    Textarea::make('bemerkung')->label('Bemerkung')->rows(3)->maxLength(2000),
                ])
                ->modalSubmitActionLabel('Erfassen')
                ->action(function (array $data): void {
                    $this->speichern(fn () => app(Sicherungstests::class)->erfassen((string) $data['art'], substr((string) $data['am'], 0, 10), (string) $data['ergebnis'], (string) $data['beteiligt'], $data['bemerkung'] ?? null), 'Erfasst');
                }),
        ];
    }
}
