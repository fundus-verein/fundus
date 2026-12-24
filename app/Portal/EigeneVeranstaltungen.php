<?php

declare(strict_types=1);

namespace App\Portal;

use App\Gruppen\Gruppen;
use App\Support\Protokoll\Quelle;
use App\Veranstaltungen\Anmeldestatus;
use App\Veranstaltungen\Anmeldungen;
use App\Veranstaltungen\Dienste;
use App\Veranstaltungen\Kalendertermine;
use App\Veranstaltungen\Termin;
use App\Veranstaltungen\Veranstaltungen;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Veranstaltungen und Helferdienste im Portal (Fachkonzept 14.2, 15.2). Man sieht nur, wofür man zur Zielgruppe gehört.
 * Die Person kommt über ihr Konto, nie über eine Nummer aus der Anfrage.
 */
final class EigeneVeranstaltungen
{
    public function __construct(
        private readonly Veranstaltungen $veranstaltungen,
        private readonly Anmeldungen $anmeldungen,
        private readonly Dienste $dienste,
        private readonly Gruppen $gruppen,
    ) {}

    /** @return list<array{v: \stdClass, status: ?Anmeldestatus, frei: ?int, dienste: list<array{d: \stdClass, eigen: bool}>}> */
    public function liste(int $partnerId): array
    {
        if (! $this->veranstaltungen->eingeschaltet()) {
            return [];
        }
        $liste = [];
        foreach (DB::table('veranstaltung')->where('abgesagt', false)->where('ende', '>=', now())->orderBy('beginn')->pluck('id') as $id) {
            $v = $this->veranstaltungen->lesen((int) $id);
            if ($v === null || ! $this->gehoertDazu($v, $partnerId)) {
                continue;
            }
            $dienste = array_map(fn (\stdClass $d): array => ['d' => $d, 'eigen' => $this->dienste->zusagestatus((int) $d->id, $partnerId)?->besetzt() ?? false],
                $this->dienste->zurVeranstaltung((int) $v->id));
            if ($v->anmeldung_erforderlich || $dienste !== []) {
                $liste[] = ['v' => $v, 'status' => $this->status((int) $v->id, $partnerId), 'frei' => $this->anmeldungen->freiePlaetze((int) $v->id), 'dienste' => $dienste];
            }
        }

        return $liste;
    }

    /**
     * Termine für das Kalender-Abo: Veranstaltungen der eigenen Zielgruppe, für Mitglieder Versammlungen, zu denen eingeladen
     * ist, und die eigenen Helferdienste.
     *
     * @return list<Termin>
     */
    public function termine(int $partnerId, CarbonImmutable $ab, CarbonImmutable $bis): array
    {
        $termine = [];
        if ($this->veranstaltungen->eingeschaltet()) {
            foreach (DB::table('veranstaltung')->where('beginn', '<=', $bis)->where('ende', '>=', $ab)->orderBy('beginn')->get() as $v) {
                if ($this->gehoertDazu($v, $partnerId)) {
                    $termine[] = new Termin('veranstaltung-'.$v->id, 'veranstaltung', (string) $v->bezeichnung, (string) $v->beginn, (string) $v->ende, $v->ort, (bool) $v->abgesagt);
                }
            }
            foreach (DB::table('dienst as d')->join('veranstaltung as v', 'v.id', '=', 'd.veranstaltung_id')->where('d.beginn', '<=', $bis)->where('d.ende', '>=', $ab)->where('d.gestrichen', false)
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('dienst_zusage as z')->whereColumn('z.dienst_id', 'd.id')->where('z.partner_id', $partnerId))
                ->orderBy('d.beginn')->get(['d.*', 'v.bezeichnung as veranstaltung', 'v.ort', 'v.abgesagt']) as $d) {
                if ($this->dienste->zusagestatus((int) $d->id, $partnerId)?->besetzt() ?? false) {
                    $termine[] = new Termin('dienst-'.$d->id, 'dienst', 'Helferdienst: '.$d->bezeichnung.' ('.$d->veranstaltung.')', (string) $d->beginn, (string) $d->ende, $d->ort, (bool) $d->abgesagt);
                }
            }
        }
        if ($this->istMitglied($partnerId)) {
            foreach (Kalendertermine::versammlungen($ab, $bis) as $v) {
                if ($v->eingeladen_am !== null) {
                    $termine[] = new Termin('versammlung-'.$v->id, 'versammlung', 'Mitgliederversammlung', $v->datum.' '.$v->beginn, null, $v->ort, false);
                }
            }
        }

