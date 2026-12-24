<?php

declare(strict_types=1);

namespace App\Filament\Seiten\BeitraegeUndLastschrift;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragsinformationen;
use App\Beitraege\Beitragslauf;
use App\Beitraege\Beitragslaufpruefung;
use App\Beitraege\Beitragslaufstand;
use App\Beitraege\Beitragsvereinbarungen;
use App\Filament\Ablauf\Ablaufstand;
use App\Filament\Ablauf\Schritt;
use App\Filament\Ablauf\Schrittzustand;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\PostUndDokumente\Aussendungsliste;
use App\Filament\Seiten\Verwaltung\Einrichtung;
use App\Filament\Spaltenfilter\Spaltenfiltern;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Tabelle\Spalte;
use App\Kommunikation\Aussendungen;
use App\Lastschrift\Mandatsbitten;
use App\Mitglieder\Mitgliedsnummer;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/**
 * Reiter „Beitragslauf“ (Fachkonzept 7.4) als Assistent in vier Schritten:
 *
 *   1. Grundlagen   Beitragsart, Jahr und womit gerechnet wird (Vereinsparameter, Beitragssätze).
 *   2. Prüfpunkte   Was vor dem Lauf zu klären ist. Jeder Problemfall hat einen direkten Weg zum
 *                   Beheben (Dialog auf der passenden Seite, in einem neuen Tab); ein eindeutiges
 *                   Mandat lässt sich gleich hier zuordnen. Danach „Neu prüfen“.
 *   3. Soll-Liste   alle Mitgliedschaften nach Gruppen, mit Abstimmsumme (I66).
 *   4. Ausführen    Zusammenfassung und erst hier die Forderungen. Mit offenen Problemfällen nur
 *                   mit Begründung (App\Beitraege\Beitragslaufpruefung).
 *
 * Die Schritte sind eigene Adressen (Parameter „schritt“), damit Zurück und Neu laden wie
 * erwartet funktionieren. Gerechnet wird bei jedem Aufruf neu; gespeichert wird nichts, bis der
 * Lauf ausgeführt ist. Danach zeigt die Seite die gespeicherte Momentaufnahme.
 *
 * Aufteilung (Audit B-13): Was gezeigt wird, rechnet App\Beitraege\Beitragslaufstand; die Seite baut nur
 * Tabellen, Links und Aktionen. Schrittleiste und Köpfe der Schritte sind Blade-Teilansichten
 * (resources/views/filament/teile/beitragslauf-*.blade.php), damit jede Ausgabe von selbst maskiert ist.
 *
 * @phpstan-import-type Position from Beitragslauf
 * @phpstan-import-type Vorschau from Beitragslauf
 * @phpstan-import-type Pruefpunkt from Beitragslaufpruefung
 * @phpstan-import-type Mandatsdetail from Beitragslaufpruefung
 * @phpstan-import-type Stand from Beitragslaufstand
 */
final class Beitragslaufseite extends Listenseite
{
    use ZeigtZaehler;

    /** Schritt => Bezeichnung */
    public const array SCHRITTE = [
        'grundlagen' => 'Grundlagen',
        'pruefen' => 'Prüfpunkte',
        'liste' => 'Soll-Liste',
        'ausfuehren' => 'Ausführen',
    ];

    protected static ?string $cluster = BeitraegeUndLastschrift::class;

    protected static ?string $navigationLabel = 'Beitragslauf';

    protected static ?string $title = 'Beitragslauf';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'beitragslauf';

    #[Url]
    public ?int $beitragsart = null;

    #[Url]
    public ?int $jahr = null;

    #[Url]
    public string $schritt = 'grundlagen';

    /** Soll-Liste: nur eine Gruppe */
    #[Url]
    public ?string $gruppe = null;

    /** Prüfpunkte: nur eine Art von Problemfall */
    #[Url]
    public ?string $problem = null;

    /** @var Stand|null je Anfrage einmal gerechnet */
    private ?array $stand = null;

    /** @var list<Pruefpunkt>|null */
    private ?array $punkte = null;

    /** @var Vorschau|null die gerechnete Vorschau, solange kein Lauf ausgeführt ist */
    private ?array $vorschau = null;

    /**
     * Positionen des Stands nach Mitgliedschaft, damit jede Zelle ihre Position direkt findet statt
     * die ganze Liste zu durchsuchen (bei 1.000 Mitgliedern je Zelle 1.000 Vergleiche)
     *
     * @var array<int, Position>|null
     */
    private ?array $positionNach = null;

    /** @var array<int, array{id: int, mandatsreferenz: string}|null> Mandatsvorschlag je Mitgliedschaft */
    private array $vorschlaege = [];

    /** @var array<int, Mandatsdetail>|null Stand und Grund des Mandats je Mitgliedschaft (Prüfschritt) */
    private ?array $mandatsdetails = null;

    public static function canAccess(): bool
    {
        // Namen und Beträge aller Mitglieder: nur für die Kasse (Rollen frei kombinierbar)
        return Gate::allows(Recht::MitgliederSehen->value) && Gate::allows(Recht::FinanzenSummenSehen->value);
    }

    public function mount(): void
    {
        $this->beitragsart ??= array_key_first($this->beitragsarten());
        $this->jahr ??= (int) now()->format('Y');
        if (! array_key_exists($this->schritt, self::SCHRITTE)) {
            $this->schritt = 'grundlagen';
        }
    }

    public function updatedGruppe(): void
    {
        $this->resetTable();
    }

