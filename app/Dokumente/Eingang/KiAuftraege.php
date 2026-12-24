<?php

declare(strict_types=1);

namespace App\Dokumente\Eingang;

use App\Dokumente\Stapel\Stapelanalyse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Stand der KI-Aufträge je Dokument (Tabelle ki_auftrag, Fachkonzept 11.9; 23.11.2026: Laufbalken je Dokument,
 * Spalte „KI“, Hinweis auf neue Vorschläge). Seit 24.11.2026 steht hier auch der Auftrag für den KI-Entwurf eines
 * Jahresberichts (10.14), damit es für „wartet, läuft, fertig, Fehler“ nur ein Muster gibt.
 *
 * Ein Auftrag geht wartet → läuft → fertig | fehler | nichts. Der Knopf „Mit KI auslesen“ legt ihn als „wartet“ an,
 * der Hintergrund (DokumentMitKiLesen) setzt ihn auf „läuft“ und schließt ihn ab. Der Zeitplan legt ihn gleich als
 * „läuft“ an (zeitplan()). Bricht der Hintergrund mitten im Lesen ab (z. B. zu wenig Speicher), schließt
 * DokumentMitKiLesen::failed() den Auftrag als Fehler ab; ein abgebrochener Zeitplan-Lauf gilt nach ABGEBROCHEN_NACH
 * Sekunden ohne Lebenszeichen als Fehler (aufraeumen()).
 *
 * Fortschritt (26.11.2026): Ein Lauf meldet mit fortschritt(), wie viele Schritte von wie
 * vielen fertig sind (Seiten der Texterkennung, Pakete des Bildmodells …). Jede Meldung ist zugleich ein Lebenszeichen:
 * Ein großer Stapel darf länger als ABGEBROCHEN_NACH laufen, solange er sich zwischendurch meldet.
 *
 * Kein Änderungsprotokoll und kein Kontext::vorgang: ki_auftrag ist ein Arbeitsstand wie die Warteschlange (Migration
 * ki_auftrag), der Vorschlag selbst steht protokolliert in seiner Tabelle.
 */
final class KiAuftraege
{
    /** Länger als der längste einzelne Schritt (DokumentMitKiLesen::$timeout 900 s): Wer so lange schweigt, ist abgebrochen */
    public const int ABGEBROCHEN_NACH = 960;

    /** Ohne bisherige Läufe schätzt der Balken eine Minute je Dokument (Sprachmodell auf der CPU, 11.9) */
    public const int VORGABE_DAUER = 60;

    public const string ABBRUCH = 'Abgebrochen: Der Hintergrunddienst hat das Lesen nicht beendet (z. B. zu wenig Speicher oder ein Neustart). '
        .'Mit „Mit KI auslesen“ noch einmal versuchen.';

    /** Der Knopf: Auftrag anlegen, der auf den Hintergrund wartet */
    public function anfordern(int $dokumentId): int
    {
        return (int) DB::table('ki_auftrag')->insertGetId(['dokument_id' => $dokumentId, 'anlass' => 'knopf', 'status' => 'wartet', 'angefordert_von' => Auth::id()]);
    }

    /** Der Knopf „KI-Entwurf“ am Jahresbericht (10.14) */
    public function anfordernFuerJahresbericht(int $jahresberichtId): int
    {
        return (int) DB::table('ki_auftrag')->insertGetId(['jahresbericht_id' => $jahresberichtId, 'anlass' => 'knopf', 'status' => 'wartet', 'angefordert_von' => Auth::id()]);
    }

    public function beginnen(int $auftragId): void
    {
        DB::table('ki_auftrag')->where('id', $auftragId)->whereIn('status', ['wartet', 'laeuft'])
            ->update(['status' => 'laeuft', 'begonnen_am' => now(), 'beendet_am' => null, 'fehler' => null, 'lebenszeichen_am' => now(),
                'fortschritt_fertig' => null, 'fortschritt_gesamt' => null, 'fortschritt_schritt' => null]);
    }

    /**
     * Ein laufender Auftrag meldet, wie weit er ist. $fertig wird auf $gesamt begrenzt, damit eine Zählung, die sich
     * unterwegs ändert, nie über 100 % geht.
     */
    public function fortschritt(int $auftragId, int $fertig, int $gesamt, string $schritt): void
    {
        $gesamt = max(1, $gesamt);
        DB::table('ki_auftrag')->where('id', $auftragId)->where('status', 'laeuft')->update([
            'fortschritt_fertig' => max(0, min($fertig, $gesamt)),
            'fortschritt_gesamt' => $gesamt,
            'fortschritt_schritt' => $schritt,
            'lebenszeichen_am' => now(),
        ]);
    }

