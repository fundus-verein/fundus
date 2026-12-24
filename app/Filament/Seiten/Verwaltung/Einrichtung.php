<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Adressen\Adressverzeichnisstand;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Erkennung\KiDienststand;
use App\Filament\Bereiche\Verwaltung;
use App\Filament\Concerns\BearbeitetWerte;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Markdownfeld;
use App\Filament\Seiten\Kassenbuch\Kassenbuchformular;
use App\Filament\Tabelle\Spalte;
use App\Filament\Zwischenablage;
use App\Kommunikation\Erscheinungsbild;
use App\Models\User;
use App\Support\Anzeige;
use App\Vereinsparameter\ParameterUngueltig;
use App\Vereinsparameter\Themen;
use App\Vereinsparameter\Werteliste;
use App\Vereinsparameter\Werttyp;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/**
 * Reiter „Einrichtung“: die Vereinsparameter (Fachkonzept 5.12).
 *
 * Zeigt je Parameter den Wert, der heute gilt, und einen schon geplanten späteren Wert. Wer das
 * Recht „Vereinsparameter ändern“ hat, gibt einen neuen Wert mit „gilt ab“ ein. Finanzielle
 * Parameter brauchen eine zweite Person, solange der Verein die Freigabe verlangt (Regel 8);
 * der offene Antrag steht dann in der Zeile, bis jemand anderes ihn umsetzt oder ablehnt.
 * Alle Prüfungen liegen in App\Vereinsparameter (Dienst) und in der Datenbank.
 *
 * Die über zweihundert Parameter stehen nach Thema und Gruppe (App\Vereinsparameter\Themen, 25.11.2026): links die Themen,
 * rechts die Werte eines Themas, je Gruppe ein gemeinsames Formular. „Alle Werte“ ist die Tabelle über alles.
 */
final class Einrichtung extends Listenseite
{
    use BearbeitetWerte;
    use ZeigtZaehler;

    public const string ALLE = 'alle';

    /** Gewähltes Thema (Themen::THEMEN) oder „alle“, in der Adresse, damit ein Link genau dorthin führt */
    #[Url]
    public string $reiter = 'verein';

    /** Suche über alle Themen */
    public string $suche = '';

    /** Nur Werte zeigen, die fehlen oder vom Standard abweichen */
    #[Url]
    public string $nur = '';

    /** Bildformate für das Vereinslogo (Parameter vom Typ „Verweis auf Dokument“). */
    private const array BILDTYPEN = ['image/png', 'image/jpeg'];

    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Einrichtung';

    protected static ?string $title = 'Einrichtung';

    /** Im Normalbetrieb der erste Reiter: „Verwaltung“ in der Seitenleiste führt direkt hierher (25.11.2026) */
    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'einrichtung';

    /**
     * Lesen dürfen alle Verwaltungskonten, ändern nur „Vereinsparameter ändern“ (Sicherheitsprüfung 19.11.2026,
     * N11: Leserecht ausdrücklich festgelegt). Die Parameter sind Einstellungen des Vereins, keine Personendaten,
     * und die Arbeitsabläufe verweisen hierher (z. B. der Beitragslauf der Kasse auf Fälligkeit und Gläubiger-ID).
     * Die Bankverbindung des Vereins steht ohnehin auf jedem Brief. Das Panel lässt nur Verwaltungskonten herein.
     */
    public static function canAccess(): bool
    {
        $user = auth()->user();
        $panel = Filament::getCurrentOrDefaultPanel();

        return $user instanceof User && $panel !== null && $user->canAccessPanel($panel);
    }

    /**
     * Links von anderen Seiten nennen oft einen Bereich (Einrichtungsassistent) oder einen Parameter (Beitragslauf: „Ändern“
     * direkt öffnen). Dann zeigt die Seite die Tabelle über alle Werte, sonst fände sie die Zeile nicht.
     */
    public function mount(): void
    {
        $bereich = request()->query('tableFilters')['bereich']['value'] ?? null;
        if (is_string($bereich) || is_string(request()->query('tableActionRecord'))) {
            $this->reiter = self::ALLE;
        }
        if (! isset(Themen::THEMEN[$this->reiter]) && $this->reiter !== self::ALLE) {
            $this->reiter = (string) array_key_first(Themen::THEMEN);
        }
        if (! in_array($this->nur, ['', 'fehlt', 'abweichend'], true)) {
            $this->nur = '';
        }
    }

