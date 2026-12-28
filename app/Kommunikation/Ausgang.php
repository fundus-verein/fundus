<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Einrichtung\Betriebsphase;
use App\Jobs\VersandWelle;
use App\Lastschrift\Vorabankuendigungen;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Illuminate\Support\Facades\DB;

/**
 * Ausgang für Einzelnachrichten (Fachkonzept 11.3; 21.11.2026).
 *
 * Wer eine persönliche Mail oder einen Brief schreibt, eine Mail aus dem Postfach beantwortet oder weiterleitet, eine
 * Kontaktanfrage beantwortet, ein Mitglied mit Begrüßung aufnimmt oder Altdaten mit Mitteilungen importiert, erzeugt die
 * Nachricht wie bisher (Nachrichten::erzeugen bzw. Nachrichten::ohneVorlage, Momentaufnahme). Danach legt der Aufrufer sie hier ab. Sie geht erst hinaus, wenn sie freigegeben ist: Der
 * Versandlauf und der Briefstapel lesen nur Nachrichten, für die die Datenbankfunktion nachricht_freigegeben() wahr ist,
 * und die Datenbank weist Zustellung und Stapel sonst zurück.
 *
 * Freigeben darf die Person, die die Nachricht erstellt hat, solange der Vereinsparameter
 * kommunikation.ausgang_zweite_person aus ist (Vorgabe); dann kann sie auch gleich beim Erstellen „sofort versenden“.
 * Ist er an, gibt eine andere Person frei. In der Einrichtung ruht die zweite Person wie alle Zweitfreigaben (E-38).
 * Nachrichten anderer entscheidet, wer selbst Einzelnachrichten schreiben darf (Mitglied ändern, Dokumente bearbeiten
 * oder Rundmail). Verwerfen darf der Ersteller immer, die Nachricht bleibt als „verworfen“ im Verlauf.
 *
 * Solange eine Nachricht offen ist, lässt sie sich bearbeiten (Nachrichtbearbeitung, 25.11.2026). Auch Mahnungen und
 * Vorabankündigungen warten hier; erst freigegeben zählen sie als gemahnt bzw. angekündigt. Die Freigabe eines Briefs
 * lässt sich zurücknehmen, bis er gedruckt ist (Freigaberuecknahme, E-57); er wartet dann wieder hier.
 *
 * Liegt eine Nachricht länger als kommunikation.ausgang_erinnerung_stunden, erinnert erinnern() den Ersteller per
 * E-Mail, einmal je Nachricht; der Zeitplan ruft das alle zehn Minuten auf.
 */
final class Ausgang
{
    /** Rechte, mit denen man Einzelnachrichten schreibt und darum auch die anderer entscheiden darf */
    public const array RECHTE = [Recht::NachrichtSchreiben, Recht::MitgliedAendern, Recht::DokumenteBearbeiten, Recht::Rundmail];

