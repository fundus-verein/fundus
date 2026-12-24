<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Beitraege\Zahlungseingaenge;
use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Sichtbarkeit;
use App\Filament\Auswahlfeld;
use App\Filament\Begruendungsfeld;
use App\Filament\Dialogbreite;
use App\Filament\Dokumentvorschau;
use App\Filament\Querverweise;
use App\Filament\Rechtehinweis;
use App\Filament\Seiten\BeitraegeUndLastschrift\Zahlungseingangsliste;
use App\Filament\Seiten\Mitglieder\PartnerAnlegen;
use App\Filament\Tastatur;
use App\Filament\Zwischenablage;
use App\Kassenbuch\Belegabgleich;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Kontoauszugansicht;
use App\Models\Buchung;
use App\Projekte\Projekte;
use App\Spenden\Spenden;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Size;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;

/**
 * Die Aktionen einer Buchung im Reiter Kassenbuch (Fachkonzept 10.7, 10.8). Dieselben Aktionen stehen im
 * Menü ⋯ der Zeile und im Fenster „Ansehen“ (23.11.2026, Entscheidung „Detail voll, Zeile nur Symbole“):
 * Im Fenster bearbeitet man eine Buchung von Anfang bis Ende, ohne es zu verlassen.
 *
 * Eine Aktion im Fenster ist eine verschachtelte Aktion von „Ansehen“ und bekommt dieselbe Buchung (dasselbe
 * Objekt). Nach dem Speichern liest auffrischen() Stand, Belege und Summen neu in dieses Objekt, damit das
 * Fenster sofort den neuen Stand zeigt (z. B. nach dem Festschreiben nur noch „Stornieren“).
 *
 * Erwartet von der Seite: regelnBeachten() (MeldetRegelverstoesse) und getFilteredSortedTableQuery() (Tabelle).
 */
trait Buchungsaktionen
{
    /** @var list<int>|null Reihenfolge der Buchungen in der Liste, je Anfrage einmal gelesen (Blättern) */
    private ?array $reihenfolge = null;

    /**
     * Knöpfe und Symbole im Fenster „Ansehen“. Die Knopfleiste oben ist klein (passt bei 1366 px in eine Zeile),
     * die Symbole je Beleg und Anlage stehen direkt in deren Tabellenzeile.
     *
     * @return list<Action>
     */
    protected function detailaktionen(): array
    {
        $klein = fn (Action $aktion): Action => $aktion->button()->size(Size::Small);

        return [
            $klein($this->festschreibenAktion()),
            $klein($this->festschreibenUndNaechsteAktion()),
            // Nur Festschreiben ist farbig, der Rest grau (27.11.2026, Entwurf B). Beleg- und Dokument-Knöpfe stehen
            // in der Überschrift ihres Abschnitts, darum kurz beschriftet; im Zeilenmenü behalten sie den langen Namen.
            $klein($this->belegZuordnenAktion()->label('Zuordnen')->modalHeading('Beleg zuordnen')->color('gray')),
            $klein($this->belegHochladenAktion()->label('Hochladen')->modalHeading('Beleg hochladen')->color('gray')),
            $klein($this->eigenbelegAktion()->color('gray')),
            $klein($this->anhaengenAktion()->label('Anhängen')->modalHeading('Dokument anhängen')->color('gray')),
            $klein($this->korrigierenAktion()->color('gray')),
            $klein($this->zeilenAktion()->color('gray')),
            $klein($this->verwerfenAktion()->outlined()),
            $klein($this->stornierenAktion()->outlined()),
            $this->belegLoesenAktion(einzeln: true)->iconButton()->size(Size::Small),
            $this->anlageLoesenAktion(einzeln: true)->iconButton()->size(Size::Small),
            $this->eigenbelegBestaetigenAktion()->link()->size(Size::Small),
            $this->beschreibenAktion()->link()->size(Size::Small),
            $this->blaetternAktion(-1)->iconButton(),
            $this->blaetternAktion(1)->iconButton(),
            $this->umsatzAnsehenAktion()->link()->size(Size::Small),
            $this->beitragZuordnenAktion()->link()->size(Size::Small),
            $this->spendeErfassenAktion()->link()->size(Size::Small),
            $this->dokumentAnsehenAktion()->link()->size(Size::Small),
            $this->stornoWechselnAktion()->link()->size(Size::Small)->color('danger'),
        ];
    }

    /**
     * Kontoumsatz als Fenster über der Buchung statt Sprung zu Kontoumsätze oder Dokumente (Fachkonzept 10.7, 24.11.2026). Beschriftet mit dem Buchungstag des Umsatzes oder mit dem Text aus dem Argument „text“.
     * Nur Umsätze dieser Buchung: Die Argumente kommen aus dem Browser.
     */
    protected function umsatzAnsehenAktion(): Action
    {
        $umsatz = fn (array $arguments, Buchung $record): ?int => ($id = (int) ($arguments['umsatz'] ?? 0)) > 0
            && DB::table('buchung_kontoumsatz')->where('buchung_id', $record->id)->where('kontoumsatz_id', $id)->exists() ? $id : null;

        return Action::make('umsatzAnsehen')
            ->label(fn (array $arguments): string => isset($arguments['text']) ? (string) $arguments['text']
                : Anzeige::datum(DB::table('kontoumsatz')->where('id', (int) ($arguments['umsatz'] ?? 0))->value('buchungstag')))
            ->tooltip('Umsatz und Kontoauszug ansehen')
            ->modalHeading(fn (array $arguments, Buchung $record): string => ($id = $umsatz($arguments, $record)) === null ? 'Kontoumsatz'
                : 'Kontoumsatz vom '.Anzeige::datum(DB::table('kontoumsatz')->where('id', $id)->value('buchungstag')).' zu Buchung Nr. '.$record->id)
            ->modalWidth(Dialogbreite::BREIT)
            ->modalAutofocus(false)
            ->modalContent(fn (array $arguments, Buchung $record): View => view('filament.teile.kontoumsatz-fenster', [
                'fenster' => ($id = $umsatz($arguments, $record)) === null ? null : Kontoauszugansicht::zumUmsatz($id),
            ]))
            ->modalSubmitAction(false)->modalCancelActionLabel('Zurück zur Buchung');
    }

