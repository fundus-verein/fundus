<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use Illuminate\Support\Facades\DB;

/**
 * Spielt Startwerte für das Kassenbuch aus einer JSON-Datei ein (Fachkonzept 10.8, 21.2 E8/E9):
 * Geldkonten, Aufteilungsschlüssel, Kategorien, das erste Geschäftsjahr und Eröffnungssalden.
 * Muster: resources/muster/kassenbuch-startwerte.json.
 *
 * Gedacht für die Vorab-Installation vor dem 1.1.2027, solange es noch keine Oberfläche gibt.
 * Wiederholbar: Was es (gleiche Bezeichnung am Stichtag) schon gibt, bleibt unverändert.
 * Alles oder nichts: Scheitert ein Eintrag, wird nichts übernommen.
 */
final class Startwerte
{
    public function __construct(
        private readonly Geldkonten $geldkonten,
        private readonly Aufteilungsschluessel $schluessel,
        private readonly Buchungskategorien $kategorien,
        private readonly Geschaeftsjahre $jahre,
    ) {}

    /**
     * @param  array<string, mixed>  $daten  der Inhalt der JSON-Datei
     * @return list<string> Bericht, eine Zeile je Eintrag
     */
    public function einspielen(array $daten): array
    {
        $ab = self::text($daten, 'gilt_ab');
        if (\DateTimeImmutable::createFromFormat('!Y-m-d', $ab) === false) {
            throw new \InvalidArgumentException("gilt_ab „{$ab}“ ist kein Datum im Format JJJJ-MM-TT.");
        }

        return DB::transaction(function () use ($daten, $ab): array {
            $bericht = [];

            $konten = $this->vorhanden($this->geldkonten->gueltigAm($ab));
            foreach (self::liste($daten, 'geldkonten') as $k) {
                $name = self::text($k, 'bezeichnung');
                if (isset($konten[$name])) {
                    $bericht[] = "Geldkonto „{$name}“: vorhanden, unverändert";

                    continue;
                }
                $konten[$name] = $this->geldkonten->anlegen(
                    Kontoart::from(self::text($k, 'kontoart')),
                    $ab,
                    $name,
                    iban: self::optional($k, 'iban'),
                    bic: self::optional($k, 'bic'),
                    bank: self::optional($k, 'bank'),
                    kuendigungsfristTage: isset($k['kuendigungsfrist_tage']) ? (int) $k['kuendigungsfrist_tage'] : null,
                    auszugsformat: self::optional($k, 'auszugsformat'),
                );
                $bericht[] = "Geldkonto „{$name}“: angelegt";
            }

            $schluessel = $this->vorhanden($this->schluessel->gueltigAm($ab));
            foreach (self::liste($daten, 'aufteilungsschluessel') as $s) {
                $name = self::text($s, 'bezeichnung');
                if (isset($schluessel[$name])) {
                    $bericht[] = "Aufteilungsschlüssel „{$name}“: vorhanden, unverändert";

                    continue;
                }
                /** @var array<value-of<Sphaere>, int|float> $anteile */
                $anteile = $s['anteile'] ?? [];
                $schluessel[$name] = $this->schluessel->anlegen($ab, $name, $anteile);
                $bericht[] = "Aufteilungsschlüssel „{$name}“: angelegt";
            }

            $kategorien = $this->vorhanden($this->kategorien->gueltigAm($ab));
            foreach (self::liste($daten, 'kategorien') as $k) {
                $name = self::text($k, 'bezeichnung');
                if (isset($kategorien[$name])) {
                    $bericht[] = "Kategorie „{$name}“: vorhanden, unverändert";

                    continue;
                }
                $richtung = Richtung::from(self::text($k, 'richtung'));
                $schluesselName = self::optional($k, 'aufteilungsschluessel');
                if ($schluesselName !== null) {
                    if (! isset($schluessel[$schluesselName])) {
                        throw new \DomainException("Kategorie „{$name}“: Aufteilungsschlüssel „{$schluesselName}“ gibt es nicht.");
                    }
                    $kategorien[$name] = $this->kategorien->mitSchluessel($ab, $name, $richtung, $schluessel[$schluesselName]);
                } else {
                    $kategorien[$name] = $this->kategorien->mitSphaere($ab, $name, $richtung, Sphaere::from(self::text($k, 'sphaere')));
                }
                $bericht[] = "Kategorie „{$name}“: angelegt";
            }

            if (isset($daten['geschaeftsjahr'])) {
                $jahr = (int) $daten['geschaeftsjahr'];
                $vorhanden = $this->jahre->zumDatum($ab);
                if ($vorhanden !== null) {
                    $jahrId = (int) $vorhanden->id;
                    $bericht[] = "Geschäftsjahr {$vorhanden->bezeichnung}: vorhanden, unverändert";
                } else {
                    $jahrId = $this->jahre->anlegen($jahr);
                    $bericht[] = "Geschäftsjahr {$jahr}: angelegt";
                }

                foreach (self::liste($daten, 'eroeffnungssalden') as $e) {
                    $konto = self::text($e, 'geldkonto');
                    if (! isset($konten[$konto])) {
                        throw new \DomainException("Eröffnungssaldo: Geldkonto „{$konto}“ gibt es nicht.");
                    }
                    $schon = DB::selectOne('select 1 as x from eroeffnungssaldo where geschaeftsjahr_id = ? and geldkonto_id = ?', [$jahrId, $konten[$konto]]);
                    if ($schon !== null) {
                        $bericht[] = "Eröffnungssaldo „{$konto}“: vorhanden, unverändert";

                        continue;
                    }
                    $this->jahre->eroeffnungssaldo($jahrId, $konten[$konto], self::text($e, 'betrag'), self::text($e, 'nachweis'));
                    $bericht[] = "Eröffnungssaldo „{$konto}“: erfasst";
                }
            }

            return $bericht;
        });
    }

    /**
     * @param  list<\stdClass>  $zeilen
     * @return array<string, int> Bezeichnung => ID
     */
    private function vorhanden(array $zeilen): array
    {
        $ergebnis = [];
        foreach ($zeilen as $zeile) {
            $ergebnis[(string) $zeile->bezeichnung] = (int) $zeile->id;
        }

        return $ergebnis;
    }

    /**
     * @param  array<string, mixed>  $daten
     * @return list<array<string, mixed>>
     */
    private static function liste(array $daten, string $feld): array
    {
        $wert = $daten[$feld] ?? [];
        if (! is_array($wert) || ! array_is_list($wert)) {
            throw new \InvalidArgumentException("„{$feld}“ muss eine Liste sein.");
        }

        /** @var list<array<string, mixed>> $wert */
        return $wert;
    }

    /** @param  array<string, mixed>  $daten */
    private static function text(array $daten, string $feld): string
    {
        $wert = $daten[$feld] ?? null;
        if (! is_string($wert) || trim($wert) === '') {
            throw new \InvalidArgumentException("Feld „{$feld}“ fehlt oder ist leer.");
        }

        return $wert;
    }

    /** @param  array<string, mixed>  $daten */
    private static function optional(array $daten, string $feld): ?string
    {
        $wert = $daten[$feld] ?? null;

        return is_string($wert) && trim($wert) !== '' ? $wert : null;
    }
}
