<?php

declare(strict_types=1);

namespace App\Partner;

use App\Altdaten\Bereinigung;
use App\Datenschutz\Bankdatenloeschung;
use App\Kassenbuch\Geldkonten;
use App\Support\Iban;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Verdacht auf doppelt angelegte Partner (Fachkonzept 6.4): ähnlicher Name und ein gemeinsames Merkmal
 * (Geburtsdatum, E-Mail, Anschrift, IBAN). Wie streng, stellt der Verein als Vergleichsschärfe in Prozent ein
 * (mitglieder.dubletten_schaerfe, 2.12.2026). Sie gilt für alle Textvergleiche: Name, Straße (bei gleicher
 * Postleitzahl und Hausnummer) und den Teil der E-Mail-Adresse vor dem @ (bei gleicher Domain). 100 = nur exakt Gleiches.
 * Geburtsdatum und IBAN bleiben exakt: Ein Tippfehler im Datum ist kein Hinweis, die IBAN fängt ihn mit der Prüfziffer ab.
 *
 * Die IBAN vergleicht Fundus über ihren Suchwert (App\Support\Iban), ohne zu entschlüsseln. Ein gemeinsames Konto
 * bei verschiedenen Namen ist normal (Eltern zahlen für mehrere, Ehepaare) und darum nie ein Dublettenverdacht, sondern
 * nur ein Hinweis (gleichesKonto, kontoteiler; 26.11.2026).
 *
 * @phpstan-type Person array{id: int, anzeige: string, name: string, geburt: ?string, ibans: list<string>, lokal: ?string, domain: ?string, plz: ?string, strasse: ?string, hausnummer: ?string}
 */
final class Dublettensuche
{
    public function __construct(private readonly Vereinsparameter $parameter) {}

    /**
     * @param  int|null  $schwelle  Vergleichsschärfe in Prozent; leer = nach Vereinsparameter (schwelle()). Der Schieberegler
     *                              der Dublettenliste setzt sie nur für die Ansicht (30.11./2.12.2026).
     * @return list<array{a: int, b: int, name_a: string, name_b: string, gruende: string, aehnlichkeit: int}> Paare, der ältere Eintrag zuerst
     */
    public function paare(string $stichtag, ?int $schwelle = null): array
    {
        $schwelle ??= $this->schwelle($stichtag);
        // Verglichen wird nur, was sich ein grobes Merkmal teilt (Geburtstag, IBAN, Postleitzahl, E-Mail-Domain). Ein Verdacht
        // braucht ohnehin ein gemeinsames Merkmal, und so bleibt die Prüfung bei einigen Tausend Partnern schnell. Innerhalb
        // eines Korbs entscheidet die Vergleichsschärfe, auch über unscharf gleiche Anschriften und E-Mail-Adressen.
        $koerbe = [];
        foreach ($this->personen($stichtag) as $p) {
            foreach (array_filter(['g' => $p['geburt'], 'p' => $p['strasse'] === null ? null : $p['plz'], 'd' => $p['domain']]) as $art => $wert) {
                $koerbe[$art.'|'.$wert][] = $p;
            }
            foreach ($p['ibans'] as $suchwert) {
                $koerbe['i|'.$suchwert][] = $p;
            }
        }
        $paare = [];
        $geprueft = [];
        foreach ($koerbe as $korb) {
            foreach ($korb as $i => $a) {
                foreach (array_slice($korb, $i + 1) as $b) {
                    $schluessel = $a['id'].'-'.$b['id'];
                    if (isset($geprueft[$schluessel])) {
                        continue;
                    }
                    $geprueft[$schluessel] = true;
                    if (($treffer = $this->vergleich($a, $b, $schwelle)) !== null) {
                        $paare[$schluessel] = ['a' => $a['id'], 'b' => $b['id'], 'name_a' => $a['anzeige'], 'name_b' => $b['anzeige'],
                            'gruende' => implode(', ', $treffer['gruende']), 'aehnlichkeit' => $treffer['aehnlichkeit']];
                    }
                }
            }
        }
        // Ähnlichste zuerst, damit beim Lockern des Reglers die neuen, unsichereren Fälle unten dazukommen
        uasort($paare, fn (array $x, array $y): int => [$y['aehnlichkeit'], $x['a'], $x['b']] <=> [$x['aehnlichkeit'], $y['a'], $y['b']]);

        return array_values($paare);
    }

    /** Vergleichsschärfe in Prozent (Vereinsparameter mitglieder.dubletten_schaerfe, 2.12.2026) */
    public function schwelle(string $stichtag): int
    {
        return (int) $this->parameter->wert('mitglieder.dubletten_schaerfe', $stichtag);
    }

