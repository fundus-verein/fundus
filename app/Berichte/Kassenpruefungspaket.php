<?php

declare(strict_types=1);

namespace App\Berichte;

use App\Dokumente\Dokumente;
use App\Freigaben\Nachkontrolle;
use App\Partner\Darstellung;
use App\Ruecklagen\Bewegungsart;
use App\Ruecklagen\Ruecklagen;
use Illuminate\Support\Facades\DB;

/**
 * Kassenprüfungspaket (Fachkonzept 10.14, 16): alles Relevante für ein Geschäftsjahr gebündelt als ZIP, damit die
 * Kassenprüfer offline prüfen können (23.11.2026, Entscheidung: nur das Paket, kein Prüfablauf im System).
 *
 * Inhalt:
 *   jahresbericht-finanzen-<jahr>.pdf   Einnahmen-Ausgaben-Rechnung je Sphäre mit Vorjahr, Vermögen, Grenzen, Korrekturen
 *   kassenpruefung-<jahr>.xlsx          ein Blatt je Prüfpunkt: Kassenbuch (jede Buchungszeile), Geldtransfers,
 *                                       Prüfpunkte (ohne Beleg, nicht festgeschrieben, Umsätze ohne Buchung),
 *                                       Kontoabgleiche, Lastschriftläufe, Beschlüsse, Vorgänge ohne Zweitfreigabe (I64),
 *                                       Eigenbelege (10.6: Begründung, Bestätigung, Zustand, verknüpfte Buchungen),
 *                                       Rücklagenbewegungen (10.9; der Rücklagenspiegel steht im Finanzbericht),
 *                                       Spenden und Zuwendungsbestätigungen mit Abgleich (10.14, 9.3)
 *   belege/                             die Dateien der Belege des Jahres, benannt nach Belegnummer
 *   kontoauszuege/                      die eingelesenen Kontoauszüge des Jahres
 *   inhalt.txt                          was im Paket steckt und wie es entstand
 *   pruefsummen.sha256                  SHA-256 jeder Datei (wie beim Vereins-Export, 18.4)
 *
 * Es enthält keine Mandate, Bankverbindungen oder Anschriften aus der Mitgliederverwaltung (die Kontoauszüge zeigen
 * die Gegenparteien nur so, wie die Bank sie geliefert hat): Die Prüfung braucht Beträge, Belege und
 * Abläufe, nicht die Personendaten (Datenminimierung, Art. 5 DSGVO).
 */
final class Kassenpruefungspaket
{
    public function __construct(
        private readonly Steuerauswertung $steuer,
        private readonly Berichtsausgabe $ausgabe,
        private readonly Nachkontrolle $nachkontrolle,
        private readonly Ruecklagen $ruecklagen,
    ) {}

    /**
     * Die Übersicht, die die Seite vor dem Herunterladen zeigt.
     *
     * @return list<array{0: string, 1: int, 2?: string}> Prüfpunkt, Anzahl und, wo sinnvoll, eine Summe in Euro
     *                                                    (Dezimalpunkt, z. B. „45.00“)
     */
    public function uebersicht(\stdClass $jahr): array
    {
        // Eigenbelege (10.6) zählen nur, solange sie gelten: stornierte und ersetzte stehen im Blatt mit Zustand,
        // aber nicht in Anzahl und Summe (27.11.2026, Karte „Anzahl, Summe und Liste“)
        $eigen = DB::selectOne(
            "select count(*) as anzahl, coalesce(sum(be.betrag), 0)::text as summe
               from beleg be
              where be.geschaeftsjahr_id = ? and be.belegart = 'eigenbeleg' and be.storniert_am is null and be.ersetzt_durch is null",
            [$jahr->id],
        );

        $z = DB::selectOne(
            "select count(*) as buchungen,
                    count(*) filter (where b.status <> 'festgeschrieben') as offen,
                    count(*) filter (where b.buchungsart <> 'Storno' and not exists (select from belegverknuepfung v where v.buchung_id = b.id)) as ohne_beleg
               from buchung b where b.geschaeftsjahr_id = ?",
            [$jahr->id],
        );

        return [
            ['Buchungen', (int) $z->buchungen],
            ['davon nicht festgeschrieben', (int) $z->offen],
            ['davon ohne Beleg', (int) $z->ohne_beleg],
            ['Kontoumsätze ohne Buchung', count($this->umsaetzeOhneBuchung($jahr))],
            ['Belege mit Datei', count($this->belegdateien($jahr))],
            ['Kontoauszüge', count($this->kontoauszuege($jahr))],
            ['Kontoabgleiche', (int) DB::scalar('select count(*) from kontoabgleich where stichtag between ?::date and ?::date', [$jahr->beginn, $jahr->ende])],
            ['Lastschriftläufe', (int) DB::scalar('select count(*) from lastschriftlauf where faelligkeit between ?::date and ?::date', [$jahr->beginn, $jahr->ende])],
            ['Beschlüsse', (int) DB::scalar('select count(*) from beschluss where gefasst_am between ?::date and ?::date', [$jahr->beginn, $jahr->ende])],
            ['Vorgänge ohne Zweitfreigabe', count($this->nachkontrolle->alle($jahr->beginn, $jahr->ende))],
            ['Eigenbelege', (int) $eigen->anzahl, number_format((float) $eigen->summe, 2, '.', '')],
            ['Zuwendungsbestätigungen', (int) DB::scalar('select count(*) from zuwendungsbestaetigung where ausgestellt_am between ?::date and ?::date', [$jahr->beginn, $jahr->ende])],
            ['Auffälligkeiten bei Spenden', count($this->spendenauffaelligkeiten($jahr))],
        ];
    }

