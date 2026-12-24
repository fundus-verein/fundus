<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Nur zum Anzeigen (Post & Dokumente › Eingang und Ablage). Geschrieben wird ausschließlich über
 * App\Dokumente\Dokumente, damit Prüfsumme, Ablage und Protokoll-Kontext zusammenpassen.
 *
 * @property int $id
 * @property string $titel
 * @property string|null $dokumentklasse
 * @property string|null $art
 * @property list<array{schluessel: string, bezeichnung: string, ordnung: bool}>|null $weitere_klassen
 * @property string|null $mail_absender
 * @property bool $ist_mail
 * @property int|null $seiten
 * @property string|null $klasse_fest
 * @property string $eingangsweg
 * @property string $eingangsdatum
 * @property string $status
 * @property int $versionen
 * @property int $letzte_version_id
 * @property bool $sichtkontrolle_offen
 * @property bool $hat_bezug
 * @property bool $ist_pdf
 * @property bool $ist_lesbar
 * @property string|null $stapel_stand
 * @property bool $kennwort_noetig
 * @property string|null $bezuege
 * @property int|null $einziger_partner_id
 * @property int|null $beleg_id
 * @property string|null $belegnummer
 * @property string|null $passende_belegart
 * @property bool $offen
 * @property bool $im_eingang_loeschbar
 * @property string|null $vorschlag
 * @property int|null $vorschlag_teile
 * @property int|null $stapel_teile
 * @property int|null $stapel_teile_eingeordnet
 * @property string|null $erkennung
 * @property array{id: int, status: string, begonnen: ?string, fehler: ?string, platz: ?int, fertig: ?int, gesamt: ?int, schritt: ?string, lebenszeichen: ?string}|null $ki_auftrag
 * @property array{laeuft: ?bool, fehler: ?string, naechster: ?string, gelesen: ?bool, offen: ?bool}|null $ki_vorschlag
 * @property bool $ki_neu
 */
final class Dokument extends Model
{
    protected $table = 'dokument';

    public $timestamps = false;

