<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Anlassfelder;
use App\Filament\Bankfelder;
use App\Filament\Begruendungsfeld;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Rechtehinweis;
use App\Filament\Zwischenablage;
use App\Kommunikation\AndererWeg;
use App\Kommunikation\Anlaesse;
use App\Kommunikation\Anlassnachrichten;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Lastschrift\Mandatsbestaetigungen;
use App\Lastschrift\Mandatsbitten;
use App\Lastschrift\Vorabankuendigungen;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Bankverbindungen und SEPA-Mandate in der Partneransicht (Fachkonzept 8.2), Reiter „Beiträge & Bank“.
 * Sehen nur mit „Bankdaten sehen“, ändern mit „Bankverbindung des Mitglieds ändern“ (TOMs).
 * Aus PartnerAnsicht herausgelöst (Audit B-13), wie Kommunikations- und Mitgliedschaftsschritte.
 */
trait Bankschritte
{
    /** Im Kopf des passenden Abschnitts (nicht mehr in der Kopfleiste der Seite) */
    public function bankverbindungHinzufuegenAction(): Action
    {
        return Action::make('bankverbindungHinzufuegen')->label('Bankverbindung hinzufügen')->icon('heroicon-o-building-library')->color('gray')->size('sm')
            ->visible(fn (): bool => Gate::allows(Recht::BankdatenSehen->value))
            ->recht(Recht::BankverbindungMitgliedAendern)
            ->modalDescription('Konto für Lastschriften. Zahlt jemand anderes (z. B. Eltern), steht er unten als Kontoinhaber, die Bankverbindung bleibt beim Mitglied.')
            ->schema([Partnerformular::ab(), ...self::bankfelder(neu: true)])
            ->vorbelegen(fn (): array => ['ab' => now()->toDateString()])
            ->action(fn (array $data) => $this->speichern(fn () => app(Bankverbindungen::class)->anlegen(
                (int) $this->partner, $data['ab'], $data['kontoinhaber'] ?? null, (string) $data['iban'], $data['bic'] ?? null, $data['kommentar'] ?? null,
            )));
    }

