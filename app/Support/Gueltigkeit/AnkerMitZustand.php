<?php

declare(strict_types=1);

namespace App\Support\Gueltigkeit;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Grundlage für Stammdaten nach dem Muster "Anker + Zustand" (Fachkonzept 5.3).
 *
 *   <anker>          id + was sich nie ändert (z. B. geldkonto.kontoart)
 *   <anker>_zustand  <anker>_id, gueltig, alles mit "gilt ab" (z. B. Bezeichnung, IBAN)
 *
 * Eine Unterklasse nennt nur Tabelle und Zustandsspalten; Anlegen, Fortschreiben, Beenden
 * und Lesen zum Stichtag sind hier einmal gebaut. Jede schreibende Methode öffnet ihre eigene
 * Transaktion und setzt den Protokoll-Kontext, damit im Änderungsprotokoll steht, was passiert ist.
 */
abstract class AnkerMitZustand
{
    /** Name der Anker-Tabelle, z. B. "geldkonto". Die Zustandstabelle heißt "<anker>_zustand". */
    abstract protected function anker(): string;

    /**
     * Spalten der Zustandstabelle, die fachlich gepflegt werden (ohne id, Fremdschlüssel, gueltig).
     *
     * @return list<string>
     */
    abstract protected function zustandsspalten(): array;

    /** Lesbarer Name für Protokoll und Fehlermeldungen, z. B. "Geldkonto". */
    abstract protected function bezeichnung(): string;

    /**
     * Alle Einträge, die am Stichtag gelten, nach Bezeichnung sortiert.
     *
     * @return list<\stdClass> Zeilen mit allen Anker- und Zustandsspalten, `id` ist die Anker-ID
     */
    public function gueltigAm(string $stichtag): array
    {
        [$anker, $zustand, $fk] = $this->tabellen();

        return array_values(DB::select(
            "select z.*, a.*, lower(z.gueltig)::text as ab, upper(z.gueltig)::text as bis
               from {$anker} a
               join {$zustand} z on z.{$fk} = a.id
              where z.gueltig @> ?::date
              order by z.bezeichnung",
            [$stichtag],
        ));
    }

    /**
     * Ein Eintrag, wie er am Stichtag gilt; gilt er dort noch nicht, wie er zuerst danach gilt.
     * Für Prüfungen vor einer rückwirkenden Änderung, die vor dem Beginn liegt.
     */
    public function amOderDanach(int $id, string $stichtag): ?\stdClass
    {
        $zustand = $this->zeitreihe($id)->amOderDanach($stichtag);

        return $zustand === null ? null : $this->am($id, $zustand->ab);
    }

    /** Ein Eintrag, wie er am Stichtag gilt, oder null. */
    public function am(int $id, string $stichtag): ?\stdClass
    {
        [$anker, $zustand, $fk] = $this->tabellen();

        return DB::selectOne(
            "select z.*, a.*, lower(z.gueltig)::text as ab, upper(z.gueltig)::text as bis
               from {$anker} a
               join {$zustand} z on z.{$fk} = a.id
              where a.id = ? and z.gueltig @> ?::date",
            [$id, $stichtag],
        );
    }

    /**
     * Die Anker-ID des Eintrags, der am Stichtag so heißt, oder null.
     * Bezeichnungen sind je Tag eindeutig (UNIQUE ... WITHOUT OVERLAPS), also gibt es höchstens einen.
     */
    public function idZurBezeichnung(string $bezeichnung, string $stichtag): ?int
    {
        [, $zustand, $fk] = $this->tabellen();
        $zeile = DB::selectOne(
            "select {$fk} as id from {$zustand} where bezeichnung = ? and gueltig @> ?::date",
            [$bezeichnung, $stichtag],
        );

        return $zeile === null ? null : (int) $zeile->id;
    }

    /**
     * Der Verlauf eines Eintrags (alle Zustände).
     *
     * @return list<\stdClass>
     */
    public function verlauf(int $id): array
    {
        return $this->zeitreihe($id)->verlauf();
    }

