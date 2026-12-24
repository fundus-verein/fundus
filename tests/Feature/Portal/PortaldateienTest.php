<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Seiten\PostUndDokumente\Portaldateiliste;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Portal\Portaldateien;
use App\Portal\Portalzugang;
use App\Regelwerke\Papiervorlagen;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** PDF-Dateien im Portal (Fachkonzept 15.2) und Papiervorlagen (12.5). Daten erfunden. */
final class PortaldateienTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $mia;

    private int $uli;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('dokumente');
        // Vor dem echten Heute: Die Portal-Anmeldung prüft mit current_date der Datenbank
        $this->travelTo('2026-03-01 10:00');
        $this->parameter('portal.aktiv', true);
        $partner = app(Partnerverwaltung::class);
        $this->mia = $partner->personAnlegen('2020-01-01', ['vorname' => 'Mia', 'nachname' => 'Mitglied'], email: 'mia@example.org');
        $this->uli = $partner->personAnlegen('2020-01-01', ['vorname' => 'Uli', 'nachname' => 'Gast'], email: 'uli@example.org');
        app(Mitgliederverwaltung::class)->aufnehmen($this->mia, '2020-01-01', app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Mitglied', true, true));
        $vorsitz = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($vorsitz, Rolle::Vorsitz, '2020-01-01');
        $this->actingAs($vorsitz);
        Filament::setCurrentPanel('verwaltung');
    }

    private function parameter(string $schluessel, mixed $wert): void
    {
        DB::transaction(function () use ($schluessel, $wert): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Satzung (Test)');
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Test', kommentar: 'Test', heute: '2020-01-01');
        });
    }

    private function dokument(string $name = 'elternbrief.pdf', string $inhalt = "%PDF-1.4\nElternbrief\n%%EOF"): int
    {
        $pfad = tempnam(sys_get_temp_dir(), 'pd');
        file_put_contents((string) $pfad, $inhalt);

        return app(Dokumente::class)->ablegen((string) $pfad, $name, 'Elternbrief', Eingangsweg::Upload, '2026-03-01', 'schriftverkehr');
    }

    #[Test]
    public function mitglieder_laden_die_datei_herunter_andere_nicht(): void
    {
        $dienst = app(Portaldateien::class);
        $id = $dienst->veroeffentlichen($this->dokument(), 'Elternbrief März', 'Termine', true, '2026-03-01', '2026-03-31');
        $spaeter = $dienst->veroeffentlichen($this->dokument('b.pdf', "%PDF-1.4\nB\n%%EOF"), 'Später', null, false, '2026-04-01', null);
        $this->assertSame(['geplant', 'sichtbar'], array_column($dienst->liste('2026-03-01'), 'stand'));

        $this->actingAs(app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1'), 'portal');
        $this->get(route('portal.start'))->assertOk()->assertSee('Dateien des Vereins');
        $this->get(route('portal.dateien'))->assertOk()->assertSee('Elternbrief März')->assertSee('Termine')->assertDontSee('Später');
        $this->get(route('portal.datei', $id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('portal.datei', $spaeter))->assertNotFound();

        $this->actingAs(app(Portalzugang::class)->registrieren($this->uli, 'uli@example.org', 'sehr-geheim-1'), 'portal');
        $this->get(route('portal.datei', $id))->assertNotFound();
        $this->get(route('portal.start'))->assertDontSee('Dateien des Vereins');
    }

    #[Test]
    public function zurueckgezogen_ist_sofort_weg_und_nur_pdf_ohne_person(): void
    {
        $dienst = app(Portaldateien::class);
        $dokument = $this->dokument();
        $id = $dienst->veroeffentlichen($dokument, 'Elternbrief', null, true, '2026-03-01', null);
        $this->assertCount(1, $dienst->fuer($this->mia, '2026-03-01'));
        Livewire::test(Portaldateiliste::class)->assertOk()->assertSee('Elternbrief')->callTableAction('zurueckziehen', (string) $id)->assertNotified('Gespeichert');
        $this->assertSame([], $dienst->fuer($this->mia, '2026-03-01'));
        $this->assertSame('beendet', $dienst->liste('2026-03-01')[0]->stand);

        app(Dokumente::class)->partnerBezug($dokument, $this->mia);
        $this->expectExceptionMessage('gehört zu einer Person');
        $dienst->veroeffentlichen($dokument, 'Nein', null, true, '2026-03-01', null);
    }

    #[Test]
    public function ohne_recht_keine_veroeffentlichung(): void
    {
        $this->actingAs($this->konto('Niemand'));
        $this->expectException(\DomainException::class);
        app(Portaldateien::class)->veroeffentlichen($this->dokument(), 'X', null, true, '2026-03-01', null);
    }

    #[Test]
    public function papiervorlagen_mit_code_nur_bei_offenem_formular(): void
    {
        $vorlagen = app(Papiervorlagen::class);
        $this->parameter('lastschrift.glaeubiger_id', 'DE98ZZZ09999999999');
        $this->parameter('lastschrift.name_bei_bank', 'Testverein');
        foreach (array_keys(Papiervorlagen::ARTEN) as $art) {
            $this->assertStringStartsWith('%PDF-', $vorlagen->pdf($art, '2026-03-01'), $art);
        }
        $this->assertFalse($vorlagen->oeffentlich('mitgliedsantrag'));
        $this->get(route('formulare.papier', 'mitgliedsantrag'))->assertNotFound();
        $this->get(route('formulare.papier', 'kuendigung'))->assertNotFound();
        foreach (['formulare.mitgliedsantrag_aktiv' => true, 'verein.impressum' => 'Impressum', 'verein.datenschutzhinweise' => 'Hinweise'] as $s => $w) {
            $this->parameter($s, $w);
        }
        $this->get(route('formulare.papier', 'mitgliedsantrag'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('formulare.mitgliedsantrag'))->assertOk()->assertSee('Formular zum Ausdrucken');
    }
}