    /** Im Kopf des passenden Abschnitts (nicht mehr in der Kopfleiste der Seite) */
    public function mandatErteilenAction(): Action
    {
        return Action::make('mandatErteilen')->label('SEPA-Mandat erfassen')->icon('heroicon-o-document-check')->color('gray')->size('sm')
            ->visible(fn (): bool => Gate::allows(Recht::BankdatenSehen->value))
            ->recht(Recht::BankverbindungMitgliedAendern)
            ->modalDescription(fn (array $arguments): string => 'Mandat dieses Partners als Zahlungspflichtigem. Die Referenz vergibt Fundus, außer bei vorgedrucktem Formular oder Übernahme aus dem Altsystem.'
                .(($d = $this->mandatsdokument($arguments)) === null ? ''
                    : ' Aus dem Dokument „'.$d->titel.'“, eingegangen am '.Anzeige::datum((string) $d->eingangsdatum).'; das Mandat verweist darauf.')
                .($this->bankverbindungsauswahl() === [] ? ' Es gibt noch keine Bankverbindung: bitte zuerst „Bankverbindung hinzufügen“.' : ''))
            ->schema([
                Grid::make(3)->schema([
                    DatePicker::make('erteilt_am')->label('Erteilt am')->required(),
                    Select::make('bankverbindung')->label('Bankverbindung')->required()->columnSpan(2)
                        ->options(fn (): array => $this->bankverbindungsauswahl()),
                    Select::make('zweck')->label('Zweck')->required()->options(Mandate::ZWECKE),
                    Select::make('mandatsart')->label('Mandatsart')->required()->options(Mandate::ARTEN),
                    Select::make('erteilungsweg')->label('Erteilt per')->required()->options(Mandate::WEGE),
                    TextInput::make('fassung')->label('Fassung des Mandatstexts')->required()->columnSpan(2)
                        ->erlaeuterung('Welcher Vordruck oder welches Online-Formular, z. B. „Beitrittserklärung Fassung 03/2024“.'),
                    TextInput::make('referenz')->label('Mandatsreferenz')->maxLength(35)->placeholder('leer = Fundus vergibt')
                        ->erlaeuterung('Nur ausfüllen, wenn das Formular schon eine Referenz trägt oder das Mandat aus dem Altsystem übernommen wird.'),
                ]),
                Gueltigkeitsfelder::anlass(),
                // 21.11.2026: Bestätigung über den Ausgang; zählt als Dauerankündigung, sobald ein Jahresbeitrag darüber läuft
                Checkbox::make('bestaetigen')->label('Mandatsbestätigung erzeugen (in den Ausgang)')
                    // Anlass „mandat“ (Vereinsparameter, 23.11.2026): aus, anbieten, vorschlagen oder automatisch
                    ->visible(fn (): bool => app(Anlaesse::class)->haekchen('mandat'))
                    ->disabled(fn (): bool => app(Mandatsbestaetigungen::class)->nichtMoeglich(now()->toDateString()) !== null)
                    ->erlaeuterung(fn (): string => app(Mandatsbestaetigungen::class)->nichtMoeglich(now()->toDateString()) === null
                        ? 'Bestätigt Referenz, Gläubiger-ID und Konto. Zahlt schon ein Jahresbeitrag über das Mandat, nennt sie Betrag und Termin und gilt als Dauer-Vorabankündigung. Sie geht erst nach der Freigabe im Ausgang hinaus.'
                        : 'Geht noch nicht: '.app(Mandatsbestaetigungen::class)->nichtMoeglich(now()->toDateString()).'.'),
            ])
            ->vorbelegen(fn (array $arguments): array => [...['erteilt_am' => now()->toDateString(), 'zweck' => 'beitrag', 'mandatsart' => 'wiederkehrend', 'erteilungsweg' => 'papier',
                'bestaetigen' => app(Mandatsbestaetigungen::class)->nichtMoeglich(now()->toDateString()) === null && app(Anlaesse::class)->vorbelegt('mandat')],
                // Aus einem eingeordneten Papier-Mandat (28.11.2026, A8): Tag des Eingangs (unterschrieben ist es spätestens dann),
                // die einzige Bankverbindung und die Fassung des zuletzt erfassten Papier-Mandats
                ...(($d = $this->mandatsdokument($arguments)) === null ? [] : array_filter([
                    'erteilt_am' => substr((string) $d->eingangsdatum, 0, 10),
                    'bankverbindung' => count($konten = $this->bankverbindungsauswahl()) === 1 ? array_key_first($konten) : null,
                    'fassung' => DB::table('sepa_mandat')->where('erteilungsweg', 'papier')->orderByDesc('id')->value('mandatstext_fassung'),
                ], fn (mixed $wert): bool => $wert !== null))])
            ->action(function (array $data, array $arguments): void {
                $hinweis = null;
                $dokument = $this->mandatsdokument($arguments)?->id;
                $this->speichern(function () use ($data, $dokument, &$hinweis): void {
                    // Mandat und Bestätigung zusammen oder gar nicht
                    DB::transaction(function () use ($data, $dokument, &$hinweis): void {
                        $id = app(Mandate::class)->erteilen(
                            (int) $this->partner, (int) $data['bankverbindung'], (string) $data['erteilt_am'], (string) $data['fassung'],
                            (string) $data['zweck'], (string) $data['mandatsart'], (string) $data['erteilungsweg'],
                            referenz: $data['referenz'] ?? null, dokumentId: $dokument === null ? null : (int) $dokument, kommentar: $data['kommentar'] ?? null,
                        );
                        if (app(Anlaesse::class)->gewuenscht('mandat', ($data['bestaetigen'] ?? false) === true)) {
                            $hinweis = app(Mandatsbestaetigungen::class)->erzeugen((int) auth()->id(), $id)['hinweis'];
                        }
                    });
                });
                if ($hinweis !== null) {
                    Notification::make()->warning()->title($hinweis)->send();
                }
            });
    }

