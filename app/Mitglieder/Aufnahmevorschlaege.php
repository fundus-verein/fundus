<?php

declare(strict_types=1);

namespace App\Mitglieder;

use App\Adressen\Abgleichergebnis;
use App\Adressen\Adressabgleich;
use App\Adressen\Adressverzeichnis;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingang\Eingangsleser;
use App\Dokumente\Eingang\KiAuftraege;
use App\Dokumente\Eingang\KiLesungen;
use App\Dokumente\Erkennung\Feldantwort;
use App\Dokumente\Erkennung\KiDienststand;
use App\Dokumente\Erkennung\MistralTexterkenner;
use App\Dokumente\Erkennung\Sprachmodell;
use App\Dokumente\Erkennung\Texterkenner;
use App\Dokumente\Erkennung\Vorschlagsfelder;
use App\Dokumente\Stapel\Pdfwerkzeug;
use App\Dokumente\Stapel\Seitengroesse;
use App\Dokumente\Stapel\UebergrosseSeite;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Tabellenformat\KassenbuchTabelleLesen;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * KI-Vorbelegung der Aufnahmemaske aus einer gescannten Beitrittserklärung (Fachkonzept 6.2, 11.9 Stufe 3,
 * E-15; 21.11.2026: Qwen3 4B lokal mit Ollama, im Hintergrund gleich nach dem Ablegen).
 *
 * Ablauf je Dokumentversion:
 *   1. Texterkennung auf den ersten Seiten, Seite für Seite: Tesseract auf dem eigenen Server (Vorgabe) oder, wenn der
 *      Verein es einstellt, Mistral OCR in der EU (Vereinsparameter dokumente.ki_ocr_dienst, E-41). Antwortet Mistral
 *      nicht, liest Tesseract das Dokument; der Vorschlag nennt, womit gelesen wurde.
 *   2. das Sprachmodell füllt ein festes JSON-Schema mit den Feldern der Aufnahmemaske
 *   2a. fehlt die Anrede, leitet das Modell sie aus dem Vornamen ab (Vereinsparameter dokumente.ki_anrede), als
 *      markierter Vorschlag mit Hinweis
 *   3. Fundus prüft selbst, ohne KI: Datumsangaben, PLZ, E-Mail-Adresse, IBAN-Prüfziffer, BIC, Mindestbeitrag und
 *      die Anschrift gegen das Adressverzeichnis. Was nicht passt, wird verworfen oder als Hinweis markiert.
 *   4. der Vorschlag wird in ki_vorschlag gespeichert (Felder nicht im Änderungsprotokoll); ein Mensch öffnet ihn in der Aufnahmemaske, prüft und speichert
 *
 * Der Vorschlag ändert nie selbst Fachdaten (I35). Die IBAN bleibt lesbar (21.11.2026): Das Modell läuft
 * auf dem eigenen Server, und wer die Maske mit Konto öffnet, darf Bankdaten ohnehin sehen. Der gelesene Text wird
 * nicht gespeichert.
 */
final class Aufnahmevorschlaege
{
    /** Dokumentklasse, aus der vorgeschlagen wird */
    public const string DOKUMENTKLASSE = 'beitrittserklaerung';

    /** Art in der gemeinsamen Tabelle ki_vorschlag (Aufnahme- und Belegvorschläge) */
    public const string ART = 'aufnahme';

    /** Wert des Vereinsparameters dokumente.ki_ocr_dienst */
    public const string OCR_MISTRAL = 'Mistral OCR (EU-Dienst)';

    /** Eine Beitrittserklärung hat ein bis zwei Seiten; mehr lesen kostet nur Zeit */
    private const int SEITEN = 3;

    /** Tesseract empfiehlt 300 dpi */
    private const int DPI = 300;

    /** Für das Bildmodell reichen 150 dpi; der Bildleser verkleinert ohnehin auf 1.600 Pixel */
    private const int DPI_BILD = 150;

    /** Nach so vielen Fehlversuchen bleibt es beim Fehler; die Maske lässt sich trotzdem öffnen */
    public const int HOECHSTZAHL_VERSUCHE = 5;

    /** Felder des Vorschlags mit Feldnamen der Aufnahmemaske; Anschrift steht darin unter „anschrift“ */
    public const array PERSON = ['anrede', 'titel', 'vorname', 'nachname', 'geburtsdatum', 'email', 'telefon'];

    public const array ANSCHRIFT = ['strasse', 'hausnummer', 'adresszusatz', 'plz', 'ort', 'land'];

    public const array BEITRAG = ['ab', 'jahresbetrag', 'zahlweise'];

    /** Konto und Mandat: nur für Personen mit Recht auf Bankdaten (Aufnahmedialog) */
    public const array BANK = ['iban', 'bic', 'kontoinhaber', 'erteilt_am'];

