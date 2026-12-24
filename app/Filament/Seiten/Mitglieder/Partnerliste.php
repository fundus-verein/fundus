<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Datenschutz\Verarbeitungssperren;
use App\Filament\Bereiche\Mitglieder;
use App\Filament\Concerns\HatStichtag;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Blaetterliste;
use App\Filament\Tabelle\MitStammdatenfeldern;
use App\Filament\Tabelle\Sammelnachricht;
use App\Filament\Tabelle\Spalte;
use App\Filament\Tabelle\Stammdatenspalten;
use App\Filament\Wiedervorlagedialog;
use App\Listen\Stammdatenfelder;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\Partner;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnertyp;
use App\Partner\Partnerverwaltung;
use App\Support\Anzeige;
use App\Wiedervorlagen\Bezug;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reiter „Partner“ im Bereich Mitglieder: alle Personen und Organisationen, so wie sie an einem
 * Stichtag waren (Vorgabe: heute). Ein Klick auf eine Zeile öffnet die Ansicht mit Verlauf.
 *
 * Die Suche findet auch frühere Namen und Orte („Wie hieß Frau Weber vor der Heirat?“).
 */
final class Partnerliste extends Listenseite
{
    use HatStichtag;
    use MitStammdatenfeldern;

    protected static ?string $cluster = Mitglieder::class;

    protected static ?string $navigationLabel = 'Partner';

    protected static ?string $title = 'Partner';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'partner';

    protected static array $rechte = [Recht::MitgliederSehen];

    public function getSubheading(): ?string
    {
        return $this->stichtag === null ? null : 'Stand am '.Anzeige::datum($this->stichtag);
    }

