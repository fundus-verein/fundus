<?php

declare(strict_types=1);

namespace App\Partner;

use App\Datenschutz\Bankdatenloeschung;
use App\Datenschutz\GesperrtePersonen;
use App\Mitglieder\Status;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Support\Suchwert;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Gruppen von Partnern mit gleicher E-Mail-Adresse oder gleicher IBAN (Fachkonzept 6.4; 30.11.2026, Stammdatenpflege).
 *
 * Anders als die Dublettensuche ist eine solche Gruppe kein Verdacht: Eltern teilen eine Adresse oder zahlen von einem Konto.
 * Die Listen helfen beim Prüfen, ob die Angaben stimmen (Tippfehler, falsch zugeordnet, doch dieselbe Person). Was geprüft
 * ist, blendet „So lassen“ aus (Tabelle gemeinsamkeit): gespeichert sind der Suchwert und die Partner, die damals
 * dazugehörten (gemeinsamkeit_partner). Kommt ein weiterer Partner dazu, erscheint die Gruppe wieder; geht einer weg, bleibt sie ausgeblendet.
 * Zusammengeführte (übernommene) Partner zählen nicht, sie sind dieselbe Person. Gelöschte Bankdaten zählen nicht.
 *
 * @phpstan-type Gruppe array{suchwert: string, wert: string, partner: list<array{id: int, anzeige: string, mitglied: string|null}>, ausgeblendet: int|null}
 */
final class Gemeinsamkeiten
{
    public const array ARTEN = ['email' => 'gleiche E-Mail-Adresse', 'iban' => 'gleiche IBAN'];

    /**
     * @param  'email'|'iban'  $art
     * @param  bool  $ausgeblendete  auch Gruppen zeigen, die „so lassen“ sind
     * @param  int  $schaerfe  nur E-Mail: ab welcher Ähnlichkeit des Teils vor dem @ (bei gleicher Domain) zwei Adressen in
     *                         eine Gruppe fallen; 100 = nur gleiche Adressen (Regler der Liste, 2.12.2026). Die IBAN
     *                         vergleicht Fundus immer exakt: Tippfehler fängt die Prüfziffer ab.
     * @return list<Gruppe> nach Wert sortiert
     */
    public function gruppen(string $art, string $stichtag, bool $ausgeblendete = false, int $schaerfe = 100): array
    {
        $gesperrt = app(GesperrtePersonen::class);
        $zeilen = array_values(array_filter($art === 'email' ? $this->emails($stichtag) : $this->ibans($stichtag),
            fn (\stdClass $z): bool => ! $gesperrt->verborgen($z->id)));
        // Ähnliche Adressen auf den Suchwert der ersten ihrer Gruppe legen; „So lassen“ gilt dann für jede Adresse der Gruppe
        $zu = $art === 'email' && $schaerfe < 100 ? self::aehnlicheAdressen(array_map(fn (\stdClass $z): string => (string) $z->wert, $zeilen), $schaerfe) : [];
        $je = [];
        foreach ($zeilen as $z) {
            $schluessel = $zu === [] ? (string) $z->suchwert : self::emailSuchwert($zu[(string) $z->wert]);
            $je[$schluessel]['werte'][(string) $z->wert] = true;
            $je[$schluessel]['suchwerte'][(string) $z->suchwert] = true;
            $je[$schluessel]['partner'][(int) $z->id] = ['id' => (int) $z->id, 'anzeige' => $z->name.' (Partner '.$z->partnernummer.')',
                'mitglied' => $z->status === null ? null : (Status::tryFrom((string) $z->status)?->bezeichnung() ?? (string) $z->status)];
        }
        $geprueft = $this->geprueft($art);
        $gruppen = [];
        foreach ($je as $suchwert => $g) {
            if (count($g['partner']) < 2) {
                continue;
            }
            $ids = array_keys($g['partner']);
            // Ausgeblendet, solange niemand dazugekommen ist
            $ausgeblendet = null;
            foreach (array_keys($g['suchwerte']) as $einer) {
                foreach ($geprueft[$einer] ?? [] as $id => $damals) {
                    if (array_diff($ids, $damals) === []) {
                        $ausgeblendet = $id;
                    }
                }
            }
            if ($ausgeblendet !== null && ! $ausgeblendete) {
                continue;
            }
            $werte = array_keys($g['werte']);
            sort($werte);
            $gruppen[] = ['suchwert' => (string) $suchwert, 'wert' => implode(', ', $werte), 'partner' => array_values($g['partner']), 'ausgeblendet' => $ausgeblendet];
        }
        usort($gruppen, fn (array $a, array $b): int => strcmp($a['wert'], $b['wert']));

        return $gruppen;
    }