    /**
     * Anweisung an das Modell. Bewusst schlicht und deutsch: Ein kleines Modell hält sich an kurze, klare Regeln
     * besser als an lange. Das Schema legt die Form fest; hier steht nur, was in die Felder gehört.
     */
    private const string ANWEISUNG = <<<'TXT'
        Du liest den per Texterkennung gelesenen Text einer Beitrittserklärung zu einem Verein und überträgst die Angaben
        der neuen Person in die Felder. Regeln:
        - Übernimm nur, was im Text steht. Erfinde nichts. Fehlt eine Angabe oder ist sie unleserlich, lass das Feld leer ("").
        - Die Angaben des Vereins selbst (Vereinsname, Vereinsanschrift, Bankverbindung des Vereins, Gläubiger-ID) gehören nicht in die Felder.
        - Datumsangaben im Format JJJJ-MM-TT.
        - anrede ist "Frau", "Herr" oder "Person" (wenn ein anderes Geschlecht angekreuzt ist), sonst leer.
        - land als zweistelliger Ländercode, z. B. "DE".
        - ab ist das gewünschte Eintrittsdatum. jahresbetrag ist der Beitrag je Jahr in Euro mit Komma, z. B. "24,00".
        - zahlweise ist "lastschrift", wenn ein SEPA-Lastschriftmandat erteilt ist, "ueberweisung" bei Überweisung, sonst leer.
        - iban genau so, wie sie im Text steht. kontoinhaber nur, wenn ein anderer Name als die Person angegeben ist.
        - erteilt_am ist das Datum der Unterschrift unter dem Mandat.
        TXT;

    public function __construct(
        private readonly Sprachmodell $modell,
        private readonly Texterkenner $text,
        private readonly MistralTexterkenner $mistral,
        private readonly Anredevorschlag $anrede,
        private readonly Pdfwerkzeug $pdf,
        private readonly Vereinsparameter $parameter,
    ) {}

    /** Ist die Vorbelegung eingeschaltet und ein Modell eingerichtet? */
    public function bereit(string $tag): bool
    {
        return $this->modell->eingerichtet() && $this->parameter->wert('dokumente.ki_vorbelegung', $tag) === true;
    }

    /**
     * Versionen, die jetzt dran sind: jeweils die letzte Version einer Beitrittserklärung, für die es noch keinen
     * Vorschlag gibt, oder deren letzter Versuch fehlschlug und wieder fällig ist. Älteste zuerst.
     *
     * Nur Dokumente, die noch keiner Person zugeordnet sind: Eine schon zugeordnete Erklärung braucht keine
     * Vorbelegung mehr (z. B. alte Erklärungen aus dem Altdatenimport).
     *
     * @return list<int>
     */
    public function faellige(int $anzahl = 5): array
    {
        $ids = DB::table('dokument as d')
            ->join('dokument_version as v', 'v.dokument_id', '=', 'd.id')
            ->leftJoin('ki_vorschlag as a', fn ($join) => $join->on('a.dokument_version_id', '=', 'v.id')->where('a.art', self::ART))
            ->where('d.dokumentklasse', self::DOKUMENTKLASSE)
            ->whereRaw('v.nummer = (select max(nummer) from dokument_version where dokument_id = d.id)')
            ->whereNotExists(fn ($q) => $q->from('dokument_bezug as b')->whereColumn('b.dokument_id', 'd.id'))
            ->where(fn ($q) => $q->whereNull('a.id')
                ->orWhere(fn ($q) => $q->whereIn('a.status', ['fehler', 'in_arbeit'])->where('a.naechster_versuch', '<=', now())
                    ->where('a.versuche', '<', self::HOECHSTZAHL_VERSUCHE)))
            ->orderBy('v.id')->limit($anzahl)
            ->pluck('v.id')->all();

        return array_values(array_map(fn (mixed $id): int => (int) $id, $ids));
    }

    /**
     * Fällige Beitrittserklärungen auslesen (Zeitplan, jede Minute).
     *
     * @return int Zahl der bearbeiteten Versionen
     */
    public function abarbeiten(int $anzahl = 5): int
    {
        if (! $this->bereit(now()->toDateString())) {
            return 0;
        }
        $versionen = $this->faellige($anzahl);
        // Jeder Lauf als KI-Auftrag, damit die Dokumentliste „läuft“ zeigt (23.11.2026)
        $auftraege = app(KiAuftraege::class);
        $auftraege->aufraeumen();
        foreach ($versionen as $versionId) {
            $auftraege->zeitplan($versionId, fn () => $this->erstellen($versionId));
        }

        return count($versionen);
    }