    /**
     * Empfänger einer Nachricht für Listen: der Partner heute, sonst der Benutzer, an den eine Weiterleitung geht, sonst
     * die Adresse (Weiterleitung an eine freie Adresse, Antwort auf eine Kontaktanfrage). Erwartet die Nachricht als „n“.
     */
    public const string EMPFAENGER = 'coalesce((select pn.anzeigename from partner_name_am(n.partner_id, current_date) pn),
                                              (select eu.name from users eu where eu.id = n.user_id), n.ziel)';

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Betriebsphase $betriebsphase,
        private readonly Berechtigungen $berechtigungen,
    ) {}

    /**
     * Legt eine gerade erzeugte Nachricht in den Ausgang. Läuft in der Transaktion des Aufrufers, damit Nachricht
     * und Ausgang zusammen entstehen; sonst könnte der Versandlauf die Mail in der Lücke dazwischen abschicken.
     */
    public function ablegen(int $nachrichtId, int $erstelltVon): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Ausgang::ablegen gehört in die Transaktion, die die Nachricht erzeugt.');
        }
        // Zeitpunkt mit Zeitzone übergeben: Laravel schreibt Carbon sonst als Ortszeit ohne Angabe, und eine Datenbank-
        // sitzung in UTC (z. B. psql, ein anderes Werkzeug oder eine abweichende APP_TIMEZONE) läse ihn eine Stunde
        // verschoben. Dann käme die Erinnerung eine Stunde zu spät (Fehlerbericht 21.11.2026).
        DB::table('nachricht_ausgang')->insert(['nachricht_id' => $nachrichtId, 'erstellt_von' => $erstelltVon, 'abgelegt_am' => now()->toIso8601String()]);
    }

    /** Muss eine andere Person freigeben als die, die die Nachricht erstellt hat? */
    public function zweitePersonNoetig(?string $tag = null): bool
    {
        if ($this->betriebsphase->inEinrichtung()) {
            return false;
        }

        return (bool) $this->parameter->wert('kommunikation.ausgang_zweite_person', $tag ?? now()->toDateString());
    }

    /** Darf der Ersteller gleich beim Erstellen „sofort versenden“ wählen? */
    public function sofortMoeglich(?string $tag = null): bool
    {
        return ! $this->zweitePersonNoetig($tag);
    }

    /**
     * Gibt Nachrichten frei. Danach versendet der nächste Versandlauf die Mails (angestoßen nach dem Commit),
     * Briefe kommen in den nächsten Stapel der Einzelbriefe.
     *
     * @param  list<int>  $ids
     * @return int Anzahl freigegebener Nachrichten
     */
    public function freigeben(int $userId, array $ids): int
    {
        return $this->entscheiden($userId, $ids, 'freigegeben', null);
    }

    /**
     * Verwirft Nachrichten: Sie gehen nie hinaus und bleiben als „verworfen“ im Kommunikationsverlauf.
     *
     * @param  list<int>  $ids
     */
    public function verwerfen(int $userId, array $ids, ?string $grund = null): int
    {
        $grund = $grund !== null && trim($grund) !== '' ? trim($grund) : null;

        return $this->entscheiden($userId, $ids, 'verworfen', $grund);
    }

    /**
     * Warum dieser Benutzer die Nachricht nicht freigeben bzw. verwerfen darf, oder null, wenn er darf.
     *
     * @param  'freigegeben'|'verworfen'  $ereignis
     * @param  list<int>  $bearbeiter  wer die Nachricht im Ausgang bearbeitet hat; mit zweiter Person gibt auch von ihnen keiner frei
     */
    public function hindernis(int $userId, int $erstelltVon, string $ereignis, ?string $tag = null, array $bearbeiter = []): ?string
    {
        $tag ??= now()->toDateString();
        if ($ereignis === 'freigegeben' && $userId !== $erstelltVon && in_array($userId, $bearbeiter, true) && $this->zweitePersonNoetig($tag)) {
            return 'Wer eine Nachricht bearbeitet hat, gibt sie nicht selbst frei (Vereinsparameter „Ausgang: Freigabe durch eine zweite Person“).';
        }
        $eigene = $userId === $erstelltVon;
        if ($eigene && ($ereignis === 'verworfen' || ! $this->zweitePersonNoetig($tag))) {
            return null;
        }
        if ($eigene) {
            return 'Eigene Nachrichten gibt eine zweite Person frei (Vereinsparameter „Ausgang: Freigabe durch eine zweite Person“).';
        }
        foreach (self::RECHTE as $recht) {
            if ($this->berechtigungen->darf($userId, $recht, $tag)) {
                return null;
            }
        }

        return 'Nachrichten anderer entscheidet nur, wer selbst Einzelnachrichten schreiben darf.';
    }

    /**
     * Offene Nachrichten im Ausgang, älteste zuerst, mit Empfänger und Ersteller.
     *
     * @return list<\stdClass> nachricht_id, partner_id, empfaenger, zweck, zweck_bezeichnung, kanal, ziel, betreff,
     *                         inhalt_text, erstellt_von, erstellt_von_name, abgelegt_am, bearbeiter, bearbeitet (Text),
     *                         zurueckgenommen (wer die Freigabe zuletzt zurücknahm), ueberholt, frist
     */
    public function offen(?int $erstelltVon = null): array
    {
        $zeilen = array_values(DB::select(
            'select a.nachricht_id, n.partner_id, '.self::EMPFAENGER." as empfaenger, n.zweck, z.bezeichnung as zweck_bezeichnung,
                    n.kanal, n.ziel, n.betreff, n.inhalt_text, a.erstellt_von, u.name as erstellt_von_name, a.abgelegt_am,
                    array_to_json(array(select distinct b.bearbeitet_von from nachricht_bearbeitung b where b.nachricht_id = a.nachricht_id)) as bearbeiter,
                    (select string_agg(distinct w.name, ', ') from nachricht_bearbeitung b join users w on w.id = b.bearbeitet_von where b.nachricht_id = a.nachricht_id) as bearbeitet,
                    (select w.name from nachricht_ruecknahme r join users w on w.id = r.zurueckgenommen_von where r.nachricht_id = a.nachricht_id order by r.id desc limit 1) as zurueckgenommen,
                    (select l.faelligkeit::text from vorabankuendigung v join lastschriftlauf l on l.id = v.lastschriftlauf_id where v.nachricht_id = n.id) as einzug_am
               from nachricht_ausgang a
               join nachricht n on n.id = a.nachricht_id
               join kommunikationszweck z on z.schluessel = n.zweck
               left join users u on u.id = a.erstellt_von
              where a.entschieden_am is null
                and (?::bigint is null or a.erstellt_von = ?::bigint)
              order by a.abgelegt_am, a.nachricht_id",
            [$erstelltVon, $erstelltVon],
        ));
        $ueberholt = $this->ueberholt(array_map(fn (\stdClass $z): int => (int) $z->nachricht_id, $zeilen));
        foreach ($zeilen as $z) {
            $z->bearbeiter = array_map(intval(...), (array) json_decode((string) $z->bearbeiter, true, 512, JSON_THROW_ON_ERROR));
            $z->ueberholt = $ueberholt[(int) $z->nachricht_id] ?? null;
            // Letzter Tag für eine rechtzeitige Vorabankündigung (8.3)
            $z->frist = $z->einzug_am === null ? null : app(Vorabankuendigungen::class)->spaetestens((string) $z->einzug_am);
        }

        return $zeilen;
    }

    /**
     * Mahnungen und Vorabankündigungen, deren Anlass sich seit dem Erzeugen erledigt oder geändert hat: Sie dürfen nicht
     * mehr hinaus, nur noch verworfen werden. Danach erzeugt der Lauf sie bei Bedarf neu.
     *
     * @param  list<int>  $ids
     * @return array<int, string> nachricht_id => Grund
     */
    public function ueberholt(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $liste = '{'.implode(',', $ids).'}';
        $gruende = [];
        foreach (DB::select(
            'select m.nachricht_id from mahnung m
               join mahnung_forderung mf on mf.mahnung_id = m.id join forderung_stand s on s.forderung_id = mf.forderung_id
              where m.nachricht_id = any(?::bigint[]) and mf.offen is distinct from s.offen',
            [$liste],
        ) as $z) {
            $gruende[(int) $z->nachricht_id] = 'Der offene Betrag hat sich seit der Mahnung geändert. Bitte verwerfen und bei Bedarf neu mahnen.';
        }
        foreach (DB::select(
            'select v.nachricht_id, v.betrag::text as betrag, lastschriftlauf_status(v.lastschriftlauf_id) as status,
                    (select sum(p.betrag)::text from lastschriftlauf_position p where p.lastschriftlauf_id = v.lastschriftlauf_id
                        and p.sepa_mandat_id = v.sepa_mandat_id and lastschriftposition_bindet(p.id)) as summe
               from vorabankuendigung v where v.lastschriftlauf_id is not null and v.nachricht_id = any(?::bigint[])',
            [$liste],
        ) as $z) {
            if ($z->status === 'verworfen') {
                $gruende[(int) $z->nachricht_id] = 'Der Lastschriftlauf ist verworfen. Bitte diese Vorabankündigung auch verwerfen.';
            } elseif (in_array($z->status, ['freigegeben', 'datei_erzeugt'], true) && $z->summe !== $z->betrag) {
                $gruende[(int) $z->nachricht_id] = 'Der Einzug im Lastschriftlauf hat sich geändert. Bitte verwerfen und neu ankündigen.';
            }
        }

        return $gruende;
    }

    /** Anzahl offener Nachrichten, auch Weiterleitungen und Kontaktantworten (Startseite, Navigation) */
    public function anzahlOffen(?int $erstelltVon = null): int
    {
        return (int) DB::scalar(
            'select count(*) from nachricht_ausgang a
              where a.entschieden_am is null
                and (?::bigint is null or a.erstellt_von = ?::bigint)',
            [$erstelltVon, $erstelltVon],
        );
    }

    /**
     * Erinnert die Ersteller an Nachrichten, die länger als die eingestellte Zeit offen liegen: eine Mail je Ersteller
     * mit allen fälligen Nachrichten, jede Nachricht nur einmal. Vermerkt wird erst, wenn die Mail angenommen ist.
     *
     * @return int Anzahl der Nachrichten, an die erinnert wurde
     */
    public function erinnern(): int
    {
        $heute = now()->toDateString();
        $stunden = (int) $this->parameter->wert('kommunikation.ausgang_erinnerung_stunden', $heute);
        $faellig = DB::select(
            'select a.nachricht_id, a.erstellt_von, a.abgelegt_am, n.betreff, n.kanal, u.name, u.email, '.self::EMPFAENGER.' as empfaenger
               from nachricht_ausgang a
               join nachricht n on n.id = a.nachricht_id
               join users u on u.id = a.erstellt_von
              -- Nach einer zurückgenommenen Freigabe zählt die Zeit von da an
              where greatest(a.abgelegt_am, (select max(r.zurueckgenommen_am) from nachricht_ruecknahme r where r.nachricht_id = a.nachricht_id))
                    <= ?::timestamptz - make_interval(hours => ?)
                and a.entschieden_am is null and a.erinnert_am is null
              order by a.erstellt_von, a.abgelegt_am',
            [now()->toIso8601String(), $stunden],
        );

        $erinnert = 0;
        foreach (collect($faellig)->groupBy('erstellt_von') as $nachrichten) {
            $erster = $nachrichten->first();
            if (blank($erster->email)) {
                continue;
            }
            // Unmittelbar vor dem Abschicken noch einmal nachsehen: Wer gerade freigibt oder verwirft, während dieser Lauf
            // läuft, soll keine Erinnerung an schon Erledigtes bekommen (Fehlerbericht 21.11.2026)
            $nachrichten = $nachrichten->whereIn('nachricht_id', $this->nochOffen($nachrichten->pluck('nachricht_id')->all()))->values();
            if ($nachrichten->isEmpty()) {
                continue;
            }
            $liste = $nachrichten->map(fn (\stdClass $n): string => (Vorlagen::KANAL[$n->kanal] ?? $n->kanal).' an '.$n->empfaenger.': „'.$n->betreff.'“ (seit '.date('d.m.Y H:i', (int) strtotime((string) $n->abgelegt_am)).')')->all();
            $angenommen = app(Systemnachricht::class)->sofort((string) $erster->email,
                count($liste) === 1 ? 'Eine Nachricht wartet im Ausgang' : count($liste).' Nachrichten warten im Ausgang',
                'mail.ausgang-erinnerung', ['name' => (string) $erster->name, 'liste' => count($liste) > 20 ? [...array_slice($liste, 0, 20), 'und '.(count($liste) - 20).' weitere'] : $liste, 'stunden' => $stunden]);
            if (! $angenommen) {
                continue;
            }
            DB::transaction(function () use ($nachrichten, &$erinnert): void {
                Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Erinnerung an den Ausgang');
                foreach ($nachrichten as $n) {
                    // Gleichzeitig entschieden? Dann einfach auslassen
                    $erinnert += DB::affectingStatement(
                        'update nachricht_ausgang set erinnert_am = now()
                          where nachricht_id = ? and entschieden_am is null and erinnert_am is null',
                        [$n->nachricht_id],
                    );
                }
            });
        }

        return $erinnert;
    }

    /**
     * Welche dieser Nachrichten sind jetzt noch unentschieden und ohne Erinnerung?
     *
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    private function nochOffen(array $ids): array
    {
        $offen = DB::table('nachricht_ausgang as a')->whereIn('a.nachricht_id', $ids)
            ->whereNull('a.entschieden_am')->whereNull('a.erinnert_am')
            ->pluck('a.nachricht_id')->all();

        return array_values(array_map(intval(...), $offen));
    }

    /**
     * @param  list<int>  $ids
     * @param  'freigegeben'|'verworfen'  $ereignis
     */
    private function entscheiden(int $userId, array $ids, string $ereignis, ?string $grund): int
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            throw new \DomainException('Bitte mindestens eine Nachricht wählen.');
        }

        $anzahl = DB::transaction(function () use ($userId, $ids, $ereignis, $grund): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung,
                ($ereignis === 'freigegeben' ? 'Nachricht freigeben' : 'Nachricht verwerfen').(count($ids) > 1 ? ' ('.count($ids).')' : ''),
                kommentar: $grund);
            // Zwei gleichzeitige Klicks: der zweite wartet und sieht dann „schon entschieden“. Den Rest sichert die
            // Datenbank: die Entscheidung lässt sich nur einmal setzen (E-37).
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['nachricht_ausgang']);
            $zeilen = DB::table('nachricht_ausgang as a')->whereIn('a.nachricht_id', $ids)->get(['a.nachricht_id', 'a.erstellt_von', 'a.entschieden_am']);
            if ($zeilen->count() !== count($ids)) {
                throw new \DomainException('Mindestens eine der Nachrichten liegt nicht im Ausgang.');
            }
            if ($zeilen->contains(fn (\stdClass $z): bool => $z->entschieden_am !== null)) {
                throw new \DomainException('Mindestens eine der Nachrichten ist schon entschieden.');
            }
            $bearbeiter = DB::table('nachricht_bearbeitung')->whereIn('nachricht_id', $ids)->get(['nachricht_id', 'bearbeitet_von'])->groupBy('nachricht_id');
            if ($ereignis === 'freigegeben' && ($ueberholt = $this->ueberholt($ids)) !== []) {
                $betroffen = DB::table('nachricht')->whereIn('id', array_keys($ueberholt))->orderBy('id')->get(['id', 'betreff', 'ziel']);
                throw new \DomainException($betroffen->take(5)->map(fn (\stdClass $n): string => '„'.$n->betreff.'“ an '.str_replace("\n", ', ', (string) $n->ziel).': '.$ueberholt[(int) $n->id])->implode(' ')
                    .($betroffen->count() > 5 ? ' Und '.($betroffen->count() - 5).' weitere.' : ''));
            }
            foreach ($zeilen as $z) {
                $hindernis = $this->hindernis($userId, (int) $z->erstellt_von, $ereignis,
                    bearbeiter: array_values(($bearbeiter[$z->nachricht_id] ?? collect())->map(fn (\stdClass $b): int => (int) $b->bearbeitet_von)->all()));
                if ($hindernis !== null) {
                    throw new \DomainException($hindernis);
                }
                DB::table('nachricht_ausgang')->where('nachricht_id', $z->nachricht_id)->update([
                    // Zeit der Anwendung wie beim Ablegen: Davon zählen Mahnabstand und Ankündigungstag
                    'entschieden_am' => now()->toIso8601String(), 'entschieden_von' => $userId, 'entscheidung' => $ereignis,
                    'entscheidungsgrund' => $ereignis === 'verworfen' ? $grund : null,
                ]);
            }

            return $zeilen->count();
        });

        if ($ereignis === 'freigegeben') {
            VersandWelle::dispatch()->afterCommit();
        }

        return $anzahl;
    }
}