    /**
     * Fasst ähnliche E-Mail-Adressen zusammen: gleiche Domain („googlemail.com“ = „gmail.com“) und der Teil vor dem @
     * mindestens $schaerfe Prozent ähnlich. Ketten zählen mit (a~b, b~c: eine Gruppe).
     *
     * @param  list<string>  $adressen  kleingeschrieben
     * @return array<string, string> Adresse => erste Adresse ihrer Gruppe
     */
    private static function aehnlicheAdressen(array $adressen, int $schaerfe): array
    {
        $adressen = array_values(array_unique($adressen));
        sort($adressen);
        $wurzel = array_combine($adressen, $adressen);
        $finden = function (string $a) use (&$wurzel): string {
            while ($wurzel[$a] !== $a) {
                $a = $wurzel[$a];
            }

            return $a;
        };
        $je = [];
        foreach ($adressen as $a) {
            [$lokal, $domain] = explode('@', $a, 2) + [1 => ''];
            $je[$domain === 'googlemail.com' ? 'gmail.com' : $domain][] = [$a, $lokal];
        }
        foreach ($je as $liste) {
            foreach ($liste as $i => [$a, $lokalA]) {
                foreach (array_slice($liste, $i + 1) as [$b, $lokalB]) {
                    similar_text($lokalA, $lokalB, $prozent);
                    if ($lokalA === $lokalB || $prozent >= $schaerfe) {
                        [$x, $y] = [$finden($a), $finden($b)];
                        if ($x !== $y) {
                            $wurzel[max($x, $y)] = min($x, $y);
                        }
                    }
                }
            }
        }

        return array_map($finden, $wurzel);
    }

    /** @param  'email'|'iban'  $art */
    public function anzahlOffen(string $art, string $stichtag): int
    {
        return count($this->gruppen($art, $stichtag));
    }

