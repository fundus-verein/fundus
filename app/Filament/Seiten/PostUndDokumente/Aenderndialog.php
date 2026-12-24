<?php

declare(strict_types=1);

namespace App\Filament\Seiten\PostUndDokumente;

use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumentaenderung;
use App\Dokumente\Einordnung;
use App\Filament\Bankfelder;
use App\Filament\Begruendungsfeld;
use App\Filament\Dialogbreite;
use App\Filament\Dokumentvorschau;
use App\Filament\Seiten\Kassenbuch\Belegliste;
use App\Filament\Seiten\Kassenbuch\Kassenbuchformular;
use App\Models\Dokument;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * „Ändern“ in Post & Dokumente › Ablage: ein schon eingeordnetes Dokument nachträglich ändern (Fachkonzept 11.7,
 * 24.11.2026). Derselbe geteilte Dialog wie beim
 * Einordnen: links die Datei, rechts die Felder.
 *
 *   - Ohne gültigen Beleg sind es die Felder des Einordnens (Klasse, Titel, Beleg anlegen, Bezug).
 *   - Mit Beleg stehen dessen Angaben darunter. Vor dem Festschreiben wird er berichtigt; wechselt die Klasse, wird er
 *     in einem Schritt storniert und auf Wunsch neu angelegt (Entscheidung „Ein Schritt mit Storno“).
 *   - Ist die Buchung festgeschrieben, sind Klasse und Belegangaben gesperrt (I19), bis die Person „Buchung stornieren
 *     und neu erfassen“ einschaltet (Entscheidung „Knopf Storno und neu“). Dann sind nur Belegklassen wählbar.
 *
 * Die Arbeit tut App\Dokumente\Dokumentaenderung in einer Transaktion. Erwartet von der Seite: arten(),
 * regelnBeachten() und aus dem Einordnendialog einordnenFormular(), einordnenWerte(), belegAngaben().
 */
trait Aenderndialog
{
    protected function aendernAktion(): Action
    {
        return Action::make('aendern')->label('Ändern')->icon('heroicon-o-pencil-square')->link()
            ->visible(fn (Dokument $record): bool => $this->aenderbar($record))
            ->recht(Recht::DokumenteBearbeiten)
            ->modalHeading(fn (Dokument $record): string => 'Ändern: '.$record->titel)
            ->modalWidth(Dialogbreite::BREIT)
            ->schema(fn (Dokument $record): array => $this->aendernFormular($record))
            ->vorbelegen(fn (Dokument $record): array => $this->aendernWerte($record))
            ->modalSubmitActionLabel('Speichern')
            ->action(function (array $data, Dokument $record): void {
                $beleg = Dokumentaenderung::beleg($record->id);
                // Gesperrt (festgeschrieben) schickt das Formular die Klasse nicht mit: dann bleibt sie
                $art = (string) ($data['dokumentklasse'] ?? $record->dokumentklasse);
                $ergebnis = null;
                if (! $this->regelnBeachten(function () use ($data, $record, $beleg, $art, &$ergebnis): void {
                    $ergebnis = ($data['storno_neu'] ?? false) === true && $beleg !== null
                        ? $this->stornierenUndNeu($record, $beleg, $art, $data)
                        : $this->aendernSpeichern($record, $beleg, $art, $data);
                })) {
                    return;
                }
                Notification::make()->success()->title('Geändert')->body($ergebnis)->send();
                $this->flushCachedTableRecords();
            });
    }

    /** Eingeordnet und nicht mehr offen (offene ordnet „Ansehen“ ein), Datei lesbar, nicht mitten im Teilen */
    private function aenderbar(Dokument $record): bool
    {
        return $record->dokumentklasse !== null && ! $record->offen && ! $record->kennwort_noetig
            && app(Einordnung::class)->offeneTeile($record->letzte_version_id) === null;
    }

