<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Kontoumsätze: was auf einem Geldkonto passiert ist, aus Sicht der Bank (Fachkonzept 10.3).
 *
 * Hier geht es um von Hand erfasste Umsätze (Barkasse, Konten ohne Auszugsdatei). Eingelesene
 * Umsätze legt der Kontoauszug-Import an (camt.053, App\Kassenbuch\Kontoauszug\*); sie ändern sich nie.
 *
 * Ein von Hand erfasster Umsatz darf geändert oder gelöscht werden, solange er in keiner
 * Buchung steckt (E-30). Weil das eine Korrektur ist, braucht sie eine Begründung (G10); den
 * alten Stand hält das Änderungsprotokoll fest. Die Regeln selbst prüft die Datenbank
 * (Trigger kontoumsatz_pruefen, barkasse_nie_negativ).
 */
final class Kontoumsaetze
{
    /** Angaben, die außer Konto, Tag und Betrag zu einem Umsatz gehören können. */
    private const ANGABEN = ['wertstellung', 'gegenpartei_name', 'gegenpartei_iban', 'verwendungszweck', 'bankreferenz'];

    /**
     * Umsatz von Hand erfassen, z. B. eine Bareinnahme beim Schulfest.
     *
     * @param  string  $betrag  mit Vorzeichen: "640.00" Zugang, "-12.50" Abgang
     * @param  array<string, string|null>  $angaben  wertstellung, gegenpartei_name, gegenpartei_iban, verwendungszweck, bankreferenz
     * @return int die ID des Umsatzes
     */
    public function erfassen(int $geldkontoId, string $buchungstag, string $betrag, array $angaben = []): int
    {
        $werte = [
            'geldkonto_id' => $geldkontoId,
            'buchungstag' => $buchungstag,
            'betrag' => Betrag::pruefen($betrag),
            'herkunft' => 'manuell',
            ...$this->angaben($angaben),
        ];

        return DB::transaction(function () use ($werte): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Kontoumsatz erfassen');

            $id = (int) DB::table('kontoumsatz')->insertGetId($werte);
            Kassenbuchregeln::jetztPruefen();

            return $id;
        });
    }

    /**
     * Einen von Hand erfassten, noch nicht gebuchten Umsatz berichtigen (E-30).
     *
     * @param  array<string, string|int|null>  $aenderungen  geldkonto_id, buchungstag, betrag und die Angaben
     */
    public function berichtigen(int $id, array $aenderungen, string $begruendung): void
    {
        $erlaubt = ['geldkonto_id', 'buchungstag', 'betrag', ...self::ANGABEN];
        $unbekannt = array_diff(array_keys($aenderungen), $erlaubt);
        if ($unbekannt !== []) {
            throw new \InvalidArgumentException('Nicht änderbar: '.implode(', ', $unbekannt));
        }
        if (array_key_exists('betrag', $aenderungen)) {
            $aenderungen['betrag'] = Betrag::pruefen((string) $aenderungen['betrag']);
        }
        $angaben = $this->angaben(array_intersect_key($aenderungen, array_flip(self::ANGABEN)));
        unset($aenderungen['gegenpartei_iban']);
        $aenderungen = [...$aenderungen, ...$angaben];

        DB::transaction(function () use ($id, $aenderungen, $begruendung): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Kontoumsatz berichtigen', kommentar: $begruendung);
            $this->vorhanden($id);
            DB::table('kontoumsatz')->where('id', $id)->update($aenderungen);
            Kassenbuchregeln::jetztPruefen();
        });
    }

    /** Einen von Hand erfassten, noch nicht gebuchten Umsatz löschen, z. B. doppelt erfasst (E-30). */
    public function loeschen(int $id, string $begruendung): void
    {
        DB::transaction(function () use ($id, $begruendung): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Kontoumsatz löschen', kommentar: $begruendung);
            $this->vorhanden($id);
            DB::table('kontoumsatz')->where('id', $id)->delete();
            Kassenbuchregeln::jetztPruefen();
        });
    }

    /**
     * Klärungsliste (I16, 10.7): Umsätze, die in keiner gültigen (nicht stornierten) Buchung
     * stecken, ältester zuerst. Nach einem Storno steht der Umsatz wieder hier.
     *
     * @return list<\stdClass>
     */
    public function klaerungsliste(?int $geldkontoId = null): array
    {
        return array_values(DB::table('kontoumsatz as u')
            ->whereNotExists(fn ($query) => $query->from('buchung_kontoumsatz_gueltig')->whereColumn('kontoumsatz_id', 'u.id'))
            ->when($geldkontoId !== null, fn ($query) => $query->where('u.geldkonto_id', $geldkontoId))
            ->orderBy('u.buchungstag')->orderBy('u.id')
            ->get()->all());
    }

    /**
     * Bestand eines Geldkontos am Ende eines Tages: Eröffnungssaldo des ersten Geschäftsjahres
     * plus alle Umsätze bis einschließlich Stichtag. Abgeleitet, nie gespeichert (5.3).
     */
    public function bestand(int $geldkontoId, string $stichtag): string
    {
        $zeile = DB::selectOne(<<<'SQL'
            select coalesce((select e.betrag from eroeffnungssaldo e join geschaeftsjahr j on j.id = e.geschaeftsjahr_id
                              where e.geldkonto_id = ? order by lower(j.zeitraum) limit 1), 0)
                 + coalesce((select sum(betrag) from kontoumsatz where geldkonto_id = ? and buchungstag <= ?::date), 0) as bestand
        SQL, [$geldkontoId, $geldkontoId, $stichtag]);

        return Betrag::pruefen((string) $zeile->bestand);
    }

    /**
     * Leere Texte werden zu null, IBAN ohne Leerzeichen und groß, verschlüsselt mit Suchwert (E-08).
     *
     * @param  array<string, string|int|null>  $angaben
     * @return array<string, string|null>
     */
    private function angaben(array $angaben): array
    {
        $unbekannt = array_diff(array_keys($angaben), self::ANGABEN);
        if ($unbekannt !== []) {
            throw new \InvalidArgumentException('Unbekannte Angabe: '.implode(', ', $unbekannt));
        }
        $werte = [];
        foreach ($angaben as $spalte => $wert) {
            $wert = $wert === null ? null : trim((string) $wert);
            if ($spalte === 'gegenpartei_iban') {
                $iban = $wert === null || $wert === '' ? null : Geldkonten::ibanOhneLeerzeichen($wert);
                // Format wie bisher der CHECK auf dem Klartext; die Prüfziffer prüft hier niemand, die Angabe stammt vom Auszug
                if ($iban !== null && preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $iban) !== 1) {
                    throw new \DomainException("Die IBAN der Gegenpartei „{$iban}“ hat nicht das Format einer IBAN.");
                }
                $werte['gegenpartei_iban_verschluesselt'] = $iban === null ? null : Iban::verschluesseln($iban);
                $werte['gegenpartei_iban_suchwert'] = $iban === null ? null : Iban::suchwert($iban);

                continue;
            }
            $werte[$spalte] = $wert === '' ? null : $wert;
        }

        return $werte;
    }

    private function vorhanden(int $id): void
    {
        if (! DB::table('kontoumsatz')->where('id', $id)->exists()) {
            throw new \DomainException("Kontoumsatz {$id} gibt es nicht.");
        }
    }
}
