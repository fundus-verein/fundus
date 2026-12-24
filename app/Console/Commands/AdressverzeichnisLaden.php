<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Adressen\Adressverzeichnisladung;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Lädt das Adressverzeichnis neu (Fachkonzept 18.7, E-55).
 *
 *     php artisan fundus:adressverzeichnis-laden                 # Quelle aus ADRESSVERZEICHNIS_QUELLE
 *     php artisan fundus:adressverzeichnis-laden /pfad/auszug.jsonl.zst
 *     php artisan fundus:adressverzeichnis-laden --wenn-faellig  # so ruft es der Zeitplan jede Nacht
 *
 * Der Zeitplan fragt jede Nacht im Dienst „hintergrund“ nach (routes/console.php); geladen wird beim ersten Mal und
 * danach monatlich (30.11.2026). Ein gescheiterter Lauf wird so am nächsten Tag wiederholt. Bewusst nicht als
 * Auftrag in der Warteschlange: Ein Lauf dauert bundesweit eine Viertelstunde und mehr, der Auftragsarbeiter bricht
 * nach einer Minute ab. Die Anwendung arbeitet währenddessen mit dem bisherigen Bestand weiter.
 */
#[Signature('fundus:adressverzeichnis-laden {quelle? : Adresse oder Datei des Auszugs (.jsonl oder .jsonl.zst)}
    {--wenn-faellig : nur laden, wenn noch nichts geladen ist oder der Bestand älter als einen Monat ist}')]
#[Description('Adressverzeichnis aus dem OpenStreetMap-Auszug neu laden')]
final class AdressverzeichnisLaden extends Command
{
    public function handle(Adressverzeichnisladung $ladung): int
    {
        $quelle = $this->argument('quelle');
        $quelle = is_string($quelle) && trim($quelle) !== '' ? trim($quelle) : Adressverzeichnisladung::quelle();
        if ($quelle === null) {
            $this->info('Kein Adressverzeichnis eingerichtet (ADRESSVERZEICHNIS_QUELLE ist leer).');

            return self::SUCCESS;
        }

        if ($this->option('wenn-faellig') && ! $this->faellig()) {
            $this->info('Adressverzeichnis ist aktuell.');

            return self::SUCCESS;
        }

        // Zwei Läufe gleichzeitig würden sich den freien Bestand gegenseitig leeren
        $sperre = Cache::lock('adressverzeichnis.laden', 4 * 3600);
        if (! $sperre->get()) {
            $this->warn('Ein anderer Ladelauf läuft noch.');

            return self::FAILURE;
        }

        try {
            $this->info('Lade '.Adressverzeichnisladung::ohneZugangsdaten($quelle).' …');
            $ergebnis = $ladung->laden($quelle, fn (int $zeilen) => $this->line(number_format($zeilen, 0, ',', '.').' Zeilen gelesen'));
        } catch (Throwable $fehler) {
            $this->error('Laden gescheitert, der bisherige Bestand gilt weiter: '.$fehler->getMessage());

            return self::FAILURE;
        } finally {
            $sperre->release();
        }

        $this->info(sprintf(
            'Bestand %s gilt: %s Straßen, %s Hausnummern, Stand %s.',
            strtoupper($ergebnis['bestand']),
            number_format($ergebnis['strassen'], 0, ',', '.'),
            number_format($ergebnis['hausnummern'], 0, ',', '.'),
            $ergebnis['stand'] ?? 'unbekannt',
        ));

        return self::SUCCESS;
    }

    /**
     * Noch nichts geladen, der letzte erfolgreiche Lauf ist mindestens einen Monat her oder der geltende Bestand ist
     * leer. Leer ist er nach dem Wiederherstellen einer Sicherung, denn die Sicherung lässt die Straßen aus.
     */
    private function faellig(): bool
    {
        $stand = DB::selectOne(
            'SELECT v.geladen_am, EXISTS (SELECT 1 FROM adressverzeichnis_strasse s WHERE s.bestand = v.aktiv) AS gefuellt
               FROM adressverzeichnis v WHERE v.id = 1'
        );

        return $stand === null || $stand->geladen_am === null || ! $stand->gefuellt
            || now()->subMonthNoOverflow()->greaterThanOrEqualTo($stand->geladen_am);
    }
}
