<?php

declare(strict_types=1);

namespace App\Vorstand;

use App\Support\Gueltigkeit\AnkerMitZustand;
use App\Support\Gueltigkeit\Folgezustaende;
use Illuminate\Support\Facades\DB;

/**
 * Gremien des Vereins (Fachkonzept 5.4.6, 12.1): Vorstand, Mitgliederversammlung, Kassenprüfung,
 * Beirat, Arbeitskreise. Die Art steht im Anker und ändert sich nie; Bezeichnung, Kürzel für
 * Beschlussnummern und eigene Abstimmungsregeln (12.3: Mehrheit, Beschlussfähigkeit; leer = Vereinsparameter)
 * gelten ab einem Datum.
 */
final class Gremien extends AnkerMitZustand
{
    protected function anker(): string
    {
        return 'gremium';
    }

    protected function zustandsspalten(): array
    {
        return ['bezeichnung', 'kuerzel', 'mehrheit', 'beschlussfaehigkeit_prozent'];
    }

    protected function bezeichnung(): string
    {
        return 'Gremium';
    }

    /** @return int die ID des neuen Gremiums */
    public function anlegen(Gremienart $art, string $ab, string $bezeichnung, string $kuerzel, ?string $kommentar = null): int
    {
        return DB::transaction(function () use ($art, $ab, $bezeichnung, $kuerzel, $kommentar): int {
            $id = $this->neu(['art' => $art->value], $ab, [
                'bezeichnung' => trim($bezeichnung),
                'kuerzel' => mb_strtoupper(trim($kuerzel)),
            ], $kommentar);
            Gremienregeln::jetztPruefen();

            return $id;
        });
    }

    public function fortschreiben(int $id, string $ab, array $aenderungen, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        if (isset($aenderungen['kuerzel'])) {
            $aenderungen['kuerzel'] = mb_strtoupper(trim((string) $aenderungen['kuerzel']));
        }
        DB::transaction(function () use ($id, $ab, $aenderungen, $folge, $kommentar): void {
            parent::fortschreiben($id, $ab, $aenderungen, $folge, $kommentar);
            Gremienregeln::jetztPruefen();
        });
    }

    /**
     * Gremium ab einem Datum auflösen (z. B. Arbeitskreis erledigt). Geht nur, wenn seine Ämter
     * vorher beendet sind; die Datenbank prüft das zusätzlich (Gremienregeln).
     */
    public function beenden(int $id, string $ab, ?string $kommentar = null): void
    {
        $aemter = DB::table('amt as a')->join('amt_zustand as z', 'z.amt_id', '=', 'a.id')
            ->where('a.gremium_id', $id)->whereRaw('z.gueltig && daterange(?::date, null)', [$ab])->count();
        if ($aemter > 0) {
            throw new \DomainException('Das Gremium hat ab diesem Tag noch Ämter. Bitte zuerst die Ämter beenden.');
        }

        DB::transaction(function () use ($id, $ab, $kommentar): void {
            parent::beenden($id, $ab, $kommentar);
            Gremienregeln::jetztPruefen();
        });
    }

    /**
     * Eigene Abstimmungsregeln des Gremiums am Stichtag (12.3); null heißt: Vereinsparameter.
     *
     * @return array{mehrheit: ?string, beschlussfaehigkeit_prozent: ?int}
     */
    public function abstimmungsregeln(int $id, string $stichtag): array
    {
        $gremium = $this->am($id, $stichtag);

        return [
            'mehrheit' => $gremium?->mehrheit === null ? null : (string) $gremium->mehrheit,
            'beschlussfaehigkeit_prozent' => $gremium?->beschlussfaehigkeit_prozent === null ? null : (int) $gremium->beschlussfaehigkeit_prozent,
        ];
    }

    /** Die Art eines Gremiums (steht im Anker, gilt immer). */
    public function art(int $id): Gremienart
    {
        return Gremienart::from((string) DB::table('gremium')->where('id', $id)->value('art'));
    }

    /** Das Gremium dieser Art, das es nur einmal gibt (Vorstand, Mitgliederversammlung), oder null. */
    public function organ(Gremienart $art): ?int
    {
        $id = DB::table('gremium')->where('art', $art->value)->value('id');

        return $id === null ? null : (int) $id;
    }

    /** @return array<int, string> ID => Bezeichnung, alle am Stichtag bestehenden Gremien */
    public function auswahl(string $stichtag): array
    {
        $auswahl = [];
        foreach ($this->gueltigAm($stichtag) as $gremium) {
            $auswahl[(int) $gremium->id] = $gremium->bezeichnung;
        }

        return $auswahl;
    }
}