    /** Bestätigung eines aktiven Mandats nachträglich erzeugen, z. B. sobald ein Beitrag darüber läuft (21.11.2026). Argument: schluessel */
    public function mandatBestaetigenAction(): Action
    {
        return Action::make('mandatBestaetigen')->label('Bestätigung erzeugen …')->icon('heroicon-o-envelope')->link()->color('gray')
            ->recht(Recht::BankverbindungMitgliedAendern)
            // Doppelschutz (23.11.2026): liegt schon eine Bestätigung im Ausgang, ist der Knopf ausgegraut
            ->disabled(fn (array $arguments): bool => (Rechtehinweis::fehlt(Recht::BankverbindungMitgliedAendern))()
                || app(Mandatsbestaetigungen::class)->vorhandene((int) $arguments['schluessel'])?->im_ausgang === true)
            ->tooltip(fn (array $arguments): ?string => (Rechtehinweis::hinweis(Recht::BankverbindungMitgliedAendern))()
                ?? (app(Mandatsbestaetigungen::class)->vorhandene((int) $arguments['schluessel'])?->im_ausgang === true
                    ? 'Eine Bestätigung liegt schon im Ausgang (Post & Dokumente › Postausgang).' : null))
            ->modalHeading('Mandatsbestätigung erzeugen')
            ->modalDescription(function (array $arguments): string {
                $grund = app(Mandatsbestaetigungen::class)->nichtMoeglich(now()->toDateString());
                if ($grund !== null) {
                    return 'Geht noch nicht: '.$grund.'.';
                }
                $vorhanden = app(Mandatsbestaetigungen::class)->vorhandene((int) $arguments['schluessel']);

                return ($vorhanden === null ? '' : 'Achtung: Dieses Mandat wurde schon am '.Anzeige::datum($vorhanden->erzeugt_am).' bestätigt. ')
                    .'Die Bestätigung kommt in den Ausgang und geht erst nach der Freigabe hinaus. Zahlt ein Jahresbeitrag über das Mandat, nennt sie Betrag und Termin und gilt als Dauer-Vorabankündigung.';
            })
            ->modalSubmitActionLabel('Erzeugen')
            ->action(function (array $arguments): void {
                $ergebnis = null;
                $this->speichern(function () use ($arguments, &$ergebnis): void {
                    $ergebnis = app(Mandatsbestaetigungen::class)->erzeugen((int) auth()->id(), (int) $arguments['schluessel']);
                });
                if ($ergebnis !== null && $ergebnis['hinweis'] !== null) {
                    Notification::make()->warning()->title($ergebnis['hinweis'])->send();
                }
            });
    }

    /** Kontowechsel desselben Inhabers ab einem Tag (8.2). Argument: schluessel */
    public function bankverbindungAendernAction(): Action
    {
        return Action::make('bankverbindungAendern')->label('Ändern ab …')->icon('heroicon-o-pencil')->link()
            ->recht(Recht::BankverbindungMitgliedAendern)
            ->modalHeading('Bankverbindung ändern ab …')
            ->modalDescription('Neues Konto: Das Mandat behält seine Referenz. Ändert sich der Kontoinhaber, genügt es, ihn hier einzutragen; ein anderer Zahler braucht ein neues Mandat mit seiner Unterschrift.')
            ->schema(fn (array $arguments): array => [
                Partnerformular::ab(),
                ...self::bankfelder(),
                Gueltigkeitsfelder::folge(fn (string $ab): array => array_values(array_map(fn (\stdClass $z): array => [
                    'ab' => (string) $z->ab, 'text' => Bankverbindungen::ibanAnzeigen((string) $z->iban).($z->kontoinhaber === null ? '' : ', '.$z->kontoinhaber),
                ], array_filter(app(Bankverbindungen::class)->verlauf((int) $arguments['schluessel']), fn (\stdClass $z): bool => $z->ab > $ab)))),
            ])
            ->vorbelegen(function (array $arguments): array {
                $v = app(Bankverbindungen::class)->am((int) $arguments['schluessel'], $this->tag());

                return ['ab' => now()->toDateString(), 'kontoinhaber' => $v?->kontoinhaber, 'iban' => $v?->iban, 'bic' => $v?->bic];
            })
            ->action(fn (array $data, array $arguments) => $this->speichern(fn () => app(Bankverbindungen::class)->aendern(
                (int) $arguments['schluessel'], $data['ab'],
                ['kontoinhaber' => $data['kontoinhaber'] ?? null, 'iban' => (string) $data['iban'], 'bic' => $data['bic'] ?? null],
                Gueltigkeitsfelder::folgeAus($data['folge'] ?? null), $data['kommentar'] ?? null,
            )));
    }

