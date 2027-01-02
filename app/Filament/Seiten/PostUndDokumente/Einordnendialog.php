<?php

declare(strict_types=1);

namespace App\Filament\Seiten\PostUndDokumente;

use App\Dokumente\Bezugsrolle;
use App\Dokumente\Eingang\KiAuftraege;
use App\Dokumente\Einordnung;
use App\Filament\Auswahlfeld;
use App\Filament\Dialogbreite;
use App\Filament\Dokumentvorschau;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Querverweise;
use App\Filament\Seiten\Kassenbuch\Auszugsfelder;
use App\Filament\Seiten\Kassenbuch\Belegliste;
use App\Filament\Seiten\Kassenbuch\Kassenbuchformular;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Tastatur;
use App\Kassenbuch\Belegabgleich;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Erkennung\Belegerkennung;
use App\Kassenbuch\PdfKontoauszuege;
use App\Kommunikation\Anlaesse;
use App\Kommunikation\Anlassnachrichten;
use App\Kommunikation\Korrespondenz;
use App\Mitglieder\Aufnahmevorschlaege;
use App\Mitglieder\Kuendigungseingang;
use App\Models\Dokument;
use App\Models\Partner;
use App\Postfach\Ursprungsabsender;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;

/**
 * „Ansehen“ in Post & Dokumente › Eingang und Ablage als geteilter Dialog (Fachkonzept 11.7 „Einordnen in der Vorschau“,
 * 23.11.2026).
 *
 * Links die Datei, rechts die Klasse (vorbelegt mit dem Vorschlag der Eingangserkennung: QR-Code, Titel oder KI) und
 * darunter, was zur Klasse gehört:
 *   - Rechnung, Quittung, Kontoauszug …: die Belegfelder, vorbelegt aus E-Rechnung, GiroCode oder KI (10.6.1), dazu
 *     optional der passende Kontoumsatz, wie in „Eingang bearbeiten“;
 *   - Kontoauszug als PDF: Konto, Nummer, Zeitraum und Endsaldo, vorbelegt aus dem Text der PDF (10.7, Auszugsfelder);
 *   - Beitrittserklärung: nach dem Speichern öffnet sich die Aufnahmemaske mit dem KI-Vorschlag (6.1, 11.9). Sie ist
 *     acht Spalten breit und passt nicht in die rechte Hälfte, darum ein eigener Dialog;
 *   - Kündigung: Mitglied (vorbelegt über die Absenderadresse, sonst Vorschläge nach dem Namen), neue Adresse hinterlegen,
 *     Zeitpunkt, Folgen und Bestätigung im selben Dialog; ein „Speichern“ erfasst alles (9.12.2026, Kuendigungseingang);
 *   - Papier-SEPA-Mandat mit „Betrifft“: nach dem Speichern weiter in der Partneransicht mit „SEPA-Mandat erfassen“,
 *     vorbelegt aus dem Dokument (28.11.2026);
 *   - alle anderen: optional ein Bezug zu einem Partner.
 * „Speichern“ schließt, „Speichern und weiter“ öffnet das nächste offene Dokument der Liste (23.11.2026,
 * Entscheidung). Erledigte Dokumente, PDFs mit mehreren Schriftstücken (die teilt „Eingang bearbeiten“) und Personen
 * ohne Recht zum Bearbeiten sehen den Dialog wie bisher: Vorschau, Angaben und Versionen, dazu ‹ › bzw. ←/→ durch die
 * Liste (Blaettern, 28.11.2026).
 *
 * Die Klasse lässt sich auch hier ohne Begründung ändern (23.11.2026). Das Speichern selbst tut
 * App\Dokumente\Einordnung in einer Transaktion. Erwartet von der Seite: arten(), regelnBeachten(), die Aktion „alsMitglied“ (Aufnahmedialog) und Blaettern.
 */
trait Einordnendialog
{
    /** Das nächste offene Dokument, das nach dem Ablauf im Partnerpanel kommt („Speichern und weiter“) */
    public ?int $nachPartnerpanel = null;

    /** Gültiger Beleg zum Dokument mit IBAN und noch ohne Buchung, also eine Rechnung, die noch zu bezahlen ist */
    private function zuBezahlen(int $dokumentId): ?int
    {
        $id = DB::table('beleg')->where('dokument_id', $dokumentId)->whereNull('storniert_am')->whereNull('ersetzt_durch')
            ->whereNotNull('iban_verschluesselt')->whereNotNull('betrag')
            ->whereNotExists(fn ($q) => $q->from('belegverknuepfung as v')->whereColumn('v.beleg_id', 'beleg.id'))->value('id');

        return $id === null ? null : (int) $id;
    }