    /**
     * Geldspende zu einer Einnahme dieser Buchung (Fachkonzept 9.1, 28.11.2026), als Fenster über der Buchung statt
     * Sprung zu Spenden › „Geldspende erfassen“; derselbe Dienst. Sichtbar unter einem Eingang, solange eine Einnahmezeile
     * der Buchung noch keine Spende ist. Spender vorbelegt aus früheren Spenden (IBAN, Name) bzw. der Bankverbindung.
     */
    protected function spendeErfassenAktion(): Action
    {
        $umsatz = fn (array $arguments, Buchung $record): ?int => ($id = (int) ($arguments['umsatz'] ?? 0)) > 0
            && $record->status !== 'verworfen'
            && DB::table('buchung_kontoumsatz')->where('buchung_id', $record->id)->where('kontoumsatz_id', $id)->exists()
            && (float) DB::table('kontoumsatz')->where('id', $id)->value('betrag') > 0 ? $id : null;
        $zeilen = fn (Buchung $record): array => app(Spenden::class)->offeneZeilen($record->id);

        return Action::make('spendeErfassen')->label('Spende erfassen')->icon('heroicon-o-heart')
            ->recht(Recht::KassenbuchBuchen)
            ->visible(fn (array $arguments, Buchung $record): bool => $umsatz($arguments, $record) !== null && $zeilen($record) !== [])
            ->modalHeading(fn (Buchung $record): string => 'Geldspende zu Buchung Nr. '.$record->id)
            ->modalDescription('Ohne Person ist die Spende anonym und lässt sich nicht bestätigen.')
            ->modalWidth(Dialogbreite::SCHMAL)
            ->schema(fn (array $arguments, Buchung $record): array => [
                Select::make('zeile')->label('Einnahme')->required()->options($zeilen($record)),
                PartnerAnlegen::an(Auswahlfeld::partner('partner', 'Spender (leer = anonym)'), Recht::KassenbuchBuchen,
                    fn (Get $get): ?array => PartnerAnlegen::gegenpartei($get('zeile'))),
                Select::make('projekt')->label('Zweckbindung (Projekt, sonst aus der Zeile)')->searchable()
                    ->options(fn (): array => app(Projekte::class)->auswahl()),
            ])
            ->vorbelegen(function (array $arguments, Buchung $record) use ($umsatz, $zeilen): array {
                $offen = array_keys($zeilen($record));
                $spende = array_values(array_intersect($offen, DB::table('buchung_zeile')->where('buchung_id', $record->id)
                    ->whereIn('buchungskategorie_id', app(Spenden::class)->kategorien((string) $record->buchungsdatum))->pluck('id')
                    ->map(fn (mixed $id): int => (int) $id)->all()));
                $id = $umsatz($arguments, $record);

                return ['zeile' => $spende[0] ?? $offen[0] ?? null, 'partner' => $id === null ? null : app(Spenden::class)->spenderVorschlag($id)];
            })
            ->modalSubmitActionLabel('Erfassen')
            ->action(fn (array $data, Buchung $record) => $this->speichernAn($record, fn () => app(Spenden::class)->ausBuchung(
                (int) $data['zeile'], blank($data['partner'] ?? null) ? null : (int) $data['partner'],
                blank($data['projekt'] ?? null) ? null : (int) $data['projekt'],
            ), 'Spende erfasst'));
    }

    /**
     * Eingang einer Forderung zuordnen, z. B. eine Beitragsüberweisung (Fachkonzept 7.5, 27.11.2026), als Fenster über
     * der Buchung statt Sprung zu Beiträge › Zahlungseingänge; derselbe Dialog wie dort. Nur Eingänge dieser Buchung mit
     * Rest: Das Argument kommt aus dem Browser. Geht auch nach dem Festschreiben, die Zuordnung ändert die Buchung nicht.
     */
    protected function beitragZuordnenAktion(): Action
    {
        $umsatz = function (array $arguments, Buchung $record): ?\stdClass {
            $id = (int) ($arguments['umsatz'] ?? 0);
            if ($record->status === 'verworfen' || ! DB::table('buchung_kontoumsatz')->where('buchung_id', $record->id)->where('kontoumsatz_id', $id)->exists()) {
                return null;
            }
            $stand = app(Zahlungseingaenge::class)->stand($id);

            return $stand === null || Betrag::cent($stand['rest']) <= 0 ? null
                : (object) ['id' => $id, 'rest' => $stand['rest'], 'name' => DB::table('kontoumsatz')->where('id', $id)->value('gegenpartei_name')];
        };

        return Action::make('beitragZuordnen')->label('Beitrag zuordnen')->icon('heroicon-o-link')
            ->recht(Recht::KassenbuchBuchen)
            ->visible(fn (array $arguments, Buchung $record): bool => Gate::allows(Recht::MitgliederSehen->value) && $umsatz($arguments, $record) !== null)
            ->modalHeading(fn (array $arguments, Buchung $record): string => ($u = $umsatz($arguments, $record)) === null ? 'Zuordnen'
                : 'Zuordnen: '.Anzeige::euro($u->rest).' von '.($u->name ?? 'unbekannt'))
            ->modalDescription('Je Forderung entsteht eine Zahlung; die Forderung gilt dann als (teilweise) bezahlt. Bleibt ein Rest, lässt er sich einer weiteren Forderung zuordnen.')
            ->modalWidth(Dialogbreite::NORMAL)
            ->schema(fn (array $arguments, Buchung $record): array => ($u = $umsatz($arguments, $record)) === null ? []
                : Zahlungseingangsliste::zuordnenFelder($u->id, $u->rest))
            ->vorbelegen(fn (array $arguments, Buchung $record): array => ($u = $umsatz($arguments, $record)) === null ? []
                : Zahlungseingangsliste::zuordnenVorbelegung($u->rest, app(Zahlungseingaenge::class)->vorschlaege($u->id, 1)[0] ?? null))
            ->modalSubmitActionLabel('Zuordnen')
            ->action(function (array $data, array $arguments, Buchung $record) use ($umsatz): void {
                if (($u = $umsatz($arguments, $record)) === null) {
                    return;
                }
                $kommentar = filled($data['kommentar'] ?? null) ? (string) $data['kommentar'] : null;
                $this->speichernAn($record, fn () => app(Zahlungseingaenge::class)->zuordnen((int) Auth::id(), $u->id,
                    (int) $data['forderung'], (string) $data['betrag'], $kommentar), 'Zahlung zugeordnet');
            });
    }

