<?php

declare(strict_types=1);

namespace App\Models;

use App\Datenschutz\Verarbeitungssperren;
use App\Support\Suche\Suchmuster;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Nur zum Anzeigen (Partnerliste der Oberfläche). Geschrieben wird ausschließlich über
 * App\Partner\Partnerverwaltung, damit Zeitreihen und Protokoll-Kontext stimmen.
 *
 * zumStichtag() liefert je Partner die Werte, die an einem Tag galten: Anzeigename, Ort der
 * geltenden Anschrift (partner_anschrift: Post- vor Wohn- vor Rechnungsanschrift), erste E-Mail-Adresse.
 *
 * @property int $id
 * @property int $partnernummer
 * @property string $typ
 * @property string|null $anzeigename
 * @property string|null $sortiername
 * @property string|null $ort
 * @property string|null $strasse
 * @property string|null $telefon
 * @property string|null $email
 * @property string|null $sterbedatum
 */
final class Partner extends Model
{
    protected $table = 'partner';

    public $timestamps = false;

    /** @return Builder<self> */
    public static function zumStichtag(string $stichtag): Builder
    {
        $tag = [$stichtag];

        return self::query()
            ->select('partner.*')
            // „Vorname Nachname“ bzw. Name der Organisation/Familie, sortiert wird nach Nachname: aus der Stichtagsfunktion
            // partner_name_am (E-53), per lateral join, damit der Planer sie einsetzt (so schnell wie ausgeschrieben)
            ->leftJoinLateral(DB::query()->fromRaw('partner_name_am(partner.id, ?::date)', [$stichtag]), 'pn')
            ->addSelect(['pn.anzeigename', 'pn.sortiername'])
            ->selectRaw(
                "(select concat_ws(' ', a.plz, a.ort) from partner_anschrift(partner.id, ?::date) a where a.rang = 1) as ort",
                $tag,
            )
            ->selectRaw(
                '(select e.adresse from partner_email(partner.id, ?::date) e where e.rang = 1) as email',
                $tag,
            )
            ->selectRaw(
                '(select z.nummer from telefonnummer t join telefonnummer_zustand z on z.telefonnummer_id = t.id
                   where t.partner_id = partner.id and z.gueltig @> ?::date order by t.id limit 1) as telefon',
                $tag,
            )
            // Straße und Hausnummer derselben Anschrift wie „ort“
            ->selectRaw(
                "(select concat_ws(' ', a.strasse, a.hausnummer) from partner_anschrift(partner.id, ?::date) a where a.rang = 1) as strasse",
                $tag,
            )
            ->selectRaw(
                '(select d.sterbedatum::text from personendaten d where d.partner_id = partner.id and d.gueltig @> ?::date) as sterbedatum',
                $tag,
            );
    }

    /**
     * Ohne doppelt angelegte Partner, die in einem anderen aufgegangen sind (5.4.1)
     *
     * @param  Builder<self>  $abfrage
     * @return Builder<self>
     */
    public static function ohneUebernommene(Builder $abfrage): Builder
    {
        return $abfrage->whereRaw('not exists (select 1 from partner_zusammenfuehrung pz where pz.uebernommen_id = partner.id and pz.aufgehoben_am is null)');
    }

    /**
     * Was die Partnersuche je Partner durchsucht: alle Namen (auch frühere), Orte und Postleitzahlen, E-Mail-Adressen.
     * Als Unterabfrage mit der Spalte `wert` für Suchmuster::werteSql.
     */
    private const string SUCHWERTE = "select concat_ws(' ', n.vorname, n.nachname) as wert from personenname n where n.partner_id = partner.id
        union all select o.name from organisationsname o where o.partner_id = partner.id
        union all select concat_ws(' ', z.plz, z.ort) from anschrift a join anschrift_zustand z on z.anschrift_id = a.id where a.partner_id = partner.id
        union all select z.adresse from email_adresse e join email_adresse_zustand z on z.email_adresse_id = e.id where e.partner_id = partner.id";

    /**
     * Suche nach Name, Partnernummer, Ort oder E-Mail, unabhängig vom Stichtag (auch frühere Namen), in der
     * Suchsprache (V14, 6.12.2026): „müller“ findet Mueller, „M??er“ Maier und Meier, „müller; schmidt“ beide,
     * „müller -mannheim“ ohne Mannheim. Ähnlich Geschriebenes (Schmitt → Schmidt) kommt nachrangig dazu.
     * Die Partnernummer zählt nur ganz. $weitere: Partner, die schon anders gefunden wurden (Schnellsuche:
     * Mitgliedsnummer, IBAN); sie zählen als Treffer, Sperren und Zusammenführungen gelten auch für sie.
     *
     * @param  Builder<self>  $abfrage
     * @param  list<int>  $weitere
     * @return Builder<self>
     */
    public static function suche(Builder $abfrage, string $text, array $weitere = []): Builder
    {
        $text = trim($text);
        $abfrage = self::ohneUebernommene(Verarbeitungssperren::ausblenden($abfrage, 'partner.id'));
        $muster = Suchmuster::aus($text);
        if ($muster === null) {
            return $abfrage;
        }

        $abfrage->where(fn (Builder $q) => $q
            ->whereRaw('partner.partnernummer::text = ?', [$text])
            ->orWhereRaw(...$muster->werteSql(self::SUCHWERTE))
            ->when($weitere !== [], fn (Builder $oder) => $oder->orWhereIn('partner.id', $weitere)));
        // Genaue Treffer vor ähnlichen (6.12.2026)
        if ($muster->sucheAehnliche()) {
            [$exakt, $b] = $muster->werteSql(self::SUCHWERTE, aehnliche: false);
            $abfrage->orderByRaw("case when partner.partnernummer::text = ? or {$exakt} then 0 else 1 end", [$text, ...$b]);
        }

        return $abfrage;
    }

    /** Ist der Partner nur ähnlich gefunden (nicht genau)? Für den Hinweis „ähnlich“ in Trefferlisten. */
    public static function nurAehnlich(int $partnerId, string $text): bool
    {
        $muster = Suchmuster::aus($text);
        if ($muster === null || ! $muster->sucheAehnliche()) {
            return false;
        }
        [$exakt, $b] = $muster->werteSql(self::SUCHWERTE, aehnliche: false);

        return ! (bool) DB::scalar("select {$exakt} from partner where partner.id = ?", [...$b, $partnerId]);
    }
}