    protected function ansehenAktion(): Action
    {
        // Enter auf einer markierten Zeile öffnet das Fenster (Tastatur, wie in den anderen Listen)
        return Tastatur::markieren(Action::make('ansehen'), 'oeffnen')->label('Ansehen')->icon('heroicon-o-document-magnifying-glass')->iconButton()
            ->tooltip(fn (Dokument $record): string => $this->einordnenMoeglich($record) ? 'Ansehen und einordnen' : 'Ansehen')
            ->modalHeading(fn (Dokument $record): string => $record->titel)
            ->modalWidth(Dialogbreite::BREIT)
            ->modalContent(fn (Dokument $record): ?\Illuminate\Contracts\View\View => $this->einordnenMoeglich($record) ? null : Dokumentliste::ansicht($record->id))
            ->schema(fn (Dokument $record): array => $this->einordnenMoeglich($record) ? $this->einordnenFormular($record) : [])
            ->vorbelegen(function (Dokument $record): array {
                // Geöffnet: KI-Vorschläge daran sind nicht mehr „neu“ (23.11.2026, Entscheidung „bis jemand ihn ansieht“)
                app(KiAuftraege::class)->gesehen($record->id);

                return $this->einordnenMoeglich($record) ? $this->einordnenWerte($record) : [];
            })
            ->modalSubmitAction(fn (Action $action, Dokument $record): Action|false => $this->einordnenMoeglich($record)
                ? $action->label('Speichern') : false)
            ->modalCancelActionLabel(fn (Dokument $record): string => $this->einordnenMoeglich($record) ? 'Abbrechen' : 'Schließen')
            // In der reinen Ansicht bekäme sonst „‹“ den Fokus und zeigte seinen Tooltip; beim Einordnen das erste Feld
            ->modalAutofocus(fn (Dokument $record): bool => $this->einordnenMoeglich($record))
            ->extraModalFooterActions(fn (Action $action, Dokument $record): array => [
                ...($this->einordnenMoeglich($record) ? [
                    $action->makeModalSubmitAction('speichernUndWeiter', ['weiter' => true])->label('Speichern und weiter')->color('gray'),
                ] : []),
                // Erledigt: von hier aus ändern (Klasse, Belegangaben …), im selben geteilten Dialog (24.11.2026)
                Action::make('zuAendern')->label('Ändern')->icon('heroicon-o-pencil-square')->color('gray')
                    ->visible(! $this->einordnenMoeglich($record) && $this->aenderbar($record) && Gate::allows(Recht::DokumenteBearbeiten->value))
                    ->action(fn () => $this->replaceMountedAction('aendern', context: ['table' => true, 'recordKey' => (string) $record->id])),
                // Teilen gehört nach „Eingang bearbeiten“: Pflicht bei mehreren erkannten Schriftstücken, sonst bei jeder
                // mehrseitigen PDF im Eingang möglich (24.11.2026)
                Action::make('teilen')->label('In „Eingang bearbeiten“ teilen')->icon('heroicon-o-scissors')
                    ->color(fn (): string => $this->mussGeteiltWerden($record) ? 'warning' : 'gray')
                    ->visible(($this->mussGeteiltWerden($record) || ($record->offen && app(Einordnung::class)->teilbar($record->letzte_version_id)))
                        && Gate::allows(Recht::DokumenteBearbeiten->value))
                    ->url(Stapelpruefung::getUrl(['version' => $record->letzte_version_id])),
                // Erkannte Rechnung gleich bezahlen: Belegliste mit dem GiroCode-Fenster (10.6.2, 2.12.2026)
                Action::make('bezahlen')->label('Bezahlen')->icon('heroicon-o-qr-code')->color('gray')
                    ->visible(! $this->einordnenMoeglich($record) && $this->zuBezahlen($record->id) !== null && Gate::allows(Recht::KassenbuchBuchen->value))
                    ->url(fn (): ?string => ($beleg = $this->zuBezahlen($record->id)) === null ? null : Querverweise::belegBezahlen($beleg)),
                ...Dokumentvorschau::mailknoepfe($record->id, DB::table('dokument_version')->where('id', $record->letzte_version_id)->value('mime')),
                Action::make('herunterladen')->label('Herunterladen')->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->url(Dokumentliste::dateiadresse($record->letzte_version_id, true)),
                // Nur, was der Browser anzeigt; eine XML-Datei käme dort nur als Download
                Action::make('tab')->label('In neuem Tab öffnen')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->visible($this->anzeigbar($record))
                    ->url(Dokumentliste::dateiadresse($record->letzte_version_id), shouldOpenInNewTab: true),
                // Blättern nur in der reinen Ansicht (28.11.2026, T1): Beim Einordnen verwürfe es die Eingaben
                ...($this->einordnenMoeglich($record) ? [] : [$this->blaetternAktion('ansehen', -1), $this->blaetternAktion('ansehen', 1)]),
            ])
            ->action(function (array $data, array $arguments, Dokument $record): void {
                // Die Reihenfolge der Liste vor dem Speichern merken: Danach ist das Dokument oft erledigt und nicht mehr darin
                $folgende = ($arguments['weiter'] ?? false) === true ? $this->folgendeDokumente($record->id) : [];
                $art = (string) $data['dokumentklasse'];
                // Kündigung eines Mitglieds: einordnen, Adresse hinterlegen und Kündigung erfassen in einem Schritt (9.12.2026)
                if ($this->kuendigungErfassbar($art, $data['partner_id'] ?? null)) {
                    $this->kuendigungSpeichern($data, $record, $folgende, ($arguments['weiter'] ?? false) === true);

                    return;
                }
                $belegId = null;
                $auszug = $this->auszugAngaben($data, $record, $art);
                if (! $this->regelnBeachten(function () use ($data, $record, $art, $auszug, &$belegId): void {
                    $belegId = app(Einordnung::class)->einordnen($record->id, $art,
                        titel: ($data['titel'] ?? null) ?: null,
                        beleg: $this->belegAngaben($data, $art),
                        bezug: ($data['partner_id'] ?? null) ? ['partner_id' => (int) $data['partner_id'],
                            'rolle' => Bezugsrolle::from((string) ($data['rolle'] ?? Bezugsrolle::Betrifft->value))] : null,
                        auszug: $auszug,
                    );
                })) {
                    return;
                }
                Notification::make()->success()->title('Eingeordnet')
                    ->body($belegId === null ? null : 'Beleg '.DB::table('beleg')->where('id', $belegId)->value('belegnummer').' angelegt.')->send();
                if ($auszug !== null) {
                    Auszugsfelder::melden($auszug);
                }
                $this->flushCachedTableRecords();

                // Kündigung, Papier-Mandat oder Stammdatenänderung mit „Betrifft“: weiter in der Partneransicht im Seitenpanel über
                // dem Eingang (5.12.2026); bei „Speichern und weiter“ danach das nächste Dokument
                $weiter = ($data['partner_id'] ?? null) ? $this->weiterNachEinordnen($art, $record->id, (int) $data['partner_id']) : null;
                if ($weiter !== null) {
                    $this->nachPartnerpanel = ($arguments['weiter'] ?? false) === true ? $this->naechstesOffenes($folgende) : null;
                    $this->dispatch('fu-partnerpanel', url: $weiter, ablauf: $art !== 'stammdatenaenderung');

                    return;
                }
                if (($arguments['weiter'] ?? false) === true) {
                    $naechstes = $this->naechstesOffenes($folgende);
                    if ($naechstes === null) {
                        Notification::make()->info()->title('Keine weiteren offenen Dokumente in dieser Liste')->send();

                        return;
                    }
                    $this->replaceMountedAction('ansehen', context: ['table' => true, 'recordKey' => (string) $naechstes]);

                    return;
                }
                // Beitrittserklärung, die noch niemandem gehört: gleich die Aufnahmemaske (mit KI-Vorschlag, wenn schon da)
                if ($art === Aufnahmevorschlaege::DOKUMENTKLASSE && ($data['partner_id'] ?? null) === null
                    && Gate::allows(Recht::MitgliedAendern->value) && $this->ohneBezug($record->id)) {
                    $this->replaceMountedAction('alsMitglied', context: ['table' => true, 'recordKey' => (string) $record->id]);

                    return;
                }
            });
    }

