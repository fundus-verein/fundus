<?php

declare(strict_types=1);

namespace App\Lastschrift;

use App\Kassenbuch\Betrag;
use App\Partner\Zusammenfuehrung;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Rücklastschriften (Fachkonzept 8.4).
 *
 * Erfasst wird je zurückgegebener Position mit dem Rückgabegrund der Bank (SEPA-Code). Die
 * Zahlung der Position wird aufgehoben (E-34), die Forderung ist wieder offen und steht in der
 * Arbeitsliste „Rücklastschriften klären“, bis sie bezahlt oder gutgeschrieben ist.
 *
 * Folgeaktion nach Grund: Bei erloschenem oder gesperrtem Konto, fehlendem Mandat, Widerspruch
 * oder Tod schlägt Fundus vor, das Mandat ab dem Rückgabetag zu sperren. Dann zieht kein
 * späterer Lauf mehr ein, bis die Kasse mit dem Mitglied gesprochen und das Mandat entsperrt
 * oder ein neues erteilt ist. Bei fehlender Deckung bleibt das Mandat aktiv. Die Kasse
 * entscheidet jedes Mal selbst.
 *
 * Gebühren: Die Rückbuchung der Bank (Betrag plus Gebühr) bucht die Kasse im Kassenbuch als
 * Splittbuchung (10.4) und verknüpft den Kontoumsatz hier. Eine Weiterbelastung der Gebühr an
 * das Mitglied ist eine eigene Forderung (Vereinsparameter, Vorgabe nein).
 */
final class Ruecklastschriften
{
    /** Häufige Rückgabegründe (ISO 20022 ExternalReturnReason): Code => [Klartext, Mandat sperren vorschlagen] */
    public const array GRUENDE = [
        'AC01' => ['IBAN fehlerhaft', true],
        'AC04' => ['Konto erloschen', true],
        'AC06' => ['Konto gesperrt', true],
        'AG01' => ['Lastschrift auf diesem Konto nicht erlaubt', true],
        'AM04' => ['Deckung unzureichend', false],
        'MD01' => ['Kein gültiges Mandat', true],
        'MD06' => ['Widerspruch des Zahlers', true],
        'MD07' => ['Zahler verstorben', true],
        'MS02' => ['Zahler lehnt ab, ohne Grund', true],
        'MS03' => ['Grund nicht angegeben', false],
        'SL01' => ['Sonderdienst der Bank des Zahlers', false],
    ];

    public function __construct(
        private readonly Mandate $mandate,
        private readonly Vereinsparameter $parameter,
    ) {}

