<?php

declare(strict_types=1);

namespace App\Einrichtung;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Betriebsphase des Vereins: „in Einrichtung“ oder „aktiv“ (Fachkonzept 5.5, 5.12 Regel 7, I33, E-38).
 *
 * In der Einrichtung richtet der Administrator allein ein: Die Zweitfreigaben ruhen (Freigaben::verlangt),
 * und das Änderungsprotokoll ist noch nicht festgeschrieben (Zurücksetzen, Einrichtungsreset). Als Ausgleich legt
 * er den Einrichtungsstand zur Abnahme vor, und der Vorstand nimmt genau diesen Stand ab. Erst danach gilt der
 * Normalbetrieb mit den eingestellten Freigaben. Ein Zurück gibt es nicht.
 *
 * Ohne Eintrag „Einrichtung begonnen“ gilt der Verein als aktiv; die Datenbank hält die Regeln
 * (Migration create_betriebsphase), dieser Dienst die verständlichen Meldungen.
 */
final class Betriebsphase
{
    public function __construct(
        private readonly Einrichtungsstand $stand,
        private readonly Berechtigungen $berechtigungen,
    ) {}

    public function inEinrichtung(): bool
    {
        return DB::scalar('select betriebsphase()') === 'in_einrichtung';
    }

    /** Beginnt die Einrichtung; ruft nur die Ersteinrichtung auf (in ihrer Transaktion). */
    public function beginnen(?string $grundlage = null): void
    {
        DB::insert("insert into betriebsphase (art, grundlage) values ('einrichtung_begonnen', ?)", [$grundlage]);
    }

    /** Der Administrator legt den heutigen Stand zur Abnahme vor. @return int Nummer der Vorlage */
    public function vorlegen(int $userId): int
    {
        $this->mussEinrichten($userId);
        $this->mussInEinrichtungSein();
        $stand = $this->stand->erheben();

        return $this->schreiben('Einrichtung zur Abnahme vorlegen', function () use ($userId, $stand): int {
            return (int) DB::scalar(
                "insert into betriebsphase (art, durch, stand, stand_hash) values ('zur_abnahme_vorgelegt', ?, ?::jsonb, ?) returning id",
                [$userId, json_encode($stand, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $this->stand->pruefsumme($stand)],
            );
        });
    }

    /**
     * Der Vorstand nimmt die Einrichtung ab. Gilt nur, wenn der Stand von heute noch genau dem vorgelegten entspricht.
     *
     * @param  string  $grundlage  z. B. „Vorstandsbeschluss vom 20.11.2026“
     */
    public function abnehmen(int $userId, string $grundlage): void
    {
        $this->mussAbnehmenDuerfen($userId);
        $vorlage = $this->offeneVorlage() ?? throw new EinrichtungNichtMoeglich('Es liegt nichts zur Abnahme vor. Der Administrator muss den Stand zuerst vorlegen.');
        $this->grundlageVerlangen($grundlage);
        // Heutige Prüfsumme: Hat sich seit der Vorlage etwas geändert, lehnt die Datenbank ab
        $hash = $this->stand->pruefsumme($this->stand->erheben());

        $this->schreiben('Einrichtung abnehmen', function () use ($userId, $vorlage, $grundlage, $hash): void {
            DB::insert(
                "insert into betriebsphase (art, durch, vorlage_id, grundlage, stand_hash) values ('abgenommen', ?, ?, ?, ?)",
                [$userId, $vorlage->id, trim($grundlage), $hash],
            );
        });
    }

    public function ablehnen(int $userId, string $grund): void
    {
        $this->mussAbnehmenDuerfen($userId);
        $vorlage = $this->offeneVorlage() ?? throw new EinrichtungNichtMoeglich('Es liegt nichts zur Abnahme vor.');
        $this->grundlageVerlangen($grund, 'Bitte einen Grund für die Ablehnung angeben.');

        $this->schreiben('Abnahme ablehnen', function () use ($userId, $vorlage, $grund): void {
            DB::insert(
                "insert into betriebsphase (art, durch, vorlage_id, grundlage) values ('abnahme_abgelehnt', ?, ?, ?)",
                [$userId, $vorlage->id, trim($grund)],
            );
        });
    }

    /** Die letzte Vorlage, über die noch niemand entschieden hat und die noch gilt. */
    public function offeneVorlage(): ?\stdClass
    {
        return DB::selectOne(
            "select v.id, v.durch, v.zeitpunkt, v.stand_hash, u.name as durch_name
               from betriebsphase v left join users u on u.id = v.durch
              where v.art = 'zur_abnahme_vorgelegt'
                and not exists (select 1 from betriebsphase n where n.id > v.id
                                 and n.art in ('abgenommen', 'abnahme_abgelehnt', 'zurueckgesetzt', 'zur_abnahme_vorgelegt'))
              order by v.id desc limit 1",
        );
    }

    /** @return list<\stdClass> Ereignisse der Phase, neueste zuerst (für die Übersicht) */
    public function verlauf(): array
    {
        return array_values(DB::select(
            'select b.id, b.art, b.zeitpunkt, b.grundlage, b.umfang, u.name as durch_name
               from betriebsphase b left join users u on u.id = b.durch order by b.id desc',
        ));
    }

    /** Der Administrator richtet ein: Recht „Vereinsparameter ändern“ oder „Benutzer verwalten“. */
    public function mussEinrichten(int $userId): void
    {
        $heute = now()->toDateString();
        if (! $this->berechtigungen->darf($userId, Recht::VereinsparameterAendern, $heute)
            && ! $this->berechtigungen->darf($userId, Recht::BenutzerVerwalten, $heute)) {
            throw new EinrichtungNichtMoeglich('Das darf nur, wer Vereinsparameter ändern oder Benutzer verwalten darf.');
        }
    }

    public function mussInEinrichtungSein(): void
    {
        if (! $this->inEinrichtung()) {
            throw new EinrichtungNichtMoeglich('Der Verein ist nicht in Einrichtung.');
        }
    }

    private function mussAbnehmenDuerfen(int $userId): void
    {
        $this->mussInEinrichtungSein();
        if (! $this->berechtigungen->darf($userId, Recht::EinrichtungAbnehmen, now()->toDateString())) {
            throw new EinrichtungNichtMoeglich('Abnehmen darf nur, wer das Recht „Einrichtung abnehmen“ hat (Vorgabe: Vorsitz und Stellvertretung).');
        }
    }

    private function grundlageVerlangen(string $text, string $meldung = 'Bitte die Grundlage angeben, z. B. den Vorstandsbeschluss.'): void
    {
        if (trim($text) === '') {
            throw new EinrichtungNichtMoeglich($meldung);
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $schritt
     * @return T
     */
    private function schreiben(string $vorgang, callable $schritt): mixed
    {
        try {
            return DB::transaction(function () use ($vorgang, $schritt): mixed {
                Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, $vorgang);

                return $schritt();
            });
        } catch (QueryException $e) {
            // Die Datenbank prüft dieselben Regeln noch einmal (I63, gleicher Stand); ihre Meldung ist für Menschen geschrieben
            if (preg_match('/ERROR:\s+(.+?)(?:\s+\(Connection|\n|$)/u', $e->getMessage(), $m) === 1 && ($e->errorInfo[0] ?? '') === '23514') {
                throw new EinrichtungNichtMoeglich($m[1], 0, $e);
            }
            throw $e;
        }
    }
}
