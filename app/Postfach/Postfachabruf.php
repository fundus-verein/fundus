<?php

declare(strict_types=1);

namespace App\Postfach;

use App\Dokumente\Eingangsweg;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Neue Mails aus dem Vereinspostfach übernehmen (Fachkonzept 11.6).
 *
 * Ablauf je Mail:
 *  1. Mail holen und lesen ({@see Mailleser}).
 *  2. Kennt Fundus die Message-ID schon, ist sie doppelt (I36): nichts anlegen.
 *  3. Sonst in EINER Transaktion ablegen ({@see Mailablage}): die .eml als Dokument (Eingangsweg „E-Mail“), jede
 *     brauchbare Anlage als eigenes Dokument, die Absenderadresse mit den Partnern vergleichen, den Datensatz
 *     `eingangsmail` schreiben. Entsteht etwas nicht vollständig, entsteht nichts.
 *  4. Erst danach, außerhalb der Transaktion, die Mail im Postfach in „übernommen“ verschieben.
 *
 * Die Reihenfolge ist Absicht: Bricht der Lauf zwischen 3 und 4 ab, liegt die Mail noch im Eingang,
 * wird beim nächsten Lauf als doppelt erkannt und nur noch verschoben. Verloren geht nie eine Mail,
 * und doppelt entsteht nie eine.
 *
 * Eine Mail, die sich nicht übernehmen lässt (zu groß, kaputt), hält die anderen nicht auf: Sie bleibt im
 * Eingang, der Lauf zählt sie als fehlgeschlagen und schreibt den Grund ins Anwendungsprotokoll.
 */
final class Postfachabruf
{
    public function __construct(
        private readonly Mailleser $leser,
        private readonly Mailablage $ablage,
        private readonly Vereinsparameter $parameter,
    ) {}

    /**
     * Einen Lauf ausführen und im Laufprotokoll festhalten. Ein zweiter Lauf zur selben Zeit
     * (z. B. von Hand, während der geplante läuft) tut nichts und liefert null.
     */
    public function abrufen(Postfachtreiber $postfach, string $name): ?Abruf
    {
        if (! (bool) DB::selectOne('select pg_try_advisory_lock(hashtext(?)) as frei', ['postfach_abruf:'.$name])->frei) {
            return null;
        }

        try {
            return $this->lauf($postfach, $name);
        } finally {
            DB::select('select pg_advisory_unlock(hashtext(?))', ['postfach_abruf:'.$name]);
        }
    }

    /**
     * Alte Läufe aus dem Laufprotokoll löschen (Fachkonzept 11.6, 18.1: technische Protokolle nach Frist);
     * liefert die Anzahl. Die Frist kommt aus `postfach.lauf_aufbewahrung_tage`. Die Datenbankfunktion hält selbst
     * mindestens sieben Tage ein und lässt den jüngsten Lauf je Postfach stehen (Migration protokoll_entlasten).
     */
    public function laeufeAufraeumen(): int
    {
        $tage = (int) $this->parameter->wert('postfach.lauf_aufbewahrung_tage', now()->toDateString());

        return (int) DB::selectOne('select postfach_lauf_aufraeumen(?) as anzahl', [$tage])->anzahl;
    }

    private function lauf(Postfachtreiber $postfach, string $name): Abruf
    {
        $begonnen = now();
        $neu = $doppelt = $fehlgeschlagen = $aufgeraeumt = 0;
        $fehler = null;

        try {
            $uidValidity = $postfach->uidValidity();
            foreach ($postfach->eingang() as $uid) {
                try {
                    if ($this->uebernehmen($postfach, $name, $uid, $uidValidity)) {
                        $neu++;
                    } else {
                        $doppelt++;
                    }
                    $postfach->uebernehmen($uid);
                } catch (\Throwable $e) {
                    $fehlgeschlagen++;
                    Log::warning("Postfach „{$name}“: Mail mit der UID {$uid} lässt sich nicht übernehmen: ".$e->getMessage());
                }
            }
        } catch (\Throwable $e) {
            $fehler = $this->kurz($e->getMessage() !== '' ? $e->getMessage() : $e::class);
            Log::error("Postfach „{$name}“: Abruf fehlgeschlagen: ".$e->getMessage());
        }

        if ($fehler === null) {
            try {
                $aufgeraeumt = $this->aufraeumen($postfach, $name);
            } catch (\Throwable $e) {
                // Aufräumen ist Pflege: Es darf einen sonst gelungenen Abruf nicht als gescheitert zeigen
                Log::warning("Postfach „{$name}“: Aufräumen im Ordner „übernommen“ fehlgeschlagen: ".$e->getMessage());
            }
        }
        $postfach->schliessen();

        DB::transaction(function () use ($name, $begonnen, $neu, $doppelt, $fehlgeschlagen, $aufgeraeumt, $fehler): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Postfach abrufen', bezug: 'postfach:'.$name);
            DB::table('postfach_lauf')->insert([
                'postfach' => $name, 'begonnen_am' => $begonnen, 'beendet_am' => now(),
                'neu' => $neu, 'doppelt' => $doppelt, 'fehlgeschlagen' => $fehlgeschlagen,
                'aufgeraeumt' => $aufgeraeumt, 'fehler' => $fehler,
            ]);
        });

