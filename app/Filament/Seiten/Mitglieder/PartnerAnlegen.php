<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Dialogbreite;
use App\Models\Partner;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use App\Zugang\Benutzerkonten;
use App\Zugang\Recht;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * „+“ am Partner-Suchfeld: Fehlt die Person, legt man sie im kleinen Fenster an, ohne den Dialog abzubrechen
 * (Abkürzung A5, 28.11.2026). Muster ist das „+“ am Projektfeld (Projektliste::mitAnlegen).
 *
 * Bewusst nur das Nötigste: Person (Anrede, Vor- und Nachname) oder Organisation, E-Mail und auf Wunsch die
 * Anschrift. Alles Weitere (Telefon, Geburtsdatum, Konto) pflegt man in der Partneransicht. Vorbelegt wird aus
 * dem Zusammenhang, etwa Absender der Mail oder Gegenpartei des Kontoumsatzes.
 *
 * Gegen Doppelte zeigt das Fenster ab drei Buchstaben ähnliche Partner, wie die Aufnahme (Fachkonzept 6.4);
 * „Diesen nehmen“ übernimmt den vorhandenen Partner in das Suchfeld, statt einen neuen anzulegen.
 */
final class PartnerAnlegen
{
    /**
     * Hängt das „+“ an ein Feld aus Auswahlfeld::partner.
     *
     * $recht ist das Recht des umgebenden Dialogs: Wer eine Spende erfassen darf, darf auch den Spender mit dem
     * Nötigsten anlegen, sonst hilft das „+“ der Kasse nicht (sie hat „Mitglied ändern“ nicht). So legt schon
     * „Antrag erfassen“ einen neuen Antragsteller mit dem Antragsrecht an.
     *
     * $vorschlag belegt das Fenster aus dem Zusammenhang vor. Die Closure bekommt wie jede Filament-Closure $get,
     * $record usw. über den Parameternamen und liefert ['name' => …, 'email' => …, 'organisation' => bool] oder null.
     * „name“ ist der ganze Name („Anna Muster“ oder „MUSTER, ANNA“ aus dem Kontoauszug).
     */
    public static function an(Select $feld, Recht $recht, ?Closure $vorschlag = null): Select
    {
        return $feld
            ->createOptionModalHeading('Partner anlegen')
            ->createOptionForm(self::formular())
            ->createOptionAction(fn (Action $action): Action => $action
                ->label('Partner anlegen')
                ->recht($recht, 'Partner anlegen')
                ->modalWidth(Dialogbreite::SCHMAL)
                ->modalSubmitActionLabel('Anlegen')
                ->vorbelegen(fn (Select $component): array => self::vorbelegung(
                    $vorschlag === null ? null : $component->evaluate($vorschlag))))
            ->createOptionUsing(fn (array $data): int => self::anlegen($data));
    }

