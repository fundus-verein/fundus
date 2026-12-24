<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Auswahlfeld;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Listenseite;
use App\Filament\Wiedervorlagedialog;
use App\Protokoll\Erfassung;
use App\Vorstand\Sitzungen;
use App\Vorstand\Themen;
use App\Vorstand\Vorstandsmail;
use App\Wiedervorlagen\Bezug;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/** Sitzung mit Tagesordnung, Anwesenheit, Niederschrift und Protokoll (Fachkonzept 12.2). */
final class Sitzungsakte extends Listenseite
{
    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'sitzungen/akte';

    #[Locked]
    #[Url]
    public ?int $sitzung = null;

    public static function canAccess(): bool
    {
        return Vorstandsmail::darf();
    }

    public function mount(): void
    {
        abort_if($this->sitzung === null || app(Sitzungen::class)->lesen($this->sitzung) === null, 404);
    }

    public function getTitle(): string
    {
        $s = $this->kopf();

        return $s->gremium.' am '.date('d.m.Y, H:i', (int) strtotime((string) $s->beginn)).' Uhr';
    }

    public function getSubheading(): string
    {
        $s = $this->kopf();
        $da = array_map(fn (array $t): string => $t['name'].($t['status'] === 'anwesend' ? '' : ' ('.Sitzungen::ANWESENHEIT[$t['status']].')'), array_filter(app(Sitzungen::class)->teilnehmer((int) $this->sitzung), fn (array $t): bool => $t['status'] !== null));

        return $s->ort.($s->abgesagt_grund !== null ? ' · abgesagt: '.$s->abgesagt_grund : '').($da === [] ? '' : ' · '.implode(', ', $da)).($s->abgeschlossen_am !== null ? ' · Protokoll abgeschlossen '.Erfassung::vermerk('', $s->abgeschlossen_von ?? null, $s->abgeschlossen_am).': '.$s->protokoll : '');
    }