    /**
     * Reihenfolge der Liste für ‹ › auf der Partneransicht (Blaetterliste, 26.11.2026). Livewire ruft das
     * vor jedem Zeichnen; so passt sie immer zu Filtern, Suche und Sortierung, die gerade gelten.
     */
    public function rendering(): void
    {
        Blaetterliste::merken('partner', array_map(fn (array $zeile): int => (int) $zeile[0], $this->alleZeilen()));
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => Stammdatenfelder::anhaengen(Partner::ohneUebernommene(Verarbeitungssperren::ausblenden(Partner::zumStichtag($this->tag()), 'partner.id')),
                $this->stammdatenfelderFuerAbfrage(), 'partner.id', null, $this->tag()))
            ->defaultSort('sortiername')
            ->recordUrl(fn (Partner $p): string => PartnerAnsicht::getUrl(['partner' => $p->id, 'stichtag' => $this->stichtag, 'liste' => 'partner']))
            ->columns([
                TextColumn::make('partnernummer')->label('Nr.')->sortable(),
                TextColumn::make('anzeigename')->label('Name')->placeholder('(am Stichtag noch nicht angelegt)')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('sortiername', $direction === 'desc' ? 'desc' : 'asc'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => Partner::suche($query, $search))
                    ->description(fn (Partner $p): ?string => $p->sterbedatum === null ? null
                        : '† '.Anzeige::datum($p->sterbedatum)),
                Spalte::status('typ', 'Typ', Partnertyp::class, fn (string $state): string => $state === 'organisation' ? 'info' : 'gray'),
                TextColumn::make('ort')->label('Ort')->placeholder('–'),
                TextColumn::make('email')->label('E-Mail')->placeholder('–'),
                // Alle übrigen Stammdaten zum Einblenden über „Spalten“ (30.11.2026): filtern, sortieren, exportieren
                Spalte::kurz('strasse', 'Straße')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('telefon')->label('Telefon')->placeholder('–')->toggleable(isToggledHiddenByDefault: true),
                // „Rollen“ gleich sichtbar (18.12.2026): Organisation, Mitglied, Vorstand, Lehrer/in, Schüler/in …
                ...Stammdatenspalten::spalten($this->stammdatenfelder(), 'id', fn (): string => $this->tag(), sichtbar: ['rollen']),
            ])
            ->headerActions([
                $this->stichtagAktion(),
                Action::make('listenimport')->label('Liste importieren')->icon('heroicon-o-arrow-up-tray')->color('gray')->recht(Recht::MitgliedAendern)
                    ->url(Listenimportseite::getUrl()),
                Action::make('personAnlegen')->label('Person anlegen')->icon('heroicon-o-user-plus')
                    ->recht(Recht::MitgliedAendern)
                    ->schema($this->anlegenFormular(Merkmalsgruppe::Personenname, Partnertyp::Person))
                    ->action(fn (array $data) => $this->anlegen('person', $data)),
                Action::make('organisationAnlegen')->label('Organisation anlegen')->icon('heroicon-o-building-office')->color('gray')
                    ->recht(Recht::MitgliedAendern)
                    ->schema($this->anlegenFormular(Merkmalsgruppe::Organisationsname, Partnertyp::Organisation))
                    ->action(fn (array $data) => $this->anlegen('organisation', $data)),
                Action::make('familieAnlegen')->label('Familie anlegen')->icon('heroicon-o-users')->color('gray')
                    ->recht(Recht::MitgliedAendern)
                    ->schema($this->anlegenFormular(Merkmalsgruppe::Organisationsname, Partnertyp::Familie))
                    ->action(fn (array $data) => $this->anlegen('familie', $data)),
            ])
            // Schreiben und Wiedervorlage für Markierte (8.12.2026), wie in der Mitgliederliste
            ->toolbarActions([
                Sammelnachricht::aktion(fn (Collection $zeilen): array => $zeilen->mapWithKeys(fn (Partner $p): array => [(int) $p->id => (string) $p->getAttribute('anzeigename')])->all()),
                Wiedervorlagedialog::sammelaktion(Bezug::Partner, fn (Partner $p): int => (int) $p->id),
            ]));
    }

    /** @return list<Component|Field> */
    private function anlegenFormular(Merkmalsgruppe $namensgruppe, Partnertyp $typ): array
    {
        $mitGeburtsdatum = $typ === Partnertyp::Person;
        $felder = [Partnerformular::ab('Bekannt ab')->erlaeuterung('Ab wann die Angaben gelten, meist heute bzw. das Datum des Aufnahmeantrags.')];
        $namensfelder = Partnerformular::felder($namensgruppe);
        if ($typ === Partnertyp::Familie) {
            // Familie: freier Name („Anna u. Ben Muster“), keine Rechtsform und Registernummer
            $namensfelder = array_values(array_filter($namensfelder, fn ($feld): bool => in_array($feld->getName(), ['name', 'briefanrede'], true)));
        }
        array_push($felder, ...$namensfelder);
        if ($mitGeburtsdatum) {
            $felder[] = DatePicker::make('geburtsdatum')->label('Geburtsdatum');
        }

        // Ort ist nur Pflicht, wenn überhaupt eine Anschrift angegeben wird
        $anschrift = array_map(fn ($feld) => $feld->required(false), Partnerformular::felder(Merkmalsgruppe::Anschrift));
        $felder[] = Fieldset::make('Anschrift (optional)')->statePath('anschrift')->schema($anschrift);
        $felder[] = TextInput::make('email')->label('E-Mail-Adresse')->email()->maxLength(320);
        $felder[] = TextInput::make('telefon')->label('Telefon')->tel()->maxLength(50);

        // Personen werden über „Neues Mitglied“ (Mitgliederliste) mit Beitrag und Konto aufgenommen (20.11.2026);
        // Organisationen und Familien weiter hier mit „Mitglied ab sofort“ (18.11.2026), im selben Vorgang
        if ($typ === Partnertyp::Person) {
            return $felder;
        }
        $arten = fn (): array => array_filter(app(Mitgliedsarten::class)->auswahl(now()->toDateString()),
            fn (int $id): bool => app(Mitgliedsarten::class)->erlaubt($id, $typ, now()->toDateString()), ARRAY_FILTER_USE_KEY);
        $felder[] = Checkbox::make('mitglied')->label('Mitglied ab sofort')->live()
            ->afterStateUpdated(fn (bool $state, Set $set) => $state && count($a = $arten()) === 1 ? $set('mitgliedsart', array_key_first($a)) : null)
            ->erlaeuterung('Nimmt die Mitgliedschaft gleich mit auf, aktiv ab heute (oder ab „Bekannt ab“, wenn das später liegt). Die Mitgliedsnummer vergibt Fundus. Beitrag und Konto danach in der Partneransicht.');
        $felder[] = Select::make('mitgliedsart')->label('Mitgliedsart')->options($arten)
            ->visible(fn (Get $get): bool => (bool) $get('mitglied'))->required(fn (Get $get): bool => (bool) $get('mitglied'))
            ->default(fn (): ?int => count($a = $arten()) === 1 ? array_key_first($a) : null);

        return $felder;
    }

    /** @param  array<string, mixed>  $data */
    private function anlegen(string $typ, array $data): void
    {
        $id = null;
        $anschrift = array_filter(Partnerformular::werte(Merkmalsgruppe::Anschrift, (array) ($data['anschrift'] ?? [])), fn ($w): bool => filled($w));
        // Nur „Land“ ausgefüllt (Vorgabe DE) heißt: keine Anschrift angegeben
        $anschrift = array_diff_key($anschrift, ['land' => true]) === [] ? null : $anschrift;
        if ($anschrift !== null && blank($anschrift['ort'] ?? null)) {
            // Über dieselbe Meldung wie Regeln des Dienstes, damit der Dialog mit den Eingaben offen bleibt
            $this->regelnBeachten(fn () => throw new \DomainException('Zu einer Anschrift gehört mindestens der Ort.'));

            return;
        }

        $mitglied = (bool) ($data['mitglied'] ?? false);
        // Partner und Mitgliedschaft zusammen oder gar nicht: scheitert die Aufnahme, gibt es auch den Partner nicht
        $geklappt = $this->regelnBeachten(function () use ($typ, $data, $anschrift, $mitglied, &$id): void {
            DB::transaction(function () use ($typ, $data, $anschrift, $mitglied, &$id): void {
                $verwaltung = app(Partnerverwaltung::class);
                $id = $typ === 'person'
                    ? $verwaltung->personAnlegen($data['ab'], Partnerformular::werte(Merkmalsgruppe::Personenname, $data),
                        $data['geburtsdatum'] ?? null, $anschrift, $data['email'] ?? null, $data['telefon'] ?? null)
                    : ($typ === 'familie'
                    ? $verwaltung->familieAnlegen($data['ab'], Partnerformular::werte(Merkmalsgruppe::Organisationsname, $data),
                        $anschrift, $data['email'] ?? null, $data['telefon'] ?? null)
                    : $verwaltung->organisationAnlegen($data['ab'], Partnerformular::werte(Merkmalsgruppe::Organisationsname, $data),
                        $anschrift, $data['email'] ?? null, $data['telefon'] ?? null));
                if ($mitglied) {
                    // Nicht vor dem Tag, ab dem der Partner bekannt ist
                    $ab = max(now()->toDateString(), (string) $data['ab']);
                    app(Mitgliederverwaltung::class)->aufnehmen($id, $ab, (int) $data['mitgliedsart']);
                }
            });
        });

        if ($geklappt && $id !== null) {
            Notification::make()->success()->title($mitglied ? 'Angelegt und als Mitglied aufgenommen' : 'Angelegt')->send();
            $this->redirect(PartnerAnsicht::getUrl(['partner' => $id]));
        }
    }

    protected function stammdatenMitMitgliedschaft(): bool
    {
        return false;
    }
}
