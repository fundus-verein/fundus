<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vereinsleben;

use App\Filament\Bereiche\Vereinsleben;
use App\Veranstaltungen\Kalenderabos;
use App\Veranstaltungen\Kalendertermine;
use App\Veranstaltungen\Termin;
use App\Zugang\Recht;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/** Gemeinsame Monatsansicht von Veranstaltungen und Versammlungen (Fachkonzept 14.2). */
final class Kalender extends Page
{
    protected static ?string $cluster = Vereinsleben::class;

    protected static ?string $title = 'Kalender';

    protected static ?int $navigationSort = 11;

    protected static ?string $slug = 'kalender';

    protected string $view = 'filament.seiten.kalender';

    #[Url]
    public ?string $monat = null;

    public static function canAccess(): bool
    {
        return Veranstaltungsliste::canAccess() || Gate::allows(Recht::BeschluesseSehen->value);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('abonnieren')->label('Abonnieren')->icon('heroicon-o-rss')->color('gray')
                ->visible(fn (): bool => app(Kalenderabos::class)->eingeschaltet())
                ->modalHeading('Kalender abonnieren')
                ->modalDescription(fn (): string => 'Fundus erzeugt einen geheimen Link für Handy oder Outlook. Wer ihn hat, sieht Titel, Zeit und Ort der Termine, die du sehen darfst; gib ihn nicht weiter.'
                    .(app(Kalenderabos::class)->aktiv((int) Auth::id(), 'verwaltung') ? ' Dein bisheriger Link gilt danach nicht mehr.' : ''))
                ->modalSubmitActionLabel('Link erzeugen')
                ->extraModalFooterActions(fn (Action $action): array => app(Kalenderabos::class)->aktiv((int) Auth::id(), 'verwaltung')
                    ? [$action->makeModalSubmitAction('aboBeenden', ['beenden' => true])->label('Abo beenden')->color('danger')] : [])
                ->action(function (array $arguments): void {
                    if ($arguments['beenden'] ?? false) {
                        app(Kalenderabos::class)->beenden((int) Auth::id(), 'verwaltung');
                        Notification::make()->success()->title('Abo beendet')->send();

                        return;
                    }
                    $link = app(Kalenderabos::class)->neu((int) Auth::id(), 'verwaltung');
                    Notification::make()->success()->title('Dein Kalender-Link')->body('Nur jetzt sichtbar. Im Kalender als Abo (Internetkalender) eintragen: '.$link)->persistent()->send();
                }),
            Action::make('zurueck')->label('Voriger Monat')->icon('heroicon-o-chevron-left')->color('gray')->action(fn () => $this->blaettern(-1)),
            Action::make('heute')->label('Heute')->color('gray')->action(fn () => $this->monat = null),
            Action::make('weiter')->label('Nächster Monat')->icon('heroicon-o-chevron-right')->iconPosition('after')->color('gray')->action(fn () => $this->blaettern(1)),
        ];
    }

    public function getSubheading(): string
    {
        return $this->erster()->translatedFormat('F Y');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $ab = $this->erster()->startOfWeek();
        $bis = $this->erster()->endOfMonth()->endOfWeek();
        $termine = $this->termine($ab, $bis);
        $tage = [];
        for ($tag = $ab; $tag <= $bis; $tag = $tag->addDay()) {
            $datum = $tag->toDateString();
            $tage[] = ['datum' => $tag, 'imMonat' => $tag->month === $this->erster()->month, 'heute' => $datum === now()->toDateString(),
                'termine' => array_values(array_filter($termine, fn (array $t): bool => $t['ab'] <= $datum && $t['bis'] >= $datum))];
        }

        return ['wochen' => array_chunk($tage, 7)];
    }

    /** @return list<array{ab: string, bis: string, zeit: string, titel: string, url: string, art: string, abgesagt: bool}> */
    private function termine(CarbonImmutable $ab, CarbonImmutable $bis): array
    {
        return array_map(fn (Termin $t): array => ['ab' => substr($t->beginn, 0, 10), 'bis' => substr($t->ende ?? $t->beginn, 0, 10), 'zeit' => substr($t->beginn, 11, 5),
            'titel' => $t->titel, 'url' => $t->url, 'art' => $t->art, 'abgesagt' => $t->abgesagt], app(Kalendertermine::class)->verwaltung($ab, $bis));
    }

    private function erster(): CarbonImmutable
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $this->monat) === 1 ? CarbonImmutable::parse($this->monat.'-01') : CarbonImmutable::now()->startOfMonth();
    }

    private function blaettern(int $monate): void
    {
        $this->monat = $this->erster()->addMonthsNoOverflow($monate)->format('Y-m');
    }
}