    /**
     * Beleg oder angehängtes Dokument im Fundus-Betrachter über der Buchung (24.11.2026) statt der rohen Datei im Tab:
     * dieselbe Vorschau wie unter Dokumente › Ansehen, nur zum Ansehen. Nur Dokumente dieser Buchung, die die Person sehen darf
     * (die Datei selbst prüft DokumentHerunterladen noch einmal).
     */
    protected function dokumentAnsehenAktion(): Action
    {
        $dokument = function (array $arguments, Buchung $record): ?\stdClass {
            $id = (int) ($arguments['dokument'] ?? 0);
            $gehoertDazu = DB::table('beleg')->join('belegverknuepfung as bv', 'bv.beleg_id', '=', 'beleg.id')
                ->where('bv.buchung_id', $record->id)->where('beleg.dokument_id', $id)->exists()
                || DB::table('dokument_bezug')->where('buchung_id', $record->id)->where('dokument_id', $id)->exists();
            $eintrag = $gehoertDazu ? DB::table('dokument as d')->leftJoin('beleg as b', 'b.dokument_id', '=', 'd.id')->where('d.id', $id)
                ->select('d.id', 'd.titel', 'd.dokumentklasse', 'b.belegnummer')
                ->selectRaw('(select v.id from dokument_version v where v.dokument_id = d.id order by v.nummer desc limit 1) as version_id')
                ->selectRaw('(select v.mime from dokument_version v where v.dokument_id = d.id order by v.nummer desc limit 1) as mime')
                ->first() : null;

            return $eintrag !== null && app(Sichtbarkeit::class)->darfDokumentSehen((int) Auth::id(), (int) $eintrag->id) ? $eintrag : null;
        };

        return Action::make('dokumentAnsehen')
            ->label(fn (array $arguments): string => (string) ($arguments['text'] ?? 'ansehen'))
            ->tooltip('Im Fenster ansehen')
            ->modalHeading(fn (array $arguments, Buchung $record): string => ($d = $dokument($arguments, $record)) === null ? 'Dokument'
                : ($d->belegnummer !== null ? 'Beleg '.$d->belegnummer.' · ' : '').$d->titel)
            ->modalWidth(Dialogbreite::BREIT)
            ->modalAutofocus(false)
            ->modalContent(function (array $arguments, Buchung $record) use ($dokument): View|HtmlString {
                $d = $dokument($arguments, $record);
                if ($d === null || $d->version_id === null) {
                    return new HtmlString('<p>Dieses Dokument gibt es nicht oder es ist nicht sichtbar.</p>');
                }

                return view('filament.teile.dokument-vorschau', Dokumentvorschau::daten((int) $d->id, (int) $d->version_id, $d->mime, Dokumentvorschau::OHNE_VORSCHAU));
            })
            ->modalSubmitAction(false)->modalCancelActionLabel('Zurück zur Buchung')
            ->extraModalFooterActions(fn (array $arguments, Buchung $record): array => ($d = $dokument($arguments, $record)) === null || $d->version_id === null
                ? [] : Dokumentvorschau::fussknoepfe($d));
    }

    /**
     * Storno und stornierte Buchung verweisen aufeinander (10.8). Ein Klick zeigt die andere Buchung im selben Fenster
     * (24.11.2026), wie ‹ und ›, auch wenn die Filter der Liste sie ausblenden.
     */
    protected function stornoWechselnAktion(): Action
    {
        $ziel = function (array $arguments, Buchung $record): ?int {
            $id = (int) ($arguments['buchung'] ?? 0);

            return $id > 0 && ($id === (int) $record->storno_von
                || DB::table('buchung')->where('id', $id)->where('storno_von', $record->id)->exists()) ? $id : null;
        };

        return Action::make('stornoWechseln')
            ->label(fn (array $arguments, Buchung $record): string => ((int) ($arguments['buchung'] ?? 0) === (int) $record->storno_von
                ? 'Storno zu Nr. ' : 'Storniert durch Nr. ').(int) ($arguments['buchung'] ?? 0))
            ->tooltip('Diese Buchung im Fenster zeigen')
            ->action(function (array $arguments, Buchung $record) use ($ziel): void {
                if (($id = $ziel($arguments, $record)) !== null) {
                    $this->replaceMountedAction('ansehen', context: ['table' => true, 'recordKey' => (string) $id]);
                }
            });
    }

    protected function festschreibenAktion(): Action
    {
        $buchen = Recht::KassenbuchBuchen;

        return Action::make('festschreiben')->label('Festschreiben')->icon('heroicon-o-lock-closed')->color('success')
            ->visible(fn (Buchung $record): bool => $record->status === 'erfasst')
            ->disabled(fn (Buchung $record): bool => ! Gate::allows($buchen->value) || $record->beleg_fehlt)
            ->tooltip(fn (Buchung $record): ?string => $record->beleg_fehlt
                ? 'Ohne gültigen Beleg lässt sich nicht festschreiben.' : Rechtehinweis::hinweis($buchen)())
            ->requiresConfirmation()
            ->modalHeading(fn (Buchung $record): string => 'Buchung Nr. '.$record->id.' festschreiben')
            ->modalDescription(fn (Buchung $record): HtmlString => self::festschreibenText($record))
            ->action(fn (Buchung $record) => $this->speichernAn($record,
                fn () => app(Buchungen::class)->festschreiben([$record->id]), 'Festgeschrieben',
            ))->endgueltig()->modalSubmitActionLabel('Festschreiben');
    }

    /**
     * Für die Monatsarbeit (23.11.2026): festschreiben und gleich die nächste noch nicht festgeschriebene
     * Buchung in der Reihenfolge der Liste öffnen, mit den Filtern der Liste.
     */
    protected function festschreibenUndNaechsteAktion(): Action
    {
        // Strg+Enter im Fenster löst ihn aus (Tastatur)
        return Tastatur::markieren($this->festschreibenAktion()->name('festschreibenWeiter'), 'weiter')->label('Festschreiben und nächste')
            ->icon('heroicon-o-forward')
            ->action(function (Buchung $record): void {
                $folgende = $this->folgende($record->id);
                if (! $this->speichernAn($record, fn () => app(Buchungen::class)->festschreiben([$record->id]), 'Festgeschrieben')) {
                    return;
                }
                $offen = $folgende === [] ? [] : DB::table('buchung')->whereIn('id', $folgende)->where('status', 'erfasst')
                    ->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
                foreach ($folgende as $id) {
                    if (in_array($id, $offen, true)) {
                        $this->replaceMountedAction('ansehen', context: ['table' => true, 'recordKey' => (string) $id]);

                        return;
                    }
                }
                Notification::make()->info()->title('Keine weitere offene Buchung in dieser Liste')->send();
            });
    }

