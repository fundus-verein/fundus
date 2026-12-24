<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\PostUndDokumente\AutomatischeNachrichten;
use App\Kommunikation\Anlaesse;
use App\Kommunikation\Anlassnachrichten;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Korrespondenz;
use App\Kommunikation\Mustertexte;
use App\Kommunikation\Systemnachricht;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Lastschrift\Mandatsbestaetigungen;
use App\Mitglieder\Aufnahme;
use App\Mitglieder\Mitgliederfilter;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\Mitgliedschaft;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Nachrichten zu fachlichen Anlässen (23.11.2026, Backlog 17): je Anlass ein Vereinsparameter (aus, anbieten,
 * vorschlagen, automatisch), alles über den Ausgang; Begrüßung auch ohne Mandat, Begrüßung und Ablehnung beim
 * Aufnahmeantrag, Kündigungsbestätigung, Doppelschutz der Mandatsbestätigung, Übersichtsseite.
 */
final class AnlassnachrichtenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $art;

    private int $mitgliedsart;

    private int $frei;

    private int $kasse;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 10:00:00');
        Filament::setCurrentPanel('verwaltung');
        $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Testbeitrag');
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Testmitglied', true, true);
        $this->frei = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Ehrenmitglied', true, false);
        foreach ([
            'beitrag.modell' => 'frei', 'beitrag.rhythmen' => ['jaehrlich'], 'beitrag.faelligkeit_monate' => 11,
            'lastschrift.glaeubiger_id' => 'DE98ZZZ09999999999', 'lastschrift.name_bei_bank' => 'Testverein Förderverein e. V.',
        ] as $schluessel => $wert) {
            $this->parameter($schluessel, $wert);
        }
        $antrag = $this->mitZweitemFaktor($this->konto('Antrag'));
        $this->aktiveRolle($antrag, Rolle::Vorsitz);
        $umsetzung = $this->mitZweitemFaktor($this->konto('Umsetzung'));
        $this->aktiveRolle($umsetzung, Rolle::Vorsitz);
        $saetze = app(Beitragssaetze::class);
        if ($saetze->festlegen($antrag->id, $this->art, $this->mitgliedsart, '2026-01-01', '10.22', null, 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            $saetze->umsetzen($umsetzung->id, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }
        $this->anmelden(Rolle::Vorsitz, Rolle::Mitgliederverwaltung, Rolle::Kasse);
        app(Mustertexte::class)->uebernehmen(['mandatsbestaetigung', 'begruessung', 'begruessung', 'aufnahme_abgelehnt',
            'aufnahme_abgelehnt', 'kuendigungsbestaetigung', 'mandat_bestaetigung', 'mandat_widerruf', 'mandat_kontowechsel',
            'beitragsaenderung', 'streichung'], '2026-01-01');
        $this->kasse = (int) auth()->id();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function parameter(string $schluessel, mixed $wert): void
    {
        app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Vorstandsbeschluss (Test)', kommentar: 'Test', heute: '2020-01-01');
    }

    private function anmelden(Rolle ...$rollen): void
    {
        $user = $this->mitZweitemFaktor($this->konto(implode('-', array_map(fn (Rolle $r): string => $r->name, $rollen))));
        foreach ($rollen as $rolle) {
            $this->aktiveRolle($user, $rolle);
        }
        $this->actingAs($user);
    }

    /**
     * @param  array{email?: ?string, zahlweise?: string, iban?: ?string, senden?: bool}  $anders
     * @return array{name: array<string, mixed>, email: ?string, ab: string, mitgliedsart_id: int, beitragsart_id: int, jahresbetrag: string,
     *     rhythmus: string, zahlweise: string, iban: ?string, erteilt_am: string, fassung: string, senden: bool}
     */
    private function daten(array $anders = []): array
    {
        return $anders + [
            'name' => ['anrede' => 'Frau', 'vorname' => 'Neele', 'nachname' => 'Neumitglied'], 'email' => 'neele@example.org',
            'ab' => '2026-11-18', 'mitgliedsart_id' => $this->mitgliedsart, 'beitragsart_id' => $this->art,
            'jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift',
            'iban' => 'DE89370400440532013000', 'erteilt_am' => '2026-11-18', 'fassung' => 'Beitrittserklärung (Test)', 'senden' => true,
        ];
    }

    #[Test]
    public function vorgaben_und_was_ein_modus_bedeutet(): void
    {
        $anlaesse = app(Anlaesse::class);
        $this->assertSame(['aufnahme' => 'vorschlagen', 'mandat' => 'vorschlagen', 'antrag_eingang' => 'automatisch', 'antrag_angenommen' => 'vorschlagen',
            'antrag_abgelehnt' => 'vorschlagen', 'kuendigung' => 'automatisch', 'mandat_widerruf' => 'anbieten', 'kontowechsel' => 'anbieten',
            'beitragsaenderung' => 'anbieten', 'streichung' => 'anbieten', 'ausschluss' => 'anbieten', 'zusammenfuehrung' => 'anbieten'],
            array_map(fn (string $a): string => $anlaesse->modus($a), array_combine(array_keys(Anlaesse::KATALOG), array_keys(Anlaesse::KATALOG))));

        foreach ([['aus', false, false], ['aus', true, false], ['anbieten', false, false], ['anbieten', true, true], ['vorschlagen', true, true],
            ['automatisch', false, true]] as [$modus, $haekchen, $erwartet]) {
            $this->parameter('kommunikation.anlass_aufnahme', $modus);
            $this->assertSame($erwartet, $anlaesse->gewuenscht('aufnahme', $haekchen), "{$modus}, Häkchen ".($haekchen ? 'an' : 'aus'));
        }
        $this->assertSame(Anlaesse::AUTOMATISCH, $anlaesse->modus('aufnahme'));
        $this->assertFalse($anlaesse->haekchen('aufnahme'));
    }

    #[Test]
    public function begruessung_ohne_mandat_bei_ueberweisung_und_beitragsfrei(): void
    {
        $e = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten(['zahlweise' => 'ueberweisung', 'iban' => null]));
        $n = DB::table('nachricht')->where('id', $e['nachricht_id'])->sole();
        $this->assertSame(['begruessung', 'email', 'neele@example.org'], [$n->zweck, $n->kanal, $n->ziel]);
        $this->assertStringContainsString('herzlich willkommen', (string) $n->inhalt_text);
        $this->assertStringNotContainsString('Mandatsreferenz', (string) $n->inhalt_text);
        $this->assertTrue(DB::table('nachricht_ausgang')->where('nachricht_id', $n->id)->exists());

        // Beitragsfreie Mitgliedsart: auch hier eine Begrüßung (vorher gar keine)
        $e = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten(['name' => ['vorname' => 'Ehren', 'nachname' => 'Mitglied'],
            'email' => 'ehren@example.org', 'mitgliedsart_id' => $this->frei]));
        $this->assertSame('begruessung', DB::table('nachricht')->where('id', $e['nachricht_id'])->value('zweck'));
    }

    #[Test]
    public function der_modus_entscheidet_ueber_das_haekchen(): void
    {
        $this->parameter('kommunikation.anlass_aufnahme', 'aus');
        $e = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten());
        $this->assertNull($e['nachricht_id']);
        $this->assertFalse(DB::table('vorabankuendigung')->exists());

        $this->parameter('kommunikation.anlass_aufnahme', 'automatisch');
        $e = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten(['name' => ['vorname' => 'Auto', 'nachname' => 'Matik'], 'email' => 'auto@example.org',
            'iban' => 'DE02120300000000202051', 'senden' => false]));
        $this->assertSame('mandatsbestaetigung', DB::table('nachricht')->where('id', $e['nachricht_id'])->value('zweck'));

        // Ein Aufnahmeantrag bekommt die Begrüßung erst beim Annehmen
        $e = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten(['name' => ['vorname' => 'Erst', 'nachname' => 'Antrag'], 'email' => 'erst@example.org',
            'iban' => 'DE02500105170137075030', 'nur_beantragt' => true]));
        $this->assertNull($e['nachricht_id']);
    }

    #[Test]
    public function annehmen_begruesst_mit_mandat_und_dauerankuendigung_ablehnen_teilt_es_mit(): void
    {
        $e = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten(['nur_beantragt' => true]));
        $partner = $e['partner_id'];
        $referenz = (string) DB::table('sepa_mandat')->where('id', $e['mandat_id'])->value('mandatsreferenz');

        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->mountAction(TestAction::make('schritt')->arguments(['mitgliedschaft' => $e['mitgliedschaft_id'], 'schritt' => 'annehmen']))
            ->assertSchemaStateSet(['nachricht' => true])
            ->setActionData(['ab' => '2026-11-18'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $n = DB::table('nachricht')->where(['partner_id' => $partner, 'zweck' => 'begruessung'])->sole();
        $this->assertStringContainsString('Mandatsreferenz: '.$referenz, (string) $n->inhalt_text);
        $this->assertStringContainsString('erstmals am 01.12.2027', (string) $n->inhalt_text);
        $this->assertTrue(DB::table('nachricht_ausgang')->where('nachricht_id', $n->id)->exists());
        $v = DB::table('vorabankuendigung')->where('sepa_mandat_id', $e['mandat_id'])->sole();
        $this->assertSame(['dauer', '24.00', (int) $n->id], [$v->art, $v->betrag, (int) $v->nachricht_id]);
        // Doppelschutz: Die Begrüßung nennt die Referenz und liegt im Ausgang, eine zweite Bestätigung geht nicht
        $this->assertTrue(app(Mandatsbestaetigungen::class)->vorhandene((int) $e['mandat_id'])?->im_ausgang);
        try {
            app(Mandatsbestaetigungen::class)->erzeugen($this->kasse, (int) $e['mandat_id']);
            $this->fail('zweite Bestätigung');
        } catch (\DomainException $ex) {
            $this->assertStringContainsString('schon eine Bestätigung im Ausgang', $ex->getMessage());
        }
        // Verworfen zählt nicht mehr
        app(Ausgang::class)->verwerfen($this->kasse, [(int) $n->id], 'Test');
        $this->assertNull(app(Mandatsbestaetigungen::class)->vorhandene((int) $e['mandat_id']));

        // Ablehnen eines anderen Antrags
        $b = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten(['name' => ['vorname' => 'Abge', 'nachname' => 'Lehnt'], 'email' => 'nein@example.org',
            'zahlweise' => 'ueberweisung', 'iban' => null, 'nur_beantragt' => true]));
        Livewire::test(PartnerAnsicht::class, ['partner' => $b['partner_id']])
            ->callAction(TestAction::make('schritt')->arguments(['mitgliedschaft' => $b['mitgliedschaft_id'], 'schritt' => 'ablehnen']),
                ['ab' => '2026-11-18', 'nachricht' => true])
            ->assertHasNoActionErrors();
        $this->assertSame(['email'], DB::table('nachricht')->where(['partner_id' => $b['partner_id'], 'zweck' => 'aufnahme_abgelehnt'])->pluck('kanal')->all());
    }

    #[Test]
    public function ohne_haekchen_beim_annehmen_keine_begruessung(): void
    {
        $this->parameter('kommunikation.anlass_antrag_angenommen', 'anbieten');
        $e = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten(['zahlweise' => 'ueberweisung', 'iban' => null, 'nur_beantragt' => true]));
        Livewire::test(PartnerAnsicht::class, ['partner' => $e['partner_id']])
            ->mountAction(TestAction::make('schritt')->arguments(['mitgliedschaft' => $e['mitgliedschaft_id'], 'schritt' => 'annehmen']))
            ->assertSchemaStateSet(['nachricht' => false])
            ->setActionData(['ab' => '2026-11-18'])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertFalse(DB::table('nachricht')->where('partner_id', $e['partner_id'])->exists());
    }

    #[Test]
    public function arbeitsliste_kuendigung_ohne_bestaetigung(): void
    {
        $e = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten(['zahlweise' => 'ueberweisung', 'iban' => null, 'senden' => false]));
        $this->parameter('kommunikation.anlass_aufnahme', 'vorschlagen');
        $ohne = fn (): int => Mitgliedschaft::zumStichtag('2026-11-18')->whereRaw(Mitgliederfilter::OHNE_KUENDIGUNGSBESTAETIGUNG)->count();
        $liste = fn (): ?int => collect(Arbeitslisten::fuer($this->kasse))->firstWhere('titel', 'Kündigung ohne Bestätigung')['anzahl'] ?? null;
        $this->assertSame(0, $ohne());

        $beendetAb = app(Mitgliederverwaltung::class)->kuendigen($e['mitgliedschaft_id'], '2026-11-18');
        $this->assertSame(1, $ohne());
        $this->assertSame(1, $liste());

        $b = app(Anlassnachrichten::class)->kuendigungsbestaetigung($this->kasse, $e['partner_id']);
        $this->assertNull($b['hinweis']);
        $this->assertStringContainsString(Carbon::parse($beendetAb)->subDay()->format('d.m.Y'), (string) DB::table('nachricht')->where('id', $b['nachricht_id'])->value('inhalt_text'));
        $this->assertSame(0, $ohne());

        // Verworfen: wieder offen
        app(Ausgang::class)->verwerfen($this->kasse, [(int) $b['nachricht_id']], 'Test');
        $this->assertSame(1, $ohne());
        $this->assertSame(1, Mitgliedschaft::zumStichtag('2026-11-18')->tap(fn ($q) => Mitgliederfilter::anwenden($q, ['ohne' => ['kuendigungsbestaetigung']], '2026-11-18'))->count());
    }

    #[Test]
    public function ohne_vorlage_entsteht_nichts_und_der_hinweis_sagt_warum(): void
    {
        // Für „Kündigungsbestätigung“ gibt es im Test nur die E-Mail-Vorlage, für „Mitteilung an den Partner“ keine
        $this->assertNull(app(Anlassnachrichten::class)->nichtMoeglich('kuendigungsbestaetigung'));
        $this->assertStringContainsString('erst die Vorlage', (string) app(Anlassnachrichten::class)->nichtMoeglich('uebernahme_mitteilung'));

        // Partner ohne E-Mail: der Weg ist Brief, dafür fehlt die Vorlage, also entsteht nichts
        $e = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten(['zahlweise' => 'ueberweisung', 'iban' => null, 'email' => null, 'senden' => false]));
        $b = app(Anlassnachrichten::class)->kuendigungsbestaetigung($this->kasse, $e['partner_id']);
        $this->assertNull($b['nachricht_id']);
        $this->assertStringContainsString('Keine Kündigungsbestätigung', (string) $b['hinweis']);
        $this->assertFalse(DB::table('nachricht')->where('partner_id', $e['partner_id'])->where('zweck', 'kuendigungsbestaetigung')->exists());
    }

    #[Test]
    public function uebersichtsseite_zeigt_anlaesse_und_aendert_den_parameter(): void
    {
        $uebersicht = array_column(app(Anlaesse::class)->uebersicht(), null, 'anlass');
        $this->assertSame('Begrüßung: E-Mail, Brief', $uebersicht['antrag_angenommen']['vorlagen']);
        $this->assertSame('fester Text', $uebersicht['antrag_eingang']['vorlagen']);
        $this->assertFalse($uebersicht['antrag_eingang']['ausgang']);

        Livewire::test(AutomatischeNachrichten::class)
            ->assertCanSeeTableRecords(['aufnahme', 'kuendigung'])
            ->callTableAction('aendern', 'kuendigung', ['modus' => 'vorschlagen', 'ab' => '2026-11-18'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('vorschlagen', app(Anlaesse::class)->modus('kuendigung', '2026-11-18'));
    }

    #[Test]
    public function teil_b_vorgaben_und_widerruf(): void
    {
        $anlaesse = app(Anlaesse::class);
        foreach (['mandat_widerruf', 'kontowechsel', 'beitragsaenderung', 'streichung'] as $anlass) {
            $this->assertSame(Anlaesse::ANBIETEN, $anlaesse->modus($anlass), $anlass);
            $this->assertFalse($anlaesse->vorbelegt($anlass));
        }

        $e = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten(['senden' => false]));
        $referenz = (string) DB::table('sepa_mandat')->where('id', $e['mandat_id'])->value('mandatsreferenz');
        $this->parameter('kommunikation.anlass_mandat_widerruf', 'vorschlagen');
        Livewire::test(PartnerAnsicht::class, ['partner' => $e['partner_id']])
            ->mountAction(TestAction::make('mandatStatus')->arguments(['schluessel' => $e['mandat_id'], 'status' => 'widerrufen']))
            ->assertSchemaStateSet(['nachricht' => true])
            ->setActionData(['ab' => '2026-11-20', 'grund' => 'Widerruf per Schreiben vom 17.11.2026'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $n = DB::table('nachricht')->where(['partner_id' => $e['partner_id'], 'zweck' => 'mandat_widerruf'])->sole();
        $this->assertStringContainsString($referenz.' ab dem 20.11.2026', (string) $n->inhalt_text);
        $this->assertTrue(DB::table('nachricht_ausgang')->where('nachricht_id', $n->id)->exists());
    }

    #[Test]
    public function kontowechsel_und_beitragsaenderung_kuendigen_neu_an(): void
    {
        $e = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten(['senden' => false]));
        $mandat = (int) $e['mandat_id'];
        $neu = app(Bankverbindungen::class)->anlegen($e['partner_id'], '2026-11-18', null, 'DE02120300000000202051');
        app(Mandate::class)->kontoWechseln($mandat, '2026-11-20', $neu);

        $k = app(Anlassnachrichten::class)->kontowechsel($this->kasse, $mandat, '2026-11-20');
        $this->assertNull($k['hinweis']);
        $this->assertTrue($k['angekuendigt']);
        $text = (string) DB::table('nachricht')->where('id', $k['nachricht_id'])->value('inhalt_text');
        $this->assertStringContainsString('DE02', $text);
        $this->assertStringContainsString('ab dem 20.11.2026', $text);
        $this->assertSame((int) $k['nachricht_id'], (int) DB::table('vorabankuendigung')->where('sepa_mandat_id', $mandat)->orderByDesc('id')->value('nachricht_id'));

        $vereinbarung = (int) DB::table('beitragsvereinbarung')->where('mitgliedschaft_id', $e['mitgliedschaft_id'])->value('id');
        app(Beitragsvereinbarungen::class)->aendern($vereinbarung, '2027-01-01', ['jahresbetrag' => '30.00']);
        $b = app(Anlassnachrichten::class)->beitragsaenderung($this->kasse, $vereinbarung, '2027-01-01');
        $this->assertNull($b['hinweis']);
        $this->assertTrue($b['angekuendigt']);
        $text = (string) DB::table('nachricht')->where('id', $b['nachricht_id'])->value('inhalt_text');
        $this->assertStringContainsString('ab dem 01.01.2027 beträgt Ihr Mitgliedsbeitrag 30,00 € jährlich', $text);
        $this->assertSame('30.00', (string) DB::table('vorabankuendigung')->where('nachricht_id', $b['nachricht_id'])->value('betrag'));
    }

    #[Test]
    public function streichung_teilt_den_letzten_tag_mit(): void
    {
        $this->parameter('mitgliedschaft.streichung_erlaubt', true);
        $this->parameter('kommunikation.anlass_streichung', 'automatisch');
        $e = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten(['zahlweise' => 'ueberweisung', 'iban' => null, 'senden' => false]));

        Livewire::test(PartnerAnsicht::class, ['partner' => $e['partner_id']])
            ->mountAction(TestAction::make('schritt')->arguments(['mitgliedschaft' => $e['mitgliedschaft_id'], 'schritt' => 'streichen']))
            ->setActionData(['ab' => '2026-12-01', 'bezug' => 'Mahnung vom 01.10.2026'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $text = (string) DB::table('nachricht')->where(['partner_id' => $e['partner_id'], 'zweck' => 'streichung'])->value('inhalt_text');
        $this->assertStringContainsString('endet mit dem 30.11.2026', $text);
    }

    #[Test]
    public function systemmails_stehen_im_verlauf_mit_unkenntlichen_links(): void
    {
        $e = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten(['zahlweise' => 'ueberweisung', 'iban' => null, 'senden' => false]));
        $link = url('/portal/anmeldelink/7').'?expires=1999999999&signature='.str_repeat('a1b2', 16);
        $this->assertTrue(app(Systemnachricht::class)->sofort('neele@example.org', 'Ihr Anmeldelink', 'portal.mail.anmeldelink',
            ['link' => $link, 'minuten' => 30], $e['partner_id']));
        app(Systemnachricht::class)->sofort('neele@example.org', 'Ohne Partner', 'portal.mail.anmeldelink', ['link' => $link, 'minuten' => 30]);

        $mail = DB::table('systemmail')->where('partner_id', $e['partner_id'])->sole();
        $this->assertStringNotContainsString('signature=', (string) $mail->inhalt_html);
        $this->assertStringContainsString('(Link unkenntlich)', (string) $mail->inhalt_html);
        $this->assertSame(1, DB::table('systemmail')->count());
        $this->assertSame('https://verein.example/impressum', Systemnachricht::unkenntlich('https://verein.example/impressum'));

        $eintrag = collect(app(Korrespondenz::class)->verlauf($e['partner_id'], $this->kasse))->firstWhere('richtung', 'system');
        $this->assertNotNull($eintrag);
        $this->assertStringStartsWith('Ihr Anmeldelink', $eintrag->betreff);
        $this->assertNull(app(Korrespondenz::class)->systemmail((int) $mail->id, $e['partner_id'] + 1));

        // Die Datenbank nimmt keinen Link mit Schlüssel an
        $this->expectException(QueryException::class);
        DB::table('systemmail')->insert(['partner_id' => $e['partner_id'], 'an' => 'x@example.org', 'betreff' => 'x', 'inhalt_html' => '<a href="'.$link.'">x</a>']);
    }
}
