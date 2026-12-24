<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Auslagen\Auslagenantraege;
use App\Filament\Auswahlfeld;
use App\Filament\Bankfelder;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Kassenbuch;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Tabelle\FiltertNachPartner;
use App\Filament\Tabelle\NachPartner;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Tabelle\Spalte;
use App\Kassenbuch\Geldkonten;
use App\Projekte\Projekte;
use App\Protokoll\Erfassung;
use App\Protokoll\Zugriffe;
use App\Support\Anzeige;
use App\Support\Iban;
use App\Support\Protokoll\Quelle;
use App\Vorstand\Beschluesse;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

/**
 * Reiter „Auslagen“ (Fachkonzept 10.13, I21): Anträge aus dem Portal prüfen, freigeben, auszahlen, buchen.
 * Die IBAN zeigt nur der Dialog „Auszahlung“, also nur, wer das Kassenbuch führt.
 */
final class Auslagenliste extends Listenseite implements FiltertNachPartner
{
    use NachPartner;
    use ZeigtZaehler;

    protected static ?string $cluster = Kassenbuch::class;

    protected static ?string $navigationLabel = 'Auslagen';

    protected static ?string $title = 'Auslagen';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'auslagen';

    protected static array $rechte = [Recht::KassenbuchBuchen, Recht::AuslagenFreigeben];

    public function getSubheading(): string
    {
        return 'Die Kasse prüft, eine zweite Person gibt frei. Den eigenen Antrag gibt niemand selbst frei. Überwiesen wird im Online-Banking.';
    }

