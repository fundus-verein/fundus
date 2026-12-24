<?php

declare(strict_types=1);

namespace App\Mitglieder;

use App\Beitraege\Beitragsvereinbarungen;
use App\Gruppen\Gruppen;
use App\Merkmale\Datentyp;
use App\Merkmale\Merkmale;
use App\Merkmale\Merkmalswerte;
use App\Partner\Partnertyp;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Massenänderungen mit Vorschau (Fachkonzept 6.4). Die Auswahl (Klartext, Stichtag, Trefferzahl und jede Mitgliedschaft)
 * steht fest, bevor sich etwas ändert (I69); ausgeführt wird nur, was die Vorschau zeigt. Jede Position ändert ihr eigener
 * Dienst mit seinen Regeln; scheitert eine, bleiben die übrigen gültig und der Grund steht an der Position.
 */
final class Massenaenderungen
{
    /** @var array<string, string> */
    public const array ARTEN = [
        'mitgliedsart' => 'Mitgliedsart wechseln', 'jahresbetrag' => 'Jahresbeitrag ändern', 'gruppe' => 'In Gruppe aufnehmen',
        'gruppe_austragen' => 'Aus Gruppe austragen', 'merkmal' => 'Merkmal setzen',
    ];

    public function __construct(
        private readonly Mitgliederverwaltung $mitglieder,
        private readonly Mitgliedsarten $arten,
        private readonly Beitragsvereinbarungen $beitraege,
        private readonly Gruppen $gruppen,
        private readonly Merkmalswerte $merkmalswerte,
        private readonly Merkmale $merkmale,
    ) {}

    /**
     * @param  array{mitgliedsart_id?: int, betrag?: string, gruppe_id?: int, merkmal_id?: int, wert?: string}  $werte
     * @param  list<int>  $mitgliedschaften
     */
    public function anlegen(string $art, array $werte, string $ab, array $mitgliedschaften, string $auswahl, string $stichtag): int
    {
        if (! isset(self::ARTEN[$art])) {
            throw new \InvalidArgumentException("Eine Massenänderung „{$art}“ gibt es nicht.");
        }
        $mitgliedschaften = array_values(array_unique($mitgliedschaften));
        if ($mitgliedschaften === []) {
            throw new \DomainException('Bitte Mitglieder markieren.');
        }
        if (isset($werte['betrag'])) {
            $werte['betrag'] = str_replace(',', '.', trim($werte['betrag']));
            if (preg_match('/^\d{1,7}(\.\d{1,2})?$/', $werte['betrag']) !== 1) {
                throw new \DomainException('Bitte den Jahresbeitrag als Zahl angeben, zum Beispiel 24,00.');
            }
        }

        return DB::transaction(function () use ($art, $werte, $ab, $mitgliedschaften, $auswahl, $stichtag): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Massenänderung vorbereiten');
            $id = (int) DB::table('massenaenderung')->insertGetId([
                'art' => $art, 'werte' => json_encode($werte, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'beschreibung' => self::ARTEN[$art].': '.$this->zielwert($art, $werte, $ab),
                'gilt_ab' => $ab, 'auswahl' => $auswahl, 'stichtag' => $stichtag, 'trefferzahl' => count($mitgliedschaften), 'angelegt_von' => Auth::id(),
            ]);
            foreach ($mitgliedschaften as $m) {
                $partner = (int) DB::table('mitgliedschaft')->where('id', $m)->value('partner_id');
                DB::table('massenaenderung_position')->insert(['massenaenderung_id' => $id, 'partner_id' => $partner, 'mitgliedschaft_id' => $m, ...$this->vorschau($art, $werte, $ab, $m, $partner)]);
            }

            return $id;
        });
    }

