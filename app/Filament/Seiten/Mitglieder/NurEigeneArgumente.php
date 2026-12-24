<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Partner\Merkmalsgruppe;
use Filament\Actions\Action;
use Filament\Actions\Exceptions\ActionNotResolvableException;
use Illuminate\Support\Facades\DB;

/**
 * Argumente der Knöpfe in der Partneransicht kommen vom Browser zurück und lassen sich dort ändern. Darum prüft diese
 * Stelle bei jedem Öffnen und Absenden, ob Anschrift, Mandat, Mitgliedschaft, Forderung usw. zum geöffneten Partner
 * gehören. Sonst zeigte oder änderte der Dialog die Daten einer anderen, womöglich gesperrten Person (Fachkonzept 17.3).
 */
trait NurEigeneArgumente
{
    /**
     * @param  array<string, mixed>  $action
     * @param  array<Action>  $parentActions
     */
    protected function resolveAction(array $action, array $parentActions): ?Action
    {
        $argumente = $action['arguments'] ?? [];
        if (! is_array($argumente) || ! $this->gehoertZumPartner((string) $action['name'], $argumente)) {
            throw new ActionNotResolvableException('Die Angaben gehören nicht zu diesem Partner.');
        }

        return parent::resolveAction($action, $parentActions);
    }

    /** @param  array<string, mixed>  $argumente */
    private function gehoertZumPartner(string $aktion, array $argumente): bool
    {
        foreach ($argumente as $name => $wert) {
            $id = is_numeric($wert) ? (int) $wert : null;
            $gehoert = match ($name) {
                'mitgliedschaft' => $wert === null || $this->eigen('mitgliedschaft', $id),
                'vereinbarung' => DB::table('beitragsvereinbarung as v')->join('mitgliedschaft as m', 'm.id', '=', 'v.mitgliedschaft_id')
                    ->where(['v.id' => $id, 'm.partner_id' => $this->partner])->exists(),
                // Auch Forderungen, die jemand anderes für die Mitgliedschaft dieses Partners zahlt (Mitgliedskonto)
                'forderung' => DB::table('forderung as f')->leftJoin('mitgliedschaft as m', 'm.id', '=', 'f.mitgliedschaft_id')
                    ->where('f.id', $id)->where(fn ($q) => $q->where('f.schuldner_partner_id', $this->partner)->orWhere('m.partner_id', $this->partner))->exists(),
                // „mandat“ (Bitte um ein neues Mandat) prüft Bankschritte::mandatsbitte() selbst
                'ankuendigung' => DB::table('vorabankuendigung as a')->join('sepa_mandat as s', 's.id', '=', 'a.sepa_mandat_id')
                    ->where(['a.id' => $id, 's.partner_id' => $this->partner])->exists(),
                'zustand' => $this->eigenesMerkmal($argumente['gruppe'] ?? null, $id, zustand: true),
                'schluessel' => match (true) {
                    isset($argumente['gruppe']) => $this->eigenesMerkmal($argumente['gruppe'], $id),
                    str_starts_with($aktion, 'mandat'), $aktion === 'ankuendigungKorrigieren' => $this->eigen('sepa_mandat', $id),
                    str_starts_with($aktion, 'bankverbindung') => $this->eigen('bankverbindung', $id),
                    // Zufallsschlüssel der PDF- und Mailvorschau sind keine Nummern
                    default => $id === null,
                },
                default => true,
            };
            if (! $gehoert) {
                return false;
            }
        }

        return true;
    }

    private function eigen(string $tabelle, ?int $id): bool
    {
        return $id !== null && DB::table($tabelle)->where(['id' => $id, 'partner_id' => $this->partner])->exists();
    }

    /** Zeitreihe (oder mit $zustand eine Zeile daraus) einer Merkmalsgruppe: direkt am Partner oder über Anschrift, E-Mail, Telefon */
    private function eigenesMerkmal(mixed $gruppe, ?int $id, bool $zustand = false): bool
    {
        $g = is_string($gruppe) ? Merkmalsgruppe::tryFrom($gruppe) : null;
        if ($g === null || $id === null) {
            return false;
        }
        $schluessel = $zustand ? DB::table($g->tabelle())->where('id', $id)->value($g->schluesselspalte()) : $id;

        return $schluessel !== null && ($g->schluesselspalte() === 'partner_id'
            ? (int) $schluessel === (int) $this->partner
            : $this->eigen(substr($g->schluesselspalte(), 0, -3), (int) $schluessel));
    }
}