    public function updatedReiter(): void
    {
        $this->suche = '';
        // Ein Bereichsfilter aus einem Link ließe die Liste sonst leer
        $this->resetTableFiltersForm();
    }

    /** „Mistral testen“: ein Aufruf mit erfundenem Text; kostet Bruchteile eines Cents, darum nur mit Änderungsrecht */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('mistralTesten')->label('Mistral testen')->icon('heroicon-o-signal')->color('gray')
                ->visible(fn (): bool => $this->reiter === 'dokumente')
                ->recht(Recht::VereinsparameterAendern)
                ->action(function (): void {
                    $test = app(KiDienststand::class)->testen();
                    Notification::make()->title($test['ok'] ? 'Mistral antwortet' : 'Mistral antwortet nicht')
                        ->body($test['meldung'])->status($test['ok'] ? 'success' : 'danger')->send();
                }),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.teile.einrichtung-themen')->viewData(fn (): array => $this->themenansicht()),
            EmbeddedTable::make()->visible(fn (): bool => $this->reiter === self::ALLE),
        ]);
    }

    /**
     * Themen mit Zahlen und die Werte des gewählten Themas (oder der Suche), je Gruppe.
     *
     * @return array<string, mixed>
     */
    private function themenansicht(): array
    {
        $alle = app(Werteliste::class)->zeilen();
        $zahlen = [];
        foreach ($alle as $z) {
            foreach (array_filter([Themen::themaVon($z['gruppe']), self::ALLE]) as $t) {
                $zahlen[$t]['fehlt'] = ($zahlen[$t]['fehlt'] ?? 0) + (int) $z['fehlt'];
                $zahlen[$t]['antraege'] = ($zahlen[$t]['antraege'] ?? 0) + (int) ($z['antrag_id'] !== null);
                $zahlen[$t]['anzahl'] = ($zahlen[$t]['anzahl'] ?? 0) + 1;
            }
        }
        $suche = mb_strtolower(trim($this->suche));
        $gruppen = [];
        foreach ($this->reiter === self::ALLE && $suche === '' ? [] : $alle as $z) {
            $thema = Themen::themaVon($z['gruppe']);
            $passt = $suche !== ''
                ? str_contains(mb_strtolower($z['bezeichnung'].' '.$z['erklaerung'].' '.$z['wert'].' '.$z['pfad']), $suche)
                : $thema === $this->reiter && ($this->nur === '' || $z[$this->nur]);
            if ($passt) {
                $gruppen[$z['gruppe']][] = $z;
            }
        }

        return [
            'themen' => Themen::THEMEN, 'zahlen' => $zahlen, 'reiter' => $this->reiter, 'gruppen' => $gruppen, 'suchend' => $suche !== '',
            // Welche KI liest, und warum (11.9, E-42; 23.11.2026): nur beim Thema der Dokumente
            'ki' => $this->reiter === 'dokumente' && $suche === '' ? app(KiDienststand::class)->stand() : null,
            // Adressverzeichnis: eingeschaltet, eingerichtet, Ladelauf, Datenstand (18.7, E-55; 30.11.2026)
            'adressen' => $this->reiter === 'mitglieder' && $suche === '' ? app(Adressverzeichnisstand::class)->stand() : null,
            // Ausgeschaltete Funktionen: ihre Werte wirken nicht und stehen nur als Hinweis da (außer bei der Suche)
            'aus' => array_keys(array_filter($alle, fn (array $z): bool => $z['werttyp'] === Werttyp::JaNein->value && $z['wert_roh'] === false)),
            'namen' => array_map(fn (array $z): string => $z['bezeichnung'], $alle),
        ];
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (?string $search, array $filters): array => app(Werteliste::class)->zeilen($search, $filters['bereich']['value'] ?? null))
            ->searchable()
            ->columns([
                Spalte::text('pfad', 'Thema')->wrap(),
                TextColumn::make('bezeichnung')->label('Parameter')
                    ->erlaeuterung(fn (array $record): string => $record['erklaerung']),
                TextColumn::make('wert')->label('Wert heute')->wrap()
                    ->description(fn (array $record): ?string => $record['geplant']),
                Spalte::datum('ab', 'Gilt ab'),
                Spalte::status('herkunft', 'Herkunft')->color(fn (string $state): string => $state === 'Plattform-Vorgabe' ? 'gray' : 'success'),
                Spalte::status('antrag', 'Offener Antrag', farben: 'warning')->wrap(),
            ])
            ->filters([
                SelectFilter::make('bereich')->label('Bereich')->options(fn (): array => DB::table('parameter_definition')
                    ->orderBy('bereich')->distinct()->pluck('bereich', 'bereich')->all()),
            ])
            ->recordActions([
                ActionGroup::make([
                    $this->einzelaktion(Action::make('aendern')->label('Ändern')->icon('heroicon-o-pencil-square')),
                    $this->verlaufsaktion(Action::make('verlauf')->label('Verlauf')->icon('heroicon-o-clock')),
                ]),
                $this->umsetzaktion(),
                $this->ablehnaktion(),
                $this->zurueckziehaktion(),
            ])
            ->paginated(false));
    }

    /** Die Zeilen sind ein Array und vor der Aktion gelesen */
    protected function werteGeaendert(): void
    {
        $this->flushCachedTableRecords();
    }

    /**
     * Das Eingabefeld für den Wert eines Parameters, passend zum Werttyp. Der Einrichtungsassistent nutzt es
     * ebenfalls (mit eigenem Namen und der Bezeichnung als Beschriftung), damit es nur eine Stelle gibt.
     *
     * @param  array<string, mixed>  $record  werttyp und leitplanken
     */
    public static function wertfeld(array $record, string $name = 'wert', ?string $label = null): Field
    {
        /** @var array<string, mixed> $leitplanken */
        $leitplanken = $record['leitplanken'];
        $optionen = array_combine($leitplanken['werte'] ?? [], array_map(Werttyp::wort(...), $leitplanken['werte'] ?? []));

        return match (Werttyp::from($record['werttyp'])) {
            Werttyp::Betrag => Kassenbuchformular::betragFeld($name, $label ?? 'Neuer Wert in €'),
            Werttyp::Ganzzahl, Werttyp::Tage, Werttyp::Monate, Werttyp::VerweisPartner => TextInput::make($name)
                ->label($label ?? 'Neuer Wert')->required()->integer()
                ->minValue($leitplanken['min'] ?? null)->maxValue($leitplanken['max'] ?? null),
            // Bilddatei (Vereinslogo): Sie wird hochgeladen und als Dokument abgelegt; der Parameter hält den Verweis
            Werttyp::VerweisDokument => FileUpload::make($name)->label($label ?? 'Bilddatei')->required()
                ->disk('local')->directory(Zwischenablage::ORDNER)->visibility('private')
                ->storeFileNamesIn('dateiname')->acceptedFileTypes(self::BILDTYPEN)->maxSize(2048)
                ->erlaeuterung('PNG oder JPEG, höchstens 2 MB, am besten mit transparentem Hintergrund und etwa 600 Pixel Breite. Die Datei wird als Dokument „Erscheinungsbild (Logo)“ abgelegt.'),
            Werttyp::Datum => DatePicker::make($name)->label($label ?? 'Neuer Wert')->required(),
            Werttyp::Monatstag => TextInput::make($name)->label($label ?? 'Neuer Wert (Tag.Monat.)')->required()
                ->placeholder('z. B. 01.07.')->regex('/^\s*\d{1,2}\s*[.\-]\s*\d{1,2}\s*\.?\s*$/')
                ->validationMessages(['regex' => 'Bitte Tag und Monat angeben, zum Beispiel 01.07. oder 1.7.']),
            Werttyp::JaNein => Toggle::make($name)->label($label ?? 'Eingeschaltet'),
            Werttyp::Auswahl => Select::make($name)->label($label ?? 'Neuer Wert')->required()->options($optionen),
            Werttyp::Mehrfachauswahl => CheckboxList::make($name)->label($label ?? 'Neuer Wert')->required(($leitplanken['leer_erlaubt'] ?? false) !== true)->columns(2)->options($optionen),
            // Lange Texte (Impressum, Datenschutzhinweise) brauchen mehrere Zeilen
            Werttyp::Text => ($leitplanken['format'] ?? '') === 'markdown'
                ? Markdownfeld::make($name)->label($label ?? 'Neuer Wert')->required()->rows(10)->maxLength($leitplanken['max_laenge'] ?? null)
                : (($leitplanken['max_laenge'] ?? 0) > 300
                ? Textarea::make($name)->label($label ?? 'Neuer Wert')->required()->rows(4)->maxLength($leitplanken['max_laenge'])
                : TextInput::make($name)->label($label ?? 'Neuer Wert')->required()->maxLength($leitplanken['max_laenge'] ?? null)),
        };
    }

    /** Wert aus der Datenbank für das Formular aufbereiten (z. B. Betrag mit Komma) */
    public static function formularwert(Werttyp $typ, mixed $wert): mixed
    {
        return match (true) {
            $wert === null => null,
            $typ === Werttyp::Betrag && is_string($wert) => str_replace('.', ',', $wert),
            $typ === Werttyp::Monatstag => $typ->anzeigen($wert),
            default => $wert,
        };
    }

    /** Eingabe aus dem Formular in den Typ, den der Dienst erwartet */
    /** @param  array<string, mixed>  $leitplanken */
    public static function eingabewert(Werttyp $typ, mixed $eingabe, array $leitplanken = []): mixed
    {
        return match ($typ) {
            // Häkchen kommen in Klick-Reihenfolge; gespeichert wird in der Reihenfolge der Auswahl
            Werttyp::Mehrfachauswahl => array_values(array_intersect($leitplanken['werte'] ?? [], (array) $eingabe)),
            Werttyp::Betrag => Kassenbuchformular::betragLesen($eingabe),
            Werttyp::Ganzzahl, Werttyp::Tage, Werttyp::Monate, Werttyp::VerweisPartner, Werttyp::VerweisDokument => (int) $eingabe,   // Dokument: siehe bildAblegen()
            Werttyp::JaNein => (bool) $eingabe,
            // "1.7." → "07-01"
            Werttyp::Monatstag => (static function (string $text): string {
                [$tag, $monat] = array_map(intval(...), preg_split('/[.\-]/', trim($text, " .\t")) ?: []);

                return sprintf('%02d-%02d', $monat, $tag);
            })((string) $eingabe),
            default => (string) $eingabe,
        };
    }

    /**
     * Das hochgeladene Bild (Logo) als Dokument „Erscheinungsbild“ ablegen; sein Verweis wird der Wert.
     * Nur PNG und JPEG: Das sind die Formate, die die Briefvorlage setzt. Der Inhalt wird geprüft,
     * nicht die Endung.
     *
     * @param  array<string, mixed>  $record
     * @param  array<string, mixed>  $data
     */
    public static function bildAblegen(array $record, array $data): int
    {
        return (int) Zwischenablage::mitDatei(
            ['datei' => $data['wert'], 'dateiname' => $data['dateiname'] ?? null],
            function (string $pfad, string $name) use ($record, $data): int {
                if (! in_array(mime_content_type($pfad), self::BILDTYPEN, true) || ! Erscheinungsbild::istBild((string) file_get_contents($pfad))) {
                    throw new ParameterUngueltig('Die Datei ist kein lesbares PNG oder JPEG.');
                }

                return app(Dokumente::class)->ablegen(
                    $pfad, $name, $record['bezeichnung'].' ab '.Anzeige::datum((string) $data['ab']),
                    Eingangsweg::Upload, now()->toDateString(), 'erscheinungsbild',
                );
            },
        );
    }
}