        return $termine;
    }

    public function anmelden(int $partnerId, int $veranstaltungId, int $personen): Anmeldestatus
    {
        $this->pruefen($veranstaltungId, $partnerId);

        return $this->anmeldungen->anmelden($veranstaltungId, $partnerId, $personen, quelle: Quelle::Portal);
    }

    public function abmelden(int $partnerId, int $veranstaltungId): void
    {
        $id = DB::table('veranstaltung_anmeldung')->where('veranstaltung_id', $veranstaltungId)->where('partner_id', $partnerId)->value('id')
            ?? throw new \DomainException('Sie sind zu dieser Veranstaltung nicht angemeldet.');
        $this->anmeldungen->abmelden((int) $id, quelle: Quelle::Portal);
    }

    public function dienstUebernehmen(int $partnerId, int $dienstId): void
    {
        DB::transaction(function () use ($partnerId, $dienstId): void {
            $dienst = $this->dienst($dienstId);
            $this->pruefen((int) $dienst->veranstaltung_id, $partnerId);
            foreach ($this->dienste->zurVeranstaltung((int) $dienst->veranstaltung_id) as $d) {
                if ((int) $d->id === $dienstId && (int) $d->besetzt >= (int) $d->benoetigt) {
                    throw new \DomainException('Dieser Dienst ist schon voll besetzt. Vielen Dank!');
                }
            }
            $this->dienste->zusagen($dienstId, $partnerId, quelle: Quelle::Portal);
        });
    }

    public function dienstAbsagen(int $partnerId, int $dienstId): void
    {
        $this->dienst($dienstId);
        $this->dienste->absagen($dienstId, $partnerId, quelle: Quelle::Portal);
    }

    private function dienst(int $id): \stdClass
    {
        // Gesperrt, damit zwei Zusagen nicht beide den letzten Platz bekommen
        $dienst = DB::table('dienst')->where('id', $id)->where('gestrichen', false)->lockForUpdate()->first();
        if (! $dienst instanceof \stdClass || $dienst->beginn <= now()->toDateTimeString()) {
            throw new \DomainException('Dieser Dienst hat schon begonnen oder steht nicht mehr im Plan.');
        }

        return $dienst;
    }

    private function status(int $veranstaltungId, int $partnerId): ?Anmeldestatus
    {
        $id = DB::table('veranstaltung_anmeldung')->where('veranstaltung_id', $veranstaltungId)->where('partner_id', $partnerId)->value('id');
        $status = $id === null ? null : $this->anmeldungen->status((int) $id);

        return $status === Anmeldestatus::Abgemeldet ? null : $status;
    }

    private function pruefen(int $veranstaltungId, int $partnerId): void
    {
        $v = $this->veranstaltungen->eingeschaltet() ? $this->veranstaltungen->lesen($veranstaltungId) : null;
        if ($v === null || ! $this->gehoertDazu($v, $partnerId)) {
            throw new \DomainException('Diese Veranstaltung gibt es nicht.');
        }
        if ($v->beginn <= now()->toDateTimeString()) {
            throw new \DomainException('Die Veranstaltung hat schon begonnen.');
        }
    }

    private function istMitglied(int $partnerId): bool
    {
        return (bool) DB::scalar('select ist_mitglied(?, ?::date)', [$partnerId, now()->toDateString()]);
    }

    private function gehoertDazu(\stdClass $v, int $partnerId): bool
    {
        $heute = now()->toDateString();

        return match ($v->zielgruppe) {
            'oeffentlich' => true,
            'mitglieder' => $this->istMitglied($partnerId),
            'gruppe' => collect($this->gruppen->mitgliederAm((int) $v->gruppe_id, $heute))->contains(fn (\stdClass $m): bool => (int) $m->partner_id === $partnerId),
            default => false,
        };
    }
}
