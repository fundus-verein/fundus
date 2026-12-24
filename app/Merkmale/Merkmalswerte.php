<?php

declare(strict_types=1);

namespace App\Merkmale;

use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Werte freier Merkmale je Partner oder Mitgliedschaft (Fachkonzept 5.4.1): jede Angabe eine eigene Zeitreihe, wie die
 * anderen Merkmalsgruppen. Einziger Weg, auf dem Werte geschrieben werden.
 */
final class Merkmalswerte
{
    public function __construct(private readonly Merkmale $merkmale) {}

    /** Wert ab einem Datum setzen (neu oder geändert); vorher bleibt alles, wie es war. */
    public function setzen(int $partnerId, int $definitionId, string $ab, mixed $eingabe, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        $this->setzenAm('partner_id', $partnerId, $definitionId, $ab, $eingabe, $folge, $kommentar);
    }

    /** Wie setzen(), an einer Mitgliedschaft (Merkmal „gilt für Mitgliedschaften“) */
    public function setzenAnMitgliedschaft(int $mitgliedschaftId, int $definitionId, string $ab, mixed $eingabe, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        $this->setzenAm('mitgliedschaft_id', $mitgliedschaftId, $definitionId, $ab, $eingabe, $folge, $kommentar);
    }

    /** Wert ab einem Datum entfernen (erster Tag ohne Wert). */
    public function beenden(int $partnerId, int $definitionId, string $ab, ?string $kommentar = null): void
    {
        $this->beendenAm('partner_id', $partnerId, $definitionId, $ab, $kommentar);
    }

    public function beendenAnMitgliedschaft(int $mitgliedschaftId, int $definitionId, string $ab, ?string $kommentar = null): void
    {
        $this->beendenAm('mitgliedschaft_id', $mitgliedschaftId, $definitionId, $ab, $kommentar);
    }

    /** Alle Werte einer Definition ab einem Datum beenden (Definition läuft aus). */
    public function alleBeenden(int $definitionId, string $ab): void
    {
        $werte = DB::table('merkmalswert as w')->join('merkmalswert_zustand as z', 'z.merkmalswert_id', '=', 'w.id')
            ->where('w.merkmalsdefinition_id', $definitionId)
            ->whereRaw('(upper_inf(z.gueltig) or upper(z.gueltig) > ?::date)', [$ab])
            ->distinct()->pluck('w.id');
        foreach ($werte as $id) {
            new Zeitreihe('merkmalswert_zustand', ['merkmalswert_id' => (int) $id])->beenden($ab);
        }
    }

    /**
     * Werte eines Partners am Stichtag zu den Definitionen, die die Person sehen darf; ohne Wert = null.
     *
     * @return list<array{definition: \stdClass, wert: ?string, anzeige: ?string, ab: ?string, bis: ?string}>
     */
    public function fuerPartner(int $partnerId, string $partnertyp, string $stichtag): array
    {
        return $this->werteAm('partner_id', $partnerId, $partnertyp, $stichtag);
    }

    /**
     * Werte einer Mitgliedschaft am Stichtag (Definitionen „für Mitgliedschaften“, die die Person sehen darf).
     *
     * @return list<array{definition: \stdClass, wert: ?string, anzeige: ?string, ab: ?string, bis: ?string}>
     */
    public function fuerMitgliedschaft(int $mitgliedschaftId, string $stichtag): array
    {
        return $this->werteAm('mitgliedschaft_id', $mitgliedschaftId, 'mitgliedschaft', $stichtag);
    }

