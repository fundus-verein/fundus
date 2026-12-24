<?php

declare(strict_types=1);

namespace App\Lastschrift;

use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigaben;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Geldkonten;
use App\Mitglieder\Mitgliedsnummer;
use App\Models\Partner;
use App\Support\Anzeige;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use App\Zugang\Rechtspruefung;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Lastschriftlauf, Schritte 1 bis 3 (Fachkonzept 8.3): Auswahl, Prüfung, Freigabe.
 *
 * Auswahl: offene Forderungen (Betrag minus Gutschriften) bis zum Tag „fällig bis“, die nicht schon
 * in einem Lauf stehen, der nicht verworfen ist, und die per Lastschrift zu zahlen sind. Bei
 * Beiträgen entscheidet die Beitragsvereinbarung am Einzugstermin (Zahlweise, Mandat), damit ein
 * später erteiltes Mandat oder ein Wechsel zur Überweisung zählt; sonst Zahlweise und Mandat der
 * Forderung. Die Forderung selbst bleibt unverändert (unveränderlich, 7.4).
 *
 * Prüfung je Position; jede Auffälligkeit macht sie zum Problemfall mit Grund, der Rest ist einziehbar:
 *   - Mandat vorhanden, am Einzugstermin aktiv, für Beiträge erteilt (I6);
 *   - Bankverbindung des Mandats gilt am Einzugstermin, IBAN mit gültiger Prüfziffer;
 *   - Mitgliedschaft am Einzugstermin aktiv oder ruhend;
 *   - Verwendungszweck aus der Vorlage höchstens 140 Zeichen, Pflichtplatzhalter gefüllt (I67).
 *
 * Erstellen schreibt Lauf, Positionen mit Momentaufnahme (G6) und das Ereignis „erstellt“. Die
 * Freigabe gibt eine zweite Person mit „Lastschriftlauf freigeben“, solange die Freigabe
 * eingeschaltet ist (I8, I63); sonst der Ersteller selbst, gekennzeichnet für die Nachkontrolle (I64).
 * Datei, Einreichung und Gutschrift folgen (Schritte 5 bis 7); nach der Widerspruchsfrist wird der
 * Lauf mit Bericht abgeschlossen (Schritt 9, 8.5).
 *
 * @phpstan-type Position array{forderung_id: int, mitgliedschaft_id: int|null, mitgliedsnummer: string|null, name: string|null,
 *     schuldner_partner_id: int, bezug: string, faellig_am: string, betrag: string, sepa_mandat_id: int|null,
 *     mandatsreferenz: string|null, mandat_erteilt_am: string|null, iban: string|null, bic: string|null, kontoinhaber: string|null,
 *     sequenz: string, verwendungszweck: string, gruende: list<string>, partner_id?: int}
 */
final class Lastschriftlaeufe
{
    public const array STATUS = ['erstellt' => 'erstellt, Freigabe offen', 'freigegeben' => 'freigegeben, Datei offen',
        'datei_erzeugt' => 'Datei erzeugt, Einreichung offen', 'eingereicht' => 'eingereicht, Gutschrift offen', 'gutgeschrieben' => 'gutgeschrieben', 'abgeschlossen' => 'abgeschlossen', 'verworfen' => 'verworfen'];

