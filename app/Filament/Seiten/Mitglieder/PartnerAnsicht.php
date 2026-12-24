<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Beitraege\Beitragsvereinbarungen;
use App\Beitraege\Mitgliedskonto;
use App\Datenschutz\Verarbeitungssperren;
use App\Dokumente\Sichtbarkeit;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Mitglieder;
use App\Filament\Concerns\HatStichtag;
use App\Filament\Concerns\MeldetRegelverstoesse;
use App\Filament\Concerns\ZeigtKorrespondenz;
use App\Filament\Concerns\ZeigtMailvorschau;
use App\Filament\Concerns\ZeigtPdf;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragslaufseite;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragsvereinbarungsliste;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Filament\Tabelle\Blaetterliste;
use App\Filament\Tastatur;
use App\Filament\Wiedervorlagedialog;
use App\Gruppen\Gruppen;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Lastschrift\Vorabankuendigungen;
use App\Merkmale\Merkmale;
use App\Merkmale\Merkmalswerte;
use App\Models\Dokument;
use App\Models\Partner;
use App\Models\Protokolleintrag;
use App\Partner\Anschriftenart;
use App\Partner\Dublettensuche;
use App\Partner\Merkmalsgruppe;
use App\Partner\Notizen;
use App\Partner\Partnerauskunft;
use App\Partner\Partnerrollen;
use App\Partner\Partnertyp;
use App\Partner\Partnerverwaltung;
use App\Partner\Zusammenfuehrung;
use App\Portal\Portalstatus;
use App\Portal\Portalzugang;
use App\Protokoll\Erfassung;
use App\Protokoll\Protokollsuche;
use App\Protokoll\Protokollzeile;
use App\Protokoll\Protokollzeilen;
use App\Protokoll\Zugriffe;
use App\Support\Anzeige;
use App\Wiedervorlagen\Bezug;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * Ansicht eines Partners: je Merkmalsgruppe der Wert zum Stichtag und der ganze Verlauf
 * (Fachkonzept 5.3). Hier wird auch geändert, und zwar immer mit einer der drei Grundoperationen:
 *
 *   „Ändern ab …“   neuer Wert ab einem Datum (Umzug, Heirat); vorher bleibt alles, wie es war
 *   „Korrigieren“   ein gespeicherter Wert war falsch; Kommentar ist Pflicht
 *   „Beenden ab …“  ab einem Datum gilt nichts mehr (nicht beim Namen)
 *
 * Nicht im Menü; man kommt aus der Partnerliste hierher (?partner=ID).
 */
final class PartnerAnsicht extends Page
{
    use Bankschritte;
    use Beitragsschritte;
    use HatStichtag;
    use Kommunikationsschritte;
    use MeldetRegelverstoesse;
    use Merkmalsschritte;
    use Mitgliedschaftsschritte;
    use NurEigeneArgumente;
    use Spendenschritte;
    use ZeigtKorrespondenz;
    use ZeigtMailvorschau;
    use ZeigtPdf;

    protected static ?string $cluster = Mitglieder::class;

    protected static ?string $slug = 'partner/ansicht';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.seiten.partner-ansicht';

    /** So viele Protokolleinträge liest der Reiter „Änderungen“; alles Weitere steht in Verwaltung › Änderungsprotokoll */
    public const int PROTOKOLL_ZEILEN = 100;

    /** Fest nach dem Öffnen: mount() prüft die Verarbeitungssperre nur für diesen Partner */
    #[Locked]
    #[Url]
    public ?int $partner = null;

    /** Offener Reiter der Ansicht (18.11.2026, seit 26.11.2026 mit „Übersicht“); in der Adresse, damit Neuladen ihn behält */
    #[Url]
    public string $reiter = 'uebersicht';

    /**
     * Volle IBAN in der Übersicht zeigen? Sonst gekürzt „DE89 … 3000“ (26.11.2026): Seit Bankdaten im ersten Reiter
     * stehen, zählt erst der Klick auf „IBAN zeigen“ als Ansicht der Bankdaten im Zugriffsprotokoll (18.1), nicht schon
     * jedes Öffnen eines Partners. Bewusst nicht in der Adresse, damit ein geteilter Link die IBAN nicht offenlegt.
     */
    #[Locked]
    public bool $ibanVoll = false;