    /**
     * „Informationen zur Buchung“ (10.7, 24.11.2026): eine Erläuterung, die immer änderbar bleibt, auch nach
     * dem Festschreiben und ohne Begründung, z. B. „Beleg 2027-0013 ist dieselbe Rechnung wie 2027-0012“.
     * Buchungstext und Zeilen ändert nur ein Storno (I19).
     */
    protected function beschreibenAktion(): Action
    {
        return Action::make('beschreiben')
            ->label(fn (Buchung $record): string => $record->beschreibung === null ? 'Informationen ergänzen' : 'Informationen ändern')
            ->icon('heroicon-o-chat-bubble-bottom-center-text')
            ->recht(Recht::KassenbuchBuchen)
            ->modalHeading(fn (Buchung $record): string => 'Informationen zu Buchung Nr. '.$record->id)
            ->modalDescription('Eine Notiz zur Buchung, z. B. warum ein Beleg doppelt anhängt oder eine Rückfrage der Kassenprüfung. '
                .'Sie bleibt auch nach dem Festschreiben änderbar; jeder Stand steht unter „Änderungen“. Buchungstext und Beträge ändert nur ein Storno.')
            ->schema([self::beschreibungsfeld()])
            ->vorbelegen(fn (Buchung $record): array => ['beschreibung' => $record->beschreibung])
            ->action(fn (array $data, Buchung $record) => $this->speichernAn($record,
                fn () => app(Buchungen::class)->beschreiben($record->id, $data['beschreibung'] ?? null),
            ))->modalSubmitActionLabel('Speichern');
    }

    /** Freitext „Informationen zur Buchung“, wie „Informationen zum Beleg“ (Belegliste::beschreibungFeld) */
    public static function beschreibungsfeld(): Textarea
    {
        return Textarea::make('beschreibung')->label('Informationen zur Buchung')->rows(3)->maxLength(1000)->columnSpanFull()
            ->erlaeuterung('Erscheint im Buchungsdetail, als Symbol in der Liste, in der Suche und im Kassenbuch-Export.');
    }

    protected function stornierenAktion(): Action
    {
        return Action::make('stornieren')->label('Stornieren')->icon('heroicon-o-arrow-uturn-left')->color('danger')
            ->visible(fn (Buchung $record): bool => $record->status === 'festgeschrieben'
                && $record->buchungsart !== Buchungsart::Storno->value && $record->storniert_durch === null)
            ->recht(Recht::KassenbuchBuchen)
            ->modalDescription('Eine festgeschriebene Buchung wird nicht geändert, sondern durch eine Gegenbuchung aufgehoben. Ihre Kontoumsätze stehen danach wieder unter Kontoumsätze › offen und werden neu gebucht.')
            ->schema([
                DatePicker::make('buchungsdatum')->label('Datum des Stornos')->required()
                    ->minDate(fn (Buchung $record): string => $record->buchungsdatum),
                Begruendungsfeld::korrektur('Steht im Buchungstext des Stornos und im Änderungsprotokoll.'),
            ])
            ->vorbelegen(fn (Buchung $record): array => ['buchungsdatum' => max($record->buchungsdatum, now()->toDateString())])
            ->action(fn (array $data, Buchung $record) => $this->speichernAn($record,
                fn () => app(Buchungen::class)->stornieren($record->id, $data['buchungsdatum'], $data['begruendung']), 'Storniert',
            ))->modalSubmitActionLabel('Stornieren');
    }

    protected function belegZuordnenAktion(): Action
    {
        return Action::make('beleg')->label('Beleg zuordnen')->icon('heroicon-o-paper-clip')
            ->recht(Recht::KassenbuchBuchen)
            ->modalDescription('Einen oder mehrere schon erfasste Belege wählen, z. B. den Kontoauszug oder bei einer Auslagenerstattung alle Rechnungen. Neue Belege: „Beleg hochladen“ oder Reiter Belege.')
            ->schema([self::belegauswahl()])
            ->vorbelegen(fn (Buchung $record): array => ['beleg_ids' => array_slice(array_column(app(Belegabgleich::class)->belegeZurBuchung($record->id), 'id'), 0, 1)])
            ->action(fn (array $data, Buchung $record) => $this->belegeZuordnen($data, $record))
            ->modalSubmitActionLabel('Zuordnen');
    }

    /** @param  array<string, mixed>  $data  mit „beleg_ids“ */
    private function belegeZuordnen(array $data, Buchung $record): bool
    {
        return $this->speichernAn($record,
            fn () => app(Belege::class)->verknuepfenAlle(array_map(intval(...), $data['beleg_ids']), [$record->id]), 'Zugeordnet');
    }

    /** Schon erfasste Belege zur Auswahl: passende (Betrag, Zeitraum, Rechnungsnummer, IBAN) zuerst, dann die übrigen des Jahres (10.6.1) */
    private static function belegauswahl(): Select
    {
        return Select::make('beleg_ids')->label('Belege')->required()->multiple()->searchable()
            ->getSearchResultsUsing(fn (string $search): array => Buchungsliste::belegsuche($search))
            ->getOptionLabelsUsing(fn (array $values): array => Buchungsliste::belegsuche('', nur: $values))
            ->options(fn (Buchung $record): array => Belegliste::trefferauswahl(app(Belegabgleich::class)->belegeZurBuchung($record->id))
                + Buchungsliste::belegsuche('', $record->geschaeftsjahr_id));
    }

