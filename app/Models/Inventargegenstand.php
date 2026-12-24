<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Nur zum Lesen für die Inventarliste (Vereinsleben › Inventar). Geschrieben wird ausschließlich
 * über App\Inventar\Inventarverzeichnis, damit Zeitreihe, Regeln und Protokoll zusammenpassen.
 *
 * @property int $id
 * @property int $inventarnummer
 * @property string $bezeichnung
 * @property string $anschaffungsdatum
 * @property string $anschaffungswert
 * @property int|null $buchung_id
 * @property string|null $standort am Stichtag
 * @property string $verbleib am Stichtag
 * @property int|null $partner_id überlassen an / verliehen an / Empfänger
 * @property string|null $partnername
 * @property int|null $leihvertrag_id
 * @property string|null $leihvertrag
 * @property string|null $rueckgabe_bis
 * @property string|null $begruendung
 * @property string|null $beschluss
 * @property string $seit Beginn des Zustands am Stichtag
 */
final class Inventargegenstand extends Model
{
    protected $table = 'inventargegenstand';

    public $timestamps = false;

    /** Gegenstand ist beim Partner und die vereinbarte Rückgabe ist erreicht (Wiedervorlage, 10.15) */
    public const RUECKGABE_FAELLIG = "inventargegenstand.verbleib in ('überlassen', 'verliehen') and inventargegenstand.rueckgabe_bis::date <= ?::date";

    /**
     * Alle Gegenstände, wie sie am Stichtag im Verzeichnis stehen. Wie bei der Mitgliederliste
     * steht die Abfrage in einer Unterabfrage mit dem Namen der Tabelle, damit Filter und
     * Sortierung die Zustandsspalten wie normale Spalten benutzen können.
     *
     * @return Builder<self>
     */
    public static function zumStichtag(string $stichtag): Builder
    {
        $innen = self::query()
            ->select('inventargegenstand.*', 'z.standort', 'z.verbleib', 'z.partner_id', 'z.leihvertrag_id', 'z.begruendung', 'z.beschluss')
            ->selectRaw('z.rueckgabe_bis::text as rueckgabe_bis, lower(z.gueltig)::text as seit, p.anzeigename as partnername, d.titel as leihvertrag')
            ->join('inventargegenstand_zustand as z', function ($join) use ($stichtag): void {
                $join->on('z.inventargegenstand_id', '=', 'inventargegenstand.id')->whereRaw('z.gueltig @> ?::date', [$stichtag]);
            })
            ->leftJoinSub(Partner::zumStichtag($stichtag), 'p', 'p.id', '=', 'z.partner_id')
            ->leftJoin('dokument as d', 'd.id', '=', 'z.leihvertrag_id');

        return self::query()->fromSub($innen, 'inventargegenstand');
    }

    protected function casts(): array
    {
        return ['inventarnummer' => 'integer', 'partner_id' => 'integer', 'leihvertrag_id' => 'integer', 'buchung_id' => 'integer'];
    }
}