    /**
     * Im Seitenpanel einer Liste geöffnet (Partnerpanel, 30.11.2026): ohne Seitenleiste, Titelleiste und Reiter des
     * Bereichs, damit nur der Partner zu sehen ist. Einbetten erlaubt PartnerEinbetten.
     */
    #[Url]
    public bool $eingebettet = false;

    /** Aus welcher Liste die Seite geöffnet wurde (mitglieder, partner): Dann blättern ‹ › und die Tasten ← / → darin */
    #[Url]
    public ?string $liste = null;

    protected function korrespondenzPartner(): int
    {
        return (int) $this->partner;
    }

    public static function canAccess(): bool
    {
        return Gate::allows(Recht::MitgliederSehen->value);
    }

    public function mount(): void
    {
        abort_if($this->partner === null || app(Partnerauskunft::class)->partner($this->partner) === null, 404);
        // Gesperrte Daten (Art. 18) sehen nur Kasse und Datenschutz (17.3)
        abort_if(! Verarbeitungssperren::sichtbar() && app(Verarbeitungssperren::class)->umfang($this->partner, now()->toDateString()) === 'alles', 403);
        // Alte Links (?reiter=stammdaten, mitgliedschaft, beitraege) öffnen die Übersicht
        $this->reiter = Partnerkopf::reiterAusAdresse($this->reiter);
    }

    /** „IBAN zeigen“: volle IBAN in Bankverbindungen und Mandaten; steht im Zugriffsprotokoll (18.1) */
    public function ibanZeigen(): void
    {
        abort_unless(Gate::allows(Recht::BankdatenSehen->value), 403);
        $this->ibanVoll = true;
        if (DB::table('bankverbindung')->where('partner_id', $this->partner)->exists()) {
            Zugriffe::ansicht((int) Auth::id(), 'Bankverbindung und Mandate', (int) $this->partner);
        }
    }

    public function getTitle(): string
    {
        $p = Partner::zumStichtag($this->tag())->find($this->partner);
        if ($p === null) {
            return 'Partner';
        }

        // Am Stichtag noch nicht angelegt: dann wenigstens die Nummer
        return $p->anzeigename ?? 'Partner '.$p->partnernummer;
    }

