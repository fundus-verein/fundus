<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Datenschutz\Datenschutzinformation;
use App\Filament\Bereiche\Verwaltung;
use App\Filament\Concerns\MeldetRegelverstoesse;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Reitergruppe;
use App\Filament\Spaltenfilter\MitSpaltenfiltern;
use App\Filament\Spaltenfilter\Spaltenfiltern;
use App\Filament\Tabelle\Spalte;
use App\Partner\Darstellung;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Reiter „Datenschutzinformation“ (Fachkonzept 17.3, 6.5 Schritt 6): Mitglieder und Kontoinhaber, die die geltende
 * Fassung der Datenschutzhinweise noch nicht nachweislich bekommen haben. Mails mit dem Link im Fuß vermerkt Fundus
 * selbst; hier vermerkt man Briefe, Aushändigung und Altfälle, einzeln oder für alle markierten.
 */
final class Datenschutzinformationliste extends Page implements MitSpaltenfiltern
{
    use InteractsWithTable;
    use MeldetRegelverstoesse;
    use Spaltenfiltern;
    use ZeigtZaehler;

    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Datenschutzinformation';

    protected static ?string $title = 'Datenschutzinformation';

    protected static ?int $navigationSort = 12;

    /** Reiter im Menü „Datenschutz“ rechts (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Datenschutz;

    protected static ?string $slug = 'datenschutzinformation';

    public static function canAccess(): bool
    {
        return Gate::allows(Recht::DatenschutzanfrageBearbeiten->value) || Gate::allows(Recht::MitgliedAendern->value);
    }

    public function getSubheading(): string
    {
        $fassung = app(Datenschutzinformation::class)->fassungAm(now()->toDateString());

        return $fassung === null
            ? 'Der Verein hat noch keine Datenschutzhinweise hinterlegt (Post & Dokumente › Einstellungen › Vorlagen, Rechtliches).'
            : 'Wer die Datenschutzhinweise in der Fassung vom '.Darstellung::datum($fassung).' noch nicht nachweislich bekommen hat. '
                .'Jede Mail mit dem Link im Fuß zählt von selbst; Briefe und Aushändigung hier vermerken.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (array $filters): Collection => collect(app(Datenschutzinformation::class)->offen(now()->toDateString()))
                ->filter(fn (\stdClass $z): bool => match ($filters['stand']['value'] ?? null) {
                    'nie' => $z->zuletzt_fassung === null,
                    'aelter' => $z->zuletzt_fassung !== null,
                    'ohne_email' => ! $z->email,
                    default => true,
                })
                ->mapWithKeys(fn (\stdClass $z): array => [(string) $z->partner_id => [
                    ...(array) $z,
                    'zuletzt' => $z->zuletzt_am === null ? null
                        : Darstellung::datum($z->zuletzt_am).' ('.(Datenschutzinformation::WEGE[$z->zuletzt_weg] ?? $z->zuletzt_weg).', Fassung vom '.Darstellung::datum($z->zuletzt_fassung).')',
                ]]))
            ->columns([
                Spalte::text('partnernummer', 'Partner-Nr.'),
                Spalte::partner('name', 'Name'),
                Spalte::text('bezug', 'Warum betroffen'),
                Spalte::janein('email', 'E-Mail'),
                Spalte::text('zuletzt', 'Zuletzt informiert')->placeholder('nie'),
            ])
            ->filters([
                SelectFilter::make('stand')->label('Zeigen')
                    ->options(['nie' => 'nie informiert', 'aelter' => 'nur ältere Fassung', 'ohne_email' => 'ohne E-Mail-Adresse (Brief nötig)']),
            ])
            ->recordActions([
                Action::make('vermerken')->label('Vermerken …')->icon('heroicon-o-check')->link()
                    ->recht(Recht::MitgliedAendern)
                    ->modalHeading(fn (array $record): string => 'Datenschutzinformation für '.$record['name'])
                    ->schema($this->formular())
                    ->vorbelegen(fn (array $record): array => ['am' => now()->toDateString(), 'weg' => $record['email'] ? 'email' : 'brief'])
                    ->action(fn (array $data, array $record) => $this->speichern([(int) $record['partner_id']], $data)),
            ])
            ->toolbarActions([
                BulkAction::make('alleVermerken')->label('Als informiert vermerken …')->icon('heroicon-o-check')
                    ->recht(Recht::MitgliedAendern)
                    ->modalDescription('Zum Beispiel, wenn die Hinweise einem Rundbrief auf Papier beilagen oder in der Versammlung ausgeteilt wurden.')
                    ->schema($this->formular())
                    ->vorbelegen(fn (): array => ['am' => now()->toDateString(), 'weg' => 'brief'])
                    ->action(fn (array $data, Collection $records) => $this->speichern(
                        array_values($records->map(fn (array $r): int => (int) $r['partner_id'])->all()), $data)),
            ])
            ->emptyStateHeading('Alle Betroffenen sind informiert'));
    }

    /** @return list<Component|Field> */
    private function formular(): array
    {
        return [
            DatePicker::make('am')->label('Informiert am')->required()->maxDate(now()),
            Select::make('weg')->label('Weg')->options(Datenschutzinformation::WEGE)->required()->native(false),
            TextInput::make('kommentar')->label('Kommentar')->maxLength(500)->placeholder('z. B. Beilage zum Rundbrief 2/2027'),
        ];
    }

    /**
     * @param  list<int>  $partnerIds
     * @param  array<string, mixed>  $data
     */
    private function speichern(array $partnerIds, array $data): void
    {
        $neu = 0;
        if ($this->regelnBeachten(function () use ($partnerIds, $data, &$neu): void {
            $neu = app(Datenschutzinformation::class)->vermerken($partnerIds, (string) $data['am'], (string) $data['weg'], (int) auth()->id(), $data['kommentar'] ?? null);
        })) {
            Notification::make()->success()->title($neu === 1 ? '1 Person als informiert vermerkt' : $neu.' Personen als informiert vermerkt')->send();
        }
    }
}
