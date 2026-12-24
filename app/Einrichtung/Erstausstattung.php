<?php

declare(strict_types=1);

namespace App\Einrichtung;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Mitglieder\Mitgliedsarten;
use App\Vereinsparameter\Parameteraenderungen;
use App\Vereinsparameter\ParameterUngueltig;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Die Erstausstattung im Einrichtungsassistenten (Fachkonzept 21.2 E5, E7, E8): erste Mitgliedsart mit Mindestbeitrag,
 * Gläubigerangaben, erstes Geldkonto mit Eröffnungssaldo und das erste Geschäftsjahr, in einem Zug.
 *
 * Der Dienst legt nur an, was noch fehlt, und nutzt die Dienste der jeweiligen Masken (Mitgliedsarten, Beitragssätze,
 * Geldkonten, Geschäftsjahre). Damit gelten dieselben Prüfungen wie dort, etwa die IBAN-Prüfziffer und die Prüfziffer
 * der Gläubiger-ID. Weitere Mitgliedsarten oder Konten pflegt man danach in den eigenen Masken.
 */
final class Erstausstattung
{
    public function __construct(
        private readonly Betriebsphase $phase,
        private readonly Mitgliedsarten $mitgliedsarten,
        private readonly Beitragsarten $beitragsarten,
        private readonly Beitragssaetze $saetze,
        private readonly Geldkonten $geldkonten,
        private readonly Geschaeftsjahre $jahre,
        private readonly Parameteraenderungen $aenderungen,
        private readonly Vereinsparameter $parameter,
    ) {}

    /** @return array{mitgliedsart: bool, beitragssatz: bool, geldkonto: bool, geschaeftsjahr: bool} Was es schon gibt */
    public function vorhanden(): array
    {
        return [
            'mitgliedsart' => DB::table('mitgliedsart')->exists(),
            'beitragssatz' => DB::table('beitragssatz')->exists(),
            'geldkonto' => DB::table('geldkonto')->exists(),
            'geschaeftsjahr' => DB::table('geschaeftsjahr')->exists(),
        ];
    }

    /**
     * @param  array<string, mixed>  $daten  mitgliedsart, stimmberechtigt, mindestbeitrag, vorschlagsbeitrag, glaeubiger_id, name_bei_bank,
     *                                       konto_bezeichnung, iban, bic, bank, saldo, saldo_nachweis (leere Angaben werden übersprungen)
     * @return list<string> was angelegt wurde, für die Rückmeldung
     */
    public function anlegen(int $userId, array $daten, string $ab, string $grundlage): array
    {
        $this->phase->mussInEinrichtungSein();
        $this->phase->mussEinrichten($userId);
        $grundlage = trim($grundlage);
        $vorhanden = $this->vorhanden();
        $angelegt = [];

        DB::transaction(function () use ($userId, $daten, $ab, $grundlage, $vorhanden, &$angelegt): void {
            $name = trim((string) ($daten['mitgliedsart'] ?? ''));
            if ($name !== '' && ! $vorhanden['mitgliedsart']) {
                $mindest = trim((string) ($daten['mindestbeitrag'] ?? ''));
                if ($mindest === '') {
                    throw new ParameterUngueltig('Zur Mitgliedsart gehört ein Mindestbeitrag je Jahr.');
                }
                $artId = $this->mitgliedsarten->anlegen($ab, $name, (bool) ($daten['stimmberechtigt'] ?? true), true);
                $beitragsartId = $this->beitragsarten->idZurBezeichnung('Mitgliedsbeitrag', $ab)
                    ?? $this->beitragsarten->anlegen($ab, 'Mitgliedsbeitrag', 'regelmaessig');
                $vorschlag = trim((string) ($daten['vorschlagsbeitrag'] ?? ''));
                $this->saetze->festlegen($userId, $beitragsartId, $artId, $ab, $mindest, $vorschlag === '' ? null : $vorschlag, $grundlage);
                $angelegt[] = "Mitgliedsart „{$name}“ mit Mindestbeitrag";
            }

            foreach (['glaeubiger_id' => 'lastschrift.glaeubiger_id', 'name_bei_bank' => 'lastschrift.name_bei_bank'] as $feld => $schluessel) {
                $wert = trim((string) ($daten[$feld] ?? ''));
                if ($wert !== '' && $wert !== (string) $this->parameter->wert($schluessel, $ab)) {
                    $this->aenderungen->aendern($userId, $schluessel, $ab, $wert, $grundlage);
                    $angelegt[] = $feld === 'glaeubiger_id' ? 'Gläubiger-ID' : 'Name bei der Bank';
                }
            }

            $konto = trim((string) ($daten['konto_bezeichnung'] ?? ''));
            if ($konto !== '' && ! $vorhanden['geldkonto']) {
                $kontoId = $this->geldkonten->anlegen(
                    Kontoart::Girokonto, $ab, $konto, $this->leerAlsNull($daten['iban'] ?? null), $this->leerAlsNull($daten['bic'] ?? null), $this->leerAlsNull($daten['bank'] ?? null),
                );
                $angelegt[] = "Geldkonto „{$konto}“";

                $jahrId = $this->ersteJahr($vorhanden['geschaeftsjahr'], $angelegt);
                $saldo = trim((string) ($daten['saldo'] ?? ''));
                if ($saldo !== '' && $jahrId !== null) {
                    $nachweis = trim((string) ($daten['saldo_nachweis'] ?? ''));
                    if ($nachweis === '') {
                        throw new ParameterUngueltig('Zum Eröffnungssaldo gehört ein Nachweis, z. B. „Kontoauszug zum 31.12.2026“.');
                    }
                    $this->jahre->eroeffnungssaldo($jahrId, $kontoId, $saldo, $nachweis);
                    $angelegt[] = 'Eröffnungssaldo';
                }
            }
        });

        return $angelegt;
    }

