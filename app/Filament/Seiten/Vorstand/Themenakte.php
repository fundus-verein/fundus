<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Auswahlfeld;
use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Concerns\MeldetRegelverstoesse;
use App\Filament\Concerns\ZeigtDokument;
use App\Filament\Wiedervorlagedialog;
use App\Vorstand\Themen;
use App\Vorstand\Vorstandsmail;
use App\Wiedervorlagen\Bezug;
use App\Wiedervorlagen\Wiedervorlagen;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/** Ein Thema mit seinen Beiträgen und Aufgaben (Fachkonzept 12.2). */
final class Themenakte extends Page
{
    use MeldetRegelverstoesse;
    use ZeigtDokument;

    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'themen/akte';

    protected string $view = 'filament.seiten.themenakte';

    #[Locked]
    #[Url]
    public ?int $thema = null;

    public static function canAccess(): bool
    {
        return Vorstandsmail::darf();
    }

    public function mount(): void
    {
        abort_if($this->thema === null || app(Themen::class)->lesen($this->thema) === null, 404);
    }

    public function getTitle(): string
    {
        return (string) $this->kopf()->titel;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['t' => $this->kopf(), 'beitraege' => app(Themen::class)->beitraege((int) $this->thema), 'aufgaben' => app(Wiedervorlagen::class)->liste('jede', bezug: Bezug::Thema, bezugId: (int) $this->thema)];
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        $offen = fn (): bool => $this->kopf()->geschlossen_am === null;
        $gesperrt = fn (): bool => ! Vorstandsmail::darf();

        return [
            Action::make('beitrag')->label('Beitrag schreiben')->icon('heroicon-o-chat-bubble-left-ellipsis')->visible($offen)->disabled($gesperrt)
                ->schema([
                    Textarea::make('text')->label('Beitrag')->required()->rows(6)->maxLength(10000),
                    Auswahlfeld::dokument('dokument', 'Anhang (Dokument)'),
                    Select::make('benachrichtigen')->label('Per E-Mail hinweisen')->multiple()->options(fn (): array => Vorstandsmail::konten()),
                ])
                ->modalDescription('Ein Beitrag lässt sich danach nicht mehr ändern.')->modalSubmitActionLabel('Schreiben')
                ->action(fn (array $data) => $this->speichern(fn () => app(Themen::class)->beitrag((int) $this->thema, (string) $data['text'], filled($data['dokument'] ?? null) ? (int) $data['dokument'] : null, array_values(array_map(intval(...), $data['benachrichtigen'] ?? []))))),
            Wiedervorlagedialog::aktion(Bezug::Thema, fn (): ?int => $this->thema, fn (callable $schritt, string $erfolg): bool => $this->speichern($schritt, $erfolg))->label('Aufgabe')->visible($offen),
            Action::make('schliessen')->label('Schließen …')->modalSubmitActionLabel('Thema schließen')->icon('heroicon-o-lock-closed')->color('gray')->visible($offen)->disabled($gesperrt)
                ->schema([Textarea::make('ergebnis')->label('Ergebnis (optional)')->rows(3)])->modalDescription('Danach sind keine Beiträge mehr möglich.')
                ->action(fn (array $data) => $this->speichern(fn () => app(Themen::class)->schliessen((int) $this->thema, $data['ergebnis'] ?? null))),
        ];
    }

    private function kopf(): \stdClass
    {
        return app(Themen::class)->lesen((int) $this->thema) ?? abort(404);
    }
}
