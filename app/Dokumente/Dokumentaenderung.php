<?php

declare(strict_types=1);

namespace App\Dokumente;

use App\Kassenbuch\Belege;
use App\Kassenbuch\Belegzuordnung;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Geldkonten;
use App\Support\Iban;
use Illuminate\Support\Facades\DB;

/**
 * Ein schon eingeordnetes Dokument nachträglich ändern (Fachkonzept 11.7 „Eingeordnete Dokumente ändern“, 10.6;
 * 24.11.2026).
 *
 * Je nachdem, wie weit das Dokument im Kassenbuch steht, gibt es drei Wege:
 *
 * 1. **Kein gültiger Beleg:** wie das erste Einordnen (App\Dokumente\Einordnung). Die Klasse ist frei, solange keine
 *    anderen Fachdaten sie festhalten; bei einer Belegklasse lässt sich gleich ein Beleg anlegen.
 * 2. **Beleg an keiner festgeschriebenen Buchung:** Belegdatum, Aussteller, Betrag, Rechnungsnummer und IBAN werden
 *    berichtigt (Begründung Pflicht, G10). Wechselt die Klasse, passt die Belegart nicht mehr (sie ändert sich nie,
 *    I20). Dann wird der Beleg in einem Schritt von seinen Buchungen gelöst und storniert, die Klasse gesetzt und,
 *    wenn die neue Klasse eine Belegklasse ist, ein neuer Beleg angelegt und mit denselben Buchungen verknüpft
 *    (Entscheidung „Ein Schritt mit Storno“).
 * 3. **Beleg an einer festgeschriebenen Buchung:** Der Inhalt bleibt (I19). Nur „Buchung stornieren und neu
 *    erfassen“ (Entscheidung „Knopf Storno und neu“) ändert ihn: Die Buchung wird storniert, zum selben Dokument
 *    entsteht ein neuer Beleg mit neuer Nummer, der alte wird „ersetzt durch“ den neuen, und der Umsatz wird mit dem
 *    neuen Beleg wieder als Entwurf gebucht. Der alte Beleg bleibt Nachweis von Buchung und Storno; darum bleibt
 *    das Dokument eine Klasse mit Aufbewahrung als Buchungsbeleg (§ 147 AO, Trigger dokument_klasse_schuetzen).
 *
 * Titel, Bezug und „Informationen zum Beleg“ sind Notizen zur Arbeit und gehen auf jedem Weg.
 * Alles geschieht in einer Transaktion; die einzelnen Dienste setzen ihren eigenen Vorgang (E-07).
 */
final class Dokumentaenderung
{
    /** Felder, deren Änderung eine Korrektur des Belegs ist und eine Begründung braucht (G10) */
    public const BELEGINHALT = ['belegdatum', 'aussteller', 'betrag', 'rechnungsnummer', 'zahlungsreferenz', 'iban'];

    public function __construct(
        private readonly Dokumente $dokumente,
        private readonly Einordnung $einordnung,
        private readonly Belege $belege,
        private readonly Buchungen $buchungen,
        private readonly Belegzuordnung $zuordnung,
    ) {}

    /**
     * Der gültige Beleg zum Dokument (weder storniert noch ersetzt) mit dem Stand seiner Buchungen, oder null.
     *
     * @return array{id: int, belegnummer: string, belegart: string, geschaeftsjahr_id: int, belegdatum: string, aussteller: ?string, betrag: ?string, rechnungsnummer: ?string, zahlungsreferenz: ?string, iban: ?string, beschreibung: ?string, ablageort: ?string, festgeschrieben: bool, buchungen: list<int>}|null
     */
    public static function beleg(int $dokumentId): ?array
    {
        $g = DB::table('beleg')->where('dokument_id', $dokumentId)->whereNull('storniert_am')->whereNull('ersetzt_durch')->first();
        if (! $g instanceof \stdClass) {
            return null;
        }
        $buchungen = DB::table('belegverknuepfung as v')->join('buchung as b', 'b.id', '=', 'v.buchung_id')
            ->where('v.beleg_id', $g->id)->orderBy('b.id')->get(['b.id', 'b.status']);

        return [
            'id' => (int) $g->id,
            'belegnummer' => (string) $g->belegnummer,
            'belegart' => (string) $g->belegart,
            'geschaeftsjahr_id' => (int) $g->geschaeftsjahr_id,
            'belegdatum' => (string) $g->belegdatum,
            'aussteller' => self::textOderNull($g->aussteller),
            'betrag' => $g->betrag === null ? null : (string) $g->betrag,
            'rechnungsnummer' => self::textOderNull($g->rechnungsnummer),
            'zahlungsreferenz' => self::textOderNull($g->zahlungsreferenz),
            'iban' => Iban::entschluesseln($g->iban_verschluesselt),
            'beschreibung' => self::textOderNull($g->beschreibung),
            'ablageort' => self::textOderNull($g->ablageort),
            'festgeschrieben' => $buchungen->contains('status', 'festgeschrieben'),
            'buchungen' => array_values($buchungen->pluck('id')->map(intval(...))->all()),
        ];
    }

