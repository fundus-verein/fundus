<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Auswahlfeld;
use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Concerns\HatStichtag;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Models\Partner;
use App\Support\Anzeige;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Aemter;
use App\Vorstand\Beschluesse;
use App\Vorstand\Besetzungen;
use App\Vorstand\Endegrund;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Recht;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reiter „Besetzung“: Wer war am Stichtag in welchem Amt? (Fachkonzept 12.1, Kapitel 3)
 *
 * Mit Stichtag in der Adresse (?stichtag=2025-03-15), damit „Wer war am 15.03.2025 im Vorstand?“
 * ein Link ist. „Wahl erfassen“ legt Wahl-Beschluss und Besetzung in einem Schritt an; danach steht
 * die Checkliste im Reiter „Nach der Wahl“.
 */
final class Besetzungsliste extends Listenseite
{
    use HatStichtag;
    use ZeigtZaehler;

    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static ?string $navigationLabel = 'Besetzung';

    protected static ?string $title = 'Besetzung der Ämter';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'besetzung';

    protected static array $rechte = [Recht::BeschluesseSehen, Recht::GremienPflegen];

    public function getSubheading(): ?string
    {
        return $this->stichtag === null ? null : 'Stand am '.Anzeige::datum($this->stichtag);
    }

    /** Das Amt bleibt besetzt, auch wenn die Person gesperrt ist (Art. 18): „gesperrte Person“ */
    protected function zeileFaelltWegBei(): array
    {
        return [];
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Besetzungen::class)->am($this->tag()))
                ->mapWithKeys(fn (\stdClass $b): array => [(string) $b->id => (array) $b]))
            ->columns([
                TextColumn::make('gremium')->label('Gremium'),
                TextColumn::make('amt')->label('Amt')
                    ->description(fn (array $record): ?string => $record['kommissarisch'] ? 'kommissarisch' : null),
                Spalte::partner('name', 'Name'),
                Spalte::janein('vertretungsberechtigt', '§ 26 BGB')->tooltip('vertritt den Verein'),
                Spalte::datum('ab', 'Im Amt seit')
                    // Ein beendetes Amt zeigt Ende und Grund (Abgleich „Daten ohne Anzeige“); sichtbar mit früherem Stichtag
                    ->description(fn (array $record): ?string => $record['bis'] === null ? null
                        : 'bis '.Anzeige::bis($record['bis']).($record['ende_grund'] === null ? '' : ', '.(Endegrund::tryFrom((string) $record['ende_grund'])?->bezeichnung() ?? $record['ende_grund']))),
                Spalte::status('amtszeit_bis', 'Amtszeit')
                    ->state(fn (array $record): string => self::amtszeit($record))->color(fn (array $record): string => $record['bis_zur_neuwahl'] ? 'warning' : 'gray'),
                TextColumn::make('beschluss')->label('Wahl')->placeholder('–')
                    ->state(fn (array $record): ?string => $record['beschluss'] ?? $record['bezug']),
            ])
            ->recordActions([
                $this->beendenAktion(fn (array $record, string $ab, ?string $kommentar, array $data) => app(Besetzungen::class)->beenden(
                    (int) $record['id'], $ab, Endegrund::from($data['grund']), $kommentar, (bool) ($data['betreibt_fundus'] ?? false),
                ), fn (array $record): string => "{$record['name']} ist nach diesem Tag nicht mehr {$record['amt']}.", zusatz: [
                    Select::make('grund')->label('Grund')->required()->options(Endegrund::vonHand()),
                    Toggle::make('betreibt_fundus')->label('Diese Person betreibt Fundus')
                        ->erlaeuterung('Dann kommt die Übergabe des Betriebs auf die Checkliste (Übergaberegel, Frist laut Vereinsparameter).'),
                ])
                    ->vorbelegen(['ab' => now()->toDateString(), 'grund' => Endegrund::Ruecktritt->value])
                    ->recht(Recht::GremienPflegen),
            ])
            ->headerActions([
                $this->stichtagAktion(),
                $this->wahlErfassen(),
            ])
            ->emptyStateHeading('Am Stichtag ist kein Amt besetzt')
            ->emptyStateDescription('Ämter legt man im Reiter „Gremien & Ämter“ an, Besetzungen hier mit „Wahl erfassen“.'));
    }

    private function wahlErfassen(): Action
    {
        $neu = fn (Get $get): bool => $get('beschlussart') === 'neu';

        return Action::make('wahlErfassen')->label('Wahl erfassen')->icon('heroicon-o-plus')
            ->recht(Recht::GremienPflegen)
            ->modalWidth(Dialogbreite::NORMAL)->modalSubmitActionLabel('Erfassen')
            // Ohne eigenes Grid: Der Dialog ist schon zweispaltig (filament.teile.kompakt)
            ->schema([
                Select::make('amt_id')->label('Amt')->required()->options(fn (): array => app(Aemter::class)->auswahl(now()->toDateString())),
                Auswahlfeld::partner('partner_id', 'Gewählt')->required(),
                DatePicker::make('gewaehlt_am')->label('Gewählt am')->required()->live()
                    ->afterStateUpdated(fn (?string $state, Set $set) => $this->vorschlagen($state, $set)),
                DatePicker::make('beginn')->label('Im Amt ab (Annahme der Wahl)')->required(),
                DatePicker::make('amtszeit_letzter_tag')->label('Amtszeit bis einschließlich')
                    ->erlaeuterung('Leer = unbefristet. Vorschlag aus dem Vereinsparameter „Amtszeit des Vorstands“. Ist die Amtsfortführung eingeschaltet, bleibt die Person danach bis zur Neuwahl im Amt.'),
                Toggle::make('kommissarisch')->label('kommissarisch (ohne Wahl eingesetzt)')->live(),
                Radio::make('beschlussart')->label('Wahl-Beschluss')->inline()->live()->required()
                    ->options(['neu' => 'neu erfassen', 'vorhanden' => 'schon erfasst', 'keiner' => 'nicht in Fundus']),
                Select::make('gremium_id')->label('Beschlossen von')->required()->visible($neu)
                    ->options(fn (): array => app(Gremien::class)->auswahl(now()->toDateString())),
                Select::make('verfahren')->label('Verfahren')->required()->visible($neu)->options(Beschluesse::VERFAHREN),
                TextInput::make('ergebnis')->label('Ergebnis')->visible($neu)->maxLength(200)->placeholder('z. B. 23 Ja, 0 Nein, 2 Enthaltungen'),
                TextInput::make('titel')->label('Titel')->visible($neu)->maxLength(200)->placeholder('leer = „Wahl: <Amt>“'),
                Select::make('beschluss_id')->label('Beschluss')->required()->searchable()
                    ->visible(fn (Get $get): bool => $get('beschlussart') === 'vorhanden')
                    ->options(fn (): array => app(Beschluesse::class)->auswahl()),
                TextInput::make('bezug')->label('Bezug')->maxLength(200)->placeholder('z. B. Protokoll der MV vom 12.03.2025, TOP 5')
                    ->visible(fn (Get $get): bool => $get('beschlussart') === 'keiner'),
            ])
            ->vorbelegen(fn (): array => [
                'gewaehlt_am' => now()->toDateString(),
                'beginn' => now()->toDateString(),
                'amtszeit_letzter_tag' => $this->amtszeitVorschlag(now()->toDateString()),
                'beschlussart' => 'neu',
                'gremium_id' => app(Gremien::class)->organ(Gremienart::Mitgliederversammlung),
                'verfahren' => 'sitzung',
            ])
            ->action(fn (array $data) => $this->speichern(fn () => $this->wahlSpeichern($data)));
    }

    /** @param  array<string, mixed>  $data */
    private function wahlSpeichern(array $data): void
    {
        $amtszeitBis = blank($data['amtszeit_letzter_tag'] ?? null) ? null
            : CarbonImmutable::parse($data['amtszeit_letzter_tag'])->addDay()->toDateString();

        DB::transaction(function () use ($data, $amtszeitBis): void {
            $beschlussId = match ($data['beschlussart']) {
                'neu' => $this->wahlBeschluss($data),
                'vorhanden' => (int) $data['beschluss_id'],
                default => null,
            };
            app(Besetzungen::class)->besetzen(
                (int) $data['amt_id'], (int) $data['partner_id'], $data['beginn'], $amtszeitBis,
                (bool) ($data['kommissarisch'] ?? false), $beschlussId, $data['bezug'] ?? null,
            );
        });
    }

    /** @param  array<string, mixed>  $data */
    private function wahlBeschluss(array $data): int
    {
        $amt = app(Aemter::class)->am((int) $data['amt_id'], $data['gewaehlt_am']);
        $name = Partner::zumStichtag($data['gewaehlt_am'])->find($data['partner_id'])->anzeigename ?? 'Partner';
        $amtName = $amt === null ? 'Amt' : $amt->bezeichnung;
        $bis = blank($data['amtszeit_letzter_tag'] ?? null) ? '' : ' für die Amtszeit bis '.Anzeige::datum($data['amtszeit_letzter_tag']);

        return app(Beschluesse::class)->erfassen(
            (int) $data['gremium_id'], $data['gewaehlt_am'], $data['verfahren'],
            filled($data['titel'] ?? null) ? (string) $data['titel'] : "Wahl: {$amtName}",
            "{$name} wird{$bis} in das Amt „{$amtName}“ gewählt.",
            $data['ergebnis'] ?? null,
            // Eine Wahl ist mit dem Beschluss umgesetzt; was danach zu tun ist, steht in der Checkliste
            erledigt: true,
        );
    }

    private function vorschlagen(?string $gewaehltAm, Set $set): void
    {
        if ($gewaehltAm === null) {
            return;
        }
        $set('beginn', $gewaehltAm);
        $set('amtszeit_letzter_tag', $this->amtszeitVorschlag($gewaehltAm));
    }

    /** Letzter Tag der Amtszeit: gewählt am + Amtszeit in Jahren − 1 Tag (Vereinsparameter). */
    private function amtszeitVorschlag(string $gewaehltAm): ?string
    {
        $jahre = app(Vereinsparameter::class)->wert('vorstand.amtszeit_jahre', $gewaehltAm);

        return $jahre === null ? null : CarbonImmutable::parse($gewaehltAm)->addYearsNoOverflow((int) $jahre)->subDay()->toDateString();
    }

    /** @param  array<string, mixed>  $b */
    private static function amtszeit(array $b): string
    {
        if ($b['bis_zur_neuwahl']) {
            return 'im Amt bis zur Neuwahl';
        }
        if ($b['bis'] !== null) {
            return 'bis '.Anzeige::datum(CarbonImmutable::parse($b['bis'])->subDay()->toDateString());
        }

        return $b['amtszeit_bis'] === null ? 'unbefristet'
            : 'gewählt bis '.Anzeige::datum(CarbonImmutable::parse($b['amtszeit_bis'])->subDay()->toDateString());
    }
}
