<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Rechnungen\Girocodeerzeugung;
use App\Support\Anzeige;
use App\Support\Iban;
use App\Zugang\Recht;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Eine erkannte Rechnung per GiroCode bezahlen (Fachkonzept 10.6.2, 2.12.2026): Die Banking-App liest Empfänger,
 * IBAN, Betrag und Verwendungszweck aus dem Code, niemand tippt eine IBAN ab.
 *
 * Fundus überweist nicht selbst; die Bank fragt ihre TAN. Eine Vier-Augen-Freigabe gibt es dafür nicht
 * (Entscheidung 2.12.2026): Wer „Kassenbuch buchen“ darf, sieht den Code sofort.
 *
 * Sperren (kein Code): Beleg storniert, ersetzt oder schon mit einer Buchung verknüpft; IBAN, Aussteller oder Betrag
 * fehlen. Die IBAN-Prüfziffer prüft schon das Speichern (Belege::ibanWerte); sie wird hier trotzdem noch einmal
 * geprüft, weil ein falscher Code Geld an einen Fremden schickt.
 *
 * Warnen (Code bleibt): geänderte IBAN beim selben Aussteller und doppelte Rechnung (Belegabgleich::warnungen), die
 * erste Zahlung an eine IBAN und eine schon gekennzeichnete Zahlung.
 */
final readonly class Rechnungszahlung
{
    /** Längen laut EPC069-12 */
    private const int NAME_MAX = 70;

    private const int ZWECK_MAX = 140;

    public function __construct(private Belegabgleich $abgleich) {}

    /**
     * @return array{belegnummer: string, sperre: ?string, warnungen: list<string>, empfaenger: string, iban: string, betrag: string, zweck: string, inhalt: ?string, bezahlt_am: ?string, bezahlt_von: ?string}
     */
    public function fuerBeleg(int $belegId): array
    {
        if (! Gate::allows(Recht::KassenbuchBuchen->value)) {
            throw new \DomainException('Rechnungen bezahlt die Kasse (Recht „Kassenbuch buchen“).');
        }
        $beleg = DB::table('beleg')->where('id', $belegId)->first();
        if ($beleg === null) {
            throw new \DomainException("Beleg {$belegId} gibt es nicht.");
        }
        $iban = Iban::entschluesseln($beleg->iban_verschluesselt);
        $empfaenger = mb_substr(trim((string) $beleg->aussteller), 0, self::NAME_MAX);
        $cent = $beleg->betrag === null ? 0 : abs(Betrag::cent((string) $beleg->betrag));
        $zweck = self::zweck($beleg->zahlungsreferenz, $beleg->rechnungsnummer, (string) $beleg->belegnummer);

        $sperre = match (true) {
            $beleg->storniert_am !== null => 'Der Beleg ist storniert.',
            $beleg->ersetzt_durch !== null => 'Der Beleg ist durch einen neuen ersetzt.',
            DB::table('belegverknuepfung')->where('beleg_id', $belegId)->exists() => 'Der Beleg ist schon mit einer Buchung verknüpft, die Rechnung ist also bezahlt.',
            $iban === null => 'Am Beleg fehlt die IBAN des Empfängers. Bitte zuerst berichtigen.',
            ! Geldkonten::ibanGueltig($iban) => 'Die IBAN am Beleg hat eine falsche Prüfziffer.',
            $empfaenger === '' => 'Am Beleg fehlt der Aussteller (Empfänger der Überweisung).',
            $cent === 0 => 'Am Beleg fehlt der Betrag.',
            default => null,
        };

        $warnungen = [];
        if ($beleg->bezahlt_am !== null) {
            $warnungen[] = 'Schon als bezahlt gekennzeichnet am '.Anzeige::datum((string) $beleg->bezahlt_am).'. Bitte nicht doppelt überweisen.';
        }
        if ($sperre === null) {
            $warnungen = [...$warnungen, ...$this->abgleich->warnungen([
                'iban' => $iban, 'aussteller' => $beleg->aussteller, 'betrag' => $beleg->betrag,
                'belegdatum' => $beleg->belegdatum, 'rechnungsnummer' => $beleg->rechnungsnummer,
            ], $belegId)];
            if ($this->ersteZahlung((string) $beleg->iban_suchwert, $belegId)) {
                $warnungen[] = 'Erste Zahlung an diese IBAN: Fundus kennt sie noch von keinem Beleg und keinem Kontoumsatz. Im Zweifel beim Aussteller nachfragen (nicht über die Angaben auf dieser Rechnung).';
            }
        }

        return [
            'belegnummer' => (string) $beleg->belegnummer,
            'sperre' => $sperre,
            'warnungen' => $warnungen,
            'empfaenger' => $empfaenger,
            'iban' => (string) $iban,
            'betrag' => Betrag::euro($cent),
            'zweck' => $zweck,
            'inhalt' => $sperre === null ? Girocodeerzeugung::inhalt($empfaenger, (string) $iban, Betrag::euro($cent), $zweck) : null,
            'bezahlt_am' => $beleg->bezahlt_am,
            'bezahlt_von' => $beleg->bezahlt_von === null ? null : (string) DB::table('users')->where('id', $beleg->bezahlt_von)->value('name'),
        ];
    }

    /** Verwendungszweck: Zahlungsreferenz der Rechnung, sonst „Rechnung <Nr.>“, sonst die Belegnummer */
    public static function zweck(?string $zahlungsreferenz, ?string $rechnungsnummer, string $belegnummer): string
    {
        $teile = array_values(array_filter([
            trim((string) $zahlungsreferenz),
            trim((string) $rechnungsnummer) === '' || str_contains((string) $zahlungsreferenz, trim((string) $rechnungsnummer)) ? '' : 'Rechnung '.trim((string) $rechnungsnummer),
        ], fn (string $t): bool => $t !== ''));

        return mb_substr($teile === [] ? 'Beleg '.$belegnummer : implode(', ', $teile), 0, self::ZWECK_MAX);
    }

    /** Ging noch nie Geld an diese IBAN, und steht sie an keinem anderen Beleg? */
    private function ersteZahlung(string $suchwert, int $belegId): bool
    {
        return ! DB::table('kontoumsatz')->where('gegenpartei_iban_suchwert', $suchwert)->exists()
            && ! DB::table('beleg')->where('iban_suchwert', $suchwert)->where('id', '<>', $belegId)->whereNull('storniert_am')->exists();
    }
}
