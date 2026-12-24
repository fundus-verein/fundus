<?php

declare(strict_types=1);

namespace App\Dokumente\Stapel;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Den Vorschlag für einen Stapel prüfen, korrigieren und übernehmen (Fachkonzept 11.7, I35).
 *
 * Korrigiert wird seitenweise: „hier beginnt ein neues Dokument“ und „diese Seite weglassen“. Die
 * Vorschläge des Systems bleiben daneben stehen (für die Trefferquote, 11.9). Erst {@see uebernehmen}
 * legt Dokumente an, und das tut der Mensch mit einem Knopfdruck, nachdem er die Art je Teil
 * bestätigt oder geändert hat.
 *
 * Ein Teil ist ein ganz normales Dokument: eigene Datei (die Seiten unverändert aus dem Stapel
 * kopiert), eigene Art, eigene Sichtbarkeit und Aufbewahrung. Eingangsdatum und Eingangsweg erbt es
 * vom Stapel, denn für Fristen zählt der Tag, an dem das Papier ankam (I37). Der Stapel bleibt
 * unverändert erhalten; weil er selbst keine Art hat, wird er als „Scan-Stapel“ abgelegt und
 * läuft mit der Frist für nicht zugeordnete Eingänge (17.4) aus.
 */
final class Stapelteilung
{
    public function __construct(
        private readonly Pdfwerkzeug $pdf,
        private readonly Dokumente $dokumente,
    ) {}

    /**
     * Die Seiten mit dem, was jetzt gilt.
     *
     * @return list<object{seite: int, rolle: string, dokumentklasse: ?string, erkannt_stichwort: ?string, beginnt_dokument: bool, ausgeschlossen: bool, beginnt_dokument_vorschlag: bool, ausgeschlossen_vorschlag: bool, ki_beginnt: ?bool, ki_dokumentklasse: ?string, gelernt_dokumentklasse: ?string, gelernt_sicherheit: ?int, gelernt_beginnt: ?bool, art_gewaehlt: ?string, lesestand: string}>
     */
    public function seiten(int $versionId): array
    {
        /** @var list<object{seite: int, rolle: string, dokumentklasse: ?string, erkannt_stichwort: ?string, beginnt_dokument: bool, ausgeschlossen: bool, beginnt_dokument_vorschlag: bool, ausgeschlossen_vorschlag: bool, ki_beginnt: ?bool, ki_dokumentklasse: ?string, gelernt_dokumentklasse: ?string, gelernt_sicherheit: ?int, gelernt_beginnt: ?bool, art_gewaehlt: ?string, lesestand: string}> $seiten */
        $seiten = DB::table('stapelanalyse_seite')->where('dokument_version_id', $versionId)->orderBy('seite')->get()
            ->map(fn (\stdClass $s): \stdClass => (object) [
                'seite' => (int) $s->seite,
                'rolle' => $s->rolle,
                'dokumentklasse' => $s->dokumentklasse,
                'erkannt_stichwort' => $s->erkannt_stichwort,
                'beginnt_dokument' => (bool) $s->beginnt_dokument,
                'ausgeschlossen' => (bool) $s->ausgeschlossen,
                'beginnt_dokument_vorschlag' => (bool) $s->beginnt_dokument_vorschlag,
                'ausgeschlossen_vorschlag' => (bool) $s->ausgeschlossen_vorschlag,
                'ki_beginnt' => $s->ki_beginnt === null ? null : (bool) $s->ki_beginnt,
                'ki_dokumentklasse' => $s->ki_dokumentklasse,
                'gelernt_dokumentklasse' => $s->gelernt_dokumentklasse,
                'gelernt_sicherheit' => $s->gelernt_sicherheit === null ? null : (int) $s->gelernt_sicherheit,
                'gelernt_beginnt' => $s->gelernt_beginnt === null ? null : (bool) $s->gelernt_beginnt,
                'art_gewaehlt' => $s->art_gewaehlt,
                'lesestand' => (string) $s->lesestand,
            ])->all();

        return $seiten;
    }

    /** @return list<Stapelteil> */
    public function teile(int $versionId): array
    {
        return Stapelplan::teile($this->seiten($versionId));
    }

    public function beginnSetzen(int $versionId, int $seite, bool $beginnt): void
    {
        // von_hand: Das Lesen im Hintergrund überschreibt diese Seite danach nicht mehr (26.11.2026)
        $this->korrigieren($versionId, $seite, ['beginnt_dokument' => $beginnt, 'von_hand' => true], 'Stapel: Beginn eines Dokuments setzen');
    }