    /** @return array<int, Component> */
    private function aendernFormular(Dokument $record): array
    {
        $beleg = Dokumentaenderung::beleg($record->id);
        if ($beleg === null) {
            // Wie beim ersten Einordnen: ohne Beleg ist die Klasse eine Einordnung für die Arbeit, ohne Begründung (11.7)
            return $this->einordnenFormular($record);
        }

        $darfBuchen = Gate::allows(Recht::KassenbuchBuchen->value);
        $fest = $beleg['festgeschrieben'];
        $alteKlasse = $record->dokumentklasse;
        $belegklasse = (string) DB::table('belegart')->where('schluessel', $beleg['belegart'])->value('dokumentklasse');
        // Andere Klasse als die der Belegart: vor dem Festschreiben wird der Beleg dann storniert
        $wechsel = fn (Get $get): bool => ! $fest && filled($get('dokumentklasse')) && $get('dokumentklasse') !== $belegklasse;
        $stornoNeu = fn (Get $get): bool => $fest && (bool) $get('storno_neu');
        $neuerBeleg = fn (Get $get): bool => $wechsel($get) && Dokumentaenderung::belegartZu($get('dokumentklasse')) !== null && (bool) $get('neuer_beleg');
        // Belegfelder sichtbar, außer der Beleg fällt durch den Wechsel ersatzlos weg; änderbar, wenn nicht gesperrt (I19)
        $felderSichtbar = fn (Get $get): bool => ! $wechsel($get) || $neuerBeleg($get);
        $felderGesperrt = fn (Get $get): bool => ! $darfBuchen || ($fest && ! $stornoNeu($get));
        $korrekturNoetig = fn (Get $get): bool => $wechsel($get) || $stornoNeu($get)
            || Dokumentaenderung::belegKorrektur($beleg, $this->belegfelderAus($get)) !== [];

        $arten = $this->arten();
        // Nach dem Festschreiben bleibt das Dokument Beleg der stornierten Buchung: nur Belegklassen (§ 147 AO)
        $belegklassen = DB::table('belegart as a')->join('dokumentklasse as k', 'k.schluessel', '=', 'a.dokumentklasse')
            ->where('a.aktiv', true)->where('k.aufbewahrungsklasse', 'buchungsbeleg')->pluck('a.dokumentklasse')->all();

        return [
            Grid::make(['default' => 1, 'lg' => 5])->columnSpanFull()->schema([
                // Dieselbe Vorschau wie beim Einordnen (PDF, Bild, Kontoauszug als Tabelle, E-Mail lesbar)
                View::make('filament.teile.dokument-vorschau')->columnSpan(['lg' => 3])->viewData(Dokumentvorschau::daten(
                    $record->id, $record->letzte_version_id,
                    DB::table('dokument_version')->where('id', $record->letzte_version_id)->value('mime'),
                    'Für diese Datei zeigt der Browser keine Vorschau; ansehen lässt sie sich über „Herunterladen“.',
                )),
                Grid::make(1)->columnSpan(['lg' => 2])->schema([
                    Text::make($this->belegStand($beleg))->columnSpanFull(),
                    Toggle::make('storno_neu')->label('Buchung stornieren und neu erfassen')->live()->columnSpanFull()
                        ->visible($fest)->disabled(! $darfBuchen)
                        ->erlaeuterung('Die festgeschriebene Buchung wird storniert (heute). Zum Dokument entsteht ein neuer Beleg mit neuer Nummer '
                            .'und den Angaben unten; der Umsatz wird damit wieder als Entwurf gebucht. Der alte Beleg bleibt als Nachweis '
                            .'von Buchung und Storno erhalten.'),
                    Select::make('dokumentklasse')->label('Dokumentklasse')->required()->live()
                        ->options(fn (Get $get): array => $stornoNeu($get) ? array_intersect_key($arten, array_flip($belegklassen)) : $arten)
                        ->disabled(fn (Get $get): bool => $fest && ! $stornoNeu($get))
                        ->erlaeuterung($fest
                            ? 'Die Buchung zum Beleg ist festgeschrieben. Klasse und Belegangaben ändern sich nur über „Buchung stornieren und neu erfassen“.'
                            : 'Wechselt die Klasse, wird Beleg '.$beleg['belegnummer'].' storniert; seine Nummer bleibt vergeben.'),
                    Text::make(fn (Get $get): string => 'Beleg '.$beleg['belegnummer'].' wird von '
                        .(count($beleg['buchungen']) === 1 ? 'seiner Buchung' : 'seinen Buchungen').' gelöst und storniert.'
                        .($neuerBeleg($get) ? ' Der neue Beleg hängt an denselben Buchungen.' : ''))
                        ->color('warning')->columnSpanFull()->visible($wechsel),
                    Toggle::make('neuer_beleg')->label('Neuen Beleg anlegen')->live()->columnSpanFull()
                        ->visible(fn (Get $get): bool => $wechsel($get) && Dokumentaenderung::belegartZu($get('dokumentklasse')) !== null),
                    TextInput::make('titel')->label('Titel')->required()->maxLength(200),
                    // Zu zweit nebeneinander, damit der Dialog auf 1366 × 768 möglichst ohne Scrollen auskommt (19)
                    Grid::make(2)->columnSpanFull()->visible($felderSichtbar)->schema([
                        DatePicker::make('belegdatum')->label('Belegdatum')->required($felderSichtbar)->disabled($felderGesperrt),
                        Kassenbuchformular::betragFeld('betrag', 'Betrag in €', nullErlaubt: false)->required(false)->disabled($felderGesperrt),
                        TextInput::make('aussteller')->label('Aussteller')->maxLength(200)->disabled($felderGesperrt),
                        TextInput::make('rechnungsnummer')->label('Rechnungsnummer')->maxLength(100)->disabled($felderGesperrt),
                        TextInput::make('zahlungsreferenz')->label('Zahlungsreferenz')->maxLength(140)->disabled($felderGesperrt),
                        Bankfelder::iban(label: 'IBAN des Empfängers')->disabled($felderGesperrt),
                    ]),
                    Belegliste::beschreibungFeld()->visible(fn (Get $get): bool => ! $wechsel($get) || $neuerBeleg($get)),
                    Select::make('kategorie_id')->label('Kategorie der neuen Buchung')->searchable()->columnSpanFull()
                        ->options(fn (Get $get): array => Kassenbuchformular::kategorien(Kassenbuchformular::datum($get('belegdatum'))))
                        ->visible($stornoNeu)
                        ->erlaeuterung('Vorbelegt mit der Kategorie der stornierten Buchung. Ohne Kategorie, oder wenn die Buchung mehrere '
                            .'Umsätze hatte, stehen die Umsätze danach unter Kontoumsätze › offen.'),
                    $this->begruendungFeld($korrekturNoetig),
                ]),
            ]),
        ];
    }

