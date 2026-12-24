<?php

declare(strict_types=1);

namespace App\Mitglieder;

use App\Gruppen\Gruppen;
use App\Listen\Stammdatenfelder;
use App\Merkmale\Datentyp;
use App\Merkmale\Merkmale;
use App\Models\Mitgliedschaft;
use App\Partner\Darstellung;
use App\Portal\Portalstatus;
use App\Support\Anzeige;
use App\Support\Suche\Suchmuster;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Filter der Mitgliederliste (Fachkonzept 6.4) als feste Kriterien. Ein gespeicherter Filter ist nur
 * diese Definition (jsonb), nie SQL: So bleibt er lesbar, als Klartext beschreibbar (6.4, I69) und
 * zu jedem Stichtag neu anwendbar (regelbasierte Gruppen, 5.4.1).
 *
 * Kriterien (alle optional, fehlend = keine Einschränkung):
 *   status        „laufend“ (beantragt, aktiv, ruhend) oder eine Liste von Status (Häkchen im
 *                 Spaltenfilter); ein einzelner Status (ältere gespeicherte Filter) gilt als Liste mit einem.
 *                 Neben den Status gehen die Werte von Statusanzeige („aktiv_gekuendigt“ …): „aktiv“ heißt
 *                 weiter alle Aktiven, „aktiv_ungekuendigt“ nur die ohne erfasste Kündigung (6.2)
 *   name          Text im Namen am Stichtag (enthält)
 *   strasse       Text in der Straße der Hauptanschrift am Stichtag (enthält)
 *   email         Text in der E-Mail-Adresse am Stichtag (enthält)
 *   telefon       Text in der Telefonnummer am Stichtag (enthält)
 *   ohne          Liste aus strasse, email, telefon: Angabe fehlt am Stichtag („(leer)“ im Spaltenfilter)
 *   mitgliedsart  Liste von Mitgliedsart-IDs, am Stichtag
 *   typ           „person“ oder „organisation“
 *   ort           Text in PLZ oder Ort der Hauptanschrift am Stichtag
 *   eintritt_ab   Eintrittsjahr ab (einschließlich)
 *   eintritt_bis  Eintrittsjahr bis (einschließlich)
 *   austritt_ab   Austrittsjahr ab (Jahr des letzten Tags der Mitgliedschaft, einschließlich)
 *   austritt_bis  Austrittsjahr bis (einschließlich)
 *   ende_von      Ende wirksam ab (Datum, einschließlich): erster Tag im Status „beendet“, wie die Statistik zählt
 *   ende_bis      Ende wirksam bis (Datum, einschließlich); ein Austritt zum 31.12. wirkt am 1.1. (Fachkonzept 16)
 *   grund         Liste von Beendigungsgründen zu ende_von/ende_bis (Beendigungsgrund), ohne Angabe jeder Grund
 *   alter_von     Alter am Stichtag ab (Jahre, einschließlich), nur Personen mit Geburtsdatum
 *   alter_bis     Alter am Stichtag bis (einschließlich)
 *   beitrag_von   vereinbarter Jahresbeitrag am Stichtag ab (Euro, einschließlich), ohne beitragsfreie
 *   beitrag_bis   vereinbarter Jahresbeitrag bis (einschließlich)
 *   wohnort       Ort der Wohnanschrift am Stichtag, genau (sonst Postanschrift; wie „Mitglieder nach Wohnort“)
 *   zahlweise     Liste aus lastschrift, ueberweisung, bar, befreit (Beitragsvereinbarung am Stichtag)
 *   portal        Liste aus kein_zugang, zugang, gesperrt: Zugang zum Mitgliederportal am Stichtag (Portalstatus)
 *   gruppe        ID einer manuellen Gruppe, zu der das Mitglied am Stichtag gehört
 *   merkmal       {id, wert}: freies Merkmal des Partners am Stichtag; ohne wert = irgendein Wert gesetzt
 *                 (5.4.1). Sehen darf den Filter nur, wer das Merkmal sieht (prüft die Oberfläche);
 *                 vereinsweite Filter nur mit Merkmalen für alle mit der Mitgliederliste (Trigger).
 *   felder        {schlüssel: Zustand}: Spaltenfilter auf Felder des Feldkatalogs (Stammdatenfelder, 30.11.2026),
 *                 Zustand wie im Spaltenkopf (werte, text, jahre). Nur Felder ohne eigenes Recht (nicht Bank,
 *                 nicht Merkmale), damit ein vereinsweiter Filter nichts verrät, was nicht jeder mit der Liste sieht.
 */
