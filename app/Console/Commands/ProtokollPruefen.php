<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Kommunikation\Systemnachricht;
use App\Kommunikation\Typst;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolleninhaber;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Prüft die Hash-Kette des Änderungsprotokolls und gibt den aktuellen Prüfwert aus.
 *
 *     php artisan fundus:protokoll-pruefen            nur prüfen und anzeigen
 *     php artisan fundus:protokoll-pruefen --melden   zusätzlich per E-Mail an die Empfänger
 *
 * Exit-Code 0: Kette intakt. Exit-Code 1: Abweichung gefunden (Eintrag wird genannt).
 *
 * Mit --melden meldet der Befehl den Prüfwert so, wie der Verein es eingestellt hat (Fachkonzept 5.3, E-05):
 *
 *  - `protokoll.pruefwert_melden`: ob überhaupt gemeldet wird,
 *  - `protokoll.pruefwert_intervall`: täglich, wöchentlich (montags) oder monatlich (am Ersten),
 *  - `protokoll.pruefwert_weg`: per E-Mail an die Konten mit den Rollen aus `protokoll.pruefwert_empfaenger`
 *    und/oder als PDF im Dokumentenarchiv (Dokumentklasse „pruefwert“).
 *
 * Die E-Mail legt den Prüfwert außerhalb der alleinigen Kontrolle des Betreibers. Der Zeitplan ruft den
 * Befehl täglich auf (routes/console.php); an Tagen außerhalb des Takts prüft er nur. Eine gebrochene Kette
 * wird an jedem Tag gemeldet, an dem sie auffällt, mit deutlichem Betreff.
 */
#[Signature('fundus:protokoll-pruefen {--melden : Prüfwert per E-Mail an die Empfänger schicken}')]
#[Description('Hash-Kette des Änderungsprotokolls prüfen und Prüfwert ausgeben')]
final class ProtokollPruefen extends Command
{
    /** Werte des Vereinsparameters `protokoll.pruefwert_weg` */
    public const WEG_MAIL = 'E-Mail';

    public const WEG_ARCHIV = 'Ablage im Dokumentenarchiv';

    public function handle(Vereinsparameter $parameter, Rolleninhaber $inhaber, Dokumente $dokumente): int
    {
        $ergebnis = DB::selectOne('select * from protokoll_pruefen()');
        $intakt = $ergebnis->erste_abweichung === null;

        if ($intakt) {
            $this->info("Änderungsprotokoll intakt: {$ergebnis->eintraege} Einträge.");
            $this->line('Prüfwert (letzter Hash): '.($ergebnis->letzter_hash ?? '–'));
        } else {
            $this->error("Änderungsprotokoll NICHT intakt: erste Abweichung bei Eintrag {$ergebnis->erste_abweichung}.");
        }

        if ($this->option('melden')) {
            $this->melden($parameter, $inhaber, $dokumente, $intakt, $ergebnis);
        }

        return $intakt ? self::SUCCESS : self::FAILURE;
    }

    private function melden(Vereinsparameter $parameter, Rolleninhaber $inhaber, Dokumente $dokumente, bool $intakt, \stdClass $ergebnis): void
    {
        $heute = now()->toDateString();
        if (! (bool) $parameter->wert('protokoll.pruefwert_melden', $heute)) {
            $this->line('Prüfwert wird nicht gemeldet (Vereinsparameter „Prüfwert melden“ ist aus).');

            return;
        }
        // Eine gebrochene Kette wartet nicht auf den nächsten Termin
        if ($intakt && ! self::faellig((string) $parameter->wert('protokoll.pruefwert_intervall', $heute), now()->toImmutable())) {
            $this->line('Heute ist kein Meldetag für den Prüfwert.');

            return;
        }

        $verein = $parameter->vereinsname($heute);
        $daten = [
            'verein' => $verein, 'intakt' => $intakt, 'zeitpunkt' => now()->format('d.m.Y H:i'),
            'eintraege' => (int) $ergebnis->eintraege, 'pruefwert' => $ergebnis->letzter_hash ?? '–',
            'abweichung' => $ergebnis->erste_abweichung,
        ];
        /** @var list<string> $wege */
        $wege = (array) $parameter->wert('protokoll.pruefwert_weg', $heute);
        if (in_array(self::WEG_MAIL, $wege, true)) {
            $this->perMail($parameter, $inhaber, $heute, $intakt, $daten);
        }
        if (in_array(self::WEG_ARCHIV, $wege, true)) {
            $this->ablegen($dokumente, $heute, $intakt, $daten);
        }
    }

    /** Liegt heute ein Meldetag? Wöchentlich heißt montags, monatlich am Ersten. */
    public static function faellig(string $intervall, \DateTimeImmutable $tag): bool
    {
        return match ($intervall) {
            'wöchentlich' => $tag->format('N') === '1',
            'monatlich' => $tag->format('j') === '1',
            default => true,
        };
    }

    /** @param  array<string, mixed>  $daten */
    private function perMail(Vereinsparameter $parameter, Rolleninhaber $inhaber, string $heute, bool $intakt, array $daten): void
    {
        /** @var list<string> $namen */
        $namen = (array) $parameter->wert('protokoll.pruefwert_empfaenger', $heute);
        $konten = $inhaber->konten(Rolleninhaber::rollen($namen), $heute);
        if ($konten === []) {
            $this->warn('Keine Empfänger für den Prüfwert: Niemand hat heute eine der Rollen '.implode(', ', $namen).'.');

            return;
        }

        $betreff = $intakt ? 'Prüfwert des Änderungsprotokolls vom '.now()->format('d.m.Y') : 'ACHTUNG: Änderungsprotokoll nicht intakt';
        foreach ($konten as $konto) {
            // Sofort: Ein Empfänger mit Störung hält die übrigen nicht auf; der Fehler landet im Log
            app(Systemnachricht::class)->sofort($konto->email, $betreff, 'mail.pruefwert', $daten + ['name' => $konto->name]);
        }
        $this->line('Prüfwert gemeldet an '.count($konten).' Konto/Konten.');
    }

    /**
     * Prüfwert als PDF/A im Dokumentenarchiv (Dokumentklasse „pruefwert“, 11.7). Scheitert der Satz oder die
     * Ablage, meldet der Befehl das und die übrigen Wege bleiben unberührt.
     *
     * @param  array<string, mixed>  $daten
     */
    private function ablegen(Dokumente $dokumente, string $heute, bool $intakt, array $daten): void
    {
        $titel = ($intakt ? 'Prüfwert des Änderungsprotokolls vom ' : 'Änderungsprotokoll NICHT intakt am ').now()->format('d.m.Y');
        $pfad = storage_path('app/satz/pruefwert-'.bin2hex(random_bytes(6)).'.pdf');
        try {
            // Typst setzt Texte; Zahlen gehen als Text hinein, damit die Vorlage sie unverändert ausgibt
            File::ensureDirectoryExists(dirname($pfad));
            File::put($pfad, Typst::pdf('pruefwert.typ', ['titel' => $titel] + array_map(
                fn (mixed $wert): mixed => is_int($wert) ? (string) $wert : $wert, $daten)));
            $id = $dokumente->ablegen($pfad, 'pruefwert-'.$heute.'.pdf', $titel, Eingangsweg::System, $heute, 'pruefwert', quelle: Quelle::System);
            $this->line("Prüfwert im Dokumentenarchiv abgelegt (Dokument {$id}).");
        } catch (\Throwable $e) {
            report($e);
            $this->error('Prüfwert konnte nicht im Dokumentenarchiv abgelegt werden: '.$e->getMessage());
        } finally {
            File::delete($pfad);
        }
    }
}
