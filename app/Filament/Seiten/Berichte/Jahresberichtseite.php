<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Berichte;

use App\Berichte\Berichtsausgabe;
use App\Berichte\Jahresberichte;
use App\Filament\Bereiche\Berichte;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reiter „Jahresbericht“ (Fachkonzept 10.14, 16): Text des Vorstands über das Jahr, darunter die Kennzahlen.
 * Den Text schreibt der Vorstand; auf Knopfdruck schreibt ein Sprachmodell einen Entwurf aus den Kennzahlen
 * (nur Summen und Anzahlen, Karte vom 23.11.2026). Der Entwurf ersetzt den Text erst, wenn man ihn übernimmt.
 */
final class Jahresberichtseite extends Page
{
    protected static ?string $cluster = Berichte::class;

    protected static ?string $navigationLabel = 'Jahresbericht';

    protected static ?string $title = 'Jahresbericht';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'jahresbericht';

    protected string $view = 'filament.seiten.berichte.jahresbericht';

    #[Url]
    public ?int $jahr = null;

    /** Der Text, wie er gerade im Eingabefeld steht */
    public string $text = '';

    /** Jahr des ersten Geschäftsjahres, einmal je Anfrage gelesen: Knöpfe und Text fragen gut 20-mal */
    private ?int $erstesJahr = null;

    /** Für welches Jahr $text geladen ist */
    public ?int $geladen = null;

    public static function canAccess(): bool
    {
        return Gate::allows(Recht::JahresberichtErstellen->value);
    }

    public function mount(): void
    {
        $this->laden();
    }

    /** @return list<int> Jahre zur Auswahl, das jüngste zuerst */
    public function jahre(): array
    {
        $heute = now()->toDateString();
        $this->erstesJahr ??= (int) (DB::scalar('select min(extract(year from lower(zeitraum)))::int from geschaeftsjahr') ?? date('Y'));
        $erstes = $this->erstesJahr;
        $erstes = min($erstes, (int) date('Y') - 1);

        return array_values(array_filter(range((int) date('Y'), $erstes),
            fn (int $j): bool => Jahresberichte::jahrErlaubt((int) Auth::id(), $j, $heute)));
    }

    /** Vorgabe ist das Vorjahr: Der Jahresbericht geht meist in der Versammlung nach Jahresende vor. */
    public function gewaehltesJahr(): ?int
    {
        $jahre = $this->jahre();
        if (in_array($this->jahr, $jahre, true)) {
            return $this->jahr;
        }

        return in_array((int) date('Y') - 1, $jahre, true) ? (int) date('Y') - 1 : ($jahre[0] ?? null);
    }

    private function laden(): void
    {
        $jahr = $this->gewaehltesJahr();
        $this->text = $jahr === null ? '' : (string) (app(Jahresberichte::class)->stand($jahr)->text ?? '');
        $this->geladen = $jahr;
    }

    private function stand(): ?\stdClass
    {
        $jahr = $this->gewaehltesJahr();

        return $jahr === null ? null : app(Jahresberichte::class)->stand($jahr);
    }

    /** Ungespeicherte Änderungen im Textfeld? */
    private function geaendert(): bool
    {
        return trim($this->text) !== trim((string) ($this->stand()->text ?? ''));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $jahr = $this->gewaehltesJahr();
        if ($jahr !== $this->geladen) {
            $this->laden();
        }

        return [
            'gewaehlt' => $jahr,
            'stand' => $this->stand(),
            'kennzahlen' => $jahr === null ? null : app(Jahresberichte::class)->kennzahlen($jahr, now()->toDateString()),
            'kiGrund' => app(Jahresberichte::class)->kiNichtMoeglich(now()->toDateString()),
        ];
    }