    public function getSubheading(): string
    {
        $a = $this->anker();

        return Partnertyp::from($a->typ)->bezeichnung().' · Partnernummer '.$a->partnernummer
            .' · Stand am '.Anzeige::datum($this->tag());
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $auskunft = app(Partnerauskunft::class);
        $typ = Partnertyp::from($this->anker()->typ);
        $namensgruppe = $typ->namensgruppe();

        $gruppen = [['gruppe' => $namensgruppe, 'verlauf' => $auskunft->verlauf($namensgruppe, (int) $this->partner), 'schluessel' => $this->partner]];
        if ($typ === Partnertyp::Person) {
            $gruppen[] = ['gruppe' => Merkmalsgruppe::Personendaten, 'verlauf' => $auskunft->verlauf(Merkmalsgruppe::Personendaten, (int) $this->partner), 'schluessel' => $this->partner];
        }

        $daten = [
            'tag' => $this->tag(),
            'zusammengehoerige' => $this->zusammengehoerige(),
            'typ' => $typ,
            // Zugang zum Mitgliederportal am Stichtag (26.11.2026); nur Personen haben Konten, nur bei offenem Portal
            'portal' => $typ === Partnertyp::Person && app(Portalzugang::class)->aktiv() ? Portalstatus::fuerPartner((int) $this->partner, $this->tag()) : null,
            'gruppen' => $gruppen,
            'mehrfach' => [
                ['gruppe' => Merkmalsgruppe::Anschrift, 'anker' => $auskunft->anker(Merkmalsgruppe::Anschrift, (int) $this->partner)],
                ['gruppe' => Merkmalsgruppe::Email, 'anker' => $auskunft->anker(Merkmalsgruppe::Email, (int) $this->partner)],
                ['gruppe' => Merkmalsgruppe::Telefon, 'anker' => $auskunft->anker(Merkmalsgruppe::Telefon, (int) $this->partner)],
            ],
            // Notizen zur Person (5.4.10, 6.4): Sichtbarkeit „intern“ = wer die Ansicht öffnen darf
            'notizen' => app(Notizen::class)->fuerPartner((int) $this->partner),
            'mitgliedschaften' => $this->mitgliedschaften(),
            'dokumente' => $this->dokumente(),
            // Bankdaten nur mit eigenem Recht (Fachkonzept 4.3, TOMs); null = kein Abschnitt
            'bankverbindungen' => Gate::allows(Recht::BankdatenSehen->value) ? app(Bankverbindungen::class)->fuerPartner((int) $this->partner) : null,
            // Wer dasselbe Konto nutzt (26.11.2026): Hinweis unter der Bankverbindung, bei Familien normal
            'kontoteiler' => Gate::allows(Recht::BankdatenSehen->value) ? app(Dublettensuche::class)->kontoteiler((int) $this->partner, $this->tag()) : [],
            // SEPA-Mandate (8.2) zeigen die IBAN, darum dasselbe Recht
            'mandate' => Gate::allows(Recht::BankdatenSehen->value) ? app(Mandate::class)->fuerPartner((int) $this->partner, $this->tag()) : null,
            // Mitgliedskonto (7.8): Beträge je Person, darum wie der Beitragslauf mit „Finanzen in Summen sehen“
            // Beitragsvereinbarungen (5.4.3): sieht, wer die Liste Beiträge & Lastschrift › Vereinbarungen & Mandate sieht
            'beitraege' => Beitragsvereinbarungsliste::canAccess() ? app(Beitragsvereinbarungen::class)->fuerPartner((int) $this->partner, $this->tag()) : null,
            'konto' => Beitragslaufseite::canAccess() ? app(Mitgliedskonto::class)->fuerPartner((int) $this->partner, $this->tag()) : null,
            // Freie Merkmale (5.4.1): nur Definitionen, deren Recht zum Sehen die Person hat
            'merkmale' => app(Merkmalswerte::class)->fuerPartner((int) $this->partner, $typ->value, $this->tag()),
            // Rollen (18.12.2026): abgeleitete (Organisation, Mitglied, Vorstand) und gepflegte mit von–bis
            'rollen' => app(Partnerrollen::class)->am((int) $this->partner, $this->tag()),
            // Gruppen (5.4.1): wer die Gruppenliste sieht; regelbasierte berechnet zum Stichtag
            'gruppenzugehoerigkeiten' => Gruppenliste::canAccess() ? app(Gruppen::class)->zugehoerigkeitenVon((int) $this->partner, $this->tag()) : null,
            // Kommunikation (11.2, 11.4): Kanal je Zweck, Vorgaben, Einwilligungen
            'kommunikation' => $this->kommunikation(),
            // Spenden und Zuwendungsbestätigungen (9.1, 9.2; Abkürzung A7): wer die Spendenliste sieht
            'spenden' => $this->spendenDaten(),
        ];

        // Änderungsprotokoll zum Partner (Backlog 3, Teile B und D): wer es sehen darf, sieht den Reiter „Änderungen“
        // und an jedem Wert „zuletzt geändert von … am …“. Ohne das Recht kein Reiter, keine Abfrage.
        $protokoll = Gate::allows(Recht::ProtokollSehen->value);
        $daten['aenderungen'] = $protokoll ? $this->aenderungen() : null;
        $daten['zuletzt'] = $protokoll ? $this->zuletzt($gruppen, $daten['mehrfach']) : null;

        // Stand der Vorabankündigung je Mandat (8.3 Schritt 4, 21.11.2026): was zuletzt angekündigt ist und ob der
        // nächste Einzug neu ankündigen muss
        $daten['ankuendigungen'] = [];
        foreach ($daten['mandate'] ?? [] as $eintrag) {
            $daten['ankuendigungen'][(int) $eintrag['mandat']->id] = app(Vorabankuendigungen::class)->standFuerMandat((int) $eintrag['mandat']->id, $this->tag());
        }

        $daten['reiterliste'] = Partnerkopf::reiter($daten);
        // Unbekannter oder (mangels Recht) ausgeblendeter Reiter in der Adresse: ersten nehmen
        if (! array_key_exists($this->reiter, $daten['reiterliste'])) {
            $this->reiter = (string) array_key_first($daten['reiterliste']);
        }

        return $daten;
    }

