<?php

declare(strict_types=1);

namespace App\Kassenbuch\Tabellenformat;

use App\Kassenbuch\Aufteilungsschluessel;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Sphaere;
use Illuminate\Support\Facades\DB;

/**
 * Prüft eine eingelesene Kassenbuch-Tabelle gegen die Einstellungen in Fundus (Fachkonzept 10.8,
 * 18.3) und erstellt das Prüfprotokoll. Ändert nichts in der Datenbank.
 *
 * Je Zeile:
 *  1. Pflichtangaben vorhanden und lesbar, Datum im Geschäftsjahr.
 *  2. Geldkonto, Kategorie, Sphäre und Aufteilungsschlüssel auflösen: zuerst über die Bezeichnung,
 *     die am BUCHUNGSDATUM gilt, sonst über eine gespeicherte Zuordnung alt → neu, sonst
 *     Klärungsliste (und der Wert landet einmal in der Liste "unbekannt").
 *  3. Sphäre bestimmen: angegebene Sphäre, sonst angegebener Schlüssel, sonst Vorschlag der
 *     Kategorie am Buchungsdatum. Ein Schlüssel wird mit seinen Anteilen am Buchungsdatum
 *     angewandt und der Betrag auf Cent genau verteilt. Das bleibt ein Vorschlag (10.5).
 *
 * Gebucht wird hier noch nicht: Das kommt mit Kontoumsatz und Buchung (Nacherfassung).
 */
final class Einlesepruefung
{
    public function __construct(
        private readonly Geldkonten $geldkonten,
        private readonly Buchungskategorien $kategorien,
        private readonly Aufteilungsschluessel $schluessel,
        private readonly Zuordnungen $zuordnungen,
    ) {}

    public function pruefen(GeleseneTabelle $tabelle): Pruefprotokoll
    {
        $jahr = DB::selectOne(
            'select g.id, g.bezeichnung, lower(g.zeitraum)::text as beginn, (upper(g.zeitraum) - 1)::text as ende, k.format
               from geschaeftsjahr g left join belegnummernkreis k on k.geschaeftsjahr_id = g.id
              where g.bezeichnung = ?',
            [$tabelle->geschaeftsjahr],
        );
        if ($jahr === null) {
            throw new TabelleUngueltig("Geschäftsjahr „{$tabelle->geschaeftsjahr}“ (Blatt Info) ist in Fundus nicht angelegt.");
        }

        $zeilen = [];
        $unbekannt = [];
        $summeKonto = [];
        $summeSphaere = [];
        $belegnummern = [];

        foreach ($tabelle->zeilen as $gelesen) {
            $w = $gelesen['werte'];
            $fehler = $gelesen['fehler'];
            $klaerung = [];

            // 1. Pflichtangaben
            foreach (Tabellenformat::SPALTEN as $schluessel => $spalte) {
                if ($spalte['pflicht'] && ($w[$schluessel] ?? null) === null) {
                    $fehler[] = "{$spalte['titel']} fehlt";
                }
            }
            $datum = $w['buchungsdatum'] ?? null;
            if ($datum !== null && ($datum < $jahr->beginn || $datum > $jahr->ende)) {
                $fehler[] = "Buchungsdatum {$datum} liegt nicht im Geschäftsjahr {$jahr->bezeichnung}";
            }
            if (($w['buchungskennung'] ?? null) !== null) {
                $klaerung[] = "Buchungskennung „{$w['buchungskennung']}“ ist in Fundus nicht bekannt";
            }

            $kontoId = null;
            $kategorieId = null;
            $aufteilung = [];

            if ($fehler === [] && $datum !== null) {
                // 2. Werte auflösen
                $kontoId = $this->aufloesen('geldkonto', $w['geldkonto'] ?? null, $datum, $unbekannt, $klaerung);
                $kategorieId = $this->aufloesen('kategorie', $w['kategorie'] ?? null, $datum, $unbekannt, $klaerung);
                $schluesselId = $this->aufloesen('aufteilungsschluessel', $w['aufteilungsschluessel'] ?? null, $datum, $unbekannt, $klaerung);
                $sphaere = $this->sphaereAufloesen($w['sphaere'] ?? null, $unbekannt, $klaerung);

                // 3. Sphäre bzw. Aufteilung bestimmen
                if ($sphaere !== null && $schluesselId !== null) {
                    $klaerung[] = 'Sphäre und Aufteilungsschlüssel zugleich angegeben; bitte nur eins';
                } elseif ($klaerung === []) {
                    if ($sphaere === null && $schluesselId === null && $kategorieId !== null) {
                        $vorschlag = $this->kategorien->am($kategorieId, $datum);
                        $sphaere = Sphaere::tryFrom((string) ($vorschlag->standard_sphaere ?? ''));
                        $schluesselId = isset($vorschlag->standard_aufteilungsschluessel_id) ? (int) $vorschlag->standard_aufteilungsschluessel_id : null;
                    }
                    $betrag = (string) $w['betrag'];
                    if ($sphaere !== null) {
                        $aufteilung = [$sphaere->value => $betrag];
                    } elseif ($schluesselId !== null) {
                        $aufteilung = self::verteilen($betrag, $this->schluessel->anteileAm($schluesselId, $datum));
                    } else {
                        $klaerung[] = 'Sphäre fehlt (weder Sphäre noch Schlüssel noch Kategorie angegeben)';
                    }
                    if ($kategorieId === null && $aufteilung !== [] && array_keys($aufteilung) !== [Sphaere::Neutral->value]) {
                        $klaerung[] = 'Kategorie fehlt; ohne Kategorie geht nur ein Geldtransfer (Sphäre „Neutral“)';
                    }
                }
            }

            $status = $fehler !== [] ? 'fehler' : ($klaerung !== [] ? 'klaerung' : 'bereit');
            $zeilen[] = [
                'zeile' => $gelesen['zeile'],
                'status' => $status,
                'meldungen' => [...$fehler, ...$klaerung],
                'werte' => $w,
                'geldkonto_id' => $kontoId,
                'kategorie_id' => $kategorieId,
                'aufteilung' => $status === 'bereit' ? $aufteilung : [],
            ];

            // Summen (in Cent, damit nichts durch Gleitkomma verloren geht)
            if (($w['betrag'] ?? null) !== null && ($w['geldkonto'] ?? null) !== null && $fehler === []) {
                $summeKonto[$w['geldkonto']] = ($summeKonto[$w['geldkonto']] ?? 0) + self::cent($w['betrag']);
            }
            if ($status === 'bereit') {
                foreach ($aufteilung as $s => $teil) {
                    $summeSphaere[$s] = ($summeSphaere[$s] ?? 0) + self::cent($teil);
                }
            }
            if (($w['belegnummer'] ?? null) !== null) {
                $belegnummern[] = $w['belegnummer'];
            }
        }

        return new Pruefprotokoll(
            geschaeftsjahr: $jahr->bezeichnung,
            zeilen: $zeilen,
            unbekannt: array_map(fn (array $werte): array => array_values(array_unique($werte)), $unbekannt),
            summeJeGeldkonto: array_map(Betrag::euro(...), $summeKonto),
            summeJeSphaere: array_map(Betrag::euro(...), $summeSphaere),
            fehlendeBelegnummern: self::luecken($belegnummern, (string) $jahr->format, (int) substr($jahr->beginn, 0, 4)),
        );
    }

