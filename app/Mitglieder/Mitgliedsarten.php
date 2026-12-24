<?php

declare(strict_types=1);

namespace App\Mitglieder;

use App\Partner\Partnertyp;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\AnkerMitZustand;
use Illuminate\Support\Facades\DB;

/**
 * Katalog der Mitgliedsarten des Vereins (Fachkonzept 6.1), z. B. ordentlich, ermäßigt,
 * Ehrenmitglied, Fördermitglied. Alles mit „gilt ab“: Wird eine Art umbenannt oder später
 * beitragsfrei, bleibt nachvollziehbar, was vorher galt.
 */
final class Mitgliedsarten extends AnkerMitZustand
{
    protected function anker(): string
    {
        return 'mitgliedsart';
    }

    protected function zustandsspalten(): array
    {
        return ['bezeichnung', 'stimmberechtigt', 'beitragspflichtig', 'erlaubt_fuer', 'nachweis_erforderlich', 'im_antrag_waehlbar'];
    }

    protected function bezeichnung(): string
    {
        return 'Mitgliedsart';
    }

    /**
     * @param  'person'|'organisation'|'beide'  $erlaubtFuer
     * @param  bool  $imAntragWaehlbar  steht die Art im öffentlichen Mitgliedsantrag zur Wahl (15.1)? Ehrenmitglied zum Beispiel nicht
     * @return int die ID der neuen Mitgliedsart
     */
    public function anlegen(
        string $ab,
        string $bezeichnung,
        bool $stimmberechtigt,
        bool $beitragspflichtig,
        string $erlaubtFuer = 'beide',
        bool $nachweisErforderlich = false,
        ?string $kommentar = null,
        bool $imAntragWaehlbar = true,
    ): int {
        return $this->neu([], $ab, [
            'bezeichnung' => trim($bezeichnung),
            'stimmberechtigt' => $stimmberechtigt,
            'beitragspflichtig' => $beitragspflichtig,
            'erlaubt_fuer' => $erlaubtFuer,
            'nachweis_erforderlich' => $nachweisErforderlich,
            'im_antrag_waehlbar' => $imAntragWaehlbar,
        ], $kommentar);
    }

    /**
     * Mitgliedsart ab einem Datum nicht mehr anbieten (z. B. Beitragsordnung schafft „ermäßigt“ ab).
     * Geht nur, wenn ab diesem Tag niemand mehr diese Art hat: Sonst stünde ein Mitglied mit einer
     * Art da, die es nicht mehr gibt. Vorher die Betroffenen in eine andere Art wechseln lassen.
     *
     * @throws MitgliedschaftNichtMoeglich solange die Art ab $ab noch zugeordnet ist
     */
    public function beenden(int $id, string $ab, ?string $kommentar = null): void
    {
        $betroffen = DB::table('mitgliedschaft_mitgliedsart')
            ->where('mitgliedsart_id', $id)
            ->whereRaw('gueltig && daterange(?::date, null)', [$ab])
            ->count();
        if ($betroffen > 0) {
            throw new MitgliedschaftNichtMoeglich(sprintf(
                '%s ab dem %s noch diese Mitgliedsart. Bitte vorher in eine andere Art wechseln.',
                $betroffen === 1 ? '1 Mitgliedschaft hat' : "{$betroffen} Mitgliedschaften haben",
                Anzeige::datum($ab),
            ));
        }

        parent::beenden($id, $ab, $kommentar);
    }

    /** Darf ein Partner dieses Typs am Stichtag diese Mitgliedsart haben? */
    public function erlaubt(int $mitgliedsartId, Partnertyp $typ, string $stichtag): bool
    {
        $art = $this->am($mitgliedsartId, $stichtag);

        return $art !== null && in_array($art->erlaubt_fuer, ['beide', $typ->artenSchluessel()], true);
    }

    /** @return array<int, string> ID => Bezeichnung, alle am Stichtag gültigen Arten */
    public function auswahl(string $stichtag): array
    {
        $auswahl = [];
        foreach ($this->gueltigAm($stichtag) as $art) {
            $auswahl[(int) $art->id] = $art->bezeichnung;
        }

        return $auswahl;
    }

    /** @return array<int, string> ID => Bezeichnung, was eine Person im öffentlichen Mitgliedsantrag wählen darf (15.1) */
    public function imAntragWaehlbar(string $stichtag): array
    {
        $auswahl = [];
        foreach ($this->gueltigAm($stichtag) as $art) {
            if ($art->im_antrag_waehlbar && in_array($art->erlaubt_fuer, ['beide', Partnertyp::Person->artenSchluessel()], true)) {
                $auswahl[(int) $art->id] = $art->bezeichnung;
            }
        }

        return $auswahl;
    }
}
