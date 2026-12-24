<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Bereiche\Mitglieder;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Mitglieder\Mitgliedsarten;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * Reiter „Mitgliedsarten“: der Katalog des Vereins (Fachkonzept 6.1), heute gültig.
 * Änderungen gelten ab einem Datum; was vorher galt, bleibt im Verlauf (Änderungsprotokoll).
 */
final class Mitgliedsartenliste extends Listenseite
{
    protected static ?string $cluster = Mitglieder::class;

    protected static ?string $navigationLabel = 'Mitgliedsarten';

    protected static ?string $title = 'Mitgliedsarten';

    protected static ?int $navigationSort = 9;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'mitgliedsarten';

    protected static array $rechte = [Recht::MitgliederSehen];

    public function table(Table $table): Table
    {
        // Kein Eloquent-Modell: der Katalog kommt aus App\Mitglieder\Mitgliedsarten (Stand heute)
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Mitgliedsarten::class)->gueltigAm(now()->toDateString()))
                ->mapWithKeys(fn (\stdClass $a): array => [(string) $a->id => (array) $a]))
            ->columns([
                TextColumn::make('bezeichnung')->label('Bezeichnung'),
                Spalte::janein('stimmberechtigt', 'Stimmrecht'),
                Spalte::janein('beitragspflichtig', 'Beitrag'),
                TextColumn::make('erlaubt_fuer')->label('Für')
                    ->formatStateUsing(fn (string $state): string => self::fuer()[$state] ?? $state),
                Spalte::janein('nachweis_erforderlich', 'Nachweis'),
                Spalte::janein('im_antrag_waehlbar', 'Im Antrag'),
                Spalte::datum('ab', 'Gilt seit'),
            ])
            ->recordActions([
                $this->aendernAbAktion(app(Mitgliedsarten::class), $this->felder(),
                    fn (array $record, string $ab, array $data, ?Folgezustaende $folge, ?string $kommentar) => app(Mitgliedsarten::class)
                        ->fortschreiben((int) $record['id'], $ab, self::werte($data), $folge, $kommentar))
                    ->recht(Recht::MitgliedAendern),
                // Kein Löschen: Die Art bleibt im Verlauf früherer Mitgliedschaften sichtbar (Gültigkeitszeit, E-01).
                $this->beendenAktion(fn (array $record, string $ab, ?string $kommentar) => app(Mitgliedsarten::class)->beenden((int) $record['id'], $ab, $kommentar),
                    'Die Mitgliedsart wird nach diesem Tag nicht mehr angeboten. Das geht nur, wenn sie danach niemand mehr hat.')
                    ->recht(Recht::MitgliedAendern),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Mitgliedsart anlegen')->icon('heroicon-o-plus')
                    ->recht(Recht::MitgliedAendern)
                    ->schema($this->felder())
                    ->vorbelegen(['ab' => now()->toDateString(), 'stimmberechtigt' => true, 'beitragspflichtig' => true, 'erlaubt_fuer' => 'beide', 'im_antrag_waehlbar' => true])
                    ->action(fn (array $data) => $this->speichern(fn () => app(Mitgliedsarten::class)->anlegen(
                        $data['ab'], $data['bezeichnung'], (bool) $data['stimmberechtigt'], (bool) $data['beitragspflichtig'],
                        $data['erlaubt_fuer'], (bool) ($data['nachweis_erforderlich'] ?? false),
                        imAntragWaehlbar: (bool) ($data['im_antrag_waehlbar'] ?? true),
                    ))),
            ])
            ->emptyStateHeading('Noch keine Mitgliedsarten')
            ->emptyStateDescription('Ohne Mitgliedsart kann niemand aufgenommen werden. Die Arten stehen in der Satzung bzw. Beitragsordnung.'));
    }

    /** @return list<Component|Field> */
    private function felder(): array
    {
        return [
            Gueltigkeitsfelder::ab(),
            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
            Toggle::make('stimmberechtigt')->label('stimmberechtigt in der Mitgliederversammlung'),
            Toggle::make('beitragspflichtig')->label('beitragspflichtig'),
            Radio::make('erlaubt_fuer')->label('Für wen')->options(self::fuer())->required()->inline(),
            Toggle::make('nachweis_erforderlich')->label('Nachweis erforderlich (z. B. ermäßigt)'),
            Toggle::make('im_antrag_waehlbar')->label('im öffentlichen Antrag wählbar')
                ->erlaeuterung('Aus für Arten, die niemand beantragt, zum Beispiel Ehrenmitglied. In der Verwaltung bleibt die Art wählbar. Der Schalter wirkt auf das Online-Formular und den Papiervordruck.'),
        ];
    }

    /** @return array<string, string> */
    private static function fuer(): array
    {
        return ['beide' => 'Personen, Familien und Organisationen', 'person' => 'nur Personen und Familien', 'organisation' => 'nur Organisationen'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function werte(array $data): array
    {
        return [
            'bezeichnung' => trim((string) $data['bezeichnung']),
            'stimmberechtigt' => (bool) $data['stimmberechtigt'],
            'beitragspflichtig' => (bool) $data['beitragspflichtig'],
            'erlaubt_fuer' => $data['erlaubt_fuer'],
            'nachweis_erforderlich' => (bool) ($data['nachweis_erforderlich'] ?? false),
            'im_antrag_waehlbar' => (bool) ($data['im_antrag_waehlbar'] ?? true),
        ];
    }
}
