<?php

declare(strict_types=1);

namespace App\Protokoll;

use App\Wiedervorlagen\Bezug;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * „Zuletzt bearbeitet“ auf der Startseite (1.12.2026): die Akten, an denen das Konto zuletzt etwas geändert hat,
 * aus dem Änderungsprotokoll (dort steht die Erfassungszeit, E-01). Nur die letzten 30 Tage (Index auf benutzer_id, lfd_nr) und
 * nur Akten, die die Person heute öffnen darf; jede Akte einmal, die jüngste Änderung zählt.
 */
final class ZuletztBearbeitet
{
    /** Verweisspalten im Protokolleintrag, die eine Akte bezeichnen, in dieser Reihenfolge geprüft */
    private const array SPALTEN = [Bezug::Partner, Bezug::Antrag, Bezug::Buchung, Bezug::Dokument, Bezug::Veranstaltung, Bezug::Thema, Bezug::Sitzung];

    /** Tabellen, deren eigene Nummer die Akte ist */
    private const array AKTEN = ['partner' => Bezug::Partner, 'antrag' => Bezug::Antrag, 'buchung' => Bezug::Buchung, 'dokument' => Bezug::Dokument,
        'veranstaltung' => Bezug::Veranstaltung, 'thema' => Bezug::Thema, 'sitzung' => Bezug::Sitzung];

    /** @return list<array{art: string, name: string, url: string, zeitpunkt: string, wann: string}> */
    public function fuer(int $userId, int $anzahl = 5): array
    {
        $eintraege = DB::select(<<<'SQL'
            select tabelle, datensatz, coalesce(neu, alt) as inhalt, zeitpunkt
              from aenderungsprotokoll
             where benutzer_id = ? and zeitpunkt > now() - interval '30 days' and tabelle <> 'wiedervorlage'
             order by lfd_nr desc
             limit 300
        SQL, [$userId]);

        $gefunden = [];
        foreach ($eintraege as $e) {
            [$bezug, $id] = self::akte((string) $e->tabelle, $e->datensatz, json_decode((string) $e->inhalt, true) ?: []);
            if ($bezug === null || isset($gefunden[$bezug->value.$id])) {
                continue;
            }
            $gefunden[$bezug->value.$id] = ['bezug' => $bezug, 'id' => $id, 'zeitpunkt' => (string) $e->zeitpunkt];
            if (count($gefunden) >= $anzahl * 2) {
                break;
            }
        }

        $ergebnis = [];
        foreach ($gefunden as $g) {
            $url = $g['bezug']->sehen() ? $g['bezug']->url($g['id']) : null;
            if ($url === null) {
                continue;
            }
            $name = DB::scalar('select '.$g['bezug']->nameSql().' from (select ?::bigint as '.$g['bezug']->value.') w', [$g['id']]);
            if ($name === null) {
                continue;
            }
            $ergebnis[] = ['art' => $g['bezug']->bezeichnung(), 'name' => (string) $name, 'url' => $url, 'zeitpunkt' => $g['zeitpunkt'], 'wann' => self::wann($g['zeitpunkt'])];
            if (count($ergebnis) >= $anzahl) {
                break;
            }
        }

        return $ergebnis;
    }

    /** „heute 17:52“, „gestern“, sonst „28.11.“ */
    public static function wann(string $zeitpunkt): string
    {
        $z = CarbonImmutable::parse($zeitpunkt)->timezone(config('app.timezone'));
        $heute = CarbonImmutable::now(config('app.timezone'));

        return match (true) {
            $z->isSameDay($heute) => 'heute '.$z->format('H:i'),
            $z->isSameDay($heute->subDay()) => 'gestern',
            default => $z->format('d.m.'),
        };
    }

    /**
     * @param  array<string, mixed>  $inhalt
     * @return array{0: ?Bezug, 1: int}
     */
    private static function akte(string $tabelle, ?string $datensatz, array $inhalt): array
    {
        if (isset(self::AKTEN[$tabelle]) && is_numeric($datensatz)) {
            return [self::AKTEN[$tabelle], (int) $datensatz];
        }
        foreach (self::SPALTEN as $b) {
            if (is_numeric($inhalt[$b->value] ?? null)) {
                return [$b, (int) $inhalt[$b->value]];
            }
        }

        return [null, 0];
    }
}
