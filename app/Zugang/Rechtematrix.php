<?php

declare(strict_types=1);

namespace App\Zugang;

use App\Einrichtung\Betriebsphase;
use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigaben;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Rechtematrix ändern (Fachkonzept 4.3, 5.12 „Rollen und Rechte“): die Rechte einer Rolle ab einem Tag, und eigene
 * Rollen des Vereins anlegen (z. B. „Festausschuss“ nur mit Veranstaltungen).
 *
 * Ablauf wie Rollenvergabe und Beitragssätze: Wer Benutzerkonten und Rollen verwalten darf, beantragt; eine zweite
 * Person setzt um oder lehnt ab (I63). Ist die Freigabe „Rollenvergabe“ aus, gilt die Änderung sofort und steht mit
 * „ohne Zweitfreigabe“ in der Nachkontrolle (I64). Erweitert jemand die Rechte einer Rolle, die er selbst hat, setzt
 * immer eine zweite Person um (I65, nicht abschaltbar). In der Einrichtung ruhen die Zweitfreigaben (E-38).
 *
 * Bewusst einfach gehalten: Eine Änderung gilt ab heute oder später (Rechte prüft Fundus immer zum heutigen Tag, eine
 * Rückwirkung ergäbe nichts), und nur, solange für das Recht der Rolle danach nicht schon eine andere Änderung
 * eingetragen ist. Die Leitplanken (Prüfrollen nur lesend, Administrator und Betreiber ohne Fachdaten) prüft die
 * Datenbank an rolle_recht; hier stehen sie noch einmal, damit schon der Antrag die verständliche Meldung bekommt.
 */
final class Rechtematrix
{
    public const string SOFORT = 'umgesetzt';

    public const string BEANTRAGT = 'beantragt';

    public function __construct(
        private readonly Berechtigungen $berechtigungen,
        private readonly Freigaben $freigaben,
        private readonly Betriebsphase $betriebsphase,
    ) {}

    /** @return list<string> Schlüssel der Rechte, die die Rolle am Stichtag hat */
    public function rechteAm(string $rolle, string $stichtag): array
    {
        return array_values(array_map(fn (\stdClass $z): string => (string) $z->recht,
            DB::select('select recht from rolle_recht where rolle = ? and gueltig @> ?::date order by recht', [$rolle, $stichtag])));
    }

