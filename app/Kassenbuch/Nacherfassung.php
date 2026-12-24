<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Kassenbuch\Tabellenformat\Pruefprotokoll;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Nacherfassung der Übergangszeit 2027 (Fachkonzept 10.8 Schritt 3, E-19): Die geprüfte
 * Excel-Tabelle wird gebucht.
 *
 * Eine Belegnummer der Tabelle wird eine Buchung; mehrere Zeilen mit derselben Nummer sind ihre
 * Zeilen (z. B. eine Ausgabe auf zwei Kategorien) oder die beiden Seiten eines Geldtransfers.
 * Je Geldkonto braucht die Buchung einen Kontoumsatz über die Summe ihrer Zeilen:
 *  - Gibt es einen offenen Umsatz an dem Tag mit genau diesem Betrag (eingelesen aus dem
 *    Kontoauszug oder schon von Hand erfasst), wird er zugeordnet.
 *  - Sonst wird er von Hand erfasst, wenn das Konto im Geschäftsjahr keine eingelesenen Umsätze
 *    hat (Barkasse, Konten ohne Auszugsdatei).
 *  - Sonst kommt der Beleg auf die Klärungsliste: Zum Bankkonto fehlt der passende Umsatz.
 *
 * Die Buchung merkt sich die Belegnummer aus der Tabelle (buchung.nacherfasst_belegnummer); die
 * Belege verknüpft die Kasse später von Hand. Schon nacherfasste Nummern werden übersprungen,
 * darum darf dieselbe Tabelle beliebig oft eingelesen werden. Nacherfasste Buchungen bleiben
 * „erfasst“: Festgeschrieben wird erst nach dem Kontoabgleich zum Inbetriebnahmetag (Schritt 4).
 *
 * Ein Beleg, den die Datenbank ablehnt (z. B. Barkasse im Minus), landet mit der Meldung auf der
 * Klärungsliste; die übrigen werden trotzdem gebucht. Im Änderungsprotokoll steht
 * „Nacherfassung“ mit der Datei als Bezug.
 */
final class Nacherfassung
{
    public function __construct(
        private readonly Buchungen $buchungen,
        private readonly Kontoumsaetze $umsaetze,
    ) {}

    public function buchen(Pruefprotokoll $protokoll, string $dateiname): Nacherfassungsergebnis
    {
        return DB::transaction(fn (): Nacherfassungsergebnis => Kontext::vorrang(
            Aenderungsart::Nacherfassung, Quelle::Import, 'Kassenbuch nacherfassen', $dateiname,
            fn (): Nacherfassungsergebnis => $this->alleBelege($protokoll),
        ));
    }

    /** Wie buchen(), aber alles wird danach zurückgenommen: genau das, was passieren würde. */
    public function probelauf(Pruefprotokoll $protokoll, string $dateiname): Nacherfassungsergebnis
    {
        DB::beginTransaction();
        try {
            return $this->buchen($protokoll, $dateiname);
        } finally {
            DB::rollBack();
        }
    }

    private function alleBelege(Pruefprotokoll $protokoll): Nacherfassungsergebnis
    {
        $jahr = DB::selectOne(
            'select id, lower(zeitraum)::text as beginn, upper(zeitraum)::text as ende from geschaeftsjahr where bezeichnung = ?',
            [$protokoll->geschaeftsjahr],
        ) ?? throw new \DomainException("Geschäftsjahr „{$protokoll->geschaeftsjahr}“ ist in Fundus nicht angelegt.");

        $gebucht = 0;
        $schonDa = [];
        $klaerung = [];
        $benutzt = [];

        foreach (self::belege($protokoll) as $beleg => $zeilen) {
            $nummern = array_column($zeilen, 'zeile');
            if (DB::table('buchung')->where('geschaeftsjahr_id', $jahr->id)->where('nacherfasst_belegnummer', $beleg)->exists()) {
                $schonDa[] = (string) $beleg;

                continue;
            }
            try {
                DB::transaction(function () use ($beleg, $zeilen, $jahr, &$benutzt): void {
                    $this->beleg((string) $beleg, $zeilen, $jahr, $benutzt);
                });
                $gebucht++;
            } catch (\DomainException|\InvalidArgumentException $e) {
                $klaerung[] = ['beleg' => (string) $beleg, 'zeilen' => $nummern, 'meldung' => $e->getMessage()];
            } catch (QueryException $e) {
                if (! in_array($e->getCode(), ['23514', '23P01', '23505'], true)) {
                    throw $e;
                }
                $meldung = (string) preg_replace('/^ERROR:\s*|\s*(DETAIL|CONTEXT):.*$/s', '', (string) ($e->errorInfo[2] ?? $e->getMessage()));
                $klaerung[] = ['beleg' => (string) $beleg, 'zeilen' => $nummern, 'meldung' => $meldung];
            }
        }

        // Umsätze aus Kontoauszügen, zu denen keine Zeile der Tabelle passte (10.8 Schritt 3)
        $offen = DB::table('kontoumsatz as u')
            ->where('u.herkunft', 'Import')
            ->whereRaw('u.buchungstag >= ?::date and u.buchungstag < ?::date', [$jahr->beginn, $jahr->ende])
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('buchung_kontoumsatz_gueltig as bk')->whereColumn('bk.kontoumsatz_id', 'u.id'))
            ->count();

