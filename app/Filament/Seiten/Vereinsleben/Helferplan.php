<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vereinsleben;

use App\Filament\Auswahlfeld;
use App\Filament\Bereiche\Vereinsleben;
use App\Filament\Listenseite;
use App\Filament\Seiten\Mitglieder\PartnerAnlegen;
use App\Filament\Tabelle\Spalte;
use App\Models\Dienst;
use App\Models\Veranstaltung;
use App\Veranstaltungen\Dienste;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * Helferplan einer Veranstaltung (Fachkonzept 14.2): Dienste mit Zeitfenster und Bedarf
 * („Kuchenstand 14 bis 16 Uhr, 3 Personen“), wer zugesagt hat, und was noch fehlt. Zusagen
 * erfasst vorerst die Verwaltung; das Eintragen im Portal und die Erinnerung vor dem Dienst
 * kommen mit Portal und Kommunikation. Kein eigener Reiter; geöffnet aus der Veranstaltungsliste.
 */
final class Helferplan extends Listenseite
{
    protected static ?string $cluster = Vereinsleben::class;

    protected static ?string $title = 'Helferplan';

    protected static ?string $slug = 'veranstaltungen/helfer';

    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public ?int $veranstaltung = null;

    public static function canAccess(): bool
    {
        return Veranstaltungsliste::canAccess();
    }

    public function getTitle(): string
    {
        return 'Helferplan: '.$this->veranstaltung()->bezeichnung;
    }

    public function getSubheading(): string
    {
        $v = $this->veranstaltung();

        return Veranstaltungsliste::zeitraum($v->beginn, $v->ende)
            .($v->dienste > 0 ? ' · '.($v->dienste_offen === 0 ? 'alle Dienste besetzt' : $v->dienste_offen.' Helfer fehlen') : '')
            .($v->abgesagt ? ' · abgesagt: '.$v->absagegrund : '');
    }

