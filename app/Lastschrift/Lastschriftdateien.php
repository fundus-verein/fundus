<?php

declare(strict_types=1);

namespace App\Lastschrift;

use App\Kassenbuch\Betrag;
use App\Support\Anzeige;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use App\Zugang\Rechtspruefung;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Lastschriftlauf, Schritte 5 und 6 (Fachkonzept 8.3): Datei erzeugen und Einreichung bestätigen.
 *
 * Unmittelbar vor der Datei prüft Fundus jede Position erneut gegen den Stand am Einzugstermin
 * (I46): Mandat noch aktiv, Bankverbindung des Mandats unverändert (Kontowechsel), Mitgliedschaft
 * aktiv oder ruhend, Vereinbarung noch Lastschrift mit diesem Mandat, offener Betrag unverändert,
 * Texte im Zeichensatz der Bank. Was nicht mehr passt, fällt mit Grund heraus; die Forderung ist
 * dann wieder frei und erscheint im nächsten Lauf als einziehbar oder als Problemfall.
 *
 * Die Datei wird mit Inhalt und SHA-256 gespeichert, damit sich später belegen lässt, was genau
 * bei der Bank eingereicht wurde. Bis zur Einreichung lässt sie sich neu erzeugen, z. B. nach
 * einem Wechsel des Einzugskontos; jede Fassung bleibt erhalten.
 *
 * @phpstan-import-type Zeile from Pain008
 */
final class Lastschriftdateien
{
    public function __construct(
        private readonly Vereinsparameter $parameter,
    ) {}

    /**
     * Girokonten des Vereins mit IBAN am Stichtag, als Einzugskonto wählbar.
     *
     * @return array<int, string> geldkonto_id => „Bezeichnung (IBAN)“
     */
    public function einzugskonten(string $stichtag): array
    {
        $liste = [];
        foreach (DB::select(
            "select g.id, z.bezeichnung, z.iban from geldkonto g
               join geldkonto_zustand z on z.geldkonto_id = g.id and z.gueltig @> ?::date
              where g.kontoart = 'Girokonto' and z.iban is not null order by z.bezeichnung",
            [$stichtag],
        ) as $k) {
            $liste[(int) $k->id] = $k->bezeichnung.' ('.Bankverbindungen::ibanAnzeigen((string) $k->iban).')';
        }

        return $liste;
    }

