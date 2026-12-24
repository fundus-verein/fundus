<?php

declare(strict_types=1);

namespace App\Adressen;

use App\Filament\Rueckmeldung;
use App\Filament\Seiten\Mitglieder\Adressabgleichliste;
use App\Jobs\AdressabgleichSchritt;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Massenabgleich aller Anschriften mit dem Adressverzeichnis (Fachkonzept 18.7 Nr. 2, E-55).
 *
 * Ablauf:
 *   starten()     legt einen Lauf zum Stichtag an (oder liefert den offenen weiter)
 *   regelmaessig() startet nachts selbst einen neuen Lauf, wenn der letzte länger her ist (Vereinsparameter)
 *   anstossen()   legt einen Schritt in die Warteschlange; der Lauf geht dann im Dienst „hintergrund“
 *                 weiter, auch wenn niemand die Seite offen hat (30.11.2026)
 *   schritt()     ein Schritt im Hintergrund: weiter(), danach gleich der nächste Schritt,
 *                 am Ende eine Rückmeldung an die Person, die den Lauf gestartet hat
 *   weiter()      prüft die nächsten Anschriften (je Schritt JE_SCHRITT), so bleibt jeder Job kurz
 *   uebernehmen() übernimmt einen Vorschlag als Korrektur der Anschrift (Begründung „Adressabgleich“)
 *   soLassen()    merkt sich, dass die Anschrift richtig ist; sie kommt erst wieder, wenn sie sich ändert
 *
 * Ein Umzug ist nie Ergebnis eines Abgleichs (18.7): Übernehmen berichtigt nur die Schreibweise
 * von Straße, PLZ und Ort des Zustands, der am Stichtag galt, für dessen ganzen Zeitraum.
 */
final class Massenabgleich
{
    /** So steht es als Begründung im Änderungsprotokoll. */
    public const BEGRUENDUNG = 'Adressabgleich';

    /** Anschriften je Schritt: Das Verzeichnis antwortet in Millisekunden, ein Schritt bleibt so bei wenigen Sekunden */
    public const JE_SCHRITT = 100;

    public function __construct(
        private readonly Adressabgleich $abgleich,
        private readonly Partnerverwaltung $verwaltung,
    ) {}

    /** Der offene Lauf, sonst der zuletzt abgeschlossene, sonst null. */
    public function aktuellerLauf(): ?\stdClass
    {
        return DB::selectOne('select * from adressabgleich_lauf order by abgeschlossen_am is null desc, id desc limit 1');
    }

    /**
     * Einen Lauf starten. Ist noch einer offen, geht ohne $neuBeginnen dieser weiter.
     *
     * Mit $neuBeginnen endet der offene Lauf vorzeitig, und ein frischer beginnt; die Liste zeigt
     * dann nur noch dessen Ergebnisse (19.11.2026). Gelöscht wird nichts:
     * Läufe und Ergebnisse sind geschützt, und „so lassen“ gilt im neuen Lauf weiter (18.7).
     *
     * @return int die ID des Laufs
     */
    public function starten(string $stichtag, int $userId, bool $neuBeginnen = false, Quelle $quelle = Quelle::Verwaltung): int
    {
        return DB::transaction(function () use ($stichtag, $userId, $neuBeginnen, $quelle): int {
            $offen = DB::selectOne('select id from adressabgleich_lauf where abgeschlossen_am is null for update');
            if ($offen !== null && ! $neuBeginnen) {
                return (int) $offen->id;
            }
            if ($offen !== null) {
                Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Adressabgleich vorzeitig beendet, neu begonnen');
                DB::update('update adressabgleich_lauf set abgeschlossen_am = now() where id = ?', [$offen->id]);
            }
            Kontext::vorgang(Aenderungsart::Ersterfassung, $quelle, $quelle === Quelle::System ? 'Adressabgleich regelmäßig starten' : 'Adressabgleich starten');
            $anzahl = (int) DB::scalar('select count(*) from anschrift_zustand where gueltig @> ?::date', [$stichtag]);

            return (int) DB::selectOne(
                'insert into adressabgleich_lauf (stichtag, anzahl, gestartet_von) values (?, ?, ?) returning id',
                [$stichtag, $anzahl, $userId],
            )->id;
        });
    }

