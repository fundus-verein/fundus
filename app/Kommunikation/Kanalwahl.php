<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Partner\Darstellung;
use App\Partner\Merkmalsgruppe;
use Illuminate\Support\Facades\DB;

/**
 * Kanalwahl (Fachkonzept 5.6): „Bekommt diese Person die Nachricht per E-Mail, per Brief oder im
 * Portal, und wohin?“ wird ganz aus Daten beantwortet, nie von Hand je Aussendung.
 *
 * Schnittstelle für alle Bereiche, die Nachrichten erzeugen (Vorabankündigung im Lastschriftlauf,
 * Mahnung, Kündigungsbestätigung, Aussendungen …): fuer($partnerId, $zweck, $versandtag). Das Ergebnis
 * ist ein Zustellweg mit Kanal, Ziel und Begründung; versendet wird hier nichts.
 *
 * Reihenfolge wie in 5.6:
 *   1. Zweck: zulässige Kanäle und Standardkanal aus dem Katalog
 *   6. Sperren (vorgezogen, weil sie alles andere erübrigen): verstorben → kein Versand
 *   2. Einwilligung, wenn der Zweck sie verlangt (immer oder nur bei Nichtmitgliedern)
 *   3. Vorgabe des Partners für genau diesen Zweck, sonst
 *   4. allgemeine Vorgabe (Zweck „alle“), sonst Standardkanal; eine Vorgabe mit einem Kanal, der für den
 *      Zweck nicht zulässig ist, wird übergangen
 *   5. Verfügbarkeit: ohne gültige, zustellbare Adresse Rückfall auf den nächsten zulässigen Kanal;
 *      fehlt die E-Mail, wird der Fall zur Klärung markiert
 * Eine Kommunikationssperre und „Mitgliedschaft beendet“ für mitgliedsbezogene Zwecke kommen mit den
 * Aussendungen dazu, weil erst dort feststeht, welcher Empfängerkreis gemeint ist.
 *
 * Für viele Empfänger auf einmal (Bericht „Wer bekommt Briefe?“, Aussendung, Vorabankündigungen) lädt
 * vorladen() bzw. fuerViele() die Daten aller Partner mit je einer Abfrage; fuer() nutzt dann diesen Stand.
 * Die Regeln stehen nur hier in fuer(), egal ob für einen oder für tausend Partner gefragt wird
 * (Messung 1.12.2026: vorher 5 bis 9 Abfragen je Partner, Briefempfänger 4.951 Abfragen).
 */
final class Kanalwahl
{
    /** Reihenfolge für den Rückfall (11.1: E-Mail Standard, Brief Ausnahme) */
    private const array RUECKFALL = ['email', 'brief', 'portal'];

    /** @var array<string, \stdClass> Zwecke aus dem Katalog, für die Lebensdauer dieser Instanz */
    private array $zwecke = [];

    /** @var array<string, string> Bezeichnungen der Einwilligungszwecke */
    private array $einwilligungszwecke = [];

    /**
     * Vorgeladene Daten je Versandtag und Partner (siehe vorladen()).
     *
     * @var array<string, array<int, array{verstorben: bool, sperre: ?string, mitglied: bool, widerspruch: array<string, true>, einwilligung: array<string, true>, vorgaben: array<string, \stdClass>, emails: list<\stdClass>, anschriften: list<\stdClass>, portal: bool}>>
     */
    private array $daten = [];

    public function __construct(
        private readonly Kommunikationsvorgaben $vorgaben,
    ) {}

    /**
     * Kanalwahl für viele Partner mit einer festen Zahl von Abfragen statt einigen je Partner.
     *
     * @param  array<int>  $partnerIds
     * @return array<int, Zustellweg> je Partner-ID
     */
    public function fuerViele(array $partnerIds, string $zweck, string $versandtag): array
    {
        $this->vorladen($partnerIds, $versandtag);
        $wege = [];
        foreach ($partnerIds as $id) {
            $wege[$id] = $this->fuer($id, $zweck, $versandtag);
        }

        return $wege;
    }

    /**
     * Lädt alles, was die Kanalwahl über diese Partner am Versandtag wissen muss, mit je einer Abfrage. Danach
     * fragen fuer() und fuerKanal() für diese Partner und diesen Tag nicht mehr die Datenbank. Gilt für die
     * Lebensdauer dieser Instanz, also innerhalb eines Vorgangs; ohne vorladen() liest fuer() immer frisch.
     *
     * @param  array<int>  $partnerIds
     */
    public function vorladen(array $partnerIds, string $versandtag): void
    {
        $ids = array_values(array_diff(array_unique(array_map('intval', $partnerIds)), array_keys($this->daten[$versandtag] ?? [])));
        if ($ids !== []) {
            $this->daten[$versandtag] = ($this->daten[$versandtag] ?? []) + $this->laden($ids, $versandtag);
        }
    }