    /**
     * Das Paket als ZIP erzeugen.
     *
     * @param  \stdClass|null  $vorjahr  für den Vergleich im Finanzbericht
     * @param  bool  $mitBeschluessen  nur, wer Beschlüsse sehen darf
     * @return string Pfad der ZIP-Datei (temporär; der Aufrufer löscht sie)
     */
    public function erzeugen(\stdClass $jahr, ?\stdClass $vorjahr, bool $mitBeschluessen, string $heute): string
    {
        $zip = new \ZipArchive;
        $pfad = (string) tempnam(sys_get_temp_dir(), 'kassenpruefung');
        if ($zip->open($pfad, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Das ZIP für das Kassenprüfungspaket lässt sich nicht anlegen.');
        }
        $pruefsummen = [];
        $hinzu = function (string $name, string $inhalt) use ($zip, &$pruefsummen): void {
            $zip->addFromString($name, $inhalt);
            $pruefsummen[$name] = hash('sha256', $inhalt);
        };

        $bericht = $this->steuer->bericht(array_values(array_filter([$vorjahr, $jahr])));
        $hinzu("jahresbericht-finanzen-{$jahr->bezeichnung}.pdf", $this->ausgabe->pdf($bericht, $heute));

        $blaetter = [
            $this->kassenbuch($jahr),
            $this->geldtransfers($jahr),
            $this->pruefpunkte($jahr),
            $this->kontoabgleiche($jahr),
            $this->lastschriftlaeufe($jahr),
            ...($mitBeschluessen ? [$this->beschluesse($jahr)] : []),
            $this->ohneZweitfreigabe($jahr),
            $this->eigenbelege($jahr),
            $this->spenden($jahr),
            ...($this->ruecklagen->eingeschaltet($jahr->ende) ? [$this->ruecklagenbewegungen($jahr, $mitBeschluessen)] : []),
        ];
        $hinzu("kassenpruefung-{$jahr->bezeichnung}.xlsx", $this->ausgabe->mappe($blaetter, 'xlsx', $heute));

        $ablage = Dokumente::ablage();
        $belege = 0;
        foreach ($this->belegdateien($jahr) as $d) {
            if ($ablage->exists(Dokumente::ablagepfad($d->sha256))) {
                $hinzu('belege/'.self::dateiname($d->belegnummer.' '.$d->dateiname), (string) $ablage->get(Dokumente::ablagepfad($d->sha256)));
                $belege++;
            }
        }
        $auszuege = 0;
        foreach ($this->kontoauszuege($jahr) as $d) {
            if ($ablage->exists(Dokumente::ablagepfad($d->sha256))) {
                $hinzu('kontoauszuege/'.self::dateiname($d->konto.' '.$d->von.' '.$d->dateiname), (string) $ablage->get(Dokumente::ablagepfad($d->sha256)));
                $auszuege++;
            }
        }

        $hinzu('inhalt.txt', implode("\r\n", [
            "Kassenprüfungspaket Geschäftsjahr {$jahr->bezeichnung} (".Darstellung::datum($jahr->beginn).' bis '.Darstellung::datum($jahr->ende).')',
            'Erstellt mit Fundus am '.Darstellung::datum($heute),
            '',
            "jahresbericht-finanzen-{$jahr->bezeichnung}.pdf  Einnahmen-Ausgaben-Rechnung je Sphäre, Vermögen, steuerliche Grenzen, Korrekturen",
            "kassenpruefung-{$jahr->bezeichnung}.xlsx         Blätter: ".implode(', ', array_map(fn (Bericht $b): string => $b->titel, $blaetter)),
            "belege/                    {$belege} Beleg-Datei(en), benannt nach Belegnummer",
            "kontoauszuege/             {$auszuege} Kontoauszug/-auszüge",
            'pruefsummen.sha256         SHA-256 jeder Datei; prüfen z. B. mit „sha256sum -c pruefsummen.sha256“',
            '',
            ...array_map(fn (array $p): string => mb_str_pad($p[0], 30).$p[1].(isset($p[2]) ? ', Summe '.number_format((float) $p[2], 2, ',', '.').' €' : ''), $this->uebersicht($jahr)),
            '',
        ]));
        $zip->addFromString('pruefsummen.sha256', implode("\n", array_map(fn (string $n, string $h): string => "{$h}  {$n}", array_keys($pruefsummen), $pruefsummen))."\n");
        $zip->close();

        return $pfad;
    }

    /** Jede Buchungszeile des Jahres mit Beleg, Kategorie, Sphäre und Projekt */
    private function kassenbuch(\stdClass $jahr): Bericht
    {
        $zeilen = DB::select(
            "select b.id, b.buchungsdatum::text as datum,
                    (select string_agg(distinct coalesce(gz.bezeichnung, '?'), ', ')
                       from buchung_kontoumsatz bk join kontoumsatz u on u.id = bk.kontoumsatz_id
                       left join geldkonto_zustand gz on gz.geldkonto_id = u.geldkonto_id and gz.gueltig @> u.buchungstag
                      where bk.buchung_id = b.id) as konto,
                    (select string_agg(be.belegnummer, ', ' order by be.belegnummer) from belegverknuepfung v join beleg be on be.id = v.beleg_id where v.buchung_id = b.id) as belege,
                    b.buchungstext, b.buchungsart, b.status, coalesce(kz.bezeichnung, '') as kategorie, s.bezeichnung as sphaere,
                    coalesce(pz.bezeichnung, '') as projekt, z.text, z.betrag::text as betrag, b.beschreibung
               from buchung b
               join buchung_zeile z on z.buchung_id = b.id
               join sphaere s on s.schluessel = z.sphaere
               left join buchungskategorie_zustand kz on kz.buchungskategorie_id = z.buchungskategorie_id and kz.gueltig @> b.buchungsdatum
               left join projekt_zustand pz on pz.projekt_id = z.projekt_id and pz.gueltig @> b.buchungsdatum
              where b.geschaeftsjahr_id = ?
              order by b.buchungsdatum, b.id, z.id",
            [$jahr->id],
        );
        $liste = array_map(fn (\stdClass $z): array => [
            (string) $z->id, Darstellung::datum($z->datum), (string) $z->konto, (string) $z->belege, (string) $z->buchungstext, (string) $z->buchungsart,
            (string) $z->status, (string) $z->kategorie, (string) $z->sphaere, (string) $z->projekt, (string) $z->text, (string) $z->betrag,
            (string) $z->beschreibung,
        ], $zeilen);
        $liste[] = ['Summe', '', '', '', '', '', '', '', '', '', '', number_format(array_sum(array_map(fn (\stdClass $z): float => (float) $z->betrag, $zeilen)), 2, '.', ''), ''];

        return new Bericht('kassenpruefung', 'Kassenbuch', $jahr->bezeichnung, [new Tabelle(
            "Kassenbuch {$jahr->bezeichnung} (je Buchungszeile)",
            // Lfd. Nr. und Konto für den Prüfpfad (10.14, 24.11.2026): von der Zeile zur Buchung in Fundus
            // (Kassenbuch › Lfd. Nr.) und zur Kontoentwicklung der Vermögensübersicht. Ein Storno trägt eigene Nr.
            [['Lfd. Nr.', Tabelle::TEXT], ['Datum', Tabelle::TEXT], ['Konto', Tabelle::TEXT], ['Beleg', Tabelle::TEXT], ['Buchungstext', Tabelle::TEXT],
                ['Art', Tabelle::TEXT], ['Status', Tabelle::TEXT],
                ['Kategorie', Tabelle::TEXT], ['Sphäre', Tabelle::TEXT], ['Projekt', Tabelle::TEXT], ['Zeilentext', Tabelle::TEXT], ['Betrag', Tabelle::EURO],
                // Erläuterung der Kasse, auch nach dem Festschreiben änderbar (10.7, 24.11.2026)
                ['Informationen zur Buchung', Tabelle::TEXT]],
            $liste, [count($liste) - 1],
            'Einnahmen positiv, Ausgaben negativ. Ein Storno steht mit umgekehrtem Vorzeichen. „Informationen zur Buchung“ sind Notizen der Kasse; '
            .'sie bleiben nach dem Festschreiben änderbar, jeder Stand steht im Änderungsprotokoll.',
        )]);
    }

    /** Umbuchungen zwischen eigenen Konten haben keine Buchungszeilen; hier mit ihren Kontoumsätzen */
    private function geldtransfers(\stdClass $jahr): Bericht
    {
        $zeilen = DB::select(
            "select b.buchungsdatum::text as datum, b.buchungstext, b.status,
                    (select string_agg(gz.bezeichnung || ' ' || to_char(u.betrag, 'FM999G999G990D00'), '; ' order by u.id)
                       from buchung_kontoumsatz bk join kontoumsatz u on u.id = bk.kontoumsatz_id
                       left join geldkonto_zustand gz on gz.geldkonto_id = u.geldkonto_id and gz.gueltig @> u.buchungstag
                      where bk.buchung_id = b.id) as umsaetze
               from buchung b where b.geschaeftsjahr_id = ? and b.buchungsart = 'Geldtransfer'
              order by b.buchungsdatum, b.id",
            [$jahr->id],
        );

        return new Bericht('kassenpruefung', 'Geldtransfers', $jahr->bezeichnung, [new Tabelle(
            'Geldtransfers zwischen eigenen Konten',
            [['Datum', Tabelle::TEXT], ['Buchungstext', Tabelle::TEXT], ['Status', Tabelle::TEXT], ['Umsätze (Konto Betrag)', Tabelle::TEXT]],
            array_map(fn (\stdClass $z): array => [Darstellung::datum($z->datum), (string) $z->buchungstext, (string) $z->status, (string) $z->umsaetze], $zeilen),
        )]);
    }

    private function pruefpunkte(\stdClass $jahr): Bericht
    {
        $ohneBeleg = DB::select(
            "select b.buchungsdatum::text as datum, b.buchungstext, b.status,
                    (select sum(z.betrag) from buchung_zeile z where z.buchung_id = b.id)::text as betrag
               from buchung b
              where b.geschaeftsjahr_id = ? and b.buchungsart <> 'Storno'
                and not exists (select from belegverknuepfung v where v.buchung_id = b.id)
              order by b.buchungsdatum, b.id",
            [$jahr->id],
        );
        $offen = DB::select(
            "select b.buchungsdatum::text as datum, b.buchungstext, b.buchungsart,
                    (select sum(z.betrag) from buchung_zeile z where z.buchung_id = b.id)::text as betrag
               from buchung b where b.geschaeftsjahr_id = ? and b.status <> 'festgeschrieben'
              order by b.buchungsdatum, b.id",
            [$jahr->id],
        );
        $zeile = fn (\stdClass $z, string $dritte): array => [Darstellung::datum($z->datum), (string) $z->buchungstext, $dritte, $z->betrag === null ? null : (string) $z->betrag];
        $spalten = fn (string $dritte): array => [['Datum', Tabelle::TEXT], ['Text', Tabelle::TEXT], [$dritte, Tabelle::TEXT], ['Betrag', Tabelle::EURO]];

        return new Bericht('kassenpruefung', 'Prüfpunkte', $jahr->bezeichnung, [
            new Tabelle('Buchungen ohne Beleg', $spalten('Status'), array_map(fn (\stdClass $z): array => $zeile($z, (string) $z->status), $ohneBeleg),
                hinweis: 'Belegpflicht: Festgeschrieben wird nur mit Beleg; hier stehen noch offene Buchungen ohne Beleg.'),
            new Tabelle('Nicht festgeschriebene Buchungen', $spalten('Art'), array_map(fn (\stdClass $z): array => $zeile($z, (string) $z->buchungsart), $offen)),
            new Tabelle('Kontoumsätze ohne Buchung', [['Datum', Tabelle::TEXT], ['Gegenpartei / Zweck', Tabelle::TEXT], ['Konto', Tabelle::TEXT], ['Betrag', Tabelle::EURO]],
                array_map(fn (\stdClass $u): array => [Darstellung::datum($u->buchungstag), (string) $u->text, (string) $u->konto, (string) $u->betrag], $this->umsaetzeOhneBuchung($jahr))),
        ]);
    }

    private function kontoabgleiche(\stdClass $jahr): Bericht
    {
        $zeilen = DB::select(
            "select a.stichtag::text as stichtag, coalesce(gz.bezeichnung, '') as konto, a.saldo_ist::text as ist, a.saldo_system::text as system,
                    a.differenz::text as differenz, coalesce(a.kommentar, '') as kommentar, u.name as von,
                    (select be.belegnummer from beleg be where be.id = a.beleg_id) as beleg
               from kontoabgleich a
               left join geldkonto_zustand gz on gz.geldkonto_id = a.geldkonto_id and gz.gueltig @> a.stichtag
               left join users u on u.id = a.durchgefuehrt_von
              where a.stichtag between ?::date and ?::date
              order by a.stichtag, gz.bezeichnung",
            [$jahr->beginn, $jahr->ende],
        );

        return new Bericht('kassenpruefung', 'Kontoabgleiche', $jahr->bezeichnung, [new Tabelle(
            'Kontoabgleiche und Kassenzählungen',
            [['Stichtag', Tabelle::TEXT], ['Konto', Tabelle::TEXT], ['laut Bank/Zählung', Tabelle::EURO], ['laut Fundus', Tabelle::EURO],
                ['Differenz', Tabelle::EURO], ['Erklärung', Tabelle::TEXT], ['Beleg', Tabelle::TEXT], ['durchgeführt von', Tabelle::TEXT]],
            array_map(fn (\stdClass $z): array => [Darstellung::datum($z->stichtag), (string) $z->konto, (string) $z->ist, (string) $z->system,
                (string) $z->differenz, (string) $z->kommentar, (string) $z->beleg, (string) $z->von], $zeilen),
        )]);
    }

    private function lastschriftlaeufe(\stdClass $jahr): Bericht
    {
        $zeilen = DB::select(
            "select l.id, l.faelligkeit::text as faelligkeit, lastschriftlauf_status(l.id) as status,
                    count(p.id) filter (where p.ausgeschlossen_am is null) as anzahl,
                    coalesce(sum(p.betrag) filter (where p.ausgeschlossen_am is null), 0)::text as summe,
                    count(r.id) as rueck, u.name as erstellt_von,
                    bool_or(e.ohne_zweitfreigabe) as ohne_zweitfreigabe
               from lastschriftlauf l
               left join lastschriftlauf_position p on p.lastschriftlauf_id = l.id
               left join ruecklastschrift r on r.lastschriftlauf_position_id = p.id
               left join users u on u.id = l.erstellt_von
               left join lastschriftlauf_ereignis e on e.lastschriftlauf_id = l.id and e.ereignis = 'freigegeben'
              where l.faelligkeit between ?::date and ?::date
              group by l.id, u.name order by l.faelligkeit, l.id",
            [$jahr->beginn, $jahr->ende],
        );

        return new Bericht('kassenpruefung', 'Lastschriftläufe', $jahr->bezeichnung, [new Tabelle(
            'Lastschriftläufe',
            [['Lauf', Tabelle::TEXT], ['Fälligkeit', Tabelle::TEXT], ['Status', Tabelle::TEXT], ['Lastschriften', Tabelle::ANZAHL],
                ['Summe', Tabelle::EURO], ['Rücklastschriften', Tabelle::ANZAHL], ['erstellt von', Tabelle::TEXT], ['Freigabe', Tabelle::TEXT]],
            array_map(fn (\stdClass $z): array => [(string) $z->id, Darstellung::datum($z->faelligkeit), (string) $z->status, (int) $z->anzahl,
                (string) $z->summe, (int) $z->rueck, (string) $z->erstellt_von, $z->ohne_zweitfreigabe ? 'ohne Zweitfreigabe' : ''], $zeilen),
        )]);
    }

    private function beschluesse(\stdClass $jahr): Bericht
    {
        $zeilen = DB::select(
            "select b.nummer, b.gefasst_am::text as datum, coalesce(gz.bezeichnung, '') as gremium, b.verfahren, b.titel, coalesce(b.ergebnis, '') as ergebnis
               from beschluss b
               left join gremium_zustand gz on gz.gremium_id = b.gremium_id and gz.gueltig @> b.gefasst_am
              where b.gefasst_am between ?::date and ?::date
              order by b.gefasst_am, b.nummer",
            [$jahr->beginn, $jahr->ende],
        );

        return new Bericht('kassenpruefung', 'Beschlüsse', $jahr->bezeichnung, [new Tabelle(
            'Beschlüsse im Geschäftsjahr',
            [['Nummer', Tabelle::TEXT], ['Datum', Tabelle::TEXT], ['Gremium', Tabelle::TEXT], ['Verfahren', Tabelle::TEXT], ['Titel', Tabelle::TEXT], ['Ergebnis', Tabelle::TEXT]],
            array_map(fn (\stdClass $z): array => [(string) $z->nummer, Darstellung::datum($z->datum), (string) $z->gremium, (string) $z->verfahren, (string) $z->titel, (string) $z->ergebnis], $zeilen),
        )]);
    }

    /**
     * Jede Rücklagenbewegung mit Stichtag im Jahr (10.9). Die Beschlussnummer nur für Personen, die Beschlüsse sehen dürfen.
     */
    private function ruecklagenbewegungen(\stdClass $jahr, bool $mitBeschluessen): Bericht
    {
        $zeilen = DB::select(
            "select r.stichtag::text as datum, r.art, r.betrag::text as betrag, coalesce(bs.nummer, '') as beschluss, coalesce(r.begruendung, '') as begruendung,
                    (select z.bezeichnung from ruecklage_zustand z where z.ruecklage_id = r.ruecklage_id order by lower(z.gueltig) desc limit 1) as ruecklage
               from ruecklage_bewegung r left join beschluss bs on bs.id = r.beschluss_id
              where r.stichtag between ?::date and ?::date
              order by r.stichtag, r.id",
            [$jahr->beginn, $jahr->ende],
        );

        return new Bericht('kassenpruefung', 'Rücklagenbewegungen', $jahr->bezeichnung, [new Tabelle(
            'Rücklagenbewegungen im Geschäftsjahr',
            [['Stichtag', Tabelle::TEXT], ['Rücklage', Tabelle::TEXT], ['Art', Tabelle::TEXT], ['Betrag', Tabelle::EURO],
                ...($mitBeschluessen ? [['Beschluss', Tabelle::TEXT]] : []), ['Bemerkung', Tabelle::TEXT]],
            array_map(fn (\stdClass $z): array => [Darstellung::datum($z->datum), (string) $z->ruecklage, Bewegungsart::from($z->art)->bezeichnung(), (string) $z->betrag,
                ...($mitBeschluessen ? [(string) $z->beschluss] : []), (string) $z->begruendung], $zeilen),
        )]);
    }

    private function ohneZweitfreigabe(\stdClass $jahr): Bericht
    {
        return new Bericht('kassenpruefung', 'Ohne Zweitfreigabe', $jahr->bezeichnung, [new Tabelle(
            'Vorgänge ohne Zweitfreigabe (Nachkontrolle)',
            [['Zeitpunkt', Tabelle::TEXT], ['Vorgang', Tabelle::TEXT], ['Eckdaten', Tabelle::TEXT], ['ausgeführt von', Tabelle::TEXT], ['gemeldet', Tabelle::TEXT]],
            array_map(fn (\stdClass $z): array => [
                Darstellung::datum($z->ausgeloest_am), Nachkontrolle::ARTEN[$z->art] ?? (string) $z->art, (string) $z->eckdaten,
                (string) ($z->ausgeloest_von_name ?? 'Mitglied im Portal'), $z->gemeldet_am === null ? 'noch nicht' : Darstellung::datum($z->gemeldet_am).' an '.$z->empfaenger,
            ], $this->nachkontrolle->alle($jahr->beginn, $jahr->ende)),
        )]);
    }

    /**
     * Jeder Eigenbeleg des Jahres (10.6) mit Begründung, Bestätigung und Zustand, dazu die Lfd. Nr. der verknüpften
     * Buchungen wie im Blatt Kassenbuch. Die Summe zählt nur gültige Belege, wie die Übersicht.
     */
    private function eigenbelege(\stdClass $jahr): Bericht
    {
        $zeilen = DB::select(
            "select be.belegnummer, be.belegdatum::text as belegdatum, be.betrag::text as betrag, coalesce(be.aussteller, '') as aussteller,
                    coalesce(be.eigenbeleg_begruendung, '') as begruendung, be.ohne_zweitfreigabe, be.bestaetigt_am::date::text as bestaetigt_am,
                    u.name as bestaetigt_von, be.storniert_am is not null as storniert,
                    (select n.belegnummer from beleg n where n.id = be.ersetzt_durch) as ersetzt_durch,
                    (select string_agg(v.buchung_id::text, ', ' order by v.buchung_id) from belegverknuepfung v where v.beleg_id = be.id) as buchungen
               from beleg be
               left join users u on u.id = be.bestaetigt_von
              where be.geschaeftsjahr_id = ? and be.belegart = 'eigenbeleg'
              order by be.belegdatum, be.belegnummer",
            [$jahr->id],
        );
        $gueltig = fn (\stdClass $z): bool => ! $z->storniert && $z->ersetzt_durch === null;
        $liste = array_map(fn (\stdClass $z): array => [
            (string) $z->belegnummer, Darstellung::datum($z->belegdatum), $z->betrag === null ? null : (string) $z->betrag, (string) $z->aussteller,
            (string) $z->begruendung,
            match (true) {
                $z->bestaetigt_von !== null || $z->bestaetigt_am !== null => 'bestätigt von '.($z->bestaetigt_von ?? '?').' am '.Darstellung::datum((string) $z->bestaetigt_am),
                (bool) $z->ohne_zweitfreigabe => 'ohne Zweitfreigabe (Nachkontrolle)',
                default => 'noch nicht bestätigt',
            },
            match (true) {
                $z->storniert => 'storniert',
                $z->ersetzt_durch !== null => 'ersetzt durch '.$z->ersetzt_durch,
                default => 'gültig',
            },
            (string) $z->buchungen,
        ], $zeilen);
        $anzahl = count(array_filter($zeilen, $gueltig));
        $liste[] = ["Summe ({$anzahl} gültige)", '', number_format(array_sum(array_map(fn (\stdClass $z): float => (float) $z->betrag, array_filter($zeilen, $gueltig))), 2, '.', ''),
            '', '', '', '', ''];

        return new Bericht('kassenpruefung', 'Eigenbelege', $jahr->bezeichnung, [new Tabelle(
            "Eigenbelege {$jahr->bezeichnung}",
            [['Belegnummer', Tabelle::TEXT], ['Belegdatum', Tabelle::TEXT], ['Betrag', Tabelle::EURO], ['Aussteller', Tabelle::TEXT],
                ['Begründung', Tabelle::TEXT], ['Bestätigung', Tabelle::TEXT], ['Zustand', Tabelle::TEXT], ['Buchungen (Lfd. Nr.)', Tabelle::TEXT]],
            $liste, [count($liste) - 1],
            'Ein Eigenbeleg ersetzt einen fehlenden Fremdbeleg und braucht eine Begründung. Ist die Zweitfreigabe '
            .'eingeschaltet, bestätigt ihn eine zweite Person; sonst steht er als „ohne Zweitfreigabe“ in der Nachkontrolle. '
            .'Ohne Betrag: Vorgang ohne Geldfluss. Die Summe zählt nur gültige Eigenbelege; stornierte und ersetzte stehen nur zur Nachvollziehbarkeit hier. '
            .'Die Lfd. Nr. führt zur Buchung im Blatt Kassenbuch.',
        )]);
    }

    /** @return list<\stdClass> */
    private function umsaetzeOhneBuchung(\stdClass $jahr): array
    {
        return array_values(DB::select(
            "select u.buchungstag::text as buchungstag, u.betrag::text as betrag,
                    concat_ws(' / ', nullif(u.gegenpartei_name, ''), nullif(u.verwendungszweck, '')) as text,
                    coalesce(gz.bezeichnung, '') as konto
               from kontoumsatz u
               left join geldkonto_zustand gz on gz.geldkonto_id = u.geldkonto_id and gz.gueltig @> u.buchungstag
              where u.buchungstag between ?::date and ?::date
                and not exists (select from buchung_kontoumsatz bk join buchung b on b.id = bk.buchung_id
                                 where bk.kontoumsatz_id = u.id and not exists (select from buchung s where s.storno_von = b.id))
              order by u.buchungstag, u.id",
            [$jahr->beginn, $jahr->ende],
        ));
    }

    /**
     * Die jeweils neueste Version der Datei je Beleg des Jahres.
     *
     * @return list<\stdClass> belegnummer, dateiname, sha256
     */
    private function belegdateien(\stdClass $jahr): array
    {
        return array_values(DB::select(
            'select be.belegnummer, v.dateiname, v.sha256
               from beleg be
               join lateral (select dateiname, sha256 from dokument_version where dokument_id = be.dokument_id order by nummer desc limit 1) v on true
              where be.geschaeftsjahr_id = ? and be.dokument_id is not null
              order by be.belegnummer',
            [$jahr->id],
        ));
    }

    /** @return list<\stdClass> konto, von, dateiname, sha256 */
    private function kontoauszuege(\stdClass $jahr): array
    {
        return array_values(DB::select(
            "select coalesce(gz.bezeichnung, 'Konto') as konto, k.von::text as von, v.dateiname, v.sha256
               from kontoauszug k
               join lateral (select dateiname, sha256 from dokument_version where dokument_id = k.dokument_id order by nummer desc limit 1) v on true
               left join geldkonto_zustand gz on gz.geldkonto_id = k.geldkonto_id and gz.gueltig @> k.von
              where k.dokument_id is not null and k.von <= ?::date and k.bis >= ?::date
              order by gz.bezeichnung, k.von",
            [$jahr->ende, $jahr->beginn],
        ));
    }

    /** Dateiname ohne Zeichen, die in ZIP-Pfaden oder unter Windows stören */
    private static function dateiname(string $name): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', $name), ' .') ?: 'datei';
    }