    /**
     * Regelmäßiger Abgleich (18.7; 30.11.2026): Alle adresspruefung.abgleich_monate Monate (0 = nur von Hand)
     * startet der Zeitplan selbst einen neuen Lauf, damit Umbenennungen von Straßen und neue Tippfehler auffallen,
     * ohne dass jemand daran denken muss. Gestartet „im Namen“ der Person, die den letzten Lauf gestartet hat: Sie
     * bekommt die Fertig-Meldung, und gestartet_von ist Pflicht. Den ersten Lauf startet darum immer jemand von Hand.
     * Nichts passiert, solange ein Lauf offen ist oder die Adressprüfung nicht bereit ist.
     *
     * @return int|null die ID des neuen Laufs
     */
    public function regelmaessig(string $heute): ?int
    {
        $monate = (int) app(Vereinsparameter::class)->wert('adresspruefung.abgleich_monate', $heute);
        $letzter = $this->aktuellerLauf();
        if ($monate <= 0 || $letzter === null || $letzter->abgeschlossen_am === null || ! app(Adressverzeichnis::class)->bereit($heute)) {
            return null;
        }
        $faellig = date('Y-m-d', (int) strtotime(substr((string) $letzter->gestartet_am, 0, 10).' +'.$monate.' month'));
        if ($faellig > $heute) {
            return null;
        }
        $lauf = $this->starten($heute, (int) $letzter->gestartet_von, quelle: Quelle::System);
        $this->anstossen();

        return $lauf;
    }

    /**
     * Den offenen Lauf im Hintergrund weiterlaufen lassen. Tut nichts, wenn kein Lauf offen ist. Mehrfaches Anstoßen
     * schadet nicht: Es wartet höchstens ein Schritt (AdressabgleichSchritt ist eindeutig bis zum Start).
     */
    public function anstossen(): void
    {
        $lauf = $this->aktuellerLauf();
        if ($lauf === null || $lauf->abgeschlossen_am !== null) {
            return;
        }
        AdressabgleichSchritt::dispatch();
    }

    /**
     * Ein Schritt im Hintergrund (AdressabgleichSchritt).
     *
     * Die Sperre verhindert, dass zwei Arbeiter zugleich denselben Lauf prüfen; wer sie nicht bekommt, tut nichts,
     * weil der andere ohnehin den nächsten Schritt anlegt.
     */
    public function schritt(): void
    {
        // Den nächsten Schritt erst nach Freigabe der Sperre anlegen: Sonst fände ein schneller Arbeiter (oder die
        // synchrone Warteschlange in Tests) die Sperre noch belegt, und die Kette risse ab.
        $weiter = Cache::lock('adressabgleich.schritt', 600)->get(function (): bool {
            $lauf = $this->aktuellerLauf();
            if ($lauf === null || $lauf->abgeschlossen_am !== null) {
                return false;
            }
            // Stößt der Zeitplan an, steht kein Benutzer im Kontext: Das Änderungsprotokoll nennt dann die Person,
            // die den Lauf gestartet hat (der Arbeiter setzt den vorigen Stand nach dem Job zurück).
            if (Kontext::benutzerId() === null) {
                Kontext::benutzer((int) $lauf->gestartet_von);
            }

            if ($this->weiter((int) $lauf->id, self::JE_SCHRITT) > 0) {
                return true;
            }
            $this->fertigMelden($lauf);

            return false;
        });

        if ($weiter === true) {
            AdressabgleichSchritt::dispatch();
        }
    }

    /**
     * Zahlen eines Laufs für Fortschritt und Fertig-Meldung.
     *
     * „nicht gefunden“ zählt nur, was zu prüfen ist; „Hausnummer in OpenStreetMap unbekannt“ und „außerhalb“ (nur alte
     * Läufe mit Photon) stehen getrennt (Fundgrund::bittePruefen, 30.11.2026).
     *
     * @return array{geprueft: int, zu_klaeren: int, nicht_gefunden: int, hausnummer_unbekannt: int, ausserhalb: int}
     */
    public function zahlen(int $laufId): array
    {
        $z = DB::selectOne(
            "select count(*) as geprueft,
                    count(*) filter (where entscheidung is null and ergebnis in ('sicher_abweichend', 'unsicher')) as zu_klaeren,
                    count(*) filter (where entscheidung is null and ergebnis = 'nicht_gefunden'
                                       and (grund is null or grund not in ('ausserhalb', 'hausnummer_fehlt'))) as nicht_gefunden,
                    count(*) filter (where entscheidung is null and grund = 'hausnummer_fehlt') as hausnummer_unbekannt,
                    count(*) filter (where entscheidung is null and grund = 'ausserhalb') as ausserhalb
               from adressabgleich_ergebnis where adressabgleich_lauf_id = ?",
            [$laufId],
        );

        return ['geprueft' => (int) $z->geprueft, 'zu_klaeren' => (int) $z->zu_klaeren, 'nicht_gefunden' => (int) $z->nicht_gefunden,
            'hausnummer_unbekannt' => (int) $z->hausnummer_unbekannt, 'ausserhalb' => (int) $z->ausserhalb];
    }

