<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Betrieb\Mailpruefung;
use App\Einrichtung\Betriebsphase;
use App\Einrichtung\Einrichtungsassistent as Assistent;
use App\Einrichtung\Erstausstattung;
use App\Filament\Ablauf\Ablaufstand;
use App\Filament\Ablauf\Schritt;
use App\Filament\Ablauf\Schrittzustand;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Verwaltung;
use App\Filament\Concerns\MeldetRegelverstoesse;
use App\Filament\Dialogbreite;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Reitergruppe;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragssatzliste;
use App\Filament\Seiten\Kassenbuch\Geldkontenliste;
use App\Filament\Seiten\Kassenbuch\Geschaeftsjahrliste;
use App\Filament\Seiten\Kassenbuch\Kassenbuchformular;
use App\Filament\Seiten\Mitglieder\Adressabgleichliste;
use App\Filament\Seiten\Mitglieder\Mitgliedsartenliste;
use App\Filament\Seiten\Mitglieder\Partnerformular;
use App\Models\User;
use App\Support\Anzeige;
use App\Vereinsparameter\Parameteraenderungen;
use App\Vereinsparameter\Vereinsparameter;
use App\Vereinsparameter\Werttyp;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;

/**
 * Reiter „Einrichtungsassistent“: Schritt für Schritt durch die Einrichtung (Fachkonzept 5.12, 21.2, E-38).
 *
 * Die Seite pflegt nichts selbst. Jeder Schritt zeigt, ob die Daten stimmen (Dienst Einrichtungsassistent),
 * und verlinkt die Maske, in der sie gepflegt werden. Neu ist nur das Bestätigen der Pflichtparameter, die
 * noch die Plattform-Vorgabe tragen. Die Abnahme selbst bleibt auf ihrer eigenen Seite.
 */
final class Einrichtungsassistent extends Page
{
    use MeldetRegelverstoesse;

    /** Kurze Reiternamen für den Grunddaten-Dialog; die langen Titel stehen in der Schrittliste. */
    private const array KURZNAMEN = [
        'verein' => 'Verein', 'satzung' => 'Satzung', 'beitraege' => 'Beiträge', 'lastschrift' => 'Lastschrift',
        'kassenbuch' => 'Kassenbuch', 'funktionen' => 'Funktionen', 'freigaben' => 'Freigaben',
    ];

    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Einrichtungsassistent';

    protected static ?string $title = 'Einrichtungsassistent';

    protected static ?int $navigationSort = -1;

    /** Nach der Abnahme steht der Assistent nur noch im Zahnrad-Menü (25.11.2026) */
    public static function getNavigationGroup(): ?Reitergruppe
    {
        return app(Betriebsphase::class)->inEinrichtung() ? null : Reitergruppe::Einstellungen;
    }

    protected static ?string $slug = 'einrichtungsassistent';

    protected string $view = 'filament.seiten.einrichtungsassistent';

    public static function canAccess(): bool
    {
        return Gate::allows(Recht::VereinsparameterAendern->value)
            || Gate::allows(Recht::BenutzerVerwalten->value)
            || Gate::allows(Recht::EinrichtungAbnehmen->value);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $schritte = app(Assistent::class)->schritte();
        $pflicht = array_filter($schritte, fn (array $s): bool => $s['status'] !== Assistent::OPTIONAL && $s['schluessel'] !== 'abnahme');

        $inEinrichtung = app(Betriebsphase::class)->inEinrichtung();

        return [
            'inEinrichtung' => $inEinrichtung,
            'ablauf' => self::ablauf($schritte, $inEinrichtung),
            'schritte' => $schritte,
            'links' => array_combine(array_column($schritte, 'schluessel'), array_map(fn (array $s): array => $this->links($s['schluessel']), $schritte)),
            'erledigt' => count(array_filter($pflicht, fn (array $s): bool => $s['status'] === Assistent::ERLEDIGT)),
            'gesamt' => count($pflicht),
            'darfBestaetigen' => Gate::allows(Recht::VereinsparameterAendern->value) || Gate::allows(Recht::BenutzerVerwalten->value),
        ];
    }

