<?php

declare(strict_types=1);

namespace App\Portal;

use App\Merkmale\Datentyp;
use App\Merkmale\Merkmale;
use App\Merkmale\Merkmalswerte;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Freie Merkmale, die ein Mitglied im Portal selbst pflegt (Fachkonzept 15.2, 5.4.1): nur Definitionen mit
 * „im Portal pflegbar“, nur die eigenen Werte, nur ab heute („Ab wann gilt das?“, frühestens heute; was
 * vorher galt, bleibt). Sichtrechte der Verwaltung spielen hier keine Rolle: Die Person sieht ihre eigenen
 * Angaben.
 *
 * Die Datenbank prüft dasselbe noch einmal (Trigger merkmalswert_portal), anhand des angemeldeten Kontos.
 */
final class EigeneMerkmale
{
    public function __construct(private readonly Merkmale $merkmale, private readonly Merkmalswerte $werte) {}

    /** Der Partner, der dem Konto heute zugeordnet ist, oder null (Konto ohne Person). */
    public function partnerDesKontos(int $userId): ?int
    {
        $id = DB::table('benutzer_partner')->where('user_id', $userId)->whereRaw('gueltig @> current_date')->value('partner_id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Die im Portal pflegbaren Merkmale der Person am Stichtag, mit ihrem Wert (oder null).
     *
     * @return list<array{definition: \stdClass, traeger: 'partner'|'mitgliedschaft', traeger_id: int, wert: ?string, anzeige: ?string, ab: ?string}>
     */
    public function liste(int $partnerId, string $stichtag): array
    {
        $typ = (string) DB::table('partner')->where('id', $partnerId)->value('typ');
        // Die laufende Mitgliedschaft (beantragt, aktiv, ruhend); davon gibt es je Tag höchstens eine
        $mitgliedschaft = DB::query()->fromRaw('mitgliedschaft_am(?::date) m', [$stichtag])
            ->where('m.partner_id', $partnerId)
            ->whereIn('m.status', ['beantragt', 'aktiv', 'ruhend'])->value('m.mitgliedschaft_id');

        $liste = [];
        foreach (array_map(Merkmale::auspacken(...), $this->merkmale->gueltigAm($stichtag)) as $d) {
            if (! $d->im_portal) {
                continue;
            }
            if ($d->gilt_fuer === 'mitgliedschaft') {
                if ($mitgliedschaft === null) {
                    continue;
                }
                $liste[] = $this->eintrag($d, 'mitgliedschaft', (int) $mitgliedschaft, $stichtag);
            } elseif ($d->gilt_fuer === 'beide' || $d->gilt_fuer === $typ) {
                $liste[] = $this->eintrag($d, 'partner', $partnerId, $stichtag);
            }
        }

        return $liste;
    }

    /** Wert ab einem Tag setzen; leere Eingabe entfernt den Wert ab diesem Tag. */
    public function setzen(int $partnerId, int $definitionId, string $ab, mixed $eingabe): void
    {
        if ($ab < now()->toDateString()) {
            throw new \DomainException('Im Portal gilt eine Änderung frühestens ab heute.');
        }
        $eintrag = collect($this->liste($partnerId, $ab))->first(fn (array $e): bool => (int) $e['definition']->id === $definitionId)
            ?? throw new \DomainException('Dieses Merkmal ist im Portal nicht pflegbar.');
        $leer = $eingabe === null || (is_string($eingabe) && trim($eingabe) === '');

        DB::transaction(fn () => Kontext::vorrang(
            $leer ? Aenderungsart::Beendigung : Aenderungsart::Fortschreibung, Quelle::Portal, 'Merkmal im Portal gepflegt', null,
            function () use ($eintrag, $definitionId, $ab, $eingabe, $leer): void {
                $mitgliedschaft = $eintrag['traeger'] === 'mitgliedschaft';
                if ($leer) {
                    if ($eintrag['wert'] !== null) {
                        $mitgliedschaft
                            ? $this->werte->beendenAnMitgliedschaft($eintrag['traeger_id'], $definitionId, $ab)
                            : $this->werte->beenden($eintrag['traeger_id'], $definitionId, $ab);
                    }

                    return;
                }
                $mitgliedschaft
                    ? $this->werte->setzenAnMitgliedschaft($eintrag['traeger_id'], $definitionId, $ab, $eingabe, Folgezustaende::Erhalten)
                    : $this->werte->setzen($eintrag['traeger_id'], $definitionId, $ab, $eingabe, Folgezustaende::Erhalten);
            },
        ));
    }

    /**
     * @param  'partner'|'mitgliedschaft'  $traeger
     * @return array{definition: \stdClass, traeger: 'partner'|'mitgliedschaft', traeger_id: int, wert: ?string, anzeige: ?string, ab: ?string}
     */
    private function eintrag(\stdClass $d, string $traeger, int $id, string $stichtag): array
    {
        $spalte = $traeger === 'partner' ? 'partner_id' : 'mitgliedschaft_id';
        $w = DB::selectOne(
            "select z.wert, lower(z.gueltig)::text as ab
               from merkmalswert w join merkmalswert_zustand z on z.merkmalswert_id = w.id
              where w.{$spalte} = ? and w.merkmalsdefinition_id = ? and z.gueltig @> ?::date",
            [$id, $d->id, $stichtag],
        );

        return [
            'definition' => $d,
            'traeger' => $traeger,
            'traeger_id' => $id,
            'wert' => $w->wert ?? null,
            'anzeige' => $w === null ? null : Datentyp::from($d->datentyp)->anzeigen((string) $w->wert),
            'ab' => $w->ab ?? null,
        ];
    }
}
