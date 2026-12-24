<?php

declare(strict_types=1);

namespace App\Kassenbuch\Tabellenformat;

use App\Kassenbuch\Aufteilungsschluessel;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Sphaere;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Gespeicherte Zuordnungen alt → neu für das Einlesen (Fachkonzept 18.3).
 *
 * Art "geldkonto", "kategorie", "aufteilungsschluessel": Ziel ist die Bezeichnung, die der
 * Eintrag am Stichtag trägt (so tippt man es auch). Gespeichert wird die Anker-ID, damit eine
 * spätere Umbenennung die Zuordnung nicht zerstört. Art "sphaere": Ziel ist die Sphäre.
 */
final class Zuordnungen
{
    public const array ARTEN = ['geldkonto', 'kategorie', 'sphaere', 'aufteilungsschluessel'];

    public function __construct(
        private readonly Geldkonten $geldkonten,
        private readonly Buchungskategorien $kategorien,
        private readonly Aufteilungsschluessel $schluessel,
    ) {}

    /** Zuordnung festlegen oder ersetzen; Ziel als Bezeichnung am Stichtag (Konsole). */
    public function festlegen(string $art, string $alterWert, string $ziel, string $stichtag): void
    {
        $zielwert = match ($art) {
            'sphaere' => $this->sphaere($ziel)?->value,
            'geldkonto' => $this->geldkonten->idZurBezeichnung($ziel, $stichtag),
            'kategorie' => $this->kategorien->idZurBezeichnung($ziel, $stichtag),
            'aufteilungsschluessel' => $this->schluessel->idZurBezeichnung($ziel, $stichtag),
            default => throw new \InvalidArgumentException("Unbekannte Art {$art}; erlaubt: ".implode(', ', self::ARTEN)),
        };
        if ($zielwert === null) {
            throw new \DomainException("Zuordnung „{$alterWert}“ → „{$ziel}“: Das Ziel gibt es am {$stichtag} nicht.");
        }
        $this->festlegenAuf($art, $alterWert, $zielwert);
    }

    /**
     * Zuordnung festlegen oder ersetzen; Ziel direkt als Anker-ID bzw. Sphärenschlüssel, wie es
     * die Auswahl im Dialog „Excel nacherfassen“ liefert (siehe ziele()).
     */
    public function festlegenAuf(string $art, string $alterWert, int|string $ziel): void
    {
        $spalte = self::spalte($art);
        if ($art === 'sphaere' && Sphaere::tryFrom((string) $ziel) === null) {
            throw new \DomainException("Zuordnung „{$alterWert}“: Die Sphäre „{$ziel}“ gibt es nicht.");
        }
        $zielwert = $art === 'sphaere' ? (string) $ziel : (int) $ziel;

        DB::transaction(function () use ($art, $alterWert, $spalte, $zielwert): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, "Zuordnung alt → neu ({$art})");
            DB::delete('delete from kassenbuch_zuordnung where art = ? and alter_wert = ?', [$art, $alterWert]);
            DB::insert("insert into kassenbuch_zuordnung (art, alter_wert, {$spalte}) values (?, ?, ?)", [$art, $alterWert, $zielwert]);
        });
    }

    /**
     * Mögliche Ziele einer Art im Zeitraum [beginn, ende): Anker-ID bzw. Sphärenschlüssel =>
     * Bezeichnung. Wer im Zeitraum umbenannt wurde, steht mit dem letzten Namen darin.
     *
     * @return array<int|string, string>
     */
    public function ziele(string $art, string $beginn, string $ende): array
    {
        if ($art === 'sphaere') {
            return DB::table('sphaere')->orderBy('bezeichnung')->pluck('bezeichnung', 'schluessel')->all();
        }
        [$zustand, $fk] = match ($art) {
            'geldkonto' => ['geldkonto_zustand', 'geldkonto_id'],
            'kategorie' => ['buchungskategorie_zustand', 'buchungskategorie_id'],
            'aufteilungsschluessel' => ['aufteilungsschluessel_zustand', 'aufteilungsschluessel_id'],
            default => throw new \InvalidArgumentException("Unbekannte Art {$art}; erlaubt: ".implode(', ', self::ARTEN)),
        };
        $zeilen = DB::select(
            "select distinct on ({$fk}) {$fk} as id, bezeichnung from {$zustand}
              where gueltig && daterange(?::date, ?::date)
              order by {$fk}, lower(gueltig) desc",
            [$beginn, $ende],
        );
        $ziele = [];
        foreach ($zeilen as $z) {
            $ziele[(int) $z->id] = (string) $z->bezeichnung;
        }
        asort($ziele);

        return $ziele;
    }

    private static function spalte(string $art): string
    {
        return match ($art) {
            'geldkonto' => 'geldkonto_id',
            'kategorie' => 'buchungskategorie_id',
            'aufteilungsschluessel' => 'aufteilungsschluessel_id',
            'sphaere' => 'sphaere',
            default => throw new \InvalidArgumentException("Unbekannte Art {$art}; erlaubt: ".implode(', ', self::ARTEN)),
        };
    }

    /**
     * Das Ziel einer gespeicherten Zuordnung, oder null.
     *
     * @return int|string|null Anker-ID bzw. Sphärenschlüssel
     */
    public function ziel(string $art, string $alterWert): int|string|null
    {
        $zeile = DB::selectOne(
            'select coalesce(geldkonto_id, buchungskategorie_id, aufteilungsschluessel_id)::text as id, sphaere
               from kassenbuch_zuordnung where art = ? and alter_wert = ?',
            [$art, $alterWert],
        );
        if ($zeile === null) {
            return null;
        }

        return $art === 'sphaere' ? (string) $zeile->sphaere : (int) $zeile->id;
    }

    /** Sphäre über Bezeichnung ("Ideeller Bereich") oder Kennung ("ideell"). */
    public function sphaere(string $text): ?Sphaere
    {
        $direkt = Sphaere::tryFrom($text);
        if ($direkt !== null) {
            return $direkt;
        }
        $schluessel = DB::table('sphaere')->whereRaw('lower(bezeichnung) = lower(?)', [$text])->value('schluessel');

        return is_string($schluessel) ? Sphaere::from($schluessel) : null;
    }
}
