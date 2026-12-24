<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Spenden;

use App\Filament\Auswahlfeld;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Spenden;
use App\Filament\Concerns\ZeigtDokument;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Seiten\Mitglieder\PartnerAnlegen;
use App\Filament\Tabelle\FiltertNachPartner;
use App\Filament\Tabelle\NachPartner;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Tabelle\Spalte;
use App\Kommunikation\Dokumentversand;
use App\Protokoll\Erfassung;
use App\Spenden\Zuwendungsbestaetigungen;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/** Reiter „Bestätigungen“ (Fachkonzept 9.2; I10, I29, I39, I49). */
final class Bestaetigungsliste extends Listenseite implements FiltertNachPartner
{
    use NachPartner;
    use ZeigtDokument;
    use ZeigtZaehler;

    protected static ?string $cluster = Spenden::class;

    protected static ?string $navigationLabel = 'Bestätigungen';

    protected static ?string $title = 'Zuwendungsbestätigungen';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'bestaetigungen';

    protected static array $rechte = [Recht::KassenbuchEinzelnSehen];

    public function getSubheading(): string
    {
        return app(Zuwendungsbestaetigungen::class)->gesperrt(now()->toDateString()) ?? 'Auf Papier mit eigenhändiger Unterschrift, elektronisch nur nach Anzeige beim Finanzamt. Bis 300 € genügt meist der Kontoauszug.';
    }