    /**
     * Der letzte Protokolleintrag je Zeile der Zeitreihen, für „zuletzt geändert von … am …“ (Teil D).
     *
     * @param  list<array{gruppe: Merkmalsgruppe, verlauf: list<\stdClass>, schluessel: int|null}>  $gruppen
     * @param  list<array{gruppe: Merkmalsgruppe, anker: list<array<string, mixed>>}>  $mehrfach
     * @return array<string, array<int, Protokolleintrag>> je Tabelle der Eintrag je Zeile
     */
    private function zuletzt(array $gruppen, array $mehrfach): array
    {
        $ids = [];
        foreach ($gruppen as $eintrag) {
            foreach ($eintrag['verlauf'] as $z) {
                $ids[$eintrag['gruppe']->tabelle()][] = (int) $z->id;
            }
        }
        foreach ($mehrfach as $eintrag) {
            foreach ($eintrag['anker'] as $anker) {
                foreach ($anker['verlauf'] as $z) {
                    $ids[$eintrag['gruppe']->tabelle()][] = (int) $z->id;
                }
            }
        }

        $suche = app(Protokollsuche::class);
        $je = [];
        foreach ($ids as $tabelle => $liste) {
            $je[$tabelle] = $suche->zuletzt($tabelle, $liste);
        }

        return $je;
    }

    /**
     * Der Reiter „Änderungen“: die jüngsten Protokolleinträge, zu fachlichen Schritten zusammengefasst (8.12.2026:
     * „SEPA-Mandat angelegt“ stand da, wo ein Mandat ab einem Tag gesperrt wurde). Ist die Grenze erreicht, fällt die
     * älteste gelesene Transaktion weg: Sie könnte angeschnitten sein und sich dann falsch deuten lassen.
     *
     * @return array{zeilen: list<Protokollzeile>, mehr: bool}
     */
    private function aenderungen(): array
    {
        $eintraege = app(Protokollsuche::class)->fuerPartner((int) $this->partner)->limit(self::PROTOKOLL_ZEILEN + 1)->get();
        $mehr = $eintraege->count() > self::PROTOKOLL_ZEILEN;
        if ($mehr) {
            $aelteste = $eintraege->last()?->transaktion;
            $ohne = $eintraege->reject(fn (Protokolleintrag $e): bool => $e->transaktion === $aelteste);
            $eintraege = $ohne->isEmpty() ? $eintraege : $ohne;
        }

        return ['zeilen' => (new Protokollzeilen((int) $this->partner))->aus($eintraege), 'mehr' => $mehr];
    }

    /**
     * Dokumente, die diesen Partner betreffen, direkt oder über eine seiner Mitgliedschaften.
     * Null, wenn die Person die Dokumentliste gar nicht öffnen darf (dann kein Abschnitt).
     *
     * @return list<Dokument>|null
     */
    private function dokumente(): ?array
    {
        if (! Dokumentliste::canAccess()) {
            return null;
        }
        $abfrage = Dokument::liste()->whereExists(fn ($query) => $query->selectRaw('1')->from('dokument_bezug as b')
            ->leftJoin('mitgliedschaft as m', 'm.id', '=', 'b.mitgliedschaft_id')
            ->whereColumn('b.dokument_id', 'dokument.id')
            ->where(fn ($oder) => $oder->where('b.partner_id', $this->partner)->orWhere('m.partner_id', $this->partner)));
        app(Sichtbarkeit::class)->einschraenken((int) Auth::id(), $abfrage);

        return array_values($abfrage->orderByDesc('eingangsdatum')->orderByDesc('id')->get()->all());
    }

    /** @return list<Action|ActionGroup> */
    protected function getHeaderActions(): array
    {
        return [
            $this->blaetternAction(-1),
            $this->blaetternAction(1),
            $this->stichtagAktion(name: 'stichtagWaehlen'),
            $this->mitgliedschaftAufnehmenAction(),
            // Persönliche Nachricht an diese Person (Wunsch 20.11.2026, PersoenlicheNachrichten)
            $this->mailSchreibenAction(),
            $this->briefSchreibenAction(),
            // Selteneres in einem Menü, damit der Kopf auch auf schmalen Bildschirmen in eine Zeile passt
            ActionGroup::make([
                // Öffnet „Dokument ablegen“ in der Dokumentliste, mit diesem Partner als Bezug
                Action::make('dokumentAblegen')->label('Dokument ablegen')->icon('heroicon-o-document-arrow-up')->color('gray')
                    ->visible(fn (): bool => Dokumentliste::canAccess() && Gate::allows(Recht::DokumenteBearbeiten->value))
                    ->url(fn (): string => Dokumentliste::getUrl(['tableAction' => 'ablegen', 'tableActionArguments' => ['partner' => $this->partner]])),
                Wiedervorlagedialog::aktion(Bezug::Partner, fn (): ?int => $this->partner, fn (callable $schritt, string $erfolg): bool => $this->speichern($schritt, $erfolg)),
                $this->zusammenfuehrenAction(),
                $this->zusammenfuehrungAufhebenAction(),
                $this->zusammenfuehrungMitteilenAction(),
            ])->label('Weitere')->icon('heroicon-o-chevron-down')->button()->color('gray'),
        ];
    }

