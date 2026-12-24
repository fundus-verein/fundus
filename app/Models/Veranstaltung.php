<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Nur zum Lesen für die Veranstaltungsliste (Vereinsleben › Veranstaltungen). Geschrieben wird
 * ausschließlich über App\Veranstaltungen, damit Zeitreihe, Regeln und Protokoll zusammenpassen.
 *
 * @property int $id
 * @property string $bezeichnung Titel
 * @property string $art
 * @property string $beginn
 * @property string $ende
 * @property string|null $ort
 * @property int|null $verantwortlich_id
 * @property string|null $verantwortlich
 * @property string $zielgruppe
 * @property bool $anmeldung_erforderlich
 * @property int|null $teilnehmergrenze
 * @property bool $abgesagt
 * @property string|null $absagegrund
 * @property int|null $projekt_id
 * @property int|null $gruppe_id bei Zielgruppe „Gruppe“
 * @property string|null $gruppe Bezeichnung der Gruppe am Tag der Veranstaltung
 * @property int $belegt Personen angemeldet oder teilgenommen
 * @property int $warteliste Anmeldungen auf der Warteliste
 * @property int $dienste Anzahl Dienste
 * @property int $dienste_offen fehlende Helfer über alle Dienste
 */
final class Veranstaltung extends Model
{
    protected $table = 'veranstaltung';

    public $timestamps = false;

    /** Letztes Ereignis einer Anmeldung `a` (es gilt das letzte, 5.4.12) */
    public const LETZTE_ANMELDUNG = '(select status, personen, zeitpunkt, bemerkung from veranstaltung_anmeldung_ereignis
                                      where anmeldung_id = a.id order by id desc limit 1)';

    /** Zahl der Helfer, die für den Dienst `d` zugesagt haben oder erschienen sind */
    public const BESETZT = "(select count(*) from (select distinct on (partner_id) status from dienst_zusage
                              where dienst_id = d.id order by partner_id, id desc) l where l.status <> 'abgesagt')";

    /** Kommend und nicht abgesagt, offene Helferdienste (Startseite) */
    public const DIENSTE_OFFEN = 'veranstaltung.dienste_offen > 0 and not veranstaltung.abgesagt and veranstaltung.ende::timestamp >= ?::timestamp';

    /** Kommend, jemand wartet, und es ist Platz (Startseite) */
    public const WARTELISTE_PLATZ = 'veranstaltung.warteliste > 0 and not veranstaltung.abgesagt and veranstaltung.ende::timestamp >= ?::timestamp
        and (veranstaltung.teilnehmergrenze is null or veranstaltung.belegt < veranstaltung.teilnehmergrenze)';

    /**
     * Alle Veranstaltungen mit Zahlen zu Anmeldungen und Diensten; Namen (verantwortliche Person,
     * Gruppe) so, wie sie am Stichtag heißen. Die Abfrage steht in einer Unterabfrage mit dem Namen
     * der Tabelle, damit Filter und Sortierung die berechneten Spalten wie normale Spalten benutzen
     * können (wie bei der Mitgliederliste).
     *
     * @return Builder<self>
     */
    public static function zumStichtag(string $stichtag): Builder
    {
        $innen = self::query()
            ->select('veranstaltung.id', 'veranstaltung.bezeichnung', 'veranstaltung.art', 'veranstaltung.ort',
                'veranstaltung.verantwortlich_id', 'veranstaltung.zielgruppe', 'veranstaltung.anmeldung_erforderlich',
                'veranstaltung.teilnehmergrenze', 'veranstaltung.abgesagt', 'veranstaltung.absagegrund',
                'veranstaltung.projekt_id', 'veranstaltung.gruppe_id')
            ->selectRaw('veranstaltung.beginn::text as beginn, veranstaltung.ende::text as ende, p.anzeigename as verantwortlich')
            ->selectRaw('(select g.bezeichnung from gruppe_zustand g where g.gruppe_id = veranstaltung.gruppe_id
                           order by (g.gueltig @> veranstaltung.beginn::date) desc, lower(g.gueltig) desc limit 1) as gruppe')
            ->selectRaw('(select coalesce(sum(e.personen), 0) from veranstaltung_anmeldung a join lateral '.self::LETZTE_ANMELDUNG." e on true
                           where a.veranstaltung_id = veranstaltung.id and e.status in ('angemeldet', 'teilgenommen'))::integer as belegt")
            ->selectRaw('(select count(*) from veranstaltung_anmeldung a join lateral '.self::LETZTE_ANMELDUNG." e on true
                           where a.veranstaltung_id = veranstaltung.id and e.status = 'warteliste')::integer as warteliste")
            ->selectRaw('(select count(*) from dienst d where d.veranstaltung_id = veranstaltung.id and not d.gestrichen)::integer as dienste')
            ->selectRaw('(select coalesce(sum(greatest(d.benoetigt - '.self::BESETZT.', 0)), 0)
                            from dienst d where d.veranstaltung_id = veranstaltung.id and not d.gestrichen)::integer as dienste_offen')
            ->leftJoinSub(Partner::zumStichtag($stichtag), 'p', 'p.id', '=', 'veranstaltung.verantwortlich_id');

        return self::query()->fromSub($innen, 'veranstaltung');
    }

    protected function casts(): array
    {
        return [
            'verantwortlich_id' => 'integer', 'teilnehmergrenze' => 'integer', 'abgesagt' => 'boolean',
            'anmeldung_erforderlich' => 'boolean', 'belegt' => 'integer', 'warteliste' => 'integer',
            'dienste' => 'integer', 'dienste_offen' => 'integer', 'projekt_id' => 'integer', 'gruppe_id' => 'integer',
        ];
    }
}
