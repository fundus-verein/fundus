<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Sichtbarkeit;
use App\Dokumente\Stapel\Pdfwerkzeug;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Anhänge an Mails und Briefen (Fachkonzept 5.4.8, 11.3, 11.5; 20.11.2026).
 *
 * Ein Anhang ist immer ein Dokument der Ablage (11.7). Wer im Dialog eine Datei hochlädt, legt damit ein
 * Dokument der Art „Allgemeiner Schriftverkehr“ ab; wer ein vorhandenes Dokument wählt, nimmt dessen neueste
 * Version. Festgehalten wird an Aussendung und Nachricht die genaue Version (Momentaufnahme, G6).
 *
 * Regeln, die hier geprüft werden (die Datenbank prüft zusätzlich „Brief nur mit PDF“):
 *   - Man kann nur Dokumente anhängen, die man sehen darf (Sichtbarkeit, 11.7). Ausnahmen: was man im selben
 *     Dialog selbst hochgeladen hat, und die festen Anhänge der verwendeten Vorlage; die hat ausgesucht, wer
 *     Vorlagen pflegt, und wer die Vorlage verwenden darf, darf sie mitschicken.
 *   - Alle Anhänge zusammen höchstens so groß wie der Vereinsparameter kommunikation.anhaenge_hoechstgroesse_mb.
 *   - Für Briefe zählen nur PDF-Dateien, und die müssen sich lesen lassen, sonst scheitert später der Briefstapel.
 */
final class Anhaenge
{
    /** Dokumentklasse hochgeladener Anhänge: Korrespondenz des Vereins, sichtbar für alle, die Dokumente bearbeiten */
    public const string DOKUMENTKLASSE = 'schriftverkehr';

    public const string PDF = 'application/pdf';

    public function __construct(
        private readonly Dokumente $dokumente,
        private readonly Sichtbarkeit $sichtbarkeit,
        private readonly Vereinsparameter $parameter,
    ) {}

