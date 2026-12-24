<?php

declare(strict_types=1);

namespace App\Dokumente\Stapel;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingang\Eingangsleser;
use App\Dokumente\Eingang\KiLesungen;
use App\Dokumente\Erkennung\Erkennungsregeln;
use App\Dokumente\Erkennung\LernendeErkennung;
use App\Dokumente\Erkennung\Texterkenner;
use App\Dokumente\Erkennung\Texterkennung;
use App\Dokumente\Erkennung\Wortmerkmale;
use App\Kassenbuch\Erkennung\Erechnung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Einen Stapel (PDF mit mehreren Seiten) lesen und einen Vorschlag für die Aufteilung speichern
 * (Fachkonzept 11.7, 11.9 Stufe 1).
 *
 * Ablauf: Datei aus der Ablage in einen Arbeitsordner kopieren, alle Seiten als Bild ausgeben, je
 * Seite prüfen, ob sie praktisch leer ist, und den Titel bekannter Vordrucke lesen, danach nach den Regeln in
 * {@see Stapelplan} vorschlagen, wo Dokumente beginnen. Gespeichert wird nur der Vorschlag
 * (stapelanalyse_seite); Dokumente entstehen erst, wenn ein Mensch ihn übernimmt (I35).
 *
 * Seit „Eingang bearbeiten“ (21.11.2026) liest dieselbe Analyse jeden Eingang, nicht nur Stapel:
 *  - PDF: wie bisher Seite für Seite.
 *  - Bild (PNG, JPEG): eine Seite.
 *  - XML: eine Seite ohne Bild; ist es eine E-Rechnung (XRechnung, ZUGFeRD-XML), ist die Art „E-Rechnung“.
 * QR-Codes und Trennblätter liest sie seit 24.11.2026 nicht mehr („PDF visuell auftrennen“): Fundus druckt
 * keine, also trennten sie nie; geteilt wird von Hand an den Seitenkacheln.
 *
 * Auf Wunsch fragt sie für Seiten ohne erkannten Vordruck zusätzlich das lokale Sprachmodell
 * ({@see Seitenmodell}, Vereinsparameter dokumente.ki_eingang). Antwortet es nicht, bricht die Analyse ab, damit
 * die Eingangserkennung es später noch einmal versucht; nichts ist dann gespeichert.
 *
 * Ist Mistral gewählt, liest stattdessen das Bildmodell die Seitenbilder in einem Aufruf je Paket
 * ({@see Eingangsleser}, E-43): Teilung, Klasse, Titel und Felder je Schriftstück. Eine eigene Texterkennung und das
 * Seitenmodell entfallen dann; die Felder merkt sich {@see KiLesungen} für Belegvorschlag und Aufnahme.
 *
 * Tempo (26.11.2026: 23 Seiten brauchten 4½ Minuten): Die Seiten werden einmal gerastert, mit 300 dpi, wenn Text
 * gelesen wird, sonst mit 150 dpi, und zwar in mehreren Abschnitten gleichzeitig; die Texterkennung liest mehrere Seiten
 * gleichzeitig (Vereinsparameter dokumente.texterkennung_gleichzeitig). Vorher entstand jede Seite zweimal, und die
 * PDF wurde für jede Seite neu geöffnet. Den Fortschritt meldet die Analyse an den Aufrufer (Seite x von y).
 *
 * Lernende Erkennung (26.11.2026, klassisches ML): Aus dem gelesenen Text jeder Seite entstehen gehashte
 * Wortzähler ({@see Wortmerkmale}, gespeichert in stapelanalyse_merkmal); {@see LernendeErkennung} schlägt damit Klasse und
 * Seitengrenzen vor, gelernt aus den bisherigen Einordnungen. Seiten, die sie sicher genug einordnet, fragt das lokale
 * Sprachmodell nicht mehr. Mit Mistral liest Fundus die Seiten dafür zusätzlich mit Tesseract, solange die
 * Texterkennung beim Aufteilen eingeschaltet ist; das Bildmodell bleibt für Teilung und Klasse maßgeblich.
 *
 * Seite für Seite (26.11.2026): Die Seiten stehen schon da, bevor gelesen ist ({@see vorbereiten}, beim
 * Öffnen der Maske oder zu Beginn des Lesens), mit lesestand „wartet“. Das Lesen schreibt dann fort: nach dem Darstellen
 * (leer oder nicht, „bild“), nach der Texterkennung jeder Seite (Titel, „text“), nach lernender Erkennung und KI
 * („fertig“). Erst danach steht fertig_am, und erst dann lässt sich aufteilen. Seiten, an denen der Mensch Beginn oder
 * Weglassen schon selbst gesetzt hat (von_hand), behalten das; das Lesen ändert dort nur den Vorschlag daneben.
 *
 * Der Arbeitsordner enthält Bilder personenbezogener Dokumente: Er ist nur für den Besitzer lesbar
 * und wird in jedem Fall wieder gelöscht, auch bei einem Fehler.
 */
