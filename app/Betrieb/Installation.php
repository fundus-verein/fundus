<?php

declare(strict_types=1);

namespace App\Betrieb;

use Illuminate\Encryption\Encrypter;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Neueinrichtung auf einem Server mit Docker Compose in einem Schritt.
 *
 * Legt im Zielordner `compose.yaml`, das Betriebswerkzeug `fundus`, den Ordner `import`, eine fertige
 * `.env` und `.env.owner` an. Mehr braucht der Server seit dem 4.12.2026 nicht: Update, Sicherung und
 * Rücksicherung holt `./fundus` aus dem Image, die Datenbankrollen legt der Dienst `migration` an. In `.env.owner` stehen nur die Kennwörter der Eigentümer-Rollen; sie liest
 * allein der Einmal-Dienst `migration`, nie die Anwendung (E-06, Sicherheitsprüfung 19.11.2026, H3). Alle Geheimnisse (APP_KEY, Suchwert-Schlüssel, vier Datenbankkennwörter) erzeugt sie selbst, damit
 * niemand sie von Hand ausdenken und eintragen muss (Fundus-Entscheidung E-06: getrennte
 * Datenbankrollen bleiben, nur das Ausdenken der Kennwörter entfällt).
 *
 * Sie überschreibt nie etwas: Gibt es im Zielordner schon eine `.env`, bricht sie ab, bevor sie
 * eine Datei anfasst. Ein neu erzeugter APP_KEY würde sonst verschlüsselte IBANs unlesbar machen (E-08).
 */
final class Installation
{
    /**
     * Vorgabe, wenn der Port nur auf 127.0.0.1 des Servers offen ist: Dann kommt nur an, was auf dem Server
     * selbst läuft (Reverse-Proxy der VM), je nach Docker-Variante aus dem Netz der Container. Lauscht Fundus
     * auf einer Adresse im Netz (--bind), gilt nur der genannte Proxy (--proxy), sonst könnte jeder Rechner
     * im LAN X-Forwarded-For fälschen und die Anmelde-Drossel umgehen (Sicherheitsprüfung 19.11.2026, H1).
     */
    private const VERTRAUTE_PROXYS_LOKAL = '127.0.0.1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16';

    public function __construct(
        private readonly Filesystem $dateien,
        private readonly string $quelle,
    ) {}

    /**
     * @return array{env: string, env_owner: string, hinweise: list<string>}
     */
    public function einrichten(string $url, string $ziel, ?int $port = null, ?string $bind = null, ?string $proxy = null): array
    {
        $url = rtrim($url, '/');
        $teile = parse_url($url);
        if (($teile['scheme'] ?? '') === '' || ($teile['host'] ?? '') === '' || ! in_array($teile['scheme'], ['http', 'https'], true)) {
            throw new InvalidArgumentException('Die Adresse muss mit https:// (oder zum Ausprobieren http://) beginnen, z. B. https://fundus.meinverein.de');
        }
        if ($port !== null && ($port < 1024 || $port > 65535)) {
            throw new InvalidArgumentException('Der Port muss zwischen 1024 und 65535 liegen (ohne root).');
        }
        if ($bind !== null && filter_var($bind, FILTER_VALIDATE_IP) === false) {
            throw new InvalidArgumentException('--bind erwartet eine IP-Adresse dieses Servers, z. B. 192.168.178.205.');
        }
        if ($bind !== null && $proxy === null) {
            throw new InvalidArgumentException('Mit --bind bitte auch --proxy=<Adresse des Reverse-Proxys> angeben, z. B. --proxy=192.168.178.10. Nur ihm glaubt Fundus die weitergereichte Adresse des Browsers.');
        }
        if ($proxy !== null && ! self::istAdresseOderNetz($proxy)) {
            throw new InvalidArgumentException('--proxy erwartet eine IP-Adresse oder ein Netz (z. B. 192.168.178.10 oder 10.8.0.0/24), mehrere mit Komma.');
        }
        if (! $this->dateien->isDirectory($ziel)) {
            throw new RuntimeException("Zielordner {$ziel} gibt es nicht. Den Ordner des Servers mit -v \"\$PWD\":/ziel in den Container einbinden (oder --ziel=… passend zum Einbinden angeben).");
        }
        if (! is_writable($ziel)) {
            $benutzer = function_exists('posix_geteuid') ? 'Benutzer '.posix_geteuid() : 'der Container-Benutzer';
            throw new RuntimeException("In den Zielordner {$ziel} darf {$benutzer} nicht schreiben. Den Container mit --user root starten (er schreibt dann als root und gibt die Dateien an den Besitzer des Ordners ab).");
        }
        $env = rtrim($ziel, '/').'/.env';
        $envOwner = $env.'.owner';
        foreach ([$env, $envOwner] as $vorhanden) {
            if ($this->dateien->exists($vorhanden)) {
                throw new RuntimeException("{$vorhanden} gibt es schon. Nichts wurde geändert, damit kein vorhandener APP_KEY oder Kennwort verloren geht.");
            }
        }

        $this->dateien->copy($this->quelle.'/compose.yaml', rtrim($ziel, '/').'/compose.yaml');

        // Ein Werkzeug für Update, Sicherung, Rücksicherung und KI-Modell (docs/technik/installation.md, Abschnitt 3)
        $this->dateien->copy($this->quelle.'/scripts/betrieb/fundus', rtrim($ziel, '/').'/fundus');
        $this->dateien->chmod(rtrim($ziel, '/').'/fundus', 0755);

        // Ordner für Importdateien (fundus:import); sonst legt Docker ihn beim ersten Start als root an
        $this->dateien->ensureDirectoryExists(rtrim($ziel, '/').'/import', 0755);

        $this->dateien->put($env, $this->umgebung($url, $port, $bind, $proxy));
        $this->dateien->chmod($env, 0600);
        $this->dateien->put($envOwner, $this->eigentuemerUmgebung());
        $this->dateien->chmod($envOwner, 0600);
        $this->eigentuemerAnZielAngleichen($ziel);

        $hinweise = [];
        if ($teile['scheme'] === 'http') {
            $hinweise[] = 'Mit http:// ist der Anmelde-Cookie nicht als „nur HTTPS“ markiert. Für den Betrieb https:// verwenden.';
        }

        return ['env' => $env, 'env_owner' => $envOwner, 'hinweise' => $hinweise];
    }