    /** Fertig-Meldung nur an die Person, die den Lauf gestartet hat (30.11.2026). */
    private function fertigMelden(\stdClass $lauf): void
    {
        $z = $this->zahlen((int) $lauf->id);
        Rueckmeldung::fuer((int) $lauf->gestartet_von, 'Adressabgleich fertig',
            "{$z['geprueft']} Anschriften geprüft: {$z['zu_klaeren']} zu klären, {$z['nicht_gefunden']} nicht gefunden"
                .($z['hausnummer_unbekannt'] > 0 ? ", bei {$z['hausnummer_unbekannt']} kennt OpenStreetMap nur die Hausnummer nicht" : '')
                .($z['ausserhalb'] > 0 ? ", {$z['ausserhalb']} außerhalb des früheren Kartenauszugs" : '').'.',
            self::listenUrl());
    }

    private static function listenUrl(): string
    {
        return Adressabgleichliste::getUrl(panel: 'verwaltung');
    }

    /**
     * Die nächsten Anschriften des Laufs prüfen.
     *
     * @return int wie viele noch offen sind; 0 heißt: Lauf abgeschlossen
     */
    public function weiter(int $laufId, int $anzahl = self::JE_SCHRITT): int
    {
        $lauf = DB::selectOne('select * from adressabgleich_lauf where id = ?', [$laufId]);
        if ($lauf === null || $lauf->abgeschlossen_am !== null) {
            return 0;
        }

        $offen = fn (): array => DB::select(
            'select z.*, a.id as anker
               from anschrift_zustand z join anschrift a on a.id = z.anschrift_id
              where z.gueltig @> ?::date
                and not exists (select 1 from adressabgleich_ergebnis e where e.adressabgleich_lauf_id = ? and e.anschrift_id = a.id)
              order by a.id
              limit ?',
            [$lauf->stichtag, $laufId, $anzahl],
        );

        foreach ($offen() as $zustand) {
            $werte = self::werte($zustand);
            $fingerabdruck = self::fingerabdruck($werte);

            // „So lassen“ gilt, solange die Anschrift gleich bleibt: dann nicht erneut vorlegen.
            $frueher = DB::selectOne(
                "select * from adressabgleich_ergebnis
                  where anschrift_id = ? and fingerabdruck = ? and entscheidung = 'so_lassen'
                  order by id desc limit 1",
                [$zustand->anker, $fingerabdruck],
            );
            if ($frueher !== null) {
                $this->speichern($laufId, $zustand, $fingerabdruck, Abgleichergebnis::from($frueher->ergebnis), (int) $frueher->aehnlichkeit,
                    $frueher->vorschlaege, ['so_lassen', (int) $frueher->entschieden_von, $frueher->entschieden_am],
                    $frueher->grund === null ? null : Fundgrund::from($frueher->grund));

                continue;
            }

            // „Nicht gefunden“ trägt seinen Grund aus der Prüfung (30.11.2026)
            $pruefung = $this->abgleich->pruefen($werte, (string) $lauf->stichtag);
            $this->speichern($laufId, $zustand, $fingerabdruck, $pruefung->ergebnis, $pruefung->aehnlichkeit,
                self::vorschlaegeJson($pruefung),
                grund: $pruefung->grund);
        }

        $rest = (int) DB::scalar(
            'select count(*) from anschrift_zustand z
              where z.gueltig @> ?::date
                and not exists (select 1 from adressabgleich_ergebnis e where e.adressabgleich_lauf_id = ? and e.anschrift_id = z.anschrift_id)',
            [$lauf->stichtag, $laufId],
        );
        if ($rest === 0) {
            DB::transaction(function () use ($laufId): void {
                Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Adressabgleich abschließen');
                DB::update('update adressabgleich_lauf set abgeschlossen_am = now() where id = ?', [$laufId]);
            });
        }

        return $rest;
    }

    /**
     * Einen Vorschlag übernehmen: Straße, PLZ und Ort gelten ab heute, die Hausnummer bleibt. Die bisherige Schreibweise
     * endet gestern und bleibt im Verlauf sichtbar (Wunsch 20.11.2026, vorher eine Korrektur, die den alten Wert
     * nur im Änderungsprotokoll ließ). Schon erfasste spätere Anschriften (angekündigter Umzug) bleiben, wie sie sind.
     *
     * @param  int  $vorschlag  Nummer des Vorschlags (0 = bester)
     */
    public function uebernehmen(int $ergebnisId, int $vorschlag, int $userId): void
    {
        DB::transaction(function () use ($ergebnisId, $vorschlag, $userId): void {
            $ergebnis = $this->offenesErgebnis($ergebnisId);
            $felder = json_decode((string) $ergebnis->vorschlaege, true)[$vorschlag] ?? null;
            if (! is_array($felder)) {
                throw new \DomainException('Diesen Vorschlag gibt es nicht.');
            }

            $zustand = DB::selectOne('select * from anschrift_zustand where id = ?', [$ergebnis->anschrift_zustand_id]);
            if ($zustand === null || self::fingerabdruck(self::werte($zustand)) !== $ergebnis->fingerabdruck) {
                throw new \DomainException('Die Anschrift wurde seit dem Abgleich geändert. Bitte den Abgleich neu starten.');
            }

            $neu = array_intersect_key($felder, array_flip(['strasse', 'plz', 'ort']));
            $this->verwaltung->fortschreiben(Merkmalsgruppe::Anschrift, (int) $zustand->anschrift_id, now()->toDateString(), $neu,
                Folgezustaende::Erhalten, self::BEGRUENDUNG);

            $this->entscheiden($ergebnisId, 'uebernommen', $userId);
        });
    }