    /** Konto aufgelöst oder nicht mehr für Lastschriften. Argument: schluessel */
    public function bankverbindungBeendenAction(): Action
    {
        return Action::make('bankverbindungBeenden')->label('Beenden …')->icon('heroicon-o-stop')->link()->color('danger')
            ->recht(Recht::BankverbindungMitgliedAendern)
            ->modalHeading('Bankverbindung beenden')
            ->schema([
                Gueltigkeitsfelder::letzterTag(),
                Gueltigkeitsfelder::anlass(beenden: true, platzhalter: 'z. B. Konto laut Schreiben vom … aufgelöst'),
            ])
            ->vorbelegen(fn (): array => ['ab' => now()->toDateString()])
            ->action(fn (array $data, array $arguments) => $this->speichern(fn () => app(Bankverbindungen::class)->beenden(
                (int) $arguments['schluessel'], $data['ab'], $data['kommentar'] ?? null,
            )));
    }

    /** Anderes Konto desselben Inhabers, die Referenz bleibt (8.2). Argument: schluessel */
    public function mandatKontoWechselnAction(): Action
    {
        return Action::make('mandatKontoWechseln')->label('Kontowechsel ab …')->modalSubmitActionLabel('Konto wechseln')->icon('heroicon-o-arrows-right-left')->link()
            ->recht(Recht::BankverbindungMitgliedAendern)
            ->modalHeading('Mandat auf anderes Konto umstellen')
            ->modalDescription('Nur Konten dieses Partners. Zahlt künftig jemand anderes, braucht es ein neues Mandat.')
            ->schema([
                Partnerformular::ab(),
                Select::make('bankverbindung')->label('Neue Bankverbindung')->required()->options(fn (): array => $this->bankverbindungsauswahl()),
                Gueltigkeitsfelder::anlass(),
                ...Anlassfelder::fuerZweck('kontowechsel', Anlassnachrichten::KONTOWECHSEL, 'Mitteilung an den Zahler erzeugen',
                    'Mitteilung nach der Vorlage „Mitteilung zum Kontowechsel“; läuft ein Jahresbeitrag über das Mandat, zugleich neue Vorabankündigung.'),
            ])
            ->vorbelegen(fn (): array => ['ab' => now()->toDateString()] + Anlassfelder::vorbelegt('kontowechsel'))
            ->action(function (array $data, array $arguments): void {
                $id = (int) $arguments['schluessel'];
                if ($this->speichern(fn () => app(Mandate::class)->kontoWechseln($id, $data['ab'], (int) $data['bankverbindung'], $data['kommentar'] ?? null))) {
                    Anlassfelder::nachSpeichern('kontowechsel', $data, fn (): array => app(Anlassnachrichten::class)->kontowechsel((int) auth()->id(), $id, (string) $data['ab']),
                        'Die Mitteilung zum Kontowechsel liegt im Ausgang.');
                }
            });
    }