    /**
     * Läuft der Container als root (--user root), gehören die neuen Dateien sonst root auf
     * dem Server. Sie bekommen deshalb den Eigentümer des Zielordners. Bei rootless Docker ist der
     * Eigentümer des Ordners im Container root (= der Benutzer des Servers): nichts ändert sich.
     */
    private function eigentuemerAnZielAngleichen(string $ziel): void
    {
        if (! function_exists('posix_geteuid') || posix_geteuid() !== 0) {
            return;
        }
        $benutzer = fileowner($ziel);
        $gruppe = filegroup($ziel);
        if ($benutzer === false || $gruppe === false || ($benutzer === 0 && $gruppe === 0)) {
            return;
        }
        $ziel = rtrim($ziel, '/');
        $pfade = [$ziel.'/.env', $ziel.'/.env.owner', $ziel.'/compose.yaml', $ziel.'/import', $ziel.'/fundus'];
        foreach ($pfade as $pfad) {
            @chown($pfad, $benutzer);
            @chgrp($pfad, $gruppe);
        }
    }

    private function eigentuemerUmgebung(): string
    {
        $kennwort = static fn (): string => Str::random(40);

        return <<<ENV
        # Von "fundus:installieren" erzeugt. Kennwörter der Eigentümer-Rollen der Datenbank (E-06).
        # Nur der Einmal-Dienst "migration" und die Datenbank lesen diese Datei, nie die Anwendung
        # (Sicherheitsprüfung 19.11.2026, H3). Rechte 0600, nie weitergeben; gehört in die Sicherung.
        POSTGRES_PASSWORD={$kennwort()}
        DB_OWNER_PASSWORD={$kennwort()}
        DB_SICHERUNG_PASSWORD={$kennwort()}

        ENV;
    }

    /** Eine oder mehrere IP-Adressen oder Netze (CIDR), mit Komma getrennt */
    private static function istAdresseOderNetz(string $wert): bool
    {
        foreach (explode(',', $wert) as $teil) {
            [$adresse, $maske] = array_pad(explode('/', trim($teil), 2), 2, null);
            if (filter_var($adresse, FILTER_VALIDATE_IP) === false) {
                return false;
            }
            $hoechstens = str_contains((string) $adresse, ':') ? 128 : 32;
            if ($maske !== null && (preg_match('/^\d{1,3}$/', $maske) !== 1 || (int) $maske > $hoechstens)) {
                return false;
            }
        }

        return true;
    }