    public function ausschlussSetzen(int $versionId, int $seite, bool $ausgeschlossen): void
    {
        $this->korrigieren($versionId, $seite, ['ausgeschlossen' => $ausgeschlossen, 'von_hand' => true], 'Stapel: Seite weglassen oder einbeziehen');
    }

    /**
     * Den ganzen Stapel auf einmal neu schneiden (24.11.2026): jede Seite ein
     * eigenes Schriftstück, etwa ein Stapel eingescannter Quittungen, oder alles ein Schriftstück. Weggelassene Seiten
     * bleiben weggelassen; eine gewählte Klasse bleibt an ihrer Seite stehen und gilt wieder, sobald die Seite ein
     * Schriftstück beginnt.
     */
    public function alleSeitenTrennen(int $versionId, bool $einzeln): void
    {
        DB::transaction(function () use ($versionId, $einzeln): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, $einzeln ? 'Stapel: in Einzelseiten auftrennen' : 'Stapel: alles ein Schriftstück');
            $this->offeneAnalyse($versionId);
            // Schon eingeordnete Schriftstücke und ihre Trennstellen bleiben, wie sie sind
            DB::table('stapelanalyse_seite')->where('dokument_version_id', $versionId)->whereNotIn('seite', $this->festeSeiten($versionId))
                ->update(['beginnt_dokument' => DB::raw($einzeln ? 'true' : 'seite = 1'), 'von_hand' => true]);
        });
    }

    /**
     * Haken = fertig (26.11.2026, Fachkonzept 11.7): „Stimmt“ an der Kachel, oder „Falsch“ mit einer anderen
     * Klasse, legt genau dieses Schriftstück sofort als eigenes Dokument an und ordnet es mit der Klasse ein; es
     * verlässt den Eingang. Seine Seiten und die Trennstelle dahinter stehen danach fest (von_hand), damit das Lesen
     * im Hintergrund das angelegte Schriftstück nicht mehr verschiebt. Die übrigen Seiten bleiben im Stapel.
     *
     * @return int ID des neuen Dokuments (beim einzigen Schriftstück mit allen Seiten: der Scan selbst)
     */
    public function teilEinordnen(int $versionId, int $ersteSeite, string $dokumentklasse): int
    {
        return $this->teileEinordnen($versionId, [$ersteSeite => $dokumentklasse])[0];
    }

    /**
     * „Alle Vorschläge übernehmen“ (26.11.2026): jedes noch nicht eingeordnete Schriftstück mit Vorschlag so
     * einordnen, als hätte jemand an seiner Kachel „Stimmt“ geklickt. Schriftstücke ohne Vorschlag bleiben im Stapel.
     * Erst wenn alle Seiten gelesen sind; vorher können sich die Vorschläge noch ändern.
     *
     * @return list<int> IDs der neuen Dokumente
     */
    public function alleVorschlaegeUebernehmen(int $versionId): array
    {
        $analyse = DB::table('stapelanalyse')->where('dokument_version_id', $versionId)->first(['fertig_am', 'uebernommen_am']);
        if (! $analyse instanceof \stdClass || $analyse->fertig_am === null) {
            throw new \DomainException('Der Stapel wird noch gelesen. Alle Vorschläge übernehmen geht, wenn alle Seiten gelesen sind.');
        }
        // Schon aufgeteilt: die Teile, die noch ohne Klasse im Eingang liegen, mit ihrem Vorschlag einordnen
        if ($analyse->uebernommen_am !== null) {
            return DB::transaction(function () use ($versionId): array {
                $ids = [];
                foreach ($this->offeneTeildokumente($versionId) as $dokumentId => $art) {
                    $this->dokumente->klassifizieren($dokumentId, $art);
                    $ids[] = $dokumentId;
                }

                return $ids;
            });
        }
        $angelegt = $this->angelegt($versionId);
        $arten = [];
        foreach ($this->teile($versionId) as $teil) {
            if ($teil->dokumentklasse !== null && ! isset($angelegt[$teil->seiten[0]])) {
                $arten[$teil->seiten[0]] = $teil->dokumentklasse;
            }
        }

        return $arten === [] ? [] : $this->teileEinordnen($versionId, $arten);
    }

    /**
     * Nach dem Aufteilen: Teildokumente, die noch ohne Klasse im Eingang liegen und einen Vorschlag haben.
     *
     * @return array<int, string> Dokument-ID → vorgeschlagene Dokumentklasse
     */
    public function offeneTeildokumente(int $versionId): array
    {
        $vorschlag = [];
        foreach ($this->teile($versionId) as $teil) {
            $vorschlag[$teil->seiten[0]] = $teil->dokumentklasse;
        }
        $erlaubt = DB::table('dokumentklasse')->where('aktiv', true)->pluck('schluessel')->all();
        $ergebnis = [];
        foreach (DB::table('dokument_teil as t')->join('dokument as d', 'd.id', '=', 't.dokument_id')
            ->where('t.quelle_version_id', $versionId)->where('d.status', 'neu')->whereNull('d.dokumentklasse')
            ->orderBy('d.id')->get(['d.id', 't.seiten']) as $t) {
            $art = $vorschlag[(int) explode(',', trim((string) $t->seiten, '{}'))[0]] ?? null;
            if ($art !== null && in_array($art, $erlaubt, true)) {
                $ergebnis[(int) $t->id] = $art;
            }
        }

        return $ergebnis;
    }

    /**
     * Schon angelegte Schriftstücke dieses Stapels, je erster Seite (dokument_teil.seiten[1]).
     *
     * @return array<int, int> erste Seite → Dokument-ID
     */
    public function angelegt(int $versionId): array
    {
        $ergebnis = [];
        foreach (DB::table('dokument_teil')->where('quelle_version_id', $versionId)->get(['dokument_id', 'seiten']) as $t) {
            $ergebnis[(int) explode(',', trim((string) $t->seiten, '{}'))[0]] = (int) $t->dokument_id;
        }

        return $ergebnis;
    }

    /**
     * Seiten, die sich nicht mehr ändern lassen: die eines angelegten Schriftstücks und alle bis zur nächsten Seite,
     * die ein neues beginnt (einschließlich). Sonst könnte eine dazwischen weggelassene Seite wieder an das schon
     * angelegte Schriftstück rutschen.
     *
     * @return list<int>
     */
    public function festeSeiten(int $versionId): array
    {
        $angelegt = DB::table('dokument_teil')->where('quelle_version_id', $versionId)->pluck('seiten')
            ->map(fn (mixed $seiten): array => array_map('intval', explode(',', trim((string) $seiten, '{}'))))->all();
        if ($angelegt === []) {
            return [];
        }
        $beginnt = [];
        foreach ($this->seiten($versionId) as $seite) {
            $beginnt[$seite->seite] = $seite->beginnt_dokument;
        }
        $fest = [];
        foreach ($angelegt as $seiten) {
            $ende = max($seiten);
            foreach (range(min($seiten), $ende) as $nr) {
                $fest[$nr] = true;
            }
            for ($nr = $ende + 1; isset($beginnt[$nr]); $nr++) {
                $fest[$nr] = true;
                if ($beginnt[$nr]) {
                    break;
                }
            }
        }
        $liste = array_keys($fest);
        sort($liste);

        return $liste;
    }

    /**
     * @param  array<int, string>  $arten  erste Seite → Dokumentklasse
     * @return list<int>
     */
    private function teileEinordnen(int $versionId, array $arten): array
    {
        if (Auth::id() === null) {
            throw new \LogicException('Das Einordnen übernimmt eine angemeldete Person.');
        }

        return DB::transaction(function () use ($versionId, $arten): array {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Eingang: Schriftstück einordnen');
            $analyse = DB::table('stapelanalyse')->where('dokument_version_id', $versionId)->lockForUpdate()->first();
            if (! $analyse instanceof \stdClass) {
                throw new \DomainException('Dieser Stapel ist noch nicht erkannt.');
            }
            if ($analyse->uebernommen_am !== null) {
                throw new \DomainException('Dieser Stapel ist schon aufgeteilt.');
            }
            $erlaubt = DB::table('dokumentklasse')->where('aktiv', true)->pluck('bezeichnung', 'schluessel')->all();
            $teile = $this->teile($versionId);
            $angelegt = $this->angelegt($versionId);
            $gewaehlt = [];
            $artJe = [];
            foreach ($arten as $ersteSeite => $art) {
                if (! isset($erlaubt[$art])) {
                    throw new \DomainException('Diese Dokumentklasse gibt es nicht oder sie ist nicht mehr in Gebrauch.');
                }
                if (isset($angelegt[$ersteSeite])) {
                    throw new \DomainException('Dieses Schriftstück ist schon angelegt.');
                }
                $teil = array_values(array_filter($teile, fn (Stapelteil $t): bool => $t->seiten[0] === $ersteSeite))[0] ?? null;
                if ($teil === null) {
                    throw new \DomainException('Auf dieser Seite beginnt kein Schriftstück.');
                }
                $gewaehlt[] = $teil;
                $artJe[$teil->nummer] = $art;
            }

            // Ein einziges Schriftstück mit allen Seiten: der Scan selbst wird eingeordnet, ohne Kopie
            if ($angelegt === [] && count($teile) === 1 && $teile[0]->seiten === range(1, (int) $analyse->seitenzahl)) {
                return $this->uebernehmen($versionId, [1 => $artJe[$teile[0]->nummer]]);
            }

            $stapel = DB::table('dokument_version as v')->join('dokument as d', 'd.id', '=', 'v.dokument_id')
                ->where('v.id', $versionId)
                ->select('v.sha256', 'v.dateiname', 'v.mime', 'd.id as dokument_id', 'd.titel', 'd.dokumentklasse', 'd.eingangsweg', 'd.eingangsdatum')
                ->first();
            if (! $stapel instanceof \stdClass) {
                throw new \DomainException('Diese Dokumentversion gibt es nicht.');
            }
            if ($stapel->mime !== 'application/pdf') {
                throw new \DomainException('Nur PDF-Dateien lassen sich in Teile aufteilen.');
            }

            $ids = $this->auszuegeAnlegen($versionId, $stapel, $gewaehlt, $artJe, $erlaubt, $artJe);
            // Die Grenzen der angelegten Schriftstücke festhalten (die Werte bleiben, nur das Lesen ändert sie nicht mehr)
            DB::table('stapelanalyse_seite')->where('dokument_version_id', $versionId)->whereIn('seite', $this->festeSeiten($versionId))
                ->where('von_hand', false)->update(['von_hand' => true]);
            $this->abschliessenWennAllesAngelegt($versionId);

            return $ids;
        });
    }

    /** Sind alle Schriftstücke angelegt, ist der Stapel fertig: abschließen und, wenn alle eingeordnet, als Scan-Stapel ablegen */
    private function abschliessenWennAllesAngelegt(int $versionId): void
    {
        $angelegt = $this->angelegt($versionId);
        foreach ($this->teile($versionId) as $teil) {
            if (! isset($angelegt[$teil->seiten[0]])) {
                return;
            }
        }
        $this->abschliessen($versionId);
        $this->dokumente->stapelAblegenWennFertig($versionId);
    }

    /**
     * Aufteilen, ohne einzuordnen (26.11.2026, Entscheidung „Teile bleiben im Eingang“): Je Schriftstück entsteht
     * ein Dokument ohne Klasse, also „neu“ im Eingang; die Klasse aus „Eingang bearbeiten“ steht dort als Vorschlag
     * (Einordnung::teilImStapel) und im Titel. Eingeordnet wird jedes Teil einzeln im Einordnen-Dialog. Der Stapel selbst
     * bleibt im Eingang, bis alle Teile eingeordnet sind (Dokumente::stapelAblegenWennFertig). Schon mit „Stimmt“
     * eingeordnete Schriftstücke ({@see teilEinordnen}) bleiben, wie sie sind: angelegt wird nur der Rest.
     *
     * @return list<int> die IDs der neuen Dokumente, in der Reihenfolge der Teile
     */
    public function aufteilen(int $versionId): array
    {
        return $this->uebernehmen($versionId, [], einordnen: false);
    }

    /**
     * Die Teildokumente anlegen.
     *
     * @param  array<int, string|null>  $arten  Nummer des Teils → Schlüssel der Dokumentklasse (leer: bleibt „neu“ im Posteingang)
     * @param  bool  $einordnen  false: mehrere Teile ohne Klasse anlegen, Titel nach dem Vorschlag ({@see aufteilen})
     * @return list<int> die IDs der neuen Dokumente, in der Reihenfolge der Teile
     */
    public function uebernehmen(int $versionId, array $arten, bool $einordnen = true): array
    {
        if (Auth::id() === null) {
            throw new \LogicException('Das Aufteilen übernimmt eine angemeldete Person.');
        }

        return DB::transaction(function () use ($versionId, $arten, $einordnen): array {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Stapel aufteilen');

            $analyse = DB::table('stapelanalyse')->where('dokument_version_id', $versionId)->lockForUpdate()->first();
            if (! $analyse instanceof \stdClass) {
                throw new \DomainException('Dieser Stapel ist noch nicht erkannt.');
            }
            if ($analyse->uebernommen_am !== null) {
                throw new \DomainException('Dieser Stapel ist schon aufgeteilt.');
            }
            // Die Seiten stehen schon, während gelesen wird (26.11.2026); aufgeteilt wird erst mit allen Vorschlägen.
            // Ein einzelnes Schriftstück einordnen geht auch vorher (dann zählt, was der Mensch gewählt hat)
            if ($analyse->fertig_am === null && ! $einordnen) {
                throw new \DomainException('Der Stapel wird noch gelesen. Bitte warten oder „Jetzt ohne KI lesen“ wählen.');
            }
            $teile = $this->teile($versionId);
            if ($teile === []) {
                throw new \DomainException('Es bleibt keine Seite übrig. Bitte mindestens eine Seite einbeziehen.');
            }

            $erlaubt = DB::table('dokumentklasse')->where('aktiv', true)->pluck('bezeichnung', 'schluessel')->all();
            foreach ($teile as $teil) {
                $art = $arten[$teil->nummer] ?? null;
                if ($art !== null && ! isset($erlaubt[$art])) {
                    throw new \DomainException('Diese Dokumentklasse gibt es nicht oder sie ist nicht mehr in Gebrauch.');
                }
            }

            $stapel = DB::table('dokument_version as v')->join('dokument as d', 'd.id', '=', 'v.dokument_id')
                ->where('v.id', $versionId)
                ->select('v.sha256', 'v.dateiname', 'v.mime', 'd.id as dokument_id', 'd.titel', 'd.dokumentklasse', 'd.eingangsweg', 'd.eingangsdatum')
                ->first();
            if (! $stapel instanceof \stdClass) {
                throw new \DomainException('Diese Dokumentversion gibt es nicht.');
            }

            // Ein einziges Schriftstück mit allen Seiten: das Dokument selbst einordnen, statt eine Kopie anzulegen
            // (Eingang bearbeiten, 21.11.2026). Fotos und E-Rechnungen haben ohnehin nur diesen einen Teil.
            if ($einordnen && count($teile) === 1 && $teile[0]->seiten === range(1, (int) $analyse->seitenzahl)) {
                $art = $arten[1] ?? null;
                if ($art === null) {
                    throw new \DomainException('Bitte eine Dokumentklasse wählen.');
                }
                if ($stapel->dokumentklasse !== $art) {
                    $this->dokumente->klassifizieren((int) $stapel->dokument_id, $art, $stapel->dokumentklasse === null ? null : 'In „Eingang bearbeiten“ neu eingeordnet');
                }
                $this->abschliessen($versionId);

                return [(int) $stapel->dokument_id];
            }
            if (! $einordnen && count($teile) === 1 && $teile[0]->seiten === range(1, (int) $analyse->seitenzahl)) {
                throw new \DomainException('Das ist ein einziges Schriftstück mit allen Seiten: bitte direkt einordnen statt aufteilen.');
            }
            // Was schon mit „Stimmt“ eingeordnet ist, bleibt; angelegt wird nur der Rest (26.11.2026)
            $angelegt = $this->angelegt($versionId);
            $teile = array_values(array_filter($teile, fn (Stapelteil $t): bool => ! isset($angelegt[$t->seiten[0]])));
            if ($teile === []) {
                $this->abschliessen($versionId);
                $this->dokumente->stapelAblegenWennFertig($versionId);

                return [];
            }
            if ($stapel->mime !== 'application/pdf') {
                throw new \DomainException('Nur PDF-Dateien lassen sich in Teile aufteilen.');
            }

            $titelArten = $einordnen ? $arten : array_combine(
                array_map(fn (Stapelteil $t): int => $t->nummer, $teile),
                array_map(fn (Stapelteil $t): ?string => isset($erlaubt[(string) $t->dokumentklasse]) ? $t->dokumentklasse : null, $teile),
            );
            $ids = $this->auszuegeAnlegen($versionId, $stapel, $teile, $einordnen ? $arten : [], $erlaubt, $titelArten);

            $this->abschliessen($versionId);
            // Der Stapel selbst ist kein Schriftstück: Sind alle Teile eingeordnet, wird er „Scan-Stapel“ und verlässt den
            // Eingang (er läuft nach seiner eigenen, kurzen Frist aus; die Teile behalten die Frist ihrer Art). Solange ein
            // Teil noch im Eingang liegt, bleibt er dort (26.11.2026).
            $this->dokumente->stapelAblegenWennFertig($versionId);

            return $ids;
        });
    }

    private function abschliessen(int $versionId): void
    {
        Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Stapel aufteilen');
        DB::table('stapelanalyse')->where('dokument_version_id', $versionId)->update([
            'uebernommen_am' => now()->toIso8601String(),
            'uebernommen_von' => Auth::id(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $werte
     */
    private function korrigieren(int $versionId, int $seite, array $werte, string $vorgang): void
    {
        DB::transaction(function () use ($versionId, $seite, $werte, $vorgang): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, $vorgang);
            $this->offeneAnalyse($versionId);
            if (in_array($seite, $this->festeSeiten($versionId), true)) {
                throw new \DomainException('Diese Seite gehört zu einem schon eingeordneten Schriftstück oder zu seiner Trennstelle.');
            }
            $geaendert = DB::table('stapelanalyse_seite')->where('dokument_version_id', $versionId)->where('seite', $seite)->update($werte);
            if ($geaendert !== 1) {
                throw new \DomainException('Diese Seite gibt es im Stapel nicht.');
            }
        });
    }

    /** Sperrt die Analyse für die Korrektur; ein schon abgelegter Stapel bleibt, wie er ist (I35) */
    private function offeneAnalyse(int $versionId): void
    {
        $analyse = DB::table('stapelanalyse')->where('dokument_version_id', $versionId)->lockForUpdate()->first();
        if (! $analyse instanceof \stdClass) {
            throw new \DomainException('Dieser Stapel ist noch nicht erkannt.');
        }
        if ($analyse->uebernommen_am !== null) {
            throw new \DomainException('Dieser Stapel ist schon aufgeteilt.');
        }
    }

    /**
     * @param  list<Stapelteil>  $teile
     * @param  array<int, string|null>  $arten
     * @param  array<string, string>  $bezeichnungen  Schlüssel → Bezeichnung der Dokumentklassen
     * @param  array<int, string|null>  $titelArten  Klasse für den Titel je Teil (gewählt oder vorgeschlagen)
     * @return list<int>
     */
    private function auszuegeAnlegen(int $versionId, \stdClass $stapel, array $teile, array $arten, array $bezeichnungen, array $titelArten): array
    {
        $ordner = sys_get_temp_dir().'/fundus-teilung-'.bin2hex(random_bytes(8));
        if (! mkdir($ordner, 0700) && ! is_dir($ordner)) {
            throw new \RuntimeException('Der Arbeitsordner lässt sich nicht anlegen.');
        }

        try {
            $quelle = $ordner.'/stapel.pdf';
            Dokumente::ausDerAblageKopieren((string) $stapel->sha256, $quelle);

            $name = pathinfo((string) $stapel->dateiname, PATHINFO_FILENAME);
            $ids = [];
            foreach ($teile as $teil) {
                $art = $arten[$teil->nummer] ?? null;
                $ziel = "{$ordner}/teil-{$teil->nummer}.pdf";
                $this->pdf->auszug($quelle, $teil->seiten, $ziel, $ordner);

                $fuerTitel = $titelArten[$teil->nummer] ?? null;
                $titel = ($fuerTitel !== null ? $bezeichnungen[$fuerTitel] : 'Dokument')." (Seite {$teil->seitenText()}) aus {$stapel->titel}";
                $id = $this->dokumente->ablegen(
                    $ziel,
                    "{$name}-teil-{$teil->nummer}.pdf",
                    $titel,
                    Eingangsweg::from((string) $stapel->eingangsweg),
                    (string) $stapel->eingangsdatum,
                    $art,
                );
                Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Stapel aufteilen');
                DB::table('dokument_teil')->insert([
                    'dokument_id' => $id,
                    'quelle_version_id' => $versionId,
                    'seiten' => '{'.implode(',', $teil->seiten).'}',
                ]);
                $ids[] = $id;
                // Der Auszug liegt jetzt in der Ablage; die Arbeitskopie wird nicht mehr gebraucht
                File::delete($ziel);
            }

            return $ids;
        } finally {
            File::deleteDirectory($ordner);
        }
    }
}
