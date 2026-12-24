<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Lastschrift\Mandatsbitten;
use App\Lastschrift\Ruecklastschriften;
use App\Lastschrift\Ruecklastschriftmitteilungen;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use Illuminate\Support\Facades\DB;

/**
 * Prüfpunkte vor dem Beitragslauf (Fachkonzept 7.4): Der Assistent geht sie durch, bevor er
 * Forderungen erzeugt. Problemfälle sollen behoben werden, solange es noch geht; erst dann wird
 * der Lauf angelegt. Wer trotz offener Problemfälle ausführt, begründet das (die Begründung steht
 * als Kommentar im Änderungsprotokoll).
 *
 * Gerechnet wird mit derselben Vorschau wie im Lauf (Beitragslauf::vorschau), damit Prüfung und
 * Lauf nie auseinanderlaufen.
 *
 * Stufen: ok, hinweis (lesen, nichts zu tun), problem (beheben oder begründen), sperre (der Lauf
 * geht so nicht).
 *
 * @phpstan-import-type Position from Beitragslauf
 * @phpstan-import-type Vorschau from Beitragslauf
 *
 * @phpstan-type Pruefpunkt array{schluessel: string, bezeichnung: string, stufe: string, anzahl: int, text: string}
 * @phpstan-type Mandatsdetail array{stand: string, text: string, sepa_mandat_id: int|null, zahler_partner_id: int|null, erbittbar: bool,
 *     erbeten: array{am: string, im_ausgang: bool}|null, ruecklastschrift_offen: bool, lastschriftlauf_id: int|null}
 */
final class Beitragslaufpruefung
{
    /**
     * Stand des Mandats, wie ihn der Prüfschritt zeigt und filtert (Spalte „Mandat“). „gesperrt nach Rücklastschrift“
     * ist eigens genannt: Das Mandat ist nicht einfach weg, die Bank hat einen Einzug zurückgegeben (8.4).
     */
    public const array MANDATSSTAENDE = [
        'ohne' => 'kein Mandat eingetragen',
        'gesperrt_ruecklastschrift' => 'gesperrt nach Rücklastschrift',
        'gesperrt' => 'gesperrt',
        'widerrufen' => 'widerrufen',
        'verfallen' => 'verfallen',
        'verfaellt' => 'verfällt bis zur Fälligkeit',
        'ohne Zustand' => 'noch nicht gültig',
    ];

    public function __construct(
        private readonly Beitragslauf $lauf,
        private readonly Beitragskorrekturen $korrekturen,
        private readonly Beitragsvereinbarungen $vereinbarungen,
    ) {}

    /**
     * @param  Vorschau|null  $vorschau  schon gerechnet (die Seite braucht sie ohnehin)
     * @return array{vorschau: Vorschau, punkte: list<Pruefpunkt>}
     */
    public function pruefen(int $beitragsartId, int $jahr, bool $mitKlaerungen = true, ?array $vorschau = null): array
    {
        $v = $vorschau ?? $this->lauf->vorschau($beitragsartId, $jahr);
        $punkte = [];

        $art = DB::selectOne('select bezeichnung, kategorie from beitragsart_zustand where beitragsart_id = ? and gueltig @> ?::date', [$beitragsartId, $v['von']]);
        $punkte[] = $art === null || $art->kategorie !== 'regelmaessig'
            ? self::punkt('beitragsart', 'Beitragsart', 'sperre', 1, 'Die Beitragsart gilt zu Beginn des Beitragsjahres nicht oder ist nicht regelmäßig.')
            : self::punkt('beitragsart', 'Beitragsart', 'ok', 0, "„{$art->bezeichnung}“ gilt ab Beginn des Beitragsjahres.");

        $punkte[] = $v['bereits_ausgefuehrt'] !== null
            ? self::punkt('lauf', 'Noch kein Lauf für das Jahr', 'sperre', 1, 'Für dieses Beitragsjahr gibt es schon einen Lauf. Ein Lauf wird nicht wiederholt; ist er fehlerhaft, wird er als Ganzes storniert.')
            : self::punkt('lauf', 'Noch kein Lauf für das Jahr', 'ok', 0, 'Für dieses Beitragsjahr gibt es noch keinen Lauf.');

        // Je Art von Problemfall ein Prüfpunkt, auch wenn er erfüllt ist: So sieht man, was geprüft wurde
        foreach (Beitragslauf::PROBLEME as $schluessel => $bezeichnung) {
            $anzahl = count(array_filter($v['positionen'], fn (array $p): bool => in_array($schluessel, $p['probleme'], true)));
            $punkte[] = self::punkt($schluessel, ucfirst($bezeichnung), $anzahl > 0 ? 'problem' : 'ok', $anzahl,
                $anzahl > 0 ? self::anzahl($anzahl) : 'keine');
        }

        if ($mitKlaerungen) {
            $offen = count($this->korrekturen->faelle());
            $punkte[] = self::punkt('klaerungen', 'Beitrag rückwirkend geändert (frühere Läufe)', $offen > 0 ? 'hinweis' : 'ok', $offen,
                $offen > 0 ? self::anzahl($offen).' noch nicht entschieden; das hindert diesen Lauf nicht' : 'keine offenen Klärungen');
        }

        // Fehlt der Lauf des Vorjahres, obwohl es schon Läufe gab, ist vielleicht das Jahr falsch gewählt
        $frueher = array_filter($this->lauf->laeufe(), fn (\stdClass $l): bool => (int) $l->beitragsart_id === $beitragsartId
            && (int) $l->beitragsjahr < $jahr && $l->storniert_am === null);
        if ($frueher !== [] && $this->lauf->ausgefuehrt($beitragsartId, $jahr - 1) === null) {
            $punkte[] = self::punkt('vorjahr', 'Lauf des Vorjahres', 'hinweis', 1, 'Für '.($jahr - 1).' gibt es keinen Lauf. Ist das gewählte Jahr richtig?');
        }

        return ['vorschau' => $v, 'punkte' => $punkte];
    }

