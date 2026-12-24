<?php

declare(strict_types=1);

namespace App\Zugang;

use App\Einrichtung\Betriebsphase;
use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigaben;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Rollen vergeben, freigeben, ablehnen und beenden (Fachkonzept 4.2).
 *
 * Ablauf:
 *   beantragen()  Person A mit Recht "Benutzer verwalten" beantragt eine Rolle für Person B.
 *                 Verlangt der Verein für die Rollenvergabe eine Freigabe (Vereinsparameter
 *                 freigabe.rollenvergabe), bleibt der Antrag offen. Sonst gilt die Rolle sofort
 *                 und ist als "ohne Zweitfreigabe" gekennzeichnet (Nachkontrolle, I64).
 *   freigeben()   Person C (nicht A, nicht B) gibt frei. Erst dann zählt die Rolle.
 *   ablehnen()    Person C lehnt ab; zurueckziehen(): A zieht den eigenen Antrag zurück.
 *   beenden()     Die Rolle endet früher (Rücktritt, Abwahl). Verkürzen braucht keine zweite Person.
 *
 * Fest und nicht abschaltbar (außer in der Einrichtung, siehe beantragen()): Für sich selbst beantragt man höchstens; freigeben muss immer eine
 * andere Person, auch wenn die Freigabe sonst abgeschaltet ist (I65). Dieselben Regeln prüft die
 * Datenbank noch einmal; hier gibt es sie vorab mit verständlicher Meldung.
 */
final class Rollenvergabe
{
    public function __construct(
        private readonly Berechtigungen $berechtigungen,
        private readonly Freigaben $freigaben,
        private readonly Betriebsphase $betriebsphase,
    ) {}

    /**
     * @param  string  $ab  erster Tag der Rolle
     * @param  string|null  $bis  erster Tag OHNE die Rolle (offen = bis auf Weiteres)
     * @param  array{0: string, 1: string}|null  $pruefungszeitraum  [von, bis) für Prüfrollen, z. B. das Geschäftsjahr
     * @return int die ID der Zuweisung
     */
    public function beantragen(
        int $antragstellerId,
        int $userId,
        Rolle|string $rolle,
        string $ab,
        ?string $bis = null,
        ?array $pruefungszeitraum = null,
        ?string $begruendung = null,
    ): int {
        $heute = $this->heute();
        // Feste Rolle oder eigene Rolle des Vereins (Fachkonzept 4.3): weiter geht es mit dem Schlüssel
        $rolle = $rolle instanceof Rolle ? $rolle->value : $rolle;
        if (DB::table('rolle')->where('schluessel', $rolle)->doesntExist()) {
            throw new RollenvergabeNichtMoeglich('Die Rolle gibt es nicht.');
        }
        $this->mussBenutzerVerwaltenDuerfen($antragstellerId, $heute);
        if ($bis !== null && $bis <= $ab) {
            throw new RollenvergabeNichtMoeglich('Das Ende muss nach dem Beginn liegen.');
        }
        $this->unvereinbarkeitPruefen($userId, $rolle, $ab, $bis, $pruefungszeitraum);
        $this->kontenGetrennt($userId, $rolle, $ab, $bis);

        // In der Einrichtung gilt auch die eigene Rolle des Administrators sofort (18.11.2026, E-38). Sie ist
        // markiert und steht hervorgehoben in der Abnahme-Übersicht; ab der Abnahme gilt I65 wieder ohne Ausnahme.
        $inEinrichtung = $this->betriebsphase->inEinrichtung();
        $fuerSichSelbst = $antragstellerId === $userId;
        $sofort = $inEinrichtung || (! $fuerSichSelbst && ! $this->freigaben->verlangt(Freigabeaktion::Rollenvergabe, $heute));

        $id = DB::transaction(function () use ($antragstellerId, $userId, $rolle, $ab, $bis, $pruefungszeitraum, $begruendung, $sofort, $inEinrichtung): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Rolle beantragen', kommentar: $begruendung);

            $zeile = DB::selectOne(
                'insert into rolle_zuweisung (user_id, rolle, gueltig, bezugszeitraum, status, beantragt_von, begruendung, ohne_zweitfreigabe, in_einrichtung)
                 values (?, ?, daterange(?::date, ?::date), ?::daterange, ?, ?, ?, ?, ?)
                 returning id',
                [
                    $userId, $rolle, $ab, $bis,
                    $pruefungszeitraum === null ? null : "[{$pruefungszeitraum[0]},{$pruefungszeitraum[1]})",
                    $sofort ? 'aktiv' : 'beantragt', $antragstellerId, $begruendung, $sofort, $sofort && $inEinrichtung,
                ],
            );

            return (int) $zeile->id;
        });
        $this->berechtigungen->vergessen();

