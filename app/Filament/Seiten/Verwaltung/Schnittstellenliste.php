<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Verwaltung;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Portal\Portaladresse;
use App\Schnittstellen\Schnittstellen;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * Reiter „Schnittstellen“ (Fachkonzept 13.3; 2.12.2026): Zugänge fremder Anwendungen, heute die
 * Förderideen-Plattform. Hier entsteht das Sicherheitstoken, hier lässt es sich jederzeit anzeigen und kopieren,
 * ersetzen oder sperren. Wer Benutzer verwalten darf, verwaltet auch diese technischen Zugänge (Administrator, Vorsitz).
 */
final class Schnittstellenliste extends Listenseite
{
    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Schnittstellen';

    protected static ?string $title = 'Schnittstellen';

    protected static ?int $navigationSort = 4;

    /** Reiter im Menü „Zugang“, neben Benutzern und Rollen (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Zugang;

    protected static ?string $slug = 'schnittstellen';

    protected static array $rechte = [Recht::BenutzerVerwalten];

    public function getSubheading(): string
    {
        return 'Fremde Anwendungen, die mit einem Sicherheitstoken Daten an Fundus schicken, z. B. bewilligte Förderanträge. '
            .'Was ankommt, liegt unter Post & Dokumente › Formulare und ändert erst nach der Übernahme etwas.';
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('anlegen')->label('Schnittstelle anlegen')->icon('heroicon-o-plus')
            ->recht(Recht::BenutzerVerwalten)
            ->schema([
                TextInput::make('bezeichnung')->label('Name')->required()->maxLength(100)->placeholder('Förderideen-Plattform')
                    ->erlaeuterung('Unter diesem Namen erscheinen Eingänge im Eingangskorb und im Änderungsprotokoll.'),
                self::adressfeld(),
            ])
            ->modalDescription('Zweck: bewilligte Förderanträge einreichen. Das Sicherheitstoken entsteht beim Anlegen; anzeigen und kopieren lässt es sich danach in der Liste.')
            ->action(fn (array $data) => $this->speichern(fn () => app(Schnittstellen::class)->anlegen((string) $data['bezeichnung'],
                erlaubteAdressen: array_values($data['adressen'] ?? [])), 'Angelegt'))];
    }

    public function table(Table $table): Table
    {
        $dienst = fn (): Schnittstellen => app(Schnittstellen::class);

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect($dienst()->liste())->mapWithKeys(fn (\stdClass $s): array => [(string) $s->id => (array) $s]))
            ->columns([
                TextColumn::make('bezeichnung')->label('Name')
                    ->description(fn (array $record): string => Schnittstellen::ZWECK[$record['zweck']] ?? $record['zweck']),
                Spalte::status('stand', 'Stand')
                    ->state(fn (array $record): string => $record['gesperrt_am'] !== null ? 'gesperrt' : 'aktiv')
                    ->color(fn (string $state): string => $state === 'aktiv' ? 'success' : 'danger')
                    ->erlaeuterung(fn (array $record): ?string => $record['vorheriges_bis'] === null ? null
                        : 'Das vorige Token gilt noch bis '.Anzeige::datum(substr((string) $record['vorheriges_bis'], 0, 10)).'.'),
                TextColumn::make('erlaubte_adressen')->label('Erlaubte Adressen')->placeholder('alle'),
                Spalte::zeitpunkt('zuletzt_am', 'Zuletzt benutzt')->placeholder('noch nie')
                    ->description(fn (array $record): ?string => $record['zuletzt_ip']),
                TextColumn::make('eingaenge')->label('Eingänge')->numeric(),
            ])
            ->recordActions([
                Action::make('token')->label('Token anzeigen')->icon('heroicon-o-key')->iconButton()
                    ->recht(Recht::BenutzerVerwalten)
                    ->modalHeading(fn (array $record): string => 'Sicherheitstoken: '.$record['bezeichnung'])->modalWidth(Dialogbreite::SCHMAL)
                    ->modalSubmitAction(false)->modalCancelActionLabel('Schließen')
                    ->modalContent(fn (array $record): HtmlString => self::tokenAnzeige($dienst()->token((int) $record['id']))),
                Action::make('ersetzen')->label('Neues Token erzeugen')->icon('heroicon-o-arrow-path')->iconButton()
                    ->recht(Recht::BenutzerVerwalten)
                    ->modalDescription('Das neue Token trägst du danach in der fremden Anwendung ein. Damit sie ohne Ausfall wechseln kann, gilt das bisherige noch eine Weile. Ist es in falsche Hände geraten: 0 Tage.')
                    ->schema([TextInput::make('tage')->label('Bisheriges Token gilt noch (Tage)')->integer()->minValue(0)->maxValue(90)->required()
                        ->default(Schnittstellen::UEBERGANG_TAGE)])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->ersetzen((int) $record['id'], (int) $data['tage']), 'Neues Token erzeugt')),
                Action::make('adressen')->label('Erlaubte Adressen')->icon('heroicon-o-globe-alt')->iconButton()
                    ->recht(Recht::BenutzerVerwalten)
                    ->vorbelegen(fn (array $record): array => ['adressen' => array_values(array_filter(array_map(trim(...), explode(',', (string) $record['erlaubte_adressen']))))])
                    ->schema([self::adressfeld()])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->adressenAendern((int) $record['id'], array_values($data['adressen'] ?? [])))),
                Action::make('sperren')->label('Sperren')->icon('heroicon-o-lock-closed')->iconButton()->color('danger')
                    ->visible(fn (array $record): bool => $record['gesperrt_am'] === null)
                    ->recht(Recht::BenutzerVerwalten)
                    ->modalDescription('Danach weist Fundus jeden Aufruf mit diesem Token ab. Eingänge, die schon da sind, bleiben.')
                    ->schema([Begruendungsfeld::grund('Der Grund steht im Änderungsprotokoll.')])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $dienst()->sperren((int) $record['id'], (string) $data['grund']), 'Gesperrt')),
                Action::make('entsperren')->label('Entsperren')->icon('heroicon-o-lock-open')->iconButton()
                    ->visible(fn (array $record): bool => $record['gesperrt_am'] !== null)
                    ->recht(Recht::BenutzerVerwalten)->requiresConfirmation()
                    ->modalDescription('Danach gilt das aktuelle Token wieder. Wenn es in falsche Hände geraten war: lieber zusätzlich ein neues erzeugen.')
                    ->action(fn (array $record) => $this->speichern(fn () => $dienst()->entsperren((int) $record['id']), 'Entsperrt')),
            ])
            ->emptyStateHeading('Keine Schnittstellen')
            ->emptyStateDescription('Leg eine an, wenn eine fremde Anwendung Daten an Fundus schicken soll, z. B. die Förderideen-Plattform.'));
    }

    private static function adressfeld(): TagsInput
    {
        return TagsInput::make('adressen')->label('Erlaubte Adressen (optional)')->placeholder('z. B. 203.0.113.5 oder 203.0.113.0/24')
            ->erlaeuterung('Leer: Aufrufe von jeder Adresse, solange das Token stimmt. Mit Adressen: nur von diesen Servern. Hat die Plattform eine feste Adresse, ist das ein zusätzlicher Schutz.');
    }

    /** Token mit Kopierknopf und den Angaben, die der Betreiber der Plattform braucht */
    private static function tokenAnzeige(string $token): HtmlString
    {
        // Unter der Portaladresse, wenn es eine eigene gibt: Nur sie ist von außen erreichbar (VertrauteHosts)
        $adresse = (Portaladresse::url() ?? rtrim((string) config('app.url'), '/')).'/portal/api/v1/foerderantraege';

        return new HtmlString(
            '<div class="space-y-3 text-sm">'
            .'<p>Das Token gehört in die Einstellungen der fremden Anwendung, nie in eine E-Mail oder einen Chat. Jedes Anzeigen steht im Zugriffsprotokoll.</p>'
            .'<div class="flex items-center gap-2" x-data="{ kopiert: false }">'
            .'<code class="block flex-1 break-all rounded bg-gray-100 px-2 py-1 font-mono dark:bg-gray-800" x-ref="token">'.e($token).'</code>'
            .'<button type="button" class="fi-btn fi-size-sm" x-on:click="navigator.clipboard.writeText($refs.token.textContent); kopiert = true; setTimeout(() => kopiert = false, 2000)">'
            .'<span x-show="! kopiert">Kopieren</span><span x-show="kopiert">Kopiert</span></button></div>'
            .'<dl class="grid grid-cols-[10rem_1fr] gap-x-3 gap-y-1">'
            .'<dt class="font-medium">Adresse</dt><dd class="break-all font-mono">'.e($adresse).'</dd>'
            .'<dt class="font-medium">Kopfzeile</dt><dd class="font-mono">Authorization: Bearer …</dd>'
            .'<dt class="font-medium">Beschreibung</dt><dd>Handbuch › Schnittstelle für Förderanträge</dd>'
            .'</dl></div>'
        );
    }
}
