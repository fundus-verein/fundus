<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Datenschutz\Datenschutzvorfaelle;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Verwaltung;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Protokoll\Erfassung;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Reiter „Datenschutzvorfälle“ (Fachkonzept 17.8, I38). Melden darf jede Person mit Zugang; das Register sieht und
 * bewertet nur, wer Datenschutzanfragen bearbeitet (Datenschutz, Vorsitz). Alle anderen sehen nur den Knopf.
 */
final class Datenschutzvorfallliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Datenschutzvorfälle';

    protected static ?string $title = 'Datenschutzvorfälle';

    protected static ?int $navigationSort = 14;

    /** Reiter im Menü „Datenschutz“ rechts (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Datenschutz;

    protected static ?string $slug = 'datenschutzvorfaelle';

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    private static function bearbeitet(): bool
    {
        return Gate::allows(Recht::DatenschutzanfrageBearbeiten->value);
    }

    public function getSubheading(): string
    {
        return 'Daten in falschen Händen, verloren oder verändert? Bitte sofort melden: Bei einem Risiko muss die Aufsichtsbehörde binnen 72 Stunden Bescheid wissen.';
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('melden')->label('Vorfall melden')->icon('heroicon-o-exclamation-triangle')->color('danger')
            ->schema([
                DateTimePicker::make('kenntnis_seit')->label('Bekannt seit')->required()->seconds(false)->default(now()),
                Textarea::make('beschreibung')->label('Was ist passiert?')->required()->rows(4),
                Textarea::make('sofortmassnahmen')->label('Schon getan (Sofortmaßnahmen)')->rows(2),
            ])
            ->action(fn (array $data) => $this->speichern(fn () => app(Datenschutzvorfaelle::class)->melden((string) $data['kenntnis_seit'], (string) $data['beschreibung'], $data['sofortmassnahmen'] ?? null), 'Gemeldet'))];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components(self::bearbeitet() ? [EmbeddedTable::make()] : []);
    }

    public function table(Table $table): Table
    {
        $heute = now()->toDateString();
        $dienst = fn (): Datenschutzvorfaelle => app(Datenschutzvorfaelle::class);
        // Das Recht prüft jede Aktion, nicht nur die Anzeige: Die Seite selbst ist für alle offen
        $offen = fn (array $record): bool => self::bearbeitet() && $record['abgeschlossen_am'] === null;

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => self::bearbeitet()
                ? collect($dienst()->register())->mapWithKeys(fn (\stdClass $v): array => [(string) $v->id => (array) $v]) : collect())
            ->columns([
                Spalte::zeitpunkt('kenntnis_seit', 'Bekannt seit')
                    // Wer gemeldet und wer bewertet hat (Art. 33 Abs. 5 DSGVO; Abgleich „Daten ohne Anzeige“)
                    ->erlaeuterung(fn (array $record): string => implode("\n", array_filter([
                        Erfassung::vermerk('Gemeldet', $record['gemeldet_von'], $record['gemeldet_am'], uhrzeit: true),
                        $record['bewertet_am'] === null ? null : Erfassung::vermerk('Bewertet', $record['bewertet_von'], $record['bewertet_am'], uhrzeit: true),
                    ]))),
                Spalte::zeitpunkt('frist', '72 Stunden bis'),
                Spalte::kurz('beschreibung', 'Vorfall'),
                Spalte::status('stand', 'Stand')->color(fn (string $state): string => match ($state) {
                    'abgeschlossen' => 'success', 'in Arbeit' => 'gray', 'zu bewerten', 'zu melden' => 'warning', default => 'danger',
                }),
            ])
            ->recordActions([
                Action::make('bewerten')->label('Bewerten …')->icon('heroicon-o-scale')->link()->visible($offen)
                    ->vorbelegen(fn (array $record): array => ['risiko' => $record['risiko'], 'begruendung' => $record['risiko_begruendung'], 'datenarten' => $record['datenarten'],
                        'anzahl' => $record['anzahl_personen'], 'sofortmassnahmen' => $record['sofortmassnahmen']])
                    ->schema([
                        Select::make('risiko')->label('Risiko für die Betroffenen')->required()->options(Datenschutzvorfaelle::RISIKO),
                        Begruendungsfeld::grund(null, 'begruendung', 'Begründung und mögliche Folgen')->rows(3),
                        TextInput::make('datenarten')->label('Betroffene Datenarten')->required()->maxLength(500),
                        TextInput::make('anzahl')->label('Anzahl Personen (ungefähr)')->integer()->minValue(0),
                        Textarea::make('sofortmassnahmen')->label('Sofortmaßnahmen')->rows(2),
                    ])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->bewerten((int) $record['id'], (string) $data['risiko'], (string) $data['begruendung'],
                        (string) $data['datenarten'], blank($data['anzahl'] ?? null) ? null : (int) $data['anzahl'], $data['sofortmassnahmen'] ?? null))),
                Action::make('behoerde')->label('Meldung …')->modalSubmitActionLabel('Meldung vermerken')->icon('heroicon-o-building-library')->link()
                    ->visible(fn (array $record): bool => $offen($record) && in_array($record['risiko'], ['risiko', 'hoch'], true))
                    ->vorbelegen(fn (array $record): array => ['entwurf' => $dienst()->entwurf((object) $record), 'am' => $record['behoerde_am'] ?? now()->toDateTimeString(),
                        'aktenzeichen' => $record['behoerde_aktenzeichen']])
                    ->modalDescription('Fundus meldet nicht selbst. Den Entwurf über den Meldeweg der Behörde einreichen und hier festhalten.')
                    ->schema([
                        Textarea::make('entwurf')->label('Entwurf zum Kopieren')->rows(9)->readOnly()->dehydrated(false),
                        DateTimePicker::make('am')->label('Gemeldet am')->required()->seconds(false),
                        TextInput::make('aktenzeichen')->label('Aktenzeichen')->maxLength(100),
                    ])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->behoerdeGemeldet((int) $record['id'], (string) $data['am'], $data['aktenzeichen'] ?? null))),
                Action::make('betroffene')->label('Betroffene informiert …')->modalSubmitActionLabel('Als informiert vermerken')->icon('heroicon-o-megaphone')->link()
                    ->visible(fn (array $record): bool => $offen($record) && $record['risiko'] === 'hoch' && $record['betroffene_am'] === null)
                    ->schema([DatePicker::make('am')->label('Am')->required()->default($heute)->maxDate($heute)])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->betroffeneInformiert((int) $record['id'], (string) $data['am']))),
                Action::make('abschliessen')->label('Abschließen …')->icon('heroicon-o-check')->link()
                    ->visible(fn (array $record): bool => $offen($record) && $record['risiko'] !== null)
                    ->schema([
                        DatePicker::make('am')->label('Abgeschlossen am')->required()->default($heute)->maxDate($heute),
                        Textarea::make('ursache')->label('Ursache')->required()->rows(2),
                        Textarea::make('massnahmen')->label('Maßnahmen gegen Wiederholung')->required()->rows(2),
                    ])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->abschliessen((int) $record['id'], (string) $data['am'], (string) $data['ursache'], (string) $data['massnahmen']))),
            ])
            ->emptyStateHeading('Keine Vorfälle')
            ->emptyStateDescription('Auch Vorfälle ohne Meldepflicht gehören ins Register (Art. 33 Abs. 5 DSGVO).'));
    }
}
