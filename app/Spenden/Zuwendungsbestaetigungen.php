<?php

declare(strict_types=1);

namespace App\Spenden;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Kassenbuch\Betrag;
use App\Kommunikation\Dokumentversand;
use App\Kommunikation\Erscheinungsbild;
use App\Kommunikation\Typst;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Zuwendungsbestätigungen nach amtlichem Muster (Fachkonzept 9.2; I10, I29, I39, I49). Ausgestellt wird auf Papier mit
 * eigenhändiger Unterschrift. Solange der Wortlaut nicht mit dem Finanzamt abgestimmt ist (Vereinsparameter
 * spenden.bestaetigung_freigegeben), ist das Ausstellen gesperrt.
 */
final class Zuwendungsbestaetigungen
{
    /** @var array<string, string> */
    public const array ARTEN = ['geld' => 'Geldzuwendung', 'sach' => 'Sachzuwendung', 'sammel' => 'Sammelbestätigung'];

    private const string HAFTUNG = 'Wer vorsätzlich oder grob fahrlässig eine unrichtige Zuwendungsbestätigung erstellt oder veranlasst, dass Zuwendungen nicht zu den in der Zuwendungsbestätigung angegebenen steuerbegünstigten Zwecken verwendet werden, haftet für die entgangene Steuer (§ 10b Abs. 4 EStG, § 9 Abs. 3 KStG, § 9 Nr. 5 GewStG).';

    private const string ALTER = 'Diese Bestätigung wird nicht als Nachweis für die steuerliche Berücksichtigung der Zuwendung anerkannt, wenn das Datum des Freistellungsbescheides länger als 5 Jahre bzw. das Datum der Feststellung der Einhaltung der satzungsmäßigen Voraussetzungen nach § 60a Abs. 1 AO länger als 3 Jahre seit Ausstellung des Bescheides zurückliegt (§ 63 Abs. 5 AO).';

    private const string KOERPERSCHAFT = 'im Sinne des § 10b des Einkommensteuergesetzes an eine der in § 5 Abs. 1 Nr. 9 des Körperschaftsteuergesetzes bezeichneten Körperschaften, Personenvereinigungen oder Vermögensmassen';

    public function __construct(
        private readonly Bescheide $bescheide,
        private readonly Dokumente $dokumente,
        private readonly Vereinsparameter $parameter,
    ) {}

    /** Warum gerade keine Bestätigung ausgestellt werden kann, mit allen Gründen auf einmal (Audit 22.12.2026, N11), oder null */
    public function gesperrt(string $heute): ?string
    {
        $gruende = array_filter([
            $this->parameter->wert('spenden.bestaetigung_freigegeben', $heute) === true ? null : 'Der Wortlaut ist noch nicht als mit dem Finanzamt abgestimmt bestätigt (Vereinsparameter „Zuwendungsbestätigungen freigegeben“).',
            $this->bescheide->am($heute) !== null ? null : 'Es gibt keinen gültigen Bescheid des Finanzamts (Spenden › Bescheide).',
        ]);

        return $gruende === [] ? null : implode(' ', $gruende);
    }