    protected function getHeaderActions(): array
    {
        $jahr = (int) now()->format('Y') - 1;
        $gesperrt = fn (): ?string => app(Zuwendungsbestaetigungen::class)->gesperrt(now()->toDateString());

        return [
            Action::make('sammel')->label('Sammelbestätigung')->modalSubmitActionLabel('Sammelbestätigung ausstellen')->icon('heroicon-o-document-plus')->recht(Recht::KassenbuchBuchen, hindernis: $gesperrt)
                ->schema([
                    PartnerAnlegen::an(Auswahlfeld::partner('partner', 'Empfänger')->required(), Recht::KassenbuchBuchen),
                    TextInput::make('jahr')->label('Kalenderjahr')->integer()->required()->default($jahr),
                    Textarea::make('entscheidung')->label('Bei abweichendem Kontoinhaber: warum an diese Person')->rows(2),
                ])
                ->action(fn (array $data) => $this->speichern(fn () => app(Zuwendungsbestaetigungen::class)->sammeln((int) $data['partner'], (int) $data['jahr'], $data['entscheidung'] ?? null), 'Ausgestellt')),
            Action::make('jahreslauf')->label('Jahreslauf '.$jahr)->modalSubmitActionLabel('Bestätigungen ausstellen')->icon('heroicon-o-queue-list')->color('gray')->recht(Recht::KassenbuchBuchen, hindernis: $gesperrt)
                ->modalDescription('Wer im Vorjahr gespendet hat. Personen mit abweichendem Kontoinhaber fehlen hier und werden einzeln entschieden.')
                ->schema([CheckboxList::make('partner')->label('Ausstellen für')->required()->bulkToggleable()
                    ->options(fn (): array => collect(app(Zuwendungsbestaetigungen::class)->jahresvorschau($jahr))->where('hinweis', null)
                        ->mapWithKeys(fn (array $p): array => [$p['partner_id'] => $p['name'].': '.$p['anzahl'].' Zuwendungen, '.Anzeige::euro($p['summe'])])->all())])
                ->action(function (array $data) use ($jahr): void {
                    $this->speichern(function () use ($data, $jahr): void {
                        foreach ((array) $data['partner'] as $partner) {
                            app(Zuwendungsbestaetigungen::class)->sammeln((int) $partner, $jahr);
                        }
                    }, count((array) $data['partner']).' Bestätigungen ausgestellt');
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Zuwendungsbestaetigungen::class)->liste())->mapWithKeys(fn (\stdClass $b): array => [(string) $b->id => [
                'stand' => $b->storniert_am !== null ? 'storniert' : ($b->berichtigen ? 'zu berichtigen' : 'gültig')] + (array) $b]))
            ->columns([
                TextColumn::make('nummer')->label('Nummer'),
                Spalte::datum('ausgestellt_am', 'Ausgestellt')
                    // Wer ausgestellt und wer storniert hat, mit der Entscheidung bei abweichendem Kontoinhaber (Abgleich „Daten ohne Anzeige“)
                    ->erlaeuterung(fn (array $record): string => implode("\n", array_filter([
                        Erfassung::vermerk('Ausgestellt', $record['ausgestellt_von'] ?? null, $record['ausgestellt_am'], $record['entscheidung'] ?? null),
                        ($record['storniert_am'] ?? null) === null ? null : Erfassung::vermerk('Storniert', $record['storniert_von'] ?? null, $record['storniert_am'], $record['storno_grund'] ?? null),
                    ]))),
                Spalte::partner('name', 'Empfänger'),
                TextColumn::make('art')->label('Art')->formatStateUsing(fn (string $state): string => Zuwendungsbestaetigungen::ARTEN[$state]),
                Spalte::geld('betrag', 'Betrag'),
                Spalte::status('stand', 'Stand')->color(fn (string $state): string => match ($state) {
                    'gültig' => 'success', 'storniert' => 'gray', default => 'danger',
                }),
                Spalte::kurz('storno_grund', 'Storno'),
            ])
            ->recordActions([
                // Im Fundus-Betrachter über der Liste statt im neuen Tab (4.12.2026, B4)
                Action::make('pdf')->label('PDF')->icon('heroicon-o-document')->link()
                    ->visible(fn (array $record): bool => $record['dokument_id'] !== null)
                    ->action(fn (array $record) => $this->dokumentZeigen((int) $record['dokument_id'], false)),
                Action::make('versenden')->label('Versenden')->icon('heroicon-o-paper-airplane')->link()->recht(Recht::KassenbuchBuchen)
                    ->visible(fn (array $record): bool => $record['form'] === 'elektronisch' && $record['storniert_am'] === null)->requiresConfirmation()
                    ->modalDescription(fn (array $record): string => (Dokumentversand::versendet((int) $record['dokument_id']) ? 'Wurde schon verschickt oder liegt im Ausgang. ' : '').'Legt die Bestätigung mit Begleitschreiben in den Ausgang.')
                    ->action(fn (array $record) => $this->speichern(fn () => app(Zuwendungsbestaetigungen::class)->versenden((int) $record['id']), 'Im Ausgang')),
                Action::make('stornieren')->label('Stornieren …')->icon('heroicon-o-x-mark')->link()->color('danger')->recht(Recht::KassenbuchBuchen)
                    ->visible(fn (array $record): bool => $record['storniert_am'] === null)
                    ->modalDescription('Das Original bitte zurückfordern. Danach lassen sich die Zuwendungen neu bestätigen.')
                    ->schema([Begruendungsfeld::grund()])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Zuwendungsbestaetigungen::class)->stornieren((int) $record['id'], (string) $data['grund']))),
            ])
            // Nach dem Jahreslauf alle elektronischen auf einmal verschicken (8.12.2026)
            ->toolbarActions([
                Sammelaktion::jeZeile('alleVersenden', 'Versenden', ['Bestätigung', 'Bestätigungen'], 'in den Ausgang gelegt', fn (array $z) => match (true) {
                    $z['storniert_am'] !== null => Sammelaktion::ueberspringen('storniert'),
                    $z['form'] !== 'elektronisch' => Sammelaktion::ueberspringen('auf Papier, bitte drucken und unterschreiben'),
                    Dokumentversand::versendet((int) $z['dokument_id']) => Sammelaktion::ueberspringen('schon verschickt oder im Ausgang'),
                    default => app(Zuwendungsbestaetigungen::class)->versenden((int) $z['id']),
                }, fn (array $z): string => (string) $z['nummer'])->icon('heroicon-o-paper-airplane')->recht(Recht::KassenbuchBuchen)
                    ->requiresConfirmation()->modalDescription('Legt je markierter elektronischer Bestätigung das Begleitschreiben mit der Bestätigung in den Ausgang. Schon verschickte bleiben aus; einzeln geht ein zweiter Versand über die Zeile.'),
            ])
            ->emptyStateHeading('Noch keine Bestätigung ausgestellt'));
    }
}