final class Stapelanalyse
{
    /** Auflösung der Seitenbilder: genug für die Leerseitenprüfung und das Bildmodell */
    private const int DPI = 150;

    /** Texterkennung braucht mehr Pixel (Tesseract empfiehlt 300 dpi); nur für Seiten mit Inhalt */
    private const int DPI_TEXT = 300;

    /** Schutz vor Dateien, die den Server minutenlang beschäftigen; ein Stapel von 200 Blatt ist ungewöhnlich groß */
    public const int HOECHSTZAHL_SEITEN = 200;

    /** Wie die Seite einer XML-E-Rechnung erkannt wurde (statt eines Stichworts einer Erkennungsregel) */
    public const string STICHWORT_ERECHNUNG = 'E-Rechnung (XML)';

    public function __construct(
        private readonly Pdfwerkzeug $pdf,
        private readonly Texterkenner $text,
        private readonly Erkennungsregeln $regeln,
        private readonly Vereinsparameter $parameter,
        private readonly Seitenmodell $seitenmodell,
        private readonly Eingangsleser $eingangsleser,
        private readonly KiLesungen $lesungen,
        private readonly LernendeErkennung $lernen,
    ) {}

    /** Vorgabe für gleichzeitig gelesene Seiten, falls der Parameter fehlt (Tests ohne Katalog) */
    private const int GLEICHZEITIG = 4;

    /** Dateiarten, die die Analyse lesen kann */
    public const array LESBAR = ['application/pdf', 'image/png', 'image/jpeg', 'application/xml', 'text/xml'];

    /** Fragt die Analyse das Sprachmodell, wenn man sie mit KI aufruft? */
    public function kiBereit(): bool
    {
        return $this->parameter->wert('dokumente.ki_eingang', now()->toDateString()) === true
            && ($this->eingangsleser->bereit() || $this->seitenmodell->eingerichtet());
    }

    /**
     * Die Seiten anlegen, bevor gelesen ist, damit „Eingang bearbeiten“ gleich die Kacheln zeigt (26.11.2026). Tut
     * nichts, wenn es die Analyse schon gibt. XML hat keine Seiten zum Ansehen und wird gleich ganz gelesen.
     *
     * @return int|null Zahl der Seiten; null bei XML oder einer Datei, die Fundus nicht lesen kann
     *
     * @throws \DomainException bei mehr als HOECHSTZAHL_SEITEN Seiten
     */
    public function vorbereiten(int $versionId): ?int
    {
        $version = DB::table('dokument_version')->where('id', $versionId)->first(['sha256', 'mime']);
        if (! $version instanceof \stdClass || ! in_array($version->mime, ['application/pdf', 'image/png', 'image/jpeg'], true)) {
            return null;
        }
        $vorhanden = DB::table('stapelanalyse')->where('dokument_version_id', $versionId)->value('seitenzahl');
        if ($vorhanden !== null) {
            return (int) $vorhanden;
        }
        $zahl = 1;
        if ($version->mime === 'application/pdf') {
            $datei = (string) tempnam(sys_get_temp_dir(), 'fundus-zaehlen');
            try {
                chmod($datei, 0600);
                Dokumente::ausDerAblageKopieren((string) $version->sha256, $datei);
                $zahl = $this->pdf->seitenzahl($datei);
            } finally {
                @unlink($datei);
            }
            self::nichtZuGross($zahl);
        }
        $this->anlegen($versionId, $zahl);

        return $zahl;
    }

