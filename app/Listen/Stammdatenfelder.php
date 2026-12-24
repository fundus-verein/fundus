<?php

declare(strict_types=1);

namespace App\Listen;

use App\Merkmale\Merkmale;
use App\Support\Suche\Suchmuster;
use App\Zugang\Recht;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Feldkatalog der Stammdaten (30.11.2026): Jedes fachliche Feld eines Partners oder einer Mitgliedschaft
 * steht hier einmal, mit Bezeichnung und Stichtags-Abfrage. Mitglieder- und Partnerliste machen daraus
 * ausblendbare Spalten; damit lassen sich die Felder ansehen, im Spaltenkopf filtern (Trichter), sortieren und
 * exportieren, und in der Mitgliederliste auch als gespeicherter Filter für Aussendungen nutzen.
 *
 * Vorher kamen nur einige zusammengesetzte Werte in die Listen (Name, PLZ und Ort, erste E-Mail). Felder wie die
 * Briefanrede gab es dort gar nicht, also auch nicht im Filter oder Export (Fachkonzept 6.4, 18.3).
 *
 * Damit das nicht wieder passiert, gleicht StammdatenfelderErreichbarTest das Datenbankschema gegen ABDECKUNG ab:
 * Jede Spalte einer Stammdatentabelle hat dort ihren Platz, als Feld dieses Katalogs, als Spalte einer Fachliste
 * oder als begründete Ausnahme.
 *
 * Mehrfachwerte: Anschrift, E-Mail und Telefon wie bisher von der Hauptangabe (Wohn- vor Post- vor
 * Rechnungsanschrift, sonst die zuerst angelegte), die übrigen zusammengefasst in „weitere …“.
 */
final class Stammdatenfelder
{
    /** Tabellen mit Stammdaten eines Partners oder einer Mitgliedschaft; ihre Spalten prüft der Test gegen ABDECKUNG */
    public const array TABELLEN = [
        'partner', 'personenname', 'personendaten', 'organisationsname', 'anschrift', 'anschrift_zustand',
        'email_adresse', 'email_adresse_zustand', 'telefonnummer', 'telefonnummer_zustand',
        'mitgliedschaft', 'mitgliedschaft_status', 'mitgliedschaft_mitgliedsart',
        'beitragsvereinbarung', 'beitragsvereinbarung_zustand', 'leistungsvereinbarung', 'leistungsvereinbarung_zustand',
        'bankverbindung', 'bankverbindung_zustand', 'sepa_mandat', 'sepa_mandat_zustand',
        'einwilligung', 'kommunikationsvorgabe', 'gruppe_partner', 'partner_rolle', 'merkmalswert', 'merkmalswert_zustand',
        'mahnsperre', 'partner_verarbeitungssperre', 'notiz',
    ];

    /**
     * Tabellen im Bereich „Mitglieder“, die keine Stammdaten eines Partners sind, mit Grund. Der Test verlangt, dass jede
     * Tabelle dieses Bereichs in TABELLEN oder hier steht: Eine neue Stammdatentabelle fällt so sofort auf.
     */
    public const array KEINE_STAMMDATEN = [
        'adressabgleich_lauf' => 'Prüflauf mit eigener Liste (Stammdatenpflege)',
        'adressabgleich_ergebnis' => 'Prüfergebnis mit eigener Liste (Stammdatenpflege)',
        'einwilligungszweck' => 'Katalog (Einrichtung)',
        'kommunikationszweck' => 'Katalog (Einrichtung)',
        'gruppe' => 'Katalog mit eigener Liste (Gruppen)',
        'partnerrolle' => 'Katalog mit eigener Liste (Partnerrollen)',
        'gruppe_zustand' => 'Katalog mit eigener Liste (Gruppen)',
        'merkmalsdefinition' => 'Katalog mit eigener Liste (Merkmale)',
        'merkmalsdefinition_zustand' => 'Katalog mit eigener Liste (Merkmale)',
        'mitgliedsart' => 'Katalog mit eigener Liste (Mitgliedsarten)',
        'mitgliedsart_zustand' => 'Katalog mit eigener Liste (Mitgliedsarten)',
        'kuendigungsbestaetigung_vermerk' => 'Nachweis zur Kündigung, Filter „ohne Kündigungsbestätigung“',
        'massenaenderung' => 'Vorgang mit Vorschau, im Änderungsprotokoll',
        'massenaenderung_position' => 'Vorgang mit Vorschau, im Änderungsprotokoll',
        'mitgliedschaft_ausschluss' => 'Verfahren mit eigenen Schritten (Ausschluss)',
        'partner_name_aenderung' => 'Antrag aus dem Portal mit eigener Liste (Namensanträge)',
        'wiedervorlage' => 'Aufgabe mit eigener Liste (Wiedervorlagen)',
        'gemeinsamkeit' => 'Vermerk „So lassen“ der Stammdatenpflege (gleiche E-Mail, gleiche IBAN)',
        'gemeinsamkeit_partner' => 'Partner eines Vermerks „So lassen“ der Stammdatenpflege',
    ];