    /**
     * Leiste mit allen Schritten (Baukasten „Ablauf“): erledigt oder offen aus den Daten, der erste
     * offene Pflichtschritt ist der aktuelle; optionale Schritte bleiben blass mit „(optional)“.
     *
     * @param  list<array<string, mixed>>  $schritte
     */
    private static function ablauf(array $schritte, bool $inEinrichtung): Ablaufstand
    {
        $leiste = [];
        $aktuell = null;
        foreach ($schritte as $i => $s) {
            $name = self::KURZNAMEN[$s['schluessel']] ?? match ($s['schluessel']) {
                'konten' => 'Konten', 'postfach' => 'Mail-Zugang', 'altdaten' => 'Altdaten', 'adressen' => 'Adressen', 'abnahme' => 'Abnahme',
                default => (string) $s['titel'],
            };
            $zustand = match (true) {
                $s['status'] === Assistent::ERLEDIGT => Schrittzustand::Erledigt,
                $aktuell === null && $s['status'] === Assistent::OFFEN && $inEinrichtung => Schrittzustand::Aktuell,
                default => Schrittzustand::Offen,
            };
            if ($zustand === Schrittzustand::Aktuell) {
                $aktuell = $i;
            }
            $leiste[] = new Schritt($name, $zustand, $s['status'] === Assistent::OPTIONAL ? '(optional)' : null);
        }

        return new Ablaufstand($leiste,
            naechster: ! $inEinrichtung ? null : ($aktuell === null
                ? 'Alle Pflichtschritte sind erledigt. Jetzt unter „Abnahme“ den Stand vorlegen.'
                : 'Schritt '.($aktuell + 1).' „'.$schritte[$aktuell]['titel'].'“: '.($schritte[$aktuell]['detail'] !== '' ? $schritte[$aktuell]['detail'] : $schritte[$aktuell]['hinweis'])),
            hinweis: $inEinrichtung ? 'Der Status ergibt sich aus den Daten selbst; hier gibt es nichts abzuhaken.'
                : 'Der Verein ist nicht mehr in Einrichtung. Der Assistent zeigt den heutigen Stand; Änderungen laufen über „Einrichtung“ mit den eingestellten Freigaben.');
    }

    /**
     * Die Masken eines Schritts. Die Parameter eines Bereichs liegen alle auf „Einrichtung“, gefiltert per Adresse.
     *
     * @return list<array{label: string, url: string}>
     */
    private function links(string $schluessel): array
    {
        $parameter = fn (string $bereich, ?string $label = null): array => [
            'label' => $label ?? $bereich, 'url' => Einrichtung::getUrl(['tableFilters' => ['bereich' => ['value' => $bereich]]]),
        ];
        $seite = fn (string $klasse, string $label): array => ['label' => $label, 'url' => $klasse::getUrl()];

        return match ($schluessel) {
            'verein' => [$parameter('Verein und Organisation', 'Vereinsdaten und Logo')],
            'satzung' => [$parameter('Mitglieder', 'Mitglieder'), $parameter('Gremien und Beschlüsse', 'Gremien und Beschlüsse'), $parameter('Anträge', 'Anträge')],
            'beitraege' => [$seite(Mitgliedsartenliste::class, 'Mitgliedsarten'), $seite(Beitragssatzliste::class, 'Beitragssätze'), $parameter('Beiträge', 'Beitragsparameter')],
            'lastschrift' => [$parameter('Lastschrift', 'Lastschriftparameter')],
            'kassenbuch' => [$seite(Geldkontenliste::class, 'Geldkonten'), $seite(Geschaeftsjahrliste::class, 'Geschäftsjahre'), $parameter('Kassenbuch', 'Kassenbuchparameter')],
            'funktionen' => [$parameter('Inventar'), $parameter('Veranstaltungen'), $parameter('Mitgliederportal', 'Portal')],
            'freigaben' => [$parameter('Freigaben')],
            'konten' => [$seite(Benutzer::class, 'Benutzer'), $seite(Rollen::class, 'Rollen')],
            'adressen' => [$seite(Adressabgleichliste::class, 'Adressabgleich')],
            'abnahme' => [$seite(Abnahme::class, 'Abnahme')],
            default => [],
        };
    }

