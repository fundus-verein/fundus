<?php

declare(strict_types=1);

namespace App\Lastschrift;

use App\Kommunikation\Ausgang;
use App\Kommunikation\Kanalwahl;
use App\Kommunikation\Nachrichten;
use App\Kommunikation\Testmail;
use App\Models\User;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Mitteilung zur Rücklastschrift (Fachkonzept 8.4, 11.3; 4.12.2026).
 *
 * Aus der Arbeitsliste „Rücklastschriften klären“ schreibt die Kasse die Zahler an. Je Zahler entsteht ein Schreiben
 * (Zweck „ruecklastschrift“) über alle markierten Rücklastschriften; es wartet wie jede Einzelnachricht im Ausgang.
 * Der Text geht auf den Rückgabegrund der Bank ein: Die Vorlage wählt mit Bedingungen den passenden Absatz, die Werte
 * kommen von hier (Platzhalter::JE_ZWECK['ruecklastschrift']).
 *
 *   Konto ungültig (AC01, AC04, AC06, AG01)   Bitte um neue Bankverbindung bzw. neues Mandat, sonst Überweisung
 *   Widerspruch (MD01, MD06, MS02)            Bitte um Überweisung
 *   anderer Grund, Mandat nutzbar (z. B. AM04) Ankündigung: Der nächste Lauf zieht erneut ein (4.12.2026)
 *   anderer Grund, Mandat gesperrt            Bitte um Überweisung
 *
 * Zahler, deren Bank „verstorben“ (MD07) meldet, schreibt Fundus nicht an; das klärt die Kasse von Hand.
 *
 * Damit Mitteilung und Zahlungserinnerung nicht gleichzeitig ankommen, setzt das Anschreiben eine Mahnsperre für
 * lastschrift.ruecklastschrift_mahnsperre_tage Tage (4.12.2026), außer der Zahler hat in der Zeit schon eine.
 */
final class Ruecklastschriftmitteilungen
{
    public const string ZWECK = 'ruecklastschrift';

    /** Gründe, bei denen von dem gespeicherten Konto nicht mehr abgebucht werden kann */
    public const array KONTO_UNGUELTIG = ['AC01', 'AC04', 'AC06', 'AG01'];

    /** Gründe, bei denen der Zahler die Lastschrift nicht (mehr) will oder kein Mandat da ist */
    public const array WIDERSPRUCH = ['MD01', 'MD06', 'MS02'];

    public const string VERSTORBEN = 'MD07';

    public function __construct(
        private readonly Nachrichten $nachrichten,
        private readonly Kanalwahl $kanalwahl,
        private readonly Mandatsbitten $mandatsbitten,
        private readonly Vereinsparameter $parameter,
    ) {}

    /**
     * Wann die Rücklastschriften zuletzt mitgeteilt wurden; verworfene Schreiben zählen nicht.
     *
     * @param  list<int>  $ids
     * @return array<int, array{am: string, im_ausgang: bool}> ruecklastschrift_id => Tag des Schreibens, ob es noch im Ausgang wartet
     */
    public function stand(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $stand = [];
        foreach (DB::select(
            'select distinct on (m.ruecklastschrift_id) m.ruecklastschrift_id, n.erzeugt_am::date::text as am, a.entschieden_am is null as im_ausgang
               from ruecklastschrift_mitteilung m
               join nachricht n on n.id = m.nachricht_id
               join nachricht_ausgang a on a.nachricht_id = n.id
              where m.ruecklastschrift_id = any(?::bigint[]) and a.entscheidung is distinct from \'verworfen\'
              order by m.ruecklastschrift_id, n.erzeugt_am desc',
            ['{'.implode(',', array_map(intval(...), $ids)).'}'],
        ) as $z) {
            $stand[(int) $z->ruecklastschrift_id] = ['am' => (string) $z->am, 'im_ausgang' => (bool) $z->im_ausgang];
        }

        return $stand;
    }