    /**
     * @return int die ID der Rücklastschrift
     *
     * @throws \DomainException wenn die Position nicht gutgeschrieben ist oder schon zurückkam
     */
    public function erfassen(int $userId, int $positionId, string $code, string $tag, ?int $kontoumsatzId, bool $mandatSperren, ?string $bemerkung = null, ?string $gebuehr = null): int
    {
        if ($gebuehr !== null && ! $this->gebuehrWeiterbelasten()) {
            throw new \DomainException('Der Verein belastet Rücklastschriftgebühren nicht weiter (Vereinsparameter).');
        }
        if (! array_key_exists($code, self::GRUENDE)) {
            throw new \DomainException("Den Rückgabegrund {$code} kennt Fundus nicht.");
        }
        if ($tag > now()->toDateString()) {
            throw new \DomainException('Der Rückgabetag liegt nicht in der Zukunft.');
        }
        $grund = self::GRUENDE[$code][0];

        return DB::transaction(function () use ($userId, $positionId, $code, $grund, $tag, $kontoumsatzId, $mandatSperren, $bemerkung, $gebuehr): int {
            $p = DB::selectOne(
                'select p.id, p.sepa_mandat_id, p.mandatsreferenz, l.faelligkeit::text as faelligkeit, z.id as zahlung_id,
                        z.aufgehoben_am is not null as aufgehoben
                   from lastschriftlauf_position p join lastschriftlauf l on l.id = p.lastschriftlauf_id
                   left join zahlung z on z.lastschriftlauf_position_id = p.id
                  where p.id = ?',
                [$positionId],
            ) ?? throw new \DomainException("Die Lastschriftposition {$positionId} gibt es nicht.");
            if ($p->zahlung_id === null) {
                throw new \DomainException('Eine Rücklastschrift lässt sich erst erfassen, wenn die Sammelgutschrift zugeordnet ist.');
            }
            if ($p->aufgehoben === true) {
                throw new \DomainException('Diese Lastschrift ist schon zurückgekommen.');
            }
            if ($tag < $p->faelligkeit) {
                throw new \DomainException('Der Rückgabetag liegt nicht vor dem Einzugstermin.');
            }

            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Rücklastschrift erfassen', "Lastschriftposition {$positionId}", $bemerkung);
            DB::update(
                'update zahlung set aufgehoben_am = now(), aufgehoben_von = ?, aufhebungsgrund = ? where id = ?',
                [$userId, "Rücklastschrift {$code}: {$grund}", $p->zahlung_id],
            );

            $gesperrt = false;
            if ($mandatSperren && $this->mandatAktiv((int) $p->sepa_mandat_id, $tag)) {
                $this->mandate->sperren((int) $p->sepa_mandat_id, $tag, "Rücklastschrift {$code}: {$grund}");
                $gesperrt = true;
            }

            $id = (int) DB::selectOne(
                'insert into ruecklastschrift (lastschriftlauf_position_id, zahlung_id, grund_code, grund, rueckgabetag, kontoumsatz_id, mandat_gesperrt, bemerkung, erfasst_von)
                 values (?, ?, ?, ?, ?, ?, ?, ?, ?) returning id',
                [$positionId, $p->zahlung_id, $code, $grund, $tag, $kontoumsatzId, $gesperrt, $bemerkung, $userId],
            )->id;
            if ($gebuehr !== null) {
                $this->belasten($id, $positionId, Betrag::pruefen($gebuehr), $tag);
            }
            // War der Schuldner beim Einreichen noch eigenständig und ist inzwischen in einen anderen Eintrag zusammengeführt,
            // gehört der wieder offene Posten (samt Gebühr) dorthin (30.11.2026, Fachkonzept 6.4)
            $schuldner = (int) DB::scalar('select f.schuldner_partner_id from lastschriftlauf_position p join forderung f on f.id = p.forderung_id where p.id = ?', [$positionId]);
            app(Zusammenfuehrung::class)->offenePostenNachholen($schuldner, "Rücklastschrift {$code} nach Zusammenführung", $userId);

            return $id;
        });
    }

    public function gebuehrWeiterbelasten(): bool
    {
        return $this->parameter->wert('lastschrift.gebuehr_weiterbelasten', now()->toDateString()) === true;
    }

    /** Eigene Forderung über die Gebühr der Bank; kein weiterer Einzug über das gestörte Mandat, darum Überweisung */
    private function belasten(int $ruecklastschriftId, int $positionId, string $gebuehr, string $tag): void
    {
        if (Betrag::cent($gebuehr) <= 0) {
            throw new \DomainException('Die Gebühr ist größer als null.');
        }
        $f = DB::selectOne('select f.schuldner_partner_id, f.mitgliedschaft_id, f.beitragsart_id from lastschriftlauf_position p join forderung f on f.id = p.forderung_id where p.id = ?', [$positionId]);
        if ($f?->beitragsart_id === null) {
            throw new \DomainException('Die Gebühr lässt sich hier nicht weiterbelasten.');
        }
        $bis = date('Y-m-d', (int) strtotime($tag.' +1 day'));
        $forderung = (int) DB::selectOne("insert into forderung (schuldner_partner_id, mitgliedschaft_id, beitragsart_id, leistungszeitraum, betrag, faellig_am, entstehungsgrund, zahlweise, bezug)
            values (?, ?, ?, daterange(?::date, ?::date), ?, ?, 'ruecklastschriftgebuehr', 'ueberweisung', ?) returning id",
            [$f->schuldner_partner_id, $f->mitgliedschaft_id, $f->beitragsart_id, $tag, $bis, $gebuehr, date('Y-m-d', (int) strtotime($tag.' +14 days')), 'Rücklastschriftgebühr vom '.Anzeige::datum($tag)])->id;
        DB::table('ruecklastschrift_gebuehr')->insert(['ruecklastschrift_id' => $ruecklastschriftId, 'forderung_id' => $forderung]);
    }