    public function table(Table $table): Table
    {
        $dienst = fn (): Auslagenantraege => app(Auslagenantraege::class);

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect($dienst()->liste())->mapWithKeys(fn (\stdClass $a): array => [(string) $a->id => [
                ...collect((array) $a)->except('iban_verschluesselt')->all(),
            ]]))
            ->columns([
                TextColumn::make('id')->label('Nr.'),
                Spalte::datum('eingereicht_am', 'Eingereicht'),
                Spalte::partner('name', 'Person'),
                TextColumn::make('art')->label('Art')->formatStateUsing(fn (string $state): string => Auslagenantraege::ARTEN[$state]),
                Spalte::geld('summe', 'Betrag'),
                Spalte::status('stand', 'Stand')->color(fn (string $state): string => match ($state) {
                    'abgelehnt' => 'danger', 'eingereicht', 'geprüft' => 'warning', 'freigegeben' => 'info', default => 'success',
                })
                    // Jeder Schritt mit Person und Tag; die Prüfung macht eine andere Person als die Freigabe (10.13; Abgleich „Daten ohne Anzeige“)
                    ->erlaeuterung(fn (array $record): string => implode("\n", array_filter([
                        Erfassung::vermerk('Eingereicht', $record['eingereicht_von'] ?? null, $record['eingereicht_am']),
                        $record['geprueft_am'] === null ? null : Erfassung::vermerk('Geprüft', $record['geprueft_von'], $record['geprueft_am']),
                        $record['entschieden_am'] === null ? null : Erfassung::vermerk($record['ergebnis'] === 'abgelehnt' ? 'Abgelehnt' : 'Freigegeben',
                            $record['entschieden_von'], $record['entschieden_am'], $record['ablehnungsgrund']).($record['ohne_zweitfreigabe'] ? ' (ohne Zweitfreigabe)' : ''),
                        $record['ausgezahlt_am'] === null ? null : Erfassung::vermerk('Ausgezahlt', $record['ausgezahlt_von'], $record['ausgezahlt_am']),
                    ]))),
            ])
            ->headerActions([
                // Wer kein Portal nutzt, gibt Belege und Angaben der Kasse (10.13)
                Action::make('erfassen')->label('Antrag erfassen')->icon('heroicon-o-plus')->recht(Recht::KassenbuchBuchen)->visible(fn (): bool => $dienst()->aktiv())
                    ->modalDescription('Für Personen ohne Portal. Die Belege bitte als PDF oder Foto hochladen.')
                    ->schema([
                        Auswahlfeld::partner('partner', 'Person')->required()->live(),
                        Select::make('art')->label('Art')->required()->live()->options(array_intersect_key(Auslagenantraege::ARTEN, ['erstattung' => 1, 'verzicht' => 1])),
                        // Vorhandene Bankverbindungen der Person zur Auswahl; eine neue IBAN wird eine neue Bankverbindung (10.13)
                        Select::make('bankverbindung')->label('Konto')->live()
                            ->options(fn (Get $get): array => filled($get('partner')) ? $dienst()->konten((int) $get('partner')) : [])
                            ->placeholder('neue IBAN eingeben')
                            ->visible(fn (Get $get): bool => $get('art') === 'erstattung' && filled($get('partner')) && $dienst()->konten((int) $get('partner')) !== [])
                            ->erlaeuterung('Bankverbindungen der Person, die heute gelten. Für ein anderes Konto leer lassen und die IBAN eingeben.'),
                        Bankfelder::iban()->live(onBlur: true)
                            ->visible(fn (Get $get): bool => $get('art') === 'erstattung' && blank($get('bankverbindung')))
                            ->required(fn (Get $get): bool => $get('art') === 'erstattung' && blank($get('bankverbindung')))
                            ->erlaeuterung('Wird eine Bankverbindung der Person; ist sie schon erfasst, nimmt Fundus die vorhandene.'),
                        Bankfelder::kontoinhaber()
                            ->visible(fn (Get $get): bool => $get('art') === 'erstattung' && blank($get('bankverbindung'))),
                        Bankfelder::kontohinweis(fn (Get $get): ?int => filled($get('partner')) ? (int) $get('partner') : null)
                            ->visible(fn (Get $get): bool => $get('art') === 'erstattung' && blank($get('bankverbindung'))),
                        Repeater::make('positionen')->label('Auslagen')->addActionLabel('Auslage hinzufügen')->minItems(1)->defaultItems(1)->columns(2)->columnSpanFull()->schema([
                            DatePicker::make('datum')->label('Datum')->required()->maxDate(now()),
                            TextInput::make('zweck')->label('Zweck')->required()->maxLength(300),
                            TextInput::make('betrag')->label('Betrag in €')->maxLength(12),
                            TextInput::make('kilometer')->label('oder Kilometer')->integer()->minValue(1)->maxValue(5000),
                            FileUpload::make('beleg')->label('Beleg')->storeFiles(false)->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->maxSize(10240)->columnSpanFull(),
                        ]),
                    ])
                    ->modalSubmitActionLabel('Erfassen')
                    ->action(function (array $data) use ($dienst): void {
                        $positionen = array_values(array_map(function (array $p): array {
                            $km = filled($p['kilometer'] ?? null) ? (int) $p['kilometer'] : null;
                            $datei = $p['beleg'] ?? null;

                            return ['datum' => substr((string) $p['datum'], 0, 10), 'zweck' => (string) $p['zweck'], 'kilometer' => $km, 'betrag' => $km === null ? str_replace(',', '.', (string) ($p['betrag'] ?? '')) : null,
                                'pfad' => $datei instanceof UploadedFile ? (string) $datei->getRealPath() : null, 'dateiname' => $datei instanceof UploadedFile ? $datei->getClientOriginalName() : null];
                        }, (array) $data['positionen']));
                        if ($this->regelnBeachten(function () use ($data, $positionen, $dienst): void {
                            $iban = filled($data['iban'] ?? null) ? Geldkonten::ibanOhneLeerzeichen((string) $data['iban']) : null;
                            if ($iban !== null && ! Geldkonten::ibanGueltig($iban)) {
                                throw new \DomainException('Die IBAN stimmt nicht: Länge oder Prüfziffer passen nicht.');
                            }
                            $dienst()->einreichen((int) auth()->id(), (int) $data['partner'], (string) $data['art'], $positionen, $iban, $data['kontoinhaber'] ?? null, Quelle::Verwaltung,
                                filled($data['bankverbindung'] ?? null) ? (int) $data['bankverbindung'] : null);
                        })) {
                            Notification::make()->success()->title('Erfasst')->send();
                            $this->flushCachedTableRecords();
                        }
                    }),
                ...Ueberweisungsaktionen::aktionen(),
            ])
            ->recordActions([
                Action::make('pruefen')->label('Prüfen …')->modalSubmitActionLabel('Als geprüft speichern')->icon('heroicon-o-magnifying-glass')->link()->recht(Recht::KassenbuchBuchen)
                    ->visible(fn (array $record): bool => $record['ergebnis'] === null)
                    ->modalDescription(fn (array $record): ?string => $dienst()->ueberGrenze((int) $record['id'])
                        ? 'Achtung: über dem Betrag, der ohne vorherige Absprache geht (Vereinsparameter).' : null)
                    ->schema(fn (array $record): array => $this->pruefformular((int) $record['id'], (string) $record['art']))
                    ->action(function (array $data, array $record) use ($dienst): void {
                        $zuordnung = [];
                        foreach ($dienst()->positionen((int) $record['id']) as $p) {
                            $zuordnung[(int) $p->id] = ['kategorie' => (int) $data['kategorie_'.$p->id], 'projekt' => filled($data['projekt_'.$p->id] ?? null) ? (int) $data['projekt_'.$p->id] : null];
                        }
                        $this->speichern(fn () => $dienst()->pruefen((int) $record['id'], $zuordnung, filled($data['beschluss'] ?? null) ? (int) $data['beschluss'] : null));
                    }),
                Action::make('freigeben')->label('Freigeben')->icon('heroicon-o-check')->link()->recht(Recht::AuslagenFreigeben)
                    ->visible(fn (array $record): bool => $record['stand'] === 'geprüft')->requiresConfirmation()
                    ->modalDescription(fn (array $record): string => Anzeige::euro($record['summe']).' an '.$record['name'])
                    ->action(fn (array $record) => $this->speichern(fn () => $dienst()->freigeben((int) $record['id']))),
                Action::make('ablehnen')->label('Ablehnen …')->icon('heroicon-o-x-mark')->link()->color('danger')->recht(Recht::AuslagenFreigeben)
                    ->visible(fn (array $record): bool => $record['ergebnis'] === null)
                    ->schema([Begruendungsfeld::grund('Die Person sieht den Grund im Portal.')])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->ablehnen((int) $record['id'], (string) $data['grund']))),
                Action::make('auszahlen')->label('Auszahlung …')->modalSubmitActionLabel('Als überwiesen vermerken')->icon('heroicon-o-banknotes')->link()->recht(Recht::KassenbuchBuchen)
                    ->visible(fn (array $record): bool => $record['stand'] === 'freigegeben')
                    ->modalDescription(function (array $record) use ($dienst): string {
                        $konto = $dienst()->auszahlungskonto((int) $record['id']);
                        Zugriffe::ansicht((int) auth()->id(), 'IBAN zu Auslagenantrag '.$record['id'], (int) $record['partner_id']);

                        return Anzeige::euro($record['summe']).' an '.($konto['kontoinhaber'] ?? $record['name']).', IBAN '.$konto['iban'];
                    })
                    ->schema([DatePicker::make('am')->label('Überwiesen am')->required()->default(now()->toDateString())->maxDate(now()->toDateString())])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->ausgezahlt((int) $record['id'], (string) $data['am']))),
                Action::make('buchen')->label('Buchen …')->icon('heroicon-o-book-open')->link()->recht(Recht::KassenbuchBuchen)
                    ->visible(fn (array $record): bool => in_array($record['stand'], ['freigegeben', 'ausgezahlt'], true))
                    ->modalDescription('Kontoumsatz wählen. Die Belege des Antrags werden Belege der Buchung; für eine Fahrt entsteht ein Eigenbeleg.')
                    ->schema(fn (array $record): array => [Select::make('umsatz')->label('Kontoumsatz')->required()->options($dienst()->passendeUmsaetze((int) $record['id']))])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->buchen((int) $record['id'], (int) $data['umsatz']))),
            ])
            // Zum Monatsende mehrere Anträge auf einmal (8.12.2026); die Regeln (zweite Person, Grenze) prüft der Dienst je Antrag
            ->toolbarActions([
                Sammelaktion::jeZeile('alleFreigeben', 'Freigeben', ['Antrag', 'Anträge'], 'freigegeben', fn (array $z) => $z['stand'] !== 'geprüft'
                    ? Sammelaktion::ueberspringen('nicht im Stand „geprüft“')
                    : $dienst()->freigeben((int) $z['id']))->icon('heroicon-o-check')->recht(Recht::AuslagenFreigeben)
                    ->requiresConfirmation()->modalDescription('Gibt alle markierten geprüften Anträge frei. Nicht geprüfte bleiben aus.'),
                Sammelaktion::jeZeile('alleAusgezahlt', 'Ausgezahlt …', ['Antrag', 'Anträge'], 'als ausgezahlt vermerkt', fn (array $z, array $data) => $z['stand'] !== 'freigegeben'
                    ? Sammelaktion::ueberspringen('nicht im Stand „freigegeben“')
                    : $dienst()->ausgezahlt((int) $z['id'], (string) $data['am']))->modalSubmitActionLabel('Als überwiesen vermerken')->icon('heroicon-o-banknotes')->recht(Recht::KassenbuchBuchen)
                    ->modalDescription('Zum Beispiel nach einer Sammelüberweisung aus der Überweisungsdatei.')
                    ->schema([DatePicker::make('am')->label('Überwiesen am')->required()->default(now()->toDateString())->maxDate(now()->toDateString())]),
            ])
            ->emptyStateHeading('Keine Auslagen')
            ->emptyStateDescription('Mitglieder reichen Auslagen im Portal ein.'));
    }

    /** @return list<Field> */
    private function pruefformular(int $id, string $art): array
    {
        $felder = [];
        foreach (app(Auslagenantraege::class)->positionen($id) as $p) {
            $felder[] = Select::make('kategorie_'.$p->id)->label(Anzeige::datum($p->datum).', '.$p->zweck.', '.Anzeige::euro($p->betrag).($p->kilometer === null ? '' : ' ('.$p->kilometer.' km)'))
                ->required()->searchable()->options(Kassenbuchformular::kategorien((string) $p->datum))->default($p->buchungskategorie_id)
                ->erlaeuterung($p->dokument_id === null ? 'Fahrt ohne Fremdbeleg.' : 'Der Beleg liegt unter Post & Dokumente, Dokument '.$p->dokument_id.'.');
            $felder[] = Select::make('projekt_'.$p->id)->label('Projekt (optional)')->searchable()->options(app(Projekte::class)->auswahl((string) $p->datum))->default($p->projekt_id);
        }
        $felder[] = Select::make('beschluss')->label('Erstattungsregel (Beschluss)'.($art === 'verzicht' ? '' : ' (optional)'))->searchable()
            ->required($art === 'verzicht')->options(app(Beschluesse::class)->auswahl())
            ->erlaeuterung('Beschluss mit Dauerwirkung, der den Anspruch begründet. Beim Verzicht Pflicht.');

        return $felder;
    }
}