    /**
     * Eine Version auslesen und den Vorschlag speichern. Scheitert etwas (Modell antwortet nicht, Datei
     * unlesbar), steht der Fehler am Vorschlag, und ein späterer Lauf versucht es wieder.
     *
     * Vorrang hat, was das Bildmodell schon im Eingang gelesen hat (E-43, kein zweiter Aufruf). Sonst liest es mit
     * Mistral die Seitenbilder jetzt; ohne Mistral Texterkennung und Sprachmodell wie bisher.
     *
     * @param  bool  $frisch  neu lesen, auch wenn die Lesung aus dem Eingang vorliegt („Mit KI auslesen“)
     */
    public function erstellen(int $versionId, bool $frisch = false): void
    {
        $tag = now()->toDateString();
        $lesung = $frisch ? null : app(KiLesungen::class)->zuVersion($versionId);
        $lesung = $lesung !== null && $lesung['aufnahme'] !== [] ? $lesung : null;
        $bildleser = app(Eingangsleser::class);
        $mitBild = $lesung === null && $bildleser->bereitFuerEinzelne($tag);
        $ocr = $this->texterkennung($tag);
        $vorschlagId = $this->beginnen($versionId, match (true) {
            $lesung !== null => $lesung['verfahren'].' (Eingang)',
            $mitBild => $bildleser->verfahren(),
            default => $ocr[1].'+'.$this->modell->verfahren(),
        });
        $start = hrtime(true);
        try {
            if ($lesung !== null) {
                $antwort = $lesung['aufnahme'];
                $verfahren = $lesung['verfahren'].' (Eingang)';
            } elseif ($mitBild) {
                try {
                    $antwort = $this->mitSeitenbildern($versionId, self::DPI_BILD, fn (array $bilder): array => $bildleser->einzeln($bilder, $tag))['aufnahme'];
                    $verfahren = $bildleser->verfahren();
                } catch (\RuntimeException $e) {
                    // Mistral antwortet nicht: lokal lesen (Tesseract), damit der Vorschlag nicht ausbleibt; ohne lokales
                    // Sprachmodell scheitert auch das, und ein späterer Lauf versucht es wieder
                    KiDienststand::rueckfallMerken('Tesseract statt Mistral-Bildmodell (Aufnahme)', $e->getMessage());
                    $antwort = $this->modell->auslesen(self::anweisung(), $this->lesen($versionId, $this->text), self::schema());
                    $verfahren = 'tesseract+'.$this->modell->verfahren();
                }
            } else {
                try {
                    $text = $this->lesen($versionId, $ocr[0]);
                } catch (\RuntimeException|\DomainException $e) {
                    if ($ocr[1] !== 'mistral-ocr') {
                        throw $e;
                    }
                    // Der externe Dienst ist ausgefallen oder hat nichts gelesen: lokal weiter, damit der Vorschlag nicht ausbleibt
                    Log::warning('Mistral OCR für Dokumentversion '.$versionId.' nicht möglich, Tesseract springt ein: '.$e->getMessage());
                    $ocr = [$this->text, 'tesseract'];
                    $text = $this->lesen($versionId, $ocr[0]);
                }
                $antwort = $this->modell->auslesen(self::anweisung(), $text, self::schema());
                $verfahren = $ocr[1].'+'.$this->modell->verfahren();
            }
            [$felder, $hinweise] = $this->pruefen(Feldantwort::werte($antwort), $tag);
            $sicherheit = self::sicherheitFuer($felder, Feldantwort::sicherheit($antwort));
            [$felder, $hinweise] = $this->anredeErgaenzen($felder, $hinweise, $tag);
            $this->abschliessen($vorschlagId, [
                'status' => 'fertig',
                'verfahren' => $verfahren,
                // Klartext (E-43): dieselben Angaben stehen ohnehin unverschlüsselt im Scan
                'felder' => Vorschlagsfelder::schreiben(['felder' => $felder, 'hinweise' => $hinweise, 'sicherheit' => $sicherheit]),
                'fehler' => null,
                'naechster_versuch' => null,
                'dauer_ms' => intdiv(hrtime(true) - $start, 1_000_000),
            ]);
        } catch (\RuntimeException|\DomainException $e) {
            Log::warning('KI-Vorbelegung für Dokumentversion '.$versionId.' nicht möglich: '.$e->getMessage());
            $versuche = (int) DB::table('ki_vorschlag')->where('art', self::ART)->where('id', $vorschlagId)->value('versuche');
            $this->abschliessen($vorschlagId, [
                'status' => 'fehler',
                'felder' => null,
                'fehler' => mb_substr($e->getMessage(), 0, 500),
                // 10, 20, 40, 80 Minuten: Ein ausgefallener Dienst bekommt Zeit, ein dauerhafter Fehler kostet wenig.
                // Eine übergroße Seite bleibt übergroß: kein neuer Versuch
                'naechster_versuch' => $e instanceof UebergrosseSeite ? null : now()->addMinutes(10 * 2 ** max(0, $versuche - 1)),
                'dauer_ms' => intdiv(hrtime(true) - $start, 1_000_000),
            ]);
        }
    }