    /**
     * Wo jede Spalte der TABELLEN in einer Liste steht. Schlüssel „tabelle.spalte“; Wert:
     *   'feld:<schluessel>'    Feld dieses Katalogs (Mitglieder- und Partnerliste)
     *   'liste:<Seite>[#spalte]'  Spalte einer Fachliste (Klassenname unter App\Filament\Seiten; #spalte, wenn sie dort
     *                          anders heißt)
     *   'ohne:<Begründung>'    bewusst in keiner Liste
     * Technische Spalten (id, gueltig, Fremdschlüssel) zählen nicht (Test).
     */
    public const array ABDECKUNG = [
        'partner.partnernummer' => 'liste:Mitglieder\Partnerliste',
        'partner.typ' => 'liste:Mitglieder\Partnerliste',
        'partner.angelegt_am' => 'ohne:Erfassungszeit, steht im Änderungsprotokoll',
        'personenname.anrede' => 'feld:anrede',
        'personenname.titel' => 'feld:titel',
        'personenname.vorname' => 'feld:vorname',
        'personenname.nachname' => 'feld:nachname',
        'personenname.namenszusatz' => 'feld:namenszusatz',
        'personenname.briefanrede' => 'feld:briefanrede',
        'personendaten.geburtsdatum' => 'feld:geburtsdatum',
        'personendaten.sterbedatum' => 'feld:sterbetag',
        'organisationsname.name' => 'feld:organisationsname',
        'organisationsname.namenszusatz' => 'feld:namenszusatz',
        'organisationsname.rechtsform' => 'feld:rechtsform',
        'organisationsname.registernummer' => 'feld:registernummer',
        'organisationsname.briefanrede' => 'feld:briefanrede',
        'anschrift.art' => 'feld:anschrift_art',
        'anschrift.angelegt_am' => 'ohne:Erfassungszeit, steht im Änderungsprotokoll',
        'anschrift_zustand.c_o' => 'feld:c_o',
        'anschrift_zustand.strasse' => 'feld:strassenname',
        'anschrift_zustand.hausnummer' => 'feld:hausnummer',
        'anschrift_zustand.adresszusatz' => 'feld:adresszusatz',
        'anschrift_zustand.plz' => 'feld:plz',
        'anschrift_zustand.ort' => 'feld:ortsname',
        'anschrift_zustand.land' => 'feld:land',
        'email_adresse.angelegt_am' => 'ohne:Erfassungszeit, steht im Änderungsprotokoll',
        'email_adresse_zustand.adresse' => 'liste:Mitglieder\Mitgliederliste#email',
        'email_adresse_zustand.bestaetigt_am' => 'feld:email_bestaetigt_am',
        'email_adresse_zustand.unzustellbar_seit' => 'feld:email_unzustellbar_seit',
        'telefonnummer.angelegt_am' => 'ohne:Erfassungszeit, steht im Änderungsprotokoll',
        'telefonnummer_zustand.nummer' => 'liste:Mitglieder\Mitgliederliste#telefon',
        'telefonnummer_zustand.art' => 'feld:telefon_art',
        'mitgliedschaft.mitgliedsnummer' => 'liste:Mitglieder\Mitgliederliste#Spalte::mitgliedsnummer(',
        'mitgliedschaft.angelegt_am' => 'ohne:Erfassungszeit, steht im Änderungsprotokoll',
        'mitgliedschaft_status.status' => 'liste:Mitglieder\Mitgliederliste#statusanzeige',
        'mitgliedschaft_status.beendigungsgrund' => 'feld:beendigungsgrund',
        'mitgliedschaft_status.eingang_am' => 'feld:kuendigung_eingang',
        'mitgliedschaft_status.bezug' => 'ohne:Freitext zum Statuswechsel, im Verlauf der Partneransicht',
        'mitgliedschaft_status.berufung_offen' => 'ohne:Teil des Ausschlussverfahrens, in dessen Schritten',
        'beitragsvereinbarung.angelegt_am' => 'ohne:Erfassungszeit, steht im Änderungsprotokoll',
        'beitragsvereinbarung_zustand.jahresbetrag' => 'feld:jahresbeitrag',
        'beitragsvereinbarung_zustand.rhythmus' => 'feld:rhythmus',
        'beitragsvereinbarung_zustand.zahlweise' => 'feld:zahlweise',
        'beitragsvereinbarung_zustand.befreiungsgrund' => 'feld:befreiungsgrund',
        'leistungsvereinbarung.angelegt_am' => 'ohne:Erfassungszeit, steht im Änderungsprotokoll',
        'leistungsvereinbarung_zustand.betrag' => 'liste:Rechnungen\Leistungsvereinbarungsliste',
        'leistungsvereinbarung_zustand.beschreibung' => 'liste:Rechnungen\Leistungsvereinbarungsliste',
        'leistungsvereinbarung_zustand.leitweg_id' => 'liste:Rechnungen\Leistungsvereinbarungsliste#leitweg_id',
        'bankverbindung.angelegt_am' => 'ohne:Erfassungszeit, steht im Änderungsprotokoll',
        'bankverbindung.geloescht_am' => 'ohne:Löschnachweis, steht in der Löschliste',
        'bankverbindung.loeschgrund' => 'ohne:Löschnachweis, steht in der Löschliste',
        'bankverbindung_zustand.kontoinhaber' => 'feld:kontoinhaber',
        'bankverbindung_zustand.bic' => 'feld:bic',
        'bankverbindung_zustand.iban_verschluesselt' => 'feld:iban_gekuerzt',
        'bankverbindung_zustand.iban_suchwert' => 'ohne:Prüfwert zum Suchen, kein Inhalt',
        'sepa_mandat.mandatsreferenz' => 'feld:mandatsreferenz',
        'sepa_mandat.erteilt_am' => 'feld:mandat_erteilt_am',
        'sepa_mandat.mandatsart' => 'feld:mandatsart',
        'sepa_mandat.erteilungsweg' => 'feld:mandat_erteilungsweg',
        'sepa_mandat.zweck' => 'feld:mandat_zweck',
        'sepa_mandat.mandatstext_fassung' => 'ohne:Nachweis des Wortlauts, in der Partneransicht',
        'sepa_mandat.uebernahme_genutzt' => 'ohne:Übernahme aus dem Altsystem, in der Partneransicht',
        'sepa_mandat.uebernahme_letzte_nutzung' => 'ohne:Übernahme aus dem Altsystem, in der Partneransicht',
        'sepa_mandat.bisherige_mandatsreferenz' => 'ohne:Übernahme aus dem Altsystem, in der Partneransicht',
        'sepa_mandat.angelegt_am' => 'ohne:Erfassungszeit, steht im Änderungsprotokoll',
        'sepa_mandat_zustand.status' => 'feld:mandat_stand',
        'sepa_mandat_zustand.grund' => 'ohne:Freitext zum Sperren oder Widerruf, in der Partneransicht',
        'einwilligung.erteilt' => 'feld:einwilligung',
        'einwilligung.bestaetigt_am' => 'feld:einwilligung',
        'einwilligung.weg' => 'ohne:Nachweis, mit Wortlaut im Verlauf der Partneransicht',
        'einwilligung.wortlaut' => 'ohne:Nachweis, mit Wortlaut im Verlauf der Partneransicht',
        'kommunikationsvorgabe.kanal' => 'feld:kommunikationsvorgaben',
        'gruppe_partner.rolle' => 'feld:gruppen',
        'merkmalswert.angelegt_am' => 'ohne:Erfassungszeit, steht im Änderungsprotokoll',
        'merkmalswert_zustand.wert' => 'feld:merkmal',
        'mahnsperre.grund' => 'feld:mahnsperre',
        'partner_verarbeitungssperre.umfang' => 'ohne:Gesperrte Partner erscheinen in keiner Liste (Art. 18 DSGVO); Betroffenenanfragen',
        'partner_verarbeitungssperre.grund' => 'ohne:Gesperrte Partner erscheinen in keiner Liste (Art. 18 DSGVO); Betroffenenanfragen',
        'notiz.datum' => 'ohne:Notizen sind Freitext zur Person, in der Partneransicht',
        'notiz.text' => 'ohne:Notizen sind Freitext zur Person, in der Partneransicht',
        'notiz.sichtbarkeit' => 'ohne:Notizen sind Freitext zur Person, in der Partneransicht',
    ];

