<?php

declare(strict_types=1);

namespace App\Partner;

use App\Datenschutz\Bankdatenloeschung;
use App\Mitglieder\Mitgliedsnummer;
use App\Models\Partner;
use App\Support\Iban;
use App\Zugang\Recht;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Schnellsuche nach Personen oben in der Seitenleiste (28.11.2026, Vorschlag A11, Fachkonzept 19.2).
 *
 * Gesucht wird wie in jedem Partner-Suchfeld (Partner::suche: Name auch frühere, Partnernummer, Ort, E-Mail),
 * dazu:
 *  - Mitgliedsnummer, so wie sie angezeigt wird („M-00042“) oder nur die Zahl;
 *  - IBAN: ganz (über den Suchwert, ohne zu entschlüsseln) oder die letzten 4 bis 10 Ziffern. Das Ende lässt sich
 *    nur nach dem Entschlüsseln vergleichen (E-08: IBAN verschlüsselt mit Zufalls-IV); bei rund 1.000 Konten dauert
 *    das wenige Millisekunden. Beides nur mit dem Recht „Bankdaten sehen“, sonst verriete ein Treffer die IBAN.
 *
 * Gesperrte Personen (Art. 18) und übernommene Dubletten bleiben weg wie überall (Partner::suche).
 */
final class Schnellsuche
{
    /** So viele Treffer zeigt die Liste unter dem Feld; wer mehr braucht, tippt weiter oder nimmt die Partnerliste */
    public const int TREFFER = 8;

    /** Kürzester Suchtext; ein Buchstabe fände fast jede Person (eine Nummer geht auch einstellig) */
    public const int MINDESTLAENGE = 2;

    public function __construct(private readonly Mitgliedsnummer $mitgliedsnummer) {}

    /**
     * @return list<array{id: int, name: string, nummer: int, mitgliedsnummer: ?string, ort: ?string, hinweis: ?string}>
     */
    public function finden(string $text): array
    {
        $text = trim($text);
        if (! self::genugText($text)) {
            return [];
        }
        $heute = now()->toDateString();

        // Personen, die über Mitgliedsnummer oder IBAN passen; Hinweis, warum (sonst sähe man es dem Treffer nicht an)
        $weitere = $this->perMitgliedsnummer($text) + (Gate::allows(Recht::BankdatenSehen->value) ? $this->perIban($text, $heute) : []);

        $partner = Partner::suche(Partner::zumStichtag($heute), $text, array_keys($weitere))
            // Wer genau die Nummer trägt, steht oben
            ->orderByRaw('(partner.partnernummer::text = ?) desc', [$text])
            ->orderBy('sortiername')
            ->limit(self::TREFFER)
            ->get();

        $nummern = $this->mitgliedsnummern(array_values($partner->map(fn (Partner $p): int => (int) $p->id)->all()));

        return array_values($partner->map(fn (Partner $p): array => [
            'id' => (int) $p->id,
            'name' => (string) ($p->anzeigename ?? 'Partner '.$p->partnernummer),
            'nummer' => (int) $p->partnernummer,
            'mitgliedsnummer' => isset($nummern[(int) $p->id]) ? $this->mitgliedsnummer->anzeigen($nummern[(int) $p->id], $heute) : null,
            'ort' => $p->ort !== null ? (string) $p->ort : null,
            // Nur ähnlich gefunden (Tippfehler, Suchsprache V14): so gekennzeichnet, damit niemand den Falschen nimmt
            'hinweis' => $weitere[(int) $p->id] ?? (Partner::nurAehnlich((int) $p->id, $text) ? 'ähnlich' : null),
        ])->all());
    }

    public static function genugText(string $text): bool
    {
        $text = trim($text);

        return mb_strlen($text) >= self::MINDESTLAENGE || ctype_digit($text);
    }

    /**
     * „M-00042“, „42“: führende Buchstaben, Striche und Nullen weg. Die Nummer bleibt einer Person, auch nach dem Austritt.
     *
     * @return array<int, null>
     */
    private function perMitgliedsnummer(string $text): array
    {
        if (preg_match('/^[\p{L}\s\-#]{0,4}0*(\d{1,12})$/u', $text, $teile) !== 1) {
            return [];
        }

        return array_fill_keys(DB::table('mitgliedschaft')->where('mitgliedsnummer', (int) $teile[1])->pluck('partner_id')->map(fn (mixed $id): int => (int) $id)->all(), null);
    }

    /**
     * Bankverbindungen, die heute gelten. Ganze IBAN über den Suchwert, sonst die letzten Ziffern.
     *
     * @return array<int, string>
     */
    private function perIban(string $text, string $heute): array
    {
        $kompakt = strtoupper((string) preg_replace('/\s+/', '', $text));
        $platzhalter = Iban::suchwert(Bankdatenloeschung::IBAN);
        $konten = DB::table('bankverbindung as b')->join('bankverbindung_zustand as z', 'z.bankverbindung_id', '=', 'b.id')
            ->whereRaw('z.gueltig @> ?::date', [$heute])
            ->where('z.iban_suchwert', '<>', $platzhalter);

        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $kompakt) === 1) {
            return array_fill_keys($konten->where('z.iban_suchwert', Iban::suchwert($kompakt))->pluck('b.partner_id')->map(fn (mixed $id): int => (int) $id)->all(), 'IBAN '.Iban::gekuerzt($kompakt));
        }
        if (preg_match('/^\d{4,10}$/', $kompakt) !== 1) {
            return [];
        }
        $treffer = [];
        foreach ($konten->get(['b.partner_id', 'z.iban_verschluesselt']) as $konto) {
            $iban = (string) Iban::entschluesseln((string) $konto->iban_verschluesselt);
            if (str_ends_with($iban, $kompakt)) {
                $treffer[(int) $konto->partner_id] = 'IBAN '.Iban::gekuerzt($iban);
            }
        }

        return $treffer;
    }

    /**
     * Mitgliedsnummer je Person: die der laufenden bzw. jüngsten Mitgliedschaft.
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private function mitgliedsnummern(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('mitgliedschaft')->whereIn('partner_id', $ids)->orderBy('mitgliedsnummer')
            ->pluck('mitgliedsnummer', 'partner_id')->map(fn (mixed $n): int => (int) $n)->all();
    }
}
