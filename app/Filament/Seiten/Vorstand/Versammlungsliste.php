<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Rechtehinweis;
use App\Filament\Tabelle\Spalte;
use App\Protokoll\Erfassung;
use App\Support\Anzeige;
use App\Vorstand\Versammlungen;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Reiter „Versammlungen“: Mitgliederversammlungen planen, Tagesordnung festlegen und die Einladung festhalten
 * (Fachkonzept 14.1). Die Einladung selbst ist eine Aussendung (Post & Dokumente › Postausgang › Aussendungen) mit dem Zweck
 * „Einladung zur Mitgliederversammlung“; hier verknüpft Fundus sie mit der Versammlung und prüft die Frist.
 * Die Teilnehmerliste steht in der Versammlungsakte.
 */
final class Versammlungsliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static ?string $navigationLabel = 'Versammlungen';

    protected static ?string $title = 'Mitgliederversammlungen';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'versammlungen';

    protected static array $rechte = [Recht::BeschluesseSehen, Recht::GremienPflegen];

    public function table(Table $table): Table
    {
        $geplant = fn (array $record): bool => $record['status'] === 'geplant';
        $recht = Rechtehinweis::fehlt(Recht::GremienPflegen);
        $hinweis = Rechtehinweis::hinweis(Recht::GremienPflegen);

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(DB::select(
                "select v.id, v.art, v.datum::text as datum, to_char(v.beginn, 'HH24:MI') as beginn, v.ort, v.form, v.zugangsweg,
                        v.stichtag_stimmrecht::text as stichtag, v.status, v.eingeladen_am::text as eingeladen_am,
                        v.eingeladen_von, v.durchgefuehrt_am,
                        (select count(*) from versammlung_top t where t.versammlung_id = v.id) as tops,
                        (select count(*) from versammlung_teilnahme p where p.versammlung_id = v.id and p.stimmberechtigt) as stimmberechtigt
                   from versammlung v order by v.datum desc, v.id desc"))
                ->mapWithKeys(fn (\stdClass $v): array => [(string) $v->id => (array) $v]))
            ->columns([
                // Zweizeilig, damit die Liste mit den Knöpfen auf 1280 px passt (24.11.2026)
                ...Spalte::zweizeilig(
                    Spalte::kurz('datum', 'Termin')->formatStateUsing(fn (string $state, array $record): string => Anzeige::datum($state).', '.$record['beginn'].' Uhr'),
                    Spalte::kurz('art', 'Art')->formatStateUsing(fn (string $state): string => Versammlungen::ARTEN[$state] ?? $state),
                ),
                ...Spalte::zweizeilig(
                    Spalte::kurz('ort', 'Ort'),
                    Spalte::kurz('form', 'Form')->formatStateUsing(fn (string $state): string => Versammlungen::FORMEN[$state] ?? $state),
                ),
                Spalte::status('status', 'Stand', Versammlungen::STATUS)
                    ->color(fn (string $state): string => match ($state) {
                        'geplant' => 'gray', 'eingeladen' => 'info', default => 'success'
                    })
                    // Wer eingeladen hat und wann die Versammlung als durchgeführt galt (Abgleich „Daten ohne Anzeige“)
                    ->erlaeuterung(fn (array $record): string => implode("\n", array_filter([
                        $record['eingeladen_am'] === null ? null : Erfassung::vermerk('Eingeladen', $record['eingeladen_von'], $record['eingeladen_am'], uhrzeit: true),
                        $record['durchgefuehrt_am'] === null ? null : Erfassung::vermerk('Als durchgeführt festgehalten', null, $record['durchgefuehrt_am'], uhrzeit: true),
                    ]))),
                ...Spalte::zweizeilig(
                    Spalte::kurz('tops', 'TOPs')->alignEnd(),
                    Spalte::kurz('stimmberechtigt', 'Stimmberechtigte')->placeholder('–')
                        ->formatStateUsing(fn (mixed $state): string => (int) $state === 0 ? '–' : (string) $state),
                ),
            ])
            ->recordActions([
                Action::make('akte')->label('Öffnen')->icon('heroicon-o-eye')->link()
                    ->url(fn (array $record): string => Versammlungsakte::getUrl(['versammlung' => $record['id']])),
                Action::make('bearbeiten')->label('Bearbeiten')->modalSubmitActionLabel('Speichern')->icon('heroicon-o-pencil-square')->link()
                    ->visible($geplant)->disabled($recht)->tooltip($hinweis)->modalWidth(Dialogbreite::SCHMAL)
                    ->schema(self::felder())->vorbelegen(fn (array $record): array => [
                        'art' => $record['art'], 'datum' => $record['datum'], 'beginn' => $record['beginn'], 'ort' => $record['ort'],
                        'form' => $record['form'], 'zugangsweg' => $record['zugangsweg'], 'stichtag' => $record['stichtag'],
                    ])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Versammlungen::class)->aendern(
                        (int) $record['id'], $data['art'], $data['datum'], $data['beginn'], $data['ort'], $data['form'], $data['zugangsweg'] ?? null, $data['stichtag'],
                    ))),
                Action::make('tagesordnung')->label('Tagesordnung')->modalSubmitActionLabel('Speichern')->icon('heroicon-o-list-bullet')->link()
                    ->visible($geplant)->disabled($recht)->tooltip($hinweis)->modalWidth(Dialogbreite::NORMAL)
                    ->modalDescription('Die Reihenfolge ist die Nummer. Nach der Einladung lässt sich die Tagesordnung nicht mehr ändern.')
                    ->schema([
                        Repeater::make('punkte')->label('Tagesordnungspunkte')->reorderable()->addActionLabel('Punkt hinzufügen')->minItems(0)->defaultItems(0)
                            ->schema([
                                TextInput::make('titel')->label('Titel')->required()->maxLength(200),
                                Textarea::make('beschreibung')->label('Erläuterung (optional)')->rows(2),
                            ]),
                    ])
                    ->vorbelegen(fn (array $record): array => ['punkte' => array_map(fn (\stdClass $t): array => ['titel' => $t->titel, 'beschreibung' => $t->beschreibung],
                        app(Versammlungen::class)->tagesordnung((int) $record['id']))])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Versammlungen::class)->tagesordnungSetzen((int) $record['id'], array_values($data['punkte'] ?? [])))),
                Action::make('einladen')->label('Einladung festhalten')->icon('heroicon-o-envelope')->link()->color('success')
                    ->visible($geplant)->disabled($recht)->tooltip($hinweis)->modalWidth(Dialogbreite::SCHMAL)->modalSubmitActionLabel('Einladung festhalten')
                    ->modalDescription('Zuerst die Einladung unter Post & Dokumente › Postausgang › Aussendungen vorbereiten und freigeben (Zweck „Einladung zur Mitgliederversammlung“). Hier verknüpfst du sie mit der Versammlung; danach ändert sich der Inhalt der Einladung nicht mehr.')
                    ->schema(fn (array $record): array => [
                        Select::make('aussendung_id')->label('Aussendung')->required()->live()->options(fn (): array => app(Versammlungen::class)->einladungsaussendungen()),
                        Text::make(fn (Get $get): HtmlString => self::pruefbericht((int) $record['id'], $get('aussendung_id') === null ? null : (int) $get('aussendung_id'))),
                    ])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Versammlungen::class)->einladen((int) $record['id'], (int) $data['aussendung_id']))),
                Action::make('loeschen')->label('Löschen')->icon('heroicon-o-trash')->link()->color('danger')
                    ->visible($geplant)->disabled($recht)->tooltip($hinweis)->requiresConfirmation()
                    ->modalDescription('Die geplante Versammlung samt Tagesordnung wird gelöscht. Nach der Einladung geht das nicht mehr.')
                    ->action(fn (array $record) => $this->speichern(fn () => app(Versammlungen::class)->loeschen((int) $record['id']))),
            ])
            ->headerActions([
                Action::make('neu')->label('Neue Versammlung')->icon('heroicon-o-plus')
                    ->disabled($recht)->tooltip($hinweis)->modalWidth(Dialogbreite::SCHMAL)->modalSubmitActionLabel('Anlegen')
                    ->schema(self::felder())
                    ->vorbelegen(['art' => 'ordentlich', 'form' => 'praesenz', 'beginn' => '19:00'])
                    ->action(fn (array $data) => $this->speichern(fn () => app(Versammlungen::class)->anlegen(
                        $data['art'], $data['datum'], $data['beginn'], $data['ort'], $data['form'], $data['zugangsweg'] ?? null, $data['stichtag'],
                    ))),
            ])
            ->emptyStateHeading('Keine Versammlung geplant')
            ->emptyStateDescription('Eine Versammlung anlegen, Tagesordnung festlegen, Einladung freigeben und festhalten, dann die Teilnehmerliste führen.'));
    }

    /** @return list<Component|Field> */
    private static function felder(): array
    {
        return [
            Select::make('art')->label('Art')->options(Versammlungen::ARTEN)->required()->native(false),
            DatePicker::make('datum')->label('Datum')->required()->minDate(now()->toDateString()),
            TimePicker::make('beginn')->label('Beginn')->required()->seconds(false),
            TextInput::make('ort')->label('Ort')->required()->maxLength(200)->placeholder('z. B. Aula der Grundschule'),
            Select::make('form')->label('Form')->options(Versammlungen::FORMEN)->required()->native(false)->live()
                ->erlaeuterung('Hybrid: Wer online teilnimmt, muss sein Stimmrecht ausüben können (§ 32 Abs. 2 BGB). Rein virtuell nur, wenn die Satzung es erlaubt (Vereinsparameter).'),
            TextInput::make('zugangsweg')->label('Zugangsweg online')->maxLength(300)
                ->visible(fn (Get $get): bool => in_array($get('form'), ['hybrid', 'virtuell'], true))
                ->required(fn (Get $get): bool => in_array($get('form'), ['hybrid', 'virtuell'], true))
                ->placeholder('Link zum Abstimmungs- oder Konferenzwerkzeug')
                ->erlaeuterung('Gehört bei hybrider oder virtueller Teilnahme in die Einladung.'),
            DatePicker::make('stichtag')->label('Stichtag Stimmrecht')->required()
                ->erlaeuterung('Wer an diesem Tag stimmberechtigtes Mitglied ist, steht auf der Teilnehmerliste. Er darf nicht nach dem Termin liegen.'),
        ];
    }

    private static function pruefbericht(int $versammlungId, ?int $aussendungId): HtmlString
    {
        $e = app(Versammlungen::class)->pruefen($versammlungId, $aussendungId);
        $zeilen = [];
        foreach ($e['fehler'] as $f) {
            $zeilen[] = '<li class="text-danger-600">✗ '.e($f).'</li>';
        }
        foreach ($e['hinweise'] as $h) {
            $zeilen[] = '<li class="text-warning-600">! '.e($h).'</li>';
        }
        if ($e['fehler'] === [] && $aussendungId !== null) {
            array_unshift($zeilen, '<li class="text-success-600">✓ Tagesordnung, Zugangsweg und Frist sind in Ordnung.</li>');
        }
        $frist = $e['spaetestens_am'] === null ? '' : '<p class="text-sm">Die Einladung muss spätestens am <strong>'.Anzeige::datum($e['spaetestens_am']).'</strong> verschickt sein (nach den Vereinsparametern).</p>';

        return new HtmlString($frist.'<ul class="text-sm space-y-1">'.implode('', $zeilen).'</ul>');
    }
}