        return new Abruf($neu, $doppelt, $fehlgeschlagen, $aufgeraeumt, $fehler);
    }

    /**
     * Mails im Ordner „übernommen“ nach der Frist löschen (Fachkonzept 11.6, Vereinsparameter). Weil das
     * Original im DMS liegt, bleibt nur ein zweiter Bestand außerhalb der Löschfristen (17.4), wenn
     * man nicht aufräumt. 0 Tage heißt: nie löschen.
     */
    private function aufraeumen(Postfachtreiber $postfach, string $name): int
    {
        $tage = (int) $this->parameter->wert('postfach.uebernommen_aufbewahrung_tage', now()->toDateString());
        if ($tage <= 0) {
            return 0;
        }
        $anzahl = $postfach->aufraeumen(now()->subDays($tage)->startOfDay()->toDateTimeImmutable());
        if ($anzahl > 0) {
            Log::info("Postfach „{$name}“: {$anzahl} Mail(s) im Ordner „übernommen“ nach {$tage} Tagen gelöscht.");
        }

        return $anzahl;
    }

    /** @return bool true, wenn die Mail neu ist; false, wenn Fundus sie schon hat */
    private function uebernehmen(Postfachtreiber $postfach, string $name, int $uid, int $uidValidity): bool
    {
        $hoechstgroesse = (int) config('postfach.hoechstgroesse_mb') * 1024 * 1024;
        $groesse = $postfach->groesse($uid);
        if ($hoechstgroesse > 0 && $groesse > $hoechstgroesse) {
            throw new \DomainException('Die Mail ist mit '.round($groesse / 1048576, 1).' MB größer als erlaubt ('.config('postfach.hoechstgroesse_mb').' MB).');
        }

        $roh = $postfach->holen($uid);
        $mail = $this->leser->lesen($roh);
        // Auch eine im Eingang gelöschte Mail ist bekannt: Sie soll nicht wiederkommen (E-49)
        if (DB::table('eingangsmail')->where('message_id', $mail->messageId)->exists()
            || DB::table('eingangsmail_loeschung')->where('message_id', $mail->messageId)->exists()) {
            return false;
        }

        $datei = tempnam(sys_get_temp_dir(), 'fundus-mail-');
        if ($datei === false || file_put_contents($datei, $roh) === false) {
            throw new \RuntimeException('Die Mail lässt sich nicht zwischenspeichern.');
        }
        chmod($datei, 0600);   // enthält personenbezogene Daten
        unset($roh);

        try {
            Kontext::vorrang(
                Aenderungsart::Ersterfassung, Quelle::System, 'E-Mail aus dem Postfach übernehmen', 'e-mail:'.$mail->messageId,
                fn (): int => DB::transaction(function () use ($datei, $mail, $name, $uidValidity, $uid): int {
                    Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'E-Mail aus dem Postfach übernehmen', 'e-mail:'.$mail->messageId);

                    // Für Fristen zählt der Tag des Eingangs (I37). Beim Abruf alle fünf Minuten ist das der Tag, an dem die Mail ankam.
                    return $this->ablage->anlegen($datei, $mail, $name, $uidValidity, $uid, Eingangsweg::EMail, now()->toDateString());
                }),
            );
        } catch (UniqueConstraintViolationException) {
            // Zwei Läufe zugleich haben dieselbe Mail gesehen; der andere war schneller (I36)
            return false;
        } finally {
            @unlink($datei);
        }

        return true;
    }

    private function kurz(string $text): string
    {
        return mb_substr(trim($text), 0, 500);
    }
}