    public function updatedProblem(): void
    {
        $this->resetTable();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Html::make(fn (): View => $this->schrittleiste()),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        $table = $table
            ->headerActions([...$this->auswahlAktion(), ...$this->schrittAktionen()])
            ->emptyStateHeading(fn (): string => $this->beitragsart === null ? 'Noch keine regelmäßige Beitragsart' : 'Keine aktiven Mitgliedschaften in diesem Beitragsjahr')
            ->emptyStateDescription(fn (): ?string => $this->beitragsart === null ? 'Erst unter Beiträge & Lastschrift › Beitragssätze eine Beitragsart (z. B. Mitgliedsbeitrag) und ihren Satz anlegen.' : null);

        // Jeder Schritt mit Spaltenfiltern und Sortierung (Excel-artig), damit sich Listen abarbeiten lassen
        return $this->mitSpaltenfiltern(match ($this->schritt) {
            'pruefen' => $this->pruefTabelle($table),
            'liste' => $this->sollTabelle($table),
            'ausfuehren' => $this->ausfuehrTabelle($table),
            default => $this->grundlagenTabelle($table),
        });
    }

    /** Adresse eines Schritts mit derselben Auswahl. */
    public function schrittUrl(string $schritt): string
    {
        return self::getUrl(['beitragsart' => $this->beitragsart, 'jahr' => $this->jahr, 'schritt' => $schritt]);
    }

    // ---------------------------------------------------------------- Schritt 1: Grundlagen

    private function grundlagenTabelle(Table $table): Table
    {
        return $table
            ->records(fn (): Collection => collect($this->grundlagen())->keyBy('schluessel'))
            ->paginated(false)
            ->description(fn (): string => sprintf(
                'Beitragsjahr %s bis %s. Damit rechnet der Lauf; stimmt etwas nicht, hier ändern und dann weiter zu den Prüfpunkten.',
                Anzeige::datum($this->stand()['von']), Anzeige::datum($this->stand()['bis'].' -1 day'),
            ))
            ->columns([
                TextColumn::make('bezeichnung')->label('Grundlage'),
                TextColumn::make('wert')->label('Gilt zu Beginn des Beitragsjahres')->wrap()
                    ->color(fn (array $record): ?string => $record['fehlt'] ? 'danger' : null),
            ])
            ->recordActions([
                Action::make('aendern')->label('Ändern')->icon('heroicon-o-arrow-top-right-on-square')->link()
                    ->url(fn (array $record): string => $record['url'])->openUrlInNewTab(),
            ]);
    }

    /**
     * Die Grundlagen aus dem Dienst, je Zeile mit dem Weg zum Ändern.
     *
     * @return list<array{schluessel: string, bezeichnung: string, wert: string, fehlt: bool, url: string}>
     */
    private function grundlagen(): array
    {
        // In einer Variablen: stand() könnte die Eigenschaft ändern, PHPStan prüft sie danach erneut
        $beitragsart = $this->beitragsart;
        if ($beitragsart === null) {
            return [];
        }
        $von = $this->stand()['von'];
        $g = app(Beitragslaufstand::class)->grundlagen($beitragsart, $von);
        $zeilen = [];
        foreach ($g['parameter'] as $p) {
            $zeilen[] = [...$p, 'url' => Einrichtung::getUrl(['tableAction' => 'aendern', 'tableActionRecord' => $p['schluessel']])];
        }
        // Beitragssatz je beitragspflichtiger Mitgliedsart; fehlt er, öffnet der Link gleich das Festlegen
        foreach ($g['saetze'] as $satz) {
            $zeilen[] = [
                'schluessel' => 'satz-'.$satz['mitgliedsart_id'],
                'bezeichnung' => "Beitragssatz „{$satz['bezeichnung']}“",
                'wert' => $satz['mindestbetrag'] === null ? 'fehlt' : Anzeige::euro($satz['mindestbetrag']),
                'fehlt' => $satz['mindestbetrag'] === null,
                'url' => Beitragssatzliste::getUrl($satz['mindestbetrag'] === null
                    ? ['tableAction' => 'festlegen', 'tableActionArguments' => ['beitragsart_id' => $this->beitragsart, 'mitgliedsart_id' => $satz['mitgliedsart_id'], 'ab' => $von]]
                    : []),
            ];
        }

        return $zeilen;
    }

    // ---------------------------------------------------------------- Schritt 2: Prüfpunkte

