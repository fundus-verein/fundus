<?php

declare(strict_types=1);

namespace App\Kassenbuch\Erkennung;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingang\Eingangsleser;
use App\Dokumente\Eingang\KiAuftraege;
use App\Dokumente\Eingang\KiLesungen;
use App\Dokumente\Erkennung\Feldantwort;
use App\Dokumente\Erkennung\GewaehlterTexterkenner;
use App\Dokumente\Erkennung\KiDienststand;
use App\Dokumente\Erkennung\Sprachmodell;
use App\Dokumente\Erkennung\Texterkenner;
use App\Dokumente\Erkennung\Vorschlagsfelder;
use App\Dokumente\Stapel\Pdfwerkzeug;
use App\Dokumente\Stapel\QrLeser;
use App\Dokumente\Stapel\Seitengroesse;
use App\Dokumente\Stapel\Stapelteilung;
use App\Dokumente\Stapel\UebergrosseSeite;
use App\Kassenbuch\Belegabgleich;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Richtung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Belegfelder einer Rechnung oder Quittung im Eingang vorschlagen (Fachkonzept 10.6.1; 21.11.2026: alle drei
 * Stufen in einem Schritt).
 *
 * Gelesen wird in fester Rangfolge; eine niedrigere Stufe füllt nur Felder, die eine höhere nicht geliefert hat, und
 * Widersprüche werden als Hinweis gemeldet, nicht aufgelöst (I72):
 *
 *   1. E-Rechnung: XRechnung als XML-Datei oder ZUGFeRD/Factur-X (XML in der PDF)
 *   2. GiroCode (EPC-QR) auf einer der Seiten
 *   3. Texterkennung (Tesseract, eigener Server) und das lokale Sprachmodell, nur wenn eingeschaltet
 *      (Vereinsparameter dokumente.ki_eingang)
 *
 * Danach die Kategorie: zuerst aus früheren Buchungen an dieselbe IBAN oder an denselben Aussteller, sonst der Vorschlag
 * des Sprachmodells (21.11.2026). Zuletzt die Warnungen (doppelte Rechnung, geänderte IBAN).
 *
 * Gespeichert wird je Teil eines Eingangs (Version + Seiten) in ki_vorschlag (Art „beleg“; die Felder stehen nicht
 * im Änderungsprotokoll): Felder, die Quelle je Feld, die Kategorie mit Quelle und die Hinweise. Der gelesene Text selbst wird nie gespeichert. Ein Vorschlag legt nie
 * selbst einen Beleg an (I35).
 */
final class Belegerkennung
{
    /** Dokumentklassen, deren Belegfelder Fundus vorschlägt */
    public const array DOKUMENTKLASSEN = ['rechnung', 'e_rechnung', 'quittung'];

    /** Art in der gemeinsamen Tabelle ki_vorschlag (Aufnahme- und Belegvorschläge) */
    public const string ART = 'beleg';

    /** Felder des Belegs, in der Reihenfolge der Maske */
    public const array FELDER = ['aussteller', 'belegdatum', 'betrag', 'rechnungsnummer', 'iban', 'zahlungsreferenz'];

    /** Quellen je Feld, wie sie die Maske anzeigt */
    public const array QUELLEN = ['erechnung' => 'aus der E-Rechnung', 'girocode' => 'aus dem GiroCode', 'ki' => 'KI-Vorschlag', 'vorgeschichte' => 'wie frühere Buchungen'];

    /** Rechnungen haben selten mehr als drei Seiten mit Kopfangaben; mehr lesen kostet nur Zeit */
    private const int SEITEN_TEXT = 3;

    /** Der GiroCode steht meist auf der ersten oder letzten Seite */
    private const int SEITEN_QR = 5;

    private const int DPI_QR = 150;

    private const int DPI_TEXT = 300;

    /** Ältere Eingänge bekommen keinen Vorschlag mehr (z. B. das Archiv beim ersten Einschalten) */
    private const int HOECHSTENS_TAGE_ALT = 90;

    public const int HOECHSTZAHL_VERSUCHE = 5;

    private const string ANWEISUNG = <<<'TXT'
        Du liest den per Texterkennung gelesenen Text einer Rechnung oder Quittung, die ein Verein erhalten hat, und
        überträgst die Angaben in die Felder. Regeln:
        - Übernimm nur, was im Text steht. Erfinde nichts. Fehlt eine Angabe, lass das Feld leer ("").
        - aussteller ist die Firma oder Person, die die Rechnung geschrieben hat, nicht der Verein als Empfänger.
        - belegdatum ist das Rechnungsdatum (bei einer Quittung das Datum der Quittung), Format JJJJ-MM-TT.
        - betrag ist der zu zahlende Gesamtbetrag in Euro mit Komma, z. B. "84,50".
        - rechnungsnummer genau so, wie sie im Text steht.
        - iban ist die Bankverbindung des Ausstellers, an die gezahlt werden soll, genau so, wie sie im Text steht.
        - zahlungsreferenz ist ein angegebener Verwendungszweck oder eine Kundennummer für die Überweisung.
        - kategorie: wähle aus der Liste die Buchungskategorie, die am besten passt; passt keine, lass sie leer.
        TXT;

