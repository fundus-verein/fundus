<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Einrichtung\Abnahmeschritt;
use App\Einrichtung\Betriebsphase;
use App\Einrichtung\Einrichtungsstand;
use App\Einrichtung\Zuruecksetzen;
use App\Filament\Ablauf\Ablaufstand;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Verwaltung;
use App\Filament\Concerns\MeldetRegelverstoesse;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Reitergruppe;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;

/**
 * Reiter „Abnahme“: Status- und Konfigurationsübersicht der Einrichtung (Fachkonzept 5.12, 21.2, E-38).
 *
 * Solange der Verein „in Einrichtung“ ist, richtet der Administrator allein ein. Hier sieht der Vorstand, was
 * eingestellt ist (Parameter, Freigabe-Schalter, Konten und Rollen, Prüfpunkte), und nimmt es ab. Der Administrator legt den
 * Stand vor; abnehmen kann nur ein anderes Konto (im Ein-Personen-Betrieb das Fachkonto derselben Person, E-40) mit dem Recht „Einrichtung abnehmen“ und nur genau den vorgelegten
 * Stand. Danach zeigt die Seite den abgenommenen Stand als Nachweis. Zurücksetzen gibt es nur in der Einrichtung.
 */
final class Abnahme extends Page
{
    use MeldetRegelverstoesse;
    use ZeigtZaehler;

    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Abnahme';

    protected static ?string $title = 'Abnahme der Einrichtung';

    protected static ?int $navigationSort = 1;

    /** Nach der Abnahme nur noch zum Nachlesen, im Zahnrad-Menü (25.11.2026) */
    public static function getNavigationGroup(): ?Reitergruppe
    {
        return app(Betriebsphase::class)->inEinrichtung() ? null : Reitergruppe::Einstellungen;
    }

    protected static ?string $slug = 'abnahme';

    protected string $view = 'filament.seiten.abnahme';

    /** Je Aufruf erhoben, siehe vorlageAktuell(); nach Vorlegen oder Zurücksetzen neu. */
    private ?bool $aktuell = null;

    public static function canAccess(): bool
    {
        return Gate::allows(Recht::VereinsparameterAendern->value)
            || Gate::allows(Recht::BenutzerVerwalten->value)
            || Gate::allows(Recht::EinrichtungAbnehmen->value);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $phase = app(Betriebsphase::class);
        $inEinrichtung = $phase->inEinrichtung();
        $vorlage = $phase->offeneVorlage();
        $verlauf = $phase->verlauf();

        if ($inEinrichtung) {
            $stand = app(Einrichtungsstand::class)->erheben();
            $abgenommen = null;
        } else {
            // Nach der Abnahme gilt der abgenommene Stand als Nachweis, nicht der heutige
            $abgenommen = collect($verlauf)->firstWhere('art', 'abgenommen');
            $stand = $abgenommen === null ? null : json_decode((string) DB::scalar(
                "select v.stand from betriebsphase a join betriebsphase v on v.id = a.vorlage_id where a.art = 'abgenommen'",
            ), true);
        }

        $aktuell = $inEinrichtung ? $this->vorlageAktuell() : ($vorlage !== null);

        $schritt = app(Abnahmeschritt::class)->naechster($vorlage === null ? null : $aktuell);

        return [
            'inEinrichtung' => $inEinrichtung,
            'ablauf' => self::ablauf($schritt, $vorlage, $abgenommen !== null),
            'stand' => $stand,
            'vorlage' => $vorlage,
            'abgenommen' => $abgenommen,
            'verlauf' => $verlauf,
            'aktuell' => $aktuell,
        ];
    }

