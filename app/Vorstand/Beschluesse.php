<?php

declare(strict_types=1);

namespace App\Vorstand;

use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Die Entscheidungsdatenbank (Fachkonzept 12.4): das Gedächtnis des Vereins.
 *
 * Ein Beschluss ist unveränderlich: Wortlaut, Gremium, Datum, Nummer, Dauerwirkung und Regelungszeitraum
 * werden einmal erfasst und nie geändert (die Anwendung darf `beschluss` nur anfügen). Eine Änderung ist
 * ein neuer Beschluss mit Verweis („ändert“, „hebt auf“); der alte bekommt dann ab dem Tag, an dem der
 * neue wirkt, den Stand „aufgehoben“. Nur dieser Stand hat einen Verlauf (beschluss_zustand).
 *
 * Die Nummer ist je Gremium und Jahr lückenlos (z. B. V-2026-017) und wird nach dem Format am
 * Beschlusstag als fertiger Text gespeichert (Vereinsparameter beschluss.nummer_format).
 */
final class Beschluesse
{
    /** @var array<string, string> */
    public const VERFAHREN = [
        'sitzung' => 'Sitzung',
        'umlauf' => 'Umlauf',
        'einzelentscheidung' => 'Einzelentscheidung',
    ];

    /** @var array<string, string> */
    public const STATUS = ['gueltig' => 'gültig', 'erledigt' => 'erledigt', 'aufgehoben' => 'aufgehoben'];

    /** Verweis vom neuen auf den alten Beschluss … @var array<string, string> */
    public const VERWEIS = ['aendert' => 'ändert', 'hebt_auf' => 'hebt auf', 'ergaenzt' => 'ergänzt', 'setzt_um' => 'setzt um'];

    /** … und dieselbe Kette vom alten aus gelesen. @var array<string, string> */
    public const VERWEIS_RUECKWAERTS = ['aendert' => 'geändert durch', 'hebt_auf' => 'aufgehoben durch', 'ergaenzt' => 'ergänzt durch', 'setzt_um' => 'umgesetzt durch'];

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /**
     * Beschluss erfassen.
     *
     * @param  string|null  $regelungAb  nur bei Dauerwirkung: ab wann die Regelung gilt (Vorgabe: Beschlusstag)
     * @param  string|null  $regelungBis  nur bei Dauerwirkung: erster Tag, an dem sie nicht mehr gilt (leer = unbefristet)
     * @param  list<string>  $schlagworte
     * @param  list<array{bezug_id: int, art: string}>  $verweise  auf frühere Beschlüsse
     * @param  bool  $erledigt  schon mit dem Beschluss umgesetzt (z. B. eine Wahl)
     * @return int die ID des neuen Beschlusses
     */
    public function erfassen(
        int $gremiumId,
        string $gefasstAm,
        string $verfahren,
        string $titel,
        string $wortlaut,
        ?string $ergebnis = null,
        ?string $begruendung = null,
        bool $dauerwirkung = false,
        ?string $regelungAb = null,
        ?string $regelungBis = null,
        ?string $betrag = null,
        ?string $haushaltsposten = null,
        array $schlagworte = [],
        array $verweise = [],
        bool $erledigt = false,
    ): int {
        if (! array_key_exists($verfahren, self::VERFAHREN)) {
            throw new \InvalidArgumentException("Unbekanntes Verfahren: {$verfahren}");
        }
        $regelungAb = $dauerwirkung ? ($regelungAb ?? $gefasstAm) : null;
        $regelungBis = $dauerwirkung ? $regelungBis : null;
        if ($regelungBis !== null && $regelungBis <= (string) $regelungAb) {
            throw new \DomainException('Die Regelung muss nach ihrem Beginn enden.');
        }

        return DB::transaction(function () use ($gremiumId, $gefasstAm, $verfahren, $titel, $wortlaut, $ergebnis, $begruendung,
            $dauerwirkung, $regelungAb, $regelungBis, $betrag, $haushaltsposten, $schlagworte, $verweise, $erledigt): int {
            $gremium = app(Gremien::class)->am($gremiumId, $gefasstAm);
            if ($gremium === null) {
                throw new \DomainException('Das Gremium besteht am '.Anzeige::datum($gefasstAm).' nicht.');
            }

            $jahr = (int) substr($gefasstAm, 0, 4);
            // Sperre je Gremium (über seine Zustände; den Anker darf die Anwendung nicht sperren, sie darf
            // ihn nur anfügen): Zwei gleichzeitige Beschlüsse bekämen sonst dieselbe laufende Nummer
            DB::select('select id from gremium_zustand where gremium_id = ? for update', [$gremiumId]);
            $lfd = 1 + (int) DB::table('beschluss')->where('gremium_id', $gremiumId)->where('jahr', $jahr)->max('lfd');
            $nummer = self::formatieren((string) $this->parameter->wert('beschluss.nummer_format', $gefasstAm), $gremium->kuerzel, $jahr, $lfd);

            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, "Beschluss {$nummer} erfassen");

            $id = (int) DB::selectOne(
                'insert into beschluss (nummer, gremium_id, jahr, lfd, gefasst_am, verfahren, titel, wortlaut, ergebnis, begruendung, angelegt_von,
                                        dauerwirkung, regelung_ab, regelung_bis, betrag, haushaltsposten)
                 values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) returning id',
                [$nummer, $gremiumId, $jahr, $lfd, $gefasstAm, $verfahren, trim($titel), trim($wortlaut),
                    self::leerAlsNull($ergebnis), self::leerAlsNull($begruendung), Auth::id(),
                    $dauerwirkung, $regelungAb, $regelungBis, self::leerAlsNull($betrag), self::leerAlsNull($haushaltsposten)],
            )->id;

