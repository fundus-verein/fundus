<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Kassenbuch\Betrag;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Kanalwahl;
use App\Kommunikation\Nachrichten;
use App\Kommunikation\Testmail;
use App\Models\User;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Mahnwesen (Fachkonzept 7.7).
 *
 * Die Mahnstufen sind eine Regelliste des Vereins (Tabelle mahnstufe_zustand): Stufe 1 ist fällig,
 * wenn die Forderung seit ihrem Abstand überfällig ist, jede weitere Stufe ihren Abstand nach der
 * vorigen Mahnung. Nach der letzten Stufe und ihrem Abstand ist die Forderung ein Fall für den
 * Vorstand (Ausschluss oder Streichung nach Satzung, später die Ausbuchung, 7.10).
 *
 * Gemahnt wird je Schuldner und Stufe in einer Nachricht (Zweck „mahnung“, Kanalwahl 5.6). Eine
 * Mahnung lässt sich auch ohne Nachricht vermerken, etwa nach einem Anruf.
 *
 * Nicht gemahnt wird:
 *   - was nicht offen ist (Betrag minus Gutschriften minus gültige Zahlungen);
 *   - eine Forderung in einem Lastschriftlauf, der nicht verworfen ist und noch nicht gutgeschrieben;
 *   - eine Lastschrift-Forderung, die noch nie zurückkam: Sie wartet auf den nächsten Lauf;
 *   - ein Schuldner mit Mahnsperre am Stichtag;
 *   - eine Forderung, deren Mahnung noch im Ausgang liegt (wird sie verworfen, ist sie wieder fällig);
 *   - eine Forderung, die ausgebucht ist oder auf die Freigabe ihrer Ausbuchung wartet (7.10).
 *
 * @phpstan-type Stufe array{id: int, bezeichnung: string, reihenfolge: int, abstand_tage: int}
 * @phpstan-type Gemahnt array{id: int, bezug: string|null, faellig_am: string, offen: string}
 * @phpstan-type Fall array{schluessel: string, art: 'stufe'|'vorstand', partner_id: int, name: string|null,
 *     stufe: Stufe|null, letzte: string|null, ab: string, betrag: string, forderungen: list<Gemahnt>}
 */
final class Mahnungen
{
    public const string ZWECK = 'mahnung';

    public function __construct(
        private readonly Nachrichten $nachrichten,
        private readonly Kanalwahl $kanalwahl,
    ) {}

