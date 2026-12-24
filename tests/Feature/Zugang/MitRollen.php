<?php

declare(strict_types=1);

namespace Tests\Feature\Zugang;

use App\Models\User;
use App\Zugang\Rolle;
use Illuminate\Support\Facades\DB;
use Tests\Support\Kontextpflicht;

/**
 * Hilfen für Tests: Konten und aktive Rollen ohne den ganzen Freigabe-Ablauf.
 *
 * Die Datenbank verlangt auch hier zwei verschiedene Personen (I63); dafür gibt es zwei
 * Zeugen-Konten, die beantragen und freigeben.
 */
trait MitRollen
{
    private ?User $zeugeA = null;

    private ?User $zeugeB = null;

    protected function konto(string $name): User
    {
        return User::factory()->create(['name' => $name]);
    }

    protected function aktiveRolle(User $user, Rolle $rolle, string $ab = '2026-01-01', ?string $bis = null, ?string $bezug = null): int
    {
        // Über lokale Variablen: PHPStan 2.4 vergisst nach dem Aufruf unten, dass die Eigenschaften gesetzt sind
        $zeugeA = $this->zeugeA ??= $this->konto('Zeuge A');
        $zeugeB = $this->zeugeB ??= $this->konto('Zeuge B');

        // Testaufbau am Dienst vorbei (Rollenvergabe mit Zweitfreigabe): eigener Vorgang wegen der Kontextpflicht (E-07)
        return Kontextpflicht::testaufbau(fn (): int => (int) DB::selectOne(
            "insert into rolle_zuweisung (user_id, rolle, gueltig, bezugszeitraum, status, beantragt_von, entschieden_von, entschieden_am)
             values (?, ?, daterange(?::date, ?::date), ?::daterange, 'aktiv', ?, ?, now()) returning id",
            [$user->id, $rolle->value, $ab, $bis, $bezug, $zeugeA->id, $zeugeB->id],
        )->id);
    }

    /**
     * Ein Konto mit zweitem Faktor und diesen Rollen anlegen und damit anmelden. Vorher hatte fast jede Testklasse
     * eine eigene Kopie davon (Analyse 20.11.2026: 40 Stück in elf Spielarten).
     */
    protected function anmelden(Rolle $rolle, Rolle ...$weitere): User
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        foreach ([$rolle, ...$weitere] as $r) {
            $this->aktiveRolle($user, $r);
        }
        $this->actingAs($user);

        return $user;
    }

    /** Zweiten Faktor als eingerichtet markieren (wie nach dem Einrichten in der Oberfläche). */
    protected function mitZweitemFaktor(User $user): User
    {
        $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

        return $user;
    }
}
