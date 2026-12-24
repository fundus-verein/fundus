<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Schlüsselwechsel (betrieb-sicherheit.md 6.3, E-08): liest alle verschlüsselten Felder mit dem
 * bisherigen Schlüssel und schreibt sie mit dem aktuellen neu, dazu die Suchwerte der IBANs.
 *
 *   APP_KEY wechseln:            neuen Schlüssel setzen, alten in APP_PREVIOUS_KEYS, dann diesen Befehl.
 *   FUNDUS_SUCHWERT_KEY wechseln: neuen Schlüssel setzen, dann diesen Befehl (die Suchwerte entstehen aus
 *                                dem entschlüsselten Klartext neu).
 *
 * Läuft wie die Migrationen als Eigentümer der Datenbank (pgsql_owner), weil er für die gesperrten
 * Tabellen (Lastschriftposition, Lastschriftdatei, eingelesene Kontoumsätze, Antragsangaben) deren
 * Sperr-Trigger kurz abschalten muss; die Anwendung selbst darf das nie. Alles in einer Transaktion:
 * Bricht etwas ab, bleibt alles beim Alten. Das Änderungsprotokoll hält jede Zeile als UPDATE mit der
 * Änderungsart „Softwareupdate“ fest; der Inhalt ändert sich nicht, nur der Chiffretext.
 *
 *     docker compose run --rm migration php artisan fundus:neu-verschluesseln   (nur dieser Dienst kennt das Eigentümer-Kennwort)
 */
