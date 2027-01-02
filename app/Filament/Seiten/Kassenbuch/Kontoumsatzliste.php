<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Antraege\Auszahlungen;
use App\Beitraege\Beitragseingaenge;
use App\Filament\Auswahlfeld;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Kassenbuch;
use App\Filament\Concerns\RuftBankAb;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Dialogbreite;
use App\Filament\Dokumentvorschau;
use App\Filament\Listenseite;
use App\Filament\Querverweise;
use App\Filament\Seiten\BeitraegeUndLastschrift\Lastschriftseite;
use App\Filament\Seiten\BeitraegeUndLastschrift\Zahlungseingangsliste;
use App\Filament\Seiten\Mitglieder\PartnerAnlegen;
use App\Filament\Tabelle\Spalte;
use App\Filament\Tastatur;
use App\Filament\Zwischenablage;
use App\Kassenbuch\Bankabruf;
use App\Kassenbuch\Bankgebuehren;
use App\Kassenbuch\Belegabgleich;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Kontoauszuege;
use App\Kassenbuch\Kontoauszug\PdfAuszugleser;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\PdfKontoauszuege;
use App\Lastschrift\Ruecklastschriften;
use App\Models\Kontoumsatz;
use App\Projekte\Projekte;
use App\Spenden\Spenden;
use App\Support\Anzeige;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Reiter „Kontoumsätze“ im Bereich Beiträge & Lastschrift (Fachkonzept 10.3, 10.7): was auf den Geldkonten
 * passiert ist. Offene Umsätze (noch in keiner Buchung) bilden die Klärungsliste und lassen sich
 * hier buchen; mehrere markierte Umsätze einer Zahlung gemeinsam (z. B. wegen eines Überweisungslimits geteilt)
 * oder zwischen eigenen Konten als Geldtransfer (E-31).
 *
 * Von Hand erfasste Umsätze sind bis zum Buchen berichtigbar oder löschbar, mit Begründung (E-30).
 * Eingelesene Umsätze (Kontoauszug als camt.053 oder camt.052, 10.7) stehen so auf dem Auszug und bleiben unverändert.
 */
final class Kontoumsatzliste extends Listenseite
{
    use RuftBankAb;
    use ZeigtZaehler;

    protected static ?string $cluster = Kassenbuch::class;

    protected static ?string $navigationLabel = 'Kontoumsätze';

    protected static ?string $title = 'Kontoumsätze';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'kontoumsaetze';

    /**
     * Filter in der Adresse, damit Links (z. B. die Arbeitslisten der Startseite) eine
     * gefilterte Liste öffnen und sich eine Ansicht als Lesezeichen merken lässt.
     *
     * @var array<string, mixed>|null
     */
    #[Url]
    public ?array $tableFilters = null;

    protected static array $rechte = [Recht::KassenbuchEinzelnSehen];

    /** @var array<int, array{forderung_id: int, text: string, offen: string, betrag: string, kategorie: int|null, ueberzahlt: bool}|null> je Umsatz */
    private array $beitragsvorschlaege = [];

    /** @var list<int>|null erkannte Rückläufer, je Anfrage einmal gelesen */
    private ?array $ruecklaeufer = null;