    private function pruefTabelle(Table $table): Table
    {
        $nummer = app(Mitgliedsnummer::class);
        $pruefung = app(Beitragslaufpruefung::class);
        $mitglied = Recht::MitgliedAendern;

        return $table
            ->records(fn (): Collection => collect($this->stand()['positionen'])
                ->filter(fn (array $p): bool => $p['probleme'] !== [] && ($this->problem === null || in_array($this->problem, $p['probleme'], true)))
                ->keyBy('mitgliedschaft_id'))
            ->description(fn (): View => $this->pruefpunkte())
            ->columns([
                Spalte::mitgliedsnummer(stichtag: fn (): string => $this->stand()['von']),
                Spalte::partner('name', 'Name')
                    ->description(fn (array $record): ?string => $record['mitgliedsart']),
                TextColumn::make('probleme')->label('Problem')->wrap()->color('danger')
                    ->state(fn (array $record): string => implode('; ', array_map(fn (string $k): string => Beitragslauf::PROBLEME[$k] ?? $k, $record['probleme'])))
                    // Liegt die Lösung schon vor, sagt die Zeile es gleich
                    ->description(fn (array $record): ?string => ($v = $this->vorschlag($this->positionZu($record))) === null ? null
                        : 'Beim Mitglied liegt Mandat '.$v['mandatsreferenz'].' vor, aktiv an jedem Fälligkeitstag. Zuordnen?'),
                // Warum das Mandat nicht trägt (8.12.2026): Stand mit Trichter, darunter Grund, Rücklastschrift,
                // Anschreiben, Mahnsperre und ob schon um ein neues Mandat gebeten wurde
                TextColumn::make('mandat')->label('Mandat')->wrap()->color('warning')->placeholder('')
                    ->state(fn (array $record): ?string => ($d = $this->mandatsdetail($record)) === null ? null : Beitragslaufpruefung::MANDATSSTAENDE[$d['stand']] ?? $d['stand'])
                    ->description(fn (array $record): ?string => ($this->mandatsdetail($record)['text'] ?? '') ?: null)
                    ->url(fn (array $record): ?string => $this->ruecklastschriftUrl($record))
                    ->tooltip(fn (array $record): ?string => $this->ruecklastschriftUrl($record) === null ? null
                        : (($this->mandatsdetail($record)['ruecklastschrift_offen'] ?? false) ? 'Zur Arbeitsliste „Rücklastschriften klären“' : 'Zum Lastschriftlauf')),
                TextColumn::make('hinweise')->label('Einzelheiten')->wrap()->color('gray')->placeholder('')
                    ->state(fn (array $record): ?string => implode('; ', $record['hinweise']) ?: null),
            ])
            ->recordActions([
                // Gibt es genau ein passendes Mandat, ist das der naheliegende Weg
                Action::make('mandatZuordnen')->button()->size('sm')->icon('heroicon-o-link')
                    ->label(fn (array $record): string => 'Mandat '.($this->vorschlag($this->positionZu($record))['mandatsreferenz'] ?? '').' zuordnen')
                    ->visible(fn (array $record): bool => $this->vorschlag($this->positionZu($record)) !== null)
                    ->recht($mitglied)
                    ->requiresConfirmation()
                    ->modalHeading('Mandat in die Beitragsvereinbarung übernehmen')
                    ->modalDescription(fn (array $record): string => sprintf(
                        'Die Beitragsvereinbarung von %s bekommt ab %s das Mandat %s; es ist an jedem Fälligkeitstag aktiv. Spätere Stände der Vereinbarung bleiben unverändert.',
                        $record['name'] ?? 'diesem Mitglied', Anzeige::datum($record['stichtag']), $this->vorschlag($this->positionZu($record))['mandatsreferenz'] ?? '',
                    ))
                    ->modalSubmitActionLabel('Zuordnen')
                    ->action(function (array $record) use ($pruefung): void {
                        if ($this->regelnBeachten(fn () => $pruefung->mandatZuordnen($this->positionZu($record)))) {
                            Notification::make()->success()->title('Mandat zugeordnet')->send();
                            $this->neuRechnen();
                        }
                    }),
                Action::make('beheben')->link()->icon('heroicon-o-arrow-top-right-on-square')
                    ->label(fn (array $record): string => $this->behebenWeg($this->positionZu($record))['label'])
                    ->url(fn (array $record): string => $this->behebenWeg($this->positionZu($record))['url'])
                    ->openUrlInNewTab(fn (array $record): bool => ! self::zumPartner($this->behebenWeg($this->positionZu($record))['url'])),
                Action::make('mandatErfassen')->label('Mandat erfassen')->link()->color('gray')->icon('heroicon-o-arrow-top-right-on-square')
                    ->visible(fn (array $record): bool => in_array('ohne_mandat', $record['probleme'], true) && $record['schuldner_partner_id'] !== null
                        && $this->vorschlag($this->positionZu($record)) === null)
                    ->url(fn (array $record): string => PartnerAnsicht::getUrl(['partner' => $record['schuldner_partner_id'], 'action' => 'mandatErteilen'])),
                // Verfallen oder gesperrt: neues Mandat erbitten wie unter Vereinbarungen & Mandate (Abkürzung A10);
                // widerrufen nicht, das hat der Zahler selbst beendet (8.2). Als Symbol, damit die Zeile nicht umbricht
                Action::make('mandatErbitten')->icon('heroicon-o-envelope')->iconButton()->color('warning')
                    ->label(fn (array $record): string => ($this->mandatsdetail($record)['erbeten'] ?? null) === null ? 'Neues Mandat erbitten …' : 'Noch einmal um ein Mandat bitten …')
                    ->visible(fn (array $record): bool => ($this->mandatsdetail($record)['erbittbar'] ?? false) && PartnerAnsicht::canAccess() && Gate::allows(Recht::BankdatenSehen->value))
                    ->recht(Recht::NachrichtSchreiben, 'Neues Mandat erbitten …')
                    ->url(fn (array $record): ?string => ($d = $this->mandatsdetail($record)) === null || $d['zahler_partner_id'] === null || $d['sepa_mandat_id'] === null
                        ? null : Beitragsvereinbarungsliste::mandatsbitteUrl($d['zahler_partner_id'], $d['sepa_mandat_id'])),
                Action::make('partner')->label('Partner')->link()->color('gray')->icon('heroicon-o-user')
                    ->url(fn (array $record): string => PartnerAnsicht::getUrl(['partner' => $record['partner_id']])),
            ])
            ->checkIfRecordIsSelectableUsing(fn (array $record): bool => $this->stand()['lauf'] === null && ($record['mandatsstand'] ?? null) !== null)
            ->toolbarActions([$this->alleMandatErbittenAktion(), $this->alleAufUeberweisungAktion()])
            ->emptyStateHeading(fn (): string => $this->stand()['lauf'] !== null ? 'Der Lauf ist ausgeführt' : 'Keine Problemfälle')
            ->emptyStateDescription(fn (): string => $this->stand()['lauf'] !== null
                ? 'Geprüft wird vor dem Lauf. Was der Lauf festgehalten hat, steht in der Soll-Liste.'
                : 'Alle Mitgliedschaften lassen sich erheben. Weiter zur Soll-Liste.')
            ->emptyStateIcon('heroicon-o-check-circle');
    }