    /**
     * Prüft alle noch gebundenen Positionen erneut, schließt die geänderten aus und erzeugt die Datei.
     *
     * @return array{datei: int, anzahl: int, summe: string, ausgeschlossen: list<array{position: int, grund: string}>}
     *
     * @throws \DomainException bei falschem Status, vergangenem Termin, unbekanntem Konto oder wenn nichts übrig bleibt
     */
    public function erzeugen(int $userId, int $laufId, int $geldkontoId): array
    {
        Rechtspruefung::verlangen(Recht::LastschriftErstellen, 'Dafür fehlt das Recht „Lastschrift erstellen“.');

        return DB::transaction(function () use ($userId, $laufId, $geldkontoId): array {
            DB::select("select pg_advisory_xact_lock(hashtext('lastschriftlauf'), (? % 2147483647)::integer)", [$laufId]);
            $lauf = DB::selectOne('select l.*, l.faelligkeit::text as faelligkeit, lastschriftlauf_status(l.id) as status from lastschriftlauf l where l.id = ?', [$laufId])
                ?? throw new \DomainException("Lastschriftlauf {$laufId} gibt es nicht.");
            if (! in_array($lauf->status, ['freigegeben', 'datei_erzeugt'], true)) {
                throw new \DomainException('Eine Datei gibt es erst nach der Freigabe und nur bis zur Einreichung.');
            }
            $termin = (string) $lauf->faelligkeit;
            if ($termin <= now()->toDateString()) {
                throw new \DomainException('Der Einzugstermin '.Anzeige::datum($termin).' ist vorbei. Bitte den Lauf verwerfen und mit neuem Termin neu erstellen.');
            }
            // Bankarbeitstag und Einreichungsvorlauf (8.1, E7): Was beim Erstellen noch ging, kann bis zur Datei zu knapp geworden sein
            if (($hindernis = app(Lastschriftlaeufe::class)->terminHindernis($termin, now()->toDateString())) !== null) {
                throw new \DomainException($hindernis.' Bitte den Lauf verwerfen und mit neuem Termin neu erstellen.');
            }
            $konto = DB::selectOne(
                "select z.iban, z.bic from geldkonto g join geldkonto_zustand z on z.geldkonto_id = g.id and z.gueltig @> ?::date
                  where g.id = ? and g.kontoart = 'Girokonto' and z.iban is not null",
                [$termin, $geldkontoId],
            ) ?? throw new \DomainException('Als Einzugskonto taugt nur ein Girokonto des Vereins mit IBAN.');
            $name = Pain008::text((string) $lauf->name_bei_bank, 70)
                ?? throw new \DomainException('Der Vereinsname bei der Bank passt nicht in die Datei (höchstens 70 Zeichen im Zeichensatz der Bank).');

            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Lastschriftdatei erzeugen', "Lastschriftlauf {$laufId}");
            $zeilen = [];
            $ausgeschlossen = [];
            foreach ($this->nachpruefen($laufId, $termin) as $p) {
                $zeile = $p['grund'] === null ? $this->zeile($p['position']) : null;
                $grund = $p['grund'] ?? ($zeile === null ? 'Name oder Verwendungszweck passt nicht in den Zeichensatz der Bank' : null);
                if ($grund !== null) {
                    DB::table('lastschriftlauf_position')->where('id', $p['position']->id)
                        ->update(['ausgeschlossen_am' => DB::raw('now()'), 'ausgeschlossen_von' => $userId, 'ausschlussgrund' => $grund]);
                    $ausgeschlossen[] = ['position' => (int) $p['position']->id, 'grund' => $grund];

                    continue;
                }
                $zeilen[] = $zeile;
            }
            $zeilen = array_values(array_filter($zeilen));
            if ($zeilen === []) {
                throw new \DomainException('Nach der erneuten Prüfung bleibt keine Position übrig. Bitte den Lauf verwerfen.');
            }

            $format = (string) $this->parameter->wert('lastschrift.dateiformat', now()->toDateString());
            $nummer = 1 + DB::table('lastschriftdatei')->where('lastschriftlauf_id', $laufId)->count();
            $kopf = [
                'nachricht_id' => sprintf('FUNDUS-L%d-D%d', $laufId, $nummer),
                'erzeugt_am' => now()->format('Y-m-d\TH:i:s'),
                'termin' => $termin,
                'glaeubiger_id' => (string) $lauf->glaeubiger_id,
                'name' => $name,
                'iban' => (string) $konto->iban,
                'bic' => $konto->bic === null ? null : (string) $konto->bic,
            ];
            $summe = Betrag::euro(array_sum(array_map(fn (array $z): int => Betrag::cent($z['betrag']), $zeilen)));
            if (($limit = app(Lastschriftlaeufe::class)->limitHindernis($summe, $termin)) !== null) {
                throw new \DomainException($limit);
            }
            $inhalt = Pain008::erzeugen($format, $kopf, $zeilen);

            $datei = (int) DB::selectOne(
                'insert into lastschriftdatei (lastschriftlauf_id, format, nachricht_id, geldkonto_id, iban, bic, anzahl, summe, inhalt_verschluesselt, sha256, erzeugt_von, erzeugt_am)
                 values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) returning id',
                [$laufId, $format, $kopf['nachricht_id'], $geldkontoId, $kopf['iban'], $kopf['bic'], count($zeilen), $summe, Crypt::encryptString($inhalt), hash('sha256', $inhalt), $userId, now()],
            )->id;
            DB::table('lastschriftlauf_ereignis')->insert([
                'lastschriftlauf_id' => $laufId, 'ereignis' => 'datei_erzeugt', 'von' => $userId,
                'bemerkung' => sprintf('%s, %d Positionen, %s €%s', $kopf['nachricht_id'], count($zeilen), $summe,
                    $ausgeschlossen === [] ? '' : ', '.count($ausgeschlossen).' herausgefallen'),
            ]);

            return ['datei' => $datei, 'anzahl' => count($zeilen), 'summe' => $summe, 'ausgeschlossen' => $ausgeschlossen];
        });
    }

    /** Schritt 6: die Kasse bestätigt, an welchem Tag sie die Datei bei der Bank eingereicht hat. */
    public function eingereicht(int $userId, int $laufId, string $tag, ?string $bemerkung = null): void
    {
        Rechtspruefung::verlangen(Recht::LastschriftErstellen, 'Dafür fehlt das Recht „Lastschrift erstellen“.');
        DB::transaction(function () use ($userId, $laufId, $tag, $bemerkung): void {
            $datei = $this->letzte($laufId) ?? throw new \DomainException('Für diesen Lauf gibt es noch keine Datei.');
            if ($tag > now()->toDateString() || $tag < substr((string) $datei->erzeugt_am, 0, 10)) {
                throw new \DomainException('Der Tag der Einreichung liegt zwischen dem Erzeugen der Datei und heute.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Lastschriftlauf eingereicht', "Lastschriftlauf {$laufId}", $bemerkung);
            DB::table('lastschriftlauf_ereignis')->insert([
                'lastschriftlauf_id' => $laufId, 'ereignis' => 'eingereicht', 'von' => $userId, 'tag' => $tag,
                'bemerkung' => trim(($datei->nachricht_id).' '.($bemerkung ?? '')),
            ]);
        });
    }

    /** Die zuletzt erzeugte Datei eines Laufs, oder null. */
    public function letzte(int $laufId): ?\stdClass
    {
        $datei = DB::selectOne('select * from lastschriftdatei where lastschriftlauf_id = ? order by id desc limit 1', [$laufId]);

        return $datei instanceof \stdClass ? $datei : null;
    }

    /**
     * Ausgeschlossene Positionen eines Laufs mit Grund.
     *
     * @return array<int, string> lastschriftlauf_position_id => Grund
     */
    public function ausschluesse(int $laufId): array
    {
        return DB::table('lastschriftlauf_position as p')->whereNotNull('p.ausgeschlossen_am')
            ->where('p.lastschriftlauf_id', $laufId)->pluck('p.ausschlussgrund', 'p.id')
            ->mapWithKeys(fn (mixed $grund, int|string $id): array => [(int) $id => (string) $grund])->all();
    }

    /**
     * Gebundene Positionen mit dem Stand am Einzugstermin; Grund, wenn sie nicht mehr passen (I46).
     *
     * @return list<array{position: \stdClass, grund: string|null}>
     */
    private function nachpruefen(int $laufId, string $termin): array
    {
        $ergebnis = [];
        foreach (DB::select(
            'select p.*, p.betrag::text as betrag, p.mandat_erteilt_am::text as mandat_erteilt_am,
                    st.offen, st.ausbuchung,
                    mz.status as mandatsstatus, mz.nutzbar as mandat_nutzbar, bz.iban_suchwert as iban_suchwert_jetzt,
                    (select s.status from mitgliedschaft_status s where s.mitgliedschaft_id = f.mitgliedschaft_id and s.gueltig @> ?::date) as mitgliedsstatus,
                    f.mitgliedschaft_id, vz.zahlweise as v_zahlweise, vz.sepa_mandat_id as v_mandat,
                    vz.id is not null and ms.partner_id = f.schuldner_partner_id as v_gilt
               from lastschriftlauf_position p
               join forderung f on f.id = p.forderung_id
               join forderung_stand st on st.forderung_id = f.id
               left join mitgliedschaft ms on ms.id = f.mitgliedschaft_id
               left join sepa_mandat_am(?::date) mz on mz.sepa_mandat_id = p.sepa_mandat_id
               left join bankverbindung_zustand bz on bz.bankverbindung_id = mz.bankverbindung_id and bz.gueltig @> ?::date
               left join beitragsvereinbarung v on v.mitgliedschaft_id = f.mitgliedschaft_id and v.beitragsart_id = f.beitragsart_id
               left join beitragsvereinbarung_zustand vz on vz.beitragsvereinbarung_id = v.id and vz.gueltig @> ?::date
              where p.lastschriftlauf_id = ? and lastschriftposition_bindet(p.id)
              order by p.id',
            [$termin, $termin, $termin, $termin, $laufId],
        ) as $p) {
            $grund = match (true) {
                $p->mandatsstatus !== 'aktiv' => 'Mandat '.$p->mandatsreferenz.' am Einzugstermin nicht mehr aktiv ('.($p->mandatsstatus ?? 'ohne Zustand').')',
                $p->mandat_nutzbar !== true => 'Mandat '.$p->mandatsreferenz.' am Einzugstermin verfallen (36 Monate ohne Lastschrift, 8.2)',
                $p->iban_suchwert_jetzt !== $p->iban_suchwert => 'Bankverbindung des Mandats hat sich geändert (Kontowechsel)',
                $p->mitgliedschaft_id !== null && ! in_array($p->mitgliedsstatus, ['aktiv', 'ruhend'], true) => 'Mitgliedschaft am Einzugstermin nicht laufend ('.($p->mitgliedsstatus ?? 'beendet').')',
                $p->v_gilt === true && ($p->v_zahlweise !== 'lastschrift' || (int) $p->v_mandat !== (int) $p->sepa_mandat_id) => 'Beitragsvereinbarung geändert (Zahlweise oder Mandat)',
                $p->ausbuchung === 'wartet' => 'Ausbuchung der Forderung beantragt',
                Betrag::cent((string) $p->offen) !== Betrag::cent((string) $p->betrag) => 'offener Betrag hat sich geändert',
                default => null,
            };
            $ergebnis[] = ['position' => $p, 'grund' => $grund];
        }

        return $ergebnis;
    }

    /** @return Zeile|null null, wenn ein Text nicht in den Zeichensatz der Bank passt */
    private function zeile(\stdClass $p): ?array
    {
        $inhaber = Pain008::text((string) $p->kontoinhaber, 70);
        $zweck = Pain008::text((string) $p->verwendungszweck, 140);
        if ($inhaber === null || $zweck === null) {
            return null;
        }

        return [
            'ende_zu_ende_id' => sprintf('FUNDUS-L%d-P%d', (int) $p->lastschriftlauf_id, (int) $p->id),
            'betrag' => (string) $p->betrag,
            'sequenz' => (string) $p->sequenz,
            'mandatsreferenz' => (string) $p->mandatsreferenz,
            'mandat_erteilt_am' => (string) $p->mandat_erteilt_am,
            'iban' => (string) Iban::entschluesseln($p->iban_verschluesselt),
            'bic' => $p->bic === null ? null : (string) $p->bic,
            'kontoinhaber' => $inhaber,
            'verwendungszweck' => $zweck,
        ];
    }
}