    /** @return array{geaendert: int, uebersprungen: int, fehler: int} */
    public function ausfuehren(int $id): array
    {
        $zahlen = ['geaendert' => 0, 'uebersprungen' => 0, 'fehler' => 0];
        DB::transaction(function () use ($id, &$zahlen): void {
            $m = DB::table('massenaenderung')->where('id', $id)->lockForUpdate()->first() ?? throw new \DomainException('Diese Massenänderung gibt es nicht.');
            if ($m->ausgefuehrt_am !== null) {
                throw new \DomainException('Diese Massenänderung ist schon ausgeführt.');
            }
            /** @var array{mitgliedsart_id?: int, betrag?: string, gruppe_id?: int, merkmal_id?: int, wert?: string} $werte */
            $werte = json_decode((string) $m->werte, true, 512, JSON_THROW_ON_ERROR);
            foreach (DB::table('massenaenderung_position')->where('massenaenderung_id', $id)->orderBy('id')->get() as $p) {
                // Seit der Vorschau kann sich etwas geändert haben
                $jetzt = $this->vorschau((string) $m->art, $werte, (string) $m->gilt_ab, (int) $p->mitgliedschaft_id, (int) $p->partner_id);
                $ergebnis = ['ergebnis' => 'uebersprungen', 'fehler' => null];
                if ($p->hindernis === null && $jetzt['hindernis'] === null && $jetzt['alt'] !== $p->alt) {
                    $ergebnis = ['ergebnis' => 'fehler', 'fehler' => 'Der Wert hat sich seit der Vorschau geändert.'];
                } elseif ($p->hindernis === null && $jetzt['hindernis'] === null) {
                    try {
                        DB::transaction(fn () => $this->aendern((string) $m->art, $werte, (string) $m->gilt_ab, (int) $p->mitgliedschaft_id, (int) $p->partner_id, 'Massenänderung '.$id));
                        $ergebnis = ['ergebnis' => 'geaendert', 'fehler' => null];
                    } catch (\DomainException $e) {
                        $ergebnis = ['ergebnis' => 'fehler', 'fehler' => $e->getMessage()];
                    }
                }
                Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Massenänderung ausführen', bezug: 'massenaenderung:'.$id);
                DB::table('massenaenderung_position')->where('id', $p->id)->update($ergebnis);
                $zahlen[$ergebnis['ergebnis']]++;
            }
            DB::table('massenaenderung')->where('id', $id)->update(['ausgefuehrt_am' => now(), 'ausgefuehrt_von' => Auth::id()]);
        });

        return $zahlen;
    }

    public function lesen(int $id): ?\stdClass
    {
        return DB::table('massenaenderung')->where('id', $id)->first();
    }