    /** Sperren, Entsperren oder Widerrufen ab einem Tag. Argumente: schluessel, status */
    /**
     * „Neues Mandat erbitten …“ an einem verfallenen oder gesperrten Mandat (Abkürzung A10, 28.11.2026; 8.2):
     * öffnet den Mail- oder Brief-Dialog mit der Vorlage „Bitte um ein neues SEPA-Mandat“, Mandatsreferenz und
     * Portal-Link schon im Text; nimmt das Portal kein Mandat an, hängt die Papiervorlage an. Den Kanal wählt Fundus wie
     * bei der Kündigungsbestätigung (Mandatsbitten::kanal). Argument: schluessel. Vereinbarungen & Mandate verlinkt gleich
     * den Dialog (Beitragsvereinbarungsliste::mandatsbitteUrl).
     */
    public function mandatErbittenAction(): Action
    {
        return Action::make('mandatErbitten')->label('Neues Mandat erbitten …')->icon('heroicon-o-envelope')->link()->size('sm')
            ->visible(fn (array $arguments): bool => Gate::allows(Recht::BankdatenSehen->value)
                && app(Mandatsbitten::class)->stand((int) ($arguments['schluessel'] ?? 0), $this->tag()) !== null)
            ->recht(Recht::NachrichtSchreiben)
            ->action(fn (array $arguments) => $this->mandatErbitten((int) $arguments['schluessel']));
    }

    private function mandatErbitten(int $mandatId): void
    {
        $heute = now()->toDateString();
        $bitte = app(Mandatsbitten::class);
        if (! $bitte->erbittbar($mandatId, (int) $this->partner, $heute)) {
            $this->nichtMoeglich('Dieses Mandat ist hier nicht verfallen oder gesperrt.');

            return;
        }
        $wahl = $bitte->kanal((int) $this->partner, $heute);
        if ($wahl['kanal'] === null) {
            $this->nichtMoeglich($wahl['grund']);

            return;
        }
        $this->replaceMountedAction($wahl['kanal'] === 'email' ? 'mailSchreiben' : 'briefSchreiben', ['zweck' => Mandatsbitten::ZWECK, 'mandat' => $mandatId]);
    }

    /**
     * Was der Mail- oder Brief-Dialog für die Bitte um ein neues Mandat vorab einträgt (Argument „mandat“): die Werte für
     * den Text und, ohne Portal-Link, die Papiervorlage als Anhang in der Zwischenablage (Anhangfelder legt sie beim
     * Senden als Dokument ab). Alles rechnet der Server aus der Mandatsnummer; Argumente kommen vom Browser zurück.
     *
     * @return array{werte: array<string, string>, dateien: array<string, string>}
     */
    protected function mandatsbitte(int $mandatId, string $kanal): array
    {
        $heute = now()->toDateString();
        $bitte = app(Mandatsbitten::class);
        if (! $bitte->erbittbar($mandatId, (int) $this->partner, $heute)) {
            return ['werte' => [], 'dateien' => []];
        }
        $werte = $bitte->werte($mandatId, $heute) + ['brief' => $kanal === 'brief' ? 'ja' : ''];
        $dateien = [];
        if ($werte['portal_link'] === '') {
            try {
                $pfad = Zwischenablage::ORDNER.'/'.Str::uuid()->toString().'.pdf';
                Storage::disk('local')->put($pfad, $bitte->papiervorlage($heute));
                $dateien = [$pfad => 'SEPA-Lastschriftmandat.pdf'];
            } catch (\DomainException|\RuntimeException $e) {
                Notification::make()->warning()->title('Papiervorlage fehlt')->body('Die Papiervorlage SEPA-Mandat ließ sich nicht erzeugen: '.$e->getMessage())->send();
            }
        }

        return ['werte' => $werte, 'dateien' => $dateien];
    }