    public function __construct(
        private readonly Sprachmodell $modell,
        private readonly Texterkenner $text,
        private readonly QrLeser $qr,
        private readonly Pdfwerkzeug $pdf,
        private readonly Vereinsparameter $parameter,
        private readonly Belegabgleich $abgleich,
        private readonly Buchungskategorien $kategorien,
        private readonly Stapelteilung $teilung,
    ) {}

    /** Ist das Sprachmodell für den Eingang eingeschaltet und eingerichtet? */
    public function kiBereit(string $tag): bool
    {
        return $this->modell->eingerichtet() && $this->parameter->wert('dokumente.ki_eingang', $tag) === true;
    }

    /**
     * Was jetzt dran ist: Teile offener Eingänge mit einer Belegart (gewählt oder vorgeschlagen) und einzelne Rechnungen
     * und Quittungen ohne Beleg, jeweils ohne Vorschlag oder mit fälligem neuem Versuch.
     *
     * @return list<array{version: int, seiten: list<int>|null}>
     */
    public function faellige(int $anzahl = 5): array
    {
        $faellig = [];
        $offen = DB::table('stapelanalyse as a')->join('dokument_version as v', 'v.id', '=', 'a.dokument_version_id')
            ->join('dokument as d', 'd.id', '=', 'v.dokument_id')
            ->whereNull('a.uebernommen_am')->where('d.eingangsdatum', '>=', now()->subDays(self::HOECHSTENS_TAGE_ALT)->toDateString())
            ->orderBy('a.dokument_version_id')->pluck('a.dokument_version_id');
        foreach ($offen as $version) {
            foreach ($this->teilung->teile((int) $version) as $teil) {
                if (in_array($teil->dokumentklasse, self::DOKUMENTKLASSEN, true) && $this->dran((int) $version, $teil->seiten)) {
                    $faellig[] = ['version' => (int) $version, 'seiten' => $teil->seiten];
                    if (count($faellig) >= $anzahl) {
                        return $faellig;
                    }
                }
            }
        }

        // Einzelne Rechnungen und Quittungen, die schon eingeordnet sind (z. B. hochgeladen mit Art, aus dem Postfach)
        $einzeln = DB::table('dokument as d')
            ->join('dokument_version as v', 'v.dokument_id', '=', 'd.id')
            ->whereIn('d.dokumentklasse', self::DOKUMENTKLASSEN)
            ->where('d.eingangsdatum', '>=', now()->subDays(self::HOECHSTENS_TAGE_ALT)->toDateString())
            ->whereRaw('v.nummer = (select max(nummer) from dokument_version where dokument_id = d.id)')
            ->whereNotExists(fn ($q) => $q->from('beleg as b')->whereColumn('b.dokument_id', 'd.id'))
            ->whereNotExists(fn ($q) => $q->from('dokument_teil as t')->whereColumn('t.dokument_id', 'd.id'))
            ->whereNotExists(fn ($q) => $q->from('stapelanalyse as a')->whereColumn('a.dokument_version_id', 'v.id')->whereNull('a.uebernommen_am'))
            ->whereNotExists(fn ($q) => $q->from('dokument_pdfschutz as s')->whereColumn('s.dokument_version_id', 'v.id'))
            ->where(fn ($q) => $q->whereNotExists(fn ($u) => $u->from('ki_vorschlag as b')->where('b.art', self::ART)->whereColumn('b.dokument_version_id', 'v.id'))
                ->orWhereExists(fn ($u) => $u->from('ki_vorschlag as b')->where('b.art', self::ART)->whereColumn('b.dokument_version_id', 'v.id')
                    ->whereIn('b.status', ['fehler', 'in_arbeit'])->where('b.naechster_versuch', '<=', now())->where('b.versuche', '<', self::HOECHSTZAHL_VERSUCHE)))
            ->orderBy('v.id')->limit($anzahl - count($faellig))->pluck('v.id');
        foreach ($einzeln as $version) {
            $faellig[] = ['version' => (int) $version, 'seiten' => null];
        }

        return $faellig;
    }

