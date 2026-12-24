<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Filament\Querverweise;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoauszuege;
use App\Models\Dokument;
use App\Models\Kontoumsatz;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Kontoauszug-XML und Kontoumsätze verweisen aufeinander (23.11.2026): vom Dokument zu den Umsätzen (Konto und
 * Tage des Auszugs), vom Umsatz und von der Buchung zurück zur Datei der Bank. Der eingelesene Auszug gilt als erledigt.
 */
final class KontoauszugVerweiseTest extends TestCase
{
    use DatabaseTransactions;
    use ErfundeneKontoauszuege;
    use MitRollen;

    private int $giro;

    private int $dokument;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro', iban: 'DE02 1203 0000 0000 2020 51');

        $pfad = tempnam(sys_get_temp_dir(), 'test').'.xml';
        file_put_contents($pfad, self::camt053([
            ['tag' => '2027-02-01', 'betrag' => '10.22', 'name' => 'Erika Beispiel', 'iban' => self::MITGLIED_IBAN, 'zweck' => 'Beitrag 2027', 'ref' => 'BANK-0001'],
            ['tag' => '2027-02-03', 'betrag' => '-4.90', 'name' => 'Testbank', 'zweck' => 'Kontoführung', 'ref' => 'BANK-0002'],
        ]));
        app(Kontoauszuege::class)->einlesen($pfad, 'auszug.xml');
        $this->dokument = (int) DB::table('kontoauszug')->value('dokument_id');

        $user = $this->mitZweitemFaktor($this->konto('Kassenwart'));
        $this->aktiveRolle($user, Rolle::Kasse);
        $this->actingAs($user);
    }

    #[Test]
    public function das_dokument_zeigt_die_umsaetze_und_fuehrt_zur_kontoumsatzliste(): void
    {
        $html = Dokumentliste::ansicht($this->dokument)->render();

        $this->assertStringContainsString('Erika Beispiel', $html);
        $this->assertStringContainsString('Testgiro · 01.02.2027–03.02.2027', $html);
        $link = (string) Querverweise::umsaetzeZumAuszug($this->giro, '2027-02-01', '2027-02-03');
        $this->assertStringContainsString(e($link), $html);
        $this->assertStringNotContainsString('dokumentvorschau" src', $html);

        // Eingelesen heißt erledigt: Die Umsätze stehen im Kassenbuch, ein eigener Beleg ist nicht nötig
        $this->assertFalse(Dokument::liste()->findOrFail($this->dokument)->offen);
    }

    #[Test]
    public function die_kontoumsatzliste_filtert_auf_konto_und_tage(): void
    {
        $alle = Kontoumsatz::query()->where('geldkonto_id', $this->giro)->orderBy('id')->get();

        Livewire::withQueryParams(['tableFilters' => ['geldkonto_id' => ['value' => $this->giro], 'zeitraum' => ['von' => '2027-02-01', 'bis' => '2027-02-03']]])
            ->test(Kontoumsatzliste::class)
            ->assertCanSeeTableRecords($alle)
            ->assertSeeText('Tage 01.02.2027–03.02.2027')
            ->filterTable('zeitraum', ['von' => '2027-02-03', 'bis' => '2027-02-03'])
            ->assertCanSeeTableRecords($alle->slice(1))
            ->assertCanNotSeeTableRecords($alle->take(1));
    }

    #[Test]
    public function vom_umsatz_zurueck_zur_datei_der_bank(): void
    {
        $umsatz = Kontoumsatz::liste()->where('kontoumsatz.geldkonto_id', $this->giro)->firstOrFail();

        $this->assertSame($this->dokument, $umsatz->auszug_dokument_id);
        $this->assertSame(Querverweise::dokument($this->dokument), Querverweise::auszugZumUmsatz($umsatz->id));
        $this->assertStringContainsString('tableActionRecord='.$this->dokument, (string) Querverweise::auszugZumUmsatz($umsatz->id));

        // Ein von Hand erfasster Umsatz hat keine Datei
        $this->assertNull(Querverweise::auszugZumUmsatz(999999));
    }
}
