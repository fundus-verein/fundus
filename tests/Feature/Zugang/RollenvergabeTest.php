<?php

declare(strict_types=1);

namespace Tests\Feature\Zugang;

use App\Models\User;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Berechtigungen;
use App\Zugang\Ersteinrichtung;
use App\Zugang\Recht;
use App\Zugang\Rolle;
use App\Zugang\Rollenvergabe;
use App\Zugang\RollenvergabeNichtMoeglich;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Rollenvergabe mit Vier-Augen-Prinzip (I63, I65), Unvereinbarkeit Kasse/Prüfung (I62) */
final class RollenvergabeTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Rollenvergabe $vergabe;

    private User $admin;

    private User $vorsitz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-17 10:00:00');
        $this->vergabe = app(Rollenvergabe::class);
        $this->admin = $this->konto('Admin');
        $this->aktiveRolle($this->admin, Rolle::Administrator);
        $this->vorsitz = $this->konto('Vorsitz');
        $this->aktiveRolle($this->vorsitz, Rolle::Vorsitz);
    }

    #[Test]
    public function mit_freigabe_zaehlt_die_rolle_erst_nach_der_zweiten_person(): void
    {
        $kasse = $this->konto('Kasse');
        $id = $this->vergabe->beantragen($this->admin->id, $kasse->id, Rolle::Kasse, '2027-01-01', begruendung: 'Wahl MV 2026');

        $b = app(Berechtigungen::class);
        $this->assertFalse($b->darf($kasse->id, Recht::KassenbuchBuchen, '2027-01-02'), 'Antrag allein gibt kein Recht');

        $this->vergabe->freigeben($id, $this->vorsitz->id);

        $this->assertTrue($b->darf($kasse->id, Recht::KassenbuchBuchen, '2027-01-02'));
        $this->assertFalse($b->darf($kasse->id, Recht::KassenbuchBuchen, '2026-12-31'));

        $protokoll = DB::table('aenderungsprotokoll')->where('tabelle', 'rolle_zuweisung')->where('datensatz', (string) $id)
            ->orderBy('lfd_nr')->get(['aktion', 'vorgang', 'benutzer_id']);
        $this->assertSame(['Rolle beantragen', 'Rolle freigeben'], $protokoll->pluck('vorgang')->all());
    }

    #[Test]
    public function wer_beantragt_gibt_nicht_frei(): void
    {
        $id = $this->vergabe->beantragen($this->admin->id, $this->konto('Kasse')->id, Rolle::Kasse, '2027-01-01');

        $this->expectException(RollenvergabeNichtMoeglich::class);
        $this->expectExceptionMessage('Freigeben muss eine andere Person');
        $this->vergabe->freigeben($id, $this->admin->id);
    }

    #[Test]
    public function die_datenbank_verhindert_die_eigene_freigabe_auch_am_dienst_vorbei(): void
    {
        $id = $this->vergabe->beantragen($this->admin->id, $this->konto('Kasse')->id, Rolle::Kasse, '2027-01-01');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('rolle_zuweisung_vier_augen');
        DB::update("update rolle_zuweisung set status = 'aktiv', entschieden_von = beantragt_von, entschieden_am = now() where id = ?", [$id]);
    }

    #[Test]
    public function eine_eigene_rolle_gibt_immer_eine_andere_person_frei(): void
    {
        // Selbst wenn der Verein die Freigabe für Rollenvergaben abschaltet (I65)
        $this->freigabeAbschalten();

        // Betreiber: eine Rolle ohne Fachdaten, die neben der Administration auf demselben Konto liegen darf (E-40)
        $id = $this->vergabe->beantragen($this->admin->id, $this->admin->id, Rolle::Betreiber, '2027-01-01');
        $this->assertSame('beantragt', DB::table('rolle_zuweisung')->where('id', $id)->value('status'));

        $this->expectException(RollenvergabeNichtMoeglich::class);
        $this->expectExceptionMessage('Über eine eigene Rolle entscheidet immer eine andere Person');
        $this->vergabe->freigeben($id, $this->admin->id);
    }

    #[Test]
    public function ohne_verlangte_freigabe_gilt_die_rolle_sofort_mit_kennzeichen(): void
    {
        $this->freigabeAbschalten();
        $schrift = $this->konto('Schrift');

        $id = $this->vergabe->beantragen($this->admin->id, $schrift->id, Rolle::Schriftfuehrung, '2026-11-17');

        $zeile = DB::table('rolle_zuweisung')->where('id', $id)->first();
        $this->assertNotNull($zeile);
        $this->assertSame('aktiv', $zeile->status);
        $this->assertTrue($zeile->ohne_zweitfreigabe, 'Nachkontrolle (I64)');
        $this->assertTrue(app(Berechtigungen::class)->darf($schrift->id, Recht::Rundmail, '2026-11-17'));
    }

    #[Test]
    public function nur_wer_benutzer_verwalten_darf_beantragt(): void
    {
        $kasse = $this->konto('Kasse');
        $this->aktiveRolle($kasse, Rolle::Kasse);

        $this->expectException(RollenvergabeNichtMoeglich::class);
        $this->vergabe->beantragen($kasse->id, $this->konto('X')->id, Rolle::Vorstand, '2027-01-01');
    }

    #[Test]
    public function wer_die_kasse_hatte_prueft_diesen_zeitraum_nicht(): void
    {
        $jan = $this->konto('Jan');
        $this->aktiveRolle($jan, Rolle::Kasse, '2021-01-01', '2024-01-01');

        // Prüfung 2024 geht (Amtszeit vorbei) …
        $this->vergabe->freigeben(
            $this->vergabe->beantragen($this->admin->id, $jan->id, Rolle::Kassenpruefung, '2025-03-01', '2026-03-01', ['2024-01-01', '2025-01-01']),
            $this->vorsitz->id,
        );

        // … Prüfung 2023 nicht (I62)
        $this->expectException(RollenvergabeNichtMoeglich::class);
        $this->expectExceptionMessage('hatte im Prüfungszeitraum die Kasse');
        $this->vergabe->beantragen($this->admin->id, $jan->id, Rolle::Kassenpruefung, '2024-03-01', '2025-03-01', ['2023-01-01', '2024-01-01']);
    }

    #[Test]
    public function i62_gilt_auch_in_der_datenbank_und_in_der_gegenrichtung(): void
    {
        $ole = $this->konto('Ole');
        $this->aktiveRolle($ole, Rolle::Kassenpruefung, '2027-03-01', '2028-03-01', '[2027-01-01,2028-01-01)');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('I62');
        $this->aktiveRolle($ole, Rolle::Kasse, '2027-06-01');
    }

    #[Test]
    public function pruefrollen_brauchen_einen_pruefungszeitraum(): void
    {
        $this->expectException(RollenvergabeNichtMoeglich::class);
        $this->expectExceptionMessage('Prüfungszeitraum');
        $this->vergabe->beantragen($this->admin->id, $this->konto('Ole')->id, Rolle::Kassenpruefung, '2027-03-01');
    }

    #[Test]
    public function eine_aktive_rolle_endet_frueher_aber_wird_nie_verlaengert(): void
    {
        $kasse = $this->konto('Kasse');
        $id = $this->aktiveRolle($kasse, Rolle::Kasse, '2026-01-01', '2028-01-01');

        $this->vergabe->beenden($id, $this->admin->id, '2027-07-01', 'Rücktritt');
        $this->assertSame('2027-07-01', DB::scalar('select upper(gueltig)::text from rolle_zuweisung where id = ?', [$id]));

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('nur früher enden');
        DB::update("update rolle_zuweisung set gueltig = daterange('2026-01-01', '2029-01-01') where id = ?", [$id]);
    }

    #[Test]
    public function die_ersteinrichtung_nur_bei_leerer_installation(): void
    {
        // In diesem Test gibt es schon Rollen (setUp)
        $this->assertFalse(app(Ersteinrichtung::class)->moeglich());
        $this->expectException(RollenvergabeNichtMoeglich::class);
        app(Ersteinrichtung::class)->einrichten('Neu', 'neu@example.org', 'ein-langes-kennwort', 'V', 'v@example.org', '2026-01-01');
    }

    #[Test]
    public function die_datenbank_laesst_keine_spaetere_ersteinrichtung_zu(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('Ersteinrichtung');
        DB::insert(
            "insert into rolle_zuweisung (user_id, rolle, gueltig, status, ersteinrichtung) values (?, 'administrator', daterange('2026-11-17', null), 'aktiv', true)",
            [$this->konto('Heimlich')->id],
        );
    }

    #[Test]
    public function kennwort_und_zweiter_faktor_stehen_nie_im_protokoll(): void
    {
        $user = $this->konto('Geheim');
        $this->mitZweitemFaktor($user);

        $eintraege = DB::table('aenderungsprotokoll')->where('tabelle', 'users')->where('datensatz', (string) $user->id)
            ->orderBy('lfd_nr')->get(['alt', 'neu'])->all();
        $this->assertCount(2, $eintraege);
        [$anlage, $aenderung] = $eintraege;

        $angelegt = json_decode((string) $anlage->neu, true);
        $this->assertSame('(geschützt)', $angelegt['password']);
        $this->assertNull($angelegt['app_authentication_secret']);

        $geaendert = json_decode((string) $aenderung->neu, true);
        $this->assertSame('(geändert)', $geaendert['app_authentication_secret']);
        $this->assertSame('(geschützt)', $geaendert['password']);
        $this->assertStringNotContainsString('JBSWY3DPEHPK3PXP', (string) $aenderung->neu);
    }

    private function freigabeAbschalten(): void
    {
        app(Vereinsparameter::class)->festlegen('freigabe.rollenvergabe', '2026-11-17', false, heute: '2026-11-17');
    }
}
