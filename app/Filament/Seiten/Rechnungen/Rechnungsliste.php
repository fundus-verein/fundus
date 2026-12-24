<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Rechnungen;

use App\Filament\Auswahlfeld;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Betragsfeld;
use App\Filament\Concerns\ZeigtDokument;
use App\Filament\Listenseite;
use App\Filament\Querverweise;
use App\Filament\Seiten\BeitraegeUndLastschrift\Zahlungseingangsliste;
use App\Filament\Seiten\Mitglieder\PartnerAnlegen;
use App\Filament\Tabelle\FiltertNachPartner;
use App\Filament\Tabelle\NachPartner;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Tabelle\Spalte;
use App\Kassenbuch\Betrag;
use App\Kommunikation\Dokumentversand;
use App\Rechnungen\Leistungsarten;
use App\Rechnungen\Rechnungen;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Reiter „Rechnungen“ (Fachkonzept 7.9, I22). */
final class Rechnungsliste extends Listenseite implements FiltertNachPartner
{
    use NachPartner;
    use ZeigtDokument;

    protected static ?string $cluster = BeitraegeUndLastschrift::class;

    protected static ?string $navigationLabel = 'Rechnungen';

    protected static ?string $title = 'Rechnungen';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'rechnungen';

    protected static array $rechte = [Recht::KassenbuchEinzelnSehen];

    public function getSubheading(): string
    {
        return app(Rechnungen::class)->gesperrt(now()->toDateString()) ?? 'Preise netto. Eine falsche Rechnung wird storniert und neu gestellt. Eine XRechnung bitte vor dem Versand mit einem Prüfprogramm kontrollieren.';
    }

    protected function getHeaderActions(): array
    {
        $heute = now()->toDateString();

        return [
            Action::make('stellen')->label('Rechnung stellen')->icon('heroicon-o-plus')->recht(Recht::KassenbuchBuchen)
                ->schema([
                    // Rechnungen gehen meist an Firmen, Schulen oder Vereine: Organisation vorgewählt
                    PartnerAnlegen::an(Auswahlfeld::partner('partner', 'Empfänger')->required(), Recht::KassenbuchBuchen, fn (): array => ['organisation' => true]),
                    DatePicker::make('von')->label('Leistung von')->required()->default($heute),
                    DatePicker::make('bis')->label('bis')->required()->default($heute),
                    TextInput::make('leitweg')->label('Leitweg-ID (öffentliche Auftraggeber)')->maxLength(60),
                    Repeater::make('positionen')->label('Positionen')->addActionLabel('Position hinzufügen')->required()->minItems(1)->columns(4)->schema([
                        Select::make('leistungsart')->label('Leistungsart')->required()->options(fn (): array => app(Leistungsarten::class)->auswahl($heute)),
                        TextInput::make('text')->label('Text')->required()->maxLength(200),
                        TextInput::make('menge')->label('Menge')->required()->numeric()->minValue(0.01)->default(1),
                        Betragsfeld::make('einzelpreis', 'Einzelpreis netto')->required(),
                    ])->columnSpanFull(),
                ])
                ->action(fn (array $data) => $this->speichern(fn () => app(Rechnungen::class)->stellen((int) $data['partner'], (string) $data['von'], (string) $data['bis'],
                    array_values(array_map(fn (array $p): array => ['leistungsart' => (int) $p['leistungsart'], 'text' => (string) $p['text'], 'menge' => (string) $p['menge'], 'einzelpreis' => (string) $p['einzelpreis']], (array) $data['positionen'])),
                    $data['leitweg'] ?? null), 'Rechnung gestellt')),
            Action::make('lauf')->label('Rechnungslauf')->modalSubmitActionLabel('Rechnungen stellen')->icon('heroicon-o-queue-list')->color('gray')->recht(Recht::KassenbuchBuchen)
                ->modalDescription('Leistungsvereinbarungen, die im laufenden Geschäftsjahr gelten und noch keine Rechnung haben. Alle oder keine.')
                ->schema([CheckboxList::make('vereinbarungen')->label('Rechnungen stellen für')->required()->bulkToggleable()
                    ->options(fn (): array => collect(app(Rechnungen::class)->laufvorschau($this->jahr()))->mapWithKeys(fn (array $z): array => [$z['vereinbarung_id'] => $z['name'].': '.$z['beschreibung'].', '.Anzeige::euro($z['betrag']).' netto'])->all())])
                ->action(fn (array $data) => $this->speichern(fn () => app(Rechnungen::class)->lauf($this->jahr(), array_values(array_map(intval(...), (array) $data['vereinbarungen']))), 'Rechnungen gestellt')),
        ];
    }