    /**
     * Schreibt die Zahler der Rücklastschriften an: je Zahler eine Nachricht im Ausgang, dazu die Mahnsperre.
     *
     * @param  list<int>  $ids  Rücklastschriften
     * @param  array{email?: int|null, brief?: int|null}  $vorlagen
     * @return array{erzeugt: int, gesperrt: int, uebersprungen: list<string>}
     */
    public function anschreiben(int $userId, array $ids, array $vorlagen, ?string $tag = null): array
    {
        $tag ??= now()->toDateString();

        return DB::transaction(function () use ($userId, $ids, $vorlagen, $tag): array {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Rücklastschrift mitteilen', $tag);
            $ergebnis = ['erzeugt' => 0, 'gesperrt' => 0, 'uebersprungen' => []];
            $tage = (int) $this->parameter->wert('lastschrift.ruecklastschrift_mahnsperre_tage', $tag);

            foreach ($this->faelle($ids, $tag) as $partnerId => $faelle) {
                $name = (string) ($faelle[0]->name ?? 'Partner '.$partnerId);
                $faelle = array_values(array_filter($faelle, function (\stdClass $f) use (&$ergebnis, $name): bool {
                    $grund = match (true) {
                        $f->grund_code === self::VERSTORBEN => 'Bank meldet „verstorben“, bitte von Hand klären',
                        (bool) $f->mitgeteilt => 'schon angeschrieben',
                        (float) $f->offen <= 0 => 'nicht mehr offen',
                        default => null,
                    };
                    if ($grund !== null) {
                        $ergebnis['uebersprungen'][] = "{$name}: {$grund}";
                    }

                    return $grund === null;
                }));
                if ($faelle === []) {
                    continue;
                }

                $weg = $this->kanalwahl->fuer($partnerId, self::ZWECK, $tag);
                $nachricht = $weg->wirdVersendet()
                    ? $this->nachrichten->erzeugen($partnerId, self::ZWECK, $vorlagen, $tag, $this->werte($partnerId, $faelle, $tag), $weg)
                    : null;
                if ($nachricht === null) {
                    $ergebnis['uebersprungen'][] = $name.': '.match (true) {
                        ! $weg->wirdVersendet() => (string) $weg->ausgeschlossen,
                        $weg->kanal === 'portal' => 'Portal, dafür gibt es noch keinen Versand',
                        default => 'keine Vorlage für '.($weg->kanal === 'email' ? 'E-Mail' : 'Brief').' gewählt',
                    };

                    continue;
                }
                foreach ($faelle as $f) {
                    DB::table('ruecklastschrift_mitteilung')->insert(['ruecklastschrift_id' => (int) $f->id, 'nachricht_id' => $nachricht]);
                }
                app(Ausgang::class)->ablegen($nachricht, $userId);
                $ergebnis['erzeugt']++;

                if ($tage > 0 && $this->mahnsperreSetzen($partnerId, $tag, $tage)) {
                    $ergebnis['gesperrt']++;
                }
            }

            return $ergebnis;
        });
    }

    /**
     * Testmail an die eigene Adresse mit den Werten des ersten markierten Zahlers; erzeugt und vermerkt nichts.
     *
     * @param  list<int>  $ids
     * @return array{ok: bool, text: string}
     */
    public function testmail(User $an, int $vorlageId, array $ids, ?string $tag = null): array
    {
        $tag ??= now()->toDateString();
        foreach ($this->faelle($ids, $tag) as $partnerId => $faelle) {
            return app(Testmail::class)->ausVorlage($an, $vorlageId, $partnerId, $this->werte($partnerId, $faelle, $tag));
        }

        return app(Testmail::class)->ausVorlage($an, $vorlageId);
    }

