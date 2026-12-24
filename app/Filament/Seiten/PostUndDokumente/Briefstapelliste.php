<?php

declare(strict_types=1);

namespace App\Filament\Seiten\PostUndDokumente;

use App\Filament\Bereiche\PostUndDokumente;
use App\Filament\Betragsfeld;
use App\Filament\Concerns\ZeigtPdf;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Tabelle\Spalte;
use App\Kommunikation\Briefstapel;
use App\Kommunikation\Korrespondenz;
use App\Protokoll\Erfassung;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * Reiter „Briefstapel“ (Fachkonzept 11.5): offene Briefe einer Aussendung bzw. alle Einzelbriefe als
 * eine druckfertige Datei (nach PLZ, vorne die Liste zum Abhaken), dann „gedruckt“ und „zur Post“.
 * Bis „zur Post“ lässt sich ein Stapel aktualisieren (E-51): neu setzen oder Briefe neu aus der Vorlage fassen;
 * neu gefasste Briefe stehen oben und warten auf ihre Freigabe.
 */
final class Briefstapelliste extends Listenseite
{
    use ZeigtPdf;

    protected static ?string $cluster = PostUndDokumente::class;

    protected static ?string $navigationLabel = 'Briefstapel';

    protected static ?string $title = 'Briefstapel';

    protected static ?int $navigationSort = 7;

    /** Nicht mehr in der Reiterleiste (18.12.2026: Eingang · Ablage · Postausgang); erreichbar über „Postausgang“ */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'briefstapel';

    protected static array $rechte = [Recht::MitgliederSehen, Recht::Rundmail];

    public function getSubheading(): string
    {
        $offen = collect(app(Briefstapel::class)->offeneQuellen())->sum('briefe');

        return ($offen === 0 ? 'Keine offenen Briefe.' : "{$offen} Brief(e) warten auf einen Stapel.")
            .' Ein Brief gilt erst mit „zur Post gegeben“ als versendet.';
    }