    private function begruendungFeld(\Closure $pflicht): Textarea
    {
        return Begruendungsfeld::korrektur(null)->columnSpanFull()
            ->required($pflicht)
            ->erlaeuterung('Pflicht, wenn Belegdatum, Aussteller, Betrag, Rechnungsnummer, Zahlungsreferenz oder IBAN sich ändern, der Beleg storniert '
                .'oder die Buchung storniert wird. Steht im Änderungsprotokoll.');
    }

    /** @return array<string, mixed> */
    private function aendernWerte(Dokument $record): array
    {
        $beleg = Dokumentaenderung::beleg($record->id);
        if ($beleg === null) {
            return $this->einordnenWerte($record);
        }

        return [
            'dokumentklasse' => $record->dokumentklasse,
            'titel' => $record->titel,
            'storno_neu' => false,
            'neuer_beleg' => true,
            'belegdatum' => $beleg['belegdatum'],
            'aussteller' => $beleg['aussteller'],
            'betrag' => $beleg['betrag'] === null ? null : number_format((float) $beleg['betrag'], 2, ',', '.'),
            'rechnungsnummer' => $beleg['rechnungsnummer'],
            'zahlungsreferenz' => $beleg['zahlungsreferenz'],
            'iban' => $beleg['iban'],
            'beschreibung' => $beleg['beschreibung'],
            'kategorie_id' => $this->einzigeKategorie($beleg['buchungen']),
        ];
    }

    /**
     * „Beleg 2027-0012 · Quittung · Buchung Nr. 5, festgeschrieben“
     *
     * @param  array{belegnummer: string, belegart: string, festgeschrieben: bool, buchungen: list<int>}  $beleg
     */
    private function belegStand(array $beleg): string
    {
        $art = (string) DB::table('belegart')->where('schluessel', $beleg['belegart'])->value('bezeichnung');
        $buchungen = $beleg['buchungen'] === [] ? 'noch keiner Buchung zugeordnet'
            : (count($beleg['buchungen']) === 1 ? 'Buchung Nr. ' : 'Buchungen Nr. ').implode(', ', $beleg['buchungen'])
                .($beleg['festgeschrieben'] ? ', festgeschrieben' : ', noch nicht festgeschrieben');

        return 'Beleg '.$beleg['belegnummer'].' · '.$art.' · '.$buchungen;
    }

    /** @return array<string, mixed> */
    private function belegfelderAus(Get $get): array
    {
        return [
            'belegdatum' => Kassenbuchformular::datum($get('belegdatum')),
            'aussteller' => $get('aussteller'),
            'betrag' => Belegliste::betrag($get('betrag')),
            'rechnungsnummer' => $get('rechnungsnummer'),
            'zahlungsreferenz' => $get('zahlungsreferenz'),
            'iban' => $get('iban'),
        ];
    }

