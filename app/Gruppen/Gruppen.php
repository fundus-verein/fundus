<?php

declare(strict_types=1);

namespace App\Gruppen;

use App\Mitglieder\GespeicherteFilter;
use App\Mitglieder\Mitgliederfilter;
use App\Models\Mitgliedschaft;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\AnkerMitZustand;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Gruppen und ihre Mitglieder (Fachkonzept 5.4.1, 6.4): „Helferpool“, „Klassenvertretungen“,
 * „Sponsoren“. Einziger Weg, auf dem Gruppen und Zugehörigkeiten geschrieben werden.
 *
 * Gruppe = Anker + Zustand (Bezeichnung, Zweck, Verantwortlich). Zugehörigkeit = Beziehung mit
 * von–bis und Rolle; jede Kombination Gruppe + Partner ist eine eigene Zeitreihe. So bleibt
 * beantwortbar, wer an einem Tag in der Gruppe war (5.4.1).
 */
final class Gruppen extends AnkerMitZustand
{
    protected function anker(): string
    {
        return 'gruppe';
    }

    protected function zustandsspalten(): array
    {
        return ['bezeichnung', 'zweck', 'verantwortlich_id', 'art', 'filter_id'];
    }

    protected function bezeichnung(): string
    {
        return 'Gruppe';
    }

    /**
     * @param  int|null  $filterId  gespeicherter Filter: regelbasierte Gruppe, Mitglieder werden zum Stichtag berechnet
     * @return int die ID der Gruppe
     */
    public function anlegen(string $bezeichnung, string $ab, ?string $zweck = null, ?int $verantwortlichId = null, ?int $filterId = null): int
    {
        $this->bezeichnungFrei($bezeichnung, $ab, null);
        if ($filterId !== null) {
            $this->filterGilt($filterId, $ab);
        }

        return $this->neu([], $ab, [
            'bezeichnung' => self::pflicht($bezeichnung),
            'zweck' => self::text($zweck),
            'verantwortlich_id' => $verantwortlichId,
            'art' => $filterId === null ? 'manuell' : 'regelbasiert',
            'filter_id' => $filterId,
        ]);
    }

    /**
     * @param  int|null  $filterId  nur bei regelbasierten Gruppen: neue Regel ab dem Datum (null = bisherige)
     */
    public function aendern(int $id, string $ab, string $bezeichnung, ?string $zweck, ?int $verantwortlichId, ?Folgezustaende $folge = null, ?int $filterId = null, ?string $kommentar = null): void
    {
        $this->bezeichnungFrei($bezeichnung, $ab, $id);
        $aenderungen = [
            'bezeichnung' => self::pflicht($bezeichnung),
            'zweck' => self::text($zweck),
            'verantwortlich_id' => $verantwortlichId,
        ];
        if ($filterId !== null) {
            if (! $this->regelbasiert($id)) {
                throw new \DomainException('Eine manuelle Gruppe bekommt keine Regel; dafür eine regelbasierte Gruppe anlegen.');
            }
            $this->filterGilt($filterId, $ab);
            $aenderungen['filter_id'] = $filterId;
        }
        $this->fortschreiben($id, $ab, $aenderungen, $folge, $kommentar);
    }

    /** Regelbasiert = Mitglieder aus einem gespeicherten Filter (die Art ändert sich nie, Trigger gruppe_art_fest). */
    public function regelbasiert(int $id): bool
    {
        return DB::table('gruppe_zustand')->where('gruppe_id', $id)->where('art', 'regelbasiert')->exists();
    }