    /**
     * Wege 1 und 2: ändern, was sich ohne Storno einer Buchung ändern lässt.
     *
     * beleg: die Felder des vorhandenen Belegs (Schlüssel wie BELEGINHALT, dazu beschreibung); neuer_beleg: ein Beleg,
     * der neu entsteht (wie beim ersten Einordnen).
     *
     * @param  array{dokumentklasse: string, titel?: ?string, eingangsdatum?: ?string, beleg?: array<string, mixed>|null, neuer_beleg?: array{geschaeftsjahr_id: int, belegart: string, belegdatum: string, aussteller: ?string, betrag: ?string, rechnungsnummer: ?string, zahlungsreferenz?: ?string, iban: ?string, umsatz_id: ?int, kategorie_id: ?int, beschreibung?: ?string}|null, bezug?: array{partner_id: int, rolle: Bezugsrolle}|null}  $angaben
     * @return int|null die ID eines neu angelegten Belegs
     */
    public function aendern(int $dokumentId, array $angaben, ?string $begruendung = null): ?int
    {
        $begruendung = $begruendung === null || trim($begruendung) === '' ? null : trim($begruendung);

        return DB::transaction(function () use ($dokumentId, $angaben, $begruendung): ?int {
            $dokument = $this->dokumentSperren($dokumentId);
            $beleg = self::beleg($dokumentId);
            $klasse = $angaben['dokumentklasse'];

            $this->notizen($dokumentId, $dokument, $angaben, $begruendung);

            // Weg 1: kein gültiger Beleg, also wie das erste Einordnen
            if ($beleg === null) {
                return $this->einordnung->einordnen($dokumentId, $klasse, $begruendung, beleg: $angaben['neuer_beleg'] ?? null, bezug: $angaben['bezug'] ?? null);
            }

            $neueArt = self::belegartZu($klasse);
            $korrektur = $this->belegKorrektur($beleg, $angaben['beleg'] ?? []);

            if ($beleg['festgeschrieben']) {
                if ($klasse !== $dokument->dokumentklasse || $korrektur !== []) {
                    throw new \DomainException("Beleg {$beleg['belegnummer']} gehört zu einer festgeschriebenen Buchung. "
                        .'Klasse und Belegangaben ändern sich nur noch über „Buchung stornieren und neu erfassen“.');
                }
                if ($klasse !== $dokument->dokumentklasse) {
                    $this->dokumente->klassifizieren($dokumentId, $klasse, $begruendung);
                }
                $this->beschreibung($beleg, $angaben['beleg'] ?? []);
                $this->bezug($dokumentId, $angaben['bezug'] ?? null);

                return null;
            }

            // Weg 2a: dieselbe Belegart, der Beleg wird berichtigt
            if ($neueArt === $beleg['belegart']) {
                if ($korrektur !== []) {
                    $this->belege->berichtigen($beleg['id'], $korrektur, $begruendung
                        ?? throw new \DomainException('Eine Korrektur von Datum, Aussteller, Betrag, Rechnungsnummer oder IBAN braucht eine Begründung.'));
                }
                if ($klasse !== $dokument->dokumentklasse) {
                    $this->dokumente->klassifizieren($dokumentId, $klasse, $begruendung);
                }
                $this->beschreibung($beleg, $angaben['beleg'] ?? []);
                $this->bezug($dokumentId, $angaben['bezug'] ?? null);

                return null;
            }

            // Weg 2b: andere Klasse, der Beleg passt nicht mehr. Lösen, stornieren, neu einordnen
            if ($begruendung === null) {
                throw new \DomainException("Beim Wechsel der Klasse wird Beleg {$beleg['belegnummer']} storniert; dafür braucht es eine Begründung.");
            }
            foreach ($beleg['buchungen'] as $buchungId) {
                $this->belege->loesen($beleg['id'], $buchungId, $begruendung);
            }
            $this->belege->stornieren($beleg['id'], $begruendung);
            $this->dokumente->klassifizieren($dokumentId, $klasse, $begruendung);
            $neu = $angaben['neuer_beleg'] ?? null;
            if ($neu === null || $neueArt === null) {
                $this->bezug($dokumentId, $angaben['bezug'] ?? null);

                return null;
            }
            $belegId = $this->neuerBeleg($dokumentId, [...$neu, 'belegart' => $neueArt]);
            // Dieselben Buchungen wie vorher, damit sie ihren Nachweis behalten (I18); einen Umsatz nur, wenn keine da war
            if ($beleg['buchungen'] !== []) {
                $this->belege->verknuepfenAlle([$belegId], $beleg['buchungen']);
            } elseif (($neu['umsatz_id'] ?? null) !== null) {
                $this->zuordnung->zuordnen($belegId, (int) $neu['umsatz_id'], $neu['kategorie_id'] ?? null);
            }
            $this->bezug($dokumentId, $angaben['bezug'] ?? null);

            return $belegId;
        });
    }