    /**
     * @param  array{id: int, belegnummer: string, belegart: string, geschaeftsjahr_id: int, belegdatum: string, aussteller: ?string, betrag: ?string, rechnungsnummer: ?string, zahlungsreferenz: ?string, iban: ?string, beschreibung: ?string, festgeschrieben: bool, buchungen: list<int>}|null  $beleg
     * @param  array<string, mixed>  $data
     */
    private function aendernSpeichern(Dokument $record, ?array $beleg, string $art, array $data): ?string
    {
        $begruendung = ($data['begruendung'] ?? null) ?: null;
        if ($beleg === null) {
            $neu = app(Dokumentaenderung::class)->aendern($record->id, [
                'dokumentklasse' => $art,
                'titel' => $data['titel'] ?? null,
                'neuer_beleg' => $this->belegAngaben($data, $art),
                'bezug' => ($data['partner_id'] ?? null) ? ['partner_id' => (int) $data['partner_id'],
                    'rolle' => Bezugsrolle::from((string) ($data['rolle'] ?? Bezugsrolle::Betrifft->value))] : null,
            ], $begruendung);

            return $neu === null ? null : 'Beleg '.DB::table('beleg')->where('id', $neu)->value('belegnummer').' angelegt.';
        }

        // Gesperrte Felder schickt das Formular nicht mit; dann bleibt der Beleg, wie er ist
        $felder = array_intersect_key([...$data, 'betrag' => Belegliste::betrag($data['betrag'] ?? null)],
            array_flip([...Dokumentaenderung::BELEGINHALT, 'beschreibung']));
        $neueArt = Dokumentaenderung::belegartZu($art);
        $neu = app(Dokumentaenderung::class)->aendern($record->id, [
            'dokumentklasse' => $art,
            'titel' => $data['titel'] ?? null,
            'beleg' => $felder,
            'neuer_beleg' => ($data['neuer_beleg'] ?? false) === true && $neueArt !== null && isset($data['belegdatum']) ? [
                'geschaeftsjahr_id' => $this->jahrFuerNeuenBeleg($beleg['geschaeftsjahr_id']),
                'belegart' => $neueArt,
                'belegdatum' => (string) $data['belegdatum'],
                'aussteller' => ($data['aussteller'] ?? null) ?: null,
                'betrag' => Belegliste::betrag($data['betrag'] ?? null),
                'rechnungsnummer' => ($data['rechnungsnummer'] ?? null) ?: null,
                'zahlungsreferenz' => ($data['zahlungsreferenz'] ?? null) ?: null,
                'iban' => ($data['iban'] ?? null) ?: null,
                'umsatz_id' => null,
                'kategorie_id' => null,
                'beschreibung' => ($data['beschreibung'] ?? null) ?: null,
            ] : null,
        ], $begruendung);

        return $neu === null ? null : 'Beleg '.$beleg['belegnummer'].' storniert, Beleg '.DB::table('beleg')->where('id', $neu)->value('belegnummer').' angelegt.';
    }

    /**
     * @param  array{id: int, belegnummer: string, geschaeftsjahr_id: int}  $beleg
     * @param  array<string, mixed>  $data
     */
    private function stornierenUndNeu(Dokument $record, array $beleg, string $art, array $data): string
    {
        $ergebnis = app(Dokumentaenderung::class)->stornierenUndNeu($record->id, [
            'dokumentklasse' => $art,
            'titel' => $data['titel'] ?? null,
            'geschaeftsjahr_id' => $this->jahrFuerNeuenBeleg($beleg['geschaeftsjahr_id']),
            'belegdatum' => (string) $data['belegdatum'],
            'aussteller' => ($data['aussteller'] ?? null) ?: null,
            'betrag' => Belegliste::betrag($data['betrag'] ?? null),
            'rechnungsnummer' => ($data['rechnungsnummer'] ?? null) ?: null,
            'zahlungsreferenz' => ($data['zahlungsreferenz'] ?? null) ?: null,
            'iban' => ($data['iban'] ?? null) ?: null,
            'beschreibung' => ($data['beschreibung'] ?? null) ?: null,
            'kategorie_id' => ($data['kategorie_id'] ?? null) ? (int) $data['kategorie_id'] : null,
        ], (string) $data['begruendung'], now()->toDateString());

        $nummer = DB::table('beleg')->where('id', $ergebnis['beleg_id'])->value('belegnummer');

        return 'Buchung storniert, Beleg '.$beleg['belegnummer'].' ersetzt durch '.$nummer.'. '
            .($ergebnis['buchung_id'] !== null
                ? 'Neue Buchung Nr. '.$ergebnis['buchung_id'].' als Entwurf.'
                : 'Die Umsätze stehen unter Kontoumsätze › offen und werden neu gebucht.');
    }

    /** Die Nummer im Jahr des alten Belegs, solange es offen ist; sonst im aktuellen Jahr */
    private function jahrFuerNeuenBeleg(int $jahrId): int
    {
        return DB::table('geschaeftsjahr')->where('id', $jahrId)->value('status') === 'abgeschlossen'
            ? (int) Belegliste::aktuellesJahr() : $jahrId;
    }

    /** @param  list<int>  $buchungen */
    private function einzigeKategorie(array $buchungen): ?int
    {
        $kategorien = DB::table('buchung_zeile')->whereIn('buchung_id', $buchungen)->distinct()->pluck('buchungskategorie_id')->filter()->values();

        return $kategorien->count() === 1 ? (int) $kategorien[0] : null;
    }
}