    /** @return int Zahl der bearbeiteten Teile */
    public function abarbeiten(int $anzahl = 5): int
    {
        $faellig = $this->faellige($anzahl);
        // Jeder Lauf als KI-Auftrag, damit die Dokumentliste „läuft“ zeigt (23.11.2026)
        $auftraege = app(KiAuftraege::class);
        foreach ($faellig as $teil) {
            $auftraege->zeitplan($teil['version'], fn () => $this->erstellen($teil['version'], $teil['seiten']));
        }

        return count($faellig);
    }

    /**
     * Einen Teil lesen und den Vorschlag speichern.
     *
     * @param  list<int>|null  $seiten  null: das ganze Dokument
     * @param  bool  $frisch  neu lesen, auch wenn die Lesung aus dem Eingang vorliegt („Mit KI auslesen“)
     */
    public function erstellen(int $versionId, ?array $seiten = null, bool $frisch = false): void
    {
        $version = DB::table('dokument_version')->where('id', $versionId)->first(['sha256', 'mime']);
        if (! $version instanceof \stdClass) {
            throw new \DomainException('Diese Dokumentversion gibt es nicht.');
        }
        $tag = now()->toDateString();
        $ordner = sys_get_temp_dir().'/fundus-beleg-'.bin2hex(random_bytes(8));
        if (! mkdir($ordner, 0700) && ! is_dir($ordner)) {
            throw new \RuntimeException('Der Arbeitsordner lässt sich nicht anlegen.');
        }

        $start = hrtime(true);
        $vorschlagId = null;
        try {
            $datei = $ordner.'/eingang.'.match ((string) $version->mime) {
                'application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/tiff' => 'tif',
                'application/xml', 'text/xml' => 'xml',
                default => throw new \DomainException('Aus dieser Dateiart liest Fundus keine Belegfelder.'),
            };
            $inhalt = Dokumente::ablage()->get(Dokumente::ablagepfad((string) $version->sha256));
            if ($inhalt === null || file_put_contents($datei, $inhalt) === false) {
                throw new \RuntimeException('Die Datei lässt sich nicht aus der Ablage lesen.');
            }
            $alle = $version->mime === 'application/pdf' ? range(1, $this->pdf->seitenzahl($datei)) : [1];
            $seiten ??= $alle;
            $vorschlagId = $this->beginnen($versionId, $seiten);

            [$ergebnis, $verfahren] = $this->lesen($versionId, $datei, (string) $version->mime, $seiten, $seiten === $alle, $ordner, $tag, $frisch);
            $this->abschliessen($vorschlagId, [
                'status' => 'fertig',
                'verfahren' => $verfahren === [] ? 'ohne Angaben' : implode('+', $verfahren),
                // Klartext (E-43): dieselben Angaben stehen ohnehin unverschlüsselt im Seitenbild
                'felder' => Vorschlagsfelder::schreiben($ergebnis),
                'fehler' => null,
                'naechster_versuch' => null,
                'dauer_ms' => intdiv(hrtime(true) - $start, 1_000_000),
            ]);
        } catch (\RuntimeException|\DomainException $e) {
            Log::warning('Belegfelder für Dokumentversion '.$versionId.' nicht lesbar: '.$e->getMessage());
            $vorschlagId ??= $this->beginnen($versionId, $seiten ?? [1]);
            $versuche = (int) DB::table('ki_vorschlag')->where('art', self::ART)->where('id', $vorschlagId)->value('versuche');
            $this->abschliessen($vorschlagId, [
                'status' => 'fehler',
                'felder' => null,
                'fehler' => mb_substr($e->getMessage(), 0, 500),
                // Eine übergroße Seite bleibt übergroß: kein neuer Versuch
                'naechster_versuch' => $e instanceof UebergrosseSeite ? null : now()->addMinutes(10 * 2 ** max(0, $versuche - 1))->toIso8601String(),
                'dauer_ms' => intdiv(hrtime(true) - $start, 1_000_000),
            ]);
        } finally {
            File::deleteDirectory($ordner);
        }
    }

    /**
     * Der Vorschlag zu einem Teil eines Eingangs (Eingangsmaske).
     *
     * @param  list<int>  $seiten
     * @return array{id: int, status: string, verfahren: string, fehler: ?string, felder: array<string, string>, quellen: array<string, string>, kategorie: ?array{id: int, quelle: string}, hinweise: list<string>, sicherheit: array<string, int>}|null
     */
    public function zumTeil(int $versionId, array $seiten): ?array
    {
        $zeile = DB::table('ki_vorschlag')->where('art', self::ART)->where('dokument_version_id', $versionId)
            ->whereRaw('seiten = ?::integer[]', ['{'.implode(',', $seiten).'}'])->first();

        return $zeile instanceof \stdClass ? self::gelesen($zeile) : null;
    }