    /**
     * Weg 3: „Buchung stornieren und neu erfassen“. Storniert jede festgeschriebene Buchung des Belegs, legt zum selben
     * Dokument einen neuen Beleg an, ersetzt den alten durch ihn und bucht den Umsatz mit dem neuen Beleg wieder als
     * Entwurf (bei genau einer Buchung mit genau einem Umsatz; sonst stehen die Umsätze auf der Klärungsliste).
     *
     * @param  array{dokumentklasse: string, geschaeftsjahr_id: int, belegdatum: string, aussteller: ?string, betrag: ?string, rechnungsnummer: ?string, zahlungsreferenz?: ?string, iban: ?string, beschreibung?: ?string, kategorie_id?: ?int, titel?: ?string}  $angaben
     * @param  string  $buchungsdatum  Tag des Stornos, in der Regel heute
     * @return array{beleg_id: int, buchung_id: ?int, offene_umsaetze: int}
     */
    public function stornierenUndNeu(int $dokumentId, array $angaben, string $begruendung, string $buchungsdatum): array
    {
        if (trim($begruendung) === '') {
            throw new \DomainException('Ein Storno braucht eine Begründung.');
        }

        return DB::transaction(function () use ($dokumentId, $angaben, $begruendung, $buchungsdatum): array {
            $dokument = $this->dokumentSperren($dokumentId);
            $beleg = self::beleg($dokumentId);
            if ($beleg === null || ! $beleg['festgeschrieben']) {
                throw new \DomainException('Stornieren und neu erfassen gibt es nur für den Beleg einer festgeschriebenen Buchung.');
            }
            $neueArt = self::belegartZu($angaben['dokumentklasse'])
                ?? throw new \DomainException('Die neue Klasse muss eine Belegklasse sein: Das Dokument bleibt Beleg der stornierten Buchung.');

            // Was storniert wird: jede Buchung des Belegs, die noch gilt. Offene Entwürfe am selben Beleg wären ein
            // Widerspruch (der neue Beleg ersetzt den alten überall); dann erst dort lösen
            $buchungen = DB::table('belegverknuepfung as v')->join('buchung as b', 'b.id', '=', 'v.buchung_id')
                ->where('v.beleg_id', $beleg['id'])->where('b.buchungsart', '<>', Buchungsart::Storno->value)
                ->whereNotExists(fn ($q) => $q->from('buchung as s')->whereColumn('s.storno_von', 'b.id'))
                ->orderBy('b.id')->get(['b.id', 'b.status']);
            if ($buchungen->contains(fn (\stdClass $b): bool => $b->status !== 'festgeschrieben')) {
                throw new \DomainException("Beleg {$beleg['belegnummer']} hängt auch an einer noch offenen Buchung. Bitte dort zuerst lösen.");
            }
            $ids = array_values($buchungen->pluck('id')->map(intval(...))->all());
            // Die Umsätze vor dem Storno merken: danach gehören sie zu keiner gültigen Buchung mehr (I16)
            $umsaetze = DB::table('buchung_kontoumsatz_gueltig')->whereIn('buchung_id', $ids)->pluck('kontoumsatz_id')->map(intval(...))->all();
            $kategorie = $angaben['kategorie_id'] ?? self::einzigeKategorie($ids);

            foreach ($ids as $buchungId) {
                $this->buchungen->stornieren($buchungId, $buchungsdatum, $begruendung);
            }

            // Kurz stehen alter und neuer Beleg nebeneinander; danach sofort prüfen (Migration beleg_ersetzen)
            DB::statement('SET CONSTRAINTS beleg_ein_gueltiger_je_dokument DEFERRED');
            $belegId = $this->neuerBeleg($dokumentId, [...$angaben, 'belegart' => $neueArt]);
            $this->belege->ersetzen($beleg['id'], $belegId, $begruendung);
            DB::statement('SET CONSTRAINTS beleg_ein_gueltiger_je_dokument IMMEDIATE');

            if ($angaben['dokumentklasse'] !== $dokument->dokumentklasse) {
                $this->dokumente->klassifizieren($dokumentId, $angaben['dokumentklasse'], $begruendung);
            }
            $titel = trim((string) ($angaben['titel'] ?? ''));
            if ($titel !== '' && $titel !== $dokument->titel) {
                $this->dokumente->titelAendern($dokumentId, $titel);
            }

            $buchungId = null;
            if (count($ids) === 1 && count($umsaetze) === 1 && $kategorie !== null) {
                $buchungId = $this->zuordnung->zuordnen($belegId, $umsaetze[0], $kategorie);
            }

            return ['beleg_id' => $belegId, 'buchung_id' => $buchungId, 'offene_umsaetze' => $buchungId === null ? count($umsaetze) : 0];
        });
    }