    public function soLassen(int $ergebnisId, int $userId): void
    {
        DB::transaction(function () use ($ergebnisId, $userId): void {
            $this->offenesErgebnis($ergebnisId);
            $this->entscheiden($ergebnisId, 'so_lassen', $userId);
        });
    }

    /**
     * Wie die Anschrift beim Abgleich aussah, als Prüfsumme der fachlichen Felder.
     *
     * @param  array<string, ?string>  $werte
     */
    public static function fingerabdruck(array $werte): string
    {
        return md5((string) json_encode(array_map(Adressabgleich::bereinigt(...), $werte), JSON_UNESCAPED_UNICODE));
    }

    /** @return array<string, ?string> */
    private static function werte(\stdClass $zustand): array
    {
        return [
            'strasse' => $zustand->strasse,
            'hausnummer' => $zustand->hausnummer,
            'plz' => $zustand->plz,
            'ort' => $zustand->ort,
            'land' => $zustand->land,
        ];
    }

    /**
     * Gespeicherte Vorschläge: alle Treffer mit eigener Ähnlichkeit, auch schwächere (Pruefergebnis::kandidaten), damit
     * der Regler der Abgleichliste die Vergleichsschärfe ohne neuen Lauf ändern kann (2.12.2026). Was der Lauf mit
     * den Schwellen am Stichtag bestimmt hat, steht weiter in „ergebnis“. Ohne Kandidaten (bestätigt, Hausnummer
     * unbekannt) die Vorschläge wie bisher.
     */
    private static function vorschlaegeJson(Pruefergebnis $pruefung): string
    {
        $liste = $pruefung->kandidaten !== []
            ? array_map(fn (array $k): array => [...$k[0]->felder(), 'aehnlichkeit' => $k[1]], $pruefung->kandidaten)
            : array_map(fn (Kartenanschrift $k): array => $k->felder(), $pruefung->vorschlaege);

        return (string) json_encode($liste, JSON_UNESCAPED_UNICODE);
    }

    private function offenesErgebnis(int $ergebnisId): \stdClass
    {
        $ergebnis = DB::selectOne('select * from adressabgleich_ergebnis where id = ? for update', [$ergebnisId]);
        if ($ergebnis === null) {
            throw new \DomainException('Dieses Ergebnis gibt es nicht.');
        }
        if ($ergebnis->entscheidung !== null) {
            throw new \DomainException('Über diese Anschrift ist schon entschieden.');
        }

        return $ergebnis;
    }

    private function entscheiden(int $ergebnisId, string $entscheidung, int $userId): void
    {
        Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Adressabgleich: '.($entscheidung === 'so_lassen' ? 'so lassen' : 'übernommen'));
        DB::update(
            'update adressabgleich_ergebnis set entscheidung = ?, entschieden_von = ?, entschieden_am = now() where id = ?',
            [$entscheidung, $userId, $ergebnisId],
        );
    }

    /** @param  array{0: string, 1: int, 2: string}|null  $entscheidung  übernommen von früher: Art, von, am */
    private function speichern(int $laufId, \stdClass $zustand, string $fingerabdruck, Abgleichergebnis $ergebnis, int $aehnlichkeit, string $vorschlaege,
        ?array $entscheidung = null, ?Fundgrund $grund = null): void
    {
        DB::transaction(function () use ($laufId, $zustand, $fingerabdruck, $ergebnis, $aehnlichkeit, $vorschlaege, $entscheidung, $grund): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Adressabgleich');
            DB::insert(
                'insert into adressabgleich_ergebnis
                    (adressabgleich_lauf_id, anschrift_id, anschrift_zustand_id, fingerabdruck, ergebnis, grund, aehnlichkeit, vorschlaege,
                     entscheidung, entschieden_von, entschieden_am)
                 values (?, ?, ?, ?, ?, ?, ?, ?::jsonb, ?, ?, ?)',
                [$laufId, $zustand->anker, $zustand->id, $fingerabdruck, $ergebnis->value, $grund?->value, $aehnlichkeit, $vorschlaege,
                    $entscheidung[0] ?? null, $entscheidung[1] ?? null, $entscheidung[2] ?? null],
            );
        });
    }
}