    public function mandatStatusAction(): Action
    {
        $titel = ['gesperrt' => 'Mandat sperren', 'aktiv' => 'Mandat entsperren', 'widerrufen' => 'Mandat widerrufen'];

        return Action::make('mandatStatus')->link()
            ->label(fn (array $arguments): string => ['gesperrt' => 'Sperren ab …', 'aktiv' => 'Entsperren ab …', 'widerrufen' => 'Widerruf ab …'][$arguments['status']])
            ->icon(fn (array $arguments): string => $arguments['status'] === 'aktiv' ? 'heroicon-o-lock-open' : 'heroicon-o-lock-closed')
            ->color(fn (array $arguments): string => $arguments['status'] === 'widerrufen' ? 'danger' : 'gray')
            ->recht(Recht::BankverbindungMitgliedAendern)
            ->modalHeading(fn (array $arguments): string => $titel[$arguments['status']])
            ->modalDescription(fn (array $arguments): ?string => $arguments['status'] === 'widerrufen'
                ? 'Endgültig: Danach braucht es ein neues Mandat mit neuer Referenz.' : null)
            ->schema(fn (array $arguments): array => [
                Partnerformular::ab(),
                ...($arguments['status'] === 'aktiv' ? [] : [TextInput::make('grund')->label('Grund')->required()
                    ->placeholder($arguments['status'] === 'gesperrt' ? 'z. B. Rücklastschrift: Konto erloschen' : 'z. B. Widerruf per Schreiben vom …')]),
                Gueltigkeitsfelder::anlass(),
                ...($arguments['status'] === 'widerrufen' ? Anlassfelder::fuerZweck('mandat_widerruf', Anlassnachrichten::WIDERRUF, 'Bestätigung an den Zahler erzeugen',
                    'Bestätigung nach der Vorlage „Bestätigung des Mandatswiderrufs“.') : []),
            ])
            ->vorbelegen(fn (array $arguments): array => ['ab' => now()->toDateString()]
                + ($arguments['status'] === 'widerrufen' ? Anlassfelder::vorbelegt('mandat_widerruf') : []))
            ->action(function (array $data, array $arguments): void {
                $mandate = app(Mandate::class);
                $id = (int) $arguments['schluessel'];
                $gespeichert = $this->speichern(fn () => match ($arguments['status']) {
                    'gesperrt' => $mandate->sperren($id, $data['ab'], (string) $data['grund'], $data['kommentar'] ?? null),
                    'aktiv' => $mandate->entsperren($id, $data['ab'], $data['kommentar'] ?? null),
                    default => $mandate->widerrufen($id, $data['ab'], (string) $data['grund'], $data['kommentar'] ?? null),
                });
                if ($gespeichert && $arguments['status'] === 'widerrufen') {
                    Anlassfelder::nachSpeichern('mandat_widerruf', $data, fn (): array => app(Anlassnachrichten::class)->widerruf((int) auth()->id(), $id, (string) $data['ab']),
                        'Die Bestätigung des Widerrufs liegt im Ausgang.');
                }
            });
    }

    /** Erteilungsdatum und -weg korrigieren, wenn falsch erfasst (27.11.2026). Argument: schluessel */
    public function mandatErteilungKorrigierenAction(): Action
    {
        return Action::make('mandatErteilungKorrigieren')->label('Erteilung korrigieren …')->icon('heroicon-o-pencil-square')->link()->color('gray')
            ->recht(Recht::BankverbindungMitgliedAendern)
            ->modalHeading('Erteilung des Mandats korrigieren')
            ->modalDescription('Nur für ein falsch erfasstes Erteilungsdatum oder einen falschen Weg. Alter und neuer Wert und die Begründung bleiben als Korrektur stehen. '
                .'Begann das Mandat am bisherigen Erteilungstag, beginnt es danach am neuen. Schon eingereichte Lastschriften behalten ihr Datum.')
            ->schema([
                Grid::make(2)->schema([
                    DatePicker::make('erteilt_am')->label('Erteilt am')->required()->maxDate(now()),
                    Select::make('erteilungsweg')->label('Erteilt per')->required()->options(Mandate::WEGE),
                ]),
                Begruendungsfeld::korrektur(null)->placeholder('z. B. Datum laut unterschriebenem Formular'),
            ])
            ->vorbelegen(fn (array $arguments): array => (array) (DB::table('sepa_mandat')->where('id', (int) $arguments['schluessel'])->first(['erteilt_am', 'erteilungsweg']) ?? []))
            ->modalSubmitActionLabel('Korrigieren')
            ->action(fn (array $data, array $arguments) => $this->speichern(fn () => app(Mandate::class)->erteilungKorrigieren(
                (int) $arguments['schluessel'], substr((string) $data['erteilt_am'], 0, 10), (string) $data['erteilungsweg'], (string) $data['begruendung'],
            )));
    }

