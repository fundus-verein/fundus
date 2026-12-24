<?php

declare(strict_types=1);

namespace App\Vorstand;

use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Anträge von Mitgliedern zur Versammlung (Fachkonzept 14.1). Zugelassene kommen vor der Einladung auf die Tagesordnung. */
final class Versammlungsantraege
{
    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Versammlungen $versammlungen,
        private readonly GeboreneStimmberechtigte $stimmberechtigte,
    ) {}

    public function frist(int $versammlungId): string
    {
        $v = $this->versammlungen->versammlung($versammlungId);

        return CarbonImmutable::parse((string) $v->datum)->subDays((int) $this->parameter->wert('versammlung.antragsfrist_tage', (string) $v->datum))->toDateString();
    }

    public function stellen(int $versammlungId, int $partnerId, string $titel, string $wortlaut, string $eingangAm, Quelle $quelle = Quelle::Verwaltung): int
    {
        $v = $this->versammlungen->versammlung($versammlungId);
        if ($v->status === 'durchgefuehrt' || $v->datum < now()->toDateString()) {
            throw new \DomainException('Die Versammlung hat schon stattgefunden.');
        }
        if ($eingangAm > now()->toDateString()) {
            throw new \DomainException('Der Eingang kann nicht in der Zukunft liegen.');
        }
        if (! collect($this->stimmberechtigte->stimmberechtigte($eingangAm))->contains(fn (array $p): bool => $p['partner_id'] === $partnerId)) {
            throw new \DomainException('Anträge stellen können stimmberechtigte Mitglieder.');
        }

        return DB::transaction(function () use ($versammlungId, $partnerId, $titel, $wortlaut, $eingangAm, $quelle): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, $quelle, 'Antrag zur Versammlung', bezug: "versammlung:{$versammlungId}");

            return (int) DB::table('versammlung_antrag')->insertGetId(['versammlung_id' => $versammlungId, 'partner_id' => $partnerId, 'titel' => trim($titel), 'wortlaut' => trim($wortlaut),
                'eingang_am' => $eingangAm, 'frist_bis' => $this->frist($versammlungId)]);
        });
    }

    /** Zulassen; solange noch nicht eingeladen ist, wird der Antrag ein Tagesordnungspunkt. */
    public function zulassen(int $id, ?string $begruendung): void
    {
        $a = $this->offen($id);
        if ($a->eingang_am > $a->frist_bis && blank($begruendung)) {
            throw new \DomainException('Der Antrag kam nach Fristende ('.Anzeige::datum((string) $a->frist_bis).'). Bitte begründen, warum er zugelassen wird.');
        }
        DB::transaction(function () use ($a, $begruendung): void {
            $this->entscheiden((int) $a->id, 'zugelassen', $begruendung);
            if ($this->versammlungen->versammlung((int) $a->versammlung_id)->status === 'geplant') {
                $this->versammlungen->topHinzufuegen((int) $a->versammlung_id, 'Antrag: '.$a->titel, (string) $a->wortlaut);
            }
        });
    }

    public function ablehnen(int $id, string $begruendung): void
    {
        $this->offen($id);
        if (trim($begruendung) === '') {
            throw new \DomainException('Bitte begründen, warum der Antrag nicht behandelt wird.');
        }
        DB::transaction(fn () => $this->entscheiden($id, 'abgelehnt', $begruendung));
    }

    /**
     * Anstehende Versammlungen, zu denen im Portal noch Anträge gestellt werden können.
     *
     * @return list<array{id: int, art: string, datum: string, frist: string, verspaetet: bool}>
     */
    public function offeneTermine(): array
    {
        return array_values(DB::table('versammlung')->whereIn('status', ['geplant', 'eingeladen'])->where('datum', '>', now()->toDateString())->orderBy('datum')->get()
            ->map(fn (\stdClass $v): array => ['id' => (int) $v->id, 'art' => Versammlungen::ARTEN[$v->art] ?? (string) $v->art, 'datum' => (string) $v->datum,
                'frist' => $f = $this->frist((int) $v->id), 'verspaetet' => $f < now()->toDateString()])->all());
    }

    /** @return list<\stdClass> */
    public function eigene(int $partnerId): array
    {
        return array_values(DB::table('versammlung_antrag as a')->join('versammlung as v', 'v.id', '=', 'a.versammlung_id')->where('a.partner_id', $partnerId)
            ->orderByDesc('a.id')->get(['a.titel', 'a.eingang_am', 'a.status', 'a.begruendung', 'v.datum'])->all());
    }

    /** @return list<\stdClass> */
    public function liste(int $versammlungId): array
    {
        return array_values(DB::select(
            'select a.*, (select pn.anzeigename from partner_name_am(a.partner_id, current_date) pn) as name
               from versammlung_antrag a where a.versammlung_id = ? order by a.id', [$versammlungId]));
    }

    private function offen(int $id): \stdClass
    {
        return DB::table('versammlung_antrag')->where('id', $id)->where('status', 'offen')->first() ?? throw new \DomainException('Über diesen Antrag ist schon entschieden.');
    }

    private function entscheiden(int $id, string $status, ?string $begruendung): void
    {
        Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Antrag zur Versammlung '.$status);
        DB::table('versammlung_antrag')->where('id', $id)->update(['status' => $status, 'begruendung' => blank($begruendung) ? null : trim((string) $begruendung), 'entschieden_am' => now(), 'entschieden_von' => Auth::id()]);
    }
}