    public function table(Table $table): Table
    {
        $id = (int) $this->veranstaltung;

        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => Dienst::zurVeranstaltung($id, now()->toDateString()))
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('beginn')->orderBy('bezeichnung'))
            ->paginated(false)
            ->columns([
                TextColumn::make('beginn')->label('Zeit')
                    ->formatStateUsing(fn (Dienst $record): string => Veranstaltungsliste::zeitraum($record->beginn, $record->ende)),
                TextColumn::make('bezeichnung')->label('Dienst')->weight('medium'),
                TextColumn::make('besetzt')->label('Besetzt')->alignEnd()
                    ->formatStateUsing(fn (Dienst $record): string => $record->besetzt.' / '.$record->benoetigt)
                    ->color(fn (Dienst $record): string => $record->besetzt >= $record->benoetigt ? 'success' : 'danger'),
                Spalte::text('helfer', 'Helfer (✓ = erschienen)')
                    ->erlaeuterung(fn (Dienst $record): ?string => $record->erinnert === null ? null : 'Erinnert: '.$record->erinnert),
            ])
            ->recordActions([
                Action::make('eintragen')->label('Helfer eintragen')->icon('heroicon-o-user-plus')->iconButton()->recht(Recht::VeranstaltungenPlanen, 'Helfer eintragen')
                    ->modalHeading(fn (Dienst $record): string => 'Helfer eintragen: '.$record->bezeichnung)
                    ->schema([
                        PartnerAnlegen::an(Auswahlfeld::partner('partner_id', 'Wer')->required(), Recht::VeranstaltungenPlanen),
                        Textarea::make('bemerkung')->label('Bemerkung (optional)')->rows(2),
                    ])
                    ->modalSubmitActionLabel('Eintragen')
                    ->action(fn (array $data, Dienst $record) => $this->speichern(
                        fn () => app(Dienste::class)->zusagen($record->id, (int) $data['partner_id'], $data['bemerkung'] ?? null), 'Eingetragen',
                    )),
                Action::make('zusage')->label('Absage oder erschienen')->modalSubmitActionLabel('Speichern')->icon('heroicon-o-check-badge')->iconButton()->tooltip('Absage oder erschienen')
                    ->visible(fn (Dienst $record): bool => $record->besetzt > 0)
                    ->modalHeading(fn (Dienst $record): string => $record->bezeichnung)
                    ->schema(fn (Dienst $record): array => [
                        Grid::make(2)->schema([
                            Select::make('partner_id')->label('Helfer')->required()->options(Dienst::helfer($record->id)),
                            Radio::make('was')->label('Was')->required()->inline()
                                ->options(['erschienen' => 'erschienen', 'abgesagt' => 'abgesagt']),
                        ]),
                        Textarea::make('bemerkung')->label('Bemerkung (optional)')->rows(2),
                    ])
                    ->vorbelegen(['was' => 'erschienen'])
                    ->action(fn (array $data, Dienst $record) => $this->speichern(fn () => $data['was'] === 'abgesagt'
                        ? app(Dienste::class)->absagen($record->id, (int) $data['partner_id'], $data['bemerkung'] ?? null)
                        : app(Dienste::class)->erschienen($record->id, (int) $data['partner_id']))),
                // Bearbeiten-Aktionen sichtbar an der Zeile statt im ⋯-Menü (2.12.2026: Aktionen nicht verstecken), als
                // Symbole wie die übrigen Knöpfe der Zeile, damit sie einzeilig bleibt (UI-Leitbild: kompakt); Tooltip = Beschriftung, ohne Recht der Hinweis darauf
                ...array_map(fn (Action $aktion): Action => $aktion->iconButton()->tooltip($aktion->getTooltip() ?? $aktion->getLabel()), [
                    Action::make('aendern')->label('Ändern')->icon('heroicon-o-pencil')->link()->recht(Recht::VeranstaltungenPlanen)
                        ->schema(self::felder())
                        ->vorbelegen(fn (Dienst $record): array => $record->only(['bezeichnung', 'beginn', 'ende', 'benoetigt']))
                        ->action(fn (array $data, Dienst $record) => $this->speichern(fn () => app(Dienste::class)->aendern(
                            $record->id, (string) $data['bezeichnung'], (string) $data['beginn'], (string) $data['ende'], (int) $data['benoetigt'],
                        ))),
                    Action::make('streichen')->label('Streichen')->icon('heroicon-o-trash')->link()->color('danger')->recht(Recht::VeranstaltungenPlanen)
                        ->requiresConfirmation()
                        ->modalDescription('Der Dienst verschwindet aus dem Plan. Zusagen bleiben als Nachweis gespeichert; bitte die Helfer selbst informieren.')
                        ->action(fn (Dienst $record) => $this->speichern(fn () => app(Dienste::class)->streichen($record->id), 'Gestrichen')),
                ]),
            ])
            ->headerActions([
                Action::make('zurueck')->label('Alle Veranstaltungen')->icon('heroicon-o-arrow-left')->color('gray')
                    ->url(Veranstaltungsliste::getUrl()),
                Action::make('drucken')->label('Liste drucken')->icon('heroicon-o-printer')->color('gray')
                    ->url(fn (): string => Veranstaltungsdruck::getUrl(['veranstaltung' => $id, 'liste' => 'helfer']), true),
                Action::make('anlegen')->label('Dienst anlegen')->icon('heroicon-o-plus')
                    ->visible(fn (): bool => ! $this->veranstaltung()->abgesagt)
                    ->schema(self::felder())
                    ->vorbelegen(fn (): array => ['beginn' => $this->veranstaltung()->beginn, 'ende' => $this->veranstaltung()->ende, 'benoetigt' => 2])
                    ->modalSubmitActionLabel('Anlegen')
                    ->action(fn (array $data) => $this->speichern(fn () => app(Dienste::class)->anlegen(
                        $id, (string) $data['bezeichnung'], (string) $data['beginn'], (string) $data['ende'], (int) $data['benoetigt'],
                    ), 'Angelegt')),
            ])
            ->emptyStateHeading('Noch keine Dienste')
            ->emptyStateDescription('Zum Beispiel „Aufbau“, „Kuchenstand“, „Kasse“, „Abbau“, je mit Zeitfenster und Anzahl Personen.'));
    }

    /** @return list<Grid> */
    private static function felder(): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('bezeichnung')->label('Dienst')->required()->maxLength(200)->placeholder('z. B. Kuchenstand'),
                TextInput::make('benoetigt')->label('Benötigte Personen')->integer()->minValue(1)->maxValue(999)->required(),
                DateTimePicker::make('beginn')->label('Von')->required()->seconds(false),
                DateTimePicker::make('ende')->label('Bis')->required()->seconds(false)->after('beginn'),
            ]),
        ];
    }

    private function veranstaltung(): Veranstaltung
    {
        $v = $this->veranstaltung === null ? null : Veranstaltung::zumStichtag(now()->toDateString())->find($this->veranstaltung);
        abort_if($v === null, 404);

        return $v;
    }
}