    /** Die erste aktive Belegart zur Dokumentklasse, sonst null (dann ist die Klasse keine Belegklasse) */
    public static function belegartZu(?string $dokumentklasse): ?string
    {
        if ($dokumentklasse === null || $dokumentklasse === '') {
            return null;
        }
        $schluessel = DB::table('belegart')->where('dokumentklasse', $dokumentklasse)->where('aktiv', true)->orderBy('reihenfolge')->value('schluessel');

        return $schluessel === null ? null : (string) $schluessel;
    }

    /**
     * Welche Felder des Belegs sich inhaltlich ändern (BELEGINHALT), als Angaben für Belege::berichtigen.
     * Die IBAN nur, wenn sie wirklich anders ist: verschlüsselt sieht jede Speicherung anders aus.
     *
     * @param  array{belegdatum: string, aussteller: ?string, betrag: ?string, rechnungsnummer: ?string, zahlungsreferenz?: ?string, iban: ?string}  $beleg
     * @param  array<string, mixed>  $felder
     * @return array{belegdatum?: string, aussteller?: string|null, betrag?: string|null, rechnungsnummer?: string|null, zahlungsreferenz?: string|null, iban?: string|null}
     */
    public static function belegKorrektur(array $beleg, array $felder): array
    {
        $text = fn (mixed $w): ?string => trim((string) $w) === '' ? null : trim((string) $w);
        $neu = [];
        if (array_key_exists('belegdatum', $felder) && (string) $felder['belegdatum'] !== $beleg['belegdatum']) {
            $neu['belegdatum'] = (string) $felder['belegdatum'];
        }
        foreach (['aussteller', 'rechnungsnummer', 'zahlungsreferenz'] as $feld) {
            if (array_key_exists($feld, $felder) && $text($felder[$feld]) !== ($beleg[$feld] ?? null)) {
                $neu[$feld] = $text($felder[$feld]);
            }
        }
        if (array_key_exists('betrag', $felder)) {
            $betrag = $text($felder['betrag']);
            // Auf den Cent verglichen: „12.5“ aus dem Formular ist derselbe Betrag wie „12.50“ aus der Datenbank
            $gleich = $betrag === null || $beleg['betrag'] === null ? $betrag === $beleg['betrag'] : Betrag::cent($betrag) === Betrag::cent($beleg['betrag']);
            if (! $gleich) {
                $neu['betrag'] = $betrag;
            }
        }
        if (array_key_exists('iban', $felder)) {
            $iban = $text($felder['iban']);
            $vorher = $beleg['iban'] === null ? null : Geldkonten::ibanOhneLeerzeichen($beleg['iban']);
            if (($iban === null ? null : Geldkonten::ibanOhneLeerzeichen($iban)) !== $vorher) {
                $neu['iban'] = $iban;
            }
        }

        return $neu;
    }

