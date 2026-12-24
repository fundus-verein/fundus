<?php

declare(strict_types=1);

/*
 * =============================================================================
 * Alle Tests lokal, so schnell wie möglich (für "composer pruefen")
 * =============================================================================
 * Mit vier Kernen dauert die Suite parallel rund 2 Minuten, nacheinander ein Mehrfaches. Parallel geht sie nur, wenn es
 * je Prozessorkern eine Testdatenbank auf aktuellem Stand gibt (scripts/testdatenbanken-parallel.sh). Fehlt eine oder ist
 * sie veraltet, laufen die Tests wie bisher nacheinander gegen die Datenbank aus der .env, mit einem Hinweis.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

// Umgebung vor dem Start von Laravel merken: Das Laden der .env setzt z. B. APP_ENV, und das ginge sonst an die Tests über
$umgebung = getenv();
$wurzel = dirname(__DIR__);
chdir($wurzel);
require "{$wurzel}/vendor/autoload.php";
$app = require "{$wurzel}/bootstrap/app.php";
$app->make(Kernel::class)->bootstrap();

$kerne = max(1, (int) shell_exec('nproc 2>/dev/null'));
$migrationen = count(glob("{$wurzel}/database/migrations/*.php") ?: []);
$basis = (string) config('database.connections.pgsql_owner.database');

$fehlt = null;
for ($i = 1; $i <= $kerne && $fehlt === null; $i++) {
    config(['database.connections.pgsql_owner.database' => "{$basis}_test_{$i}"]);
    DB::purge('pgsql_owner');
    try {
        if (DB::connection('pgsql_owner')->table('migrations')->count() !== $migrationen) {
            $fehlt = "{$basis}_test_{$i} hat nicht alle Migrationen";
        }
    } catch (Throwable) {
        $fehlt = "{$basis}_test_{$i} fehlt oder ist nicht erreichbar";
    }
}
DB::purge('pgsql_owner');

$befehl = [PHP_BINARY, 'artisan', 'test'];
if ($fehlt === null) {
    // --without-databases muss vor --processes stehen, siehe ci.yml
    array_push($befehl, '--parallel', '--without-databases', "--processes={$kerne}");
} else {
    fwrite(STDERR, "Tests laufen nacheinander: {$fehlt}.\nSchneller geht es nach: scripts/testdatenbanken-parallel.sh {$kerne}\n");
}
$prozess = proc_open($befehl, [STDIN, STDOUT, STDERR], $rohre, $wurzel, $umgebung);
exit($prozess === false ? 1 : proc_close($prozess));
