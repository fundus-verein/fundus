<?php

declare(strict_types=1);

namespace App\Vorstand;

use App\Support\Anzeige;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Wer hat wann welches Amt (Fachkonzept 5.4.6, 12.1).
 *
 * Eine Besetzung ist eine Beziehung zwischen Amt und Partner. Ihre Gültigkeit ist die tatsächliche
 * Amtsführung: Sie beginnt mit der Annahme der Wahl und endet mit der Amtszeit, einem Rücktritt
 * oder, bei Amtsfortführung, mit dem Beginn der Nachfolge. So beantwortet eine einzige Abfrage
 * „Wer war am 15.03.2025 im Vorstand?“ (am()).
 *
 * Amtsfortführung (12.1): Ist der Vereinsparameter vorstand.amtsfortfuehrung am Ende der Amtszeit
 * eingeschaltet, bleibt eine Vorstandsbesetzung über amtszeit_bis hinaus offen und wird als „im Amt
 * bis zur Neuwahl“ angezeigt. Beginnt die Nachfolge im selben Amt, endet sie an diesem Tag.
 *
 * Nach einer Besetzung im Vorstand legt besetzen() die Checkliste an (Registeranmeldung,
 * Bankvollmachten, Zugänge, Unterlagen). Sie ist eine Arbeitsliste ohne Workflow-Engine.
 */