    /**
     * Neuen Anker mit erstem Zustand anlegen.
     *
     * @param  array<string, mixed>  $ankerWerte  Spalten des Ankers (ohne id)
     * @param  array<string, mixed>  $zustand  Zustandsspalten
     * @return int die neue Anker-ID
     */
    protected function neu(array $ankerWerte, string $ab, array $zustand, ?string $kommentar = null): int
    {
        $this->nurBekannteSpalten($zustand);

        return DB::transaction(function () use ($ankerWerte, $ab, $zustand, $kommentar): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, $this->bezeichnung().' anlegen', kommentar: $kommentar);

            $anker = $this->anker();
            if ($ankerWerte === []) {
                $zeile = DB::selectOne("insert into {$anker} default values returning id");
            } else {
                $spalten = implode(', ', array_keys($ankerWerte));
                $platzhalter = implode(', ', array_fill(0, count($ankerWerte), '?'));
                $zeile = DB::selectOne("insert into {$anker} ({$spalten}) values ({$platzhalter}) returning id", array_values($ankerWerte));
            }
            $id = (int) $zeile->id;

            $this->zeitreihe($id)->fortschreiben($ab, $zustand);

            return $id;
        });
    }

    /**
     * Ab einem Datum ändern. Nicht genannte Spalten behalten den Wert, der am Stichtag galt.
     * Liegt das Datum vor dem Beginn des Eintrags, gelten die Werte des ersten Zustands; bleiben
     * sie gleich, beginnt der Eintrag einfach früher (rückwirkend vorverlegen, Zeitreihe::fortschreiben).
     *
     * @param  array<string, mixed>  $aenderungen  nur die Spalten, die sich ändern
     *
     * @throws FolgezustaendeVorhanden wenn es spätere Zustände gibt und $folge null ist
     */
    public function fortschreiben(int $id, string $ab, array $aenderungen, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        $this->nurBekannteSpalten($aenderungen);

        DB::transaction(function () use ($id, $ab, $aenderungen, $folge, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, $this->bezeichnung().' ändern', kommentar: $kommentar);

            // Rückwirkend vor dem Beginn: Grundlage ist der erste spätere Zustand (Zeitreihe::amOderDanach)
            $bisher = $this->zeitreihe($id)->amOderDanach($ab);
            if ($bisher === null) {
                throw new \DomainException("{$this->bezeichnung()} {$id} gilt ab {$ab} nicht mehr; ändern geht nur, solange der Eintrag gilt.");
            }

            $werte = [];
            foreach ($this->zustandsspalten() as $spalte) {
                $werte[$spalte] = array_key_exists($spalte, $aenderungen) ? $aenderungen[$spalte] : $bisher->{$spalte};
            }

            $this->zeitreihe($id)->fortschreiben($ab, $werte, $folge);
        });
    }

    /**
     * Ab einem Datum ändern, ohne nach späteren Zuständen zu fragen: für Abläufe, deren Dialog keine
     * Folgefrage hat (z. B. Mandat sperren nach einer Rücklastschrift, 8.12.2026). Spätere Zustände
     * bleiben erhalten; die Änderung wird in ihnen nachgezogen, solange $nachziehen für den jeweils
     * nächsten Zustand ja sagt. Beim ersten Nein bleibt dieser und alles danach, wie es ist.
     *
     * Beispiel: Kündigung zum 31.12. hat das Mandat ab 01.01. widerrufen. Eine Rücklastschrift im
     * Dezember sperrt es ab dem Rückgabetag; die Sperre gilt bis zum Widerruf, der Widerruf bleibt.
     *
     * @param  array<string, mixed>  $aenderungen  nur die Spalten, die sich ändern
     * @param  \Closure(\stdClass): bool  $nachziehen  bekommt den späteren Zustand (vor der Änderung)
     */
    protected function fortschreibenUndNachziehen(int $id, string $ab, array $aenderungen, \Closure $nachziehen, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($id, $ab, $aenderungen, $nachziehen, $kommentar): void {
            $spaetere = array_values(array_filter($this->zeitreihe($id)->verlauf(), fn (\stdClass $z): bool => $z->ab > $ab));
            $this->fortschreiben($id, $ab, $aenderungen, Folgezustaende::Erhalten, $kommentar);
            foreach ($spaetere as $zustand) {
                if (! $nachziehen($zustand)) {
                    break;
                }
                $this->fortschreiben($id, $zustand->ab, $aenderungen, Folgezustaende::Erhalten, $kommentar);
            }
        });
    }

    /** Ab einem Datum nicht mehr gültig (z. B. Konto aufgelöst). Der Verlauf bleibt erhalten. */
    public function beenden(int $id, string $ab, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($id, $ab, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, $this->bezeichnung().' beenden', kommentar: $kommentar);
            $this->zeitreihe($id)->beenden($ab);
        });
    }

    protected function zeitreihe(int $id): Zeitreihe
    {
        [, $zustand, $fk] = $this->tabellen();

        return new Zeitreihe($zustand, [$fk => $id]);
    }

    /** @return array{0: string, 1: string, 2: string} Anker, Zustand, Fremdschlüsselspalte */
    private function tabellen(): array
    {
        $anker = $this->anker();

        return [$anker, $anker.'_zustand', $anker.'_id'];
    }

    /** @param  array<string, mixed>  $werte */
    private function nurBekannteSpalten(array $werte): void
    {
        $unbekannt = array_diff(array_keys($werte), $this->zustandsspalten());
        if ($unbekannt !== []) {
            throw new \InvalidArgumentException("{$this->bezeichnung()}: unbekannte Felder ".implode(', ', $unbekannt));
        }
    }
}
