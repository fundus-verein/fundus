<?php

declare(strict_types=1);

namespace App\Lastschrift;

use App\Kassenbuch\Geldkonten;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\AnkerMitZustand;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Iban;
use Illuminate\Support\Facades\DB;

/**
 * Bankverbindungen von Partnern (Fachkonzept 5.4.4, 8.2), von denen per Lastschrift eingezogen
 * wird. Die Konten des Vereins sind Geldkonten (App\Kassenbuch\Geldkonten).
 *
 * Regeln:
 *   - IBAN mit Prüfziffer (8.2), gespeichert ohne Leerzeichen und in Großbuchstaben.
 *   - Die Bankverbindung gehört dem Mitglied. Zahlt jemand anderes (Eltern, Großeltern), steht er als
 *     Textfeld „Kontoinhaber, falls abweichend“ am Zustand, so wie die Bank ihn führt
 *     (Empfängerüberprüfung, 8.1); leer heißt, das Mitglied ist selbst Kontoinhaber. Einen eigenen
 *     Partner „nur Zahler“ gibt es nicht mehr (18.11.2026).
 *   - Ein Kontowechsel ist eine Fortschreibung; das Mandat behält seine Referenz.
 *   - Dasselbe Mitglied hat dieselbe IBAN nicht zweimal zur selben Zeit.
 *   - Die IBAN steht verschlüsselt in der Datenbank, verglichen wird über den Suchwert (E-08,
 *     App\Support\Iban). Gelesene Zustände bekommen die entschlüsselte IBAN als Feld `iban`.
 */
final class Bankverbindungen extends AnkerMitZustand
{
    protected function anker(): string
    {
        return 'bankverbindung';
    }

    protected function zustandsspalten(): array
    {
        return ['kontoinhaber', 'iban_verschluesselt', 'iban_suchwert', 'bic'];
    }

    protected function bezeichnung(): string
    {
        return 'Bankverbindung';
    }

    /** @return int die ID der neuen Bankverbindung */
    public function anlegen(int $partnerId, string $ab, ?string $kontoinhaber, string $iban, ?string $bic = null, ?string $kommentar = null): int
    {
        $zustand = $this->geprueft(['kontoinhaber' => $kontoinhaber, 'iban' => $iban, 'bic' => $bic]);
        $this->nichtDoppelt($partnerId, null, $zustand['iban'], $ab);

        return $this->neu(['partner_id' => $partnerId], $ab, self::spalten($zustand), $kommentar);
    }

    /**
     * Ab einem Tag ändern, z. B. neues Konto desselben Inhabers. Nicht genannte Angaben bleiben.
     *
     * @param  array{kontoinhaber?: string|null, iban?: string, bic?: string|null}  $aenderungen
     */
    public function aendern(int $id, string $ab, array $aenderungen, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        // Auch rückwirkend vor dem bisherigen Beginn (dann mit den Werten des ersten Zustands)
        $bisher = $this->amOderDanach($id, $ab) ?? throw new \DomainException('Die Bankverbindung gilt ab '.Anzeige::datum($ab).' nicht mehr; ändern geht nur, solange sie gilt.');
        $zustand = $this->geprueft([
            'kontoinhaber' => array_key_exists('kontoinhaber', $aenderungen) ? $aenderungen['kontoinhaber'] : $bisher->kontoinhaber,
            'iban' => $aenderungen['iban'] ?? $bisher->iban,
            'bic' => array_key_exists('bic', $aenderungen) ? $aenderungen['bic'] : $bisher->bic,
        ]);
        $this->nichtDoppelt((int) $bisher->partner_id, $id, $zustand['iban'], $ab);

        DB::transaction(function () use ($id, $ab, $zustand, $bisher, $folge, $kommentar): void {
            parent::fortschreiben($id, $ab, self::spalten($zustand, $bisher), $folge, $kommentar);
            Mandatsregeln::jetztPruefen(bankverbindungId: $id);
        });
    }

