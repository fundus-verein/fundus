<?php

declare(strict_types=1);

namespace App\Vereinsparameter;

use App\Freigaben\Freigabeaktion;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\Rueckwirkung;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\KommentarFehlt;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Lesen und Festlegen von Vereinsparametern (Fachkonzept 5.12).
 *
 * Lesen:  $parameter->wert('kassenbuch.festschreibungsfrist_monate', '2027-03-15')
 *         → der Wert, der an diesem Stichtag gilt; ohne eigenen Wert die Plattform-Vorgabe.
 *         Regel 1 aus 5.12: Der Stichtag des Vorgangs entscheidet, nicht „heute“.
 *
 * Festlegen: $parameter->festlegen('freigabe.lastschriftlauf', '2027-01-01', false, …)
 *         prüft Typ und Leitplanken (Regel 6), verlangt eine Grundlage, wo die Definition sie
 *         fordert (Regel 5), und einen Kommentar bei starker Rückwirkung (3.8, nur wenn der Verein schon einen
 *         eigenen Wert hatte), und schreibt
 *         dann als Fortschreibung ab Datum. Das Änderungsprotokoll hält alles fest (Regel 8).
 *
 * Die Vier-Augen-Freigabe für finanzielle Parameter (Regel 8) liegt eine Ebene höher in
 * Parameteraenderungen: Die Oberfläche ändert nur darüber, nie direkt hier.
 */
final class Vereinsparameter
{
    /** Gläubigerangaben für SEPA-Lastschriften (Fachkonzept 5.4.4 „Gläubigerangaben“, 8.1) */
    public const array GLAEUBIGERANGABEN = ['lastschrift.glaeubiger_id', 'lastschrift.name_bei_bank'];

    /** @var array<string, \stdClass> Zwischenspeicher der Definitionen für die Dauer einer Anfrage */
    private array $definitionen = [];

    /**
     * Zwischenspeicher der ganzen Zeitreihe je Schlüssel für die Dauer einer Anfrage. Listen und Arbeitslisten
     * fragen dieselben Parameter oft hundertfach ab, z. B. je Buchungsdatum oder je Zeile (Messung 1.12.2026:
     * ein Fünftel aller Abfragen). Die Klasse ist dafür „scoped“ registriert (AppServiceProvider): je Anfrage
     * und je Auftrag der Warteschlange neu, damit nie ein veralteter Wert eine Anfrage überlebt.
     *
     * Der erste Zugriff lädt Definitionen und Reihen aller Schlüssel auf einmal (vorladen()): Beide Tabellen sind
     * klein, und schon ab drei Schlüsseln ist das schneller als je Schlüssel zwei Abfragen (Messung 22.12.2026:
     * 27 Schlüssel einzeln 10,1 ms, beide Tabellen ganz 1,1 ms).
     *
     * @var array<string, list<\stdClass>>
     */
    private array $reihen = [];

    /** Alle Schlüssel sind geladen; fehlt danach einer in $reihen, wurde er mit vergessen() verworfen */
    private bool $geladen = false;

    /**
     * Name des Vereins für Mails, Briefe und Drucke. Solange er in der Einrichtung noch nicht erfasst ist,
     * steht dort der Name der Installation (APP_NAME) statt einer leeren Stelle.
     */
    public function vereinsname(string|\DateTimeInterface $stichtag): string
    {
        $name = trim((string) $this->wert('verein.name', $stichtag));

        return $name !== '' ? $name : (string) config('app.name');
    }

    public function wert(string $schluessel, string|\DateTimeInterface $stichtag): mixed
    {
        $zeile = $this->zustandAm($schluessel, $this->tag($stichtag));
        if ($zeile !== null) {
            return json_decode($zeile->wert, true, flags: JSON_THROW_ON_ERROR);
        }

        $definition = $this->definition($schluessel);

        return $definition->vorgabe === null ? null : json_decode($definition->vorgabe, true, flags: JSON_THROW_ON_ERROR);
    }