    /**
     * Die drei Schritte bis zur Abnahme im Baukasten „Ablauf“; Text und Namen aus Abnahmeschritt.
     * Nach der Abnahme sind alle erledigt; ohne Abnahme (alte Installation) gibt es keine Leiste.
     *
     * @param  array{schritt: int, text: string, veraltet: bool, abgelehnt: ?string, wer: list<string>}|null  $schritt
     */
    private static function ablauf(?array $schritt, ?\stdClass $vorlage, bool $abgenommen): ?Ablaufstand
    {
        $namen = ['Einrichten', 'Vorlegen (Administration)', 'Abnehmen (Vorsitz oder Stellvertretung)'];
        if ($schritt === null) {
            return $abgenommen ? Ablaufstand::linear($namen, count($namen)) : null;
        }
        $wartet = $schritt['schritt'] === Abnahmeschritt::ABNEHMEN && $vorlage !== null
            ? Ablaufstand::wartetAufZweitePerson((string) $vorlage->durch_name, (int) $vorlage->durch === (int) auth()->id())
            : null;

        return Ablaufstand::linear($namen, $schritt['schritt'] - 1, naechster: $schritt['text'], wartet: $wartet,
            hinweis: $schritt['abgelehnt'] === null ? null : 'Grund der Ablehnung: '.$schritt['abgelehnt']);
    }

