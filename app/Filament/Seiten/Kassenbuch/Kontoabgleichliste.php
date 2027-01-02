<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Kassenbuch;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Filament\Zwischenablage;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Kontoabgleiche;
use App\Kassenbuch\Kontoumsaetze;
use App\Models\Kontoabgleich;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Reiter „Kontoabgleich“ im Bereich Beiträge & Lastschrift (Fachkonzept 10.7, I51): Saldo laut Bank bzw.
 * Kassenzählung gegen den Bestand in Fundus. Bei der Barkasse ist das der Kassenbericht mit
 * Zählung nach Stückelung. Eine Differenz braucht eine Erklärung und wird als eigene Buchung
 * korrigiert, nie hier ausgeglichen. Abgleiche sind Ereignisse: kein Ändern, kein Löschen.
 */
final class Kontoabgleichliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = Kassenbuch::class;

    protected static ?string $navigationLabel = 'Kontoabgleich';

    protected static ?string $title = 'Kontoabgleich';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'kontoabgleich';

    protected static array $rechte = [Recht::KassenbuchEinzelnSehen];

    /** I51 über der Tabelle: an welchen Tagen mit Barbewegung der Kassenbericht fehlt */
    public function getSubheading(): ?Htmlable
    {
        $abgleiche = app(Kontoabgleiche::class);
        $hinweise = [];
        $fehlen = $abgleiche->fehlendeKassenberichte();
        if ($fehlen !== []) {
            $tage = array_map(fn (\stdClass $f): string => e($f->geldkonto).' '.Anzeige::datum($f->tag), array_slice($fehlen, 0, 8));
            $hinweise[] = 'Kassenbericht fehlt: '.implode(', ', $tage).(count($fehlen) > 8 ? ' und '.(count($fehlen) - 8).' weitere' : '');
        }
        foreach ($abgleiche->faelligeZaehlungen() as $k) {
            $hinweise[] = 'Kassenzählung fällig: '.e($k->geldkonto).($k->letzte === null ? ' (noch nie gezählt)' : ' (zuletzt '.Anzeige::datum($k->letzte).')');
        }

        return $hinweise === [] ? null : new HtmlString('<span style="color: var(--warning-600);">'.implode('<br>', $hinweise).'</span>');
    }

    public function table(Table $table): Table
    {
        $buchen = Recht::KassenbuchBuchen;

        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => Kontoabgleich::liste())
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('stichtag')->orderByDesc('id'))
            ->columns([
                Spalte::datum('stichtag', 'Stichtag'),
                TextColumn::make('geldkonto')->label('Konto'),
                Spalte::geld('saldo_ist', 'laut Bank/Zählung')
                    ->tooltip(fn (Kontoabgleich $record): ?string => self::zaehlungText($record->zaehlung)),
                Spalte::geld('saldo_system', 'laut Fundus'),
                Spalte::geld('differenz', 'Differenz')
                    ->color(fn (string $state): string => Betrag::cent($state) === 0 ? 'success' : 'danger'),
                TextColumn::make('art')->label('Art')
                    ->state(fn (Kontoabgleich $record): string => $record->zaehlung === null ? 'Abgleich' : 'Kassenbericht'),
                TextColumn::make('kommentar')->label('Erklärung')->placeholder('–')->limit(50)
                    ->tooltip(fn (Kontoabgleich $record): ?string => $record->kommentar),
                TextColumn::make('durchgefuehrt')->label('durchgeführt von'),
                TextColumn::make('belegnummer')->label('Beleg')->placeholder('–')
                    ->color(fn (Kontoabgleich $record): ?string => $record->zaehlung !== null && $record->beleg_id === null ? 'warning' : null)
                    ->state(fn (Kontoabgleich $record): ?string => $record->belegnummer ?? ($record->zaehlung !== null ? 'fehlt' : null)),
            ])
            ->recordActions([
                Action::make('zaehlprotokoll')->label('Zählprotokoll')->icon('heroicon-o-printer')->link()
                    ->visible(fn (Kontoabgleich $record): bool => $record->zaehlung !== null)
                    ->url(fn (Kontoabgleich $record): string => route('filament.verwaltung.kassenbericht.zaehlprotokoll', ['abgleich' => $record->id]))
                    ->openUrlInNewTab(),
                Action::make('nachreichen')->label('Scan nachreichen')->icon('heroicon-o-arrow-up-tray')->link()
                    ->visible(fn (Kontoabgleich $record): bool => $record->zaehlung !== null && $record->beleg_id === null)
                    ->recht($buchen)
                    ->modalDescription('Das ausgedruckte und von zwei Personen unterschriebene Zählprotokoll als Scan. Fundus legt es als Beleg '
                        .'„Kassenzählprotokoll“ mit Belegnummer an; das geht einmal je Kassenbericht.')
                    ->schema([
                        Zwischenablage::feld()->label('Unterschriebenes Zählprotokoll')->required(),
                        TextInput::make('ablageort')->label('Papier abgelegt in (optional)')->maxLength(200)->placeholder('z. B. Kassenordner 2027'),
                    ])
                    ->action(fn (array $data, Kontoabgleich $record) => Zwischenablage::mitDatei($data, fn (string $pfad, string $name) => $this->nachreichen($record->id, $pfad, $name, $data['ablageort'] ?? null)))
                    ->modalSubmitActionLabel('Nachreichen'),
            ])
            ->filters([
                SelectFilter::make('geldkonto_id')->label('Konto')->options(fn (): array => Kassenbuchformular::geldkonten()),
            ])
            ->headerActions([
                Action::make('erfassen')->label('Abgleich erfassen')->icon('heroicon-o-scale')
                    ->recht($buchen)
                    ->modalWidth(Dialogbreite::NORMAL)->modalSubmitActionLabel('Erfassen')
                    ->modalDescription('Saldo laut Kontoauszug bzw. Kassenzählung am Ende des Stichtags. Den Bestand in Fundus rechnet die Datenbank aus. '
                        .'Eine Differenz wird nie hier ausgeglichen: Sie braucht eine Erklärung, die Korrektur ist eine eigene Buchung.')
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('geldkonto_id')->label('Konto')->required()->live()
                                ->options(fn (): array => Kassenbuchformular::geldkonten()),
                            DatePicker::make('stichtag')->label('Stichtag')->required()->live()->maxDate(now()),
                        ]),
                        Grid::make(5)->statePath('zaehlung')
                            ->visible(fn (Get $get): bool => self::istBarkasse($get('geldkonto_id')))
                            ->schema(array_map(
                                fn (int $stueck): TextInput => TextInput::make('s'.$stueck)->label(self::stueckLabel($stueck))
                                    ->integer()->minValue(0)->placeholder('0')->live(onBlur: true),
                                Kontoabgleiche::STUECKELUNG,
                            )),
                        Kassenbuchformular::betragFeld('saldo_ist', 'Saldo laut Kontoauszug')->live(onBlur: true)
                            ->placeholder('z. B. 1.234,56')
                            ->visible(fn (Get $get): bool => filled($get('geldkonto_id')) && ! self::istBarkasse($get('geldkonto_id'))),
                        Html::make(fn (Get $get): string => $this->vergleich($get))->columnSpanFull(),
                        Begruendungsfeld::kommentar(label: 'Erklärung')->rows(2)
                            ->required(fn (Get $get): bool => ($this->differenz($get) ?? 0) !== 0)
                            ->erlaeuterung('Pflicht bei einer Differenz, z. B. „Wechselgeld vom Fest nicht erfasst, Korrekturbuchung folgt“.'),
                    ])
                    ->vorbelegen(fn (): array => ['stichtag' => now()->toDateString()])
                    ->action(fn (array $data) => $this->erfassen($data)),
            ])
            ->emptyStateHeading('Noch kein Abgleich')
            ->emptyStateDescription('Je Geldkonto regelmäßig den Saldo laut Bank mit Fundus vergleichen; bei der Barkasse an jedem Tag mit Barbewegung zählen (Kassenbericht).'));
    }

    /** @param  array<string, mixed>  $data */
    private function erfassen(array $data): void
    {
        $konto = (int) $data['geldkonto_id'];
        $zaehlung = self::istBarkasse($konto) ? self::zaehlung($data['zaehlung'] ?? []) : null;

        if ($this->regelnBeachten(fn () => app(Kontoabgleiche::class)->erfassen(
            $konto, (string) $data['stichtag'],
            $zaehlung === null ? Kassenbuchformular::betragLesen($data['saldo_ist'] ?? null) : Kontoabgleiche::summe($zaehlung),
            $zaehlung, $data['kommentar'] ?? null,
        ))) {
            Notification::make()->success()->title($zaehlung === null ? 'Abgleich erfasst' : 'Kassenbericht erfasst')->send();
        }
    }

    private function nachreichen(int $abgleich, string $pfad, string $name, ?string $ablageort): void
    {
        $ablageort = $ablageort === null || trim($ablageort) === '' ? null : trim($ablageort);
        $this->speichern(fn () => app(Kontoabgleiche::class)->zaehlprotokollNachreichen($abgleich, $pfad, $name, $ablageort), 'Zählprotokoll als Beleg abgelegt');
    }

    /** Bestand laut Fundus, Ist und Differenz, während die Kasse tippt oder zählt */
    private function vergleich(Get $get): string
    {
        $konto = $get('geldkonto_id');
        $tag = Kassenbuchformular::datum($get('stichtag'));
        if (blank($konto) || $tag === null) {
            return '';
        }
        $system = app(Kontoumsaetze::class)->bestand((int) $konto, $tag);

        return self::vergleichszeile($system, $this->ist($get), self::istBarkasse($konto) ? 'gezählt' : 'laut Bank');
    }

    /** „laut Fundus … laut Bank … Differenz …“; auch beim Erfassen eines PDF-Kontoauszugs (Auszugsfelder) */
    public static function vergleichszeile(string $system, ?string $ist, string $wortIst, string $wortSystem = 'laut Fundus'): string
    {
        $differenz = $ist === null ? null : Betrag::cent($ist) - Betrag::cent($system);
        $farbe = $differenz === null ? 'var(--gray-500)' : ($differenz === 0 ? 'var(--success-600)' : 'var(--danger-600)');

        return '<div style="display: flex; flex-wrap: wrap; gap: .25rem 2rem; font-size: 0.875rem; white-space: nowrap;">'
            .'<span>'.e($wortSystem).': <strong>'.e(Anzeige::euro($system)).'</strong></span>'
            .'<span>'.e($wortIst).': <strong>'.e(Anzeige::euro($ist)).'</strong></span>'
            .'<span style="color: '.$farbe.';">Differenz: <strong>'.($differenz === null ? '–' : e(Anzeige::euro(Betrag::euro($differenz)))).'</strong></span>'
            .'</div>';
    }

    /** Ist-Saldo in Euro aus Zählung oder Eingabe, null solange nichts Lesbares da ist */
    private function ist(Get $get): ?string
    {
        if (self::istBarkasse($get('geldkonto_id'))) {
            return Kontoabgleiche::summe(self::zaehlung((array) ($get('zaehlung') ?? [])));
        }
        try {
            return Kassenbuchformular::betragLesen($get('saldo_ist'));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /** Differenz in Cent (Ist minus Fundus) oder null */
    private function differenz(Get $get): ?int
    {
        $tag = Kassenbuchformular::datum($get('stichtag'));
        $ist = $this->ist($get);
        if (blank($get('geldkonto_id')) || $tag === null || $ist === null) {
            return null;
        }

        return Betrag::cent($ist) - Betrag::cent(app(Kontoumsaetze::class)->bestand((int) $get('geldkonto_id'), $tag));
    }

    private static function istBarkasse(mixed $konto): bool
    {
        return filled($konto) && DB::table('geldkonto')->where('id', (int) $konto)->value('kontoart') === 'Barkasse';
    }

    /**
     * Formularfelder „s50000“ … → Stückelung in Cent => Anzahl, ohne leere
     *
     * @param  array<string, mixed>  $felder
     * @return array<int, int>
     */
    private static function zaehlung(array $felder): array
    {
        $zaehlung = [];
        foreach (Kontoabgleiche::STUECKELUNG as $stueck) {
            $anzahl = (int) ($felder['s'.$stueck] ?? 0);
            if ($anzahl !== 0) {
                $zaehlung[$stueck] = $anzahl;
            }
        }

        return $zaehlung;
    }

    public static function stueckLabel(int $cent): string
    {
        return $cent >= 100 ? ($cent / 100).' €' : $cent.' ct';
    }

    /** @param  array<int, int>|null  $zaehlung */
    private static function zaehlungText(?array $zaehlung): ?string
    {
        if ($zaehlung === null) {
            return null;
        }
        krsort($zaehlung, SORT_NUMERIC);

        return implode(' · ', array_map(fn (int|string $stueck, int $anzahl): string => $anzahl.' × '.self::stueckLabel((int) $stueck), array_keys($zaehlung), $zaehlung));
    }
}