    /** Ab einem Tag nicht mehr gültig. Nutzt ein aktives Mandat sie noch, lehnt die Datenbank ab (I5). */
    public function beenden(int $id, string $ab, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($id, $ab, $kommentar): void {
            parent::beenden($id, $ab, $kommentar);
            Mandatsregeln::jetztPruefen(bankverbindungId: $id);
        });
    }

    /**
     * Alle Bankverbindungen eines Partners mit Verlauf, die zuletzt angelegte zuerst.
     *
     * @return list<array{id: int, verlauf: list<\stdClass>}>
     */
    public function fuerPartner(int $partnerId): array
    {
        $liste = [];
        foreach (DB::table('bankverbindung')->where('partner_id', $partnerId)->orderByDesc('id')->pluck('id') as $id) {
            $liste[] = ['id' => (int) $id, 'verlauf' => $this->verlauf((int) $id)];
        }

        return $liste;
    }

    public function am(int $id, string $stichtag): ?\stdClass
    {
        return self::mitKlartext(parent::am($id, $stichtag));
    }

    public function verlauf(int $id): array
    {
        return array_map(fn (\stdClass $zeile): \stdClass => self::mitKlartext($zeile) ?? $zeile, parent::verlauf($id));
    }

    /** Ergänzt eine gelesene Zeile um die entschlüsselte IBAN (`iban`). */
    public static function mitKlartext(?\stdClass $zeile): ?\stdClass
    {
        if ($zeile !== null && property_exists($zeile, 'iban_verschluesselt')) {
            $zeile->iban = Iban::entschluesseln($zeile->iban_verschluesselt);
        }

        return $zeile;
    }

    /**
     * Geprüfte Angaben → Spalten. Bleibt die IBAN gleich, bleibt auch der Chiffretext gleich: Sonst sähe
     * jede Änderung des Inhabers im Protokoll wie ein Kontowechsel aus, und gleiche Zustände ließen
     * sich nicht zusammenlegen (Zeitreihe::fortschreiben).
     *
     * @param  array{kontoinhaber: string|null, iban: string, bic: string|null}  $zustand
     * @return array{kontoinhaber: string|null, iban_verschluesselt: string, iban_suchwert: string, bic: string|null}
     */
    private static function spalten(array $zustand, ?\stdClass $bisher = null): array
    {
        $suchwert = Iban::suchwert($zustand['iban']);

        return [
            'kontoinhaber' => $zustand['kontoinhaber'],
            'iban_verschluesselt' => $bisher !== null && $bisher->iban_suchwert === $suchwert ? (string) $bisher->iban_verschluesselt : Iban::verschluesseln($zustand['iban']),
            'iban_suchwert' => $suchwert,
            'bic' => $zustand['bic'],
        ];
    }

    /** "DE12500105170648489890" → "DE12 5001 0517 0648 4898 90" */
    public static function ibanAnzeigen(string $iban): string
    {
        return trim(chunk_split($iban, 4, ' '));
    }

    /**
     * @param  array{kontoinhaber: mixed, iban: mixed, bic: mixed}  $zustand
     * @return array{kontoinhaber: string|null, iban: string, bic: string|null}
     */
    private function geprueft(array $zustand): array
    {
        $inhaber = trim((string) $zustand['kontoinhaber']);
        if (mb_strlen($inhaber) > 70) {
            throw new \DomainException('Der Kontoinhaber hat höchstens 70 Zeichen (SEPA-Format).');
        }
        $iban = Geldkonten::ibanOhneLeerzeichen((string) $zustand['iban']);
        if (! Geldkonten::ibanGueltig($iban)) {
            throw new \DomainException("Die IBAN {$iban} stimmt nicht: Prüfziffer oder Länge passen nicht.");
        }
        $bic = $zustand['bic'] === null ? '' : strtoupper((string) preg_replace('/\s+/', '', (string) $zustand['bic']));
        if ($bic !== '' && preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $bic) !== 1) {
            throw new \DomainException("Die BIC {$bic} hat nicht das richtige Format (8 oder 11 Zeichen).");
        }

        return ['kontoinhaber' => $inhaber === '' ? null : $inhaber, 'iban' => $iban, 'bic' => $bic === '' ? null : $bic];
    }

    private function nichtDoppelt(int $partnerId, ?int $ohne, string $iban, string $ab): void
    {
        $doppelt = DB::table('bankverbindung_zustand as z')
            ->join('bankverbindung as b', 'b.id', '=', 'z.bankverbindung_id')
            ->where('b.partner_id', $partnerId)->where('z.iban_suchwert', Iban::suchwert($iban))
            ->when($ohne !== null, fn ($query) => $query->where('b.id', '<>', $ohne))
            ->whereRaw('(upper_inf(z.gueltig) or upper(z.gueltig) > ?::date)', [$ab])
            ->exists();
        if ($doppelt) {
            throw new \DomainException('Diese IBAN ist bei diesem Partner schon erfasst. Bitte dort ab einem Datum ändern.');
        }
    }
}
