<?php

declare(strict_types=1);

namespace Tests\Feature\Protokoll;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/**
 * Rauschen raus aus dem Änderungsprotokoll (30.11.2026, Migration protokoll_ohne_arbeitsstand):
 * Arbeitsstand der Hintergrund-Erkennung und Wiederholungen der KI-Vorschläge erzeugen keine Einträge mehr,
 * Ergebnis und Übernahme schon.
 */
final class ArbeitsstandOhneProtokollTest extends TestCase
{
    use DatabaseTransactions;

    private function version(): int
    {
        Storage::fake('dokumente');
        $pfad = (string) tempnam(sys_get_temp_dir(), 'ein');
        file_put_contents($pfad, "%PDF-1.4\n% Arbeitsstand\n%%EOF\n");
        $dokument = app(Dokumente::class)->ablegen($pfad, 'Arbeitsstand.pdf', 'Arbeitsstand', Eingangsweg::Upload, now()->toDateString());

        return (int) DB::table('dokument_version')->where('dokument_id', $dokument)->value('id');
    }

    private function eintraege(string $tabelle): int
    {
        return (int) DB::table('aenderungsprotokoll')->where('tabelle', $tabelle)->count();
    }

    #[Test]
    public function der_erkennungslauf_steht_nicht_im_protokoll(): void
    {
        $version = $this->version();
        $vorher = $this->eintraege('eingangserkennung');

        // Ohne Vorgang: Die Kontextpflicht würde jeden protokollierten Schreibzugriff ablehnen
        DB::table('eingangserkennung')->insertOrIgnore(['dokument_version_id' => $version, 'status' => 'in_arbeit', 'verfahren' => 'Test']);
        DB::table('eingangserkennung')->where('dokument_version_id', $version)->update(['status' => 'fehler', 'fehler' => 'Dienst aus', 'versuche' => 2]);
        DB::table('eingangserkennung')->where('dokument_version_id', $version)->update(['status' => 'fertig', 'fehler' => null]);

        $this->assertSame($vorher, $this->eintraege('eingangserkennung'));
    }

    #[Test]
    public function wiederholungen_eines_ki_vorschlags_stehen_nicht_im_protokoll_das_ergebnis_schon(): void
    {
        $version = $this->version();
        $id = Kontextpflicht::testaufbau(fn (): int => (int) DB::table('ki_vorschlag')->insertGetId(
            ['art' => 'aufnahme', 'dokument_version_id' => $version, 'status' => 'in_arbeit', 'verfahren' => 'Test'],
        ));
        $nachAnlegen = $this->eintraege('ki_vorschlag');

        // Dienst aus, zweiter Versuch: nur Arbeitsstand, ohne Vorgang und ohne Eintrag
        DB::table('ki_vorschlag')->where('id', $id)->update(['status' => 'fehler', 'fehler' => 'Dienst aus', 'naechster_versuch' => now()->addMinutes(30)]);
        DB::table('ki_vorschlag')->where('id', $id)->update(['status' => 'in_arbeit', 'fehler' => null, 'versuche' => 2]);
        $this->assertSame($nachAnlegen, $this->eintraege('ki_vorschlag'));

        // Das Ergebnis steht im Protokoll (Felder nur als „(geändert)“)
        Kontextpflicht::testaufbau(fn () => DB::table('ki_vorschlag')->where('id', $id)->update(['status' => 'fertig', 'felder' => json_encode(['vorname' => 'Erika'])]));
        $this->assertSame($nachAnlegen + 1, $this->eintraege('ki_vorschlag'));
    }
}
