<?php

declare(strict_types=1);

namespace Tests;

use App\Vereinsparameter\KatalogAbgleich;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\ParallelTesting;
use Tests\Support\Kontextpflicht;
use Tests\Support\Mindestalter;

abstract class TestCase extends BaseTestCase
{
    private static bool $katalogAbgeglichen = false;

    /** Gilt die Vorgabe für das Mindestalter wie im Betrieb? Sonst 0 (Tests\Support\Mindestalter) */
    protected bool $mindestalterAbWerk = false;

    /**
     * Parallele Tests (php artisan test --parallel --without-databases):
     * Jeder Testprozess bekommt seine eigene Datenbank "<DB_DATABASE>_test_<n>".
     *
     * Die Umschaltung von Laravel selbst passt hier nicht: Sie würde die Datenbank
     * als fundus_app anlegen und migrieren, und das darf die Anwendungsrolle nicht
     * (E-06). Außerdem schaltet sie nur die Standardverbindung um, nicht pgsql_owner.
     * Darum legt scripts/testdatenbanken-parallel.sh die Datenbanken als Superuser
     * an und migriert sie als fundus_owner; hier zeigen wir nur beide Verbindungen
     * auf die Datenbank des Prozesses.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $token = $app->make(ParallelTesting::class)->token();

        if ($token !== false) {
            $config = $app->make('config');
            $datenbank = $config->get('database.connections.pgsql.database').'_test_'.$token;

            $config->set('database.connections.pgsql.database', $datenbank);
            $config->set('database.connections.pgsql_owner.database', $datenbank);
        }

        // Eigene Ablage je Testprozess: Tests löschen und leeren Ordner (z. B. Einrichtung zurücksetzen) und dürfen nie die
        // Dateien der Entwicklungsinstanz treffen, die aus derselben Arbeitskopie läuft (25.11.2026)
        $wurzel = storage_path('framework/testing/ablage'.($token === false ? '' : '_'.$token));
        $app->make('config')->set('filesystems.disks.local.root', $wurzel);
        $app->make('config')->set('filesystems.disks.dokumente.root', $wurzel.'/dokumente');
        $app->make('config')->set('filesystems.disks.formularanlagen.root', $wurzel.'/formularanlagen');

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Tests fragen nie einen fremden Server (AGENTS.md, Datenschutz): Jede HTTP-Anfrage ohne
        // Http::fake() schlägt fehl, statt still z. B. einen echten Mail- oder KI-Dienst zu erreichen.
        Http::preventStrayRequests();

        // Laravel lässt jede Anmeldung mit Kennwort und jede Kennwort-Rücksetzung mindestens 0,2 s dauern
        // (Timebox gegen Zeitmessung, ob es ein Konto gibt). Im Betrieb bleibt das so; in Tests kostete
        // es nur Wartezeit, bei den zehn Fehlversuchen allein gut 2 s je Test. Kein Test misst Zeiten.
        config()->set('auth.timebox_duration', 0);

        // Die Plattform-Kataloge (z. B. Vereinsparameter) einmal je Testlauf einspielen.
        // Das ist idempotent und läuft als Eigentümer, wie nach einem Update auf dem Server.
        if (! self::$katalogAbgeglichen) {
            $this->app->make(KatalogAbgleich::class)->abgleichen();
            self::$katalogAbgeglichen = true;
        }
        if (! $this->mindestalterAbWerk) {
            Mindestalter::ausschalten($this->app);
        }

        // Jede protokollierte Änderung braucht einen Vorgang (E-07); ein Schreibpfad ohne Kontext::vorgang() wird rot
        Kontextpflicht::einschalten();
    }
}