    /**
     * „So lassen“: Die Gruppe ist geprüft und in Ordnung.
     *
     * @param  'email'|'iban'  $art
     * @param  list<int>  $partnerIds  wie sie jetzt dazugehören
     */
    public function soLassen(string $art, string $suchwert, array $partnerIds, int $userId): int
    {
        if (count($partnerIds) < 2) {
            throw new \DomainException('Eine Gruppe hat mindestens zwei Partner.');
        }

        return DB::transaction(function () use ($art, $suchwert, $partnerIds, $userId): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Stammdatenpflege: so lassen', self::ARTEN[$art]);
            sort($partnerIds);

            $id = (int) DB::table('gemeinsamkeit')->insertGetId(['art' => $art, 'suchwert' => $suchwert, 'entschieden_von' => $userId]);
            DB::table('gemeinsamkeit_partner')->insert(array_map(fn (int $partner): array => ['gemeinsamkeit_id' => $id, 'partner_id' => $partner], array_values(array_unique($partnerIds))));

            return $id;
        });
    }

    /** „Wieder zeigen“: das „So lassen“ aufheben */
    public function wiederZeigen(int $gemeinsamkeitId, int $userId): void
    {
        DB::transaction(function () use ($gemeinsamkeitId, $userId): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Stammdatenpflege: wieder zeigen', "Gemeinsamkeit {$gemeinsamkeitId}");
            DB::update('update gemeinsamkeit set aufgehoben_am = now(), aufgehoben_von = ? where id = ? and aufgehoben_am is null', [$userId, $gemeinsamkeitId]);
        });
    }

    /** Suchwert einer E-Mail-Adresse: klein, ohne Leerraum, mit Vorsilbe, damit er nie einem IBAN-Suchwert gleicht */
    public static function emailSuchwert(string $adresse): string
    {
        return Suchwert::von('email:'.mb_strtolower(trim($adresse)));
    }

    /**
     * Gültige „So lassen“ je Suchwert
     *
     * @return array<string, array<int, list<int>>> Suchwert => [id => Partner damals]
     */
    private function geprueft(string $art): array
    {
        $ergebnis = [];
        foreach (DB::select('select g.id, g.suchwert, gp.partner_id from gemeinsamkeit g join gemeinsamkeit_partner gp on gp.gemeinsamkeit_id = g.id
                               where g.art = ? and g.aufgehoben_am is null order by g.id, gp.partner_id', [$art]) as $g) {
            $ergebnis[(string) $g->suchwert][(int) $g->id][] = (int) $g->partner_id;
        }

        return $ergebnis;
    }

    /** @return list<\stdClass> id, partnernummer, name, status, suchwert, wert */
    private function emails(string $stichtag): array
    {
        return array_map(function (\stdClass $z): \stdClass {
            $z->suchwert = self::emailSuchwert((string) $z->wert);

            return $z;
        }, $this->mitPartner(
            'select e.partner_id, lower(trim(z.adresse)) as wert, null as suchwert from email_adresse e
               join email_adresse_zustand z on z.email_adresse_id = e.id and z.gueltig @> ?::date', $stichtag));
    }

    /** @return list<\stdClass> id, partnernummer, name, status, suchwert, wert (IBAN gekürzt) */
    private function ibans(string $stichtag): array
    {
        $geloescht = Iban::suchwert(Bankdatenloeschung::IBAN);
        $zeilen = $this->mitPartner(
            'select b.partner_id, z.iban_verschluesselt as wert, z.iban_suchwert as suchwert from bankverbindung b
               join bankverbindung_zustand z on z.bankverbindung_id = b.id and z.gueltig @> ?::date and z.iban_suchwert <> ?', $stichtag, [$geloescht]);
        // Nur entschlüsseln, was in einer Gruppe steht, und nur gekürzt zeigen (wie die Partneransicht ohne „IBAN zeigen“)
        $anzahl = array_count_values(array_map(fn (\stdClass $z): string => (string) $z->suchwert, $zeilen));
        $gekuerzt = [];
        foreach ($zeilen as $z) {
            if (($anzahl[(string) $z->suchwert] ?? 0) > 1) {
                $gekuerzt[(string) $z->suchwert] ??= Iban::gekuerzt(Crypt::decryptString((string) $z->wert));
                $z->wert = $gekuerzt[(string) $z->suchwert];
            }
        }

        return $zeilen;
    }

    /**
     * @param  string  $quelle  liefert partner_id, wert, suchwert; erster Parameter ist der Stichtag
     * @param  list<string>  $weitere  weitere Parameter der Quelle
     * @return list<\stdClass>
     */
    private function mitPartner(string $quelle, string $stichtag, array $weitere = []): array
    {
        return array_values(DB::select(
            "select distinct on (q.suchwert, q.wert, p.id) p.id, p.partnernummer, q.wert, q.suchwert,
                    coalesce(nullif(concat_ws(' ', n.vorname, n.nachname), ''), o.name) as name,
                    (select m.status from mitgliedschaft_am(?::date) m where m.partner_id = p.id order by m.mitgliedschaft_id desc limit 1) as status
               from ({$quelle}) q
               join partner p on p.id = q.partner_id
               left join personenname n on n.partner_id = p.id and n.gueltig @> ?::date
               left join organisationsname o on o.partner_id = p.id and o.gueltig @> ?::date
              where not exists (select 1 from partner_zusammenfuehrung pz where pz.uebernommen_id = p.id and pz.aufgehoben_am is null)
                and coalesce(n.vorname, '') <> 'Anonymisiert'
              order by q.suchwert, q.wert, p.id",
            [$stichtag, $stichtag, ...$weitere, $stichtag, $stichtag]));
    }
}