    public function table(Table $table): Table
    {
        $stapel = app(Briefstapel::class);

        return $this->mitSpaltenfiltern($table
            // Oben freigegebene Einzelbriefe, die noch auf den Druck warten: ansehen und gleich drucken (25.11.2026)
            ->records(function () use ($stapel): Collection {
                /** @var array<array-key, array<string, mixed>> $zeilen */
                $zeilen = [];
                $leer = ['id' => null, 'briefe' => 1, 'erstellt_von_name' => null, 'gedruckt_am' => null, 'zur_post_am' => null, 'porto_cent' => null,
                    'gedruckt_von' => null, 'zur_post_von' => null, 'ersetzt_am' => null, 'vorgaenger_id' => null, 'neu_gefasst' => false];
                // Neu gefasste Briefe warten auf ihre Freigabe (E-51)
                foreach ($stapel->neufassungen() as $f) {
                    $zeilen['f'.$f->nachricht_id] = ['nachricht_id' => (int) $f->nachricht_id, 'partner_id' => (int) $f->partner_id, 'bezeichnung' => 'Brief an '.$f->empfaenger.': '.$f->betreff,
                        'erstellt_am' => $f->neu_am, 'erstellt_von_name' => $f->neu_von_name, 'neu_gefasst' => true] + $leer;
                }
                foreach ($stapel->wartend() as $b) {
                    $zeilen['b'.$b->id] = ['nachricht_id' => (int) $b->id, 'partner_id' => (int) $b->partner_id, 'bezeichnung' => 'Brief an '.$b->empfaenger.': '.$b->betreff,
                        'erstellt_am' => $b->erzeugt_am] + $leer;
                }
                foreach ($stapel->liste() as $s) {
                    $zeilen[(string) $s->id] = (array) $s + ['nachricht_id' => null, 'partner_id' => null, 'neu_gefasst' => false];
                }

                return collect($zeilen);
            })
            ->columns([
                TextColumn::make('bezeichnung')->label('Stapel')
                    ->description(fn (array $record): string => self::beschreibung($record)),
                TextColumn::make('briefe')->label('Briefe'),
                // Wer gedruckt und wer zur Post gebracht hat (Abgleich „Daten ohne Anzeige“)
                Spalte::datum('gedruckt_am', 'Gedruckt')
                    ->erlaeuterung(fn (array $record): ?string => $record['gedruckt_von'] === null ? null : Erfassung::vermerk('Gedruckt', $record['gedruckt_von'], $record['gedruckt_am'])),
                Spalte::datum('zur_post_am', 'Zur Post')
                    ->erlaeuterung(fn (array $record): ?string => $record['zur_post_von'] === null ? null : Erfassung::vermerk('Zur Post gebracht', $record['zur_post_von'], $record['zur_post_am']))
                    ->description(fn (array $record): ?string => $record['porto_cent'] === null ? null : 'Porto '.number_format($record['porto_cent'] / 100, 2, ',', '.').' €'),
            ])
            ->recordActions([
                Action::make('ansehen')->label('Ansehen')->icon('heroicon-o-eye')->link()->color('gray')
                    ->visible(fn (array $record): bool => $record['id'] === null)
                    ->action(function (array $record): void {
                        $pdf = null;
                        if ($this->regelnBeachten(function () use (&$pdf, $record): void {
                            $pdf = app(Korrespondenz::class)->briefPdf((int) $record['nachricht_id'], (int) $record['partner_id']);
                        }) && is_string($pdf)) {
                            $this->pdfZeigen($pdf, (string) $record['bezeichnung'], 'brief-'.$record['nachricht_id'].'.pdf');
                        }
                    }),
                Action::make('freigeben')->label('Freigeben')->icon('heroicon-o-check')->link()
                    ->visible(fn (array $record): bool => $record['neu_gefasst'])
                    ->recht(Recht::NachrichtSchreiben)
                    ->requiresConfirmation()->modalHeading('Neu gefassten Brief freigeben?')
                    ->modalDescription('Danach kommt der Brief in den nächsten Stapel seiner Aussendung bzw. der Einzelbriefe.')
                    ->action(fn (array $record) => $this->ausfuehren(fn () => $stapel->neufassungFreigeben([(int) $record['nachricht_id']]), 'Freigegeben')),
                Action::make('drucken')->label('Drucken')->icon('heroicon-o-printer')->link()
                    ->visible(fn (array $record): bool => $record['id'] === null && ! $record['neu_gefasst'])
                    ->recht(Recht::NachrichtSchreiben)
                    ->requiresConfirmation()->modalDescription('Legt einen Stapel nur mit diesem Brief an und zeigt die Druckdatei. Erst jetzt entsteht der persönliche QR-Code.')
                    ->action(function (array $record) use ($stapel): void {
                        $id = null;
                        if ($this->regelnBeachten(function () use (&$id, $record, $stapel): void {
                            $id = $stapel->erstellen(null, (int) $record['nachricht_id']);
                        }) && is_int($id)) {
                            $this->flushCachedTableRecords();
                            $this->pdfZeigen($stapel->datei($id), (string) $record['bezeichnung'], 'briefstapel-'.$id.'.pdf');
                        }
                    }),
                Action::make('herunterladen')->label('PDF')->icon('heroicon-o-document-text')->link()
                    ->visible(fn (array $record): bool => $record['id'] !== null)
                    ->action(fn (array $record) => $this->pdfZeigen($stapel->datei((int) $record['id']),
                        'Briefstapel '.$record['id'], 'briefstapel-'.$record['id'].'.pdf')),
                Action::make('gedruckt')->label('Gedruckt')->modalSubmitActionLabel('Als gedruckt vermerken')->icon('heroicon-o-printer')->link()
                    ->visible(fn (array $record): bool => $record['id'] !== null && $record['gedruckt_am'] === null && $record['ersetzt_am'] === null)
                    ->recht(Recht::NachrichtSchreiben)
                    ->schema([DatePicker::make('am')->label('Gedruckt am')->required()->maxDate(now())])
                    ->vorbelegen(['am' => now()->toDateString()])
                    ->action(fn (array $data, array $record) => $this->ausfuehren(fn () => $stapel->gedruckt((int) $record['id'], (string) $data['am']), 'Als gedruckt vermerkt')),
                Action::make('zurPost')->label('Zur Post')->modalSubmitActionLabel('Als zur Post gegeben vermerken')->icon('heroicon-o-paper-airplane')->link()
                    ->visible(fn (array $record): bool => $record['gedruckt_am'] !== null && $record['zur_post_am'] === null && $record['ersetzt_am'] === null)
                    ->recht(Recht::NachrichtSchreiben)
                    ->schema([
                        DatePicker::make('am')->label('Zur Post gegeben am')->required()->maxDate(now()),
                        Betragsfeld::make('porto', 'Porto', mindestens: '0.00'),
                    ])
                    ->vorbelegen(['am' => now()->toDateString()])
                    ->action(fn (array $data, array $record) => $this->ausfuehren(fn () => $stapel->zurPost(
                        (int) $record['id'], (string) $data['am'], filled($data['porto'] ?? null) ? (int) round((float) $data['porto'] * 100) : null,
                    ), 'Als zur Post gegeben vermerkt')),
                // „Aktualisieren“ (26.11.2026, E-51): bis zur Post, nach dem Druck mit Hinweis
                ActionGroup::make([
                    Action::make('neuSetzen')->label('Neu setzen')->icon('heroicon-o-arrow-path')
                        ->recht(Recht::NachrichtSchreiben)
                        ->requiresConfirmation()->modalHeading('Stapel neu setzen?')
                        ->modalDescription(fn (array $record): string => 'Setzt dieselben Briefe neu, mit Briefkopf, Fußzeile und Logo von heute. Der Text bleibt, wie er freigegeben ist. '
                            .'Der bisherige Stapel gilt dann als ersetzt; seine Datei bleibt als Nachweis.'.self::druckhinweis($record))
                        ->modalSubmitActionLabel('Neu setzen')
                        ->action(function (array $record) use ($stapel): void {
                            $id = null;
                            if ($this->regelnBeachten(function () use (&$id, $record, $stapel): void {
                                $id = $stapel->neuSetzen((int) $record['id']);
                            }) && is_int($id)) {
                                $this->flushCachedTableRecords();
                                $this->pdfZeigen($stapel->datei($id), (string) $record['bezeichnung'], 'briefstapel-'.$id.'.pdf');
                            }
                        }),
                    Action::make('neuAusVorlage')->label('Neu aus Vorlage …')->icon('heroicon-o-document-text')
                        ->recht(Recht::NachrichtSchreiben)
                        ->modalHeading('Briefe neu aus der Vorlage fassen')
                        ->modalDescription(fn (array $record): string => 'Gewählte Briefe bekommen den Text der heute gültigen Vorlagenfassung und müssen neu freigegeben werden. '
                            .'Von Hand bearbeitete Briefe sind abgewählt; sie behalten ihren Text. Alle nicht gewählten Briefe werden sofort neu gesetzt.'.self::druckhinweis($record))
                        ->schema(fn (array $record): array => [
                            CheckboxList::make('briefe')->label('Neu aus der Vorlage')->required()->bulkToggleable()
                                ->options(fn (): array => collect($stapel->briefeZurAuswahl((int) $record['id']))
                                    ->mapWithKeys(fn (\stdClass $b): array => [(string) $b->id => $b->nr.'. '.$b->empfaenger.': '.$b->betreff])->all())
                                ->descriptions(fn (): array => collect($stapel->briefeZurAuswahl((int) $record['id']))
                                    ->mapWithKeys(fn (\stdClass $b): array => [(string) $b->id => $b->hindernis ?? ($b->bearbeitet ? 'von Hand bearbeitet' : ($b->unbekannt ? 'älterer Brief: ob von Hand bearbeitet, ist unbekannt' : ''))])
                                    ->filter()->all())
                                ->disableOptionWhen(fn (string $value): bool => collect($stapel->briefeZurAuswahl((int) $record['id']))->firstWhere('id', (int) $value)?->hindernis !== null)
                                // Die Liste rollt, nicht der Dialog (1366×768)
                                ->extraAttributes(['style' => 'max-height: 22rem; overflow-y: auto; padding: 0.25rem']),
                        ])
                        ->vorbelegen(fn (array $record): array => ['briefe' => collect($stapel->briefeZurAuswahl((int) $record['id']))
                            ->filter(fn (\stdClass $b): bool => ! $b->bearbeitet && ! $b->unbekannt && $b->hindernis === null)
                            ->map(fn (\stdClass $b): string => (string) $b->id)->values()->all()])
                        ->modalSubmitActionLabel('Neu fassen')
                        ->action(fn (array $data, array $record) => $this->ausfuehren(
                            fn () => $stapel->neuAusVorlage((int) $record['id'], array_values(array_map(intval(...), (array) ($data['briefe'] ?? [])))),
                            'Neu gefasst. Die Briefe stehen oben und warten auf die Freigabe.')),
                ])->label('Aktualisieren')->icon('heroicon-o-arrow-path')->link()->color('gray')
                    ->visible(fn (array $record): bool => $record['id'] !== null && $record['ersetzt_am'] === null && $record['zur_post_am'] === null),
            ])
            ->headerActions([
                Action::make('erstellen')->label('Briefstapel erstellen')->icon('heroicon-o-document-duplicate')
                    ->recht(Recht::NachrichtSchreiben)
                    ->schema([
                        Select::make('quelle')->label('Briefe aus')->required()
                            ->options(fn (): array => collect($stapel->offeneQuellen())
                                ->mapWithKeys(fn (array $q, int|string $schluessel): array => [(string) $schluessel => $q['titel'].' ('.$q['briefe'].')'])->all()),
                    ])
                    ->action(fn (array $data) => $this->ausfuehren(
                        fn () => $stapel->erstellen($data['quelle'] === 'einzel' ? null : (int) $data['quelle']), 'Briefstapel erstellt')),
            ])
            // Eine Aussendung ergibt oft mehrere Stapel; gedruckt und zur Post gehen sie meist zusammen (8.12.2026)
            ->toolbarActions([
                Sammelaktion::jeZeile('alleFreigeben', 'Neu gefasste freigeben', ['Brief', 'Briefe'], 'freigegeben', fn (array $z) => $z['neu_gefasst']
                    ? $stapel->neufassungFreigeben([(int) $z['nachricht_id']]) : Sammelaktion::ueberspringen('kein neu gefasster Brief'),
                    fn (array $z): string => (string) $z['bezeichnung'])->icon('heroicon-o-check')->recht(Recht::NachrichtSchreiben)
                    ->requiresConfirmation()->modalDescription('Die markierten neu gefassten Briefe kommen in den nächsten Stapel ihrer Aussendung bzw. der Einzelbriefe.'),
                Sammelaktion::jeZeile('alleGedruckt', 'Gedruckt …', ['Stapel', 'Stapel'], 'als gedruckt vermerkt', fn (array $z, array $data) => match (true) {
                    $z['id'] === null => Sammelaktion::ueberspringen('noch kein Stapel'),
                    $z['gedruckt_am'] !== null || $z['ersetzt_am'] !== null => Sammelaktion::ueberspringen('schon gedruckt oder ersetzt'),
                    default => $stapel->gedruckt((int) $z['id'], (string) $data['am']),
                }, fn (array $z): string => (string) $z['bezeichnung'])->modalSubmitActionLabel('Als gedruckt vermerken')->icon('heroicon-o-printer')->recht(Recht::NachrichtSchreiben)
                    ->schema([DatePicker::make('am')->label('Gedruckt am')->required()->maxDate(now())])
                    ->vorbelegen(['am' => now()->toDateString()]),
                Sammelaktion::jeZeile('alleZurPost', 'Zur Post …', ['Stapel', 'Stapel'], 'als zur Post gegeben vermerkt', fn (array $z, array $data) => match (true) {
                    $z['id'] === null => Sammelaktion::ueberspringen('noch kein Stapel'),
                    $z['gedruckt_am'] === null => Sammelaktion::ueberspringen('noch nicht gedruckt'),
                    $z['zur_post_am'] !== null || $z['ersetzt_am'] !== null => Sammelaktion::ueberspringen('schon zur Post gegeben oder ersetzt'),
                    default => $stapel->zurPost((int) $z['id'], (string) $data['am']),
                }, fn (array $z): string => (string) $z['bezeichnung'])->modalSubmitActionLabel('Als zur Post gegeben vermerken')->icon('heroicon-o-paper-airplane')->recht(Recht::NachrichtSchreiben)
                    ->modalDescription('Porto je Stapel lässt sich danach nicht mehr eintragen; wer es braucht, vermerkt die Stapel einzeln.')
                    ->schema([DatePicker::make('am')->label('Zur Post gegeben am')->required()->maxDate(now())])
                    ->vorbelegen(['am' => now()->toDateString()]),
            ])
            ->emptyStateHeading('Noch keine Briefstapel')
            ->emptyStateDescription('Briefe entstehen mit der Freigabe einer Aussendung oder als Einzelbrief, z. B. eine Vorabankündigung.'));
    }

