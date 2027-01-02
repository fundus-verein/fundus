<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Kassenbuch\Kontoauszug\PdfAngaben;
use App\Kassenbuch\Kontoauszug\PdfAuszugleser;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Der monatliche Kontoauszug der Bank als PDF (Fachkonzept 10.7, 2.1.2027): Nachweis zu den Umsätzen eines Zeitraums.
 *
 * Aus dem PDF entstehen nie Umsätze; die kommen aus camt (Kontoauszuege). Fundus liest nur, was auf dem Auszug über ihn
 * selbst steht, und ein Mensch prüft es, bevor es gespeichert wird: Ein Kontoauszug ist danach unveränderlich (10.3).
 * Bis dahin liegt die Datei als offenes Dokument „Kontoauszug“ da und geht nicht verloren.
 */
final class PdfKontoauszuege
{
    public function __construct(
        private readonly Dokumente $dokumente,
        private readonly PdfAuszugleser $leser,
        private readonly Kontoabgleiche $abgleiche,
    ) {}

    /**
     * Die PDF als Dokument „Kontoauszug“ ablegen, noch ohne Auszug. Gehört die IBAN zu keinem Geldkonto, wird nichts
     * abgelegt: Dann ist es der Auszug eines fremden Kontos oder die IBAN fehlt noch am Geldkonto.
     *
     * @return int die ID des Dokuments
     */
    public function hochladen(string $pfad, string $dateiname): int
    {
        $angaben = $this->leser->lesen($pfad);
        $konto = $angaben->iban === null ? null : self::konto($angaben->iban, $angaben->bis) ?? throw self::fremdesKonto($angaben->iban, $dateiname);
        $sha256 = (string) hash_file('sha256', $pfad);
        // Auch die entschützte Fassung einer geschützten PDF trägt das Original als Version 1
        $schon = DB::table('kontoauszug as k')->join('dokument_version as v', 'v.dokument_id', '=', 'k.dokument_id')
            ->where('k.art', 'pdf')->where('v.sha256', $sha256)->exists();
        if ($schon) {
            throw new \DomainException("„{$dateiname}“ ist schon als Kontoauszug erfasst.");
        }
        // Beim letzten Mal abgebrochen: dasselbe Dokument weiterverwenden statt es doppelt abzulegen
        $offen = DB::table('dokument as d')->join('dokument_version as v', 'v.dokument_id', '=', 'd.id')
            ->where('d.dokumentklasse', 'kontoauszug')->where('v.sha256', $sha256)->min('d.id');
        if ($offen !== null) {
            return (int) $offen;
        }

        return $this->dokumente->ablegen($pfad, $dateiname, self::titel($konto['bezeichnung'] ?? null, $angaben->nummer, $angaben->jahr),
            Eingangsweg::Upload, now()->toDateString(), 'kontoauszug');
    }

    /** Was in der neuesten Version des Dokuments steht; leer, wenn sie kein PDF ist */
    public function angaben(int $dokumentId): PdfAngaben
    {
        $version = self::pdf($dokumentId);
        $inhalt = $version === null ? null : Dokumente::ablage()->get(Dokumente::ablagepfad($version));
        $datei = tempnam(sys_get_temp_dir(), 'auszug');
        if ($inhalt === null || $datei === false) {
            return new PdfAngaben;
        }
        try {
            file_put_contents($datei, $inhalt);

            return $this->leser->lesen($datei);
        } finally {
            @unlink($datei);
        }
    }

    /**
     * Dokumente nach dem Ende ihres Auszugs ordnen, nicht Erkannte zuletzt: So prüft man sie in der Reihenfolge der Bank,
     * und der Hinweis auf fehlende Nummern stimmt schon beim ersten.
     *
     * @param  list<int>  $dokumente
     * @return list<int>
     */
    public function nachZeitraum(array $dokumente): array
    {
        $ende = [];
        foreach ($dokumente as $id) {
            $ende[$id] = $this->angaben($id)->bis ?? '9999';
        }
        asort($ende);

        return array_keys($ende);
    }

    /** Lässt sich das Dokument als PDF-Auszug erfassen: eine PDF, zu der es noch keinen Auszug gibt? */
    public static function erfassbar(int $dokumentId): bool
    {
        return self::pdf($dokumentId) !== null && ! DB::table('kontoauszug')->where('dokument_id', $dokumentId)->exists();
    }