    /**
     * Rückruf für einen Lesevorgang, der seinen Fortschritt meldet ({@see Stapelanalyse}).
     *
     * @return \Closure(int, int, string): void
     */
    public function melder(int $auftragId): \Closure
    {
        return fn (int $fertig, int $gesamt, string $schritt) => $this->fortschritt($auftragId, $fertig, $gesamt, $schritt);
    }

    /** @param  'fertig'|'fehler'|'nichts'  $status */
    public function abschliessen(int $auftragId, string $status, ?string $fehler = null): void
    {
        DB::table('ki_auftrag')->where('id', $auftragId)->whereIn('status', ['wartet', 'laeuft'])->update([
            'status' => $status,
            'beendet_am' => now(),
            'fehler' => $status === 'fehler' ? mb_substr($fehler ?? 'Unbekannter Fehler', 0, 500) : null,
        ]);
    }

    /**
     * Ein Lauf des Zeitplans für eine Dokumentversion: als „läuft“ eintragen, lesen, abschließen. Fehler, die das Lesen
     * selbst festhält (Vorschlag mit Status „fehler“), zeigt die Liste aus der Vorschlagstabelle; hier landet nur, was
     * unerwartet hochkommt.
     *
     * @template T
     *
     * @param  callable(?int): T  $lesen  bekommt die ID des Auftrags, um seinen Fortschritt zu melden (null ohne Auftrag)
     * @return T
     */
    public function zeitplan(int $versionId, callable $lesen): mixed
    {
        $dokumentId = DB::table('dokument_version')->where('id', $versionId)->value('dokument_id');
        if ($dokumentId === null) {
            return $lesen(null);
        }
        $id = (int) DB::table('ki_auftrag')->insertGetId([
            'dokument_id' => $dokumentId, 'anlass' => 'zeitplan', 'status' => 'laeuft', 'begonnen_am' => now(), 'lebenszeichen_am' => now(),
        ]);
        try {
            $ergebnis = $lesen($id);
        } catch (\Throwable $e) {
            $this->abschliessen($id, 'fehler', $e->getMessage());
            throw $e;
        }
        $this->abschliessen($id, 'fertig');

        return $ergebnis;
    }

    /** Läufe, die seit ABGEBROCHEN_NACH Sekunden kein Lebenszeichen gegeben haben, als abgebrochen abschließen */
    public function aufraeumen(): int
    {
        return DB::table('ki_auftrag')->where('status', 'laeuft')
            ->whereRaw('coalesce(lebenszeichen_am, begonnen_am) < ?', [now()->subSeconds(self::ABGEBROCHEN_NACH)])
            ->update(['status' => 'fehler', 'beendet_am' => now(), 'fehler' => self::ABBRUCH]);
    }

    /** Jemand hat das Dokument geöffnet: Die Vorschläge daran sind nicht mehr „neu“ (23.11.2026, Entscheidung) */
    public function gesehen(int $dokumentId): void
    {
        DB::table('ki_auftrag')->where('dokument_id', $dokumentId)->where('status', 'fertig')->whereNull('gesehen_am')
            ->update(['gesehen_am' => now()]);
    }

    /** Wartet oder läuft gerade etwas? Dann aktualisiert sich die Dokumentliste von selbst. */
    public function inArbeit(): bool
    {
        return DB::table('ki_auftrag')->whereNotNull('dokument_id')->whereIn('status', ['wartet', 'laeuft'])
            ->where(fn ($q) => $q->whereNull('begonnen_am')->orWhereRaw('coalesce(lebenszeichen_am, begonnen_am) >= ?', [now()->subSeconds(self::ABGEBROCHEN_NACH)]))
            ->exists();
    }

    /** Wie lange ein Lauf zuletzt typisch dauerte (Mittel der letzten 20 fertigen, in Sekunden), für den geschätzten Balken */
    public function typischeDauer(): int
    {
        $mittel = DB::selectOne("select avg(extract(epoch from beendet_am - begonnen_am)) as sekunden from (
                select beendet_am, begonnen_am from ki_auftrag where dokument_id is not null and status = 'fertig' and begonnen_am is not null
                order by id desc limit 20) x");

        return $mittel instanceof \stdClass && $mittel->sekunden !== null ? max(5, (int) round((float) $mittel->sekunden)) : self::VORGABE_DAUER;
    }
}