    /**
     * Widerspruchsfrist für autorisierte Lastschriften: acht Wochen ab Belastung (§ 675x Abs. 4 BGB,
     * Fachkonzept 8.5). Gesetzliche Frist, darum kein Vereinsparameter; die Datenbank prüft sie beim
     * Abschluss ebenfalls (Trigger lastschriftlauf_ereignis_pruefen).
     */
    public const int WIDERSPRUCH_TAGE = 56;

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Freigaben $freigaben,
        private readonly Mitgliedsnummer $nummer,
        private readonly Mandate $mandate,
    ) {}

    /**
     * @return array{einziehbar: list<Position>, problemfaelle: list<Position>, anzahl: int, summe: string, fehlt: list<string>, hindernisse: list<string>}
     */
    public function vorschau(string $faelligkeit, string $auswahlBis): array
    {
        $vorlage = (string) $this->parameter->wert('lastschrift.verwendungszweck', $faelligkeit);
        $genutzt = $this->genutzteMandate();
        $positionen = [];
        foreach ($this->auswahl($faelligkeit, $auswahlBis) as $z) {
            $positionen[] = $this->position($z, $faelligkeit, $vorlage, $genutzt);
        }
        // Namen der Mitglieder und der Schuldner; der Schuldner ist der Debitor, wenn kein abweichender Kontoinhaber an der Bankverbindung steht
        $namen = $this->namen(array_values(array_filter([...array_column($positionen, 'name'), ...array_column($positionen, 'schuldner_partner_id')])), $faelligkeit);
        foreach ($positionen as &$p) {
            // Wer in der Liste verlinkt wird: das Mitglied, sonst der Schuldner (V2, 6.12.2026)
            $p['partner_id'] = $p['name'] === null ? $p['schuldner_partner_id'] : (int) $p['name'];
            $p['name'] = $p['name'] === null ? null : ($namen[(int) $p['name']] ?? null);
            // Kontoinhaber „falls abweichend“ (8.2): leer heißt, das Mitglied selbst ist Kontoinhaber
            $p['kontoinhaber'] ??= $namen[$p['schuldner_partner_id']] ?? null;
            if ($p['kontoinhaber'] === null && $p['iban'] !== null) {
                $p['gruende'][] = 'Kontoinhaber nicht ermittelbar';
            }
            $p['verwendungszweck'] = $this->zweck($vorlage, $p);
            if ($p['mitgliedsnummer'] === null && str_contains($vorlage, '{mitgliedsnummer}')) {
                $p['gruende'][] = 'Verwendungszweck: keine Mitgliedsnummer';
            }
            if (mb_strlen($p['verwendungszweck']) > 140) {
                $p['gruende'][] = 'Verwendungszweck länger als 140 Zeichen ('.mb_strlen($p['verwendungszweck']).')';
            }
        }
        unset($p);

        $einziehbar = array_values(array_filter($positionen, fn (array $p): bool => $p['gruende'] === []));
        $problemfaelle = array_values(array_filter($positionen, fn (array $p): bool => $p['gruende'] !== []));
        $fehlt = [];
        foreach (['lastschrift.glaeubiger_id' => 'Gläubiger-Identifikationsnummer', 'lastschrift.name_bei_bank' => 'Vereinsname, wie bei der Bank geführt'] as $schluessel => $text) {
            if (blank($this->parameter->wert($schluessel, $faelligkeit))) {
                $fehlt[] = $text;
            }
        }

        $summe = Betrag::euro(array_sum(array_map(fn (array $p): int => Betrag::cent($p['betrag']), $einziehbar)));

        return [
            'einziehbar' => $einziehbar,
            'problemfaelle' => $problemfaelle,
            'anzahl' => count($einziehbar),
            'summe' => $summe,
            'fehlt' => $fehlt,
            'hindernisse' => array_values(array_filter([$this->terminHindernis($faelligkeit, now()->toDateString()), $this->limitHindernis($summe, $faelligkeit)])),
        ];
    }

    /**
     * Fällt der Einzugstermin auf einen Bankarbeitstag (TARGET2), und ist die Datei mit dem Einreichungsvorlauf noch
     * rechtzeitig bei der Bank (Fachkonzept 8.1, E7)? Sonst der Grund mit dem frühesten möglichen Termin.
     */
    public function terminHindernis(string $faelligkeit, string $heute): ?string
    {
        $vorlauf = (int) $this->parameter->wert('lastschrift.einreichung_vorlauf_bankarbeitstage', $heute);
        $frueh = Anzeige::datum(Bankarbeitstage::fruehesterTermin($heute, $vorlauf));
        if (! Bankarbeitstage::ist($faelligkeit)) {
            return 'Der '.Anzeige::datum($faelligkeit).' ist kein Bankarbeitstag (TARGET2: ohne Wochenende und Bankfeiertage). '
                .'Nächster Bankarbeitstag: '.Anzeige::datum(Bankarbeitstage::abHeute($faelligkeit)).'.';
        }
        $spaetestens = Bankarbeitstage::spaetesteEinreichung($faelligkeit, $vorlauf);
        if ($spaetestens < $heute) {
            return 'Mit '.$vorlauf.' Bankarbeitstag'.($vorlauf === 1 ? '' : 'en').' Vorlauf hätte die Datei spätestens am '.Anzeige::datum($spaetestens)
                .' bei der Bank sein müssen. Frühester möglicher Einzugstermin: '.$frueh.'.';
        }

        return null;
    }

    /** Liegt die Summe über dem Einreicherlimit der Bank (8.1, E7)? Ohne eingetragenes Limit nie. */
    public function limitHindernis(string $summe, string $faelligkeit): ?string
    {
        $limit = $this->parameter->wert('lastschrift.einreicherlimit', $faelligkeit);
        if ($limit === null || $limit === '' || Betrag::cent($summe) <= Betrag::cent((string) $limit)) {
            return null;
        }

        return 'Die Summe von '.Anzeige::euro($summe).' liegt über dem Einreicherlimit der Bank ('.Anzeige::euro((string) $limit).'). '
            .'Mit der Bank ein höheres Limit vereinbaren oder in mehreren Läufen einziehen (früheres „fällig bis“).';
    }

    /**
     * Erstellt den Lauf aus den einziehbaren Positionen der Vorschau (in derselben Transaktion neu gerechnet).
     *
     * @return int die ID des Laufs
     *
     * @throws \DomainException wenn nichts einziehbar ist, Gläubigerangaben fehlen oder der Termin nicht in der Zukunft liegt
     */
    public function erstellen(int $userId, string $faelligkeit, string $auswahlBis, ?string $kommentar = null): int
    {
        Rechtspruefung::verlangen(Recht::LastschriftErstellen, 'Dafür fehlt das Recht „Lastschrift erstellen“.');
        if ($faelligkeit <= now()->toDateString()) {
            throw new \DomainException('Der Einzugstermin muss in der Zukunft liegen; die Bank braucht Vorlauf.');
        }
        if (($termin = $this->terminHindernis($faelligkeit, now()->toDateString())) !== null) {
            throw new \DomainException($termin);
        }

        return DB::transaction(function () use ($userId, $faelligkeit, $auswahlBis, $kommentar): int {
            DB::select("select pg_advisory_xact_lock(hashtext('lastschriftlauf_erstellen'))");
            // Verfallene Mandate bekommen ihren Status, bevor ausgewählt wird (8.2: „setzt der Lastschriftlauf“)
            $this->mandate->verfallVermerken(now()->toDateString());
            $v = $this->vorschau($faelligkeit, $auswahlBis);
            if ($v['fehlt'] !== []) {
                throw new \DomainException('Es fehlt: '.implode(', ', $v['fehlt']).' (Verwaltung › Einrichtung › Lastschrift).');
            }
            if ($v['einziehbar'] === []) {
                throw new \DomainException('Es gibt keine einziehbare Forderung.');
            }
            if (($limit = $this->limitHindernis($v['summe'], $faelligkeit)) !== null) {
                throw new \DomainException($limit);
            }

            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Lastschriftlauf erstellen', 'Einzug am '.Anzeige::datum($faelligkeit), $kommentar);
            $lauf = (int) DB::selectOne(
                'insert into lastschriftlauf (faelligkeit, auswahl_bis, glaeubiger_id, name_bei_bank, anzahl, summe, erstellt_von)
                 values (?, ?, ?, ?, ?, ?, ?) returning id',
                [$faelligkeit, $auswahlBis, (string) $this->parameter->wert('lastschrift.glaeubiger_id', $faelligkeit),
                    (string) $this->parameter->wert('lastschrift.name_bei_bank', $faelligkeit), $v['anzahl'], $v['summe'], $userId],
            )->id;
            foreach ($v['einziehbar'] as $p) {
                DB::table('lastschriftlauf_position')->insert([
                    'lastschriftlauf_id' => $lauf, 'forderung_id' => $p['forderung_id'], 'sepa_mandat_id' => $p['sepa_mandat_id'],
                    'betrag' => $p['betrag'], 'sequenz' => $p['sequenz'], 'mandatsreferenz' => $p['mandatsreferenz'],
                    'mandat_erteilt_am' => $p['mandat_erteilt_am'], 'iban_verschluesselt' => Iban::verschluesseln((string) $p['iban']),
                    'iban_suchwert' => Iban::suchwert((string) $p['iban']), 'bic' => $p['bic'],
                    'kontoinhaber' => $p['kontoinhaber'], 'verwendungszweck' => $p['verwendungszweck'],
                ]);
            }
            DB::table('lastschriftlauf_ereignis')->insert(['lastschriftlauf_id' => $lauf, 'ereignis' => 'erstellt', 'von' => $userId, 'bemerkung' => $kommentar]);

            return $lauf;
        });
    }

    /**
     * Freigabe (Schritt 3). Ist die Freigabe für den Einzugstermin eingeschaltet, gibt eine andere
     * Person frei; sonst darf der Ersteller selbst, und das Ereignis trägt „ohne Zweitfreigabe“ (I64).
     */
    public function freigeben(int $userId, int $laufId, ?string $bemerkung = null): void
    {
        Rechtspruefung::verlangen(Recht::LastschriftFreigeben, 'Dafür fehlt das Recht „Lastschrift freigeben“.');
        DB::transaction(function () use ($userId, $laufId, $bemerkung): void {
            $lauf = $this->lauf($laufId);
            $verlangt = $this->freigaben->verlangt(Freigabeaktion::Lastschriftlauf, (string) $lauf->faelligkeit);
            $selbst = (int) $lauf->erstellt_von === $userId;
            if ($verlangt && ! $this->freigaben->darfFreigeben((int) $lauf->erstellt_von, $userId)) {
                throw new \DomainException('Diesen Lauf hast du erstellt; freigeben muss eine andere Person (Vier-Augen-Prinzip).');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Lastschriftlauf freigeben', "Lastschriftlauf {$laufId}", $bemerkung);
            DB::table('lastschriftlauf_ereignis')->insert([
                'lastschriftlauf_id' => $laufId, 'ereignis' => 'freigegeben', 'von' => $userId,
                'ohne_zweitfreigabe' => ! $verlangt && $selbst, 'bemerkung' => $bemerkung,
            ]);
        });
    }

    /** Verwerfen mit Grund; die Forderungen sind danach wieder frei für einen neuen Lauf. */
    public function verwerfen(int $userId, int $laufId, string $grund): void
    {
        Rechtspruefung::verlangen(Recht::LastschriftErstellen, 'Dafür fehlt das Recht „Lastschrift erstellen“.');
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        DB::transaction(function () use ($userId, $laufId, $grund): void {
            $this->lauf($laufId);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Lastschriftlauf verwerfen', "Lastschriftlauf {$laufId}", $grund);
            DB::table('lastschriftlauf_ereignis')->insert(['lastschriftlauf_id' => $laufId, 'ereignis' => 'verworfen', 'von' => $userId, 'bemerkung' => trim($grund)]);
        });
    }

    /**
     * Schließt einen gutgeschriebenen Lauf nach der Widerspruchsfrist ab (Schritt 9, 8.5). Danach
     * gelten seine Zahlungen nicht mehr als vorläufig; eine Rücklastschrift wegen fehlenden
     * Mandats (bis 13 Monate) lässt sich weiter erfassen.
     */
    public function abschliessen(int $userId, int $laufId, string $tag, ?string $bemerkung = null): void
    {
        Rechtspruefung::verlangen(Recht::LastschriftErstellen, 'Dafür fehlt das Recht „Lastschrift erstellen“.');
        if ($tag > now()->toDateString()) {
            throw new \DomainException('Der Abschlusstag liegt nicht in der Zukunft.');
        }
        DB::transaction(function () use ($userId, $laufId, $tag, $bemerkung): void {
            $lauf = $this->lauf($laufId);
            $ab = Carbon::parse((string) $lauf->faelligkeit)->addDays(self::WIDERSPRUCH_TAGE)->toDateString();
            if ($tag < $ab) {
                throw new \DomainException('Abschließen geht frühestens am '.Anzeige::datum($ab).', acht Wochen nach dem Einzug (Widerspruchsfrist, 8.5).');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Lastschriftlauf abschließen', "Lastschriftlauf {$laufId}", $bemerkung);
            DB::table('lastschriftlauf_ereignis')->insert([
                'lastschriftlauf_id' => $laufId, 'ereignis' => 'abgeschlossen', 'von' => $userId, 'tag' => $tag, 'bemerkung' => $bemerkung,
            ]);
        });
    }

    /**
     * Bericht eines Laufs: eingereicht, ausgeschlossen, gutgeschrieben, zurückgekommen, verblieben.
     *
     * @return array{eingereicht: int, eingereicht_summe: string, ausgeschlossen: int, gutgeschrieben: int, gutgeschrieben_summe: string,
     *     zurueck: int, zurueck_summe: string, verblieben: int, verblieben_summe: string, noch_offen: int}
     */
    public function bericht(int $laufId): array
    {
        $b = DB::selectOne(
            'select count(*) filter (where p.ausgeschlossen_am is null) as eingereicht,
                    coalesce(sum(p.betrag) filter (where p.ausgeschlossen_am is null), 0)::text as eingereicht_summe,
                    count(p.ausgeschlossen_am) as ausgeschlossen,
                    count(z.id) as gutgeschrieben, coalesce(sum(z.betrag), 0)::text as gutgeschrieben_summe,
                    count(r.id) as zurueck, coalesce(sum(z.betrag) filter (where r.id is not null), 0)::text as zurueck_summe,
                    count(*) filter (where r.id is not null and exists (
                        select from forderung_stand s where s.forderung_id = p.forderung_id and s.offen > 0)) as noch_offen
               from lastschriftlauf_position p
               left join zahlung z on z.lastschriftlauf_position_id = p.id
               left join ruecklastschrift r on r.lastschriftlauf_position_id = p.id
              where p.lastschriftlauf_id = ?',
            [$laufId],
        ) ?? throw new \DomainException("Lastschriftlauf {$laufId} gibt es nicht.");

        return [
            'eingereicht' => (int) $b->eingereicht, 'eingereicht_summe' => Betrag::pruefen((string) $b->eingereicht_summe),
            'ausgeschlossen' => (int) $b->ausgeschlossen,
            'gutgeschrieben' => (int) $b->gutgeschrieben, 'gutgeschrieben_summe' => Betrag::pruefen((string) $b->gutgeschrieben_summe),
            'zurueck' => (int) $b->zurueck, 'zurueck_summe' => Betrag::pruefen((string) $b->zurueck_summe),
            'verblieben' => (int) $b->gutgeschrieben - (int) $b->zurueck,
            'verblieben_summe' => Betrag::euro(Betrag::cent((string) $b->gutgeschrieben_summe) - Betrag::cent((string) $b->zurueck_summe)),
            'noch_offen' => (int) $b->noch_offen,
        ];
    }

    /**
     * Gutgeschriebene Läufe, deren Widerspruchsfrist vorbei ist (Arbeitsliste „Lastschriftläufe abschließen“).
     *
     * @return list<\stdClass>
     */
    public function abzuschliessen(): array
    {
        return array_values(array_filter($this->laeufe(),
            fn (\stdClass $l): bool => $l->status === 'gutgeschrieben' && (string) $l->abschliessbar_ab <= now()->toDateString()));
    }

    /**
     * Wohin ein Lauf führt (Verknüpfungen V6/V7, 6.12.2026): der Umsatz der Sammelgutschrift im Kassenbuch
     * und die Beitragsläufe, aus denen die Forderungen stammen. Damit springt die Kasse vom Lauf ins Kassenbuch
     * und zurück zum Beitragslauf, statt beides über Datum und Betrag zu suchen.
     *
     * @return array{sammelgutschrift: ?int, beitragslaeufe: list<array{beitragsart_id: int, beitragsjahr: int}>}
     */
    public function bezuege(int $laufId): array
    {
        $umsatz = DB::selectOne(
            'select min(z.kontoumsatz_id) as id from zahlung z join lastschriftlauf_position p on p.id = z.lastschriftlauf_position_id
              where p.lastschriftlauf_id = ?',
            [$laufId],
        );
        $laeufe = DB::select(
            'select distinct b.beitragsart_id, b.beitragsjahr from lastschriftlauf_position p join forderung f on f.id = p.forderung_id
               join beitragslauf b on b.id = f.beitragslauf_id where p.lastschriftlauf_id = ? order by b.beitragsjahr, b.beitragsart_id',
            [$laufId],
        );

        return [
            'sammelgutschrift' => $umsatz?->id === null ? null : (int) $umsatz->id,
            'beitragslaeufe' => array_values(array_map(fn (\stdClass $b): array => ['beitragsart_id' => (int) $b->beitragsart_id, 'beitragsjahr' => (int) $b->beitragsjahr], $laeufe)),
        ];
    }

    /**
     * Läufe mit ihren Zahlen, wie die Statistik sie zählt (Fachkonzept 8, 16; 6.12.2026): Lastschriften und Summe
     * ohne ausgeschlossene Positionen, dazu die Rücklastschriften. Grundlage der Liste „Alle Läufe“.
     *
     * @param  int|null  $jahr  Jahr der Fälligkeit
     * @param  list<string>  $status  Werte aus STATUS, leer = alle
     * @return list<\stdClass>
     */
    public function uebersicht(?int $jahr = null, array $status = []): array
    {
        return array_values(DB::select(
            'select l.id, l.faelligkeit::text as faelligkeit, x.status,
                    (select count(*) from lastschriftlauf_position p where p.lastschriftlauf_id = l.id and p.ausgeschlossen_am is null) as lastschriften,
                    (select coalesce(sum(p.betrag), 0)::text from lastschriftlauf_position p where p.lastschriftlauf_id = l.id and p.ausgeschlossen_am is null) as summe,
                    (select count(*) from lastschriftlauf_position p join ruecklastschrift r on r.lastschriftlauf_position_id = p.id
                      where p.lastschriftlauf_id = l.id and p.ausgeschlossen_am is null) as rueck
               from lastschriftlauf l cross join lateral (select lastschriftlauf_status(l.id) as status) x
              where (?::int is null or extract(year from l.faelligkeit) = ?::int)
                and (?::text[] is null or x.status = any(?::text[]))
              order by l.faelligkeit desc, l.id desc',
            [$jahr, $jahr, ...array_fill(0, 2, $status === [] ? null : '{'.implode(',', $status).'}')],
        ));
    }

    /**
     * Alle Läufe mit Status, neueste zuerst.
     *
     * @return list<\stdClass>
     */
    public function laeufe(): array
    {
        return array_values(DB::select(
            "select l.id, l.faelligkeit::text as faelligkeit, l.auswahl_bis::text as auswahl_bis, l.anzahl, l.summe::text as summe,
                    l.erstellt_am, l.erstellt_von, u.name as ersteller, lastschriftlauf_status(l.id) as status,
                    (select fu.name from lastschriftlauf_ereignis e join users fu on fu.id = e.von
                      where e.lastschriftlauf_id = l.id and e.ereignis = 'freigegeben' order by e.id desc limit 1) as freigeber,
                    (select e.ohne_zweitfreigabe from lastschriftlauf_ereignis e
                      where e.lastschriftlauf_id = l.id and e.ereignis = 'freigegeben' order by e.id desc limit 1) as ohne_zweitfreigabe,
                    (select e.bemerkung from lastschriftlauf_ereignis e
                      where e.lastschriftlauf_id = l.id and e.ereignis = 'verworfen' order by e.id desc limit 1) as verwerfungsgrund,
                    (select e.tag::text from lastschriftlauf_ereignis e
                      where e.lastschriftlauf_id = l.id and e.ereignis = 'eingereicht' order by e.id desc limit 1) as eingereicht_am,
                    (select e.tag::text from lastschriftlauf_ereignis e
                      where e.lastschriftlauf_id = l.id and e.ereignis = 'abgeschlossen' order by e.id desc limit 1) as abgeschlossen_am,
                    (l.faelligkeit + ?::integer)::text as abschliessbar_ab
               from lastschriftlauf l join users u on u.id = l.erstellt_von
              order by l.faelligkeit desc, l.id desc",
            [self::WIDERSPRUCH_TAGE],
        ));
    }

    /**
     * Positionen eines Laufs (Momentaufnahme) mit Bezug der Forderung, Mitgliedsnummer und Name am Einzugstermin.
     *
     * @return list<\stdClass>
     */
    public function positionen(int $laufId): array
    {
        $tag = (string) $this->lauf($laufId)->faelligkeit;
        $zeilen = array_values(DB::select(
            'select p.*, p.betrag::text as betrag, p.mandat_erteilt_am::text as mandat_erteilt_am, f.bezug, f.faellig_am::text as faellig_am,
                    f.mitgliedschaft_id, f.schuldner_partner_id, ms.mitgliedsnummer, ms.partner_id as mitglied_partner_id
               from lastschriftlauf_position p join forderung f on f.id = p.forderung_id
               left join mitgliedschaft ms on ms.id = f.mitgliedschaft_id
              where p.lastschriftlauf_id = ? order by ms.mitgliedsnummer nulls last, p.id',
            [$laufId],
        ));
        $namen = $this->namen(array_values(array_filter(array_map(fn (\stdClass $z): ?string => $z->mitglied_partner_id === null ? null : (string) $z->mitglied_partner_id, $zeilen))), $tag);
        foreach ($zeilen as $z) {
            $z->iban = Iban::entschluesseln($z->iban_verschluesselt);
            $z->name = $z->mitglied_partner_id === null ? null : ($namen[(int) $z->mitglied_partner_id] ?? null);
            $z->mitgliedsnummer = $z->mitgliedsnummer === null ? null : $this->nummer->anzeigen((int) $z->mitgliedsnummer, $tag);
        }

        return $zeilen;
    }

    private function lauf(int $laufId): \stdClass
    {
        return DB::selectOne('select l.*, l.faelligkeit::text as faelligkeit from lastschriftlauf l where l.id = ?', [$laufId])
            ?? throw new \DomainException("Lastschriftlauf {$laufId} gibt es nicht.");
    }

    /**
     * Offene Forderungen bis „fällig bis“, die per Lastschrift zu zahlen sind, mit Mandat und
     * Bankverbindung am Einzugstermin.
     *
     * @return list<\stdClass>
     */
    private function auswahl(string $faelligkeit, string $auswahlBis): array
    {
        return array_values(DB::select(
            "with offen as (
                -- Wirksam Ausgebuchtes ist nicht mehr offen; eine wartende Ausbuchung lässt die Forderung liegen (7.10)
                select f.*, s.offen as rest
                  from forderung f
                  join forderung_stand s on s.forderung_id = f.id
                 where f.faellig_am <= ?::date
                   and s.ausbuchung is distinct from 'wartet'
                   and not exists (select from lastschriftlauf_position p where p.forderung_id = f.id and lastschriftposition_bindet(p.id))
             ),
             weg as (
                select o.*, vz.zahlweise as v_zahlweise, vz.sepa_mandat_id as v_mandat,
                       vz.id is not null and ms.partner_id = o.schuldner_partner_id as v_gilt
                  from offen o
                  left join mitgliedschaft ms on ms.id = o.mitgliedschaft_id
                  left join beitragsvereinbarung v on v.mitgliedschaft_id = o.mitgliedschaft_id and v.beitragsart_id = o.beitragsart_id
                  left join beitragsvereinbarung_zustand vz on vz.beitragsvereinbarung_id = v.id and vz.gueltig @> ?::date
                 where o.rest > 0
             )
             select w.id as forderung_id, w.mitgliedschaft_id, w.schuldner_partner_id, w.bezug, w.faellig_am::text as faellig_am,
                    w.rest::text as betrag, ms.mitgliedsnummer, ms.partner_id as mitglied_partner_id,
                    (select s.status from mitgliedschaft_status s where s.mitgliedschaft_id = w.mitgliedschaft_id and s.gueltig @> ?::date) as mitgliedsstatus,
                    m.id as sepa_mandat_id, m.mandatsreferenz, m.erteilt_am::text as mandat_erteilt_am, m.zweck, m.partner_id as mandat_partner_id,
                    m.uebernahme_genutzt, sepa_mandat_verfaellt_am(m.id)::text as verfaellt_am, mz.status as mandatsstatus, bz.iban_verschluesselt, bz.bic, bz.kontoinhaber
               from weg w
               left join mitgliedschaft ms on ms.id = w.mitgliedschaft_id
               left join sepa_mandat m on m.id = case when w.v_gilt then w.v_mandat else w.sepa_mandat_id end
               left join sepa_mandat_zustand mz on mz.sepa_mandat_id = m.id and mz.gueltig @> ?::date
               left join bankverbindung_zustand bz on bz.bankverbindung_id = mz.bankverbindung_id and bz.gueltig @> ?::date
              where case when w.v_gilt then w.v_zahlweise = 'lastschrift' else w.zahlweise = 'lastschrift' end
              order by ms.mitgliedsnummer nulls last, w.faellig_am, w.id",
            [$auswahlBis, $faelligkeit, $faelligkeit, $faelligkeit, $faelligkeit],
        ));
    }

    /**
     * @param  array<int, true>  $genutzt  Mandate, die schon in einem eingereichten Lauf standen
     * @return Position
     */
    private function position(\stdClass $z, string $faelligkeit, string $vorlage, array $genutzt): array
    {
        $nurRcur = (bool) $this->parameter->wert('lastschrift.nur_rcur', $faelligkeit);
        $gruende = [];
        $z->iban = Iban::entschluesseln($z->iban_verschluesselt);
        if ($z->sepa_mandat_id === null) {
            $gruende[] = 'kein SEPA-Mandat';
        } elseif ($z->mandatsstatus !== 'aktiv') {
            $gruende[] = "Mandat {$z->mandatsreferenz} am ".Anzeige::datum($faelligkeit).' nicht aktiv ('.($z->mandatsstatus ?? 'ohne Zustand').')';
        } elseif ($faelligkeit >= (string) $z->verfaellt_am) {
            $gruende[] = "Mandat {$z->mandatsreferenz} am ".Anzeige::datum((string) $z->verfaellt_am).' verfallen (36 Monate ohne Lastschrift, 8.2)';
        } elseif ((int) $z->mandat_partner_id !== (int) $z->schuldner_partner_id) {
            $gruende[] = "Mandat {$z->mandatsreferenz} gehört nicht dem Schuldner";
        } elseif ($z->zweck !== 'beitrag') {
            $gruende[] = "Mandat {$z->mandatsreferenz} ist nicht für Beiträge erteilt";
        } elseif ($z->iban === null) {
            $gruende[] = 'keine gültige Bankverbindung am Einzugstermin';
        } elseif (! Geldkonten::ibanGueltig((string) $z->iban)) {
            $gruende[] = 'IBAN mit falscher Prüfziffer';
        }
        // Eingezogen wird nur bei laufender Mitgliedschaft (aktiv oder ruhend); beantragt, abgelehnt
        // oder beendet heißt: erst klären (Fachkonzept 8.3 Schritt 2)
        if ($z->mitgliedschaft_id !== null && ! in_array($z->mitgliedsstatus, ['aktiv', 'ruhend'], true)) {
            $gruende[] = 'Mitgliedschaft am Einzugstermin nicht laufend ('.($z->mitgliedsstatus ?? 'beendet').')';
        }

        $mandat = $z->sepa_mandat_id === null ? null : (int) $z->sepa_mandat_id;

        return [
            'forderung_id' => (int) $z->forderung_id,
            'mitgliedschaft_id' => $z->mitgliedschaft_id === null ? null : (int) $z->mitgliedschaft_id,
            'mitgliedsnummer' => $z->mitgliedsnummer === null ? null : $this->nummer->anzeigen((int) $z->mitgliedsnummer, $faelligkeit),
            // vorläufig die Partner-ID; vorschau() setzt den Namen
            'name' => $z->mitglied_partner_id === null ? null : (string) $z->mitglied_partner_id,
            'schuldner_partner_id' => (int) $z->schuldner_partner_id,
            'bezug' => (string) $z->bezug,
            'faellig_am' => (string) $z->faellig_am,
            'betrag' => Betrag::pruefen((string) $z->betrag),
            'sepa_mandat_id' => $mandat,
            'mandatsreferenz' => $z->mandatsreferenz,
            'mandat_erteilt_am' => $z->mandat_erteilt_am,
            'iban' => $z->iban,
            'bic' => $z->bic,
            'kontoinhaber' => $z->kontoinhaber,
            // Erstlastschrift, solange das Mandat in keinem eingereichten Lauf stand und nicht übernommen genutzt ist. Mit
            // lastschrift.nur_rcur alles als Folgelastschrift (SEPA-Regelwerk seit 2016 erlaubt; 21.11.2026): eine
            // Sammelbuchung statt zwei
            'sequenz' => $mandat !== null && ($nurRcur || isset($genutzt[$mandat]) || $z->uebernahme_genutzt === true) ? 'RCUR' : 'FRST',
            'verwendungszweck' => '',
            'gruende' => $gruende,
        ];
    }

    /** @return array<int, true> */
    private function genutzteMandate(): array
    {
        $ids = DB::table('lastschriftlauf_position as p')
            ->whereRaw("lastschriftlauf_status(p.lastschriftlauf_id) in ('eingereicht', 'gutgeschrieben', 'abgeschlossen')")
            // eine Rücklastschrift nach der Gutschrift ändert nichts daran, dass das Mandat genutzt ist
            ->whereNull('p.ausgeschlossen_am')
            ->distinct()->pluck('p.sepa_mandat_id')->all();

        return array_fill_keys(array_map('intval', $ids), true);
    }

    /** @param  Position  $p */
    private function zweck(string $vorlage, array $p): string
    {
        return trim((string) preg_replace('/\s+/', ' ', strtr($vorlage, [
            '{mitgliedsnummer}' => (string) $p['mitgliedsnummer'],
            '{bezug}' => $p['bezug'],
            '{name}' => (string) $p['name'],
        ])));
    }

    /**
     * @param  list<int|string>  $partnerIds
     * @return array<int, string>
     */
    private function namen(array $partnerIds, string $stichtag): array
    {
        $namen = [];
        foreach (array_chunk(array_unique($partnerIds), 1000) as $teil) {
            $namen += Partner::zumStichtag($stichtag)->whereIn('partner.id', $teil)->get()
                ->mapWithKeys(fn (Partner $p): array => [(int) $p->id => (string) $p->getAttribute('anzeigename')])->all();
        }

        return $namen;
    }
}
