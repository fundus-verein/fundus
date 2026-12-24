<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Nur zum Anzeigen (Reiter Kassenbuch › Abschluss). Geschrieben wird ausschließlich über
 * App\Kassenbuch\Geschaeftsjahre.
 *
 * @property int $id
 * @property string $bezeichnung
 * @property string $status
 * @property string $beginn
 * @property string $ende
 * @property string|null $belegnummer_format
 * @property int $belege
 * @property int $buchungen
 * @property bool $erstes
 * @property string|null $eroeffnungssalden
 * @property int|null $abschluss_antrag_id
 * @property int|null $abschluss_beantragt_von
 * @property string|null $abschluss_wer
 */
final class Geschaeftsjahr extends Model
{
    protected $table = 'geschaeftsjahr';

    public $timestamps = false;

    /**
     * Geschäftsjahre mit abgeleiteten Angaben:
     *  - beginn, ende: erster und letzter Tag
     *  - belegnummer_format, belege: Format und Zahl der vergebenen Belegnummern (I20)
     *  - erstes: das erste Jahr in Fundus; nur dort gibt es Eröffnungssalden (10.8)
     *  - eroeffnungssalden: „Konto=Betrag“ je Geldkonto, durch „;“ getrennt (Anzeige formatiert die Seite)
     *  - abschluss_*: offener Antrag auf Abschluss (10.8, I63) mit beantragender Person
     *
     * @return Builder<self>
     */
    public static function liste(): Builder
    {
        return self::query()
            ->select('geschaeftsjahr.id', 'geschaeftsjahr.bezeichnung', 'geschaeftsjahr.status')
            ->selectRaw('lower(geschaeftsjahr.zeitraum)::text as beginn, (upper(geschaeftsjahr.zeitraum) - 1)::text as ende')
            ->selectRaw('(select k.format from belegnummernkreis k where k.geschaeftsjahr_id = geschaeftsjahr.id) as belegnummer_format')
            ->selectRaw('coalesce((select k.letzte_nummer from belegnummernkreis k where k.geschaeftsjahr_id = geschaeftsjahr.id), 0) as belege')
            ->selectRaw('(select count(*) from buchung b where b.geschaeftsjahr_id = geschaeftsjahr.id) as buchungen')
            ->selectRaw('not exists (select 1 from geschaeftsjahr f where upper(f.zeitraum) <= lower(geschaeftsjahr.zeitraum)) as erstes')
            ->selectRaw("(select string_agg(coalesce(
                              (select z.bezeichnung from geldkonto_zustand z where z.geldkonto_id = e.geldkonto_id
                                order by lower(z.gueltig) desc limit 1), '?')
                              || '=' || e.betrag::text, ';' order by e.geldkonto_id)
                            from eroeffnungssaldo e where e.geschaeftsjahr_id = geschaeftsjahr.id) as eroeffnungssalden")
            ->selectRaw('a.id as abschluss_antrag_id, a.beantragt_von as abschluss_beantragt_von, u.name as abschluss_wer')
            ->leftJoin('geschaeftsjahr_aenderung as a', fn ($join) => $join->on('a.geschaeftsjahr_id', '=', 'geschaeftsjahr.id')->whereNull('a.entschieden_am'))
            ->leftJoin('users as u', 'u.id', '=', 'a.beantragt_von');
    }

    protected function casts(): array
    {
        return ['erstes' => 'boolean', 'belege' => 'integer', 'buchungen' => 'integer', 'abschluss_antrag_id' => 'integer', 'abschluss_beantragt_von' => 'integer'];
    }
}