    public function festlegen(
        string $schluessel,
        string|\DateTimeInterface $ab,
        mixed $wert,
        Herkunft $herkunft = Herkunft::Festgelegt,
        ?string $grundlage = null,
        ?string $kommentar = null,
        ?Folgezustaende $folge = null,
        ?string $heute = null,
    ): void {
        $abTag = $this->tag($ab);
        $this->pruefen($schluessel, $abTag, $wert, $grundlage, $kommentar, $heute);

        // Vor und nach dem Schreiben vergessen: Auch wenn die Transaktion scheitert, liest der nächste Zugriff frisch
        $this->vergessen($schluessel);
        try {
            $this->schreiben($schluessel, $abTag, $wert, $herkunft, $grundlage, $kommentar, $folge);
        } finally {
            $this->vergessen($schluessel);
        }
    }

    /**
     * Zwischenspeicher leeren, für einen Schlüssel oder ganz. Nötig nur, wo parameter_wert an festlegen() vorbei
     * geschrieben wird (Zurücksetzen der Einrichtung, Tests).
     */
    public function vergessen(?string $schluessel = null): void
    {
        if ($schluessel === null) {
            $this->reihen = [];
            $this->definitionen = [];
            $this->geladen = false;
        } else {
            unset($this->reihen[$schluessel]);
        }
    }

