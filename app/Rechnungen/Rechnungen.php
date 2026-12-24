<?php

declare(strict_types=1);

namespace App\Rechnungen;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kommunikation\Erscheinungsbild;
use App\Kommunikation\Typst;
use App\Spenden\Spenden;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Rechnungen stellen und stornieren (Fachkonzept 7.9, I22). Jede Rechnung erzeugt ihre Forderung, ein PDF/A-3 mit
 * eingebetteten Rechnungsdaten und dieselben Daten als XML-Datei. Alles ist danach unveränderlich; korrigiert wird mit
 * einer Stornorechnung, die zugleich die Forderung mit einer Gutschrift ausgleicht.
 */
final class Rechnungen
{
    public const string KLEINUNTERNEHMER = 'Steuerbefreite Kleinunternehmerleistung nach § 19 UStG.';

    public function __construct(
        private readonly Leistungsarten $arten,
        private readonly Geschaeftsjahre $jahre,
        private readonly Dokumente $dokumente,
        private readonly Erechnung $erechnung,
        private readonly Vereinsparameter $parameter,
    ) {}

    /** Warum gerade keine Rechnung gestellt werden kann, oder null */
    public function gesperrt(string $heute): ?string
    {
        return match (true) {
            $this->parameter->wert('rechnung.aktiv', $heute) !== true => 'Rechnungen sind ausgeschaltet (Vereinsparameter „Rechnungen“).',
            ! in_array($this->parameter->wert('rechnung.steuerstatus', $heute), ['kleinunternehmer', 'regelbesteuert'], true) => 'Der umsatzsteuerliche Status fehlt (Vereinsparameter „Umsatzsteuerlicher Status“).',
            blank($this->parameter->wert('verein.steuernummer', $heute)) => 'Die Steuernummer des Vereins fehlt (Pflichtangabe).',
            blank($this->parameter->wert('verein.anschrift', $heute)) => 'Die Anschrift des Vereins fehlt (Pflichtangabe).',
            $this->konto($heute) === null => 'Es gibt kein Girokonto mit IBAN.',
            default => null,
        };
    }

    /**
     * @param  list<array{leistungsart: int, text: string, menge: string, einzelpreis: string}>  $positionen  Preise netto
     */
    public function stellen(int $partnerId, string $von, string $bis, array $positionen, ?string $leitwegId = null, ?int $vereinbarungId = null): int
    {
        $heute = now()->toDateString();
        if (($grund = $this->gesperrt($heute)) !== null) {
            throw new \DomainException($grund);
        }
        if ($positionen === []) {
            throw new \DomainException('Bitte mindestens eine Position angeben.');
        }
        if ($bis < $von) {
            throw new \DomainException('Der Leistungszeitraum endet vor seinem Beginn.');
        }
        $klein = $this->parameter->wert('rechnung.steuerstatus', $heute) === 'kleinunternehmer';
        $zeilen = [];
        foreach ($positionen as $i => $p) {
            $art = $this->arten->am($p['leistungsart'], $bis) ?? throw new \DomainException('Diese Leistungsart gilt am '.Anzeige::datum($bis).' nicht.');
            $menge = number_format((float) $p['menge'], 2, '.', '');
            if ((float) $menge <= 0 || Betrag::cent($p['einzelpreis']) <= 0) {
                throw new \DomainException('Menge und Einzelpreis müssen größer als 0 sein.');
            }
            $satz = $klein ? '0.00' : number_format((float) $art->steuersatz, 2, '.', '');
            $zeilen[] = ['nr' => $i + 1, 'leistungsart_id' => $p['leistungsart'], 'text' => trim($p['text']), 'menge' => $menge, 'einzelpreis' => Betrag::pruefen($p['einzelpreis']), 'steuersatz' => $satz,
                'steuerhinweis' => $klein ? self::KLEINUNTERNEHMER : ((float) $satz > 0 ? null : (string) $art->steuerhinweis),
                'netto' => Betrag::euro((int) round((float) $menge * Betrag::cent($p['einzelpreis'])))];
        }

        return $this->schreiben($partnerId, $von, $bis, $zeilen, $klein ? 'kleinunternehmer' : 'regelbesteuert', $this->empfaenger($partnerId, $heute), $leitwegId, $vereinbarungId, null, null);
    }