    /**
     * ‹ und ›: voriger bzw. nächster Partner der Liste, aus der die Seite kam, mit deren Filtern und Sortierung
     * (26.11.2026, Fachkonzept 19.2). Reiter und Stichtag bleiben. Ohne Liste unsichtbar.
     */
    private function blaetternAction(int $richtung): Action
    {
        $ziel = fn (): ?int => Blaetterliste::nachbar($this->liste, (int) $this->partner, $richtung);
        $text = fn (): string => ($richtung < 0 ? 'Voriger Eintrag (Taste ←)' : 'Nächster Eintrag (Taste →)')
            .(($stelle = Blaetterliste::stelle($this->liste, (int) $this->partner)) === null ? '' : ', hier '.$stelle);
        $rolle = $richtung < 0 ? 'vorige' : 'naechste';

        return Tastatur::markieren(Action::make($rolle), $rolle)
            ->label($text)->tooltip($text)->iconButton()->color('gray')
            ->icon($richtung < 0 ? 'heroicon-o-chevron-left' : 'heroicon-o-chevron-right')
            ->visible(fn (): bool => Blaetterliste::stelle($this->liste, (int) $this->partner) !== null)
            ->disabled(fn (): bool => $ziel() === null)
            ->action(function () use ($ziel): void {
                if (($id = $ziel()) !== null) {
                    $this->redirect(self::getUrl(['partner' => $id, 'stichtag' => $this->stichtag, 'reiter' => $this->reiter, 'liste' => $this->liste]));
                }
            });
    }