    /**
     * Ähnliche Einträge zu einer neuen Person (öffentliche Formulare, Import)
     *
     * @return list<array{id: int, anzeige: string, gruende: string}>
     */
    public function aehnliche(string $vorname, string $nachname, ?string $email, ?string $plz, ?string $strasse, ?string $hausnummer, ?string $geburt, string $stichtag): array
    {
        $neu = self::person(0, '', $vorname.' '.$nachname, $email, $geburt, $plz, $strasse, $hausnummer, []);
        $schwelle = $this->schwelle($stichtag);
        $liste = [];
        foreach ($this->personen($stichtag) as $p) {
            if (($treffer = $this->vergleich($neu, $p, $schwelle)) !== null) {
                $liste[] = ['id' => $p['id'], 'anzeige' => $p['anzeige'], 'gruende' => implode(', ', $treffer['gruende'])];
            }
        }

        return array_slice($liste, 0, 5);
    }

    /**
     * Gründe für einen Verdacht oder null. Ähnlichkeit ist die des Namens (für die Sortierung).
     *
     * @param  Person  $a
     * @param  Person  $b
     * @return array{gruende: list<string>, aehnlichkeit: int}|null
     */
    private function vergleich(array $a, array $b, int $schwelle): ?array
    {
        // Zwei verschiedene Geburtsdaten: verschiedene Personen (z. B. Vater und Sohn)
        if ($a['geburt'] !== null && $b['geburt'] !== null && $a['geburt'] !== $b['geburt']) {
            return null;
        }
        $name = self::prozent($a['name'], $b['name']);
        if ($name < $schwelle) {
            return null;
        }
        $gemeinsam = [];
        if ($a['geburt'] !== null && $a['geburt'] === $b['geburt']) {
            $gemeinsam[] = 'gleiches Geburtsdatum';
        }
        if ($a['lokal'] !== null && $a['domain'] === $b['domain'] && $b['lokal'] !== null && ($p = self::prozent($a['lokal'], $b['lokal'])) >= $schwelle) {
            $gemeinsam[] = $p === 100 ? 'gleiche E-Mail-Adresse' : "ähnliche E-Mail-Adresse ({$p} %)";
        }
        if ($a['strasse'] !== null && $b['strasse'] !== null && $a['plz'] === $b['plz'] && $a['hausnummer'] === $b['hausnummer']
            && ($p = self::prozent($a['strasse'], $b['strasse'])) >= $schwelle) {
            $gemeinsam[] = $p === 100 ? 'gleiche Anschrift' : "ähnliche Anschrift ({$p} %)";
        }
        if (array_intersect($a['ibans'], $b['ibans']) !== []) {
            $gemeinsam[] = 'gleiche IBAN';
        }
        if ($gemeinsam === []) {
            return null;
        }

        return ['gruende' => [$name === 100 ? 'gleicher Name' : "ähnlicher Name ({$name} %)", ...$gemeinsam], 'aehnlichkeit' => $name];
    }

    /** Ähnlichkeit zweier Vergleichsformen in ganzen Prozent; 100 nur bei Gleichheit (similar_text rundet sonst hoch) */
    private static function prozent(string $a, string $b): int
    {
        if ($a === $b) {
            return 100;
        }
        similar_text($a, $b, $prozent);

        return min(99, (int) floor($prozent));
    }