    /** Datum und Weg der letzten Vorabankündigung eines Mandats korrigieren (27.11.2026). Argumente: schluessel (Mandat), ankuendigung */
    public function ankuendigungKorrigierenAction(): Action
    {
        return Action::make('ankuendigungKorrigieren')->label('Ankündigung korrigieren …')->icon('heroicon-o-pencil-square')->link()->color('gray')
            ->recht(Recht::BankverbindungMitgliedAendern)
            ->modalHeading('Vorabankündigung korrigieren')
            ->modalDescription('Nur für ein falsch erfasstes Datum oder einen falschen Weg. Die Ankündigung bleibt, wie sie vermerkt wurde; die Korrektur steht mit Begründung daneben und gilt ab jetzt.')
            ->schema([
                Grid::make(2)->schema([
                    DatePicker::make('angekuendigt_am')->label('Angekündigt am')->required()->maxDate(now()),
                    Select::make('kanal')->label('Weg')->required()->live()->options(Vorabankuendigungen::KANAELE),
                    TextInput::make('ziel')->label('An (Adresse)')->required()->maxLength(300)->columnSpan(2)
                        ->visible(fn (Get $get): bool => in_array($get('kanal'), ['email', 'brief'], true))
                        ->erlaeuterung('E-Mail-Adresse bzw. Anschrift, an die die Ankündigung ging.'),
                    Select::make('weg')->label('Wie')->required()->options(AndererWeg::auswahl())->columnSpan(2)
                        ->visible(fn (Get $get): bool => $get('kanal') === 'anders'),
                ]),
                Begruendungsfeld::korrektur(null)->placeholder('z. B. stand schon auf der Beitrittserklärung vom …'),
            ])
            ->vorbelegen(function (array $arguments): array {
                $letzte = app(Vorabankuendigungen::class)->standFuerMandat((int) $arguments['schluessel'])['letzte'];
                if ($letzte === null) {
                    return [];
                }
                $weg = collect(AndererWeg::cases())->first(fn (AndererWeg $w): bool => $w->bezeichnung() === $letzte->ziel);

                return ['angekuendigt_am' => $letzte->angekuendigt_am, 'kanal' => $letzte->kanal,
                    'ziel' => in_array($letzte->kanal, ['email', 'brief'], true) ? $letzte->ziel : null, 'weg' => $weg?->value];
            })
            ->modalSubmitActionLabel('Korrigieren')
            ->action(function (array $data, array $arguments): void {
                $kanal = (string) $data['kanal'];
                $ziel = match ($kanal) {
                    'anders' => AndererWeg::from((string) $data['weg'])->bezeichnung(),
                    'portal' => null,
                    default => (string) ($data['ziel'] ?? ''),
                };
                $this->speichern(fn () => app(Vorabankuendigungen::class)->korrigieren((int) auth()->id(), (int) $arguments['ankuendigung'],
                    substr((string) $data['angekuendigt_am'], 0, 10), $kanal, $ziel, (string) $data['begruendung']));
            });
    }

    /**
     * Irrtümlich erfassten Widerruf zurücknehmen (21.11.2026): Korrektur, Begründung Pflicht. Argument: schluessel
     */
    public function mandatWiderrufZuruecknehmenAction(): Action
    {
        return Action::make('mandatWiderrufZuruecknehmen')->label('Widerruf zurücknehmen …')->icon('heroicon-o-arrow-uturn-left')->link()->color('gray')
            ->recht(Recht::BankverbindungMitgliedAendern)
            ->modalHeading('Widerruf zurücknehmen')
            ->modalDescription(function (array $arguments): string {
                $widerruf = app(Mandate::class)->letzterWiderruf((int) $arguments['schluessel']);

                return 'Nur für einen irrtümlich erfassten Widerruf'.($widerruf === null ? '' : ' (ab '.Anzeige::datum((string) $widerruf->ab).', Grund: '.$widerruf->grund.')')
                    .'. Das Mandat gilt danach so, als wäre es nie widerrufen worden. Hat der Zahler wirklich widerrufen, braucht es ein neues Mandat mit neuer Referenz.';
            })
            ->schema([
                Begruendungsfeld::korrektur(null, 'kommentar')->placeholder('z. B. irrtümlich beim falschen Mitglied erfasst'),
            ])
            ->action(fn (array $data, array $arguments) => $this->speichern(fn () => app(Mandate::class)->widerrufZuruecknehmen(
                (int) $arguments['schluessel'], (string) $data['kommentar'],
            )));
    }

