<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Nur zum Anzeigen (Post & Dokumente › Eingang › E-Mails). Geschrieben wird über App\Postfach\Postfachabruf
 * (Eingang) und App\Postfach\Eingangsmails (Zuordnung zum Partner).
 *
 * @property int $id
 * @property int $dokument_id
 * @property string $message_id
 * @property string|null $absender_adresse
 * @property string|null $absender_name
 * @property string $betreff
 * @property string|null $gesendet_am
 * @property string $empfangen_am
 * @property int|null $partner_id
 * @property string|null $partner_quelle
 * @property string|null $partner_geprueft_am
 * @property string $art
 * @property int|null $nachricht_id
 * @property string|null $partner_name
 * @property int $anhaenge
 * @property int $anhaenge_abgelegt
 * @property int $version_id
 * @property int|null $pdf_anhang_id
 * @property bool|null $pdf_anhang_offen
 */
final class Eingangsmail extends Model
{
    protected $table = 'eingangsmail';

    public $timestamps = false;

    /** @return Builder<self> */
    public static function liste(): Builder
    {
        return self::query()
            ->select('eingangsmail.*')
            ->selectRaw("coalesce(
                    (select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = eingangsmail.partner_id and n.gueltig @> current_date),
                    (select o.name from organisationsname o where o.partner_id = eingangsmail.partner_id and o.gueltig @> current_date)
                 ) as partner_name")
            ->selectRaw('(select count(*) from eingangsmail_anlage a where a.eingangsmail_id = eingangsmail.id) as anhaenge')
            ->selectRaw('(select count(*) from eingangsmail_anlage a where a.eingangsmail_id = eingangsmail.id and a.dokument_id is not null) as anhaenge_abgelegt')
            // Die .eml hat genau eine Version; der Download läuft über die Dokumentversion
            ->selectRaw('(select v.id from dokument_version v where v.dokument_id = eingangsmail.dokument_id order by v.nummer limit 1) as version_id')
            // Genau ein PDF-Anhang als eigenes Dokument (meist die Rechnung): „Anhang einordnen“ in der Zeile (28.11.2026)
            ->selectRaw('('.self::PDF_ANHANG.') as pdf_anhang_id')
            ->selectRaw('(select '.Dokument::OFFEN.' from dokument where dokument.id = ('.self::PDF_ANHANG.')) as pdf_anhang_offen');
    }

    /** Das Dokument des einzigen abgelegten PDF-Anhangs der Mail, sonst NULL (keiner oder mehrere) */
    private const string PDF_ANHANG = "select min(a.dokument_id) from eingangsmail_anlage a
        where a.eingangsmail_id = eingangsmail.id and a.dokument_id is not null and a.mime = 'application/pdf' having count(*) = 1";

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['pdf_anhang_offen' => 'boolean'];
    }
}