    /** @param  array<string, mixed>  $record */
    private static function beschreibung(array $record): string
    {
        $tag = Anzeige::datum((string) $record['erstellt_am']);
        if ($record['neu_gefasst']) {
            return "neu gefasst am {$tag} von {$record['erstellt_von_name']}, wartet auf die Freigabe";
        }
        if ($record['id'] === null) {
            return "wartet auf den Druck, geschrieben {$tag}";
        }
        $text = "erstellt {$tag} von {$record['erstellt_von_name']}";
        if ($record['vorgaenger_id'] !== null) {
            $text .= ', neu gesetzt aus Stapel '.$record['vorgaenger_id'];
        }
        if ($record['ersetzt_am'] !== null) {
            $text .= ' · ersetzt am '.Anzeige::datum((string) $record['ersetzt_am']);
        }

        return $text;
    }

    /** @param  array<string, mixed>  $record */
    private static function druckhinweis(array $record): string
    {
        return $record['gedruckt_am'] === null ? ''
            : ' Achtung: Der Stapel ist schon gedruckt. Bitte die gedruckten Blätter vernichten; ihre QR-Codes gelten nicht mehr.';
    }

    private function ausfuehren(callable $schritt, string $meldung): void
    {
        if ($this->regelnBeachten($schritt)) {
            Notification::make()->success()->title($meldung)->send();
        }
    }
}