    /**
     * Wie viele Felder dieses Reiters haben einen Prüffehler? Die Fehler stehen mit dem Pfad der Aktion im Fehlerpaket.
     *
     * @param  list<array{schluessel: string}>  $parameter
     */
    public function fehlerAufReiter(array $parameter): int
    {
        return $this->fehlerAufFeldern(array_map(fn (array $p): string => self::feldname($p['schluessel']), $parameter));
    }

    /** @param  list<string>  $namen */
    private function fehlerAufFeldern(array $namen): int
    {
        return count(array_filter(
            array_map(strval(...), array_keys($this->getErrorBag()->toArray())),
            fn (string $schluessel): bool => in_array(substr($schluessel, (int) strrpos($schluessel, '.') + 1), $namen, true),
        ));
    }

    /** Feldname im Formular: Schlüssel ohne Punkte, weil Punkte im Formularstatus Verschachtelung bedeuten. */
    private static function feldname(string $schluessel): string
    {
        return 'p_'.str_replace('.', '__', $schluessel);
    }

    /**
     * Alle Pflichtparameter in einem Formular: ein Reiter je Schritt, die Felder mit dem heutigen Wert vorbelegt,
     * oben ein gemeinsames „gilt ab“ und eine Grundlage. Geänderte Werte werden „festgelegt“, gleiche „bestätigt“.
     */
    public function grunddatenAction(): Action
    {
        $aendern = Recht::VereinsparameterAendern;

        return Action::make('grunddaten')->label('Grunddaten erfassen …')->icon('heroicon-o-pencil-square')
            ->recht($aendern)
            ->visible(fn (): bool => app(Betriebsphase::class)->inEinrichtung())
            ->modalHeading('Grunddaten des Vereins')
            ->modalDescription('Alle Pflichtparameter auf einen Blick: Werte prüfen oder ändern, einmal „gilt ab“ und Grundlage angeben. Unveränderte Werte gelten danach als bestätigt.')
            ->modalSubmitActionLabel('Speichern')
            ->modalWidth(Dialogbreite::BREIT)
            ->vorbelegen(function (): array {
                $daten = ['ab' => now()->toDateString()];
                foreach (app(Assistent::class)->grunddaten() as $gruppe) {
                    foreach ($gruppe['parameter'] as $p) {
                        $daten[self::feldname($p['schluessel'])] = Einrichtung::formularwert(Werttyp::from($p['werttyp']), $p['wert']);
                    }
                }

                foreach (app(Assistent::class)->briefangaben() as $p) {
                    $daten[self::feldname($p['schluessel'])] = $p['wert'];
                }
                $heute = now()->toDateString();
                $daten['ea_stimmberechtigt'] = true;
                $daten['ea_glaeubiger_id'] = app(Vereinsparameter::class)->wert('lastschrift.glaeubiger_id', $heute);
                $daten['ea_name_bei_bank'] = app(Vereinsparameter::class)->wert('lastschrift.name_bei_bank', $heute);

                return $daten;
            })
            ->schema(fn (): array => [
                Grid::make(3)->schema([
                    Partnerformular::ab()->erlaeuterung('Erster Tag, an dem die Werte gelten. Üblich: heute oder der Beginn des Geschäftsjahres.'),
                    TextInput::make('grundlage')->label('Grundlage')->required()->maxLength(300)
                        ->placeholder('z. B. Satzung vom 17.05.2018, Vorstandsbeschluss vom 20.11.2026')
                        ->erlaeuterung('Pflicht: Woraus ergeben sich die Werte?'),
                    TextInput::make('kommentar')->label('Kommentar'),
                ]),
                Tabs::make('gruppen')->vertical()->tabs(array_merge(array_map(
                    fn (array $gruppe): Tab => Tab::make(self::KURZNAMEN[$gruppe['schluessel']] ?? $gruppe['titel'])
                        // Fehler auf einem anderen Reiter sind sonst unsichtbar: der Reiter zeigt ihre Zahl in Rot
                        ->badge(fn (): ?int => $this->fehlerAufReiter($gruppe['parameter']) ?: null)
                        ->badgeColor('danger')
                        ->schema([Grid::make(3)->schema([
                            ...array_map(
                                fn (array $p) => Einrichtung::wertfeld($p, self::feldname($p['schluessel']), $p['bezeichnung'])
                                    ->erlaeuterung($p['erklaerung']),
                                $gruppe['parameter'],
                            ),
                        ])]),
                    app(Assistent::class)->grunddaten(),
                ), $this->ausstattungsreiter(), [$this->briefreiter()])),
            ])
            ->action(function (array $data): void {
                $werte = [];
                foreach (app(Assistent::class)->grunddaten() as $gruppe) {
                    foreach ($gruppe['parameter'] as $p) {
                        $werte[$p['schluessel']] = Einrichtung::eingabewert(Werttyp::from($p['werttyp']), $data[self::feldname($p['schluessel'])] ?? null, (array) $p['leitplanken']);
                    }
                }
                $ergebnis = null;
                $angelegt = [];
                $ok = $this->regelnBeachten(function () use ($data, $werte, &$ergebnis, &$angelegt): void {
                    // Alles oder nichts: Scheitert eine Angabe (z. B. ein Logo, das kein Bild ist), bleibt nichts geschrieben
                    DB::transaction(function () use ($data, $werte, &$ergebnis, &$angelegt): void {
                        $this->briefangabenSpeichern($data);
                        $ergebnis = app(Assistent::class)->grunddatenSpeichern(
                            (int) Auth::id(), $werte, (string) $data['ab'], (string) $data['grundlage'], $data['kommentar'] ?? null,
                        );
                        // Zuletzt: Das erste Geschäftsjahr braucht das Startjahr und den Jahresbeginn, die oben gerade gespeichert sind
                        if (filled($data['ea_vorverlegen'] ?? null)) {
                            $verlegt = app(Erstausstattung::class)->vorverlegen((int) Auth::id(), (string) $data['ea_vorverlegen'], (string) $data['grundlage']);
                            $angelegt = $verlegt === [] ? [] : ['Beginn vorverlegt auf '.Anzeige::datum((string) $data['ea_vorverlegen'])];
                        }
                        $angelegt = [...$angelegt, ...app(Erstausstattung::class)->anlegen((int) Auth::id(), $this->ausstattungsdaten($data), (string) $data['ab'], (string) $data['grundlage'])];
                    });
                });
                if ($ok && $ergebnis !== null) {
                    Notification::make()->success()->title('Grunddaten gespeichert')
                        ->body("{$ergebnis['geaendert']} geändert, {$ergebnis['bestaetigt']} bestätigt.".($angelegt === [] ? '' : ' Angelegt: '.implode(', ', $angelegt).'.'))->send();
                }
            });
    }