    /**
     * Was für die Person im Zeitraum bestätigt werden kann: Spenden und, wenn bestätigungsfähig, Beitragszahlungen.
     *
     * @return list<array{spende_id: ?int, zahlung_id: ?int, datum: string, betrag: string, art: string, hinweis: ?string}>
     */
    public function bestaetigbar(int $partnerId, string $von, string $bis): array
    {
        $liste = [];
        foreach (DB::select(
            'select s.id, s.datum::text as datum, s.betrag::text as betrag, s.art from spende s
              where s.partner_id = ? and s.datum between ?::date and ?::date and s.storniert_am is null
                and not exists (select from buchung_zeile bz join buchung g on g.storno_von = bz.buchung_id where bz.id = s.buchung_zeile_id)
                and not exists (select from zuwendungsbestaetigung_position p join zuwendungsbestaetigung a on a.id = p.zuwendungsbestaetigung_id where p.spende_id = s.id and a.storniert_am is null)
              order by s.datum, s.id', [$partnerId, $von, $bis]) as $s) {
            $liste[] = ['spende_id' => (int) $s->id, 'zahlung_id' => null, 'datum' => $s->datum, 'betrag' => $s->betrag, 'art' => (string) $s->art, 'hinweis' => null];
        }
        if ($this->parameter->wert('spenden.beitraege_bestaetigungsfaehig', $bis) === true) {
            foreach (DB::select(
                'select z.id, u.buchungstag::text as datum, z.betrag::text as betrag,
                        (select bz.kontoinhaber from sepa_mandat m join bankverbindung b on b.id = m.bankverbindung_id join bankverbindung_zustand bz on bz.bankverbindung_id = b.id and bz.gueltig @> u.buchungstag
                          where m.id = f.sepa_mandat_id) as kontoinhaber
                   from zahlung z join forderung f on f.id = z.forderung_id join kontoumsatz u on u.id = z.kontoumsatz_id
                  where f.schuldner_partner_id = ? and u.buchungstag between ?::date and ?::date and z.aufgehoben_am is null
                    and f.entstehungsgrund in (\'beitragslauf\', \'aufnahme\', \'korrektur\')
                    and not exists (select from zuwendungsbestaetigung_position p join zuwendungsbestaetigung a on a.id = p.zuwendungsbestaetigung_id where p.zahlung_id = z.id and a.storniert_am is null)
                  order by u.buchungstag, z.id', [$partnerId, $von, $bis]) as $z) {
                // Empfänger ist, wer die Zuwendung geleistet hat (9.2): Zahlt jemand anderes, entscheidet die Kasse im Einzelfall
                $liste[] = ['spende_id' => null, 'zahlung_id' => (int) $z->id, 'datum' => $z->datum, 'betrag' => $z->betrag, 'art' => 'beitrag',
                    'hinweis' => filled($z->kontoinhaber) ? 'Kontoinhaber: '.$z->kontoinhaber : null];
            }
        }

        return $liste;
    }

    public function einzeln(int $spendeId): int
    {
        $s = DB::selectOne('select id, partner_id, art, datum::text as datum, betrag::text as betrag from spende where id = ?', [$spendeId]) ?? throw new \DomainException('Diese Spende gibt es nicht.');
        if ($s->partner_id === null) {
            throw new \DomainException('Eine anonyme Spende lässt sich nicht bestätigen.');
        }

        return $this->ausstellen((int) $s->partner_id, $s->art === 'sach' ? 'sach' : 'geld', $s->datum, $s->datum,
            [['spende_id' => (int) $s->id, 'zahlung_id' => null, 'datum' => $s->datum, 'betrag' => $s->betrag, 'art' => (string) $s->art, 'hinweis' => null]], null);
    }

    /** Sammelbestätigung für ein Kalenderjahr, ohne Sachspenden (I49) */
    public function sammeln(int $partnerId, int $jahr, ?string $entscheidung = null): int
    {
        if ($jahr >= (int) now()->format('Y')) {
            throw new \DomainException('Eine Sammelbestätigung gibt es für abgeschlossene Kalenderjahre.');
        }
        $positionen = array_values(array_filter($this->bestaetigbar($partnerId, "{$jahr}-01-01", "{$jahr}-12-31"), fn (array $p): bool => $p['art'] !== 'sach'));
        if ($positionen === []) {
            throw new \DomainException('Für '.$jahr.' gibt es nichts zu bestätigen.');
        }
        if (blank($entscheidung) && array_filter($positionen, fn (array $p): bool => $p['hinweis'] !== null) !== []) {
            throw new \DomainException('Ein Beitrag kam von einem abweichenden Kontoinhaber. Bitte festhalten, warum die Bestätigung an diese Person geht.');
        }

        return $this->ausstellen($partnerId, 'sammel', "{$jahr}-01-01", "{$jahr}-12-31", $positionen, $entscheidung);
    }

    /**
     * Vorschau des Jahreslaufs: wer im Jahr gespendet hat; nur Beitragszahler, wenn der Verein sie „automatisch“ einbezieht.
     *
     * @return list<array{partner_id: int, name: string, anzahl: int, summe: string, hinweis: ?string}>
     */
    public function jahresvorschau(int $jahr): array
    {
        $beitraege = $this->parameter->wert('spenden.beitraege_im_jahreslauf', "{$jahr}-12-31") === 'automatisch' && $this->parameter->wert('spenden.beitraege_bestaetigungsfaehig', "{$jahr}-12-31") === true;
        $partner = DB::select(
            'select v.partner_id, '.Spenden::NAME." as name from (
                select distinct s.partner_id from spende s where s.partner_id is not null and s.storniert_am is null and s.art <> 'sach' and extract(year from s.datum) = ?
                union select distinct f.schuldner_partner_id from zahlung z join forderung f on f.id = z.forderung_id join kontoumsatz u on u.id = z.kontoumsatz_id
                       where ?::boolean and z.aufgehoben_am is null and extract(year from u.buchungstag) = ?
             ) v order by 2", [$jahr, $beitraege ? 'true' : 'false', $jahr]);
        $liste = [];
        foreach ($partner as $p) {
            $positionen = array_filter($this->bestaetigbar((int) $p->partner_id, "{$jahr}-01-01", "{$jahr}-12-31"), fn (array $x): bool => $x['art'] !== 'sach');
            if ($positionen === []) {
                continue;
            }
            $hinweise = array_unique(array_filter(array_column($positionen, 'hinweis')));
            $liste[] = ['partner_id' => (int) $p->partner_id, 'name' => (string) $p->name, 'anzahl' => count($positionen),
                'summe' => Betrag::euro(array_sum(array_map(fn (array $x): int => Betrag::cent($x['betrag']), $positionen))), 'hinweis' => $hinweise === [] ? null : implode('; ', $hinweise)];
        }

        return $liste;
    }

    public function stornieren(int $id, string $grund): void
    {
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        DB::transaction(function () use ($id, $grund): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Zuwendungsbestätigung stornieren', kommentar: trim($grund));
            if (DB::table('zuwendungsbestaetigung')->where('id', $id)->whereNull('storniert_am')
                ->update(['storniert_am' => now(), 'storniert_von' => Auth::id(), 'storno_grund' => trim($grund)]) === 0) {
                throw new \DomainException('Diese Bestätigung ist schon storniert.');
            }
        });
    }

    /**
     * Mit name und berichtigen (I29: Zahlung zurückgebucht oder Spende storniert); mit Partner nur dessen Bestätigungen.
     *
     * @return list<\stdClass>
     */
    public function liste(?int $partnerId = null): array
    {
        return array_values(DB::select(
            'select v.id, v.nummer, v.partner_id, v.art, v.form, v.betrag::text as betrag, v.ausgestellt_am::text as ausgestellt_am, v.ausgestellt_von, v.dokument_id, v.storniert_am, v.storniert_von, v.storno_grund, v.entscheidung, '.Spenden::NAME.' as name,
                    v.storniert_am is null and exists (
                        select from zuwendungsbestaetigung_position p left join spende s on s.id = p.spende_id left join zahlung z on z.id = p.zahlung_id
                         where p.zuwendungsbestaetigung_id = v.id and (s.storniert_am is not null or z.aufgehoben_am is not null
                            or exists (select from buchung_zeile bz join buchung g on g.storno_von = bz.buchung_id where bz.id = s.buchung_zeile_id))) as berichtigen,
                    (select max(dv.id) from dokument_version dv where dv.dokument_id = v.dokument_id) as version_id
               from zuwendungsbestaetigung v where ?::bigint is null or v.partner_id = ?::bigint order by v.jahr desc, v.lfd desc', [$partnerId, $partnerId]));
    }

    public function zuBerichtigen(): int
    {
        return count(array_filter($this->liste(), fn (\stdClass $b): bool => (bool) $b->berichtigen));
    }

    /** @param  list<array{spende_id: ?int, zahlung_id: ?int, datum: string, betrag: string, art: string, hinweis: ?string}>  $positionen */
    private function ausstellen(int $partnerId, string $art, string $von, string $bis, array $positionen, ?string $entscheidung): int
    {
        $heute = now()->toDateString();
        if (($grund = $this->gesperrt($heute)) !== null) {
            throw new \DomainException($grund);
        }
        $bescheid = $this->bescheide->am($heute) ?? throw new \DomainException('Es gibt keinen gültigen Bescheid.');
        $userId = (int) (Auth::id() ?? throw new \DomainException('Nur angemeldet.'));
        $form = $this->form($bescheid, $heute);
        $anschrift = $this->anschrift($partnerId, $heute);
        $summe = Betrag::euro(array_sum(array_map(fn (array $p): int => Betrag::cent($p['betrag']), $positionen)));

        return DB::transaction(function () use ($partnerId, $art, $von, $bis, $positionen, $entscheidung, $heute, $bescheid, $userId, $anschrift, $summe, $form): int {
            // Fortlaufende Nummer ohne Lücke: Die Sperre hält bis zum Ende der Transaktion
            DB::select("select pg_advisory_xact_lock(hashtext('zuwendungsnummer'))");
            $jahr = (int) substr($heute, 0, 4);
            $lfd = 1 + (int) DB::table('zuwendungsbestaetigung')->where('jahr', $jahr)->max('lfd');
            $nummer = preg_replace_callback('/\{nummer(?::(\d))?\}/', fn (array $t): string => str_pad((string) $lfd, (int) ($t[1] ?? 1), '0', STR_PAD_LEFT),
                str_replace('{jahr}', (string) $jahr, (string) $this->parameter->wert('spenden.nummer_format', $heute))) ?? '';
            $pdf = $this->pdf($nummer, $art, $von, $bis, $positionen, $summe, $bescheid, $anschrift, $heute, $form);
            $datei = (string) tempnam(sys_get_temp_dir(), 'zuwendung');
            file_put_contents($datei, $pdf);
            try {
                $dokument = $this->dokumente->ablegen($datei, $nummer.'.pdf', 'Zuwendungsbestätigung '.$nummer, Eingangsweg::System, $heute, 'zuwendungsbestaetigung');
            } finally {
                @unlink($datei);
            }
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Zuwendungsbestätigung '.$nummer.' ausstellen');
            $id = (int) DB::table('zuwendungsbestaetigung')->insertGetId(['jahr' => $jahr, 'lfd' => $lfd, 'nummer' => $nummer, 'partner_id' => $partnerId, 'art' => $art,
                'zeitraum' => "[{$von},{$bis}]", 'freistellungsbescheid_id' => $bescheid->id, 'form' => $form, 'betrag' => $summe, 'ausgestellt_am' => $heute,
                'ausgestellt_von' => $userId, 'dokument_id' => $dokument, 'entscheidung' => blank($entscheidung) ? null : trim((string) $entscheidung)]);
            foreach ($positionen as $p) {
                DB::table('zuwendungsbestaetigung_position')->insert(['zuwendungsbestaetigung_id' => $id, 'spende_id' => $p['spende_id'], 'zahlung_id' => $p['zahlung_id'], 'datum' => $p['datum'], 'betrag' => $p['betrag']]);
            }

            return $id;
        });
    }

    /** @param  list<array{spende_id: ?int, zahlung_id: ?int, datum: string, betrag: string, art: string, hinweis: ?string}>  $positionen */
    private function pdf(string $nummer, string $art, string $von, string $bis, array $positionen, string $summe, \stdClass $bescheid, string $anschrift, string $heute, string $form): string
    {
        $text = fn (string $schluessel): string => (string) $this->parameter->wert($schluessel, $heute);
        $beitraege = array_filter($positionen, fn (array $p): bool => $p['art'] === 'beitrag') !== [];
        $spenden = array_filter($positionen, fn (array $p): bool => $p['art'] !== 'beitrag') !== [];
        $verzicht = array_filter($positionen, fn (array $p): bool => $p['art'] === 'aufwand') !== [];
        $was = $beitraege ? ($spenden ? 'Geldzuwendungen/Mitgliedsbeiträge' : 'Mitgliedsbeiträge') : 'Geldzuwendungen';
        $titel = match ($art) {
            'sach' => 'Bestätigung über Sachzuwendungen',
            'sammel' => 'Sammelbestätigung über '.$was,
            default => 'Bestätigung über Geldzuwendungen',
        };
        $angaben = [['Name und Anschrift des Zuwendenden', $anschrift], [$art === 'sach' ? 'Wert der Zuwendung in Ziffern' : ($art === 'sammel' ? 'Gesamtbetrag in Ziffern' : 'Betrag der Zuwendung in Ziffern'), Anzeige::euro($summe)],
            ['in Buchstaben', self::inWorten($summe)],
            [$art === 'sammel' ? 'Zeitraum der Sammelbestätigung' : 'Tag der Zuwendung', $art === 'sammel' ? Anzeige::datum($von).' bis '.Anzeige::datum($bis) : Anzeige::datum($von)]];
        $texte = [];
        if ($art === 'geld') {
            $angaben[] = ['Verzicht auf Erstattung von Aufwendungen', $verzicht ? 'Ja' : 'Nein'];
        }
        if ($art === 'sach') {
            $s = DB::table('spende')->where('id', $positionen[0]['spende_id'])->first() ?? throw new \LogicException('Spende fehlt.');
            $angaben[] = ['Genaue Bezeichnung der Sachzuwendung', (string) $s->sache];
            $angaben[] = ['Unterlagen zur Wertermittlung', (string) $s->wertnachweis];
            $texte[] = match ($s->vermoegen) {
                'betrieb' => 'Die Sachzuwendung stammt nach den Angaben des Zuwendenden aus dem Betriebsvermögen. Die Zuwendung wurde nach dem Wert der Entnahme (ggf. mit dem niedrigeren gemeinen Wert) und nach der Umsatzsteuer, die auf die Entnahme entfällt, bewertet.',
                'privat' => 'Die Sachzuwendung stammt nach den Angaben des Zuwendenden aus dem Privatvermögen.',
                default => 'Der Zuwendende hat trotz Aufforderung keine Angaben zur Herkunft der Sachzuwendung gemacht.',
            };
            $texte[] = 'Geeignete Unterlagen, die zur Wertermittlung gedient haben, liegen vor.';
        }
        $texte[] = $bescheid->art === 'freistellung'
            ? 'Wir sind wegen Förderung ('.$bescheid->zwecke.') nach dem Freistellungsbescheid bzw. nach der Anlage zum Körperschaftsteuerbescheid des Finanzamtes '.$bescheid->finanzamt.', StNr. '.$bescheid->steuernummer.', vom '.Anzeige::datum($bescheid->bescheid_vom)
                .' für den letzten Veranlagungszeitraum '.$bescheid->veranlagung.' nach § 5 Abs. 1 Nr. 9 des Körperschaftsteuergesetzes von der Körperschaftsteuer und nach § 3 Nr. 6 des Gewerbesteuergesetzes von der Gewerbesteuer befreit.'
            : 'Die Einhaltung der satzungsmäßigen Voraussetzungen nach den §§ 51, 59, 60 und 61 AO wurde vom Finanzamt '.$bescheid->finanzamt.', StNr. '.$bescheid->steuernummer.', mit Bescheid vom '.Anzeige::datum($bescheid->bescheid_vom)
                .' nach § 60a AO gesondert festgestellt. Wir fördern nach unserer Satzung ('.$bescheid->zwecke.').';
        $texte[] = 'Es wird bestätigt, dass die Zuwendung nur zur Förderung ('.$bescheid->zwecke.') verwendet wird.';
        if ($this->parameter->wert('spenden.beitraege_bestaetigungsfaehig', $heute) !== true && $art !== 'sach') {
            $texte[] = 'Es wird bestätigt, dass es sich nicht um einen Mitgliedsbeitrag handelt, dessen Abzug nach § 10b Abs. 1 des Einkommensteuergesetzes ausgeschlossen ist.';
        }
        if ($art === 'sammel') {
            $texte[] = 'Es wird bestätigt, dass über die in der Gesamtsumme enthaltenen Zuwendungen keine weiteren Bestätigungen, weder formelle Zuwendungsbestätigungen noch Beitragsquittungen oder Ähnliches ausgestellt wurden und werden.';
            $texte[] = 'Ob es sich um den Verzicht auf Erstattung von Aufwendungen handelt, ist der Anlage zur Sammelbestätigung zu entnehmen.';
        }

        return Typst::pdf('zuwendung.typ', [
            'titel' => $titel, 'untertitel' => self::KOERPERSCHAFT, 'nummer' => $nummer, 'verein' => $text('verein.name'), 'kopf' => Erscheinungsbild::daten($heute),
            'aussteller' => trim($text('verein.name').', '.str_replace("\n", ', ', $text('verein.anschrift')), ', '),
            'elektronisch' => $form === 'elektronisch', 'angaben' => $angaben, 'texte' => $texte, 'ort' => trim($text('verein.ort').', '.Anzeige::datum($heute), ', '), 'hinweise' => [self::HAFTUNG, self::ALTER],
            'anlage' => $art !== 'sammel' ? [] : array_map(fn (array $p): array => [Anzeige::datum($p['datum']), $p['art'] === 'beitrag' ? 'Mitgliedsbeitrag' : 'Geldzuwendung', $p['art'] === 'aufwand' ? 'Ja' : 'Nein', Anzeige::euro($p['betrag'])], $positionen),
        ], Erscheinungsbild::dateien($heute));
    }

    /**
     * Ohne eigenhändige Unterschrift nur, wenn der Verein das Verfahren dem Finanzamt angezeigt hat (Bescheid, R 10b.1 Abs. 4
     * EStR) und es eingeschaltet ist; sonst auf Papier.
     */
    private function form(\stdClass $bescheid, string $heute): string
    {
        return $bescheid->anzeige_am !== null && $bescheid->anzeige_am <= $heute && $this->parameter->wert('spenden.bestaetigung_elektronisch', $heute) === true ? 'elektronisch' : 'papier';
    }

    /** Bestätigung mit Begleitschreiben in den Ausgang legen; Papier nur als Brief */
    public function versenden(int $id): void
    {
        $b = DB::table('zuwendungsbestaetigung')->where('id', $id)->whereNull('storniert_am')->first() ?? throw new \DomainException('Diese Bestätigung ist storniert.');
        if ($b->form === 'papier') {
            throw new \DomainException('Eine Bestätigung auf Papier wird ausgedruckt, unterschrieben und im Original verschickt.');
        }
        app(Dokumentversand::class)->inAusgang((int) $b->partner_id, 'zuwendungsbestaetigung', [(int) $b->dokument_id]);
    }

    /** „einhundertzwanzig Euro und fünfzig Cent“ */
    public static function inWorten(string $betrag): string
    {
        $cent = Betrag::cent($betrag);
        $f = new \NumberFormatter('de', \NumberFormatter::SPELLOUT);
        $wort = fn (int $n): string => str_replace("\u{AD}", '', (string) $f->format($n));
        $euro = intdiv($cent, 100);
        $rest = $cent % 100;

        return ($euro === 1 ? 'ein' : $wort($euro)).' Euro'.($rest === 0 ? '' : ' und '.($rest === 1 ? 'ein' : $wort($rest)).' Cent');
    }

    private function anschrift(int $partnerId, string $tag): string
    {
        $a = DB::selectOne(
            'select a.strasse, a.hausnummer, a.plz, a.ort from partner_anschrift(?, ?::date) a where a.rang = 1', [$partnerId, $tag])
            ?? throw new \DomainException('Ohne Anschrift keine Zuwendungsbestätigung. Bitte zuerst beim Partner erfassen.');
        $name = DB::selectOne('select '.Spenden::NAME.' as name from (select ?::bigint as partner_id) v', [$partnerId])->name ?? '';

        return $name.', '.trim($a->strasse.' '.$a->hausnummer).', '.$a->plz.' '.$a->ort;
    }
}
