<?php

declare(strict_types=1);

namespace App\Filament\Seiten\PostUndDokumente;

use App\Filament\Anhangfelder;
use App\Filament\Bereiche\PostUndDokumente;
use App\Filament\Concerns\ZeigtDokument;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Portal\Portaldateien;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/** Reiter „Portal-Dateien“: PDF-Dateien zum Herunterladen im Mitgliederportal (Fachkonzept 15.2; 25.11.2026). */
final class Portaldateiliste extends Listenseite
{
    use ZeigtDokument;

    protected static ?string $cluster = PostUndDokumente::class;

    protected static ?string $navigationLabel = 'Portal-Dateien';

    protected static ?string $title = 'Portal-Dateien';

    protected static ?int $navigationSort = 8;

    /** Pflegt Dateien fürs Portal, also eine Einstellung: ins Zahnrad (18.12.2026) */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'portal-dateien';

    protected static array $rechte = [Recht::Rundmail];

    public function getSubheading(): ?string
    {
        return app(Vereinsparameter::class)->wert('portal.aktiv', now()->toDateString()) === true ? null : 'Das Mitgliederportal ist noch nicht eingeschaltet. Die Dateien erscheinen dort, sobald es offen ist.';
    }

    public function table(Table $table): Table
    {
        $dienst = fn (): Portaldateien => app(Portaldateien::class);

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect($dienst()->liste(now()->toDateString()))->mapWithKeys(fn (\stdClass $d): array => [(string) $d->id => (array) $d]))
            ->columns([
                Spalte::text('titel', 'Titel'),
                Spalte::text('beschreibung', 'Beschreibung'),
                TextColumn::make('nur_mitglieder')->label('Für')->formatStateUsing(fn (bool $state): string => $state ? 'Mitglieder' : 'alle mit Portalzugang'),
                Spalte::datum('ab', 'Sichtbar ab'),
                Spalte::datum('bis', 'bis'),
                Spalte::status('stand', 'Stand')->color(fn (string $state): string => match ($state) {
                    'sichtbar' => 'success', 'geplant' => 'warning', default => 'gray'
                }),
            ])
            ->recordActions([
                // Im Fundus-Betrachter statt roh im neuen Tab (4.12.2026, B1)
                Action::make('ansehen')->label('Ansehen')->icon('heroicon-o-eye')->link()
                    ->action(fn (array $record) => $this->dokumentZeigen((int) $record['dokument_id'], false)),
                Action::make('aendern')->label('Ändern …')->icon('heroicon-o-pencil')->link()->recht(Recht::Rundmail)
                    ->schema(self::felder())
                    ->vorbelegen(fn (array $record): array => ['titel' => $record['titel'], 'beschreibung' => $record['beschreibung'], 'nur_mitglieder' => $record['nur_mitglieder'], 'ab' => $record['ab'], 'bis' => $record['bis']])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->aendern((int) $record['id'], ...self::werte($data)))),
                Action::make('zurueckziehen')->label('Zurückziehen')->icon('heroicon-o-eye-slash')->link()->color('danger')->recht(Recht::Rundmail)
                    ->visible(fn (array $record): bool => $record['stand'] !== 'beendet')
                    ->requiresConfirmation()->modalDescription('Die Datei verschwindet sofort aus dem Portal. Das Dokument bleibt in der Ablage.')
                    ->action(fn (array $record) => $this->speichern(fn () => $dienst()->zurueckziehen((int) $record['id']))),
            ])
            ->headerActions([
                Action::make('veroeffentlichen')->label('Datei veröffentlichen')->icon('heroicon-o-plus')->recht(Recht::Rundmail)
                    ->modalDescription('Ein PDF aus der Ablage wählen oder ein neues hochladen. Es steht dann allen Angemeldeten im Portal zum Herunterladen bereit.')
                    ->schema([Anhangfelder::felder(nurPdf: true), ...self::felder()])
                    ->vorbelegen(['ab' => now()->toDateString(), 'nur_mitglieder' => true])
                    ->modalSubmitActionLabel('Veröffentlichen')
                    ->action(fn (array $data) => $this->speichern(fn () => Anhangfelder::mitAnhaengen($data, null, function (array $dokumente, array $neu) use ($data, $dienst): void {
                        if (count($dokumente) !== 1) {
                            throw new \DomainException('Bitte genau eine PDF-Datei wählen oder hochladen.');
                        }
                        $dienst()->veroeffentlichen($dokumente[0], ...[...self::werte($data), $neu]);
                    }))),
            ])
            ->emptyStateHeading('Noch keine Dateien')
            ->emptyStateDescription('Zum Beispiel Protokolle, Elternbriefe, Merkblätter oder der Jahresbericht.'));
    }

    /** @return list<Field> */
    private static function felder(): array
    {
        return [
            TextInput::make('titel')->label('Titel im Portal')->required()->maxLength(120),
            Textarea::make('beschreibung')->label('Beschreibung (optional)')->rows(2)->maxLength(500),
            Toggle::make('nur_mitglieder')->label('Nur für Mitglieder')->erlaeuterung('Ausgeschaltet sehen sie alle mit Portalzugang, zum Beispiel auch frühere Mitglieder.'),
            Gueltigkeitsfelder::ab('Sichtbar ab'),
            DatePicker::make('bis')->label('Sichtbar bis einschließlich (leer = ohne Ende)'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{string, ?string, bool, string, ?string}
     */
    private static function werte(array $data): array
    {
        return [(string) $data['titel'], $data['beschreibung'] ?? null, (bool) ($data['nur_mitglieder'] ?? false), substr((string) $data['ab'], 0, 10), filled($data['bis'] ?? null) ? substr((string) $data['bis'], 0, 10) : null];
    }
}
