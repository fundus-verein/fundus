<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Nur zum Anzeigen (Reiter Kassenbuch › Belege). Geschrieben wird ausschließlich über
 * App\Kassenbuch\Belege, damit Belegnummer, Vier-Augen-Prüfung und Protokoll zusammenpassen.
 *
 * @property int $id
 * @property int $geschaeftsjahr_id
 * @property string $belegnummer
 * @property string $belegart
 * @property string $art
 * @property string $belegdatum
 * @property string|null $aussteller
 * @property string|null $betrag
 * @property int|null $dokument_id
 * @property string|null $ablageort
 * @property string|null $rechnungsnummer
 * @property string|null $zahlungsreferenz
 * @property string|null $bezahlt_am
 * @property int|null $bezahlt_von
 * @property string|null $beschreibung
 * @property string|null $iban_verschluesselt
 * @property string|null $iban_suchwert
 * @property string|null $eigenbeleg_begruendung
 * @property bool $ohne_zweitfreigabe
 * @property int|null $bestaetigt_von
 * @property int|null $angelegt_von
 * @property string|null $storniert_am
 * @property string|null $storno_grund
 * @property int|null $ersetzt_durch
 * @property string|null $ersetzt_durch_nummer
 * @property string|null $buchungen
 * @property int|null $einzige_buchung_id
 * @property int|null $version_id
 * @property string $zustand
 */
final class Beleg extends Model
{
    public const UNBESTAETIGT = 'Bestätigung fehlt';

    public const OFFEN = 'ohne Buchung';

    /** Ohne Buchung, aber von der Kasse als bezahlt gekennzeichnet, z. B. nach dem GiroCode (10.6.2); der Kontoumsatz fehlt noch */
    public const UEBERWIESEN = 'überwiesen';

    public const VERKNUEPFT = 'verknüpft';

    public const STORNIERT = 'storniert';

    /** Nach „Buchung stornieren und neu erfassen“ durch einen neuen Beleg zum selben Dokument ersetzt (10.6, 11.7) */
    public const ERSETZT = 'ersetzt';

    protected $table = 'beleg';

    public $timestamps = false;

    /**
     * Belege mit abgeleiteten Angaben für die Liste:
     *  - buchungen: Nummern der verknüpften Buchungen
     *  - version_id: neueste Dateiversion (für den Link zum Ansehen)
     *  - zustand: storniert, ersetzt (mit ersetzt_durch_nummer), Bestätigung fehlt (Eigenbeleg), ohne Buchung, überwiesen, verknüpft
     *
     * @return Builder<self>
     */
    public static function liste(): Builder
    {
        return self::query()
            ->select('beleg.*')
            ->selectRaw('(select a.bezeichnung from belegart a where a.schluessel = beleg.belegart) as art')
            ->selectRaw("(select string_agg('Nr. ' || v.buchung_id, ', ' order by v.buchung_id)
                            from belegverknuepfung v where v.beleg_id = beleg.id) as buchungen")
            ->selectRaw('(select min(v.buchung_id) from belegverknuepfung v where v.beleg_id = beleg.id having count(*) = 1) as einzige_buchung_id')
            ->selectRaw('(select v.id from dokument_version v where v.dokument_id = beleg.dokument_id order by v.nummer desc limit 1) as version_id')
            ->selectRaw('(select n.belegnummer from beleg n where n.id = beleg.ersetzt_durch) as ersetzt_durch_nummer')
            ->selectRaw('case when beleg.storniert_am is not null then ?
                              when beleg.ersetzt_durch is not null then ?
                              when beleg.belegart = ? and not beleg.ohne_zweitfreigabe and beleg.bestaetigt_von is null then ?
                              when not exists (select 1 from belegverknuepfung v where v.beleg_id = beleg.id) then
                                   case when beleg.bezahlt_am is null then ? else ? end
                              else ? end as zustand',
                [self::STORNIERT, self::ERSETZT, 'eigenbeleg', self::UNBESTAETIGT, self::OFFEN, self::UEBERWIESEN, self::VERKNUEPFT]);
    }

    protected function casts(): array
    {
        return ['ohne_zweitfreigabe' => 'boolean', 'version_id' => 'integer', 'einzige_buchung_id' => 'integer'];
    }
}
