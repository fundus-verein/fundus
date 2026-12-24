<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Bereiche\Mitglieder;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Mitglieder\Massenaenderungen;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/** Vorschau und Ergebnis einer Massenänderung (Fachkonzept 6.4, I69). Geöffnet aus der Mitgliederliste. */
final class Massenaenderungsseite extends Listenseite
{
    protected static ?string $cluster = Mitglieder::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Massenänderung';

    protected static ?string $slug = 'massenaenderung';

    #[Locked]
    #[Url]
    public ?int $aenderung = null;

    protected static array $rechte = [Recht::MitgliedAendern];

    public function mount(): void
    {
        abort_if($this->aenderung === null || app(Massenaenderungen::class)->lesen($this->aenderung) === null, 404);
    }

    public function getTitle(): string
    {
        return (string) $this->kopf()->beschreibung;
    }

    public function getSubheading(): string
    {
        $k = $this->kopf();

        return 'Gilt ab '.Anzeige::datum((string) $k->gilt_ab).' · Auswahl: '.$k->auswahl.' · '.$k->trefferzahl.' markiert'
            .($k->ausgefuehrt_am === null ? ' · Vorschau, noch nichts geändert' : ' · ausgeführt am '.date('d.m.Y H:i', (int) strtotime((string) $k->ausgefuehrt_am)));
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Massenaenderungen::class)->positionen((int) $this->aenderung))->mapWithKeys(fn (\stdClass $p): array => [(string) $p->id => ['was' => self::was($p)] + (array) $p]))
            ->columns([
                Spalte::partner('name', 'Mitglied'),
                TextColumn::make('alt')->label('Bisher')->placeholder('–'),
                TextColumn::make('neu')->label('Neu')->placeholder('–'),
                Spalte::text('was', 'Ergebnis'),
            ])
            ->headerActions([
                Action::make('zurueck')->label('Mitgliederliste')->icon('heroicon-o-arrow-left')->color('gray')->url(Mitgliederliste::getUrl()),
                Action::make('ausfuehren')->label('Ausführen')->icon('heroicon-o-check')->recht(Recht::MitgliedAendern)
                    ->visible(fn (): bool => $this->kopf()->ausgefuehrt_am === null)
                    ->requiresConfirmation()
                    ->modalDescription('Geändert werden alle Zeilen ohne Hindernis. Jede Änderung gilt ab dem angegebenen Tag und steht einzeln im Änderungsprotokoll.')
                    ->action(function (): void {
                        $zahlen = ['geaendert' => 0, 'uebersprungen' => 0, 'fehler' => 0];
                        if ($this->regelnBeachten(function () use (&$zahlen): void {
                            $zahlen = app(Massenaenderungen::class)->ausfuehren((int) $this->aenderung);
                        })) {
                            Notification::make()->success()->title("{$zahlen['geaendert']} geändert, {$zahlen['uebersprungen']} übersprungen, {$zahlen['fehler']} nicht möglich")->send();
                            $this->flushCachedTableRecords();
                        }
                    }),
            ]));
    }

    private static function was(\stdClass $p): string
    {
        return match (true) {
            $p->ergebnis === 'geaendert' => 'geändert',
            $p->ergebnis === 'fehler' => 'nicht möglich: '.$p->fehler,
            $p->hindernis !== null => 'bleibt: '.$p->hindernis,
            $p->ergebnis === 'uebersprungen' => 'übersprungen',
            default => 'wird geändert',
        };
    }

    private function kopf(): \stdClass
    {
        return app(Massenaenderungen::class)->lesen((int) $this->aenderung) ?? abort(404);
    }
}