    /**
     * Die beiden Reiter der Erstausstattung. Was es schon gibt, wird nicht noch einmal angeboten.
     *
     * @return list<Tab>
     */
    private function ausstattungsreiter(): array
    {
        $da = app(Erstausstattung::class)->vorhanden();
        $betrag = fn (string $name, string $label): TextInput => Kassenbuchformular::betragFeld($name, $label)->required(false);
        $hinweis = fn (string $text): Text => Text::make($text)->columnSpanFull();

        $beitrag = Tab::make('Mitgliedsart & Beitrag')
            ->badge(fn (): ?int => $this->fehlerAufFeldern(['ea_mitgliedsart', 'ea_mindestbeitrag', 'ea_vorschlag', 'ea_vorverlegen']) ?: null)->badgeColor('danger')
            ->schema([Grid::make(3)->schema($da['mitgliedsart'] ? [$hinweis('Es gibt schon eine Mitgliedsart. Weitere und die Beitragssätze pflegst du unter Mitglieder › Mitgliedsarten und Beiträge & Lastschrift › Beitragssätze.'),
                DatePicker::make('ea_vorverlegen')->label('Beginn vorverlegen auf')
                    ->erlaeuterung('Optional. Mitgliedsart, Beitragsart und Beitragssatz gelten dann schon ab diesem Tag, zum Beispiel ab dem frühesten Eintritt der Altdaten. Werte und Grundlage bleiben, nur der Beginn rückt vor.')] : [
                        TextInput::make('ea_mitgliedsart')->label('Mitgliedsart')->maxLength(100)->placeholder('z. B. Ordentliches Mitglied')
                            ->erlaeuterung('Die erste Mitgliedsart, beitragspflichtig. Leer lassen, wenn sie später (oder durch die Altdatenübernahme) angelegt wird.'),
                        $betrag('ea_mindestbeitrag', 'Mindestbeitrag je Jahr (€)')->placeholder('z. B. 10,22')
                            ->erlaeuterung('Der Jahresbeitrag ist frei ab diesem Betrag; er steht als Beitragssatz „Mitgliedsbeitrag“ ab dem „Gilt ab“ oben.'),
                        $betrag('ea_vorschlag', 'Vorschlag im Aufnahmeformular (€)')->placeholder('optional')
                            ->erlaeuterung('Dieser Betrag ist im Aufnahmeformular vorbelegt. Er darf nicht unter dem Mindestbeitrag liegen.'),
                        Toggle::make('ea_stimmberechtigt')->label('Stimmberechtigt in der Mitgliederversammlung'),
                    ])]);

        $bank = Tab::make('Bank & Lastschrift')
            ->badge(fn (): ?int => $this->fehlerAufFeldern(['ea_glaeubiger_id', 'ea_name_bei_bank', 'ea_konto', 'ea_iban', 'ea_bic', 'ea_bank', 'ea_saldo', 'ea_nachweis']) ?: null)->badgeColor('danger')
            ->schema([Grid::make(3)->schema([
                TextInput::make('ea_glaeubiger_id')->label('Gläubiger-ID')->maxLength(35)->placeholder('DE98ZZZ09999999999')
                    ->erlaeuterung('Von der Bundesbank. Fundus prüft die Prüfziffer. Nötig vor dem ersten Lastschrifteinzug.'),
                TextInput::make('ea_name_bei_bank')->label('Vereinsname wie bei der Bank')->maxLength(70)
                    ->erlaeuterung('So steht der Verein bei der Bank im Lastschriftvertrag (höchstens 70 Zeichen).'),
                ...($da['geldkonto'] ? [$hinweis('Es gibt schon ein Geldkonto. Weitere Konten pflegst du unter Kassenbuch › Geldkonten.')] : [
                    TextInput::make('ea_konto')->label('Geldkonto (Bezeichnung)')->maxLength(100)->placeholder('z. B. Girokonto Sparkasse')
                        ->erlaeuterung('Das erste Girokonto des Vereins. Leer lassen, wenn es später angelegt wird.'),
                    TextInput::make('ea_iban')->label('IBAN')->maxLength(40),
                    TextInput::make('ea_bic')->label('BIC')->maxLength(11),
                    TextInput::make('ea_bank')->label('Bank')->maxLength(100),
                    ...($da['geschaeftsjahr'] ? [] : [
                        $betrag('ea_saldo', 'Eröffnungssaldo (€)')
                            ->erlaeuterung('Kontostand zum Beginn des ersten Geschäftsjahres. Das erste Geschäftsjahr entsteht aus dem Startjahr des Kassenbuchs.'),
                        TextInput::make('ea_nachweis')->label('Nachweis zum Saldo')->maxLength(200)->placeholder('z. B. Kontoauszug zum 31.12.2026'),
                    ]),
                ]),
            ])]);

        return [$beitrag, $bank];
    }