    /** Nach dem Ablauf im Partnerpanel: bei „Speichern und weiter“ das nächste offene Dokument */
    #[On('partnerpanel-geschlossen')]
    public function nachDemPartnerpanel(): void
    {
        $naechstes = $this->nachPartnerpanel;
        $this->nachPartnerpanel = null;
        if ($naechstes !== null) {
            $this->mountAction('ansehen', context: ['table' => true, 'recordKey' => (string) $naechstes]);
        }
    }

    /**
     * Wohin „Speichern“ nach dem Einordnen führt (28.11.2026, A8): eine Kündigung zu „Kündigung erfassen“ mit dem
     * Eingangsdatum des Schreibens, ein Papier-Mandat zu „SEPA-Mandat erfassen“, vorbelegt und mit dem Dokument verknüpft.
     * Wie bei der Beitrittserklärung; nur mit dem Recht dazu, sonst null.
     */
    private function weiterNachEinordnen(string $art, int $dokumentId, int $partnerId): ?string
    {
        return match ($art) {
            // Eine Kündigung erfasst der Dialog selbst (kuendigungSpeichern); kommt sie hier an, ist es kein Mitglied oder schon
            // gekündigt, und es bleibt beim Einordnen (9.12.2026)
            'sepa_mandat' => Gate::allows(Recht::BankdatenSehen->value) && Gate::allows(Recht::BankverbindungMitgliedAendern->value)
                ? Dokumentliste::mandatErfassenUrl($dokumentId) : null,
            // Neue Anschrift, E-Mail oder Bankverbindung: die Übersicht des Partners mit allen Knöpfen zum Ändern (W3)
            'stammdatenaenderung' => Gate::allows(Recht::MitgliedAendern->value) ? PartnerAnsicht::getUrl(['partner' => $partnerId, 'reiter' => 'uebersicht']) : null,
            default => null,
        };
    }

    /** Text unter „Betrifft“: was nach „Speichern“ kommt */
    private static function weiterHinweis(?string $art): ?string
    {
        return match ($art) {
            'sepa_mandat' => Gate::allows(Recht::BankdatenSehen->value) && Gate::allows(Recht::BankverbindungMitgliedAendern->value)
                ? 'Nach „Speichern“ öffnet sich „SEPA-Mandat erfassen“ rechts im Seitenpanel, vorbelegt und mit diesem Dokument verknüpft, danach die Bestätigung.' : null,
            'stammdatenaenderung' => Gate::allows(Recht::MitgliedAendern->value)
                ? 'Nach „Speichern“ öffnet sich der Partner rechts im Seitenpanel: Anschrift, E-Mail oder Bankverbindung dort ändern, dann schließen.' : null,
            default => null,
        };
    }

    /** Offen, mit Recht, eine Datei da und kein Stapel, der erst geteilt werden muss */
    private function einordnenMoeglich(Dokument $record): bool
    {
        return $record->offen && ! $record->kennwort_noetig
            && Gate::allows(Recht::DokumenteBearbeiten->value) && ! $this->mussGeteiltWerden($record);
    }

    private function mussGeteiltWerden(Dokument $record): bool
    {
        // Ohne offene Analyse gibt es nichts zu teilen; das steht schon in der Zeile (stapel_stand)
        return $record->getAttribute('stapel_stand') === 'offen' && app(Einordnung::class)->mussGeteiltWerden($record->letzte_version_id);
    }

    private function anzeigbar(Dokument $record): bool
    {
        return in_array(DB::table('dokument_version')->where('id', $record->letzte_version_id)->value('mime'), Dokumentliste::ANZEIGBAR, true);
    }