    /**
     * @param  bool  $mitKi  das Sprachmodell nach Seitengrenzen und Art fragen (nur wenn {@see kiBereit()})
     * @param  (callable(int $fertig, int $gesamt, string $schritt): void)|null  $fortschritt  meldet, wie weit das Lesen ist
     * @return int Zahl der Seiten
     *
     * @throws \RuntimeException wenn ein Dienst (Texterkennung ausgenommen, Sprachmodell) nicht antwortet
     */
    public function analysieren(int $versionId, bool $mitKi = false, ?callable $fortschritt = null): int
    {
        $version = DB::table('dokument_version')->where('id', $versionId)->first();
        if (! $version instanceof \stdClass) {
            throw new \DomainException('Diese Dokumentversion gibt es nicht.');
        }
        if (! in_array($version->mime, self::LESBAR, true)) {
            throw new \DomainException('Diese Dateiart kann Fundus nicht lesen.');
        }
        if (DB::table('stapelanalyse')->where('dokument_version_id', $versionId)->whereNotNull('fertig_am')->exists()) {
            throw new \DomainException('Dieser Stapel ist schon erkannt.');
        }

        $heute = now()->toDateString();
        $textErkennen = $this->parameter->wert('dokumente.stapel_texterkennung', $heute) === true;
        $mitKi = $mitKi && $this->kiBereit();
        $melden = $fortschritt ?? static function (int $fertig, int $gesamt, string $schritt): void {};
        ['befunde' => $befunde, 'verfahren' => $verfahren, 'schriftstuecke' => $schriftstuecke, 'merkmale' => $merkmale]
            = $this->lesen($versionId, (string) $version->sha256, (string) $version->mime, $textErkennen, $mitKi, $melden);

        $befunde = array_values($befunde);
        $this->anlegen($versionId, count($befunde));
        DB::transaction(function () use ($versionId, $befunde, $verfahren, $schriftstuecke, $merkmale): void {
            $this->zwischenstand($versionId, $befunde, array_fill_keys(array_map(fn (Seitenbefund $b): int => $b->seite, $befunde), 'fertig'));
            // Lernmaterial: nur gehashte Wortzähler, kein Text (26.11.2026, Entscheidung). Ein abgebrochener
            // früherer Lauf kann Zeilen hinterlassen haben: erst löschen, nie umschreiben
            DB::table('stapelanalyse_merkmal')->where('dokument_version_id', $versionId)->delete();
            $kennung = Wortmerkmale::kennung();
            foreach ($merkmale as $seite => $faecher) {
                DB::table('stapelanalyse_merkmal')->insert([
                    'dokument_version_id' => $versionId,
                    'seite' => $seite,
                    'merkmale' => json_encode((object) $faecher, JSON_THROW_ON_ERROR),
                    'schluessel' => $kennung,
                ]);
            }
            if ($schriftstuecke !== null) {
                $this->lesungen->speichern($versionId, $schriftstuecke, $this->eingangsleser->verfahren());
            }
            DB::table('stapelanalyse')->where('dokument_version_id', $versionId)
                ->update(['verfahren' => $verfahren, 'seitenzahl' => count($befunde), 'fertig_am' => now()->toIso8601String()]);
        });

        return count($befunde);
    }

