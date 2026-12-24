<?php

declare(strict_types=1);

namespace Tests\Feature\Ablage;

use App\Ablage\AblageLoeschliste;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Filament\Seiten\Verwaltung\LoeschlisteAblage;
use App\Filament\Seiten\Verwaltung\Sicherung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Oberfläche der externen Ablage (18.5): Löschliste Ablage, Stand in Verwaltung › Sicherung, Kennwort eingeben (11.7) */
final class AblageOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    #[Test]
    public function loeschliste_ablage_hakt_markierte_auf_einmal_ab(): void
    {
        $this->anmelden(Rolle::Datenschutz);
        $dienst = app(AblageLoeschliste::class);
        $dienst->vormerken('dokumente', 'Mitglieder/2027/a.pdf', 'Dokument in Fundus gelöscht');
        $dienst->vormerken('dokumente', 'Mitglieder/2027/b.pdf', 'Dokument in Fundus gelöscht');
        $ids = DB::table('ablage_loeschung')->pluck('id')->map(fn ($id): string => (string) $id)->all();

        Livewire::test(LoeschlisteAblage::class)->selectTableRecords($ids)
            ->callAction(TestAction::make('alleErledigt')->table()->bulk())->assertNotified('2 Einträge abgehakt')
            ->assertSee('Nichts zu löschen');
        $this->assertSame(2, DB::table('ablage_loeschung')->whereNotNull('erledigt_von')->count());
    }

    #[Test]
    public function loeschliste_ablage_hakt_ab_und_zaehlt_auf_der_startseite(): void
    {
        $user = $this->anmelden(Rolle::Datenschutz);
        app(AblageLoeschliste::class)->vormerken('dokumente', 'Mitglieder/2027/2027-03-01 Kündigung - 1001 Muster, Erika.pdf', 'Dokument in Fundus gelöscht');
        $id = (int) DB::table('ablage_loeschung')->value('id');

        $this->assertContains(['titel' => 'Löschliste Ablage', 'anzahl' => 1, 'url' => LoeschlisteAblage::getUrl()], Arbeitslisten::fuer($user->id));

        Livewire::test(LoeschlisteAblage::class)
            ->assertSee('2027-03-01 Kündigung - 1001 Muster, Erika.pdf')
            ->callAction(TestAction::make('erledigt')->table((string) $id))
            ->assertHasNoActionErrors()->assertNotified('Abgehakt')
            ->assertDontSee('Muster, Erika');
        $this->assertSame((int) $user->id, (int) DB::table('ablage_loeschung')->value('erledigt_von'));
    }

    #[Test]
    public function sicherung_zeigt_den_stand_der_ablage(): void
    {
        $this->anmelden(Rolle::Administrator);
        config(['ablage.ziele.dokumente' => 'nextcloud:Fundus/Dokumente', 'ablage.ziele.export' => null]);
        DB::table('ablage_lauf')->insert(['art' => 'dokumente', 'beginn' => now(), 'ende' => now(), 'erfolg' => false, 'meldung' => 'rclone (Code 1): connection refused']);

        Livewire::test(Sicherung::class)
            ->assertSuccessful()
            ->assertSee('Externe Ablage (Nextcloud)')
            ->assertSee('nextcloud:Fundus/Dokumente')
            ->assertSee('connection refused')
            ->assertSee('Nicht eingerichtet (FUNDUS_ABLAGE_EXPORT');
    }

    #[Test]
    public function kennwort_wird_in_der_dokumentliste_eingegeben(): void
    {
        Storage::fake('dokumente');
        $this->anmelden(Rolle::Vorsitz);
        config(['ablage.pdf_kennwoerter' => null]);
        $wurzel = sys_get_temp_dir().'/fundus-pdf-'.bin2hex(random_bytes(4));
        mkdir($wurzel);
        exec('qpdf --empty '.escapeshellarg("{$wurzel}/leer.pdf"));
        exec('qpdf --encrypt geheim besitzer 256 -- '.escapeshellarg("{$wurzel}/leer.pdf").' '.escapeshellarg("{$wurzel}/zu.pdf"));
        $id = app(Dokumente::class)->ablegen("{$wurzel}/zu.pdf", 'konto.pdf', 'Kontoauszug geschützt', Eingangsweg::EMail, '2027-03-01');

        Livewire::test(Dokumentliste::class)
            ->assertTableActionVisible('kennwort', (string) $id)
            ->callAction(TestAction::make('kennwort')->table((string) $id), ['kennwort' => 'geheim'])
            ->assertHasNoActionErrors()->assertNotified('Kennwortschutz entfernt');
        $this->assertSame(2, DB::table('dokument_version')->where('dokument_id', $id)->count());
        array_map('unlink', glob($wurzel.'/*') ?: []);
        rmdir($wurzel);
    }
}
