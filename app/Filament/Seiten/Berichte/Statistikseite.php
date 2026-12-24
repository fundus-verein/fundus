<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Berichte;

use App\Berichte\Bericht;
use App\Berichte\Pruefzeitraum;
use App\Berichte\Statistik;
use App\Filament\Bereiche\Berichte;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/**
 * Reiter „Statistik“ (Fachkonzept 16; Backlog 15): Mitglieder, Beiträge, Lastschrift, Förderungen und Vereinsleben,
 * drei Jahre nebeneinander. Jeder Teil erscheint nur mit seinem Leserecht. Kassenprüfer sehen nur Jahre ihres
 * Prüfungszeitraums (App\Berichte\Pruefzeitraum).
 */
final class Statistikseite extends Page
{
    use Berichtsknoepfe;

    /** Rechte, mit denen man die Seite sieht; das erste vorhandene bestimmt den Prüfungszeitraum */
    private const array RECHTE = [Recht::FinanzenSummenSehen, Recht::MitgliederSehen, Recht::AntraegeSehen, Recht::LastschriftSehen];

    protected static ?string $cluster = Berichte::class;

    protected static ?string $navigationLabel = 'Statistik';

    protected static ?string $title = 'Statistik';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'statistik';

    protected string $view = 'filament.seiten.berichte.bericht';

    #[Url]
    public ?int $jahr = null;

    public static function canAccess(): bool
    {
        return array_filter(self::RECHTE, fn (Recht $r): bool => Gate::allows($r->value)) !== [];
    }

    /** @var list<int>|null je Anfrage gemerkt: Knöpfe und Bericht fragen bis zu 18-mal (Messung 6.12.2026) */
    private ?array $jahreGemerkt = null;

    /** @return list<int> Jahre zur Auswahl, das jüngste zuerst */
    public function jahre(): array
    {
        return $this->jahreGemerkt ??= $this->jahreLesen();
    }

    /** @return list<int> */
    private function jahreLesen(): array
    {
        $erstes = (int) (DB::scalar("select min(extract(year from lower(gueltig)))::int from mitgliedschaft_status where status in ('aktiv', 'ruhend')")
            ?? date('Y'));
        $erstes = min($erstes, (int) (DB::scalar('select min(extract(year from lower(zeitraum)))::int from geschaeftsjahr') ?? date('Y')));
        $recht = array_values(array_filter(self::RECHTE, fn (Recht $r): bool => Gate::allows($r->value)))[0] ?? Recht::MitgliederSehen;

        return app(Pruefzeitraum::class)->kalenderjahre((int) Auth::id(), $recht, $this->heute(), range((int) date('Y'), $erstes));
    }

    public function gewaehltesJahr(): ?int
    {
        $jahre = $this->jahre();

        return in_array($this->jahr, $jahre, true) ? $this->jahr : ($jahre[0] ?? null);
    }

    protected function bericht(): Bericht
    {
        $jahr = $this->gewaehltesJahr() ?? throw new \DomainException('Für deinen Prüfungszeitraum gibt es kein Jahr.');

        return app(Statistik::class)->bericht($jahr, $this->heute(), [
            'mitglieder' => Gate::allows(Recht::MitgliederSehen->value),
            'beitraege' => Gate::allows(Recht::FinanzenSummenSehen->value),
            'lastschrift' => Gate::allows(Recht::LastschriftSehen->value),
            'spenden' => Gate::allows(Recht::FinanzenSummenSehen->value),
            'foerderungen' => Gate::allows(Recht::AntraegeSehen->value),
            'vereinsleben' => Gate::allows(Recht::MitgliederSehen->value) || Gate::allows(Recht::BeschluesseSehen->value),
        ]);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['bericht' => $this->gewaehltesJahr() === null ? null : $this->bericht()];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('jahr')->label(fn (): string => 'Jahr: '.($this->gewaehltesJahr() ?? '–'))->icon('heroicon-o-calendar')->color('gray')
                ->schema([Select::make('jahr')->label('Jahr')->required()
                    ->options(fn (): array => array_combine($this->jahre(), array_map('strval', $this->jahre())))])
                ->vorbelegen(fn (): array => ['jahr' => $this->gewaehltesJahr()])
                ->action(function (array $data): void {
                    $this->jahr = (int) $data['jahr'];
                }),
            $this->ausgabeKnoepfe(self::RECHTE[0])->hidden(fn (): bool => $this->gewaehltesJahr() === null),
        ];
    }
}
