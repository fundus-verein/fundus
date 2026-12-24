<?php

declare(strict_types=1);

namespace App\Veranstaltungen;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Anmeldungen zu Veranstaltungen mit Warteliste (Fachkonzept 5.4.12, 14.2).
 *
 * Eine Anmeldung ist ein Anker (Veranstaltung + Partner) mit Status-Ereignissen; es gilt das
 * letzte. Ereignisse werden nur angefügt, nie geändert. Ist die Teilnehmergrenze (in Personen)
 * erreicht, kommt eine neue Anmeldung auf die Warteliste. Nachrücken entscheidet ein Mensch,
 * weil Fundus die Person noch nicht selbst benachrichtigen kann (Kommunikations-Kern, Kapitel 11).
 */
final class Anmeldungen
{
    public function __construct(private readonly Veranstaltungen $veranstaltungen) {}

    /**
     * Anmelden (auch erneut nach einer Abmeldung).
     *
     * @return Anmeldestatus angemeldet oder Warteliste
     */
    public function anmelden(int $veranstaltungId, int $partnerId, int $personen = 1, ?string $bemerkung = null, Quelle $quelle = Quelle::Verwaltung): Anmeldestatus
    {
        self::personenPruefen($personen);

        return DB::transaction(function () use ($veranstaltungId, $partnerId, $personen, $bemerkung, $quelle): Anmeldestatus {
            Kontext::vorgang(Aenderungsart::Ersterfassung, $quelle, 'Veranstaltung: Anmeldung');
            $veranstaltung = $this->veranstaltungSperren($veranstaltungId);
            if (! $veranstaltung->anmeldung_erforderlich) {
                throw new \DomainException('Für diese Veranstaltung ist keine Anmeldung vorgesehen.');
            }

            $anmeldung = DB::table('veranstaltung_anmeldung')
                ->where('veranstaltung_id', $veranstaltungId)->where('partner_id', $partnerId)->value('id');
            if ($anmeldung !== null) {
                $status = $this->status((int) $anmeldung);
                if ($status !== null && $status !== Anmeldestatus::Abgemeldet) {
                    throw new \DomainException('Diese Person ist schon angemeldet ('.$status->bezeichnung().').');
                }
                $anmeldung = (int) $anmeldung;
            } else {
                $anmeldung = (int) DB::table('veranstaltung_anmeldung')->insertGetId([
                    'veranstaltung_id' => $veranstaltungId,
                    'partner_id' => $partnerId,
                ]);
            }

            $frei = $this->freiePlaetzeIntern($veranstaltung);
            $status = $frei === null || $frei >= $personen ? Anmeldestatus::Angemeldet : Anmeldestatus::Warteliste;
            $this->ereignis($anmeldung, $status, $personen, $bemerkung);

            return $status;
        });
    }

    /** Abmelden; jederzeit möglich (14.2). Der Platz wird frei, die Warteliste rückt nicht selbst nach. */
    public function abmelden(int $anmeldungId, ?string $bemerkung = null, Quelle $quelle = Quelle::Verwaltung): void
    {
        $this->wechseln($anmeldungId, Anmeldestatus::Abgemeldet, [Anmeldestatus::Angemeldet, Anmeldestatus::Warteliste], 'Veranstaltung: Abmeldung', $bemerkung, $quelle);
    }

    /** Von der Warteliste nachrücken, wenn genug Plätze frei sind. */
    public function nachruecken(int $anmeldungId): void
    {
        DB::transaction(function () use ($anmeldungId): void {
            $anmeldung = $this->anmeldung($anmeldungId);
            $veranstaltung = $this->veranstaltungSperren((int) $anmeldung->veranstaltung_id);
            $frei = $this->freiePlaetzeIntern($veranstaltung);
            $letztes = $this->letztesEreignis($anmeldungId);
            if ($frei !== null && $letztes !== null && $frei < (int) $letztes->personen) {
                throw new \DomainException("Es sind nur {$frei} Plätze frei; die Anmeldung umfasst {$letztes->personen} Personen.");
            }
            $this->wechseln($anmeldungId, Anmeldestatus::Angemeldet, [Anmeldestatus::Warteliste], 'Veranstaltung: von der Warteliste nachgerückt');
        });
    }

    /** Anwesenheit am Tag abhaken (Liste zum Abhaken, 14.1/14.2). */
    public function teilgenommen(int $anmeldungId): void
    {
        $this->wechseln($anmeldungId, Anmeldestatus::Teilgenommen, [Anmeldestatus::Angemeldet], 'Veranstaltung: teilgenommen');
    }