    /** @return list<\Filament\Schemas\Components\Component> */
    private static function formular(): array
    {
        $person = fn (Get $get): bool => $get('typ') !== 'organisation';

        return [
            Radio::make('typ')->label('Art')->inline()->live()->required()->columnSpanFull()
                ->options(['person' => 'Person', 'organisation' => 'Organisation']),
            Select::make('anrede')->label('Anrede')->options(['Frau' => 'Frau', 'Herr' => 'Herr', 'Person' => 'Person'])->placeholder('keine')
                ->visible($person),
            TextInput::make('vorname')->label('Vorname')->required()->maxLength(100)->visible($person),
            TextInput::make('nachname')->label('Nachname')->required()->maxLength(100)->live(onBlur: true)->visible($person),
            TextInput::make('name')->label('Name der Organisation')->required()->maxLength(200)->live(onBlur: true)
                ->visible(fn (Get $get): bool => ! $person($get))->placeholder('z. B. Grundschule am Park'),
            TextInput::make('email')->label('E-Mail-Adresse')->email()->maxLength(320),
            // Anschrift wie überall: dieselben Felder samt Adresssuche und Prüfung gegen das Verzeichnis wie in der
            // Partneransicht und bei „Neues Mitglied“ (Partnerformular, Analyse Dialoge 1.12.2026)
            Grid::make(4)->columnSpanFull()->statePath('anschrift')->schema(self::anschrift()),
            Hidden::make('vorhanden_id'),
            Html::make(fn (Get $get, Component $livewire): string => self::dublettenHinweis($get, $livewire))->columnSpanFull(),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $vorschlag
     * @return array<string, mixed>
     */
    public static function vorbelegung(?array $vorschlag): array
    {
        $organisation = (bool) ($vorschlag['organisation'] ?? false);
        $werte = ['typ' => $organisation ? 'organisation' : 'person', 'email' => self::text($vorschlag['email'] ?? null)];
        $name = self::text($vorschlag['name'] ?? null);
        if ($name === null) {
            return $werte;
        }
        if ($organisation) {
            return $werte + ['name' => $name];
        }

        return $werte + self::namensteile($name);
    }

    /**
     * Vor- und Nachname aus einem ganzen Namen. Banken liefern oft „MUSTER, ANNA“ in Großbuchstaben: Das Komma trennt
     * dann Nach- und Vorname, und die Schreibweise wird zu „Anna Muster“, damit man nicht alles neu tippen muss.
     *
     * @return array{vorname: ?string, nachname: string}
     */
    public static function namensteile(string $name): array
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        if ($name === mb_strtoupper($name)) {
            $name = mb_convert_case(mb_strtolower($name), MB_CASE_TITLE);
        }
        if (str_contains($name, ',')) {
            [$nachname, $vorname] = array_map('trim', explode(',', $name, 2));

            return ['vorname' => $vorname === '' ? null : $vorname, 'nachname' => $nachname];
        }

        return Benutzerkonten::namensteile($name);
    }

    /**
     * Vorschlag aus dem Kontoumsatz hinter einer Buchungszeile: Name der Gegenpartei (Kontoinhaber laut Bank).
     *
     * @return array{name: string}|null
     */
    public static function gegenpartei(mixed $buchungszeileId): ?array
    {
        if (blank($buchungszeileId)) {
            return null;
        }
        $name = DB::table('buchung_zeile as z')->join('buchung_kontoumsatz as bk', 'bk.buchung_id', '=', 'z.buchung_id')
            ->join('kontoumsatz as u', 'u.id', '=', 'bk.kontoumsatz_id')
            ->where('z.id', (int) $buchungszeileId)->whereNotNull('u.gegenpartei_name')->orderBy('u.id')->value('u.gegenpartei_name');

        return $name === null ? null : ['name' => (string) $name];
    }

    /** @param  array<string, mixed>  $data */
    private static function anlegen(array $data): int
    {
        // „Diesen nehmen“ im Dublettenhinweis: kein neuer Partner, das Suchfeld bekommt den vorhandenen
        if (filled($data['vorhanden_id'] ?? null)) {
            return (int) $data['vorhanden_id'];
        }

        // Ohne Ort keine Anschrift; sobald etwas anderes ausgefüllt ist, verlangt das Formular den Ort
        $werte = (array) ($data['anschrift'] ?? []);
        $ort = self::text($werte['ort'] ?? null);
        $anschrift = $ort === null ? null : ['strasse' => self::text($werte['strasse'] ?? null), 'hausnummer' => self::text($werte['hausnummer'] ?? null),
            'plz' => self::text($werte['plz'] ?? null), 'ort' => $ort, 'land' => self::text($werte['land'] ?? null) ?? 'DE'];
        $email = self::text($data['email'] ?? null);
        $heute = now()->toDateString();
        $verwaltung = app(Partnerverwaltung::class);

        try {
            return ($data['typ'] ?? 'person') === 'organisation'
                ? $verwaltung->organisationAnlegen($heute, ['name' => trim((string) $data['name'])], $anschrift, $email)
                : $verwaltung->personAnlegen($heute, ['anrede' => self::text($data['anrede'] ?? null), 'vorname' => trim((string) $data['vorname']),
                    'nachname' => trim((string) $data['nachname'])], null, $anschrift, $email);
        } catch (\DomainException $e) {
            // Regel des Dienstes verletzt: Fenster bleibt mit den Eingaben offen
            Notification::make()->danger()->title('Nicht angelegt')->body($e->getMessage())->send();

            throw new Halt;
        }
    }

    /**
     * Anschriftfelder aus dem Partnerformular, gekürzt aufs Nötige: ohne c/o und Adresszusatz (pflegt man in der
     * Partneransicht). Der Ort ist nur Pflicht, wenn überhaupt eine Anschrift angegeben wird.
     *
     * @return list<\Filament\Schemas\Components\Component>
     */
    private static function anschrift(): array
    {
        $felder = [];
        foreach (Partnerformular::felder(Merkmalsgruppe::Anschrift) as $feld) {
            $name = $feld->getName();
            if (in_array($name, ['c_o', 'adresszusatz'], true)) {
                continue;
            }
            $felder[] = match ($name) {
                'adresssuche' => $feld->columnSpanFull(),
                'strasse' => $feld->label('Straße (optional)')->columnSpan(2),
                'hausnummer' => $feld->label('Nr.'),
                'ort' => $feld->columnSpan(2)
                    ->required(fn (Get $get): bool => filled($get('strasse')) || filled($get('hausnummer')) || filled($get('plz'))),
                'land' => $feld->label('Land'),
                default => $feld,
            };
        }

        return $felder;
    }

    /**
     * Ähnliche Partner zum eingegebenen Namen, höchstens fünf, gleicher Vorname zuerst (wie Aufnahmedialog).
     * „Diesen nehmen“ setzt vorhanden_id und schickt das Fenster ab; anlegen() gibt dann den vorhandenen zurück.
     */
    private static function dublettenHinweis(Get $get, Component $livewire): string
    {
        $organisation = $get('typ') === 'organisation';
        $suchwort = trim((string) $get($organisation ? 'name' : 'nachname'));
        if (mb_strlen($suchwort) < 3) {
            return '';
        }
        $vorname = $organisation ? '' : mb_strtolower(trim((string) $get('vorname')));
        $treffer = Partner::suche(Partner::zumStichtag(now()->toDateString()), $suchwort)->limit(20)->get()
            ->sortByDesc(fn (Partner $p): bool => $vorname !== '' && str_contains(mb_strtolower((string) $p->anzeigename), $vorname))->take(5);
        if ($treffer->isEmpty()) {
            return '';
        }

        // Das Fenster ist eine Aktion in der Aktion: Der Index zeigt auf das innerste, gerade offene Fenster
        $pfad = 'mountedActions.'.(count((array) ($livewire->mountedActions ?? [])) - 1).'.data.vorhanden_id';
        $zeilen = '';
        foreach ($treffer as $p) {
            $zeilen .= '<li><span><b>'.e((string) $p->anzeigename).'</b> · Partner '.e((string) $p->partnernummer)
                .($p->ort ? ' · '.e((string) $p->ort) : '').'</span>'
                .'<button type="button" class="fu-dublette-knopf" x-on:click="$wire.set('.e((string) json_encode($pfad)).', '.(int) $p->id.', false); $wire.callMountedAction()">Diesen nehmen</button>'
                .'<a href="'.e(PartnerAnsicht::getUrl(['partner' => $p->id])).'" class="fu-dublette-link">ansehen</a></li>';
        }

        // Partnerlinks öffnen die Seitenleiste, das Fenster mit den Eingaben bleibt offen (Linkregel V11, 6.12.2026)
        return '<div class="fu-dublette" role="status" data-partnerpanel-liste data-partnerpanel-bereich><div class="fu-dublette-titel">Ähnliche Partner gibt es schon. Bitte prüfen, damit niemand doppelt angelegt wird:</div><ul>'.$zeilen.'</ul></div>';
    }

    private static function text(mixed $wert): ?string
    {
        $wert = trim((string) $wert);

        return $wert === '' ? null : $wert;
    }
}