    /**
     * Die Angaben der Erstausstattung aus dem Formular, im Format des Dienstes (Beträge als Dezimaltext mit Punkt).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function ausstattungsdaten(array $data): array
    {
        $betrag = fn (string $name): string => filled($data[$name] ?? null) ? Kassenbuchformular::betragLesen($data[$name]) : '';

        return [
            'mitgliedsart' => $data['ea_mitgliedsart'] ?? '', 'stimmberechtigt' => (bool) ($data['ea_stimmberechtigt'] ?? true),
            'mindestbeitrag' => $betrag('ea_mindestbeitrag'), 'vorschlagsbeitrag' => $betrag('ea_vorschlag'),
            'glaeubiger_id' => $data['ea_glaeubiger_id'] ?? '', 'name_bei_bank' => $data['ea_name_bei_bank'] ?? '',
            'konto_bezeichnung' => $data['ea_konto'] ?? '', 'iban' => $data['ea_iban'] ?? '', 'bic' => $data['ea_bic'] ?? '', 'bank' => $data['ea_bank'] ?? '',
            'saldo' => $betrag('ea_saldo'), 'saldo_nachweis' => $data['ea_nachweis'] ?? '',
        ];
    }

    /** Reiter mit den freiwilligen Angaben für Briefkopf und Fußzeile, dazu das Logo. */
    private function briefreiter(): Tab
    {
        $angaben = app(Assistent::class)->briefangaben();

        return Tab::make('Briefkopf & Logo')
            ->badge(fn (): ?int => $this->fehlerAufReiter($angaben) ?: null)
            ->badgeColor('danger')
            ->schema([Grid::make(3)->schema([
                Einrichtung::wertfeld(['werttyp' => Werttyp::VerweisDokument->value, 'leitplanken' => []], 'wert', 'Vereinslogo')
                    ->required(false)->columnSpanFull(),
                ...array_map(function (array $p) {
                    $lang = (int) ($p['leitplanken']['max_laenge'] ?? 0) > 1000;
                    $feld = $lang
                        ? Textarea::make(self::feldname($p['schluessel']))->label($p['bezeichnung'])->rows(3)->maxLength((int) $p['leitplanken']['max_laenge'])->columnSpanFull()
                        : Einrichtung::wertfeld($p, self::feldname($p['schluessel']), $p['bezeichnung'])->required(false);

                    return $feld->erlaeuterung($p['erklaerung']);
                }, $angaben),
            ])]);
    }