    /**
     * Womit die Seiten gelesen werden: Tesseract, oder Mistral OCR, wenn der Verein es eingestellt hat und ein
     * Schlüssel da ist. Ohne Schlüssel bleibt es bei Tesseract, nie umgekehrt: Seiten verlassen den Server nur mit
     * ausdrücklicher Einstellung UND eingerichtetem Dienst (E-41).
     *
     * @return array{0: Texterkenner, 1: string} Erkenner und Name für den Nachweis am Vorschlag
     */
    private function texterkennung(string $tag): array
    {
        if ($this->parameter->wert('dokumente.ki_ocr_dienst', $tag) === self::OCR_MISTRAL) {
            if ($this->mistral->eingerichtet()) {
                return [$this->mistral, 'mistral-ocr'];
            }
            Log::warning('Mistral OCR ist eingestellt, aber MISTRAL_API_KEY fehlt: die Seiten werden lokal gelesen.');
        }

        return [$this->text, 'tesseract'];
    }

    /**
     * Fehlt die Anrede, leitet das Sprachmodell sie aus dem Vornamen ab (Vereinsparameter dokumente.ki_anrede). Das ist
     * ein Vorschlag wie die übrigen Felder; der Hinweis sagt, dass sie nicht im Scan stand. Antwortet das Modell hier
     * nicht, bleibt der übrige Vorschlag bestehen.
     *
     * @param  array<string, mixed>  $felder
     * @param  list<string>  $hinweise
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function anredeErgaenzen(array $felder, array $hinweise, string $tag): array
    {
        $vorname = $felder['vorname'] ?? null;
        if (isset($felder['anrede']) || ! is_string($vorname) || $this->parameter->wert('dokumente.ki_anrede', $tag) !== true) {
            return [$felder, $hinweise];
        }
        try {
            $anrede = $this->anrede->vorschlagen($vorname);
        } catch (\RuntimeException $e) {
            Log::warning('KI-Anrede nicht möglich: '.$e->getMessage());

            return [$felder, $hinweise];
        }
        if ($anrede !== null) {
            $felder['anrede'] = $anrede;
            $hinweise[] = 'Die Anrede „'.$anrede.'“ stand nicht auf dem Scan, sie ist aus dem Vornamen abgeleitet: bitte bestätigen.';
        }

        return [$felder, $hinweise];
    }

    /**
     * Der Vorschlag zur letzten Version eines Dokuments, für die Aufnahmemaske.
     *
     * @param  bool  $mitBank  Konto und Mandat mitgeben; ohne Recht auf Bankdaten fehlen sie ganz, damit die IBAN nicht
     *                         einmal unsichtbar im Formular steht
     * @return array{id: int, status: string, verfahren: string, fehler: ?string, felder: array<string, mixed>, hinweise: list<string>, sicherheit: array<string, int>}|null
     */
    public function zumDokument(int $dokumentId, bool $mitBank): ?array
    {
        $zeile = DB::table('ki_vorschlag as a')->where('a.art', self::ART)->join('dokument_version as v', 'v.id', '=', 'a.dokument_version_id')
            ->where('v.dokument_id', $dokumentId)
            ->whereRaw('v.nummer = (select max(nummer) from dokument_version where dokument_id = v.dokument_id)')
            ->first(['a.id', 'a.status', 'a.verfahren', 'a.fehler', 'a.felder', 'a.ergebnis']);
        if (! $zeile instanceof \stdClass || $zeile->ergebnis !== null) {
            return null;
        }
        $inhalt = Vorschlagsfelder::lesen($zeile->felder === null ? null : (string) $zeile->felder);
        /** @var array<string, mixed> $felder */
        $felder = (array) ($inhalt['felder'] ?? []);
        /** @var list<string> $hinweise */
        $hinweise = array_values(array_map('strval', (array) ($inhalt['hinweise'] ?? [])));
        if (! $mitBank) {
            $felder = array_diff_key($felder, array_flip(self::BANK));
            $hinweise = array_values(array_filter($hinweise, fn (string $h): bool => ! str_starts_with($h, 'Konto:')));
        }

        /** @var array<string, int> $sicherheit */
        $sicherheit = array_map('intval', (array) ($inhalt['sicherheit'] ?? []));

        return ['id' => (int) $zeile->id, 'status' => (string) $zeile->status, 'verfahren' => (string) $zeile->verfahren,
            'fehler' => $zeile->fehler === null ? null : (string) $zeile->fehler, 'felder' => $felder, 'hinweise' => $hinweise, 'sicherheit' => $sicherheit];
    }