    /**
     * Rechte einer Rolle ab einem Tag auf genau diese Auswahl setzen. Fundus rechnet aus, was dazukommt und was wegfällt.
     *
     * @param  list<string>  $rechte  alle Rechte, die die Rolle ab $ab haben soll
     * @return string self::SOFORT oder self::BEANTRAGT
     */
    public function beantragen(int $userId, string $rolle, string $ab, array $rechte, string $begruendung): string
    {
        $heute = now()->toDateString();
        $this->mussDuerfen($userId, $heute);
        if ($ab < $heute) {
            throw new \DomainException('Rechte ändern sich ab heute oder später, nicht rückwirkend.');
        }
        if (trim($begruendung) === '') {
            throw new \DomainException('Bitte begründen, warum sich die Rechte ändern (z. B. Vorstandsbeschluss vom …).');
        }
        $ro = DB::selectOne('select bezeichnung, fachdaten, nur_lesend from rolle where schluessel = ?', [$rolle]) ?? throw new \DomainException('Die Rolle gibt es nicht.');
        $katalog = [];
        foreach (DB::select('select schluessel, bezeichnung, art, fachdaten from recht') as $r) {
            $katalog[$r->schluessel] = $r;
        }
        $rechte = array_values(array_unique($rechte));
        foreach ($rechte as $recht) {
            $re = $katalog[$recht] ?? throw new \DomainException("Das Recht „{$recht}“ gibt es nicht.");
            if ($ro->nur_lesend && $re->art === 'schreiben') {
                throw new \DomainException("{$ro->bezeichnung} ist eine Prüfrolle und darf nur lesen (Recht „{$re->bezeichnung}“).");
            }
            if (! $ro->fachdaten && $re->fachdaten) {
                throw new \DomainException("{$ro->bezeichnung} gibt keinen Zugang zu Fachdaten (Recht „{$re->bezeichnung}“).");
            }
        }
        $bisher = $this->rechteAm($rolle, $ab);
        $erteilen = array_values(array_diff($rechte, $bisher));
        $entziehen = array_values(array_diff($bisher, $rechte));
        if ($erteilen === [] && $entziehen === []) {
            throw new \DomainException('Die Auswahl entspricht den Rechten, die die Rolle am '.Anzeige::datum($ab).' schon hat.');
        }
        $this->keineSpaetereAenderung($rolle, $ab, [...$erteilen, ...$entziehen], $katalog);

        $inEinrichtung = $this->betriebsphase->inEinrichtung();
        $eigeneRolle = $erteilen !== [] && $this->hatRolle($userId, $rolle, $heute, $ab);
        $sofort = $inEinrichtung || (! $eigeneRolle && ! $this->freigaben->verlangt(Freigabeaktion::Rollenvergabe, $heute));

        DB::transaction(function () use ($userId, $rolle, $ab, $erteilen, $entziehen, $begruendung, $sofort, $inEinrichtung): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, $sofort ? 'Rechte einer Rolle ändern' : 'Rechte einer Rolle beantragen', 'rolle:'.$rolle, trim($begruendung));
            DB::insert(
                'insert into rolle_recht_aenderung (rolle, ab, erteilen, entziehen, begruendung, beantragt_von, ohne_zweitfreigabe, in_einrichtung, entschieden_am, entscheidung)
                 values (?, ?, ?::text[], ?::text[], ?, ?, ?, ?, ?, ?)',
                [$rolle, $ab, self::feld($erteilen), self::feld($entziehen), trim($begruendung), $userId, $sofort, $sofort && $inEinrichtung,
                    $sofort ? now() : null, $sofort ? 'umgesetzt' : null],
            );
            if ($sofort) {
                $this->eintragen($rolle, $ab, $erteilen, $entziehen);
            }
        });
        $this->berechtigungen->vergessen();

        return $sofort ? self::SOFORT : self::BEANTRAGT;
    }

    /**
     * Eigene Rolle anlegen (Fachkonzept 4.3, z. B. „Festausschuss“). Sie hat zunächst kein Recht; Rechte bekommt sie
     * über beantragen(), also mit zweiter Person, wo die Freigabe es verlangt. Darum braucht das Anlegen selbst keine.
     *
     * @return string Schlüssel der neuen Rolle
     */
    public function rolleAnlegen(int $userId, string $bezeichnung, string $beschreibung, bool $fachdaten, bool $nurLesend): string
    {
        $this->mussDuerfen($userId, now()->toDateString());
        $bezeichnung = trim($bezeichnung);
        if ($bezeichnung === '' || trim($beschreibung) === '') {
            throw new \DomainException('Bitte Bezeichnung und Beschreibung angeben.');
        }
        if (DB::table('rolle')->whereRaw('lower(bezeichnung) = lower(?)', [$bezeichnung])->exists()) {
            throw new \DomainException("Eine Rolle „{$bezeichnung}“ gibt es schon.");
        }
        // Schlüssel aus der Bezeichnung: nur a–z und _, wie die Tabelle es verlangt; bei Gleichstand ein Buchstabe dazu
        $basis = trim((string) preg_replace('/[^a-z]+/', '_', Str::ascii(mb_strtolower($bezeichnung))), '_') ?: 'rolle';
        $schluessel = 'eigen_'.$basis;
        for ($i = 0; DB::table('rolle')->where('schluessel', $schluessel)->exists(); $i++) {
            $schluessel = 'eigen_'.$basis.'_'.chr(97 + $i % 26).str_repeat('x', intdiv($i, 26));
        }

        DB::transaction(function () use ($schluessel, $bezeichnung, $beschreibung, $fachdaten, $nurLesend): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Eigene Rolle anlegen', 'rolle:'.$schluessel);
            DB::insert('insert into rolle (schluessel, bezeichnung, beschreibung, fachdaten, nur_lesend, mit_bezugszeitraum, reihenfolge, eigene)
                        values (?, ?, ?, ?, ?, false, (select coalesce(max(reihenfolge), 0) + 1 from rolle), true)',
                [$schluessel, $bezeichnung, trim($beschreibung), $fachdaten, $nurLesend]);
        });

        return $schluessel;
    }

    /** Bezeichnung und Beschreibung einer eigenen Rolle ändern; die festen Rollen bleiben, wie Fundus sie liefert */
    public function rolleBeschreiben(int $userId, string $rolle, string $bezeichnung, string $beschreibung): void
    {
        $this->mussDuerfen($userId, now()->toDateString());
        if (! (bool) DB::table('rolle')->where('schluessel', $rolle)->value('eigene')) {
            throw new \DomainException('Nur eigene Rollen lassen sich umbenennen.');
        }
        if (trim($bezeichnung) === '' || trim($beschreibung) === '') {
            throw new \DomainException('Bitte Bezeichnung und Beschreibung angeben.');
        }
        DB::transaction(function () use ($rolle, $bezeichnung, $beschreibung): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Eigene Rolle umbenennen', 'rolle:'.$rolle);
            DB::update('update rolle set bezeichnung = ?, beschreibung = ? where schluessel = ?', [trim($bezeichnung), trim($beschreibung), $rolle]);
        });
    }

    /** Eine zweite Person setzt um: Jetzt erst gilt die Änderung. */
    public function umsetzen(int $userId, int $antragId): void
    {
        $this->mussDuerfen($userId, now()->toDateString());
        DB::transaction(function () use ($userId, $antragId): void {
            $a = $this->offenerAntrag($antragId);
            $this->mussAnderePersonSein($userId, $a);
            if ($a->ab < now()->toDateString()) {
                throw new \DomainException('Der Antrag galt ab '.Anzeige::datum($a->ab).'; dieser Tag ist vorbei. Bitte ablehnen und neu beantragen.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Rechte einer Rolle umsetzen', 'rolle:'.$a->rolle, $a->begruendung);
            $this->eintragen($a->rolle, $a->ab, self::liste($a->erteilen), self::liste($a->entziehen));
            DB::update("update rolle_recht_aenderung set entschieden_am = now(), entscheidung = 'umgesetzt', entschieden_von = ? where id = ?", [$userId, $antragId]);
        });
        $this->berechtigungen->vergessen();
    }

    public function ablehnen(int $userId, int $antragId, string $grund): void
    {
        $this->mussDuerfen($userId, now()->toDateString());
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund für die Ablehnung angeben.');
        }
        DB::transaction(function () use ($userId, $antragId, $grund): void {
            $a = $this->offenerAntrag($antragId);
            $this->mussAnderePersonSein($userId, $a);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Rechte einer Rolle ablehnen', 'rolle:'.$a->rolle, trim($grund));
            DB::update("update rolle_recht_aenderung set entschieden_am = now(), entscheidung = 'abgelehnt', entschieden_von = ?, ablehnungsgrund = ? where id = ?", [$userId, trim($grund), $antragId]);
        });
    }

    public function zurueckziehen(int $userId, int $antragId): void
    {
        DB::transaction(function () use ($userId, $antragId): void {
            $a = $this->offenerAntrag($antragId);
            if ((int) $a->beantragt_von !== $userId) {
                throw new \DomainException('Zurückziehen kann nur, wer den Antrag gestellt hat.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Rechte einer Rolle zurückziehen', 'rolle:'.$a->rolle);
            DB::update("update rolle_recht_aenderung set entschieden_am = now(), entscheidung = 'zurueckgezogen' where id = ?", [$antragId]);
        });
    }

    /**
     * Offene Anträge, neueste zuerst
     *
     * @return list<\stdClass> id, rolle, rolle_bezeichnung, ab, erteilen, entziehen (Bezeichnungen), begruendung, beantragt_von, wer
     */
    public function offene(): array
    {
        return array_values(array_map(function (\stdClass $a): \stdClass {
            $a->erteilen = self::liste($a->erteilen);
            $a->entziehen = self::liste($a->entziehen);

            return $a;
        }, DB::select(
            "select a.id, a.rolle, r.bezeichnung as rolle_bezeichnung, a.ab::text as ab, a.begruendung, a.beantragt_von, u.name as wer,
                    (select coalesce(array_agg(x.bezeichnung order by x.reihenfolge), '{}') from recht x where x.schluessel = any(a.erteilen))::text as erteilen,
                    (select coalesce(array_agg(x.bezeichnung order by x.reihenfolge), '{}') from recht x where x.schluessel = any(a.entziehen))::text as entziehen
               from rolle_recht_aenderung a join rolle r on r.schluessel = a.rolle join users u on u.id = a.beantragt_von
              where a.entschieden_am is null order by a.id desc")));
    }

    /** Offene Anträge, die diese Person entscheiden darf (nicht die eigenen; Arbeitsliste) */
    public function zuEntscheiden(int $userId): int
    {
        return DB::table('rolle_recht_aenderung')->whereNull('entschieden_am')->where('beantragt_von', '<>', $userId)->count();
    }

    /**
     * @param  list<string>  $erteilen
     * @param  list<string>  $entziehen
     */
    private function eintragen(string $rolle, string $ab, array $erteilen, array $entziehen): void
    {
        // Zeitreihe je Rolle und Recht: dazu = ab $ab offen gültig, weg = ab $ab beendet (Fachkonzept 5.3)
        foreach ($erteilen as $recht) {
            (new Zeitreihe('rolle_recht', ['rolle' => $rolle, 'recht' => $recht]))->fortschreiben($ab, [], Folgezustaende::Erhalten);
        }
        foreach ($entziehen as $recht) {
            (new Zeitreihe('rolle_recht', ['rolle' => $rolle, 'recht' => $recht]))->beenden($ab);
        }
    }

    /**
     * @param  list<string>  $rechte
     * @param  array<string, \stdClass>  $katalog
     */
    private function keineSpaetereAenderung(string $rolle, string $ab, array $rechte, array $katalog): void
    {
        $spaeter = DB::selectOne(
            'select recht, min(t)::text as ab from (
                 select recht, lower(gueltig) as t from rolle_recht where rolle = ? and recht = any(?::text[]) and lower(gueltig) > ?::date
                 union all
                 select recht, upper(gueltig) from rolle_recht where rolle = ? and recht = any(?::text[]) and upper(gueltig) > ?::date
             ) x group by recht order by 2 limit 1',
            [$rolle, self::feld($rechte), $ab, $rolle, self::feld($rechte), $ab],
        );
        if ($spaeter !== null) {
            throw new \DomainException('Für das Recht „'.($katalog[$spaeter->recht]->bezeichnung ?? $spaeter->recht).'“ ist ab '.Anzeige::datum($spaeter->ab)
                .' schon eine Änderung eingetragen. Bitte einen Tag ab dann wählen.');
        }
    }

    private function hatRolle(int $userId, string $rolle, string $heute, string $ab): bool
    {
        return DB::table('rolle_zuweisung')->where('user_id', $userId)->where('rolle', $rolle)->where('status', 'aktiv')
            ->whereRaw('gueltig && daterange(least(?::date, ?::date), null)', [$heute, $ab])->exists();
    }

    private function offenerAntrag(int $antragId): \stdClass
    {
        // FOR UPDATE: zwei Personen, die gleichzeitig umsetzen und ablehnen, kommen nacheinander dran
        $a = DB::selectOne('select id, rolle, ab::text as ab, erteilen::text as erteilen, entziehen::text as entziehen, begruendung, beantragt_von, entschieden_am
                from rolle_recht_aenderung where id = ? for update', [$antragId]) ?? throw new \DomainException('Den Antrag gibt es nicht.');
        if ($a->entschieden_am !== null) {
            throw new \DomainException('Der Antrag ist schon abgeschlossen.');
        }

        return $a;
    }

    private function mussAnderePersonSein(int $userId, \stdClass $antrag): void
    {
        if (! $this->freigaben->darfFreigeben((int) $antrag->beantragt_von, $userId)) {
            throw new \DomainException('Umsetzen oder ablehnen muss eine andere Person als die, die beantragt hat (Vier-Augen-Prinzip).');
        }
    }

    private function mussDuerfen(int $userId, string $heute): void
    {
        if (! $this->berechtigungen->darf($userId, Recht::BenutzerVerwalten, $heute)) {
            throw new \DomainException('Rechte ändern darf nur, wer Benutzerkonten und Rollen verwalten darf.');
        }
    }

    /** @param  list<string>  $werte  als PostgreSQL-Feld ('{a,b}'); Schlüssel sind ^[a-z_]+$, brauchen also keine Anführung */
    private static function feld(array $werte): string
    {
        return '{'.implode(',', $werte).'}';
    }

    /** @return list<string> */
    private static function liste(string $feld): array
    {
        $innen = trim($feld, '{}');

        return $innen === '' ? [] : array_map(fn (?string $w): string => trim((string) $w, '"'), str_getcsv($innen, ',', '"', ''));
    }
}