        return $id;
    }

    public function freigeben(int $zuweisungId, int $freigeberId): void
    {
        $this->entscheiden($zuweisungId, $freigeberId, 'aktiv', 'Rolle freigeben', null);
    }

    public function ablehnen(int $zuweisungId, int $freigeberId, ?string $grund = null): void
    {
        $this->entscheiden($zuweisungId, $freigeberId, 'abgelehnt', 'Rolle ablehnen', $grund);
    }

    public function zurueckziehen(int $zuweisungId, int $antragstellerId): void
    {
        DB::transaction(function () use ($zuweisungId, $antragstellerId): void {
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Rollenantrag zurückziehen');
            $z = $this->offenerAntrag($zuweisungId);
            if ((int) $z->beantragt_von !== $antragstellerId) {
                throw new RollenvergabeNichtMoeglich('Zurückziehen kann nur, wer den Antrag gestellt hat.');
            }
            DB::update("update rolle_zuweisung set status = 'zurueckgezogen' where id = ?", [$zuweisungId]);
        });
    }

    /**
     * Die Rolle endet früher (Rücktritt, Abwahl, Ende der Vertretung).
     *
     * @param  string  $ab  erster Tag OHNE die Rolle
     */
    public function beenden(int $zuweisungId, int $durchId, string $ab, ?string $grund = null): void
    {
        $this->mussBenutzerVerwaltenDuerfen($durchId, $this->heute());

        DB::transaction(function () use ($zuweisungId, $ab, $grund): void {
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Rolle beenden', kommentar: $grund);
            $z = DB::selectOne(
                'select lower(gueltig)::text as ab, upper(gueltig)::text as bis, status from rolle_zuweisung where id = ? for update',
                [$zuweisungId],
            );
            if ($z === null || $z->status !== 'aktiv') {
                throw new RollenvergabeNichtMoeglich('Nur eine aktive Rolle kann enden.');
            }
            if ($ab <= $z->ab || ($z->bis !== null && $ab >= $z->bis)) {
                throw new RollenvergabeNichtMoeglich("Das Ende muss zwischen {$z->ab} und ".($z->bis ?? 'offen').' liegen.');
            }
            new Zeitreihe('rolle_zuweisung', ['id' => $zuweisungId])->beenden($ab);
        });
        $this->berechtigungen->vergessen();
    }

    private function entscheiden(int $zuweisungId, int $freigeberId, string $status, string $vorgang, ?string $grund): void
    {
        $this->mussBenutzerVerwaltenDuerfen($freigeberId, $this->heute());

        DB::transaction(function () use ($zuweisungId, $freigeberId, $status, $vorgang, $grund): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, $vorgang, kommentar: $grund);
            $z = $this->offenerAntrag($zuweisungId);

            if ((int) $z->user_id === $freigeberId) {
                throw new RollenvergabeNichtMoeglich('Über eine eigene Rolle entscheidet immer eine andere Person.');
            }
            if (! $this->freigaben->darfFreigeben((int) $z->beantragt_von, $freigeberId)) {
                throw new RollenvergabeNichtMoeglich('Freigeben muss eine andere Person als die, die beantragt hat.');
            }
            if ($status === 'aktiv') {
                $this->unvereinbarkeitPruefen((int) $z->user_id, (string) $z->rolle, $z->ab, $z->bis, $z->bezug_von === null ? null : [$z->bezug_von, $z->bezug_bis]);
            }

            DB::update(
                'update rolle_zuweisung set status = ?, entschieden_von = ?, entschieden_am = now() where id = ?',
                [$status, $freigeberId, $zuweisungId],
            );
        });
        $this->berechtigungen->vergessen();
    }

    private function offenerAntrag(int $zuweisungId): \stdClass
    {
        $z = DB::selectOne(
            'select id, user_id, rolle, status, beantragt_von, lower(gueltig)::text as ab, upper(gueltig)::text as bis,
                    lower(bezugszeitraum)::text as bezug_von, upper(bezugszeitraum)::text as bezug_bis
               from rolle_zuweisung where id = ? for update',
            [$zuweisungId],
        );
        if ($z === null || $z->status !== 'beantragt') {
            throw new RollenvergabeNichtMoeglich('Dieser Antrag ist nicht mehr offen.');
        }

        return $z;
    }

    /**
     * I62: Wer in einem Zeitraum die Kasse hatte, prüft ihn nicht, und umgekehrt.
     *
     * @param  array{0: string, 1: string}|null  $pruefungszeitraum
     */
    private function unvereinbarkeitPruefen(int $userId, string $rolle, string $ab, ?string $bis, ?array $pruefungszeitraum): void
    {
        $mitBezug = (bool) DB::scalar('select mit_bezugszeitraum from rolle where schluessel = ?', [$rolle]);
        if ($mitBezug && $pruefungszeitraum === null) {
            throw new RollenvergabeNichtMoeglich('Für diese Rolle fehlt der Prüfungszeitraum.');
        }
        if (! $mitBezug && $pruefungszeitraum !== null) {
            throw new RollenvergabeNichtMoeglich('Diese Rolle hat keinen Prüfungszeitraum.');
        }

        $konflikt = match ($rolle) {
            Rolle::Kasse->value => DB::scalar(
                "select exists (select 1 from rolle_zuweisung where user_id = ? and rolle = 'kassenpruefung' and status = 'aktiv'
                                  and bezugszeitraum && daterange(?::date, ?::date))",
                [$userId, $ab, $bis],
            ),
            Rolle::Kassenpruefung->value => DB::scalar(
                "select exists (select 1 from rolle_zuweisung where user_id = ? and rolle = 'kasse' and status = 'aktiv'
                                  and gueltig && daterange(?::date, ?::date))",
                [$userId, $pruefungszeitraum[0] ?? null, $pruefungszeitraum[1] ?? null],
            ),
            default => false,
        };
        if ($konflikt) {
            throw new RollenvergabeNichtMoeglich($rolle === Rolle::Kasse->value
                ? 'Diese Person prüft einen Zeitraum, in dem sie die Kasse führen würde.'
                : 'Diese Person hatte im Prüfungszeitraum die Kasse und kann ihn nicht prüfen.');
        }
    }

    /**
     * E-40: Administration und Facharbeit auf getrennten Konten, auch bei derselben Person. Die Datenbank prüft das
     * beim Aktivwerden (Trigger konten_trennen); hier steht es schon beim Antrag, damit kein Antrag entsteht, der
     * sich nie freigeben lässt.
     */
    private function kontenGetrennt(int $userId, string $rolle, string $ab, ?string $bis): void
    {
        $fach = (bool) DB::scalar('select fachdaten from rolle where schluessel = ?', [$rolle]);
        if ($fach && DB::scalar(
            'select exists (select 1 from benutzer_partner where user_id = ? and zweitkonto and gueltig && daterange(?::date, ?::date))',
            [$userId, $ab, $bis],
        )) {
            throw new RollenvergabeNichtMoeglich('Dieses Konto ist ein Zweitkonto nur für die Administration und bekommt keine Fachrolle.');
        }
        if (DB::scalar(
            "select exists (select 1 from rolle_zuweisung z join rolle r on r.schluessel = z.rolle
                             where z.user_id = ? and z.status in ('aktiv', 'beantragt') and r.fachdaten <> ?
                               and z.gueltig && daterange(?::date, ?::date))",
            [$userId, $fach, $ab, $bis],
        )) {
            throw new RollenvergabeNichtMoeglich($fach
                ? 'Dieses Konto hat die Administration. Fachrollen gehören auf ein eigenes Konto; wer beides macht, bekommt ein zweites Login.'
                : 'Dieses Konto hat Fachrollen. Die Administration gehört auf ein eigenes Konto; wer beides macht, bekommt ein zweites Login.');
        }
    }

    private function mussBenutzerVerwaltenDuerfen(int $userId, string $heute): void
    {
        if (! $this->berechtigungen->darf($userId, Recht::BenutzerVerwalten, $heute)) {
            throw new RollenvergabeNichtMoeglich('Rollen vergeben darf nur, wer Benutzerkonten und Rollen verwalten darf.');
        }
    }

    private function heute(): string
    {
        return now()->toDateString();
    }
}