    /**
     * Vorschlag für die Gebühr: was die Bank als Entgelt ausweist, sonst um wie viel die Rückbuchung den Einzug
     * übersteigt. Bucht die Bank die Gebühr als eigenen Umsatz, gibt es keinen Vorschlag.
     */
    public static function gebuehr(\stdClass $umsatz): ?string
    {
        $differenz = abs(Betrag::cent((string) $umsatz->betrag)) - Betrag::cent((string) $umsatz->eingezogen);

        return $umsatz->bankgebuehr !== null ? (string) $umsatz->bankgebuehr : ($differenz > 0 ? Betrag::euro($differenz) : null);
    }

    /** Gebührenvorschlag, wenn die Kasse an der Position von Hand eine Rückbuchung wählt (die Differenz nur bei eindeutiger Referenz) */
    public function gebuehrVorschlag(int $positionId, int $kontoumsatzId): ?string
    {
        $u = DB::selectOne('select u.betrag::text as betrag, u.bankgebuehr::text as bankgebuehr, p.betrag::text as eingezogen
              from kontoumsatz u, lastschriftlauf_position p where u.id = ? and p.id = ?
               and (u.bankgebuehr is not null or u.ende_zu_ende_referenz = \'FUNDUS-L\' || p.lastschriftlauf_id || \'-P\' || p.id)', [$kontoumsatzId, $positionId]);

        return $u === null ? null : self::gebuehr($u);
    }

    /**
     * Rückläufer, die der Kontoauszug schon nennt: Abbuchungen mit der Ende-zu-Ende-Referenz einer
     * Fundus-Lastschrift (`FUNDUS-L{Lauf}-P{Position}`), deren Position gutgeschrieben und noch
     * nicht zurückgekommen ist. Der Rückgabegrund kommt aus dem Auszug, sofern er da steht.
     *
     * @return list<array{kontoumsatz_id: int, position_id: int, lauf_id: int, tag: string, betrag: string, kontoinhaber: string, code: string|null, grund: string|null, sperren: bool, gebuehr: string|null}>
     */
    public function ausKontoauszug(): array
    {
        $liste = [];
        foreach (DB::select(
            "select u.id, u.buchungstag::text as tag, u.betrag::text as betrag, u.rueckgabegrund, u.bankgebuehr::text as bankgebuehr, p.betrag::text as eingezogen, p.id as position_id,
                    p.lastschriftlauf_id, p.kontoinhaber
               from kontoumsatz u
               join lastschriftlauf_position p on u.ende_zu_ende_referenz = 'FUNDUS-L' || p.lastschriftlauf_id || '-P' || p.id
               join lastschriftlauf l on l.id = p.lastschriftlauf_id
               join zahlung z on z.lastschriftlauf_position_id = p.id
              where u.betrag < 0 and u.ende_zu_ende_referenz like 'FUNDUS-L%'
                and u.buchungstag >= l.faelligkeit
                and z.aufgehoben_am is null
                and not exists (select from ruecklastschrift r where r.lastschriftlauf_position_id = p.id or r.kontoumsatz_id = u.id)
              order by u.buchungstag, u.id",
        ) as $u) {
            $code = $u->rueckgabegrund !== null && array_key_exists((string) $u->rueckgabegrund, self::GRUENDE) ? (string) $u->rueckgabegrund : null;
            $liste[] = [
                'kontoumsatz_id' => (int) $u->id, 'position_id' => (int) $u->position_id, 'lauf_id' => (int) $u->lastschriftlauf_id,
                'tag' => (string) $u->tag, 'betrag' => (string) $u->betrag, 'kontoinhaber' => (string) $u->kontoinhaber,
                'code' => $code ?? ($u->rueckgabegrund === null ? null : (string) $u->rueckgabegrund),
                'grund' => $code === null ? null : self::GRUENDE[$code][0],
                'sperren' => $code !== null && self::GRUENDE[$code][1],
                'gebuehr' => self::gebuehr($u),
            ];
        }

        return $liste;
    }

    /**
     * Übernimmt Rückläufer aus dem Kontoauszug als Rücklastschriften, mit dem Grund der Bank und
     * dem Vorschlag zur Mandatssperre. Ohne bekannten Grund wird nichts übernommen; dann von Hand
     * an der Position erfassen.
     *
     * @param  list<int>  $kontoumsaetze
     * @param  bool  $gebuehren  die vorgeschlagenen Gebühren der Bank weiterbelasten
     * @return int Anzahl der erfassten Rücklastschriften
     */
    public function uebernehmen(int $userId, array $kontoumsaetze, bool $gebuehren = false): int
    {
        $vorschlaege = collect($this->ausKontoauszug())->keyBy('kontoumsatz_id');

        return DB::transaction(function () use ($userId, $kontoumsaetze, $vorschlaege, $gebuehren): int {
            $anzahl = 0;
            foreach (array_unique($kontoumsaetze) as $id) {
                $v = $vorschlaege->get($id) ?? throw new \DomainException("Der Kontoumsatz {$id} ist kein offener Rückläufer.");
                if ($v['grund'] === null) {
                    throw new \DomainException(sprintf('Den Rückgabegrund %s am Rückläufer vom %s kennt Fundus nicht; bitte an der Position von Hand erfassen.',
                        $v['code'] ?? '(keiner)', Anzeige::datum($v['tag'])));
                }
                $this->erfassen($userId, $v['position_id'], (string) $v['code'], $v['tag'], $id, $v['sperren'], 'aus dem Kontoauszug übernommen', $gebuehren ? $v['gebuehr'] : null);
                $anzahl++;
            }

            return $anzahl;
        });
    }

    /**
     * Abbuchungen auf dem Einzugskonto eines Laufs ab dem Einzugstermin, die noch keiner
     * Rücklastschrift gehören: Kandidaten für die Rückbuchung.
     *
     * @return array<int, string> kontoumsatz_id => Beschreibung
     */
    public function rueckbuchungen(int $laufId): array
    {
        $liste = [];
        foreach (DB::select(
            'select u.id, u.buchungstag::text as buchungstag, u.betrag::text as betrag, u.verwendungszweck
               from kontoumsatz u
              where u.geldkonto_id = (select d.geldkonto_id from lastschriftdatei d where d.lastschriftlauf_id = ? order by d.id desc limit 1)
                and u.betrag < 0 and u.buchungstag >= (select faelligkeit from lastschriftlauf where id = ?)
                and not exists (select from ruecklastschrift r where r.kontoumsatz_id = u.id)
              order by u.buchungstag, u.id',
            [$laufId, $laufId],
        ) as $u) {
            $liste[(int) $u->id] = Anzeige::datum((string) $u->buchungstag).': '.$u->betrag.' € '.($u->verwendungszweck ?? '');
        }

        return $liste;
    }

    /**
     * Rücklastschriften, deren Forderung noch offen ist: die Arbeitsliste „Rücklastschriften klären“.
     *
     * @return list<\stdClass> mit Lauf, Position, Forderung, Grund, Tag, Mandat gesperrt, offenem Betrag
     */
    public function offen(): array
    {
        return array_values(DB::select(
            'select r.id, r.grund_code, r.grund, r.rueckgabetag::text as rueckgabetag, r.mandat_gesperrt, r.kontoumsatz_id, p.lastschriftlauf_id,
                    p.id as position_id, p.forderung_id, p.mandatsreferenz, p.kontoinhaber, f.bezug, s.offen::text as offen
               from ruecklastschrift r
               join lastschriftlauf_position p on p.id = r.lastschriftlauf_position_id
               join forderung f on f.id = p.forderung_id
               join forderung_stand s on s.forderung_id = f.id
              where s.offen > 0
              order by r.rueckgabetag, r.id',
        ));
    }

    /**
     * Rücklastschriften eines Laufs je Position.
     *
     * @return array<int, \stdClass> lastschriftlauf_position_id => Rücklastschrift
     */
    public function zumLauf(int $laufId): array
    {
        $liste = [];
        foreach (DB::select(
            'select r.*, r.rueckgabetag::text as rueckgabetag from ruecklastschrift r
               join lastschriftlauf_position p on p.id = r.lastschriftlauf_position_id where p.lastschriftlauf_id = ?',
            [$laufId],
        ) as $r) {
            $liste[(int) $r->lastschriftlauf_position_id] = $r;
        }

        return $liste;
    }

    private function mandatAktiv(int $mandatId, string $tag): bool
    {
        return DB::table('sepa_mandat_zustand')->where('sepa_mandat_id', $mandatId)
            ->whereRaw('gueltig @> ?::date', [$tag])->value('status') === 'aktiv';
    }
}