final class Besetzungen
{
    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Gremien $gremien,
        private readonly Aemter $aemter,
    ) {}

    /**
     * Ein Amt besetzen, z. B. nach einer Wahl.
     *
     * @param  string  $beginn  Annahme der Wahl = erster Tag im Amt
     * @param  string|null  $amtszeitBis  erster Tag nach der regulären Amtszeit (halboffen wie gueltig); null = unbefristet
     * @param  bool  $kommissarisch  ohne Wahl eingesetzt (5.4.6)
     * @return int die ID der Besetzung
     */
    public function besetzen(
        int $amtId,
        int $partnerId,
        string $beginn,
        ?string $amtszeitBis = null,
        bool $kommissarisch = false,
        ?int $beschlussId = null,
        ?string $bezug = null,
        ?string $kommentar = null,
    ): int {
        if ($amtszeitBis !== null && $amtszeitBis <= $beginn) {
            throw new \DomainException('Das Ende der Amtszeit muss nach dem Beginn liegen.');
        }
        // Jedes Amt nur für Mitglieder (18.11.2026); die Datenbank prüft das ebenfalls
        if (! self::istMitglied($partnerId, $beginn)) {
            throw new \DomainException('Ein Amt hat nur, wer Mitglied ist: Die Person ist am '.Anzeige::datum($beginn).' kein aktives Mitglied.');
        }

        return DB::transaction(function () use ($amtId, $partnerId, $beginn, $amtszeitBis, $kommissarisch, $beschlussId, $bezug, $kommentar): int {
            $amt = $this->aemter->am($amtId, $beginn);
            if ($amt === null) {
                throw new \DomainException('Das Amt besteht am '.Anzeige::datum($beginn).' nicht.');
            }
            $imVorstand = $this->gremien->art((int) $amt->gremium_id) === Gremienart::Vorstand;
            $beschlussNummer = $beschlussId === null ? null : DB::table('beschluss')->where('id', $beschlussId)->value('nummer');
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, "Amt {$amt->bezeichnung} besetzen",
                bezug: $beschlussNummer ?? self::leerAlsNull($bezug), kommentar: $kommentar);

            // 1. Nachfolge: Wer dieses Amt nur noch fortführt (Amtszeit vorbei), scheidet heute aus
            $fortgefuehrt = DB::select(
                'select id from amt_besetzung
                  where amt_id = ? and gueltig @> ?::date and amtszeit_bis is not null and amtszeit_bis <= ?::date',
                [$amtId, $beginn, $beginn],
            );
            foreach ($fortgefuehrt as $alt) {
                $this->endeSetzen((int) $alt->id, $beginn, Endegrund::Nachfolge);
            }

            // 2. Amtsfortführung gilt nur im Vorstand (Satzung) und nur, wenn eine Amtszeit feststeht
            $fortfuehren = $imVorstand && $amtszeitBis !== null
                && (bool) $this->parameter->wert('vorstand.amtsfortfuehrung', $amtszeitBis);
            $bis = $fortfuehren ? null : $amtszeitBis;

            $zeile = DB::selectOne(
                'insert into amt_besetzung (amt_id, partner_id, gueltig, amtszeit_bis, kommissarisch, beschluss_id, bezug, ende_grund)
                 values (?, ?, daterange(?::date, ?::date), ?, ?, ?, ?, ?) returning id',
                [$amtId, $partnerId, $beginn, $bis, $amtszeitBis, $kommissarisch, $beschlussId, self::leerAlsNull($bezug),
                    $bis === null ? null : Endegrund::Amtszeit->value],
            );
            $id = (int) $zeile->id;

            // 3. Checkliste nach der Wahl (12.1)
            if ($imVorstand) {
                $this->checklisteAnlegen($id, (bool) $amt->vertretungsberechtigt, $beginn);
            }

            Gremienregeln::jetztPruefen();

            return $id;
        });
    }

    /**
     * Amtsführung ab einem Tag beenden (Rücktritt, Abberufung, Tod …). Ab $ab ist die Person nicht
     * mehr im Amt. Betreibt sie Fundus, kommt die Übergabe des Betriebs auf die Checkliste (17.6).
     */
    public function beenden(int $besetzungId, string $ab, Endegrund $grund, ?string $kommentar = null, bool $betreibtFundus = false): void
    {
        DB::transaction(function () use ($besetzungId, $ab, $grund, $kommentar, $betreibtFundus): void {
            $b = DB::selectOne(
                'select id, lower(gueltig)::text as ab, upper(gueltig)::text as bis from amt_besetzung where id = ? for update',
                [$besetzungId],
            );
            if ($b === null) {
                throw new \DomainException('Diese Besetzung gibt es nicht.');
            }
            if ($ab <= $b->ab) {
                throw new \DomainException('Das Ende muss nach dem Beginn ('.Anzeige::datum($b->ab).') liegen.');
            }
            if ($b->bis !== null && $ab > $b->bis) {
                throw new \DomainException('Die Besetzung endet schon am '.Anzeige::datum($b->bis).'. Ein späteres Ende geht nicht.');
            }

            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Amtsführung beenden ('.$grund->bezeichnung().')', kommentar: $kommentar);
            $this->endeSetzen($besetzungId, $ab, $grund);

            if ($betreibtFundus) {
                $monate = (int) $this->parameter->wert('betrieb.uebergabe_frist_monate', $ab);
                $this->aufgabeEinfuegen($besetzungId, 'uebergabe_betrieb',
                    'Betrieb von Fundus an die Nachfolge übergeben (Übergaberegel, Notfallhandbuch)',
                    CarbonImmutable::parse($ab)->addMonthsNoOverflow($monate)->toDateString());
            }

            Gremienregeln::jetztPruefen();
        });
    }

    /**
     * Wer war am Stichtag in welchem Amt? Ohne Filter alle Gremien, sonst nur eine Art (z. B. Vorstand)
     * oder ein Gremium. Sortiert nach Gremium und Reihenfolge der Ämter.
     *
     * @return list<\stdClass> je Besetzung: id, gremium_id, gremium, amt_id, amt, partner_id, name,
     *                         vertretungsberechtigt, stimmberechtigt, kommissarisch, ab, bis, amtszeit_bis,
     *                         bis_zur_neuwahl (Amtszeit vorbei, aber noch im Amt), beschluss
     */
    public function am(string $stichtag, ?Gremienart $art = null, ?int $gremiumId = null): array
    {
        $bedingungen = '';
        $werte = [$stichtag, $stichtag, $stichtag, $stichtag, $stichtag, $stichtag];
        if ($art !== null) {
            $bedingungen .= ' and g.art = ?';
            $werte[] = $art->value;
        }
        if ($gremiumId !== null) {
            $bedingungen .= ' and g.id = ?';
            $werte[] = $gremiumId;
        }

        return array_values(DB::select(
            'select b.id, g.id as gremium_id, gz.bezeichnung as gremium, a.id as amt_id, az.bezeichnung as amt,
                    b.partner_id, '.self::NAME." as name,
                    az.vertretungsberechtigt, az.stimmberechtigt, b.kommissarisch,
                    lower(b.gueltig)::text as ab, upper(b.gueltig)::text as bis, b.amtszeit_bis::text as amtszeit_bis,
                    (b.amtszeit_bis is not null and b.amtszeit_bis <= ?::date) as bis_zur_neuwahl,
                    s.nummer as beschluss, b.bezug, b.ende_grund
               from amt_besetzung b
               join amt a on a.id = b.amt_id
               join amt_zustand az on az.amt_id = a.id and az.gueltig @> ?::date
               join gremium g on g.id = a.gremium_id
               join gremium_zustand gz on gz.gremium_id = g.id and gz.gueltig @> ?::date
               left join beschluss s on s.id = b.beschluss_id
              where b.gueltig @> ?::date {$bedingungen}
              order by gz.bezeichnung, az.reihenfolge, az.bezeichnung, name",
            // Platzhalter der Reihe nach: NAME (2×), bis_zur_neuwahl, amt_zustand, gremium_zustand, gueltig, Filter
            $werte,
        ));
    }

    /**
     * Die Checkliste: offene Punkte zuerst, nach Fälligkeit.
     *
     * @return list<\stdClass> je Aufgabe mit amt, name und den Feldern von amtswechsel_aufgabe
     */
    public function aufgaben(bool $nurOffene = false): array
    {
        $heute = now()->toDateString();

        return array_values(DB::select(
            'select t.id, t.amt_besetzung_id, t.art, t.titel, t.faellig_am::text as faellig_am, t.status,
                    t.erledigt_am::text as erledigt_am, t.vermerk, b.partner_id, az.bezeichnung as amt, '.self::NAME.' as name,
                    lower(b.gueltig)::text as beginn
               from amtswechsel_aufgabe t
               join amt_besetzung b on b.id = t.amt_besetzung_id
               join amt_zustand az on az.amt_id = b.amt_id and az.gueltig @> lower(b.gueltig)
              '.($nurOffene ? "where t.status = 'offen'" : '')."
              order by (t.status = 'offen') desc, t.faellig_am nulls last, t.id",
            [$heute, $heute],
        ));
    }

    /** Punkt abhaken oder als „entfällt“ markieren. */
    public function aufgabeErledigen(int $aufgabeId, string $status, string $am, ?string $vermerk = null): void
    {
        if (! in_array($status, ['erledigt', 'entfaellt'], true)) {
            throw new \InvalidArgumentException("Unbekannter Status: {$status}");
        }
        DB::transaction(function () use ($aufgabeId, $status, $am, $vermerk): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Checkliste nach der Wahl abhaken');
            DB::update(
                'update amtswechsel_aufgabe set status = ?, erledigt_am = ?, vermerk = ? where id = ?',
                [$status, $am, self::leerAlsNull($vermerk), $aufgabeId],
            );
        });
    }

    /** Eigenen Punkt zur Checkliste einer Besetzung hinzufügen. */
    public function aufgabeHinzufuegen(int $besetzungId, string $titel, ?string $faelligAm = null): int
    {
        return DB::transaction(function () use ($besetzungId, $titel, $faelligAm): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Punkt zur Checkliste nach der Wahl');

            return $this->aufgabeEinfuegen($besetzungId, 'sonstige', trim($titel), $faelligAm);
        });
    }

    /** Anzahl offener Punkte (Arbeitsliste der Startseite). */
    public function offeneAufgaben(): int
    {
        return DB::table('amtswechsel_aufgabe')->where('status', 'offen')->count();
    }

    /** Anzeigename des Partners am Stichtag (wie App\Models\Partner::zumStichtag). Zwei Platzhalter. */
    public static function istMitglied(int $partnerId, string $stichtag): bool
    {
        // Nur Status „aktiv“ wie bisher, „ruhend“ zählt hier nicht (anders als bei ist_mitglied)
        return DB::query()->fromRaw('mitgliedschaft_am(?::date) m', [$stichtag])->where('m.partner_id', $partnerId)->where('m.status', 'aktiv')->exists();
    }

    /**
     * Wer heute ein Amt hat, aber kein aktives Mitglied mehr ist (Startseite): Das Amt sollte enden.
     *
     * @return list<\stdClass> Besetzungen wie am()
     */
    public function ohneMitgliedschaft(string $stichtag): array
    {
        return array_values(array_filter($this->am($stichtag), fn (\stdClass $b): bool => ! self::istMitglied((int) $b->partner_id, $stichtag)));
    }

    private const NAME = "coalesce(
            (select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = b.partner_id and n.gueltig @> ?::date),
            (select o.name from organisationsname o where o.partner_id = b.partner_id and o.gueltig @> ?::date))";

    private function endeSetzen(int $besetzungId, string $ab, Endegrund $grund): void
    {
        $b = DB::selectOne('select amt_id, partner_id, upper(gueltig)::text as bis from amt_besetzung where id = ?', [$besetzungId]);
        if ($b->bis === null || $ab < $b->bis) {
            // Die Reihe einer Person in einem Amt ist durch (amt_id, partner_id) bestimmt
            new Zeitreihe('amt_besetzung', ['amt_id' => (int) $b->amt_id, 'partner_id' => (int) $b->partner_id])->beenden($ab);
        }
        DB::update('update amt_besetzung set ende_grund = ? where id = ?', [$grund->value, $besetzungId]);
    }

    private function checklisteAnlegen(int $besetzungId, bool $vertretungsberechtigt, string $beginn): void
    {
        $tage = (int) $this->parameter->wert('vorstand.checkliste_frist_tage', $beginn);
        $faellig = CarbonImmutable::parse($beginn)->addDays($tage)->toDateString();

        // § 67 BGB: Jede Änderung des Vorstands (§ 26 BGB) ist zum Vereinsregister anzumelden
        if ($vertretungsberechtigt) {
            $this->aufgabeEinfuegen($besetzungId, 'registeranmeldung', 'Vorstandsänderung zum Vereinsregister anmelden (notariell beglaubigt)', $faellig);
            $this->aufgabeEinfuegen($besetzungId, 'registereintragung', 'Eintragung im Vereinsregister prüfen und Auszug ablegen', null);
            $this->aufgabeEinfuegen($besetzungId, 'bankvollmachten', 'Bankvollmachten anpassen', $faellig);
        }
        $this->aufgabeEinfuegen($besetzungId, 'zugaenge', 'Zugänge anpassen: Online-Banking, Vereinspostfach, Rollen in Fundus', $faellig);
        $this->aufgabeEinfuegen($besetzungId, 'unterlagen', 'Unterlagen übergeben', $faellig);
    }

    private function aufgabeEinfuegen(int $besetzungId, string $art, string $titel, ?string $faellig): int
    {
        $zeile = DB::selectOne(
            'insert into amtswechsel_aufgabe (amt_besetzung_id, art, titel, faellig_am) values (?, ?, ?, ?) returning id',
            [$besetzungId, $art, $titel, $faellig],
        );

        return (int) $zeile->id;
    }

    private static function leerAlsNull(?string $text): ?string
    {
        return $text === null || trim($text) === '' ? null : trim($text);
    }
}
