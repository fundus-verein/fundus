<?php

declare(strict_types=1);

namespace App\Haushalt;

use App\Berichte\Steuerauswertung;
use App\Kassenbuch\Betrag;
use App\Projekte\Projekte;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Haushaltsplan (Fachkonzept 10.12): Entwurf durch die Kasse, Beschluss durch Vorstand oder Mitgliederversammlung, danach
 * fest; ein Nachtrag ist eine neue Version. Das Ist kommt immer aus den Buchungszeilen.
 */
final class Haushaltsplaene
{
    public function __construct(private readonly Vereinsparameter $parameter, private readonly Projekte $projekte) {}

    public function eingeschaltet(): bool
    {
        return (bool) $this->parameter->wert('haushalt.aktiv', now()->toDateString());
    }

    /**
     * Neuer Entwurf aus der geltenden Version (Nachtrag) oder, beim ersten Plan, aus dem Ist des Vorjahres.
     */
    public function entwurf(int $geschaeftsjahrId): int
    {
        $this->darf(Recht::KassenbuchBuchen);

        return DB::transaction(function () use ($geschaeftsjahrId): int {
            $jahr = DB::table('geschaeftsjahr')->where('id', $geschaeftsjahrId)->first() ?? throw new \DomainException('Dieses Geschäftsjahr gibt es nicht.');
            DB::select("select pg_advisory_xact_lock(hashtext('haushaltsplan'))");
            if (DB::table('haushaltsplan')->where('geschaeftsjahr_id', $geschaeftsjahrId)->where('status', 'entwurf')->exists()) {
                throw new \DomainException('Für dieses Geschäftsjahr gibt es schon einen Entwurf.');
            }
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Haushaltsplan: Entwurf '.$jahr->bezeichnung);
            $geltend = $this->geltend($geschaeftsjahrId);
            $id = (int) DB::table('haushaltsplan')->insertGetId([
                'geschaeftsjahr_id' => $geschaeftsjahrId, 'angelegt_von' => Auth::id(),
                'version' => 1 + (int) DB::table('haushaltsplan')->where('geschaeftsjahr_id', $geschaeftsjahrId)->max('version'),
            ]);
            if ($geltend !== null) {
                DB::insert('insert into haushaltsplan_ansatz (haushaltsplan_id, buchungskategorie_id, projekt_id, einnahmen, ausgaben, foerdervolumen, bemerkung)
                            select ?, buchungskategorie_id, projekt_id, einnahmen, ausgaben, foerdervolumen, bemerkung from haushaltsplan_ansatz where haushaltsplan_id = ?', [$id, $geltend]);
            } else {
                $vorjahr = $this->vorjahr($geschaeftsjahrId);
                foreach ($vorjahr === null ? [] : $this->ist($vorjahr) as $z) {
                    if ($z['projekt'] === null && ($z['einnahmen'] > 0 || $z['ausgaben'] > 0)) {
                        DB::table('haushaltsplan_ansatz')->insert(['haushaltsplan_id' => $id, 'buchungskategorie_id' => $z['kategorie'], 'einnahmen' => Betrag::euro(max(0, $z['einnahmen'])), 'ausgaben' => Betrag::euro(max(0, $z['ausgaben']))]);
                    }
                }
            }

            return $id;
        });
    }

    /** Ansatz anlegen oder ändern (nur im Entwurf; das prüft auch die Datenbank) */
    public function ansatz(int $planId, ?int $id, ?int $kategorie, ?int $projekt, string $einnahmen, string $ausgaben, bool $foerdervolumen, ?string $bemerkung): void
    {
        $this->darf(Recht::KassenbuchBuchen);
        if ($kategorie === null && $projekt === null) {
            throw new \DomainException('Bitte eine Kategorie, ein Projekt oder beides wählen.');
        }
        DB::transaction(function () use ($planId, $id, $kategorie, $projekt, $einnahmen, $ausgaben, $foerdervolumen, $bemerkung): void {
            $this->entwurfSperren($planId);
            $doppelt = DB::table('haushaltsplan_ansatz')->where('haushaltsplan_id', $planId)->where('buchungskategorie_id', $kategorie)->where('projekt_id', $projekt)->when($id !== null, fn ($q) => $q->where('id', '<>', $id))->exists();
            if ($doppelt) {
                throw new \DomainException('Für diese Kategorie und dieses Projekt gibt es schon einen Ansatz.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Haushaltsplan: Ansatz', bezug: 'haushaltsplan:'.$planId);
            if ($foerdervolumen) {
                DB::table('haushaltsplan_ansatz')->where('haushaltsplan_id', $planId)->where('foerdervolumen', true)->update(['foerdervolumen' => false]);
            }
            $werte = ['buchungskategorie_id' => $kategorie, 'projekt_id' => $projekt, 'einnahmen' => Betrag::euro(Betrag::cent($einnahmen)), 'ausgaben' => Betrag::euro(Betrag::cent($ausgaben)), 'foerdervolumen' => $foerdervolumen, 'bemerkung' => blank($bemerkung) ? null : trim((string) $bemerkung)];
            $id === null ? DB::table('haushaltsplan_ansatz')->insert(['haushaltsplan_id' => $planId] + $werte) : DB::table('haushaltsplan_ansatz')->where('id', $id)->where('haushaltsplan_id', $planId)->update($werte);
        });
    }

    public function ansatzLoeschen(int $id): void
    {
        $this->darf(Recht::KassenbuchBuchen);
        DB::transaction(function () use ($id): void {
            $this->entwurfSperren((int) DB::table('haushaltsplan_ansatz')->where('id', $id)->value('haushaltsplan_id'));
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Haushaltsplan: Ansatz löschen', kommentar: 'Entwurf');
            DB::table('haushaltsplan_ansatz')->where('id', $id)->delete();
        });
    }

    /** Beschlossen: Der Entwurf gilt, die bisherige Version ist ersetzt (I25). */
    public function beschliessen(int $planId, int $beschlussId): void
    {
        $this->darf(Recht::GremienPflegen);
        DB::transaction(function () use ($planId, $beschlussId): void {
            $plan = $this->entwurfSperren($planId);
            if (! DB::table('haushaltsplan_ansatz')->where('haushaltsplan_id', $planId)->exists()) {
                throw new \DomainException('Der Entwurf hat noch keine Ansätze.');
            }
            if (! DB::table('beschluss')->where('id', $beschlussId)->exists()) {
                throw new \DomainException('Diesen Beschluss gibt es nicht.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Haushaltsplan beschlossen', bezug: 'beschluss:'.$beschlussId);
            DB::table('haushaltsplan')->where('geschaeftsjahr_id', $plan->geschaeftsjahr_id)->where('status', 'beschlossen')->update(['status' => 'ersetzt']);
            DB::table('haushaltsplan')->where('id', $planId)->update(['status' => 'beschlossen', 'beschluss_id' => $beschlussId, 'beschlossen_am' => now(), 'beschlossen_von' => Auth::id()]);
        });
    }

    public function verwerfen(int $planId, string $grund): void
    {
        $this->darf(Recht::KassenbuchBuchen);
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        DB::transaction(function () use ($planId, $grund): void {
            $this->entwurfSperren($planId);
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Haushaltsplan: Entwurf verwerfen', kommentar: trim($grund));
            DB::table('haushaltsplan')->where('id', $planId)->update(['status' => 'verworfen']);
        });
    }

    /** @return list<\stdClass> Versionen, neueste zuerst, mit Beschlussnummer */
    public function versionen(int $geschaeftsjahrId): array
    {
        return array_values(DB::table('haushaltsplan as h')->leftJoin('beschluss as b', 'b.id', '=', 'h.beschluss_id')->where('h.geschaeftsjahr_id', $geschaeftsjahrId)
            ->orderByDesc('h.version')->get(['h.id', 'h.version', 'h.status', 'h.beschluss_id', 'b.nummer', 'b.gefasst_am', 'h.beschlossen_am', 'h.beschlossen_von'])->all());
    }

    /** Geltende Version des Geschäftsjahres */
    public function geltend(int $geschaeftsjahrId): ?int
    {
        $id = DB::table('haushaltsplan')->where('geschaeftsjahr_id', $geschaeftsjahrId)->where('status', 'beschlossen')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** Fördervolumen aus dem geltenden Plan am Stichtag (13.8), oder null */
    public function foerdervolumen(string $stichtag): ?string
    {
        if (! $this->eingeschaltet()) {
            return null;
        }
        $wert = DB::scalar("select a.ausgaben::text from haushaltsplan_ansatz a join haushaltsplan h on h.id = a.haushaltsplan_id and h.status = 'beschlossen'
                              join geschaeftsjahr g on g.id = h.geschaeftsjahr_id and g.zeitraum @> ?::date where a.foerdervolumen", [$stichtag]);

        return $wert === null ? null : (string) $wert;
    }

    /**
     * Plan-Ist-Vergleich: Jede Buchungszeile zählt bei genau einem Ansatz, dem genauesten (Kategorie und Projekt, dann
     * Projekt, dann Kategorie); der Rest steht unter „ohne Ansatz“. So geht die Summe immer auf. Beträge in Cent.
     *
     * @return list<array{id: ?int, kategorie: ?int, projekt: ?int, bezeichnung: string, plan_einnahmen: int, plan_ausgaben: int, ist_einnahmen: int, ist_ausgaben: int, vorjahr_einnahmen: int, vorjahr_ausgaben: int, foerdervolumen: bool, bemerkung: ?string, ueberschritten: bool}>
     */
    public function vergleich(int $geschaeftsjahrId, ?int $planId): array
    {
        $jahr = DB::selectOne('select lower(zeitraum)::text as ab from geschaeftsjahr where id = ?', [$geschaeftsjahrId]) ?? throw new \DomainException('Dieses Geschäftsjahr gibt es nicht.');
        $kategorien = $this->kategorien((string) $jahr->ab);
        $projekte = $this->projekte->auswahl((string) $jahr->ab);
        $zeilen = [];
        foreach ($planId === null ? [] : DB::table('haushaltsplan_ansatz')->where('haushaltsplan_id', $planId)->get() as $a) {
            $name = array_filter([$a->buchungskategorie_id === null ? null : ($kategorien[(int) $a->buchungskategorie_id] ?? 'Kategorie '.$a->buchungskategorie_id), $a->projekt_id === null ? null : preg_replace('/ \(außerhalb der Laufzeit\)$/', '', $projekte[(int) $a->projekt_id] ?? 'Projekt '.$a->projekt_id)]);
            $zeilen[$a->buchungskategorie_id.'|'.$a->projekt_id] = ['id' => (int) $a->id, 'kategorie' => $a->buchungskategorie_id === null ? null : (int) $a->buchungskategorie_id, 'projekt' => $a->projekt_id === null ? null : (int) $a->projekt_id,
                'bezeichnung' => implode(' · ', $name), 'plan_einnahmen' => Betrag::cent((string) $a->einnahmen), 'plan_ausgaben' => Betrag::cent((string) $a->ausgaben), 'foerdervolumen' => (bool) $a->foerdervolumen, 'bemerkung' => $a->bemerkung] + self::LEER;
        }
        $summen = [];
        foreach (array_filter(['ist' => $geschaeftsjahrId, 'vorjahr' => $this->vorjahr($geschaeftsjahrId)]) as $spalte => $jahrId) {
            foreach ($this->ist($jahrId) as $z) {
                $treffer = null;
                foreach ([$z['kategorie'].'|'.$z['projekt'], '|'.$z['projekt'], $z['kategorie'].'|'] as $schluessel) {
                    if ($schluessel !== '|' && isset($zeilen[$schluessel])) {
                        $treffer = $schluessel;
                        break;
                    }
                }
                if ($treffer === null) {
                    $treffer = 'ohne|'.$z['kategorie'];
                    $zeilen[$treffer] ??= ['kategorie' => $z['kategorie'], 'bezeichnung' => ($kategorien[$z['kategorie']] ?? 'Kategorie '.$z['kategorie']).($planId === null ? '' : ' (ohne Ansatz)')] + self::LEER;
                }
                foreach (['einnahmen', 'ausgaben'] as $seite) {
                    $summen[$treffer][$spalte][$seite] = ($summen[$treffer][$spalte][$seite] ?? 0) + $z[$seite];
                }
            }
        }
        $schwelle = (int) $this->parameter->wert('haushalt.warnschwelle_prozent', (string) $jahr->ab);
        $ergebnis = [];
        foreach ($zeilen as $schluessel => $z) {
            $ist = $summen[$schluessel]['ist']['ausgaben'] ?? 0;
            $ergebnis[] = ['ist_einnahmen' => $summen[$schluessel]['ist']['einnahmen'] ?? 0, 'ist_ausgaben' => $ist, 'vorjahr_einnahmen' => $summen[$schluessel]['vorjahr']['einnahmen'] ?? 0,
                'vorjahr_ausgaben' => $summen[$schluessel]['vorjahr']['ausgaben'] ?? 0, 'ueberschritten' => $planId !== null && $ist > 0 && $ist * 100 > $z['plan_ausgaben'] * $schwelle] + $z;
        }
        $zeilen = $ergebnis;
        usort($zeilen, fn (array $a, array $b): int => [$a['id'] === null, mb_strtolower($a['bezeichnung'])] <=> [$b['id'] === null, mb_strtolower($b['bezeichnung'])]);

        return $zeilen;
    }

    /** @return array<int, string> */
    public function kategorien(string $stichtag): array
    {
        return array_column(array_map(fn (\stdClass $k): array => [(int) $k->id, (string) $k->bezeichnung], DB::select(
            'select k.id, (select z.bezeichnung from buchungskategorie_zustand z where z.buchungskategorie_id = k.id order by (z.gueltig @> ?::date) desc, lower(z.gueltig) desc limit 1) as bezeichnung
               from buchungskategorie k order by 2', [$stichtag])), 1, 0);
    }

    private const array LEER = ['id' => null, 'kategorie' => null, 'projekt' => null, 'bezeichnung' => '', 'plan_einnahmen' => 0, 'plan_ausgaben' => 0, 'foerdervolumen' => false, 'bemerkung' => null];

    /** @return list<array{kategorie: int, projekt: ?int, einnahmen: int, ausgaben: int}> Cent, beide positiv; ohne durchlaufende Posten */
    private function ist(int $geschaeftsjahrId): array
    {
        $sphaeren = '{'.implode(',', Steuerauswertung::SPHAEREN).'}';

        return array_map(fn (\stdClass $z): array => ['kategorie' => (int) $z->kategorie, 'projekt' => $z->projekt === null ? null : (int) $z->projekt, 'einnahmen' => Betrag::cent((string) $z->einnahmen), 'ausgaben' => -Betrag::cent((string) $z->ausgaben)],
            array_values(DB::select('select z.buchungskategorie_id as kategorie, z.projekt_id as projekt,
                    coalesce(sum(z.betrag::numeric) filter (where '.Steuerauswertung::EINNAHME_SQL.'), 0)::text as einnahmen,
                    coalesce(sum(z.betrag::numeric) filter (where not '.Steuerauswertung::EINNAHME_SQL.'), 0)::text as ausgaben
               from buchung_zeile z join buchung b on b.id = z.buchung_id
              where b.geschaeftsjahr_id = ? and z.sphaere = any (?::text[]) group by 1, 2', [$geschaeftsjahrId, $sphaeren])));
    }

    private function vorjahr(int $geschaeftsjahrId): ?int
    {
        $id = DB::scalar('select v.id from geschaeftsjahr g join geschaeftsjahr v on upper(v.zeitraum) = lower(g.zeitraum) where g.id = ?', [$geschaeftsjahrId]);

        return $id === null ? null : (int) $id;
    }

    private function entwurfSperren(int $id): \stdClass
    {
        $plan = DB::table('haushaltsplan')->where('id', $id)->lockForUpdate()->first();
        if (! $plan instanceof \stdClass || $plan->status !== 'entwurf') {
            throw new \DomainException('Ändern geht nur im Entwurf. Ein Nachtrag ist eine neue Version.');
        }

        return $plan;
    }

    private function darf(Recht $recht): void
    {
        if (! Gate::allows($recht->value)) {
            throw new \DomainException('Dafür fehlt das Recht.');
        }
    }
}
