<?php

declare(strict_types=1);

namespace App\Dokumente;

use App\Dokumente\Stapel\Stapelteil;
use App\Dokumente\Stapel\Stapelteilung;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Belegzuordnung;
use App\Kassenbuch\Erkennung\Belegerkennung;
use App\Kassenbuch\PdfKontoauszuege;
use App\Postfach\Eingangsmails;
use Illuminate\Support\Facades\DB;

/**
 * Ein Dokument in einem Schritt einordnen und gleich weiterverarbeiten (Fachkonzept 11.7 „Einordnen in der Vorschau“,
 * 23.11.2026): Art setzen, Titel berichtigen, je nach Art einen Beleg anlegen (mit Kontoumsatz) oder einen
 * Bezug zu einem Partner herstellen.
 *
 * Alles oder nichts: Scheitert der Beleg (z. B. Geschäftsjahr abgeschlossen), bleibt auch die Art, wie sie war.
 * Die Arbeit selbst tun die vorhandenen Dienste (Dokumente, Stapelteilung, Belege, Belegzuordnung); jeder setzt
 * seinen eigenen Vorgang für das Änderungsprotokoll (E-07). Hier wird nichts doppelt gebaut.
 *
 * Hat die Eingangserkennung eine PDF schon gelesen (Stapelanalyse), schließt das Einordnen sie ab wie „Ablegen“ in
 * „Eingang bearbeiten“, damit der Vorschlag nicht stehen bleibt. Hat sie mehrere Schriftstücke erkannt oder Seiten
 * weggelassen, geht das nur dort: Teilen ist kein Einordnen.
 */
final class Einordnung
{
    public function __construct(
        private readonly Dokumente $dokumente,
        private readonly Stapelteilung $teilung,
    ) {}

    /**
     * Der eine Teil, den die Erkennung in der neuesten Version sieht, solange die Analyse offen ist.
     * Null: keine offene Analyse. Eine Liste mit mehr als einem Teil heißt: erst in „Eingang bearbeiten“ teilen.
     *
     * @return list<Stapelteil>|null
     */
    public function offeneTeile(int $versionId): ?array
    {
        $offen = DB::table('stapelanalyse')->where('dokument_version_id', $versionId)->whereNull('uebernommen_am')->exists();

        return $offen ? $this->teilung->teile($versionId) : null;
    }

    /**
     * Für ein Teildokument: der Teil, wie „Eingang bearbeiten“ ihn im Stapel sieht, mit der dort gewählten oder
     * vorgeschlagenen Klasse. Null, wenn das Dokument kein Teil eines Stapels ist.
     */
    public function teilImStapel(int $dokumentId): ?Stapelteil
    {
        $teil = DB::table('dokument_teil')->where('dokument_id', $dokumentId)->first(['quelle_version_id', 'seiten']);
        if (! $teil instanceof \stdClass) {
            return null;
        }
        $seiten = array_map(intval(...), explode(',', trim((string) $teil->seiten, '{}')));

        return array_find($this->teilung->teile((int) $teil->quelle_version_id), fn (mixed $kandidat): bool => $kandidat->seiten === $seiten);
    }

    /** Muss die PDF erst in „Eingang bearbeiten“ geteilt werden (mehrere Schriftstücke oder Seiten weggelassen)? */
    public function mussGeteiltWerden(int $versionId): bool
    {
        $teile = $this->offeneTeile($versionId);
        if ($teile === null) {
            return false;
        }
        $seitenzahl = (int) DB::table('stapelanalyse')->where('dokument_version_id', $versionId)->value('seitenzahl');

        return count($teile) !== 1 || $teile[0]->seiten !== range(1, max(1, $seitenzahl));
    }

    /**
     * Lässt sich die Datei in „Eingang bearbeiten“ teilen? Jede mehrseitige PDF, deren Lesung noch nicht abgelegt ist,
     * auch wenn die Erkennung nur ein Schriftstück sieht (24.11.2026).
     */
    public function teilbar(int $versionId): bool
    {
        return DB::table('stapelanalyse as a')->join('dokument_version as v', 'v.id', '=', 'a.dokument_version_id')
            ->where('a.dokument_version_id', $versionId)->whereNull('a.uebernommen_am')
            ->where('a.seitenzahl', '>', 1)->where('v.mime', 'application/pdf')
            ->exists();
    }

