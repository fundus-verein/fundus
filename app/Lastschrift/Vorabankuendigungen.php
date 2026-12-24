<?php

declare(strict_types=1);

namespace App\Lastschrift;

use App\Beitraege\Beitragslauf;
use App\Beitraege\Beitragsvereinbarungen;
use App\Kassenbuch\Betrag;
use App\Kommunikation\AndererWeg;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Kanalwahl;
use App\Kommunikation\Nachrichten;
use App\Kommunikation\Testmail;
use App\Kommunikation\Zustellweg;
use App\Models\User;
use App\Support\Anzeige;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Vorabankündigung der Lastschrift (Fachkonzept 8.3 Schritt 4, 5.4.4).
 *
 * Nach der Freigabe eines Laufs bekommt jeder Zahler eine Ankündigung, es sei denn, eine gültige
 * Dauerankündigung deckt den Lauf schon ab. Gültig ist sie, wenn sie die letzte Ankündigung des
 * Mandats vor diesem Lauf war und Betrag, Termin (gleicher Tag und Monat) und Bankverbindung
 * gleich geblieben sind (8.3: „neu nur bei Änderung“). Je Mandat zählt die Summe seiner Positionen
 * im Lauf, weil eine Familie mit einem Mandat für mehrere Kinder einen einzigen Betrag sieht.
 *
 * Versendet wird hier nichts. erzeugen() legt je Zahler die Nachricht aus der Vorlage an (Kommunikations-
 * Kern), die der Versand verschickt. offen() liefert je Mandat den Zustellweg (Kanalwahl, Zweck
 * „vorabankuendigung“) und die Werte der Platzhalter für die Vorlage; vermerken() hält fest, was
 * angekündigt wurde, mit dem Text als Momentaufnahme. Den Versand übernimmt der Kommunikations-Kern.
 */
final class Vorabankuendigungen
{
    public const string ZWECK = 'vorabankuendigung';

    public function __construct(
        private readonly Kanalwahl $kanalwahl,
        private readonly Vereinsparameter $parameter,
        private readonly Nachrichten $nachrichten,
    ) {}

    /**
     * Mandate des Laufs, die noch eine Ankündigung brauchen.
     *
     * @return list<array{sepa_mandat_id: int, partner_id: int, kontoinhaber: string, mandatsreferenz: string, betrag: string,
     *     bankverbindung_id: int, art: 'einzeln'|'dauer', grund: string, zustellweg: Zustellweg, werte: array<string, string>}>
     */
    public function offen(int $laufId, ?string $tag = null): array
    {
        $lauf = $this->lauf($laufId);
        $tag ??= now()->toDateString();
        $dauer = (bool) $this->parameter->wert('lastschrift.dauerankuendigung', $lauf->faelligkeit);

        $offen = [];
        $mandate = $this->mandate($laufId);
        $this->kanalwahl->vorladen(array_map(fn (\stdClass $m): int => (int) $m->partner_id, $mandate), $tag);
        foreach ($mandate as $m) {
            $grund = $this->grund($m, $lauf);
            if ($grund === null) {
                continue;
            }
            $art = $dauer ? 'dauer' : 'einzeln';
            $offen[] = [
                'sepa_mandat_id' => (int) $m->sepa_mandat_id, 'partner_id' => (int) $m->partner_id,
                'kontoinhaber' => (string) $m->kontoinhaber, 'mandatsreferenz' => (string) $m->mandatsreferenz,
                'betrag' => (string) $m->betrag, 'bankverbindung_id' => (int) $m->bankverbindung_id,
                'art' => $art, 'grund' => $grund,
                'zustellweg' => $this->kanalwahl->fuer((int) $m->partner_id, self::ZWECK, $tag),
                'werte' => [
                    'glaeubiger_id' => (string) $lauf->glaeubiger_id,
                    'mandatsreferenz' => (string) $m->mandatsreferenz,
                    'iban_gekuerzt' => self::gekuerzt((string) Iban::entschluesseln($m->iban_verschluesselt)),
                    'kontoinhaber' => (string) $m->kontoinhaber,
                    // Mandatsänderung (8.2): die bisherige Referenz nur in der ersten Ankündigung danach, sonst leer
                    'bisherige_mandatsreferenz' => $m->bisherige_mandatsreferenz !== null && $m->vorher_art === null
                        ? (string) $m->bisherige_mandatsreferenz : '',
                ] + self::einzugswerte((string) $m->betrag, (string) $lauf->faelligkeit, $art === 'dauer'),
            ];
        }

        return $offen;
    }