    /** @var array<string, array<string, Stammdatenfeld>> je Stichtag, damit Zwecke und Merkmale nur einmal gelesen werden */
    private array $zwischenspeicher = [];

    /**
     * Alle Felder zum Stichtag, auch die mit eigenem Recht (zum Prüfen gespeicherter Filter und für den Test).
     *
     * @return array<string, Stammdatenfeld>
     */
    public function alle(string $stichtag): array
    {
        return $this->zwischenspeicher[$stichtag] ??= $this->aufbauen($stichtag);
    }

    /**
     * Felder, die die angemeldete Person sieht; ohne Mitgliedschaft nur die des Partners (Partnerliste).
     *
     * @return array<string, Stammdatenfeld>
     */
    public function sichtbar(string $stichtag, bool $mitMitgliedschaft): array
    {
        return array_filter($this->alle($stichtag), fn (Stammdatenfeld $f): bool => ($mitMitgliedschaft || ! $f->nurMitgliedschaft)
            && ($f->recht === null || Gate::allows($f->recht instanceof Recht ? $f->recht->value : $f->recht)));
    }

    /**
     * SQL-Ausdruck eines Felds mit seinen Parametern. $mitgliedschaft null: Felder der Mitgliedschaft sind leer.
     * Die Spalten kommen aus dem Code, Stichtag und Wert gehen als Parameter. Weil der Ausdruck zusammengesetzt ist, geht er
     * nur über selectSub in eine Abfrage (dort als Unterabfrage gekapselt), nie über *Raw.
     *
     * @param  string  $partner  Spalte mit der Partner-ID, etwa `partner.id`
     * @param  string|null  $mitgliedschaft  Spalte mit der Mitgliedschafts-ID, etwa `mitgliedschaft.id`
     * @return array{0: string, 1: list<mixed>}
     */
    public static function ausdruck(Stammdatenfeld $feld, string $partner, ?string $mitgliedschaft, string $stichtag): array
    {
        $sql = ($feld->sql)($partner, $mitgliedschaft ?? 'null::bigint');
        // Alle Platzhalter sind der Stichtag, nur der erste ist der Wert des Felds, wenn es einen hat (Zweck, Merkmal)
        $werte = array_fill(0, substr_count($sql, '?'), $stichtag);
        if ($feld->wert !== null && $werte !== []) {
            $werte[0] = $feld->wert;
        }

        return [$sql, $werte];
    }