    /** Lässt sich das Dokument als PDF-Kontoauszug erfassen (10.7)? Offene PDF der Klasse „Kontoauszug“, mit dem Recht zu buchen */
    private function auszugMoeglich(Dokument $record, mixed $art): bool
    {
        return $art === 'kontoauszug' && $record->offen && Gate::allows(Recht::KassenbuchBuchen->value) && PdfKontoauszuege::erfassbar($record->id);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{geldkontoId: int, nummer: string, jahr: int, von: string, bis: string, endsaldo: string, abgleich: bool, erklaerung: ?string}|null
     */
    private function auszugAngaben(array $data, Dokument $record, string $art): ?array
    {
        return ($data['auszug'] ?? false) === true && $this->auszugMoeglich($record, $art) ? Auszugsfelder::angaben($data) : null;
    }

    /** @return array<int, Component|Field> */
    private function einordnenFormular(Dokument $record): array
    {
        $vorschlagArt = $this->artVorschlag($record);
        $belegvorschlag = app(Belegerkennung::class)->zumDokument($record->id);
        $darfBuchen = Gate::allows(Recht::KassenbuchBuchen->value) && $record->beleg_id === null;
        $mitBeleg = fn (Get $get): bool => $darfBuchen && $this->belegartZu($get('dokumentklasse')) !== null && (bool) $get('beleg');
        $auszugMoeglich = fn (Get $get): bool => $this->auszugMoeglich($record, $get('dokumentklasse'));
        $mitAuszug = fn (Get $get): bool => (bool) $get('auszug') && $auszugMoeglich($get);
        // Passende Kontoumsätze zu dem, was gerade in den Feldern steht, nicht nur zum KI-Vorschlag beim Öffnen
        // (23.11.2026)
        $suche = Belegliste::umsatzsuche();
        $aufnahme = app(Aufnahmevorschlaege::class)->zumDokument($record->id, false);
        // Kündigung (9.12.2026): wer geschrieben hat, einmal je Öffnen
        $absender = app(Kuendigungseingang::class)->vorschlaege($record->id, (int) Auth::id());
        $kuendigung = fn (Get $get): bool => $get('dokumentklasse') === 'kuendigung' && Gate::allows(Recht::MitgliedAendern->value);

        return [
            // Über die ganze Breite des Dialogs: kompakt.blade.php macht das Raster eines Dialogs sonst zweispaltig, und
            // Vorschau samt Feldern stand in der linken Hälfte (23.11.2026). Rechts die Felder
            // zweispaltig (28.11.2026): Einspaltig lagen Kontoumsatz und Kategorie bei 1366×768 unter dem Bildrand.
            // Die Vorschau dafür etwas schmaler (5 von 9 statt 3 von 5 Teilen)
            Grid::make(['default' => 1, 'lg' => 9])->columnSpanFull()->schema([
                View::make('filament.teile.dokument-vorschau')->columnSpan(['lg' => 5])->viewData(Dokumentvorschau::daten(
                    $record->id, $record->letzte_version_id,
                    DB::table('dokument_version')->where('id', $record->letzte_version_id)->value('mime'),
                    'Für diese Datei zeigt der Browser keine Vorschau. Die Angaben rechts '
                        .'stammen aus der Datei selbst; ansehen lässt sie sich über „Herunterladen“.',
                )),
                Grid::make(['default' => 1, 'md' => 2])->columnSpan(['lg' => 4])->schema([
                    Select::make('dokumentklasse')->label('Dokumentklasse')->options($this->arten())->required()->live()
                        ->hint($vorschlagArt['quelle'] ?? null)
                        ->erlaeuterung('Bestimmt, wer das Dokument sehen darf, wie lange es aufbewahrt wird und wie es weitergeht.')
                        ->afterStateUpdated(function (Set $set, ?string $state) use ($record): void {
                            $set('belegart', $this->belegartZu($state));
                            $auszug = $this->auszugMoeglich($record, $state);
                            $set('auszug', $auszug);
                            foreach ($auszug ? Auszugsfelder::werte($record->id) : [] as $feld => $wert) {
                                $set($feld, $wert);
                            }
                            // Rechnung, Quittung, Kontoauszug werden immer gebucht; Vertrag, Bescheid … nur auf Wunsch (10.6).
                            // Ein PDF-Kontoauszug ist mit seinen Angaben erledigt, ein Beleg dazu ist möglich, aber nicht nötig (10.7)
                            $set('beleg', ! $auszug && in_array($state, Dokument::BELEGPFLICHTIG, true));
                        }),
                    TextInput::make('titel')->label('Titel')->required()->maxLength(200),
                    // PDF-Kontoauszug (10.7): Konto, Nummer, Zeitraum und Endsaldo, vorbelegt aus dem Text der PDF
                    Toggle::make('auszug')->label('Als Kontoauszug erfassen')->live()->columnSpanFull()->visible($auszugMoeglich)
                        ->erlaeuterung('Verbindet die PDF mit den Kontoumsätzen ihres Zeitraums. Umsätze entstehen daraus nicht; sie kommen aus der camt-Datei.'),
                    Group::make(Auszugsfelder::felder())->columns(['default' => 1, 'md' => 2])->columnSpanFull()->visible($mitAuszug),
                    // Beleg (10.6, 10.6.1): dieselben Felder wie „Als Beleg erfassen“
                    Toggle::make('beleg')->label('Beleg im Kassenbuch anlegen')->live()->columnSpanFull()
                        ->visible(fn (Get $get): bool => $darfBuchen && $this->belegartZu($get('dokumentklasse')) !== null),
                    Group::make(Belegliste::belegfelder(vorschlag: $belegvorschlag,
                        nachAenderung: fn (Get $get, Set $set) => Belegliste::umsatzNeuWaehlen($suche, $get, $set)))
                        ->columns(['default' => 1, 'md' => 2])->columnSpanFull()->visible($mitBeleg),
                    // Immer sichtbar, wenn ein Beleg entsteht: Auch ohne KI-Vorschlag kann ein von Hand eingegebener Betrag passen
                    Select::make('umsatz_id')->label('Kontoumsatz zuordnen (optional)')->live()->columnSpanFull()
                        ->options(fn (Get $get): array => Belegliste::trefferauswahl($suche($get)))
                        ->placeholder(fn (Get $get): string => $suche($get) === [] ? 'Kein passender Kontoumsatz zu Betrag und Datum' : 'Keinen zuordnen')
                        ->visible($mitBeleg)
                        ->erlaeuterung('Fundus sucht nach Betrag und Datum (dazu Aussteller, Rechnungsnummer, IBAN) und sucht neu, sobald sich eins davon ändert. '
                            .'Ist der Umsatz schon gebucht, wird der Beleg mit dieser Buchung verknüpft; sonst entsteht eine Buchung mit der Kategorie.'),
                    Select::make('kategorie_id')->label('Kategorie')->searchable()->columnSpanFull()
                        ->options(fn (Get $get): array => Kassenbuchformular::kategorien(Kassenbuchformular::datum($get('belegdatum'))))
                        ->visible(fn (Get $get): bool => $mitBeleg($get) && Belegliste::offenerUmsatzGewaehlt($suche, $get))
                        ->required(fn (Get $get): bool => $mitBeleg($get) && Belegliste::offenerUmsatzGewaehlt($suche, $get))
                        ->hint(Belegliste::kategorieQuelle($belegvorschlag)),

                    // Beitrittserklärung: weiter in der Aufnahmemaske
                    Text::make(fn (): string => self::aufnahmeHinweis($aufnahme))->columnSpanFull()
                        ->visible(fn (Get $get): bool => $get('dokumentklasse') === Aufnahmevorschlaege::DOKUMENTKLASSE
                            && Gate::allows(Recht::MitgliedAendern->value) && $record->bezuege === null),

                    // Ohne Beleg: optional, wen es betrifft (eine Beitrittserklärung bekommt ihren Bezug durch die Aufnahme).
                    // Bei einer Kündigung heißt das Feld „Mitglied“ (leer: nur einordnen); ohne bekannte Adresse schlägt Fundus
                    // Mitglieder nach dem Absendernamen vor (9.12.2026)
                    Auswahlfeld::partner('partner_id', 'Betrifft (optional)')->columnSpanFull()
                        ->label(fn (Get $get): string => $kuendigung($get) ? 'Mitglied' : 'Betrifft (optional)')
                        ->options(fn (Get $get): array => $kuendigung($get) ? $absender['nach_name'] : [])
                        ->visible(fn (Get $get): bool => ! $mitBeleg($get) && ! $mitAuszug($get) && $get('dokumentklasse') !== Aufnahmevorschlaege::DOKUMENTKLASSE)
                        ->erlaeuterung('Verknüpft das Dokument mit einem Partner; es erscheint dann in dessen Verlauf.'),
                    // Bei einer Mail: Passt der (ursprüngliche) Absender zum gewählten Partner? Weitergeleitete Mails zählen
                    // mit dem Absender aus dem Original (5.12.2026)
                    Text::make(fn (Get $get): string => (string) $this->absenderHinweis($record, $get('partner_id')))->columnSpanFull()
                        ->visible(fn (Get $get): bool => ! $mitBeleg($get) && $this->absenderHinweis($record, $get('partner_id')) !== null),
                    ...$this->kuendigungsfelder($record, $absender, $kuendigung),
                    Select::make('rolle')->label('Wie')->default(Bezugsrolle::Betrifft->value)
                        ->visible(fn (Get $get): bool => ! $mitBeleg($get) && filled($get('partner_id')) && ! $kuendigung($get))
                        ->required(fn (Get $get): bool => filled($get('partner_id')))
                        ->options(array_column(array_map(fn (Bezugsrolle $r): array => [$r->value, $r->value], Bezugsrolle::cases()), 1, 0)),
                    Text::make(fn (Get $get): string => (string) self::weiterHinweis($get('dokumentklasse')))->columnSpanFull()
                        ->visible(fn (Get $get): bool => ! $mitBeleg($get) && filled($get('partner_id')) && ! $kuendigung($get) && self::weiterHinweis($get('dokumentklasse')) !== null),
                ]),
            ]),
        ];
    }

    /**
     * Felder der Kündigung im Ansehen-Dialog (9.12.2026, Fachkonzept 6.2): neue Absenderadresse hinterlegen, Eingang,
     * Zeitpunkt (Ende des Geschäftsjahres vorbelegt), Folgen und Bestätigung. Nur für Mitglieder, die noch nicht gekündigt haben;
     * sonst sagt ein Hinweis, dass nur eingeordnet wird.
     *
     * @param  array{adresse: ?string, name: ?string, weitergeleitet: bool, partner_id: ?int, nach_name: array<int, string>}  $absender
     * @param  \Closure(Get): bool  $kuendigung
     * @return list<Component|Field>
     */
    private function kuendigungsfelder(Dokument $record, array $absender, \Closure $kuendigung): array
    {
        $dienst = app(Kuendigungseingang::class);
        $erfassbar = fn (Get $get): bool => $kuendigung($get) && $this->kuendigungErfassbar('kuendigung', $get('partner_id'));
        $anlaesse = app(Anlaesse::class);

        return [
            Text::make(fn (Get $get): string => (string) $this->kuendigungHinweis($get('partner_id')))->columnSpanFull()
                ->visible(fn (Get $get): bool => $kuendigung($get) && $this->kuendigungHinweis($get('partner_id')) !== null),
            Toggle::make('email_hinterlegen')->columnSpanFull()
                ->label('„'.$absender['adresse'].'“ beim Mitglied hinterlegen')
                ->visible(fn (Get $get): bool => $erfassbar($get) && $absender['adresse'] !== null && ! $dienst->bekannt((int) $get('partner_id'), (string) $absender['adresse']))
                ->erlaeuterung('Kommt als weitere E-Mail-Adresse dazu; die bisherigen bleiben. Welche Fundus nimmt, steht in der Partneransicht.'),
            DatePicker::make('eingang_am')->label('Kündigung eingegangen am')->required($erfassbar)->live()->maxDate(now()->toDateString())
                ->visible($erfassbar),
            Radio::make('zeitpunkt')->label('Mitglied bis')->columnSpanFull()->required($erfassbar)->live()
                ->options(fn (Get $get): array => $dienst->zeitpunkte((string) ($get('eingang_am') ?: now()->toDateString())))
                ->visible($erfassbar)
                ->erlaeuterung('Zum Ende des Geschäftsjahres geht immer, auch wenn die Frist laut Satzung nicht mehr reicht; Fundus vermerkt das dann im Änderungsprotokoll.'),
            Gueltigkeitsfelder::letzterTag('Mitglied bis einschließlich', 'beendet_ab')->required(fn (Get $get): bool => $erfassbar($get) && $get('zeitpunkt') === Kuendigungseingang::DATUM)
                ->visible(fn (Get $get): bool => $erfassbar($get) && $get('zeitpunkt') === Kuendigungseingang::DATUM)
                ->erlaeuterung('Ein Tag vor dem Satzungstermin, der nicht das Ende des Geschäftsjahres ist, braucht einen Anlass.'),
            Toggle::make('folgen')->label('Beitrag und Lastschriftmandat zum Austritt beenden')->visible($erfassbar)
                ->erlaeuterung('Die Beitragsvereinbarung endet zum Austritt, das Beitragsmandat wird ab dann widerrufen, wenn keine andere Mitgliedschaft es braucht. Bis dahin wird wie gewohnt eingezogen.'),
            Toggle::make('bestaetigung')->label('Kündigungsbestätigung in den Ausgang legen')
                ->visible(fn (Get $get): bool => $erfassbar($get) && $anlaesse->haekchen('kuendigung'))
                ->erlaeuterung('Aus der Vorlage „Kündigungsbestätigung“, als Antwort auf diese Mail, wenn sie eine ist. Im Ausgang lässt sie sich vor der Freigabe ändern oder verwerfen.'),
            Text::make('Die Kündigungsbestätigung kommt nach dem Speichern automatisch in den Ausgang.')->columnSpanFull()
                ->visible(fn (Get $get): bool => $erfassbar($get) && $anlaesse->automatisch('kuendigung')),
            Gueltigkeitsfelder::anlass(beenden: true, platzhalter: 'z. B. Beschluss des Vorstands', feld: 'beendet_ab')->rows(1)->columnSpanFull()->visible($erfassbar),
        ];
    }

    /** Lässt sich die Kündigung hier erfassen? Klasse Kündigung, Recht, ein Mitglied, das noch nicht gekündigt hat */
    private function kuendigungErfassbar(string $art, mixed $partnerId): bool
    {
        if ($art !== 'kuendigung' || ! is_numeric($partnerId) || ! Gate::allows(Recht::MitgliedAendern->value)) {
            return false;
        }
        $dienst = app(Kuendigungseingang::class);
        $m = $dienst->mitgliedschaft((int) $partnerId);

        return $m !== null && $dienst->schonGekuendigtBis($m) === null;
    }

    /** Warum hier nur eingeordnet wird: kein Mitglied oder schon gekündigt; null, wenn die Kündigung erfassbar ist */
    private function kuendigungHinweis(mixed $partnerId): ?string
    {
        if (! is_numeric($partnerId)) {
            return null;
        }
        $dienst = app(Kuendigungseingang::class);
        $m = $dienst->mitgliedschaft((int) $partnerId);
        if ($m === null) {
            return '⚠ Heute kein Mitglied: Das Schreiben wird nur eingeordnet und diesem Partner zugeordnet.';
        }
        $bis = $dienst->schonGekuendigtBis($m);

        return $bis === null ? null : '✓ Schon gekündigt: Mitglied bis einschließlich '.Anzeige::datum($bis).'. Das Schreiben wird nur eingeordnet.';
    }

    /**
     * Kündigung speichern und weiter (9.12.2026): eine Transaktion im Dienst, danach „Beitrag klären“ im Seitenpanel, wenn
     * ein schon erhobener Beitrag zu hoch ist, sonst gleich die Kündigungsbestätigung laut Anlass, und bei „Speichern und weiter“
     * das nächste offene Dokument.
     *
     * @param  array<string, mixed>  $data
     * @param  list<int>  $folgende
     */
    private function kuendigungSpeichern(array $data, Dokument $record, array $folgende, bool $weiter): void
    {
        $dienst = app(Kuendigungseingang::class);
        $partner = (int) $data['partner_id'];
        $absender = $dienst->vorschlaege($record->id, (int) Auth::id());
        $ergebnis = null;
        if (! $this->regelnBeachten(function () use ($dienst, $data, $record, $partner, $absender, &$ergebnis): void {
            $eingang = (string) $data['eingang_am'];
            $ergebnis = $dienst->erfassen($record->id, $partner, $eingang,
                $dienst->beendetAb((string) $data['zeitpunkt'], $eingang, $data['beendet_ab'] ?? null),
                titel: ($data['titel'] ?? null) ?: null,
                adresse: ($data['email_hinterlegen'] ?? false) ? $absender['adresse'] : null,
                folgen: (bool) ($data['folgen'] ?? false),
                kommentar: ($data['kommentar'] ?? null) ?: null);
        }) || $ergebnis === null) {
            return;
        }
        Notification::make()->success()->title('Kündigung erfasst')
            ->body('Mitglied bis einschließlich '.Anzeige::datum(date('Y-m-d', (int) strtotime($ergebnis['beendet_ab'].' -1 day'))).'.'
                .($ergebnis['adresse'] === null ? '' : ' '.$ergebnis['adresse'].' ist jetzt beim Mitglied hinterlegt.'))->send();
        $this->flushCachedTableRecords();
        $naechstes = $weiter ? $this->naechstesOffenes($folgende) : null;

        // Schon erhobener Beitrag zu hoch: erst klären, danach die Bestätigung (wie in der Partneransicht, 7.6)
        $anlaesse = app(Anlaesse::class);
        $bestaetigung = $anlaesse->automatisch('kuendigung') || ($anlaesse->haekchen('kuendigung') && ($data['bestaetigung'] ?? false));
        if (Gate::allows(Recht::KassenbuchBuchen->value) && ($fall = $dienst->beitragsfall($ergebnis['mitgliedschaft_id'])) !== null) {
            $this->nachPartnerpanel = $naechstes;
            $this->dispatch('fu-partnerpanel', ablauf: true, url: PartnerAnsicht::getUrl(['partner' => $partner, 'reiter' => 'uebersicht',
                'action' => 'beitragKlaeren', 'actionArguments' => ['mitgliedschaft' => $ergebnis['mitgliedschaft_id'],
                    'beitragsart' => $fall['beitragsart_id'], 'jahr' => $fall['beitragsjahr'], 'bestaetigung' => $bestaetigung, 'dokument' => $record->id]]));

            return;
        }
        if ($bestaetigung) {
            $nachricht = app(Anlassnachrichten::class)->kuendigungsbestaetigung((int) Auth::id(), $partner,
                eingangsmailId: Kuendigungseingang::beantwortbareMail($record->id, $partner));
            $nachricht['hinweis'] !== null
                ? Notification::make()->warning()->title($nachricht['hinweis'])->persistent()->send()
                : Notification::make()->success()->title('Die Kündigungsbestätigung liegt im Ausgang.')->send();
        }
        if ($weiter) {
            $naechstes === null
                ? Notification::make()->info()->title('Keine weiteren offenen Dokumente in dieser Liste')->send()
                : $this->replaceMountedAction('ansehen', context: ['table' => true, 'recordKey' => (string) $naechstes]);
        }
    }

    /** @var array<string, ?string> Je Dokument und Partner nur einmal je Anfrage die Mail lesen */
    private array $absenderHinweise = [];

    /** Absenderprüfung für .eml-Dokumente (siehe Ursprungsabsender); null bei anderen Dokumenten oder ohne Partner. */
    private function absenderHinweis(Dokument $record, mixed $partnerId): ?string
    {
        if (! filled($partnerId)) {
            return null;
        }
        $schluessel = $record->id.'/'.(int) $partnerId;
        if (! array_key_exists($schluessel, $this->absenderHinweise)) {
            $mailId = app(Korrespondenz::class)->mailZumDokument((int) $record->id);
            $this->absenderHinweise[$schluessel] = $mailId === null ? null
                : app(Ursprungsabsender::class)->hinweis($mailId, (int) $partnerId, (int) Auth::id());
        }

        return $this->absenderHinweise[$schluessel];
    }

    /** @return array<string, mixed> */
    private function einordnenWerte(Dokument $record): array
    {
        $art = $record->dokumentklasse ?? ($this->artVorschlag($record)['art'] ?? null);
        // Nur Arten, in die die Person einordnen darf (4.3)
        $art = $art !== null && array_key_exists($art, $this->arten()) ? $art : null;

        $vorschlag = app(Belegerkennung::class)->zumDokument($record->id);
        $auszug = $this->auszugMoeglich($record, $art);

        return [
            'dokumentklasse' => $art,
            'titel' => $record->titel,
            'auszug' => $auszug,
            ...($auszug ? Auszugsfelder::werte($record->id) : []),
            'beleg' => ! $auszug && in_array($art, Dokument::BELEGPFLICHTIG, true),
            'geschaeftsjahr_id' => Belegliste::aktuellesJahr(),
            'belegart' => $this->belegartZu($art),
            'belegdatum' => $record->eingangsdatum,
            ...Belegliste::vorschlagWerte($vorschlag),
            // Der passende Kontoumsatz und die Kategorie, wie früher im Ablegen-Dialog von „Eingang bearbeiten“ (10.6.1)
            'umsatz_id' => $vorschlag === null ? null : (app(Belegabgleich::class)->umsaetze($vorschlag['felder'])[0]['id'] ?? null),
            'kategorie_id' => $vorschlag['kategorie']['id'] ?? null,
            'beschreibung' => Belege::dateiname($record->id),
            'rolle' => Bezugsrolle::Betrifft->value,
            // Wen es schon betrifft: bei einer Mail ihr (bestätigter oder vorgeschlagener) Partner, sonst ein vorhandener Bezug
            'partner_id' => DB::table('eingangsmail')->where('dokument_id', $record->id)->value('partner_id')
                ?? DB::table('dokument_bezug')->where('dokument_id', $record->id)->whereNotNull('partner_id')->orderBy('id')->value('partner_id')
                ?? ($art === 'kuendigung' ? app(Kuendigungseingang::class)->vorschlaege($record->id, (int) Auth::id())['partner_id'] : null),
            // Kündigung: Eingang des Schreibens, Austritt zum Ende des Geschäftsjahres, Folgen und neue Adresse vorbelegt an
            'eingang_am' => substr((string) $record->eingangsdatum, 0, 10) ?: now()->toDateString(),
            'zeitpunkt' => Kuendigungseingang::GJ,
            'folgen' => true,
            'email_hinterlegen' => true,
            'bestaetigung' => app(Anlaesse::class)->vorbelegt('kuendigung'),
        ];
    }

    /**
     * Art aus der Eingangserkennung (der eine Teil der offenen Analyse): Schlüssel und woher sie kommt.
     *
     * @return array{art: string, quelle: ?string}|null
     */
    private function artVorschlag(Dokument $record): ?array
    {
        $teile = app(Einordnung::class)->offeneTeile($record->letzte_version_id);
        // Ein Teil eines aufgeteilten Stapels wartet im Eingang (26.11.2026): der Vorschlag aus „Eingang bearbeiten“
        $teil = $teile[0] ?? app(Einordnung::class)->teilImStapel($record->id);
        if ($teil === null || $teil->dokumentklasse === null) {
            return null;
        }

        return ['art' => $teil->dokumentklasse, 'quelle' => Stapelpruefung::QUELLEN[$teil->artQuelle ?? ''] ?? null];
    }

    /** Die erste aktive Belegart zur Dokumentklasse, sonst null (dann gibt es keinen Beleg) */
    private function belegartZu(?string $dokumentklasse): ?string
    {
        if ($dokumentklasse === null || $dokumentklasse === '') {
            return null;
        }
        $schluessel = DB::table('belegart')->where('dokumentklasse', $dokumentklasse)->where('aktiv', true)->orderBy('reihenfolge')->value('schluessel');

        return $schluessel === null ? null : (string) $schluessel;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{geschaeftsjahr_id: int, belegart: string, belegdatum: string, aussteller: ?string, betrag: ?string, rechnungsnummer: ?string, zahlungsreferenz: ?string, iban: ?string, umsatz_id: ?int, kategorie_id: ?int, beschreibung: ?string}|null
     */
    private function belegAngaben(array $data, string $art): ?array
    {
        if (($data['beleg'] ?? false) !== true || $this->belegartZu($art) === null || ! Gate::allows(Recht::KassenbuchBuchen->value)
            || ! isset($data['geschaeftsjahr_id'], $data['belegart'], $data['belegdatum'])) {
            return null;
        }

        return [
            'geschaeftsjahr_id' => (int) $data['geschaeftsjahr_id'],
            'belegart' => (string) $data['belegart'],
            'belegdatum' => (string) $data['belegdatum'],
            'aussteller' => ($data['aussteller'] ?? null) ?: null,
            'betrag' => Belegliste::betrag($data['betrag'] ?? null),
            'rechnungsnummer' => ($data['rechnungsnummer'] ?? null) ?: null,
            'zahlungsreferenz' => ($data['zahlungsreferenz'] ?? null) ?: null,
            'iban' => ($data['iban'] ?? null) ?: null,
            'umsatz_id' => ($data['umsatz_id'] ?? null) ? (int) $data['umsatz_id'] : null,
            'kategorie_id' => ($data['kategorie_id'] ?? null) ? (int) $data['kategorie_id'] : null,
            'beschreibung' => ($data['beschreibung'] ?? null) ?: null,
        ];
    }

    /** @param  array{status: string}|null  $vorschlag */
    private static function aufnahmeHinweis(?array $vorschlag): string
    {
        $vorher = 'Nach „Speichern“ öffnet sich die Aufnahmemaske';

        return match ($vorschlag['status'] ?? null) {
            'fertig' => $vorher.', vorbelegt mit dem Vorschlag der KI. Bitte jedes Feld mit dem Papier vergleichen.',
            'in_arbeit', 'fehler' => $vorher.'. Die KI liest die Erklärung gerade noch; für ihren Vorschlag das Dokument später erneut öffnen.',
            default => $vorher.'. Ist die KI-Vorbelegung eingeschaltet, liest sie die Erklärung nach dem Speichern im Hintergrund '
                .'(etwa eine Minute); für ihren Vorschlag das Dokument dann erneut öffnen und „Als Mitglied aufnehmen“ wählen.',
        };
    }

    private function ohneBezug(int $dokumentId): bool
    {
        return ! DB::table('dokument_bezug')->where('dokument_id', $dokumentId)->exists();
    }

    /**
     * Die Dokumente nach diesem, in der Reihenfolge der Liste (mit Reiter, Filtern und Sortierung), ab dem nächsten.
     *
     * @return list<int>
     */
    private function folgendeDokumente(int $dokumentId): array
    {
        $ids = array_map(intval(...), $this->getFilteredSortedTableQuery()?->pluck('dokument.id')->all() ?? []);
        $stelle = array_search($dokumentId, $ids, true);
        if (! is_int($stelle)) {
            return array_values($ids);
        }

        return array_values([...array_slice($ids, $stelle + 1), ...array_slice($ids, 0, $stelle)]);
    }

    /** @param  list<int>  $folgende */
    private function naechstesOffenes(array $folgende): ?int
    {
        if ($folgende === []) {
            return null;
        }
        $offen = Dokument::query()->whereIn('id', $folgende)->whereRaw(Dokument::OFFEN)->pluck('id')->map(intval(...))->all();

        return array_find($folgende, fn (mixed $id): bool => in_array($id, $offen, true));
    }
}
