<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Adressen\Abgleichergebnis;
use App\Adressen\Adressabgleich;
use App\Adressen\Adressverzeichnis;
use App\Adressen\Adressverzeichnisstand;
use App\Adressen\Fundgrund;
use App\Adressen\Massenabgleich;
use App\Adressen\Strassenschreibweise;
use App\Filament\Bereiche\Mitglieder;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Rechtehinweis;
use App\Filament\Tabelle\Spalte;
use App\Models\Adressabgleichergebnis;
use App\Support\Anzeige;
use App\Support\Suche\Suchmuster;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Support\Enums\IconPosition;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;

/**
 * Reiter „Adressabgleich“: Massenabgleich aller Anschriften mit dem Adressverzeichnis und die
 * Klärungsliste dazu (Fachkonzept 18.7 Nr. 2).
 *
 * Der Lauf geht im Dienst „hintergrund“ in kleinen Schritten (App\Jobs\AdressabgleichSchritt), auch wenn
 * niemand die Seite offen hat (30.11.2026; vorher trieb die Seite ihn per wire:poll an und stand mit
 * dem Fenster still). Die Seite liest nur den Fortschritt nach; am Ende bekommt, wer gestartet hat, eine
 * Rückmeldung (App\Filament\Rueckmeldung).
 */
final class Adressabgleichliste extends Listenseite implements Unterreiter
{
    use ZeigtZaehler;

    /** So viele Vorschläge liefert die Prüfung höchstens je Anschrift (Adressabgleich::pruefen) */
    private const HOECHSTENS_VORSCHLAEGE = 5;

    protected static ?string $cluster = Mitglieder::class;

    protected static ?string $navigationLabel = Stammdatenpflege::TITEL;

    protected static ?string $title = 'Adressabgleich';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'adressabgleich_lauf';

    /** @var array<string, mixed>|null */
    #[Url]
    public ?array $tableFilters = null;

    protected static array $rechte = [Recht::MitgliederSehen];

    public static function unterreiterTitel(): string
    {
        return 'Adressabgleich';
    }

    /** Der Reiter „Stammdatenpflege“ leuchtet auch auf den anderen Unterreitern (Stammdatenpflege) */
    /** @return list<string> */
    public static function getNavigationItemActiveRoutePattern(): array
    {
        return Stammdatenpflege::routen();
    }

