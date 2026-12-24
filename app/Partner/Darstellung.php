<?php

declare(strict_types=1);

namespace App\Partner;

use App\Support\Anzeige;
use App\Zugang\Recht;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Ein Zustand als lesbarer Text, z. B. für die Ansicht und später für Briefe. */
final class Darstellung
{
    public static function text(Merkmalsgruppe $gruppe, \stdClass $z): string
    {
        $teile = match ($gruppe) {
            Merkmalsgruppe::Personenname => [
                self::verbinden(' ', $z->anrede, $z->titel, $z->vorname, $z->namenszusatz, $z->nachname),
                $z->briefanrede === null ? null : '(Briefanrede: '.$z->briefanrede.')',
            ],
            Merkmalsgruppe::Personendaten => [
                $z->geburtsdatum === null ? null : '* '.(Gate::allows(Recht::GeburtsdatumSehen->value) ? self::datum($z->geburtsdatum) : '(nicht angezeigt)'),
                $z->sterbedatum === null ? null : '† '.self::datum($z->sterbedatum),
            ],
            Merkmalsgruppe::Organisationsname => [
                self::verbinden(' ', $z->name, $z->namenszusatz),
                $z->rechtsform === null ? null : '('.$z->rechtsform.')',
                $z->registernummer,
                $z->briefanrede === null ? null : '(Briefanrede: '.$z->briefanrede.')',
            ],
            Merkmalsgruppe::Anschrift => [
                $z->c_o === null ? null : 'c/o '.$z->c_o.',',
                self::verbinden(' ', $z->strasse, $z->hausnummer).($z->strasse === null && $z->hausnummer === null ? '' : ','),
                $z->adresszusatz === null ? null : $z->adresszusatz.',',
                self::verbinden(' ', $z->plz, $z->ort),
                $z->land === 'DE' ? null : '('.$z->land.')',
            ],
            Merkmalsgruppe::Email => [
                $z->adresse,
                $z->bestaetigt_am === null ? null : '(bestätigt '.self::datum($z->bestaetigt_am).')',
                $z->unzustellbar_seit === null ? null : '(unzustellbar seit '.self::datum($z->unzustellbar_seit).')',
            ],
            Merkmalsgruppe::Telefon => [
                $z->nummer,
                match ($z->art) {
                    'mobil' => '(mobil)', 'fest' => '(Festnetz)', default => null
                },
            ],
        };

        $text = self::verbinden(' ', ...$teile);

        return $text === '' ? '–' : $text;
    }

    /** Zeitraum [ab, bis) für Menschen: „seit 01.03.2026“, „01.01.2026 bis 30.06.2026“. */
    /**
     * Welche Zeilen eines Verlaufs ohne Aufklappen zu sehen sind: der am Stichtag gültige und
     * geplante (künftige) Zustände. Gilt nichts mehr (beendet), der jüngste, damit nie eine leere
     * Tabelle erscheint. Alles andere ist Verlauf und kommt mit „Verlauf zeigen“ (18.11.2026).
     *
     * @param  array<array-key, \stdClass>  $verlauf  Zustände mit ab und bis (ISO-Datum, bis exklusiv)
     * @return array<array-key, bool>
     */
    public static function sichtbarImVerlauf(array $verlauf, string $stichtag): array
    {
        $sichtbar = array_map(fn (\stdClass $z): bool => $z->ab > $stichtag || ($z->ab <= $stichtag && ($z->bis === null || $stichtag < $z->bis)), $verlauf);
        if ($verlauf !== [] && ! in_array(true, $sichtbar, true)) {
            $juengster = array_key_first($verlauf);
            foreach ($verlauf as $i => $z) {
                if ($z->ab > $verlauf[$juengster]->ab) {
                    $juengster = $i;
                }
            }
            $sichtbar[$juengster] = true;
        }

        return $sichtbar;
    }

    public static function zeitraum(string $ab, ?string $bis): string
    {
        if ($bis === null) {
            return 'ab '.self::datum($ab);
        }

        // halboffen: "bis" ist der erste Tag ohne den Wert, angezeigt wird der Vortag (Fachkonzept 5.1, G4)
        return self::datum($ab).' bis '.Anzeige::datum($bis.' -1 day');
    }

    public static function datum(string $iso): string
    {
        return Anzeige::datum($iso);
    }

    private static function verbinden(string $trenner, ?string ...$teile): string
    {
        return implode($trenner, array_filter($teile, fn (?string $t): bool => $t !== null && $t !== ''));
    }

    /** Anzeigename eines Partners am Stichtag (heute) über die zentrale Funktion partner_name_am (E-53) */
    public static function name(int $partnerId, ?string $stichtag = null): ?string
    {
        $name = DB::scalar('select anzeigename from partner_name_am(?, ?::date)', [$partnerId, $stichtag ?? now()->toDateString()]);

        return is_string($name) && $name !== '' ? $name : null;
    }
}