    /** Problemfälle, die noch offen sind (ohne Klärungen und Hinweise). */
    public function offeneProbleme(int $beitragsartId, int $jahr): int
    {
        return count(array_filter(
            $this->lauf->vorschau($beitragsartId, $jahr, mitNamen: false)['positionen'],
            fn (array $p): bool => $p['probleme'] !== [],
        ));
    }

    /**
     * Ein Beitragsmandat, das den Problemfall „Lastschrift“ löst: vom Schuldner, an jedem
     * Fälligkeitstag aktiv und bis dahin nicht verfallen. Nur wenn es genau eins gibt; bei mehreren
     * entscheidet ein Mensch in der Vereinbarung.
     *
     * @param  Position  $p
     * @return array{id: int, mandatsreferenz: string}|null
     */
    public function mandatvorschlag(array $p): ?array
    {
        $mandatsproblem = array_intersect($p['probleme'], ['ohne_mandat', 'mandat_inaktiv', 'mandat_verfaellt']) !== [];
        if (! $mandatsproblem || $p['schuldner_partner_id'] === null || $p['beitragsvereinbarung_id'] === null || $p['forderungen'] === []) {
            return null;
        }
        $tage = array_column($p['forderungen'], 'faellig_am');
        $treffer = DB::select(
            "select m.id, m.mandatsreferenz from sepa_mandat m
              where m.partner_id = ? and m.zweck = 'beitrag' and m.id is distinct from ?
                -- an jedem Fälligkeitstag nutzbar: aktiv und nicht verfallen (sepa_mandat_am, 8.2)
                and not exists (select from unnest(?::date[]) t(tag)
                                 where not exists (select from sepa_mandat_am(t.tag) s where s.sepa_mandat_id = m.id and s.nutzbar))",
            [$p['schuldner_partner_id'], $p['sepa_mandat_id'], '{'.implode(',', $tage).'}'],
        );

        return count($treffer) === 1 ? ['id' => (int) $treffer[0]->id, 'mandatsreferenz' => (string) $treffer[0]->mandatsreferenz] : null;
    }

