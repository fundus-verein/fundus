<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Kommunikation\PersoenlicheNachrichten;
use App\Kommunikation\Vorlagen;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Eigene Vorlagen unter eigenem Namen neben der Standardvorlage eines Zwecks (Fachkonzept 11.3, 5.12.2026). Daten erfunden. */
final class EigeneVorlagenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Vorlagen $vorlagen;

    private PersoenlicheNachrichten $dienst;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo('2026-05-04 10:00');
        $this->vorlagen = app(Vorlagen::class);
        $this->dienst = app(PersoenlicheNachrichten::class);
        $this->alsRolle('Schrift', Rolle::Schriftfuehrung);
        $this->vorlagen->anlegen('persoenlich', 'beide', '2026-01-01', 'Persönliche Nachricht', '{{betreff}}', "{{briefanrede}},\n\n{{nachrichtentext}}\n\nViele Grüße");
    }

    private function alsRolle(string $name, Rolle $rolle): void
    {
        $user = $this->mitZweitemFaktor($this->konto($name));
        $this->aktiveRolle($user, $rolle, '2020-01-01');
        $this->actingAs($user);
    }

    private function eigene(string $zweck = 'persoenlich', string $name = 'Erstattung: Kündigung nicht erfasst'): int
    {
        return $this->vorlagen->anlegen($zweck, 'email', '2026-01-01', $name, 'Ihre Kündigung',
            "{{briefanrede}},\n\nwir erstatten Ihnen ‹Betrag›.\n\nViele Grüße", eigen: true);
    }

    #[Test]
    public function eine_eigene_vorlage_aendert_die_vorbelegung_nicht_und_steht_in_eigener_gruppe(): void
    {
        $standard = $this->dienst->vorlage('email');
        $eigene = $this->eigene();

        $this->assertSame($standard, $this->dienst->vorlage('email'), 'die neueste Vorlage des Zwecks ist nicht mehr automatisch die Vorbelegung');
        $this->assertSame(['Vorlagen' => [$standard => 'Persönliche Nachricht'], 'Eigene Vorlagen' => [$eigene => 'Erstattung: Kündigung nicht erfasst']],
            $this->dienst->auswahlInGruppen('email'));
        $this->assertSame([], $this->dienst->auswahlInGruppen('brief')['Eigene Vorlagen'] ?? [], 'nur für E-Mail angelegt');
    }

    #[Test]
    public function eine_eigene_vorlage_unter_einem_anlass_uebernimmt_keine_automatik(): void
    {
        $bestaetigung = $this->vorlagen->anlegen('kuendigungsbestaetigung', 'email', '2026-01-01', 'Kündigungsbestätigung', 'Bestätigung', "{{briefanrede}},\n\nbestätigt.");
        $this->eigene('kuendigungsbestaetigung', 'Bestätigung mit Erstattung');

        $this->assertSame(['email' => $bestaetigung], $this->vorlagen->jeKanal('kuendigungsbestaetigung'));
        $this->assertSame(1, DB::table('vorlage_je_kanal')->where('zweck', 'kuendigungsbestaetigung')->count(), 'die Sicht kennt nur die Standardvorlage');
        $this->assertSame(2, DB::table('vorlage_waehlbar')->where('zweck', 'kuendigungsbestaetigung')->count());
    }

    #[Test]
    public function die_kasse_legt_eigene_vorlagen_an_aber_keine_standardvorlage(): void
    {
        $this->alsRolle('Kasse', Rolle::Kasse);
        $id = $this->eigene();
        $this->assertTrue((bool) DB::table('vorlage')->where('id', $id)->value('eigen'));
        $this->vorlagen->neueFassung($id, '2026-05-04', 'Erstattung', 'Ihre Kündigung', 'Neuer Text {{briefanrede}}', 'kürzer');

        $this->expectExceptionMessage('Rundmail an alle');
        $this->vorlagen->anlegen('persoenlich', 'email', '2026-01-01', 'Standard', 'B', 'T');
    }

    #[Test]
    public function eine_standardvorlage_bekommt_die_kasse_nicht_neu_gefasst(): void
    {
        $standard = (int) $this->dienst->vorlage('email');
        $this->alsRolle('Kasse', Rolle::Kasse);
        $this->assertFalse($this->vorlagen->darfAendern($standard));
        $this->expectExceptionMessage('Rundmail an alle');
        $this->vorlagen->neueFassung($standard, '2026-05-04', 'X', 'B', 'T', 'Grund');
    }

    #[Test]
    public function nicht_mehr_anbieten_loest_nur_eigene_ab(): void
    {
        $eigene = $this->eigene();
        $this->vorlagen->eigeneAbloesen($eigene);
        $this->assertArrayNotHasKey($eigene, $this->dienst->auswahl('email'));
        $this->assertNotNull(DB::table('vorlage')->where('id', $eigene)->value('abgeloest_am'));

        $this->expectExceptionMessage('Nur eigene Vorlagen');
        $this->vorlagen->eigeneAbloesen((int) $this->dienst->vorlage('email'));
    }

    #[Test]
    public function aus_dem_schreib_dialog_als_eigene_vorlage_speichern(): void
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Eva', 'nachname' => 'Beispiel'],
            anschrift: ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim'], email: 'eva@example.org');
        Filament::setCurrentPanel('verwaltung');

        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->mountAction('mailSchreiben')
            ->setActionData(['betreff' => 'Ihre Kündigung', 'text' => "{{briefanrede}},\n\nwir erstatten ‹Betrag›."])
            ->mountAction('alsVorlageSpeichern')
            ->assertSchemaStateSet(['bezeichnung' => 'Ihre Kündigung', 'zweck' => 'persoenlich', 'kanal' => 'beide'])
            ->setActionData(['bezeichnung' => 'Erstattung'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertActionMounted('mailSchreiben');

        $v = DB::table('vorlage')->where('eigen', true)->first();
        $this->assertInstanceOf(\stdClass::class, $v);
        $f = $this->vorlagen->fassung((int) $v->id, '2026-05-04');
        $this->assertSame(['persoenlich', 'beide', 'Erstattung', 'Ihre Kündigung', "{{briefanrede}},\n\nwir erstatten ‹Betrag›."],
            [$v->zweck, $v->kanal, $f?->bezeichnung, $f?->betreff, $f?->text]);
        $this->assertSame(0, DB::table('nachricht')->count(), 'der Schreib-Dialog hat noch nichts erzeugt');
    }
}
