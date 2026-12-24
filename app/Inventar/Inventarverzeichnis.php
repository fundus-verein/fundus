<?php

declare(strict_types=1);

namespace App\Inventar;

use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Kassenbuch\Betrag;
use App\Models\Inventargegenstand;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\AnkerMitZustand;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Das Inventarverzeichnis (Fachkonzept 10.15): Gegenstände im Eigentum des Vereins aufnehmen,
 * umstellen, überlassen oder verleihen, zurücknehmen und abgeben. Einziger Weg, auf dem
 * Inventar geschrieben wird, damit Zeitreihe, Protokoll-Kontext und Regeln zusammenpassen.
 *
 * Jeder Schritt gilt „ab einem Datum“; was vorher galt, bleibt im Verlauf. Die harten Regeln
 * (Partner bei Überlassung, Begründung beim Abgang, nach dem Abgang nichts mehr) prüft zusätzlich
 * die Datenbank (Migration 2026_11_23_100000_create_inventar).
 */
final class Inventarverzeichnis extends AnkerMitZustand
{
    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Dokumente $dokumente,
    ) {}

    protected function anker(): string
    {
        return 'inventargegenstand';
    }

    protected function zustandsspalten(): array
    {
        return ['standort', 'verbleib', 'partner_id', 'leihvertrag_id', 'rueckgabe_bis', 'begruendung', 'beschluss'];
    }

    protected function bezeichnung(): string
    {
        return 'Inventargegenstand';
    }

    /**
     * Funktionsschalter (5.12, E14): Ausgeschaltet bleibt alles Erfasste erhalten, Fundus zeigt
     * das Inventar aber nirgends an.
     */
    public function eingeschaltet(?string $stichtag = null): bool
    {
        return (bool) $this->parameter->wert('inventar.aktiv', $stichtag ?? now()->toDateString());
    }

    /**
     * Das Inventarverzeichnis zum Stichtag als Nachweis für Kassenprüfung, Versicherung und
     * Vermögensübersicht (Fachkonzept 10.15, Auswertung „Inventarverzeichnis“):
     *
     *   - Bestand: alles, was am Stichtag dem Verein gehört, mit Standort, Verbleib und bei wem.
     *   - Abgänge: was im Kalenderjahr des Stichtags bis zu ihm ausgesondert, verkauft oder
     *     verschenkt wurde, mit Begründung und Beschluss.
     *
     * Die Summe ist der Anschaffungswert. Abschreibungen gibt es nicht (Kapitel 20: keine Bilanz).
     *
     * @return array{bestand: list<Inventargegenstand>, abgaenge: list<Inventargegenstand>, summe_bestand: string, summe_abgaenge: string}
     */
    public function verzeichnis(string $stichtag): array
    {
        $abgaenge = array_map(fn (Verbleib $v): string => $v->value, Verbleib::abgaenge());
        $zeilen = Inventargegenstand::zumStichtag($stichtag)
            ->where(fn (Builder $query) => $query->whereNotIn('verbleib', $abgaenge)
                ->orWhereRaw("seit::date >= date_trunc('year', ?::date)::date", [$stichtag]))
            ->orderBy('inventarnummer')->get();
        $teile = ['bestand' => [], 'abgaenge' => []];
        $cent = ['bestand' => 0, 'abgaenge' => 0];
        foreach ($zeilen as $gegenstand) {
            $teil = in_array($gegenstand->verbleib, $abgaenge, true) ? 'abgaenge' : 'bestand';
            $teile[$teil][] = $gegenstand;
            $cent[$teil] += Betrag::cent($gegenstand->anschaffungswert);
        }

        return [
            'bestand' => $teile['bestand'],
            'abgaenge' => $teile['abgaenge'],
            'summe_bestand' => Betrag::euro($cent['bestand']),
            'summe_abgaenge' => Betrag::euro($cent['abgaenge']),
        ];
    }

    /**
     * Alle Gegenstände, die am Stichtag im Verzeichnis stehen, nach Inventarnummer.
     * (Die Vorlage sortiert nach Bezeichnung; die steht hier im Anker.)
     */
    public function gueltigAm(string $stichtag): array
    {
        return array_values(DB::select(
            'select z.*, a.*, lower(z.gueltig)::text as ab, upper(z.gueltig)::text as bis
               from inventargegenstand a
               join inventargegenstand_zustand z on z.inventargegenstand_id = a.id
              where z.gueltig @> ?::date
              order by a.inventarnummer',
            [$stichtag],
        ));
    }

    /**
     * Neuen Gegenstand aufnehmen; er ist ab $ab „in Nutzung“ beim Verein.
     *
     * @param  string  $anschaffungswert  Betrag mit Punkt und zwei Nachkommastellen, z. B. "529.00"
     * @param  int|null  $buchungId  „angeschafft durch“, wenn die Anschaffung im Kassenbuch steht
     * @return int die ID des Gegenstands
     */
    public function aufnehmen(
        string $bezeichnung,
        string $anschaffungsdatum,
        string $anschaffungswert,
        ?int $buchungId,
        string $ab,
        ?string $standort = null,
        ?string $kommentar = null,
    ): int {
        return $this->neu(
            self::ankerwerte($bezeichnung, $anschaffungsdatum, $anschaffungswert, $buchungId),
            $ab,
            self::zustand(Verbleib::InNutzung, $standort),
            $kommentar,
        );
    }

    /** Neuer Standort ab einem Datum (Raum, Lager …); alles andere bleibt, wie es am Stichtag war. */
    public function standortAendern(int $id, string $ab, ?string $standort, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        $this->nichtAbgegangen($id, $ab);
        $this->fortschreiben($id, $ab, ['standort' => self::text($standort)], $folge, $kommentar);
    }

    /**
     * Einem Partner überlassen (z. B. per Leihvertrag an die Schule) oder kurz verleihen
     * („verliehen an … bis …“). Ein Leihvertrag muss schon als Dokument am Gegenstand hängen
     * oder wird hier mit ihm verknüpft.
     */
    public function ueberlassen(
        int $id,
        string $ab,
        Verbleib $verbleib,
        int $partnerId,
        ?string $standort = null,
        ?int $leihvertragId = null,
        ?string $rueckgabeBis = null,
        ?Folgezustaende $folge = null,
        ?string $kommentar = null,
    ): void {
        if (! $verbleib->beimPartner()) {
            throw new \InvalidArgumentException('Überlassen oder verliehen erwartet.');
        }

        DB::transaction(function () use ($id, $ab, $verbleib, $partnerId, $standort, $leihvertragId, $rueckgabeBis, $folge, $kommentar): void {
            $this->nichtAbgegangen($id, $ab);
            if ($leihvertragId !== null && ! $this->leihvertragAmGegenstand($leihvertragId, $id)) {
                $this->dokumente->inventarBezug($leihvertragId, $id);
            }
            $this->fortschreiben($id, $ab, [
                ...self::zustand($verbleib, $standort),
                'partner_id' => $partnerId,
                'leihvertrag_id' => $leihvertragId,
                'rueckgabe_bis' => $rueckgabeBis,
            ], $folge, $kommentar);
        });
    }

    /** Zurück beim Verein („in Nutzung“), z. B. nach Ablauf des Leihvertrags. */
    public function zuruecknehmen(int $id, string $ab, ?string $standort = null, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        $this->nichtAbgegangen($id, $ab);
        $this->fortschreiben($id, $ab, self::zustand(Verbleib::InNutzung, $standort), $folge, $kommentar);
    }

    /**
     * Abgang (ausgesondert, verkauft, verschenkt) mit Begründung, ab der Wertgrenze des Vereins
     * zusätzlich mit Beschluss (10.15). Danach gibt es für den Gegenstand keinen weiteren Zustand.
     * Den Erlös eines Verkaufs bucht die Kasse als Einnahme mit Sphäre im Kassenbuch.
     *
     * @param  int|null  $empfaengerId  bei Verkauf oder Schenkung: an wen (optional)
     */
    public function abgang(
        int $id,
        string $ab,
        Verbleib $art,
        string $begruendung,
        ?string $beschluss = null,
        ?int $empfaengerId = null,
        ?Folgezustaende $folge = null,
    ): void {
        if (! $art->istAbgang()) {
            throw new \InvalidArgumentException('Ausgesondert, verkauft oder verschenkt erwartet.');
        }
        $begruendung = self::text($begruendung);
        if ($begruendung === null) {
            throw new \DomainException('Ein Abgang braucht eine Begründung.');
        }
        $beschluss = self::text($beschluss);
        $gegenstand = DB::table('inventargegenstand')->where('id', $id)->first();
        if ($gegenstand === null) {
            throw new \DomainException('Diesen Inventargegenstand gibt es nicht.');
        }
        $grenze = (string) $this->parameter->wert('inventar.abgang_beschluss_ab', $ab);
        if ($beschluss === null && Betrag::cent((string) $gegenstand->anschaffungswert) >= Betrag::cent($grenze)) {
            throw new \DomainException('Der Anschaffungswert liegt bei '.Anzeige::euro($grenze).' oder darüber; der Abgang braucht deshalb einen Beschluss.');
        }
        if ($art === Verbleib::Ausgesondert) {
            $empfaengerId = null;
        }

        DB::transaction(function () use ($id, $ab, $art, $begruendung, $beschluss, $empfaengerId, $folge): void {
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Inventar: Abgang ('.$art->value.')', kommentar: $begruendung);
            $this->nichtAbgegangen($id, $ab);
            $this->zeitreihe($id)->fortschreiben($ab, [
                ...self::zustand($art, null),
                'partner_id' => $empfaengerId,
                'begruendung' => $begruendung,
                'beschluss' => $beschluss,
            ], $folge);
        });
    }

    /**
     * Angaben der Aufnahme berichtigen (Tippfehler, falscher Wert, Buchung nachgetragen). Das ist
     * eine Korrektur, keine Änderung ab einem Datum, und braucht deshalb eine Begründung (G10).
     */
    public function berichtigen(
        int $id,
        string $bezeichnung,
        string $anschaffungsdatum,
        string $anschaffungswert,
        ?int $buchungId,
        string $begruendung,
    ): void {
        if (self::text($begruendung) === null) {
            throw new \DomainException('Eine Berichtigung braucht eine Begründung.');
        }
        $werte = self::ankerwerte($bezeichnung, $anschaffungsdatum, $anschaffungswert, $buchungId);

        DB::transaction(function () use ($id, $werte, $begruendung): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Inventargegenstand berichtigen', kommentar: trim($begruendung));
            if (DB::table('inventargegenstand')->where('id', $id)->update($werte) === 0) {
                throw new \DomainException('Diesen Inventargegenstand gibt es nicht.');
            }
        });
    }

    /**
     * Leihvertrag als Dokument ablegen (Dokumentklasse „Leihvertrag“) und mit allen genannten
     * Gegenständen verknüpfen (10.15: „ein Dokument am Gegenstand bzw. an mehreren Gegenständen“).
     *
     * @param  list<int>  $gegenstaende
     * @return int die ID des Dokuments
     */
    public function leihvertragAblegen(string $pfad, string $dateiname, string $titel, Eingangsweg $eingangsweg, string $eingangsdatum, array $gegenstaende, ?int $leihnehmerId = null): int
    {
        return DB::transaction(function () use ($pfad, $dateiname, $titel, $eingangsweg, $eingangsdatum, $gegenstaende, $leihnehmerId): int {
            $dokument = $this->dokumente->ablegen($pfad, $dateiname, $titel, $eingangsweg, $eingangsdatum, 'leihvertrag');
            foreach (array_unique($gegenstaende) as $gegenstand) {
                $this->dokumente->inventarBezug($dokument, $gegenstand);
            }
            if ($leihnehmerId !== null) {
                $this->dokumente->partnerBezug($dokument, $leihnehmerId, Bezugsrolle::Betrifft);
            }

            return $dokument;
        });
    }

    /**
     * Leihverträge, die an einem Gegenstand hängen (für die Auswahl beim Überlassen).
     *
     * @return array<int, string> Dokument-ID => Titel
     */
    public function leihvertraege(int $id): array
    {
        return DB::table('dokument_bezug as b')
            ->join('dokument as d', 'd.id', '=', 'b.dokument_id')
            ->where('b.inventargegenstand_id', $id)
            ->where('d.dokumentklasse', 'leihvertrag')
            ->orderByDesc('d.eingangsdatum')
            ->pluck('d.titel', 'd.id')
            ->mapWithKeys(fn (mixed $titel, mixed $dokument): array => [(int) $dokument => (string) $titel])
            ->all();
    }

    private function leihvertragAmGegenstand(int $dokumentId, int $id): bool
    {
        return DB::table('dokument_bezug')->where('dokument_id', $dokumentId)->where('inventargegenstand_id', $id)->exists();
    }

    /** Nach einem Abgang gibt es nichts mehr zu ändern; die Datenbank würde es auch ablehnen. */
    private function nichtAbgegangen(int $id, string $ab): void
    {
        $zustand = $this->zeitreihe($id)->am($ab);
        if ($zustand !== null && Verbleib::from($zustand->verbleib)->istAbgang()) {
            throw new \DomainException('Der Gegenstand ist seit '.Anzeige::datum($zustand->ab).' abgegangen ('.$zustand->verbleib.'). '
                .'Ein irrtümlicher Abgang lässt sich nur am selben Tag ersetzen.');
        }
    }

    /** @return array<string, mixed> */
    private static function zustand(Verbleib $verbleib, ?string $standort): array
    {
        return [
            'standort' => self::text($standort),
            'verbleib' => $verbleib->value,
            'partner_id' => null,
            'leihvertrag_id' => null,
            'rueckgabe_bis' => null,
            'begruendung' => null,
            'beschluss' => null,
        ];
    }

    /** @return array<string, mixed> */
    private static function ankerwerte(string $bezeichnung, string $anschaffungsdatum, string $anschaffungswert, ?int $buchungId): array
    {
        $bezeichnung = self::text($bezeichnung);
        if ($bezeichnung === null) {
            throw new \DomainException('Der Gegenstand braucht eine Bezeichnung.');
        }
        $anschaffungswert = Betrag::pruefen($anschaffungswert);
        if (Betrag::cent($anschaffungswert) < 0) {
            throw new \DomainException('Der Anschaffungswert ist nie negativ.');
        }

        return [
            'bezeichnung' => $bezeichnung,
            'anschaffungsdatum' => $anschaffungsdatum,
            'anschaffungswert' => $anschaffungswert,
            'buchung_id' => $buchungId,
        ];
    }

    private static function text(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
