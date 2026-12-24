<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Datenschutz\Betroffenenanfragen;
use App\Datenschutz\Verarbeitungssperren;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Verwaltung;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Tabelle\Spalte;
use App\Models\Partner;
use App\Protokoll\Erfassung;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/** Reiter „Betroffenenanfragen“: Register der Anfragen nach Art. 15 bis 21 DSGVO (Fachkonzept 17.3, I43). */
final class Betroffenenanfragenliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Betroffenenanfragen';

    protected static ?string $title = 'Betroffenenanfragen';

    protected static ?int $navigationSort = 13;

    /** Reiter im Menü „Datenschutz“ rechts (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Datenschutz;

    protected static ?string $slug = 'betroffenenanfragen';

    protected static array $rechte = [Recht::DatenschutzanfrageBearbeiten];

    public function getSubheading(): string
    {
        return 'Antworten binnen eines Monats nach Eingang, verlängerbar um höchstens zwei Monate mit Begründung (Art. 12 Abs. 3 DSGVO).';
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('erfassen')->label('Anfrage erfassen')->icon('heroicon-o-plus')->recht(Recht::DatenschutzanfrageBearbeiten)
            ->schema([
                Select::make('art')->label('Art')->required()->options(Betroffenenanfragen::ARTEN),
                DatePicker::make('eingang_am')->label('Eingang')->required()->default(now()->toDateString())->maxDate(now()->toDateString()),
                Select::make('weg')->label('Eingangsweg')->required()->options(Betroffenenanfragen::WEGE),
                TextInput::make('person')->label('Wer fragt an')->required()->maxLength(200),
                TextInput::make('partnernummer')->label('Partnernummer (falls bekannt)')->numeric()
                    ->erlaeuterung('Verknüpft die Anfrage mit dem Partner. Solange sie läuft, sperrt sie das Anonymisieren.'),
            ])
            ->action(function (array $data): void {
                $this->speichern(function () use ($data): void {
                    $partner = blank($data['partnernummer'] ?? null) ? null
                        : (Partner::query()->where('partnernummer', (int) $data['partnernummer'])->value('id') ?? throw new \DomainException('Diese Partnernummer gibt es nicht.'));
                    app(Betroffenenanfragen::class)->erfassen($partner === null ? null : (int) $partner, (string) $data['person'], (string) $data['art'], (string) $data['eingang_am'], (string) $data['weg']);
                });
            })];
    }

    public function table(Table $table): Table
    {
        $heute = now()->toDateString();
        $dienst = fn (): Betroffenenanfragen => app(Betroffenenanfragen::class);
        $gesperrt = fn (array $record): bool => $record['partner_id'] !== null && app(Verarbeitungssperren::class)->umfang((int) $record['partner_id'], $heute) !== null;
        $offen = fn (array $record): bool => $record['abgeschlossen_am'] === null;

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect($dienst()->register($heute))->mapWithKeys(fn (\stdClass $a): array => [(string) $a->id => (array) $a]))
            ->columns([
                Spalte::datum('eingang_am', 'Eingang')
                    ->erlaeuterung(fn (array $record): ?string => Erfassung::vermerk('Erfasst', $record['angelegt_von'], $record['angelegt_am'])),
                // Identitätsprüfung und Fristverlängerung mit Person und Grund (Abgleich „Daten ohne Anzeige“, Art. 12 Abs. 3, 6 DSGVO)
                Spalte::partner('person', 'Person')
                    ->description(fn (array $record): ?string => $record['identitaet_am'] === null ? null : 'Identität geprüft')
                    ->erlaeuterung(fn (array $record): ?string => $record['identitaet_am'] === null ? null
                        : Erfassung::vermerk('Identität geprüft', $record['identitaet_von'], $record['identitaet_am'], $record['identitaet_wie'])),
                TextColumn::make('art')->label('Art')->formatStateUsing(fn (string $state): string => Betroffenenanfragen::ARTEN[$state]),
                Spalte::datum('frist', 'Frist')
                    ->description(fn (array $record): ?string => $record['verlaengert_bis'] === null ? null : 'verlängert')
                    ->erlaeuterung(fn (array $record): ?string => $record['verlaengert_bis'] === null ? null
                        : 'Verlängert von '.Anzeige::datum($record['frist_bis']).' auf '.Anzeige::datum($record['verlaengert_bis']).': '.$record['verlaengerungsgrund']),
                Spalte::status('stand', 'Stand')->color(fn (string $state): string => match ($state) {
                    'abgeschlossen' => 'success', 'offen' => 'gray', 'Frist läuft ab' => 'warning', default => 'danger',
                }),
                Spalte::text('massnahmen', 'Maßnahmen'),
            ])
            ->recordActions([
                Action::make('identitaet')->label('Identität …')->modalSubmitActionLabel('Speichern')->icon('heroicon-o-identification')->link()
                    ->visible(fn (array $record): bool => $offen($record) && $record['identitaet_am'] === null)
                    ->schema([
                        DatePicker::make('am')->label('Geprüft am')->required()->default($heute)->maxDate($heute),
                        TextInput::make('wie')->label('Wie')->required()->placeholder('z. B. Rückfrage an die bekannte E-Mail-Adresse')->maxLength(300),
                    ])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->identitaetPruefen((int) $record['id'], $data['am'], (string) $data['wie']))),
                Action::make('massnahmen')->label('Maßnahmen …')->modalSubmitActionLabel('Speichern')->icon('heroicon-o-pencil')->link()->visible($offen)
                    ->vorbelegen(fn (array $record): array => ['massnahmen' => $record['massnahmen'], 'empfaenger' => $record['empfaenger_informiert']])
                    ->schema([
                        Textarea::make('massnahmen')->label('Maßnahmen')->required()->rows(3),
                        Textarea::make('empfaenger')->label('Informierte Empfänger (Art. 19)')->rows(2),
                    ])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->massnahmen((int) $record['id'], (string) $data['massnahmen'], $data['empfaenger'] ?? null))),
                Action::make('sperren')->label('Sperren …')->icon('heroicon-o-lock-closed')->link()->color('warning')
                    ->visible(fn (array $record): bool => $record['partner_id'] !== null && ! $gesperrt($record))
                    ->modalDescription('Die Daten bleiben gespeichert. Bei „alle Daten“ sehen sie nur noch Kasse und Datenschutz; freiwillige Aussendungen entfallen.')
                    ->schema([
                        Gueltigkeitsfelder::ab('Ab')->default($heute),
                        Select::make('umfang')->label('Umfang')->required()->options(Verarbeitungssperren::UMFANG)->default('alles'),
                        Select::make('grund')->label('Grund')->required()->options(Verarbeitungssperren::GRUENDE),
                    ])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Verarbeitungssperren::class)
                        ->sperren((int) $record['partner_id'], (string) $data['ab'], (string) $data['umfang'], (string) $data['grund'], (int) $record['id']))),
                Action::make('entsperren')->label('Sperre aufheben …')->icon('heroicon-o-lock-open')->link()->color('gray')
                    ->visible($gesperrt)
                    ->schema([Gueltigkeitsfelder::ab('Ab')->default($heute)])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Verarbeitungssperren::class)->aufheben((int) $record['partner_id'], (string) $data['ab']))),
                Action::make('verlaengern')->label('Verlängern …')->icon('heroicon-o-clock')->link()->color('gray')
                    ->visible(fn (array $record): bool => $offen($record) && $record['verlaengert_bis'] === null)
                    ->modalDescription('Die Verlängerung und ihr Grund sind der Person innerhalb des ersten Monats mitzuteilen.')
                    ->schema([DatePicker::make('bis')->label('Neue Frist')->required(), Begruendungsfeld::grund()])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->verlaengern((int) $record['id'], $data['bis'], (string) $data['grund']))),
                // Die Antwort läuft über die Kommunikation (Mail oder Brief aus der Partneransicht, Ausgang, Verlauf)
                Action::make('antworten')->label('Antworten')->icon('heroicon-o-envelope')->link()
                    ->visible(fn (array $record): bool => $offen($record) && $record['partner_id'] !== null && $record['identitaet_am'] !== null && PartnerAnsicht::canAccess())
                    ->url(fn (array $record): string => PartnerAnsicht::getUrl(['partner' => $record['partner_id']])),
                Action::make('abschliessen')->label('Abschließen …')->icon('heroicon-o-check')->link()->visible($offen)
                    ->schema([
                        DatePicker::make('am')->label('Beantwortet am')->required()->default($heute)->maxDate($heute),
                        Textarea::make('ergebnis')->label('Ergebnis und Antwort')->required()->rows(3),
                        Select::make('nachricht')->label('Antwort aus der Kommunikation (optional)')->options(fn (array $record): array => $dienst()->antworten((object) $record))
                            ->visible(fn (array $record): bool => $record['partner_id'] !== null),
                    ])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->abschliessen((int) $record['id'], $data['am'], (string) $data['ergebnis'],
                        filled($data['nachricht'] ?? null) ? (int) $data['nachricht'] : null))),
            ])
            ->emptyStateHeading('Keine Anfragen')
            ->emptyStateDescription('Anfragen zu Datenschutzrechten werden hier mit ihrer Frist geführt.'));
    }
}
