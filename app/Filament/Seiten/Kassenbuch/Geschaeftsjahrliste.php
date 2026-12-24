<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Kassenbuch;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Jahresabschluss;
use App\Models\Geschaeftsjahr;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Reiter „Geschäftsjahre“ im Kassenbuch (Fachkonzept 10.8): Jahre anlegen, im ersten Jahr die Eröffnungssalden
 * erfassen (Recht „Kassenbuch buchen“) und den Jahresabschluss führen (Recht „Geschäftsjahr abschließen“):
 * offen → in Prüfung → abgeschlossen. Verlangt der Verein eine Zweitfreigabe (freigabe.jahresabschluss, I63),
 * schließt erst eine zweite Person ab; sonst geht es gleich und steht in der Nachkontrolle (I64).
 *
 * Beginn und Belegnummernformat kommen aus den Vereinsparametern, die zu Jahresbeginn gelten;
 * dass sich Jahre nicht überschneiden, prüft die Datenbank, dass ein abgeschlossenes Jahr so bleibt, auch.
 */
final class Geschaeftsjahrliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = Kassenbuch::class;

    protected static ?string $navigationLabel = 'Abschluss';

    protected static ?string $title = 'Geschäftsjahre';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'geschaeftsjahre';

    /** Vorsitz gibt den Abschluss frei (I63), ohne das Kassenbuch im Einzelnen zu sehen */
    protected static array $rechte = [Recht::KassenbuchEinzelnSehen, Recht::GeschaeftsjahrAbschliessen];

    public function table(Table $table): Table
    {
        $buchen = Recht::KassenbuchBuchen;

        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => Geschaeftsjahr::liste())
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('geschaeftsjahr.zeitraum'))
            ->paginated(false)
            ->columns([
                TextColumn::make('bezeichnung')->label('Geschäftsjahr'),
                TextColumn::make('zeitraum')->label('Zeitraum')
                    ->state(fn (Geschaeftsjahr $record): string => Anzeige::datum($record->beginn).' bis '.Anzeige::datum($record->ende)),
                Spalte::status('status', 'Stand')
                    ->color(fn (string $state): string => match ($state) {
                        'offen' => 'success',
                        'in Prüfung' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('buchungen')->label('Buchungen')->alignEnd(),
                TextColumn::make('belege')->label('Belege')->alignEnd()
                    ->tooltip(fn (Geschaeftsjahr $record): ?string => $record->belegnummer_format !== null ? 'Format: '.$record->belegnummer_format : null),
                TextColumn::make('eroeffnungssalden')->label('Eröffnungssalden')->wrap()
                    ->state(fn (Geschaeftsjahr $record): string => self::salden($record))
                    ->color(fn (Geschaeftsjahr $record): ?string => $record->erstes && $record->eroeffnungssalden === null ? 'warning' : null),
            ])
            ->recordActions([
                Action::make('eroeffnungssaldo')->label('Eröffnungssaldo')->icon('heroicon-o-banknotes')->link()
                    ->visible(fn (Geschaeftsjahr $record): bool => $record->erstes && $record->status === 'offen')
                    ->recht($buchen)
                    ->modalDescription('Bestand je Geldkonto zu Beginn des ersten Geschäftsjahres in Fundus, laut Kontoauszug oder Kassenzählung. Spätere Jahre übernehmen den Endbestand des Vorjahres.')
                    ->schema([
                        Select::make('geldkonto_id')->label('Geldkonto')->required()
                            ->options(fn (Geschaeftsjahr $record): array => array_diff_key(
                                Kassenbuchformular::geldkonten(),
                                array_flip(DB::table('eroeffnungssaldo')->where('geschaeftsjahr_id', $record->id)->pluck('geldkonto_id')->map(intval(...))->all()),
                            )),
                        Kassenbuchformular::betragFeld('betrag', 'Bestand in €'),
                        TextInput::make('nachweis')->label('Nachweis')->required()->maxLength(200)
                            ->placeholder('z. B. Kontoauszug 12/2026, Blatt 4'),
                    ])
                    ->action(fn (array $data, Geschaeftsjahr $record) => $this->speichern(fn () => app(Geschaeftsjahre::class)->eroeffnungssaldo(
                        $record->id, (int) $data['geldkonto_id'], Kassenbuchformular::betragLesen($data['betrag']), $data['nachweis'],
                    ), 'Eröffnungssaldo erfasst'))->modalSubmitActionLabel('Erfassen'),
                ...$this->abschlussAktionen(),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Geschäftsjahr anlegen')->icon('heroicon-o-calendar-days')
                    ->recht($buchen)
                    ->modalDescription('Beginn und Format der Belegnummern kommen aus den Vereinsparametern, die zu Jahresbeginn gelten. Die Belegnummern beginnen bei 1.')
                    ->schema([
                        TextInput::make('jahr')->label('Beginnt im Kalenderjahr')->required()->integer()->minValue(2000)->maxValue(2100),
                    ])
                    ->vorbelegen(fn (): array => ['jahr' => self::naechstesJahr()])
                    ->action(fn (array $data) => $this->speichern(
                        fn () => app(Geschaeftsjahre::class)->anlegen((int) $data['jahr']), 'Geschäftsjahr angelegt',
                    ))->modalSubmitActionLabel('Anlegen'),
            ])
            ->emptyStateHeading('Noch kein Geschäftsjahr')
            ->emptyStateDescription('Ohne Geschäftsjahr lassen sich keine Umsätze erfassen. „Geschäftsjahr anlegen“ legt das erste an.'));
    }

    /**
     * Jahresabschluss (10.8): zur Prüfung geben, wieder öffnen, abschließen bzw. beantragen, und für einen
     * offenen Antrag Freigeben/Ablehnen (andere Person) oder Zurückziehen (wer beantragt hat).
     *
     * @return list<Action>
     */
    private function abschlussAktionen(): array
    {
        $recht = Recht::GeschaeftsjahrAbschliessen;
        $dienst = fn (): Jahresabschluss => app(Jahresabschluss::class);
        $offen = fn (Geschaeftsjahr $record): bool => $record->abschluss_antrag_id !== null;

        $zuFrueh = fn (Geschaeftsjahr $record): ?string => Jahresabschluss::zuFrueh($record->ende);

        return [
            Action::make('pruefen')->label('Zur Prüfung geben')->icon('heroicon-o-magnifying-glass')->link()
                ->visible(fn (Geschaeftsjahr $record): bool => $record->status === 'offen')
                // Vor dem letzten Tag ausgegraut statt erst nach dem Klick abgelehnt (Audit 22.12.2026, N8)
                ->recht($recht, hindernis: $zuFrueh)
                ->requiresConfirmation()
                ->modalDescription('Das Jahr geht an die Kassenprüfung. Buchen bleibt möglich, bis es abgeschlossen ist; bei Nacharbeit lässt es sich wieder öffnen.')
                ->action(fn (Geschaeftsjahr $record) => $this->speichern(fn () => $dienst()->pruefungBeginnen($record->id), 'Geschäftsjahr ist in Prüfung'))
                ->modalSubmitActionLabel('Zur Prüfung geben'),
            Action::make('wiederOeffnen')->label('Wieder öffnen …')->icon('heroicon-o-lock-open')->link()->color('gray')
                ->visible(fn (Geschaeftsjahr $record): bool => $record->status === 'in Prüfung' && ! $offen($record))
                ->recht($recht)
                ->schema([Begruendungsfeld::grund('z. B. Prüfung verlangt Nacharbeit an Belegen')])
                ->action(fn (array $data, Geschaeftsjahr $record) => $this->speichern(fn () => $dienst()->wiederOeffnen($record->id, (string) $data['grund']), 'Geschäftsjahr wieder offen'))
                ->modalSubmitActionLabel('Wieder öffnen'),
            Action::make('abschliessen')->label('Abschließen …')->icon('heroicon-o-lock-closed')->link()->color('warning')
                ->visible(fn (Geschaeftsjahr $record): bool => $record->status === 'in Prüfung' && ! $offen($record))
                ->recht($recht, hindernis: $zuFrueh)
                ->modalHeading(fn (Geschaeftsjahr $record): string => "Geschäftsjahr {$record->bezeichnung} abschließen")
                ->modalDescription(fn (Geschaeftsjahr $record): HtmlString => self::vorbedingungenText($dienst()->vorbedingungen($record->id)))
                ->schema([Begruendungsfeld::korrektur('Grundlage des Abschlusses, steht im Änderungsprotokoll', 'begruendung', 'Grundlage')
                    ->placeholder('z. B. Kassenprüfung am … ohne Beanstandung')])
                ->action(function (array $data, Geschaeftsjahr $record) use ($dienst): void {
                    $stand = null;
                    $this->speichern(function () use ($dienst, $data, $record, &$stand): void {
                        $stand = $dienst()->beantragen((int) Auth::id(), $record->id, (string) $data['begruendung']);
                    }, null);
                    if ($stand !== null) {
                        Notification::make()->success()->title($stand === Jahresabschluss::SOFORT
                            ? "Geschäftsjahr {$record->bezeichnung} abgeschlossen"
                            : 'Abschluss beantragt: Eine zweite Person mit dem Recht „Geschäftsjahr abschließen“ gibt ihn frei.')->send();
                    }
                })
                ->endgueltig()->modalSubmitActionLabel('Abschließen'),
            Action::make('abschlussFreigeben')->label('Abschluss freigeben')->icon('heroicon-o-check')->link()->color('success')
                ->visible(fn (Geschaeftsjahr $record): bool => $offen($record) && $record->abschluss_beantragt_von !== (int) Auth::id())
                ->recht($recht)
                ->requiresConfirmation()
                ->modalHeading(fn (Geschaeftsjahr $record): string => "Abschluss von {$record->bezeichnung} freigeben")
                ->modalDescription(fn (Geschaeftsjahr $record): HtmlString => new HtmlString(
                    'Beantragt von '.e((string) $record->abschluss_wer).': „'.e((string) $dienst()->offenerAntrag($record->id)?->begruendung).'“.<br>'
                    .self::vorbedingungenText($dienst()->vorbedingungen($record->id))->toHtml()))
                ->action(fn (Geschaeftsjahr $record) => $this->speichern(fn () => $dienst()->umsetzen((int) Auth::id(), (int) $record->abschluss_antrag_id), 'Geschäftsjahr abgeschlossen'))
                ->endgueltig()->modalSubmitActionLabel('Freigeben und abschließen'),
            Action::make('abschlussAblehnen')->label('Ablehnen …')->icon('heroicon-o-x-mark')->link()->color('danger')
                ->visible(fn (Geschaeftsjahr $record): bool => $offen($record) && $record->abschluss_beantragt_von !== (int) Auth::id())
                ->recht($recht)
                ->schema([Begruendungsfeld::grund('Sieht die beantragende Person in der Nachkontrolle bzw. im Änderungsprotokoll.')])
                ->action(fn (array $data, Geschaeftsjahr $record) => $this->speichern(fn () => $dienst()->ablehnen((int) Auth::id(), (int) $record->abschluss_antrag_id, (string) $data['grund']), 'Abschluss abgelehnt'))
                ->modalSubmitActionLabel('Ablehnen'),
            Action::make('abschlussZurueckziehen')->label('Antrag zurückziehen')->icon('heroicon-o-arrow-uturn-left')->link()->color('gray')
                ->visible(fn (Geschaeftsjahr $record): bool => $offen($record) && $record->abschluss_beantragt_von === (int) Auth::id())
                ->requiresConfirmation()->modalDescription('Das Geschäftsjahr bleibt offen, niemand kann diesen Antrag mehr freigeben. Ein neuer Antrag ist jederzeit möglich.')
                ->action(fn (Geschaeftsjahr $record) => $this->speichern(fn () => $dienst()->zurueckziehen((int) Auth::id(), (int) $record->abschluss_antrag_id), 'Antrag zurückgezogen')),
        ];
    }

    /** @param array{hindernisse: list<string>, hinweise: list<string>} $stand */
    private static function vorbedingungenText(array $stand): HtmlString
    {
        $teile = ['Abgeschlossen ist endgültig: Danach lässt sich im Jahr nichts mehr buchen; Fehler werden im Folgejahr korrigiert. Erfasste Buchungen werden festgeschrieben.'];
        foreach ($stand['hindernisse'] as $h) {
            $teile[] = '<strong>Hindernis:</strong> '.e($h);
        }
        foreach ($stand['hinweise'] as $h) {
            $teile[] = 'Hinweis: '.e($h);
        }

        return new HtmlString(implode('<br>', $teile));
    }

    /** Nach dem jüngsten Jahr das nächste, sonst das laufende Kalenderjahr */
    private static function naechstesJahr(): int
    {
        $letztes = DB::table('geschaeftsjahr')->max(DB::raw('extract(year from lower(zeitraum))'));

        return $letztes === null ? (int) now()->format('Y') : (int) $letztes + 1;
    }

    private static function salden(Geschaeftsjahr $jahr): string
    {
        if ($jahr->eroeffnungssalden === null) {
            return $jahr->erstes ? 'noch keine erfasst' : 'aus dem Vorjahr';
        }

        return implode(' · ', array_map(function (string $teil): string {
            [$konto, $betrag] = explode('=', $teil, 2);

            return $konto.': '.Anzeige::euro($betrag);
        }, explode(';', $jahr->eroeffnungssalden)));
    }
}
