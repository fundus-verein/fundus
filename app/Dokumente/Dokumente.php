<?php

declare(strict_types=1);

namespace App\Dokumente;

use App\Ablage\AblageLoeschliste;
use App\Models\Dokument;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Dokumente ablegen und pflegen (Fachkonzept 11.7). Einziger Weg, auf dem Dokumente und ihre
 * Dateien entstehen, damit Protokoll-Kontext, Prüfsumme und Ablage immer zusammenpassen.
 *
 * Die Datei landet in der Ablage "dokumente" unter ihrem SHA-256 (ab/cd/abcd…). Gleicher Inhalt
 * liegt so nur einmal auf der Platte, und jede Datei lässt sich gegen ihren Eintrag prüfen.
 * Eine Datei wird nie überschrieben oder gelöscht; eine neue Fassung ist eine neue Version (G5).
 *
 * Scheitert die Datenbank nach dem Speichern der Datei, bleibt die Datei ohne Eintrag liegen. Das
 * ist harmlos (sie gehört zu niemandem und wird beim nächsten Hochladen desselben Inhalts genutzt).
 */
final class Dokumente
{
    /**
     * Was hochgeladen werden darf: Scans und Fotos, PDF, strukturierte E-Rechnungen (XRechnung).
     * Bewusst keine Office-Dateien und kein HTML: Die könnten beim Öffnen Inhalte nachladen oder
     * Skripte ausführen; Archivformat ist ohnehin PDF/A (11.7).
     */
    public const array ERLAUBTE_TYPEN = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/tiff',
        'application/xml',
        'text/xml',
    ];

    /** Grund der Version ohne Kennwortschutz (11.7) */
    public const string GRUND_SCHUTZ_ENTFERNT = 'Kennwortschutz entfernt; Version 1 ist die Datei, wie sie ankam.';

    /** Typ einer abgelegten E-Mail (.eml, E-Mail-Postfach 11.6). Nur für Mails aus dem Postfach, nie für einen Upload. */
    public const string MAIL_TYP = 'message/rfc822';

    /**
     * Ein Dokument mit seiner ersten Version ablegen.
     *
     * @param  string  $pfad  lokale Datei, z. B. der Zwischenspeicher des Hochladens
     * @param  string  $dateiname  Name, wie er beim Herunterladen erscheinen soll
     * @param  string  $eingangsdatum  bei Papier der Tag des Eingangs, nicht des Scannens (I37)
     * @param  string|null  $dokumentklasse  gleich klassifizieren, sonst Status „neu“
     * @param  bool  $eMail  die Datei ist eine E-Mail aus dem Postfach (.eml); sonst gelten die Typen aus ERLAUBTE_TYPEN
     * @param  Quelle  $quelle  woher der Eingang kommt, fürs Änderungsprotokoll (G10); „Formular“ bei öffentlichen Formularen
     * @return int die ID des Dokuments
     */
    public function ablegen(
        string $pfad,
        string $dateiname,
        string $titel,
        Eingangsweg $eingangsweg,
        string $eingangsdatum,
        ?string $dokumentklasse = null,
        bool $eMail = false,
        Quelle $quelle = Quelle::Verwaltung,
    ): int {
        $datei = $this->speichern($pfad, $eMail);
        [$ohneSchutz, $kennwortNoetig] = $datei['mime'] === 'application/pdf' ? $this->schutzEntfernen($pfad) : [null, false];

        return DB::transaction(function () use ($datei, $dateiname, $titel, $eingangsweg, $eingangsdatum, $dokumentklasse, $quelle, $ohneSchutz, $kennwortNoetig): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, $quelle, 'Dokument ablegen');

            $id = (int) DB::table('dokument')->insertGetId([
                'titel' => trim($titel),
                'dokumentklasse' => $dokumentklasse,
                'eingangsweg' => $eingangsweg->value,
                'eingangsdatum' => $eingangsdatum,
                'status' => $dokumentklasse === null ? Dokumentstatus::Neu->value : Dokumentstatus::Klassifiziert->value,
            ]);
            $erste = $this->versionEintragen($id, 1, $dateiname, $datei, null);
            if ($ohneSchutz !== null) {
                $this->versionEintragen($id, 2, $dateiname, $ohneSchutz, self::GRUND_SCHUTZ_ENTFERNT);
            } elseif ($kennwortNoetig) {
                DB::table('dokument_pdfschutz')->insert(['dokument_version_id' => $erste]);
            }

            return $id;
        });
    }

    /**
     * Das Öffnungskennwort einer geschützten PDF eingeben (11.7): Fundus legt die Datei ohne Schutz als neue
     * Version ab. Das Kennwort wird nicht gespeichert.
     */
    public function kennwortEingeben(int $dokumentId, string $kennwort): int
    {
        $version = DB::selectOne(
            'select v.id, v.sha256, v.dateiname from dokument_version v join dokument_pdfschutz s on s.dokument_version_id = v.id
              where v.dokument_id = ? and v.nummer = (select max(nummer) from dokument_version w where w.dokument_id = v.dokument_id)',
            [$dokumentId],
        );
        if ($version === null) {
            throw new \DomainException('Dieses Dokument braucht kein Kennwort.');
        }
        $ziel = tempnam(sys_get_temp_dir(), 'fundus-pdf-');
        if ($ziel === false) {
            throw new \RuntimeException('Kein Platz für eine Zwischendatei.');
        }
        try {
            if (! app(PdfSchutz::class)->entfernen(self::ablage()->path(self::ablagepfad((string) $version->sha256)), $kennwort, $ziel)) {
                throw new \DomainException('Das Kennwort passt nicht.');
            }

            return $this->neueVersion($dokumentId, $ziel, (string) $version->dateiname, self::GRUND_SCHUTZ_ENTFERNT);
        } finally {
            @unlink($ziel);
        }
    }

    /**
     * Kennwortschutz einer PDF entfernen, wenn es ohne oder mit einem Kennwort aus der .env geht.
     *
     * @return array{0: array{sha256: string, mime: string, groesse: int, seitenzahl: ?int}|null, 1: bool} Datei ohne Schutz; ob ein Kennwort fehlt
     */
    private function schutzEntfernen(string $pfad): array
    {
        $schutz = app(PdfSchutz::class);
        try {
            if ($schutz->zustand($pfad) === PdfSchutz::OFFEN) {
                return [null, false];
            }
        } catch (\DomainException) {
            return [null, false];   // unlesbar oder qpdf fehlt: ablegen wie bisher, die Datei bleibt, wie sie kam
        }

        $ziel = tempnam(sys_get_temp_dir(), 'fundus-pdf-');
        if ($ziel === false) {
            return [null, true];
        }
        try {
            return $schutz->automatischEntfernen($pfad, $ziel) ? [$this->speichern($ziel), false] : [null, true];
        } finally {
            @unlink($ziel);
        }
    }

    /**
     * Neue Fassung, z. B. weil beim Scannen die Rückseite fehlte (10.6). Die alte Version bleibt.
     */
    public function neueVersion(int $dokumentId, string $pfad, string $dateiname, string $grund): int
    {
        if (trim($grund) === '') {
            throw new \InvalidArgumentException('Eine neue Version braucht einen Grund.');
        }
        $datei = $this->speichern($pfad);

        return DB::transaction(function () use ($dokumentId, $dateiname, $datei, $grund): int {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Neue Dokumentversion', kommentar: $grund);
            $this->sperren($dokumentId);
            $nummer = (int) DB::table('dokument_version')->where('dokument_id', $dokumentId)->max('nummer') + 1;

            return $this->versionEintragen($dokumentId, $nummer, $dateiname, $datei, trim($grund));
        });
    }

    /**
     * Dokumentklasse festlegen oder ändern (11.7). Aus ihr folgen Sichtbarkeit und Aufbewahrungsfrist. Die Art lässt sich
     * jederzeit ändern, auch ohne Begründung (23.11.2026): Sie ist eine Einordnung für die Arbeit, kein
     * steuerlich relevanter Inhalt, und das Änderungsprotokoll hält alte und neue Art fest. Wer doch einen Grund
     * nennt, dessen Änderung steht als Korrektur mit diesem Kommentar darin.
     */
    public function klassifizieren(int $dokumentId, string $dokumentklasse, ?string $begruendung = null): void
    {
        $begruendung = $begruendung === null || trim($begruendung) === '' ? null : trim($begruendung);

        DB::transaction(function () use ($dokumentId, $dokumentklasse, $begruendung): void {
            $bisher = $this->sperren($dokumentId);
            Kontext::vorgang(
                $bisher->dokumentklasse !== null && $begruendung !== null ? Aenderungsart::Korrektur : Aenderungsart::Fortschreibung,
                Quelle::Verwaltung,
                'Dokument klassifizieren',
                kommentar: $begruendung,
            );

            // Die Datenbank sperrt das ohnehin (Trigger dokument_klasse_schuetzen); hier mit dem Grund als Meldung
            $fest = $bisher->dokumentklasse !== null && $bisher->dokumentklasse !== $dokumentklasse ? self::klasseFest($dokumentId, $dokumentklasse) : null;
            if ($fest !== null) {
                throw new \DomainException('Die Klasse dieses Dokuments steht fest: '.$fest);
            }
            if (! DB::table('dokumentklasse')->where('schluessel', $dokumentklasse)->where('aktiv', true)->where('nur_ordnung', false)->exists()) {
                throw new \DomainException('Diese Dokumentklasse gibt es nicht, sie ist nicht mehr in Gebrauch oder dient nur der Ordnung.');
            }
            // Wird eine weitere Klasse zur Hauptklasse, steht sie nicht mehr doppelt da (18.12.2026)
            DB::table('dokument_klasse')->where('dokument_id', $dokumentId)->where('dokumentklasse', $dokumentklasse)->delete();
            DB::table('dokument')->where('id', $dokumentId)->update([
                'dokumentklasse' => $dokumentklasse,
                'status' => $bisher->status === Dokumentstatus::Neu->value ? Dokumentstatus::Klassifiziert->value : $bisher->status,
            ]);
            // War das das letzte Teil eines aufgeteilten Stapels im Eingang, geht der Stapel mit (26.11.2026)
            $quelle = DB::table('dokument_teil')->where('dokument_id', $dokumentId)->value('quelle_version_id');
            if ($quelle !== null) {
                $this->stapelAblegenWennFertig((int) $quelle);
            }
        });
    }

    /**
     * Weitere Klassen eines Dokuments neben der Hauptklasse, in Katalogreihenfolge (18.12.2026: mehrere Klassen je
     * Dokument, die strengste gilt).
     *
     * @return list<string>
     */
    public function weitereKlassen(int $dokumentId): array
    {
        return array_values(DB::table('dokument_klasse as x')->join('dokumentklasse as k', 'k.schluessel', '=', 'x.dokumentklasse')
            ->where('x.dokument_id', $dokumentId)->orderBy('k.reihenfolge')->pluck('x.dokumentklasse')
            ->map(fn (mixed $k): string => (string) $k)->all());
    }

    /**
     * Weitere Klassen auf genau diese Liste setzen (fehlende hinzu, übrige weg). Frist und Sichtbarkeit richten sich danach
     * nach der strengsten Klasse; die Datenbank hält das fest (dokument_loeschbar_ab, dokument_klasse_pruefen). Fachliche
     * Klassen nur, wenn die Person sie sehen darf: sonst könnte sie das Dokument vor sich selbst verstecken (Matrix 4.3).
     *
     * @param  list<string>  $klassen
     */
    public function weitereKlassenSetzen(int $dokumentId, array $klassen, int $userId, ?string $begruendung = null): void
    {
        $klassen = array_values(array_unique(array_filter(array_map(trim(...), $klassen), fn (string $k): bool => $k !== '')));
        $begruendung = $begruendung === null || trim($begruendung) === '' ? null : trim($begruendung);
        $sichtbar = app(Sichtbarkeit::class)->arten($userId);

        DB::transaction(function () use ($dokumentId, $klassen, $begruendung, $sichtbar): void {
            $dokument = $this->sperren($dokumentId);
            if ($dokument->dokumentklasse === null) {
                throw new \DomainException('Weitere Klassen bekommt ein Dokument erst, wenn es eingeordnet ist.');
            }
            $klassen = array_values(array_diff($klassen, [(string) $dokument->dokumentklasse]));
            $bisher = $this->weitereKlassen($dokumentId);
            $neu = array_values(array_diff($klassen, $bisher));
            $weg = array_values(array_diff($bisher, $klassen));
            if ($neu === [] && $weg === []) {
                return;
            }
            foreach ($neu as $k) {
                if (! in_array($k, $sichtbar, true)) {
                    throw new \DomainException('Die Klasse „'.$k.'“ gibt es nicht, oder du darfst sie nicht sehen.');
                }
            }
            if (DB::table('dokumentklasse')->whereIn('schluessel', $neu === [] ? [''] : $neu)->where('aktiv', false)->exists()) {
                throw new \DomainException('Eine gewählte Klasse ist nicht mehr in Gebrauch.');
            }
            Kontext::vorgang($begruendung !== null ? Aenderungsart::Korrektur : Aenderungsart::Fortschreibung, Quelle::Verwaltung,
                'Weitere Klassen setzen', kommentar: $begruendung, bezug: 'dokument:'.$dokumentId);
            if ($weg !== []) {
                DB::table('dokument_klasse')->where('dokument_id', $dokumentId)->whereIn('dokumentklasse', $weg)->delete();
            }
            if ($neu !== []) {
                DB::table('dokument_klasse')->insert(array_map(fn (string $k): array => ['dokument_id' => $dokumentId, 'dokumentklasse' => $k], $neu));
            }
        });
    }

    /**
     * Einen aufgeteilten Stapel als „Scan-Stapel“ einordnen, sobald keines seiner Teile mehr im Eingang liegt (Fachkonzept
     * 11.7; 26.11.2026). Bis dahin bleibt er im Eingang und zeigt, wie viele Teile
     * schon eingeordnet sind. Hat der Stapel schon eine Klasse, bleibt sie.
     */
    public function stapelAblegenWennFertig(int $versionId): void
    {
        $stapel = DB::table('dokument_version as v')->join('dokument as d', 'd.id', '=', 'v.dokument_id')
            ->where('v.id', $versionId)->first(['d.id', 'd.dokumentklasse']);
        if (! $stapel instanceof \stdClass || $stapel->dokumentklasse !== null) {
            return;
        }
        // Solange im Stapel noch Seiten auf ihr Schriftstück warten (einzelne Teile schon mit „Stimmt“ eingeordnet,
        // 26.11.2026), bleibt er im Eingang
        if (DB::table('stapelanalyse')->where('dokument_version_id', $versionId)->whereNull('uebernommen_am')->exists()) {
            return;
        }
        $offen = DB::table('dokument_teil as t')->join('dokument as d', 'd.id', '=', 't.dokument_id')
            ->where('t.quelle_version_id', $versionId)->where('d.status', Dokumentstatus::Neu->value)->exists();
        $teile = DB::table('dokument_teil')->where('quelle_version_id', $versionId)->exists();
        if ($teile && ! $offen) {
            $this->klassifizieren((int) $stapel->id, 'scanstapel');
        }
    }

    /**
     * Warum sich die Klasse eines Dokuments nicht mehr ändern lässt, oder null (Fachkonzept 11.7, 23.11.2026):
     * Beleg im Kassenbuch, zugeordnete Beitrittserklärung oder andere Fachdaten, die auf das Dokument verweisen.
     * Mit $neu: ob gerade diese Klasse geht. Die Klasse, die zur Belegart des gültigen Belegs gehört, geht immer;
     * war das Dokument Beleg einer festgeschriebenen Buchung, nur eine Klasse mit Aufbewahrung als Buchungsbeleg
     * (Migration beleg_ersetzen, 24.11.2026).
     */
    public static function klasseFest(int $dokumentId, ?string $neu = null): ?string
    {
        $grund = DB::selectOne('select dokument_klasse_fest(?, ?) as grund', [$dokumentId, $neu])?->grund;

        return is_string($grund) ? $grund : null;
    }

    /** Titel berichtigen, z. B. Tippfehler. */
    public function titelAendern(int $dokumentId, string $titel): void
    {
        DB::transaction(function () use ($dokumentId, $titel): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Dokumenttitel ändern', kommentar: 'Titel berichtigt');
            $this->sperren($dokumentId);
            DB::table('dokument')->where('id', $dokumentId)->update(['titel' => trim($titel)]);
        });
    }

    /**
     * Eingangsdatum berichtigen. Weil Fristen daran hängen (Kündigung, Förderstufe), nur mit
     * Begründung (I37).
     */
    public function eingangsdatumBerichtigen(int $dokumentId, string $eingangsdatum, string $begruendung): void
    {
        DB::transaction(function () use ($dokumentId, $eingangsdatum, $begruendung): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Eingangsdatum berichtigen', kommentar: $begruendung);
            $this->sperren($dokumentId);
            DB::table('dokument')->where('id', $dokumentId)->update(['eingangsdatum' => $eingangsdatum]);
        });
    }

    /**
     * Sichtkontrolle beim ersetzenden Scannen (11.7 Schritt 2): vollständig, lesbar, farbgetreu.
     * Wird einmal vermerkt, mit wem und wann; danach darf das Papier nach den Regeln aus 11.7
     * vernichtet werden.
     */
    public function sichtkontrolleBestaetigen(int $versionId): void
    {
        $benutzer = Auth::id();
        if ($benutzer === null) {
            throw new \LogicException('Die Sichtkontrolle bestätigt eine angemeldete Person.');
        }

        DB::transaction(function () use ($versionId, $benutzer): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Sichtkontrolle bestätigen');
            $geaendert = DB::table('dokument_version')
                ->where('id', $versionId)
                ->whereNull('sichtkontrolle_von')
                ->update(['sichtkontrolle_von' => $benutzer, 'sichtkontrolle_am' => now()]);
            if ($geaendert === 0) {
                throw new \DomainException('Die Sichtkontrolle ist schon vermerkt oder die Version gibt es nicht.');
            }
        });
    }

    /** Bezug zu einem Partner herstellen (betrifft, Anlage zu, Nachweis für). */
    public function partnerBezug(int $dokumentId, int $partnerId, Bezugsrolle $rolle = Bezugsrolle::Betrifft): int
    {
        return $this->bezugAnlegen($dokumentId, ['partner_id' => $partnerId], $rolle);
    }

    /** Bezug zu einer Mitgliedschaft herstellen. */
    public function mitgliedschaftBezug(int $dokumentId, int $mitgliedschaftId, Bezugsrolle $rolle = Bezugsrolle::Betrifft): int
    {
        return $this->bezugAnlegen($dokumentId, ['mitgliedschaft_id' => $mitgliedschaftId], $rolle);
    }

    /** Bezug zu einem Antrag herstellen: die Angaben des Antragstellers und seine Anlagen (13.3). */
    public function antragBezug(int $dokumentId, int $antragId, Bezugsrolle $rolle = Bezugsrolle::Betrifft, Quelle $quelle = Quelle::Verwaltung): int
    {
        return $this->bezugAnlegen($dokumentId, ['antrag_id' => $antragId], $rolle, $quelle);
    }

    /** Bezug zu einem Inventargegenstand herstellen, z. B. den Leihvertrag (10.15). */
    public function inventarBezug(int $dokumentId, int $inventargegenstandId, Bezugsrolle $rolle = Bezugsrolle::Betrifft): int
    {
        return $this->bezugAnlegen($dokumentId, ['inventargegenstand_id' => $inventargegenstandId], $rolle);
    }

    /**
     * Ein Dokument als Anlage an eine Buchung hängen, ohne Beleg zu sein (11.7; 23.11.2026): Schriftwechsel,
     * Vereinbarung, Foto. Ändert die Buchung nicht, geht darum auch an einer festgeschriebenen. Belege hängen über
     * Belege::verknuepfen an Buchungen; nur sie zählen fürs Festschreiben (I18).
     */
    public function buchungBezug(int $dokumentId, int $buchungId, Bezugsrolle $rolle = Bezugsrolle::AnlageZu): int
    {
        return $this->bezugAnlegen($dokumentId, ['buchung_id' => $buchungId], $rolle);
    }

    /**
     * Die Bezüge eines Dokuments für die Auswahl „Bezug lösen“.
     *
     * @return array<int, string> Bezug-ID => „Anlage zu: Buchung Nr. 17“
     */
    public function bezuegeVon(int $dokumentId): array
    {
        return DB::table('dokument_bezug as b')->where('b.dokument_id', $dokumentId)->orderBy('b.id')
            ->selectRaw("b.id, b.rolle || ': ' || coalesce((".Dokument::BEZUG_ZIEL."), '?') as text")
            ->pluck('text', 'id')
            ->mapWithKeys(fn (mixed $text, mixed $id): array => [(int) $id => (string) $text])->all();
    }

    /**
     * Dokumente, die als Anlage an einer Buchung hängen (11.7), nur die, die die Person sehen darf (4.3).
     *
     * @return list<object{id: int, titel: string, art: ?string, rolle: string, bezug_id: int, version_id: ?int}>
     */
    public function anlagenZurBuchung(int $buchungId, int $userId): array
    {
        $abfrage = DB::table('dokument')->join('dokument_bezug as b', 'b.dokument_id', '=', 'dokument.id')
            ->leftJoin('dokumentklasse as k', 'k.schluessel', '=', 'dokument.dokumentklasse')
            ->where('b.buchung_id', $buchungId)
            ->orderBy('b.id')
            ->select('dokument.id', 'dokument.titel', 'k.bezeichnung as art', 'b.rolle', 'b.id as bezug_id')
            ->selectRaw('(select v.id from dokument_version v where v.dokument_id = dokument.id order by v.nummer desc limit 1) as version_id');
        app(Sichtbarkeit::class)->einschraenken($userId, $abfrage);

        /** @var list<object{id: int, titel: string, art: ?string, rolle: string, bezug_id: int, version_id: ?int}> */
        return $abfrage->get()->all();
    }

    /** Einen falschen Bezug lösen; der alte Stand steht im Änderungsprotokoll. */
    public function bezugLoesen(int $bezugId, string $begruendung): void
    {
        DB::transaction(function () use ($bezugId, $begruendung): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Dokumentbezug lösen', kommentar: $begruendung);
            if (DB::table('dokument_bezug')->where('id', $bezugId)->delete() === 0) {
                throw new \DomainException('Diesen Bezug gibt es nicht.');
            }
        });
    }

    /**
     * Andere Dokumente mit genau derselben Datei, damit die Oberfläche vor doppeltem Ablegen
     * warnen kann (z. B. dieselbe Rechnung per E-Mail und als Scan).
     *
     * @return list<int>
     */
    public function mitGleicherDatei(string $pfad): array
    {
        return array_values(DB::table('dokument_version')
            ->where('sha256', hash_file('sha256', $pfad))
            ->distinct()
            ->orderBy('dokument_id')
            ->pluck('dokument_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());
    }

    /**
     * Hinweistext vor dem Ablegen einer Datei, die es schon gibt (24.11.2026), z. B. „Diese Datei liegt schon als
     * Beleg 2027-0012 (Dokument Nr. 34) vor.“ Nur ein Hinweis: Wer bewusst dieselbe Datei zweimal braucht, darf das.
     * Genannt werden nur Dokumente, die die Person sehen darf (4.3); sonst null.
     */
    public function hinweisGleicheDatei(string $pfad, int $userId): ?string
    {
        $abfrage = DB::table('dokument')
            ->whereIn('dokument.id', DB::table('dokument_version')->where('sha256', hash_file('sha256', $pfad))->select('dokument_id'));
        app(Sichtbarkeit::class)->einschraenken($userId, $abfrage);
        $treffer = array_values($abfrage->orderBy('dokument.id')->limit(5)->pluck('dokument.id')->map(fn (mixed $id): int => (int) $id)->all());

        return $treffer === [] ? null : 'Diese Datei liegt schon in Fundus: '.self::nennen($this->beschreiben($treffer)).'.';
    }

    /**
     * Andere Dokumente mit derselben Datei (gleicher SHA-256 irgendeiner Version, also byte-gleich), je Dokument
     * (24.11.2026). Was nur gleich aussieht (zweimal gescannt, anders erzeugt),
     * hat einen anderen Fingerabdruck und zählt nicht. Nur Dokumente, die die Person sehen darf (4.3), damit der
     * Hinweis nichts Verborgenes verrät.
     *
     * @param  list<int>  $dokumentIds
     * @return array<int, list<\stdClass>> Dokument-ID => andere Dokumente (id, titel, beleg_id, belegnummer)
     */
    public function gleicheDateien(array $dokumentIds, int $userId): array
    {
        if ($dokumentIds === []) {
            return [];
        }
        $abfrage = DB::table('dokument_version as a')
            ->join('dokument_version as b', fn ($join) => $join->on('b.sha256', '=', 'a.sha256')->whereColumn('b.dokument_id', '<>', 'a.dokument_id'))
            ->join('dokument', 'dokument.id', '=', 'b.dokument_id')
            ->leftJoin('beleg as g', fn ($join) => $join->on('g.dokument_id', '=', 'dokument.id')->whereNull('g.storniert_am'))
            ->whereIn('a.dokument_id', $dokumentIds)
            ->distinct()
            ->orderBy('a.dokument_id')->orderBy('dokument.id')
            ->select('a.dokument_id as von', 'dokument.id', 'dokument.titel', 'g.id as beleg_id', 'g.belegnummer');
        app(Sichtbarkeit::class)->einschraenken($userId, $abfrage);

        $ergebnis = [];
        foreach ($abfrage->get() as $zeile) {
            $ergebnis[(int) $zeile->von][] = $zeile;
        }

        return $ergebnis;
    }

    /**
     * Kurzer Text zu anderen Dokumenten mit gleicher Datei: „Beleg 2027-0012“ oder „Dokument Nr. 34“.
     *
     * @param  list<\stdClass>  $andere  aus gleicheDateien()
     */
    public static function nennen(array $andere): string
    {
        return implode(', ', array_map(fn (\stdClass $d): string => $d->belegnummer !== null
            ? 'Beleg '.$d->belegnummer.' (Dokument Nr. '.$d->id.')' : 'Dokument Nr. '.$d->id, $andere));
    }

    /**
     * @param  list<int>  $ids
     * @return list<\stdClass>
     */
    private function beschreiben(array $ids): array
    {
        return array_values(DB::table('dokument')
            ->leftJoin('beleg as g', fn ($join) => $join->on('g.dokument_id', '=', 'dokument.id')->whereNull('g.storniert_am'))
            ->whereIn('dokument.id', $ids)->orderBy('dokument.id')
            ->select('dokument.id', 'dokument.titel', 'g.id as beleg_id', 'g.belegnummer')->get()->all());
    }

    /**
     * Ein Dokument löschen, das noch im Eingang liegt und nirgends zugeordnet ist (11.7, 23.11.2026): versehentlich
     * hochgeladen, doppelt, Logo aus einer Mail-Signatur. Was „nicht zugeordnet“ heißt, prüft die Datenbank
     * (dokument_eingang_loeschen); eingeordnete Dokumente gehen nur nach ihrer Frist (App\Datenschutz\Dokumentloeschung).
     * Kopien in der externen Ablage kommen auf deren Löschliste (18.5). Die Datei verschwindet erst nach dem Commit und
     * nur, wenn keine andere Version denselben Inhalt hat. Eine E-Mail geht mit ihren abgelegten Anhängen (E-49).
     *
     * @return int Zahl der gelöschten Versionen
     */
    public function imEingangLoeschen(int $dokumentId, string $grund): int
    {
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        $titel = (string) DB::table('dokument')->where('id', $dokumentId)->value('titel');
        $betroffen = [$dokumentId, ...array_map(intval(...), DB::table('eingangsmail_anlage as a')->join('eingangsmail as m', 'm.id', '=', 'a.eingangsmail_id')
            ->where('m.dokument_id', $dokumentId)->whereNotNull('a.dokument_id')->pluck('a.dokument_id')->all())];
        $dateien = DB::table('dokument_version')->whereIn('dokument_id', $betroffen)->distinct()->pluck('sha256')->all();

        try {
            $versionen = DB::transaction(function () use ($dokumentId, $betroffen, $grund): int {
                Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Dokument im Eingang löschen', kommentar: trim($grund));
                foreach ($betroffen as $id) {
                    app(AblageLoeschliste::class)->dokumentGeloescht($id, 'Im Eingang gelöscht: '.trim($grund));
                }

                return (int) DB::scalar('select dokument_eingang_loeschen(?, ?)', [$dokumentId, trim($grund)]);
            });
        } catch (QueryException $fehler) {
            // Fremdschlüssel: Ein Beleg, Formular, Mandat oder eine versandte Nachricht verweist noch auf das Dokument
            if ($fehler->getCode() === '23503') {
                throw new \DomainException('„'.$titel.'“ wird schon verwendet (z. B. als Beleg, in einem Formular oder als Anhang) und lässt sich nicht löschen.');
            }
            throw $fehler;
        }

        foreach ($dateien as $sha) {
            if (! DB::table('dokument_version')->where('sha256', $sha)->exists()) {
                self::ablage()->delete(self::ablagepfad((string) $sha));
            }
        }

        return $versionen;
    }

    /** Ablageort einer Datei in der Ablage "dokumente", aus ihrer Prüfsumme. */
    public static function ablagepfad(string $sha256): string
    {
        return substr($sha256, 0, 2).'/'.substr($sha256, 2, 2).'/'.$sha256;
    }

    public static function ablage(): Filesystem
    {
        return Storage::disk('dokumente');
    }

    /** Eine Datei der Ablage als Kopie in eine lokale Datei schreiben, z. B. für Poppler oder die Bilderkennung */
    public static function ausDerAblageKopieren(string $sha256, string $ziel): void
    {
        $quelle = self::ablage()->readStream(self::ablagepfad($sha256));
        $ausgabe = fopen($ziel, 'wb');
        if (! is_resource($quelle) || $ausgabe === false) {
            throw new \RuntimeException('Die Datei lässt sich nicht aus der Ablage lesen.');
        }
        try {
            stream_copy_to_stream($quelle, $ausgabe);
        } finally {
            fclose($quelle);
            fclose($ausgabe);
        }
    }

    /**
     * Datei prüfen und unter ihrer Prüfsumme ablegen.
     *
     * @return array{sha256: string, mime: string, groesse: int, seitenzahl: ?int}
     */
    private function speichern(string $pfad, bool $eMail = false): array
    {
        if (! is_file($pfad) || ! is_readable($pfad)) {
            throw new \InvalidArgumentException('Die Datei lässt sich nicht lesen.');
        }
        $groesse = (int) filesize($pfad);
        if ($groesse === 0) {
            throw new \DomainException('Die Datei ist leer.');
        }
        $hoechstgroesse = $eMail ? Hochladegrenzen::mail() : Hochladegrenzen::dokument();
        if ($groesse > $hoechstgroesse) {
            throw new \DomainException('Die Datei ist größer als '.intdiv($hoechstgroesse, 1024 * 1024).' MB.');
        }
        // Den Typ aus dem Inhalt bestimmen, nicht aus Dateiendung oder Angabe des Browsers
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($pfad);
        if ($eMail) {
            // Der Aufrufer ist das Postfach und sagt, dass es eine Mail ist; die Erkennung der Dateiart sieht
            // einer Mail oft nur Text an. Gespeichert wird sie unter ihrem eigenen Typ, der nie im Browser
            // angezeigt, sondern nur heruntergeladen wird (DokumentHerunterladen).
            $mime = self::MAIL_TYP;
        } elseif (! in_array($mime, self::ERLAUBTE_TYPEN, true)) {
            throw new \DomainException("Dateien vom Typ „{$mime}“ lassen sich nicht ablegen. Erlaubt sind PDF, JPEG, PNG, TIFF und XML (E-Rechnung).");
        }

        $sha256 = (string) hash_file('sha256', $pfad);
        $ziel = self::ablagepfad($sha256);
        $ablage = self::ablage();
        if (! $ablage->exists($ziel)) {
            $strom = fopen($pfad, 'rb');
            if ($strom === false) {
                throw new \RuntimeException('Die Datei lässt sich nicht öffnen.');
            }
            try {
                $ablage->writeStream($ziel, $strom);
            } finally {
                fclose($strom);
            }
        }

        return ['sha256' => $sha256, 'mime' => $mime, 'groesse' => $groesse, 'seitenzahl' => self::seitenzahlErmitteln($pfad, $mime)];
    }

    /**
     * Seitenzahl einer Datei für die Spalte „Seiten“ (11.7, 23.11.2026): bei PDF gezählt, bei einem Foto 1.
     * 0 heißt „ließ sich nicht zählen“ (beschädigt, Öffnungskennwort), null „hat keine Seiten“ (XML, E-Mail, TIFF).
     */
    public static function seitenzahlErmitteln(string $pfad, string $mime): ?int
    {
        return match ($mime) {
            'application/pdf' => (function () use ($pfad): int {
                try {
                    return app(Stapel\Pdfwerkzeug::class)->seitenzahl($pfad);
                } catch (\RuntimeException|\DomainException) {
                    return 0;
                }
            })(),
            'image/jpeg', 'image/png' => 1,
            default => null,
        };
    }

    /**
     * Seitenzahl für Versionen von vor dieser Fassung nachtragen (fundus:seitenzahlen-nachtragen, stündlich). Die
     * Datenbank lässt die Spalte genau einmal von leer auf eine Zahl setzen (dokumentversion_schuetzen).
     *
     * @return int Zahl der nachgetragenen Versionen
     */
    public function seitenzahlenNachtragen(int $anzahl = 500): int
    {
        $versionen = DB::table('dokument_version')->whereNull('seitenzahl')
            ->whereIn('mime', ['application/pdf', 'image/jpeg', 'image/png'])
            ->orderBy('id')->limit($anzahl)->get(['id', 'sha256', 'mime']);
        $fertig = 0;
        foreach ($versionen as $version) {
            $inhalt = self::ablage()->get(self::ablagepfad((string) $version->sha256));
            $pfad = tempnam(sys_get_temp_dir(), 'fundus-seiten-');
            if ($pfad === false) {
                throw new \RuntimeException('Der Arbeitsordner lässt sich nicht anlegen.');
            }
            try {
                // Fehlt die Datei in der Ablage, ist auch „nicht zählbar“ die richtige Auskunft
                $zahl = $inhalt === null || file_put_contents($pfad, $inhalt) === false ? 0 : self::seitenzahlErmitteln($pfad, (string) $version->mime);
            } finally {
                @unlink($pfad);
            }
            DB::transaction(function () use ($version, $zahl): void {
                Kontext::vorgang(Aenderungsart::Softwareupdate, Quelle::System, 'Seitenzahl nachtragen');
                DB::table('dokument_version')->where('id', $version->id)->whereNull('seitenzahl')->update(['seitenzahl' => $zahl ?? 0]);
            });
            $fertig++;
        }

        return $fertig;
    }

    /** @param  array{sha256: string, mime: string, groesse: int, seitenzahl: ?int}  $datei */
    private function versionEintragen(int $dokumentId, int $nummer, string $dateiname, array $datei, ?string $grund): int
    {
        return (int) DB::table('dokument_version')->insertGetId([
            'dokument_id' => $dokumentId,
            'nummer' => $nummer,
            'dateiname' => self::dateinameBereinigen($dateiname),
            'mime' => $datei['mime'],
            'groesse' => $datei['groesse'],
            'sha256' => $datei['sha256'],
            'seitenzahl' => $datei['seitenzahl'],
            'grund' => $grund,
            'hochgeladen_von' => Auth::id(),
        ]);
    }

    /** @param  array<string, int>  $ziel */
    private function bezugAnlegen(int $dokumentId, array $ziel, Bezugsrolle $rolle, Quelle $quelle = Quelle::Verwaltung): int
    {
        return DB::transaction(function () use ($dokumentId, $ziel, $rolle, $quelle): int {
            Kontext::vorgang(Aenderungsart::Fortschreibung, $quelle, 'Dokumentbezug herstellen');
            $this->sperren($dokumentId);
            // Verständliche Meldung statt der Verletzung von UNIQUE (dokument_id, Ziel)
            if (DB::table('dokument_bezug')->where('dokument_id', $dokumentId)->where($ziel)->exists()) {
                throw new \DomainException('Das Dokument hängt dort schon.');
            }

            return (int) DB::table('dokument_bezug')->insertGetId([
                'dokument_id' => $dokumentId,
                'rolle' => $rolle->value,
                ...$ziel,
            ]);
        });
    }

    /**
     * Das Dokument für die Dauer der Transaktion sperren, damit zwei gleichzeitige neue Versionen
     * nicht dieselbe Nummer ziehen.
     */
    private function sperren(int $dokumentId): \stdClass
    {
        $dokument = DB::table('dokument')->where('id', $dokumentId)->lockForUpdate()->first();
        if (! $dokument instanceof \stdClass) {
            throw new \DomainException('Dieses Dokument gibt es nicht.');
        }

        return $dokument;
    }

    /** Nur der Name, ohne Pfad und Steuerzeichen, damit er sicher im Download-Kopf stehen kann. */
    private static function dateinameBereinigen(string $dateiname): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F"\\\\\/]+/u', '_', basename($dateiname)));

        return $name === '' ? 'dokument' : $name;
    }
}