    /** @param  array<string, mixed>  $record */
    private static function zahlungUrl(array $record): ?string
    {
        return match (true) {
            $record['zahlung_buchung_id'] !== null => Querverweise::buchung((int) $record['zahlung_buchung_id']),
            $record['zahlung_umsatz_id'] !== null => Querverweise::kontoumsatz((int) $record['zahlung_umsatz_id']),
            default => null,
        };
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Rechnungen::class)->liste())->mapWithKeys(fn (\stdClass $r): array => [(string) $r->id => ['stand' => match (true) {
                $r->storno_von !== null => 'Stornorechnung',
                (bool) $r->storniert => 'storniert',
                Betrag::cent((string) $r->offen) <= 0 => 'bezahlt',
                $r->faellig_am < now()->toDateString() => 'überfällig',
                default => 'offen',
            }] + (array) $r]))
            ->columns([
                TextColumn::make('nummer')->label('Nummer'),
                Spalte::datum('rechnungsdatum', 'Datum'),
                Spalte::partner('name', 'Empfänger'),
                Spalte::geld('brutto', 'Betrag'),
                Spalte::datum('faellig_am', 'Fällig'),
                Spalte::status('stand', 'Stand')->color(fn (string $state): string => match ($state) {
                    'bezahlt' => 'success', 'überfällig' => 'danger', 'offen' => 'warning', default => 'gray',
                })
                    // Wann bezahlt, mit Sprung zur Buchung (V10, 6.12.2026)
                    ->description(fn (array $record): ?string => $record['bezahlt_am'] === null ? null : 'Zahlung '.Anzeige::datum((string) $record['bezahlt_am'])),
            ])
            ->recordActions([
                Action::make('zahlung')->label('Zahlung')->icon('heroicon-o-banknotes')->link()->color('gray')
                    ->visible(fn (array $record): bool => self::zahlungUrl($record) !== null)
                    ->url(fn (array $record): ?string => self::zahlungUrl($record)),
                Action::make('zuordnen')->label('Zahlung suchen')->icon('heroicon-o-magnifying-glass')->link()->color('gray')
                    ->visible(fn (array $record): bool => in_array($record['stand'], ['offen', 'überfällig'], true) && Zahlungseingangsliste::canAccess())
                    ->url(fn (array $record): ?string => Querverweise::nurPartner(Zahlungseingangsliste::class, (int) $record['partner_id'])),
                // Im Fundus-Betrachter über der Liste statt im neuen Tab bzw. als Download; die XML zeigt sich dort lesbar
                // (4.12.2026, B3/B4). Herunterladen geht im Fenster.
                Action::make('pdf')->label('PDF')->icon('heroicon-o-document')->link()
                    ->action(fn (array $record) => $this->dokumentZeigen((int) $record['dokument_id'], false)),
                Action::make('xml')->label('XML')->icon('heroicon-o-code-bracket')->link()->color('gray')
                    ->visible(fn (array $record): bool => $record['xml_dokument_id'] !== null)
                    ->action(fn (array $record) => $this->dokumentZeigen((int) $record['xml_dokument_id'], false)),
                Action::make('versenden')->label('Versenden')->icon('heroicon-o-paper-airplane')->link()->recht(Recht::KassenbuchBuchen)->requiresConfirmation()
                    ->modalDescription(fn (array $record): string => (Dokumentversand::versendet((int) $record['dokument_id']) ? 'Wurde schon verschickt oder liegt im Ausgang. ' : '').'Legt die Rechnung (ZUGFeRD-PDF) mit dem Text der Vorlage „Rechnung“ in den Ausgang. Verlangt der Empfänger eine XRechnung, bitte die XML auf seinem Weg übermitteln.')
                    ->action(fn (array $record) => $this->speichern(fn () => app(Dokumentversand::class)->inAusgang((int) $record['partner_id'], 'rechnung', [(int) $record['dokument_id']]), 'Im Ausgang')),
                Action::make('stornieren')->label('Stornieren …')->icon('heroicon-o-x-mark')->link()->color('danger')->recht(Recht::KassenbuchBuchen)
                    ->visible(fn (array $record): bool => $record['storno_von'] === null && ! $record['storniert'])
                    ->modalDescription('Es entsteht eine Stornorechnung in voller Höhe; die Forderung wird ausgeglichen.')
                    ->schema([Begruendungsfeld::grund()])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Rechnungen::class)->stornieren((int) $record['id'], (string) $data['grund']), 'Stornorechnung erstellt')),
            ])
            // Nach einem Rechnungslauf alle markierten verschicken (8.12.2026)
            ->toolbarActions([
                Sammelaktion::jeZeile('alleVersenden', 'Versenden', ['Rechnung', 'Rechnungen'], 'in den Ausgang gelegt', fn (array $z) => match (true) {
                    Dokumentversand::versendet((int) $z['dokument_id']) => Sammelaktion::ueberspringen('schon verschickt oder im Ausgang'),
                    default => app(Dokumentversand::class)->inAusgang((int) $z['partner_id'], 'rechnung', [(int) $z['dokument_id']]),
                }, fn (array $z): string => (string) $z['nummer'])->icon('heroicon-o-paper-airplane')->recht(Recht::KassenbuchBuchen)
                    ->requiresConfirmation()->modalDescription('Legt je markierter Rechnung das ZUGFeRD-PDF mit dem Text der Vorlage „Rechnung“ in den Ausgang. Schon verschickte bleiben aus; einzeln geht ein zweiter Versand über die Zeile.'),
            ])
            ->emptyStateHeading('Noch keine Rechnungen'));
    }

    private function jahr(): string
    {
        return (string) DB::table('geschaeftsjahr')->whereRaw('zeitraum @> ?::date', [now()->toDateString()])->value('bezeichnung');
    }
}