    /**
     * Ergebnis vermerken, sobald die Aufnahme gespeichert ist (in deren Transaktion): übernommen oder geändert und
     * welche Felder anders gespeichert wurden. Die vorgeschlagenen Werte werden dabei geleert; sie stehen jetzt in
     * den Stammdaten.
     *
     * @param  array<string, mixed>  $gespeichert  die Werte, wie die Maske sie gespeichert hat (Feldnamen der Maske)
     */
    public function ergebnisVermerken(int $vorschlagId, array $gespeichert, int $partnerId): void
    {
        $zeile = DB::table('ki_vorschlag')->where('art', self::ART)->where('id', $vorschlagId)->lockForUpdate()->first(['felder', 'status', 'ergebnis']);
        if (! $zeile instanceof \stdClass || $zeile->status !== 'fertig' || $zeile->ergebnis !== null || $zeile->felder === null) {
            return;
        }
        $vorschlag = self::flach((array) (Vorschlagsfelder::lesen((string) $zeile->felder)['felder'] ?? []));
        $gespeichert = self::flach($gespeichert);
        $geaendert = [];
        foreach ($vorschlag as $feld => $wert) {
            if (self::vergleichbar($feld, $wert) !== self::vergleichbar($feld, $gespeichert[$feld] ?? null)) {
                $geaendert[] = $feld;
            }
        }

        Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'KI-Vorschlag für die Aufnahme genutzt');
        DB::table('ki_vorschlag')->where('art', self::ART)->where('id', $vorschlagId)->update([
            'ergebnis' => $geaendert === [] ? 'uebernommen' : 'geaendert',
            'geaenderte_felder' => '{'.implode(',', $geaendert).'}',
            'partner_id' => $partnerId,
            'felder' => null,
        ]);
    }

    /**
     * Trefferquote (11.9 „Nachvollziehbar“): wie oft ein Vorschlag unverändert übernommen wurde.
     *
     * @return array{uebernommen: int, geaendert: int, offen: int, fehler: int}
     */
    public function trefferquote(): array
    {
        $zahlen = DB::table('ki_vorschlag')->where('art', self::ART)->selectRaw("count(*) filter (where ergebnis = 'uebernommen') as uebernommen,
            count(*) filter (where ergebnis = 'geaendert') as geaendert,
            count(*) filter (where ergebnis is null and status = 'fertig') as offen,
            count(*) filter (where status = 'fehler') as fehler")->first();

        return ['uebernommen' => (int) ($zahlen->uebernommen ?? 0), 'geaendert' => (int) ($zahlen->geaendert ?? 0),
            'offen' => (int) ($zahlen->offen ?? 0), 'fehler' => (int) ($zahlen->fehler ?? 0)];
    }

    /**
     * JSON-Schema der Antwort. Alle Felder Pflicht und Text: Ein kleines Modell lässt mit "" sicherer etwas leer als mit
     * null, und die Prüfung danach macht aus Text ohnehin erst Datum, Betrag und IBAN.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        $felder = array_fill_keys(self::FELDER, ['type' => 'string']);
        $felder['anrede'] = ['type' => 'string', 'enum' => ['Frau', 'Herr', 'Person', '']];
        $felder['zahlweise'] = ['type' => 'string', 'enum' => ['lastschrift', 'ueberweisung', '']];

        // Je Feld Wert und Sicherheit in Prozent (23.11.2026)
        return Feldantwort::schema($felder);
    }

    /** Alle Felder, nach denen das Modell gefragt wird, in dieser Reihenfolge */
    public const array FELDER = [...self::PERSON, ...self::ANSCHRIFT, ...self::BEITRAG, ...self::BANK];

    /** Anweisung mit der wörtlichen Antwortstruktur (23.11.2026) */
    public static function anweisung(): string
    {
        return self::ANWEISUNG."\n".Feldantwort::struktur(self::FELDER);
    }

    /**
     * Sicherheit je Feld mit den Schlüsseln der Maske (Anschrift als „anschrift.ort“), nur für Felder im Vorschlag.
     *
     * @param  array<string, mixed>  $felder  geprüfte Felder (pruefen())
     * @param  array<string, int>  $sicherheit  Sicherheit je gefragtem Feld
     * @return array<string, int>
     */
    private static function sicherheitFuer(array $felder, array $sicherheit): array
    {
        $ergebnis = [];
        foreach ($sicherheit as $feld => $prozent) {
            if (in_array($feld, self::ANSCHRIFT, true) && isset($felder['anschrift'][$feld])) {
                $ergebnis['anschrift.'.$feld] = $prozent;
            } elseif (array_key_exists($feld, $felder)) {
                $ergebnis[$feld] = $prozent;
            }
        }

        return $ergebnis;
    }

    /**
     * Antwort des Modells prüfen und in die Form der Aufnahmemaske bringen. Leere Felder fallen weg.
     *
     * @param  array<string, mixed>  $roh
     * @return array{0: array<string, mixed>, 1: list<string>} Felder und Hinweise für den Menschen
     */
    public function pruefen(array $roh, string $tag): array
    {
        $text = fn (string $feld, int $laenge): ?string => is_string($roh[$feld] ?? null) && trim($roh[$feld]) !== ''
            ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $roh[$feld])), 0, $laenge) : null;
        $hinweise = [];
        $felder = [];

        // Person
        $anrede = $text('anrede', 10);
        $felder['anrede'] = in_array($anrede, ['Frau', 'Herr', 'Person'], true) ? $anrede : null;
        $felder['titel'] = $text('titel', 50);
        $felder['vorname'] = $text('vorname', 100);
        $felder['nachname'] = $text('nachname', 100);
        $felder['geburtsdatum'] = $this->datum($text('geburtsdatum', 20), '1900-01-01', $tag, 'Geburtsdatum', $hinweise);
        $email = $text('email', 320);
        if ($email !== null) {
            $email = str_replace(' ', '', $email);
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $hinweise[] = 'E-Mail-Adresse nicht sicher gelesen („'.$email.'“), bitte am Scan prüfen.';
                $email = null;
            }
        }
        $felder['email'] = $email;
        $felder['telefon'] = $text('telefon', 50);

        // Anschrift
        $land = strtoupper((string) $text('land', 2));
        $anschrift = [
            'strasse' => $text('strasse', 200), 'hausnummer' => $text('hausnummer', 20), 'adresszusatz' => $text('adresszusatz', 200),
            'plz' => $text('plz', 10), 'ort' => $text('ort', 100), 'land' => preg_match('/^[A-Z]{2}$/', $land) === 1 ? $land : 'DE',
        ];
        if ($anschrift['land'] === 'DE' && $anschrift['plz'] !== null && preg_match('/^\d{5}$/', $anschrift['plz']) !== 1) {
            $hinweise[] = 'Postleitzahl „'.$anschrift['plz'].'“ hat nicht fünf Ziffern, bitte am Scan prüfen.';
        }
        if ($anschrift['ort'] !== null) {
            $hinweise = [...$hinweise, ...$this->anschriftPruefen($anschrift, $tag)];
        }
        $felder['anschrift'] = array_filter($anschrift, fn (?string $w): bool => $w !== null);

        // Mitgliedschaft und Beitrag
        $heute = CarbonImmutable::parse($tag);
        $felder['ab'] = $this->datum($text('ab', 20), $heute->subYears(2)->toDateString(), $heute->addYear()->toDateString(), 'Eintrittsdatum', $hinweise);
        $felder['jahresbetrag'] = $this->betrag($text('jahresbetrag', 20), $felder['ab'] ?? $tag, $hinweise);
        $zahlweise = $text('zahlweise', 20);
        $felder['zahlweise'] = in_array($zahlweise, ['lastschrift', 'ueberweisung'], true) ? $zahlweise : null;

        // Konto und Mandat. Die IBAN bleibt, wie sie gelesen wurde, auch mit falscher Prüfziffer: Der Mensch sieht sie
        // neben dem Scan und korrigiert die eine falsch gelesene Ziffer; gespeichert wird sie ohnehin erst nach der Prüfung.
        $iban = $text('iban', 42);
        if ($iban !== null) {
            $iban = Geldkonten::ibanOhneLeerzeichen($iban);
            if (! Geldkonten::ibanGueltig($iban)) {
                $hinweise[] = 'Konto: Die Prüfziffer der IBAN passt nicht. Bitte jede Stelle am Scan vergleichen.';
            }
            $felder['zahlweise'] ??= 'lastschrift';
        }
        $felder['iban'] = $iban === null ? null : trim(chunk_split($iban, 4, ' '));
        $bic = strtoupper(str_replace(' ', '', (string) $text('bic', 20)));
        $felder['bic'] = preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $bic) === 1 ? $bic : null;
        $inhaber = $text('kontoinhaber', 70);
        // Der eigene Name ist kein abweichender Kontoinhaber
        $eigenerName = trim(($felder['vorname'] ?? '').' '.($felder['nachname'] ?? ''));
        $felder['kontoinhaber'] = $inhaber !== null && mb_strtolower($inhaber) !== mb_strtolower($eigenerName) ? $inhaber : null;
        $felder['erteilt_am'] = $this->datum($text('erteilt_am', 20), $heute->subYears(2)->toDateString(), $tag, 'Konto: Datum des Mandats', $hinweise);

        return [array_filter($felder, fn (mixed $w): bool => $w !== null), $hinweise];
    }

    /**
     * Ein Datum aus der Antwort (JJJJ-MM-TT, zur Sicherheit auch TT.MM.JJJJ) innerhalb sinnvoller Grenzen.
     *
     * @param  list<string>  $hinweise
     */
    private function datum(?string $wert, string $fruehestens, string $spaetestens, string $was, array &$hinweise): ?string
    {
        if ($wert === null) {
            return null;
        }
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $wert, $t) === 1) {
            $wert = sprintf('%04d-%02d-%02d', $t[3], $t[2], $t[1]);
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $wert, $t) !== 1 || ! checkdate((int) $t[2], (int) $t[3], (int) $t[1])) {
            $hinweise[] = $was.' nicht lesbar („'.$wert.'“), bitte am Scan prüfen.';

            return null;
        }
        if ($wert < $fruehestens || $wert > $spaetestens) {
            $hinweise[] = $was.' '.Anzeige::datum($wert).' ist unwahrscheinlich, bitte am Scan prüfen.';

            return null;
        }

        return $wert;
    }

    /**
     * Beitrag je Jahr als „24,00“, mit Hinweis, wenn er unter dem Mindestbeitrag der üblichen Mitgliedsart liegt.
     *
     * @param  list<string>  $hinweise
     */
    private function betrag(?string $wert, string $ab, array &$hinweise): ?string
    {
        if ($wert === null) {
            return null;
        }
        try {
            $betrag = KassenbuchTabelleLesen::betrag(str_replace(['€', 'EUR', 'Euro'], '', $wert));
        } catch (\InvalidArgumentException) {
            $betrag = null;
        }
        if ($betrag === null || Betrag::cent($betrag) <= 0) {
            $hinweise[] = 'Beitrag nicht lesbar („'.$wert.'“), bitte am Scan prüfen.';

            return null;
        }
        $mindest = $this->mindestbetrag($ab);
        if ($mindest !== null && Betrag::cent($betrag) < Betrag::cent($mindest)) {
            $hinweise[] = 'Beitrag '.str_replace('.', ',', $betrag).' € liegt unter dem Mindestbeitrag von '.str_replace('.', ',', $mindest).' €.';
        }

        return str_replace('.', ',', $betrag);
    }

    /** Mindestbeitrag, wenn es eine eindeutige Mitglieds- und Beitragsart gibt (sonst entscheidet die Maske) */
    private function mindestbetrag(string $ab): ?string
    {
        $aufnahme = app(Aufnahme::class);
        $beitragsarten = $aufnahme->beitragsarten($ab);
        $mitgliedsarten = app(Mitgliedsarten::class)->auswahl($ab);
        if (count($beitragsarten) !== 1 || $mitgliedsarten === []) {
            return null;
        }
        $art = count($mitgliedsarten) === 1 ? array_key_first($mitgliedsarten) : array_search('Mitglied', $mitgliedsarten, true);

        return $art === false ? null : $aufnahme->satz((int) array_key_first($beitragsarten), (int) $art, $ab)['mindestbetrag'];
    }

    /**
     * Anschrift gegen das Adressverzeichnis prüfen, wenn die Prüfung eingeschaltet ist. Fundus ändert die Anschrift nicht, sondern nennt
     * den Vorschlag; übernommen wird er in der Maske über die Adresssuche (18.7).
     *
     * @param  array<string, ?string>  $anschrift
     * @return list<string>
     */
    private function anschriftPruefen(array $anschrift, string $tag): array
    {
        if (! app(Adressverzeichnis::class)->bereit($tag)) {
            return [];
        }
        $ergebnis = app(Adressabgleich::class)->pruefen($anschrift, $tag);
        $vorschlag = $ergebnis->vorschlaege[0] ?? null;

        return match ($ergebnis->ergebnis) {
            Abgleichergebnis::SicherAbweichend, Abgleichergebnis::Unsicher => $vorschlag === null ? [] : [
                'Adressprüfung schlägt vor: '.trim(($vorschlag->strasse ?? '').' '.($anschrift['hausnummer'] ?? '')).', '.trim(($vorschlag->plz ?? '').' '.($vorschlag->ort ?? '')).'.',
            ],
            Abgleichergebnis::NichtGefunden => ['Die Anschrift ist im Adressverzeichnis nicht zu finden'
                .($ergebnis->grund !== null ? ' ('.$ergebnis->grund->bezeichnung($anschrift['ort'] ?? null).')' : '').', bitte am Scan prüfen.'],
            default => [],
        };
    }

    /**
     * Text der ersten Seiten lesen. Die Datei kommt aus der Ablage in einen eigenen Arbeitsordner, der danach
     * gelöscht wird; der Text selbst wird nie gespeichert.
     */
    private function lesen(int $versionId, Texterkenner $erkenner): string
    {
        return $this->mitSeitenbildern($versionId, self::DPI, function (array $bilder) use ($erkenner): string {
            $texte = array_map(fn (string $bild): string => $erkenner->lesen($bild), $bilder);
            $text = trim(implode("\n\n--- nächste Seite ---\n\n", $texte));
            if ($text === '') {
                throw new \DomainException('Auf dem Scan ist kein Text zu lesen.');
            }

            return $text;
        });
    }

    /**
     * Die ersten Seiten als Bilder in einem Arbeitsordner, der danach in jedem Fall gelöscht wird (personenbezogen).
     *
     * @template T
     *
     * @param  \Closure(list<string>): T  $tun
     * @return T
     */
    private function mitSeitenbildern(int $versionId, int $dpi, \Closure $tun): mixed
    {
        $version = DB::table('dokument_version')->where('id', $versionId)->first(['sha256', 'mime']);
        if (! $version instanceof \stdClass) {
            throw new \DomainException('Diese Dokumentversion gibt es nicht.');
        }
        $ordner = sys_get_temp_dir().'/fundus-ki-'.bin2hex(random_bytes(8));
        if (! mkdir($ordner, 0700) && ! is_dir($ordner)) {
            throw new \RuntimeException('Der Arbeitsordner lässt sich nicht anlegen.');
        }

        try {
            $endung = match ((string) $version->mime) {
                'application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/tiff' => 'tif',
                default => throw new \DomainException('Aus dieser Dateiart liest Fundus keinen Text.'),
            };
            $datei = $ordner.'/datei.'.$endung;
            $inhalt = Dokumente::ablage()->get(Dokumente::ablagepfad((string) $version->sha256));
            if ($inhalt === null || file_put_contents($datei, $inhalt) === false) {
                throw new \RuntimeException('Die Datei lässt sich nicht aus der Ablage lesen.');
            }

            $bilder = [];
            if ($endung === 'pdf') {
                $this->pdf->seitenPruefen($datei);
                for ($seite = 1; $seite <= min(self::SEITEN, $this->pdf->seitenzahl($datei)); $seite++) {
                    file_put_contents($ordner.'/seite-'.$seite.'.png', $this->pdf->seiteAlsPng($datei, $seite, $dpi, $ordner));
                    $bilder[] = $ordner.'/seite-'.$seite.'.png';
                }
            } else {
                // Bildleser und Texterkennung öffnen das Original; ein zu großes Foto wird vorher abgelehnt
                Seitengroesse::bildPruefen($datei);
                $bilder[] = $datei;
            }

            return $tun($bilder);
        } finally {
            File::deleteDirectory($ordner);
        }
    }

    /** Vorschlag anlegen oder einen fälligen erneut versuchen; „in Arbeit“ mit Frist, falls der Lauf abbricht */
    private function beginnen(int $versionId, string $verfahren): int
    {
        return DB::transaction(function () use ($versionId, $verfahren): int {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::System, 'KI-Vorschlag für die Aufnahme');
            $vorhanden = DB::table('ki_vorschlag')->where('art', self::ART)->where('dokument_version_id', $versionId)->lockForUpdate()->first(['id', 'versuche']);
            $werte = ['status' => 'in_arbeit', 'verfahren' => $verfahren, 'naechster_versuch' => now()->addMinutes(30)];
            if ($vorhanden instanceof \stdClass) {
                DB::table('ki_vorschlag')->where('art', self::ART)->where('id', $vorhanden->id)->update($werte + ['versuche' => (int) $vorhanden->versuche + 1, 'fehler' => null]);

                return (int) $vorhanden->id;
            }

            return (int) DB::table('ki_vorschlag')->insertGetId($werte + ['art' => self::ART, 'dokument_version_id' => $versionId]);
        });
    }

    /** @param  array<string, mixed>  $werte */
    private function abschliessen(int $vorschlagId, array $werte): void
    {
        DB::transaction(function () use ($vorschlagId, $werte): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::System, 'KI-Vorschlag für die Aufnahme');
            DB::table('ki_vorschlag')->where('art', self::ART)->where('id', $vorschlagId)->update($werte);
        });
    }

    /**
     * @param  array<string, mixed>  $werte
     * @return array<string, mixed> „anschrift.ort“ statt verschachtelt
     */
    private static function flach(array $werte): array
    {
        $flach = [];
        foreach ($werte as $feld => $wert) {
            if (is_array($wert)) {
                foreach ($wert as $unterfeld => $w) {
                    $flach[$feld.'.'.$unterfeld] = $w;
                }
            } else {
                $flach[(string) $feld] = $wert;
            }
        }

        return $flach;
    }

    /** Für den Vergleich Vorschlag ↔ gespeichert: Leerraum, Groß/klein und Datumsformat zählen nicht */
    private static function vergleichbar(string $feld, mixed $wert): string
    {
        $text = is_scalar($wert) ? trim((string) $wert) : '';
        if (in_array($feld, ['geburtsdatum', 'ab', 'erteilt_am'], true)) {
            return substr($text, 0, 10);
        }
        if ($feld === 'jahresbetrag') {
            try {
                $betrag = KassenbuchTabelleLesen::betrag($text);
            } catch (\InvalidArgumentException) {
                $betrag = null;
            }

            return $betrag === null ? '' : Betrag::pruefen($betrag);
        }

        return mb_strtolower((string) preg_replace('/\s+/u', '', $text));
    }
}