    /**
     * Felder als Spalten an die Abfrage einer Liste hängen (Alias = Schlüssel). Die Spaltenfilter und der Export lesen sie
     * dann wie jede andere Spalte des Ergebnisses.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $abfrage
     * @param  array<string, Stammdatenfeld>  $felder
     * @return Builder<T>
     */
    public static function anhaengen(Builder $abfrage, array $felder, string $partner, ?string $mitgliedschaft, string $stichtag): Builder
    {
        if ($abfrage->getQuery()->columns === null) {
            $abfrage->select($abfrage->getModel()->getTable().'.*');
        }
        foreach ($felder as $schluessel => $feld) {
            [$sql, $werte] = self::ausdruck($feld, $partner, $mitgliedschaft, $stichtag);
            // selectSub setzt Klammern und den Alias in Anführungszeichen; die Parameter kommen in derselben Reihenfolge dazu
            $abfrage->selectSub($sql, $schluessel)->addBinding($werte, 'select');
        }

        return $abfrage;
    }

    /**
     * Bedingung eines Spaltenfilters (Zustand wie Spaltenauswahl: werte, text, jahre) auf ein Feld der Mitgliederliste.
     * Für gespeicherte Filter (Mitgliederfilter, Kriterium „felder“); die Liste selbst filtert über das Ergebnis.
     * Gerechnet wird wie in Spaltenauswahl über eine Unterabfrage „u“ mit dem Wert je Mitgliedschaft.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $abfrage  Zeilen mit `mitgliedschaft.id` (Mitgliedschaft::zumStichtag)
     * @param  array<string, mixed>  $zustand
     */
    public static function bedingung(Builder $abfrage, Stammdatenfeld $feld, string $stichtag, array $zustand): void
    {
        [$sql, $werte] = self::ausdruck($feld, 'mm.partner_id', 'mm.id', $stichtag);
        $u = DB::query()->fromSub(
            DB::query()->from('mitgliedschaft as mm')->select('mm.id as schluessel')->selectSub($sql, 'wert')->addBinding($werte, 'select'), 'u')
            ->select('u.schluessel');
        $leer = fn (QueryBuilder $l) => $l->whereNull('u.wert')->orWhereRaw("u.wert::text = ''");
        switch ($zustand['art'] ?? null) {
            case 'werte':
                $liste = array_map('strval', (array) ($zustand['werte'] ?? []));
                $gefuellt = array_values(array_filter($liste, fn (string $w): bool => $w !== ''));
                $u->where(function (QueryBuilder $w) use ($gefuellt, $liste, $leer): void {
                    if ($gefuellt !== []) {
                        $w->orWhereRaw('u.wert::text = any(?::text[])', ['{'.implode(',', array_map(fn (string $x): string => '"'.addcslashes($x, '"\\').'"', $gefuellt)).'}']);
                    }
                    if (in_array('', $liste, true)) {
                        $w->orWhere($leer);
                    }
                });
                break;
            case 'text':
                $u->where(function (QueryBuilder $w) use ($zustand, $leer): void {
                    if (($zustand['text'] ?? '') !== '') {
                        // Suchsprache (V14) wie im Trichter jeder Liste
                        $w->orWhereRaw(...(new Suchmuster((string) $zustand['text']))->sql('u.wert', aehnliche: false));
                    }
                    if (($zustand['leer'] ?? false) === true) {
                        $w->orWhere($leer);
                    }
                });
                break;
            case 'jahre':
                $u->when(($zustand['ab'] ?? null) !== null, fn (QueryBuilder $w) => $w->whereRaw('extract(year from u.wert) >= ?', [(int) $zustand['ab']]))
                    ->when(($zustand['bis'] ?? null) !== null, fn (QueryBuilder $w) => $w->whereRaw('extract(year from u.wert) <= ?', [(int) $zustand['bis']]));
                break;
        }
        $abfrage->whereIn('mitgliedschaft.id', $u);
    }

