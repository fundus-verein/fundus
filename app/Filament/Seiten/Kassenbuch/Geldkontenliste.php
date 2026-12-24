<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Filament\Bankfelder;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Kassenbuch;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Kassenbuch\Bankverbindungen;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Kontoart;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Reiter „Geldkonten“ im Bereich Beiträge & Lastschrift (Fachkonzept 10.9, 5.4.11): Konten anlegen und
 * Bezeichnung, IBAN, BIC, Bank und Kündigungsfrist „ab einem Datum“ ändern. Die IBAN braucht
 * das Einlesen von Kontoauszügen: Daran erkennt Fundus, zu welchem Konto ein Auszug gehört.
 *
 * Die Kontoart steht im Anker und ändert sich nie. Kein Löschen: Buchungen verweisen auf das
 * Konto, und der Verlauf bleibt im Änderungsprotokoll.
 *
 * IBAN, BIC und Bank ändern sich nur über „Bankverbindung ändern“ mit Vier-Augen-Prinzip
 * (Fachkonzept 4.2, App\Kassenbuch\Bankverbindungen): Eine zweite Person setzt den Antrag um.
 */
final class Geldkontenliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = Kassenbuch::class;

    protected static ?string $navigationLabel = 'Geldkonten';

    protected static ?string $title = 'Geldkonten';

    protected static ?int $navigationSort = 9;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'geldkonten';

    /** Auch der Vorstand ohne Kassenbuchrechte kommt her, um Bankverbindungen freizugeben. */
    protected static array $rechte = [Recht::KassenbuchEinzelnSehen, Recht::BankverbindungVereinAendern];

    public function table(Table $table): Table
    {
        $buchen = Recht::KassenbuchBuchen;
        $bank = Recht::BankverbindungVereinAendern;

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => self::konten()->mapWithKeys(fn (\stdClass $k): array => [(string) $k->id => (array) $k]))
            ->paginated(false)
            ->columns([
                // Zweizeilig, damit die Liste auf 1280 px passt (24.11.2026)
                ...Spalte::zweizeilig(Spalte::kurz('bezeichnung', 'Bezeichnung'), Spalte::kurz('kontoart', 'Art')),
                ...Spalte::zweizeilig(
                    Spalte::kurz('iban', 'IBAN')->formatStateUsing(fn (string $state): string => trim(chunk_split($state, 4, ' '))),
                    Spalte::kurz('bic', 'BIC'),
                ),
                ...Spalte::zweizeilig(
                    Spalte::kurz('bank', 'Bank'),
                    Spalte::kurz('kuendigungsfrist_tage', 'Kündigungsfrist')->formatStateUsing(fn (int $state): string => $state.' Tage'),
                ),
                ...Spalte::zweizeilig(Spalte::datum('ab', 'Gilt seit'), Spalte::status('antrag', 'Offener Antrag', farben: 'warning')),
            ])
            ->recordActions([
                Action::make('aendern')->label('Ändern ab …')->icon('heroicon-o-pencil')->link()
                    ->recht($buchen)
                    ->modalDescription('Die Änderung gilt ab dem Datum; was vorher galt, bleibt im Verlauf. Bei einem Tippfehler das Datum „Gilt seit“ nehmen. '
                        .'IBAN, BIC und Bank ändern sich über „Bankverbindung“.')
                    ->schema(fn (array $record): array => [
                        Grid::make(2)->schema([
                            Gueltigkeitsfelder::ab(),
                            ...$this->felder(),
                        ]),
                        Gueltigkeitsfelder::folgeImVerlauf(app(Geldkonten::class), (int) $record['id']),
                        Gueltigkeitsfelder::anlass(),
                    ])
                    ->vorbelegen(fn (array $record): array => [...$record, 'ab' => max($record['ab'], now()->toDateString())])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Geldkonten::class)->fortschreiben(
                        (int) $record['id'], $data['ab'], self::werte($data), Gueltigkeitsfelder::folgeAus($data), $data['kommentar'] ?? null,
                    ))),
                Action::make('bankverbindung')->label('Bankverbindung …')->icon('heroicon-o-building-library')->link()
                    ->hidden(fn (array $record): bool => $record['antrag_id'] !== null)
                    ->recht($bank)
                    ->modalDescription('Neue IBAN, BIC und Bank ab einem Datum. Ist die Freigabe „Bankverbindung des Vereins“ eingeschaltet, '
                        .'gilt die Änderung erst, wenn eine zweite Person sie umsetzt (Vier-Augen-Prinzip).')
                    ->schema([
                        Grid::make(2)->schema([
                            Gueltigkeitsfelder::ab(),
                            ...$this->bankfelder(),
                        ]),
                        Gueltigkeitsfelder::anlass(),
                    ])
                    ->vorbelegen(fn (array $record): array => [...$record, 'ab' => max($record['ab'], now()->toDateString())])
                    ->modalSubmitActionLabel('Ändern bzw. beantragen')
                    ->action(fn (array $data, array $record) => $this->bankverbindung((int) $record['id'], $data)),
                // Offener Antrag: nur eine andere Person setzt um oder lehnt ab (I63)
                Action::make('umsetzen')->label('Umsetzen')->icon('heroicon-o-check')->color('success')->button()
                    ->visible(fn (array $record): bool => $record['antrag_id'] !== null && $record['antrag_von'] !== auth()->id())
                    ->recht($bank)
                    ->requiresConfirmation()->modalHeading('Bankverbindung umsetzen')
                    ->modalDescription(fn (array $record): HtmlString => self::antragstext($record))
                    ->action(fn (array $record) => $this->speichern(
                        fn () => app(Bankverbindungen::class)->umsetzen((int) auth()->id(), (int) $record['antrag_id']), 'Umgesetzt',
                    )),
                Action::make('ablehnen')->label('Ablehnen')->icon('heroicon-o-x-mark')->color('danger')->link()
                    ->visible(fn (array $record): bool => $record['antrag_id'] !== null && $record['antrag_von'] !== auth()->id())
                    ->recht($bank)
                    ->modalDescription(fn (array $record): HtmlString => self::antragstext($record))
                    ->schema([Begruendungsfeld::grund()])
                    ->action(fn (array $data, array $record) => $this->speichern(
                        fn () => app(Bankverbindungen::class)->ablehnen((int) auth()->id(), (int) $record['antrag_id'], $data['grund']), 'Abgelehnt',
                    )),
                Action::make('zurueckziehen')->label('Zurückziehen')->icon('heroicon-o-arrow-uturn-left')->color('gray')->link()
                    ->visible(fn (array $record): bool => $record['antrag_id'] !== null && $record['antrag_von'] === auth()->id())
                    ->requiresConfirmation()->modalDescription('Es bleibt bei der bisherigen Bankverbindung. Die Änderung lässt sich neu beantragen.')
                    ->action(fn (array $record) => $this->speichern(
                        fn () => app(Bankverbindungen::class)->zurueckziehen((int) auth()->id(), (int) $record['antrag_id']), 'Zurückgezogen',
                    )),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Geldkonto anlegen')->icon('heroicon-o-plus')
                    ->recht($buchen)
                    ->modalDescription('Den Anfangsbestand trägt die Kasse im ersten Geschäftsjahr als Eröffnungssaldo ein (Reiter Geschäftsjahre).')
                    ->schema([
                        Grid::make(2)->schema([
                            Gueltigkeitsfelder::ab(),
                            Select::make('kontoart')->label('Art')->required()
                                ->options(array_column(array_map(fn (Kontoart $k): array => [$k->value, $k->value], Kontoart::cases()), 1, 0)),
                            ...$this->felder(),
                            ...$this->bankfelder(),
                        ]),
                    ])
                    ->vorbelegen(fn (): array => ['ab' => now()->toDateString(), 'kontoart' => Kontoart::Girokonto->value])
                    ->action(fn (array $data) => $this->anlegen($data))->modalSubmitActionLabel('Anlegen'),
            ])
            ->emptyStateHeading('Noch kein Geldkonto')
            ->emptyStateDescription('Girokonto, Barkasse und weitere Konten des Vereins. Für eingelesene Kontoauszüge braucht das Konto seine IBAN.'));
    }

    /**
     * Konto ohne Bankverbindung anlegen; eine eingegebene IBAN geht als Antrag (bzw. sofort, wenn
     * die Freigabe aus ist) hinterher. Alles in einer Transaktion: Wird die IBAN abgelehnt
     * (doppelt, kein Recht), entsteht auch das Konto nicht.
     *
     * @param  array<string, mixed>  $data
     */
    private function anlegen(array $data): void
    {
        $w = self::werte($data);
        $b = self::bankwerte($data);
        $ergebnis = null;
        $ok = $this->regelnBeachten(function () use ($data, $w, $b, &$ergebnis): void {
            DB::transaction(function () use ($data, $w, $b, &$ergebnis): void {
                $id = app(Geldkonten::class)->anlegen(Kontoart::from($data['kontoart']), $data['ab'], $w['bezeichnung'],
                    kuendigungsfristTage: $w['kuendigungsfrist_tage']);
                if ($b['iban'] !== null || $b['bic'] !== null || $b['bank'] !== null) {
                    $ergebnis = app(Bankverbindungen::class)->beantragen((int) auth()->id(), $id, $data['ab'], $b['iban'], $b['bic'], $b['bank']);
                }
            });
        });
        if ($ok) {
            Notification::make()->success()->title('Geldkonto angelegt')
                ->body($ergebnis === Bankverbindungen::BEANTRAGT ? 'Die Bankverbindung ist beantragt; eine zweite Person setzt sie um.' : null)->send();
        }
    }

    /** @param  array<string, mixed>  $data */
    private function bankverbindung(int $konto, array $data): void
    {
        $b = self::bankwerte($data);
        $ergebnis = null;
        $ok = $this->regelnBeachten(function () use ($konto, $data, $b, &$ergebnis): void {
            $ergebnis = app(Bankverbindungen::class)->beantragen((int) auth()->id(), $konto, $data['ab'], $b['iban'], $b['bic'], $b['bank'], $data['kommentar'] ?? null);
        });
        if ($ok) {
            Notification::make()->success()
                ->title($ergebnis === Bankverbindungen::BEANTRAGT ? 'Beantragt' : 'Gespeichert (ohne Zweitfreigabe)')
                ->body($ergebnis === Bankverbindungen::BEANTRAGT ? 'Eine zweite Person mit dem Recht „Bankverbindung des Vereins ändern“ setzt den Antrag um.' : null)
                ->send();
        }
    }

    /** @param  array<string, mixed>  $record */
    private static function antragstext(array $record): HtmlString
    {
        return new HtmlString(e($record['bezeichnung']).' ab '.e(Anzeige::datum((string) $record['antrag_ab'])).':<br>'
            .'IBAN '.e($record['antrag_iban'] === null ? '–' : trim(chunk_split((string) $record['antrag_iban'], 4, ' ')))
            .', BIC '.e($record['antrag_bic'] ?? '–').', Bank '.e($record['antrag_bank'] ?? '–')
            .($record['antrag_kommentar'] === null ? '' : '<br>Anlass: '.e($record['antrag_kommentar']))
            .'<br>Beantragt von '.e((string) $record['antrag_name']).'.');
    }

    /**
     * Je Konto der Stand von heute; liegt der Beginn noch in der Zukunft (Einrichtung vor dem
     * ersten Geschäftsjahr) oder ist das Konto beendet, der zeitlich nächstgelegene.
     *
     * @return Collection<int, \stdClass>
     */
    public static function konten(): Collection
    {
        $heute = now()->toDateString();

        return collect(DB::select(
            "select distinct on (a.id) a.id, a.kontoart, z.bezeichnung, z.iban, z.bic, z.bank, z.kuendigungsfrist_tage,
                    lower(z.gueltig)::text as ab,
                    o.id as antrag_id, o.ab::text as antrag_ab, o.iban as antrag_iban, o.bic as antrag_bic, o.bank as antrag_bank,
                    o.kommentar as antrag_kommentar, o.beantragt_von as antrag_von, u.name as antrag_name
               from geldkonto a
               join geldkonto_zustand z on z.geldkonto_id = a.id
               left join geldkonto_aenderung o on o.geldkonto_id = a.id and o.status = 'beantragt'
               left join users u on u.id = o.beantragt_von
              order by a.id, z.gueltig @> ?::date desc, lower(z.gueltig) > ?::date desc, lower(z.gueltig) desc",
            [$heute, $heute],
        ))->map(function (\stdClass $k): \stdClass {
            $k->antrag = $k->antrag_id === null ? null
                : 'ab '.Anzeige::datum((string) $k->antrag_ab).': '.($k->antrag_iban === null ? 'ohne IBAN' : trim(chunk_split((string) $k->antrag_iban, 4, ' ')));

            return $k;
        })->sortBy('bezeichnung')->values();
    }

    /** @return list<Field> */
    private function felder(): array
    {
        return [
            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
            TextInput::make('kuendigungsfrist_tage')->label('Kündigungsfrist in Tagen')->integer()->minValue(1)
                ->erlaeuterung('nur bei Kündigungsgeld'),
        ];
    }

    /** @return list<Field> */
    private function bankfelder(): array
    {
        return [
            Bankfelder::iban(),
            Bankfelder::bic(),
            TextInput::make('bank')->label('Bank')->maxLength(100),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{bezeichnung: string, kuendigungsfrist_tage: ?int}
     */
    private static function werte(array $data): array
    {
        $frist = trim((string) ($data['kuendigungsfrist_tage'] ?? ''));

        return [
            'bezeichnung' => trim((string) $data['bezeichnung']),
            'kuendigungsfrist_tage' => $frist === '' ? null : (int) $frist,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{iban: ?string, bic: ?string, bank: ?string}
     */
    private static function bankwerte(array $data): array
    {
        $text = fn (string $feld): ?string => trim((string) ($data[$feld] ?? '')) === '' ? null : trim((string) $data[$feld]);

        return ['iban' => $text('iban'), 'bic' => $text('bic'), 'bank' => $text('bank')];
    }
}
