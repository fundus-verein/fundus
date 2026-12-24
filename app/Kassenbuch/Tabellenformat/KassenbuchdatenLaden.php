<?php

declare(strict_types=1);

namespace App\Kassenbuch\Tabellenformat;

use App\Kassenbuch\Geschaeftsjahre;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Liest die Kassenbuchdaten eines Geschäftsjahres aus der Datenbank.
 *
 * In die Auswahllisten kommt jeder Eintrag, der IRGENDWANN im Geschäftsjahr gilt, mit seinem
 * Zeitraum. Wird eine Kategorie im Juni umbenannt, stehen also beide Namen in der Liste; beim
 * Einlesen entscheidet das Buchungsdatum, welcher Name passt.
 */
final class KassenbuchdatenLaden
{
    public function __construct(private readonly Vereinsparameter $parameter) {}

    public function fuerJahr(string $bezeichnung, \DateTimeImmutable $jetzt): Kassenbuchdaten
    {
        $jahr = DB::selectOne(
            'select id, bezeichnung, zeitraum, lower(zeitraum)::text as beginn, (upper(zeitraum) - 1)::text as ende
               from geschaeftsjahr where bezeichnung = ?',
            [$bezeichnung],
        );
        if ($jahr === null) {
            throw new \DomainException("Geschäftsjahr {$bezeichnung} ist nicht angelegt.");
        }

        $kreis = DB::selectOne('select format, letzte_nummer from belegnummernkreis where geschaeftsjahr_id = ?', [$jahr->id]);
        if ($kreis === null) {
            throw new \DomainException("Geschäftsjahr {$bezeichnung} hat keinen Belegnummernkreis.");
        }

        /** @var string|null $verein */
        $verein = $this->parameter->wert('verein.name', $jetzt);

        return new Kassenbuchdaten(
            verein: $verein ?? '(Vereinsname noch nicht festgelegt: Vereinsparameter verein.name)',
            geschaeftsjahr: $jahr->bezeichnung,
            beginn: $jahr->beginn,
            ende: $jahr->ende,
            belegnummerFormat: $kreis->format,
            naechsteBelegnummer: Geschaeftsjahre::formatieren($kreis->format, (int) substr($jahr->beginn, 0, 4), (int) $kreis->letzte_nummer + 1),
            erzeugtAm: $jetzt,
            geldkonten: $this->geldkonten((int) $jahr->id, $jahr->zeitraum),
            kategorien: $this->kategorien($jahr->zeitraum),
            sphaeren: $this->sphaeren(),
            aufteilungsschluessel: $this->aufteilungsschluessel($jahr->zeitraum),
        );
    }

    /** @return list<array{bezeichnung: string, kontoart: string, anfangsbestand: ?string}> */
    private function geldkonten(int $jahrId, string $zeitraum): array
    {
        $zeilen = DB::select(
            'select z.bezeichnung, a.kontoart,
                    -- Bei Umbenennung im Jahr steht der Anfangsbestand nur beim ersten Namen
                    case when row_number() over (partition by a.id order by lower(z.gueltig)) = 1
                         then s.betrag::text end as anfangsbestand
               from geldkonto a
               join geldkonto_zustand z on z.geldkonto_id = a.id and z.gueltig && ?::daterange
               left join eroeffnungssaldo s on s.geldkonto_id = a.id and s.geschaeftsjahr_id = ?
              order by a.id, lower(z.gueltig)',
            [$zeitraum, $jahrId],
        );

        return array_values(array_map(fn (\stdClass $z): array => [
            'bezeichnung' => $z->bezeichnung,
            'kontoart' => $z->kontoart,
            'anfangsbestand' => $z->anfangsbestand,
        ], $zeilen));
    }

    /** @return list<array{bezeichnung: string, richtung: string, vorschlag: string, ab: string, bis: ?string}> */
    private function kategorien(string $zeitraum): array
    {
        $zeilen = DB::select(
            "select z.bezeichnung, z.richtung, lower(z.gueltig)::text as ab, (upper(z.gueltig) - 1)::text as bis,
                    coalesce(s.bezeichnung, 'Schlüssel ' || sz.bezeichnung) as vorschlag
               from buchungskategorie_zustand z
               left join sphaere s on s.schluessel = z.standard_sphaere
               left join aufteilungsschluessel_zustand sz
                      on sz.aufteilungsschluessel_id = z.standard_aufteilungsschluessel_id
                     and sz.gueltig @> greatest(lower(z.gueltig), lower(?::daterange))
              where z.gueltig && ?::daterange
              order by z.bezeichnung, lower(z.gueltig)",
            [$zeitraum, $zeitraum],
        );

        return array_values(array_map(fn (\stdClass $z): array => [
            'bezeichnung' => $z->bezeichnung,
            'richtung' => $z->richtung,
            'vorschlag' => (string) $z->vorschlag,
            'ab' => $z->ab,
            'bis' => $z->bis,
        ], $zeilen));
    }

    /** @return list<array{bezeichnung: string, steuerlich: bool}> */
    private function sphaeren(): array
    {
        return array_values(array_map(fn (\stdClass $z): array => [
            'bezeichnung' => $z->bezeichnung,
            'steuerlich' => (bool) $z->steuerlich,
        ], DB::select('select bezeichnung, steuerlich from sphaere order by reihenfolge')));
    }

    /** @return list<array{bezeichnung: string, anteile: string, ab: string, bis: ?string}> */
    private function aufteilungsschluessel(string $zeitraum): array
    {
        $namen = DB::table('sphaere')->pluck('bezeichnung', 'schluessel')->all();
        $zeilen = DB::select(
            'select bezeichnung, anteile::text as anteile, lower(gueltig)::text as ab, (upper(gueltig) - 1)::text as bis
               from aufteilungsschluessel_zustand
              where gueltig && ?::daterange
              order by bezeichnung, lower(gueltig)',
            [$zeitraum],
        );

        return array_values(array_map(function (\stdClass $z) use ($namen): array {
            /** @var array<string, int|float> $anteile */
            $anteile = json_decode($z->anteile, true, flags: JSON_THROW_ON_ERROR);
            arsort($anteile);
            $text = implode(', ', array_map(
                fn (string $sphaere, int|float $prozent): string => str_replace('.', ',', (string) $prozent).' % '.($namen[$sphaere] ?? $sphaere),
                array_keys($anteile),
                $anteile,
            ));

            return ['bezeichnung' => $z->bezeichnung, 'anteile' => $text, 'ab' => $z->ab, 'bis' => $z->bis];
        }, $zeilen));
    }
}