    /**
     * Der Vorschlag zu einem abgelegten Dokument („Als Beleg erfassen“): zur letzten Version, oder, wenn das Dokument
     * ein Teil eines Stapels ist, zu seinen Seiten im Stapel.
     *
     * @return array{id: int, status: string, verfahren: string, fehler: ?string, felder: array<string, string>, quellen: array<string, string>, kategorie: ?array{id: int, quelle: string}, hinweise: list<string>, sicherheit: array<string, int>}|null
     */
    public function zumDokument(int $dokumentId): ?array
    {
        $teil = DB::table('dokument_teil')->where('dokument_id', $dokumentId)->first(['quelle_version_id', 'seiten']);
        if ($teil instanceof \stdClass) {
            $zeile = DB::table('ki_vorschlag')->where('art', self::ART)->where('dokument_version_id', $teil->quelle_version_id)->whereRaw('seiten = ?::integer[]', [$teil->seiten])->first();
            if ($zeile instanceof \stdClass) {
                return self::gelesen($zeile);
            }
        }
        $zeile = DB::table('ki_vorschlag as b')->where('b.art', self::ART)->join('dokument_version as v', 'v.id', '=', 'b.dokument_version_id')
            ->where('v.dokument_id', $dokumentId)->orderByDesc('v.nummer')->select('b.*')->first();

        return $zeile instanceof \stdClass ? self::gelesen($zeile) : null;
    }