    /**
     * Im Dialog hochgeladene Dateien als Dokumente ablegen, mit Bezug zur Person, wenn es um eine geht.
     *
     * @param  list<array{pfad: string, name: string}>  $dateien
     * @return list<int> die IDs der neuen Dokumente
     */
    public function ablegen(array $dateien, ?int $partnerId = null): array
    {
        $ids = [];
        foreach ($dateien as $datei) {
            $id = $this->dokumente->ablegen($datei['pfad'], $datei['name'], pathinfo($datei['name'], PATHINFO_FILENAME),
                Eingangsweg::Upload, now()->toDateString(), self::DOKUMENTKLASSE);
            if ($partnerId !== null) {
                $this->dokumente->partnerBezug($id, $partnerId, Bezugsrolle::Betrifft);
            }
            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * Prüft die gewählten Dokumente und liefert ihre neueste Version in der gewählten Reihenfolge.
     *
     * @param  list<int>  $dokumentIds
     * @param  list<int>  $freigestellt  Dokumente, die man auch ohne Sichtrecht anhängen darf (eigene Uploads, feste Anhänge der Vorlage)
     * @param  bool  $mitBrief  geht die Nachricht (auch) als Brief? Dann müssen die PDF-Dateien lesbar sein
     * @return list<\stdClass> je Anhang: id (Version), dokument_id, dateiname, mime, groesse
     */
    public function pruefen(array $dokumentIds, int $userId, array $freigestellt, string $tag, bool $mitBrief = false): array
    {
        $dokumentIds = array_values(array_unique(array_map(intval(...), $dokumentIds)));
        if ($dokumentIds === []) {
            return [];
        }
        $versionen = [];
        foreach ($dokumentIds as $id) {
            $d = DB::table('dokument')->where('id', $id)->first() ?? throw new \DomainException('Ein gewählter Anhang ist kein Dokument der Ablage.');
            if (! in_array($id, $freigestellt, true) && ! $this->sichtbarkeit->darfDokumentSehen($userId, (int) $d->id)) {
                throw new \DomainException('Das Dokument „'.$d->titel.'“ darfst du nicht sehen und darum nicht anhängen.');
            }
            $v = DB::table('dokument_version')->where('dokument_id', $id)->orderByDesc('nummer')->first()
                ?? throw new \DomainException('Das Dokument „'.$d->titel.'“ hat keine Datei.');
            $versionen[] = $v;
        }

        $grenze = (int) $this->parameter->wert('kommunikation.anhaenge_hoechstgroesse_mb', $tag);
        $summe = array_sum(array_map(fn (\stdClass $v): int => (int) $v->groesse, $versionen));
        if ($summe > $grenze * 1024 * 1024) {
            throw new \DomainException('Die Anhänge sind zusammen '.self::groesse($summe).' groß; erlaubt sind höchstens '.$grenze.' MB.');
        }
        if ($mitBrief) {
            foreach ($versionen as $v) {
                if ($v->mime === self::PDF) {
                    $this->lesbar($v);
                }
            }
        }

        return array_map(fn (\stdClass $v): \stdClass => (object) [
            'id' => (int) $v->id, 'dokument_id' => (int) $v->dokument_id, 'dateiname' => (string) $v->dateiname,
            'mime' => (string) $v->mime, 'groesse' => (int) $v->groesse,
        ], $versionen);
    }

    /**
     * Feste Anhänge einer Vorlagenfassung (Dokument-IDs in ihrer Reihenfolge)
     *
     * @return list<int>
     */
    public function derFassung(int $fassungId): array
    {
        return array_values(DB::table('vorlage_fassung_anlage')->where('vorlage_fassung_id', $fassungId)
            ->orderBy('reihenfolge')->pluck('dokument_id')->map(intval(...))->all());
    }

    /**
     * Versionen, die eine Aussendung beim Vorbereiten festgehalten hat
     *
     * @return list<int>
     */
    public function derAussendung(int $aussendungId): array
    {
        return array_values(DB::table('aussendung_anlage')->where('aussendung_id', $aussendungId)
            ->orderBy('reihenfolge')->pluck('dokument_version_id')->map(intval(...))->all());
    }

    /**
     * Anhänge zum Anzeigen: Dateiname, Größe, Typ
     *
     * @param  list<int>  $versionIds
     * @return list<\stdClass>
     */
    public function beschreibung(array $versionIds): array
    {
        return $this->dateienMitVersion($versionIds);
    }

    /**
     * Anhänge einer Nachricht (Versionen in ihrer Reihenfolge)
     *
     * @return list<int>
     */
    public function derNachricht(int $nachrichtId): array
    {
        return array_values(DB::table('nachricht_anlage')->where('nachricht_id', $nachrichtId)
            ->orderBy('reihenfolge')->pluck('dokument_version_id')->map(intval(...))->all());
    }

    /**
     * Feste Anhänge an eine neue Vorlagenfassung hängen. Ruft der Vorlagen-Dienst in seiner Transaktion auf.
     *
     * @param  list<int>  $dokumentIds
     */
    public function anFassung(int $fassungId, array $dokumentIds): void
    {
        foreach (array_values(array_unique($dokumentIds)) as $i => $id) {
            DB::table('vorlage_fassung_anlage')->insert(['vorlage_fassung_id' => $fassungId, 'dokument_id' => $id, 'reihenfolge' => $i + 1]);
        }
    }

    /** @param  list<int>  $versionIds */
    public function anAussendung(int $aussendungId, array $versionIds): void
    {
        foreach (array_values(array_unique($versionIds)) as $i => $id) {
            DB::table('aussendung_anlage')->insert(['aussendung_id' => $aussendungId, 'dokument_version_id' => $id, 'reihenfolge' => $i + 1]);
        }
    }

    /**
     * Anhänge an eine Nachricht hängen. Bei einem Brief nur die PDF-Dateien: Nur die lassen sich hinter den Brief
     * drucken; eine Bilddatei einer Aussendung bekommen die Briefempfänger darum nicht.
     *
     * @param  list<int>  $versionIds
     */
    public function anNachricht(int $nachrichtId, string $kanal, array $versionIds): void
    {
        if ($kanal === 'brief' && $versionIds !== []) {
            $pdf = DB::table('dokument_version')->whereIn('id', $versionIds)->where('mime', self::PDF)->pluck('id')->map(intval(...))->all();
            $versionIds = array_values(array_filter($versionIds, fn (int $id): bool => in_array($id, $pdf, true)));
        }
        foreach (array_values(array_unique($versionIds)) as $i => $id) {
            DB::table('nachricht_anlage')->insert(['nachricht_id' => $nachrichtId, 'dokument_version_id' => $id, 'reihenfolge' => $i + 1]);
        }
    }

    /**
     * Die Dateien für den Versand: Name, Typ, Inhalt
     *
     * @param  list<int>  $versionIds
     * @return list<array{name: string, mime: string, inhalt: string}>
     */
    public function dateien(array $versionIds): array
    {
        return array_map(fn (\stdClass $v): array => [
            'name' => (string) $v->dateiname, 'mime' => (string) $v->mime, 'inhalt' => $this->inhalt($v),
        ], $this->dateienMitVersion($versionIds));
    }

    /**
     * PDF-Anhänge für den Satz eines Briefs (Briefstapel, Vorschau): was in die Satzdaten des Briefs kommt
     * (Datei im Arbeitsordner, Seitenzahl, Name für den Anlagenvermerk) und die Dateien selbst.
     *
     * @param  list<int>  $versionIds
     * @param  list<array{pfad: string, name: string}>  $ungespeichert  noch nicht abgelegte PDF-Dateien (Vorschau im Dialog)
     * @return array{satz: list<array{datei: string, seiten: int, name: string}>, dateien: array<string, string>}
     */
    public function fuerBrief(array $versionIds, array $ungespeichert = []): array
    {
        $satz = [];
        $dateien = [];
        foreach ($this->dateienMitVersion($versionIds) as $v) {
            if ($v->mime === self::PDF) {
                $datei = 'anlage-'.$v->id.'.pdf';
                $satz[] = ['datei' => $datei, 'seiten' => $this->lesbar($v), 'name' => (string) pathinfo((string) $v->dateiname, PATHINFO_FILENAME)];
                $dateien[$datei] = $this->inhalt($v);
            }
        }
        foreach ($ungespeichert as $i => $d) {
            $datei = 'neu-'.($i + 1).'.pdf';
            $satz[] = ['datei' => $datei, 'seiten' => $this->seiten($d['pfad'], $d['name']), 'name' => (string) pathinfo($d['name'], PATHINFO_FILENAME)];
            $dateien[$datei] = (string) file_get_contents($d['pfad']);
        }

        return ['satz' => $satz, 'dateien' => $dateien];
    }

    public static function groesse(int $byte): string
    {
        return $byte >= 1024 * 1024
            ? number_format($byte / 1024 / 1024, 1, ',', '.').' MB'
            : max(1, (int) round($byte / 1024)).' KB';
    }

    /**
     * @param  list<int>  $versionIds
     * @return list<\stdClass>
     */
    private function dateienMitVersion(array $versionIds): array
    {
        if ($versionIds === []) {
            return [];
        }
        $zeilen = DB::table('dokument_version')->whereIn('id', $versionIds)->get()->keyBy('id');

        return array_values(array_filter(array_map(fn (int $id): ?\stdClass => $zeilen[$id] ?? null, $versionIds)));
    }

    private function inhalt(\stdClass $version): string
    {
        $pfad = Dokumente::ablagepfad((string) $version->sha256);
        $inhalt = Dokumente::ablage()->get($pfad)
            ?? throw new \DomainException('Die Datei des Anhangs „'.$version->dateiname.'“ fehlt in der Ablage.');
        if (! hash_equals((string) $version->sha256, hash('sha256', $inhalt))) {
            throw new \DomainException('Die Datei des Anhangs „'.$version->dateiname.'“ passt nicht zu ihrer Prüfsumme.');
        }

        return $inhalt;
    }

    /** Seitenzahl einer PDF-Version; wirft, wenn sie sich nicht lesen lässt (verschlüsselt, beschädigt) */
    private function lesbar(\stdClass $version): int
    {
        return $this->seiten(Dokumente::ablage()->path(Dokumente::ablagepfad((string) $version->sha256)), (string) $version->dateiname);
    }

    private function seiten(string $pfad, string $name): int
    {
        try {
            return app(Pdfwerkzeug::class)->seitenzahl($pfad);
        } catch (\Throwable) {
            throw new \DomainException('Die PDF-Datei „'.$name.'“ lässt sich nicht lesen und kann darum nicht hinter einen Brief gedruckt werden.');
        }
    }
}
