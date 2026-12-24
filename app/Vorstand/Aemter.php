<?php

declare(strict_types=1);

namespace App\Vorstand;

use App\Support\Gueltigkeit\AnkerMitZustand;
use App\Support\Gueltigkeit\Folgezustaende;
use Illuminate\Support\Facades\DB;

/**
 * Ämter eines Gremiums (Fachkonzept 5.4.6, 12.1), z. B. Vorsitz, stellv. Vorsitz, Kasse,
 * Schriftführung, Beisitz. Das Gremium steht im Anker. Mit „gilt ab“: Bezeichnung, ob das Amt zum
 * Vorstand nach § 26 BGB gehört (vertritt den Verein, wichtig für Unterschriften und das
 * Vereinsregister), ob es stimmberechtigt ist und ob es nur eine Person haben darf (I7).
 */
final class Aemter extends AnkerMitZustand
{
    protected function anker(): string
    {
        return 'amt';
    }

    protected function zustandsspalten(): array
    {
        return ['bezeichnung', 'vertretungsberechtigt', 'stimmberechtigt', 'einzeln', 'reihenfolge'];
    }

    protected function bezeichnung(): string
    {
        return 'Amt';
    }

    /** @return int die ID des neuen Amtes */
    public function anlegen(
        int $gremiumId,
        string $ab,
        string $bezeichnung,
        bool $vertretungsberechtigt,
        bool $stimmberechtigt = true,
        bool $einzeln = true,
        int $reihenfolge = 0,
        ?string $kommentar = null,
    ): int {
        return DB::transaction(function () use ($gremiumId, $ab, $bezeichnung, $vertretungsberechtigt, $stimmberechtigt, $einzeln, $reihenfolge, $kommentar): int {
            $id = $this->neu(['gremium_id' => $gremiumId], $ab, [
                'bezeichnung' => trim($bezeichnung),
                'vertretungsberechtigt' => $vertretungsberechtigt,
                'stimmberechtigt' => $stimmberechtigt,
                'einzeln' => $einzeln,
                'reihenfolge' => $reihenfolge,
            ], $kommentar);
            Gremienregeln::jetztPruefen();

            return $id;
        });
    }

    public function fortschreiben(int $id, string $ab, array $aenderungen, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($id, $ab, $aenderungen, $folge, $kommentar): void {
            parent::fortschreiben($id, $ab, $aenderungen, $folge, $kommentar);
            Gremienregeln::jetztPruefen();
        });
    }

    /** Amt ab einem Datum abschaffen (Satzungsänderung). Laufende Besetzungen vorher beenden. */
    public function beenden(int $id, string $ab, ?string $kommentar = null): void
    {
        $besetzt = DB::table('amt_besetzung')->where('amt_id', $id)
            ->whereRaw('gueltig && daterange(?::date, null)', [$ab])->count();
        if ($besetzt > 0) {
            throw new \DomainException('Das Amt ist ab diesem Tag noch besetzt. Bitte zuerst die Besetzung beenden.');
        }

        DB::transaction(function () use ($id, $ab, $kommentar): void {
            parent::beenden($id, $ab, $kommentar);
            Gremienregeln::jetztPruefen();
        });
    }

    /**
     * Alle Ämter am Stichtag für eine Auswahlliste: „Vorstand: Vorsitz“.
     *
     * @return array<int, string>
     */
    public function auswahl(string $stichtag): array
    {
        $zeilen = DB::select(
            'select a.id, g.bezeichnung as gremium, z.bezeichnung
               from amt a
               join amt_zustand z on z.amt_id = a.id and z.gueltig @> ?::date
               join gremium_zustand g on g.gremium_id = a.gremium_id and g.gueltig @> ?::date
              order by g.bezeichnung, z.reihenfolge, z.bezeichnung',
            [$stichtag, $stichtag],
        );
        $auswahl = [];
        foreach ($zeilen as $zeile) {
            $auswahl[(int) $zeile->id] = "{$zeile->gremium}: {$zeile->bezeichnung}";
        }

        return $auswahl;
    }
}