    /**
     * Klick auf „fehlt“ in der Spalte Beleg (22.12.2026): der häufigste nächste Schritt an einer Buchung in einem
     * Fenster. Passt ein schon erfasster Beleg, ist er vorgeschlagen, sonst steht das Hochladen vorn.
     */
    protected function belegErgaenzenAktion(): Action
    {
        $weg = fn (string $soll): \Closure => fn (Get $get): bool => $get('weg') === $soll;

        return Action::make('belegErgaenzen')->label('Beleg ergänzen')
            ->visible(fn (Buchung $record): bool => $record->belege === null)
            ->recht(Recht::KassenbuchBuchen, 'Beleg zuordnen oder hochladen')
            ->modalHeading(fn (Buchung $record): string => 'Beleg zu Buchung Nr. '.$record->id)
            ->modalDescription(fn (Buchung $record): string => $record->buchungstext.', '.Anzeige::datum($record->buchungsdatum).', '.Anzeige::euro($record->betrag)
                .'. Gibt es keinen Beleg, hilft „Eigenbeleg“ im Menü ⋮ der Zeile.')
            ->schema([
                Radio::make('weg')->label('Beleg')->inline()->live()->required()
                    ->options(['zuordnen' => 'Vorhandenen Beleg zuordnen', 'hochladen' => 'Neue Datei hochladen']),
                self::belegauswahl()->visible($weg('zuordnen')),
                Group::make([...Belegliste::belegfelder(mitJahr: false), Zwischenablage::feld()->required()])->columns(2)->visible($weg('hochladen')),
            ])
            ->vorbelegen(function (Buchung $record): array {
                $passend = array_slice(array_column(app(Belegabgleich::class)->belegeZurBuchung($record->id), 'id'), 0, 1);

                return ['weg' => $passend === [] ? 'hochladen' : 'zuordnen', 'beleg_ids' => $passend, 'belegdatum' => $record->buchungsdatum];
            })
            ->action(fn (array $data, Buchung $record) => $data['weg'] === 'zuordnen'
                ? $this->belegeZuordnen($data, $record) : $this->belegAnlegen($data, $record))
            ->modalSubmitActionLabel('Beleg ergänzen');
    }

    protected function belegHochladenAktion(): Action
    {
        return Action::make('hochladen')->label('Beleg hochladen')->icon('heroicon-o-arrow-up-tray')
            ->recht(Recht::KassenbuchBuchen)
            ->modalDescription('Legt die Datei als Dokument ab, vergibt eine Belegnummer im Geschäftsjahr der Buchung und ordnet den Beleg zu.')
            ->schema([...Belegliste::belegfelder(mitJahr: false), Zwischenablage::feld()->required()])
            ->vorbelegen(fn (Buchung $record): array => ['belegdatum' => $record->buchungsdatum])
            ->action(fn (array $data, Buchung $record) => $this->belegAnlegen($data, $record))
            ->modalSubmitActionLabel('Hochladen');
    }

    /** @param  array<string, mixed>  $data  Belegfelder mit „datei“ */
    private function belegAnlegen(array $data, Buchung $record): mixed
    {
        return Zwischenablage::mitDatei($data, fn (string $pfad, string $name) => self::gleicheDateiMelden($pfad, fn () => $this->speichernAn($record,
            function () use ($data, $record, $pfad, $name): void {
                DB::transaction(function () use ($data, $record, $pfad, $name): void {
                    $belege = app(Belege::class);
                    $beleg = $belege->mitDateiAnlegen($record->geschaeftsjahr_id, $data['belegart'], $data['belegdatum'], $pfad, $name,
                        aussteller: $data['aussteller'] ?? null, betrag: Belegliste::betrag($data['betrag'] ?? null),
                        rechnungsnummer: ($data['rechnungsnummer'] ?? null) ?: null, iban: ($data['iban'] ?? null) ?: null,
                        beschreibung: $data['beschreibung'] ?? null, zahlungsreferenz: ($data['zahlungsreferenz'] ?? null) ?: null);
                    $belege->verknuepfen($beleg, $record->id);
                });
            }, 'Beleg angelegt und zugeordnet')));
    }

    /**
     * Eigenbeleg direkt aus der Buchung (Fachkonzept 10.6, 27.11.2026): vorbelegt mit Datum, noch fehlendem Betrag,
     * Gegenpartei des Kontoumsatzes und Buchungstext, im Geschäftsjahr der Buchung, und gleich zugeordnet. Die Begründung
     * schreibt man bewusst selbst. Nur vor dem Festschreiben: Danach ändert sich der Beleg nicht mehr (I19), die
     * Bestätigung (I63) ginge also nicht mehr.
     */
    protected function eigenbelegAktion(): Action
    {
        return Action::make('eigenbeleg')->label('Eigenbeleg')->icon('heroicon-o-pencil-square')
            ->recht(Recht::KassenbuchBuchen)
            ->visible(fn (Buchung $record): bool => $record->status === 'erfasst')
            ->modalHeading(fn (Buchung $record): string => 'Eigenbeleg zu Buchung Nr. '.$record->id)
            ->modalDescription('Nur wenn es keinen Fremdbeleg gibt, z. B. eine verlorene Quittung. Ist die Freigabe „Eigenbeleg“ eingeschaltet, bestätigt ihn eine zweite Person, bevor die Buchung festgeschrieben werden kann.')
            ->schema(Belegliste::eigenbelegfelder(mitJahr: false))
            ->vorbelegen(fn (Buchung $record): array => self::eigenbelegVorschlag($record))
            ->action(fn (array $data, Buchung $record) => $this->speichernAn($record, fn () => app(Belege::class)->eigenbelegAnlegen(
                $record->geschaeftsjahr_id, $data['belegdatum'], $data['aussteller'], Belegliste::betrag($data['betrag'] ?? null),
                $data['begruendung'], $data['ablageort'] ?? null, $data['beschreibung'] ?? null, buchungId: $record->id,
            ), 'Eigenbeleg angelegt und zugeordnet'))->modalSubmitActionLabel('Anlegen');
    }

    /**
     * Vorbelegung des Eigenbelegs aus der Buchung. Betrag: nur, was die übrigen Belege noch nicht ausweisen (27.11.2026),
     * mit dem Vorzeichen der Buchung; ist nichts mehr offen, bleibt das Feld leer. Aussteller: die Gegenpartei des ersten Kontoumsatzes.
     *
     * @return array<string, string|null>
     */
    public static function eigenbelegVorschlag(Buchung $record): array
    {
        // Betrag und Belegsumme wie in Liste und Fenster (Buchung::liste, Sammelbelege zählen nicht mit)
        $stand = Buchung::liste()->whereKey($record->id)->firstOrFail();
        $gesamt = $stand->betrag === null ? 0.0 : (float) $stand->betrag;
        $offenCent = (int) round(abs($gesamt) * 100) - (int) round(abs((float) ($stand->belegbetrag ?? 0)) * 100);
        $rest = $offenCent > 0 ? ($gesamt < 0 ? '-' : '').number_format($offenCent / 100, 2, ',', '.') : null;
        $gegenpartei = DB::table('buchung_kontoumsatz as bk')->join('kontoumsatz as u', 'u.id', '=', 'bk.kontoumsatz_id')
            ->where('bk.buchung_id', $record->id)->whereNotNull('u.gegenpartei_name')->orderBy('u.buchungstag')->orderBy('u.id')
            ->value('u.gegenpartei_name');

        return [
            'belegdatum' => (string) $stand->buchungsdatum,
            'betrag' => $rest,
            'aussteller' => $gegenpartei === null ? null : (string) $gegenpartei,
            'beschreibung' => $stand->buchungstext,
        ];
    }