    /**
     * Werte der Platzhalter für ein Schreiben an einen Zahler. Grund, Tag und Mandat nimmt Fundus von der jüngsten
     * Rücklastschrift, die Forderungen und den Betrag von allen.
     *
     * @param  non-empty-list<\stdClass>  $faelle
     * @return array<string, string>
     */
    public function werte(int $partnerId, array $faelle, string $tag): array
    {
        usort($faelle, fn (\stdClass $a, \stdClass $b): int => [$a->rueckgabetag, $a->id] <=> [$b->rueckgabetag, $b->id]);
        $juengste = $faelle[array_key_last($faelle)];
        $code = (string) $juengste->grund_code;

        $zeilen = [];
        $offen = 0;
        $gebuehr = 0;
        foreach ($faelle as $f) {
            $zeilen[] = ($f->bezug ?? 'Forderung '.$f->forderung_id).', fällig am '.Anzeige::datum((string) $f->faellig_am).': '.Anzeige::euro((string) $f->offen);
            $offen += (int) round((float) $f->offen * 100);
            if ($f->gebuehr_offen !== null && (float) $f->gebuehr_offen > 0) {
                $gebuehr += (int) round((float) $f->gebuehr_offen * 100);
            }
        }
        $ungueltig = in_array($code, self::KONTO_UNGUELTIG, true);
        $widerspruch = in_array($code, self::WIDERSPRUCH, true);
        $nutzbar = ! $ungueltig && ! $widerspruch && (bool) $juengste->mandat_nutzbar;
        $euro = fn (int $cent): string => Anzeige::euro(number_format($cent / 100, 2, '.', ''));

        return [
            'rueckgabegrund' => (string) $juengste->grund,
            'rueckgabetag' => Anzeige::datum((string) $juengste->rueckgabetag),
            'mandatsreferenz' => (string) ($juengste->mandatsreferenz ?? ''),
            'forderungen' => implode("\n", $zeilen),
            'betrag' => $euro($offen + $gebuehr),
            'gebuehr' => $gebuehr > 0 ? $euro($gebuehr) : '',
            'konto_ungueltig' => $ungueltig ? 'ja' : '',
            'widerspruch' => $widerspruch ? 'ja' : '',
            'erneuter_einzug' => $nutzbar ? 'ja' : '',
            'bitte_ueberweisen' => ! $ungueltig && ! $widerspruch && ! $nutzbar ? 'ja' : '',
            'portal_link' => $ungueltig ? ($this->mandatsbitten->portalLink($partnerId, $tag) ?? '') : '',
        ];
    }

    /**
     * Die Rücklastschriften mit allem, was das Schreiben braucht, je Zahler.
     *
     * @param  list<int>  $ids
     * @return array<int, non-empty-list<\stdClass>> schuldner_partner_id => Fälle
     */
    private function faelle(array $ids, string $tag): array
    {
        if ($ids === []) {
            return [];
        }
        $gruppen = [];
        foreach (DB::select(
            "select r.id, r.grund_code, r.grund, r.rueckgabetag::text as rueckgabetag, p.mandatsreferenz, coalesce(mz.nutzbar, false) as mandat_nutzbar,
                    f.id as forderung_id, f.schuldner_partner_id, f.bezug, f.faellig_am::text as faellig_am, s.offen::text as offen,
                    (select gs.offen::text from ruecklastschrift_gebuehr g join forderung_stand gs on gs.forderung_id = g.forderung_id
                      where g.ruecklastschrift_id = r.id) as gebuehr_offen,
                    exists (select from ruecklastschrift_mitteilung m join nachricht_ausgang a on a.nachricht_id = m.nachricht_id
                             where m.ruecklastschrift_id = r.id and a.entscheidung is distinct from 'verworfen') as mitgeteilt,
                    (select pn.anzeigename from partner_name_am(f.schuldner_partner_id, ?::date) pn) as name
               from ruecklastschrift r
               join lastschriftlauf_position p on p.id = r.lastschriftlauf_position_id
               join forderung f on f.id = p.forderung_id
               join forderung_stand s on s.forderung_id = f.id
               left join sepa_mandat_am(?::date) mz on mz.sepa_mandat_id = p.sepa_mandat_id
              where r.id = any(?::bigint[])
              order by f.schuldner_partner_id, r.rueckgabetag, r.id",
            [$tag, $tag, '{'.implode(',', array_map(intval(...), $ids)).'}'],
        ) as $f) {
            $gruppen[(int) $f->schuldner_partner_id][] = $f;
        }

        return $gruppen;
    }

    /** Mahnsperre ab heute für $tage Tage, außer es gilt in der Zeit schon eine; true, wenn gesetzt */
    private function mahnsperreSetzen(int $partnerId, string $tag, int $tage): bool
    {
        $bis = date('Y-m-d', (int) strtotime($tag.' +'.$tage.' days'));
        if (DB::table('mahnsperre')->where('partner_id', $partnerId)->whereRaw('gueltig && daterange(?::date, ?::date)', [$tag, $bis])->exists()) {
            return false;
        }
        DB::insert('insert into mahnsperre (partner_id, gueltig, grund) values (?, daterange(?::date, ?::date), ?)',
            [$partnerId, $tag, $bis, 'Rücklastschrift mitgeteilt (Frist bis '.Anzeige::datum(date('Y-m-d', (int) strtotime($bis.' -1 day'))).')']);

        return true;
    }
}