    /**
     * Den geprüften Auszug speichern, auf Wunsch mit dem Endsaldo als Kontoabgleich in derselben Transaktion. Weicht der
     * Endsaldo vom Bestand in Fundus ab, verlangt der Abgleich wie sonst eine Erklärung.
     *
     * @return int die ID des Auszugs
     */
    public function speichern(
        int $dokumentId,
        int $geldkontoId,
        string $nummer,
        int $jahr,
        string $von,
        string $bis,
        string $endsaldo,
        bool $abgleich = false,
        ?string $erklaerung = null,
        bool $titelSetzen = false,
    ): int {
        $nummer = ltrim(trim($nummer), '0');
        if (preg_match('/^[1-9]\d{0,3}$/', $nummer) !== 1) {
            throw new \DomainException('Die Auszugsnummer ist eine Zahl, z. B. 3.');
        }
        if ($von > $bis) {
            throw new \DomainException('Der Auszug endet vor seinem Beginn.');
        }
        if ($bis > now()->toDateString()) {
            throw new \DomainException('Ein Kontoauszug endet nicht in der Zukunft.');
        }
        $endsaldo = Betrag::pruefen($endsaldo);

        return DB::transaction(function () use ($dokumentId, $geldkontoId, $nummer, $jahr, $von, $bis, $endsaldo, $abgleich, $erklaerung, $titelSetzen): int {
            $dokument = DB::table('dokument')->where('id', $dokumentId)->lockForUpdate()->first(['titel', 'dokumentklasse']);
            if ($dokument?->dokumentklasse !== 'kontoauszug' || ! self::erfassbar($dokumentId)) {
                throw new \DomainException('Dieses Dokument ist keine PDF der Klasse „Kontoauszug“ oder schon als Auszug erfasst.');
            }
            if (DB::table('geldkonto')->where('id', $geldkontoId)->value('kontoart') === Kontoart::Barkasse->value) {
                throw new \DomainException('Zur Barkasse gibt es keinen Kontoauszug.');
            }
            // Die IBAN im Auszug entscheidet, nicht die Auswahl: So landet kein Auszug beim falschen Konto
            $iban = $this->angaben($dokumentId)->iban;
            if ($iban !== null) {
                $konto = self::konto($iban, $bis) ?? throw self::fremdesKonto($iban);
                if ($konto['id'] !== $geldkontoId) {
                    throw new \DomainException("Laut IBAN gehört der Auszug zum Konto „{$konto['bezeichnung']}“.");
                }
            }
            if (DB::table('kontoauszug')->where('art', 'pdf')->where('geldkonto_id', $geldkontoId)
                ->where('auszugsjahr', $jahr)->where('auszugsnummer', $nummer)->exists()) {
                throw new \DomainException("Auszug Nr. {$nummer}/{$jahr} ist für dieses Konto schon erfasst.");
            }

            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Kontoauszug (PDF) erfassen');
            $id = (int) DB::table('kontoauszug')->insertGetId([
                'geldkonto_id' => $geldkontoId,
                'dokument_id' => $dokumentId,
                'art' => 'pdf',
                'auszugsnummer' => $nummer,
                'auszugsjahr' => $jahr,
                'von' => $von,
                'bis' => $bis,
                'endsaldo' => $endsaldo,
            ]);
            if ($abgleich) {
                $this->abgleiche->erfassen($geldkontoId, $bis, $endsaldo, kommentar: $erklaerung);
            }
            // Nach dem Hochladen trägt das Dokument nur, was erkannt wurde; jetzt steht alles fest
            $titel = self::titel(Kontoauszugansicht::konto($geldkontoId, $bis), $nummer, $jahr);
            if ($titelSetzen && $titel !== $dokument->titel) {
                $this->dokumente->titelAendern($dokumentId, $titel);
            }

            return $id;
        });
    }

    /**
     * Auszugsnummern, die zwischen den erfassten eines Jahres fehlen. Was nach der letzten kommt, weiß Fundus nicht:
     * Manche Banken schreiben monatlich einen Auszug, andere nur bei Bewegung.
     *
     * @return list<int>
     */
    public static function fehlendeNummern(int $geldkontoId, int $jahr): array
    {
        $nummern = DB::table('kontoauszug')->where('art', 'pdf')->where('geldkonto_id', $geldkontoId)->where('auszugsjahr', $jahr)
            ->pluck('auszugsnummer')->map(fn (mixed $nummer): int => (int) $nummer)->all();

        return $nummern === [] ? [] : array_values(array_diff(range(min($nummern), max($nummern)), $nummern));
    }

    public static function titel(?string $konto, ?string $nummer, ?int $jahr): string
    {
        return trim('Kontoauszug '.$konto).($nummer === null ? '' : ' Nr. '.$nummer.($jahr === null ? '' : '/'.$jahr)).' (PDF)';
    }

    /**
     * Das Geldkonto zur IBAN, wie beim Einlesen von camt: bevorzugt das am Ende des Auszugs gültige.
     *
     * @return array{id: int, bezeichnung: string}|null
     */
    public static function konto(string $iban, ?string $bis): ?array
    {
        $konto = DB::table('geldkonto_zustand')->where('iban', $iban)
            ->orderByRaw('gueltig @> ?::date desc, lower(gueltig) desc', [$bis ?? now()->toDateString()])
            ->first(['geldkonto_id', 'bezeichnung']);

        return $konto === null ? null : ['id' => (int) $konto->geldkonto_id, 'bezeichnung' => (string) $konto->bezeichnung];
    }

    private static function fremdesKonto(string $iban, ?string $dateiname = null): \DomainException
    {
        return new \DomainException(($dateiname === null ? '' : "„{$dateiname}“: ")
            .'Zur IBAN '.$iban.' gibt es kein Geldkonto. Bitte die IBAN beim Geldkonto eintragen.');
    }

    /** SHA-256 der neuesten Version, wenn sie eine PDF ist, die sich ohne Kennwort öffnen lässt */
    private static function pdf(int $dokumentId): ?string
    {
        $v = DB::table('dokument_version')->where('dokument_id', $dokumentId)->orderByDesc('nummer')->first(['id', 'sha256', 'mime']);

        return $v === null || $v->mime !== 'application/pdf'
            || DB::table('dokument_pdfschutz')->where('dokument_version_id', $v->id)->exists() ? null : (string) $v->sha256;
    }
}
