<?php

declare(strict_types=1);

namespace App\Filament\Seiten\BeitraegeUndLastschrift;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Seiten\Kassenbuch\Kassenbuchformular;
use App\Filament\Tabelle\Spalte;
use App\Mitglieder\Mitgliedsarten;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Reiter „Beitragssätze“ (Fachkonzept 7.2, 5.4.3): je Beitragsart und Mitgliedsart der Fest-
 * bzw. Mindestbetrag je Jahr, heute gültig, mit einem schon geplanten späteren Satz und einem
 * offenen Antrag. Neue Sätze gelten ab einem Datum und brauchen eine Grundlage
 * (Beitragsordnung); solange die Freigabe „finanzielle Parameter“ an ist, setzt eine zweite
 * Person sie um (App\Beitraege\Beitragssaetze).
 */
final class Beitragssatzliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = BeitraegeUndLastschrift::class;

    protected static ?string $navigationLabel = 'Beitragssätze';

    protected static ?string $title = 'Beitragssätze';

    protected static ?int $navigationSort = 9;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'beitragssaetze';

    protected static array $rechte = [Recht::MitgliederSehen, Recht::VereinsparameterAendern];

    public function table(Table $table): Table
    {
        $recht = Recht::VereinsparameterAendern;

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => self::zeilen())
            ->paginated(false)
            ->columns([
                TextColumn::make('beitragsart')->label('Beitragsart'),
                TextColumn::make('mitgliedsart')->label('Mitgliedsart'),
                Spalte::geld('mindestbetrag', 'Betrag je Jahr')
                    ->description(fn (array $record): ?string => $record['geplant']),
                Spalte::geld('vorschlagsbetrag', 'Vorschlag'),
                Spalte::datum('ab', 'Gilt seit'),
                TextColumn::make('grundlage')->label('Grundlage')->placeholder('–')->limit(40)
                    ->tooltip(fn (array $record): ?string => $record['grundlage']),
                Spalte::status('antrag', 'Offener Antrag', farben: 'warning')->wrap(),
            ])
            ->recordActions([
                Action::make('aendern')->label('Ändern ab …')->icon('heroicon-o-pencil')->link()
                    ->hidden(fn (array $record): bool => $record['antrag_id'] !== null)
                    ->recht($recht)
                    ->modalHeading(fn (array $record): string => $record['beitragsart'].' · '.$record['mitgliedsart'])
                    ->modalDescription('Der neue Satz gilt ab dem Datum. Ist die Freigabe „finanzielle Parameter“ an, gilt er erst, wenn eine zweite Person ihn umsetzt.')
                    ->schema($this->satzfelder())
                    ->vorbelegen(fn (array $record): array => [
                        'ab' => now()->toDateString(), 'grundlage' => $record['grundlage'],
                        'mindestbetrag' => $record['mindestbetrag'] === null ? null : str_replace('.', ',', (string) $record['mindestbetrag']),
                        'vorschlagsbetrag' => $record['vorschlagsbetrag'] === null ? null : str_replace('.', ',', (string) $record['vorschlagsbetrag']),
                    ])
                    ->modalSubmitActionLabel('Ändern bzw. beantragen')
                    ->action(fn (array $data, array $record) => $this->festlegen((int) $record['beitragsart_id'], (int) $record['mitgliedsart_id'], $data)),
                // Offener Antrag: nur eine andere Person setzt um oder lehnt ab (I63)
                Action::make('umsetzen')->label('Umsetzen')->icon('heroicon-o-check')->color('success')->button()
                    ->visible(fn (array $record): bool => $record['antrag_id'] !== null && $record['antrag_von'] !== auth()->id())
                    ->recht($recht)
                    ->requiresConfirmation()->modalHeading('Beitragssatz umsetzen')
                    ->modalDescription(fn (array $record): HtmlString => self::antragstext($record))
                    ->action(fn (array $record) => $this->ausfuehren(fn () => app(Beitragssaetze::class)->umsetzen((int) auth()->id(), (int) $record['antrag_id']), 'Umgesetzt')),
                Action::make('ablehnen')->label('Ablehnen')->icon('heroicon-o-x-mark')->color('danger')->link()
                    ->visible(fn (array $record): bool => $record['antrag_id'] !== null && $record['antrag_von'] !== auth()->id())
                    ->recht($recht)
                    ->modalDescription(fn (array $record): HtmlString => self::antragstext($record))
                    ->schema([Begruendungsfeld::grund()])
                    ->action(fn (array $data, array $record) => $this->ausfuehren(
                        fn () => app(Beitragssaetze::class)->ablehnen((int) auth()->id(), (int) $record['antrag_id'], $data['grund']), 'Abgelehnt',
                    )),
                Action::make('zurueckziehen')->label('Zurückziehen')->icon('heroicon-o-arrow-uturn-left')->color('gray')->link()
                    ->visible(fn (array $record): bool => $record['antrag_id'] !== null && $record['antrag_von'] === auth()->id())
                    ->requiresConfirmation()->modalDescription('Es bleibt beim bisherigen Beitragssatz. Die Änderung lässt sich neu beantragen.')
                    ->action(fn (array $record) => $this->ausfuehren(
                        fn () => app(Beitragssaetze::class)->zurueckziehen((int) auth()->id(), (int) $record['antrag_id']), 'Zurückgezogen',
                    )),
            ])
            ->headerActions([
                Action::make('beitragsart')->label('Beitragsart anlegen')->icon('heroicon-o-plus')->color('gray')
                    ->recht($recht)
                    ->schema([
                        Grid::make(2)->schema([
                            Gueltigkeitsfelder::ab(),
                            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100)->placeholder('z. B. Mitgliedsbeitrag'),
                            Select::make('kategorie')->label('Art')->required()->options(Beitragsarten::KATEGORIEN),
                            Select::make('buchungskategorie_id')->label('Buchungskategorie (Vorschlag)')
                                ->options(fn (): array => Kassenbuchformular::kategorien()),
                        ]),
                    ])
                    ->vorbelegen(['ab' => now()->toDateString(), 'kategorie' => 'regelmaessig'])
                    ->action(fn (array $data) => $this->ausfuehren(fn () => app(Beitragsarten::class)->anlegen(
                        $data['ab'], $data['bezeichnung'], $data['kategorie'],
                        filled($data['buchungskategorie_id'] ?? null) ? (int) $data['buchungskategorie_id'] : null,
                    ), 'Beitragsart angelegt')),
                Action::make('festlegen')->label('Beitragssatz festlegen')->icon('heroicon-o-currency-euro')
                    ->recht($recht)
                    ->modalDescription('Je Beitragsart und Mitgliedsart der Fest- bzw. Mindestbetrag je Jahr, wie in der Beitragsordnung.')
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('beitragsart_id')->label('Beitragsart')->required()
                                ->options(fn (): array => self::auswahl(app(Beitragsarten::class)->gueltigAm(now()->toDateString()))),
                            Select::make('mitgliedsart_id')->label('Mitgliedsart')->required()
                                ->options(fn (): array => self::auswahl(app(Mitgliedsarten::class)->gueltigAm(now()->toDateString()))),
                        ]),
                        ...$this->satzfelder(),
                    ])
                    // Argumente kommen z. B. aus dem Beitragslauf-Assistenten (fehlender Satz für eine Mitgliedsart)
                    ->vorbelegen(fn (array $arguments): array => [
                        'ab' => $arguments['ab'] ?? now()->toDateString(),
                        'beitragsart_id' => $arguments['beitragsart_id'] ?? null,
                        'mitgliedsart_id' => $arguments['mitgliedsart_id'] ?? null,
                    ])
                    ->modalSubmitActionLabel('Festlegen bzw. beantragen')
                    ->action(fn (array $data) => $this->festlegen((int) $data['beitragsart_id'], (int) $data['mitgliedsart_id'], $data)),
            ])
            ->emptyStateHeading('Noch keine Beitragssätze')
            ->emptyStateDescription('Erst eine Beitragsart anlegen (z. B. Mitgliedsbeitrag), dann je Mitgliedsart den Betrag laut Beitragsordnung festlegen.'));
    }

    /** @return list<Grid|TextInput|Textarea> */
    private function satzfelder(): array
    {
        return [
            Grid::make(3)->schema([
                Gueltigkeitsfelder::ab(),
                Kassenbuchformular::betragFeld('mindestbetrag', 'Betrag je Jahr')->placeholder('z. B. 10,22')->erlaeuterung('Fester Beitrag bzw. Mindestbeitrag je Jahr laut Beitragsordnung.'),
                Kassenbuchformular::betragFeld('vorschlagsbetrag', 'Vorschlag')->required(false)->placeholder('optional')->erlaeuterung('Im Aufnahmeformular vorbelegter Betrag (beim frei wählbaren Beitrag).'),
            ]),
            TextInput::make('grundlage')->label('Grundlage')->required()->maxLength(200)
                ->placeholder('z. B. Beitragsordnung § 2, MV 14.03.2026'),
            Gueltigkeitsfelder::anlass(),
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function festlegen(int $beitragsart, int $mitgliedsart, array $data): void
    {
        $ergebnis = null;
        $ok = $this->regelnBeachten(function () use ($beitragsart, $mitgliedsart, $data, &$ergebnis): void {
            $vorschlag = filled($data['vorschlagsbetrag'] ?? null) ? Kassenbuchformular::betragLesen($data['vorschlagsbetrag']) : null;
            $ergebnis = app(Beitragssaetze::class)->festlegen((int) auth()->id(), $beitragsart, $mitgliedsart, $data['ab'],
                Kassenbuchformular::betragLesen($data['mindestbetrag']), $vorschlag, (string) $data['grundlage'], $data['kommentar'] ?? null);
        });
        if ($ok) {
            Notification::make()->success()
                ->title($ergebnis === Beitragssaetze::BEANTRAGT ? 'Beantragt' : 'Gespeichert (ohne Zweitfreigabe)')
                ->body($ergebnis === Beitragssaetze::BEANTRAGT ? 'Eine zweite Person mit dem Recht „Vereinsparameter ändern“ setzt den Antrag um.' : null)
                ->send();
        }
    }

    private function ausfuehren(callable $schritt, string $erfolg): void
    {
        if ($this->regelnBeachten($schritt)) {
            Notification::make()->success()->title($erfolg)->send();
        }
    }

    /**
     * Je beitragspflichtiger Mitgliedsart und Beitragsart eine Zeile, auch ohne Satz (dann ist
     * sichtbar, dass er fehlt), dazu ein schon geplanter späterer Satz und ein offener Antrag.
     *
     * @return Collection<string, array<string, mixed>>
     */
    public static function zeilen(): Collection
    {
        $heute = now()->toDateString();
        $zeilen = DB::select(<<<'SQL'
            select b.beitragsart_id, b.bezeichnung as beitragsart, m.mitgliedsart_id, m.bezeichnung as mitgliedsart,
                   s.mindestbetrag::text as mindestbetrag, s.vorschlagsbetrag::text as vorschlagsbetrag,
                   lower(s.gueltig)::text as ab, s.grundlage,
                   (select f.mindestbetrag::text || '|' || lower(f.gueltig)::text from beitragssatz f
                     where f.beitragsart_id = b.beitragsart_id and f.mitgliedsart_id = m.mitgliedsart_id and lower(f.gueltig) > ?::date
                     order by lower(f.gueltig) limit 1) as geplant,
                   a.id as antrag_id, a.ab::text as antrag_ab, a.mindestbetrag::text as antrag_betrag,
                   a.vorschlagsbetrag::text as antrag_vorschlag, a.grundlage as antrag_grundlage, a.beantragt_von as antrag_von,
                   u.name as antrag_name
              from beitragsart_zustand b
              join mitgliedsart_zustand m on m.gueltig @> ?::date and m.beitragspflichtig
              left join beitragssatz s on s.beitragsart_id = b.beitragsart_id and s.mitgliedsart_id = m.mitgliedsart_id and s.gueltig @> ?::date
              left join beitragssatz_aenderung a on a.beitragsart_id = b.beitragsart_id and a.mitgliedsart_id = m.mitgliedsart_id and a.status = 'beantragt'
              left join users u on u.id = a.beantragt_von
             where b.gueltig @> ?::date
             order by b.bezeichnung, m.bezeichnung
        SQL, [$heute, $heute, $heute, $heute]);

        $liste = [];
        foreach ($zeilen as $z) {
            [$schluessel, $zeile] = self::zeile($z);
            $liste[$schluessel] = $zeile;
        }

        return collect($liste);
    }

    /**
     * Eine Tabellenzeile mit festen Schlüsseln aus einer Zeile der Abfrage.
     *
     * @return array{0: string, 1: array<string, mixed>} Schlüssel „Beitragsart-Mitgliedsart“ und Zeile
     */
    private static function zeile(\stdClass $z): array
    {
        $geplant = null;
        if ($z->geplant !== null) {
            [$betrag, $ab] = explode('|', (string) $z->geplant);
            $geplant = 'ab '.Anzeige::datum($ab).': '.Anzeige::euro($betrag);
        }
        // Ausdrücklich je Spalte, damit die Tabelle feste Schlüssel hat (auch für Tests und PHPStan)
        $zeile = [
            'beitragsart_id' => (int) $z->beitragsart_id, 'beitragsart' => $z->beitragsart,
            'mitgliedsart_id' => (int) $z->mitgliedsart_id, 'mitgliedsart' => $z->mitgliedsart,
            'mindestbetrag' => $z->mindestbetrag, 'vorschlagsbetrag' => $z->vorschlagsbetrag,
            'ab' => $z->ab, 'grundlage' => $z->grundlage, 'geplant' => $geplant,
            'antrag_id' => $z->antrag_id === null ? null : (int) $z->antrag_id, 'antrag_ab' => $z->antrag_ab,
            'antrag_betrag' => $z->antrag_betrag, 'antrag_vorschlag' => $z->antrag_vorschlag,
            'antrag_grundlage' => $z->antrag_grundlage, 'antrag_name' => $z->antrag_name,
            'antrag_von' => $z->antrag_von === null ? null : (int) $z->antrag_von,
            'antrag' => $z->antrag_id === null ? null
                : 'ab '.Anzeige::datum((string) $z->antrag_ab).': '.Anzeige::euro((string) $z->antrag_betrag),
        ];

        return [$z->beitragsart_id.'-'.$z->mitgliedsart_id, $zeile];
    }

    /** @param  array<string, mixed>  $record */
    private static function antragstext(array $record): HtmlString
    {
        return new HtmlString(e($record['beitragsart'].' · '.$record['mitgliedsart']).' ab '.e(Anzeige::datum((string) $record['antrag_ab'])).': '
            .e(Anzeige::euro((string) $record['antrag_betrag'])).' je Jahr'
            .($record['antrag_vorschlag'] === null ? '' : ', Vorschlag '.e(Anzeige::euro((string) $record['antrag_vorschlag'])))
            .'<br>Grundlage: '.e((string) $record['antrag_grundlage']).'<br>Beantragt von '.e((string) $record['antrag_name']).'.');
    }

    /**
     * @param  list<\stdClass>  $eintraege
     * @return array<int, string>
     */
    private static function auswahl(array $eintraege): array
    {
        $auswahl = [];
        foreach ($eintraege as $e) {
            $auswahl[(int) $e->id] = (string) $e->bezeichnung;
        }

        return $auswahl;
    }
}