#[Signature('fundus:neu-verschluesseln {--trocken : nur zählen, nichts schreiben}')]
#[Description('Verschlüsselte Felder mit dem aktuellen APP_KEY neu schreiben und IBAN-Suchwerte neu berechnen (Schlüsselwechsel)')]
final class NeuVerschluesseln extends Command
{
    /**
     * Tabelle => [Chiffrespalte => Suchwertspalte|null]
     *
     * @var array<string, array<string, string|null>>
     */
    public const SPALTEN = [
        'beleg' => ['iban_verschluesselt' => 'iban_suchwert'],
        'auslagenantrag' => ['iban_verschluesselt' => null],
        'guthaben_rueckzahlung' => ['iban_verschluesselt' => null],
        'bankverbindung_zustand' => ['iban_verschluesselt' => 'iban_suchwert'],
        'lastschriftlauf_position' => ['iban_verschluesselt' => 'iban_suchwert'],
        'kontoumsatz' => ['gegenpartei_iban_verschluesselt' => 'gegenpartei_iban_suchwert'],
        'lastschriftdatei' => ['inhalt_verschluesselt' => null],
        // Zwei-Faktor-Geheimnis und Wiederherstellungscodes (Laravel-Cast „encrypted“)
        'users' => ['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null],
    ];

    /** Tabellen mit JSON-Spalte `angaben`, in der eine verschlüsselte IBAN stehen kann */
    public const ANGABEN = ['bankverbindung_aenderung', 'formulareingang'];

    public function handle(): int
    {
        $db = DB::connection('pgsql_owner');
        $trocken = (bool) $this->option('trocken');
        $zahlen = [];

        $db->transaction(function () use ($db, $trocken, &$zahlen): void {
            Kontext::vorgang(Aenderungsart::Softwareupdate, Quelle::Konsole, 'Schlüsselwechsel: Felder neu verschlüsseln', verbindung: $db);
            foreach (self::SPALTEN as $tabelle => $spalten) {
                $zahlen[$tabelle] = $this->ohneSperren($db, $tabelle, $trocken, fn (): int => $this->spalten($db, $tabelle, $spalten, $trocken));
            }
            foreach (self::ANGABEN as $tabelle) {
                $zahlen[$tabelle] = $this->ohneSperren($db, $tabelle, $trocken, fn (): int => $this->angaben($db, $tabelle, $trocken));
            }
        });

        foreach ($zahlen as $tabelle => $anzahl) {
            $this->line(sprintf('%-24s %6d Zeilen%s', $tabelle, $anzahl, $trocken ? ' (trocken, nichts geschrieben)' : ' neu verschlüsselt'));
        }
        if (! $trocken) {
            $this->info('Fertig. Den alten Schlüssel erst aus APP_PREVIOUS_KEYS nehmen, wenn keine Sicherung mehr ihn braucht (12 Monate).');
        }

        return self::SUCCESS;
    }

    /** @param  array<string, string|null>  $spalten */
    private function spalten(ConnectionInterface $db, string $tabelle, array $spalten, bool $trocken): int
    {
        $anzahl = 0;
        $chiffren = array_keys($spalten);
        $abfrage = $db->table($tabelle)->select(['id', ...$chiffren])
            ->where(fn ($query) => array_map(fn (string $s) => $query->orWhereNotNull($s), $chiffren));
        foreach ($abfrage->orderBy('id')->lazyById(500, 'id') as $zeile) {
            $werte = [];
            foreach ($spalten as $chiffre => $suchwert) {
                if ($zeile->{$chiffre} === null) {
                    continue;
                }
                $klar = Crypt::decryptString((string) $zeile->{$chiffre});
                $werte[$chiffre] = Crypt::encryptString($klar);
                if ($suchwert !== null) {
                    $werte[$suchwert] = Iban::suchwert($klar);
                }
            }
            if (! $trocken) {
                $db->table($tabelle)->where('id', $zeile->id)->update($werte);
            }
            $anzahl++;
        }

        return $anzahl;
    }

    private function angaben(ConnectionInterface $db, string $tabelle, bool $trocken): int
    {
        $anzahl = 0;
        foreach ($db->table($tabelle)->select(['id', 'angaben'])->whereRaw("coalesce(angaben ->> 'iban', '') <> ''")->orderBy('id')->lazyById(500, 'id') as $zeile) {
            /** @var array<string, mixed> $angaben */
            $angaben = json_decode((string) $zeile->angaben, true, 512, JSON_THROW_ON_ERROR);
            if (! $trocken) {
                $db->table($tabelle)->where('id', $zeile->id)->update([
                    'angaben' => json_encode(Iban::inAngabenVerschluesseln(Iban::inAngabenEntschluesseln($angaben)), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ]);
            }
            $anzahl++;
        }

        return $anzahl;
    }

    /**
     * Sperr- und Prüf-Trigger der Tabelle für die Dauer der Arbeit abschalten (nur als Eigentümer möglich).
     * Protokoll und TRUNCATE-Sperre bleiben an.
     *
     * @param  \Closure(): int  $arbeit
     */
    private function ohneSperren(ConnectionInterface $db, string $tabelle, bool $trocken, \Closure $arbeit): int
    {
        if ($trocken) {
            return $arbeit();
        }
        $trigger = $db->table('pg_trigger')->whereRaw('tgrelid = ?::regclass', [$tabelle])->where('tgisinternal', false)
            ->whereNotIn('tgname', ['protokoll', 'kein_truncate'])->pluck('tgname')->all();
        // Aufgeschobene Prüfungen erst abarbeiten: Mit ausstehenden Trigger-Ereignissen lehnt PostgreSQL
        // ALTER TABLE … DISABLE/ENABLE TRIGGER ab (55006), etwa wenn dieselbe Transaktion vorher schrieb.
        $db->statement('SET CONSTRAINTS ALL IMMEDIATE');
        foreach ($trigger as $name) {
            $db->statement("ALTER TABLE {$tabelle} DISABLE TRIGGER \"{$name}\"");
        }
        $anzahl = $arbeit();
        $db->statement('SET CONSTRAINTS ALL IMMEDIATE');
        foreach ($trigger as $name) {
            $db->statement("ALTER TABLE {$tabelle} ENABLE TRIGGER \"{$name}\"");
        }

        return $anzahl;
    }
}
