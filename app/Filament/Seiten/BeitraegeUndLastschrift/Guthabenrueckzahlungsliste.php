<?php

declare(strict_types=1);

namespace App\Filament\Seiten\BeitraegeUndLastschrift;

use App\Beitraege\Guthabenrueckzahlungen;
use App\Filament\Auswahlfeld;
use App\Filament\Bankfelder;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Betragsfeld;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Seiten\Kassenbuch\Ueberweisungsaktionen;
use App\Filament\Tabelle\FiltertNachPartner;
use App\Filament\Tabelle\NachPartner;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Tabelle\Spalte;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/** Guthaben zurückzahlen mit zweiter Person, auch an Erben (Fachkonzept 7.10, 6.2, I52). */
final class Guthabenrueckzahlungsliste extends Listenseite implements FiltertNachPartner
{
    use NachPartner;
    use ZeigtZaehler;

    protected static ?string $cluster = BeitraegeUndLastschrift::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Guthaben zurückzahlen';

    protected static ?string $slug = 'guthaben-rueckzahlung';

    protected static array $rechte = [Recht::KassenbuchBuchen, Recht::AuslagenFreigeben];

    public function table(Table $table): Table
    {
        $dienst = fn (): Guthabenrueckzahlungen => app(Guthabenrueckzahlungen::class);

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect($dienst()->liste())->mapWithKeys(fn (\stdClass $r): array => [(string) $r->id => (array) $r]))
            ->columns([
                Spalte::partner('name', 'Guthaben von')->description(fn (array $record): ?string => $record['an_erben'] ? 'an Erben' : null),
                Spalte::geld('betrag', 'Betrag'),
                TextColumn::make('kontoinhaber')->label('Kontoinhaber')->description(fn (array $record): string => trim(chunk_split((string) $record['iban'], 4, ' '))),
                TextColumn::make('von')->label('Beantragt von'),
                Spalte::status('stand', 'Stand')->color(fn (string $state): string => ['ausgezahlt' => 'success', 'abgelehnt' => 'gray', 'freigegeben' => 'info'][$state] ?? 'warning'),
                Spalte::text('abweichung', 'Meldung der Bank'),
            ])
            ->recordActions([
                Action::make('freigeben')->label('Freigeben')->icon('heroicon-o-check')->link()->recht(Recht::AuslagenFreigeben)->visible(fn (array $record): bool => $record['ergebnis'] === null)->requiresConfirmation()->modalDescription('Danach überweist die Kasse das Guthaben auf das angegebene Konto.')
                    ->action(fn (array $record) => $this->speichern(fn () => $dienst()->entscheiden((int) $record['id'], true))),
                Action::make('ablehnen')->label('Ablehnen …')->icon('heroicon-o-x-mark')->link()->color('danger')->recht(Recht::AuslagenFreigeben)->visible(fn (array $record): bool => $record['ergebnis'] === null)
                    ->schema([Begruendungsfeld::grund()])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->entscheiden((int) $record['id'], false, (string) $data['grund']))),
                Action::make('ausgezahlt')->label('Überwiesen …')->modalSubmitActionLabel('Als überwiesen vermerken')->icon('heroicon-o-banknotes')->link()->recht(Recht::KassenbuchBuchen)->visible(fn (array $record): bool => $record['stand'] === 'freigegeben')
                    ->schema(fn (array $record): array => [
                        Select::make('umsatz')->label('Kontoumsatz')->required()->searchable()->options($dienst()->umsatzauswahl((int) $record['id']))->erlaeuterung('Abbuchungen über genau diesen Betrag.'),
                        TextInput::make('abweichung')->label('Meldete die Bank einen abweichenden Namen?')->maxLength(200)->placeholder('leer = nein'),
                    ])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->ausgezahlt((int) $record['id'], (int) $data['umsatz'], $data['abweichung'] ?? null))),
            ])
            ->headerActions([
                ...Ueberweisungsaktionen::aktionen(),
                Action::make('beantragen')->label('Rückzahlung beantragen')->icon('heroicon-o-plus')->recht(Recht::KassenbuchBuchen)
                    ->schema([Grid::make(2)->schema([
                        Select::make('guthaben')->label('Guthaben')->required()->searchable()->options(fn (): array => $dienst()->guthabenauswahl()),
                        Betragsfeld::make('betrag', 'Betrag')->required(),
                        Bankfelder::kontoinhaber('', 'Kontoinhaber wie bei der Bank')->required(),
                        Bankfelder::iban()->required(),
                        Toggle::make('erben')->label('An Erben')->live()->erlaeuterung('Nur bei eingetragenem Sterbedatum und mit Erbschein oder Vollmacht über den Tod hinaus.'),
                        Auswahlfeld::dokument('nachweis', 'Nachweis (Dokument)')->visible(fn (Get $get): bool => (bool) $get('erben'))->required(fn (Get $get): bool => (bool) $get('erben')),
                    ])])
                    ->modalDescription('Eine zweite Person gibt frei, danach überweist die Kasse. Schon der Antrag bindet den Betrag.')->modalSubmitActionLabel('Beantragen')
                    ->action(fn (array $data) => $this->speichern(fn () => $dienst()->beantragen((int) $data['guthaben'], (string) $data['betrag'], (string) $data['kontoinhaber'], (string) $data['iban'], (bool) ($data['erben'] ?? false), filled($data['nachweis'] ?? null) ? (int) $data['nachweis'] : null))),
            ])
            // Mehrere Anträge auf einmal entscheiden (8.12.2026); die zweite Person prüft der Dienst je Antrag (I52)
            ->toolbarActions([
                Sammelaktion::jeZeile('alleFreigeben', 'Freigeben', ['Rückzahlung', 'Rückzahlungen'], 'freigegeben', fn (array $z) => $z['ergebnis'] !== null
                    ? Sammelaktion::ueberspringen('schon entschieden') : $dienst()->entscheiden((int) $z['id'], true))
                    ->icon('heroicon-o-check')->recht(Recht::AuslagenFreigeben)->requiresConfirmation()->modalDescription('Danach überweist die Kasse die Guthaben auf die angegebenen Konten. Schon entschiedene bleiben aus.'),
                Sammelaktion::jeZeile('alleAblehnen', 'Ablehnen …', ['Rückzahlung', 'Rückzahlungen'], 'abgelehnt', fn (array $z, array $data) => $z['ergebnis'] !== null
                    ? Sammelaktion::ueberspringen('schon entschieden') : $dienst()->entscheiden((int) $z['id'], false, (string) $data['grund']))
                    ->icon('heroicon-o-x-mark')->color('danger')->recht(Recht::AuslagenFreigeben)->schema([Begruendungsfeld::grund()]),
            ])
            ->emptyStateHeading('Keine Rückzahlungen'));
    }
}
