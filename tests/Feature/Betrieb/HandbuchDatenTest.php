<?php

declare(strict_types=1);

namespace Tests\Feature\Betrieb;

use Database\Seeders\HandbuchDatenSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Die Handbuch-Daten (docs/handbuch/screenshots.md) laufen auf einer leeren Datenbank durch und füllen die
 * Bereiche, die die Screenshots zeigen. Bricht eine Änderung an einem Dienst den Seeder, fällt das hier auf
 * und nicht erst beim nächsten Erneuern der Bilder. Gruppe „langsam“ (gut 6 s): läuft in der CI (im PR nur, wenn betroffen: scripts/ci-aenderungen.sh), lokal
 * mit `composer tests-schnell` nicht (docs/technik/cloud-umgebung.md).
 */
#[Group('langsam')]
final class HandbuchDatenTest extends TestCase
{
    use DatabaseTransactions;

    /** Auch die Beispieldaten müssen sich mit den Vorgaben ab Werk einspielen lassen */
    protected bool $mindestalterAbWerk = true;

    #[Test]
    public function handbuch_daten_lassen_sich_einspielen_und_zweimal_ohne_doppelte_zeilen(): void
    {
        Storage::fake('dokumente');

        $this->seed(HandbuchDatenSeeder::class);
        $zaehlen = fn (): array => [
            'mitgliedschaft' => DB::table('mitgliedschaft')->count(),
            'beitragslauf' => DB::table('beitragslauf')->count(),
            'veranstaltung' => DB::table('veranstaltung')->count(),
            'inventargegenstand' => DB::table('inventargegenstand')->count(),
            'versammlung' => DB::table('versammlung')->where('status', 'eingeladen')->count(),
            'aussendung' => DB::table('aussendung')->count(),
            'abstimmung' => DB::table('abstimmung')->count(),
            'gruppe' => DB::table('gruppe')->count(),
            'ausgang' => DB::table('nachricht_ausgang')->count(),
            'eingangsmail' => DB::table('eingangsmail')->count(),
        ];
        $erster = $zaehlen();

        // 6 Demo-Mitgliedschaften + 20 aus den Handbuch-Daten + 3 der Familie Zeller (doppelt geführt, gemeinsames Konto). Ausgang: zwei wartende und die zwei sofort
        // versendeten Mails der Korrespondenz; dazu eine Antwort, eine bestätigte Frage (1.12.2026), eine Kündigung von unbekannter Adresse (9.12.2026) und ein Rückläufer im Postfach und eine hochgeladene
        // Rechnungsmail (EML-Viewer, 24.11.2026). Aussendungen: Einladung zur MV und die vorbereitete Beitragsinformation (27.11.2026)
        $this->assertSame(29, $erster['mitgliedschaft']);
        foreach (['beitragslauf' => 1, 'veranstaltung' => 3, 'inventargegenstand' => 4, 'versammlung' => 1, 'aussendung' => 2, 'abstimmung' => 1, 'gruppe' => 2, 'ausgang' => 4, 'eingangsmail' => 5] as $tabelle => $anzahl) {
            $this->assertSame($anzahl, $erster[$tabelle], $tabelle);
        }
        $this->assertTrue(DB::table('users')->where('email', HandbuchDatenSeeder::PORTAL_EMAIL)->exists());

        $this->seed(HandbuchDatenSeeder::class);
        $this->assertSame($erster, $zaehlen());
    }
}
