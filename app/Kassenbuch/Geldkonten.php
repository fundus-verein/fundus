<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Support\Gueltigkeit\AnkerMitZustand;
use App\Support\Gueltigkeit\Folgezustaende;
use Illuminate\Support\Facades\DB;

/**
 * Geldkonten des Vereins (Fachkonzept 10.9): beliebig viele, z. B. Girokonto, Kündigungsgeld,
 * Barkasse. Bestände werden nie gespeichert, sondern aus Eröffnungssaldo und Buchungen abgeleitet.
 */
final class Geldkonten extends AnkerMitZustand
{
    protected function anker(): string
    {
        return 'geldkonto';
    }

    protected function zustandsspalten(): array
    {
        return ['bezeichnung', 'iban', 'bic', 'bank', 'kuendigungsfrist_tage', 'auszugsformat'];
    }

    protected function bezeichnung(): string
    {
        return 'Geldkonto';
    }

    /** @return int die ID des neuen Kontos */
    public function anlegen(
        Kontoart $kontoart,
        string $ab,
        string $bezeichnung,
        ?string $iban = null,
        ?string $bic = null,
        ?string $bank = null,
        ?int $kuendigungsfristTage = null,
        ?string $auszugsformat = null,
    ): int {
        $iban = $iban === null ? null : self::ibanOhneLeerzeichen($iban);
        $this->ibanPruefen($iban, null, $ab);

        return $this->neu(['kontoart' => $kontoart->value], $ab, [
            'bezeichnung' => $bezeichnung,
            'iban' => $iban,
            'bic' => $bic,
            'bank' => $bank,
            'kuendigungsfrist_tage' => $kuendigungsfristTage,
            'auszugsformat' => $auszugsformat,
        ]);
    }

    public function fortschreiben(int $id, string $ab, array $aenderungen, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        if (isset($aenderungen['iban'])) {
            $aenderungen['iban'] = self::ibanOhneLeerzeichen((string) $aenderungen['iban']);
            $this->ibanPruefen($aenderungen['iban'], $id, $ab);
        }
        parent::fortschreiben($id, $ab, $aenderungen, $folge, $kommentar);
    }

    /**
     * Neue Bankverbindung des Vereins ab einem Datum, ohne Folgefrage: Die Umsetzung durch die zweite Person
     * (Zweitfreigabe) hat kein Formular dafür (8.12.2026). Spätere Zustände mit der bisherigen IBAN
     * bekommen die neue mit (z. B. eine schon eingetragene Umbenennung); ein späterer Wechsel zu einer
     * dritten IBAN bleibt stehen.
     *
     * @param  array{iban: ?string, bic: ?string, bank: ?string}  $bankverbindung
     */
    public function bankverbindungAendern(int $id, string $ab, array $bankverbindung, ?string $kommentar = null): void
    {
        $bisher = $this->zeitreihe($id)->amOderDanach($ab)?->iban;
        $this->fortschreibenUndNachziehen($id, $ab, $bankverbindung, fn (\stdClass $spaeter): bool => $spaeter->iban === $bisher, $kommentar);
    }

    /**
     * Lesbare Ablehnung vor den Regeln der Datenbank (Format-CHECK, geldkonto_iban_eindeutig):
     * Ein Kontoauszug findet sein Konto über die IBAN, darum gehört sie nur zu einem.
     */
    public function ibanPruefen(?string $iban, ?int $id, string $ab): void
    {
        if ($iban === null) {
            return;
        }
        if (! self::ibanGueltig($iban)) {
            throw new \DomainException("Die IBAN {$iban} stimmt nicht: Prüfziffer oder Länge passen nicht.");
        }
        $anderes = DB::table('geldkonto_zustand')->where('iban', $iban)
            ->when($id !== null, fn ($query) => $query->where('geldkonto_id', '<>', $id))
            ->whereRaw('(upper_inf(gueltig) or upper(gueltig) > ?::date)', [$ab])
            ->value('bezeichnung');
        if ($anderes !== null) {
            throw new \DomainException("Die IBAN {$iban} gehört schon zum Geldkonto „{$anderes}“.");
        }
    }

    /** "DE12 3456 …" → "DE123456…", so wie die Datenbank sie verlangt. */
    public static function ibanOhneLeerzeichen(string $iban): string
    {
        // Auch geschützte und schmale Leerzeichen: Sie kommen beim Kopieren aus PDF oder Webseite mit (Fuzzing 30.11.2026, F12)
        return strtoupper((string) preg_replace('/[\s\x{00A0}\x{2007}\x{202F}]+/u', '', $iban));
    }

    /**
     * Länge der IBAN je Land im SEPA-Raum (ISO-13616-Register). Mit passender Prüfziffer, aber falscher Länge lehnt die
     * Bank die Lastschrift sonst erst Tage später ab (Fuzzing 30.11.2026, F12). Andere Länder prüft nur das allgemeine Format.
     */
    private const array IBAN_LAENGE = [
        'AD' => 24, 'AL' => 28, 'AT' => 20, 'BE' => 16, 'BG' => 22, 'CH' => 21, 'CY' => 28, 'CZ' => 24, 'DE' => 22,
        'DK' => 18, 'EE' => 20, 'ES' => 24, 'FI' => 18, 'FO' => 18, 'FR' => 27, 'GB' => 22, 'GI' => 23, 'GL' => 18,
        'GR' => 27, 'HR' => 21, 'HU' => 28, 'IE' => 22, 'IS' => 26, 'IT' => 27, 'LI' => 21, 'LT' => 20, 'LU' => 20,
        'LV' => 21, 'MC' => 27, 'MD' => 24, 'ME' => 22, 'MK' => 19, 'MT' => 31, 'NL' => 18, 'NO' => 15, 'PL' => 28,
        'PT' => 25, 'RO' => 24, 'RS' => 22, 'SE' => 24, 'SI' => 19, 'SK' => 24, 'SM' => 27, 'VA' => 22,
    ];

    /**
     * Prüfziffer nach ISO 13616 (Modulo 97). Das Format prüft auch die Datenbank; die Prüfziffer
     * fängt Tippfehler ab, bevor ein Kontoauszug an der falschen IBAN scheitert.
     */
    public static function ibanGueltig(string $iban): bool
    {
        $iban = self::ibanOhneLeerzeichen($iban);
        if (preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $iban) !== 1) {
            return false;
        }
        if (strlen($iban) !== (self::IBAN_LAENGE[substr($iban, 0, 2)] ?? strlen($iban))) {
            return false;
        }
        $ziffern = '';
        foreach (str_split(substr($iban, 4).substr($iban, 0, 4)) as $zeichen) {
            $ziffern .= ctype_digit($zeichen) ? $zeichen : (string) (ord($zeichen) - 55);
        }
        $rest = 0;
        foreach (str_split($ziffern, 7) as $teil) {
            $rest = (int) ($rest.$teil) % 97;
        }

        return $rest === 1;
    }
}