    /**
     * Spenden des Jahres, die ausgestellten Zuwendungsbestätigungen und der Abgleich zwischen beiden (10.14, 9.3).
     * Eine falsche Bestätigung macht den Verein haftbar (§ 10b Abs. 4 EStG); die Prüfung braucht darum jede Bestätigung
     * mit den Spenden, die sie deckt. Statt Namen steht die Partnernummer (Datenminimierung wie oben).
     */
    private function spenden(\stdClass $jahr): Bericht
    {
        $spenden = DB::select(
            "select s.id, s.datum::text as datum, coalesce(p.partnernummer::text, 'anonym') as partner, s.art, s.betrag::text as betrag,
                    coalesce(pz.bezeichnung, '') as projekt, coalesce(z.buchung_id::text, '') as buchung,
                    coalesce((select string_agg(b.nummer, ', ' order by b.nummer) from zuwendungsbestaetigung_position bp
                               join zuwendungsbestaetigung b on b.id = bp.zuwendungsbestaetigung_id
                              where bp.spende_id = s.id and b.storniert_am is null), '') as bestaetigung,
                    coalesce(s.storno_grund, '') as storno
               from spende s
               left join partner p on p.id = s.partner_id
               left join buchung_zeile z on z.id = s.buchung_zeile_id
               left join projekt_zustand pz on pz.projekt_id = s.projekt_id and pz.gueltig @> s.datum
              where s.datum between ?::date and ?::date
              order by s.datum, s.id",
            [$jahr->beginn, $jahr->ende],
        );
        $bestaetigungen = DB::select(
            "select b.nummer, b.ausgestellt_am::text as ausgestellt, p.partnernummer::text as partner, b.art, b.form,
                    lower(b.zeitraum)::text as von, (upper(b.zeitraum) - 1)::text as bis, b.betrag::text as betrag,
                    (select count(*) from zuwendungsbestaetigung_position bp where bp.zuwendungsbestaetigung_id = b.id) as positionen,
                    coalesce(b.storno_grund, '') as storno
               from zuwendungsbestaetigung b join partner p on p.id = b.partner_id
              where b.ausgestellt_am between ?::date and ?::date
              order by b.jahr, b.lfd",
            [$jahr->beginn, $jahr->ende],
        );
        $arten = ['geld' => 'Geld', 'sach' => 'Sache', 'aufwand' => 'Aufwand', 'sammel' => 'Sammelbestätigung'];
        $summe = fn (array $zeilen): string => number_format(array_sum(array_map(fn (\stdClass $z): float => $z->storno === '' ? (float) $z->betrag : 0.0, $zeilen)), 2, '.', '');

        $spendenliste = array_map(fn (\stdClass $z): array => [(string) $z->id, Darstellung::datum($z->datum), (string) $z->partner, $arten[$z->art] ?? (string) $z->art,
            (string) $z->betrag, (string) $z->projekt, (string) $z->buchung, (string) $z->bestaetigung, (string) $z->storno], $spenden);
        $spendenliste[] = ['Summe ohne Stornos', '', '', '', $summe($spenden), '', '', '', ''];
        $bestaetigungsliste = array_map(fn (\stdClass $z): array => [(string) $z->nummer, Darstellung::datum($z->ausgestellt), (string) $z->partner,
            $arten[$z->art] ?? (string) $z->art, $z->form === 'papier' ? 'Papier' : 'elektronisch', Darstellung::datum($z->von).' bis '.Darstellung::datum($z->bis),
            (string) $z->betrag, (int) $z->positionen, (string) $z->storno], $bestaetigungen);
        $bestaetigungsliste[] = ['Summe ohne Stornos', '', '', '', '', '', $summe($bestaetigungen), null, ''];

        return new Bericht('kassenpruefung', 'Spenden', $jahr->bezeichnung, [
            new Tabelle("Spenden {$jahr->bezeichnung}",
                [['Nr.', Tabelle::TEXT], ['Datum', Tabelle::TEXT], ['Partnernr.', Tabelle::TEXT], ['Art', Tabelle::TEXT], ['Betrag', Tabelle::EURO],
                    ['Projekt', Tabelle::TEXT], ['Buchung (Lfd. Nr.)', Tabelle::TEXT], ['Bestätigung', Tabelle::TEXT], ['Storno', Tabelle::TEXT]],
                $spendenliste, [count($spendenliste) - 1],
                'Geldspenden verweisen auf ihre Buchung im Kassenbuch (Lfd. Nr.) oder stammen aus einem Guthaben. Spenden bis 300 € brauchen keine Bestätigung (vereinfachter Nachweis, § 50 Abs. 4 EStDV).'),
            new Tabelle("Zuwendungsbestätigungen, ausgestellt {$jahr->bezeichnung}",
                [['Nummer', Tabelle::TEXT], ['Ausgestellt', Tabelle::TEXT], ['Partnernr.', Tabelle::TEXT], ['Art', Tabelle::TEXT], ['Form', Tabelle::TEXT],
                    ['Zeitraum', Tabelle::TEXT], ['Betrag', Tabelle::EURO], ['Positionen', Tabelle::ANZAHL], ['Storno', Tabelle::TEXT]],
                $bestaetigungsliste, [count($bestaetigungsliste) - 1],
                'Die Nummern sind je Jahr lückenlos. Eine stornierte Bestätigung bleibt mit Grund stehen; die Kopie liegt als Dokument in Fundus.'),
            new Tabelle('Abgleich Spenden und Bestätigungen',
                [['Bestätigung oder Spende', Tabelle::TEXT], ['Auffälligkeit', Tabelle::TEXT]],
                array_map(fn (array $a): array => [$a[0], $a[1]], $this->spendenauffaelligkeiten($jahr)), [],
                'Leer heißt: Jede gültige Bestätigung ist durch gültige Spenden oder Beitragszahlungen in genau ihrer Höhe gedeckt.'),
        ]);
    }