    /** @return list<Stufe> die Mahnstufen am Stichtag, in Reihenfolge */
    public function stufen(string $tag): array
    {
        return array_values(array_map(fn (\stdClass $s): array => [
            'id' => (int) $s->id, 'bezeichnung' => (string) $s->bezeichnung, 'reihenfolge' => (int) $s->reihenfolge, 'abstand_tage' => (int) $s->abstand_tage,
        ], DB::select('select z.mahnstufe_id as id, z.bezeichnung, z.reihenfolge, z.abstand_tage
                         from mahnstufe_zustand z where z.gueltig @> ?::date order by z.reihenfolge', [$tag])));
    }

    /**
     * Was am Stichtag zu mahnen bzw. dem Vorstand vorzulegen ist, je Schuldner und Stufe.
     *
     * @return list<Fall>
     */
    public function faellig(?string $tag = null, ?int $nurPartner = null): array
    {
        $tag ??= now()->toDateString();
        $stufen = $this->stufen($tag);
        $heute = CarbonImmutable::parse($tag);

        $faelle = [];
        foreach ($this->offeneForderungen($tag, $nurPartner) as $f) {
            $letzte = (int) $f->letzte_reihenfolge;
            $naechste = null;
            foreach ($stufen as $s) {
                if ($s['reihenfolge'] > $letzte) {
                    $naechste = $s;
                    break;
                }
            }
            if ($naechste !== null) {
                $basis = $letzte === 0 ? (string) $f->faellig_am : (string) $f->letzter_tag;
                $ab = CarbonImmutable::parse($basis)->addDays($naechste['abstand_tage']);
                $schluessel = $f->schuldner_partner_id.'-'.$naechste['id'];
            } else {
                if ($letzte === 0) {
                    continue; // keine Mahnstufen eingerichtet
                }
                $abstand = 14;
                foreach ($stufen as $s) {
                    if ($s['reihenfolge'] === $letzte) {
                        $abstand = $s['abstand_tage'];
                    }
                }
                $ab = CarbonImmutable::parse((string) $f->letzter_tag)->addDays($abstand);
                $schluessel = $f->schuldner_partner_id.'-vorstand';
            }
            if ($ab->greaterThan($heute)) {
                continue;
            }

            $faelle[$schluessel] ??= [
                'schluessel' => $schluessel,
                'art' => $naechste === null ? 'vorstand' : 'stufe',
                'partner_id' => (int) $f->schuldner_partner_id,
                'name' => $f->name,
                'stufe' => $naechste,
                'letzte' => $f->letzte_bezeichnung,
                'ab' => $ab->toDateString(),
                'betrag' => '0.00',
                'forderungen' => [],
            ];
            $faelle[$schluessel]['forderungen'][] = ['id' => (int) $f->id, 'bezug' => $f->bezug, 'faellig_am' => (string) $f->faellig_am, 'offen' => Betrag::pruefen((string) $f->offen)];
            $faelle[$schluessel]['betrag'] = Betrag::euro(Betrag::cent($faelle[$schluessel]['betrag']) + Betrag::cent((string) $f->offen));
            if ($ab->toDateString() < $faelle[$schluessel]['ab']) {
                $faelle[$schluessel]['ab'] = $ab->toDateString();
            }
        }

        $liste = array_values($faelle);
        usort($liste, fn (array $a, array $b): int => [$a['art'], $a['stufe']['reihenfolge'] ?? 99, $a['name'] ?? '', $a['partner_id']]
            <=> [$b['art'], $b['stufe']['reihenfolge'] ?? 99, $b['name'] ?? '', $b['partner_id']]);

        return $liste;
    }

    /**
     * Erzeugt die fälligen Mahnungen einer Stufe (oder aller Stufen) als Nachrichten. Wer nicht
     * erreichbar ist oder für dessen Kanal keine Vorlage gewählt ist, bleibt offen. Mit $nur nur die Fälle mit diesen
     * Schlüsseln (markierte Zeilen der Liste, 8.12.2026); die Regeln bleiben dieselben.
     *
     * @param  array{email?: int|null, brief?: int|null}  $vorlagen
     * @param  list<string>|null  $nur  Schlüssel der Fälle (faellig()['schluessel'])
     * @return array{erzeugt: int, uebersprungen: list<string>}
     */
    public function erzeugen(int $userId, array $vorlagen, ?int $stufeId = null, ?string $tag = null, ?array $nur = null): array
    {
        $tag ??= now()->toDateString();

        return DB::transaction(function () use ($userId, $vorlagen, $stufeId, $tag, $nur): array {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Mahnungen erzeugen', $tag);
            $erzeugt = 0;
            $uebersprungen = [];
            foreach ($this->faellig($tag) as $fall) {
                if ($fall['stufe'] === null || ($stufeId !== null && $fall['stufe']['id'] !== $stufeId)
                    || ($nur !== null && ! in_array($fall['schluessel'], $nur, true))) {
                    continue;
                }
                $weg = $this->kanalwahl->fuer($fall['partner_id'], self::ZWECK, $tag);
                $nachricht = $weg->wirdVersendet()
                    ? $this->nachrichten->erzeugen($fall['partner_id'], self::ZWECK, $vorlagen, $tag, self::werte($fall), $weg)
                    : null;
                if ($nachricht === null) {
                    $uebersprungen[] = ($fall['name'] ?? 'Partner '.$fall['partner_id']).': '.match (true) {
                        ! $weg->wirdVersendet() => (string) $weg->ausgeschlossen,
                        $weg->kanal === 'portal' => 'Portal, dafür gibt es noch keinen Versand',
                        default => 'keine Vorlage für '.($weg->kanal === 'email' ? 'E-Mail' : 'Brief').' gewählt',
                    };

                    continue;
                }
                $this->eintragen($userId, $fall, $tag, $nachricht);
                // Gemahnt ist erst, was im Ausgang freigegeben ist (25.11.2026)
                app(Ausgang::class)->ablegen($nachricht, $userId);
                $erzeugt++;
            }

            return ['erzeugt' => $erzeugt, 'uebersprungen' => $uebersprungen];
        });
    }

    /**
     * Testmail an die eigene Adresse (19.11.2026): die Mahnung des ersten fälligen Schuldners der gewählten Stufe,
     * so wie sie hinausginge. Ohne fälligen Fall mit Beispielwerten. Erzeugt nichts und vermerkt nichts.
     *
     * @return array{ok: bool, text: string}
     */
    public function testmail(User $an, int $vorlageId, ?int $stufeId = null, ?string $tag = null): array
    {
        foreach ($this->faellig($tag ?? now()->toDateString()) as $fall) {
            if ($fall['stufe'] !== null && ($stufeId === null || $fall['stufe']['id'] === $stufeId)) {
                return app(Testmail::class)->ausVorlage($an, $vorlageId, $fall['partner_id'], self::werte($fall));
            }
        }

        return app(Testmail::class)->ausVorlage($an, $vorlageId);
    }

    /**
     * Vermerkt die fällige Mahnung eines Schuldners ohne Nachricht, etwa nach einem Anruf.
     *
     * @return int die ID der Mahnung
     */
    public function vermerken(int $userId, int $partnerId, int $stufeId, string $kommentar, ?string $tag = null): int
    {
        $tag ??= now()->toDateString();
        if (trim($kommentar) === '') {
            throw new \DomainException('Bitte kurz festhalten, wie gemahnt wurde (z. B. „telefonisch erinnert“).');
        }

        return DB::transaction(function () use ($userId, $partnerId, $stufeId, $kommentar, $tag): int {
            foreach ($this->faellig($tag, $partnerId) as $fall) {
                if ($fall['stufe'] !== null && $fall['stufe']['id'] === $stufeId) {
                    Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Mahnung vermerken', "Partner {$partnerId}", trim($kommentar));

                    return $this->eintragen($userId, $fall, $tag, null);
                }
            }
            throw new \DomainException('Für diesen Partner ist diese Stufe nicht (mehr) fällig; bitte die Liste neu laden.');
        });
    }

    /** Mahnsperre ab einem Tag, bis einschließlich $bis oder offen. @return int die ID der Sperre */
    public function sperren(int $partnerId, string $ab, ?string $bis, string $grund): int
    {
        $grund = trim($grund);
        if ($grund === '') {
            throw new \DomainException('Eine Mahnsperre braucht einen Grund (z. B. „Zahlung wird geklärt“).');
        }
        if ($bis !== null && $bis < $ab) {
            throw new \DomainException('Das Ende der Sperre liegt vor ihrem Beginn.');
        }

        return DB::transaction(function () use ($partnerId, $ab, $bis, $grund): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Mahnsperre setzen', "Partner {$partnerId}", $grund);

            return (int) DB::selectOne('insert into mahnsperre (partner_id, gueltig, grund) values (?, daterange(?::date, (?::date + 1)), ?) returning id',
                [$partnerId, $ab, $bis, $grund])->id;
        });
    }

    /** Beendet eine Sperre mit dem letzten gesperrten Tag (frühestens ihr Beginn, nie später als bisher). */
    public function sperreBeenden(int $sperreId, string $bis, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($sperreId, $bis, $kommentar): void {
            $s = DB::selectOne('select partner_id, lower(gueltig)::text as ab, (upper(gueltig) - 1)::text as bis from mahnsperre where id = ?', [$sperreId])
                ?? throw new \DomainException("Mahnsperre {$sperreId} gibt es nicht.");
            if ($bis < $s->ab) {
                throw new \DomainException('Die Sperre beginnt erst am '.Anzeige::datum($s->ab).'.');
            }
            if ($s->bis !== null && $bis > $s->bis) {
                throw new \DomainException('Eine Sperre wird nur verkürzt; für eine längere bitte eine neue setzen.');
            }
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Mahnsperre beenden', "Partner {$s->partner_id}", $kommentar);
            // Eine Zeile ist eine Reihe für sich; Zeitreihe schneidet halboffen und prüft die Rückwirkung (Fachkonzept 3.8)
            new Zeitreihe('mahnsperre', ['id' => $sperreId])->beenden(date('Y-m-d', (int) strtotime($bis.' +1 day')));
        });
    }

    /**
     * Sperren, die am Stichtag gelten oder später beginnen.
     *
     * @return list<\stdClass> id, partner_id, name, ab, bis (null = offen), grund
     */
    public function aktiveSperren(?string $tag = null): array
    {
        $tag ??= now()->toDateString();

        return array_values(DB::select(
            "select s.id, s.partner_id, lower(s.gueltig)::text as ab, (upper(s.gueltig) - 1)::text as bis, s.grund,
                    coalesce((select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = s.partner_id and n.gueltig @> ?::date),
                             (select o.name from organisationsname o where o.partner_id = s.partner_id and o.gueltig @> ?::date)) as name
               from mahnsperre s where upper_inf(s.gueltig) or upper(s.gueltig) > ?::date
              order by lower(s.gueltig), s.id",
            [$tag, $tag, $tag],
        ));
    }

    /**
     * Die Mahnungen eines Partners, neueste zuerst.
     *
     * @return list<\stdClass> id, tag, bezeichnung, betrag, nachricht_id, forderungen
     */
    public function vonPartner(int $partnerId): array
    {
        return array_values(DB::select(
            'select m.id, m.tag::text as tag, m.bezeichnung, m.betrag::text as betrag, m.nachricht_id,
                    (select count(*) from mahnung_forderung mf where mf.mahnung_id = m.id) as forderungen
               from mahnung m where m.schuldner_partner_id = ? and (m.nachricht_id is null or nachricht_freigegeben(m.nachricht_id)) order by m.tag desc, m.id desc',
            [$partnerId],
        ));
    }

    /** @param  Fall  $fall */
    private function eintragen(int $userId, array $fall, string $tag, ?int $nachricht): int
    {
        $stufe = $fall['stufe'] ?? throw new \LogicException('Ein Vorstandsfall ist keine Mahnung.');
        $id = (int) DB::selectOne(
            'insert into mahnung (schuldner_partner_id, mahnstufe_id, reihenfolge, bezeichnung, tag, betrag, nachricht_id, erstellt_von)
             values (?, ?, ?, ?, ?, ?, ?, ?) returning id',
            [$fall['partner_id'], $stufe['id'], $stufe['reihenfolge'], $stufe['bezeichnung'], $tag, $fall['betrag'], $nachricht, $userId],
        )->id;
        foreach ($fall['forderungen'] as $f) {
            DB::insert('insert into mahnung_forderung (mahnung_id, forderung_id, reihenfolge, offen) values (?, ?, ?, ?)',
                [$id, $f['id'], $stufe['reihenfolge'], $f['offen']]);
        }

        return $id;
    }

    /**
     * @param  Fall  $fall
     * @return array<string, string>
     */
    private static function werte(array $fall): array
    {
        $zeilen = array_map(fn (array $f): string => ($f['bezug'] ?? 'Forderung '.$f['id']).', fällig am '.Anzeige::datum($f['faellig_am'])
            .': '.Anzeige::euro($f['offen']), $fall['forderungen']);

        return [
            'mahnstufe' => (string) ($fall['stufe']['bezeichnung'] ?? ''),
            'betrag' => Anzeige::euro($fall['betrag']),
            'forderungen' => implode("\n", $zeilen),
        ];
    }

    /** @return list<\stdClass> */
    private function offeneForderungen(string $tag, ?int $nurPartner): array
    {
        return array_values(DB::select(
            "select f.id, f.schuldner_partner_id, f.bezug, f.faellig_am::text as faellig_am, o.offen::text as offen,
                    coalesce(l.reihenfolge, 0) as letzte_reihenfolge, l.tag::text as letzter_tag, l.bezeichnung as letzte_bezeichnung,
                    coalesce((select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = f.schuldner_partner_id and n.gueltig @> ?::date),
                             (select g.name from organisationsname g where g.partner_id = f.schuldner_partner_id and g.gueltig @> ?::date)) as name
               from forderung f
               join forderung_stand o on o.forderung_id = f.id
               left join lateral (select m.reihenfolge, m.bezeichnung,
                                         greatest(m.tag, (select a.entschieden_am::date from nachricht_ausgang a where a.nachricht_id = m.nachricht_id)) as tag
                                    from mahnung_forderung mf join mahnung m on m.id = mf.mahnung_id
                                   where mf.forderung_id = f.id and (m.nachricht_id is null or nachricht_freigegeben(m.nachricht_id)) order by m.reihenfolge desc limit 1) l on true
              where o.offen > 0 and f.faellig_am < ?::date
                and (?::bigint is null or f.schuldner_partner_id = ?)
                and o.laufstatus is null
                and (f.zahlweise is distinct from 'lastschrift'
                     or exists (select from ruecklastschrift r join lastschriftlauf_position p on p.id = r.lastschriftlauf_position_id where p.forderung_id = f.id))
                -- eine Mahnung liegt noch im Ausgang
                and not exists (select from mahnung_forderung mf join mahnung m on m.id = mf.mahnung_id
                                 join nachricht_ausgang a on a.nachricht_id = m.nachricht_id
                                 where mf.forderung_id = f.id and a.entschieden_am is null)
                and not exists (select from mahnsperre s where s.partner_id = f.schuldner_partner_id and s.gueltig @> ?::date)
                -- ausgebucht oder Ausbuchung beantragt: nicht mehr mahnen (7.10)
                and o.ausbuchung is null
              order by f.schuldner_partner_id, f.faellig_am, f.id",
            [$tag, $tag, $tag, $nurPartner, $nurPartner, $tag],
        ));
    }
}
