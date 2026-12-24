<?php

declare(strict_types=1);

namespace App\Filament\Seiten\PostUndDokumente;

use App\Filament\Bereiche\PostUndDokumente;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\FrischeZeilen;
use App\Filament\Tabelle\Spalte;
use App\Kommunikation\Anlaesse;
use App\Vereinsparameter\Parameteraenderungen;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Reiter „Automatische Nachrichten“ (Fachkonzept 11.3; 23.11.2026, Backlog 17): bei welchem Vorgang Fundus
 * eine Nachricht an die Person vorschlägt, wie der Verein das eingestellt hat (App\Kommunikation\Anlaesse) und ob es
 * die Vorlage dafür gibt. „Ändern ab …“ setzt den Vereinsparameter des Anlasses über denselben Dienst wie die
 * Einrichtung (Recht „Vereinsparameter ändern“, „gilt ab“, Änderungsprotokoll).
 *
 * Nachrichten mit eigener Freigabe (Vorabankündigung, Mahnung, Aussendungen) und Systemmails (Anmeldelink,
 * Kennwort …) stehen nicht hier, sondern in der Übersicht im Handbuch (post-und-dokumente.md › Wann Fundus Nachrichten
 * verschickt), weil sie kein Verein abschalten kann, ohne den Vorgang selbst abzuschalten.
 */
final class AutomatischeNachrichten extends Listenseite
{
    use FrischeZeilen;

    protected static ?string $cluster = PostUndDokumente::class;

    protected static ?string $navigationLabel = 'Automatische Nachrichten';

    protected static ?string $title = 'Automatische Nachrichten';

    protected static ?int $navigationSort = 6;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'automatische-nachrichten';

    /** Erreichbar über „Texte“, damit im Menü nur eine Stelle für Texte steht (25.11.2026) */
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Ausgangliste::canAccess() || Gate::allows(Recht::VereinsparameterAendern->value);
    }

    public function getSubheading(): string
    {
        return 'Bei diesen Vorgängen schlägt Fundus eine Nachricht an die Person vor. Sie liegt danach im Ausgang und geht erst nach der Freigabe hinaus; '
            .'nur die Eingangsbestätigung des Online-Antrags ist eine Systemmail.';
    }

    public function table(Table $table): Table
    {
        // Spaltenfilter wie in jeder Liste (Vereinheitlichen V15 B6)
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Anlaesse::class)->uebersicht())->mapWithKeys(fn (array $a): array => [$a['anlass'] => $a]))
            ->paginated(false)
            ->columns([
                Spalte::text('bezeichnung', 'Vorgang')
                    ->description(fn (array $record): string => (string) $record['wo'])
                    ->tooltip(fn (array $record): string => (string) $record['hinweis']),
                Spalte::status('modus', 'Einstellung', Anlaesse::MODI,
                    [Anlaesse::AUS => 'gray', Anlaesse::ANBIETEN => 'info', Anlaesse::VORSCHLAGEN => 'info', Anlaesse::AUTOMATISCH => 'success']),
                Spalte::text('zwecke', 'Nachricht')
                    ->description(fn (array $record): string => $record['ausgang'] ? 'über den Ausgang' : 'Systemmail, sofort'),
                Spalte::text('vorlagen', 'Vorlagen')->wrap(),
            ])
            ->recordActions([
                Action::make('aendern')->label('Ändern ab …')->icon('heroicon-o-pencil')->link()
                    ->recht(Recht::VereinsparameterAendern)
                    ->modalHeading(fn (array $record): string => 'Automatische Nachricht: '.$record['bezeichnung'])
                    ->modalDescription(fn (array $record): string => (string) $record['hinweis'])
                    ->schema(fn (array $record): array => [
                        Select::make('modus')->label('Einstellung')->required()->selectablePlaceholder(false)
                            ->options(fn (): array => $record['ausgang']
                                ? Anlaesse::MODI
                                : array_intersect_key(Anlaesse::MODI, array_flip([Anlaesse::AUS, Anlaesse::AUTOMATISCH]))),
                        Gueltigkeitsfelder::ab('Gilt ab'),
                        Gueltigkeitsfelder::anlass(),
                    ])
                    ->vorbelegen(fn (array $record): array => ['modus' => $record['modus'], 'ab' => now()->toDateString()])
                    ->action(function (array $data, array $record): void {
                        $gespeichert = $this->regelnBeachten(fn () => app(Parameteraenderungen::class)->aendern(
                            (int) Auth::id(), (string) $record['parameter'], (string) $data['ab'], (string) $data['modus'], kommentar: $data['kommentar'] ?? null,
                        ));
                        if ($gespeichert) {
                            Notification::make()->success()->title('Gespeichert')->send();
                        }
                    }),
            ]));
    }
}