    private static function textOderNull(mixed $wert): ?string
    {
        return $wert === null ? null : (string) $wert;
    }

    private function dokumentSperren(int $dokumentId): \stdClass
    {
        $dokument = DB::table('dokument')->where('id', $dokumentId)->lockForUpdate()->first(['id', 'dokumentklasse', 'titel', 'eingangsdatum']);
        if (! $dokument instanceof \stdClass) {
            throw new \DomainException('Dieses Dokument gibt es nicht.');
        }
        if ($dokument->dokumentklasse === null) {
            throw new \DomainException('Das Dokument ist noch nicht eingeordnet; dafür gibt es „Ansehen und einordnen“.');
        }

        return $dokument;
    }

    /**
     * Titel und Eingangsdatum. Das Eingangsdatum nur mit Begründung, weil Fristen daran hängen (I37).
     *
     * @param  array<string, mixed>  $angaben
     */
    private function notizen(int $dokumentId, \stdClass $dokument, array $angaben, ?string $begruendung): void
    {
        $titel = trim((string) ($angaben['titel'] ?? ''));
        if ($titel !== '' && $titel !== $dokument->titel) {
            $this->dokumente->titelAendern($dokumentId, $titel);
        }
        $datum = $angaben['eingangsdatum'] ?? null;
        if ($datum !== null && $datum !== '' && $datum !== (string) $dokument->eingangsdatum) {
            $this->dokumente->eingangsdatumBerichtigen($dokumentId, (string) $datum, $begruendung
                ?? throw new \DomainException('Das Eingangsdatum zu berichtigen braucht eine Begründung.'));
        }
    }

    /**
     * @param  array{id: int, beschreibung: ?string}  $beleg
     * @param  array<string, mixed>  $felder
     */
    private function beschreibung(array $beleg, array $felder): void
    {
        if (array_key_exists('beschreibung', $felder)) {
            $this->belege->beschreiben($beleg['id'], $felder['beschreibung'] === null ? null : (string) $felder['beschreibung']);
        }
    }

    /** @param  array{partner_id: int, rolle: Bezugsrolle}|null  $bezug */
    private function bezug(int $dokumentId, ?array $bezug): void
    {
        if ($bezug === null || DB::table('dokument_bezug')->where('dokument_id', $dokumentId)->where('partner_id', $bezug['partner_id'])->exists()) {
            return;
        }
        $this->dokumente->partnerBezug($dokumentId, $bezug['partner_id'], $bezug['rolle']);
    }

    /** @param  array<string, mixed>  $b */
    private function neuerBeleg(int $dokumentId, array $b): int
    {
        return $this->belege->anlegen((int) $b['geschaeftsjahr_id'], (string) $b['belegart'], (string) $b['belegdatum'],
            $b['aussteller'] ?? null, $b['betrag'] ?? null, $dokumentId,
            rechnungsnummer: $b['rechnungsnummer'] ?? null, iban: $b['iban'] ?? null, beschreibung: $b['beschreibung'] ?? null,
            zahlungsreferenz: $b['zahlungsreferenz'] ?? null);
    }

    /**
     * Die Kategorie, wenn die stornierten Buchungen genau eine haben (Vorschlag für die neue Buchung).
     *
     * @param  list<int>  $buchungIds
     */
    private static function einzigeKategorie(array $buchungIds): ?int
    {
        $kategorien = DB::table('buchung_zeile')->whereIn('buchung_id', $buchungIds)->distinct()->pluck('buchungskategorie_id')->filter()->values();

        return $kategorien->count() === 1 ? (int) $kategorien[0] : null;
    }
}