    /** Freie Plätze (Personen) oder null, wenn es keine Grenze gibt. */
    public function freiePlaetze(int $veranstaltungId): ?int
    {
        $veranstaltung = $this->veranstaltungen->lesen($veranstaltungId);

        return $veranstaltung === null ? null : $this->freiePlaetzeIntern($veranstaltung);
    }

    /** Belegte Plätze (Personen mit Status angemeldet oder teilgenommen). */
    public function belegt(int $veranstaltungId): int
    {
        return (int) DB::selectOne(
            "select coalesce(sum(e.personen), 0) as n
               from veranstaltung_anmeldung a
               join lateral (select status, personen from veranstaltung_anmeldung_ereignis
                              where anmeldung_id = a.id order by id desc limit 1) e on true
              where a.veranstaltung_id = ? and e.status in ('angemeldet', 'teilgenommen')",
            [$veranstaltungId],
        )->n;
    }

    public function status(int $anmeldungId): ?Anmeldestatus
    {
        $letztes = $this->letztesEreignis($anmeldungId);

        return $letztes === null ? null : Anmeldestatus::from((string) $letztes->status);
    }

    /**
     * Verlauf einer Anmeldung, älteste zuerst.
     *
     * @return list<\stdClass>
     */
    public function verlauf(int $anmeldungId): array
    {
        return array_values(DB::table('veranstaltung_anmeldung_ereignis')->where('anmeldung_id', $anmeldungId)->orderBy('id')->get()->all());
    }

    /** @param list<Anmeldestatus> $von */
    private function wechseln(int $anmeldungId, Anmeldestatus $nach, array $von, string $vorgang, ?string $bemerkung = null, Quelle $quelle = Quelle::Verwaltung): void
    {
        DB::transaction(function () use ($anmeldungId, $nach, $von, $vorgang, $bemerkung, $quelle): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, $quelle, $vorgang, kommentar: $bemerkung);
            $letztes = $this->letztesEreignis($anmeldungId);
            if ($letztes === null) {
                throw new \DomainException('Diese Anmeldung gibt es nicht.');
            }
            $jetzt = Anmeldestatus::from((string) $letztes->status);
            if (! in_array($jetzt, $von, true)) {
                throw new \DomainException("Die Anmeldung steht auf „{$jetzt->bezeichnung()}“; „{$nach->bezeichnung()}“ geht von dort nicht.");
            }
            $this->ereignis($anmeldungId, $nach, (int) $letztes->personen, $bemerkung);
        });
    }

    private function ereignis(int $anmeldungId, Anmeldestatus $status, int $personen, ?string $bemerkung): void
    {
        $bemerkung = trim((string) $bemerkung);
        DB::table('veranstaltung_anmeldung_ereignis')->insert([
            'anmeldung_id' => $anmeldungId,
            'status' => $status->value,
            'personen' => $personen,
            // Zeit der Anwendung, nicht der Datenbank (Tests reisen mit travelTo)
            'zeitpunkt' => now(),
            'bemerkung' => $bemerkung === '' ? null : $bemerkung,
        ]);
    }

    private function letztesEreignis(int $anmeldungId): ?\stdClass
    {
        return DB::table('veranstaltung_anmeldung_ereignis')->where('anmeldung_id', $anmeldungId)->orderByDesc('id')->first();
    }

    private function anmeldung(int $anmeldungId): \stdClass
    {
        return DB::table('veranstaltung_anmeldung')->where('id', $anmeldungId)->first()
            ?? throw new \DomainException('Diese Anmeldung gibt es nicht.');
    }

    /**
     * Die Veranstaltung bis zum Ende der Transaktion sperren (for update), damit zwei gleichzeitige
     * Anmeldungen nicht beide den letzten Platz bekommen und eine gleichzeitige Änderung der Grenze
     * wartet. Seit die Angaben in der Zeile selbst stehen, darf die Anwendung sie ändern und damit
     * auch sperren (E-37).
     */
    private function veranstaltungSperren(int $veranstaltungId): \stdClass
    {
        $veranstaltung = $this->veranstaltungen->lesen($veranstaltungId, sperren: true);
        if ($veranstaltung === null) {
            throw new \DomainException('Diese Veranstaltung gibt es nicht.');
        }
        if ($veranstaltung->abgesagt) {
            throw new \DomainException('Die Veranstaltung ist abgesagt.');
        }

        return $veranstaltung;
    }

    private function freiePlaetzeIntern(\stdClass $veranstaltung): ?int
    {
        if ($veranstaltung->teilnehmergrenze === null) {
            return null;
        }

        return max(0, (int) $veranstaltung->teilnehmergrenze - $this->belegt((int) $veranstaltung->id));
    }

    private static function personenPruefen(int $personen): void
    {
        if ($personen < 1 || $personen > 99) {
            throw new \DomainException('Eine Anmeldung umfasst 1 bis 99 Personen.');
        }
    }
}