    /**
     * Auffälligkeiten zwischen Bestätigungen des Jahres und ihren Positionen: Summe weicht ab, eine bestätigte Spende ist
     * storniert, oder eine Spende steckt in mehr als einer gültigen Bestätigung.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function spendenauffaelligkeiten(\stdClass $jahr): array
    {
        $liste = [];
        foreach (DB::select(
            'select b.nummer, b.betrag::text as betrag, coalesce(sum(bp.betrag), 0)::text as positionen,
                    b.betrag <> coalesce(sum(bp.betrag), 0) as abweichung,
                    count(*) filter (where s.storniert_am is not null) as storniert
               from zuwendungsbestaetigung b
               left join zuwendungsbestaetigung_position bp on bp.zuwendungsbestaetigung_id = b.id
               left join spende s on s.id = bp.spende_id
              where b.storniert_am is null and b.ausgestellt_am between ?::date and ?::date
              group by b.id, b.nummer, b.betrag order by b.nummer',
            [$jahr->beginn, $jahr->ende],
        ) as $b) {
            if ((bool) $b->abweichung) {
                $liste[] = [(string) $b->nummer, 'Betrag '.$b->betrag.' €, Positionen zusammen '.$b->positionen.' €'];
            }
            if ((int) $b->storniert > 0) {
                $liste[] = [(string) $b->nummer, (int) $b->storniert.' bestätigte Spende(n) später storniert; die Bestätigung ist noch gültig'];
            }
        }
        foreach (DB::select(
            "select s.id, string_agg(b.nummer, ', ' order by b.nummer) as nummern
               from spende s join zuwendungsbestaetigung_position bp on bp.spende_id = s.id
               join zuwendungsbestaetigung b on b.id = bp.zuwendungsbestaetigung_id and b.storniert_am is null
              where s.datum between ?::date and ?::date
              group by s.id having count(*) > 1 order by s.id",
            [$jahr->beginn, $jahr->ende],
        ) as $s) {
            $liste[] = ['Spende '.$s->id, 'in mehreren gültigen Bestätigungen: '.$s->nummern];
        }

        return $liste;
    }
}