    /**
     * @param  non-empty-list<int>  $ids
     * @return array<int, array{verstorben: bool, sperre: ?string, mitglied: bool, widerspruch: array<string, true>, einwilligung: array<string, true>, vorgaben: array<string, \stdClass>, emails: list<\stdClass>, anschriften: list<\stdClass>, portal: bool}>
     */
    private function laden(array $ids, string $versandtag): array
    {
        $liste = '{'.implode(',', $ids).'}';
        $stamm = $widerspruch = $einwilligung = $vorgaben = $emails = $anschriften = [];

        foreach (DB::select('select p.id, ist_mitglied(p.id, ?::date) as mitglied,
                                    exists (select from personendaten pd where pd.partner_id = p.id and pd.sterbedatum <= ?::date) as verstorben,
                                    (select s.umfang from partner_verarbeitungssperre s where s.partner_id = p.id and s.gueltig @> ?::date) as sperre,
                                    exists (select from benutzer_partner b where b.partner_id = p.id and b.gueltig @> ?::date) as portal
                               from unnest(?::bigint[]) as p(id)', [$versandtag, $versandtag, $versandtag, $versandtag, $liste]) as $r) {
            $stamm[(int) $r->id] = $r;
        }

        // Widerspruch und wirksame Einwilligung (11.2: mit Double-Opt-in erst nach Bestätigung) wie in Einwilligungen
        foreach (DB::select('select e.partner_id, e.einwilligungszweck, e.erteilt,
                                    (e.erteilt and (not z.double_opt_in or e.bestaetigt_am <= ?::date)) as wirksam
                               from einwilligung e join einwilligungszweck z on z.schluessel = e.einwilligungszweck
                              where e.partner_id = any(?::bigint[]) and e.gueltig @> ?::date', [$versandtag, $liste, $versandtag]) as $r) {
            if (! $r->erteilt) {
                $widerspruch[(int) $r->partner_id][(string) $r->einwilligungszweck] = true;
            } elseif ($r->wirksam) {
                $einwilligung[(int) $r->partner_id][(string) $r->einwilligungszweck] = true;
            }
        }

        foreach (DB::select('select *, lower(gueltig)::text as ab, upper(gueltig)::text as bis from kommunikationsvorgabe
                              where partner_id = any(?::bigint[]) and gueltig @> ?::date', [$liste, $versandtag]) as $r) {
            $vorgaben[(int) $r->partner_id][(string) $r->kommunikationszweck] = $r;
        }

        // Zustellbare E-Mail-Adressen, bestätigte zuerst, dann die neueste (Vorrang der Vorgabe: siehe ziel())
        foreach (DB::select('select p.id as partner_id, e.email_adresse_id as id, e.adresse
                               from unnest(?::bigint[]) as p(id)
                               cross join lateral partner_email(p.id, ?::date) e
                              where e.zustellbar
                              order by p.id, e.rang', [$liste, $versandtag]) as $r) {
            $emails[(int) $r->partner_id][] = $r;
        }

        // Gültige Anschriften in der Reihenfolge von partner_anschrift (Post-, Wohn-, Rechnungsanschrift, dann die neueste)
        foreach (DB::select('select a.*, a.anschrift_id as anker_id, p.id as anker_partner_id
                               from unnest(?::bigint[]) as p(id)
                               cross join lateral partner_anschrift(p.id, ?::date) a
                              order by p.id, a.rang', [$liste, $versandtag]) as $r) {
            $anschriften[(int) $r->anker_partner_id][] = $r;
        }

        $d = [];
        foreach ($ids as $id) {
            $d[$id] = [
                'verstorben' => (bool) ($stamm[$id]->verstorben ?? false),
                'sperre' => isset($stamm[$id]->sperre) ? (string) $stamm[$id]->sperre : null,
                'mitglied' => (bool) ($stamm[$id]->mitglied ?? false),
                'widerspruch' => $widerspruch[$id] ?? [],
                'einwilligung' => $einwilligung[$id] ?? [],
                'vorgaben' => $vorgaben[$id] ?? [],
                'emails' => $emails[$id] ?? [],
                'anschriften' => $anschriften[$id] ?? [],
                'portal' => (bool) ($stamm[$id]->portal ?? false),
            ];
        }

        return $d;
    }

    public function fuer(int $partnerId, string $zweck, string $versandtag): Zustellweg
    {
        $p = $this->datenZu($partnerId, $versandtag);
        $z = $this->zweck($zweck);
        /** @var list<'email'|'brief'|'portal'> $kanaele */
        $kanaele = $z->kanaele;

        if ($p['verstorben']) {
            return new Zustellweg(null, ausgeschlossen: 'verstorben');
        }

        // Verarbeitungssperre (17.3): nichts Freiwilliges. Pflichtkommunikation (z. B. Einladung zur MV) und die Antwort
        // an die Person selbst bleiben möglich.
        if (! $z->pflicht && ! in_array($zweck, ['persoenlich', 'antwort'], true) && $p['sperre'] !== null) {
            return new Zustellweg(null, ausgeschlossen: 'Verarbeitung gesperrt');
        }

        if ($z->einwilligung_noetig !== 'nie') {
            // Ein Widerspruch (Abmeldelink, Widerruf im Portal) gilt auch für Mitglieder, die sonst keine Einwilligung brauchen (11.3, Art. 21)
            if (isset($p['widerspruch'][(string) $z->einwilligungszweck])) {
                return new Zustellweg(null, ausgeschlossen: 'abgemeldet ('.$this->einwilligungszweck((string) $z->einwilligungszweck).')');
            }
            $noetig = $z->einwilligung_noetig === 'immer' || ! $p['mitglied'];
            if ($noetig && ! isset($p['einwilligung'][(string) $z->einwilligungszweck])) {
                return new Zustellweg(null, ausgeschlossen: 'keine Einwilligung ('.$this->einwilligungszweck((string) $z->einwilligungszweck).')');
            }
        }

        $begruendung = [];
        $vorgabe = null;
        foreach (array_unique([$zweck, 'alle']) as $fuer) {
            $v = $p['vorgaben'][$fuer] ?? null;
            if ($v === null) {
                continue;
            }
            $art = $fuer === 'alle' ? 'Allgemeine Vorgabe' : 'Vorgabe für „'.$z->bezeichnung.'“';
            if (in_array($v->kanal, $kanaele, true)) {
                $vorgabe = $v;
                $begruendung[] = $art.': '.Kommunikationsvorgaben::KANAELE[$v->kanal];
                break;
            }
            $begruendung[] = $art.' ('.Kommunikationsvorgaben::KANAELE[$v->kanal].') ist für diesen Zweck nicht zulässig';
        }
        /** @var 'email'|'brief'|'portal' $gewuenscht */
        $gewuenscht = $vorgabe->kanal ?? $z->standardkanal;
        if ($vorgabe === null) {
            $begruendung[] = 'Standardkanal: '.Kommunikationsvorgaben::KANAELE[$gewuenscht];
        }

        $reihenfolge = array_values(array_unique([$gewuenscht, ...array_intersect(self::RUECKFALL, $kanaele)]));
        foreach ($reihenfolge as $i => $kanal) {
            $weg = $this->ziel($p, $kanal, $i === 0 ? $vorgabe : null);
            if ($weg === null) {
                $begruendung[] = match ($kanal) {
                    'email' => 'keine zustellbare E-Mail-Adresse',
                    'brief' => 'keine gültige Anschrift',
                    'portal' => 'kein Zugang zum Portal',
                };

                continue;
            }
            if ($i > 0) {
                $begruendung[] = 'Rückfall auf '.Kommunikationsvorgaben::KANAELE[$kanal];
            }

            return new Zustellweg(
                $kanal, $weg['email_adresse_id'] ?? null, $weg['email'] ?? null, $weg['anschrift_id'] ?? null, $weg['anschrift'] ?? null,
                $begruendung, klaerung: $i > 0 && $gewuenscht === 'email',
            );
        }

        return new Zustellweg(null, begruendung: $begruendung, klaerung: in_array('email', $reihenfolge, true), ausgeschlossen: 'nicht zustellbar');
    }

    /**
     * Zustellweg für einen ausdrücklich gewählten Kanal (persönliche Nachricht: Knopf „Mail“ oder „Brief“ am Partner).
     * Sperren und Einwilligung gelten wie bei fuer(); die Vorgabe des Partners entscheidet nur, welche Adresse
     * genommen wird, wenn sie denselben Kanal nennt. Kein Rückfall auf einen anderen Kanal: Wer „Brief“ wählt,
     * bekommt ohne Anschrift einen Hinweis statt einer Mail.
     *
     * @param  'email'|'brief'  $kanal
     */
    public function fuerKanal(int $partnerId, string $zweck, string $versandtag, string $kanal): Zustellweg
    {
        $z = $this->zweck($zweck);
        if (! in_array($kanal, $z->kanaele, true)) {
            return new Zustellweg(null, ausgeschlossen: Kommunikationsvorgaben::KANAELE[$kanal].' ist für „'.$z->bezeichnung.'“ nicht zulässig');
        }
        $allgemein = $this->fuer($partnerId, $zweck, $versandtag);
        if ($allgemein->kanal === null && $allgemein->ausgeschlossen !== 'nicht zustellbar') {
            return $allgemein;   // verstorben oder ohne nötige Einwilligung
        }

        $p = $this->datenZu($partnerId, $versandtag);
        $vorgabe = null;
        foreach (array_unique([$zweck, 'alle']) as $fuer) {
            $v = $p['vorgaben'][$fuer] ?? null;
            if ($v !== null) {
                $vorgabe = $v->kanal === $kanal ? $v : null;
                break;
            }
        }
        $weg = $this->ziel($p, $kanal, $vorgabe);
        if ($weg === null) {
            return new Zustellweg(null, ausgeschlossen: $kanal === 'email' ? 'keine zustellbare E-Mail-Adresse' : 'keine gültige Anschrift');
        }

        return new Zustellweg(
            $kanal, $weg['email_adresse_id'] ?? null, $weg['email'] ?? null, $weg['anschrift_id'] ?? null, $weg['anschrift'] ?? null,
            ['Ausdrücklich gewählt: '.Kommunikationsvorgaben::KANAELE[$kanal]],
        );
    }

    /**
     * Ziel für einen Kanal, oder null, wenn es keins gibt. Eine Adresse aus der Vorgabe hat Vorrang,
     * solange sie gilt und zustellbar ist; sonst die erste aus der vorgeladenen Reihenfolge.
     *
     * @param  array{emails: list<\stdClass>, anschriften: list<\stdClass>, portal: bool}  $p
     * @param  'email'|'brief'|'portal'  $kanal
     * @return array{email_adresse_id?: int, email?: string, anschrift_id?: int, anschrift?: string}|null
     */
    private function ziel(array $p, string $kanal, ?\stdClass $vorgabe): ?array
    {
        if ($kanal === 'portal') {
            return $p['portal'] ? [] : null;
        }

        if ($kanal === 'email') {
            $e = self::bevorzugt($p['emails'], 'id', (int) ($vorgabe->email_adresse_id ?? 0));

            return $e === null ? null : ['email_adresse_id' => (int) $e->id, 'email' => (string) $e->adresse];
        }

        $a = self::bevorzugt($p['anschriften'], 'anker_id', (int) ($vorgabe->anschrift_id ?? 0));

        return $a === null ? null : ['anschrift_id' => (int) $a->anker_id, 'anschrift' => Darstellung::text(Merkmalsgruppe::Anschrift, $a)];
    }

    /**
     * Die Zeile mit der ID aus der Vorgabe, sonst die erste der Liste.
     *
     * @param  list<\stdClass>  $zeilen
     */
    private static function bevorzugt(array $zeilen, string $spalte, int $id): ?\stdClass
    {
        foreach ($zeilen as $z) {
            if ((int) $z->{$spalte} === $id) {
                return $z;
            }
        }

        return $zeilen[0] ?? null;
    }

    /**
     * Vorgeladen, wenn vorladen() diesen Partner schon kennt; sonst frisch gelesen und nicht gemerkt, damit eine
     * einzelne Abfrage nach einer Änderung (neue E-Mail, Einwilligung …) nie einen alten Stand sieht.
     *
     * @return array{verstorben: bool, sperre: ?string, mitglied: bool, widerspruch: array<string, true>, einwilligung: array<string, true>, vorgaben: array<string, \stdClass>, emails: list<\stdClass>, anschriften: list<\stdClass>, portal: bool}
     */
    private function datenZu(int $partnerId, string $versandtag): array
    {
        return $this->daten[$versandtag][$partnerId] ?? $this->laden([$partnerId], $versandtag)[$partnerId];
    }

    private function zweck(string $schluessel): \stdClass
    {
        return $this->zwecke[$schluessel] ??= $this->vorgaben->zweck($schluessel);
    }

    private function einwilligungszweck(string $schluessel): string
    {
        return $this->einwilligungszwecke[$schluessel] ??= (string) DB::table('einwilligungszweck')->where('schluessel', $schluessel)->value('bezeichnung');
    }
}