    /** Doppelt angelegten Partner mit diesem zusammenführen (5.4.1, 6.4) */
    private function zusammenfuehrenAction(): Action
    {
        return Action::make('zusammenfuehren')->label('Zusammenführen …')->icon('heroicon-o-document-duplicate')->color('gray')
            ->recht(Recht::MitgliedAendern)
            ->visible(fn (): bool => app(Zusammenfuehrung::class)->ziel((int) $this->partner) === null)
            ->modalDescription('Der andere Eintrag bleibt mit seiner Geschichte erhalten, verweist auf diesen Partner und verschwindet aus Suche und Auswahl. Beitrag, Mandat, Amt oder Konto dürfen bei ihm nicht mehr laufen. Das lässt sich jederzeit aufheben.')
            ->schema([
                Select::make('uebernommen')->label('Doppelter Eintrag')->required()->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => Partner::suche(Partner::zumStichtag(now()->toDateString()), $search)->where('partner.id', '<>', (int) $this->partner)
                        ->where('partner.typ', (string) $this->anker()->typ)->limit(20)->get()
                        ->mapWithKeys(fn (Partner $p): array => [$p->id => ($p->anzeigename ?? 'Partner').' · Partner '.$p->partnernummer.($p->ort ? ', '.$p->ort : '')])->all())
                    ->getOptionLabelUsing(fn (mixed $value): string => (string) (Partner::zumStichtag(now()->toDateString())->find($value)->anzeigename ?? $value)),
                Toggle::make('kontakt')->label('Fehlende Kontaktdaten hier ergänzen'),
                Begruendungsfeld::grund(label: 'Warum ist es dieselbe Person oder Organisation?'),
            ])
            ->vorbelegen(['kontakt' => true])
            ->modalSubmitActionLabel('Zusammenführen')
            ->action(fn (array $data) => $this->speichern(fn () => app(Zusammenfuehrung::class)->zusammenfuehren((int) $data['uebernommen'], (int) $this->partner, (string) $data['grund'], (bool) ($data['kontakt'] ?? false))));
    }

    /** Mitteilung zur Zusammenführung nachholen, wenn beim Zusammenführen das Häkchen fehlte (27.11.2026) */
    private function zusammenfuehrungMitteilenAction(): Action
    {
        return Action::make('zusammenfuehrungMitteilen')->label('Mitteilung zur Zusammenführung …')->icon('heroicon-o-envelope')->color('gray')
            ->recht(Recht::MitgliedAendern)
            ->visible(fn (): bool => app(Zusammenfuehrung::class)->uebernommene((int) $this->partner) !== [])
            ->modalDescription('Legt die „Mitteilung zur Zusammenführung“ mit den Werten der letzten Zusammenführung in den Ausgang. Was damals an Kontaktdaten ergänzt wurde, weiß Fundus nicht mehr; das lässt sich im Ausgang unter „Bearbeiten“ nachtragen.')
            ->modalSubmitActionLabel('In den Ausgang')
            ->action(function (): void {
                $this->speichern(function (): void {
                    $e = app(Zusammenfuehrung::class)->mitteilungNachholen((int) $this->partner);
                    $e['nachricht_id'] === null
                        ? Notification::make()->warning()->title((string) $e['hinweis'])->send()
                        : Notification::make()->success()->title('Mitteilung liegt im Ausgang')->send();
                }, erfolg: null);
            });
    }

    private function zusammenfuehrungAufhebenAction(): Action
    {
        return Action::make('zusammenfuehrungAufheben')->label('Zusammenführung aufheben …')->icon('heroicon-o-arrow-uturn-left')->color('gray')
            ->recht(Recht::MitgliedAendern)
            ->visible(fn (): bool => app(Zusammenfuehrung::class)->ziel((int) $this->partner) !== null)
            ->schema([Begruendungsfeld::grund()])
            ->modalSubmitActionLabel('Aufheben')
            ->action(fn (array $data) => $this->speichern(fn () => app(Zusammenfuehrung::class)->aufheben((int) $this->partner, (string) $data['grund'])));
    }

    /**
     * Zusammenführungen mit diesem Partner: wirksame als Hinweis, aufgehobene grau, je mit Grund und Person
     * im (i)-Symbol (Abgleich „Daten ohne Anzeige“).
     *
     * @return list<array{text: string, name: string, url: string, vermerk: string|null, aufgehoben: bool}>
     */
    private function zusammengehoerige(): array
    {
        $ich = (int) $this->partner;
        $zeilen = [];
        foreach (app(Zusammenfuehrung::class)->verlauf($ich) as $z) {
            $anderer = (int) $z->ziel_id === $ich ? (int) $z->uebernommen_id : (int) $z->ziel_id;
            $p = Partner::zumStichtag(now()->toDateString())->find($anderer);
            $aufgehoben = $z->aufgehoben_am !== null;
            $zeilen[] = [
                'text' => $aufgehoben ? 'Zusammenführung aufgehoben mit' : ((int) $z->ziel_id === $ich ? 'Enthält auch' : 'Doppelter Eintrag. Es gilt'),
                'name' => ($p->anzeigename ?? 'Partner').' (Partner '.$p?->partnernummer.')',
                'url' => self::getUrl(['partner' => $anderer]),
                'vermerk' => implode("\n", array_filter([
                    Erfassung::vermerk('Zusammengeführt', $z->durch, $z->am, $z->grund),
                    $aufgehoben ? Erfassung::vermerk('Aufgehoben', $z->aufgehoben_von, $z->aufgehoben_am, $z->aufhebungsgrund) : null,
                ])),
                'aufgehoben' => $aufgehoben,
            ];
        }

        return $zeilen;
    }

    /** Im Kopf des passenden Abschnitts (nicht mehr in der Kopfleiste der Seite) */
    public function anschriftHinzufuegenAction(): Action
    {
        return Action::make('anschriftHinzufuegen')->label('Anschrift hinzufügen')->icon('heroicon-o-map-pin')->color('gray')->size('sm')
            ->recht(Recht::MitgliedAendern)
            ->schema([
                Select::make('art')->label('Art')->required()
                    ->options(collect(Anschriftenart::cases())->mapWithKeys(fn (Anschriftenart $a): array => [$a->value => $a->bezeichnung()])->all()),
                Partnerformular::ab(),
                ...Partnerformular::felder(Merkmalsgruppe::Anschrift),
            ])
            ->action(fn (array $data) => $this->speichern(fn () => app(Partnerverwaltung::class)->anschriftHinzufuegen(
                (int) $this->partner, Anschriftenart::from($data['art']), $data['ab'], Partnerformular::werte(Merkmalsgruppe::Anschrift, $data),
            )));
    }

    /** Im Kopf des passenden Abschnitts (nicht mehr in der Kopfleiste der Seite) */
    public function emailHinzufuegenAction(): Action
    {
        return Action::make('emailHinzufuegen')->label('E-Mail hinzufügen')->icon('heroicon-o-envelope')->color('gray')->size('sm')
            ->recht(Recht::MitgliedAendern)
            ->schema([Partnerformular::ab(), ...array_slice(Partnerformular::felder(Merkmalsgruppe::Email), 0, 1)])
            ->action(fn (array $data) => $this->speichern(fn () => app(Partnerverwaltung::class)->emailHinzufuegen(
                (int) $this->partner, $data['ab'], $data['adresse'],
            )));
    }

    /** Notiz zur Person (5.4.10): wird nie geändert, ein Irrtum wird mit einer weiteren Notiz richtiggestellt */
    public function notizAnlegenAction(): Action
    {
        return Action::make('notizAnlegen')->label('Notiz hinzufügen')->icon('heroicon-o-pencil-square')->color('gray')->size('sm')
            ->recht(Recht::MitgliedAendern)
            ->modalDescription('Notizen lassen sich später nicht ändern. Ein Irrtum wird mit einer weiteren Notiz richtiggestellt.')
            ->schema([
                DatePicker::make('datum')->label('Datum')->required()->default(fn (): string => now()->toDateString()),
                Textarea::make('text')->label('Text')->required()->rows(4)->maxLength(4000),
            ])
            ->action(fn (array $data) => $this->speichern(fn () => app(Notizen::class)->anlegen((int) $this->partner, $data['datum'], (string) $data['text'])));
    }

    /** Im Kopf des passenden Abschnitts (nicht mehr in der Kopfleiste der Seite) */
    public function telefonHinzufuegenAction(): Action
    {
        return Action::make('telefonHinzufuegen')->label('Telefon hinzufügen')->icon('heroicon-o-phone')->color('gray')->size('sm')
            ->recht(Recht::MitgliedAendern)
            ->schema([Partnerformular::ab(), ...Partnerformular::felder(Merkmalsgruppe::Telefon)])
            ->action(fn (array $data) => $this->speichern(fn () => app(Partnerverwaltung::class)->telefonHinzufuegen(
                (int) $this->partner, $data['ab'], $data['nummer'], $data['art'] ?? null,
            )));
    }

    /** Grundoperation 1: neuer Wert ab Datum. Argumente: gruppe, schluessel */
    public function aendernAction(): Action
    {
        return Action::make('aendern')->label('Ändern ab …')->icon('heroicon-o-pencil')->link()
            ->recht(Recht::MitgliedAendern)
            ->modalHeading(fn (array $arguments): string => Merkmalsgruppe::from($arguments['gruppe'])->bezeichnung().' ändern ab …')
            ->modalDescription('Der bisherige Wert bleibt bis zum Vortag gültig und im Verlauf sichtbar. Für einen Tippfehler „Korrigieren“ nehmen.')
            ->schema(fn (array $arguments): array => [
                Partnerformular::ab(),
                ...Partnerformular::felder(Merkmalsgruppe::from($arguments['gruppe'])),
                Partnerformular::folge(Merkmalsgruppe::from($arguments['gruppe']), fn (): int => (int) $arguments['schluessel']),
                Gueltigkeitsfelder::anlass(),
            ])
            ->vorbelegen(fn (array $arguments): array => $this->werteAm(Merkmalsgruppe::from($arguments['gruppe']), (int) $arguments['schluessel']))
            ->action(function (array $data, array $arguments): void {
                $gruppe = Merkmalsgruppe::from($arguments['gruppe']);
                $this->speichern(fn () => app(Partnerverwaltung::class)->fortschreiben(
                    $gruppe, (int) $arguments['schluessel'], $data['ab'], Partnerformular::werte($gruppe, $data),
                    Gueltigkeitsfelder::folgeAus($data['folge'] ?? null), $data['kommentar'] ?? null,
                ));
            });
    }

    /** Grundoperation 2: Inhalt eines Eintrags berichtigen. Argumente: gruppe, zustand */
    public function korrigierenAction(): Action
    {
        return Action::make('korrigieren')->label('Korrigieren')->icon('heroicon-o-wrench')->link()->color('gray')
            ->recht(Recht::MitgliedAendern)
            ->modalHeading(fn (array $arguments): string => Merkmalsgruppe::from($arguments['gruppe'])->bezeichnung().' korrigieren')
            ->modalDescription('Für Werte, die von Anfang an falsch waren. Der Zeitraum bleibt, der alte Wert steht im Änderungsprotokoll.')
            ->schema(fn (array $arguments): array => [
                ...Partnerformular::felder(Merkmalsgruppe::from($arguments['gruppe'])),
                Begruendungsfeld::korrektur('Pflicht bei Korrekturen, z. B. „Tippfehler laut Aufnahmeantrag“', 'kommentar'),
            ])
            ->vorbelegen(fn (array $arguments): array => $this->zustand(Merkmalsgruppe::from($arguments['gruppe']), (int) $arguments['zustand']))
            ->action(function (array $data, array $arguments): void {
                $gruppe = Merkmalsgruppe::from($arguments['gruppe']);
                $this->speichern(fn () => app(Partnerverwaltung::class)->korrigieren(
                    $gruppe, (int) $arguments['zustand'], Partnerformular::werte($gruppe, $data), $data['kommentar'],
                ));
            });
    }

    /** Grundoperation 3: ab Datum gilt nichts mehr. Argumente: gruppe, schluessel */
    public function beendenAction(): Action
    {
        return Action::make('beenden')->label('Beenden …')->icon('heroicon-o-stop')->link()->color('danger')
            ->visible(fn (array $arguments): bool => ! Merkmalsgruppe::from($arguments['gruppe'])->pflicht())
            ->recht(Recht::MitgliedAendern)
            ->modalHeading(fn (array $arguments): string => Merkmalsgruppe::from($arguments['gruppe'])->bezeichnung().' beenden')
            ->schema([Gueltigkeitsfelder::letzterTag(), Gueltigkeitsfelder::anlass(beenden: true)])
            ->vorbelegen(fn (): array => ['ab' => now()->toDateString()])
            ->action(fn (array $data, array $arguments) => $this->speichern(fn () => app(Partnerverwaltung::class)->beenden(
                Merkmalsgruppe::from($arguments['gruppe']), (int) $arguments['schluessel'], $data['ab'], $data['kommentar'] ?? null,
            )));
    }

    /**
     * Formular vorbelegen mit dem Wert, der am Stichtag gilt (sonst mit dem letzten).
     *
     * @return array<string, mixed>
     */
    private function werteAm(Merkmalsgruppe $gruppe, int $schluessel): array
    {
        $verlauf = app(Partnerauskunft::class)->verlauf($gruppe, $schluessel);
        $zustand = Partnerauskunft::am($verlauf, $this->tag()) ?? ($verlauf === [] ? null : $verlauf[array_key_last($verlauf)]);
        $werte = $zustand === null ? [] : array_intersect_key((array) $zustand, array_flip($gruppe->spalten()));

        return [...$werte, 'ab' => now()->toDateString()];
    }

    /** @return array<string, mixed> */
    private function zustand(Merkmalsgruppe $gruppe, int $zustandId): array
    {
        foreach (app(Partnerauskunft::class)->verlauf($gruppe, $this->schluesselZu($gruppe, $zustandId)) as $z) {
            if ((int) $z->id === $zustandId) {
                return array_intersect_key((array) $z, array_flip($gruppe->spalten()));
            }
        }

        return [];
    }

    /** Zu einer Zustandszeile den Schlüssel ihrer Reihe finden (Partner oder Anker). */
    private function schluesselZu(Merkmalsgruppe $gruppe, int $zustandId): int
    {
        return (int) DB::scalar(
            "select {$gruppe->schluesselspalte()} from {$gruppe->tabelle()} where id = ?", [$zustandId],
        );
    }

    private function anker(): \stdClass
    {
        return app(Partnerauskunft::class)->partner((int) $this->partner) ?? abort(404);
    }
}