    /** Gilt die offene Vorlage noch (heutiger Stand = vorgelegter Stand)? Je Aufruf einmal erhoben, das kostet. */
    private function vorlageAktuell(): bool
    {
        if ($this->aktuell === null) {
            $vorlage = app(Betriebsphase::class)->offeneVorlage();
            $stand = app(Einrichtungsstand::class);
            $this->aktuell = $vorlage !== null && $vorlage->stand_hash === $stand->pruefsumme($stand->erheben());
        }

        return $this->aktuell;
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        $phase = app(Betriebsphase::class);
        $inEinrichtung = $phase->inEinrichtung();
        if (! $inEinrichtung) {
            return [];
        }
        $darfEinrichten = Gate::allows(Recht::VereinsparameterAendern->value) || Gate::allows(Recht::BenutzerVerwalten->value);
        $darfAbnehmen = Gate::allows(Recht::EinrichtungAbnehmen->value);
        $vorlage = $phase->offeneVorlage();
        $selbstVorgelegt = $vorlage !== null && (int) $vorlage->durch === (int) Auth::id();
        // Nur der Knopf für den nächsten Schritt ist farbig, damit klar ist, was jetzt dran ist
        $abnehmenDran = $vorlage !== null && ! $selbstVorgelegt && $darfAbnehmen;

        return [
            Action::make('vorlegen')->label($vorlage === null ? 'Zur Abnahme vorlegen' : 'Neu vorlegen')->icon('heroicon-o-paper-airplane')
                ->color($darfEinrichten && ! $this->vorlageAktuell() ? 'primary' : 'gray')
                ->disabled(! $darfEinrichten)
                ->tooltip($darfEinrichten ? null : 'Vorlegen darf, wer Vereinsparameter ändern oder Benutzer verwalten darf.')
                ->requiresConfirmation()
                ->modalDescription('Der heutige Stand wird eingefroren und dem Vorstand zur Abnahme gezeigt. Änderungen danach machen die Vorlage ungültig; dann legst du neu vor.')
                ->action(function (): void {
                    $this->regelnBeachten(function (): void {
                        app(Betriebsphase::class)->vorlegen((int) Auth::id());
                        $this->aktuell = null;
                        Notification::make()->success()->title('Zur Abnahme vorgelegt')->send();
                    });
                }),
            Action::make('abnehmen')->label('Abnehmen')->icon('heroicon-o-check-badge')->color($abnehmenDran ? 'success' : 'gray')
                ->disabled(! $darfAbnehmen || $vorlage === null || $selbstVorgelegt)
                ->tooltip(match (true) {
                    ! $darfAbnehmen => 'Abnehmen darf, wer das Recht „Einrichtung abnehmen“ hat (Vorsitz, Stellvertretung).',
                    $vorlage === null => 'Der Administrator muss den Stand zuerst vorlegen.',
                    $selbstVorgelegt => 'Abnehmen muss ein anderes Konto als das, das vorgelegt hat. Im Ein-Personen-Betrieb ist das dein Fachkonto.',
                    default => null,
                })
                ->schema([
                    Textarea::make('grundlage')->label('Grundlage')->required()->rows(2)->maxLength(500)
                        ->erlaeuterung('Zum Beispiel „Vorstandsbeschluss vom 20.11.2026“. Sie steht dauerhaft im Nachweis.'),
                ])
                ->endgueltig()->modalDescription('Mit der Abnahme gilt der Normalbetrieb: Die eingestellten Freigaben greifen, das Änderungsprotokoll ist festgeschrieben, Zurücksetzen ist nicht mehr möglich. Das lässt sich nicht rückgängig machen.')
                ->action(function (array $data): void {
                    $this->regelnBeachten(function () use ($data): void {
                        app(Betriebsphase::class)->abnehmen((int) Auth::id(), (string) $data['grundlage']);
                        Notification::make()->success()->title('Einrichtung abgenommen')->body('Ab jetzt gilt der Normalbetrieb.')->send();
                    });
                }),
            Action::make('ablehnen')->label('Ablehnen')->icon('heroicon-o-x-circle')->color('gray')
                ->disabled(! $darfAbnehmen || $vorlage === null || $selbstVorgelegt)
                ->schema([
                    Begruendungsfeld::grund()->maxLength(500),
                ])
                ->action(function (array $data): void {
                    $this->regelnBeachten(function () use ($data): void {
                        app(Betriebsphase::class)->ablehnen((int) Auth::id(), (string) $data['grund']);
                        $this->aktuell = null;
                        Notification::make()->success()->title('Abnahme abgelehnt')->send();
                    });
                }),
            Action::make('zuruecksetzen')->label('Zurücksetzen …')->icon('heroicon-o-trash')->color('danger')
                ->disabled(! $darfEinrichten)
                ->tooltip($darfEinrichten ? null : 'Zurücksetzen darf, wer Vereinsparameter ändern oder Benutzer verwalten darf.')
                ->modalHeading('Einrichtung zurücksetzen')
                ->modalSubmitActionLabel('Unwiderruflich löschen')
                ->schema([
                    Select::make('umfang')->label('Was löschen?')->required()->live()
                        ->options([
                            Zuruecksetzen::MITGLIEDERDATEN => 'Nur die Mitgliederdaten (Personen und alles, was daran hängt)',
                            Zuruecksetzen::ALLES => 'Alles (Daten und Einstellungen; Konten, Rollen und Kataloge bleiben)',
                        ]),
                    Text::make(fn (Get $get): HtmlString => $this->vorschau($get('umfang'))),
                    TextInput::make('bestaetigung')->label('Zur Sicherheit „'.Zuruecksetzen::BESTAETIGUNG.'“ eintippen')->required(),
                ])
                ->modalDescription('Gelöscht wird ohne Spur, auch das Änderungsprotokoll. Das geht nur in der Einrichtung und lässt sich nicht rückgängig machen.')
                ->action(function (array $data): void {
                    $this->regelnBeachten(function () use ($data): void {
                        app(Zuruecksetzen::class)->ausfuehren((int) Auth::id(), (string) $data['umfang'], (string) $data['bestaetigung']);
                        $this->aktuell = null;
                        Notification::make()->success()->title('Zurückgesetzt')->send();
                    });
                }),
        ];
    }

    private function vorschau(?string $umfang): HtmlString
    {
        if (! in_array($umfang, [Zuruecksetzen::MITGLIEDERDATEN, Zuruecksetzen::ALLES], true)) {
            return new HtmlString('');
        }
        $zeilen = app(Zuruecksetzen::class)->vorschau($umfang);
        if ($zeilen === []) {
            return new HtmlString('<em>Es gibt nichts zu löschen.</em>');
        }
        $teile = array_map(fn (array $z): string => e($z['tabelle']).' ('.$z['zeilen'].')', $zeilen);

        return new HtmlString('<small>Betroffen: '.implode(', ', $teile).'</small>');
    }
}