    public static function getNavigationBadge(): ?string
    {
        $anzahl = Stammdatenpflege::anzahl();

        return $anzahl > 0 ? (string) $anzahl : null;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Html::make(fn (): string => Stammdatenpflege::unterreiter(self::class)),
            Html::make(fn (): string => $this->stand()),
            Html::make(fn (): string => view('filament.teile.schieberegler', [
                'modell' => 'schaerfe', 'titel' => 'Vergleichsschärfe', 'wert' => $this->schwellen()[0], 'min' => Adressabgleich::UNTERGRENZE, 'max' => 100, 'schritt' => 1,
                'vorgabe' => $this->schwellenVorgabe()[0],
                'hilfe' => 'Ab welcher Ähnlichkeit ein Eintrag im Adressverzeichnis als Treffer gilt. Weiter links zeigt die Liste auch schwächere Treffer als Vorschlag, weiter rechts nur sehr ähnliche, und mehr Anschriften gelten als „nicht gefunden“. Die Grenze für „sicher abweichend“ wandert im gleichen Abstand mit. Gilt nur für diese Ansicht und für Abgleiche ab dem 2.12.2026; die Vorgaben stehen in den Vereinsparametern „Adressprüfung: Schwelle …“.',
            ])->render()),
            EmbeddedTable::make(),
        ]);
    }

    /**
     * Vergleichsschärfe dieser Ansicht = Schwelle „Treffer“ in Prozent (30.11./2.12.2026: der Regler soll die Schärfe
     * steuern, nicht nur die Beschriftung). Leer = Vereinsparameter am Stichtag des Laufs. In der Adresse.
     */
    #[Url]
    public ?int $schaerfe = null;

    /** Regler bewegt: Liste neu zeichnen */
    public function updatedSchaerfe(): void
    {
        $this->schaerfe = $this->schaerfe === null ? null : max(Adressabgleich::UNTERGRENZE, min(100, $this->schaerfe));
        $this->sichten = [];
        $this->flushCachedTableRecords();
    }

    /** @var array{0: int, 1: int}|null Schwellen „Treffer“ und „sicher“ aus den Vereinsparametern, je Aufruf einmal gelesen */
    private ?array $vorgabe = null;

    /** @return array{0: int, 1: int} */
    private function schwellenVorgabe(): array
    {
        $stichtag = (string) (app(Massenabgleich::class)->aktuellerLauf()->stichtag ?? now()->toDateString());
        $parameter = app(Vereinsparameter::class);

        return $this->vorgabe ??= [(int) $parameter->wert('adresspruefung.schwelle_treffer', $stichtag), (int) $parameter->wert('adresspruefung.schwelle_sicher', $stichtag)];
    }

    /**
     * Schwellen dieser Ansicht: „Treffer“ nach dem Regler, „sicher“ im selben Abstand wie in den Vereinsparametern.
     *
     * @return array{0: int, 1: int}
     */
    private function schwellen(): array
    {
        [$treffer, $sicher] = $this->schwellenVorgabe();
        $regler = $this->schaerfe ?? $treffer;

        return [$regler, max($regler, min(100, $sicher + $regler - $treffer))];
    }

    /** @var array<int, array{gruppe: string, vorschlaege: list<array<string, mixed>>}> je Aufruf und Zeile einmal gerechnet */
    private array $sichten = [];

    /**
     * Gruppe und Vorschläge einer Zeile nach dem Regler. Der Lauf hebt alle Treffer mit eigener Ähnlichkeit auf, bester
     * zuerst (Massenabgleich::vorschlaegeJson): Ab der Schwelle „Treffer“ sind sie Vorschläge; genau einer ab „sicher“ ist
     * „sicher abweichend“, sonst „unsicher“; keiner heißt „nicht gefunden“. Die Vorschläge sind immer der Anfang der
     * gespeicherten Liste, darum passen die Nummern beim Übernehmen. Bestätigt, „Hausnummer unbekannt“, außerhalb und
     * nicht prüfbar bleiben, wie der Lauf sie bestimmt hat. Ältere Läufe ohne Ähnlichkeit je Vorschlag zählen mit der des
     * besten.
     *
     * @return array{gruppe: string, vorschlaege: list<array<string, mixed>>}
     */
    private function sicht(Adressabgleichergebnis $record): array
    {
        if (isset($this->sichten[$record->id])) {
            return $this->sichten[$record->id];
        }
        $liste = array_map(fn (array $v): array => $v + ['aehnlichkeit' => $record->aehnlichkeit], $record->vorschlagsliste());
        $abweichend = in_array($record->ergebnis, [Abgleichergebnis::SicherAbweichend->value, Abgleichergebnis::Unsicher->value], true);
        $schwaecher = $record->ergebnis === Abgleichergebnis::NichtGefunden->value && $liste !== []
            && in_array($record->grund, [null, Fundgrund::StrasseFehlt->value, Fundgrund::PlzPasstNicht->value], true);
        if (! $abweichend && ! $schwaecher) {
            return $this->sichten[$record->id] = ['gruppe' => $record->ergebnis, 'vorschlaege' => $record->ergebnis === Abgleichergebnis::NichtGefunden->value ? [] : $liste];
        }
        [$treffer, $sicher] = $this->schwellen();
        $passend = array_values(array_filter($liste, fn (array $v): bool => (int) $v['aehnlichkeit'] >= $treffer));
        $gruppe = match (true) {
            $passend === [] => Abgleichergebnis::NichtGefunden->value,
            count(array_filter($passend, fn (array $v): bool => (int) $v['aehnlichkeit'] >= $sicher)) === 1 && (int) $passend[0]['aehnlichkeit'] >= $sicher => Abgleichergebnis::SicherAbweichend->value,
            default => Abgleichergebnis::Unsicher->value,
        };

        return $this->sichten[$record->id] = ['gruppe' => $gruppe,
            'vorschlaege' => $gruppe === Abgleichergebnis::SicherAbweichend->value ? [$passend[0]] : array_slice($passend, 0, self::HOECHSTENS_VORSCHLAEGE)];
    }

    private function gruppe(Adressabgleichergebnis $record): string
    {
        return $this->sicht($record)['gruppe'];
    }

    /** @return list<array<string, mixed>> */
    private function vorschlaege(Adressabgleichergebnis $record): array
    {
        return $this->sicht($record)['vorschlaege'];
    }

    /** Fortschritt und Liste neu lesen; aufgerufen von wire:poll, solange der Lauf offen ist. Prüft selbst nichts. */
    public function aktualisieren(): void
    {
        $this->flushCachedTableRecords();
    }

    public function table(Table $table): Table
    {
        $aendern = Recht::MitgliedAendern;
        $offen = fn (Adressabgleichergebnis $record): bool => $record->entscheidung === null
            && in_array($this->gruppe($record), [Abgleichergebnis::SicherAbweichend->value, Abgleichergebnis::Unsicher->value], true);

        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => Adressabgleichergebnis::liste((int) (app(Massenabgleich::class)->aktuellerLauf()->id ?? 0)))
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('partnername'))
            ->columns([
                // Suchsprache (V14) über alle Namen des Partners, auch frühere
                Spalte::partner('partnername', 'Partner')->searchable(query: fn (Builder $query, string $search): Builder => $query->whereRaw(
                    ...(new Suchmuster($search))->werteSql("select concat_ws(' ', n.vorname, n.nachname) as wert from personenname n where n.partner_id = a.partner_id
                        union all select o.name from organisationsname o where o.partner_id = a.partner_id"),
                )),
                TextColumn::make('anschrift')->label('Anschrift jetzt')->html()
                    ->state(fn (Adressabgleichergebnis $record): string => $this->anschriftHtml($record)),
                TextColumn::make('vorschlag')->label('Vorschlag')->html()
                    ->state(fn (Adressabgleichergebnis $record): string => $this->vorschlaegeHtml($record)),
                // In diesem Lauf entschiedene Zeilen bleiben stehen und zeigen die Entscheidung (20.11.2026)
                Spalte::status('ergebnis', 'Ergebnis', farben: fn (string $state, Adressabgleichergebnis $record): string => match (true) {
                    $record->entscheidung === 'uebernommen' => 'info',
                    $record->entscheidung === 'so_lassen' => 'gray',
                    $state === 'bestaetigt' => 'success',
                    $this->gruppe($record) === 'sicher_abweichend' => 'warning',
                    $this->gruppe($record) === 'unsicher' => 'danger',
                    $state === 'nicht_gefunden' && self::bittePruefenGrund($record->grund) => 'warning',
                    default => 'gray',
                })
                    ->formatStateUsing(fn (string $state, Adressabgleichergebnis $record): string => match ($record->entscheidung) {
                        'uebernommen' => 'übernommen',
                        'so_lassen' => 'so lassen',
                        default => match ($record->grund) {
                            Fundgrund::Ausserhalb->value => 'außerhalb',
                            Fundgrund::HausnummerFehlt->value => 'Hausnummer unbekannt',
                            default => Abgleichergebnis::from($this->gruppe($record))->bezeichnung(),
                        },
                    })
                    ->tooltip(fn (Adressabgleichergebnis $record): string => ($record->entscheidung !== null ? Abgleichergebnis::from($record->ergebnis)->bezeichnung().', ' : '')
                        .($record->grund !== null ? Fundgrund::from($record->grund)->bezeichnung($record->ort).', ' : '')
                        ."Ähnlichkeit mit dem besten Treffer: {$record->aehnlichkeit} %"),
                TextColumn::make('aehnlichkeit')->label('Ähnlichkeit')->alignEnd()->suffix(' %')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('entscheidung')->label('Entschieden')->placeholder('offen')->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn (string $state): string => $state === 'so_lassen' ? 'so lassen' : 'übernommen'),
            ])
            ->filters([
                SelectFilter::make('stand')->label('Zeigen')->default('offen')
                    ->options([
                        'offen' => 'zu klären (abweichend, unsicher, nicht gefunden, in diesem Lauf entschieden)',
                        'nicht_gefunden' => 'nicht gefunden, bitte prüfen',
                        'hausnummer' => 'Hausnummer in OpenStreetMap unbekannt (Straße stimmt)',
                        'ausserhalb' => 'außerhalb des Kartenauszugs (alte Abgleiche)',
                        'nicht_pruefbar' => 'nicht prüfbar',
                        'entschieden' => 'entschieden',
                        'bestaetigt' => 'bestätigt',
                        'nicht_geprueft' => 'nicht geprüft (Ausland)',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        // Was in diesem Lauf entschieden wurde, bleibt bis zum nächsten Lauf stehen: Wer sich verklickt
                        // hat, sieht es hier. „So lassen“ aus früheren Läufen (vor dem Start entschieden) bleibt weg.
                        // „Nicht gefunden“ zählt mit, außer „außerhalb des Kartenauszugs“ und „Hausnummer in OpenStreetMap
                        // unbekannt“ (30.11.2026, Fundgrund::bittePruefen).
                        'offen' => self::zuKlaeren($query)
                            ->where(fn (Builder $query): Builder => $query->whereNull('adressabgleich_ergebnis.entscheidung')
                                ->orWhereColumn('adressabgleich_ergebnis.entschieden_am', '>=', 'l.gestartet_am')),
                        'entschieden' => $query->whereNotNull('adressabgleich_ergebnis.entscheidung'),
                        'nicht_gefunden' => self::bittePruefen($query),
                        'hausnummer' => $query->where('adressabgleich_ergebnis.grund', Fundgrund::HausnummerFehlt->value)
                            ->whereNull('adressabgleich_ergebnis.entscheidung'),
                        'ausserhalb' => $query->where('adressabgleich_ergebnis.grund', Fundgrund::Ausserhalb->value),
                        'nicht_pruefbar', 'bestaetigt', 'nicht_geprueft' => $query->where('adressabgleich_ergebnis.ergebnis', $data['value']),
                        default => $query,
                    }),
            ])
            ->recordActions([
                // Ohne Rückfrage: Ein Klick speichert sofort (20.11.2026). Wer sich verklickt, sieht die Zeile
                // als „übernommen“ stehen und korrigiert über den Link zum Partner; alter Wert im Änderungsprotokoll.
                Action::make('uebernehmen')->label('Übernehmen')->icon('heroicon-o-check')->link()
                    ->visible(fn (Adressabgleichergebnis $record): bool => $offen($record) && count($this->vorschlaege($record)) === 1)
                    ->recht($aendern)
                    ->action(fn (Adressabgleichergebnis $record) => $this->speichern(
                        fn () => app(Massenabgleich::class)->uebernehmen($record->id, 0, (int) auth()->id()), 'Übernommen')),
                // Mehrere Vorschläge („unsicher“): Auswahlmenü, jeder Eintrag speichert sofort.
                ActionGroup::make(array_map(fn (int $nr): Action => Action::make("vorschlag{$nr}")
                    ->label(fn (Adressabgleichergebnis $record): string => $this->vorschlagText($record, $nr))
                    ->visible(fn (Adressabgleichergebnis $record): bool => $offen($record) && count($this->vorschlaege($record)) > max(1, $nr))
                    ->recht($aendern)
                    ->action(fn (Adressabgleichergebnis $record) => $this->speichern(
                        fn () => app(Massenabgleich::class)->uebernehmen($record->id, $nr, (int) auth()->id()), 'Übernommen')),
                    range(0, self::HOECHSTENS_VORSCHLAEGE - 1)))
                    ->label('Übernehmen')->icon('heroicon-m-chevron-down')->iconPosition(IconPosition::After)->link()->color('primary'),
                Action::make('soLassen')->label('So lassen')->link()->color('gray')
                    ->visible(fn (Adressabgleichergebnis $record): bool => $record->entscheidung === null && $record->ergebnis !== 'bestaetigt')
                    ->recht($aendern)
                    ->action(fn (Adressabgleichergebnis $record) => $this->speichern(
                        fn () => app(Massenabgleich::class)->soLassen($record->id, (int) auth()->id()), 'Gemerkt')),
            ])
            ->toolbarActions([
                BulkAction::make('alleUebernehmen')->label('Übernehmen (nur „sicher abweichend“)')->icon('heroicon-o-check')
                    ->disabled(Rechtehinweis::fehlt($aendern))
                    ->tooltip(fn (): ?string => Gate::allows($aendern->value)
                        ? 'Übernimmt bei allen markierten Einträgen mit eindeutigem Treffer sofort den Vorschlag als Korrektur. „Unsicher“ bleibt zur Auswahl stehen.'
                        : Rechtehinweis::hinweis($aendern)())
                    ->action(fn (Collection $records) => $this->mehrere($records, 'uebernehmen')),
                BulkAction::make('alleSoLassen')->label('So lassen')->icon('heroicon-o-hand-thumb-up')->color('gray')
                    ->recht($aendern)
                    ->action(fn (Collection $records) => $this->mehrere($records, 'soLassen')),
            ])
            ->headerActions([
                // Gibt es schon einen Lauf, heißt der Knopf „Neu beginnen“: Der offene Lauf endet, die Liste
                // beginnt leer. Gelöscht wird nichts (Ergebnisse sind geschützt, „so lassen“ gilt weiter).
                Action::make('starten')->icon('heroicon-o-play')
                    ->label(fn (): string => app(Massenabgleich::class)->aktuellerLauf() === null ? 'Abgleich starten' : 'Neu beginnen')
                    ->color(fn (): string => app(Massenabgleich::class)->aktuellerLauf() === null ? 'primary' : 'gray')
                    ->modalHeading(fn (): string => app(Massenabgleich::class)->aktuellerLauf() === null ? 'Abgleich starten' : 'Abgleich neu beginnen')
                    ->disabled(fn (): bool => ! Gate::allows($aendern->value) || ! app(Adressverzeichnis::class)->bereit(now()->toDateString()))
                    ->tooltip(fn (): ?string => ! app(Adressverzeichnis::class)->bereit(now()->toDateString())
                        ? 'Die Adressprüfung ist nicht eingeschaltet (Verwaltung › Einrichtung) oder das Adressverzeichnis ist noch nicht geladen.'
                        : Rechtehinweis::hinweis($aendern)())
                    ->modalDescription(fn (): string => (app(Massenabgleich::class)->aktuellerLauf() === null ? ''
                        : 'Der bisherige Abgleich endet, die Liste beginnt leer. Frühere Ergebnisse bleiben gespeichert, „So lassen“ gilt weiter. ')
                        .'Prüft alle Anschriften, die am Stichtag gelten. Geändert wird nichts; Abweichungen landen hier zur Entscheidung.')
                    ->schema([DatePicker::make('stichtag')->label('Stichtag')->required()])
                    ->vorbelegen(fn (): array => ['stichtag' => now()->toDateString()])
                    ->action(function (array $data): void {
                        $abgleich = app(Massenabgleich::class);
                        $abgleich->starten((string) $data['stichtag'], (int) auth()->id(), neuBeginnen: true);
                        $abgleich->anstossen();
                        Notification::make()->success()->title('Abgleich läuft im Hintergrund')
                            ->body('Die Seite darf geschlossen werden. Ist der Abgleich fertig, erscheint hier ein Hinweis, auch nach dem nächsten Anmelden.')->send();
                    }),
                // „Str.“ ausschreiben geht ohne Adressverzeichnis, für alle Anschriften auf einmal (20.11.2026)
                Action::make('strAusschreiben')->icon('heroicon-o-pencil-square')->color('gray')
                    ->label(fn (): string => '„Str.“ ausschreiben ('.count($this->strKandidaten()).')')
                    ->disabled(fn (): bool => ! Gate::allows($aendern->value) || $this->strKandidaten() === [])
                    ->tooltip(fn (): ?string => Gate::allows($aendern->value)
                        ? 'Macht aus „Hauptstr.“ „Hauptstraße“ und aus „Mannheimer Str.“ „Mannheimer Straße“, in allen Anschriften.'
                        : Rechtehinweis::hinweis($aendern)())
                    ->requiresConfirmation()
                    ->modalHeading('„Str.“ in allen Anschriften ausschreiben')
                    ->modalDescription(fn (): HtmlString => $this->strVorschau())
                    ->modalSubmitActionLabel('Alle ausschreiben')
                    ->action(function (): void {
                        $this->regelnBeachten(function (): void {
                            $anzahl = app(Strassenschreibweise::class)->alleAusschreiben();
                            $this->strKandidaten = null;
                            Notification::make()->success()->title("{$anzahl} Anschriften ausgeschrieben")
                                ->body('Als Korrektur gespeichert, der alte Wert steht im Änderungsprotokoll.')->send();
                        });
                    }),
            ])
            ->emptyStateHeading(fn (): string => app(Massenabgleich::class)->aktuellerLauf() === null ? 'Noch kein Abgleich' : 'Nichts zu klären')
            ->emptyStateDescription('Mit „Abgleich starten“ prüft Fundus alle Anschriften gegen das Adressverzeichnis. Andere Ergebnisse zeigt der Filter.'));
    }

    /** @var list<array{id: int, alt: string, neu: string}>|null je Aufruf einmal gesucht */
    private ?array $strKandidaten = null;

    /** @return list<array{id: int, alt: string, neu: string}> */
    private function strKandidaten(): array
    {
        return $this->strKandidaten ??= app(Strassenschreibweise::class)->kandidaten();
    }

    /** Die ersten Änderungen als Beispiel, damit man sieht, was passiert. */
    private function strVorschau(): HtmlString
    {
        $kandidaten = $this->strKandidaten();
        $zeilen = array_map(fn (array $k): string => '<li>'.e($k['alt']).' → <strong>'.e($k['neu']).'</strong></li>', array_slice($kandidaten, 0, 8));
        $mehr = count($kandidaten) > 8 ? '<li>… und '.(count($kandidaten) - 8).' weitere</li>' : '';

        return new HtmlString(count($kandidaten).' Anschriften, gespeichert als Korrektur (Gültigkeit bleibt, alter Wert im Änderungsprotokoll):'
            .'<ul style="margin-top: .4rem; text-align: left;">'.implode('', $zeilen).$mehr.'</ul>');
    }

    /** Fortschritt und Hinweise über der Liste; solange der Lauf offen ist, mit wire:poll. */
    private function stand(): string
    {
        $lauf = app(Massenabgleich::class)->aktuellerLauf();
        $quelle = e(Adressverzeichnis::QUELLE);
        // Stand des Verzeichnisses immer dazu (30.11.2026): Datenstand, Ladelauf, gescheiterter Versuch
        $verzeichnis = '<p class="text-xs text-gray-500">'.e(app(Adressverzeichnisstand::class)->kurz()).'.</p>';
        if ($lauf === null) {
            $text = app(Adressverzeichnis::class)->bereit(now()->toDateString())
                ? 'Noch kein Abgleich gelaufen.'
                : 'Die Adressprüfung ist nicht eingeschaltet oder das Adressverzeichnis ist noch nicht geladen.';

            return '<p class="text-sm text-gray-500">'.e($text).'</p>'.$verzeichnis;
        }

        $abgleich = app(Massenabgleich::class);
        $geprueft = $abgleich->zahlen((int) $lauf->id)['geprueft'];
        $stichtag = Anzeige::datum((string) $lauf->stichtag);
        if ($lauf->abgeschlossen_am === null) {
            return "<p class=\"text-sm\" wire:poll.3s=\"aktualisieren\">Abgleich zum {$stichtag} läuft: <strong>{$geprueft} von {$lauf->anzahl}</strong> Anschriften geprüft …"
                ." Er läuft im Hintergrund weiter, auch bei geschlossener Seite. Kartendaten {$quelle}.</p>".$verzeichnis;
        }

        $am = date('d.m.Y H:i', (int) strtotime((string) $lauf->abgeschlossen_am));

        return "<p class=\"text-sm text-gray-500\">Letzter Abgleich zum {$stichtag}, fertig am {$am}: {$geprueft} Anschriften geprüft. Kartendaten {$quelle}.</p>".$verzeichnis;
    }

    /**
     * Anschrift, wie sie jetzt steht: Teile, die vom besten Vorschlag abweichen, fett rot; fehlende
     * Teile als rotes „_“ (20.11.2026). So sieht man, was falsch ist, ohne Zeichen zu vergleichen.
     */
    private function anschriftHtml(Adressabgleichergebnis $record): string
    {
        $bester = $this->vorschlaege($record)[0] ?? null;
        $teil = function (?string $jetzt, ?string $karte) use ($bester): string {
            if ($jetzt === null || trim($jetzt) === '') {
                return '<strong class="fu-abgleich-falsch">_</strong>';
            }

            return $bester !== null && $karte !== null && $karte !== $jetzt ? '<strong class="fu-abgleich-falsch">'.e($jetzt).'</strong>' : e($jetzt);
        };
        $land = $record->land !== null && $record->land !== 'DE' ? ' ('.e($record->land).')' : '';

        if ($record->entscheidung === 'uebernommen') {
            // Übernommen heißt seit 20.11.2026: neue Schreibweise ab dem Tag der Entscheidung, die alte endet davor.
            // Die alte steht durchgestrichen über der neuen, damit man sieht, was geändert wurde (Wunsch).
            $jetzt = DB::table('anschrift_zustand')->where('anschrift_id', $record->anschrift_id)
                ->whereRaw('gueltig @> current_date')->first(['strasse', 'hausnummer', 'plz', 'ort']);
            $alt = e(trim("{$record->strasse} {$record->hausnummer}").', '.trim("{$record->plz} {$record->ort}")).$land;

            return '<del style="opacity: .7;">'.$alt.'</del>'.($jetzt === null ? ''
                : '<br>'.e(trim("{$jetzt->strasse} {$jetzt->hausnummer}").', '.trim("{$jetzt->plz} {$jetzt->ort}")).$land);
        }

        return $teil($record->strasse, $bester['strasse'] ?? null).' '.$teil($record->hausnummer, null).', '
            .$teil($record->plz, $bester['plz'] ?? null).' '.$teil($record->ort, $bester['ort'] ?? null).$land;
    }

    /** Vorschläge mit den neuen Teilen fett blau, damit man alt und neu auf einen Blick vergleicht. */
    private function vorschlaegeHtml(Adressabgleichergebnis $record): string
    {
        // Nicht gefunden mit Grund: der Grund, nicht die eigene Anschrift noch einmal (Abgleichliste 30.11.2026; bei
        // „Hausnummer unbekannt“ stand dort dieselbe Anschrift mit 100 %)
        if ($this->gruppe($record) === Abgleichergebnis::NichtGefunden->value) {
            return '<span class="text-gray-500">'.e($record->grund === null ? 'kein Treffer ab dieser Schärfe' : Fundgrund::from($record->grund)->bezeichnung($record->ort)).'</span>';
        }
        $zeilen = [];
        $mehrere = count($this->vorschlaege($record)) > 1;
        foreach ($this->vorschlaege($record) as $v) {
            $teil = fn (?string $neu, ?string $alt): string => $neu === null ? ''
                : ($neu === $alt ? e($neu) : '<strong class="fu-abgleich-neu">'.e($neu).'</strong>');
            // Bei mehreren Vorschlägen die Ähnlichkeit je Vorschlag dazu, damit man sieht, was der Regler hereinholt
            $zeilen[] = trim($teil($v['strasse'] ?? null, $record->strasse).' '.e((string) $record->hausnummer)).', '
                .trim($teil($v['plz'] ?? null, $record->plz).' '.$teil($v['ort'] ?? null, $record->ort))
                .($mehrere && $record->ergebnis !== Abgleichergebnis::Bestaetigt->value ? ' <span class="text-gray-500">('.(int) $v['aehnlichkeit'].' %)</span>' : '');
        }

        return $zeilen === [] ? '–' : implode('<br>', $zeilen);
    }

    /**
     * Was „zu klären“ ist: abweichend, unsicher und „nicht gefunden, bitte prüfen“. Dieselbe Bedingung zählt die
     * Arbeitsliste „Anschriften zu klären“, damit dort und hier dieselben Einträge stehen.
     *
     * @param  Builder<Adressabgleichergebnis>  $query
     * @return Builder<Adressabgleichergebnis>
     */
    public static function zuKlaeren(Builder $query): Builder
    {
        return $query->where(fn (Builder $query): Builder => $query
            ->whereIn('adressabgleich_ergebnis.ergebnis', ['sicher_abweichend', 'unsicher'])
            ->orWhere(fn (Builder $query): Builder => self::bittePruefen($query)));
    }

    /**
     * „Nicht gefunden, bitte prüfen“: alle Gründe außer „außerhalb“, auch ohne Grund (Läufe vor dem 30.11.2026).
     *
     * @param  Builder<Adressabgleichergebnis>  $query
     * @return Builder<Adressabgleichergebnis>
     */
    private static function bittePruefen(Builder $query): Builder
    {
        return $query->where('adressabgleich_ergebnis.ergebnis', 'nicht_gefunden')
            ->where(fn (Builder $query): Builder => $query->whereNull('adressabgleich_ergebnis.grund')
                ->orWhereIn('adressabgleich_ergebnis.grund', Fundgrund::bittePruefenWerte()));
    }

    /** Zählt ein Grund zu „bitte prüfen“? Ohne Grund (Läufe vor dem 30.11.2026) ja. */
    private static function bittePruefenGrund(?string $grund): bool
    {
        return $grund === null || (Fundgrund::tryFrom($grund)?->bittePruefen() ?? true);
    }

    /** Beschriftung im Auswahlmenü „Übernehmen“: der Vorschlag mit der Hausnummer, die bleibt. */
    private function vorschlagText(Adressabgleichergebnis $record, int $nr): string
    {
        $v = $this->vorschlaege($record)[$nr] ?? [];

        return self::text($v['strasse'] ?? null, $record->hausnummer, $v['plz'] ?? null, $v['ort'] ?? null);
    }

    private static function text(?string $strasse, ?string $hausnummer, ?string $plz, ?string $ort): string
    {
        return implode(', ', array_filter([trim(($strasse ?? '').' '.($hausnummer ?? '')), trim(($plz ?? '').' '.($ort ?? ''))]));
    }

    /** @param  Collection<int, Adressabgleichergebnis>  $records */
    private function mehrere(Collection $records, string $was): void
    {
        $dienst = app(Massenabgleich::class);
        $anzahl = 0;
        foreach ($records as $record) {
            if ($record->entscheidung !== null || ($was === 'uebernehmen' && $this->gruppe($record) !== Abgleichergebnis::SicherAbweichend->value)
                || ($was === 'soLassen' && $record->ergebnis === Abgleichergebnis::Bestaetigt->value)) {
                continue;
            }
            $geklappt = $this->regelnBeachten(fn () => $was === 'uebernehmen'
                ? $dienst->uebernehmen($record->id, 0, (int) auth()->id())
                : $dienst->soLassen($record->id, (int) auth()->id()));
            $anzahl += $geklappt ? 1 : 0;
        }
        Notification::make()->success()->title($was === 'uebernehmen' ? "{$anzahl} übernommen" : "{$anzahl} gemerkt")->send();
        $this->flushCachedTableRecords();
    }
}