    /** Stornorechnung in voller Höhe; die offene Forderung wird mit einer Gutschrift ausgeglichen (I22). */
    public function stornieren(int $id, string $grund): int
    {
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        $r = DB::table('rechnung')->where('id', $id)->first() ?? throw new \DomainException('Diese Rechnung gibt es nicht.');
        if ($r->storno_von !== null || DB::table('rechnung')->where('storno_von', $id)->exists()) {
            throw new \DomainException('Diese Rechnung ist schon storniert.');
        }
        if (DB::table('zahlung')->where('forderung_id', $r->forderung_id)->whereNull('aufgehoben_am')->exists()) {
            throw new \DomainException('Auf die Rechnung ist Geld eingegangen. Bitte zuerst die Zahlung aufheben (Zahlungseingänge).');
        }
        $zeilen = array_map(fn (\stdClass $p): array => ['nr' => (int) $p->nr, 'leistungsart_id' => (int) $p->leistungsart_id, 'text' => (string) $p->text, 'menge' => number_format(-(float) $p->menge, 2, '.', ''),
            'einzelpreis' => (string) $p->einzelpreis, 'steuersatz' => (string) $p->steuersatz, 'steuerhinweis' => $p->steuerhinweis, 'netto' => Betrag::euro(-Betrag::cent((string) $p->netto))],
            array_values(DB::table('rechnung_position')->where('rechnung_id', $id)->orderBy('nr')->get()->all()));
        $z = DB::selectOne('select lower(leistungszeitraum)::text as von, (upper(leistungszeitraum) - 1)::text as bis from rechnung where id = ?', [$id]) ?? throw new \LogicException('Rechnung fehlt.');
        /** @var array<string, string> $empfaenger */
        $empfaenger = json_decode((string) $r->empfaenger, true, 512, JSON_THROW_ON_ERROR);

        return $this->schreiben((int) $r->partner_id, (string) $z->von, (string) $z->bis, $zeilen, (string) $r->steuerstatus, $empfaenger, $r->leitweg_id, null, $r, trim($grund));
    }