    /**
     * @param  'partner_id'|'mitgliedschaft_id'  $traeger
     * @return list<array{definition: \stdClass, wert: ?string, anzeige: ?string, ab: ?string, bis: ?string}>
     */
    private function werteAm(string $traeger, int $id, string $gilt, string $stichtag): array
    {
        $werte = collect(DB::select(
            "select w.merkmalsdefinition_id, z.wert, lower(z.gueltig)::text as ab, upper(z.gueltig)::text as bis
               from merkmalswert w join merkmalswert_zustand z on z.merkmalswert_id = w.id
              where w.{$traeger} = ? and z.gueltig @> ?::date",
            [$id, $stichtag],
        ))->keyBy('merkmalsdefinition_id');

        return array_map(function (\stdClass $d) use ($werte): array {
            $w = $werte->get($d->id);

            return [
                'definition' => $d,
                'wert' => $w->wert ?? null,
                'anzeige' => $w === null ? null : Datentyp::from($d->datentyp)->anzeigen($w->wert),
                'ab' => $w->ab ?? null,
                'bis' => $w->bis ?? null,
            ];
        }, $this->merkmale->sichtbarAm($stichtag, $gilt));
    }

    /** @param  'partner_id'|'mitgliedschaft_id'  $traeger  Spaltenname, darum nur diese beiden */
    private function setzenAm(string $traeger, int $id, int $definitionId, string $ab, mixed $eingabe, ?Folgezustaende $folge, ?string $kommentar): void
    {
        DB::transaction(function () use ($traeger, $id, $definitionId, $ab, $eingabe, $folge, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Merkmal setzen', kommentar: $kommentar);
            $definition = $this->merkmale->am($definitionId, $ab)
                ?? throw new \DomainException('Das Merkmal gilt am '.Anzeige::datum($ab).' nicht.');
            $auswahl = is_string($definition->auswahlwerte) ? Merkmale::ausArray($definition->auswahlwerte) : null;
            $wert = $this->merkmale->datentyp($definitionId)->normalisieren($eingabe, $auswahl);

            DB::insert("insert into merkmalswert ({$traeger}, merkmalsdefinition_id) values (?, ?) on conflict do nothing", [$id, $definitionId]);
            $this->reihe($traeger, $id, $definitionId)->fortschreiben($ab, ['wert' => $wert], $folge);
        });
    }

    /** @param  'partner_id'|'mitgliedschaft_id'  $traeger */
    private function beendenAm(string $traeger, int $id, int $definitionId, string $ab, ?string $kommentar): void
    {
        DB::transaction(function () use ($traeger, $id, $definitionId, $ab, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Merkmal entfernen', kommentar: $kommentar);
            $reihe = $this->reihe($traeger, $id, $definitionId);
            if ($reihe->am($ab) === null) {
                throw new \DomainException('An diesem Tag ist kein Wert gesetzt.');
            }
            $reihe->beenden($ab);
        });
    }

    /** @param  'partner_id'|'mitgliedschaft_id'  $traeger */
    /**
     * Schon eingetragene spätere Werte nach dem Tag, für die Frage „erhalten oder ersetzen“ im Dialog.
     * $mitgliedschaftId gesetzt: Wert an der Mitgliedschaft, sonst am Partner.
     *
     * @return list<array{ab: string, text: string}>
     */
    public function spaetere(int $partnerId, ?int $mitgliedschaftId, int $definitionId, string $ab): array
    {
        [$traeger, $id] = $mitgliedschaftId === null ? ['partner_id', $partnerId] : ['mitgliedschaft_id', $mitgliedschaftId];
        if (! DB::table('merkmalswert')->where([$traeger => $id, 'merkmalsdefinition_id' => $definitionId])->exists()) {
            return [];
        }

        return array_values(array_map(
            fn (\stdClass $z): array => ['ab' => (string) $z->ab, 'text' => $z->wert === null ? 'leer' : trim((string) $z->wert, '"')],
            array_filter($this->reihe($traeger, $id, $definitionId)->verlauf(), fn (\stdClass $z): bool => $z->ab > $ab),
        ));
    }

    private function reihe(string $traeger, int $id, int $definitionId): Zeitreihe
    {
        $wert = DB::table('merkmalswert')->where([$traeger => $id, 'merkmalsdefinition_id' => $definitionId])->value('id');
        if ($wert === null) {
            throw new \DomainException('Hier ist das Merkmal nie gesetzt worden.');
        }

        return new Zeitreihe('merkmalswert_zustand', ['merkmalswert_id' => (int) $wert]);
    }
}