    /**
     * Zustand eines Spaltenfilters prüfen (wie Spaltenauswahl::bereinigen), null = keine Einschränkung.
     *
     * @param  array<mixed>  $roh
     * @return array<string, mixed>|null
     */
    public static function zustandBereinigen(array $roh): ?array
    {
        $jahr = fn (mixed $w): ?int => is_numeric($w) && (int) $w >= 1800 && (int) $w <= 2200 ? (int) $w : null;

        switch ($roh['art'] ?? null) {
            case 'werte':
                $werte = array_values(array_unique(array_map(fn (mixed $w): string => mb_substr(is_scalar($w) ? (string) $w : '', 0, 200),
                    array_slice((array) ($roh['werte'] ?? []), 0, 500))));
                sort($werte);

                return $werte === [] ? null : ['art' => 'werte', 'werte' => $werte];
            case 'text':
                $text = mb_substr(trim(is_scalar($roh['text'] ?? null) ? (string) $roh['text'] : ''), 0, 100);
                $leer = ($roh['leer'] ?? false) === true;

                return $text === '' && ! $leer ? null : ['art' => 'text', 'text' => $text, 'leer' => $leer];
            case 'jahre':
                $ab = $jahr($roh['ab'] ?? null);
                $bis = $jahr($roh['bis'] ?? null);
                if ($ab !== null && $bis !== null && $ab > $bis) {
                    [$ab, $bis] = [$bis, $ab];
                }

                return $ab === null && $bis === null ? null : ['art' => 'jahre', 'ab' => $ab, 'bis' => $bis];
            default:
                throw new \DomainException('Ungültiger Wert für das Filterkriterium „felder“.');
        }
    }

    /**
     * Zustand eines Spaltenfilters in Klartext („Briefanrede enthält „Liebe““), für gespeicherte Filter (6.4, I69).
     *
     * @param  array<string, mixed>  $zustand
     */
    public static function klartext(Stammdatenfeld $feld, array $zustand): string
    {
        return match ($zustand['art'] ?? null) {
            'werte' => $feld->bezeichnung.' = '.implode(' oder ', array_map(fn (mixed $w): string => (string) $w === '' ? '(leer)' : (string) $w, (array) $zustand['werte'])),
            'text' => $feld->bezeichnung.' '.implode(' oder ', array_filter([
                ($zustand['text'] ?? '') !== '' ? 'enthält „'.$zustand['text'].'“' : null,
                ($zustand['leer'] ?? false) === true ? 'leer' : null,
            ])),
            'jahre' => $feld->bezeichnung.' '.match (true) {
                ($zustand['bis'] ?? null) === null => 'ab '.$zustand['ab'],
                ($zustand['ab'] ?? null) === null => 'bis '.$zustand['bis'],
                default => $zustand['ab'].'–'.$zustand['bis'],
            },
            default => $feld->bezeichnung,
        };
    }

