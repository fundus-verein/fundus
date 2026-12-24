<?php

declare(strict_types=1);

namespace App\Portal;

use App\Kommunikation\Anhaenge;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Recht;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * PDF-Dateien, die der Verein im Mitgliederportal bereitstellt (Fachkonzept 15.2; 25.11.2026). Es sind Dokumente der
 * Ablage; das Portal zeigt immer die neueste Version. Dokumente zu einer Person kommen nicht hinein, damit niemand
 * versehentlich den Brief eines Mitglieds an alle veröffentlicht.
 */
final class Portaldateien
{
    public function __construct(private readonly Anhaenge $anhaenge) {}

    /** @param  list<int>  $hochgeladen  im Dialog selbst hochgeladen, darum ohne Sichtprüfung */
    public function veroeffentlichen(int $dokumentId, string $titel, ?string $beschreibung, bool $nurMitglieder, string $ab, ?string $bis, array $hochgeladen = []): int
    {
        $user = $this->darf();
        self::zeitraumPruefen($ab, $bis);
        $version = $this->anhaenge->pruefen([$dokumentId], $user, $hochgeladen, now()->toDateString())[0] ?? null;
        if ($version === null || $version->mime !== Anhaenge::PDF) {
            throw new \DomainException('Im Portal gibt es nur PDF-Dateien.');
        }
        if (DB::table('dokument_bezug')->where('dokument_id', $dokumentId)->where(fn ($q) => $q->whereNotNull('partner_id')->orWhereNotNull('mitgliedschaft_id'))->exists()) {
            throw new \DomainException('Dieses Dokument gehört zu einer Person und kommt nicht ins Portal.');
        }

        return DB::transaction(function () use ($dokumentId, $titel, $beschreibung, $nurMitglieder, $ab, $bis, $user): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Datei im Portal veröffentlichen', bezug: 'dokument:'.$dokumentId);

            return (int) DB::table('portal_datei')->insertGetId(['dokument_id' => $dokumentId, 'titel' => trim($titel), 'beschreibung' => blank($beschreibung) ? null : trim((string) $beschreibung),
                'nur_mitglieder' => $nurMitglieder, 'sichtbar' => self::zeitraum($ab, $bis), 'angelegt_von' => $user]);
        });
    }

    public function aendern(int $id, string $titel, ?string $beschreibung, bool $nurMitglieder, string $ab, ?string $bis): void
    {
        $this->darf();
        self::zeitraumPruefen($ab, $bis);
        DB::transaction(function () use ($id, $titel, $beschreibung, $nurMitglieder, $ab, $bis): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Datei im Portal ändern', bezug: 'portal_datei:'.$id);
            DB::table('portal_datei')->where('id', $id)->update(['titel' => trim($titel), 'beschreibung' => blank($beschreibung) ? null : trim((string) $beschreibung),
                'nur_mitglieder' => $nurMitglieder, 'sichtbar' => self::zeitraum($ab, $bis)]);
        });
    }

    /** Ab sofort nicht mehr zeigen; der Eintrag bleibt als Nachweis */
    public function zurueckziehen(int $id): void
    {
        $this->darf();
        DB::transaction(function () use ($id): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Datei im Portal zurückziehen', bezug: 'portal_datei:'.$id);
            DB::update('update portal_datei set sichtbar = daterange(least(lower(sichtbar), ?::date), ?::date) where id = ? and (upper_inf(sichtbar) or upper(sichtbar) > ?::date)',
                [now()->toDateString(), now()->toDateString(), $id, now()->toDateString()]);
        });
    }

    /** @return list<\stdClass> alle Einträge für die Verwaltung, mit ab, bis (letzter Tag) und stand */
    public function liste(string $heute): array
    {
        return array_values(DB::select(
            "select p.*, d.titel as dokument, lower(p.sichtbar)::text as ab, (upper(p.sichtbar) - 1)::text as bis, (select max(v.id) from dokument_version v where v.dokument_id = p.dokument_id) as version_id,
                    case when p.sichtbar @> ?::date then 'sichtbar' when lower(p.sichtbar) > ?::date then 'geplant' else 'beendet' end as stand
               from portal_datei p join dokument d on d.id = p.dokument_id order by p.id desc", [$heute, $heute]));
    }

    /** @return list<\stdClass> was diese Person heute im Portal sieht */
    public function fuer(int $partnerId, string $heute): array
    {
        return array_values(DB::select(
            "select p.id, p.titel, p.beschreibung, lower(p.sichtbar)::text as ab, v.sha256, v.dateiname, v.groesse
               from portal_datei p
               join lateral (select w.sha256, w.dateiname, w.groesse, w.mime from dokument_version w where w.dokument_id = p.dokument_id order by w.nummer desc limit 1) v on v.mime = 'application/pdf'
              where p.sichtbar @> ?::date and (not p.nur_mitglieder or ist_mitglied(?, ?::date))
              order by lower(p.sichtbar) desc, p.id desc", [$heute, $partnerId, $heute]));
    }

    private static function zeitraum(string $ab, ?string $bis): string
    {
        return '['.$ab.','.($bis === null ? '' : date('Y-m-d', (int) strtotime($bis.' +1 day'))).')';
    }

    private static function zeitraumPruefen(string $ab, ?string $bis): void
    {
        if ($bis !== null && $bis < $ab) {
            throw new \DomainException('Das Ende liegt vor dem Beginn.');
        }
    }

    private function darf(): int
    {
        if (! Gate::allows(Recht::Rundmail->value)) {
            throw new \DomainException('Dafür fehlt das Recht, Nachrichten an alle zu senden.');
        }

        return (int) Auth::id();
    }
}