    /**
     * Sammelaktion: um ein neues Mandat bitten, für alle markierten Zahler mit verfallenem oder gesperrtem Mandat
     * (wie unter Vereinbarungen & Mandate, 8.12.2026). Wer seit der Sperre schon gebeten wurde, bleibt aus; dafür
     * gibt es den Knopf in der Zeile.
     */
    private function alleMandatErbittenAktion(): BulkAction
    {
        return Sammelaktion::jeZeile('alleMandatErbitten', 'Neues Mandat erbitten', ['Bitte', 'Bitten'], 'in den Ausgang gelegt', function (array $zeile): void {
            $d = $this->mandatsdetail($zeile);
            if ($d === null || ! $d['erbittbar']) {
                Sammelaktion::ueberspringen($d !== null && $d['stand'] === 'widerrufen' ? 'Mandat ist widerrufen; der Zahler hat es selbst beendet'
                    : 'Mandat ist nicht verfallen oder gesperrt');
            }
            if ($d['erbeten'] !== null) {
                Sammelaktion::ueberspringen('schon gebeten am '.Anzeige::datum($d['erbeten']['am']));
            }
            if ($d['sepa_mandat_id'] === null || $d['zahler_partner_id'] === null) {
                Sammelaktion::ueberspringen('kein Mandat');
            }
            app(Mandatsbitten::class)->senden($d['sepa_mandat_id'], $d['zahler_partner_id']);
        }, fn (array $zeile): string => (string) ($zeile['name'] ?? 'Nr. '.$zeile['mitgliedsnummer']))
            ->icon('heroicon-o-envelope')->color('gray')->recht(Recht::NachrichtSchreiben)
            ->disabled(fn (): bool => ! Gate::allows(Recht::BankdatenSehen->value))
            ->after(fn () => $this->neuRechnen())
            ->requiresConfirmation()
            ->modalDescription('Je markiertem Zahler mit verfallenem oder gesperrtem Mandat entsteht eine Mail oder ein Brief mit der Vorlage „Bitte um ein neues SEPA-Mandat“, ohne Portal mit der Papiervorlage als Anhang. Alle warten im Ausgang. Widerrufene Mandate und Zahler, die seit der Sperre schon gebeten wurden, bleiben aus.');
    }

    /**
     * Sammelaktion: ab dem Beitragsjahr (bzw. Eintritt) per Überweisung statt Lastschrift. Danach ist der Problemfall
     * gelöst, der Lauf erhebt die Beiträge als Überweisung. Die Begründung steht im Änderungsprotokoll.
     */
    private function alleAufUeberweisungAktion(): BulkAction
    {
        $vereinbarungen = app(Beitragsvereinbarungen::class);

        return Sammelaktion::jeZeile('alleAufUeberweisung', 'Auf Überweisung umstellen …', ['Vereinbarung', 'Vereinbarungen'], 'auf Überweisung umgestellt',
            function (array $zeile, array $data) use ($vereinbarungen): void {
                $p = $this->positionZu($zeile);
                if ($p['beitragsvereinbarung_id'] === null || $p['zahlweise'] !== 'lastschrift') {
                    Sammelaktion::ueberspringen('zahlt nicht per Lastschrift');
                }
                $vereinbarungen->aufUeberweisungUmstellen($p['beitragsvereinbarung_id'], $p['stichtag'], (string) $data['begruendung']);
            }, fn (array $zeile): string => (string) ($zeile['name'] ?? 'Nr. '.$zeile['mitgliedsnummer']))
            ->icon('heroicon-o-banknotes')->color('gray')->recht(Recht::MitgliedAendern)
            ->modalHeading('Ab Beitragsjahr auf Überweisung umstellen')
            ->modalDescription(fn (): string => 'Die Beitragsvereinbarungen der markierten Mitglieder sehen ab '.Anzeige::datum($this->stand()['von'])
                .' (bei Eintritt im Jahr ab dem Eintritt) Überweisung statt Lastschrift vor; das Mandat wird aus der Vereinbarung genommen, bleibt selbst aber, wie es ist. Spätere Stände mit demselben Mandat ziehen mit. Wer ein neues Mandat erteilt, wechselt mit dem Mandat wieder auf Lastschrift.')
            ->schema([Begruendungsfeld::grund(null, 'begruendung', 'Begründung')->default('Mandat nicht nutzbar (Beitragslauf '.$this->jahr.')')])
            ->modalSubmitActionLabel('Umstellen')
            ->after(fn () => $this->neuRechnen());
    }

    /**
     * Einzelheiten zum Mandat einer Zeile, für alle Zeilen einmal gerechnet.
     *
     * @param  array<array-key, mixed>  $record
     * @return Mandatsdetail|null
     */
    private function mandatsdetail(array $record): ?array
    {
        $this->mandatsdetails ??= $this->stand()['lauf'] !== null ? [] : app(Beitragslaufpruefung::class)->mandatsdetails($this->stand()['positionen']);
        $id = $record['mitgliedschaft_id'] ?? null;

        return is_int($id) ? ($this->mandatsdetails[$id] ?? null) : null;
    }

    /**
     * Link der Spalte „Mandat“ bei einer Rücklastschrift: offen zur Arbeitsliste, sonst zum Lauf.
     *
     * @param  array<array-key, mixed>  $record
     */
    private function ruecklastschriftUrl(array $record): ?string
    {
        $d = $this->mandatsdetail($record);

        return match (true) {
            $d === null || ! Lastschriftseite::canAccess() => null,
            $d['ruecklastschrift_offen'] => Lastschriftseite::getUrl(['ruecklaeufer' => 1]),
            $d['lastschriftlauf_id'] !== null => Lastschriftseite::getUrl(['lauf' => $d['lastschriftlauf_id']]),
            default => null,
        };
    }

