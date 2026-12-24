<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Kontoabgleich und Kassenbericht (Fachkonzept 10.7, I51): Saldo laut Bank bzw. Zählung gegen den
 * Bestand in Fundus. Den Bestand und die Differenz rechnet die Datenbank selbst aus (Trigger
 * kontoabgleich_pruefen); sie prüft auch, dass eine Zählung den angegebenen Saldo ergibt und dass
 * eine Differenz erklärt ist. Ein Abgleich ändert sich nie; ein falscher wird durch einen neuen
 * ersetzt. Eine Differenz wird nie hier ausgeglichen, sondern als eigene Buchung erfasst.
 */
final class Kontoabgleiche
{
    /** Stückelung in Cent, wie die Datenbank sie annimmt: Scheine, dann Münzen */
    public const array STUECKELUNG = [50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50, 20, 10, 5, 2, 1];

    public function __construct(
        private readonly Belege $belege,
        private readonly Geschaeftsjahre $geschaeftsjahre,
        private readonly Vereinsparameter $parameter,
    ) {}

    /**
     * @param  string  $saldoIst  laut Bank bzw. Zählung, z. B. "412.30"
     * @param  array<int, int>|null  $zaehlung  Stückelung in Cent => Anzahl; leere Positionen fallen weg
     * @return int die ID des Abgleichs
     */
    public function erfassen(int $geldkontoId, string $stichtag, string $saldoIst, ?array $zaehlung = null, ?string $kommentar = null, ?int $belegId = null): int
    {
        $benutzer = Auth::id() ?? throw new \LogicException('Einen Abgleich führt eine angemeldete Person durch.');
        $zaehlung = $zaehlung === null ? null : array_filter($zaehlung, fn (int $anzahl): bool => $anzahl !== 0);
        $kommentar = $kommentar === null || trim($kommentar) === '' ? null : trim($kommentar);

        return DB::transaction(function () use ($geldkontoId, $stichtag, $saldoIst, $zaehlung, $kommentar, $belegId, $benutzer): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Kontoabgleich', kommentar: $kommentar);

            return (int) DB::table('kontoabgleich')->insertGetId([
                'geldkonto_id' => $geldkontoId,
                'stichtag' => $stichtag,
                'saldo_ist' => Betrag::pruefen($saldoIst),
                // Platzhalter: der Trigger setzt den Bestand laut Fundus selbst
                'saldo_system' => 0,
                'zaehlung' => $zaehlung === null ? null : json_encode((object) $zaehlung, JSON_THROW_ON_ERROR),
                'kommentar' => $kommentar,
                'beleg_id' => $belegId,
                'durchgefuehrt_von' => $benutzer,
            ]);
        });
    }

    /**
     * Das unterschriebene Kassenzählprotokoll als Beleg nachreichen (Fachkonzept 10.6, 10.7):
     * legt die Datei als Beleg der Art „Kassenzählprotokoll“ an (Belegdatum = Stichtag, Betrag =
     * gezählter Bestand) und trägt ihn am Kassenbericht ein. Einmalig; die Datenbank weist jeden
     * zweiten Versuch ab.
     *
     * @return int die ID des Belegs
     */
    public function zaehlprotokollNachreichen(int $abgleichId, string $pfad, string $dateiname, ?string $ablageort = null): int
    {
        return DB::transaction(function () use ($abgleichId, $pfad, $dateiname, $ablageort): int {
            $a = DB::selectOne('select stichtag::text as stichtag, saldo_ist::text as saldo_ist, zaehlung is not null as gezaehlt, beleg_id from kontoabgleich where id = ? for update', [$abgleichId])
                ?? throw new \DomainException('Den Kassenbericht gibt es nicht.');
            if (! $a->gezaehlt) {
                throw new \DomainException('Ein Zählprotokoll gibt es nur zu einem Kassenbericht mit Zählung.');
            }
            if ($a->beleg_id !== null) {
                throw new \DomainException('Zu diesem Kassenbericht ist das Zählprotokoll schon nachgereicht.');
            }
            $jahr = $this->geschaeftsjahre->zumDatum($a->stichtag)
                ?? throw new \DomainException('Für den '.Anzeige::datum($a->stichtag).' gibt es kein Geschäftsjahr.');
            $beleg = $this->belege->mitDateiAnlegen((int) $jahr->id, 'kassenzaehlprotokoll', $a->stichtag, $pfad, $dateiname,
                betrag: Betrag::cent($a->saldo_ist) === 0 ? null : $a->saldo_ist, ablageort: $ablageort);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Zählprotokoll nachreichen');
            DB::table('kontoabgleich')->where('id', $abgleichId)->update(['beleg_id' => $beleg]);

            return $beleg;
        });
    }

    /**
     * Summe einer Zählung in Euro mit zwei Nachkommastellen, z. B. "412.30"
     *
     * @param  array<int|string, int|string|null>  $zaehlung  Stückelung in Cent => Anzahl
     */
    public static function summe(array $zaehlung): string
    {
        $cent = 0;
        foreach ($zaehlung as $stueck => $anzahl) {
            $cent += (int) $stueck * (int) $anzahl;
        }

        return Betrag::euro($cent);
    }

    /**
     * I51: Tage mit Barbewegung, an denen der Kassenbericht mit Zählung fehlt.
     *
     * @return list<\stdClass> Zeilen mit geldkonto_id, geldkonto (Bezeichnung) und tag
     */
    public function fehlendeKassenberichte(): array
    {
        return array_values(DB::select(<<<'SQL'
            select distinct u.geldkonto_id,
                   (select z.bezeichnung from geldkonto_zustand z where z.geldkonto_id = u.geldkonto_id
                     order by z.gueltig @> u.buchungstag desc, lower(z.gueltig) limit 1) as geldkonto,
                   u.buchungstag::text as tag
              from kontoumsatz u
              join geldkonto g on g.id = u.geldkonto_id and g.kontoart = 'Barkasse'
             where not exists (select 1 from kontoabgleich a
                                where a.geldkonto_id = u.geldkonto_id and a.stichtag = u.buchungstag and a.zaehlung is not null)
             order by tag, geldkonto
        SQL));
    }

    /**
     * Barkassen, deren letzte Zählung zu lange her ist (Fachkonzept 10.7: ohne Barbewegung
     * mindestens monatlich). Den Abstand legt der Vereinsparameter
     * kassenbuch.kassenzaehlung_abstand_monate fest. Ohne Zählung zählt der Beginn des Kontos;
     * Barkassen, die heute nicht gelten (noch nicht begonnen oder beendet), fallen weg.
     *
     * @return list<\stdClass> Zeilen mit geldkonto_id, geldkonto, letzte (Datum der letzten Zählung oder null) und faellig (Datum)
     */
    public function faelligeZaehlungen(?string $heute = null): array
    {
        $heute ??= CarbonImmutable::today()->toDateString();
        $monate = (int) $this->parameter->wert('kassenbuch.kassenzaehlung_abstand_monate', $heute);
        $kassen = DB::select(<<<'SQL'
            select g.id as geldkonto_id, z.bezeichnung as geldkonto,
                   (select max(a.stichtag) from kontoabgleich a
                     where a.geldkonto_id = g.id and a.zaehlung is not null and a.stichtag <= ?::date)::text as letzte,
                   (select min(lower(b.gueltig)) from geldkonto_zustand b where b.geldkonto_id = g.id)::text as beginn
              from geldkonto g
              join geldkonto_zustand z on z.geldkonto_id = g.id and z.gueltig @> ?::date
             where g.kontoart = 'Barkasse'
             order by z.bezeichnung
        SQL, [$heute, $heute]);

        $faellig = [];
        foreach ($kassen as $k) {
            $k->faellig = CarbonImmutable::parse($k->letzte ?? $k->beginn)->addMonthsNoOverflow($monate)->toDateString();
            if ($k->faellig < $heute) {
                unset($k->beginn);
                $faellig[] = $k;
            }
        }

        return $faellig;
    }
}
