<?php

declare(strict_types=1);

namespace App\Mitglieder;

use App\Beitraege\Beitragskorrekturen;
use App\Dokumente\Bezugsrolle;
use App\Dokumente\Einordnung;
use App\Kassenbuch\Betrag;
use App\Kommunikation\Korrespondenz;
use App\Models\Partner;
use App\Partner\Partnerverwaltung;
use App\Postfach\Ursprungsabsender;
use App\Support\Anzeige;
use Illuminate\Support\Facades\DB;

/**
 * Kündigung aus dem Posteingang in einem Schritt (9.12.2026, Fachkonzept 6.2 und 11.7): Nach dem Lastschrifteinzug
 * kommen viele Kündigungen, oft von einer Adresse, die Fundus nicht kennt. Im Ansehen-Dialog wird das Schreiben als
 * Kündigung eingeordnet, dem Mitglied zugeordnet (bekannte Adresse: vorbelegt, sonst Vorschläge nach dem Absendernamen),
 * die neue Adresse auf Wunsch am Partner hinterlegt und die Kündigung mit dem gewählten Zeitpunkt erfasst.
 *
 * Alles in einer Transaktion: Scheitert die Kündigung, bleibt auch das Dokument offen und die Adresse ungespeichert.
 * Zum Ende des Geschäftsjahres, in dem das Schreiben einging, geht es immer (Mitgliederverwaltung::kuendigen).
 */
final class Kuendigungseingang
{
    /** Zeitpunkte zur Auswahl im Dialog */
    public const string GJ = 'gj';

    public const string SATZUNG = 'satzung';

    public const string DATUM = 'datum';

    public function __construct(
        private readonly Mitgliederverwaltung $verwaltung,
        private readonly Kuendigungsrechner $rechner,
    ) {}