    /**
     * Wo sich der (erste) Problemfall beheben lässt: der passende Dialog auf der passenden Seite.
     *
     * @param  Position  $p
     * @return array{label: string, url: string}
     */
    private function behebenWeg(array $p): array
    {
        $vereinbarung = fn (string $aktion, string $label): array => ['label' => $label, 'url' => Beitragsvereinbarungsliste::getUrl([
            'beitragsart' => $this->beitragsart, 'stichtag' => $p['stichtag'], 'tableAction' => $aktion, 'tableActionRecord' => $p['mitgliedschaft_id'],
        ])];

        return match ($p['probleme'][0] ?? null) {
            'mitgliedsart' => ['label' => 'Mitgliedsart zuordnen', 'url' => PartnerAnsicht::getUrl([
                'partner' => $p['partner_id'], 'action' => 'schritt',
                'actionArguments' => ['mitgliedschaft' => $p['mitgliedschaft_id'], 'schritt' => 'art', 'ab' => $p['stichtag']],
            ])],
            'vereinbarung' => $vereinbarung('vereinbaren', 'Beitrag vereinbaren'),
            'beitragssatz' => ['label' => 'Beitragssatz festlegen', 'url' => Beitragssatzliste::getUrl([
                'tableAction' => 'festlegen', 'tableActionArguments' => ['beitragsart_id' => $this->beitragsart, 'mitgliedsart_id' => $p['mitgliedsart_id'], 'ab' => $p['stichtag']],
            ])],
            default => $vereinbarung('aendern', 'Vereinbarung ändern'),
        };
    }

    /** Kopf des Prüfschritts: alle Prüfpunkte mit Ergebnis, Problemarten zum Anklicken. */
    private function pruefpunkte(): View
    {
        $ausgefuehrt = $this->stand()['lauf'] !== null;

        return view('filament.teile.beitragslauf-pruefpunkte', [
            'ausgefuehrt' => $ausgefuehrt,
            'punkte' => $ausgefuehrt ? [] : $this->punkte(),
            'problem' => $this->problem,
            'klaerungen' => Beitragsklaerungsliste::getUrl(),
        ]);
    }

    /** @return list<Pruefpunkt> */
    private function punkte(): array
    {
        $beitragsart = $this->beitragsart;
        if ($beitragsart === null) {
            return [];
        }

        // Die Vorschau ist mit stand() schon gerechnet und wird nicht noch einmal gerechnet
        $this->stand();

        return $this->punkte ??= app(Beitragslaufpruefung::class)->pruefen($beitragsart, (int) $this->jahr, vorschau: $this->vorschau)['punkte'];
    }

    // ---------------------------------------------------------------- Schritt 3: Soll-Liste

    private function sollTabelle(Table $table): Table
    {
        $nummer = app(Mitgliedsnummer::class);

        return $table
            ->records(fn (): Collection => collect($this->stand()['positionen'])
                ->filter(fn (array $p): bool => $this->gruppe === null || $p['gruppe'] === $this->gruppe)
                ->keyBy('mitgliedschaft_id'))
            ->description(fn (): View => $this->zusammenfassung())
            ->columns([
                Spalte::mitgliedsnummer(stichtag: fn (): string => $this->stand()['von']),
                Spalte::partner('name', 'Name')
                    ->description(fn (array $record): ?string => $record['mitgliedsart']),
                Spalte::status('gruppe', 'Gruppe', Beitragslauf::GRUPPEN)
                    ->color(fn (string $state): string => match ($state) {
                        'problemfall' => 'danger', 'beitragsfrei' => 'gray', default => 'success',
                    }),
                Spalte::geld('jahresbetrag', 'Soll im Jahr')
                    ->description(fn (array $record): ?string => $record['mindestbetrag'] === null ? null : 'Mindestbeitrag '.Anzeige::euro($record['mindestbetrag'])),
                TextColumn::make('zahlweise')->label('Zahlweise')->placeholder('–')
                    ->formatStateUsing(fn (string $state, array $record): string => (Beitragsvereinbarungen::ZAHLWEISEN[$state] ?? $state)
                        .($record['rhythmus'] === null ? '' : ', '.(Beitragsvereinbarungen::RHYTHMEN[$record['rhythmus']] ?? $record['rhythmus'])))
                    ->description(fn (array $record): ?string => $record['mandatsreferenz'] === null ? null : 'Mandat '.$record['mandatsreferenz'])
                    // Bankverbindung und Mandate stehen beim Schuldner im Reiter „Beiträge & Bank“
                    ->url(fn (array $record): ?string => $record['schuldner_partner_id'] === null || ! PartnerAnsicht::canAccess() ? null
                        : PartnerAnsicht::getUrl(['partner' => $record['schuldner_partner_id'], 'reiter' => 'uebersicht'])),
                Spalte::partner('schuldner', 'Schuldner', 'schuldner_partner_id')
                    ->state(fn (array $record): ?string => $record['schuldner_partner_id'] !== null && $record['schuldner_partner_id'] !== $record['partner_id'] ? $record['schuldner'] : null),
                TextColumn::make('forderungen')->label('Forderungen')->placeholder('keine')->wrap()
                    ->state(fn (array $record): ?string => $record['forderungen'] === [] ? null : self::forderungstext($record['forderungen'])),
                TextColumn::make('hinweise')->label('Hinweise')->wrap()->color('warning')->placeholder('')
                    ->state(fn (array $record): ?string => implode('; ', array_filter([$record['befreiungsgrund'], ...$record['hinweise']])) ?: null)
                    // Der Hinweis selbst führt zur Maske, in der er sich erledigen lässt (eine eigene Knopfspalte
                    // wäre auf dem 14"-Laptop zu breit)
                    ->url(fn (array $record): ?string => $this->stand()['lauf'] === null ? $this->sollWeg($this->positionZu($record))['url'] : null)
                    ->openUrlInNewTab(fn (array $record): bool => $this->stand()['lauf'] === null && ! self::zumPartner($this->sollWeg($this->positionZu($record))['url']))
                    ->tooltip(fn (array $record): ?string => $this->stand()['lauf'] === null
                        ? $this->sollWeg($this->positionZu($record))['label'].(self::zumPartner($this->sollWeg($this->positionZu($record))['url']) ? '' : ' (neuer Tab)') : null),
            ]);
    }

