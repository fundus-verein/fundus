<?php

declare(strict_types=1);

namespace App\Inventar;

use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Jährliche Bestandsbestätigung (Fachkonzept 10.15, Schalter inventar.bestandsbestaetigung):
 * Einmal im Jahr bestätigt jeder Leihnehmer (beim Beispielverein die Schule), dass die überlassenen
 * Gegenstände vorhanden sind. Fundus liefert die Liste zum Drucken; der unterschriebene Rücklauf
 * wird als Dokument abgelegt und die bestätigten Gegenstände als Momentaufnahme festgehalten.
 * Das ist der Nachweis für Kassenprüfung und Vermögensübersicht.
 *
 * Leihnehmer ist, wem am Stichtag ein Gegenstand „überlassen“ ist. Kurz Verliehenes (an Mitglieder)
 * gehört nicht dazu: Es kommt ohnehin bald zurück.
 */
final class Bestandsbestaetigungen
{
    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Dokumente $dokumente,
    ) {}

    public function eingeschaltet(string $stichtag): bool
    {
        return (bool) $this->parameter->wert('inventar.bestandsbestaetigung', $stichtag);
    }

    /**
     * Gegenstände, die dem Partner am Stichtag überlassen sind.
     *
     * @return list<\stdClass> id, inventarnummer, bezeichnung, standort, ab (seit), anschaffungswert
     */
    public function gegenstaende(int $partnerId, string $stichtag): array
    {
        return array_values(DB::select(
            'select a.id, a.inventarnummer, a.bezeichnung, a.anschaffungswert, z.standort, lower(z.gueltig)::text as ab
               from inventargegenstand a
               join inventargegenstand_zustand z on z.inventargegenstand_id = a.id
              where z.gueltig @> ?::date and z.verbleib = ? and z.partner_id = ?
              order by a.inventarnummer',
            [$stichtag, Verbleib::Ueberlassen->value, $partnerId],
        ));
    }

    /**
     * Alle Leihnehmer am Stichtag mit Anzahl der Gegenstände und der Bestätigung für das Jahr.
     *
     * @return list<\stdClass> partner_id, anzahl, bestaetigung_id, bestaetigt_am, dokument_id, fehlend
     */
    public function leihnehmer(string $stichtag, int $jahr): array
    {
        return array_values(DB::select(
            'select z.partner_id, count(*) as anzahl,
                    b.id as bestaetigung_id, b.bestaetigt_am::text as bestaetigt_am, b.dokument_id, b.bemerkung,
                    (select count(*) from bestandsbestaetigung_gegenstand g where g.bestandsbestaetigung_id = b.id and not g.vorhanden) as fehlend
               from inventargegenstand_zustand z
               left join bestandsbestaetigung b on b.partner_id = z.partner_id and b.jahr = ?
              where z.gueltig @> ?::date and z.verbleib = ?
              group by z.partner_id, b.id
              order by z.partner_id',
            [$jahr, $stichtag, Verbleib::Ueberlassen->value],
        ));
    }

    /**
     * Leihnehmer, deren Bestätigung für das laufende Jahr noch fehlt (Arbeitsliste). Leer, wenn
     * der Verein die Bestandsbestätigung ausgeschaltet hat.
     *
     * @return list<int> Partner-IDs
     */
    public function offen(string $heute): array
    {
        if (! $this->eingeschaltet($heute)) {
            return [];
        }
        $jahr = (int) substr($heute, 0, 4);

        return array_values(array_map(
            fn (\stdClass $l): int => (int) $l->partner_id,
            array_filter($this->leihnehmer($heute, $jahr), fn (\stdClass $l): bool => $l->bestaetigung_id === null),
        ));
    }

    /**
     * Rücklauf erfassen: Dokument ablegen, mit Leihnehmer und Gegenständen verknüpfen und die
     * Liste der am Tag der Bestätigung überlassenen Gegenstände als Momentaufnahme speichern.
     *
     * @param  list<int>  $fehlend  Gegenstände, die der Leihnehmer nicht bestätigt hat
     * @return int die ID der Bestätigung
     */
    public function erfassen(
        int $partnerId,
        int $jahr,
        string $bestaetigtAm,
        string $pfad,
        string $dateiname,
        Eingangsweg $eingangsweg,
        array $fehlend = [],
        ?string $bemerkung = null,
    ): int {
        $gegenstaende = $this->gegenstaende($partnerId, $bestaetigtAm);
        if ($gegenstaende === []) {
            throw new \DomainException('Dem Partner war am '.Anzeige::datum($bestaetigtAm).' nichts überlassen; es gibt nichts zu bestätigen.');
        }
        $ids = array_map(fn (\stdClass $g): int => (int) $g->id, $gegenstaende);
        $fremd = array_diff($fehlend, $ids);
        if ($fremd !== []) {
            throw new \DomainException('Als fehlend markiert ist ein Gegenstand, der dem Partner nicht überlassen war.');
        }
        $bemerkung = trim((string) $bemerkung) === '' ? null : trim((string) $bemerkung);
        if ($fehlend !== [] && $bemerkung === null) {
            throw new \DomainException('Fehlt ein Gegenstand, bitte in der Bemerkung festhalten, was die Schule dazu sagt.');
        }

        return DB::transaction(function () use ($partnerId, $jahr, $bestaetigtAm, $pfad, $dateiname, $eingangsweg, $fehlend, $bemerkung, $gegenstaende): int {
            $dokument = $this->dokumente->ablegen($pfad, $dateiname, "Bestandsbestätigung {$jahr}", $eingangsweg, $bestaetigtAm, 'bestandsbestaetigung');
            $this->dokumente->partnerBezug($dokument, $partnerId, Bezugsrolle::NachweisFuer);

            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Bestandsbestätigung erfassen', kommentar: $bemerkung);
            $id = (int) DB::table('bestandsbestaetigung')->insertGetId([
                'partner_id' => $partnerId,
                'jahr' => $jahr,
                'bestaetigt_am' => $bestaetigtAm,
                'dokument_id' => $dokument,
                'bemerkung' => $bemerkung,
            ]);
            foreach ($gegenstaende as $g) {
                DB::table('bestandsbestaetigung_gegenstand')->insert([
                    'bestandsbestaetigung_id' => $id,
                    'inventargegenstand_id' => $g->id,
                    'bezeichnung' => $g->bezeichnung,
                    'vorhanden' => ! in_array((int) $g->id, $fehlend, true),
                ]);
            }

            return $id;
        });
    }
}