    /** Nach dem Abholen der Bank-Dateien die Tabelle neu lesen (RuftBankAb) */
    protected function nachBankabruf(): void
    {
        $this->flushCachedTableRecords();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Html::make(fn (): string => $this->bankabrufStand()),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        $buchen = Recht::KassenbuchBuchen;

        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => Kontoumsatz::liste())
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('buchungstag')->orderByDesc('id'))
            ->columns([
                // Zweizeilig, damit die Liste auf 1280 px passt (24.11.2026): unten steht je die Nebenangabe
                ...Spalte::zweizeilig(Spalte::datum('buchungstag', 'Tag')->sortable(), Spalte::kurz('geldkonto', 'Konto')),
                ...Spalte::zweizeilig(
                    Spalte::geld('betrag', 'Betrag')->sortable()
                        ->color(fn (string $state): string => str_starts_with($state, '-') ? 'danger' : 'success'),
                    // „Kontoauszug“ führt zur Datei der Bank (Dokument mit Umsatztabelle, 23.11.2026)
                    Spalte::status('herkunft', 'Herkunft', farben: 'gray')
                        ->formatStateUsing(fn (string $state): string => $state === 'manuell' ? 'von Hand' : 'Kontoauszug')
                        // Gibt es den Auszug der Bank als PDF, führt der Link dorthin, auch bei Umsätzen von Hand (10.7)
                        ->url(fn (Kontoumsatz $record): ?string => ($dokument = $record->pdf_dokument_id ?? $record->auszug_dokument_id) !== null
                            ? Querverweise::dokument($dokument) : null),
                ),
                ...Spalte::zweizeilig(
                    Spalte::partner('gegenpartei_name', 'Gegenpartei', 'gegenpartei_partner_id')->searchable(),
                    Spalte::kurz('verwendungszweck', 'Verwendungszweck')->searchable(),
                ),
                Spalte::status('buchung_id', 'Stand', farben: 'success')->placeholder('offen')
                    ->formatStateUsing(fn (int $state): string => 'gebucht (Nr. '.$state.')')
                    ->url(fn (Kontoumsatz $record): ?string => Querverweise::buchung($record->buchung_id)),
            ])
            ->filters([
                Querverweise::nurEintrag('nr', 'Umsatz Nr.', 'kontoumsatz.id', fn (int $nr): string => 'Nur Umsatz Nr. '.$nr),
                // Ziel von „Korrigieren“ im Kassenbuch: die Umsätze der verworfenen Buchung (Querverweise::neuBuchen)
                Filter::make('umsaetze')
                    ->schema([TextInput::make('nrn')->label('Umsätze Nr. (mit Komma)')])
                    ->query(fn (Builder $query, array $data): Builder => ($nrn = self::nummern($data['nrn'] ?? null)) === []
                        ? $query : $query->whereIn('kontoumsatz.id', $nrn))
                    ->indicateUsing(fn (array $data): ?string => ($nrn = self::nummern($data['nrn'] ?? null)) === []
                        ? null : 'Nur Umsätze Nr. '.implode(', ', $nrn)),
                SelectFilter::make('geldkonto_id')->label('Konto')->options(fn (): array => Kassenbuchformular::geldkonten()),
                // Tage eines Kontoauszugs (Link aus dem Dokument „Kontoauszug“), sonst ein beliebiger Zeitraum
                Filter::make('zeitraum')
                    ->schema([
                        DatePicker::make('von')->label('Tag von'),
                        DatePicker::make('bis')->label('Tag bis'),
                    ])->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['von'] ?? null, fn (Builder $query, mixed $von): Builder => $query->where('kontoumsatz.buchungstag', '>=', $von))
                        ->when($data['bis'] ?? null, fn (Builder $query, mixed $bis): Builder => $query->where('kontoumsatz.buchungstag', '<=', $bis)))
                    ->indicateUsing(fn (array $data): ?string => match (true) {
                        filled($data['von'] ?? null) && filled($data['bis'] ?? null) => $data['von'] === $data['bis']
                            ? 'Tag '.Anzeige::datum($data['von']) : 'Tage '.Anzeige::datum($data['von']).'–'.Anzeige::datum($data['bis']),
                        filled($data['von'] ?? null) => 'ab '.Anzeige::datum($data['von']),
                        filled($data['bis'] ?? null) => 'bis '.Anzeige::datum($data['bis']),
                        default => null,
                    }),
                // Vorbelegt „zu erledigen“ (24.11.2026): Beim Öffnen nur, was noch gebucht werden muss; das × am Chip zeigt alles.
                // Links mit eigenen Filtern (Arbeitslisten, Querverweise) setzen die Vorgabe außer Kraft; „Ansehen“ findet jeden Umsatz.
                SelectFilter::make('stand')->label('Stand')
                    ->options(['offen' => 'zu erledigen (ohne Buchung)', 'gebucht' => 'gebucht'])
                    ->default('offen')->excludeWhenResolvingRecord()
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'offen' => $query->whereNotExists(fn ($unter) => $unter->from('buchung_kontoumsatz_gueltig')->whereColumn('kontoumsatz_id', 'kontoumsatz.id')),
                        'gebucht' => $query->whereExists(fn ($unter) => $unter->from('buchung_kontoumsatz_gueltig')->whereColumn('kontoumsatz_id', 'kontoumsatz.id')),
                        default => $query,
                    }),
            ])
            ->recordActions([
                // Beitragszahlung: weiter zur Zuordnung an die Forderung (Navigationskonzept, Ablauf „Kontoauszug abarbeiten“)
                Action::make('zuordnen')->label('Beitrag zuordnen')->icon('heroicon-o-link')->iconButton()
                    ->visible(fn (Kontoumsatz $record): bool => ! $record->istOffen() && ! str_starts_with($record->betrag, '-')
                        && Querverweise::zahlungszuordnung($record->id, $record->buchungstag) !== null)
                    ->url(fn (Kontoumsatz $record): ?string => Querverweise::zahlungszuordnung($record->id, $record->buchungstag)),
                // Rückläufer einer Fundus-Lastschrift (8.5): gleich zur Übernahme, mit genau diesem Umsatz vorgewählt
                Action::make('ruecklastschrift')->label('Als Rücklastschrift übernehmen')->icon('heroicon-o-arrow-uturn-left')->iconButton()->color('danger')
                    ->visible(fn (Kontoumsatz $record): bool => in_array($record->id, $this->ruecklaeufer(), true))
                    ->recht(Recht::LastschriftErstellen, sonst: 'Als Rücklastschrift übernehmen')
                    ->url(fn (Kontoumsatz $record): string => Lastschriftseite::getUrl([
                        'ruecklaeufer' => 1, 'action' => 'kontoauszug', 'actionArguments' => ['umsatz' => $record->id],
                    ])),
                // Als Symbol wie Berichtigen und Löschen: drei Knöpfe in einer Zeile statt untereinander (1280 px).
                // Enter auf einer markierten Zeile öffnet „Buchen“: Hier gibt es kein Fenster „Ansehen“ (Tastatur).
                Tastatur::markieren(Action::make('buchen'), 'oeffnen')->label('Buchen')->icon('heroicon-o-check-circle')->iconButton()->color('primary')
                    ->visible(fn (Kontoumsatz $record): bool => $record->istOffen())
                    ->recht($buchen)
                    ->modalHeading('Umsatz buchen')->modalWidth(Dialogbreite::BREIT)->modalSubmitActionLabel('Buchen')
                    ->modalDescription(fn (Kontoumsatz $record): string => $record->geldkonto.', '
                        .Anzeige::datum($record->buchungstag).': '.Anzeige::euro($record->betrag))
                    ->schema(fn (Kontoumsatz $record): array => $this->buchungsformular([$record]))
                    ->vorbelegen(fn (Kontoumsatz $record): array => $this->buchungsvorbelegung([$record]))
                    // Kontoauszug am Stück abarbeiten (wie „Festschreiben und nächste“ im Kassenbuch): bucht und öffnet gleich den nächsten offenen Umsatz
                    ->extraModalFooterActions(fn (Action $action): array => [
                        // Strg+Enter löst ihn aus (Tastatur)
                        Tastatur::markieren($action->makeModalSubmitAction('buchenWeiter', ['weiter' => true]), 'weiter')
                            ->label('Buchen und nächster')->icon('heroicon-o-forward')->color('gray'),
                    ])
                    ->action(function (array $data, array $arguments, Kontoumsatz $record): void {
                        // Reihenfolge vor dem Buchen: Mit dem Filter „zu erledigen“ verschwindet der Umsatz danach aus der Liste
                        $folgende = ($arguments['weiter'] ?? false) ? $this->folgendeUmsaetze($record->id) : null;
                        if (! $this->buchen($data, [$record]) || $folgende === null) {
                            return;
                        }
                        $this->naechstenOeffnen($folgende);
                    }),
                Action::make('berichtigen')->label('Berichtigen')->icon('heroicon-o-pencil')->iconButton()
                    ->visible(fn (Kontoumsatz $record): bool => $record->istBerichtigbar())
                    ->recht($buchen, sonst: 'Berichtigen')
                    ->schema([...$this->umsatzfelder(), $this->begruendung()])->modalSubmitActionLabel('Speichern')
                    ->vorbelegen(fn (Kontoumsatz $record): array => [
                        ...$record->only(['geldkonto_id', 'buchungstag', 'gegenpartei_name', 'gegenpartei_iban', 'verwendungszweck']),
                        'betrag' => str_replace('.', ',', $record->betrag),
                    ])
                    ->action(fn (array $data, Kontoumsatz $record) => $this->speichern(fn () => app(Kontoumsaetze::class)->berichtigen(
                        $record->id, self::umsatzwerte($data), $data['begruendung'],
                    ))),
                Action::make('loeschen')->label('Löschen')->icon('heroicon-o-trash')->iconButton()->color('danger')
                    ->visible(fn (Kontoumsatz $record): bool => $record->istBerichtigbar())
                    ->recht($buchen, sonst: 'Löschen')
                    ->modalDescription('Zum Beispiel, wenn der Umsatz doppelt erfasst wurde. Der alte Stand bleibt im Änderungsprotokoll.')
                    ->schema([$this->begruendung()])->modalSubmitActionLabel('Löschen')
                    ->action(fn (array $data, Kontoumsatz $record) => $this->speichern(
                        fn () => app(Kontoumsaetze::class)->loeschen($record->id, $data['begruendung']), 'Gelöscht',
                    )),
            ])
            ->toolbarActions([
                BulkAction::make('geldtransfer')->label('Als Geldtransfer buchen')->icon('heroicon-o-arrows-right-left')->modalSubmitActionLabel('Buchen')
                    ->recht($buchen)
                    ->modalDescription('Geld zwischen eigenen Konten, z. B. Bareinzahlung der Festkasse aufs Girokonto. '
                        .'Die markierten Umsätze müssen zusammen 0 ergeben. Es entsteht keine Einnahme und keine Ausgabe.')
                    ->schema([
                        DatePicker::make('buchungsdatum')->label('Buchungsdatum')->required(),
                        TextInput::make('buchungstext')->label('Buchungstext')->required()->maxLength(200),
                    ])
                    ->vorbelegen(fn (Collection $records): array => [
                        'buchungsdatum' => $records->max('buchungstag'),
                        'buchungstext' => 'Geldtransfer',
                    ])
                    ->action(fn (array $data, Collection $records) => $this->speichern(fn () => app(Buchungen::class)->erfassen(
                        Buchungsart::Geldtransfer, $data['buchungsdatum'], $data['buchungstext'],
                        array_map(intval(...), array_values($records->modelKeys())), [],
                    ), 'Gebucht'))
                    ->deselectRecordsAfterCompletion(),
                // Beitragseingänge am Stück (28.11.2026): buchen und der eindeutig passenden Forderung zuordnen; der Rest wird gemeldet
                BulkAction::make('alsBeitrag')->label('Als Beitrag buchen')->icon('heroicon-o-banknotes')
                    ->recht($buchen)
                    ->visible(fn (): bool => Zahlungseingangsliste::canAccess())
                    ->requiresConfirmation()->modalHeading('Als Beitrag buchen')->modalSubmitActionLabel('Buchen und zuordnen')
                    ->modalDescription('Jeder markierte Eingang, der eindeutig zu einer offenen Beitragsforderung passt, wird mit der Kategorie '
                        .'ihrer Beitragsart gebucht und der Forderung zugeordnet. Eingänge ohne eindeutigen Vorschlag, Überzahlungen und Ausgaben '
                        .'werden übersprungen und danach genannt.')
                    ->action(function (Collection $records): void {
                        $ergebnis = null;
                        if (! $this->regelnBeachten(function () use ($records, &$ergebnis): void {
                            $ergebnis = app(Beitragseingaenge::class)->alleBuchen((int) auth()->id(),
                                array_map(intval(...), array_values($records->modelKeys())));
                        }) || $ergebnis === null) {
                            return;
                        }
                        $this->beitragsergebnisMelden($ergebnis);
                        $this->flushCachedTableRecords();
                    })
                    ->deselectRecordsAfterCompletion(),
                // Eine Zahlung in mehreren Überweisungen, z. B. wegen eines Überweisungslimits (24.11.2026, 10.7):
                // eine Buchung mit allen Umsätzen, damit Beleg, Projekt und Berichte eine Ausgabe zeigen statt zwei
                BulkAction::make('gemeinsam')->label('Gemeinsam buchen')->icon('heroicon-o-check-circle')
                    ->recht($buchen)
                    ->modalHeading('Umsätze gemeinsam buchen')->modalWidth(Dialogbreite::BREIT)->modalSubmitActionLabel('Buchen')
                    ->modalDescription(fn (Collection $records): string => self::beschreibung(self::geordnet($records)))
                    // Vor dem Dialog, damit niemand ein Formular ausfüllt, das sich nicht buchen lässt
                    ->beforeFormFilled(function (BulkAction $action, Collection $records): void {
                        if (($grund = self::nichtGemeinsam(self::geordnet($records))) !== null) {
                            Notification::make()->danger()->title('Nicht möglich')->body($grund)->send();
                            $action->cancel();
                        }
                    })
                    ->schema(fn (Collection $records): array => $this->buchungsformular(self::geordnet($records)))
                    ->vorbelegen(fn (Collection $records): array => $this->buchungsvorbelegung(self::geordnet($records)))
                    ->action(fn (array $data, Collection $records) => $this->buchen($data, self::geordnet($records)))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->checkIfRecordIsSelectableUsing(fn (Kontoumsatz $record): bool => $record->istOffen())
            ->headerActions([
                Action::make('einlesen')->label('Kontoauszug einlesen')->icon('heroicon-o-arrow-up-tray')
                    ->recht($buchen)
                    ->modalWidth(Dialogbreite::NORMAL)->modalSubmitActionLabel('Einlesen')
                    ->modalDescription('camt.053 oder camt.052 (XML oder ZIP mit mehreren Tagen): bringt die Umsätze; schon eingelesene werden '
                        .'übersprungen. PDF: der Auszug der Bank als Nachweis; danach prüfst du, was Fundus darauf erkannt hat. '
                        .'Das Konto ergibt sich aus der IBAN.')
                    ->schema([
                        Zwischenablage::mehrere()->label('Kontoauszüge')->required()->live()
                            ->acceptedFileTypes(['application/xml', 'text/xml', 'application/zip', 'application/x-zip-compressed', 'application/pdf'])
                            ->erlaeuterung('Eine oder mehrere Dateien: camt als XML oder ZIP, Auszüge als PDF. Jede wird als Dokument „Kontoauszug“ abgelegt.'),
                        Html::make(fn (Get $get): string => $this->vorschau($get('dateien'))),
                    ])
                    ->action(function (array $data): void {
                        $pdfs = Zwischenablage::mitDateien($data, fn (array $dateien): array => $this->einlesen($dateien));
                        if ($pdfs !== []) {
                            $this->auszuegePruefen($pdfs);
                        }
                    }),
                // Bankabruf (10.7, 8.12.2026): nur mit eingerichtetem Bank-Container; das Ergebnis kommt über wire:poll
                $this->bankabrufAktion(),
                Action::make('erfassen')->label('Umsatz erfassen')->icon('heroicon-o-plus')
                    ->recht($buchen)
                    ->modalDescription('Für Barkasse und Konten ohne Auszugsdatei. Einnahmen positiv, Ausgaben mit Minus.')
                    ->schema($this->umsatzfelder())->modalSubmitActionLabel('Erfassen')
                    ->vorbelegen(['buchungstag' => now()->toDateString()])
                    ->action(function (array $data): void {
                        $this->speichern(fn () => app(Kontoumsaetze::class)->erfassen(
                            (int) $data['geldkonto_id'], (string) $data['buchungstag'],
                            Kassenbuchformular::betragLesen($data['betrag'] ?? null), self::angaben($data),
                        ), 'Erfasst');
                    }),
            ])
            ->emptyStateHeading('Noch keine Kontoumsätze')
            ->emptyStateDescription('Kontoauszüge aus dem Online-Banking hier einlesen. Umsätze der Barkasse und von Konten ohne Auszugsdatei werden von Hand erfasst.'));
    }

    /**
     * Formular „Buchen“: Text und Zeilen. Die Auswahl einer Kategorie oben füllt die Zeilen
     * mit dem Vorschlag (eine Sphäre oder Aufteilungsschlüssel, 10.5); danach ist alles änderbar.
     *
     * Das Buchungsdatum ist der Tag des Umsatzes und nicht änderbar (23.11.2026): Der Verein rechnet nach
     * Zahlungsfluss, ein anderes Datum ließe Kassenbuch und Kontoauszug auseinanderlaufen. Es steht in der
     * Überschrift des Dialogs. Die Zeilen müssen den Umsatzbetrag ergeben („summe“, Restzeile).
     *
     * Mehrere Umsätze („Gemeinsam buchen“) gelten als eine Zahlung: Betrag ist ihre Summe, Tag der des
     * letzten Umsatzes (24.11.2026), denn erst dann ist die Zahlung vollständig.
     *
     * @param  non-empty-list<Kontoumsatz>  $umsaetze  nach Tag geordnet
     * @return list<Field|Grid>
     */
    private function buchungsformular(array $umsaetze): array
    {
        $betrag = self::summe($umsaetze);
        $tag = self::letzter($umsaetze)->buchungstag;
        $ids = array_map(fn (Kontoumsatz $umsatz): int => $umsatz->id, $umsaetze);

        return [
            // Nur für Kategorieauswahl und Vorschlag; gespeichert wird der Tag des Umsatzes
            Hidden::make('buchungsdatum')->dehydrated(false),
            Hidden::make('summe')->dehydrated(false),
            // Erkannte Förder-Auszahlung (A9): wird nach dem Buchen an der Auszahlung vermerkt
            Hidden::make('antrag_auszahlung_id'),
            TextInput::make('buchungstext')->label('Buchungstext')->required()->maxLength(200),
            Select::make('vorschlag')->label('Kategorie (füllt die Zeilen mit dem Vorschlag)')
                ->options(fn (Get $get): array => Kassenbuchformular::kategorien(Kassenbuchformular::datum($get('buchungsdatum'))))
                ->searchable()->live()->dehydrated(false)
                ->afterStateUpdated(function (mixed $state, Get $get, Set $set) use ($betrag, $tag): void {
                    if ($state !== null) {
                        Kassenbuchformular::vorschlagUebernehmen((int) $state, $betrag, $tag, $set);
                        // Förder-Auszahlung (A9): das Projekt aus dem Beschluss bleibt beim Wechsel der Kategorie stehen
                        if (filled($get('antrag_auszahlung_id')) && ($projekt = app(Auszahlungen::class)->projektZurAuszahlung((int) $get('antrag_auszahlung_id'))) !== null) {
                            $set('zeilen', array_map(fn (array $zeile): array => array_merge($zeile, ['projekt' => $projekt]), (array) $get('zeilen')));
                        }
                    }
                }),
            Kassenbuchformular::zeilen(mitRest: true),
            // Passende Belege ohne Buchung, bester zuerst (10.6.1, 21.11.2026)
            Select::make('beleg_ids')->label('Belege (optional)')->multiple()
                ->options(fn (): array => Belegliste::trefferauswahl(app(Belegabgleich::class)->belegeZuUmsaetzen($ids)))
                ->searchable()
                // Suche über alle Belege: Bei einer Auslagenerstattung passt keine Einzelrechnung zum Betrag
                ->getSearchResultsUsing(fn (string $search): array => Buchungsliste::belegsuche($search))
                ->getOptionLabelsUsing(fn (array $values): array => Buchungsliste::belegsuche('', nur: $values))
                ->erlaeuterung('Vorgeschlagen werden Belege ohne Buchung mit gleichem Betrag im Zeitraum; Rechnungsnummer, IBAN und Name zählen dazu. Weitere Belege (z. B. mehrere Rechnungen einer Auslagenerstattung) über die Suche nach Nummer oder Aussteller.'),
            ...$this->beitragsfelder($umsaetze),
            ...$this->spendenfelder($umsaetze, $tag),
        ];
    }

    /**
     * Geldspende gleich mit dem Buchen (28.11.2026, 9.1): Steht in einer Zeile eine Spendenkategorie
     * (Vereinsparameter „spenden.kategorien“), fragt der Dialog nach Spender und Zweckbindung. Leer = anonym.
     * Nur bei Einnahmen; ausgeblendete Felder werden nicht gespeichert, also entsteht dann auch keine Spende.
     *
     * @param  non-empty-list<Kontoumsatz>  $umsaetze
     * @return list<Field|Grid>
     */
    private function spendenfelder(array $umsaetze, string $tag): array
    {
        if (Betrag::cent(self::summe($umsaetze)) <= 0) {
            return [];
        }
        $kategorien = app(Spenden::class)->kategorien($tag);
        $sichtbar = fn (Get $get): bool => $kategorien !== [] && collect((array) $get('zeilen'))
            ->contains(fn (mixed $zeile): bool => is_array($zeile) && in_array((int) ($zeile['kategorie'] ?? 0), $kategorien, true));
        $gegenpartei = self::letzter($umsaetze)->gegenpartei_name;

        return [
            Grid::make(3)->visible($sichtbar)->columnSpanFull()->schema([
                Checkbox::make('spende_erfassen')->label('Als Geldspende erfassen')->default(true)->live()
                    ->extraFieldWrapperAttributes(['style' => 'padding-top: 2rem'], merge: true),
                PartnerAnlegen::an(Auswahlfeld::partner('spende_partner', 'Spender (leer = anonym)'), Recht::KassenbuchBuchen,
                    fn (): ?array => $gegenpartei === null ? null : ['name' => $gegenpartei])
                    ->visible(fn (Get $get): bool => (bool) $get('spende_erfassen')),
                Select::make('spende_projekt')->label('Zweckbindung (Projekt, sonst aus der Zeile)')->searchable()
                    ->options(fn (): array => app(Projekte::class)->auswahl())
                    ->visible(fn (Get $get): bool => (bool) $get('spende_erfassen')),
            ]),
        ];
    }

    /**
     * „Beitrag gleich zuordnen“ unten im Dialog (28.11.2026): nur bei einem Eingang mit eindeutigem Vorschlag und nur,
     * wer Namen sehen darf (wie Zahlungseingänge). Angehakt vorbelegt; abwählen, wenn es doch kein Beitrag ist.
     *
     * @param  non-empty-list<Kontoumsatz>  $umsaetze
     * @return list<Field>
     */
    private function beitragsfelder(array $umsaetze): array
    {
        if (count($umsaetze) > 1 || str_starts_with($umsaetze[0]->betrag, '-')) {
            return [];
        }

        // Vorschlag und Text stehen beim Öffnen im Formular fest: Ändert sich die Lage, bis jemand bucht (die Forderung ist
        // inzwischen bezahlt), meldet das Zuordnen den Fehler, statt still ohne Zuordnung zu buchen
        return [
            Hidden::make('beitrag_forderung'),
            Hidden::make('beitrag_text')->dehydrated(false),
            Checkbox::make('beitrag_zuordnen')
                ->label(fn (Get $get): string => 'Beitrag gleich zuordnen: '.$get('beitrag_text'))
                ->erlaeuterung(fn (Get $get): ?string => $get('beitrag_hinweis'))
                ->visible(fn (Get $get): bool => filled($get('beitrag_forderung')))
                ->columnSpanFull(),
            Hidden::make('beitrag_hinweis')->dehydrated(false),
        ];
    }

    /**
     * Eindeutiger Beitragsvorschlag zum Umsatz, einmal je Anfrage.
     *
     * @return array{forderung_id: int, text: string, offen: string, betrag: string, kategorie: int|null, ueberzahlt: bool}|null
     */
    private function beitragsvorschlag(Kontoumsatz $umsatz): ?array
    {
        if (! $umsatz->istOffen() || str_starts_with($umsatz->betrag, '-') || ! Zahlungseingangsliste::canAccess()) {
            return null;
        }
        if (! array_key_exists($umsatz->id, $this->beitragsvorschlaege)) {
            $this->beitragsvorschlaege[$umsatz->id] = app(Beitragseingaenge::class)->vorschlag($umsatz->id);
        }

        return $this->beitragsvorschlaege[$umsatz->id];
    }

    /**
     * Vorbelegung für „Buchen“: Datum und Text aus dem Umsatz, dazu der beste passende Beleg und die Kategorie früherer
     * Buchungen mit derselben Gegenpartei (21.11.2026). Nur ein Vorschlag (I35).
     * Ohne Kategorie steht der Umsatzbetrag in einer Zeile, damit niemand ihn abtippen muss (23.11.2026).
     * Bei mehreren Umsätzen zählen Summe und letzter Umsatz (wie im Formular).
     *
     * @param  non-empty-list<Kontoumsatz>  $umsaetze  nach Tag geordnet
     * @return array<string, mixed>
     */
    private function buchungsvorbelegung(array $umsaetze): array
    {
        $betrag = self::summe($umsaetze);
        $umsatz = self::letzter($umsaetze);
        $werte = [
            'buchungsdatum' => $umsatz->buchungstag,
            'summe' => $betrag,
            'zeilen' => [['rest' => false, 'betrag' => $betrag, 'kategorie' => null, 'sphaere' => null, 'projekt' => null, 'text' => null]],
            'buchungstext' => $umsatz->verwendungszweck ?? $umsatz->gegenpartei_name,
            'beleg_ids' => array_slice(array_column(app(Belegabgleich::class)->belegeZuUmsaetzen(
                array_map(fn (Kontoumsatz $u): int => $u->id, $umsaetze),
            ), 'id'), 0, 1),
        ];
        $kategorie = app(Belegabgleich::class)->kategorieAusVorgeschichte($umsatz->gegenpartei_iban, $umsatz->gegenpartei_name, $umsatz->buchungstag);
        // Passt der Eingang eindeutig zu einer Beitragsforderung: Zuordnung angehakt und die Kategorie der Beitragsart vor
        // der aus früheren Buchungen, denn die Beitragsart sagt genauer, wohin Beitragseingänge gehören (5.4)
        $beitrag = count($umsaetze) === 1 ? $this->beitragsvorschlag($umsatz) : null;
        if ($beitrag !== null) {
            $werte['beitrag_forderung'] = $beitrag['forderung_id'];
            $werte['beitrag_text'] = $beitrag['text'].', '.Anzeige::euro($beitrag['betrag']);
            $werte['beitrag_hinweis'] = $beitrag['ueberzahlt'] ? 'Der Eingang ist höher als offen ('.Anzeige::euro($beitrag['offen'])
                .'). Der Rest bleibt am Eingang; unter Zahlungseingänge als Guthaben oder einer weiteren Forderung zuordnen.' : null;
            $werte['beitrag_zuordnen'] = true;
            $kategorie = $beitrag['kategorie'] ?? $kategorie;
        }
        if (count($umsaetze) === 1 && ! str_starts_with($umsatz->betrag, '-')) {
            $werte['spende_partner'] = app(Spenden::class)->spenderVorschlag($umsatz->id);
        }
        if ($kategorie !== null) {
            try {
                $werte['vorschlag'] = $kategorie;
                $werte['zeilen'] = Kassenbuchformular::fuerFormular(app(Buchungen::class)->vorschlag($kategorie, $betrag, $umsatz->buchungstag));
            } catch (\DomainException) {
                // Kategorie gilt am Buchungstag nicht mehr: dann ohne Vorschlag
                unset($werte['vorschlag']);
            }
        }

        if (count($umsaetze) !== 1) {
            return $werte;
        }
        $werte = self::foerderungVorbelegen($werte, $umsatz, $betrag);

        return isset($werte['antrag_auszahlung_id']) ? $werte : self::gebuehrAbtrennen($werte, $umsatz);
    }

    /**
     * Rücklastschrift mit Entgelt der Bank (10.12.2026, Fachkonzept 8.4, Beispiel 1 in 10.4): zwei Zeilen statt
     * einer, der Betrag ohne Entgelt (Kategorie der Beitragsart, sonst wie bisher erraten) und das Entgelt mit der
     * Kategorie aus „kassenbuch.kategorie_bankgebuehr“. Fehlt eine Kategorie, bleibt ihre Zeile mit Betrag, aber leer.
     *
     * @param  array<string, mixed>  $werte
     * @return array<string, mixed>
     */
    private static function gebuehrAbtrennen(array $werte, Kontoumsatz $umsatz): array
    {
        $teile = app(Bankgebuehren::class)->aufteilung($umsatz->id);
        if ($teile === null) {
            return $werte;
        }
        $kategorie = $teile['kategorie'] ?? (isset($werte['vorschlag']) ? (int) $werte['vorschlag'] : null);
        $werte['vorschlag'] = $kategorie;
        $werte['zeilen'] = [
            ...self::zeilenMit($kategorie, $teile['betrag'], $umsatz->buchungstag, null),
            ...self::zeilenMit($teile['gebuehr_kategorie'], $teile['gebuehr'], $umsatz->buchungstag,
                $teile['ruecklastschrift'] ? 'Rücklastschriftgebühr' : 'Entgelt der Bank'),
        ];

        return $werte;
    }

    /**
     * Zeilen nach dem Vorschlag der Kategorie, ohne Kategorie eine leere Zeile mit Betrag
     *
     * @return list<array<string, mixed>>
     */
    private static function zeilenMit(?int $kategorie, string $betrag, string $tag, ?string $text): array
    {
        if ($kategorie !== null) {
            try {
                return Kassenbuchformular::fuerFormular(app(Buchungen::class)->vorschlag($kategorie, $betrag, $tag, $text));
            } catch (\DomainException) {
                // Kategorie gilt am Buchungstag nicht mehr: dann ohne Kategorie
            }
        }

        return [['rest' => false, 'betrag' => str_replace('.', ',', $betrag), 'kategorie' => null, 'sphaere' => null, 'projekt' => null, 'text' => $text]];
    }

    /**
     * Ausgabe zu einer freigegebenen Förder-Auszahlung (A9, Fachkonzept 13.7): Text, Projekt aus dem Beschluss und die
     * Kategorie der letzten Förderung vorbelegen; die Auszahlung merkt sich nach dem Buchen die Buchung.
     *
     * @param  array<string, mixed>  $werte
     * @return array<string, mixed>
     */
    private static function foerderungVorbelegen(array $werte, Kontoumsatz $umsatz, string $betrag): array
    {
        $dienst = app(Auszahlungen::class);
        $auszahlung = $dienst->zumUmsatz($umsatz->id);
        if ($auszahlung === null) {
            return $werte;
        }
        $projekt = $dienst->projektZurAuszahlung($auszahlung);
        $werte['antrag_auszahlung_id'] = $auszahlung;
        $werte['buchungstext'] = $dienst->buchungstext($auszahlung);
        $kategorie = $werte['vorschlag'] ?? $dienst->letzteKategorie();
        if ($kategorie !== null && ! isset($werte['vorschlag'])) {
            try {
                $werte['zeilen'] = Kassenbuchformular::fuerFormular(app(Buchungen::class)->vorschlag((int) $kategorie, $betrag, $umsatz->buchungstag));
                $werte['vorschlag'] = $kategorie;
            } catch (\DomainException) {
                // Kategorie gilt am Buchungstag nicht mehr: dann ohne Vorschlag
            }
        }
        if ($projekt !== null) {
            $werte['zeilen'] = array_map(fn (array $zeile): array => array_merge($zeile, ['projekt' => $projekt]), (array) $werte['zeilen']);
        }

        return $werte;
    }

    /**
     * Einen oder mehrere Umsätze als eine Buchung erfassen, mit den gewählten Belegen in derselben Transaktion:
     * Scheitert das Verknüpfen, gibt es auch keine Buchung.
     *
     * @param  array<string, mixed>  $data
     * @param  non-empty-list<Kontoumsatz>  $umsaetze  nach Tag geordnet
     */
    private function buchen(array $data, array $umsaetze): bool
    {
        return $this->speichern(function () use ($data, $umsaetze): void {
            // Auch die Dienstschicht soll nichts Unbuchbares bekommen, falls der Dialog umgangen wird
            if (($grund = self::nichtGemeinsam($umsaetze)) !== null) {
                throw new \DomainException($grund);
            }
            DB::transaction(function () use ($data, $umsaetze): void {
                $buchung = app(Buchungen::class)->erfassen(
                    // Datum = Tag des (letzten) Umsatzes, fest (23. und 24.11.2026): gebucht wird, wann das Geld floss
                    Buchungsart::EinnahmeAusgabe, self::letzter($umsaetze)->buchungstag, $data['buchungstext'],
                    array_map(fn (Kontoumsatz $umsatz): int => $umsatz->id, $umsaetze),
                    Kassenbuchformular::ausFormular($data['zeilen'] ?? []),
                );
                // Auch mehrere Belege, z. B. alle Rechnungen einer Auslagenerstattung
                $belege = array_map(intval(...), array_values(array_filter((array) ($data['beleg_ids'] ?? []))));
                if ($belege !== []) {
                    app(Belege::class)->verknuepfenAlle($belege, [$buchung]);
                }
                if ($data['spende_erfassen'] ?? false) {
                    app(Spenden::class)->zurBuchung($buchung, self::zahl($data['spende_partner'] ?? null), self::zahl($data['spende_projekt'] ?? null));
                }
                if (filled($data['antrag_auszahlung_id'] ?? null) && count($umsaetze) === 1) {
                    app(Auszahlungen::class)->buchungVermerken((int) $data['antrag_auszahlung_id'], $buchung);
                }
                if (count($umsaetze) === 1 && ($data['beitrag_zuordnen'] ?? false) && filled($data['beitrag_forderung'] ?? null)) {
                    app(Beitragseingaenge::class)->zuordnen((int) auth()->id(), $umsaetze[0]->id, (int) $data['beitrag_forderung']);
                }
            });
        }, ($data['beitrag_zuordnen'] ?? false) && filled($data['beitrag_forderung'] ?? null) ? 'Gebucht und Beitrag zugeordnet' : 'Gebucht');
    }

    /** @param  array{gebucht: list<int>, uebersprungen: array<int, string>}  $ergebnis */
    private function beitragsergebnisMelden(array $ergebnis): void
    {
        $anzahl = count($ergebnis['gebucht']);
        $rest = array_map(fn (int $id, string $grund): string => 'Nr. '.$id.': '.$grund,
            array_keys($ergebnis['uebersprungen']), $ergebnis['uebersprungen']);
        $meldung = Notification::make()
            ->title(match ($anzahl) {
                0 => 'Kein Eingang als Beitrag gebucht',
                1 => '1 Eingang gebucht und zugeordnet',
                default => $anzahl.' Eingänge gebucht und zugeordnet',
            })
            ->body($rest === [] ? null : 'Übersprungen: '.implode('; ', $rest));
        ($rest === [] ? $meldung->success() : $meldung->warning()->persistent())->send();
    }

    /**
     * Die Umsätze nach $umsatzId in Reihenfolge und mit den Filtern der Liste (für „Buchen und nächster“).
     *
     * @return list<int>
     */
    private function folgendeUmsaetze(int $umsatzId): array
    {
        $ids = array_values(array_map(intval(...),
            $this->getFilteredSortedTableQuery()?->select('kontoumsatz.id')->pluck('kontoumsatz.id')->all() ?? []));
        $stelle = array_search($umsatzId, $ids, true);

        return is_int($stelle) ? array_slice($ids, $stelle + 1) : [];
    }

    /**
     * Den ersten noch offenen Umsatz aus $folgende im Dialog „Buchen“ öffnen. Gebucht sein kann inzwischen auch einer
     * aus der Liste, etwa über „Gemeinsam buchen“ in einem zweiten Fenster.
     *
     * @param  list<int>  $folgende
     */
    private function naechstenOeffnen(array $folgende): void
    {
        $gebucht = $folgende === [] ? [] : DB::table('buchung_kontoumsatz_gueltig')->whereIn('kontoumsatz_id', $folgende)
            ->pluck('kontoumsatz_id')->map(fn (mixed $id): int => (int) $id)->all();
        foreach ($folgende as $id) {
            if (! in_array($id, $gebucht, true)) {
                $this->replaceMountedAction('buchen', context: ['table' => true, 'recordKey' => (string) $id]);

                return;
            }
        }
        Notification::make()->info()->title('Kein weiterer offener Umsatz in dieser Liste')->send();
    }

    /**
     * Warum die Umsätze nicht zusammen eine Buchung sein können, sonst null. Einnahmen und Ausgaben gemischt
     * sind keine Zahlung in Teilen: Geld zwischen eigenen Konten ist ein Geldtransfer (E-31), alles andere
     * wird einzeln gebucht.
     *
     * @param  non-empty-list<Kontoumsatz>  $umsaetze
     */
    private static function nichtGemeinsam(array $umsaetze): ?string
    {
        foreach ($umsaetze as $umsatz) {
            if (! $umsatz->istOffen()) {
                return 'Umsatz Nr. '.$umsatz->id.' ist schon gebucht.';
            }
        }
        $vorzeichen = array_unique(array_map(fn (Kontoumsatz $umsatz): bool => str_starts_with($umsatz->betrag, '-'), $umsaetze));
        if (count($vorzeichen) > 1) {
            return 'Gemeinsam buchen geht nur mit lauter Einnahmen oder lauter Ausgaben. Geld zwischen eigenen Konten bitte als Geldtransfer buchen.';
        }

        return null;
    }

    /**
     * Die markierten Umsätze nach Tag (und Nummer), damit „der letzte“ überall derselbe ist.
     *
     * @param  Collection<int, Kontoumsatz>  $records
     * @return non-empty-list<Kontoumsatz>
     */
    private static function geordnet(Collection $records): array
    {
        $umsaetze = array_values($records->sortBy([['buchungstag', 'asc'], ['id', 'asc']])->all());
        if ($umsaetze === []) {
            // Filament ruft eine Sammelaktion nur mit Auswahl auf; das hier ist die Absicherung
            throw new \DomainException('Bitte mindestens einen Umsatz markieren.');
        }

        return $umsaetze;
    }

    /** @param  non-empty-list<Kontoumsatz>  $umsaetze */
    private static function summe(array $umsaetze): string
    {
        // Auf den Cent genau wie die Datenbank (I15), nicht als Gleitkommazahl
        return Betrag::euro(array_sum(array_map(fn (Kontoumsatz $umsatz): int => Betrag::cent($umsatz->betrag), $umsaetze)));
    }

    /** @param  non-empty-list<Kontoumsatz>  $umsaetze */
    private static function letzter(array $umsaetze): Kontoumsatz
    {
        return $umsaetze[array_key_last($umsaetze)];
    }

    /**
     * Überschrift-Zusatz „2 Umsätze, Girokonto, 23.03.2026 und 24.03.2026: −3.500,00 €“: Was gebucht wird, ohne dass
     * jemand die Liste im Kopf behalten muss.
     *
     * @param  non-empty-list<Kontoumsatz>  $umsaetze
     */
    private static function beschreibung(array $umsaetze): string
    {
        $konten = implode(', ', array_unique(array_map(fn (Kontoumsatz $umsatz): string => (string) $umsatz->geldkonto, $umsaetze)));
        $tage = array_values(array_unique(array_map(fn (Kontoumsatz $umsatz): string => Anzeige::datum($umsatz->buchungstag), $umsaetze)));
        $letzterTag = array_pop($tage);
        $tagtext = $tage === [] ? $letzterTag : implode(', ', $tage).' und '.$letzterTag;
        $anzahl = count($umsaetze) === 1 ? '1 Umsatz' : count($umsaetze).' Umsätze';

        return $anzahl.', '.$konten.', '.$tagtext.': '.Anzeige::euro(self::summe($umsaetze))
            .'. Gebucht wird am Tag des letzten Umsatzes.';
    }

    /**
     * Umsätze, die Fundus als Rückläufer einer eigenen Lastschrift erkennt und die noch keine Rücklastschrift sind;
     * einmal je Anfrage, nicht je Zeile.
     *
     * @return list<int>
     */
    private function ruecklaeufer(): array
    {
        return $this->ruecklaeufer ??= array_column(app(Ruecklastschriften::class)->ausKontoauszug(), 'kontoumsatz_id');
    }

    /** @return list<Field> */
    private function umsatzfelder(): array
    {
        return [
            Select::make('geldkonto_id')->label('Konto')->options(fn (): array => Kassenbuchformular::geldkonten())->required(),
            DatePicker::make('buchungstag')->label('Tag')->required(),
            Kassenbuchformular::betragFeld(nullErlaubt: false),
            TextInput::make('gegenpartei_name')->label('Gegenpartei (optional)')->maxLength(200),
            TextInput::make('gegenpartei_iban')->label('IBAN der Gegenpartei (optional)')->maxLength(40),
            TextInput::make('verwendungszweck')->label('Verwendungszweck (optional)')->maxLength(500),
        ];
    }

    private function begruendung(): Textarea
    {
        return Begruendungsfeld::korrektur();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string|int|null>
     */
    private static function umsatzwerte(array $data): array
    {
        return [
            'geldkonto_id' => (int) $data['geldkonto_id'],
            'buchungstag' => (string) $data['buchungstag'],
            'betrag' => Kassenbuchformular::betragLesen($data['betrag'] ?? null),
            ...self::angaben($data),
        ];
    }

    /**
     * Die freien Angaben eines Umsatzes (leer wird im Dienst zu null).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private static function angaben(array $data): array
    {
        $angaben = [];
        foreach (['gegenpartei_name', 'gegenpartei_iban', 'verwendungszweck'] as $feld) {
            $angaben[$feld] = isset($data[$feld]) ? (string) $data[$feld] : null;
        }

        return $angaben;
    }

    /** Vorschau im Dialog, sobald Dateien hochgeladen sind: was eingelesen würde (10.7). */
    private function vorschau(mixed $dateien): string
    {
        $html = '';
        foreach (is_array($dateien) ? $dateien : [$dateien] as $datei) {
            if (! $datei instanceof TemporaryUploadedFile) {
                continue;
            }
            $name = $datei->getClientOriginalName();
            try {
                $html .= self::istPdf($datei->getRealPath())
                    ? Auszugsvorschau::pdf($name, app(PdfAuszugleser::class)->lesen($datei->getRealPath()))
                    : Auszugsvorschau::html(app(Kontoauszuege::class)->vorschau($datei->getRealPath(), $name));
            } catch (\DomainException $e) {
                $html .= Auszugsvorschau::meldung($name.': '.$e->getMessage());
            }
        }

        return $html;
    }

    /**
     * Umsätze aus camt einlesen, PDFs als Dokument ablegen. Alles oder nichts: Lehnt Fundus eine Datei ab, bleibt der
     * Dialog offen und keine ist gespeichert.
     *
     * @param  list<array{pfad: string, name: string}>  $dateien
     * @return list<int> Dokumente der PDFs, die jetzt zu prüfen sind, ältester Auszug zuerst
     */
    private function einlesen(array $dateien): array
    {
        $summe = null;
        $pdfs = [];
        if (! $this->regelnBeachten(function () use ($dateien, &$summe, &$pdfs): void {
            DB::transaction(function () use ($dateien, &$summe, &$pdfs): void {
                foreach ($dateien as $datei) {
                    if (self::istPdf($datei['pfad'])) {
                        $id = app(PdfKontoauszuege::class)->hochladen($datei['pfad'], $datei['name']);
                        $pdfs[$id] = app(PdfKontoauszuege::class)->angaben($id)->bis ?? '9999';

                        continue;
                    }
                    $ergebnis = app(Kontoauszuege::class)->einlesen($datei['pfad'], $datei['name']);
                    $summe = ['neu' => ($summe['neu'] ?? 0) + $ergebnis['neu'], 'doppelt' => ($summe['doppelt'] ?? 0) + $ergebnis['doppelt']];
                }
            });
        })) {
            return [];
        }
        if ($summe !== null) {
            Notification::make()->success()
                ->title($summe['neu'] === 1 ? '1 Umsatz eingelesen' : $summe['neu'].' Umsätze eingelesen')
                ->body($summe['doppelt'] === 0 ? null : $summe['doppelt'].' schon vorhandene übersprungen.')
                ->send();
        }
        asort($pdfs);

        return array_keys($pdfs);
    }

    private static function istPdf(string $pfad): bool
    {
        return str_contains((string) file_get_contents($pfad, length: 1024), '%PDF-');
    }

    /**
     * Einen hochgeladenen PDF-Kontoauszug prüfen und speichern (10.7): links die PDF, rechts die erkannten Angaben. Bei
     * mehreren folgt danach der nächste. Wer abbricht, findet die übrigen unter Dokumente als offen und macht dort weiter.
     */
    public function auszugPruefenAction(): Action
    {
        $eintrag = fn (array $arguments): ?\stdClass => Dokumentvorschau::eintrag((int) ($arguments['dokument'] ?? 0));

        return Action::make('auszugPruefen')
            ->recht(Recht::KassenbuchBuchen)
            ->modalHeading(fn (array $arguments): string => 'Kontoauszug prüfen: '.($eintrag($arguments)->titel ?? 'Dokument'))
            ->modalDescription(fn (array $arguments): string => 'Bitte die Angaben mit der PDF vergleichen; nach dem Speichern sind sie unveränderlich.'
                .(($rest = count((array) ($arguments['rest'] ?? []))) === 0 ? '' : ($rest === 1 ? ' Danach folgt noch 1 Auszug.' : " Danach folgen noch {$rest} Auszüge."))
                .' „Später“ lässt den Auszug unter Dokumente offen.')
            ->modalWidth(Dialogbreite::BREIT)->modalSubmitActionLabel('Speichern')->modalCancelActionLabel('Später')
            ->schema(fn (array $arguments): array => ($d = $eintrag($arguments)) === null ? [] : [
                Grid::make(['default' => 1, 'lg' => 9])->columnSpanFull()->schema([
                    View::make('filament.teile.dokument-vorschau')->columnSpan(['lg' => 5])
                        ->viewData(Dokumentvorschau::daten((int) $d->id, (int) $d->version_id, $d->mime, Dokumentvorschau::OHNE_VORSCHAU)),
                    Grid::make(['default' => 1, 'md' => 2])->columnSpan(['lg' => 4])->schema(Auszugsfelder::felder()),
                ]),
            ])
            ->vorbelegen(fn (array $arguments): array => ($d = $eintrag($arguments)) === null ? [] : Auszugsfelder::werte((int) $d->id))
            ->action(function (array $data, array $arguments) use ($eintrag): void {
                $d = $eintrag($arguments) ?? abort(404);
                $angaben = Auszugsfelder::angaben($data);
                if (! $this->regelnBeachten(fn () => app(PdfKontoauszuege::class)->speichern((int) $d->id, ...$angaben, titelSetzen: true))) {
                    return;
                }
                Auszugsfelder::melden($angaben);
                $this->flushCachedTableRecords();
                $rest = array_values(array_map(intval(...), (array) ($arguments['rest'] ?? [])));
                if ($rest !== []) {
                    $this->auszuegePruefen($rest);
                }
            });
    }

    /**
     * Den Prüfdialog für das erste Dokument öffnen, die übrigen folgen nach dem Speichern.
     *
     * @param  non-empty-list<int>  $dokumente
     */
    private function auszuegePruefen(array $dokumente): void
    {
        // Das Dokument steht auch im Kontext: Filament vergleicht nach dem Speichern nur Name und Kontext und hielte den
        // nächsten Auszug sonst für denselben Dialog und schlösse ihn
        $this->replaceMountedAction('auszugPruefen', ['dokument' => $dokumente[0], 'rest' => array_slice($dokumente, 1)], ['dokument' => $dokumente[0]]);
    }

    private static function zahl(mixed $wert): ?int
    {
        return blank($wert) ? null : (int) $wert;
    }

    /** @return list<int> „12, 13“ aus der Adresse als Nummern; alles andere wird ignoriert */
    private static function nummern(mixed $text): array
    {
        return array_values(array_unique(array_map(intval(...), array_filter(
            array_map(trim(...), explode(',', is_string($text) ? $text : '')), ctype_digit(...),
        ))));
    }
}