        return new Nacherfassungsergebnis($gebucht, $schonDa, $klaerung, $offen);
    }

    /**
     * Zeilen je Belegnummer, Belege nach Datum (damit die Barkasse nie zwischendurch ins Minus
     * rutscht), sonst in der Reihenfolge der Tabelle.
     *
     * @return array<string, list<array{zeile: int, status: string, meldungen: list<string>, werte: array<string, string|null>, geldkonto_id: ?int, kategorie_id: ?int, aufteilung: array<string, string>}>>
     */
    private static function belege(Pruefprotokoll $protokoll): array
    {
        $belege = [];
        foreach ($protokoll->zeilen as $z) {
            $nummer = $z['werte']['belegnummer'] ?? null;
            if ($nummer !== null) {
                $belege[$nummer][] = $z;
            }
        }
        uasort($belege, fn (array $a, array $b): int => strcmp((string) min(array_map(fn (array $z): string => (string) $z['werte']['buchungsdatum'], $a)), (string) min(array_map(fn (array $z): string => (string) $z['werte']['buchungsdatum'], $b))));

        return $belege;
    }

    /**
     * @param  list<array{zeile: int, status: string, meldungen: list<string>, werte: array<string, string|null>, geldkonto_id: ?int, kategorie_id: ?int, aufteilung: array<string, string>}>  $zeilen
     * @param  array<int, true>  $benutzt  Umsätze, die in diesem Lauf schon zugeordnet sind
     */
    private function beleg(string $beleg, array $zeilen, \stdClass $jahr, array &$benutzt): void
    {
        $offen = array_filter($zeilen, fn (array $z): bool => $z['status'] !== 'bereit');
        if ($offen !== []) {
            throw new NacherfassungKlaeren('Zeile '.implode(', ', array_column($offen, 'zeile')).' ist noch nicht bereit (siehe Prüfprotokoll).');
        }
        $tage = array_values(array_unique(array_map(fn (array $z): string => (string) $z['werte']['buchungsdatum'], $zeilen)));
        if (count($tage) > 1) {
            throw new NacherfassungKlaeren('Die Zeilen des Belegs haben verschiedene Daten ('.implode(', ', $tage).'). Ein Beleg ist eine Buchung an einem Tag.');
        }
        $tag = $tage[0];

        // Je Geldkonto die Summe in Cent: so viel muss der Kontoumsatz betragen
        $jeKonto = [];
        foreach ($zeilen as $z) {
            $jeKonto[(int) $z['geldkonto_id']] = ($jeKonto[(int) $z['geldkonto_id']] ?? 0) + Betrag::cent((string) $z['werte']['betrag']);
        }
        $umsaetze = [];
        foreach ($jeKonto as $konto => $cent) {
            if ($cent !== 0) {
                $umsaetze[] = $this->umsatz($konto, $tag, Betrag::euro($cent), $zeilen[0]['werte'], $jahr, $benutzt);
            }
        }

        // Neutrale Anteile (Geldtransfer) werden keine Zeile (E-31, I17)
        $buchungszeilen = [];
        foreach ($zeilen as $z) {
            foreach ($z['aufteilung'] as $sphaere => $betrag) {
                if ($sphaere !== Sphaere::Neutral->value) {
                    $buchungszeilen[] = new Buchungszeile($betrag, (int) $z['kategorie_id'], Sphaere::from($sphaere),
                        text: count($zeilen) > 1 ? $z['werte']['verwendungszweck'] : null);
                }
            }
        }

        $texte = array_values(array_unique(array_filter(array_map(fn (array $z): ?string => $z['werte']['verwendungszweck'], $zeilen))));
        $this->buchungen->erfassen(
            $buchungszeilen === [] ? Buchungsart::Geldtransfer : Buchungsart::EinnahmeAusgabe,
            $tag, implode('; ', $texte), $umsaetze, $buchungszeilen, nacherfasstBelegnummer: $beleg,
        );
    }

    /**
     * @param  array<string, string|null>  $werte  erste Zeile des Belegs (Gegenseite, Zweck)
     * @param  array<int, true>  $benutzt
     */
    private function umsatz(int $konto, string $tag, string $betrag, array $werte, \stdClass $jahr, array &$benutzt): int
    {
        $passend = DB::table('kontoumsatz as u')
            ->where('u.geldkonto_id', $konto)->where('u.buchungstag', $tag)->where('u.betrag', $betrag)
            ->whereNotIn('u.id', array_keys($benutzt))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('buchung_kontoumsatz_gueltig as bk')->whereColumn('bk.kontoumsatz_id', 'u.id'))
            ->orderBy('u.id')->value('u.id');
        if ($passend !== null) {
            $benutzt[(int) $passend] = true;

            return (int) $passend;
        }

        $mitAuszug = DB::table('kontoumsatz')->where('geldkonto_id', $konto)->where('herkunft', 'Import')
            ->whereRaw('buchungstag >= ?::date and buchungstag < ?::date', [$jahr->beginn, $jahr->ende])->exists();
        if ($mitAuszug) {
            $name = DB::table('geldkonto_zustand')->where('geldkonto_id', $konto)->whereRaw('gueltig @> ?::date', [$tag])->value('bezeichnung');
            throw new NacherfassungKlaeren('Zu '.$name.' gibt es am '.Anzeige::datum($tag).' keinen offenen Kontoumsatz über '
                .number_format((float) $betrag, 2, ',', '.').' €. Kontoauszug eingelesen? Betrag und Datum wie auf dem Auszug?');
        }

        $id = $this->umsaetze->erfassen($konto, $tag, $betrag, [
            'gegenpartei_name' => $werte['gegenseite'] ?? null,
            'verwendungszweck' => $werte['verwendungszweck'] ?? null,
        ]);
        $benutzt[$id] = true;

        return $id;
    }
}