    /**
     * Nach dem Anlegen des Belegs: Ergebnis und Namen der geänderten Felder festhalten, die vorgeschlagenen Werte
     * löschen (sie stehen jetzt im Beleg).
     *
     * @param  array<string, mixed>  $gespeichert  die Felder, wie der Beleg angelegt wurde (gleiche Namen wie FELDER, dazu kategorie)
     */
    public function ergebnisVermerken(int $vorschlagId, array $gespeichert, int $belegId): void
    {
        $vorschlag = DB::table('ki_vorschlag')->where('art', self::ART)->where('id', $vorschlagId)->first();
        if (! $vorschlag instanceof \stdClass || $vorschlag->ergebnis !== null || $vorschlag->status !== 'fertig') {
            return;
        }
        $alt = self::gelesen($vorschlag);
        $vorher = [...$alt['felder'], 'kategorie' => $alt['kategorie']['id'] ?? null];
        $geaendert = [];
        foreach ($vorher as $feld => $wert) {
            if ($wert !== null && array_key_exists($feld, $gespeichert) && self::vergleichbar($feld, $wert) !== self::vergleichbar($feld, $gespeichert[$feld])) {
                $geaendert[] = $feld;
            }
        }
        DB::transaction(function () use ($vorschlagId, $geaendert, $belegId): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'KI-Vorschlag für den Beleg: Ergebnis');
            DB::table('ki_vorschlag')->where('art', self::ART)->where('id', $vorschlagId)->update([
                'ergebnis' => $geaendert === [] ? 'uebernommen' : 'geaendert',
                'geaenderte_felder' => '{'.implode(',', $geaendert).'}',
                'beleg_id' => $belegId,
                'felder' => null,
            ]);
        });
    }

    /**
     * Trefferquote je Feld (11.9 „Nachvollziehbar“): wie oft ein Vorschlag unverändert übernommen wurde.
     *
     * @return array{vorschlaege: int, uebernommen: int, geaendert: int, felder: array<string, int>}
     */
    public function trefferquote(): array
    {
        $zeilen = DB::table('ki_vorschlag')->where('art', self::ART)->whereNotNull('ergebnis')->get(['ergebnis', 'geaenderte_felder']);
        $felder = [];
        foreach ($zeilen as $z) {
            foreach (array_filter(explode(',', trim((string) $z->geaenderte_felder, '{}'))) as $feld) {
                $felder[$feld] = ($felder[$feld] ?? 0) + 1;
            }
        }

        return [
            'vorschlaege' => $zeilen->count(),
            'uebernommen' => $zeilen->where('ergebnis', 'uebernommen')->count(),
            'geaendert' => $zeilen->where('ergebnis', 'geaendert')->count(),
            'felder' => $felder,
        ];
    }

    /**
     * Antwortschema für das Sprachmodell; die Kategorie als feste Auswahl, damit es nur Vorhandenes nennt.
     *
     * @param  list<string>  $kategorien  Bezeichnungen der Kategorien
     * @return array<string, mixed>
     */
    public static function schema(array $kategorien): array
    {
        $felder = array_fill_keys(self::FELDER, ['type' => 'string']);
        $felder['kategorie'] = ['type' => 'string', 'enum' => [...$kategorien, '']];

        // Je Feld Wert und Sicherheit in Prozent (23.11.2026)
        return Feldantwort::schema($felder);
    }

    /** Anweisung mit der wörtlichen Antwortstruktur (23.11.2026) */
    public static function anweisung(): string
    {
        return self::ANWEISUNG."\n".Feldantwort::struktur([...self::FELDER, 'kategorie']);
    }

    /**
     * Alle Stufen der Reihe nach.
     *
     * @param  list<int>  $seiten
     * @return array{0: array{felder: array<string, string>, quellen: array<string, string>, kategorie: ?array{id: int, quelle: string}, hinweise: list<string>, sicherheit: array<string, int>, leistung: ?string}, 1: list<string>}
     */
    private function lesen(int $versionId, string $datei, string $mime, array $seiten, bool $ganz, string $ordner, string $tag, bool $frisch): array
    {
        $felder = [];
        $quellen = [];
        $hinweise = [];
        $verfahren = [];
        /** @var array<string, int> $sicherheit Sicherheit der KI je Feld in Prozent; E-Rechnung und GiroCode brauchen keine */
        $sicherheit = [];
        $leistung = null;

        // Stufe 1: E-Rechnung. ZUGFeRD nur, wenn der Teil die ganze PDF ist; sonst gehört die Anlage zu einem anderen Teil
        $xml = match (true) {
            in_array($mime, ['application/xml', 'text/xml'], true) => (string) file_get_contents($datei),
            $mime === 'application/pdf' && $ganz => $this->pdf->eingebetteteRechnung($datei, $ordner),
            default => null,
        };
        if ($xml !== null && ($rechnung = Erechnung::lesen($xml)) !== null) {
            $verfahren[] = $mime === 'application/pdf' ? 'zugferd' : 'xrechnung';
            foreach (self::FELDER as $feld) {
                if (($rechnung->felder[$feld] ?? null) !== null) {
                    $felder[$feld] = (string) $rechnung->felder[$feld];
                    $quellen[$feld] = 'erechnung';
                }
            }
            $leistung = $rechnung->felder['leistung'];
            $hinweise = [...$hinweise, ...$rechnung->hinweise];
        } elseif (in_array($mime, ['application/xml', 'text/xml'], true)) {
            $hinweise[] = 'Die XML-Datei ist keine lesbare E-Rechnung (XRechnung oder ZUGFeRD).';
        }

        // Seitenbilder für GiroCode und Texterkennung
        $bilder = $mime === 'application/pdf' || str_starts_with($mime, 'image/') ? $this->seitenbilder($datei, $mime, $seiten, $ordner) : [];

        // Stufe 2: GiroCode
        foreach (array_slice($bilder, 0, self::SEITEN_QR) as $bild) {
            $code = $this->qr->lesen($bild['qr']);
            $giro = $code === null ? null : Girocode::lesen($code);
            if ($giro === null) {
                continue;
            }
            $verfahren[] = 'girocode';
            $hinweise = [...$hinweise, ...$giro->hinweise];
            foreach (['aussteller' => $giro->empfaenger, 'iban' => $giro->iban, 'betrag' => $giro->betrag, 'zahlungsreferenz' => $giro->referenz ?? $giro->zweck] as $feld => $wert) {
                if ($wert === null) {
                    continue;
                }
                if (! isset($felder[$feld])) {
                    $felder[$feld] = $wert;
                    $quellen[$feld] = 'girocode';
                } elseif (in_array($feld, ['iban', 'betrag'], true) && self::vergleichbar($feld, $felder[$feld]) !== self::vergleichbar($feld, $wert)) {
                    // I72: Widerspruch melden, die höhere Stufe bleibt
                    $hinweise[] = ($feld === 'iban' ? 'Die IBAN' : 'Der Betrag').' im GiroCode weicht von der E-Rechnung ab ('.$wert.'). Bitte prüfen.';
                }
            }
            break;
        }

        // Stufe 3: KI, nur für fehlende Felder und die Kategorie. Vorrang hat, was das Bildmodell schon im Eingang gelesen
        // hat (E-43, kein zweiter Aufruf); sonst liest es die Seitenbilder jetzt; ohne Mistral Texterkennung und Sprachmodell.
        $kategorien = $this->kategorienFuer($tag);
        $kategorie = $this->kategorieAusVorgeschichte($felder, $tag);
        $fehlt = array_diff(['aussteller', 'belegdatum', 'betrag', 'rechnungsnummer'], array_keys($felder)) !== [];
        if ($this->kiBereit($tag) && ($fehlt || $kategorie === null)) {
            try {
                $lesung = $frisch ? null : app(KiLesungen::class)->zuSeite($versionId, $seiten[0] ?? 1);
                $bildleser = app(Eingangsleser::class);
                $mitText = function () use ($bilder, $felder, $leistung, $kategorien, &$verfahren): array {
                    $text = $this->text($bilder, $felder, $leistung);
                    $antwort = $this->modell->auslesen(self::anweisung(), $text, self::schema(array_values($kategorien)));
                    // Nach dem Lesen: Wer tatsächlich gelesen hat (Mistral oder der lokale Rückfall, 11.9)
                    $ocr = $this->text instanceof GewaehlterTexterkenner ? $this->text->verfahren() : 'tesseract';
                    $verfahren[] = ($bilder === [] ? '' : $ocr.'+').$this->modell->verfahren();

                    return $antwort;
                };
                if ($lesung !== null && $lesung['beleg'] !== []) {
                    $antwort = $lesung['beleg'];
                    $verfahren[] = $lesung['verfahren'].' (Eingang)';
                } elseif ($bilder !== [] && $bildleser->bereitFuerEinzelne($tag)) {
                    try {
                        $antwort = $bildleser->einzeln(array_column($bilder, 'qr'), $tag)['beleg'];
                        $verfahren[] = $bildleser->verfahren();
                    } catch (\RuntimeException $e) {
                        // Mistral antwortet nicht: der bisherige Weg (Texterkennung, Sprachmodell) mit seinen lokalen Rückfällen
                        KiDienststand::rueckfallMerken('Texterkennung statt Mistral-Bildmodell (Beleg)', $e->getMessage());
                        $antwort = $mitText();
                    }
                } else {
                    $antwort = $mitText();
                }
                $roh = Feldantwort::werte($antwort);
                $sicher = Feldantwort::sicherheit($antwort);
                foreach ($this->pruefen($roh, $tag, $hinweise) as $feld => $wert) {
                    if (! isset($felder[$feld])) {
                        $felder[$feld] = $wert;
                        $quellen[$feld] = 'ki';
                        if (isset($sicher[$feld])) {
                            $sicherheit[$feld] = $sicher[$feld];
                        }
                    }
                }
                $kategorie ??= $this->kategorieAusVorgeschichte($felder, $tag);
                $name = is_string($roh['kategorie'] ?? null) ? trim($roh['kategorie']) : '';
                if ($kategorie === null && ($id = array_search($name, $kategorien, true)) !== false) {
                    $kategorie = ['id' => (int) $id, 'quelle' => 'ki'];
                    if (isset($sicher['kategorie'])) {
                        $sicherheit['kategorie'] = $sicher['kategorie'];
                    }
                }
            } catch (\RuntimeException|\DomainException $e) {
                // Ohne Modell bleibt, was E-Rechnung und GiroCode geliefert haben
                Log::warning('KI-Belegfelder nicht möglich: '.$e->getMessage());
                $hinweise[] = 'Das Sprachmodell hat nicht geantwortet; die übrigen Felder bitte von Hand eintragen.';
            }
        }

        $hinweise = [...$hinweise, ...$this->abgleich->warnungen($felder)];

        return [[
            'felder' => $felder,
            'quellen' => $quellen,
            'kategorie' => $kategorie,
            'hinweise' => array_values(array_unique($hinweise)),
            'sicherheit' => $sicherheit,
            'leistung' => $leistung,
        ], $verfahren];
    }

    /**
     * Seitenbilder für QR-Code (150 dpi, PNG) und Texterkennung (300 dpi).
     *
     * @param  list<int>  $seiten
     * @return list<array{qr: string, text: string}>
     */
    private function seitenbilder(string $datei, string $mime, array $seiten, string $ordner): array
    {
        if ($mime !== 'application/pdf') {
            // Foto oder Scan als Bild: für den QR-Leser als PNG (verkleinert, zu große mit Meldung), die Texterkennung
            // liest das Original
            return [['qr' => Seitengroesse::alsPng($datei, $ordner.'/bild.png'), 'text' => $datei]];
        }
        $this->pdf->seitenPruefen($datei);
        $bilder = [];
        foreach (array_slice($seiten, 0, max(self::SEITEN_QR, self::SEITEN_TEXT)) as $seite) {
            $qr = $ordner.'/qr-'.$seite.'.png';
            file_put_contents($qr, $this->pdf->seiteAlsPng($datei, $seite, self::DPI_QR, $ordner));
            $bilder[] = ['qr' => $qr, 'text' => $datei.'#'.$seite];
        }

        return $bilder;
    }

    /**
     * Text für das Sprachmodell: die ersten Seiten per Texterkennung; bei einer E-Rechnung ohne Seiten die schon
     * gelesenen Angaben (für die Kategorie reicht das).
     *
     * @param  list<array{qr: string, text: string}>  $bilder
     * @param  array<string, string>  $felder
     */
    private function text(array $bilder, array $felder, ?string $leistung): string
    {
        $texte = [];
        foreach (array_slice($bilder, 0, self::SEITEN_TEXT) as $bild) {
            if (str_contains($bild['text'], '.pdf#')) {
                [$pdf, $seite] = explode('#', $bild['text']);
                $pfad = dirname($pdf).'/text.png';
                file_put_contents($pfad, $this->pdf->seiteAlsPng($pdf, (int) $seite, self::DPI_TEXT, dirname($pdf)));
                $texte[] = $this->text->lesen($pfad);
            } else {
                $texte[] = $this->text->lesen($bild['text']);
            }
        }
        $text = trim(implode("\n\n--- nächste Seite ---\n\n", $texte));
        if ($text === '') {
            $text = trim(implode("\n", array_filter([
                isset($felder['aussteller']) ? 'Aussteller: '.$felder['aussteller'] : null,
                $leistung !== null ? 'Leistung: '.$leistung : null,
            ])));
        }
        if ($text === '') {
            throw new \DomainException('Auf dem Beleg ist kein Text zu lesen.');
        }

        return $text;
    }

    /**
     * Antwort des Modells prüfen: Datum plausibel, Betrag als Dezimaltext, IBAN mit Prüfziffer.
     *
     * @param  array<string, mixed>  $roh
     * @param  list<string>  $hinweise
     * @return array<string, string>
     */
    private function pruefen(array $roh, string $tag, array &$hinweise): array
    {
        $text = fn (string $feld, int $laenge): ?string => is_string($roh[$feld] ?? null) && trim($roh[$feld]) !== ''
            ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $roh[$feld])), 0, $laenge) : null;
        $felder = [
            'aussteller' => $text('aussteller', 200),
            'rechnungsnummer' => $text('rechnungsnummer', 60),
            'zahlungsreferenz' => $text('zahlungsreferenz', 140),
        ];

        $datum = $text('belegdatum', 20);
        if ($datum !== null && preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $datum, $t) === 1) {
            $datum = sprintf('%04d-%02d-%02d', $t[3], $t[2], $t[1]);
        }
        $heute = CarbonImmutable::parse($tag);
        if ($datum !== null && (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $datum, $t) !== 1 || ! checkdate((int) $t[2], (int) $t[3], (int) $t[1])
            || $datum < $heute->subYears(2)->toDateString() || $datum > $heute->addDays(7)->toDateString())) {
            $hinweise[] = 'Das gelesene Rechnungsdatum „'.$datum.'“ ist unwahrscheinlich, bitte am Beleg prüfen.';
            $datum = null;
        }
        $felder['belegdatum'] = $datum;

        $betrag = $text('betrag', 20);
        if ($betrag !== null) {
            $roherBetrag = $betrag;
            $betrag = str_replace(['€', 'EUR', ' '], '', $betrag);
            // „1.234,50“ und „1234,50“ → „1234.50“
            $betrag = str_contains($betrag, ',') ? str_replace(',', '.', str_replace('.', '', $betrag)) : $betrag;
            try {
                $cent = abs(Betrag::cent($betrag));
                $betrag = $cent === 0 ? null : Betrag::euro($cent);
            } catch (\InvalidArgumentException) {
                $hinweise[] = 'Den Betrag „'.$roherBetrag.'“ hat die KI nicht sicher gelesen, bitte am Beleg prüfen.';
                $betrag = null;
            }
        }
        $felder['betrag'] = $betrag;

        $iban = $text('iban', 42);
        if ($iban !== null) {
            $iban = Geldkonten::ibanOhneLeerzeichen($iban);
            if (! Geldkonten::ibanGueltig($iban)) {
                $hinweise[] = 'Die gelesene IBAN hat eine falsche Prüfziffer und wurde nicht übernommen. Bitte am Beleg vergleichen.';
                $iban = null;
            }
        }
        $felder['iban'] = $iban;

        return array_filter($felder, fn (?string $w): bool => $w !== null);
    }

    /**
     * @param  array<string, string>  $felder
     * @return array{id: int, quelle: string}|null
     */
    private function kategorieAusVorgeschichte(array $felder, string $tag): ?array
    {
        $id = $this->abgleich->kategorieAusVorgeschichte($felder['iban'] ?? null, $felder['aussteller'] ?? null, $tag);

        return $id === null ? null : ['id' => $id, 'quelle' => 'vorgeschichte'];
    }

    /**
     * Kategorien für Ausgaben (Rechnung, Quittung), die heute gelten.
     *
     * @return array<int, string> ID → Bezeichnung
     */
    public function kategorienFuer(string $tag): array
    {
        $auswahl = [];
        foreach ($this->kategorien->gueltigAm($tag) as $k) {
            if (in_array($k->richtung, [Richtung::Ausgabe->value, Richtung::Beides->value], true)) {
                $auswahl[(int) $k->id] = (string) $k->bezeichnung;
            }
        }

        return $auswahl;
    }

    /** @param  list<int>  $seiten */
    private function dran(int $versionId, array $seiten): bool
    {
        $vorhanden = DB::table('ki_vorschlag')->where('art', self::ART)->where('dokument_version_id', $versionId)
            ->whereRaw('seiten = ?::integer[]', ['{'.implode(',', $seiten).'}'])->first(['status', 'naechster_versuch', 'versuche']);
        if (! $vorhanden instanceof \stdClass) {
            return true;
        }

        return in_array($vorhanden->status, ['fehler', 'in_arbeit'], true) && (int) $vorhanden->versuche < self::HOECHSTZAHL_VERSUCHE
            && $vorhanden->naechster_versuch !== null && strtotime((string) $vorhanden->naechster_versuch) <= now()->getTimestamp();
    }

    /** @param  list<int>  $seiten */
    private function beginnen(int $versionId, array $seiten): int
    {
        return DB::transaction(function () use ($versionId, $seiten): int {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::System, 'KI-Vorschlag für den Beleg');
            $schluessel = '{'.implode(',', $seiten).'}';
            $vorhanden = DB::table('ki_vorschlag')->where('art', self::ART)->where('dokument_version_id', $versionId)->whereRaw('seiten = ?::integer[]', [$schluessel])
                ->lockForUpdate()->first(['id', 'versuche', 'status']);
            $werte = ['status' => 'in_arbeit', 'verfahren' => 'in Arbeit', 'naechster_versuch' => now()->addMinutes(30)->toIso8601String()];
            if ($vorhanden instanceof \stdClass) {
                DB::table('ki_vorschlag')->where('art', self::ART)->where('id', $vorhanden->id)
                    ->update($werte + ['versuche' => min(10, (int) $vorhanden->versuche + 1), 'fehler' => null, 'felder' => null]);

                return (int) $vorhanden->id;
            }

            return (int) DB::table('ki_vorschlag')->insertGetId($werte + ['art' => self::ART, 'dokument_version_id' => $versionId, 'seiten' => $schluessel]);
        });
    }

    /** @param  array<string, mixed>  $werte */
    private function abschliessen(int $vorschlagId, array $werte): void
    {
        DB::transaction(function () use ($vorschlagId, $werte): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::System, 'KI-Vorschlag für den Beleg');
            DB::table('ki_vorschlag')->where('art', self::ART)->where('id', $vorschlagId)->update($werte);
        });
    }

    /**
     * @return array{id: int, status: string, verfahren: string, fehler: ?string, felder: array<string, string>, quellen: array<string, string>, kategorie: ?array{id: int, quelle: string}, hinweise: list<string>, sicherheit: array<string, int>}
     */
    private static function gelesen(\stdClass $zeile): array
    {
        $daten = Vorschlagsfelder::lesen($zeile->felder === null ? null : (string) $zeile->felder);
        /** @var array<string, string> $felder */
        $felder = (array) ($daten['felder'] ?? []);
        /** @var array<string, string> $quellen */
        $quellen = (array) ($daten['quellen'] ?? []);
        /** @var array{id: int, quelle: string}|null $kategorie */
        $kategorie = is_array($daten['kategorie'] ?? null) ? $daten['kategorie'] : null;
        /** @var list<string> $hinweise */
        $hinweise = array_values((array) ($daten['hinweise'] ?? []));
        /** @var array<string, int> $sicherheit */
        $sicherheit = (array) ($daten['sicherheit'] ?? []);

        return [
            'id' => (int) $zeile->id,
            'status' => (string) $zeile->status,
            'verfahren' => (string) $zeile->verfahren,
            'fehler' => $zeile->fehler === null ? null : (string) $zeile->fehler,
            'felder' => $felder,
            'quellen' => $quellen,
            'kategorie' => $kategorie,
            'hinweise' => $hinweise,
            'sicherheit' => $sicherheit,
        ];
    }

    private static function vergleichbar(string $feld, mixed $wert): string
    {
        $text = trim((string) $wert);

        return match ($feld) {
            'iban' => Geldkonten::ibanOhneLeerzeichen($text),
            'betrag' => (static function (string $t): string {
                try {
                    return (string) abs(Betrag::cent(str_contains($t, ',') ? str_replace(',', '.', str_replace('.', '', $t)) : $t));
                } catch (\InvalidArgumentException) {
                    return $t;
                }
            })($text),
            default => mb_strtolower($text),
        };
    }
}