    /**
     * Beleg von der Buchung lösen, solange sie nicht festgeschrieben ist (danach sperrt die Datenbank, I19).
     * Im Menü der Zeile mit Auswahl; im Fenster als Symbol je Beleg, der Beleg kommt dann als Argument.
     */
    protected function belegLoesenAktion(bool $einzeln = false): Action
    {
        return Action::make($einzeln ? 'belegLoesen' : 'loesen')->label('Beleg lösen')->icon('heroicon-o-link-slash')->color('gray')
            ->visible(fn (Buchung $record): bool => $record->status === 'erfasst' && $record->belege !== null)
            ->recht(Recht::KassenbuchBuchen, $einzeln ? 'Beleg von der Buchung lösen' : null)
            ->modalHeading(fn (array $arguments): string => isset($arguments['beleg'])
                ? 'Beleg '.DB::table('beleg')->where('id', (int) $arguments['beleg'])->value('belegnummer').' lösen' : 'Beleg lösen')
            ->modalDescription($einzeln ? 'Der Beleg bleibt erhalten und lässt sich einer anderen Buchung zuordnen.' : null)
            ->schema([
                Select::make('beleg_id')->label('Beleg')->required(! $einzeln)->hidden($einzeln)
                    ->options(fn (Buchung $record): array => collect(app(Belege::class)->zurBuchung($record->id))
                        ->mapWithKeys(fn (\stdClass $b): array => [(int) $b->id => (string) $b->anzeige])->all()),
                Begruendungsfeld::korrektur(),
            ])
            ->action(fn (array $data, array $arguments, Buchung $record) => $this->speichernAn($record,
                fn () => app(Belege::class)->loesen((int) ($arguments['beleg'] ?? $data['beleg_id']), $record->id, $data['begruendung']), 'Gelöst',
            ))->modalSubmitActionLabel('Lösen');
    }

    /**
     * Dokument als Anlage, ohne Beleg zu sein (11.7; 23.11.2026): Schriftwechsel, Vereinbarung, Foto.
     * Ändert die Buchung nicht, geht darum auch an einer festgeschriebenen; zählt nicht fürs Festschreiben (I18).
     */
    protected function anhaengenAktion(): Action
    {
        return Action::make('anhaengen')->label('Dokument anhängen')->icon('heroicon-o-document-plus')
            ->recht(Recht::KassenbuchBuchen)
            ->modalDescription('Hängt ein Dokument an die Buchung, das kein Beleg ist, z. B. Schriftwechsel oder eine Vereinbarung. '
                .'Es bekommt keine Belegnummer und zählt nicht fürs Festschreiben. Belege: „Beleg zuordnen“.')
            ->schema(fn (Buchung $record): array => [
                Auswahlfeld::dokument('dokument_id', 'Vorhandenes Dokument', nur: self::nochNichtAn($record->id))->live()
                    ->erlaeuterung('Titel oder Nummer eingeben. Nur Dokumente, die du sehen darfst.'),
                Zwischenablage::feld()->label('oder neue Datei')->requiredWithout('dokument_id')
                    ->hidden(fn (Get $get): bool => filled($get('dokument_id'))),
                Select::make('dokumentklasse')->label('Dokumentklasse')->options(self::klassen())
                    ->requiredWithout('dokument_id')
                    ->hidden(fn (Get $get): bool => filled($get('dokument_id'))),
                Select::make('rolle')->label('Wie')->required()
                    ->options(array_column(array_map(fn (Bezugsrolle $r): array => [$r->value, $r->value], Bezugsrolle::cases()), 1, 0)),
            ])
            ->vorbelegen(['rolle' => Bezugsrolle::AnlageZu->value])
            ->action(function (array $data, Buchung $record): void {
                $rolle = Bezugsrolle::from((string) $data['rolle']);
                if (filled($data['dokument_id'] ?? null)) {
                    $this->speichernAn($record, function () use ($data, $record, $rolle): void {
                        // Nur ein Dokument, das die Person sehen darf (die Auswahl könnte manipuliert sein)
                        if (! Auswahlfeld::dokumentWaehlbar((int) $data['dokument_id'], self::nochNichtAn($record->id))) {
                            throw new \DomainException('Dieses Dokument kannst du nicht anhängen.');
                        }
                        app(Dokumente::class)->buchungBezug((int) $data['dokument_id'], $record->id, $rolle);
                    }, 'Angehängt');

                    return;
                }
                Zwischenablage::mitDatei($data, fn (string $pfad, string $name) => self::gleicheDateiMelden($pfad, fn () => $this->speichernAn($record, function () use ($data, $record, $rolle, $pfad, $name): void {
                    if (! array_key_exists((string) $data['dokumentklasse'], self::klassen())) {
                        throw new \DomainException('Diese Dokumentklasse darfst du nicht wählen.');
                    }
                    DB::transaction(function () use ($data, $record, $rolle, $pfad, $name): void {
                        $dokumente = app(Dokumente::class);
                        $dokument = $dokumente->ablegen($pfad, $name, pathinfo($name, PATHINFO_FILENAME) ?: $name, Eingangsweg::Upload,
                            now()->toDateString(), (string) $data['dokumentklasse']);
                        $dokumente->buchungBezug($dokument, $record->id, $rolle);
                    });
                }, 'Abgelegt und angehängt')));
            })
            ->modalSubmitActionLabel('Anhängen');
    }

    /** Anlage lösen; im Menü mit Auswahl, im Fenster als Symbol je Anlage (Argument „bezug“) */
    /** Aus der Liste steht es schon in der Zeile, sonst (Buchung im Fenster) einmal nachsehen */
    private static function hatAnlagen(Buchung $record): bool
    {
        return array_key_exists('hat_anlagen', $record->getAttributes())
            ? $record->hat_anlagen : DB::table('dokument_bezug')->where('buchung_id', $record->id)->exists();
    }