    /**
     * Link einer Zeile der Soll-Liste: Lastschrift ohne Mandat zum Mandat, Problemfälle wie im Prüfschritt, sonst die Beitragsvereinbarung
     * zum Stichtag der Position (Betrag, Rhythmus, Zahlweise, Mandat).
     *
     * @param  Position  $p
     * @return array{label: string, url: string}
     */
    private function sollWeg(array $p): array
    {
        if ($p['zahlweise'] === 'lastschrift' && $p['sepa_mandat_id'] === null && $p['schuldner_partner_id'] !== null) {
            return ['label' => 'Mandat erfassen', 'url' => PartnerAnsicht::getUrl(['partner' => $p['schuldner_partner_id'], 'action' => 'mandatErteilen'])];
        }
        if ($p['probleme'] !== [] || $p['beitragsvereinbarung_id'] === null) {
            return $this->behebenWeg($p);
        }

        return ['label' => 'Vereinbarung', 'url' => Beitragsvereinbarungsliste::getUrl([
            'beitragsart' => $this->beitragsart, 'stichtag' => $p['stichtag'], 'tableAction' => 'aendern', 'tableActionRecord' => $p['mitgliedschaft_id'],
        ])];
    }

    // ---------------------------------------------------------------- Schritt 4: Ausführen

    private function ausfuehrTabelle(Table $table): Table
    {
        return $table
            ->records(fn (): Collection => collect($this->gruppenzeilen())->keyBy('schluessel'))
            ->paginated(false)
            ->description(fn (): View => $this->ausfuehrtext())
            ->columns([
                TextColumn::make('bezeichnung')->label('Gruppe')
                    ->weight(fn (array $record): ?string => $record['schluessel'] === 'summe' ? 'bold' : null),
                TextColumn::make('anzahl')->label('Mitgliedschaften')->alignEnd(),
                TextColumn::make('forderungen')->label('Forderungen')->alignEnd(),
                Spalte::geld('summe', 'Summe')
                    ->weight(fn (array $record): ?string => $record['schluessel'] === 'summe' ? 'bold' : null),
            ]);
    }

    /** @return list<array{schluessel: string, bezeichnung: string, anzahl: int, forderungen: int, summe: string}> */
    private function gruppenzeilen(): array
    {
        $s = $this->stand();
        $zeilen = [];
        foreach (Beitragslauf::GRUPPEN as $schluessel => $bezeichnung) {
            $zeilen[] = ['schluessel' => $schluessel, 'bezeichnung' => $bezeichnung, ...$s['gruppen'][$schluessel]];
        }
        $zeilen[] = ['schluessel' => 'summe', 'bezeichnung' => 'Abstimmsumme', 'anzahl' => $s['anzahl'], 'forderungen' => $s['anzahl_forderungen'], 'summe' => $s['summe']];

        return $zeilen;
    }

    private function ausfuehrtext(): View
    {
        return view('filament.teile.beitragslauf-ausfuehrtext', [
            'stand' => $this->stand(),
            'offen' => $this->stand()['gruppen']['problemfall']['anzahl'],
            'pruefen' => $this->schrittUrl('pruefen'),
            'selbstzahler' => $this->stand()['lauf'] === null ? 0 : app(Beitragsinformationen::class)->anzahl(),
            'aussendung' => self::beitragsinformationUrl(),
        ]);
    }

    /** Dialog „Aussendung vorbereiten“ mit der Beitragsinformation an Selbstzahler; null ohne Recht (Fachkonzept 7.4 Schritt 5) */
    public static function beitragsinformationUrl(): ?string
    {
        return Aussendungsliste::canAccess() && Aussendungen::darfZweck((int) Auth::id(), Aussendungen::BEITRAGSINFORMATION)
            ? Aussendungsliste::getUrl(['action' => 'vorbereiten', 'actionArguments' => ['zweck' => 'beitragsinformation']])
            : null;
    }

    // ---------------------------------------------------------------- Kopf und Schritte

    /** @return list<Action> */
    private function auswahlAktion(): array
    {
        return [
            Action::make('auswahl')->label(fn (): string => ($this->beitragsarten()[$this->beitragsart] ?? 'keine Beitragsart').' '.$this->jahr)->modalSubmitActionLabel('Anzeigen')
                ->icon('heroicon-o-calendar')->color('gray')
                ->schema([
                    Select::make('beitragsart')->label('Beitragsart')->required()->options(fn (): array => $this->beitragsarten()),
                    TextInput::make('jahr')->label('Beitragsjahr')->required()->integer()->minValue(2000)->maxValue(2999),
                ])
                ->vorbelegen(fn (): array => ['beitragsart' => $this->beitragsart, 'jahr' => $this->jahr])
                ->action(function (array $data): void {
                    // Neue Auswahl: zurück auf Anfang, damit nichts vom alten Jahr stehen bleibt
                    $this->redirect(self::getUrl(['beitragsart' => (int) $data['beitragsart'], 'jahr' => (int) $data['jahr'], 'schritt' => 'grundlagen']));
                }),
        ];
    }

