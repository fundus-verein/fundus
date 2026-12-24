<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Betrieb\Datenbankrollen;
use App\Betrieb\Erststart as Pruefung;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Befehl des Einmal-Dienstes "migration" (compose.yaml):
 *
 *     php artisan fundus:erststart
 *
 * Bei jedem "docker compose up": ausstehende Migrationen mit der Eigentümer-Rolle ausführen
 * (E-06; die Anwendung selbst darf das nicht) und die Kataloge abgleichen. Gibt es nichts zu tun,
 * sind beide Schritte wirkungslos (Migrationen: nur offene; Kataloge: „unverändert“). Schlägt
 * einer fehl, endet der Befehl mit Fehler: "app" und "hintergrund" starten nicht, der Fehler steht im
 * Log (docker compose logs migration), und es läuft keine Oberfläche gegen ein halb migriertes Schema.
 * Nur dieser Dienst bekommt die Eigentümer-Kennwörter (.env.owner; Sicherheitsprüfung 19.11.2026, H3).
 *
 * Rollen, Schema und Erweiterungen kann nur der Superuser anlegen; fundus_owner darf auf der Datenbank nur verbinden
 * (E-06). Darum richtet dieser Befehl sie mit POSTGRES_PASSWORD aus .env.owner zuerst ein (App\Betrieb\Datenbankrollen):
 * bei leerer Datenbank aus docker/postgres/rollen.sql, sonst gleicht er die Kennwörter an und legt fehlende
 * Erweiterungen an (seit 4.12.2026; vorher docker/postgres/10-rollen.sh im Datenbank-Container). Ohne das Kennwort
 * (Entwicklung, CI) richtet scripts/datenbank-neu-aufsetzen.sh dieselbe rollen.sql ein.
 */
#[Signature('fundus:erststart')]
#[Description('Beim Start: ausstehende Migrationen (Eigentümer-Rolle) ausführen und Kataloge abgleichen')]
final class Erststart extends Command
{
    public function handle(Pruefung $pruefung, Datenbankrollen $rollen): int
    {
        if (Datenbankrollen::moeglich() && ! $this->rollenEinrichten($pruefung, $rollen)) {
            return self::FAILURE;
        }
        if (! $pruefung->warteAufDatenbank()) {
            $this->error('Die Datenbank antwortet nicht. Läuft der Dienst "datenbank"? (docker compose logs datenbank)');

            return self::FAILURE;
        }

        $erstesMal = $pruefung->noetig();
        $this->info($erstesMal
            ? 'Leere Datenbank: Migrationen und Kataloge werden eingespielt.'
            : 'Ausstehende Migrationen und Katalogänderungen werden geprüft.');

        if ($this->call('migrate', ['--database' => 'pgsql_owner', '--force' => true]) !== self::SUCCESS) {
            $this->error('Die Migration ist fehlgeschlagen. Die Anwendung startet nicht, damit sie nicht gegen ein halb migriertes Schema läuft. Meldung oben (docker compose logs migration); nach der Behebung erneut docker compose up -d.');

            return self::FAILURE;
        }
        if ($this->call('fundus:katalog-abgleichen') !== self::SUCCESS) {
            return self::FAILURE;
        }
        if ($erstesMal) {
            $this->info('Fertig. Weiter mit: docker compose exec app php artisan fundus:ersteinrichtung');
        }

        return self::SUCCESS;
    }

    /** Erweiterungen, die Migrationen voraussetzen (siehe App\Betrieb\Datenbankrollen) */
    public const ERWEITERUNGEN = Datenbankrollen::ERWEITERUNGEN;

    private function rollenEinrichten(Pruefung $pruefung, Datenbankrollen $rollen): bool
    {
        if (! $pruefung->warteAufDatenbank(verbindung: Datenbankrollen::VERBINDUNG, aufbauen: $rollen->verbindung(...))) {
            $this->error('Die Datenbank antwortet nicht oder lehnt das Superuser-Kennwort ab (POSTGRES_PASSWORD in .env.owner; docker compose logs datenbank).');

            return false;
        }
        try {
            $ergebnis = $rollen->einrichten();
        } catch (Throwable $fehler) {
            $this->error('Rollen und Erweiterungen ließen sich nicht einrichten: '.$fehler->getMessage());

            return false;
        }
        $this->info($ergebnis === 'angelegt'
            ? 'Rollen fundus_owner, fundus_app, fundus_sicherung und Schema fundus angelegt.'
            : 'Rollen vorhanden, Kennwörter und Erweiterungen abgeglichen.');

        return true;
    }
}
