<?php

declare(strict_types=1);

namespace Tests\Feature\Einrichtung;

use App\Einrichtung\Betriebsphase;
use App\Einrichtung\EinrichtungNichtMoeglich;
use App\Einrichtung\Einrichtungsstand;
use App\Einrichtung\Zuruecksetzen;
use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigaben;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Portal\Portalzugang;
use App\Vereinsparameter\Parameteraenderungen;
use App\Zugang\Benutzerkonten;
use App\Zugang\Ersteinrichtung;
use App\Zugang\Rolle;
use App\Zugang\Rollenvergabe;
use App\Zugang\RollenvergabeNichtMoeglich;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Betriebsphase „in Einrichtung“ und Abnahme (E-38): Der Administrator richtet allein ein, der Vorstand nimmt
 * den vorgelegten Stand ab, danach gilt der Normalbetrieb. Läuft auf einer leeren Installation wie die
 * Ersteinrichtung; alle Tests rollen ihre Daten zurück.
 */
final class BetriebsphaseTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-18 10:00:00');
        $this->assertTrue(app(Ersteinrichtung::class)->moeglich(), 'Die Testdatenbank sollte keine Rollen enthalten.');
        Notification::fake();
        $this->admin = app(Ersteinrichtung::class)->einrichten('Lena Brandt', 'lena@example.org', 'ein-langes-kennwort')['administrator'];
    }

    private function vorsitzAnlegen(): User
    {
        $vorsitz = User::factory()->create(['name' => 'Thomas Vogt']);
        app(Rollenvergabe::class)->beantragen($this->admin->id, $vorsitz->id, Rolle::Vorsitz, '2026-11-18');

        return $vorsitz;
    }

    #[Test]
    public function die_ersteinrichtung_braucht_nur_den_administrator_und_beginnt_die_einrichtung(): void
    {
        $this->assertTrue(app(Betriebsphase::class)->inEinrichtung());
        $this->assertSame(1, DB::table('rolle_zuweisung')->count());
        $this->assertSame('einrichtung_begonnen', DB::table('betriebsphase')->value('art'));
    }

    #[Test]
    public function in_der_einrichtung_ruhen_die_zweitfreigaben(): void
    {
        $f = app(Freigaben::class);
        foreach (Freigabeaktion::cases() as $aktion) {
            $this->assertFalse($f->verlangt($aktion, '2026-11-18'), $aktion->value);
        }
    }

    #[Test]
    public function der_administrator_vergibt_rollen_allein_auch_an_sich_selbst_und_sie_sind_markiert(): void
    {
        $vorsitz = $this->vorsitzAnlegen();
        $selbst = app(Rollenvergabe::class)->beantragen($this->admin->id, $this->admin->id, Rolle::Betreiber, '2026-11-18');

        $fremd = DB::table('rolle_zuweisung')->where('user_id', $vorsitz->id);
        $this->assertSame('aktiv', $fremd->value('status'));
        $this->assertTrue((bool) $fremd->value('ohne_zweitfreigabe'));
        $eigen = DB::table('rolle_zuweisung')->where('id', $selbst);
        $this->assertSame('aktiv', $eigen->value('status'));
        $this->assertTrue((bool) $eigen->value('in_einrichtung'));

        $stand = app(Einrichtungsstand::class)->erheben();
        $punkte = array_column($stand['pruefpunkte'], 'status', 'punkt');
        $this->assertSame('pruefen', $punkte['Rollen, die der Administrator sich selbst gegeben hat']);
    }

    #[Test]
    public function nach_der_abnahme_gilt_i65_wieder_ohne_ausnahme(): void
    {
        $vorsitz = $this->vorsitzAnlegen();
        app(Betriebsphase::class)->vorlegen($this->admin->id);
        app(Betriebsphase::class)->abnehmen($vorsitz->id, 'Vorstandsbeschluss vom 20.11.2026');

        $this->assertFalse(app(Betriebsphase::class)->inEinrichtung());
        $id = app(Rollenvergabe::class)->beantragen($this->admin->id, $this->admin->id, Rolle::Betreiber, '2026-11-18');
        $this->assertSame('beantragt', DB::table('rolle_zuweisung')->where('id', $id)->value('status'));

        // Auch die Datenbank lässt das Kennzeichen nach der Abnahme nicht mehr zu
        $this->expectException(QueryException::class);
        DB::insert("insert into rolle_zuweisung (user_id, rolle, gueltig, status, beantragt_von, begruendung, ohne_zweitfreigabe, in_einrichtung)
                    values (?, 'betreiber', daterange('2027-01-01', null), 'aktiv', ?, 'Versuch', true, true)", [$this->admin->id, $this->admin->id]);
    }

    #[Test]
    public function die_freigaben_gelten_nach_der_abnahme_wie_eingestellt(): void
    {
        $vorsitz = $this->vorsitzAnlegen();
        $this->assertFalse(app(Freigaben::class)->verlangt(Freigabeaktion::Rollenvergabe, '2026-11-18'));

        app(Betriebsphase::class)->vorlegen($this->admin->id);
        app(Betriebsphase::class)->abnehmen($vorsitz->id, 'Vorstandsbeschluss vom 20.11.2026');

        $this->assertTrue(app(Freigaben::class)->verlangt(Freigabeaktion::Rollenvergabe, '2026-11-18'));
    }

    #[Test]
    public function der_vorlegende_nimmt_nicht_selbst_ab(): void
    {
        // Der Vorsitz darf auch einrichten (Vereinsparameter ändern) und legt selbst vor
        $vorsitz = $this->vorsitzAnlegen();
        app(Betriebsphase::class)->vorlegen($vorsitz->id);

        $this->expectException(EinrichtungNichtMoeglich::class);
        $this->expectExceptionMessageMatches('/andere Person/');
        app(Betriebsphase::class)->abnehmen($vorsitz->id, 'Selbstabnahme');
    }

    #[Test]
    public function ein_personen_betrieb_nimmt_mit_dem_fachkonto_ab(): void
    {
        // E-40: Lena administriert und führt auch Vorsitz und Kasse, mit einem zweiten Login für die Facharbeit
        $lena = (int) app(Benutzerkonten::class)->partnerVon($this->admin->id, '2026-11-18');
        app(Benutzerkonten::class)->partnerZuordnen($this->admin->id, $this->admin->id, $lena, '2026-11-18', zweitkonto: true);
        $fach = User::factory()->create(['name' => 'Lena Brandt (Fach)']);
        app(Benutzerkonten::class)->partnerZuordnen($this->admin->id, $fach->id, $lena, '2026-11-18');
        app(Rollenvergabe::class)->beantragen($this->admin->id, $fach->id, Rolle::Vorsitz, '2026-11-18');
        app(Rollenvergabe::class)->beantragen($this->admin->id, $fach->id, Rolle::Kasse, '2026-11-18');

        // Fachrollen gehen nicht auf das Administrationskonto, die Administration nicht auf das Fachkonto
        foreach ([[$this->admin->id, Rolle::Kasse], [$fach->id, Rolle::Administrator]] as [$konto, $rolle]) {
            try {
                app(Rollenvergabe::class)->beantragen($this->admin->id, $konto, $rolle, '2026-11-18');
                $this->fail("{$rolle->value} auf Konto {$konto} angenommen");
            } catch (RollenvergabeNichtMoeglich $e) {
                $this->assertStringContainsString('Administration', $e->getMessage());
            }
        }

        // Ins Mitgliederportal geht Lena mit ihrem gewöhnlichen Konto, nicht mit dem Zweitkonto
        $this->assertFalse(app(Portalzugang::class)->darfInsPortal($this->admin));
        $this->assertTrue(app(Portalzugang::class)->darfInsPortal($fach));

        app(Betriebsphase::class)->vorlegen($this->admin->id);
        app(Betriebsphase::class)->abnehmen($fach->id, 'Ein-Personen-Verein, Beschluss der MV vom 20.11.2026');
        $this->assertFalse(app(Betriebsphase::class)->inEinrichtung());
    }

    #[Test]
    public function die_datenbank_trennt_administration_und_fachrollen(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('getrennte Konten');
        DB::insert("insert into rolle_zuweisung (user_id, rolle, gueltig, status, beantragt_von, begruendung, ohne_zweitfreigabe, in_einrichtung)
                    values (?, 'kasse', daterange('2026-11-18', null), 'aktiv', ?, 'Versuch', true, true)", [$this->admin->id, $this->admin->id]);
    }

    #[Test]
    public function ohne_das_recht_oder_ohne_vorlage_geht_keine_abnahme(): void
    {
        $vorsitz = $this->vorsitzAnlegen();
        try {
            app(Betriebsphase::class)->abnehmen($vorsitz->id, 'Beschluss');
            $this->fail('Ohne Vorlage darf nichts abgenommen werden.');
        } catch (EinrichtungNichtMoeglich $e) {
            $this->assertStringContainsString('zuerst vorlegen', $e->getMessage());
        }

        app(Betriebsphase::class)->vorlegen($this->admin->id);
        $this->expectException(EinrichtungNichtMoeglich::class);
        $this->expectExceptionMessageMatches('/Recht/');
        app(Betriebsphase::class)->abnehmen($this->admin->id, 'Beschluss');
    }

    #[Test]
    public function nach_einer_aenderung_muss_neu_vorgelegt_werden(): void
    {
        $vorsitz = $this->vorsitzAnlegen();
        app(Betriebsphase::class)->vorlegen($this->admin->id);

        // Der Administrator ändert nach der Vorlage noch etwas: ein weiteres Konto mit Rolle
        $schrift = User::factory()->create(['name' => 'Eva Schrift']);
        app(Rollenvergabe::class)->beantragen($this->admin->id, $schrift->id, Rolle::Schriftfuehrung, '2026-11-18');

        $this->expectException(EinrichtungNichtMoeglich::class);
        $this->expectExceptionMessageMatches('/neu vorlegen/');
        app(Betriebsphase::class)->abnehmen($vorsitz->id, 'Beschluss');
    }

    #[Test]
    public function die_abnahme_braucht_eine_grundlage(): void
    {
        $vorsitz = $this->vorsitzAnlegen();
        app(Betriebsphase::class)->vorlegen($this->admin->id);

        $this->expectException(EinrichtungNichtMoeglich::class);
        app(Betriebsphase::class)->abnehmen($vorsitz->id, '  ');
    }

    #[Test]
    public function eine_abgelehnte_vorlage_bleibt_in_der_einrichtung(): void
    {
        $vorsitz = $this->vorsitzAnlegen();
        app(Betriebsphase::class)->vorlegen($this->admin->id);
        app(Betriebsphase::class)->ablehnen($vorsitz->id, 'Kasse fehlt noch');

        $phase = app(Betriebsphase::class);
        $this->assertTrue($phase->inEinrichtung());
        $this->assertNull($phase->offeneVorlage());
    }

    #[Test]
    public function der_stand_zeigt_parameter_freigaben_konten_und_pruefpunkte(): void
    {
        $this->vorsitzAnlegen();
        app(Parameteraenderungen::class)->aendern($this->admin->id, 'freigabe.lastschriftlauf', '2026-11-18', false, kommentar: 'Beispielverein');

        $stand = app(Einrichtungsstand::class)->erheben();
        $freigaben = array_column($stand['freigaben'], 'an', 'schluessel');
        $this->assertFalse($freigaben['freigabe.lastschriftlauf']);
        $this->assertTrue($freigaben['freigabe.auszahlung']);
        $this->assertContains('Lena Brandt', array_column($stand['konten'], 'name'));
        $punkte = array_column($stand['pruefpunkte'], 'status', 'punkt');
        $this->assertSame('erledigt', $punkte['Vorsitz besetzt (nimmt die Einrichtung ab)']);
        $this->assertSame('offen', $punkte['Kasse besetzt']);
        // Neue Daten sind verschlüsselt; Klartext-IBANs gäbe es nur aus der Zeit vor E-08 (M4)
        $this->assertSame('erledigt', $punkte['Keine IBAN im Klartext im Änderungsprotokoll']);
        $this->assertSame(64, strlen(app(Einrichtungsstand::class)->pruefsumme($stand)));
    }

    #[Test]
    public function zuruecksetzen_loescht_alles_samt_protokoll_und_laesst_konten_und_kataloge(): void
    {
        $this->vorsitzAnlegen();
        app(Partnerverwaltung::class)->personAnlegen('2026-11-18', ['vorname' => 'Max', 'nachname' => 'Muster'], email: 'max@example.org');
        app(Parameteraenderungen::class)->aendern($this->admin->id, 'freigabe.lastschriftlauf', '2026-11-18', false, kommentar: 'Test');
        $kataloge = DB::table('dokumentklasse')->count();
        $konten = DB::table('users')->count();
        $this->assertGreaterThan(0, DB::table('aenderungsprotokoll')->count());

        app(Zuruecksetzen::class)->ausfuehren($this->admin->id, Zuruecksetzen::ALLES, 'zurücksetzen');

        $this->assertSame($kataloge, DB::table('dokumentklasse')->count());
        $this->assertSame($konten, DB::table('users')->count());
        $this->assertSame(2, DB::table('rolle_zuweisung')->count(), 'Rollen gehören zu den Konten und bleiben');
        $this->assertSame(0, DB::table('parameter_wert')->count());
        // Jedes Konto hat wieder seine Person, Max Muster ist weg
        $this->assertSame($konten, DB::table('benutzer_partner')->count());
        $this->assertSame(0, DB::table('personenname')->where('nachname', 'Muster')->count());
        // Das Protokoll fing neu an; kein Eintrag über Max, die Kette stimmt
        $this->assertSame(0, DB::table('aenderungsprotokoll')->where('tabelle', 'parameter_wert')->count());
        $pruefung = DB::selectOne('select * from protokoll_pruefen()');
        $this->assertNull($pruefung->erste_abweichung);
        // Übrig bleibt der Vermerk, dass zurückgesetzt wurde
        $this->assertSame('zurueckgesetzt', DB::table('betriebsphase')->orderByDesc('id')->value('art'));
        $this->assertTrue(app(Betriebsphase::class)->inEinrichtung());
    }

    #[Test]
    public function zuruecksetzen_nur_mitgliederdaten_laesst_die_einstellungen(): void
    {
        app(Partnerverwaltung::class)->personAnlegen('2026-11-18', ['vorname' => 'Max', 'nachname' => 'Muster'], email: 'max@example.org');
        app(Parameteraenderungen::class)->aendern($this->admin->id, 'freigabe.lastschriftlauf', '2026-11-18', false, kommentar: 'Test');
        $parameter = DB::table('parameter_wert')->count();
        $this->assertGreaterThan(0, $parameter);

        app(Zuruecksetzen::class)->ausfuehren($this->admin->id, Zuruecksetzen::MITGLIEDERDATEN, 'Zurücksetzen');

        $this->assertSame($parameter, DB::table('parameter_wert')->count());
        $this->assertSame(0, DB::table('personenname')->where('nachname', 'Muster')->count());
        $this->assertSame(DB::table('users')->count(), DB::table('partner')->count(), 'Nur die Personen der Konten');
    }

    #[Test]
    public function zuruecksetzen_verlangt_das_sicherheitswort(): void
    {
        $this->expectException(EinrichtungNichtMoeglich::class);
        app(Zuruecksetzen::class)->ausfuehren($this->admin->id, Zuruecksetzen::ALLES, 'ja');
    }

    #[Test]
    public function nach_der_abnahme_gibt_es_kein_zuruecksetzen_weder_befehl_noch_dienst_noch_datenbank(): void
    {
        $vorsitz = $this->vorsitzAnlegen();
        app(Betriebsphase::class)->vorlegen($this->admin->id);
        app(Betriebsphase::class)->abnehmen($vorsitz->id, 'Beschluss');

        $this->zuruecksetzen(['--konto' => 'lena@example.org', '--bestaetigung' => 'ZURÜCKSETZEN'])
            ->expectsOutputToContain('nicht in Einrichtung')
            ->assertFailed();

        try {
            app(Zuruecksetzen::class)->ausfuehren($this->admin->id, Zuruecksetzen::ALLES, 'ZURÜCKSETZEN');
            $this->fail('Nach der Abnahme darf nichts zurückgesetzt werden.');
        } catch (EinrichtungNichtMoeglich) {
            // erwartet
        }

        // Direkt an der Datenbankfunktion vorbei am Dienst: dieselbe Sperre
        $this->expectException(QueryException::class);
        DB::select("select einrichtung_zuruecksetzen('alles', '{}'::text[], '{}'::text[], ?)", [$this->admin->id]);
    }

    /** @param  array<string, mixed>  $angaben */
    private function zuruecksetzen(array $angaben): PendingCommand
    {
        $lauf = $this->artisan('fundus:zuruecksetzen', $angaben);
        $this->assertInstanceOf(PendingCommand::class, $lauf);

        return $lauf;
    }

    #[Test]
    public function der_befehl_setzt_die_mitgliederdaten_zurueck_und_vermerkt_das_konto(): void
    {
        app(Partnerverwaltung::class)->personAnlegen('2026-11-18', ['vorname' => 'Max', 'nachname' => 'Muster'], email: 'max@example.org');

        $this->zuruecksetzen(['--konto' => 'lena@example.org'])
            ->expectsOutputToContain('partner')
            ->expectsQuestion('Unwiderruflich löschen? Zur Sicherheit „ZURÜCKSETZEN“ eintippen', 'zurücksetzen')
            ->expectsOutputToContain('Zurückgesetzt')
            ->assertSuccessful();

        $this->assertSame(0, DB::table('personenname')->where('nachname', 'Muster')->count());
        $vermerk = DB::table('betriebsphase')->orderByDesc('id')->first();
        $this->assertNotNull($vermerk);
        $this->assertSame('zurueckgesetzt', $vermerk->art);
        // Die neu angelegten Personen der Konten stammen aus der Konsole
        $this->assertSame(0, DB::table('aenderungsprotokoll')->where('tabelle', 'partner')->where('quelle', '<>', 'Konsole')->count());
    }

    #[Test]
    public function der_befehl_loescht_nichts_ohne_sicherheitswort_oder_mit_vorschau(): void
    {
        app(Partnerverwaltung::class)->personAnlegen('2026-11-18', ['vorname' => 'Max', 'nachname' => 'Muster'], email: 'max@example.org');

        $this->zuruecksetzen(['--konto' => 'lena@example.org', '--vorschau' => true])->assertSuccessful();
        $this->zuruecksetzen(['--konto' => 'lena@example.org', '--bestaetigung' => 'ja'])->assertFailed();
        $this->zuruecksetzen(['--bestaetigung' => 'ZURÜCKSETZEN'])->assertFailed();
        $this->zuruecksetzen(['umfang' => 'import', '--konto' => 'lena@example.org'])->assertFailed();

        $this->assertSame(1, DB::table('personenname')->where('nachname', 'Muster')->count());
    }

    #[Test]
    public function das_protokoll_bleibt_nach_der_abnahme_unveraenderlich(): void
    {
        $vorsitz = $this->vorsitzAnlegen();
        app(Betriebsphase::class)->vorlegen($this->admin->id);
        app(Betriebsphase::class)->abnehmen($vorsitz->id, 'Beschluss');

        $this->expectException(QueryException::class);
        DB::delete('delete from aenderungsprotokoll');
    }

    #[Test]
    public function eine_frische_installation_enthaelt_ausser_den_behaltenen_tabellen_keine_daten(): void
    {
        // Schützt die Liste Zuruecksetzen::BEHALTEN: Kommt ein neuer Katalog mit Startwerten dazu, muss er dort stehen,
        // sonst würde „alles“ ihn leeren und die Anwendung ohne ihn zurücklassen.
        DB::rollBack();
        try {
            $tabellen = array_map(fn (\stdClass $z): string => $z->tablename, DB::select("select tablename from pg_tables where schemaname = 'fundus'"));
            $gefuellt = [];
            foreach ($tabellen as $t) {
                if (! in_array($t, [...Zuruecksetzen::BEHALTEN, 'aenderungsprotokoll'], true) && DB::table($t)->exists()) {
                    $gefuellt[] = $t;
                }
            }
            $this->assertSame([], $gefuellt, 'Diese Tabellen haben Startwerte und gehören in Zuruecksetzen::BEHALTEN.');
        } finally {
            DB::beginTransaction();
        }
    }

    #[Test]
    public function wer_nicht_einrichten_darf_legt_nichts_vor(): void
    {
        $fremd = User::factory()->create();
        $this->expectException(EinrichtungNichtMoeglich::class);
        app(Betriebsphase::class)->vorlegen($fremd->id);
    }

    #[Test]
    public function rollenantrag_fuer_andere_bleibt_bei_der_vorsitz_ohne_recht_moeglich(): void
    {
        // Ein Konto ohne Recht „Benutzer verwalten“ darf auch in der Einrichtung keine Rolle vergeben
        $fremd = User::factory()->create();
        $this->expectException(RollenvergabeNichtMoeglich::class);
        app(Rollenvergabe::class)->beantragen($fremd->id, $this->admin->id, Rolle::Kasse, '2026-11-18');
    }
}