    /**
     * Logo und freiwillige Angaben speichern; leere Felder und unveränderte Werte lassen den Stand, wie er ist.
     *
     * @param  array<string, mixed>  $data
     */
    private function briefangabenSpeichern(array $data): void
    {
        $dienst = app(Parameteraenderungen::class);
        $grundlage = trim((string) $data['grundlage']);
        $kommentar = $data['kommentar'] ?? null;

        if (filled($data['wert'] ?? null)) {
            $dokument = Einrichtung::bildAblegen(['bezeichnung' => 'Vereinslogo'], $data);
            $dienst->aendern((int) Auth::id(), 'verein.logo', (string) $data['ab'], $dokument, $grundlage, $kommentar);
        }
        foreach (app(Assistent::class)->briefangaben() as $p) {
            $neu = trim((string) ($data[self::feldname($p['schluessel'])] ?? ''));
            if ($neu !== '' && $neu !== (string) $p['wert']) {
                $dienst->aendern((int) Auth::id(), $p['schluessel'], (string) $data['ab'], $neu, $grundlage, $kommentar);
            }
        }
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [$this->grunddatenAction(), $this->bestaetigenAction()->name('alleBestaetigen')->label('Alle offenen bestätigen …')->size('md')->color('primary')
            ->arguments(['schritt' => '*'])
            ->visible(fn (): bool => app(Betriebsphase::class)->inEinrichtung())];
    }

    /**
     * Mail-Zugang prüfen (Schritt „Mail-Zugang“, 19.11.2026): Versand (SMTP), Vereinspostfach (IMAP) und auf
     * Wunsch eine Testmail. Die Testmail geht nur an die eigene Adresse des angemeldeten Kontos; ein anderer
     * Empfänger lässt sich nicht eingeben (App\Betrieb\Mailpruefung).
     */
    public function mailTestenAction(): Action
    {
        $eigene = fn (): string => (string) Auth::user()?->email;

        return Action::make('mailTesten')->label('Verbindung testen …')->icon('heroicon-o-signal')->size('xs')->color('gray')
            ->modalHeading('Mail-Verbindung testen')
            ->modalDescription('Prüft die Anmeldung am Versandserver (SMTP) und am Vereinspostfach (IMAP) mit den Angaben aus der .env. Gespeichert wird nichts.')
            ->modalSubmitActionLabel('Jetzt testen')
            ->modalWidth(Dialogbreite::SCHMAL)
            ->schema([
                Toggle::make('testmail')->default(true)
                    ->label(fn (): string => 'Testmail an mich senden ('.$eigene().')')
                    ->erlaeuterung('Die Testmail geht nur an die E-Mail-Adresse deines eigenen Kontos, nie an andere Empfänger.'),
            ])
            ->action(function (array $data): void {
                $pruefung = app(Mailpruefung::class);
                $ergebnisse = [$pruefung->versand(), $pruefung->postfach()];
                $user = Auth::user();
                if (($data['testmail'] ?? false) && $user instanceof User && $ergebnisse[0]['status'] !== Mailpruefung::FEHLER) {
                    $ergebnisse[] = $pruefung->testmail($user);
                }
                $fehler = array_filter($ergebnisse, fn (array $e): bool => $e['status'] === Mailpruefung::FEHLER);
                $zeichen = [Mailpruefung::OK => '✔', Mailpruefung::FEHLER => '✖', Mailpruefung::AUS => '○'];
                Notification::make()
                    ->title($fehler === [] ? 'Mail-Verbindung geprüft' : 'Mail-Verbindung mit Fehlern')
                    ->status($fehler === [] ? 'success' : 'danger')
                    ->body(implode('<br>', array_map(fn (array $e): string => $zeichen[$e['status']].' '.e($e['text']), $ergebnisse)))
                    ->persistent()
                    ->send();
            });
    }

