<?php

declare(strict_types=1);

namespace App\Models;

use App\Mitglieder\Statusanzeige;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Nur zum Lesen für Listen (Mitgliederliste). Geschrieben wird ausschließlich über
 * App\Mitglieder\Mitgliederverwaltung, damit jeder Schritt Statusregeln und Protokoll durchläuft.
 *
 * @property int $id
 * @property int $mitgliedsnummer
 * @property int $partner_id
 * @property string|null $anzeigename
 * @property string|null $sortiername
 * @property string|null $ort
 * @property string|null $strasse
 * @property string|null $email
 * @property string|null $telefon
 * @property string $typ person oder organisation
 * @property string|null $status am Stichtag; null = noch nicht begonnen
 * @property string|null $statusanzeige am Stichtag, mit „gekündigt“ (App\Mitglieder\Statusanzeige)
 * @property string|null $mitgliedsart am Stichtag
 * @property string|null $eintritt erster Tag „aktiv“
 * @property string|null $austritt erster Tag „beendet“
 */
final class Mitgliedschaft extends Model
{
    protected $table = 'mitgliedschaft';

    public $timestamps = false;

    /**
     * Alle Mitgliedschaften, wie sie am Stichtag aussehen. Die Abfrage steht in einer Unterabfrage
     * mit dem Namen der Tabelle, damit Filter und Sortierung die berechneten Spalten (status,
     * mitgliedsart …) wie normale Spalten benutzen können.
     *
     * @return Builder<self>
     */
    public static function zumStichtag(string $stichtag): Builder
    {
        $innen = self::query()
            ->select('mitgliedschaft.*', 'p.anzeigename', 'p.sortiername', 'p.ort', 'p.typ', 'p.email', 'p.telefon', 'p.strasse', 'p.partnernummer')
            ->joinSub(Partner::zumStichtag($stichtag), 'p', 'p.id', '=', 'mitgliedschaft.partner_id')
            ->selectRaw(
                '(select s.status from mitgliedschaft_status s
                   where s.mitgliedschaft_id = mitgliedschaft.id and s.gueltig @> ?::date) as status',
                [$stichtag],
            )
            // Wie der Status angezeigt und im Spaltenfilter gewählt wird: „aktiv/gekündigt“ (6.2)
            ->selectRaw(
                '(select '.Statusanzeige::SQL.' from mitgliedschaft_status s
                   where s.mitgliedschaft_id = mitgliedschaft.id and s.gueltig @> ?::date) as statusanzeige',
                [$stichtag, $stichtag],
            )
            ->selectRaw(
                '(select a.bezeichnung from mitgliedschaft_mitgliedsart z
                    join mitgliedsart_zustand a on a.mitgliedsart_id = z.mitgliedsart_id and a.gueltig @> ?::date
                   where z.mitgliedschaft_id = mitgliedschaft.id and z.gueltig @> ?::date) as mitgliedsart',
                [$stichtag, $stichtag],
            )
            // Eintritt und Austritt aus den Stichtagsfunktionen (E-53), gleiche Regel überall
            ->selectRaw('mitgliedschaft_eintritt(mitgliedschaft.id)::text as eintritt')
            ->selectRaw('mitgliedschaft_austritt(mitgliedschaft.id)::text as austritt');

        return self::query()->fromSub($innen, 'mitgliedschaft');
    }

    /**
     * Suche: Mitgliedsnummer genau, sonst alles, was die Partnersuche findet (auch frühere Namen).
     *
     * @param  Builder<self>  $abfrage
     * @return Builder<self>
     */
    public static function suche(Builder $abfrage, string $text): Builder
    {
        $partner = Partner::suche(Partner::query(), $text)->select('partner.id');

        return $abfrage->where(fn (Builder $q) => $q
            ->whereRaw('mitgliedschaft.mitgliedsnummer::text = ?', [trim($text)])
            ->orWhereIn('mitgliedschaft.partner_id', $partner));
    }
}