    protected function anlageLoesenAktion(bool $einzeln = false): Action
    {
        return Action::make($einzeln ? 'anlageEntfernen' : 'anlageLoesen')->label('Anlage lösen')->icon('heroicon-o-link-slash')->color('gray')
            ->visible(fn (Buchung $record): bool => self::hatAnlagen($record))
            ->recht(Recht::KassenbuchBuchen, $einzeln ? 'Anlage von der Buchung lösen' : null)
            ->schema([
                Select::make('bezug_id')->label('Dokument')->required(! $einzeln)->hidden($einzeln)
                    ->options(fn (Buchung $record): array => self::anlagen($record->id)),
                Begruendungsfeld::korrektur('Pflicht bei einer Korrektur. Das Dokument bleibt in der Ablage.'),
            ])
            ->action(fn (array $data, array $arguments, Buchung $record) => $this->speichernAn($record, function () use ($data, $arguments, $record): void {
                $bezug = (int) ($arguments['bezug'] ?? $data['bezug_id']);
                if (! array_key_exists($bezug, self::anlagen($record->id))) {
                    throw new \DomainException('Diese Anlage gibt es an dieser Buchung nicht.');
                }
                app(Dokumente::class)->bezugLoesen($bezug, (string) $data['begruendung']);
            }, 'Gelöst'))
            ->modalSubmitActionLabel('Lösen');
    }