            $this->stand($id)->fortschreiben($gefasstAm, ['status' => $erledigt ? 'erledigt' : 'gueltig', 'vermerk' => null]);
            $this->schlagworteEinfuegen($id, $schlagworte);

            foreach ($verweise as $verweis) {
                $this->verweisen($id, $nummer, (int) $verweis['bezug_id'], $verweis['art'], $regelungAb ?? $gefasstAm);
            }

            return $id;
        });
    }

    /**
     * Ein Beschluss ist nie zustande gekommen, weil sein Ergebnis falsch erfasst war (Berichtigung eines
     * Versammlungsergebnisses, Fachkonzept 14.1). Der Beschluss bleibt mit Nummer und Wortlaut stehen, damit die
     * Nummernfolge lückenlos bleibt; sein Stand ist ab dem Beschlusstag „aufgehoben“ mit dem Vermerk. Spätere
     * Stände (z. B. „erledigt“) entfallen, weil es nichts umzusetzen gab.
     */
    public function nichtGefasst(int $id, string $vermerk): void
    {
        DB::transaction(function () use ($id, $vermerk): void {
            $b = DB::table('beschluss')->where('id', $id)->first(['nummer', 'gefasst_am']) ?? throw new \DomainException('Diesen Beschluss gibt es nicht.');
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, "Beschluss {$b->nummer} nicht gefasst", kommentar: $vermerk);
            $this->stand($id)->fortschreiben((string) $b->gefasst_am, ['status' => 'aufgehoben', 'vermerk' => $vermerk], Folgezustaende::Ersetzen);
        });
    }

    /** Beschluss als umgesetzt vermerken (Umsetzungskontrolle, 12.4). */
    public function erledigen(int $id, string $am, ?string $vermerk = null): void
    {
        DB::transaction(function () use ($id, $am, $vermerk): void {
            $stand = $this->stand($id)->am($am);
            if ($stand === null || $stand->status !== 'gueltig') {
                throw new \DomainException('Erledigen geht nur bei einem Beschluss, der an diesem Tag gültig ist.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Beschluss erledigt', kommentar: self::leerAlsNull($vermerk));
            $this->stand($id)->fortschreiben($am, ['status' => 'erledigt', 'vermerk' => self::leerAlsNull($vermerk)], Folgezustaende::Ersetzen);
        });
    }

    /** @param  list<string>  $schlagworte  ersetzt die bisherigen Schlagworte */
    public function schlagworteSetzen(int $id, array $schlagworte): void
    {
        DB::transaction(function () use ($id, $schlagworte): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Schlagworte eines Beschlusses');
            DB::delete('delete from beschluss_schlagwort where beschluss_id = ?', [$id]);
            $this->schlagworteEinfuegen($id, $schlagworte);
        });
    }

    /** Stand am Stichtag: gueltig, erledigt, aufgehoben (oder null vor dem Beschlusstag). */
    public function statusAm(int $id, string $stichtag): ?string
    {
        return $this->stand($id)->am($stichtag)?->status;
    }

    /**
     * Verlauf des Stands, älteste zuerst: zeigt auch einen schon beschlossenen späteren Wechsel
     * („ab 01.01.2027 aufgehoben“), der heute noch nicht wirkt.
     *
     * @return list<array{ab: string, status: string, vermerk: ?string}>
     */
    public function verlauf(int $id): array
    {
        return array_values(array_map(fn (\stdClass $z): array => ['ab' => (string) $z->ab, 'status' => (string) $z->status, 'vermerk' => $z->vermerk],
            DB::select('select lower(gueltig)::text as ab, status, vermerk from beschluss_zustand where beschluss_id = ? order by lower(gueltig)', [$id])));
    }

    /**
     * „Gültige Regelungen heute“ (12.4): Beschlüsse mit Dauerwirkung, deren Regelung am Stichtag gilt
     * und die an dem Tag weder aufgehoben noch erledigt sind.
     *
     * @return list<int>
     */
    public function gueltigeRegelungen(string $stichtag): array
    {
        return array_values(array_map(fn (\stdClass $z): int => (int) $z->id, DB::select(
            "select b.id from beschluss b
               join beschluss_zustand z on z.beschluss_id = b.id and z.gueltig @> ?::date and z.status = 'gueltig'
              where b.dauerwirkung and daterange(b.regelung_ab, b.regelung_bis) @> ?::date
              order by b.gefasst_am, b.id",
            [$stichtag, $stichtag],
        )));
    }

    /**
     * Die Beschlusskette in beide Richtungen: worauf dieser Beschluss verweist und was später auf ihn verweist.
     *
     * @return list<array{richtung: string, art: string, text: string, id: int, nummer: string, titel: string}>
     */
    public function kette(int $id): array
    {
        $kette = [];
        foreach (DB::select('select v.art, b.id, b.nummer, b.titel from beschluss_verweis v join beschluss b on b.id = v.bezug_id
                              where v.beschluss_id = ? order by b.gefasst_am', [$id]) as $v) {
            $kette[] = ['richtung' => 'vor', 'art' => $v->art, 'text' => self::VERWEIS[$v->art], 'id' => (int) $v->id, 'nummer' => $v->nummer, 'titel' => $v->titel];
        }
        foreach (DB::select('select v.art, b.id, b.nummer, b.titel from beschluss_verweis v join beschluss b on b.id = v.beschluss_id
                              where v.bezug_id = ? order by b.gefasst_am', [$id]) as $v) {
            $kette[] = ['richtung' => 'zurueck', 'art' => $v->art, 'text' => self::VERWEIS_RUECKWAERTS[$v->art], 'id' => (int) $v->id, 'nummer' => $v->nummer, 'titel' => $v->titel];
        }

        return $kette;
    }

    /**
     * Woher ein Beschluss kommt (4.12.2026, Befund B2): der Antrag, über den er entscheidet, die Abstimmung des
     * Vorstands (mit den Stimmen je Person, Vorstandsabstimmungen sind nicht geheim) oder der Mitgliederversammlung und
     * der Tagesordnungspunkt einer Sitzung. Die Datenbank kennt diese Verbindungen; die Ansicht zeigte sie bisher nicht.
     *
     * @return array{antrag: ?\stdClass, abstimmung: ?\stdClass, stimmen: array<string, list<string>>, versammlung: ?\stdClass, sitzung: ?\stdClass}
     */
    public function herkunft(int $id): array
    {
        $antrag = DB::selectOne(
            'select a.id, a.nummer, e.ergebnis, e.betrag::text as betrag,
                    (select v.titel from antrag_version v where v.antrag_id = a.id order by v.version desc limit 1) as titel
               from antrag_entscheidung e join antrag a on a.id = e.antrag_id where e.beschluss_id = ?', [$id]);
        $abstimmung = DB::selectOne(
            'select id, verfahren, titel, ja, nein, enthaltung, befangen, eroeffnet_am::text as eroeffnet_am, geschlossen_um
               from abstimmung where beschluss_id = ?', [$id]);
        $stimmen = [];
        if ($abstimmung !== null) {
            // Letzte Stimme je Person (eine Stimme lässt sich bis zum Schluss ändern), Name am Tag der Eröffnung (E-53)
            foreach (DB::select(
                'select distinct on (st.partner_id) st.stimme, (select pn.anzeigename from partner_name_am(st.partner_id, ?::date) pn) as name
                   from abstimmung_stimme st where st.abstimmung_id = ? order by st.partner_id, st.id desc', [$abstimmung->eroeffnet_am, $abstimmung->id]) as $s) {
                $stimmen[(string) $s->stimme][] = (string) $s->name;
            }
            foreach ($stimmen as &$namen) {
                sort($namen);
            }
            unset($namen);
        }
        $versammlung = DB::selectOne(
            'select v.id as versammlung_id, v.datum::text as datum, va.titel, va.geheim, va.praesenz_ja + va.online_ja as ja,
                    va.praesenz_nein + va.online_nein as nein, va.praesenz_enthaltung + va.online_enthaltung as enthaltung
               from versammlung_abstimmung va join versammlung v on v.id = va.versammlung_id where va.beschluss_id = ?', [$id]);
        $sitzung = DB::selectOne(
            'select s.id as sitzung_id, s.beginn::date::text as datum, p.nummer, p.titel
               from sitzung_punkt p join sitzung s on s.id = p.sitzung_id where p.beschluss_id = ? order by s.beginn limit 1', [$id]);

        return ['antrag' => $antrag, 'abstimmung' => $abstimmung, 'stimmen' => $stimmen, 'versammlung' => $versammlung, 'sitzung' => $sitzung];
    }

    /** {kuerzel}, {jahr}, {nummer} bzw. {nummer:3} (mit führenden Nullen) */
    public static function formatieren(string $format, string $kuerzel, int $jahr, int $lfd): string
    {
        $text = str_replace(['{kuerzel}', '{jahr}'], [$kuerzel, (string) $jahr], $format);

        return (string) preg_replace_callback(
            '/\{nummer(?::(\d))?\}/',
            fn (array $treffer): string => str_pad((string) $lfd, (int) ($treffer[1] ?? 0), '0', STR_PAD_LEFT),
            $text,
        );
    }

    /**
     * Beschlüsse für eine Auswahlliste, neueste zuerst: „V-2026-017 Wahl des Vorstands“.
     *
     * @return array<int, string>
     */
    public function auswahl(): array
    {
        return DB::table('beschluss')->orderByDesc('gefasst_am')->orderByDesc('id')->limit(200)
            ->get(['id', 'nummer', 'titel'])
            ->mapWithKeys(fn (\stdClass $b): array => [(int) $b->id => "{$b->nummer} {$b->titel}"])
            ->all();
    }

    /**
     * Verweis anlegen. „Ändert“ und „hebt auf“ setzen den alten Beschluss ab dem Tag, an dem der neue
     * wirkt, auf „aufgehoben“: Ab da gilt nur noch der neue (12.4 Beschlussketten).
     */
    private function verweisen(int $id, string $nummer, int $bezugId, string $art, string $wirktAb): void
    {
        if (! array_key_exists($art, self::VERWEIS)) {
            throw new \InvalidArgumentException("Unbekannte Verweisart: {$art}");
        }
        DB::insert('insert into beschluss_verweis (beschluss_id, bezug_id, art) values (?, ?, ?)', [$id, $bezugId, $art]);

        if (in_array($art, ['aendert', 'hebt_auf'], true)) {
            $alt = $this->stand($bezugId)->am($wirktAb);
            if ($alt === null || $alt->status === 'aufgehoben') {
                $bezug = (string) DB::table('beschluss')->where('id', $bezugId)->value('nummer');
                throw new \DomainException("Beschluss {$bezug} ist am ".Anzeige::datum($wirktAb).' nicht (mehr) in Kraft und kann nicht geändert oder aufgehoben werden.');
            }
            $this->stand($bezugId)->fortschreiben($wirktAb, [
                'status' => 'aufgehoben',
                'vermerk' => self::VERWEIS_RUECKWAERTS[$art].' '.$nummer,
            ], Folgezustaende::Ersetzen);
        }
    }

    /** @param  list<string>  $schlagworte */
    private function schlagworteEinfuegen(int $id, array $schlagworte): void
    {
        $sauber = array_values(array_unique(array_filter(array_map(fn (string $s): string => trim($s), $schlagworte), fn (string $s): bool => $s !== '')));
        foreach ($sauber as $schlagwort) {
            DB::insert('insert into beschluss_schlagwort (beschluss_id, schlagwort) values (?, ?)', [$id, $schlagwort]);
        }
    }

    private function stand(int $id): Zeitreihe
    {
        return new Zeitreihe('beschluss_zustand', ['beschluss_id' => $id]);
    }

    private static function leerAlsNull(?string $text): ?string
    {
        return $text === null || trim($text) === '' ? null : trim($text);
    }
}