    /**
     * Analyse mit allen Seiten anlegen, noch ohne Vorschläge („wartet“). Gibt es sie schon (die Maske war schneller oder
     * ein früherer Lauf brach ab), bleibt sie, wie sie ist.
     */
    private function anlegen(int $versionId, int $zahl): void
    {
        if (DB::table('stapelanalyse')->where('dokument_version_id', $versionId)->exists()) {
            return;
        }
        $vorschlaege = $this->plan(array_map(fn (int $seite): Seitenbefund => new Seitenbefund($seite, false, null), range(1, max(1, $zahl))));
        DB::transaction(function () use ($versionId, $zahl, $vorschlaege): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Auth::check() ? Quelle::Verwaltung : Quelle::System, 'Stapel erkennen');
            // Maske und Hintergrund können gleichzeitig anlegen: wer zweiter ist, legt nichts an
            $neu = DB::table('stapelanalyse')->insertOrIgnore([
                'dokument_version_id' => $versionId,
                'seitenzahl' => max(1, $zahl),
                'verfahren' => 'wird gelesen',
                'analysiert_von' => Auth::id(),
            ]);
            if ($neu !== 1) {
                return;
            }
            foreach ($vorschlaege as $vorschlag) {
                DB::table('stapelanalyse_seite')->insert([
                    'dokument_version_id' => $versionId,
                    'seite' => $vorschlag->seite,
                    'rolle' => $vorschlag->rolle,
                    'beginnt_dokument' => $vorschlag->beginntDokument,
                    'ausgeschlossen' => $vorschlag->ausgeschlossen,
                    'beginnt_dokument_vorschlag' => $vorschlag->beginntDokument,
                    'ausgeschlossen_vorschlag' => $vorschlag->ausgeschlossen,
                    'lesestand' => 'wartet',
                ]);
            }
        });
    }

    /**
     * @param  list<Seitenbefund>  $befunde
     * @return list<Seitenvorschlag>
     */
    private function plan(array $befunde): array
    {
        $heute = now()->toDateString();

        return Stapelplan::vorschlag($befunde,
            $this->parameter->wert('dokumente.stapel_leerseiten_entfernen', $heute) === true,
            $this->parameter->wert('dokumente.stapel_seite_ohne_kennung', $heute) === 'neues Dokument beginnen');
    }

    /**
     * Den Stand des Lesens fortschreiben: Vorschläge aller Seiten neu berechnen und nur ändern, was sich geändert hat (das
     * Änderungsprotokoll bleibt klein). Beginn und Weglassen übernimmt eine Seite nur, wenn der Mensch sie nicht selbst
     * gesetzt hat (von_hand). Läuft in der Transaktion des Aufrufers oder in einer eigenen.
     *
     * @param  list<Seitenbefund>|array<int, Seitenbefund>  $befunde  alle Seiten, auch noch nicht gelesene
     * @param  array<int, 'wartet'|'bild'|'text'|'fertig'>  $lesestand  Seite => neuer Lesestand (nur diese Seiten bekommen einen)
     */
    private function zwischenstand(int $versionId, array $befunde, array $lesestand): void
    {
        $befunde = array_values($befunde);
        $vorschlaege = $this->plan($befunde);
        DB::transaction(function () use ($versionId, $befunde, $vorschlaege, $lesestand): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Auth::check() ? Quelle::Verwaltung : Quelle::System, 'Stapel lesen');
            // Gleiche Sperre wie beim Korrigieren in der Maske: nie gleichzeitig mit einer Änderung von Hand
            $analyse = DB::table('stapelanalyse')->where('dokument_version_id', $versionId)->lockForUpdate()->first(['uebernommen_am']);
            if (! $analyse instanceof \stdClass || $analyse->uebernommen_am !== null) {
                return;
            }
            $jetzt = DB::table('stapelanalyse_seite')->where('dokument_version_id', $versionId)->get()->keyBy('seite');
            foreach ($befunde as $i => $befund) {
                $zeile = $jetzt->get($befund->seite);
                if (! $zeile instanceof \stdClass) {
                    continue;
                }
                $vorschlag = $vorschlaege[$i];
                $werte = [
                    'rolle' => $vorschlag->rolle,
                    'dokumentklasse' => $befund->dokumentklasse,
                    'erkannt_stichwort' => $befund->textStichwort,
                    'beginnt_dokument_vorschlag' => $vorschlag->beginntDokument,
                    'ausgeschlossen_vorschlag' => $vorschlag->ausgeschlossen,
                    'ki_beginnt' => $befund->kiBeginnt,
                    'ki_dokumentklasse' => $befund->kiDokumentklasse,
                    'gelernt_dokumentklasse' => $befund->gelerntDokumentklasse,
                    'gelernt_sicherheit' => $befund->gelerntSicherheit,
                    'gelernt_beginnt' => $befund->gelerntBeginnt,
                ];
                if (! $zeile->von_hand) {
                    $werte['beginnt_dokument'] = $vorschlag->beginntDokument;
                    $werte['ausgeschlossen'] = $vorschlag->ausgeschlossen;
                }
                if (isset($lesestand[$befund->seite])) {
                    $werte['lesestand'] = $lesestand[$befund->seite];
                }
                $geaendert = array_filter($werte, fn (mixed $wert, string $spalte): bool => $wert !== self::alsWert($zeile->{$spalte}, $wert), ARRAY_FILTER_USE_BOTH);
                if ($geaendert !== []) {
                    DB::table('stapelanalyse_seite')->where('dokument_version_id', $versionId)->where('seite', $befund->seite)->update($geaendert);
                }
            }
        });
    }

    /** Spaltenwert aus der Datenbank im Typ des neuen Werts, für den Vergleich */
    private static function alsWert(mixed $alt, mixed $neu): mixed
    {
        if ($alt === null) {
            return null;
        }

        return match (true) {
            is_bool($neu) => (bool) $alt,
            is_int($neu) => (int) $alt,
            default => (string) $alt,
        };
    }

    private static function nichtZuGross(int $zahl): void
    {
        if ($zahl > self::HOECHSTZAHL_SEITEN) {
            throw new \DomainException('Der Stapel hat '.$zahl.' Seiten; mehr als '.self::HOECHSTZAHL_SEITEN.' erkennt Fundus nicht auf einmal. Bitte vorher teilen.');
        }
    }

    /**
     * Alle Seiten der Datei lesen und unterwegs den Stand je Seite fortschreiben.
     *
     * @param  callable(int, int, string): void  $melden
     * @return array{befunde: array<int, Seitenbefund>, verfahren: string, schriftstuecke: ?list<array{erste_seite: int, letzte_seite: int, dokumentklasse: ?string, titel: ?string, beleg: array<string, mixed>, aufnahme: array<string, mixed>}>, merkmale: array<int, array<int, int>>}
     */
    private function lesen(int $versionId, string $sha256, string $mime, bool $textErkennen, bool $mitKi, callable $melden): array
    {
        $ordner = sys_get_temp_dir().'/fundus-stapel-'.bin2hex(random_bytes(8));
        if (! mkdir($ordner, 0700) && ! is_dir($ordner)) {
            throw new \RuntimeException('Der Arbeitsordner lässt sich nicht anlegen.');
        }

        try {
            $datei = $ordner.'/eingang';
            Dokumente::ausDerAblageKopieren($sha256, $datei);

            if (in_array($mime, ['application/xml', 'text/xml'], true)) {
                return $this->xmlLesen($datei);
            }

            $heute = now()->toDateString();
            $gleichzeitig = max(1, min(16, (int) ($this->parameter->wert('dokumente.texterkennung_gleichzeitig', $heute) ?? self::GLEICHZEITIG)));
            $bildmodell = $mitKi && $this->eingangsleser->bereit();
            $lernen = $textErkennen && $this->lernen->eingeschaltet($heute);
            // Mit dem Bildmodell liest Mistral die Seiten selbst (E-43); die Erkennungsregeln entfallen dann wie bisher,
            // Tesseract liest nur für die lernende Erkennung
            $regelnAnwenden = $textErkennen && ! $bildmodell;
            $textLesen = $regelnAnwenden || $lernen || ($mitKi && ! $bildmodell);

            if ($mime === 'application/pdf') {
                $zahl = $this->pdf->seitenzahl($datei);
                self::nichtZuGross($zahl);
                // Übergroße Seiten (Plakat, Bauplan) mit Meldung statt Speicherüberlauf (Seitengroesse)
                $this->pdf->seitenPruefen($datei);
                $this->anlegen($versionId, $zahl);
                $melden(0, $zahl, 'Seiten darstellen');
                // Einmal rastern, in der Auflösung, die der anspruchsvollste Leser braucht (Texterkennung 300 dpi)
                $bilder = $this->pdf->seitenAlsBilder($datei, $ordner, $textLesen ? self::DPI_TEXT : self::DPI, $gleichzeitig);
                if (count($bilder) !== $zahl) {
                    throw new \RuntimeException('Nicht alle Seiten ließen sich darstellen.');
                }
            } else {
                // Ein Bild ist eine Seite; die Leerseitenprüfung liest PNG
                $this->anlegen($versionId, 1);
                $bilder = [1 => Seitengroesse::alsPng($datei, $ordner.'/seite-1.png')];
            }

            $befunde = [];
            $inhalt = [];
            $stand = [];
            foreach ($bilder as $seite => $bild) {
                $leer = Leerseite::ist($bild);
                $befunde[$seite] = new Seitenbefund($seite, $leer, null);
                // Eine leere Seite ist fertig gelesen; die anderen warten auf Text oder KI
                $stand[$seite] = $leer ? 'fertig' : 'bild';
                if (! $leer) {
                    $inhalt[$seite] = $bild;
                }
            }
            $weiter = $textLesen || $mitKi;
            $this->zwischenstand($versionId, $befunde, $weiter ? $stand : array_fill_keys(array_keys($stand), 'fertig'));

            // Texterkennung, mehrere Seiten gleichzeitig. Nur Seiten mit Inhalt. Jede Seite wird gleich weggeschrieben:
            // Titel nach den Erkennungsregeln, Lesestand „text“
            $texte = [];
            if ($textLesen && $inhalt !== []) {
                try {
                    $texte = Texterkennung::mehrere($this->text, $inhalt, $gleichzeitig,
                        function (int $fertig, int $gesamt, int $seite = 0, string $text = '') use (&$befunde, $regelnAnwenden, $versionId, $melden): void {
                            $melden($fertig, $gesamt, 'Texterkennung');
                            if ($seite === 0) {
                                return;
                            }
                            $treffer = $regelnAnwenden ? $this->regeln->treffer($text) : null;
                            if ($treffer !== null) {
                                $befunde[$seite] = new Seitenbefund($seite, false, $treffer->dokumentklasse, $treffer->stichwort);
                            }
                            $this->zwischenstand($versionId, $befunde, [$seite => 'text']);
                        });
                } catch (\RuntimeException $e) {
                    // Ohne Texterkennung bleibt der Stapel von Hand teilbar; die Analyse zeigt das als Verfahren „Leerseiten“
                    Log::warning('Texterkennung im Stapel nicht möglich: '.$e->getMessage());
                    $regelnAnwenden = $lernen = false;
                    $mitKi = $mitKi && $bildmodell;
                }
            }

            // Erkennungsregeln am Text (Titel bekannter Vordrucke); für Texterkenner, die keine Seite melden, hier noch einmal
            if ($regelnAnwenden) {
                foreach ($texte as $seite => $text) {
                    $treffer = $this->regeln->treffer($text);
                    if ($treffer !== null) {
                        $befunde[$seite] = new Seitenbefund($seite, false, $treffer->dokumentklasse, $treffer->stichwort);
                    }
                }
            }

            // Lernende Erkennung: Merkmale je Seite, Vorschläge aus den bisherigen Einordnungen
            $merkmale = [];
            if ($lernen) {
                foreach ($texte as $seite => $text) {
                    $merkmale[$seite] = Wortmerkmale::aus($text);
                }
                $melden(0, 1, 'Lernende Erkennung');
                foreach ($this->lernen->vorschlagen($merkmale, $heute) as $seite => $v) {
                    $befunde[$seite] = $befunde[$seite]->mitGelernt($v['klasse'], $v['sicherheit'], $v['beginnt']);
                }
                $befunde = self::wechselBeginnt($befunde);
                $merkmale = array_filter($merkmale, fn (array $m): bool => $m !== []);
            }
            // Ohne KI ist jede Seite jetzt fertig; mit KI zeigt sie schon Titel und Gelerntes, die Klasse der KI kommt noch
            $this->zwischenstand($versionId, $befunde, $mitKi ? array_fill_keys(array_keys($inhalt), 'text') : array_fill_keys(array_keys($befunde), 'fertig'));

            // Die lernende Erkennung steht nicht im Verfahren: ihre Vorschläge zeigen die Spalten gelernt_* je Seite
            $verfahren = $texte !== [] && ! $bildmodell ? 'Leerseiten + Text' : 'Leerseiten';
            $schriftstuecke = null;

            if ($bildmodell && $mitKi) {
                ['befunde' => $befunde, 'schriftstuecke' => $schriftstuecke] = $this->mitBildmodell($befunde, $inhalt, $melden);
                if ($inhalt !== []) {
                    $verfahren .= ' + '.$this->eingangsleser->verfahren();
                }
            } elseif ($mitKi) {
                // Das lokale Sprachmodell fragt nur, was weder Regel noch lernende Erkennung sicher eingeordnet haben
                $offen = array_filter($texte, fn (string $text, int $seite): bool => $befunde[$seite]->textStichwort === null
                    && $befunde[$seite]->gelerntDokumentklasse === null, ARRAY_FILTER_USE_BOTH);
                if ($offen !== []) {
                    $befunde = $this->mitHinweisen($befunde, $offen, $melden);
                    $verfahren .= ' + '.$this->seitenmodell->verfahren();
                }
            }

            return ['befunde' => $befunde, 'verfahren' => $verfahren, 'schriftstuecke' => $schriftstuecke, 'merkmale' => $merkmale];
        } finally {
            File::deleteDirectory($ordner);
        }
    }

    /**
     * Wechselt die gelernte Klasse von einer Seite mit Inhalt zur nächsten, beginnt dort ein neues Schriftstück, auch wenn
     * die lernende Erkennung den Beginn selbst nicht sicher genug weiß. Die erste Seite beginnt immer.
     *
     * @param  array<int, Seitenbefund>  $befunde
     * @return array<int, Seitenbefund>
     */
    private static function wechselBeginnt(array $befunde): array
    {
        $vorige = null;
        foreach ($befunde as $seite => $befund) {
            if ($befund->leer) {
                continue;
            }
            $klasse = $befund->gelerntDokumentklasse;
            $beginnt = $befund->gelerntBeginnt;
            if ($vorige === null) {
                $beginnt = $klasse !== null || $beginnt !== null ? true : null;
            } elseif ($beginnt === null && $klasse !== null && $vorige !== $klasse) {
                $beginnt = true;
            }
            if ($beginnt !== $befund->gelerntBeginnt) {
                $befunde[$seite] = $befund->mitGelernt($klasse, $befund->gelerntSicherheit, $beginnt);
            }
            $vorige = $klasse ?? $vorige;
        }

        return $befunde;
    }

    /**
     * Mit dem Bildmodell (E-43): alle Seiten mit Inhalt in einem Aufruf je Paket an Mistral. Antwortet Mistral nicht,
     * bricht die Analyse ab (wie beim Seitenmodell): die Eingangserkennung versucht es später noch einmal.
     *
     * @param  array<int, Seitenbefund>  $befunde
     * @param  array<int, string>  $inhalt  Seite => Bild, ohne Leerseiten
     * @param  callable(int, int, string): void  $melden
     * @return array{befunde: array<int, Seitenbefund>, schriftstuecke: list<array{erste_seite: int, letzte_seite: int, dokumentklasse: ?string, titel: ?string, beleg: array<string, mixed>, aufnahme: array<string, mixed>}>}
     */
    private function mitBildmodell(array $befunde, array $inhalt, callable $melden): array
    {
        if ($inhalt === []) {
            return ['befunde' => $befunde, 'schriftstuecke' => []];
        }

        $schriftstuecke = $this->eingangsleser->schriftstuecke($inhalt, fortschritt: fn (int $fertig, int $gesamt) => $melden($fertig, $gesamt, 'Bildmodell'));
        $erste = array_column($schriftstuecke, null, 'erste_seite');
        foreach ($befunde as $seite => $befund) {
            if (! isset($inhalt[$seite])) {
                continue;
            }
            foreach ($schriftstuecke as $s) {
                if ($seite >= $s['erste_seite'] && $seite <= $s['letzte_seite']) {
                    // Die erste Seite beginnt immer ein Schriftstück, auch wenn das Modell anderes meint
                    $befunde[$seite] = $befund->mitKi($seite === 1 || isset($erste[$seite]), $s['dokumentklasse']);
                    break;
                }
            }
        }

        return ['befunde' => $befunde, 'schriftstuecke' => $schriftstuecke];
    }

    /**
     * Hinweise des Sprachmodells an die Befunde hängen. Die erste Seite beginnt immer ein Schriftstück, auch wenn das
     * Modell anderes meint.
     *
     * @param  array<int, Seitenbefund>  $befunde
     * @param  array<int, string>  $texte
     * @param  callable(int, int, string): void  $melden
     * @return array<int, Seitenbefund>
     */
    private function mitHinweisen(array $befunde, array $texte, callable $melden): array
    {
        $arten = DB::table('dokumentklasse')->where('aktiv', true)->orderBy('bezeichnung')->pluck('bezeichnung', 'schluessel')->all();
        $hinweise = $this->seitenmodell->hinweise($texte, $arten, fn (int $fertig, int $gesamt) => $melden($fertig, $gesamt, 'Sprachmodell'));

        foreach ($hinweise as $seite => $hinweis) {
            if (isset($befunde[$seite])) {
                $befunde[$seite] = $befunde[$seite]->mitKi($seite === 1 ? true : $hinweis['beginnt'], $hinweis['art']);
            }
        }

        return $befunde;
    }

    /**
     * Eine XML-Datei ist eine Seite ohne Bild. Eine lesbare E-Rechnung bekommt die Art „E-Rechnung“ (10.6.1 Stufe 1).
     *
     * @return array{befunde: list<Seitenbefund>, verfahren: string, schriftstuecke: null, merkmale: array{}}
     */
    private function xmlLesen(string $datei): array
    {
        $rechnung = Erechnung::lesen((string) file_get_contents($datei));
        $art = $rechnung !== null && DB::table('dokumentklasse')->where('schluessel', 'e_rechnung')->where('aktiv', true)->exists() ? 'e_rechnung' : null;

        return [
            'befunde' => [new Seitenbefund(1, false, $art, $art !== null ? self::STICHWORT_ERECHNUNG : null)],
            'verfahren' => 'XML',
            'schriftstuecke' => null,
            'merkmale' => [],
        ];
    }
}
