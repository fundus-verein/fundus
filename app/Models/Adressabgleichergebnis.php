<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Nur zum Anzeigen (Mitglieder › Adressabgleich). Geschrieben wird ausschließlich über
 * App\Adressen\Massenabgleich.
 *
 * @property int $id
 * @property int $adressabgleich_lauf_id
 * @property int $anschrift_id
 * @property int $anschrift_zustand_id
 * @property string $ergebnis
 * @property string|null $grund warum nicht gefunden (App\Adressen\Fundgrund)
 * @property int $aehnlichkeit
 * @property string $vorschlaege JSON-Liste der Vorschläge (strasse, plz, ort, …)
 * @property string|null $entscheidung
 * @property int $partner_id
 * @property string $art
 * @property string|null $partnername
 * @property string|null $strasse
 * @property string|null $hausnummer
 * @property string|null $plz
 * @property string|null $ort
 * @property string|null $land
 */
final class Adressabgleichergebnis extends Model
{
    protected $table = 'adressabgleich_ergebnis';

    public $timestamps = false;

    /**
     * Ergebnisse eines Laufs mit Partnername und Anschrift, wie sie jetzt im geprüften Zustand
     * steht (nach „Übernehmen“ also schon berichtigt).
     *
     * @return Builder<self>
     */
    public static function liste(int $laufId): Builder
    {
        return self::query()
            ->select('adressabgleich_ergebnis.*', 'a.partner_id', 'a.art', 'z.strasse', 'z.hausnummer', 'z.plz', 'z.ort', 'z.land')
            ->join('adressabgleich_lauf as l', 'l.id', '=', 'adressabgleich_ergebnis.adressabgleich_lauf_id')
            ->join('anschrift as a', 'a.id', '=', 'adressabgleich_ergebnis.anschrift_id')
            ->leftJoin('anschrift_zustand as z', 'z.id', '=', 'adressabgleich_ergebnis.anschrift_zustand_id')
            ->selectRaw(
                "coalesce(
                    (select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = a.partner_id and n.gueltig @> l.stichtag),
                    (select o.name from organisationsname o where o.partner_id = a.partner_id and o.gueltig @> l.stichtag)
                 ) as partnername",
            )
            ->where('adressabgleich_ergebnis.adressabgleich_lauf_id', $laufId);
    }

    /** @return list<array<string, string>> */
    public function vorschlagsliste(): array
    {
        $liste = json_decode($this->vorschlaege, true);

        return is_array($liste) ? array_values(array_filter($liste, 'is_array')) : [];
    }
}