    /** @return array<string, Stammdatenfeld> */
    private function aufbauen(string $stichtag): array
    {
        // Bausteine: jede Funktion bekommt die Spalten der Liste ($p Partner, $m Mitgliedschaft) und gibt festes SQL zurück
        $person = fn (string $spalte): \Closure => fn (string $p, string $m): string => match ($spalte) {
            'anrede' => "select n.anrede from personenname n where n.partner_id = {$p} and n.gueltig @> ?::date",
            'titel' => "select n.titel from personenname n where n.partner_id = {$p} and n.gueltig @> ?::date",
            'vorname' => "select n.vorname from personenname n where n.partner_id = {$p} and n.gueltig @> ?::date",
            default => "select n.nachname from personenname n where n.partner_id = {$p} and n.gueltig @> ?::date",
        };
        $organisation = fn (string $spalte): \Closure => fn (string $p, string $m): string => match ($spalte) {
            'name' => "select o.name from organisationsname o where o.partner_id = {$p} and o.gueltig @> ?::date",
            'rechtsform' => "select o.rechtsform from organisationsname o where o.partner_id = {$p} and o.gueltig @> ?::date",
            default => "select o.registernummer from organisationsname o where o.partner_id = {$p} and o.gueltig @> ?::date",
        };
        // Geltende Anschrift zuerst (partner_anschrift: Post- vor Wohn- vor Rechnungsanschrift, wie Partner::zumStichtag und Brief)
        $anschrift = fn (string $p): string => "from partner_anschrift({$p}, ?::date) z order by z.rang";
        $email = fn (string $p): string => "from partner_email({$p}, ?::date) z order by z.rang";
        $telefon = fn (string $p): string => "from telefonnummer t join telefonnummer_zustand z on z.telefonnummer_id = t.id
            where t.partner_id = {$p} and z.gueltig @> ?::date order by t.id";
        // Bankverbindung, die am Stichtag gilt und nicht gelöscht ist; bei mehreren die zuletzt angelegte
        $bankverbindung = fn (string $p): string => "from bankverbindung b join bankverbindung_zustand z on z.bankverbindung_id = b.id
            where b.partner_id = {$p} and b.geloescht_am is null and z.gueltig @> ?::date order by b.id desc limit 1";
        // SEPA-Mandat mit Stand am Stichtag; bei mehreren das zuletzt erteilte
        $mandat = fn (string $p): string => "from sepa_mandat s join sepa_mandat_zustand z on z.sepa_mandat_id = s.id
            where s.partner_id = {$p} and z.gueltig @> ?::date order by s.erteilt_am desc, s.id desc limit 1";
        $beitrag = fn (string $m): string => "from beitragsvereinbarung bv join beitragsvereinbarung_zustand bz on bz.beitragsvereinbarung_id = bv.id
            where bv.mitgliedschaft_id = {$m} and bz.gueltig @> ?::date";
        $beendet = fn (string $m): string => "from mitgliedschaft_status k where k.mitgliedschaft_id = {$m} and k.status = 'beendet' order by lower(k.gueltig) desc limit 1";
        $bank = Recht::BankdatenSehen;

        $felder = [
            // Name (5.4.1): einzeln, damit sich nach jedem Teil filtern und sortieren lässt
            new Stammdatenfeld('anrede', 'Anrede', 'Name', $person('anrede')),
            new Stammdatenfeld('titel', 'Titel', 'Name', $person('titel')),
            new Stammdatenfeld('vorname', 'Vorname', 'Name', $person('vorname')),
            new Stammdatenfeld('nachname', 'Nachname', 'Name', $person('nachname')),
            new Stammdatenfeld('organisationsname', 'Name der Organisation', 'Name', $organisation('name')),
            new Stammdatenfeld('namenszusatz', 'Namenszusatz', 'Name', fn (string $p, string $m): string => "coalesce(
                (select n.namenszusatz from personenname n where n.partner_id = {$p} and n.gueltig @> ?::date),
                (select o.namenszusatz from organisationsname o where o.partner_id = {$p} and o.gueltig @> ?::date))"),
            // „Abweichende Anrede“ in der Maske; leer heißt: Fundus bildet sie aus Anrede und Name (Platzhalter::briefanrede)
            new Stammdatenfeld('briefanrede', 'Briefanrede (abweichend)', 'Name', fn (string $p, string $m): string => "coalesce(
                (select n.briefanrede from personenname n where n.partner_id = {$p} and n.gueltig @> ?::date),
                (select o.briefanrede from organisationsname o where o.partner_id = {$p} and o.gueltig @> ?::date))"),
            new Stammdatenfeld('rechtsform', 'Rechtsform', 'Name', $organisation('rechtsform')),
            new Stammdatenfeld('registernummer', 'Registernummer', 'Name', $organisation('registernummer')),
            new Stammdatenfeld('geburtsdatum', 'Geburtsdatum', 'Person',
                fn (string $p, string $m): string => "select d.geburtsdatum from personendaten d where d.partner_id = {$p} and d.gueltig @> ?::date", Stammdatenfeld::DATUM, recht: Recht::GeburtsdatumSehen),
            new Stammdatenfeld('sterbetag', 'Sterbedatum', 'Person',
                fn (string $p, string $m): string => "select d.sterbedatum from personendaten d where d.partner_id = {$p} and d.gueltig @> ?::date", Stammdatenfeld::DATUM),

            // Hauptanschrift in Einzelfeldern (Straße und Ort zusammen zeigt die Liste schon)
            new Stammdatenfeld('anschrift_art', 'Art der Anschrift', 'Anschrift', fn (string $p, string $m): string => "select
                case z.art when 'wohnanschrift' then 'Wohnanschrift' when 'postanschrift' then 'Postanschrift' else 'Rechnungsanschrift' end {$anschrift($p)} limit 1"),
            new Stammdatenfeld('c_o', 'c/o', 'Anschrift', fn (string $p, string $m): string => "select z.c_o {$anschrift($p)} limit 1"),
            new Stammdatenfeld('strassenname', 'Straße (ohne Nr.)', 'Anschrift', fn (string $p, string $m): string => "select z.strasse {$anschrift($p)} limit 1"),
            new Stammdatenfeld('hausnummer', 'Hausnummer', 'Anschrift', fn (string $p, string $m): string => "select z.hausnummer {$anschrift($p)} limit 1"),
            new Stammdatenfeld('adresszusatz', 'Adresszusatz', 'Anschrift', fn (string $p, string $m): string => "select z.adresszusatz {$anschrift($p)} limit 1"),
            new Stammdatenfeld('plz', 'PLZ', 'Anschrift', fn (string $p, string $m): string => "select z.plz {$anschrift($p)} limit 1"),
            new Stammdatenfeld('ortsname', 'Ort (ohne PLZ)', 'Anschrift', fn (string $p, string $m): string => "select z.ort {$anschrift($p)} limit 1"),
            new Stammdatenfeld('land', 'Land', 'Anschrift', fn (string $p, string $m): string => "select z.land {$anschrift($p)} limit 1"),
            new Stammdatenfeld('weitere_anschriften', 'Weitere Anschriften', 'Anschrift', fn (string $p, string $m): string => "select string_agg(x.text, '; ')
                from (select concat_ws(', ', nullif(concat_ws(' ', z.strasse, z.hausnummer), ''), concat_ws(' ', z.plz, z.ort)) as text {$anschrift($p)} offset 1) x"),

            new Stammdatenfeld('email_bestaetigt_am', 'E-Mail bestätigt am', 'Kontakt',
                fn (string $p, string $m): string => "select z.bestaetigt_am {$email($p)} limit 1", Stammdatenfeld::DATUM),
            new Stammdatenfeld('email_unzustellbar_seit', 'E-Mail unzustellbar seit', 'Kontakt',
                fn (string $p, string $m): string => "select z.unzustellbar_seit {$email($p)} limit 1", Stammdatenfeld::DATUM),
            new Stammdatenfeld('weitere_emails', 'Weitere E-Mails', 'Kontakt',
                fn (string $p, string $m): string => "select string_agg(x.adresse, '; ') from (select z.adresse {$email($p)} offset 1) x"),
            new Stammdatenfeld('telefon_art', 'Art des Telefons', 'Kontakt',
                fn (string $p, string $m): string => "select case z.art when 'mobil' then 'mobil' else 'Festnetz' end {$telefon($p)} limit 1"),
            new Stammdatenfeld('weitere_telefone', 'Weitere Telefonnummern', 'Kontakt',
                fn (string $p, string $m): string => "select string_agg(x.nummer, '; ') from (select z.nummer {$telefon($p)} offset 1) x"),
            new Stammdatenfeld('kommunikationsvorgaben', 'Kommunikationsvorgaben', 'Kontakt', fn (string $p, string $m): string => "select
                string_agg(kz.bezeichnung || ': ' || case v.kanal when 'email' then 'E-Mail' when 'brief' then 'Brief' else 'Portal' end, '; ' order by kz.reihenfolge, kz.bezeichnung)
                from kommunikationsvorgabe v join kommunikationszweck kz on kz.schluessel = v.kommunikationszweck
                where v.partner_id = {$p} and v.gueltig @> ?::date"),

            // Mitgliedschaft: Grund und Eingang der Beendigung, auch wenn sie erst nach dem Stichtag wirkt (wie „Austritt“)
            new Stammdatenfeld('beendigungsgrund', 'Beendigungsgrund', 'Mitgliedschaft', fn (string $p, string $m): string => "select
                case k.beendigungsgrund when 'kuendigung' then 'Kündigung' when 'ausschluss' then 'Ausschluss' when 'tod' then 'Tod'
                    when 'streichung' then 'Streichung' when 'zusammenfuehrung' then 'Zusammenführung' else 'unbekannt (Übernahme)' end {$beendet($m)}",
                nurMitgliedschaft: true),
            new Stammdatenfeld('kuendigung_eingang', 'Kündigung eingegangen am', 'Mitgliedschaft',
                fn (string $p, string $m): string => "select k.eingang_am {$beendet($m)}", Stammdatenfeld::DATUM, nurMitgliedschaft: true),

            // Beitrag: Summe und Arten über alle Beitragsvereinbarungen am Stichtag
            new Stammdatenfeld('jahresbeitrag', 'Beitrag je Jahr', 'Beitrag',
                fn (string $p, string $m): string => "select sum(bz.jahresbetrag) {$beitrag($m)}", Stammdatenfeld::GELD, nurMitgliedschaft: true),
            new Stammdatenfeld('rhythmus', 'Zahlungsrhythmus', 'Beitrag', fn (string $p, string $m): string => "select
                string_agg(distinct case bz.rhythmus when 'jaehrlich' then 'jährlich' when 'halbjaehrlich' then 'halbjährlich'
                    when 'vierteljaehrlich' then 'vierteljährlich' else 'monatlich' end, ', ') {$beitrag($m)}", nurMitgliedschaft: true),
            new Stammdatenfeld('zahlweise', 'Zahlweise', 'Beitrag', fn (string $p, string $m): string => "select
                string_agg(distinct case when bz.befreiungsgrund is not null then 'beitragsfrei' when bz.zahlweise = 'lastschrift' then 'Lastschrift'
                    when bz.zahlweise = 'ueberweisung' then 'Überweisung' else 'bar' end, ', ') {$beitrag($m)}", nurMitgliedschaft: true),
            new Stammdatenfeld('befreiungsgrund', 'Grund der Beitragsbefreiung', 'Beitrag',
                fn (string $p, string $m): string => "select string_agg(distinct bz.befreiungsgrund, '; ') {$beitrag($m)}", nurMitgliedschaft: true),
            new Stammdatenfeld('mahnsperre', 'Mahnsperre', 'Beitrag', fn (string $p, string $m): string => "select coalesce(nullif(btrim(ms.grund), ''), 'ja')
                from mahnsperre ms where ms.partner_id = {$p} and ms.gueltig @> ?::date limit 1"),

            // Bank und Mandat nur mit „Bankdaten sehen“ (30.11.2026); die IBAN nur gekürzt und nie im Export (18.3)
            new Stammdatenfeld('kontoinhaber', 'Kontoinhaber', 'Bank',
                fn (string $p, string $m): string => "select z.kontoinhaber {$bankverbindung($p)}", recht: $bank, speicherbar: false),
            new Stammdatenfeld('bic', 'BIC', 'Bank', fn (string $p, string $m): string => "select z.bic {$bankverbindung($p)}", recht: $bank, speicherbar: false),
            new Stammdatenfeld('mandatsreferenz', 'Mandatsreferenz', 'Bank',
                fn (string $p, string $m): string => "select s.mandatsreferenz {$mandat($p)}", recht: $bank, speicherbar: false),
            new Stammdatenfeld('mandat_erteilt_am', 'Mandat erteilt am', 'Bank',
                fn (string $p, string $m): string => "select s.erteilt_am {$mandat($p)}", Stammdatenfeld::DATUM, recht: $bank, speicherbar: false),
            new Stammdatenfeld('mandat_stand', 'Stand des Mandats', 'Bank', fn (string $p, string $m): string => "select
                case z.status when 'aktiv' then 'aktiv' when 'gesperrt' then 'gesperrt' when 'widerrufen' then 'widerrufen' else 'verfallen' end {$mandat($p)}",
                recht: $bank, speicherbar: false),
            new Stammdatenfeld('mandatsart', 'Mandatsart', 'Bank',
                fn (string $p, string $m): string => "select case s.mandatsart when 'einmalig' then 'einmalig' else 'wiederkehrend' end {$mandat($p)}", recht: $bank, speicherbar: false),
            new Stammdatenfeld('mandat_erteilungsweg', 'Mandat erteilt auf', 'Bank',
                fn (string $p, string $m): string => "select case s.erteilungsweg when 'papier' then 'Papier' else 'online' end {$mandat($p)}", recht: $bank, speicherbar: false),
            new Stammdatenfeld('mandat_zweck', 'Mandat für', 'Bank', fn (string $p, string $m): string => "select
                case s.zweck when 'beitrag' then 'Beitrag' when 'dauerspende' then 'Dauerspende' else 'Sonstiges' end {$mandat($p)}", recht: $bank, speicherbar: false),

            new Stammdatenfeld('gruppen', 'Gruppen', 'Gruppen', fn (string $p, string $m): string => "select
                string_agg(gz.bezeichnung || coalesce(' (' || gp.rolle || ')', ''), '; ' order by gz.bezeichnung)
                from gruppe_partner gp join gruppe_zustand gz on gz.gruppe_id = gp.gruppe_id and gz.gueltig @> ?::date
                where gp.partner_id = {$p} and gp.gueltig @> ?::date"),
            // Rollen (18.12.2026): abgeleitete (Organisation, Mitglied, Vorstand) und gepflegte, am Stichtag
            new Stammdatenfeld('rollen', 'Rollen', 'Gruppen', fn (string $p, string $m): string => "select
                string_agg(r.bezeichnung, ', ' order by r.reihenfolge, r.bezeichnung)
                from partner_rollen_am(?::date) r where r.partner_id = {$p}"),
        ];

        // Einwilligungen je Zweck (11.2, 17): erteilt, mit Bestätigung (Double-Opt-in), oder abgelehnt; leer = nie gefragt.
        // Der Zweck ist der erste Parameter (Stammdatenfelder::ausdruck)
        foreach (DB::select('select schluessel, bezeichnung from einwilligungszweck order by bezeichnung') as $zweck) {
            $felder[] = new Stammdatenfeld('einwilligung_'.self::name((string) $zweck->schluessel), 'Einwilligung: '.$zweck->bezeichnung, 'Einwilligungen',
                fn (string $p, string $m): string => "select case when not e.erteilt then 'abgelehnt' when e.bestaetigt_am is not null then 'erteilt, bestätigt' else 'erteilt' end
                    from einwilligung e where e.einwilligungszweck = ? and e.partner_id = {$p} and e.gueltig @> ?::date limit 1",
                wert: (string) $zweck->schluessel);
        }

        // Freie Merkmale (5.4.1) je mit eigenem Recht; „für Mitgliedschaften“ nur in der Mitgliederliste. Gespeicherte Filter
        // nutzen dafür weiter das Kriterium „merkmal“, das die Rechte vereinsweiter Filter prüft (Trigger)
        foreach (array_map(Merkmale::auspacken(...), app(Merkmale::class)->gueltigAm($stichtag)) as $d) {
            $felder[] = new Stammdatenfeld('merkmal_'.(int) $d->id, 'Merkmal: '.$d->bezeichnung, 'Merkmale',
                fn (string $p, string $m): string => "select z.wert from merkmalswert w join merkmalswert_zustand z on z.merkmalswert_id = w.id
                    where w.merkmalsdefinition_id = ?::bigint and (w.partner_id = {$p} or w.mitgliedschaft_id = {$m}) and z.gueltig @> ?::date limit 1",
                nurMitgliedschaft: $d->gilt_fuer === 'mitgliedschaft', recht: (string) $d->recht_sehen, wert: (string) $d->id, speicherbar: false);
        }

        $nachSchluessel = [];
        foreach ($felder as $feld) {
            $nachSchluessel[$feld->schluessel] = $feld;
        }

        return $nachSchluessel;
    }

    /** Schlüssel eines Katalogwerts als Spaltenname (nur a–z, 0–9, _) */
    private static function name(string $schluessel): string
    {
        return (string) preg_replace('/[^a-z0-9_]/', '_', mb_strtolower($schluessel));
    }
}
