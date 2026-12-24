<?php

declare(strict_types=1);

namespace App\Models;

use App\Kassenbuch\Belege;
use App\Support\Anzeige;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Nur zum Anzeigen (Reiter Kassenbuch › Kassenbuch). Geschrieben wird ausschließlich über
 * App\Kassenbuch\Buchungen.
 *
 * @property int $id
 * @property int $geschaeftsjahr_id
 * @property string $buchungsdatum
 * @property string $buchungsart
 * @property string $buchungstext
 * @property string $status
 * @property int|null $vorjahreskorrektur_von
 * @property string|null $betrag
 * @property string|null $konten
 * @property string|null $sphaeren
 * @property string|null $belege
 * @property string|null $beleg_anzeige
 * @property bool $beleg_fehlt
 * @property bool $hat_anlagen nur aus liste()
 * @property int|null $einziger_beleg_id
 * @property string|null $festgeschrieben_am
 * @property int|null $storno_von
 * @property int|null $storniert_durch
 * @property string|null $belegbetrag
 * @property string|null $beschreibung
 * @property string|null $gleiche_belegdatei
 */
final class Buchung extends Model
{
    protected $table = 'buchung';

    public $timestamps = false;

    /**
     * Buchungen mit abgeleiteten Angaben für die Liste:
     *  - betrag: Summe der Umsätze; bei einer Verrechnung (ohne Geldfluss) die Summe der Zugänge,
     *    bei einem Storno die Summe seiner Zeilen (das Gegenstück der stornierten Buchung)
     *  - konten: beteiligte Geldkonten
     *  - sphaeren: Sphären der Zeilen
     *  - belege: Nummern der verknüpften, nicht stornierten Belege
     *  - beleg_fehlt: kein gültiger Beleg, also nicht festschreibbar (I18, gleiche Regel wie der
     *    Trigger buchung_belegpflicht)
     *
     * @return Builder<self>
     */
    public static function liste(): Builder
    {
        return self::query()
            ->select('buchung.*')
            ->selectRaw(
                "case when buchung.buchungsart = 'Storno'
                      then (select sum(z.betrag) from buchung_zeile z where z.buchung_id = buchung.id)
                      when buchung.buchungsart = 'Verrechnung'
                      then (select sum(z.betrag) from buchung_zeile z where z.buchung_id = buchung.id and z.betrag > 0)
                      else (select sum(u.betrag) from buchung_kontoumsatz bk join kontoumsatz u on u.id = bk.kontoumsatz_id
                             where bk.buchung_id = buchung.id)
                 end as betrag",
            )
            ->selectRaw(
                "(select string_agg(distinct coalesce(
                        (select z.bezeichnung from geldkonto_zustand z where z.geldkonto_id = u.geldkonto_id and z.gueltig @> u.buchungstag),
                        '?'), ', ')
                    from buchung_kontoumsatz bk join kontoumsatz u on u.id = bk.kontoumsatz_id
                   where bk.buchung_id = buchung.id) as konten",
            )
            ->selectRaw(
                "(select string_agg(distinct s.bezeichnung, ', ')
                    from buchung_zeile z join sphaere s on s.schluessel = z.sphaere
                   where z.buchung_id = buchung.id) as sphaeren",
            )
            ->selectRaw(
                "(select string_agg(g.belegnummer, ', ' order by g.belegnummer)
                    from belegverknuepfung v join beleg g on g.id = v.beleg_id
                   where v.buchung_id = buchung.id and g.storniert_am is null) as belege",
            )
            // Für den Tooltip: jeder Beleg mit Art, Aussteller, Datum und Betrag, eine Zeile je Beleg
            ->selectRaw(
                '(select string_agg('.Belege::ANZEIGE_SQL.", E'\\n' order by g.belegnummer)
                    from belegverknuepfung v join beleg g on g.id = v.beleg_id join belegart a on a.schluessel = g.belegart
                   where v.buchung_id = buchung.id and g.storniert_am is null) as beleg_anzeige",
            )
            // Genau ein Beleg: dessen ID, damit die Spalte direkt dorthin verlinken kann
            ->selectRaw(
                '(select min(v.beleg_id) from belegverknuepfung v join beleg g on g.id = v.beleg_id
                   where v.buchung_id = buchung.id and g.storniert_am is null
                  having count(*) = 1) as einziger_beleg_id',
            )
            // Summe der Belegbeträge zum Vergleich mit der Buchung (23.11.2026, nur Hinweis, keine Sperre):
            // nur Belege mit Betrag, die allein an dieser Buchung hängen; ein Kontoauszug für viele Buchungen zählt nicht
            ->selectRaw(
                "case when buchung.buchungsart = 'Einnahme/Ausgabe' then
                   (select sum(abs(g.betrag)) from belegverknuepfung v join beleg g on g.id = v.beleg_id
                     where v.buchung_id = buchung.id and g.storniert_am is null and g.betrag is not null
                       and not exists (select 1 from belegverknuepfung w where w.beleg_id = g.id and w.buchung_id <> buchung.id))
                 end as belegbetrag",
            )
            // Belege dieser Buchung mit byte-gleicher Datei (gleicher SHA-256, 24.11.2026), z. B. „2027-0012 und 2027-0013“:
            // dieselbe Rechnung zweimal hochgeladen. Nur ein Hinweis; an einer festgeschriebenen Buchung erklärt man es in den
            // Informationen zur Buchung
            ->selectRaw(
                "(select string_agg(g1.belegnummer || ' und ' || g2.belegnummer, ', ' order by g1.belegnummer, g2.belegnummer)
                    from belegverknuepfung v1 join beleg g1 on g1.id = v1.beleg_id
                    join belegverknuepfung v2 on v2.buchung_id = v1.buchung_id
                    join beleg g2 on g2.id = v2.beleg_id and g2.id > g1.id
                   where v1.buchung_id = buchung.id and g1.storniert_am is null and g2.storniert_am is null
                     and exists (select 1 from dokument_version a join dokument_version b on b.sha256 = a.sha256
                                  where a.dokument_id = g1.dokument_id and b.dokument_id = g2.dokument_id)) as gleiche_belegdatei",
            )
            ->selectRaw(self::BELEG_FEHLT.' as beleg_fehlt')
            ->selectRaw('exists (select 1 from dokument_bezug d where d.buchung_id = buchung.id) as hat_anlagen')
            ->selectRaw('(select s.id from buchung s where s.storno_von = buchung.id) as storniert_durch');
    }

    /**
     * Hinweis, wenn die Belege einen anderen Betrag ausweisen als die Buchung (nur aus liste(), sonst null).
     * Das Festschreiben sperrt er nicht: Skonto, Gebühren oder Teilzahlungen sind erlaubt, gehören aber
     * erklärt (GoBD, Belegprinzip). Verglichen wird ohne Vorzeichen, eine Rechnung über 50 € passt zu −50 €.
     */
    public function belegabweichung(): ?string
    {
        $beleg = $this->getAttribute('belegbetrag');
        if ($beleg === null || $this->betrag === null) {
            return null;
        }
        // in Cent rechnen: Beträge kommen als Dezimaltext aus PostgreSQL (numeric)
        $belegCent = (int) round(abs((float) $beleg) * 100);
        $buchungCent = (int) round(abs((float) $this->betrag) * 100);
        if ($belegCent === $buchungCent) {
            return null;
        }

        return 'Belege '.Anzeige::euro($belegCent / 100).', Buchung '.Anzeige::euro($buchungCent / 100).': '
            .Anzeige::euro(abs($belegCent - $buchungCent) / 100).' Abweichung. Bitte im Buchungstext erklären, z. B. Skonto oder Gebühr.';
    }

    /** Hinweis, wenn zwei Belege der Buchung dieselbe Datei haben (nur aus liste(), sonst null) */
    public function gleicheBelegdatei(): ?string
    {
        $paare = $this->getAttribute('gleiche_belegdatei');

        return $paare === null ? null : 'Gleiche Datei: Beleg '.str_replace(', ', '; Beleg ', (string) $paare).'.';
    }

    /** SQL-Bedingung: Die Buchung hat keinen gültigen Beleg (I18) */
    public const BELEG_FEHLT = "not exists (select 1 from belegverknuepfung v join beleg g on g.id = v.beleg_id
                   where v.buchung_id = buchung.id and g.storniert_am is null
                     and (g.belegart <> 'eigenbeleg' or g.ohne_zweitfreigabe or g.bestaetigt_von is not null))";

    protected function casts(): array
    {
        return ['beleg_fehlt' => 'boolean', 'hat_anlagen' => 'boolean', 'einziger_beleg_id' => 'integer', 'storniert_durch' => 'integer', 'storno_von' => 'integer'];
    }
}