    /**
     * Gruppe auflösen ab einem Datum. Alle Zugehörigkeiten enden am selben Tag; der Verlauf bleibt.
     */
    public function aufloesen(int $id, string $ab, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($id, $ab, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Gruppe auflösen', kommentar: $kommentar);
            foreach ($this->regelbasiert($id) ? [] : $this->mitgliederAm($id, $ab) as $mitglied) {
                $this->zugehoerigkeit($id, (int) $mitglied->partner_id)->beenden($ab);
            }
            $this->zeitreihe($id)->beenden($ab);
        });
    }

    /**
     * Partner ab einem Datum in die Gruppe aufnehmen (auch mehrere auf einmal). Wer am Tag schon
     * drin ist, wird übersprungen; eine neue Rolle setzt man mit rolleAendern.
     *
     * @param  list<int>  $partner
     * @return int wie viele neu aufgenommen wurden
     */
    public function aufnehmen(int $gruppeId, array $partner, string $ab, ?string $rolle = null, ?string $bis = null): int
    {
        if ($bis !== null && $bis <= $ab) {
            throw new \DomainException('„Bis“ muss nach „ab“ liegen.');
        }

        return DB::transaction(function () use ($gruppeId, $partner, $ab, $rolle, $bis): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Gruppe: Mitglieder aufnehmen');
            $this->gruppeGilt($gruppeId, $ab);
            if ($this->regelbasiert($gruppeId)) {
                throw new \DomainException('Diese Gruppe ist regelbasiert: Wer dazugehört, ergibt sich aus ihrem Filter.');
            }
            $neu = 0;
            foreach (array_unique($partner) as $partnerId) {
                $reihe = $this->zugehoerigkeit($gruppeId, $partnerId);
                if ($reihe->am($ab) !== null) {
                    continue;
                }
                // Beginnt schon eine spätere Zugehörigkeit, endet die neue davor (Folgezustände erhalten)
                $reihe->fortschreiben($ab, ['rolle' => self::text($rolle)], Folgezustaende::Erhalten);
                if ($bis !== null) {
                    $reihe->beenden($bis);
                }
                $neu++;
            }

            return $neu;
        });
    }

    /** Zugehörigkeit ab einem Datum beenden (erster Tag, an dem der Partner nicht mehr dazugehört). */
    public function austragen(int $gruppeId, int $partnerId, string $ab, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($gruppeId, $partnerId, $ab, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Gruppe: Mitglied austragen', kommentar: $kommentar);
            $reihe = $this->zugehoerigkeit($gruppeId, $partnerId);
            if ($reihe->am($ab) === null) {
                throw new \DomainException('Dieser Partner gehört an diesem Tag nicht zur Gruppe.');
            }
            $reihe->beenden($ab);
        });
    }

    /** Rolle in der Gruppe ab einem Datum ändern (z. B. „Sprecherin“). */
    public function rolleAendern(int $gruppeId, int $partnerId, string $ab, ?string $rolle, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($gruppeId, $partnerId, $ab, $rolle, $folge, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Gruppe: Rolle ändern', kommentar: $kommentar);
            $reihe = $this->zugehoerigkeit($gruppeId, $partnerId);
            if ($reihe->am($ab) === null) {
                throw new \DomainException('Dieser Partner gehört an diesem Tag nicht zur Gruppe.');
            }
            $reihe->fortschreiben($ab, ['rolle' => self::text($rolle)], $folge);
        });
    }

    /**
     * Wer am Stichtag zur Gruppe gehört. Bei regelbasierten Gruppen berechnet mit der Regel, die
     * an diesem Tag galt (ohne Rolle und von–bis).
     *
     * @return list<\stdClass> mit partner_id, rolle, ab, bis
     */
    public function mitgliederAm(int $gruppeId, string $stichtag): array
    {
        $gruppe = $this->am($gruppeId, $stichtag);
        if ($gruppe !== null && $gruppe->art === 'regelbasiert') {
            $definition = app(GespeicherteFilter::class)->definitionAm((int) $gruppe->filter_id, $stichtag) ?? [];

            return array_map(fn (int $p): \stdClass => (object) ['partner_id' => $p, 'rolle' => null, 'ab' => null, 'bis' => null],
                Mitgliederfilter::partnerAm($definition, $stichtag));
        }

        return array_values(DB::select(
            'select partner_id, rolle, lower(gueltig)::text as ab, upper(gueltig)::text as bis
               from gruppe_partner where gruppe_id = ? and gueltig @> ?::date order by partner_id',
            [$gruppeId, $stichtag],
        ));
    }

    /**
     * Gruppen eines Partners am Stichtag (z. B. für die Partneransicht).
     *
     * @return array<int, string> Gruppen-ID => Bezeichnung
     */
    public function gruppenVon(int $partnerId, string $stichtag): array
    {
        return collect(DB::select(
            'select g.gruppe_id, g.bezeichnung
               from gruppe_partner z
               join gruppe_zustand g on g.gruppe_id = z.gruppe_id and g.gueltig @> ?::date
              where z.partner_id = ? and z.gueltig @> ?::date
              order by g.bezeichnung',
            [$stichtag, $partnerId, $stichtag],
        ))->mapWithKeys(fn (\stdClass $z): array => [(int) $z->gruppe_id => (string) $z->bezeichnung])->all();
    }

    /**
     * Zugehörigkeiten eines Partners am Stichtag für die Partneransicht: manuelle mit Rolle und von–bis,
     * dazu die regelbasierten, deren Regel (in der Fassung des Stichtags) auf ihn zutrifft.
     *
     * @return list<\stdClass> mit gruppe_id, bezeichnung, art, rolle, ab, bis
     */
    public function zugehoerigkeitenVon(int $partnerId, string $stichtag): array
    {
        $manuell = DB::select(
            "select g.gruppe_id, g.bezeichnung, 'manuell' as art, z.rolle, lower(z.gueltig)::text as ab, upper(z.gueltig)::text as bis
               from gruppe_partner z
               join gruppe_zustand g on g.gruppe_id = z.gruppe_id and g.gueltig @> ?::date
              where z.partner_id = ? and z.gueltig @> ?::date",
            [$stichtag, $partnerId, $stichtag],
        );
        $filter = app(GespeicherteFilter::class);
        $berechnet = collect($this->gueltigAm($stichtag))->filter(fn (\stdClass $g): bool => $g->art === 'regelbasiert')
            ->filter(fn (\stdClass $g): bool => Mitgliederfilter::anwenden(Mitgliedschaft::zumStichtag($stichtag),
                $filter->definitionAm((int) $g->filter_id, $stichtag) ?? [], $stichtag)->where('mitgliedschaft.partner_id', $partnerId)->exists())
            ->map(fn (\stdClass $g): \stdClass => (object) ['gruppe_id' => (int) $g->id, 'bezeichnung' => $g->bezeichnung, 'art' => 'regelbasiert', 'rolle' => null, 'ab' => null, 'bis' => null]);

        return array_values(collect($manuell)->map(function (\stdClass $z): \stdClass {
            $z->gruppe_id = (int) $z->gruppe_id;

            return $z;
        })->concat($berechnet)->sortBy('bezeichnung')->all());
    }

    /**
     * Alle Gruppen, die am Stichtag bestehen, für Auswahllisten.
     *
     * @return array<int, string>
     */
    public function auswahl(string $stichtag, bool $nurManuelle = false): array
    {
        return collect($this->gueltigAm($stichtag))->filter(fn (\stdClass $g): bool => ! $nurManuelle || $g->art === 'manuell')->mapWithKeys(fn (\stdClass $g): array => [(int) $g->id => (string) $g->bezeichnung])->all();
    }

    /**
     * Schon eingetragene spätere Rollen nach dem Tag, für die Frage „erhalten oder ersetzen“ im Dialog.
     *
     * @return list<array{ab: string, text: string}>
     */
    public function spaetereRollen(int $gruppeId, int $partnerId, string $ab): array
    {
        return array_values(array_map(
            fn (\stdClass $z): array => ['ab' => (string) $z->ab, 'text' => $z->rolle ?? 'keine Rolle'],
            array_filter($this->zugehoerigkeit($gruppeId, $partnerId)->verlauf(), fn (\stdClass $z): bool => $z->ab > $ab),
        ));
    }

    private function zugehoerigkeit(int $gruppeId, int $partnerId): Zeitreihe
    {
        return new Zeitreihe('gruppe_partner', ['gruppe_id' => $gruppeId, 'partner_id' => $partnerId]);
    }

    private function filterGilt(int $filterId, string $ab): void
    {
        $filter = app(GespeicherteFilter::class);
        if ($filter->am($filterId, $ab) === null) {
            throw new \DomainException('Der gespeicherte Filter gilt am '.Anzeige::datum($ab).' nicht.');
        }
        // Auch als Trigger gruppe_regel_vereinsweit; hier mit verständlicher Meldung
        if ($filter->besitzer($filterId) !== null) {
            throw new \DomainException('Eine Gruppe rechnet nur mit einem vereinsweiten Filter, nicht mit einem persönlichen.');
        }
    }

    private function gruppeGilt(int $gruppeId, string $ab): void
    {
        if ($this->am($gruppeId, $ab) === null) {
            throw new \DomainException('Die Gruppe besteht am '.Anzeige::datum($ab).' nicht.');
        }
    }

    /** Freundliche Meldung vor dem eindeutigen Schlüssel der Datenbank (gruppe_bezeichnung_eindeutig). */
    private function bezeichnungFrei(string $bezeichnung, string $ab, ?int $eigene): void
    {
        $andere = $this->idZurBezeichnung(trim($bezeichnung), $ab);
        if ($andere !== null && $andere !== $eigene) {
            throw new \DomainException('Eine Gruppe „'.trim($bezeichnung).'“ gibt es schon.');
        }
    }

    private static function pflicht(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            throw new \DomainException('Die Gruppe braucht eine Bezeichnung.');
        }

        return $text;
    }

    private static function text(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