    /** @return list<Person> */
    private function personen(string $stichtag): array
    {
        return array_map(fn (\stdClass $z): array => self::person((int) $z->id, $z->name.' (Partner '.$z->partnernummer.')'.($z->ort === null ? '' : ', '.$z->ort), (string) $z->name,
            $z->email, $z->geburtsdatum, $z->plz, $z->strasse, $z->hausnummer, $z->ibans === null ? [] : explode(',', (string) $z->ibans)),
            array_values(DB::select(
                "select p.id, p.partnernummer, concat_ws(' ', n.vorname, n.nachname) as name, d.geburtsdatum::text as geburtsdatum, a.plz, a.strasse, a.hausnummer, a.ort,
                        (select lower(e.adresse) from partner_email(p.id, ?::date) e where e.rang = 1) as email,
                        (select string_agg(distinct z.iban_suchwert, ',') from bankverbindung b join bankverbindung_zustand z on z.bankverbindung_id = b.id
                          where b.partner_id = p.id and z.gueltig @> ?::date and z.iban_suchwert <> ?) as ibans
                   from partner p
                   join personenname n on n.partner_id = p.id and n.gueltig @> ?::date and n.vorname <> 'Anonymisiert'
                   left join personendaten d on d.partner_id = p.id and d.gueltig @> ?::date
                   left join lateral partner_anschrift(p.id, ?::date) a on a.rang = 1
                  where not exists (select 1 from partner_zusammenfuehrung pz where pz.uebernommen_id = p.id and pz.aufgehoben_am is null)
                  order by p.id", [$stichtag, $stichtag, self::geloescht(), $stichtag, $stichtag, $stichtag])));
    }

    /**
     * Andere Partner, bei denen dieselbe IBAN zum Stichtag als Bankverbindung steht (Hinweis beim Erfassen). Leer bei
     * ungültiger IBAN und bei der Platzhalter-IBAN gelöschter Bankdaten, die alle gemeinsam haben.
     *
     * @return list<array{id: int, anzeige: string}>
     */
    public function gleichesKonto(?string $iban, ?int $ohnePartner, string $stichtag): array
    {
        $iban = Geldkonten::ibanOhneLeerzeichen((string) $iban);
        if ($iban === '' || ! Geldkonten::ibanGueltig($iban) || ($suchwert = Iban::suchwert($iban)) === self::geloescht()) {
            return [];
        }

        return array_values(array_map(fn (array $t): array => ['id' => $t['id'], 'anzeige' => $t['anzeige']],
            array_filter($this->kontoinhaber([$suchwert], $stichtag), fn (array $t): bool => $t['id'] !== $ohnePartner)));
    }

    /**
     * Je Bankverbindung des Partners die anderen Partner mit derselben IBAN (Partneransicht: „Dieses Konto nutzen auch“)
     *
     * @return array<int, list<array{id: int, anzeige: string}>> Bankverbindung → andere Partner; ohne Einträge, wenn niemand
     */
    public function kontoteiler(int $partnerId, string $stichtag): array
    {
        $eigene = DB::table('bankverbindung as b')->join('bankverbindung_zustand as z', 'z.bankverbindung_id', '=', 'b.id')
            ->where('b.partner_id', $partnerId)->whereRaw('z.gueltig @> ?::date', [$stichtag])->where('z.iban_suchwert', '<>', self::geloescht())
            ->pluck('z.iban_suchwert', 'b.id')->all();
        if ($eigene === []) {
            return [];
        }
        $andere = array_filter($this->kontoinhaber(array_values(array_unique($eigene)), $stichtag), fn (array $t): bool => $t['id'] !== $partnerId);
        $ergebnis = [];
        foreach ($eigene as $bankverbindung => $suchwert) {
            $teiler = array_values(array_map(fn (array $t): array => ['id' => $t['id'], 'anzeige' => $t['anzeige']],
                array_filter($andere, fn (array $t): bool => $t['suchwert'] === $suchwert)));
            if ($teiler !== []) {
                $ergebnis[(int) $bankverbindung] = $teiler;
            }
        }

        return $ergebnis;
    }

    /**
     * Partner mit einer dieser IBANs (Suchwerte) zum Stichtag; zusammengeführte (übernommene) zählen nicht, sie sind dieselbe Person
     *
     * @param  list<string>  $suchwerte
     * @return list<array{id: int, anzeige: string, suchwert: string}>
     */
    private function kontoinhaber(array $suchwerte, string $stichtag): array
    {
        return array_map(fn (\stdClass $z): array => ['id' => (int) $z->id, 'anzeige' => $z->name.' (Partner '.$z->partnernummer.')', 'suchwert' => (string) $z->iban_suchwert],
            array_values(DB::table('bankverbindung as b')->join('bankverbindung_zustand as z', 'z.bankverbindung_id', '=', 'b.id')
                ->join('partner as p', 'p.id', '=', 'b.partner_id')
                ->leftJoin('personenname as n', fn ($join) => $join->on('n.partner_id', '=', 'p.id')->whereRaw('n.gueltig @> ?::date', [$stichtag]))
                ->leftJoin('organisationsname as o', fn ($join) => $join->on('o.partner_id', '=', 'p.id')->whereRaw('o.gueltig @> ?::date', [$stichtag]))
                ->whereIn('z.iban_suchwert', $suchwerte)->whereRaw('z.gueltig @> ?::date', [$stichtag])
                ->whereNotExists(fn ($query) => $query->from('partner_zusammenfuehrung as pz')->whereColumn('pz.uebernommen_id', 'p.id')->whereNull('pz.aufgehoben_am'))
                ->distinct()->orderBy('p.id')
                ->get(['p.id', 'p.partnernummer', 'z.iban_suchwert', DB::raw("coalesce(nullif(concat_ws(' ', n.vorname, n.nachname), ''), o.name) as name")])->all()));
    }

    /** Suchwert der Platzhalter-IBAN, die gelöschte Bankdaten bekommen (Bankdatenloeschung::IBAN) */
    private static function geloescht(): string
    {
        return Iban::suchwert(Bankdatenloeschung::IBAN);
    }

    /**
     * Vergleichsformen einer Person. E-Mail: Teil vor dem @ und Domain getrennt, „googlemail.com“ = „gmail.com“.
     *
     * @param  list<string>  $ibans
     * @return Person
     */
    private static function person(int $id, string $anzeige, string $name, ?string $email, ?string $geburt, ?string $plz, ?string $strasse, ?string $hausnummer, array $ibans): array
    {
        $email = $email === null || ! str_contains($email, '@') ? null : mb_strtolower(trim($email));
        [$lokal, $domain] = $email === null ? [null, null] : explode('@', $email, 2) + [1 => ''];
        $mitStrasse = filled($plz) && filled($strasse);

        return ['id' => $id, 'anzeige' => $anzeige, 'name' => Bereinigung::vergleichsform($name), 'geburt' => $geburt, 'ibans' => $ibans,
            'lokal' => $lokal, 'domain' => $domain === 'googlemail.com' ? 'gmail.com' : $domain,
            'plz' => $mitStrasse ? trim((string) $plz) : null, 'strasse' => $mitStrasse ? Bereinigung::vergleichsform((string) $strasse) : null,
            'hausnummer' => $mitStrasse ? Bereinigung::vergleichsform((string) $hausnummer) : null];
    }
}