    public function table(Table $table): Table
    {
        $dienst = fn (): Sitzungen => app(Sitzungen::class);
        $offen = fn (): bool => $this->offen();

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect($dienst()->punkte((int) $this->sitzung))->mapWithKeys(fn (\stdClass $p): array => [(string) $p->id => (array) $p]))
            ->paginated(false)
            ->columns([
                TextColumn::make('nummer')->label('TOP'),
                TextColumn::make('titel')->label('Punkt')->weight('medium')->wrap()->description(fn (array $record): ?string => implode(' · ', array_filter([$record['thema'] === null ? null : 'Thema: '.$record['thema'], $record['antrag'] === null ? null : 'Antrag '.$record['antrag']])) ?: null),
                TextColumn::make('niederschrift')->label('Niederschrift')->wrap()->placeholder('–'),
                TextColumn::make('beschluss')->label('Beschluss')->wrap()->placeholder('–')->description(fn (array $record): ?string => $record['wortlaut'] === null ? null : $record['wortlaut'].' ('.$record['ergebnis'].')'),
            ])
            ->recordActions([
                Action::make('niederschrift')->label('Niederschrift')->modalSubmitActionLabel('Speichern')->icon('heroicon-o-pencil')->iconButton()->recht(Recht::GremienPflegen)->visible($offen)
                    ->schema([Textarea::make('text')->label('Niederschrift')->rows(6)->maxLength(10000)])->vorbelegen(fn (array $record): array => ['text' => $record['niederschrift']])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->niederschrift((int) $record['id'], (string) ($data['text'] ?? '')))),
                Action::make('beschluss')->label('Beschluss erfassen')->icon('heroicon-o-scale')->iconButton()->recht(Recht::GremienPflegen)->visible(fn (array $record): bool => $this->offen() && $record['beschluss_id'] === null)
                    ->schema([Textarea::make('wortlaut')->label('Wortlaut')->required()->rows(4), TextInput::make('ergebnis')->label('Ergebnis')->required()->maxLength(200)->placeholder('z. B. 5 Ja, 1 Enthaltung')])
                    ->modalDescription('Der Beschluss steht danach mit Nummer in der Entscheidungsdatenbank und ist unveränderlich.')->endgueltig()->modalSubmitActionLabel('Beschluss anlegen')
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->beschluss((int) $record['id'], (string) $data['wortlaut'], (string) $data['ergebnis']))),
                Action::make('entfernen')->label('Entfernen')->icon('heroicon-o-trash')->iconButton()->color('danger')->recht(Recht::GremienPflegen)->requiresConfirmation()->modalDescription('Der Punkt verschwindet von der Tagesordnung, die folgenden rücken auf. Das Thema oder der Antrag dazu bleibt bestehen.')->visible(fn (array $record): bool => $this->offen() && $record['beschluss_id'] === null && $record['niederschrift'] === null)
                    ->action(fn (array $record) => $this->speichern(fn () => $dienst()->punktEntfernen((int) $record['id']))),
            ])
            ->headerActions([
                Action::make('punkt')->label('Punkt hinzufügen')->icon('heroicon-o-plus')->visible($offen)->disabled(fn (): bool => ! Vorstandsmail::darf())
                    ->schema([
                        TextInput::make('titel')->label('Punkt')->maxLength(200)->requiredWithoutAll(['thema', 'antrag'])->erlaeuterung('Leer: Titel des Themas oder die Nummer des Antrags.'),
                        Select::make('thema')->label('Aus Thema')->searchable()->options(fn (): array => app(Themen::class)->auswahl()),
                        Select::make('antrag')->label('Aus Antrag')->searchable()->options(fn (): array => DB::table('antrag')->orderByDesc('id')->limit(100)->pluck('nummer', 'id')->all()),
                    ])
                    ->action(function (array $data) use ($dienst): void {
                        $thema = filled($data['thema'] ?? null) ? (int) $data['thema'] : null;
                        $antrag = filled($data['antrag'] ?? null) ? (int) $data['antrag'] : null;
                        $titel = filled($data['titel'] ?? null) ? (string) $data['titel'] : ($thema !== null ? (string) DB::table('thema')->where('id', $thema)->value('titel') : 'Antrag '.DB::table('antrag')->where('id', $antrag)->value('nummer'));
                        $this->speichern(fn () => $dienst()->punkt((int) $this->sitzung, $titel, $thema, $antrag));
                    }),
                Action::make('anwesenheit')->label('Anwesenheit')->modalSubmitActionLabel('Speichern')->icon('heroicon-o-users')->color('gray')->recht(Recht::GremienPflegen)->visible($offen)
                    ->schema(fn (): array => [
                        ...array_map(fn (array $t): Select => Select::make('p'.$t['partner_id'])->label($t['name'])->options(Sitzungen::ANWESENHEIT), $dienst()->teilnehmer((int) $this->sitzung)),
                        Auswahlfeld::partner('gast', 'Gast hinzufügen'),
                    ])
                    ->vorbelegen(fn (): array => collect($dienst()->teilnehmer((int) $this->sitzung))->mapWithKeys(fn (array $t): array => ['p'.$t['partner_id'] => $t['status'] ?? 'anwesend'])->all())
                    ->action(function (array $data) use ($dienst): void {
                        $status = [];
                        foreach ($data as $feld => $wert) {
                            if (str_starts_with((string) $feld, 'p') && filled($wert)) {
                                $status[(int) substr((string) $feld, 1)] = (string) $wert;
                            }
                        }
                        if (filled($data['gast'] ?? null)) {
                            $status[(int) $data['gast']] = 'gast';
                        }
                        $this->speichern(fn () => $dienst()->anwesenheit((int) $this->sitzung, $status));
                    }),
                Wiedervorlagedialog::aktion(Bezug::Sitzung, fn (): ?int => $this->sitzung, fn (callable $schritt, string $erfolg): bool => $this->speichern($schritt, $erfolg))->label('Aufgabe')->visible($offen),
                Action::make('abschliessen')->label('Protokoll abschließen')->icon('heroicon-o-lock-closed')->color('success')->recht(Recht::GremienPflegen)->visible(fn (): bool => $this->offen() && $this->kopf()->beginn <= now()->toDateTimeString())
                    ->schema([Textarea::make('protokoll')->label('Leitung, Protokollführung, Beginn und Ende, Sonstiges')->required()->rows(4)])
                    ->endgueltig()->modalDescription('Danach ändern sich Tagesordnung, Niederschriften und Anwesenheit nicht mehr.')
                    ->action(fn (array $data) => $this->speichern(fn () => $dienst()->abschliessen((int) $this->sitzung, (string) $data['protokoll']))),
                Action::make('aendern')->label('Termin ändern')->icon('heroicon-o-calendar')->color('gray')->recht(Recht::GremienPflegen)->visible($offen)
                    ->schema([DateTimePicker::make('beginn')->label('Beginn')->required()->seconds(false), TextInput::make('ort')->label('Ort')->required()])
                    ->vorbelegen(fn (): array => ['beginn' => $this->kopf()->beginn, 'ort' => $this->kopf()->ort])
                    ->action(fn (array $data) => $this->speichern(fn () => $dienst()->aendern((int) $this->sitzung, (string) $data['beginn'], (string) $data['ort']))),
                Action::make('absagen')->label('Absagen …')->icon('heroicon-o-x-mark')->color('danger')->recht(Recht::GremienPflegen)->visible($offen)
                    ->schema([Begruendungsfeld::grund()])
                    ->action(fn (array $data) => $this->speichern(fn () => $dienst()->absagen((int) $this->sitzung, (string) $data['grund']))),
            ])
            ->emptyStateHeading('Noch keine Tagesordnung'));
    }

    private function kopf(): \stdClass
    {
        return app(Sitzungen::class)->lesen((int) $this->sitzung) ?? abort(404);
    }

    private function offen(): bool
    {
        $s = $this->kopf();

        return $s->abgeschlossen_am === null && $s->abgesagt_grund === null;
    }
}
