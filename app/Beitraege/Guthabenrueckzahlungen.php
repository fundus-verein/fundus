<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Kassenbuch\Betrag;
use App\Kassenbuch\Geldkonten;
use App\Support\Anzeige;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Recht;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Guthaben zurückzahlen (Fachkonzept 7.10), auch an Erben gegen Nachweis (6.2). Die Kasse beantragt, eine zweite Person gibt
 * frei, danach überweist die Kasse und verknüpft den Kontoumsatz. Der Name des Kontoinhabers ist Pflicht, eine
 * Abweichungsmeldung der Bank wird festgehalten (I52). Schon der Antrag bindet den Betrag.
 */
final class Guthabenrueckzahlungen
{
    public function beantragen(int $guthabenId, string $betrag, string $kontoinhaber, string $iban, bool $anErben = false, ?int $nachweisId = null): int
    {
        $this->recht(Recht::KassenbuchBuchen, 'Rückzahlungen beantragt die Kasse.');
        $betrag = Betrag::pruefen($betrag);
        $iban = Geldkonten::ibanOhneLeerzeichen($iban);
        if (! Geldkonten::ibanGueltig($iban)) {
            throw new \DomainException('Die IBAN stimmt nicht: Länge oder Prüfziffer passen nicht.');
        }
        $g = DB::selectOne('select g.partner_id, guthaben_rest(g.id)::text as rest from guthaben g where g.id = ?', [$guthabenId]) ?? throw new \DomainException('Dieses Guthaben gibt es nicht.');
        if (Betrag::cent($betrag) <= 0 || Betrag::cent($betrag) > Betrag::cent((string) $g->rest)) {
            throw new \DomainException('Zurückzahlen lässt sich höchstens der Rest von '.$g->rest.' €.');
        }
        $tot = DB::table('personendaten')->where('partner_id', $g->partner_id)->whereNotNull('sterbedatum')->exists();
        if ($tot && ! $anErben) {
            throw new \DomainException('Die Person ist verstorben. Eine Rückzahlung geht nur an die Erben, mit Nachweis.');
        }
        if ($anErben && (! $tot || $nachweisId === null)) {
            throw new \DomainException('An Erben wird nur gezahlt, wenn das Sterbedatum eingetragen ist und der Nachweis (Erbschein oder Vollmacht) als Dokument vorliegt.');
        }

        return DB::transaction(function () use ($guthabenId, $betrag, $kontoinhaber, $iban, $anErben, $nachweisId): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Rückzahlung eines Guthabens beantragen', bezug: 'guthaben:'.$guthabenId);

            return (int) DB::table('guthaben_rueckzahlung')->insertGetId(['guthaben_id' => $guthabenId, 'betrag' => $betrag, 'kontoinhaber' => trim($kontoinhaber), 'iban_verschluesselt' => Iban::verschluesseln($iban),
                'an_erben' => $anErben, 'nachweis_dokument_id' => $nachweisId, 'beantragt_von' => Auth::id()]);
        });
    }

    public function entscheiden(int $id, bool $freigeben, ?string $grund = null): void
    {
        $this->recht(Recht::AuslagenFreigeben, 'Rückzahlungen gibt frei, wer das Recht „Auslagen freigeben“ hat.');
        $r = DB::table('guthaben_rueckzahlung')->where('id', $id)->first() ?? throw new \DomainException('Diese Rückzahlung gibt es nicht.');
        if ((int) $r->beantragt_von === (int) Auth::id()) {
            throw new \DomainException('Freigeben muss eine andere Person als die, die beantragt hat.');
        }
        if (! $freigeben && blank($grund)) {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        $this->setzen($id, 'entschieden_am', ['entschieden_am' => now(), 'entschieden_von' => Auth::id(), 'ergebnis' => $freigeben ? 'freigegeben' : 'abgelehnt', 'grund' => blank($grund) ? null : trim((string) $grund)], $freigeben ? 'Rückzahlung freigeben' : 'Rückzahlung ablehnen');
    }

    /** Überwiesen: Kontoumsatz verknüpfen; meldete die Bank einen anderen Namen, steht das dabei (I52) */
    public function ausgezahlt(int $id, int $kontoumsatzId, ?string $abweichung = null): void
    {
        $this->recht(Recht::KassenbuchBuchen, 'Die Auszahlung erfasst die Kasse.');
        $r = DB::table('guthaben_rueckzahlung')->where('id', $id)->first();
        if ($r?->ergebnis !== 'freigegeben') {
            throw new \DomainException('Ausgezahlt wird erst nach der Freigabe.');
        }
        $u = DB::selectOne('select betrag::text as betrag, buchungstag::text as tag from kontoumsatz where id = ?', [$kontoumsatzId]) ?? throw new \DomainException('Diesen Kontoumsatz gibt es nicht.');
        if (Betrag::cent((string) $u->betrag) !== -Betrag::cent((string) $r->betrag)) {
            throw new \DomainException('Der Kontoumsatz passt nicht zum Betrag der Rückzahlung.');
        }
        $this->setzen($id, 'ausgezahlt_am', ['ausgezahlt_am' => $u->tag, 'kontoumsatz_id' => $kontoumsatzId, 'abweichung' => blank($abweichung) ? null : trim((string) $abweichung)], 'Rückzahlung ausgezahlt');
    }

    /** @return list<\stdClass> offene zuerst */
    public function liste(): array
    {
        return array_map(function (\stdClass $r): \stdClass {
            $r->iban = Iban::entschluesseln($r->iban_verschluesselt);
            unset($r->iban_verschluesselt);
            $r->stand = match (true) {
                $r->ausgezahlt_am !== null => 'ausgezahlt', $r->ergebnis === 'abgelehnt' => 'abgelehnt', $r->ergebnis === 'freigegeben' => 'freigegeben', default => 'wartet auf Freigabe'
            };

            return $r;
        }, array_values(DB::select("select r.*, r.betrag::text as betrag, g.partner_id, u.name as von,
                (select pn.anzeigename from partner_name_am(g.partner_id, current_date) pn) as name
           from guthaben_rueckzahlung r join guthaben g on g.id = r.guthaben_id join users u on u.id = r.beantragt_von order by r.ausgezahlt_am is not null or r.ergebnis is not distinct from 'abgelehnt', r.id desc")));
    }

    /** @return array<int, string> Guthaben mit Rest */
    public function guthabenauswahl(): array
    {
        return array_column(array_map(fn (\stdClass $g): array => [(int) $g->id, $g->name.': '.str_replace('.', ',', (string) $g->rest).' €'], DB::select(
            'select g.id, guthaben_rest(g.id)::text as rest, (select pn.anzeigename from partner_name_am(g.partner_id, current_date) pn) as name
               from guthaben g where guthaben_rest(g.id) > 0 order by 3')), 1, 0);
    }

    /** @return array<int, string> passende Abbuchungen */
    public function umsatzauswahl(int $id): array
    {
        return array_column(array_map(fn (\stdClass $u): array => [(int) $u->id, Anzeige::datum((string) $u->buchungstag).' '.$u->verwendungszweck], DB::select(
            'select u.id, u.buchungstag, u.verwendungszweck from kontoumsatz u join guthaben_rueckzahlung r on r.id = ? where u.betrag::numeric = -r.betrag::numeric
                and not exists (select 1 from guthaben_rueckzahlung x where x.kontoumsatz_id = u.id) order by u.buchungstag desc limit 50', [$id])), 1, 0);
    }

    public function zuErledigen(): int
    {
        return DB::table('guthaben_rueckzahlung')->whereNull('ausgezahlt_am')->whereRaw("ergebnis is distinct from 'abgelehnt'")->count();
    }

    /** @param  array<string, mixed>  $werte */
    private function setzen(int $id, string $kennspalte, array $werte, string $vorgang): void
    {
        DB::transaction(function () use ($id, $kennspalte, $werte, $vorgang): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, $vorgang, bezug: 'guthaben_rueckzahlung:'.$id);
            if (DB::table('guthaben_rueckzahlung')->where('id', $id)->whereNull($kennspalte)->update($werte) === 0) {
                throw new \DomainException('Das ist schon geschehen.');
            }
        });
    }

    private function recht(Recht $recht, string $text): void
    {
        if (! Gate::allows($recht->value)) {
            throw new \DomainException($text);
        }
    }
}
