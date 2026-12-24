<?php

declare(strict_types=1);

namespace Tests\Feature\Auslagen;

use App\Auslagen\Auslagenantraege;
use App\Filament\Seiten\Kassenbuch\Auslagenliste;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Portal\Portalzugang;
use App\Spenden\Spenden;
use App\Spenden\Verrechnungen;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Beschluesse;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Auslagenerstattung (Fachkonzept 10.13, I21). Daten erfunden. */
final class AuslagenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string IBAN = 'DE89370400440532013000';

    private Auslagenantraege $dienst;

    private int $mia;

    private User $portal;

    private User $kasse;

    private User $vorsitz;

    private int $kategorie;

    private int $giro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('dokumente');
        // Vor dem echten Heute: Die Portal-Anmeldung prüft mit current_date der Datenbank
        $this->travelTo('2026-03-01 10:00');
        $this->dienst = app(Auslagenantraege::class);
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('portal.aktiv', now()->toDateString(), true);
            // Auslagen im Portal sind ab Werk aus (portal.auslagen, 27.11.2026)
            app(Vereinsparameter::class)->festlegen('portal.auslagen', now()->toDateString(), true);
        });
        app(Geschaeftsjahre::class)->anlegen(2026);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2026-01-01', 'Testgiro');
        $this->kategorie = app(Buchungskategorien::class)->mitSphaere('2026-01-01', 'Testmaterial', Richtung::Beides, Sphaere::Ideell);

        $this->mia = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Mia', 'nachname' => 'Auslage'], email: 'mia@example.org');
        $this->portal = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');
        $this->kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($this->kasse, Rolle::Kasse);
        $this->vorsitz = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($this->vorsitz, Rolle::Vorsitz);
    }

    private function einreichen(string $art = 'erstattung'): int
    {
        return $this->dienst->einreichen((int) $this->portal->id, $this->mia, $art, [
            ['datum' => '2026-02-10', 'zweck' => 'Kuchenzutaten', 'betrag' => '22.50', 'pfad' => $this->bild(), 'dateiname' => 'bon.png'],
            ['datum' => '2026-02-11', 'zweck' => 'Fahrt zum Großmarkt', 'kilometer' => 25],
        ], $art === 'erstattung' ? self::IBAN : null, null);
    }

    private function bild(): string
    {
        $bild = imagecreatetruecolor(40, 40);
        imagefill($bild, 0, 0, (int) imagecolorallocate($bild, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        $pfad = (string) tempnam(sys_get_temp_dir(), 'bon');
        imagepng($bild, $pfad);

        return $pfad;
    }

    private function pruefen(int $id, ?int $beschluss = null): void
    {
        $this->actingAs($this->kasse);
        $zuordnung = [];
        foreach ($this->dienst->positionen($id) as $p) {
            $zuordnung[(int) $p->id] = ['kategorie' => $this->kategorie, 'projekt' => null];
        }
        $this->dienst->pruefen($id, $zuordnung, $beschluss);
    }

    #[Test]
    public function vom_einreichen_bis_zur_buchung(): void
    {
        $id = $this->einreichen();
        $this->assertSame('30.00', $this->dienst->summe($id), '22,50 € und 25 km zu 0,30 €');
        $this->assertStringNotContainsString(self::IBAN, (string) DB::table('auslagenantrag')->value('iban_verschluesselt'));

        $this->pruefen($id);
        $this->actingAs($this->vorsitz);
        $this->assertSame(1, $this->dienst->freizugeben((int) $this->vorsitz->id));
        $this->dienst->freigeben($id);

        $this->actingAs($this->kasse);
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2026-03-01', '-30.00', ['verwendungszweck' => 'Auslagen Mia']);
        $buchung = $this->dienst->buchen($id, $umsatz);

        $this->assertSame('gebucht', $this->dienst->liste()[0]->stand);
        $this->assertSame(2, DB::table('belegverknuepfung')->where('buchung_id', $buchung)->count());
        $this->assertSame('-30.00', (string) DB::scalar('select sum(betrag::numeric)::text from buchung_zeile where buchung_id = ?', [$buchung]));
    }

    #[Test]
    public function markierte_freigeben_und_als_ausgezahlt_vermerken(): void
    {
        $geprueft = $this->einreichen();
        $this->pruefen($geprueft);
        $offen = $this->einreichen();
        Filament::setCurrentPanel('verwaltung');

        // Nur geprüfte werden freigegeben, der Rest übersprungen
        $this->actingAs($this->vorsitz);
        Livewire::test(Auslagenliste::class)->selectTableRecords([(string) $geprueft, (string) $offen])
            ->callAction(TestAction::make('alleFreigeben')->table()->bulk())->assertNotified('1 Antrag freigegeben');

        $this->actingAs($this->kasse);
        Livewire::test(Auslagenliste::class)->selectTableRecords([(string) $geprueft, (string) $offen])
            ->callAction(TestAction::make('alleAusgezahlt')->table()->bulk(), ['am' => '2026-03-01'])->assertNotified('1 Antrag als ausgezahlt vermerkt');
        $this->assertSame('ausgezahlt', collect($this->dienst->liste())->firstWhere('id', $geprueft)?->stand);
    }

    #[Test]
    public function den_eigenen_antrag_gibt_niemand_frei(): void
    {
        $id = $this->einreichen();
        $this->pruefen($id);

        // Vorsitz ist dieselbe Person wie die Antragstellerin, mit zweitem Konto
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
            DB::insert("insert into benutzer_partner (user_id, partner_id, gueltig, zweitkonto) values (?, ?, daterange('2025-01-01', null), true)", [$this->vorsitz->id, $this->mia]);
        });
        $this->actingAs($this->vorsitz);
        try {
            $this->dienst->freigeben($id);
            $this->fail('eigener Antrag freigegeben');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('gibt eine andere Person frei', $e->getMessage());
        }

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('I21');
        DB::transaction(function () use ($id): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'am Dienst vorbei');
            DB::table('auslagenantrag')->where('id', $id)->update(['ergebnis' => 'freigegeben', 'entschieden_am' => now(), 'entschieden_von' => $this->vorsitz->id]);
        });
    }

    #[Test]
    public function wer_prueft_gibt_nicht_frei(): void
    {
        $this->aktiveRolle($this->kasse, Rolle::Vorsitz);
        $id = $this->einreichen();
        $this->pruefen($id);
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Vier-Augen');
        $this->dienst->freigeben($id);
    }

    #[Test]
    public function verzicht_braucht_eine_vorher_gueltige_regel(): void
    {
        $vorstand = app(Gremien::class)->organ(Gremienart::Vorstand) ?? app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Vorstand', 'V');
        $regel = fn (string $ab): int => app(Beschluesse::class)->erfassen($vorstand, $ab, 'sitzung', 'Erstattung', 'Auslagen werden erstattet.', dauerwirkung: true);
        $id = $this->einreichen('verzicht');
        foreach ([null, $regel('2026-02-20')] as $beschluss) {
            try {
                $this->pruefen($id, $beschluss);
                $this->fail('ohne passende Regel');
            } catch (\DomainException) {
            }
        }
        $this->pruefen($id, $regel('2025-01-01'));
        $this->actingAs($this->vorsitz);
        $this->dienst->freigeben($id);
        $this->assertSame('Verzicht angenommen', $this->dienst->liste()[0]->stand);

        // Aufwandsspende mit Verrechnung: Aufwand aus den geprüften Positionen, Belege des Antrags (9.1)
        $this->actingAs($this->kasse);
        $einnahme = app(Buchungskategorien::class)->mitSphaere('2026-01-01', 'Testspende', Richtung::Einnahme, Sphaere::Ideell);
        $spende = app(Spenden::class)->ausVerzicht($id);
        $buchung = app(Verrechnungen::class)->buchen($spende, $einnahme, null);
        $this->assertSame('0.00', (string) DB::table('buchung_zeile')->where('buchung_id', $buchung)->sum('betrag'));
        $this->assertSame(3, DB::table('buchung_zeile')->where('buchung_id', $buchung)->count());
        $this->assertSame(2, DB::table('belegverknuepfung')->where('buchung_id', $buchung)->count());
    }

    #[Test]
    public function im_portal_einreichen_und_in_der_liste_sehen(): void
    {
        $this->actingAs($this->portal, 'portal');
        $this->post(route('portal.auslagen'), ['art' => 'erstattung', 'iban' => 'DE89 3704 0044 0532 0130 00', 'position' => [
            ['datum' => '2026-02-10', 'zweck' => 'Porto', 'betrag' => '1.012,50', 'beleg' => UploadedFile::fake()->image('bon.jpg')], ['datum' => null],
        ]])->assertRedirect(route('portal.auslagen'))->assertSessionHasNoErrors();
        $this->get(route('portal.auslagen'))->assertOk()->assertSee('1.012,50');
        $this->post(route('portal.auslagen'), ['art' => 'erstattung', 'iban' => self::IBAN, 'position' => [['datum' => '2026-02-10', 'zweck' => 'ohne Beleg', 'betrag' => '5']]])
            ->assertSessionHasErrors('auslagen');

        $this->actingAs($this->kasse);
        Filament::setCurrentPanel('verwaltung');
        Livewire::test(Auslagenliste::class)->assertOk()->assertSee('Mia Auslage')->assertDontSee(self::IBAN)
            ->assertSee('Eingereicht von');
    }
}