    protected function getHeaderActions(): array
    {
        $jahresberichte = app(Jahresberichte::class);
        $ohneJahr = fn (): bool => $this->gewaehltesJahr() === null;

        return [
            Action::make('jahr')->label(fn (): string => 'Jahr: '.($this->gewaehltesJahr() ?? '–'))->icon('heroicon-o-calendar')->color('gray')
                ->schema([Select::make('jahr')->label('Jahr')->required()
                    ->options(fn (): array => array_combine($this->jahre(), array_map('strval', $this->jahre())))])
                ->vorbelegen(fn (): array => ['jahr' => $this->gewaehltesJahr()])
                ->action(function (array $data): void {
                    $this->jahr = (int) $data['jahr'];
                    $this->laden();
                }),
            Action::make('speichern')->label('Text speichern')->icon('heroicon-o-check')
                ->recht(Recht::JahresberichtErstellen)->hidden($ohneJahr)
                ->action(function () use ($jahresberichte): void {
                    $jahresberichte->speichern((int) $this->gewaehltesJahr(), $this->text);
                    Notification::make()->success()->title('Gespeichert')->send();
                }),
            Action::make('ki')->label('KI-Entwurf schreiben lassen')->modalSubmitActionLabel('Entwurf schreiben lassen')->icon('heroicon-o-sparkles')->color('gray')
                ->recht(Recht::JahresberichtErstellen)->hidden($ohneJahr)
                ->disabled(fn (): bool => $jahresberichte->kiNichtMoeglich(now()->toDateString()) !== null || $this->stand()?->ki_status === 'angefordert')
                ->tooltip(fn (): ?string => $jahresberichte->kiNichtMoeglich(now()->toDateString()))
                ->requiresConfirmation()
                ->modalDescription(fn (): string => 'Die Kennzahlen des Jahres (nur Summen und Anzahlen, keine Namen) gehen an '
                    .$jahresberichte->textmodell(now()->toDateString())?->verfahren()
                    .'. Der Entwurf erscheint rechts neben dem Text und ersetzt ihn erst, wenn du ihn übernimmst.')
                ->action(function () use ($jahresberichte): void {
                    try {
                        $jahresberichte->kiAnfordern((int) $this->gewaehltesJahr(), now()->toDateString());
                    } catch (\DomainException $e) {
                        Notification::make()->warning()->title('Kein Entwurf')->body($e->getMessage())->send();

                        return;
                    }
                    Notification::make()->success()->title('Der Entwurf wird geschrieben')->body('Das dauert Sekunden bis wenige Minuten.')->send();
                }),
            Action::make('uebernehmen')->label('Entwurf übernehmen')->icon('heroicon-o-arrow-left-circle')->color('gray')
                ->recht(Recht::JahresberichtErstellen)
                ->visible(fn (): bool => $this->stand()?->ki_status === 'fertig')
                ->requiresConfirmation()
                ->modalDescription('Der Entwurf ersetzt den Text im Eingabefeld. Der bisherige gespeicherte Text bleibt im Änderungsprotokoll.')
                ->action(function () use ($jahresberichte): void {
                    $jahresberichte->entwurfUebernehmen((int) $this->gewaehltesJahr());
                    $this->laden();
                }),
            Action::make('pdf')->label('PDF')->icon('heroicon-o-document')->color('gray')
                ->recht(Recht::JahresberichtErstellen)->hidden($ohneJahr)
                ->action(fn (): ?StreamedResponse => $this->pdf()),
            Action::make('ablegen')->label('Als Dokument ablegen')->icon('heroicon-o-archive-box-arrow-down')->color('gray')
                ->recht(Recht::JahresberichtErstellen)->hidden($ohneJahr)
                ->requiresConfirmation()
                ->modalDescription('Der gespeicherte Text und die Kennzahlen von heute werden als Dokument „Jahresbericht“ abgelegt und bleiben so unverändert erhalten.')
                ->action(function () use ($jahresberichte): void {
                    if ($this->geaendert()) {
                        Notification::make()->warning()->title('Bitte zuerst speichern')->body('Im Textfeld stehen ungespeicherte Änderungen.')->send();

                        return;
                    }
                    try {
                        $jahresberichte->ablegen((int) $this->gewaehltesJahr(), now()->toDateString());
                    } catch (\DomainException|\RuntimeException $e) {
                        Notification::make()->danger()->title('Nicht abgelegt')->body($e->getMessage())->send();

                        return;
                    }
                    Notification::make()->success()->title('Als Dokument abgelegt')->send();
                }),
        ];
    }

    private function pdf(): ?StreamedResponse
    {
        $jahr = $this->gewaehltesJahr();
        if ($jahr === null) {
            return null;
        }
        if ($this->geaendert()) {
            Notification::make()->warning()->title('Bitte zuerst speichern')->body('Das PDF enthält den gespeicherten Text.')->send();

            return null;
        }
        try {
            $inhalt = app(Jahresberichte::class)->pdf($jahr, now()->toDateString());
        } catch (\RuntimeException $e) {
            Notification::make()->danger()->title('Das PDF ließ sich nicht erzeugen')->body($e->getMessage())->send();

            return null;
        }
        $name = "jahresbericht-{$jahr}.pdf";
        app(Berichtsausgabe::class)->protokollieren('jahresbericht', (string) $jahr, 'pdf', $name, $inhalt);

        return response()->streamDownload(function () use ($inhalt): void {
            echo $inhalt;
        }, $name, ['Content-Type' => 'application/pdf']);
    }
}