    /**
     * Beginn der vorhandenen Mitgliedsarten, Beitragsarten und Beitragssätze nach vorn verlegen (Fachkonzept 21.2 E5).
     *
     * Beim ersten Anlegen gilt alles ab dem „Gilt ab“ des Dialogs. Der Altdatenimport braucht aber eine Mitgliedsart, die
     * schon zu den Eintrittsdaten gilt („Diese Mitgliedsart gilt am 06.09.2020 nicht“). Der Dienst verschiebt nur den
     * Beginn; Werte und Grundlage bleiben, es entsteht also kein zweiter Zustand (Zeitreihe::fortschreiben). Das
     * Änderungsprotokoll hält vorher und nachher fest. Es geht nur in der Einrichtung (E-38).
     *
     * @return list<string> was vorverlegt wurde, für die Rückmeldung
     */
    public function vorverlegen(int $userId, string $ab, string $grundlage): array
    {
        $this->phase->mussInEinrichtungSein();
        $this->phase->mussEinrichten($userId);
        $grundlage = trim($grundlage);
        if ($grundlage === '') {
            throw new ParameterUngueltig('Bitte eine Grundlage für das Vorverlegen angeben, z. B. „Mitgliederliste ab 2008“.');
        }
        $kommentar = "Beginn vorverlegt: {$grundlage}";
        $verschoben = [];

        DB::transaction(function () use ($userId, $ab, $kommentar, &$verschoben): void {
            foreach ([['mitgliedsart', $this->mitgliedsarten, 'Mitgliedsart'], ['beitragsart', $this->beitragsarten, 'Beitragsart']] as [$anker, $dienst, $name]) {
                $zeilen = DB::select(
                    "select {$anker}_id as id, min(lower(gueltig))::text as beginn from {$anker}_zustand group by {$anker}_id having min(lower(gueltig)) > ?::date",
                    [$ab],
                );
                foreach ($zeilen as $zeile) {
                    $dienst->fortschreiben((int) $zeile->id, $ab, [], null, $kommentar);
                    $verschoben[] = "{$name} {$zeile->id}";
                }
            }

            $saetze = DB::select(
                'select beitragsart_id, mitgliedsart_id, min(lower(gueltig))::text as beginn from beitragssatz group by beitragsart_id, mitgliedsart_id having min(lower(gueltig)) > ?::date',
                [$ab],
            );
            foreach ($saetze as $zeile) {
                $satz = $this->saetze->am((int) $zeile->beitragsart_id, (int) $zeile->mitgliedsart_id, $zeile->beginn);
                if ($satz !== null) {
                    // Gleiche Werte und gleiche Grundlage: Der Satz beginnt dadurch nur früher
                    $this->saetze->festlegen($userId, (int) $zeile->beitragsart_id, (int) $zeile->mitgliedsart_id, $ab, (string) $satz->mindestbetrag, $satz->vorschlagsbetrag === null ? null : (string) $satz->vorschlagsbetrag, (string) $satz->grundlage, $satz->kommentar);
                    $verschoben[] = 'Beitragssatz';
                }
            }
        });

        return $verschoben;
    }

    /**
     * Das erste Geschäftsjahr aus dem Startjahr des Kassenbuchs (Pflichtparameter), falls es noch fehlt.
     *
     * @param  list<string>  $angelegt
     */
    private function ersteJahr(bool $vorhanden, array &$angelegt): ?int
    {
        if ($vorhanden) {
            return null;
        }
        $start = $this->parameter->wert('kassenbuch.startjahr', now()->toDateString());
        if (! is_int($start)) {
            throw new ParameterUngueltig('Für das erste Geschäftsjahr fehlt das Startjahr des Kassenbuchs (Reiter „Kassenbuch“).');
        }
        $angelegt[] = "Geschäftsjahr {$start}";

        return $this->jahre->anlegen($start);
    }

    private function leerAlsNull(mixed $wert): ?string
    {
        $text = trim((string) $wert);

        return $text === '' ? null : $text;
    }
}