    /**
     * Zahlen für die Lastschriftseite und die Arbeitsliste.
     *
     * @return array{mandate: int, offen: int, im_ausgang: int, angekuendigt: int, durch_dauer: int, spaetestens: string, zu_spaet: bool}
     */
    public function stand(int $laufId, ?string $tag = null): array
    {
        $lauf = $this->lauf($laufId);
        $tag ??= now()->toDateString();
        $mandate = $this->mandate($laufId);
        $offen = $imAusgang = $angekuendigt = $dauer = 0;
        foreach ($mandate as $m) {
            $grund = $this->grund($m, $lauf);
            match (true) {
                $grund !== null => $offen++,
                $m->hier !== null && ! (bool) $m->hier_freigegeben => $imAusgang++,
                $m->hier !== null => $angekuendigt++,
                default => $dauer++,
            };
        }
        $spaetestens = $this->spaetestens($lauf->faelligkeit);

        return ['mandate' => count($mandate), 'offen' => $offen, 'im_ausgang' => $imAusgang, 'angekuendigt' => $angekuendigt, 'durch_dauer' => $dauer,
            'spaetestens' => $spaetestens, 'zu_spaet' => $offen + $imAusgang > 0 && $tag > $spaetestens];
    }

    /**
     * Hält die Ankündigung fest, nachdem sie versendet ist.
     *
     * @param  array<int, string>  $texte  Text je Mandat (sepa_mandat_id => fertiger Text)
     * @return int Anzahl vermerkter Ankündigungen
     */
    public function vermerken(int $userId, int $laufId, array $texte, ?string $tag = null, ?string $kommentar = null): int
    {
        $tag ??= now()->toDateString();

        return DB::transaction(function () use ($userId, $laufId, $texte, $tag, $kommentar): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Vorabankündigung vermerken', "Lastschriftlauf {$laufId}", $kommentar);
            $lauf = $this->lauf($laufId);
            $offen = [];
            foreach ($this->offen($laufId, $tag) as $o) {
                $offen[$o['sepa_mandat_id']] = $o;
            }
            $anzahl = 0;
            foreach ($texte as $mandat => $text) {
                $o = $offen[$mandat] ?? throw new \DomainException("Mandat {$mandat} braucht in diesem Lauf keine Vorabankündigung (mehr).");
                $weg = $o['zustellweg'];
                if (! $weg->wirdVersendet()) {
                    throw new \DomainException("Mandat {$o['mandatsreferenz']}: keine Ankündigung möglich ({$weg->ausgeschlossen}).");
                }
                $this->eintragen($userId, $lauf, $o, $text, null, $tag);
                $anzahl++;
            }

            return $anzahl;
        });
    }

    /**
     * Vorabankündigung „anders erledigt“ (23.11.2026): Die Kasse hat den Zahler persönlich, am Telefon oder per
     * eigener E-Mail informiert. Vermerkt wird wie bei jeder Ankündigung (Betrag, Termin, Bankverbindung, Art laut
     * Vereinsparameter), mit Kanal „anders“, dem Weg als Ziel und einem festen Satz als Text. Danach ist der Zahler
     * angekündigt; eine Dauerankündigung trägt so wie sonst auch in die Folgejahre.
     *
     * @param  list<int>  $mandate  sepa_mandat_id der Zahler; schon angekündigte werden übersprungen
     * @return int Anzahl vermerkter Ankündigungen
     */
    public function andersVermerken(int $userId, int $laufId, array $mandate, AndererWeg $weg, ?string $tag = null, ?string $kommentar = null): int
    {
        $tag ??= now()->toDateString();

        return DB::transaction(function () use ($userId, $laufId, $mandate, $weg, $tag, $kommentar): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Vorabankündigung anders erledigt', "Lastschriftlauf {$laufId}", $kommentar);
            $lauf = $this->lauf($laufId);
            $anzahl = 0;
            foreach ($this->offen($laufId, $tag) as $o) {
                if (! in_array($o['sepa_mandat_id'], $mandate, true)) {
                    continue;
                }
                $text = sprintf('Vorabankündigung %s (nicht über Fundus): %s am %s, Mandat %s.', $weg->bezeichnung(),
                    $o['werte']['betrag'], $o['werte']['faelligkeit'], $o['mandatsreferenz']);
                DB::table('vorabankuendigung')->insert([
                    'lastschriftlauf_id' => $lauf->id, 'sepa_mandat_id' => $o['sepa_mandat_id'], 'bankverbindung_id' => $o['bankverbindung_id'],
                    'art' => $o['art'], 'betrag' => $o['betrag'], 'termin' => $lauf->faelligkeit, 'angekuendigt_am' => $tag,
                    'kanal' => 'anders', 'ziel' => $weg->bezeichnung(), 'nachricht' => $text, 'vermerkt_von' => $userId,
                ]);
                $anzahl++;
            }

            return $anzahl;
        });
    }

    /**
     * Testmail an die eigene Adresse (19.11.2026): die Vorabankündigung des ersten noch offenen Zahlers, so wie
     * sie hinausginge. Ohne offenen Zahler mit Beispielwerten. Erzeugt und vermerkt nichts.
     *
     * @return array{ok: bool, text: string}
     */
    public function testmail(User $an, int $laufId, int $vorlageId): array
    {
        $erster = $this->offen($laufId)[0] ?? null;

        return $erster === null
            ? app(Testmail::class)->ausVorlage($an, $vorlageId)
            : app(Testmail::class)->ausVorlage($an, $vorlageId, $erster['partner_id'], $erster['werte']);
    }

    /**
     * Erzeugt je offenem Mandat die Nachricht aus der Vorlage des Kanals (Kommunikations-Kern, 5.4.8)
     * und vermerkt die Ankündigung mit Verweis darauf. E-Mails verschickt danach der Versand über die
     * Warteschlange, Briefe kommen in den Briefstapel. Wer nicht erreichbar ist oder für wessen Kanal
     * keine Vorlage gewählt ist, wird übersprungen und bleibt offen.
     *
     * @param  array{email?: int|null, brief?: int|null}  $vorlagen  Vorlage-ID je Kanal (Zweck „vorabankuendigung“)
     * @return array{erzeugt: int, uebersprungen: list<string>}
     */
    public function erzeugen(int $userId, int $laufId, array $vorlagen, ?string $tag = null): array
    {
        $tag ??= now()->toDateString();

        return DB::transaction(function () use ($userId, $laufId, $vorlagen, $tag): array {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Vorabankündigungen erzeugen', "Lastschriftlauf {$laufId}");
            $lauf = $this->lauf($laufId);
            $erzeugt = 0;
            $uebersprungen = [];
            foreach ($this->offen($laufId, $tag) as $o) {
                $weg = $o['zustellweg'];
                $nachricht = $weg->wirdVersendet()
                    ? $this->nachrichten->erzeugen($o['partner_id'], self::ZWECK, $vorlagen, $tag, $o['werte'], $weg)
                    : null;
                if ($nachricht === null) {
                    $uebersprungen[] = $o['mandatsreferenz'].' ('.$o['kontoinhaber'].'): '.match (true) {
                        ! $weg->wirdVersendet() => (string) $weg->ausgeschlossen,
                        $weg->kanal === 'portal' => 'Portal, dafür gibt es noch keinen Versand',
                        default => 'keine Vorlage für '.($weg->kanal === 'email' ? 'E-Mail' : 'Brief').' gewählt',
                    };

                    continue;
                }
                // Der Wortlaut steht an der Nachricht; angekündigt ist erst, was im Ausgang freigegeben ist (25.11.2026)
                $this->eintragen($userId, $lauf, $o, null, $nachricht, $tag);
                app(Ausgang::class)->ablegen($nachricht, $userId);
                $erzeugt++;
            }

            return ['erzeugt' => $erzeugt, 'uebersprungen' => $uebersprungen];
        });
    }

    /**
     * Freigegebene, noch nicht eingereichte Läufe mit offenen Ankündigungen, ältester Termin zuerst.
     *
     * @return array<int, int> Lauf => Anzahl offener Mandate
     */
    public function offeneLaeufe(): array
    {
        $laeufe = [];
        foreach (DB::select("select l.id from lastschriftlauf l where lastschriftlauf_status(l.id) in ('freigegeben', 'datei_erzeugt') order by l.faelligkeit, l.id") as $l) {
            $offen = $this->stand((int) $l->id)['offen'];
            if ($offen > 0) {
                $laeufe[(int) $l->id] = $offen;
            }
        }

        return $laeufe;
    }

    /**
     * Dauerankündigung ohne Lauf (20.11.2026): die Mandatsbestätigung bei der Aufnahme nennt Betrag
     * und Termin und gilt für spätere Läufe wie eine Dauerankündigung aus einem Lauf (siehe grund()).
     * Läuft in der Transaktion des Aufrufers (App\Mitglieder\Aufnahme).
     */
    public function ohneLaufVermerken(int $userId, int $mandatId, int $bankverbindungId, string $betrag, string $termin,
        Zustellweg $weg, int $nachrichtId, string $tag): void
    {
        DB::table('vorabankuendigung')->insert([
            'lastschriftlauf_id' => null, 'sepa_mandat_id' => $mandatId, 'bankverbindung_id' => $bankverbindungId,
            'art' => 'dauer', 'betrag' => $betrag, 'termin' => $termin, 'angekuendigt_am' => $tag,
            'kanal' => $weg->kanal, 'ziel' => $weg->kanal === 'portal' ? null : ($weg->email ?? $weg->anschrift),
            'nachricht' => null, 'nachricht_id' => $nachrichtId, 'vermerkt_von' => $userId,
        ]);
    }

    /** Wege einer Ankündigung für die Korrektur: Kanal => Bezeichnung (Fachkonzept 8.3) */
    public const array KANAELE = ['email' => 'E-Mail', 'brief' => 'Brief', 'portal' => 'Portal', 'anders' => 'auf anderem Weg'];

    /**
     * Datum und Weg einer Vorabankündigung korrigieren (27.11.2026), z. B. wenn sie schon am Tag der Unterschrift auf
     * dem Aufnahmeformular stand oder telefonisch statt per Brief ging. Die Ankündigung bleibt, wie sie vermerkt wurde;
     * die Korrektur ist eine eigene Zeile mit Begründung, und es gilt die jüngste. $ziel: Adresse bei E-Mail und Brief,
     * bei „anders“ der Weg (AndererWeg), beim Portal leer.
     */
    public function korrigieren(int $userId, int $id, string $angekuendigtAm, string $kanal, ?string $ziel, string $begruendung): void
    {
        if (trim($begruendung) === '') {
            throw new \DomainException('Bitte begründen, was falsch erfasst war.');
        }
        if (! array_key_exists($kanal, self::KANAELE)) {
            throw new \DomainException('Unbekannter Weg der Ankündigung.');
        }
        $ziel = $kanal === 'portal' ? null : trim((string) $ziel);
        if ($ziel === '') {
            throw new \DomainException($kanal === 'anders' ? 'Bitte angeben, auf welchem Weg angekündigt wurde.' : 'Bitte angeben, an welche Adresse angekündigt wurde.');
        }
        DB::transaction(function () use ($userId, $id, $angekuendigtAm, $kanal, $ziel, $begruendung): void {
            $v = DB::table('vorabankuendigung as v')->join('sepa_mandat as m', 'm.id', '=', 'v.sepa_mandat_id')->where('v.id', $id)
                ->first(['m.mandatsreferenz']) ?? throw new \DomainException('Diese Vorabankündigung gibt es nicht.');
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Vorabankündigung korrigieren', 'mandat:'.$v->mandatsreferenz, trim($begruendung));
            DB::table('vorabankuendigung_aenderung')->insert(['vorabankuendigung_id' => $id, 'angekuendigt_am' => $angekuendigtAm, 'kanal' => $kanal,
                'ziel' => $ziel, 'begruendung' => trim($begruendung), 'geaendert_von' => $userId]);
        });
    }

    /**
     * Stand der Ankündigung eines Mandats für die Partneransicht (21.11.2026): die letzte Ankündigung und ob
     * der nächste Beitragseinzug sie braucht. Es zählt dieselbe Regel wie im Lauf (grund()): neu nur bei Änderung von
     * Betrag, Termin (Tag und Monat) oder Bankverbindung. Erwartet wird der Jahresbeitrag aller Vereinbarungen, die
     * am nächsten Fälligkeitstag mit diesem Mandat jährlich per Lastschrift zahlen. Zahlt keine darüber, oder eine
     * nicht jährlich, gibt es keinen Hinweis: Dann entscheidet der Lauf mit seinen Positionen.
     *
     * @return array{letzte: ?\stdClass, im_ausgang: bool, naechster_termin: ?string, betrag: ?string, hinweis: ?string, altsystem?: array{betrag: string, bankverbindung_id: int}|null}
     */
    public function standFuerMandat(int $mandatId, ?string $heute = null): array
    {
        $heute ??= now()->toDateString();
        $letzte = DB::selectOne(
            'select v.id, v.art, v.betrag::text as betrag, v.termin::text as termin,
                    -- Eine Korrektur (vorabankuendigung_aenderung) gilt vor dem vermerkten Wert, die jüngste zuerst
                    coalesce(k.angekuendigt_am, greatest(v.angekuendigt_am, (select a.entschieden_am::date from nachricht_ausgang a where a.nachricht_id = v.nachricht_id)))::text as angekuendigt_am,
                    coalesce(k.kanal, v.kanal) as kanal, case when k.id is null then v.ziel else k.ziel end as ziel, k.id is not null as korrigiert,
                    v.bankverbindung_id, v.lastschriftlauf_id, (v.nachricht_id is null or nachricht_freigegeben(v.nachricht_id)) as freigegeben
               from vorabankuendigung v
               left join lateral (select k.* from vorabankuendigung_aenderung k where k.vorabankuendigung_id = v.id order by k.id desc limit 1) k on true
              where v.sepa_mandat_id = ? and (v.nachricht_id is null or not nachricht_verworfen(v.nachricht_id)) order by coalesce(k.angekuendigt_am, v.angekuendigt_am) desc, v.id desc limit 1',
            [$mandatId],
        );
        $stand = ['letzte' => $letzte, 'im_ausgang' => $letzte !== null && ! (bool) $letzte->freigegeben, 'naechster_termin' => null, 'betrag' => null, 'hinweis' => null];

        $mandat = DB::table('sepa_mandat')->where('id', $mandatId)->first(['zweck', 'bisherige_mandatsreferenz']);
        if ($mandat === null || $mandat->zweck !== 'beitrag') {
            return $stand;
        }
        $termin = $this->naechsterBeitragstermin($heute);
        $einzug = $this->beitragseinzug($mandatId, $termin);
        if ($einzug === null) {
            return $stand;
        }
        ['betrag' => $betrag, 'bankverbindung_id' => $bankverbindungId] = $einzug;

        // Wie im Lauf (mandate()): die letzte Ankündigung bis zum Termin, die der Zahler bekommen hat (freigegeben)
        $vorher = DB::selectOne(
            'select v.art, v.betrag::text as betrag, v.termin::text as termin, v.bankverbindung_id from vorabankuendigung v
              where v.sepa_mandat_id = ? and v.termin <= ?::date and (v.nachricht_id is null or nachricht_freigegeben(v.nachricht_id))
              order by v.termin desc, v.id desc limit 1',
            [$mandatId, $termin],
        );
        $grund = $this->grund((object) [
            'hier' => null, 'sepa_mandat_id' => $mandatId, 'betrag' => $betrag, 'bankverbindung_id' => $bankverbindungId,
            'bisherige_mandatsreferenz' => $mandat->bisherige_mandatsreferenz,
            'vorher_art' => $vorher?->art, 'vorher_betrag' => $vorher?->betrag, 'vorher_bankverbindung_id' => $vorher?->bankverbindung_id, 'vorher_termin' => $vorher?->termin,
        ], (object) ['faelligkeit' => $termin]);

        return ['naechster_termin' => $termin, 'betrag' => $betrag, 'hinweis' => $grund,
            'altsystem' => $vorher === null ? $this->altsystem($mandatId) : null] + $stand;
    }

    /** @var array<int, array{betrag: string, bankverbindung_id: int}|null> */
    private array $altsystem = [];

    /**
     * Dauerankündigung aus dem Altsystem (21.11.2026, Fachkonzept 6.5, 8.2): Ein übernommenes Mandat, das im
     * Altsystem genutzt wurde (uebernahme_genutzt), gilt als dauerhaft angekündigt, mit dem übernommenen Jahresbeitrag
     * (Summe der Vereinbarungen in ihrem ersten Zustand mit diesem Mandat) und dem Konto des ersten Mandatszustands.
     * Ein Mandat mit neuer Referenz (ergänzt, doppelte Referenz) zählt nicht: Die Referenz kannte der Zahler noch nicht,
     * dafür ist die Mitteilung zur Übernahme da.
     *
     * @return array{betrag: string, bankverbindung_id: int}|null
     */
    public function altsystem(int $mandatId): ?array
    {
        if (array_key_exists($mandatId, $this->altsystem)) {
            return $this->altsystem[$mandatId];
        }
        $genutzt = DB::table('sepa_mandat')->where('id', $mandatId)->value('uebernahme_genutzt');
        $konto = DB::table('sepa_mandat_zustand')->where('sepa_mandat_id', $mandatId)->orderByRaw('lower(gueltig)')->value('bankverbindung_id');
        if ($genutzt !== true || $konto === null) {
            return $this->altsystem[$mandatId] = null;
        }
        $summe = 0;
        $erste = DB::select(
            "select distinct on (beitragsvereinbarung_id) beitragsvereinbarung_id as id, lower(gueltig)::text as ab
               from beitragsvereinbarung_zustand where sepa_mandat_id = ? and zahlweise = 'lastschrift'
              order by beitragsvereinbarung_id, lower(gueltig)",
            [$mandatId],
        );
        foreach ($erste as $v) {
            $jahresbetrag = app(Beitragsvereinbarungen::class)->jahresbetragAm((int) $v->id, (string) $v->ab);
            $summe += $jahresbetrag === null ? 0 : Betrag::cent($jahresbetrag);
        }

        return $this->altsystem[$mandatId] = $summe > 0 ? ['betrag' => Betrag::euro($summe), 'bankverbindung_id' => (int) $konto] : null;
    }

    /**
     * Was am Termin über ein Beitragsmandat jährlich eingezogen wird: Summe der Jahresbeiträge aller Vereinbarungen, die
     * dann per Lastschrift mit diesem Mandat zahlen, und die Bankverbindung des Mandats. Null, wenn das Mandat dann nicht
     * aktiv ist, keine Vereinbarung darüber zahlt, eine nicht jährlich zahlt oder der Betrag 0 ist; dann kündigt der Lauf
     * mit seinen Positionen selbst an.
     *
     * @return array{betrag: string, bankverbindung_id: int}|null
     */
    public function beitragseinzug(int $mandatId, string $termin): ?array
    {
        $zustand = DB::table('sepa_mandat_zustand')->where('sepa_mandat_id', $mandatId)->whereRaw('gueltig @> ?::date', [$termin])->first(['status', 'bankverbindung_id']);
        $zahlend = DB::select(
            "select v.beitragsvereinbarung_id as id, v.rhythmus from beitragsvereinbarung_zustand v
              where v.sepa_mandat_id = ? and v.zahlweise = 'lastschrift' and v.gueltig @> ?::date",
            [$mandatId, $termin],
        );
        if ($zustand === null || $zustand->status !== 'aktiv' || $zahlend === [] || array_filter($zahlend, fn (\stdClass $v): bool => $v->rhythmus !== 'jaehrlich') !== []) {
            return null;
        }
        // Betrag wie im Beitragslauf: am Beginn des Beitragsjahres (bei späterem Beginn am Termin) oder, je nach
        // beitrag.stichtag, am Termin; sonst nennte der Hinweis einen Betrag, den der Lauf nicht einzieht
        $jahr = (int) substr($termin, 0, 4);
        $lauf = app(Beitragslauf::class);
        $von = $lauf->zeitraum($jahr)[0]->toDateString() > $termin ? $lauf->zeitraum($jahr - 1)[0]->toDateString() : $lauf->zeitraum($jahr)[0]->toDateString();
        // Rechnet der Lauf mit dem Stand am Fälligkeitstag (beitrag.stichtag), dann auch hier
        if ($this->parameter->wert('beitrag.stichtag', $von) === 'faelligkeit') {
            $von = $termin;
        }
        $summe = 0;
        foreach ($zahlend as $v) {
            $jahresbetrag = app(Beitragsvereinbarungen::class)->jahresbetragAm((int) $v->id, $von) ?? app(Beitragsvereinbarungen::class)->jahresbetragAm((int) $v->id, $termin);
            $summe += $jahresbetrag === null ? 0 : Betrag::cent($jahresbetrag);
        }

        return $summe > 0 ? ['betrag' => Betrag::euro($summe), 'bankverbindung_id' => (int) $zustand->bankverbindung_id] : null;
    }

    /**
     * Nächster regulärer Fälligkeitstag des Jahresbeitrags am oder nach dem Tag (Beginn des Geschäftsjahres plus
     * beitrag.faelligkeit_monate, beim Beispielverein der 01.12.).
     */
    public function naechsterBeitragstermin(string $fruehestens): string
    {
        $lauf = app(Beitragslauf::class);
        for ($jahr = (int) substr($fruehestens, 0, 4) - 1; ; $jahr++) {
            [$von] = $lauf->zeitraum($jahr);
            $monate = (int) ($this->parameter->wert('beitrag.faelligkeit_monate', $von->toDateString()) ?? 0);
            $faellig = $von->addMonths(min($monate, 11))->toDateString();
            if ($faellig >= $fruehestens) {
                return $faellig;
            }
        }
    }

    /**
     * Werte des Einzugs für die Platzhalter einer Vorlage (Fachkonzept 11.3; 23.11.2026: Platzhalter liefern nur
     * Werte, den Satz schreibt die Vorlage). Ohne Betrag oder Termin sind die Werte leer, damit die Vorlage mit
     * {{#wenn betrag}} bzw. {{#wenn dauerankuendigung}} den passenden Satz wählen kann.
     *
     * @return array{betrag: string, faelligkeit: string, faelligkeit_jaehrlich: string, dauerankuendigung: string}
     */
    public static function einzugswerte(?string $betrag, ?string $termin, bool $dauer): array
    {
        return [
            'betrag' => $betrag === null ? '' : self::euroText($betrag),
            'faelligkeit' => $termin === null ? '' : self::datum($termin),
            'faelligkeit_jaehrlich' => $termin === null ? '' : self::datum($termin, 'd.m.'),
            'dauerankuendigung' => $dauer ? 'ja' : '',
        ];
    }

    /**
     * Leere Einzugswerte: kein Einzug angekündigt
     *
     * @return array{betrag: string, faelligkeit: string, faelligkeit_jaehrlich: string, dauerankuendigung: string}
     */
    public static function keinEinzug(): array
    {
        return self::einzugswerte(null, null, false);
    }

    /** „DE89 **** 3000“, wie im Platzhalter iban_gekuerzt beschrieben */
    public static function ibanGekuerzt(string $iban): string
    {
        return self::gekuerzt($iban);
    }

    public static function euroText(string $betrag): string
    {
        return Anzeige::euro($betrag);
    }

    /** @param  array{sepa_mandat_id: int, bankverbindung_id: int, art: string, betrag: string, zustellweg: Zustellweg}  $o */
    private function eintragen(int $userId, \stdClass $lauf, array $o, ?string $text, ?int $nachricht, string $tag): void
    {
        $weg = $o['zustellweg'];
        DB::table('vorabankuendigung')->insert([
            'lastschriftlauf_id' => $lauf->id, 'sepa_mandat_id' => $o['sepa_mandat_id'], 'bankverbindung_id' => $o['bankverbindung_id'],
            'art' => $o['art'], 'betrag' => $o['betrag'], 'termin' => $lauf->faelligkeit, 'angekuendigt_am' => $tag,
            'kanal' => $weg->kanal, 'ziel' => $weg->kanal === 'portal' ? null : ($weg->email ?? $weg->anschrift),
            'nachricht' => $text, 'nachricht_id' => $nachricht, 'vermerkt_von' => $userId,
        ]);
    }

    /** Letzter Tag, an dem die Ankündigung mit dem Vorlauf noch rechtzeitig ist. */
    public function spaetestens(string $faelligkeit): string
    {
        $tage = (int) $this->parameter->wert('lastschrift.vorabankuendigung_vorlauf_tage', $faelligkeit);

        return CarbonImmutable::parse($faelligkeit)->subDays($tage)->toDateString();
    }

    /** Warum das Mandat neu angekündigt werden muss, oder null, wenn es abgedeckt ist. */
    private function grund(\stdClass $m, \stdClass $lauf): ?string
    {
        if ($m->hier !== null) {
            return null;
        }
        // Im Altsystem genutztes Mandat ohne Ankündigung aus Fundus: Die Dauerankündigung des Altsystems gilt weiter, mit
        // dem übernommenen Jahresbeitrag, dem Konto aus der Übernahme und dem üblichen Termin (21.11.2026, 6.5)
        if ($m->vorher_art === null && isset($m->sepa_mandat_id) && ($alt = $this->altsystem((int) $m->sepa_mandat_id)) !== null) {
            $m = (object) (['vorher_art' => 'dauer', 'vorher_betrag' => $alt['betrag'], 'vorher_bankverbindung_id' => $alt['bankverbindung_id'],
                'vorher_termin' => $lauf->faelligkeit] + (array) $m);
        }
        if ($m->vorher_art === null) {
            return $m->bisherige_mandatsreferenz !== null ? "Mandatsänderung, erste Ankündigung (bisher {$m->bisherige_mandatsreferenz})" : 'erste Ankündigung';
        }
        if (! (bool) $this->parameter->wert('lastschrift.dauerankuendigung', $lauf->faelligkeit)) {
            return 'Einzelankündigung';
        }

        return match (true) {
            $m->vorher_art !== 'dauer' => 'zuletzt einzeln angekündigt',
            (string) $m->vorher_betrag !== (string) $m->betrag => 'Betrag geändert (bisher '.Anzeige::euro((string) $m->vorher_betrag).')',
            (int) $m->vorher_bankverbindung_id !== (int) $m->bankverbindung_id => 'Bankverbindung geändert',
            substr((string) $m->vorher_termin, 5) !== substr($lauf->faelligkeit, 5) => 'Termin geändert (bisher '.self::datum((string) $m->vorher_termin, 'd.m.').')',
            default => null,
        };
    }

    /**
     * Mandate des Laufs mit Summe der bindenden Positionen, Bankverbindung am Termin, der
     * Ankündigung in diesem Lauf und der letzten Ankündigung aus einem früheren Lauf.
     *
     * @return list<\stdClass>
     */
    private function mandate(int $laufId): array
    {
        return array_values(DB::select(
            'with m as (
                select p.sepa_mandat_id, min(p.mandatsreferenz) as mandatsreferenz, min(p.iban_verschluesselt) as iban_verschluesselt, min(p.kontoinhaber) as kontoinhaber,
                       sum(p.betrag) as betrag
                  from lastschriftlauf_position p
                 where p.lastschriftlauf_id = ? and lastschriftposition_bindet(p.id)
                 group by p.sepa_mandat_id
             )
             select m.sepa_mandat_id, m.mandatsreferenz, m.iban_verschluesselt, m.kontoinhaber, m.betrag::text as betrag, sm.partner_id, sm.bisherige_mandatsreferenz,
                    z.bankverbindung_id,
                    h.id as hier, h.freigegeben as hier_freigegeben,
                    v.art as vorher_art, v.betrag::text as vorher_betrag, v.bankverbindung_id as vorher_bankverbindung_id, v.termin::text as vorher_termin
               from m
               join lastschriftlauf l on l.id = ?
               join sepa_mandat sm on sm.id = m.sepa_mandat_id
               join sepa_mandat_zustand z on z.sepa_mandat_id = m.sepa_mandat_id and z.gueltig @> l.faelligkeit
               -- Im Ausgang Verworfenes zählt nicht: Dann ist das Mandat wieder offen
               left join lateral (select h.id, h.nachricht_id is null or nachricht_freigegeben(h.nachricht_id) as freigegeben from vorabankuendigung h
                                   where h.lastschriftlauf_id = l.id and h.sepa_mandat_id = m.sepa_mandat_id
                                     and (h.nachricht_id is null or not nachricht_verworfen(h.nachricht_id))
                                   order by h.id desc limit 1) h on true
               left join lateral (select v.* from vorabankuendigung v
                                   where v.sepa_mandat_id = m.sepa_mandat_id and v.lastschriftlauf_id is distinct from l.id and v.termin <= l.faelligkeit
                                     -- Eine Begrüßung, die noch im Ausgang liegt oder verworfen wurde, hat niemand bekommen
                                     and (v.nachricht_id is null or nachricht_freigegeben(v.nachricht_id))
                                   order by v.termin desc, v.id desc limit 1) v on true
              order by m.mandatsreferenz',
            [$laufId, $laufId],
        ));
    }

    /** „DE89 **** 3000“, wie im Platzhalter iban_gekuerzt beschrieben */
    private static function gekuerzt(string $iban): string
    {
        return substr($iban, 0, 4).' **** '.substr($iban, -4);
    }

    private function lauf(int $laufId): \stdClass
    {
        $lauf = DB::selectOne('select l.id, l.faelligkeit::text as faelligkeit, l.glaeubiger_id from lastschriftlauf l where l.id = ?', [$laufId])
            ?? throw new \DomainException("Lastschriftlauf {$laufId} gibt es nicht.");
        $lauf->faelligkeit = (string) $lauf->faelligkeit;

        return $lauf;
    }

    private static function datum(string $tag, string $format = 'd.m.Y'): string
    {
        return (string) date($format, (int) strtotime($tag));
    }
}