    /** Pflichtparameter eines Schritts bestätigen; der Knopf in der Zeile öffnet diese Aktion mit dem Schritt als Argument. */
    public function bestaetigenAction(): Action
    {
        $aendern = Recht::VereinsparameterAendern;

        return Action::make('bestaetigen')->label('Bestätigen …')->icon('heroicon-o-check-circle')->size('xs')
            ->recht($aendern)
            ->modalHeading('Pflichtparameter bestätigen')
            ->modalSubmitActionLabel('Bestätigen')
            ->modalWidth(Dialogbreite::NORMAL)
            ->schema(fn (array $arguments): array => [
                Text::make(new HtmlString($this->liste($this->schluesselAus($arguments)))),
                Gueltigkeitsfelder::ab()->default(now()->toDateString())
                    ->erlaeuterung('Erster Tag, an dem der Verein den Wert als seinen bestätigt. Üblich: heute.'),
                TextInput::make('grundlage')->label('Grundlage')->required()->maxLength(300)
                    ->placeholder('z. B. Satzung vom 17.05.2018 oder Vorstandsbeschluss vom 20.11.2026')
                    ->erlaeuterung('Pflicht: Woraus ergibt sich, dass diese Werte für den Verein stimmen?'),
                Begruendungsfeld::kommentar(),
            ])
            ->action(function (array $data, array $arguments): void {
                $anzahl = 0;
                $ok = $this->regelnBeachten(function () use ($data, $arguments, &$anzahl): void {
                    $anzahl = app(Assistent::class)->bestaetigen(
                        (int) Auth::id(), $this->schluesselAus($arguments), (string) $data['ab'], (string) $data['grundlage'], $data['kommentar'] ?? null,
                    );
                });
                if ($ok) {
                    Notification::make()->success()->title("{$anzahl} Pflichtparameter bestätigt")->send();
                }
            });
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<string>
     */
    private function schluesselAus(array $arguments): array
    {
        $alle = [];
        foreach (app(Assistent::class)->schritte() as $s) {
            if ($s['schluessel'] === ($arguments['schritt'] ?? null)) {
                return $s['bestaetigbar'];
            }
            $alle = [...$alle, ...$s['bestaetigbar']];
        }

        // „*“: alle offenen Pflichtparameter aller Schritte mit einem gemeinsamen „gilt ab“ und einer Grundlage
        return ($arguments['schritt'] ?? null) === '*' ? $alle : [];
    }

    /** @param  list<string>  $schluessel */
    private function liste(array $schluessel): string
    {
        $zeilen = app(Assistent::class)->bestaetigbare($schluessel);
        if ($zeilen === []) {
            return '<em>Nichts zu bestätigen.</em>';
        }
        $html = '<table style="width:100%;border-collapse:collapse;font-size:.85rem">';
        foreach ($zeilen as $z) {
            $wert = is_bool($z['wert']) ? ($z['wert'] ? 'ja' : 'nein') : (is_array($z['wert']) ? implode(', ', $z['wert']) : (string) $z['wert']);
            $html .= '<tr><td style="padding:.15rem .4rem;border-bottom:1px solid #8884">'.e($z['bezeichnung']).'</td>'
                .'<td style="padding:.15rem .4rem;border-bottom:1px solid #8884;font-weight:600">'.e($wert).'</td></tr>';
        }

        return $html.'</table><p style="font-size:.8rem;opacity:.75;margin-top:.4rem">Die Werte bleiben unverändert; bestätigt wird, dass sie für den Verein gelten. Abweichende Werte vorher über „Parameter“ ändern.</p>';
    }
}
