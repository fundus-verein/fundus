<?php

declare(strict_types=1);

namespace Tests\Feature\Betrieb;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Die CI veröffentlicht nur die Tags main, sha-… und Versionen (ci.yml), nie "latest".
 * Ein Standardwert mit :latest in der compose.yaml scheitert deshalb beim Pull.
 */
final class ComposeTest extends TestCase
{
    #[Test]
    public function kein_dienst_nutzt_das_nicht_vorhandene_tag_latest(): void
    {
        $compose = (string) file_get_contents(base_path('compose.yaml'));

        $this->assertStringNotContainsString(':latest', $compose);
    }

    #[Test]
    public function alle_fundus_dienste_nutzen_dieselbe_image_variable(): void
    {
        $compose = (string) file_get_contents(base_path('compose.yaml'));

        preg_match_all('/^\s+image:\s*(\S*ghcr\.io\/fundus-verein\/fundus[:@]\S*)\s*$/m', $compose, $treffer);

        $this->assertNotEmpty($treffer[1]);
        foreach ($treffer[1] as $image) {
            $this->assertSame('${FUNDUS_IMAGE:-ghcr.io/fundus-verein/fundus:main}', $image);
        }
    }

    /**
     * Audit 20.11.2026, B-05: Jeder Dienst läuft ohne Sonderrechte, die Fundus-Dienste dazu mit nur
     * lesbarem Dateisystem. Ein neuer Dienst ohne diese Zeilen fällt hier auf.
     */
    #[Test]
    public function jeder_dienst_ist_gehaertet(): void
    {
        $compose = (string) file_get_contents(base_path('compose.yaml'));
        $dienste = (string) preg_replace('/^.*?^services:\n(.*?)^networks:.*$/ms', '$1', $compose);
        $bloecke = preg_split('/^(?=  [a-z]+:$)/m', $dienste, flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $bloecke = array_values(array_filter($bloecke, fn (string $block): bool => preg_match('/^  [a-z]+:$/m', $block) === 1));

        $this->assertCount(6, $bloecke, 'Neuer Dienst? Dann hier die Zahl anpassen und die Härtung prüfen.');
        foreach ($bloecke as $block) {
            $name = trim(strtok($block, ':') ?: '');
            $this->assertMatchesRegularExpression('/^    <<: (\*haertung|\[\*haertung, \*nur-lesen\])$/m', $block, "Dienst {$name} ohne Härtung");
            $this->assertMatchesRegularExpression('/^    mem_limit: /m', $block, "Dienst {$name} ohne Speichergrenze");
            if (str_contains($block, 'ghcr.io/fundus-verein/fundus:')) {
                $this->assertStringContainsString('*nur-lesen', $block, "Dienst {$name} ist nicht nur lesbar");
            }
            // Das Sprachmodell (fremdes Image) ist ebenfalls nur lesbar und hängt nur im internen Netz „ki“ (E-15)
            if (str_contains($block, 'ollama/ollama')) {
                $this->assertMatchesRegularExpression('/^    read_only: true$/m', $block, "Dienst {$name} ist nicht nur lesbar");
                $this->assertMatchesRegularExpression('/^    networks: \[ki\]$/m', $block, "Dienst {$name} hängt nicht nur im Netz ki");
            }
            // Der Bank-Container (Bankabruf, 8.12.2026) hält die PIN: nur lesbar, nur im Netz „bank“ (kein Weg zu Datenbank
            // und Anwendung), keine Ports; Image aus der CI wie das Fundus-Image (seit 13.12.2026, vorher lokal gebaut)
            if (str_contains($block, 'fundus-bank')) {
                $this->assertMatchesRegularExpression('/^    read_only: true$/m', $block, "Dienst {$name} ist nicht nur lesbar");
                $this->assertMatchesRegularExpression('/^    networks: \[bank\]$/m', $block, "Dienst {$name} hängt nicht nur im Netz bank");
                $this->assertDoesNotMatchRegularExpression('/^    ports:/m', $block, "Dienst {$name} öffnet einen Port");
                $this->assertMatchesRegularExpression('/^    image: \$\{FUNDUS_BANK_IMAGE:-ghcr\.io\/fundus-verein\/fundus-bank:main\}$/m', $block, "Dienst {$name} nimmt nicht das Bank-Image aus der CI");
                $this->assertDoesNotMatchRegularExpression('/^    pull_policy: never$/m', $block, "Dienst {$name} würde nach einem Aufräumen nicht nachgeladen");
            }
        }
    }

    /** JIT bremst die Partnerliste um rund ein Drittel (Audit 22.12.2026, P3); das Image postgres:18 schaltet es ein. */
    #[Test]
    public function die_datenbank_laeuft_ohne_jit(): void
    {
        $compose = (string) file_get_contents(base_path('compose.yaml'));

        $this->assertMatchesRegularExpression('/^  datenbank:\n(?:    .*\n)*    command: \["postgres", "-c", "jit=off"\]$/m', $compose);
    }

    /**
     * Der Hintergrund lädt das Adressverzeichnis (OpenStreetMap-Auszug, Fachkonzept 18.7, E-55) und braucht dafür
     * einen Weg nach draußen; das interne Netz „ki“ allein reicht nicht.
     */
    #[Test]
    public function der_hintergrund_kann_das_adressverzeichnis_laden(): void
    {
        $compose = (string) file_get_contents(base_path('compose.yaml'));
        $this->assertMatchesRegularExpression('/^  hintergrund:\n(?:    .*\n|\n)*?    networks: \[[^\]]*\bintern\b[^\]]*\]$/m', $compose);
        $this->assertStringNotContainsString('adressdienst:', $compose);
    }

    #[Test]
    public function das_netz_des_sprachmodells_hat_keinen_weg_nach_draussen(): void
    {
        $compose = (string) file_get_contents(base_path('compose.yaml'));
        $this->assertMatchesRegularExpression('/^  ki:\n    internal: true$/m', $compose);
    }

    /** @return array<string, array{string}> */
    public static function skripte(): array
    {
        return [
            'Aktualisieren von Hand' => ['scripts/deploy/fundus-aktualisieren.sh'],
        ];
    }

    #[Test]
    #[DataProvider('skripte')]
    public function die_skripte_nennen_nur_dienste_der_compose_datei(string $datei): void
    {
        $compose = (string) file_get_contents(base_path('compose.yaml'));
        $skript = (string) file_get_contents(base_path($datei));

        preg_match_all('/docker compose (?:pull|up -d(?: --remove-orphans)?) ((?:[a-z]+ ?)+)$/m', $skript, $treffer);

        $this->assertNotEmpty($treffer[1]);
        foreach ($treffer[1] as $zeile) {
            foreach (explode(' ', trim($zeile)) as $dienst) {
                $this->assertMatchesRegularExpression('/^  '.$dienst.':$/m', $compose, "Dienst {$dienst} fehlt in compose.yaml");
            }
        }
    }

    /**
     * Ein Profil haben nur das Sprachmodell (wahlweise, 4.12.2026: ohne COMPOSE_PROFILES=ki holt Compose sein
     * Image von 8,5 GB nicht) und der Bankabruf (8.12.2026). Alle Fundus-Dienste und die Datenbank starten immer.
     */
    #[Test]
    public function nur_sprachmodell_und_bankabruf_haben_ein_profil(): void
    {
        $compose = (string) file_get_contents(base_path('compose.yaml'));

        $this->assertSame(2, substr_count($compose, 'profiles:'));
        $this->assertMatchesRegularExpression('/^    profiles: \[ki\]$/m', $this->dienst('ki'));
        $this->assertMatchesRegularExpression('/^    profiles: \[bank\]$/m', $this->dienst('bank'));
    }

    #[Test]
    public function das_aktualisierungsskript_ist_gueltige_shell_und_ausfuehrbar(): void
    {
        $pfad = base_path('scripts/deploy/fundus-aktualisieren.sh');

        $this->assertTrue(is_executable($pfad));
        exec('sh -n '.escapeshellarg($pfad).' 2>&1', $ausgabe, $ergebnis);
        $this->assertSame(0, $ergebnis, implode("\n", $ausgabe));
    }

    /** Text eines Dienstes in compose.yaml (bis zum nächsten Dienst oder Abschnitt) */
    private function dienst(string $name): string
    {
        $compose = (string) file_get_contents(base_path('compose.yaml'));
        $this->assertSame(1, preg_match('/^  '.$name.':\n(.*?)(?=^  [a-z]+:\n|^[a-z]+:)/ms', $compose, $treffer), "Dienst {$name} fehlt");

        return $treffer[1];
    }

    #[Test]
    public function nur_der_migrationsdienst_kennt_die_eigentuemer_kennwoerter(): void
    {
        // E-06, Sicherheitsprüfung 19.11.2026 (H3): Wer Code in der Anwendung ausführt, ist nicht Eigentümer
        foreach (['app', 'hintergrund'] as $name) {
            $dienst = $this->dienst($name);
            $this->assertStringNotContainsString('.env.owner', $dienst, "{$name} darf .env.owner nicht lesen");
            $this->assertStringNotContainsString('OWNER', $dienst);
            $this->assertStringNotContainsString('POSTGRES_PASSWORD', $dienst);
            $this->assertMatchesRegularExpression('/migration:\s+condition: service_completed_successfully/', $dienst, "{$name} wartet auf die Migration");
        }
        $migration = $this->dienst('migration');
        $this->assertStringContainsString('- .env.owner', $migration);
        $this->assertStringContainsString('fundus:erststart', $migration);
        $this->assertStringContainsString('restart: "no"', $migration);
        $this->assertStringNotContainsString('fundus:erststart', (string) file_get_contents(base_path('docker/frankenphp/start.sh')));
    }

    #[Test]
    #[DataProvider('alleSkripte')]
    public function die_betriebsskripte_sind_gueltige_shell(string $datei): void
    {
        exec('sh -n '.escapeshellarg(base_path($datei)).' 2>&1', $ausgabe, $ergebnis);
        $this->assertSame(0, $ergebnis, implode("\n", $ausgabe));
    }

    #[Test]
    public function die_gesundheitspruefung_nach_dem_update_fragt_unter_localhost(): void
    {
        // Fundus antwortet nur unter dem Host aus APP_URL und localhost (H1); mit FUNDUS_BIND hieße der Host
        // sonst wie die IP, und die Prüfung bekäme immer 400
        foreach (['scripts/deploy/fundus-aktualisieren.sh'] as $datei) {
            $inhalt = (string) file_get_contents(base_path($datei));
            $this->assertMatchesRegularExpression("~curl [^\n]*-H 'Host: localhost'[^\n]*/up~", $inhalt, $datei);
            $this->assertStringContainsString('--max-time', $inhalt, $datei);
        }
    }

    #[Test]
    public function hintergrund_hat_keine_webserver_pruefung(): void
    {
        $this->assertMatchesRegularExpression('/^    healthcheck:\n      disable: true$/m', $this->dienst('hintergrund'));
    }

    /** @return array<string, array{string}> */
    public static function alleSkripte(): array
    {
        return [
            'Aktualisieren' => ['scripts/deploy/fundus-aktualisieren.sh'],
            'Sichern' => ['scripts/sicherung/fundus-sichern.sh'],
            'Wiederherstellen' => ['scripts/sicherung/fundus-wiederherstellen.sh'],
            'Werkzeug ./fundus' => ['scripts/betrieb/fundus'],
            'KI-Modell' => ['docker/ki/modell-laden.sh'],
        ];
    }

    /**
     * ./fundus holt seine Abläufe bei jedem Aufruf aus dem Image (4.12.2026). Ein Pfad, den es nennt, muss es im
     * Repository und damit im Image geben, sonst bricht der Befehl erst auf dem Server ab.
     */
    #[Test]
    public function das_werkzeug_nennt_nur_vorhandene_ablaeufe(): void
    {
        $pfad = base_path('scripts/betrieb/fundus');
        $this->assertTrue(is_executable($pfad));
        preg_match_all('/skript=(\S+)/', (string) file_get_contents($pfad), $treffer);

        $this->assertCount(5, $treffer[1]);
        foreach ($treffer[1] as $ablauf) {
            $this->assertFileExists(base_path($ablauf), "./fundus nennt {$ablauf}");
        }
    }

    /** Ältere Serverordner rufen diese Pfade beim ersten Update noch selbst auf (aktualisieren.sh von vor dem 4.12.2026). */
    #[Test]
    public function die_pfade_fuer_aeltere_serverordner_bleiben(): void
    {
        foreach (['scripts/deploy/fundus-aktualisieren.sh', 'scripts/sicherung/fundus-sichern.sh', 'scripts/sicherung/fundus-wiederherstellen.sh', 'docker/ki', 'docker/postgres/rollen.sql'] as $pfad) {
            $this->assertFileExists(base_path($pfad));
        }
    }
}