    /**
     * Eigenbeleg im Fenster bestätigen (10.6, I63): Ohne Bestätigung lässt sich die Buchung nicht festschreiben.
     * Wer den Eigenbeleg angelegt hat, kann ihn nicht selbst bestätigen; das prüft auch der Dienst.
     */
    protected function eigenbelegBestaetigenAktion(): Action
    {
        $recht = Recht::EigenbelegBestaetigen;
        $beleg = fn (array $arguments): ?\stdClass => DB::table('beleg')->where('id', (int) ($arguments['beleg'] ?? 0))->first();

        return Action::make('eigenbelegBestaetigen')->label('Bestätigen')->icon('heroicon-o-check-badge')->color('warning')
            ->disabled(fn (array $arguments): bool => ! Gate::allows($recht->value) || $beleg($arguments)?->angelegt_von === Auth::id())
            ->tooltip(fn (array $arguments): ?string => $beleg($arguments)?->angelegt_von === Auth::id()
                ? 'Den eigenen Eigenbeleg bestätigt eine zweite Person.' : Rechtehinweis::hinweis($recht)())
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => 'Eigenbeleg '.($beleg($arguments)->belegnummer ?? '').' bestätigen')
            ->modalDescription(fn (array $arguments): string => ($b = $beleg($arguments)) === null ? '' : sprintf(
                '%s, %s, %s. Begründung: %s', $b->aussteller, Anzeige::datum($b->belegdatum),
                Anzeige::euro($b->betrag), $b->eigenbeleg_begruendung,
            ))
            ->action(fn (array $arguments, Buchung $record) => $this->speichernAn($record,
                fn () => app(Belege::class)->eigenbelegBestaetigen((int) $arguments['beleg']), 'Bestätigt',
            ))->modalSubmitActionLabel('Bestätigen');
    }

    /**
     * Falsch gebucht, z. B. als Geldtransfer statt als Einnahme (23.11.2026): Buchung verwerfen und die
     * Umsätze gleich richtig neu buchen. Vor dem Festschreiben zulässig, das Protokoll hält es fest (10.5).
     */
    protected function korrigierenAktion(): Action
    {
        return Action::make('korrigieren')->label('Korrigieren')->icon('heroicon-o-arrow-path')
            ->visible(fn (Buchung $record): bool => $record->status === 'erfasst' && $record->buchungsart !== Buchungsart::Verrechnung->value)
            ->recht(Recht::KassenbuchBuchen)
            ->modalHeading(fn (Buchung $record): string => 'Buchung Nr. '.$record->id.' korrigieren')
            ->modalDescription('Die Buchung wird verworfen und ihre Umsätze öffnen sich gleich zum Neubuchen, z. B. als Einnahme statt als Geldtransfer. '
                .'Belege und Anlagen bleiben erhalten und lassen sich der neuen Buchung wieder zuordnen. Der alte Stand bleibt im Änderungsprotokoll.')
            ->schema([
                Begruendungsfeld::korrektur(),
            ])
            ->action(function (array $data, Buchung $record, Action $action): void {
                $umsaetze = [];
                if ($this->regelnBeachten(function () use ($data, $record, &$umsaetze): void {
                    $umsaetze = app(Buchungen::class)->verwerfen($record->id, $data['begruendung']);
                })) {
                    // Die Buchung gibt es nicht mehr: auch das Fenster „Ansehen“ schließen
                    $action->cancelParentActions();
                    Notification::make()->success()->title('Verworfen, jetzt neu buchen')->send();
                    $ziel = Querverweise::neuBuchen($umsaetze);
                    if ($ziel !== null) {
                        $this->redirect($ziel);
                    }
                }
            })->modalSubmitActionLabel('Verwerfen und neu buchen');
    }

    protected function zeilenAktion(): Action
    {
        return Action::make('zeilen')->label('Zeilen ändern')->icon('heroicon-o-pencil')
            ->visible(fn (Buchung $record): bool => $record->status === 'erfasst' && $record->buchungsart !== Buchungsart::Geldtransfer->value)
            ->recht(Recht::KassenbuchBuchen)
            ->modalWidth(Dialogbreite::BREIT)
            ->modalDescription(fn (Buchung $record): string => $record->buchungstext.', '.Anzeige::euro($record->betrag))
            ->schema([
                Hidden::make('buchungsdatum'),
                // Die Zeilen müssen weiter den Betrag der Umsätze ergeben: Restzeile wie beim Buchen
                Hidden::make('summe')->dehydrated(false),
                Kassenbuchformular::zeilen(mitRest: true),
                TextInput::make('kommentar')->label('Anlass (optional)')->maxLength(200),
            ])
            ->vorbelegen(fn (Buchung $record): array => [
                'buchungsdatum' => $record->buchungsdatum,
                'summe' => $record->betrag,
                'zeilen' => Kassenbuchformular::fuerFormular(app(Buchungen::class)->auskunft($record->id)['zeilen'] ?? []),
            ])
            ->action(fn (array $data, Buchung $record) => $this->speichernAn($record, fn () => app(Buchungen::class)->zeilenErsetzen(
                $record->id, Kassenbuchformular::ausFormular($data['zeilen'] ?? []), $data['kommentar'] ?? null,
            )))->modalSubmitActionLabel('Speichern');
    }

    protected function verwerfenAktion(): Action
    {
        return Action::make('verwerfen')->label('Verwerfen')->icon('heroicon-o-trash')->color('danger')
            ->visible(fn (Buchung $record): bool => $record->status === 'erfasst')
            ->recht(Recht::KassenbuchBuchen)
            ->modalDescription('Die Buchung verschwindet, ihre Umsätze stehen wieder auf der Klärungsliste. Der alte Stand bleibt im Änderungsprotokoll.')
            ->schema([
                Begruendungsfeld::korrektur(),
            ])
            ->action(function (array $data, Buchung $record, Action $action): void {
                if ($this->speichernAn($record, fn () => app(Buchungen::class)->verwerfen($record->id, $data['begruendung']), 'Verworfen')) {
                    // Die Buchung gibt es nicht mehr: auch das Fenster „Ansehen“ schließen
                    $action->cancelParentActions();
                }
            })->modalSubmitActionLabel('Verwerfen');
    }

    /** ‹ und › im Fenster: vorige oder nächste Buchung in der Reihenfolge und mit den Filtern der Liste */
    protected function blaetternAktion(int $richtung): Action
    {
        $ziel = function (Buchung $record) use ($richtung): ?int {
            $ids = $this->reihenfolge();
            $stelle = array_search($record->id, $ids, true);

            return is_int($stelle) ? ($ids[$stelle + $richtung] ?? null) : null;
        };

        // Tasten ← und → wie in allen Fenstern mit Blättern (App\Filament\Tabelle\Blaettern)
        return Tastatur::markieren(Action::make($richtung < 0 ? 'vorige' : 'naechste'), $richtung < 0 ? 'vorige' : 'naechste')
            ->label($richtung < 0 ? 'Vorige Buchung (Taste ←)' : 'Nächste Buchung (Taste →)')->tooltip($richtung < 0 ? 'Vorige Buchung (Taste ←)' : 'Nächste Buchung (Taste →)')
            ->icon($richtung < 0 ? 'heroicon-o-chevron-left' : 'heroicon-o-chevron-right')->color('gray')
            ->disabled(fn (Buchung $record): bool => $ziel($record) === null)
            ->action(function (Buchung $record) use ($ziel): void {
                if (($id = $ziel($record)) !== null) {
                    $this->replaceMountedAction('ansehen', context: ['table' => true, 'recordKey' => (string) $id]);
                }
            });
    }

    /** @return list<int> die Buchungen nach $buchungId in der Reihenfolge der Liste (für „Festschreiben und nächste“) */
    private function folgende(int $buchungId): array
    {
        $ids = $this->reihenfolge();
        $stelle = array_search($buchungId, $ids, true);

        return is_int($stelle) ? array_slice($ids, $stelle + 1) : [];
    }

    /** @return list<int> IDs aller Buchungen der Liste mit ihren Filtern und ihrer Sortierung, ohne die Spalten zu berechnen */
    private function reihenfolge(): array
    {
        return $this->reihenfolge ??= array_values(array_map(intval(...),
            $this->getFilteredSortedTableQuery()?->select('buchung.id')->pluck('buchung.id')->all() ?? []));
    }

    /**
     * Speichern und danach die Buchung neu lesen, damit das offene Fenster „Ansehen“ den neuen Stand zeigt.
     *
     * @return bool ob es gespeichert wurde
     */
    private function speichernAn(Buchung $record, callable $schritt, ?string $erfolg = 'Gespeichert'): bool
    {
        if (! $this->regelnBeachten($schritt)) {
            return false;
        }
        if ($erfolg !== null) {
            Notification::make()->success()->title($erfolg)->send();
        }
        $frisch = Buchung::liste()->whereKey($record->id)->first();
        if ($frisch !== null) {
            $record->setRawAttributes($frisch->getAttributes(), true);
        }
        $this->reihenfolge = null;

        return true;
    }

    /**
     * Gibt es die Datei schon (gleicher SHA-256)? Dann nach dem Speichern ein Hinweis, der stehen bleibt (24.11.2026).
     * Geprüft wird vorher, sonst fände sich die gerade abgelegte Datei selbst.
     */
    public static function gleicheDateiMelden(string $pfad, callable $speichern): mixed
    {
        $hinweis = app(Dokumente::class)->hinweisGleicheDatei($pfad, (int) Auth::id());
        $ergebnis = $speichern();
        if ($hinweis !== null && $ergebnis !== false) {
            Notification::make()->warning()->title('Gleiche Datei schon vorhanden')->body($hinweis)->persistent()->send();
        }

        return $ergebnis;
    }

    /** Text im Fenster „Festschreiben“; abweichende Belegbeträge als Hinweis, keine Sperre (23.11.2026) */
    private static function festschreibenText(Buchung $record): HtmlString
    {
        return new HtmlString(e('Danach ist die Buchung unveränderlich; ein Fehler lässt sich nur noch per Storno berichtigen.')
            .(($hinweis = $record->belegabweichung()) !== null
                ? '<br><br><span style="color: var(--warning-600); font-weight: 600">⚠ '.e($hinweis).'</span>' : ''));
    }

    /** Für die Dokumentauswahl: nur Dokumente, die noch nicht an dieser Buchung hängen */
    private static function nochNichtAn(int $buchungId): \Closure
    {
        return fn (Builder $q) => $q->whereNotExists(fn (Builder $b) => $b->selectRaw('1')
            ->from('dokument_bezug as b')->whereColumn('b.dokument_id', 'dokument.id')->where('b.buchung_id', $buchungId));
    }

    /** @return array<string, string> Dokumentklassen, die die Person sehen darf (4.3) */
    private static function klassen(): array
    {
        $sichtbar = app(Sichtbarkeit::class)->arten((int) Auth::id());

        return DB::table('dokumentklasse')->whereIn('schluessel', $sichtbar === [] ? [''] : $sichtbar)->where('aktiv', true)
            ->orderBy('reihenfolge')->pluck('bezeichnung', 'schluessel')
            ->mapWithKeys(fn (mixed $bezeichnung, mixed $schluessel): array => [(string) $schluessel => (string) $bezeichnung])->all();
    }

    /** @return array<int, string> Bezug-ID => Titel der angehängten Dokumente, die die Person sieht */
    private static function anlagen(int $buchungId): array
    {
        return collect(app(Dokumente::class)->anlagenZurBuchung($buchungId, (int) Auth::id()))
            ->mapWithKeys(fn (object $d): array => [(int) $d->bezug_id => 'Nr. '.$d->id.' · '.$d->titel])->all();
    }
}