    /**
     * Das eingeordnete Papier-Mandat aus dem Argument „dokument“ (Einordnen › Speichern, 28.11.2026), wenn es diesen
     * Partner betrifft, die Klasse „SEPA-Mandat“ hat und noch an keinem Mandat hängt. Das Argument kommt aus dem Browser,
     * darum die Prüfung.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function mandatsdokument(array $arguments): ?\stdClass
    {
        $id = (int) ($arguments['dokument'] ?? 0);
        if ($id <= 0 || ! Gate::allows(Recht::BankdatenSehen->value)) {
            return null;
        }

        return DB::table('dokument as d')->where('d.id', $id)->where('d.dokumentklasse', 'sepa_mandat')
            ->whereExists(fn ($q) => $q->from('dokument_bezug as b')->leftJoin('mitgliedschaft as m', 'm.id', '=', 'b.mitgliedschaft_id')
                ->whereColumn('b.dokument_id', 'd.id')->whereRaw('coalesce(b.partner_id, m.partner_id) = ?', [(int) $this->partner]))
            ->whereNotExists(fn ($q) => $q->from('sepa_mandat as s')->whereColumn('s.dokument_id', 'd.id'))
            ->first(['d.id', 'd.titel', 'd.eingangsdatum']);
    }

    /**
     * Bankverbindungen dieses Partners zur Auswahl, mit der zuletzt gültigen IBAN.
     *
     * @return array<int, string>
     */
    private function bankverbindungsauswahl(): array
    {
        $auswahl = [];
        foreach (app(Bankverbindungen::class)->fuerPartner((int) $this->partner) as $b) {
            $letzter = end($b['verlauf']);
            if ($letzter !== false) {
                $auswahl[(int) $b['id']] = Bankverbindungen::ibanAnzeigen((string) $letzter->iban).($letzter->kontoinhaber === null ? '' : ', '.$letzter->kontoinhaber);
            }
        }

        return $auswahl;
    }

    /**
     * @param  bool  $neu  neue Bankverbindung: keine Begründungspflicht, eine Ersterfassung wirkt nicht auf Bestehendes (Fachkonzept 3.8)
     * @return list<Grid|Textarea>
     */
    private static function bankfelder(bool $neu = false): array
    {
        return [
            Grid::make(3)->schema([
                Bankfelder::kontoinhaber('leer = das Mitglied selbst')->columnSpan(3)
                    ->erlaeuterung('Nur ausfüllen, wenn jemand anderes das Konto führt (z. B. Eltern oder Großeltern), so wie die Bank den Inhaber führt (Empfängerüberprüfung). Er erscheint als Zahlungspflichtiger in der Lastschriftdatei. Fundus schreibt ihn nicht selbst an; die Vorabankündigung geht an das Mitglied.'),
                Bankfelder::iban()->required()->columnSpan(2)->live(onBlur: true),
                Bankfelder::bic(),
                // Gleiches Konto schon bei jemand anderem (26.11.2026): nur Hinweis, bei Familien normal
                Bankfelder::kontohinweis(fn (Get $get, mixed $livewire): int => (int) $livewire->partner),
            ]),
            Gueltigkeitsfelder::anlass(platzhalter: 'z. B. Mandat vom … oder Schreiben vom …', neu: $neu),
        ];
    }
}