    /**
     * @param  array<string, list<string>>  $unbekannt
     * @param  list<string>  $klaerung
     */
    private function aufloesen(string $art, ?string $text, string $datum, array &$unbekannt, array &$klaerung): ?int
    {
        if ($text === null) {
            return null;
        }
        $id = match ($art) {
            'geldkonto' => $this->geldkonten->idZurBezeichnung($text, $datum),
            'kategorie' => $this->kategorien->idZurBezeichnung($text, $datum),
            'aufteilungsschluessel' => $this->schluessel->idZurBezeichnung($text, $datum),
            default => null,
        };
        if ($id !== null) {
            return $id;
        }

        $ziel = $this->zuordnungen->ziel($art, $text);
        if (is_int($ziel)) {
            return $ziel;
        }

        $unbekannt[$art][] = $text;
        $klaerung[] = ucfirst($art === 'aufteilungsschluessel' ? 'Aufteilungsschlüssel' : $art)." „{$text}“ ist am {$datum} nicht bekannt (Zuordnung alt → neu fehlt)";

        return null;
    }

    /**
     * @param  array<string, list<string>>  $unbekannt
     * @param  list<string>  $klaerung
     */
    private function sphaereAufloesen(?string $text, array &$unbekannt, array &$klaerung): ?Sphaere
    {
        if ($text === null) {
            return null;
        }
        $sphaere = $this->zuordnungen->sphaere($text);
        if ($sphaere !== null) {
            return $sphaere;
        }
        $ziel = $this->zuordnungen->ziel('sphaere', $text);
        if (is_string($ziel)) {
            return Sphaere::from($ziel);
        }
        $unbekannt['sphaere'][] = $text;
        $klaerung[] = "Sphäre „{$text}“ ist nicht bekannt (Zuordnung alt → neu fehlt)";

        return null;
    }

    /**
     * @param  array<string, float>  $anteile  Sphäre => Prozent
     * @return array<string, string> Sphäre => Betrag
     */
    public static function verteilen(string $betrag, array $anteile): array
    {
        return Betrag::verteilen($betrag, $anteile);
    }

    /**
     * Fehlende Nummern zwischen 1 und der höchsten vergebenen (I20).
     *
     * @param  list<string>  $nummern
     * @return list<string>
     */
    private static function luecken(array $nummern, string $format, int $jahr): array
    {
        if ($format === '' || $nummern === []) {
            return [];
        }
        $muster = '/^'.preg_replace_callback(
            '/\\\\\{nummer(?:\\\\:\d)?\\\\\}|\\\\\{jahr\\\\\}/',
            fn (array $t): string => str_contains($t[0], 'nummer') ? '(\d+)' : (string) $jahr,
            preg_quote($format, '/'),
        ).'$/';
        $vorhanden = [];
        foreach ($nummern as $nummer) {
            if (preg_match($muster, $nummer, $treffer) === 1) {
                $vorhanden[(int) $treffer[1]] = true;
            }
        }
        if ($vorhanden === []) {
            return [];
        }
        $fehlend = [];
        for ($n = 1; $n <= max(array_keys($vorhanden)); $n++) {
            if (! isset($vorhanden[$n])) {
                $fehlend[] = Geschaeftsjahre::formatieren($format, $jahr, $n);
            }
        }

        return $fehlend;
    }

    private static function cent(string $betrag): int
    {
        return Betrag::cent($betrag);
    }
}