    /** Scan, dessen neueste Version noch niemand gegen das Papier geprüft hat (ersetzendes Scannen, 11.7) */
    public const SICHTKONTROLLE_OFFEN = "dokument.eingangsweg = 'Scan' and exists (select 1 from dokument_version v where v.dokument_id = dokument.id
                            and v.sichtkontrolle_von is null
                            and v.nummer = (select max(nummer) from dokument_version w where w.dokument_id = dokument.id))";

    /** Neueste Version braucht ein Kennwort (für Filter und Startseite) */
    public const string KENNWORT_NOETIG = 'exists (select 1 from dokument_pdfschutz s join dokument_version v on v.id = s.dokument_version_id
                            where v.dokument_id = dokument.id and v.nummer = (select max(nummer) from dokument_version w where w.dokument_id = dokument.id))';

    /**
     * Ist an dem Dokument noch etwas zu tun? Dann steht es in der Dokumentliste, sonst gilt es als erledigt und ist
     * dort zunächst ausgeblendet (Fachkonzept 11.7, 23.11.2026). Offen ist es,
     * solange eins davon fehlt:
     * - eine Dokumentklasse (Status „neu“, steht im Eingang),
     * - die Sichtkontrolle des Scans oder das Kennwort einer geschützten PDF,
     * - der Beleg bei Rechnung, E-Rechnung, Quittung und Kontoauszug: Sie werden immer gebucht (10.6). Vertrag, Bescheid
     *   und Bankmitteilung können Beleg werden, müssen aber nicht. Ein eingelesener Kontoauszug (camt) ist schon über
     *   seine Umsätze im Kassenbuch und braucht keinen eigenen Beleg,
     * - bei einer Beitrittserklärung der Bezug zu einem Partner (aufgenommen oder zugeordnet).
     *
     * Abgeleitet statt gespeichert: Es gibt keinen Status, den jemand vergessen kann (11.8: erledigt ist ein Dokument,
     * wenn nichts mehr daraus offen ist).
     */
    /**
     * Darf das Dokument im Eingang gelöscht werden (11.7, 23.11.2026)? Nur für die Oberfläche (Knopf zeigen, Auswahl
     * erlauben); verbindlich prüft die Datenbank in dokument_eingang_loeschen, das denselben Sperrgrund liest, und Fremdschlüssel
     * halten alles Übrige fest. Auch E-Mails gehen, ein ungeprüfter Partner-Vorschlag sperrt nicht (E-49).
     */
    public const string IM_EINGANG_LOESCHBAR = 'fundus.dokument_eingang_sperrgrund(dokument.id) is null';

    /** Arten, die immer einen Beleg brauchen (10.6); dieselbe Liste steht in OFFEN */
    public const array BELEGPFLICHTIG = ['rechnung', 'e_rechnung', 'quittung', 'kontoauszug'];

    public const string OFFEN = "(dokument.status = 'neu'
                            or (".self::SICHTKONTROLLE_OFFEN.')
                            or ('.self::KENNWORT_NOETIG.")
                            or (dokument.dokumentklasse in ('rechnung', 'e_rechnung', 'quittung', 'kontoauszug')
                                and not exists (select 1 from beleg g where g.dokument_id = dokument.id and g.storniert_am is null)
                                and not exists (select 1 from kontoauszug k where k.dokument_id = dokument.id))
                            or (dokument.dokumentklasse = 'beitrittserklaerung'
                                and not exists (select 1 from dokument_bezug b where b.dokument_id = dokument.id)))";

    /** @return Builder<self> */
    public static function liste(): Builder
    {
        return self::query()
            ->select('dokument.*')
            ->selectRaw('(select a.bezeichnung from dokumentklasse a where a.schluessel = dokument.dokumentklasse) as art')
            // Weitere Klassen als Plaketten neben der Hauptklasse (18.12.2026, Entscheidung „Mehrere Klassen je Dokument“);
            // Ordnungsklassen sind reine Schlagworte ohne Recht und Frist
            ->selectRaw("(select json_agg(json_build_object('schluessel', a.schluessel, 'bezeichnung', a.bezeichnung, 'ordnung', a.nur_ordnung)
                                          order by a.nur_ordnung, a.reihenfolge)
                            from dokument_klasse k join dokumentklasse a on a.schluessel = k.dokumentklasse
                           where k.dokument_id = dokument.id) as weitere_klassen")
            // Herkunft im Eingang (18.12.2026): bei einer Mail und ihren Anhängen der Absender
            ->selectRaw("(select coalesce(nullif(m.absender_name, ''), m.absender_adresse) from eingangsmail m
                           where m.dokument_id = dokument.id
                              or m.id = (select x.eingangsmail_id from eingangsmail_anlage x where x.dokument_id = dokument.id)) as mail_absender")
            ->selectRaw('exists (select 1 from eingangsmail m where m.dokument_id = dokument.id) as ist_mail')
            ->selectRaw('(select count(*) from dokument_version v where v.dokument_id = dokument.id) as versionen')
            ->selectRaw('(select v.id from dokument_version v where v.dokument_id = dokument.id order by v.nummer desc limit 1) as letzte_version_id')
            // Seiten der neuesten Version (Spalte „Seiten“, 23.11.2026); 0 = ließ sich nicht zählen
            ->selectRaw('(select v.seitenzahl from dokument_version v where v.dokument_id = dokument.id order by v.nummer desc limit 1) as seiten')
            // Warum die Klasse feststeht, oder NULL (Datenbankfunktion dokument_klasse_fest, 23.11.2026)
            ->selectRaw('fundus.dokument_klasse_fest(dokument.id) as klasse_fest')
            // Nur bei Papier (Scan) ist eine Sichtkontrolle nötig (ersetzendes Scannen, 11.7)
            ->selectRaw('('.self::SICHTKONTROLLE_OFFEN.') as sichtkontrolle_offen')
            // Kann es ein Stapel sein (neueste Version ist eine PDF)? Und wie weit ist das Aufteilen (11.7):
            // „offen“ = gelesen, noch nicht übernommen; „aufgeteilt“ = Teildokumente sind angelegt
            ->selectRaw("exists (select 1 from dokument_version v where v.dokument_id = dokument.id and v.mime = 'application/pdf'
                            and v.nummer = (select max(nummer) from dokument_version w where w.dokument_id = dokument.id)) as ist_pdf")
            // Liest „Eingang bearbeiten“ die neueste Version (PDF, Bild, XML)?
            ->selectRaw("exists (select 1 from dokument_version v where v.dokument_id = dokument.id and v.mime in ('application/pdf', 'image/png', 'image/jpeg', 'application/xml', 'text/xml')
                            and v.nummer = (select max(nummer) from dokument_version w where w.dokument_id = dokument.id)) as ist_lesbar")
            // Neueste Version ist eine PDF mit Öffnungskennwort, das Fundus nicht kannte (11.7): Kennwort eingeben
            ->selectRaw('('.self::KENNWORT_NOETIG.') as kennwort_noetig')
            ->selectRaw("(select case when s.uebernommen_am is null then 'offen' else 'aufgeteilt' end
                            from stapelanalyse s join dokument_version v on v.id = s.dokument_version_id
                           where v.dokument_id = dokument.id order by v.nummer desc limit 1) as stapel_stand")
            // Woran es hängt: Partner (Name heute), Mitgliedschaft, Antrag, Buchung, Inventar
            ->selectRaw('(select string_agg(('.self::BEZUG_ZIEL."), ', ' order by b.id)
                            from dokument_bezug b where b.dokument_id = dokument.id) as bezuege")
            // Betrifft es genau einen Partner (direkt oder über die Mitgliedschaft): dessen ID für den Link
            ->selectRaw('(select min(coalesce(b.partner_id, m.partner_id)) from dokument_bezug b
                            left join mitgliedschaft m on m.id = b.mitgliedschaft_id
                           where b.dokument_id = dokument.id
                          having count(distinct coalesce(b.partner_id, m.partner_id)) = 1) as einziger_partner_id')
            ->selectRaw('exists (select 1 from dokument_bezug b where b.dokument_id = dokument.id) as hat_bezug')
            // Schon als Beleg erfasst (gültig: nicht storniert, nicht ersetzt)? Dann Nummer und ID für den Link
            ->selectRaw('(select g.id from beleg g where g.dokument_id = dokument.id and g.storniert_am is null and g.ersetzt_durch is null) as beleg_id')
            ->selectRaw('(select g.belegnummer from beleg g where g.dokument_id = dokument.id and g.storniert_am is null and g.ersetzt_durch is null) as belegnummer')
            // Belegart, die zu dieser Dokumentklasse gehört (Rechnung, Quittung, Kontoauszug …)
            ->selectRaw('(select a.schluessel from belegart a where a.dokumentklasse = dokument.dokumentklasse order by a.reihenfolge limit 1) as passende_belegart')
            ->selectRaw('('.self::OFFEN.') as offen')
            ->selectRaw('('.self::IM_EINGANG_LOESCHBAR.') as im_eingang_loeschbar')
            // Spalte „KI“ (11.9, 23.11.2026): jüngster Auftrag, Stand der Vorschläge, neuer Vorschlag
            ->selectRaw('('.self::KI_AUFTRAG.') as ki_auftrag')
            ->selectRaw('('.self::KI_VORSCHLAG.') as ki_vorschlag')
            ->selectRaw('('.self::KI_NEU.') as ki_neu');
    }

    /**
     * Woran ein Dokumentbezug (Alias b) hängt, als Text: Partner mit dem Namen von heute, Mitgliedschaft mit Nummer,
     * Antrag mit Nummer, Buchung mit laufender Nummer, Inventargegenstand mit Nummer und Bezeichnung (11.7).
     */
    public const string BEZUG_ZIEL = "coalesce(
                (select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = b.partner_id and n.gueltig @> current_date),
                (select o.name from organisationsname o where o.partner_id = b.partner_id and o.gueltig @> current_date),
                'Mitglied Nr. ' || (select m.mitgliedsnummer from mitgliedschaft m where m.id = b.mitgliedschaft_id),
                'Antrag ' || (select a.nummer from antrag a where a.id = b.antrag_id),
                'Buchung Nr. ' || b.buchung_id,
                'Inventar Nr. ' || (select i.inventarnummer || ' ' || i.bezeichnung from inventargegenstand i where i.id = b.inventargegenstand_id))";

    /** Jüngster KI-Auftrag (ki_auftrag) als JSON; bei „wartet“ mit dem Platz in der Warteschlange */
    public const string KI_AUFTRAG = "select json_build_object('id', k.id, 'status', k.status, 'begonnen', k.begonnen_am, 'fehler', k.fehler,
                'fertig', k.fortschritt_fertig, 'gesamt', k.fortschritt_gesamt, 'schritt', k.fortschritt_schritt, 'lebenszeichen', k.lebenszeichen_am,
                'platz', case when k.status = 'wartet' then (select count(*) from ki_auftrag w where w.status = 'wartet' and w.id <= k.id) end)
              from ki_auftrag k where k.dokument_id = dokument.id order by k.id desc limit 1";

    /**
     * Die Vorschläge zur neuesten Version, zusammengefasst als JSON: Liest gerade etwas (in_arbeit), welcher Fehler mit
     * welchem nächsten Versuch, ist etwas gelesen, und liegt ein fertiger Vorschlag, den noch niemand übernommen hat?
     * Quellen: Belegvorschlag (am Dokument oder, bei einem Teil eines Stapels, an den Seiten des Stapels),
     * Aufnahmevorschlag, Eingangserkennung (offen, solange die Aufteilung nicht übernommen ist).
     */
    public const string KI_VORSCHLAG = "select json_build_object('laeuft', bool_or(x.status = 'in_arbeit'),
                'fehler', max(x.fehler) filter (where x.status = 'fehler'), 'naechster', min(x.naechster_versuch) filter (where x.status = 'fehler'),
                'gelesen', bool_or(x.status = 'fertig'), 'offen', bool_or(x.offen))
              from (
                select b.status, b.fehler, b.naechster_versuch, b.status = 'fertig' and b.ergebnis is null and b.felder is not null as offen
                  from ki_vorschlag b
                 where b.art = 'beleg' and b.dokument_version_id = (select v.id from dokument_version v where v.dokument_id = dokument.id order by v.nummer desc limit 1)
                union all
                select b.status, b.fehler, b.naechster_versuch, b.status = 'fertig' and b.ergebnis is null and b.felder is not null
                  from ki_vorschlag b join dokument_teil t on t.quelle_version_id = b.dokument_version_id and t.seiten = b.seiten
                 where b.art = 'beleg' and t.dokument_id = dokument.id
                union all
                select a.status, a.fehler, a.naechster_versuch, a.status = 'fertig' and a.ergebnis is null and a.felder is not null
                  from ki_vorschlag a
                 where a.art = 'aufnahme' and a.dokument_version_id = (select v.id from dokument_version v where v.dokument_id = dokument.id order by v.nummer desc limit 1)
                union all
                select e.status, e.fehler, e.naechster_versuch,
                       e.status = 'fertig' and exists (select 1 from stapelanalyse s where s.dokument_version_id = e.dokument_version_id and s.uebernommen_am is null)
                  from eingangserkennung e
                 where e.dokument_version_id = (select v.id from dokument_version v where v.dokument_id = dokument.id order by v.nummer desc limit 1)
              ) x having count(*) > 0";

    /** Ein fertiger Lauf, nach dem noch niemand das Dokument geöffnet hat (23.11.2026, Entscheidung) */
    public const string KI_NEU = "exists (select 1 from ki_auftrag k where k.dokument_id = dokument.id and k.status = 'fertig' and k.gesehen_am is null)";

    /**
     * Zusatzspalten für den Reiter „Eingang“ (11.7, 11.9): was die Erkennung im Hintergrund vorschlägt, bevor ein Mensch
     * „Eingang bearbeiten“ öffnet. Die Art wählt Fundus wie Stapelplan::teile(): gewählte Art an der ersten Seite, sonst
     * die erste aus der Erkennungsregel, sonst der Vorschlag des Sprachmodells, sonst der der lernenden Erkennung. Bei
     * mehreren Teilen nur deren Zahl; bei einem Teil eines aufgeteilten Stapels der Vorschlag an seiner ersten Seite.
     *
     * @param  Builder<self>  $abfrage
     * @return Builder<self>
     */
    public static function mitVorschlag(Builder $abfrage): Builder
    {
        $version = '(select v.id from dokument_version v where v.dokument_id = dokument.id order by v.nummer desc limit 1)';
        $seiten = "stapelanalyse_seite s join stapelanalyse a on a.dokument_version_id = s.dokument_version_id and a.uebernommen_am is null
                   where s.dokument_version_id = {$version} and not s.ausgeschlossen";
        $erste = "(select %s from {$seiten} order by s.seite limit 1)";

        return $abfrage
            // Teile: jede Seite, die ein Dokument beginnt, und die erste Seite ohnehin
            ->selectRaw("(select nullif(count(*) filter (where s.beginnt_dokument or s.seite = (select min(t.seite) from stapelanalyse_seite t
                                     where t.dokument_version_id = s.dokument_version_id and not t.ausgeschlossen)), 0)
                            from {$seiten}) as vorschlag_teile")
            ->selectRaw('(select r.bezeichnung from dokumentklasse r where r.schluessel = coalesce('
                .sprintf($erste, 's.art_gewaehlt').", (select s.dokumentklasse from {$seiten} and s.dokumentklasse is not null order by s.seite limit 1), "
                .sprintf($erste, 's.ki_dokumentklasse').', '.sprintf($erste, 's.gelernt_dokumentklasse').', '
                // Ein Teil eines aufgeteilten Stapels: der Vorschlag an seiner ersten Seite im Stapel
                .'(select coalesce(s.art_gewaehlt, s.dokumentklasse, s.ki_dokumentklasse, s.gelernt_dokumentklasse)
                     from dokument_teil t join stapelanalyse_seite s on s.dokument_version_id = t.quelle_version_id and s.seite = t.seiten[1]
                    where t.dokument_id = dokument.id))) as vorschlag')
            ->selectRaw("(select e.status from eingangserkennung e where e.dokument_version_id = {$version}) as erkennung")
            // Aufgeteilter Stapel, der im Eingang wartet, bis alle Teile eingeordnet sind (26.11.2026, Entscheidung)
            ->selectRaw('(select count(*) from dokument_teil t join dokument_version v on v.id = t.quelle_version_id
                           where v.dokument_id = dokument.id) as stapel_teile')
            ->selectRaw("(select count(*) from dokument_teil t join dokument_version v on v.id = t.quelle_version_id
                           join dokument d on d.id = t.dokument_id where v.dokument_id = dokument.id and d.status <> 'neu') as stapel_teile_eingeordnet");
    }

    protected function casts(): array
    {
        return ['sichtkontrolle_offen' => 'boolean', 'hat_bezug' => 'boolean', 'offen' => 'boolean', 'vorschlag_teile' => 'integer', 'stapel_teile' => 'integer', 'stapel_teile_eingeordnet' => 'integer', 'ist_pdf' => 'boolean', 'ist_lesbar' => 'boolean', 'versionen' => 'integer', 'seiten' => 'integer', 'letzte_version_id' => 'integer',
            'einziger_partner_id' => 'integer', 'beleg_id' => 'integer', 'im_eingang_loeschbar' => 'boolean',
            'ki_auftrag' => 'array', 'ki_vorschlag' => 'array', 'ki_neu' => 'boolean', 'weitere_klassen' => 'array', 'ist_mail' => 'boolean'];
    }
}