    /**
     * Warum das Mandat einer Position nicht trägt, mit allem, was zum Klären gehört (Fachkonzept 7.4, 8.2, 8.4): Stand
     * und Grund am Fälligkeitstag, seit wann; bei einer Rücklastschrift Code, Tag, ob der Zahler angeschrieben ist und
     * eine Mahnsperre; ob schon um ein neues Mandat gebeten wurde. Nur für Positionen mit Mandatsproblem.
     *
     * @param  list<Position>  $positionen
     * @return array<int, Mandatsdetail> mitgliedschaft_id => Einzelheiten
     */
    public function mandatsdetails(array $positionen, ?string $heute = null): array
    {
        $heute ??= now()->toDateString();
        $betroffen = array_values(array_filter($positionen, fn (array $p): bool => $p['mandatsstand'] !== null));
        if ($betroffen === []) {
            return [];
        }

        // Zustand am (ersten) Fälligkeitstag: Status, Grund, seit wann
        $zustand = [];
        $jeTag = [];
        foreach ($betroffen as $p) {
            if ($p['sepa_mandat_id'] !== null && $p['forderungen'] !== []) {
                $jeTag[$p['forderungen'][0]['faellig_am']][] = $p['sepa_mandat_id'];
            }
        }
        foreach ($jeTag as $tag => $ids) {
            foreach (DB::select('select z.sepa_mandat_id, z.status, z.grund, lower(z.gueltig)::text as seit, m.partner_id
                                   from sepa_mandat_zustand z join sepa_mandat m on m.id = z.sepa_mandat_id
                                  where z.sepa_mandat_id = any(?::bigint[]) and z.gueltig @> ?::date',
                ['{'.implode(',', array_unique($ids)).'}', $tag]) as $z) {
                $zustand[(int) $z->sepa_mandat_id][$tag] = $z;
            }
        }

        // Jüngste Rücklastschrift je Mandat, ob sie noch offen ist (Arbeitsliste) und ob der Zahler angeschrieben ist
        $mandate = array_values(array_unique(array_filter(array_column($betroffen, 'sepa_mandat_id'))));
        $rueck = [];
        if ($mandate !== []) {
            foreach (DB::select('select distinct on (p.sepa_mandat_id) p.sepa_mandat_id, r.id, r.grund_code, r.grund, r.rueckgabetag::text as tag, r.mandat_gesperrt, p.lastschriftlauf_id
                                   from ruecklastschrift r join lastschriftlauf_position p on p.id = r.lastschriftlauf_position_id
                                  where p.sepa_mandat_id = any(?::bigint[])
                                  order by p.sepa_mandat_id, r.rueckgabetag desc, r.id desc', ['{'.implode(',', $mandate).'}']) as $r) {
                $rueck[(int) $r->sepa_mandat_id] = $r;
            }
        }
        $offen = array_flip(array_map(fn (\stdClass $r): int => (int) $r->id, $rueck === [] ? [] : app(Ruecklastschriften::class)->offen()));
        $mitgeteilt = app(Ruecklastschriftmitteilungen::class)->stand(array_values(array_map(fn (\stdClass $r): int => (int) $r->id, $rueck)));

        // Mahnsperre des Schuldners, die heute gilt (nach dem Anschreiben einer Rücklastschrift, 8.4)
        $sperren = [];
        $schuldner = array_values(array_unique(array_filter(array_column($betroffen, 'schuldner_partner_id'))));
        if ($schuldner !== []) {
            foreach (DB::select('select distinct on (partner_id) partner_id, (upper(gueltig) - 1)::text as bis from mahnsperre
                                  where partner_id = any(?::bigint[]) and gueltig @> ?::date order by partner_id, lower(gueltig) desc',
                ['{'.implode(',', $schuldner).'}', $heute]) as $s) {
                $sperren[(int) $s->partner_id] = $s->bis;
            }
        }

        $bitten = app(Mandatsbitten::class);
        $seit = [];
        foreach ($betroffen as $p) {
            $z = $p['sepa_mandat_id'] === null || $p['forderungen'] === [] ? null : ($zustand[$p['sepa_mandat_id']][$p['forderungen'][0]['faellig_am']] ?? null);
            if ($z !== null && in_array($z->status, Mandatsbitten::STAENDE, true)) {
                $seit[(int) $p['sepa_mandat_id']] = (string) $z->seit;
            }
        }
        $erbeten = $bitten->erbeten($seit);

        $details = [];
        foreach ($betroffen as $p) {
            $mandat = $p['sepa_mandat_id'];
            $z = $mandat === null || $p['forderungen'] === [] ? null : ($zustand[$mandat][$p['forderungen'][0]['faellig_am']] ?? null);
            $r = $mandat === null ? null : ($rueck[$mandat] ?? null);
            // Die Rücklastschrift erklärt den Stand nur, wenn sie das Mandat gesperrt hat und es noch gesperrt ist. Von Hand
            // gesperrt mit dem vorgeschlagenen Grund „Rücklastschrift: …“ zählt auch (Mandate::statusWechsel)
            $gesperrt = $z !== null && $z->status === 'gesperrt';
            $durchRueck = $gesperrt && $r !== null && $r->mandat_gesperrt === true && $r->tag <= $z->seit;
            $stand = $durchRueck || ($gesperrt && str_starts_with((string) $z->grund, 'Rücklastschrift'))
                ? 'gesperrt_ruecklastschrift' : (string) $p['mandatsstand'];
            $teile = [];
            if ($z !== null && $z->status !== 'aktiv') {
                $teile[] = ucfirst(self::MANDATSSTAENDE[$z->status] ?? $z->status).' seit '.Anzeige::datum((string) $z->seit).($z->grund === null ? '' : ': '.$z->grund);
            }
            if ($durchRueck) {
                $mitteilung = $mitgeteilt[(int) $r->id] ?? null;
                $teile[] = 'Rücklastschrift '.$r->grund_code.' am '.Anzeige::datum((string) $r->tag).', '.($mitteilung === null ? 'Zahler noch nicht angeschrieben'
                    : 'angeschrieben am '.Anzeige::datum($mitteilung['am']).($mitteilung['im_ausgang'] ? ' (wartet im Ausgang)' : ''));
            }
            if ($p['schuldner_partner_id'] !== null && isset($sperren[$p['schuldner_partner_id']])) {
                $teile[] = 'Mahnsperre bis '.Anzeige::datum((string) $sperren[$p['schuldner_partner_id']]);
            }
            $bitte = $mandat === null ? null : ($erbeten[$mandat] ?? null);
            if ($bitte !== null) {
                $teile[] = 'neues Mandat erbeten am '.Anzeige::datum($bitte['am']).($bitte['im_ausgang'] ? ' (wartet im Ausgang)' : '');
            }
            $details[$p['mitgliedschaft_id']] = [
                'stand' => $stand,
                'text' => implode('; ', $teile),
                'sepa_mandat_id' => $mandat,
                'zahler_partner_id' => $z === null ? null : (int) $z->partner_id,
                // Ein neues Mandat erbitten geht, wenn es heute verfallen oder gesperrt ist; ein widerrufenes hat der
                // Zahler selbst beendet (8.2), darum nicht
                'erbittbar' => $mandat !== null && $bitten->stand($mandat, $heute) !== null,
                'erbeten' => $bitte,
                'ruecklastschrift_offen' => $durchRueck && isset($offen[(int) $r->id]),
                'lastschriftlauf_id' => $durchRueck ? (int) $r->lastschriftlauf_id : null,
            ];
        }

        return $details;
    }

    /**
     * Trägt das vorgeschlagene Mandat in die Beitragsvereinbarung ein, ab dem Stichtag des
     * Beitragsjahres. Spätere Stände der Vereinbarung bleiben, wie sie sind.
     *
     * @param  Position  $p
     *
     * @throws \DomainException wenn es keinen eindeutigen Vorschlag (mehr) gibt
     */
    public function mandatZuordnen(array $p): string
    {
        $vorschlag = $this->mandatvorschlag($p) ?? throw new \DomainException('Für diese Mitgliedschaft gibt es kein eindeutiges aktives Beitragsmandat. Bitte in der Beitragsvereinbarung auswählen.');
        $this->vereinbarungen->aendern((int) $p['beitragsvereinbarung_id'], $p['stichtag'], ['sepa_mandat_id' => $vorschlag['id']], Folgezustaende::Erhalten,
            "Mandat {$vorschlag['mandatsreferenz']} im Beitragslauf-Assistenten zugeordnet");

        return $vorschlag['mandatsreferenz'];
    }

    /**
     * Führt den Lauf aus, wenn nichts mehr offen ist, oder mit Begründung trotz Problemfällen.
     *
     * @return int die ID des Laufs
     *
     * @throws \DomainException wenn Problemfälle offen sind und die Begründung fehlt
     */
    public function ausfuehren(int $userId, int $beitragsartId, int $jahr, ?string $begruendung = null): int
    {
        $begruendung = $begruendung === null ? null : (trim($begruendung) ?: null);
        $offen = $this->offeneProbleme($beitragsartId, $jahr);
        if ($offen > 0 && $begruendung === null) {
            throw new \DomainException("Es sind noch {$offen} Problemfälle offen. Bitte erst beheben oder begründen, warum der Lauf trotzdem laufen soll.");
        }

        return $this->lauf->ausfuehren($userId, $beitragsartId, $jahr, $begruendung);
    }

    /** @return Pruefpunkt */
    private static function punkt(string $schluessel, string $bezeichnung, string $stufe, int $anzahl, string $text): array
    {
        return ['schluessel' => $schluessel, 'bezeichnung' => $bezeichnung, 'stufe' => $stufe, 'anzahl' => $anzahl, 'text' => $text];
    }

    private static function anzahl(int $n): string
    {
        return $n === 1 ? '1 Mitgliedschaft' : "{$n} Mitgliedschaften";
    }
}