    /** @return list<\stdClass> */
    public function positionen(int $id): array
    {
        return array_values(DB::select(
            'select p.*, (select pn.anzeigename from partner_name_am(p.partner_id, current_date) pn) as name
               from massenaenderung_position p where p.massenaenderung_id = ? order by name, p.id', [$id]));
    }

    /**
     * @param  array{mitgliedsart_id?: int, betrag?: string, gruppe_id?: int, merkmal_id?: int, wert?: string}  $werte
     * @return array{alt: ?string, neu: ?string, hindernis: ?string}
     */
    private function vorschau(string $art, array $werte, string $ab, int $mitgliedschaft, int $partner): array
    {
        $neu = $this->zielwert($art, $werte, $ab);
        [$alt, $hindernis] = match ($art) {
            'mitgliedsart' => $this->alteArt($mitgliedschaft, $ab, (int) ($werte['mitgliedsart_id'] ?? 0)),
            'jahresbetrag' => $this->alterBetrag($mitgliedschaft, $ab),
            'gruppe' => [$this->inGruppe($werte, $partner, $ab) ? 'in der Gruppe' : null, $this->inGruppe($werte, $partner, $ab) ? 'schon in der Gruppe' : null],
            'gruppe_austragen' => [$this->inGruppe($werte, $partner, $ab) ? 'in der Gruppe' : null, $this->inGruppe($werte, $partner, $ab) ? null : 'nicht in der Gruppe'],
            default => $this->altesMerkmal($werte, $mitgliedschaft, $partner, $ab),
        };
        if ($hindernis === null && $alt === $neu) {
            $hindernis = 'ist schon so';
        }

        return ['alt' => $alt, 'neu' => $neu, 'hindernis' => $hindernis];
    }

    /** @param  array{mitgliedsart_id?: int, betrag?: string, gruppe_id?: int, merkmal_id?: int, wert?: string}  $werte */
    private function aendern(string $art, array $werte, string $ab, int $mitgliedschaft, int $partner, string $kommentar): void
    {
        match ($art) {
            'mitgliedsart' => $this->mitglieder->artWechseln($mitgliedschaft, $ab, (int) ($werte['mitgliedsart_id'] ?? 0), Folgezustaende::Erhalten, $kommentar),
            'jahresbetrag' => $this->beitraege->aendern((int) $this->vereinbarung($mitgliedschaft, $ab)?->id, $ab, ['jahresbetrag' => $werte['betrag'] ?? null], Folgezustaende::Erhalten, $kommentar),
            'gruppe' => $this->gruppen->aufnehmen((int) ($werte['gruppe_id'] ?? 0), [$partner], $ab),
            'gruppe_austragen' => $this->gruppen->austragen((int) ($werte['gruppe_id'] ?? 0), $partner, $ab, $kommentar),
            default => $this->merkmalAmPartner((int) ($werte['merkmal_id'] ?? 0), $ab)
                ? $this->merkmalswerte->setzen($partner, (int) ($werte['merkmal_id'] ?? 0), $ab, $werte['wert'] ?? null, Folgezustaende::Erhalten, $kommentar)
                : $this->merkmalswerte->setzenAnMitgliedschaft($mitgliedschaft, (int) ($werte['merkmal_id'] ?? 0), $ab, $werte['wert'] ?? null, Folgezustaende::Erhalten, $kommentar),
        };
    }

    /** @param  array{mitgliedsart_id?: int, betrag?: string, gruppe_id?: int, merkmal_id?: int, wert?: string}  $werte */
    private function zielwert(string $art, array $werte, string $ab): string
    {
        if ($art === 'mitgliedsart') {
            return $this->arten->auswahl($ab)[(int) ($werte['mitgliedsart_id'] ?? 0)] ?? throw new \DomainException('Diese Mitgliedsart gibt es am Tag der Änderung nicht.');
        }
        if ($art === 'jahresbetrag') {
            return Anzeige::euro($werte['betrag'] ?? throw new \DomainException('Bitte den Jahresbeitrag angeben.'));
        }
        if ($art === 'merkmal') {
            $d = $this->merkmal((int) ($werte['merkmal_id'] ?? 0), $ab);

            return $d->bezeichnung.' = '.Datentyp::from((string) $d->datentyp)->anzeigen(Datentyp::from((string) $d->datentyp)->normalisieren($werte['wert'] ?? null, $d->auswahlwerte));
        }

        return ($art === 'gruppe' ? '' : 'nicht mehr ').($this->gruppen->auswahl($ab, nurManuelle: true)[(int) ($werte['gruppe_id'] ?? 0)] ?? throw new \DomainException('Diese Gruppe gibt es am Tag der Änderung nicht.'));
    }

    /** @return array{0: ?string, 1: ?string} */
    private function alteArt(int $mitgliedschaft, string $ab, int $art): array
    {
        $alt = DB::scalar('select a.bezeichnung from mitgliedschaft_mitgliedsart z join mitgliedsart_zustand a on a.mitgliedsart_id = z.mitgliedsart_id and a.gueltig @> ?::date where z.mitgliedschaft_id = ? and z.gueltig @> ?::date', [$ab, $mitgliedschaft, $ab]);
        if (! is_string($alt)) {
            return [null, 'keine Mitgliedschaft am '.Anzeige::datum($ab)];
        }
        $typ = (string) DB::table('mitgliedschaft as m')->join('partner as p', 'p.id', '=', 'm.partner_id')->where('m.id', $mitgliedschaft)->value('p.typ');

        return [$alt, $this->arten->erlaubt($art, Partnertyp::from($typ), $ab) ? null : 'diese Mitgliedsart ist hier nicht erlaubt'];
    }

    /** @return array{0: ?string, 1: ?string} */
    private function alterBetrag(int $mitgliedschaft, string $ab): array
    {
        $v = $this->vereinbarung($mitgliedschaft, $ab);
        if ($v === null) {
            return [null, 'keine oder mehrere Beitragsvereinbarungen'];
        }
        if ($v->befreiungsgrund !== null) {
            return ['befreit', 'vom Beitrag befreit'];
        }
        $betrag = $this->beitraege->jahresbetragAm((int) $v->id, $ab);

        return [$betrag === null ? null : Anzeige::euro($betrag), $v->jahresbetrag === null ? 'zahlt den festen Beitragssatz' : null];
    }

    /** Die eine regelmäßige Vereinbarung am Tag, oder null */
    private function vereinbarung(int $mitgliedschaft, string $ab): ?\stdClass
    {
        $alle = DB::select(
            "select v.id, z.jahresbetrag, z.befreiungsgrund from beitragsvereinbarung v
               join beitragsvereinbarung_zustand z on z.beitragsvereinbarung_id = v.id and z.gueltig @> ?::date
               join beitragsart_zustand a on a.beitragsart_id = v.beitragsart_id and a.gueltig @> ?::date and a.kategorie = 'regelmaessig'
              where v.mitgliedschaft_id = ?", [$ab, $ab, $mitgliedschaft]);

        return count($alle) === 1 ? $alle[0] : null;
    }

    /** @param  array{mitgliedsart_id?: int, betrag?: string, gruppe_id?: int, merkmal_id?: int, wert?: string}  $werte */
    private function inGruppe(array $werte, int $partner, string $ab): bool
    {
        return DB::table('gruppe_partner')->where('gruppe_id', (int) ($werte['gruppe_id'] ?? 0))->where('partner_id', $partner)->whereRaw('gueltig @> ?::date', [$ab])->exists();
    }

    /**
     * @param  array{mitgliedsart_id?: int, betrag?: string, gruppe_id?: int, merkmal_id?: int, wert?: string}  $werte
     * @return array{0: ?string, 1: ?string}
     */
    private function altesMerkmal(array $werte, int $mitgliedschaft, int $partner, string $ab): array
    {
        $d = $this->merkmal((int) ($werte['merkmal_id'] ?? 0), $ab);
        $amPartner = $d->gilt_fuer !== 'mitgliedschaft';
        $typ = (string) DB::table('partner')->where('id', $partner)->value('typ');
        if ($amPartner && $d->gilt_fuer !== 'beide' && $d->gilt_fuer !== $typ) {
            return [null, 'das Merkmal gilt hier nicht'];
        }
        $wert = DB::table('merkmalswert as w')->join('merkmalswert_zustand as z', 'z.merkmalswert_id', '=', 'w.id')->where('w.merkmalsdefinition_id', $d->id)
            ->where($amPartner ? 'w.partner_id' : 'w.mitgliedschaft_id', $amPartner ? $partner : $mitgliedschaft)->whereRaw('z.gueltig @> ?::date', [$ab])->value('z.wert');

        return [$wert === null ? null : $d->bezeichnung.' = '.Datentyp::from((string) $d->datentyp)->anzeigen((string) $wert), null];
    }

    private function merkmalAmPartner(int $id, string $ab): bool
    {
        return $this->merkmal($id, $ab)->gilt_fuer !== 'mitgliedschaft';
    }

    private function merkmal(int $id, string $ab): \stdClass
    {
        foreach (array_map(Merkmale::auspacken(...), $this->merkmale->gueltigAm($ab)) as $d) {
            if ((int) $d->id === $id) {
                return $d;
            }
        }
        throw new \DomainException('Dieses Merkmal gibt es am Tag der Änderung nicht.');
    }
}