final class Mitgliederfilter
{
    public const array ZAHLWEISEN = ['lastschrift' => 'Lastschrift', 'ueberweisung' => 'Überweisung', 'bar' => 'bar', 'befreit' => 'beitragsfrei'];

    public const array TYPEN = ['person' => 'Personen', 'organisation' => 'Organisationen', 'familie' => 'Familien'];

    /** Status, die „laufend“ zusammenfasst (Vorgabe der Mitgliederliste) */
    public const array LAUFEND = ['aktiv', 'beantragt', 'ruhend'];

    /**
     * Angaben, nach deren Fehlen sich filtern lässt (Kriterium „ohne“), mit ihrer Bezeichnung. „kuendigungsbestaetigung“
     * (23.11.2026, Backlog 17): gekündigt, Austritt noch nicht erreicht, und seit dem Eingang der Kündigung keine
     * Kündigungsbestätigung, die nicht verworfen ist, und kein Vermerk „anders erledigt“ zu dieser Kündigung (Arbeitsliste
     * „Kündigung ohne Bestätigung“, Kuendigungsbestaetigungen).
     */
    public const array OHNE = ['strasse' => 'Straße', 'email' => 'E-Mail', 'telefon' => 'Telefon', 'kuendigungsbestaetigung' => 'Kündigungsbestätigung (gekündigt)',
        'mitgliedsart' => 'Mitgliedsart', 'geburtsdatum' => 'Geburtsdatum (Personen)'];