    /**
     * @param  array{geschaeftsjahr_id: int, belegart: string, belegdatum: string, aussteller: ?string, betrag: ?string, rechnungsnummer: ?string, zahlungsreferenz?: ?string, iban: ?string, umsatz_id: ?int, kategorie_id: ?int, beschreibung?: ?string}|null  $beleg
     * @param  array{partner_id: int, rolle: Bezugsrolle}|null  $bezug
     * @param  array{geldkontoId: int, nummer: string, jahr: int, von: string, bis: string, endsaldo: string, abgleich: bool, erklaerung: ?string}|null  $auszug  PDF-Kontoauszug (10.7)
     * @return int|null die ID des neuen Belegs
     */
    public function einordnen(
        int $dokumentId,
        string $dokumentklasse,
        ?string $begruendung = null,
        ?string $titel = null,
        ?array $beleg = null,
        ?array $bezug = null,
        ?array $auszug = null,
    ): ?int {
        return DB::transaction(function () use ($dokumentId, $dokumentklasse, $begruendung, $titel, $beleg, $bezug, $auszug): ?int {
            $dokument = DB::table('dokument')->where('id', $dokumentId)->lockForUpdate()->first(['dokumentklasse', 'titel']);
            if (! $dokument instanceof \stdClass) {
                throw new \DomainException('Dieses Dokument gibt es nicht.');
            }
            $version = (int) DB::table('dokument_version')->where('dokument_id', $dokumentId)->orderByDesc('nummer')->value('id');
            if ($this->mussGeteiltWerden($version)) {
                throw new \DomainException('Die Erkennung hat mehrere Schriftstücke gefunden. Bitte erst in „Eingang bearbeiten“ teilen.');
            }

            // Erst die Art (eine Begründung ist freiwillig, 23.11.2026), dann die offene Analyse abschließen;
            // die Stapelteilung ordnet dabei nicht noch einmal ein, weil die Art schon stimmt
            if ($dokument->dokumentklasse !== $dokumentklasse) {
                $this->dokumente->klassifizieren($dokumentId, $dokumentklasse, $dokument->dokumentklasse === null ? null : $begruendung);
            }
            if ($this->offeneTeile($version) !== null) {
                $this->teilung->uebernehmen($version, [1 => $dokumentklasse]);
            }
            if ($titel !== null && trim($titel) !== '' && trim($titel) !== $dokument->titel) {
                $this->dokumente->titelAendern($dokumentId, trim($titel));
            }

            if ($auszug !== null) {
                app(PdfKontoauszuege::class)->speichern($dokumentId, ...$auszug);
            }

            $belegId = null;
            if ($beleg !== null) {
                $belegId = app(Belege::class)->anlegen($beleg['geschaeftsjahr_id'], $beleg['belegart'], $beleg['belegdatum'],
                    $beleg['aussteller'], $beleg['betrag'], $dokumentId, rechnungsnummer: $beleg['rechnungsnummer'], iban: $beleg['iban'],
                    beschreibung: $beleg['beschreibung'] ?? null, zahlungsreferenz: $beleg['zahlungsreferenz'] ?? null);
                // Trefferquote der Erkennung (11.9): nur welche Felder geändert wurden, keine Werte
                $vorschlag = app(Belegerkennung::class)->zumDokument($dokumentId);
                if ($vorschlag !== null) {
                    app(Belegerkennung::class)->ergebnisVermerken($vorschlag['id'], [
                        'belegdatum' => $beleg['belegdatum'], 'aussteller' => $beleg['aussteller'], 'betrag' => $beleg['betrag'],
                        'rechnungsnummer' => $beleg['rechnungsnummer'], 'iban' => $beleg['iban'], 'kategorie' => $beleg['kategorie_id'],
                    ], $belegId);
                }
                if ($beleg['umsatz_id'] !== null) {
                    app(Belegzuordnung::class)->zuordnen($belegId, $beleg['umsatz_id'], $beleg['kategorie_id']);
                }
            }

            if ($bezug !== null) {
                // Eine Mail hängt schon an ihrem Absender (Mailablage): derselbe Partner als „Betrifft“ ist dann kein Fehler
                if (! DB::table('dokument_bezug')->where(['dokument_id' => $dokumentId, 'partner_id' => $bezug['partner_id']])->exists()) {
                    $this->dokumente->partnerBezug($dokumentId, $bezug['partner_id'], $bezug['rolle']);
                }
                // „Betrifft“ an einer Mail ist zugleich der Partner der Mail (5.12.2026): kein zweites Zuordnen im
                // Maileingang, und „Antworten“ geht gleich. Eine schon anders bestätigte Zuordnung bleibt (Korrektur nur mit Grund).
                if ($bezug['rolle'] === Bezugsrolle::Betrifft) {
                    app(Eingangsmails::class)->ausEinordnen($dokumentId, $bezug['partner_id']);
                }
            }

            return $belegId;
        });
    }
}
