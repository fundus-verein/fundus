<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Contracts\Foundation\Application;

/**
 * Mindestalter in den Tests: aus, wenn der Test nichts anderes sagt.
 *
 * Ab Werk nimmt Fundus erst ab 18 Jahren auf (mitgliedschaft.mindestalter, Audit 22.12.2026, D-05) und verlangt dafür das
 * Geburtsdatum. Die meisten Tests nehmen Personen auf, deren Alter nichts zur Sache tut. Darum lesen sie als Vorgabe 0.
 * Ein eigener Wert des Vereins (festlegen()) geht wie immer vor. Tests, die die echte Vorgabe brauchen, setzen
 * `protected bool $mindestalterAbWerk = true;`.
 */
final class Mindestalter
{
    public static function ausschalten(Application $app): void
    {
        $app->afterResolving(Vereinsparameter::class, function (Vereinsparameter $parameter): void {
            (function (): void {
                /** @var Vereinsparameter $this */
                $definition = clone $this->definition('mitgliedschaft.mindestalter');
                $definition->vorgabe = '0';
                $this->definitionen['mitgliedschaft.mindestalter'] = $definition;
            })->call($parameter);
        });
        // Vor dem ersten Test eines Laufs hat der Katalogabgleich den Dienst schon aufgelöst; ohne Vergessen gälte dort noch 18
        $app->forgetInstance(Vereinsparameter::class);
    }
}