    /**
     * Vorschau des Rechnungslaufs: Vereinbarungen, die im Jahr gelten und noch keine nicht stornierte Rechnung dafür haben.
     *
     * @return list<array{vereinbarung_id: int, partner_id: int, name: string, betrag: string, beschreibung: string, von: string, bis: string}>
     */
    public function laufvorschau(string $geschaeftsjahr): array
    {
        return array_map(fn (\stdClass $z): array => ['vereinbarung_id' => (int) $z->id, 'partner_id' => (int) $z->partner_id, 'name' => (string) $z->name, 'betrag' => (string) $z->betrag,
            'beschreibung' => (string) $z->beschreibung, 'von' => (string) $z->von, 'bis' => (string) $z->bis],
            array_values(DB::select(
                'select v.id, v.partner_id, z.betrag::text as betrag, z.beschreibung, lower(j.zeitraum * z.gueltig)::text as von, (upper(j.zeitraum * z.gueltig) - 1)::text as bis, '.Spenden::NAME.' as name
                   from leistungsvereinbarung v join leistungsvereinbarung_zustand z on z.leistungsvereinbarung_id = v.id join geschaeftsjahr j on j.bezeichnung = ? and j.zeitraum && z.gueltig
                  where lower(z.gueltig) = (select max(lower(x.gueltig)) from leistungsvereinbarung_zustand x where x.leistungsvereinbarung_id = v.id and x.gueltig && j.zeitraum)
                    and not exists (select from rechnung r where r.leistungsvereinbarung_id = v.id and r.leistungszeitraum && j.zeitraum and not exists (select from rechnung s where s.storno_von = r.id))
                  order by v.id', [$geschaeftsjahr])));
    }

    /**
     * @param  list<int>  $vereinbarungen
     * @return int Zahl der gestellten Rechnungen; alles oder nichts
     */
    public function lauf(string $geschaeftsjahr, array $vereinbarungen): int
    {
        return DB::transaction(function () use ($geschaeftsjahr, $vereinbarungen): int {
            $anzahl = 0;
            foreach ($this->laufvorschau($geschaeftsjahr) as $z) {
                if (! in_array($z['vereinbarung_id'], $vereinbarungen, true)) {
                    continue;
                }
                $v = DB::table('leistungsvereinbarung')->where('id', $z['vereinbarung_id'])->first() ?? throw new \LogicException('Vereinbarung fehlt.');
                $leitweg = DB::table('leistungsvereinbarung_zustand')->where('leistungsvereinbarung_id', $v->id)->whereRaw('gueltig @> ?::date', [$z['bis']])->value('leitweg_id');
                $this->stellen($z['partner_id'], $z['von'], $z['bis'], [['leistungsart' => (int) $v->leistungsart_id, 'text' => $z['beschreibung'], 'menge' => '1', 'einzelpreis' => $z['betrag']]],
                    $leitweg === null ? null : (string) $leitweg, (int) $v->id);
                $anzahl++;
            }

            return $anzahl;
        });
    }

    /** @return list<\stdClass> */
    public function liste(): array
    {
        return array_values(DB::select(
            "select v.id, v.nummer, v.partner_id, v.dokument_id, v.xml_dokument_id, v.rechnungsdatum::text as rechnungsdatum, v.faellig_am::text as faellig_am, v.brutto::text as brutto, v.storno_von, v.storno_grund,
                    v.empfaenger ->> 'name' as name, exists (select from rechnung s where s.storno_von = v.id) as storniert,
                    (select s.offen from forderung_stand s where s.forderung_id = v.forderung_id)::text as offen,
                    (select max(d.id) from dokument_version d where d.dokument_id = v.dokument_id) as pdf,
                    (select max(d.id) from dokument_version d where d.dokument_id = v.xml_dokument_id) as xml,
                    z.tag::text as bezahlt_am, z.buchung_id as zahlung_buchung_id, z.kontoumsatz_id as zahlung_umsatz_id
               from rechnung v
               -- Letzte Zahlung auf die Forderung der Rechnung: Tag und Buchung als Sprungziel (Verknüpfungen V10, 6.12.2026)
               left join lateral (select coalesce(u.buchungstag, z.zugeordnet_am::date) as tag, bk.buchung_id, z.kontoumsatz_id
                                    from zahlung z left join kontoumsatz u on u.id = z.kontoumsatz_id
                                    left join buchung_kontoumsatz_gueltig bk on bk.kontoumsatz_id = z.kontoumsatz_id
                                   where z.forderung_id = v.forderung_id and z.aufgehoben_am is null order by z.id desc limit 1) z on true
              order by v.id desc"));
    }

    /**
     * @param  list<array{nr: int, leistungsart_id: int, text: string, menge: string, einzelpreis: string, steuersatz: string, steuerhinweis: ?string, netto: string}>  $zeilen
     * @param  array<string, string>  $empfaenger
     */
    private function schreiben(int $partnerId, string $von, string $bis, array $zeilen, string $status, array $empfaenger, ?string $leitwegId, ?int $vereinbarungId, ?\stdClass $storno, ?string $grund): int
    {
        $heute = now()->toDateString();
        $userId = (int) (Auth::id() ?? throw new \DomainException('Nur angemeldet.'));
        $jahr = $this->jahre->zumDatum($heute) ?? throw new \DomainException('Für heute gibt es kein Geschäftsjahr.');
        $steuern = $this->steuern($zeilen);
        $netto = Betrag::euro(array_sum(array_map(fn (array $z): int => Betrag::cent($z['netto']), $zeilen)));
        $steuer = Betrag::euro(array_sum(array_map(fn (array $s): int => Betrag::cent($s['steuer']), $steuern)));
        $brutto = Betrag::euro(Betrag::cent($netto) + Betrag::cent($steuer));
        $faellig = $storno !== null ? null : CarbonImmutable::parse($heute)->addDays((int) $this->parameter->wert('rechnung.zahlungsziel_tage', $heute))->toDateString();

        return DB::transaction(function () use ($partnerId, $von, $bis, $zeilen, $status, $empfaenger, $leitwegId, $vereinbarungId, $storno, $grund, $heute, $userId, $jahr, $steuern, $netto, $steuer, $brutto, $faellig): int {
            DB::select("select pg_advisory_xact_lock(hashtext('rechnungsnummer'), ?)", [(int) $jahr->id]);
            $lfd = 1 + (int) DB::table('rechnung')->where('geschaeftsjahr_id', $jahr->id)->max('lfd');
            $nummer = preg_replace_callback('/\{nummer(?::(\d))?\}/', fn (array $t): string => str_pad((string) $lfd, (int) ($t[1] ?? 1), '0', STR_PAD_LEFT),
                str_replace('{jahr}', (string) $jahr->bezeichnung, (string) $this->parameter->wert('rechnung.nummer_format', $heute))) ?? '';

            $konto = $this->konto($heute) ?? throw new \DomainException('Es gibt kein Girokonto mit IBAN.');
            $daten = ['nummer' => $nummer, 'rechnungsdatum' => $heute, 'leistung_von' => $von, 'leistung_bis' => $bis, 'faellig_am' => $faellig, 'leitweg_id' => $leitwegId,
                'storno_nummer' => $storno?->nummer, 'hinweise' => $storno === null ? [] : ['Stornorechnung zu '.$storno->nummer.': '.$grund],
                'positionen' => $zeilen, 'steuern' => $steuern, 'netto' => $netto, 'steuer' => $steuer, 'brutto' => $brutto,
                'verkaeufer' => $this->verkaeufer($heute, (string) $konto->iban), 'kaeufer' => $empfaenger];
            $xml = $this->erechnung->xml($daten);
            $pdf = $this->pdf($daten, $xml, $status, $heute);
            $titel = ($storno === null ? 'Rechnung ' : 'Stornorechnung ').$nummer;
            $dokument = $this->ablegen($pdf, $nummer.'.pdf', $titel, $heute);
            $xmlDokument = $this->ablegen($xml, $nummer.'.xml', $titel.' (E-Rechnung)', $heute);

            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, $titel.' stellen', kommentar: $grund);
            $forderung = $storno !== null ? null : (int) (DB::selectOne(
                "insert into forderung (schuldner_partner_id, leistungszeitraum, betrag, faellig_am, entstehungsgrund, zahlweise, bezug)
                 values (?, daterange(?::date, ?::date, '[]'), ?, ?, 'rechnung', 'ueberweisung', ?) returning id", [$partnerId, $von, $bis, $brutto, $faellig, 'Rechnung '.$nummer])->id ?? throw new \LogicException('Forderung fehlt.'));
            $id = (int) DB::table('rechnung')->insertGetId(['geschaeftsjahr_id' => $jahr->id, 'lfd' => $lfd, 'nummer' => $nummer, 'partner_id' => $partnerId,
                'empfaenger' => json_encode($empfaenger, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'rechnungsdatum' => $heute, 'leistungszeitraum' => "[{$von},{$bis}]", 'faellig_am' => $faellig,
                'steuerstatus' => $status, 'netto' => $netto, 'steuer' => $steuer, 'brutto' => $brutto, 'leitweg_id' => $leitwegId, 'leistungsvereinbarung_id' => $vereinbarungId,
                'forderung_id' => $forderung, 'storno_von' => $storno?->id, 'storno_grund' => $grund, 'dokument_id' => $dokument, 'xml_dokument_id' => $xmlDokument, 'erstellt_von' => $userId]);
            foreach ($zeilen as $z) {
                DB::table('rechnung_position')->insert(['rechnung_id' => $id] + $z);
            }
            if ($storno !== null) {
                DB::insert('insert into gutschrift (forderung_id, betrag, grund, erstellt_von) values (?, ?, ?, ?)', [$storno->forderung_id, $storno->brutto, 'Stornorechnung '.$nummer.': '.$grund, $userId]);
            }

            return $id;
        });
    }

    /**
     * @param  list<array{steuersatz: string, steuerhinweis: ?string, netto: string, nr: int, leistungsart_id: int, text: string, menge: string, einzelpreis: string}>  $zeilen
     * @return list<array{satz: string, netto: string, steuer: string, hinweis: ?string}>
     */
    private function steuern(array $zeilen): array
    {
        $gruppen = [];
        foreach ($zeilen as $z) {
            $schluessel = $z['steuersatz'];
            $gruppen[$schluessel] ??= ['cent' => 0, 'hinweise' => []];
            $gruppen[$schluessel]['cent'] += Betrag::cent($z['netto']);
            if ($z['steuerhinweis'] !== null) {
                $gruppen[$schluessel]['hinweise'][$z['steuerhinweis']] = true;
            }
        }
        $liste = [];
        foreach ($gruppen as $satz => $g) {
            $liste[] = ['satz' => (string) $satz, 'netto' => Betrag::euro($g['cent']), 'steuer' => Betrag::euro((int) round($g['cent'] * (float) $satz / 100)),
                'hinweis' => $g['hinweise'] === [] ? null : implode(' ', array_keys($g['hinweise']))];
        }

        return $liste;
    }

    /** @param  array<string, mixed>  $r */
    private function pdf(array $r, string $xml, string $status, string $heute): string
    {
        $storno = $r['storno_nummer'] !== null;
        $name = (string) ($this->parameter->wert('lastschrift.name_bei_bank', $heute) ?: $r['verkaeufer']['name']);
        $summen = [['Netto', Anzeige::euro($r['netto'])]];
        foreach ($r['steuern'] as $s) {
            if ((float) $s['satz'] > 0) {
                $summen[] = ['USt '.number_format((float) $s['satz'], 0).' % auf '.Anzeige::euro($s['netto']), Anzeige::euro($s['steuer'])];
            }
        }
        $summen[] = ['Gesamtbetrag', Anzeige::euro($r['brutto'])];
        $texte = array_values(array_filter([...$r['hinweise'], ...array_map(fn (array $s): ?string => $s['hinweis'], $r['steuern']),
            $storno ? null : 'Bitte überweisen Sie '.Anzeige::euro($r['brutto']).' bis zum '.Anzeige::datum($r['faellig_am']).' auf das Konto '.chunk_split((string) $r['verkaeufer']['iban'], 4, ' ').'('.$name.') mit dem Verwendungszweck '.$r['nummer'].'.']));
        $v = $r['verkaeufer'];
        $k = $r['kaeufer'];

        $xrechnung = filled($r['leitweg_id']);
        $xmlDatei = $xrechnung ? Zugferdmetadaten::DATEI_XRECHNUNG : Zugferdmetadaten::DATEI_EN16931;

        return Zugferdmetadaten::ergaenzen(Typst::pdf('rechnung.typ', [
            'xmldatei' => $xmlDatei,
            'titel' => ($storno ? 'Stornorechnung ' : 'Rechnung ').$r['nummer'], 'verein' => $v['name'], 'kopf' => Erscheinungsbild::daten($heute),
            'jahr' => (int) substr($heute, 0, 4), 'monat' => (int) substr($heute, 5, 2), 'tag' => (int) substr($heute, 8, 2),
            'absender' => $v['name'].', '.$v['strasse'].', '.$v['plz'].' '.$v['ort'], 'empfaenger' => [$k['name'], $k['strasse'], $k['plz'].' '.$k['ort']],
            'angaben' => array_values(array_filter([['Rechnungsdatum', Anzeige::datum($heute)], ['Leistungszeitraum', $r['leistung_von'] === $r['leistung_bis'] ? Anzeige::datum($r['leistung_von']) : Anzeige::datum($r['leistung_von']).' bis '.Anzeige::datum($r['leistung_bis'])],
                ['Steuernummer', (string) $v['steuernummer']], filled($r['leitweg_id']) ? ['Leitweg-ID', (string) $r['leitweg_id']] : null, $storno ? ['Zu Rechnung', (string) $r['storno_nummer']] : null])),
            'positionen' => array_map(fn (array $p): array => [(string) $p['nr'], $p['text'], number_format((float) $p['menge'], (float) $p['menge'] === floor((float) $p['menge']) ? 0 : 2, ',', '.'),
                Anzeige::euro($p['einzelpreis']), $status === 'kleinunternehmer' ? '–' : number_format((float) $p['steuersatz'], 0).' %', Anzeige::euro($p['netto'])], $r['positionen']),
            'summen' => $summen, 'texte' => $texte, 'girocode' => ! $storno, 'fuss' => $v['name'].' · StNr. '.$v['steuernummer'],
        ], [$xmlDatei => $xml, 'girocode.svg' => $storno ? '' : Girocodeerzeugung::svg(Girocodeerzeugung::inhalt($name, (string) $v['iban'], (string) $r['brutto'], (string) $r['nummer']))] + Erscheinungsbild::dateien($heute), standard: 'a-3b'), $xrechnung);
    }

    private function ablegen(string $inhalt, string $name, string $titel, string $heute): int
    {
        $datei = (string) tempnam(sys_get_temp_dir(), 'rechnung');
        file_put_contents($datei, $inhalt);
        try {
            return $this->dokumente->ablegen($datei, $name, $titel, Eingangsweg::System, $heute, 'ausgangsrechnung');
        } finally {
            @unlink($datei);
        }
    }

    private function konto(string $tag): ?\stdClass
    {
        return DB::selectOne('select z.iban from geldkonto k join geldkonto_zustand z on z.geldkonto_id = k.id where k.kontoart = ? and z.iban is not null and z.gueltig @> ?::date order by k.id limit 1', [Kontoart::Girokonto->value, $tag]);
    }

    /** @return array<string, string> */
    private function verkaeufer(string $tag, string $iban): array
    {
        $text = fn (string $s): string => trim((string) $this->parameter->wert($s, $tag));
        // „Straße 1, 68159 Mannheim“, mit Komma, Punkt oder Zeilenumbruch getrennt
        $teile = array_values(array_filter(array_map(trim(...), preg_split('/[\n,·]+/u', $text('verein.anschrift')) ?: [])));
        $ort = end($teile) ?: '';
        preg_match('/^(\d{5})\s+(.+)$/u', $ort, $t);
        if ($t === [] || count($teile) < 2) {
            throw new \DomainException('Die Anschrift des Vereins bitte als „Straße 1, 68159 Ort“ angeben.');
        }

        return ['name' => $text('verein.name'), 'strasse' => $teile[count($teile) - 2], 'plz' => $t[1], 'ort' => $t[2], 'land' => 'DE', 'email' => $text('verein.email'), 'telefon' => $text('verein.telefon'),
            'steuernummer' => $text('verein.steuernummer'), 'registernummer' => $text('verein.registernummer'), 'iban' => str_replace(' ', '', $iban)];
    }

    /** @return array<string, string> Momentaufnahme des Empfängers, Rechnungsanschrift zuerst */
    private function empfaenger(int $partnerId, string $tag): array
    {
        $a = DB::selectOne(
            "select a.strasse, a.hausnummer, a.plz, a.ort, a.land from partner_anschrift(?, ?::date, 'rechnung') a where a.rang = 1", [$partnerId, $tag])
            ?? throw new \DomainException('Ohne Anschrift keine Rechnung. Bitte zuerst beim Partner erfassen.');
        $name = (string) (DB::selectOne('select '.Spenden::NAME.' as name from (select ?::bigint as partner_id) v', [$partnerId])->name ?? '');

        return ['name' => $name, 'strasse' => trim($a->strasse.' '.$a->hausnummer), 'plz' => (string) $a->plz, 'ort' => (string) $a->ort, 'land' => (string) ($a->land ?? 'DE') ?: 'DE'];
    }
}
