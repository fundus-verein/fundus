<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Berichte;

use App\Berichte\Bericht;
use App\Berichte\Berichtsausgabe;
use App\Berichte\Pruefzeitraum;
use App\Berichte\Steuerauswertung;
use App\Filament\Bereiche\Berichte;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/**
 * Reiter „Steuer“ (Fachkonzept 10.14, 16): Einnahmen-Ausgaben-Rechnung je Sphäre mit Vorjahren, Vermögen,
 * steuerliche Grenzen und Korrekturen. Das ist die Vorlage für die Steuererklärung (Anlage Gem) und der
 * Finanzteil des Jahresberichts. Kassenprüfer sehen nur Geschäftsjahre ihres Prüfungszeitraums.
 */
final class Steuerseite extends Page
{
    use Berichtsknoepfe;

    protected static ?string $cluster = Berichte::class;

    protected static ?string $navigationLabel = 'Steuer und Finanzen';

    protected static ?string $title = 'Steuer und Finanzen';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'steuer';

    protected string $view = 'filament.seiten.berichte.bericht';

    /** ID des Geschäftsjahres */
    #[Url]
    public ?int $jahr = null;

    public static function canAccess(): bool
    {
        return Gate::allows(Recht::FinanzenSummenSehen->value);
    }

    /** @return list<\stdClass> erlaubte Geschäftsjahre, das jüngste zuerst */
    public function jahre(): array
    {
        return app(Pruefzeitraum::class)->geschaeftsjahre((int) Auth::id(), Recht::FinanzenSummenSehen, $this->heute());
    }

    /**
     * Das gewählte Geschäftsjahr und bis zu zwei erlaubte Vorjahre, das älteste zuerst.
     *
     * @return list<\stdClass>
     */
    public function gewaehlteJahre(): array
    {
        $jahre = $this->jahre();
        $gewaehlt = array_find($jahre, fn (\stdClass $j): bool => (int) $j->id === $this->jahr) ?? Pruefzeitraum::vorgabe($jahre, $this->heute());
        $index = (int) array_search($gewaehlt, $jahre, true);

        return array_reverse(array_slice($jahre, $index, 3));
    }

    protected function bericht(): Bericht
    {
        $jahre = $this->gewaehlteJahre();
        if ($jahre === []) {
            throw new \DomainException('Für deinen Prüfungszeitraum gibt es kein Geschäftsjahr.');
        }

        return app(Steuerauswertung::class)->bericht($jahre);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['bericht' => $this->gewaehlteJahre() === [] ? null : $this->bericht()];
    }

    protected function getHeaderActions(): array
    {
        $gewaehlt = function (): ?\stdClass {
            $jahre = $this->gewaehlteJahre();

            return $jahre === [] ? null : $jahre[array_key_last($jahre)];
        };

        return [
            Action::make('jahr')->label(fn (): string => 'Geschäftsjahr: '.($gewaehlt()->bezeichnung ?? '–'))->icon('heroicon-o-calendar')->color('gray')
                ->schema([Select::make('jahr')->label('Geschäftsjahr')->required()
                    ->options(fn (): array => array_column(array_map(fn (\stdClass $j): array => (array) $j, $this->jahre()), 'bezeichnung', 'id'))])
                ->vorbelegen(fn (): array => ['jahr' => $gewaehlt()?->id])
                ->action(function (array $data): void {
                    $this->jahr = (int) $data['jahr'];
                }),
            $this->ausgabeKnoepfe(Recht::FinanzenSummenSehen)->hidden(fn (): bool => $gewaehlt() === null),
            Action::make('ablegen')->label('Als Dokument ablegen')->icon('heroicon-o-archive-box-arrow-down')->color('gray')
                ->recht(Recht::JahresberichtErstellen)
                ->hidden(fn (): bool => $gewaehlt() === null)
                ->requiresConfirmation()
                ->modalDescription('Das PDF wird mit dem heutigen Stand als Dokument „Finanzbericht“ abgelegt und bleibt so unverändert erhalten.')
                ->action(function (): void {
                    $ausgabe = app(Berichtsausgabe::class);
                    try {
                        $bericht = $this->bericht();
                        $ausgabe->ablegen($bericht, $ausgabe->pdf($bericht, $this->heute()), 'finanzbericht', $this->heute());
                    } catch (\DomainException|\RuntimeException $e) {
                        Notification::make()->danger()->title('Nicht abgelegt')->body($e->getMessage())->send();

                        return;
                    }
                    Notification::make()->success()->title('Als Dokument abgelegt')->send();
                }),
        ];
    }
}