    /** Bedingung zu „ohne Kündigungsbestätigung“ über der Zeile `mitgliedschaft` (aus Mitgliedschaft::zumStichtag) */
    public const string OHNE_KUENDIGUNGSBESTAETIGUNG = "mitgliedschaft.statusanzeige in ('aktiv_gekuendigt', 'ruhend_gekuendigt') and not exists (
            select 1 from nachricht n left join nachricht_ausgang f on f.nachricht_id = n.id
             where n.partner_id = mitgliedschaft.partner_id and n.zweck = 'kuendigungsbestaetigung' and f.entscheidung is distinct from 'verworfen'
               and n.erzeugt_am::date >= coalesce((select k.eingang_am from mitgliedschaft_status k
                     where k.mitgliedschaft_id = mitgliedschaft.id and k.status = 'beendet' and k.beendigungsgrund = 'kuendigung'
                     order by lower(k.gueltig) desc limit 1), '-infinity'::date))
        and not exists (select 1 from kuendigungsbestaetigung_vermerk v where v.mitgliedschaft_id = mitgliedschaft.id
               and v.eingang_am = (select k.eingang_am from mitgliedschaft_status k
                     where k.mitgliedschaft_id = mitgliedschaft.id and k.status = 'beendet' and k.beendigungsgrund = 'kuendigung'
                     order by lower(k.gueltig) desc limit 1))";

    /** Textkriterien „enthält“ mit ihrer Spalte und Bezeichnung */
    private const array TEXTE = ['name' => ['anzeigename', 'Name'], 'strasse' => ['strasse', 'Straße'], 'email' => ['email', 'E-Mail'], 'telefon' => ['telefon', 'Telefon']];

    /**
     * Definition prüfen und vereinheitlichen. Unbekannte Kriterien oder Werte sind ein Fehler,
     * damit kein gespeicherter Filter still etwas anderes tut, als er sagt.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public static function pruefen(array $definition): array
    {
        $sauber = [];
        foreach ($definition as $kriterium => $wert) {
            if ($wert === null || $wert === '' || $wert === []) {
                continue;
            }
            $sauber[$kriterium] = match ($kriterium) {
                'status' => self::status($wert),
                'name', 'strasse', 'email', 'telefon' => mb_substr(trim((string) $wert), 0, 100),
                'ohne' => self::auswahl($wert, array_keys(self::OHNE), $kriterium),
                'mitgliedsart' => self::ganzzahlen($wert, $kriterium),
                'typ' => array_key_exists((string) $wert, self::TYPEN) ? (string) $wert : throw self::ungueltig($kriterium),
                'ort' => mb_substr(trim((string) $wert), 0, 100),
                'eintritt_ab', 'eintritt_bis', 'austritt_ab', 'austritt_bis' => self::jahr($wert, $kriterium),
                'ende_von', 'ende_bis' => self::datum($wert, $kriterium),
                'grund' => self::auswahl($wert, array_column(Beendigungsgrund::cases(), 'value'), $kriterium),
                'alter_von', 'alter_bis' => is_numeric($wert) && (int) $wert >= 0 && (int) $wert <= 200 ? (int) $wert : throw self::ungueltig($kriterium),
                'beitrag_von', 'beitrag_bis' => self::betrag($wert, $kriterium),
                'wohnort' => mb_substr(trim((string) $wert), 0, 100),
                'zahlweise' => self::auswahl($wert, array_keys(self::ZAHLWEISEN), $kriterium),
                'gruppe' => is_numeric($wert) ? (int) $wert : throw self::ungueltig($kriterium),
                'merkmal' => self::merkmal($wert),
                'portal' => self::auswahl($wert, array_column(Portalstatus::cases(), 'value'), $kriterium),
                'felder' => self::felder($wert),
                default => throw new \DomainException("Unbekanntes Filterkriterium „{$kriterium}“."),
            };
        }
        if (($sauber['felder'] ?? null) === []) {
            unset($sauber['felder']);
        }
        foreach (['ort', 'name', 'strasse', 'email', 'telefon', 'wohnort'] as $text) {
            if (($sauber[$text] ?? null) === '') {
                unset($sauber[$text]);
            }
        }
        ksort($sauber);

        return $sauber;
    }

    /**
     * Kriterien auf die Mitgliederliste zum Stichtag anwenden (Builder aus Mitgliedschaft::zumStichtag).
     *
     * @param  Builder<Mitgliedschaft>  $query
     * @param  array<string, mixed>  $definition
     * @return Builder<Mitgliedschaft>
     */
    public static function anwenden(Builder $query, array $definition, string $stichtag): Builder
    {
        $d = self::pruefen($definition);
        foreach ($d as $kriterium => $wert) {
            match ($kriterium) {
                'status' => $query->whereIn('mitgliedschaft.statusanzeige', self::anzeigewerte($wert)),
                // Suchsprache (V14) wie in jedem Suchfeld; gespeicherte Filter mit einfachem Text bleiben „enthält“
                'name', 'strasse', 'email', 'telefon' => self::textBedingung($query, match ($kriterium) {
                    'name' => 'mitgliedschaft.anzeigename', 'strasse' => 'mitgliedschaft.strasse', 'email' => 'mitgliedschaft.email', default => 'mitgliedschaft.telefon',
                }, (string) $wert),
                'ohne' => $query->where(function (Builder $q) use ($wert, $stichtag): void {
                    foreach ($wert as $angabe) {
                        if ($angabe === 'kuendigungsbestaetigung') {
                            $q->whereRaw(self::OHNE_KUENDIGUNGSBESTAETIGUNG);

                            continue;
                        }
                        // Organisationen haben kein Geburtsdatum; gezählt wird wie in „Mitglieder nach Alter“ (Statistik)
                        if ($angabe === 'geburtsdatum') {
                            $q->where('mitgliedschaft.typ', '<>', 'organisation')->whereRaw('not exists (select 1 from personendaten d
                                where d.partner_id = mitgliedschaft.partner_id and d.gueltig @> ?::date and d.geburtsdatum is not null)', [$stichtag]);

                            continue;
                        }
                        // Leerer Text zählt wie keine Angabe (so zeigt ihn die Liste auch: „–“)
                        $q->where(fn (Builder $leer) => $leer->whereNull('mitgliedschaft.'.$angabe)->orWhere('mitgliedschaft.'.$angabe, ''));
                    }
                }),
                'mitgliedsart' => $query->whereExists(fn ($q) => $q->select(DB::raw(1))->from('mitgliedschaft_mitgliedsart as mz')
                    ->whereColumn('mz.mitgliedschaft_id', 'mitgliedschaft.id')->whereIn('mz.mitgliedsart_id', $wert)
                    ->whereRaw('mz.gueltig @> ?::date', [$stichtag])),
                'typ' => $query->where('mitgliedschaft.typ', $wert),
                'ort' => self::textBedingung($query, 'mitgliedschaft.ort', (string) $wert),
                'eintritt_ab' => $query->whereRaw('extract(year from mitgliedschaft.eintritt::date) >= ?', [$wert]),
                'eintritt_bis' => $query->whereRaw('extract(year from mitgliedschaft.eintritt::date) <= ?', [$wert]),
                // Gespeichert ist der erste Tag danach; das Jahr ist das des letzten Tags (wie die Liste zeigt)
                'austritt_ab' => $query->whereRaw('extract(year from mitgliedschaft.austritt::date - 1) >= ?', [$wert]),
                'austritt_bis' => $query->whereRaw('extract(year from mitgliedschaft.austritt::date - 1) <= ?', [$wert]),
                // Erster Tag „beendet“ im Zeitraum, wie die Statistik Austritte zählt (Fachkonzept 16; 6.12.2026);
                // Zeitraum und Grund gelten für dieselbe Statuszeile, darum eine Bedingung für alle drei Kriterien
                'ende_von', 'ende_bis', 'grund' => $kriterium === array_key_first(array_intersect_key($d, array_flip(['ende_bis', 'ende_von', 'grund'])))
                    ? self::ende($query, $d) : $query,
                'alter_von', 'alter_bis' => $query->where('mitgliedschaft.typ', '<>', 'organisation')->whereRaw(
                    'exists (select 1 from personendaten d where d.partner_id = mitgliedschaft.partner_id and d.gueltig @> ?::date
                        and extract(year from age(?::date, d.geburtsdatum)) '.($kriterium === 'alter_von' ? '>=' : '<=').' ?)', [$stichtag, $stichtag, $wert]),
                'beitrag_von', 'beitrag_bis' => $query->whereRaw('exists (select 1 from beitragsvereinbarung bv
                    join beitragsvereinbarung_zustand bz on bz.beitragsvereinbarung_id = bv.id and bz.gueltig @> ?::date
                    where bv.mitgliedschaft_id = mitgliedschaft.id and bz.befreiungsgrund is null
                      and bz.jahresbetrag '.($kriterium === 'beitrag_von' ? '>=' : '<=').' ?::numeric)', [$stichtag, $wert]),
                'wohnort' => $query->whereRaw("exists (select 1 from partner_anschrift(mitgliedschaft.partner_id, ?::date, 'wohn') a
                    where a.rang = 1 and a.ort = ?)", [$stichtag, $wert]),
                'zahlweise' => $query->whereExists(fn ($q) => $q->select(DB::raw(1))->from('beitragsvereinbarung as bv')
                    ->join('beitragsvereinbarung_zustand as bz', 'bz.beitragsvereinbarung_id', '=', 'bv.id')
                    ->whereColumn('bv.mitgliedschaft_id', 'mitgliedschaft.id')
                    ->whereRaw('bz.gueltig @> ?::date', [$stichtag])
                    ->where(fn ($w) => $w->whereIn('bz.zahlweise', array_values(array_diff($wert, ['befreit'])))
                        ->when(in_array('befreit', $wert, true), fn ($b) => $b->orWhereNotNull('bz.befreiungsgrund')))),
                'gruppe' => $query->whereExists(fn ($q) => $q->select(DB::raw(1))->from('gruppe_partner as gz')
                    ->whereColumn('gz.partner_id', 'mitgliedschaft.partner_id')->where('gz.gruppe_id', $wert)
                    ->whereRaw('gz.gueltig @> ?::date', [$stichtag])),
                'merkmal' => $query->whereExists(fn ($q) => $q->select(DB::raw(1))->from('merkmalswert as mw')
                    ->join('merkmalswert_zustand as mwz', 'mwz.merkmalswert_id', '=', 'mw.id')
                    // am Partner oder an dieser Mitgliedschaft (Merkmal „für Mitgliedschaften“)
                    ->where(fn ($t) => $t->whereColumn('mw.partner_id', 'mitgliedschaft.partner_id')->orWhereColumn('mw.mitgliedschaft_id', 'mitgliedschaft.id'))
                    ->where('mw.merkmalsdefinition_id', $wert['id'])
                    ->whereRaw('mwz.gueltig @> ?::date', [$stichtag])
                    ->when(isset($wert['wert']), fn ($w) => $w->where('mwz.wert', self::merkmalswert((int) $wert['id'], (string) $wert['wert'])))),
                // Werte sind geprüft (pruefen), darum als Feld für „= any“
                'portal' => (function () use ($query, $stichtag, $wert): void {
                    [$ausdruck, $werte] = Portalstatus::sql('mitgliedschaft.partner_id', $stichtag);
                    $query->whereRaw($ausdruck.' = any(?::text[])', [...$werte, '{'.implode(',', $wert).'}']);
                })(),
                'felder' => (function () use ($query, $stichtag, $wert): void {
                    $felder = app(Stammdatenfelder::class)->alle($stichtag);
                    foreach ($wert as $schluessel => $zustand) {
                        Stammdatenfelder::bedingung($query, $felder[$schluessel], $stichtag, $zustand);
                    }
                })(),
                default => throw new \LogicException("Kriterium {$kriterium} ohne Abfrage."),
            };
        }

        return $query;
    }

    /**
     * Partner, auf die der Filter am Stichtag zutrifft (regelbasierte Gruppen).
     *
     * @param  array<string, mixed>  $definition
     * @return list<int>
     */
    public static function partnerAm(array $definition, string $stichtag): array
    {
        return array_values(array_unique(array_map('intval',
            self::anwenden(Mitgliedschaft::zumStichtag($stichtag), $definition, $stichtag)
                ->orderBy('partner_id')->pluck('partner_id')->all())));
    }

    /**
     * Auswahl in Klartext (6.4, I69): „Mitglieder am 17.11.2026 · laufend · Mitgliedsart ermäßigt · 12 Treffer“.
     *
     * @param  array<string, mixed>  $definition
     */
    public static function klartext(array $definition, string $stichtag, ?int $treffer = null): string
    {
        $d = self::pruefen($definition);
        $teile = ['Mitglieder am '.Darstellung::datum($stichtag)];
        $teile[] = match ($s = $d['status'] ?? null) {
            null => 'alle Status',
            'laufend' => 'laufend (beantragt, aktiv, ruhend)',
            default => self::statusKlartext($s),
        };
        if (isset($d['name'])) {
            $teile[] = 'Name enthält „'.$d['name'].'“';
        }
        if (isset($d['typ'])) {
            $teile[] = 'nur '.self::TYPEN[$d['typ']];
        }
        if (isset($d['mitgliedsart'])) {
            $arten = app(Mitgliedsarten::class)->auswahl($stichtag);
            $teile[] = 'Mitgliedsart '.implode(' oder ', array_map(fn (int $id): string => $arten[$id] ?? "Nr. {$id}", $d['mitgliedsart']));
        }
        if (isset($d['ort'])) {
            $teile[] = 'Ort enthält „'.$d['ort'].'“';
        }
        foreach (['strasse', 'email', 'telefon'] as $text) {
            if (isset($d[$text])) {
                $teile[] = self::TEXTE[$text][1].' enthält „'.$d[$text].'“';
            }
        }
        foreach ($d['ohne'] ?? [] as $angabe) {
            $teile[] = 'ohne '.self::OHNE[$angabe];
        }
        if (isset($d['eintritt_ab']) || isset($d['eintritt_bis'])) {
            $teile[] = self::jahre('Eintritt', $d['eintritt_ab'] ?? null, $d['eintritt_bis'] ?? null);
        }
        if (isset($d['austritt_ab']) || isset($d['austritt_bis'])) {
            $teile[] = self::jahre('Austritt', $d['austritt_ab'] ?? null, $d['austritt_bis'] ?? null);
        }
        if (isset($d['ende_von']) || isset($d['ende_bis'])) {
            $teile[] = self::spanne('Ende wirksam', isset($d['ende_von']) ? Darstellung::datum($d['ende_von']) : null,
                isset($d['ende_bis']) ? Darstellung::datum($d['ende_bis']) : null)
                .(isset($d['grund']) ? ', Grund '.implode(' oder ', array_map(fn (string $g): string => Beendigungsgrund::from($g)->bezeichnung(), $d['grund'])) : '');
        } elseif (isset($d['grund'])) {
            $teile[] = 'Ende mit Grund '.implode(' oder ', array_map(fn (string $g): string => Beendigungsgrund::from($g)->bezeichnung(), $d['grund']));
        }
        if (isset($d['alter_von']) || isset($d['alter_bis'])) {
            $teile[] = self::spanne('Alter', isset($d['alter_von']) ? (string) $d['alter_von'] : null, isset($d['alter_bis']) ? (string) $d['alter_bis'] : null);
        }
        if (isset($d['beitrag_von']) || isset($d['beitrag_bis'])) {
            $teile[] = self::spanne('Jahresbeitrag', isset($d['beitrag_von']) ? Anzeige::euro($d['beitrag_von']) : null,
                isset($d['beitrag_bis']) ? Anzeige::euro($d['beitrag_bis']) : null);
        }
        if (isset($d['wohnort'])) {
            $teile[] = 'Wohnort „'.$d['wohnort'].'“';
        }
        if (isset($d['zahlweise'])) {
            $teile[] = 'Zahlweise '.implode(' oder ', array_map(fn (string $z): string => self::ZAHLWEISEN[$z], $d['zahlweise']));
        }
        if (isset($d['gruppe'])) {
            $teile[] = 'in Gruppe „'.(app(Gruppen::class)->am((int) $d['gruppe'], $stichtag)->bezeichnung ?? 'Nr. '.$d['gruppe']).'“';
        }
        if (isset($d['portal'])) {
            $teile[] = 'Portal: '.implode(' oder ', array_map(fn (string $p): string => Portalstatus::from($p)->bezeichnung(), $d['portal']));
        }
        if (isset($d['merkmal'])) {
            $m = app(Merkmale::class)->am((int) $d['merkmal']['id'], $stichtag);
            $name = 'Merkmal „'.($m->bezeichnung ?? 'Nr. '.$d['merkmal']['id']).'“';
            $teile[] = isset($d['merkmal']['wert']) ? $name.' = '.$d['merkmal']['wert'] : $name.' gesetzt';
        }
        if (isset($d['felder'])) {
            $felder = app(Stammdatenfelder::class)->alle($stichtag);
            foreach ($d['felder'] as $schluessel => $zustand) {
                $teile[] = Stammdatenfelder::klartext($felder[$schluessel], $zustand);
            }
        }
        if ($treffer !== null) {
            $teile[] = $treffer === 1 ? '1 Treffer' : $treffer.' Treffer';
        }

        return implode(' · ', $teile);
    }

    /**
     * Zustand der Tabellenfilter (Filament) → Definition.
     *
     * @param  array<string, mixed>|null  $tabelle
     * @return array<string, mixed>
     */
    public static function ausTabellenfiltern(?array $tabelle): array
    {
        $t = $tabelle ?? [];

        return self::pruefen([
            // „value“: Links und Lesezeichen aus der Zeit vor den Spaltenfiltern (ein Status oder „laufend“)
            'status' => ($t['status']['values'] ?? null) ?: ($t['status']['value'] ?? null),
            'name' => $t['name']['text'] ?? null,
            'strasse' => $t['strasse']['text'] ?? null,
            'email' => $t['email']['text'] ?? null,
            'telefon' => $t['telefon']['text'] ?? null,
            'ohne' => $t['ohne']['values'] ?? null,
            'mitgliedsart' => $t['mitgliedsart']['values'] ?? null,
            'typ' => $t['typ']['value'] ?? null,
            'ort' => $t['ort']['ort'] ?? null,
            'eintritt_ab' => $t['eintritt']['ab'] ?? null,
            'eintritt_bis' => $t['eintritt']['bis'] ?? null,
            'austritt_ab' => $t['austritt']['ab'] ?? null,
            'austritt_bis' => $t['austritt']['bis'] ?? null,
            'ende_von' => $t['ende']['von'] ?? null,
            'ende_bis' => $t['ende']['bis'] ?? null,
            'grund' => $t['ende']['grund'] ?? null,
            'alter_von' => $t['alter']['von'] ?? null,
            'alter_bis' => $t['alter']['bis'] ?? null,
            'beitrag_von' => $t['beitrag']['von'] ?? null,
            'beitrag_bis' => $t['beitrag']['bis'] ?? null,
            'wohnort' => $t['wohnort']['text'] ?? null,
            'zahlweise' => $t['zahlweise']['values'] ?? null,
            'gruppe' => $t['gruppe']['value'] ?? null,
            'portal' => $t['portal']['values'] ?? null,
            'merkmal' => filled($t['merkmal']['merkmal'] ?? null) ? ['id' => $t['merkmal']['merkmal'], 'wert' => $t['merkmal']['wert'] ?? null] : null,
        ]);
    }

    /**
     * Definition → Zustand der Tabellenfilter. Fehlender Status heißt „alle“, nicht die Vorgabe „laufend“.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, array<string, mixed>>
     */
    public static function zuTabellenfiltern(array $definition): array
    {
        $d = self::pruefen($definition);

        return [
            'status' => ['values' => isset($d['status']) ? self::anzeigewerte($d['status']) : []],
            'name' => ['text' => $d['name'] ?? null],
            'strasse' => ['text' => $d['strasse'] ?? null],
            'email' => ['text' => $d['email'] ?? null],
            'telefon' => ['text' => $d['telefon'] ?? null],
            'ohne' => ['values' => $d['ohne'] ?? []],
            'mitgliedsart' => ['values' => array_map('strval', $d['mitgliedsart'] ?? [])],
            'typ' => ['value' => $d['typ'] ?? null],
            'ort' => ['ort' => $d['ort'] ?? null],
            'eintritt' => ['ab' => $d['eintritt_ab'] ?? null, 'bis' => $d['eintritt_bis'] ?? null],
            'austritt' => ['ab' => $d['austritt_ab'] ?? null, 'bis' => $d['austritt_bis'] ?? null],
            'ende' => ['von' => $d['ende_von'] ?? null, 'bis' => $d['ende_bis'] ?? null, 'grund' => $d['grund'] ?? []],
            'alter' => ['von' => $d['alter_von'] ?? null, 'bis' => $d['alter_bis'] ?? null],
            'beitrag' => ['von' => $d['beitrag_von'] ?? null, 'bis' => $d['beitrag_bis'] ?? null],
            'wohnort' => ['text' => $d['wohnort'] ?? null],
            'zahlweise' => ['values' => $d['zahlweise'] ?? []],
            'gruppe' => ['value' => isset($d['gruppe']) ? (string) $d['gruppe'] : null],
            'portal' => ['values' => $d['portal'] ?? []],
            'merkmal' => ['merkmal' => isset($d['merkmal']) ? (string) $d['merkmal']['id'] : null, 'wert' => $d['merkmal']['wert'] ?? null],
        ];
    }

    /**
     * ID des freien Merkmals, das die Definition nutzt (null = keins).
     *
     * @param  array<string, mixed>  $definition
     */
    public static function merkmalId(array $definition): ?int
    {
        $d = self::pruefen($definition);

        return isset($d['merkmal']) ? (int) $d['merkmal']['id'] : null;
    }

    /**
     * „laufend“ bleibt das Kürzel; eine Liste, die genau die laufenden enthält, wird wieder zu „laufend“,
     * damit Klartext und gespeicherte Filter gleich lesbar bleiben. Ebenso werden „aktiv_ungekuendigt“ und
     * „aktiv_gekuendigt“ zusammen wieder „aktiv“ (Statusanzeige): So bedeuten ältere gespeicherte Filter
     * mit „aktiv“ weiter dasselbe, und nur eine echte Auswahl nach Kündigung steht ausführlich drin.
     *
     * @return 'laufend'|list<string>
     */
    private static function status(mixed $wert): string|array
    {
        if ($wert === 'laufend') {
            return 'laufend';
        }
        $liste = self::anzeigewerte(array_map(fn (mixed $w): string => (string) $w, (array) $wert));
        foreach (Statusanzeige::paare() as $status => [$ohne, $mit]) {
            if (in_array($ohne->value, $liste, true) && in_array($mit->value, $liste, true)) {
                $liste = [...array_diff($liste, [$ohne->value, $mit->value]), $status];
            }
        }
        $liste = array_values(array_unique($liste));
        sort($liste);

        return $liste === self::LAUFEND ? 'laufend' : $liste;
    }

    /**
     * Status-Kriterium → Werte von Statusanzeige (Spalte statusanzeige, Häkchen im Spaltenfilter).
     *
     * @param  'laufend'|string|array<string>  $wert
     * @return list<string>
     */
    private static function anzeigewerte(string|array $wert): array
    {
        $werte = [];
        foreach ($wert === 'laufend' ? self::LAUFEND : (array) $wert as $w) {
            if (isset(Statusanzeige::paare()[$w])) {
                $werte[] = Statusanzeige::paare()[$w][0]->value;
                $werte[] = Statusanzeige::paare()[$w][1]->value;
            } else {
                $werte[] = (Statusanzeige::tryFrom($w) ?? throw self::ungueltig('status'))->value;
            }
        }

        return array_values(array_unique($werte));
    }

    /** @param  array<string>  $liste  geprüfte Status-Werte (Status oder Statusanzeige) */
    public static function statusKlartext(array $liste): string
    {
        return implode(' oder ', array_map(fn (string $w): string => Status::tryFrom($w)?->bezeichnung()
            ?? Statusanzeige::from($w)->klartext(), $liste));
    }

    /**
     * @param  Builder<Mitgliedschaft>  $query
     * @param  literal-string  $spalte
     * @return Builder<Mitgliedschaft>
     */
    private static function textBedingung(Builder $query, string $spalte, string $text): Builder
    {
        $muster = Suchmuster::aus($text);

        return $muster === null ? $query : $query->whereRaw(...$muster->sql($spalte, aehnliche: false));
    }

    /** „Eintritt ab 2022“, „Eintritt 2020–2023“ (Klartext und Chips der Mitgliederliste) */
    public static function jahre(string $was, ?int $ab, ?int $bis): string
    {
        return match (true) {
            $bis === null => $was.' ab '.$ab,
            $ab === null => $was.' bis '.$bis,
            $ab === $bis => $was.' '.$ab,
            default => $was.' '.$ab.'–'.$bis,
        };
    }

    /**
     * Spaltenfilter auf Felder des Feldkatalogs: nur bekannte, speicherbare Felder und gültige Zustände.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function felder(mixed $wert): array
    {
        if (! is_array($wert)) {
            throw self::ungueltig('felder');
        }
        $katalog = app(Stammdatenfelder::class)->alle(now()->toDateString());
        $sauber = [];
        foreach ($wert as $schluessel => $zustand) {
            $feld = $katalog[(string) $schluessel] ?? null;
            if ($feld === null || ! $feld->speicherbar || ! is_array($zustand)) {
                throw self::ungueltig('felder');
            }
            $bereinigt = Stammdatenfelder::zustandBereinigen($zustand);
            if ($bereinigt !== null) {
                $sauber[(string) $schluessel] = $bereinigt;
            }
        }
        ksort($sauber);

        return $sauber;
    }

    /** @return array{id: int, wert?: string} */
    private static function merkmal(mixed $wert): array
    {
        if (! is_array($wert) || ! is_numeric($wert['id'] ?? null)) {
            throw self::ungueltig('merkmal');
        }
        $text = mb_substr(trim((string) ($wert['wert'] ?? '')), 0, 500);

        return $text === '' ? ['id' => (int) $wert['id']] : ['id' => (int) $wert['id'], 'wert' => $text];
    }

    /**
     * Gesuchten Wert so schreiben, wie er gespeichert ist („1,5“ → „1.5“, „01.02.2020“ → „2020-02-01“,
     * „Ja“ → „ja“). Passt er nicht zum Datentyp, wird roh verglichen und findet eben nichts.
     */
    private static function merkmalswert(int $definitionId, string $wert): string
    {
        $typ = app(Merkmale::class)->datentyp($definitionId);
        if ($typ === Datentyp::Text || $typ === Datentyp::Auswahl) {
            return $wert;
        }
        try {
            return $typ->normalisieren($wert);
        } catch (\DomainException) {
            return $wert;
        }
    }

    /** @return list<int> */
    private static function ganzzahlen(mixed $wert, string $kriterium): array
    {
        $liste = array_map(fn (mixed $w): int => is_numeric($w) ? (int) $w : throw self::ungueltig($kriterium), (array) $wert);
        sort($liste);

        return array_values(array_unique($liste));
    }

    /**
     * @param  list<string>  $erlaubt
     * @return list<string>
     */
    private static function auswahl(mixed $wert, array $erlaubt, string $kriterium): array
    {
        $liste = array_map('strval', (array) $wert);
        if (array_diff($liste, $erlaubt) !== []) {
            throw self::ungueltig($kriterium);
        }

        return array_values(array_intersect($erlaubt, $liste));
    }

    /**
     * Ende im Zeitraum, wahlweise mit Grund: dieselbe beendete Statuszeile liegt im Zeitraum und trägt den Grund.
     *
     * @param  Builder<Mitgliedschaft>  $query
     * @param  array<string, mixed>  $d  geprüfte Definition
     * @return Builder<Mitgliedschaft>
     */
    private static function ende(Builder $query, array $d): Builder
    {
        return $query->whereRaw("exists (select 1 from mitgliedschaft_status k where k.mitgliedschaft_id = mitgliedschaft.id
            and k.status = 'beendet' and (?::text[] is null or k.beendigungsgrund = any(?::text[]))
            and lower(k.gueltig) between coalesce(?::date, '-infinity'::date) and coalesce(?::date, 'infinity'::date))",
            [...array_fill(0, 2, isset($d['grund']) ? '{'.implode(',', $d['grund']).'}' : null), $d['ende_von'] ?? null, $d['ende_bis'] ?? null]);
    }

    /** „Alter 18–29“, „Jahresbeitrag ab 50,01 €“ */
    private static function spanne(string $was, ?string $von, ?string $bis): string
    {
        return match (true) {
            $bis === null => $was.' ab '.$von,
            $von === null => $was.' bis '.$bis,
            $von === $bis => $was.' '.$von,
            default => $was.' '.$von.'–'.$bis,
        };
    }

    private static function datum(mixed $wert, string $kriterium): string
    {
        $text = (string) $wert;

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1 && checkdate((int) substr($text, 5, 2), (int) substr($text, 8, 2), (int) substr($text, 0, 4))
            ? $text : throw self::ungueltig($kriterium);
    }

    /** Euro als Dezimaltext mit Punkt („50.01“); „50,01“ geht auch */
    private static function betrag(mixed $wert, string $kriterium): string
    {
        $text = str_replace(',', '.', trim((string) $wert));

        return is_numeric($text) && (float) $text >= 0 ? number_format((float) $text, 2, '.', '') : throw self::ungueltig($kriterium);
    }

    private static function jahr(mixed $wert, string $kriterium): int
    {
        if (! is_numeric($wert) || (int) $wert < 1800 || (int) $wert > 2200) {
            throw self::ungueltig($kriterium);
        }

        return (int) $wert;
    }

    private static function ungueltig(string $kriterium): \DomainException
    {
        return new \DomainException("Ungültiger Wert für das Filterkriterium „{$kriterium}“.");
    }
}
