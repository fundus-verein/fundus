<?php

declare(strict_types=1);

namespace App\Ablage;

use Illuminate\Support\Facades\DB;

/**
 * Löschliste der externen Ablage (Fachkonzept 18.5 „Löschungen werden mitgezogen“, 17.4): Fundus darf auf dem
 * Ziel nicht löschen (21.11.2026). Was dort weg muss, steht hier; ein Mensch löscht es von Hand und hakt ab.
 * Anlässe: ein Dokument wird nach Frist gelöscht, ein Vereins-Export fällt aus den Generationen.
 *
 * Nach dem Abhaken wird der Pfad geleert (Namen darin), der Eintrag bleibt als Nachweis: wann, wer, welches
 * Dokument bzw. welcher Export.
 */
final class AblageLoeschliste
{
    /**
     * Dateien eines Dokuments vormerken, das gerade gelöscht wird. Läuft in der Transaktion der Löschung, damit
     * Dokument und Ablagezeilen zusammen gehen. Die Zeilen der Ablage verschwinden; der Pfad steht nun hier.
     */
    public function dokumentGeloescht(int $dokumentId, string $grund): int
    {
        $dateien = DB::select(
            'select f.id, f.pfad from ablage_datei f join dokument_version v on v.id = f.dokument_version_id where v.dokument_id = ?',
            [$dokumentId],
        );
        foreach ($dateien as $datei) {
            $this->vormerken(Ablageziele::DOKUMENTE, (string) $datei->pfad, $grund, dokumentId: $dokumentId);
        }
        DB::table('ablage_datei')->whereIn('id', array_map(fn (\stdClass $d): int => (int) $d->id, $dateien))->delete();
        DB::table('dokument_pdfschutz')->whereIn('dokument_version_id', DB::table('dokument_version')->where('dokument_id', $dokumentId)->select('id'))->delete();

        return count($dateien);
    }

    /**
     * Zurücksetzen in der Einrichtung (E-38) mit Umfang „alles“: Alle Dokumente gehen, ihre Dateien auf dem Ziel
     * bleiben. Sie kommen hier auf die Löschliste, bevor die Dokumente geleert werden. Ohne Dokumentnummer, weil die
     * Nummern danach von vorn zählen. Vereins-Exporte bleiben stehen und fallen später aus den Generationen.
     */
    public function einrichtungZurueckgesetzt(): int
    {
        $dateien = DB::select('select id, pfad from ablage_datei where ziel = ?', [Ablageziele::DOKUMENTE]);
        foreach ($dateien as $datei) {
            $this->vormerken(Ablageziele::DOKUMENTE, (string) $datei->pfad, 'Einrichtung zurückgesetzt');
        }
        DB::table('ablage_datei')->where('ziel', Ablageziele::DOKUMENTE)->delete();

        return count($dateien);
    }

    public function vormerken(string $ziel, string $pfad, string $grund, ?int $dokumentId = null, ?int $vereinsexportId = null): void
    {
        DB::table('ablage_loeschung')->insertOrIgnore([
            'ziel' => $ziel, 'pfad' => $pfad, 'grund' => mb_substr(trim($grund), 0, 500),
            'dokument_id' => $dokumentId, 'vereinsexport_id' => $vereinsexportId,
        ]);
    }

    /** @return list<\stdClass> */
    public function offen(): array
    {
        return array_values(DB::select('select * from ablage_loeschung where erledigt_am is null order by angefordert_am, id'));
    }

    public function anzahlOffen(): int
    {
        return (int) DB::table('ablage_loeschung')->whereNull('erledigt_am')->count();
    }

    /** Abhaken: die Datei ist auf dem Ziel gelöscht */
    public function erledigt(int $id, int $userId): void
    {
        $geaendert = DB::table('ablage_loeschung')->where('id', $id)->whereNull('erledigt_am')
            ->update(['erledigt_am' => now(), 'erledigt_von' => $userId, 'pfad' => null]);
        if ($geaendert === 0) {
            throw new \DomainException('Dieser Eintrag ist schon abgehakt oder existiert nicht.');
        }
    }
}
