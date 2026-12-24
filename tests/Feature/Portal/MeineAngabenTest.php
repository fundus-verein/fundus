<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Merkmale\Datentyp;
use App\Merkmale\Merkmale;
use App\Partner\Partnerverwaltung;
use App\Portal\EigeneMerkmale;
use App\Portal\Portalzugang;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Portal › Meine Angaben: freigegebene freie Merkmale selbst pflegen (Fachkonzept 15.2), über die Seite bis
 * in die Datenbank. Die Regel der Datenbank selbst (nur eigene, nur freigegebene) prüft EigeneMerkmaleTest.
 */
final class MeineAngabenTest extends TestCase
{
    use DatabaseTransactions;

    private int $mia;

    private int $klasse;

    private int $intern;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('portal.aktiv', now()->toDateString(), true);
        });
        $this->mia = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Mia', 'nachname' => 'Portal']);
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
            $id = DB::table('email_adresse')->insertGetId(['partner_id' => $this->mia]);
            DB::insert("insert into email_adresse_zustand (email_adresse_id, gueltig, adresse) values (?, daterange('2020-01-01', null), 'mia@example.org')", [$id]);
        });
        $merkmale = app(Merkmale::class);
        $this->klasse = $merkmale->anlegen('Kind in Klasse', Datentyp::Auswahl, 'person', '2020-01-01', 'mitglieder_sehen',
            'mitgliedsunterlage', ['5a', '5b'], imPortal: true, erlaeuterung: 'Für die Klassenpflegschaft');
        $this->intern = $merkmale->anlegen('Interne Notiz', Datentyp::Text, 'person', '2020-01-01', 'mitglieder_sehen', 'mitgliedsunterlage');

        $user = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');
        $this->actingAs($user, 'portal');
    }

    private function wert(): ?string
    {
        return DB::table('merkmalswert as w')->join('merkmalswert_zustand as z', 'z.merkmalswert_id', '=', 'w.id')
            ->where('w.partner_id', $this->mia)->where('w.merkmalsdefinition_id', $this->klasse)
            ->whereRaw('z.gueltig @> current_date')->value('z.wert');
    }

    #[Test]
    public function zeigt_nur_freigegebene_merkmale(): void
    {
        $this->get('/portal')->assertOk()
            ->assertSee('Kind in Klasse')->assertSee('Für die Klassenpflegschaft')
            ->assertDontSee('Interne Notiz');
    }

    #[Test]
    public function speichern_und_entfernen(): void
    {
        $heute = now()->toDateString();
        $this->from('/portal')->post('/portal/merkmale', ['definition' => $this->klasse, 'wert' => '5b', 'ab' => $heute])
            ->assertRedirect('/portal')->assertSessionHas('status');
        $this->assertSame('5b', $this->wert());
        $this->assertSame('Portal', DB::table('aenderungsprotokoll')->where('tabelle', 'merkmalswert_zustand')->orderByDesc('lfd_nr')->value('quelle'));
        $this->get('/portal')->assertSee('<option value="5b" selected', false);

        $this->from('/portal')->post('/portal/merkmale', ['definition' => $this->klasse, 'wert' => '', 'ab' => $heute])->assertRedirect('/portal');
        $this->assertNull($this->wert());
    }

    #[Test]
    public function nicht_rueckwirkend_nur_gueltige_werte_und_nur_freigegebene_merkmale(): void
    {
        $this->from('/portal')->post('/portal/merkmale', ['definition' => $this->klasse, 'wert' => '5a', 'ab' => now()->subDay()->toDateString()])
            ->assertSessionHasErrors('ab');
        $this->from('/portal')->post('/portal/merkmale', ['definition' => $this->klasse, 'wert' => '9z', 'ab' => now()->toDateString()])
            ->assertSessionHasErrors('wert');
        $this->from('/portal')->post('/portal/merkmale', ['definition' => $this->intern, 'wert' => 'darf nicht', 'ab' => now()->toDateString()])
            ->assertSessionHasErrors('wert');
        $this->assertNull($this->wert());
        $this->assertSame(0, DB::table('merkmalswert')->where('merkmalsdefinition_id', $this->intern)->count());

        // Auch am Formular vorbei nimmt der Dienst nichts Rückwirkendes an
        $this->expectExceptionMessage('frühestens ab heute');
        app(EigeneMerkmale::class)->setzen($this->mia, $this->klasse, now()->subDay()->toDateString(), '5a');
    }
}