    /** @return list<Action> */
    private function schrittAktionen(): array
    {
        $recht = Recht::KassenbuchBuchen;
        $schritte = array_keys(self::SCHRITTE);
        $index = (int) array_search($this->schritt, $schritte, true);
        $aktionen = [];

        if ($index > 0) {
            $aktionen[] = Action::make('zurueck')->label('Zurück')->icon('heroicon-o-arrow-left')->color('gray')
                ->url($this->schrittUrl($schritte[$index - 1]));
        }
        if ($this->schritt === 'pruefen') {
            $aktionen[] = Action::make('neuPruefen')->label('Neu prüfen')->icon('heroicon-o-arrow-path')->color('gray')
                ->action(fn () => $this->neuRechnen());
        }
        if ($index < count($schritte) - 1) {
            $aktionen[] = Action::make('weiter')->label('Weiter: '.self::SCHRITTE[$schritte[$index + 1]])->icon('heroicon-o-arrow-right')->iconPosition('after')
                ->url($this->schrittUrl($schritte[$index + 1]));
        }
        if ($this->schritt !== 'ausfuehren') {
            return $aktionen;
        }

        $aktionen[] = Action::make('ausfuehren')->label('Beitragslauf ausführen')->icon('heroicon-o-play')
            ->visible(fn (): bool => $this->beitragsart !== null && $this->stand()['lauf'] === null)
            ->recht($recht)
            ->modalHeading(fn (): string => 'Beitragslauf '.$this->jahr.' ausführen')
            ->modalDescription(fn (): string => sprintf(
                'Es entstehen %d Forderungen über zusammen %s für %d Mitgliedschaften. Forderungen sind unveränderlich; ein fehlerhafter Lauf wird als Ganzes storniert.',
                $this->stand()['anzahl_forderungen'], Anzeige::euro($this->stand()['summe']), $this->stand()['anzahl'],
            ))
            ->schema(fn (): array => [$this->offeneProbleme() > 0
                ? Begruendungsfeld::grund(null, 'kommentar', 'Begründung: Warum trotz '.$this->offeneProbleme().' offener Problemfälle ausführen?')
                    ->placeholder('z. B. Mandate kommen erst nach dem Einzug; diese Mitglieder werden angeschrieben')
                : Begruendungsfeld::kommentar()])
            ->modalSubmitActionLabel('Forderungen erzeugen')
            ->action(function (array $data): void {
                $art = (int) $this->beitragsart;
                $jahr = (int) $this->jahr;
                $kommentar = filled($data['kommentar'] ?? null) ? (string) $data['kommentar'] : null;
                if ($this->regelnBeachten(fn () => app(Beitragslaufpruefung::class)->ausfuehren((int) auth()->id(), $art, $jahr, $kommentar))) {
                    Notification::make()->success()->title('Beitragslauf ausgeführt')->send();
                    $this->neuRechnen();
                }
            });
        // Nach dem Lauf: Schreiben an alle, die überweisen (Fachkonzept 7.4 Schritt 5, 27.11.2026)
        $aktionen[] = Action::make('beitragsinformation')->label(fn (): string => 'Beitragsinformation vorbereiten ('.app(Beitragsinformationen::class)->anzahl().')')
            ->icon('heroicon-o-envelope')
            ->visible(fn (): bool => $this->stand()['lauf'] !== null && app(Beitragsinformationen::class)->anzahl() > 0)
            ->disabled(fn (): bool => self::beitragsinformationUrl() === null)
            ->tooltip(fn (): ?string => self::beitragsinformationUrl() === null ? 'Dafür fehlt dir das Recht „Kassenbuch buchen“ oder „Rundmail an alle“.' : null)
            ->url(fn (): string => Aussendungsliste::getUrl(['action' => 'vorbereiten', 'actionArguments' => ['zweck' => 'beitragsinformation']]));
        // Nach dem Lauf weiter zum Einzug (Verknüpfungen V6, 6.12.2026): neuer Lastschriftlauf mit allem, was bis zur Fälligkeit offen ist
        $aktionen[] = Action::make('lastschriftlauf')->label('Weiter zum Lastschriftlauf')->icon('heroicon-o-arrow-right')->iconPosition('after')
            ->visible(fn (): bool => $this->stand()['lauf'] !== null && Lastschriftseite::canAccess())
            ->url(fn (): string => Lastschriftseite::getUrl(['neu' => 1]));
        $aktionen[] = Action::make('stornieren')->label('Lauf stornieren')->icon('heroicon-o-arrow-uturn-left')->color('danger')
            ->visible(fn (): bool => $this->stand()['lauf'] !== null)
            ->recht($recht)
            ->requiresConfirmation()
            ->modalHeading(fn (): string => 'Beitragslauf '.$this->jahr.' stornieren')
            ->modalDescription(fn (): string => sprintf(
                'Je Forderung entsteht eine Gutschrift über den vollen Betrag (%d Forderungen, %s). Lauf und Forderungen bleiben sichtbar. Danach lässt sich das Jahr neu rechnen und ausführen.',
                $this->stand()['anzahl_forderungen'], Anzeige::euro($this->stand()['summe']),
            ))
            ->schema([Begruendungsfeld::grund()->placeholder('z. B. falscher Mindestbeitrag hinterlegt')])
            ->modalSubmitActionLabel('Stornieren')
            ->action(function (array $data): void {
                $lauf = (int) $this->stand()['lauf']?->id;
                if ($this->regelnBeachten(fn () => app(Beitragslauf::class)->stornieren((int) auth()->id(), $lauf, (string) $data['grund']))) {
                    Notification::make()->success()->title('Beitragslauf storniert')->send();
                    $this->neuRechnen();
                }
            });

        return $aktionen;
    }