    private function schreiben(string $schluessel, string $abTag, mixed $wert, Herkunft $herkunft, ?string $grundlage, ?string $kommentar, ?Folgezustaende $folge): void
    {
        DB::transaction(function () use ($schluessel, $abTag, $wert, $herkunft, $grundlage, $kommentar, $folge): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, "Vereinsparameter {$schluessel}", $grundlage, $kommentar);

            new Zeitreihe('parameter_wert', ['schluessel' => $schluessel])->ohneRueckwirkungspruefung()->fortschreiben($abTag, [
                'wert' => json_encode($wert, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'herkunft' => $herkunft->value,
                'grundlage' => $grundlage,
                'kommentar' => $kommentar,
            ], $folge);
        });
    }

    /**
     * Prüft eine Änderung, ohne sie zu schreiben: Typ und Leitplanken (Regel 6), Grundlage
     * (Regel 5), Begründung bei starker Rückwirkung (3.8). Wirft ParameterUngueltig mit
     * lesbarer Meldung. festlegen() prüft dasselbe noch einmal; Anträge auf finanzielle Parameter
     * werden schon beim Beantragen geprüft, nicht erst beim Umsetzen.
     */
    public function pruefen(
        string $schluessel,
        string|\DateTimeInterface $ab,
        mixed $wert,
        ?string $grundlage = null,
        ?string $kommentar = null,
        ?string $heute = null,
    ): void {
        $definition = $this->definition($schluessel);
        $abTag = $this->tag($ab);

        // Regel 6: Typ und Leitplanken
        $leitplanken = json_decode($definition->leitplanken, true, flags: JSON_THROW_ON_ERROR);
        $fehler = Werttyp::from($definition->werttyp)->pruefe($wert, $leitplanken);
        if ($fehler !== null) {
            throw new ParameterUngueltig("{$definition->bezeichnung}: {$fehler}.");
        }

        // Regel 5: Grundlage nachweisen
        if ($definition->grundlage_erforderlich !== 'keine' && ($grundlage === null || trim($grundlage) === '')) {
            throw new ParameterUngueltig("{$definition->bezeichnung}: Grundlage erforderlich ({$definition->grundlage_erforderlich}).");
        }

        // 3.8: Begründung bei starker Rückwirkung. Die Schwelle ist selbst ein Parameter. Sie gilt nur, wenn der
        // Verein schon einen eigenen Wert hatte: Legt er einen Parameter zum ersten Mal fest (etwa in der
        // Ersteinrichtung ab Beginn des Geschäftsjahres), weicht die Rückwirkung von nichts ab, was schon galt.
        // Die Grundlage (Regel 5) bleibt trotzdem Pflicht (Entscheidung 19.11.2026).
        if (! $this->hatVereinswert($schluessel)) {
            return;
        }
        try {
            Rueckwirkung::pruefen($abTag, $kommentar, $definition->bezeichnung, $heute);
        } catch (KommentarFehlt $e) {
            throw new ParameterUngueltig($e->getMessage());
        }
    }

    /**
     * Welche Freigabe gilt für eine Änderung dieses finanziellen Parameters? Die Gläubigerangaben
     * gehören laut Fachkonzept 4.2 zur Freigabe „Bankverbindung des Vereins und Gläubigerangaben“,
     * alle übrigen zur Freigabe „finanzielle Parameter“ (Regel 8).
     */
    public function freigabeaktion(string $schluessel): Freigabeaktion
    {
        return in_array($schluessel, self::GLAEUBIGERANGABEN, true) ? Freigabeaktion::BankverbindungVerein : Freigabeaktion::FinanzielleParameter;
    }

    /** Unterliegt eine Änderung der Freigabe „finanzielle Parameter“ (Regel 8)? */
    public function istFinanziell(string $schluessel): bool
    {
        return (bool) $this->definition($schluessel)->finanziell;
    }

    /** Hat der Verein diesen Parameter schon einmal selbst bestätigt oder festgelegt? Übernommene Vorgaben zählen nicht. */
    private function hatVereinswert(string $schluessel): bool
    {
        return DB::table('parameter_wert')->where('schluessel', $schluessel)
            ->where('herkunft', '<>', Herkunft::VorgabeUebernommen->value)->exists();
    }

    /** Definitionen und Zeitreihen aller Schlüssel mit zwei Abfragen; ein Schlüssel ohne eigenen Wert bekommt eine leere Reihe */
    private function vorladen(): void
    {
        if ($this->geladen) {
            return;
        }
        $this->geladen = true;
        foreach (DB::select('select * from parameter_definition') as $d) {
            $this->definitionen[$d->schluessel] = $d;
            $this->reihen[$d->schluessel] = [];
        }
        foreach (DB::select('select *, lower(gueltig)::text as ab, upper(gueltig)::text as bis from parameter_wert order by schluessel, lower(gueltig)') as $w) {
            $this->reihen[$w->schluessel][] = $w;
        }
    }

    private function definition(string $schluessel): \stdClass
    {
        $this->vorladen();
        // Erst nach dem Vorladen angelegt (Katalogabgleich im selben Prozess): einzeln nachlesen
        if (! isset($this->definitionen[$schluessel])) {
            $definition = DB::selectOne('select * from parameter_definition where schluessel = ?', [$schluessel]);
            if ($definition === null) {
                throw new ParameterUngueltig("Unbekannter Vereinsparameter: {$schluessel}. Katalog abgeglichen? (php artisan fundus:katalog-abgleichen)");
            }
            $this->definitionen[$schluessel] = $definition;
        }

        return $this->definitionen[$schluessel];
    }

    /** Der Zustand am Stichtag aus der ganzen Reihe im Zwischenspeicher; halboffen [ab, bis) wie in der Datenbank (E-01). */
    private function zustandAm(string $schluessel, string $tag): ?\stdClass
    {
        $this->vorladen();
        // Nach festlegen() verworfen: nur diese Reihe neu lesen
        $this->reihen[$schluessel] ??= new Zeitreihe('parameter_wert', ['schluessel' => $schluessel])->verlauf();
        foreach ($this->reihen[$schluessel] as $zeile) {
            if (($zeile->ab === null || $zeile->ab <= $tag) && ($zeile->bis === null || $tag < $zeile->bis)) {
                return $zeile;
            }
        }

        return null;
    }

    private function tag(string|\DateTimeInterface $datum): string
    {
        return $datum instanceof \DateTimeInterface ? $datum->format('Y-m-d') : CarbonImmutable::parse($datum)->toDateString();
    }
}