    private function umgebung(string $url, ?int $port, ?string $bind, ?string $proxy): string
    {
        $key = 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'));
        $suchwert = 'base64:'.base64_encode(random_bytes(32));
        $kennwort = static fn (): string => Str::random(40);
        $proxys = $proxy ?? self::VERTRAUTE_PROXYS_LOKAL;
        $portzeile = $port === null ? '# FUNDUS_PORT=8080' : "FUNDUS_PORT={$port}";
        $bindzeile = $bind === null ? '# FUNDUS_BIND=127.0.0.1' : "FUNDUS_BIND={$bind}";

        return <<<ENV
        # Von "fundus:installieren" erzeugt. Diese Datei NIE ins Git-Repository und nie weitergeben.
        # Alles Weitere sind Vorgaben im Programm; hier steht nur, was zu dieser Installation gehört.
        # Fachliche Einstellungen (Beiträge, Fristen, Konten …) macht der Verein in der Oberfläche
        # (Vereinsparameter), nicht hier. Ausführlich: docs/technik/installation.md

        APP_URL={$url}
        # Eigene Adresse für das Mitgliederportal (optional; Reverse-Proxy leitet beide Hosts an Fundus, gleiches Schema):
        # PORTAL_URL=https://portal.example.org
        # Verschlüsselt u. a. IBANs. OHNE DIESEN SCHLÜSSEL SIND DIESE DATEN VERLOREN: sicher getrennt vom Server aufbewahren.
        APP_KEY={$key}
        # Suchwert der IBANs (Dubletten, Zuordnung von Zahlungen, E-08). Wie den APP_KEY getrennt vom Server sichern.
        FUNDUS_SUCHWERT_KEY={$suchwert}

        # Kennwort der Anwendungsrolle fundus_app (kein DDL, E-06). Die Kennwörter der Eigentümer-Rollen stehen
        # in .env.owner; die liest nur der Einmal-Dienst "migration".
        DB_PASSWORD={$kennwort()}

        # Adresse und Port auf dem Server, auf die der Reverse-Proxy weiterleitet (Vorgabe: 127.0.0.1:8080).
        # Sitzt der Proxy auf einem anderen Rechner: FUNDUS_BIND = Adresse dieses Servers im internen Netz.
        {$bindzeile}
        {$portzeile}

        # Reverse-Proxys, deren X-Forwarded-Kopfzeilen gelten. Lauscht Fundus nur auf 127.0.0.1, dürfen das die
        # privaten Netze sein; mit FUNDUS_BIND nur die Adresse des Proxys (sonst fälscht jeder im LAN die Absender-IP).
        TRUSTED_PROXIES={$proxys}

        # Tägliche Sicherung (./fundus sichern per systemd-Timer, docs/technik/sicherung.md). Öffentliche age-Schlüssel
        # des Vorstands in ./sicherung/empfaenger.txt; Kopie außer Haus in den Cloud-Speicher des Vereins (rclone):
        # SICHERUNG_RCLONE_ZIEL=fundus-cloud:fundus-sicherung
        # SICHERUNG_PBS_REPOSITORY=

        # E-Mail-Versand über das Vereinspostfach (ohne diese Zeilen landen E-Mails nur im Log):
        # MAIL_MAILER=smtp
        # MAIL_HOST=smtp.example.org
        # MAIL_PORT=587
        # MAIL_USERNAME=verein@example.org
        # MAIL_PASSWORD=
        # MAIL_FROM_ADDRESS=verein@example.org
        # MAIL_FROM_NAME="Förderverein …"

        # Vereinspostfach abrufen (IMAP, Anleitung Abschnitt 7c); ohne diese Zeilen holt Fundus keine Mails ab.
        # Port 993 und Verschlüsselung "ssl" sind die Vorgabe; als Kennwort das App-Kennwort des Postfachs:
        # POSTFACH_HOST=imap.example.org
        # POSTFACH_BENUTZER=verein@example.org
        # POSTFACH_KENNWORT=

        # Adressverzeichnis (Anleitung Abschnitt 6): Hier ist nichts nötig. Sobald der Verein die Adressprüfung einschaltet,
        # lädt der Hintergrund den deutschen OpenStreetMap-Auszug (gut 2 GB) nachts und danach monatlich. Nur für eine
        # andere Quelle, oder leer gesetzt, um das Laden ganz abzuschalten:
        # ADRESSVERZEICHNIS_QUELLE=

        # Lokales Sprachmodell Ollama (wahlweise, Anleitung Abschnitt 6a; Image rund 8,5 GB). Ohne diese Zeilen holt
        # Docker Compose den Dienst "ki" gar nicht; Mistral braucht ihn nicht:
        # COMPOSE_PROFILES=ki
        # KI_URL=http://ki:11434

        ENV;
    }
}