    /**
     * Die Schrittleiste oben (Baukasten „Ablauf“): Nummer, Name, Ergebnis; jeder Schritt ist ein Link.
     * Gewählt ist der Schritt, auf dem man steht; nach dem Ausführen sind alle anderen erledigt.
     */
    private function schrittleiste(): View
    {
        $s = $this->stand();
        $ausgefuehrt = $s['lauf'] !== null;
        $offen = $ausgefuehrt ? 0 : $s['gruppen']['problemfall']['anzahl'];
        $schritte = [];
        foreach (self::SCHRITTE as $schluessel => $bezeichnung) {
            // Ergebnis des Schritts; die Farbe nur, solange er nicht gewählt ist
            [$zusatz, $ton] = match ($schluessel) {
                'pruefen' => $ausgefuehrt ? [null, null] : ($offen > 0 ? ['('.$offen.' offen)', 'gefahr'] : ['✓', 'erfolg']),
                'liste' => ['('.$s['anzahl'].')', null],
                default => [null, null],
            };
            $zustand = match (true) {
                $schluessel === $this->schritt => Schrittzustand::Aktuell,
                $ausgefuehrt => Schrittzustand::Erledigt,
                default => Schrittzustand::Offen,
            };
            $schritte[] = new Schritt($bezeichnung, $zustand, $zusatz, $ton, $this->schrittUrl($schluessel));
        }
        $naechster = match (true) {
            $this->beitragsart === null => null,
            $ausgefuehrt => 'Der Lauf ist ausgeführt. Die Forderungen zieht der nächste Lastschriftlauf ein: „Weiter zum Lastschriftlauf“.',
            $offen > 0 => "{$offen} Problemfälle unter „Prüfpunkte“ ansehen und beheben, dann die Soll-Liste prüfen und „Ausführen“. Ungelöst bekommen Fälle ohne Mitgliedsart, Vereinbarung oder Beitragssatz keine Forderung, alle anderen schon.",
            default => 'Die Soll-Liste prüfen und „Ausführen“.',
        };

        return new Ablaufstand($schritte, $naechster)->ansicht();
    }

    /**
     * @param  Position  $p
     * @return array{id: int, mandatsreferenz: string}|null
     */
    private function vorschlag(array $p): ?array
    {
        if (! array_key_exists($p['mitgliedschaft_id'], $this->vorschlaege)) {
            $this->vorschlaege[$p['mitgliedschaft_id']] = app(Beitragslaufpruefung::class)->mandatvorschlag($p);
        }

        return $this->vorschlaege[$p['mitgliedschaft_id']];
    }

    /**
     * Die Position zu einer Tabellenzeile; Filament reicht die Zeile ohne ihren Typ weiter.
     *
     * @param  array<array-key, mixed>  $record
     * @return Position
     */
    private function positionZu(array $record): array
    {
        $this->positionNach ??= array_column($this->stand()['positionen'], null, 'mitgliedschaft_id');
        $id = $record['mitgliedschaft_id'] ?? null;
        if (is_int($id) && isset($this->positionNach[$id])) {
            return $this->positionNach[$id];
        }

        throw new \DomainException('Diese Mitgliedschaft steht nicht (mehr) in der Vorschau. Bitte neu prüfen.');
    }

    private function neuRechnen(): void
    {
        $this->stand = null;
        $this->positionNach = null;
        $this->punkte = null;
        $this->vorschau = null;
        $this->vorschlaege = [];
        $this->mandatsdetails = null;
        $this->resetTable();
    }

    private function offeneProbleme(): int
    {
        return $this->stand()['lauf'] === null ? $this->stand()['gruppen']['problemfall']['anzahl'] : 0;
    }

    /**
     * Vorschau oder, nach der Ausführung, die Momentaufnahme.
     *
     * @return Stand
     */
    private function stand(): array
    {
        if ($this->stand === null) {
            ['stand' => $this->stand, 'vorschau' => $this->vorschau] = app(Beitragslaufstand::class)->ermitteln($this->beitragsart, (int) $this->jahr);
        }

        return $this->stand;
    }

    /** Kopf der Soll-Liste: Stand, Gruppen zum Anklicken, Abstimmsumme (I66). */
    private function zusammenfassung(): View
    {
        $s = $this->stand();
        $knoepfe = [['gruppe' => null, 'text' => 'alle '.$s['anzahl'], 'gewaehlt' => $this->gruppe === null]];
        foreach (Beitragslauf::GRUPPEN as $schluessel => $bezeichnung) {
            $g = $s['gruppen'][$schluessel];
            if ($g['anzahl'] > 0) {
                $knoepfe[] = ['gruppe' => $schluessel, 'gewaehlt' => $this->gruppe === $schluessel,
                    'text' => $bezeichnung.' '.$g['anzahl'].($g['forderungen'] > 0 ? ' · '.Anzeige::euro($g['summe']) : '')];
            }
        }

        return view('filament.teile.beitragslauf-zusammenfassung', [
            'stand' => $s,
            'lauf' => $s['lauf'],
            // Frühere, stornierte Läufe dieses Jahres bleiben nachvollziehbar
            'stornierte' => array_values(array_filter(app(Beitragslauf::class)->laeufe(), fn (\stdClass $l): bool => $l->storniert_am !== null
                && (int) $l->beitragsart_id === $this->beitragsart && (int) $l->beitragsjahr === $this->jahr)),
            'knoepfe' => $knoepfe,
        ]);
    }

    /** @param  non-empty-list<array{betrag: string, faellig_am: string}>  $forderungen */
    private static function forderungstext(array $forderungen): string
    {
        $erste = $forderungen[0];

        return count($forderungen) === 1
            ? Anzeige::euro($erste['betrag']).', fällig '.Anzeige::datum($erste['faellig_am'])
            : count($forderungen).' × ab '.Anzeige::euro($erste['betrag']).', erste fällig '.Anzeige::datum($erste['faellig_am']);
    }

    /** @return array<int, string> */
    private function beitragsarten(): array
    {
        $liste = [];
        foreach (app(Beitragsarten::class)->gueltigAm(now()->toDateString()) as $art) {
            if ($art->kategorie === 'regelmaessig') {
                $liste[(int) $art->id] = (string) $art->bezeichnung;
            }
        }

        return $liste;
    }

    /** Ein Weg zur Partneransicht öffnet in der Seitenleiste statt im neuen Tab (6.12.2026) */
    private static function zumPartner(string $url): bool
    {
        return str_contains((string) parse_url($url, PHP_URL_PATH), '/partner/ansicht');
    }
}