    /**
     * Wer geschrieben hat und wen Fundus dazu vorschlägt: das Mitglied mit dieser Adresse, sonst Mitglieder nach dem Namen
     * des Absenders (höchstens fünf). Ohne Mail (Brief, Scan) nur die Felder leer.
     *
     * @return array{adresse: ?string, name: ?string, weitergeleitet: bool, partner_id: ?int, nach_name: array<int, string>}
     */
    public function vorschlaege(int $dokumentId, int $userId): array
    {
        $leer = ['adresse' => null, 'name' => null, 'weitergeleitet' => false, 'partner_id' => null, 'nach_name' => []];
        $mailId = app(Korrespondenz::class)->mailZumDokument($dokumentId);
        $absender = $mailId === null ? null : app(Ursprungsabsender::class)->absender($mailId, $userId);
        if ($absender === null) {
            return $leer;
        }
        $heute = now()->toDateString();
        $partner = $absender['adresse'] === null ? null : DB::scalar(
            'select e.partner_id from partner_zur_email(?, ?::date) e join mitgliedschaft_am(?::date) m on m.partner_id = e.partner_id and m.mitglied
             order by e.partner_id limit 1', [$absender['adresse'], $heute, $heute]);
        $nachName = [];
        if ($partner === null && $absender['name'] !== null) {
            $nachName = Partner::suche(Partner::zumStichtag($heute), $absender['name'])
                ->whereExists(fn ($q) => $q->fromRaw('mitgliedschaft_am(?::date) m', [$heute])->whereColumn('m.partner_id', 'partner.id')->where('m.mitglied', true))
                ->limit(5)->get()
                ->mapWithKeys(fn (Partner $p): array => [(int) $p->id => trim(($p->anzeigename ?? 'Partner '.$p->partnernummer).($p->ort ? ', '.$p->ort : ''))])->all();
        }

        return [...$absender, 'partner_id' => $partner === null ? null : (int) $partner, 'nach_name' => $nachName];
    }

    /** Die laufende Mitgliedschaft des Partners heute, sonst null */
    public function mitgliedschaft(int $partnerId): ?int
    {
        $id = DB::scalar('select mitgliedschaft_id from mitgliedschaft_am(?::date) where partner_id = ? and mitglied order by mitgliedschaft_id desc limit 1',
            [now()->toDateString(), $partnerId]);

        return $id === null ? null : (int) $id;
    }

    /** Schon gekündigt? Dann der letzte Tag der Mitgliedschaft (JJJJ-MM-TT), sonst null */
    public function schonGekuendigtBis(int $mitgliedschaftId): ?string
    {
        $k = $this->verwaltung->kuendigung($mitgliedschaftId);

        return $k === null ? null : self::vortag((string) $k->ab);
    }

    /**
     * Auswahl „Zum Ende des Geschäftsjahres“ (vorbelegt), „Laut Satzung“ (nur wenn das ein anderer Tag ist) und „Anderes Datum“
     *
     * @return array<string, string>
     */
    public function zeitpunkte(string $eingangAm): array
    {
        $gj = $this->rechner->geschaeftsjahresende($eingangAm);
        $satzung = $this->rechner->beendetAb($eingangAm);

        return [
            self::GJ => 'Zum Ende des Geschäftsjahres: Mitglied bis '.Anzeige::datum(self::vortag($gj)),
            ...($satzung === $gj ? [] : [self::SATZUNG => 'Laut Satzung ('.$this->rechner->regel($eingangAm).'): bis '.Anzeige::datum(self::vortag($satzung))]),
            self::DATUM => 'Anderes Datum',
        ];
    }

    /** Erster Tag ohne Mitgliedschaft zum gewählten Zeitpunkt; bei „Anderes Datum“ der übergebene */
    public function beendetAb(string $zeitpunkt, string $eingangAm, ?string $beendetAb = null): string
    {
        return match ($zeitpunkt) {
            self::GJ => $this->rechner->geschaeftsjahresende($eingangAm),
            self::SATZUNG => $this->rechner->beendetAb($eingangAm),
            default => $beendetAb ?? throw new MitgliedschaftNichtMoeglich('Bitte den letzten Tag der Mitgliedschaft angeben.'),
        };
    }

    /**
     * Einordnen, Adresse hinterlegen und Kündigung erfassen, in einer Transaktion.
     *
     * @param  string  $beendetAb  erster Tag ohne Mitgliedschaft
     * @param  ?string  $adresse  neue Adresse, die am Partner hinterlegt werden soll; null: keine
     * @return array{mitgliedschaft_id: int, beendet_ab: string, adresse: ?string}
     */
    public function erfassen(int $dokumentId, int $partnerId, string $eingangAm, string $beendetAb, ?string $titel = null,
        ?string $adresse = null, bool $folgen = true, ?string $kommentar = null): array
    {
        $mitgliedschaft = $this->mitgliedschaft($partnerId)
            ?? throw new MitgliedschaftNichtMoeglich('Dieser Partner ist heute kein Mitglied; eine Kündigung lässt sich nur einem Mitglied zuordnen.');
        if (($bis = $this->schonGekuendigtBis($mitgliedschaft)) !== null) {
            throw new MitgliedschaftNichtMoeglich('Schon gekündigt: Mitglied bis einschließlich '.Anzeige::datum($bis).'. Ein anderes Datum: in der Partneransicht erst „Kündigung zurücknehmen“.');
        }
        // Für die Frist zählt der Eingang des Schreibens (I37); ein anderes Datum nur mit Anlass
        $laut = substr((string) DB::table('dokument')->where('id', $dokumentId)->value('eingangsdatum'), 0, 10);
        if ($laut !== '' && $laut !== substr($eingangAm, 0, 10) && blank($kommentar)) {
            throw new MitgliedschaftNichtMoeglich('Das Schreiben ging am '.Anzeige::datum($laut).' ein. Ein anderes Eingangsdatum bitte im Anlass begründen.');
        }

        return DB::transaction(function () use ($dokumentId, $partnerId, $mitgliedschaft, $eingangAm, $beendetAb, $titel, $adresse, $folgen, $kommentar): array {
            app(Einordnung::class)->einordnen($dokumentId, 'kuendigung', titel: $titel, bezug: ['partner_id' => $partnerId, 'rolle' => Bezugsrolle::Betrifft]);
            $neu = null;
            if ($adresse !== null && trim($adresse) !== '' && ! $this->bekannt($partnerId, $adresse)) {
                $neu = mb_strtolower(trim($adresse));
                app(Partnerverwaltung::class)->emailHinzufuegen($partnerId, now()->toDateString(), $neu,
                    'Absender der Kündigung (Dokument Nr. '.$dokumentId.')');
            }
            $bezug = mb_substr((string) ($titel ?? DB::table('dokument')->where('id', $dokumentId)->value('titel')), 0, 200);
            $ab = $this->verwaltung->kuendigen($mitgliedschaft, $eingangAm, $beendetAb, $bezug, $kommentar, $folgen);

            return ['mitgliedschaft_id' => $mitgliedschaft, 'beendet_ab' => $ab, 'adresse' => $neu];
        });
    }

    /** Ist die Adresse heute schon eine des Partners? (Groß-/Kleinschreibung egal, partner_email) */
    public function bekannt(int $partnerId, string $adresse): bool
    {
        return app(Ursprungsabsender::class)->vergleich($partnerId, trim($adresse))['passt'];
    }

    /**
     * Ein schon erhobener Beitrag, der nach der Kündigung zu hoch ist (Fachkonzept 7.6, 5.12.2026): der erste Fall des
     * laufenden oder vorigen Beitragsjahres, sonst null. Danach fragt „Beitrag klären“.
     *
     * @return array{beitragsart_id: int, beitragsjahr: int, ist: string, soll: string, differenz: string, beitragsart: string}|null
     */
    public function beitragsfall(int $mitgliedschaftId): ?array
    {
        $jahr = (int) now()->format('Y');
        $korrekturen = app(Beitragskorrekturen::class);
        foreach (DB::table('beitragslauf')->whereNull('storniert_am')->where('beitragsjahr', '>=', $jahr - 1)->orderByDesc('beitragsjahr')
            ->get(['beitragsart_id', 'beitragsjahr']) as $l) {
            $fall = $korrekturen->fall($mitgliedschaftId, (int) $l->beitragsart_id, (int) $l->beitragsjahr);
            if ($fall !== null && Betrag::cent($fall['differenz']) < 0) {
                return $fall;
            }
        }

        return null;
    }

    /**
     * Die Mail zum Dokument, auf die die Kündigungsbestätigung antworten kann (5.12.2026, 11.6): normale Mail, dem
     * Partner bestätigt zugeordnet und noch ohne Antwort. Sonst null.
     */
    public static function beantwortbareMail(int $dokumentId, int $partnerId): ?int
    {
        $id = DB::table('eingangsmail')->where('dokument_id', $dokumentId)->where('art', 'normal')->where('partner_id', $partnerId)
            ->whereNotNull('partner_geprueft_am')
            ->whereNotExists(fn ($q) => $q->from('nachricht')->whereColumn('nachricht.eingangsmail_id', 'eingangsmail.id')->where('nachricht.zweck', '<>', 'weiterleitung'))
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    private static function vortag(string $iso): string
    {
        return date('Y-m-d', (int) strtotime($iso.' -1 day'));
    }
}
