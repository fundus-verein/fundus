<?php

declare(strict_types=1);

namespace App\Ablage;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Läufe der externen Ablage (Fachkonzept 18.5 „Nachweis“): Jeder Lauf, der etwas übertragen hat oder gescheitert
 * ist, steht in ablage_lauf. Läufe ohne Arbeit werden nicht eingetragen, sonst stünde die Liste alle fünf Minuten
 * voll. Verwaltung › Sicherung zeigt daraus den Stand je Ziel.
 */
final class Ablagelaeufe
{
    /**
     * Ab wann Rückstand oder Fehler als Störung gilt (21.11.2026: Hinweis nach 24 Stunden). Technischer Wert
     * wie die 36 Stunden der Sicherung: Er folgt dem Takt der Läufe, nicht einer Entscheidung des Vereins.
     */
    public const int GESTOERT_NACH_STUNDEN = 24;

    public function eintragen(string $art, Carbon $beginn, bool $erfolg, int $dateien, ?string $meldung): void
    {
        DB::table('ablage_lauf')->insert([
            'art' => $art, 'beginn' => $beginn, 'ende' => now(), 'erfolg' => $erfolg, 'dateien' => $dateien,
            'meldung' => $meldung === null ? null : mb_substr($meldung, 0, 2000),
        ]);
    }

    /**
     * Stand je Ziel für Anzeige und Startseite.
     *
     * @return array{eingerichtet: bool, ziel: ?string, letzter_erfolg: ?\stdClass, letzter_lauf: ?\stdClass, ausstehend: int, status: string, text: string}
     */
    public function stand(string $art, int $ausstehend = 0, ?string $faelligSeit = null): array
    {
        $ziele = app(Ablageziele::class);
        $letzterErfolg = DB::selectOne('select * from ablage_lauf where art = ? and erfolg order by beginn desc, id desc limit 1', [$art]);
        $letzterLauf = DB::selectOne('select * from ablage_lauf where art = ? order by beginn desc, id desc limit 1', [$art]);
        $grenze = now()->subHours(self::GESTOERT_NACH_STUNDEN);
        $seitFehler = $letzterLauf !== null && ! $letzterLauf->erfolg
            ? DB::scalar('select min(beginn) from ablage_lauf where art = ? and not erfolg and beginn > coalesce(?::timestamptz, \'-infinity\')', [$art, $letzterErfolg?->beginn])
            : null;

        // Reihenfolge: Ein frischer Fehler steht vor „Dateien warten“, sonst verdeckt der Rückstand die Ursache
        // (25.11.2026). Ist das Ziel aus, sagen frühere Läufe nichts über den heutigen Stand.
        $wartetLange = $faelligSeit !== null && Carbon::parse($faelligSeit)->lt($grenze);
        [$status, $text] = match (true) {
            ! $ziele->eingerichtet($art) => ['aus', 'Nicht eingerichtet (FUNDUS_ABLAGE_'.strtoupper($art).' in der .env).'
                .($letzterLauf !== null ? ' Die Läufe unten sagen nichts über den heutigen Stand.' : '')],
            $seitFehler !== null && Carbon::parse((string) $seitFehler)->lt($grenze) => ['gestoert', 'Seit mehr als '.self::GESTOERT_NACH_STUNDEN.' Stunden scheitern die Läufe: '.$letzterLauf->meldung],
            $seitFehler !== null && $wartetLange => ['gestoert', "{$ausstehend} Dateien warten seit mehr als ".self::GESTOERT_NACH_STUNDEN.' Stunden. Der letzte Lauf ist gescheitert: '.$letzterLauf->meldung],
            $seitFehler !== null => ['fehler', 'Der letzte Lauf ist gescheitert, der nächste versucht es erneut: '.$letzterLauf->meldung],
            $wartetLange => ['gestoert', "{$ausstehend} Dateien warten seit mehr als ".self::GESTOERT_NACH_STUNDEN.' Stunden.'],
            $ausstehend > 0 => ['wartet', "{$ausstehend} Dateien stehen zur Übertragung an."],
            default => ['ok', 'Alles übertragen.'],
        };

        return ['eingerichtet' => $ziele->eingerichtet($art), 'ziel' => $ziele->ziel($art), 'letzter_erfolg' => $letzterErfolg,
            'letzter_lauf' => $letzterLauf, 'ausstehend' => $ausstehend, 'status' => $status, 'text' => $text];
    }
}
