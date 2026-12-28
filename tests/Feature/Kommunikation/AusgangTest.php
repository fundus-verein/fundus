<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Filament\Ausgangshinweis;
use App\Filament\Seiten\PostUndDokumente\Ausgangliste;
use App\Filament\Seiten\Start;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Briefstapel;
use App\Kommunikation\Nachrichtbearbeitung;
use App\Kommunikation\Nachrichten;
use App\Kommunikation\PersoenlicheNachrichten;
use App\Kommunikation\Textsatz;
use App\Kommunikation\Versand;
use App\Kommunikation\Versandwegwechsel;
use App\Kommunikation\Vorlagen;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Ausgang mit Freigabe für Einzelnachrichten (Fachkonzept 11.3, 21.11.2026). Daten erfunden. */
final class AusgangTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $ich;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Mail::fake();
        $this->travelTo('2026-05-04 10:00');
        $this->ich = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($this->ich, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->ich);
        $v = app(Vorlagen::class);
        foreach (['email', 'brief'] as $kanal) {
            $v->anlegen('persoenlich', $kanal, '2026-01-01', 'Persönlich', '{{betreff}}', "{{briefanrede}},\n\n{{nachrichtentext}}");
        }
    }

    private function nachricht(string $kanal = 'email', bool $sofort = false): int
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Eva', 'nachname' => 'Beispiel'],
            anschrift: ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim'], email: 'eva@example.org');

        return app(PersoenlicheNachrichten::class)->senden($partner, $kanal, 'Ihr Helferdienst', 'danke für Ihre Hilfe.', sofort: $sofort);
    }

    private function zweitePersonAn(): void
    {
        app(Vereinsparameter::class)->festlegen('kommunikation.ausgang_zweite_person', '2026-01-01', true, kommentar: 'Test', heute: '2026-01-01');
    }

    /**
     * Versendet eine Welle und liefert die Nachrichten mit Zustellereignis
     *
     * @return list<int>
     */
    private function versandt(): array
    {
        app(Versand::class)->welle();

        return array_values(DB::table('nachricht_zustellung')->pluck('nachricht_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    #[Test]
    public function mail_wartet_im_ausgang_bis_zur_freigabe(): void
    {
        $id = $this->nachricht();
        $ausgang = app(Ausgang::class);

        $this->assertSame([$id], array_map(fn (\stdClass $n): int => (int) $n->nachricht_id, $ausgang->offen()));
        $this->assertSame('Eva Beispiel', $ausgang->offen()[0]->empfaenger);
        $this->assertNotContains($id, $this->versandt());

        $this->assertSame(1, $ausgang->freigeben($this->ich->id, [$id]));
        $this->assertContains($id, $this->versandt());
        $this->assertSame(0, $ausgang->anzahlOffen());

        $this->expectExceptionMessage('schon entschieden');
        $ausgang->verwerfen($this->ich->id, [$id]);
    }

    #[Test]
    public function verworfen_geht_nie_hinaus_und_bleibt_im_verlauf(): void
    {
        $id = $this->nachricht('brief');
        app(Ausgang::class)->verwerfen($this->ich->id, [$id], '  falscher Empfänger ');

        $this->assertSame(['verworfen', 'falscher Empfänger'], [DB::table('nachricht_ausgang')->where('nachricht_id', $id)->value('entscheidung'),
            DB::table('nachricht_ausgang')->where('nachricht_id', $id)->value('entscheidungsgrund')]);
        $this->assertArrayNotHasKey('einzel', app(Briefstapel::class)->offeneQuellen());
    }

    #[Test]
    public function sofort_versenden_gibt_gleich_frei(): void
    {
        $id = $this->nachricht(sofort: true);

        $this->assertSame('freigegeben', DB::table('nachricht_ausgang')->where('nachricht_id', $id)->value('entscheidung'));
        $this->assertContains($id, $this->versandt());
    }

    #[Test]
    public function mit_zweiter_person_gibt_der_ersteller_nicht_selbst_frei(): void
    {
        $this->zweitePersonAn();
        $ausgang = app(Ausgang::class);
        $this->assertFalse($ausgang->sofortMoeglich());

        $id = $this->nachricht();
        $this->assertNotNull($ausgang->hindernis($this->ich->id, $this->ich->id, 'freigegeben'));
        $this->assertNull($ausgang->hindernis($this->ich->id, $this->ich->id, 'verworfen'), 'Verwerfen darf der Ersteller immer');

        $andere = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($andere, Rolle::Schriftfuehrung, '2020-01-01');
        $ohneRecht = $this->konto('Pruefer');
        $this->assertNotNull($ausgang->hindernis($ohneRecht->id, $this->ich->id, 'freigegeben'));
        $ausgang->freigeben($andere->id, [$id]);
        $this->assertSame($andere->id, (int) DB::table('nachricht_ausgang')->where('nachricht_id', $id)->value('entschieden_von'));

        $this->expectExceptionMessage('zweite Person');
        $this->nachricht(sofort: true);
    }

    #[Test]
    public function die_datenbank_laesst_nichts_am_ausgang_vorbei(): void
    {
        $mail = $this->nachricht();
        $brief = $this->nachricht('brief');

        foreach ([
            fn () => DB::table('nachricht_zustellung')->insert(['nachricht_id' => $mail, 'ereignis' => 'versendet']),
            fn () => DB::table('nachricht_ausgang')->insert(['nachricht_id' => $mail, 'erstellt_von' => $this->ich->id]),
            // Eine Freigabe trägt keinen Grund, und eine Entscheidung ist nie halb (CHECK)
            fn () => DB::table('nachricht_ausgang')->where('nachricht_id', $brief)->update(['entschieden_am' => DB::raw('now()'), 'entschieden_von' => $this->ich->id, 'entscheidung' => 'freigegeben', 'entscheidungsgrund' => 'x']),
            fn () => DB::table('nachricht_ausgang')->where('nachricht_id', $brief)->update(['entscheidung' => 'freigegeben']),
            // Sonst ist am Ausgang nichts zu ändern (E-23, E-37)
            fn () => DB::table('nachricht_ausgang')->where('nachricht_id', $brief)->update(['erstellt_von' => $this->ich->id]),
        ] as $i => $schritt) {
            try {
                DB::transaction($schritt);
                $this->fail("Schritt {$i} hätte scheitern müssen");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertFalse((bool) DB::scalar('select nachricht_freigegeben(?)', [$brief]));
    }

    #[Test]
    public function erinnerung_einmal_je_nachricht_nach_der_eingestellten_zeit(): void
    {
        $id = $this->nachricht();
        $ausgang = app(Ausgang::class);

        $this->travel(119)->minutes();
        $this->assertSame(0, $ausgang->erinnern());

        $this->travel(2)->minutes();
        $this->assertSame(1, $ausgang->erinnern());
        $this->assertNotNull(DB::table('nachricht_ausgang')->where('nachricht_id', $id)->value('erinnert_am'));

        $this->travel(5)->hours();
        $this->assertSame(0, $ausgang->erinnern(), 'nur einmal');
    }

    #[Test]
    public function abgelegt_am_stimmt_auch_in_einer_datenbanksitzung_in_utc(): void
    {
        // Fehlerbericht 21.11.2026: Ortszeit ohne Zeitzone landete in einer UTC-Sitzung eine (im Sommer zwei) Stunden später
        DB::statement("set time zone 'UTC'");
        try {
            $id = $this->nachricht();
            $berlin = DB::selectOne("select to_char(abgelegt_am at time zone 'Europe/Berlin', 'YYYY-MM-DD HH24:MI') as zeit from nachricht_ausgang where nachricht_id = ?", [$id]);
        } finally {
            DB::statement("set time zone 'Europe/Berlin'");
        }
        $this->assertSame('2026-05-04 10:00', $berlin->zeit);
    }

    #[Test]
    public function erinnerung_prueft_vor_dem_abschicken_noch_einmal(): void
    {
        $id = $this->nachricht();
        $this->travel(3)->hours();
        $ausgang = app(Ausgang::class);
        // Mail::fake zählt Mail::html nicht mit: echten Mailer mit Transport „array“ nehmen, der jede Mail festhält
        config(['mail.default' => 'array']);
        app()->forgetInstance('mail.manager');
        app()->forgetInstance('mailer');
        Mail::clearResolvedInstances();

        // Während der Lauf die fälligen Nachrichten gesucht hat, gibt jemand frei
        $freigegeben = false;
        DB::listen(function ($query) use (&$freigegeben, $ausgang, $id): void {
            if (! $freigegeben && str_contains($query->sql, 'make_interval(hours')) {
                $freigegeben = true;
                $ausgang->freigeben($this->ich->id, [$id]);
            }
        });

        $this->assertSame(0, $ausgang->erinnern());
        $this->assertTrue($freigegeben);
        $this->assertNull(DB::table('nachricht_ausgang')->where('nachricht_id', $id)->value('erinnert_am'));
        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(0, $transport->messages(), 'keine Erinnerung an schon Freigegebenes');
    }

    #[Test]
    public function ausgangsliste_zeigt_offene_und_gibt_frei(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('verwaltung'));
        $id = $this->nachricht();

        $this->assertSame('1', Ausgangliste::getNavigationBadge());
        // Ansehen zeigt die Mail formatiert im Rahmen, wie sie hinausgeht (27.11.2026), nicht nur den Text
        $zeile = (array) collect(app(Ausgang::class)->offen())->firstWhere('nachricht_id', $id);
        $ansicht = (string) Ausgangliste::ansicht($zeile);
        $this->assertStringContainsString('title="Inhalt der E-Mail"', $ansicht);
        $this->assertStringNotContainsString('cid:', $ansicht, 'Logo als data:-Adresse, nicht als Content-ID');
        Livewire::test(Ausgangliste::class)
            ->assertSee('Eva Beispiel')->assertSee('Ihr Helferdienst')
            ->callTableAction('freigeben', (string) $id)
            ->assertHasNoErrors()
            ->assertDontSee('Ihr Helferdienst');
        $this->assertSame('freigegeben', DB::table('nachricht_ausgang')->where('nachricht_id', $id)->value('entscheidung'));
    }

    #[Test]
    public function bearbeiten_aendert_mail_und_brief_bis_zur_freigabe(): void
    {
        $bearbeitung = app(Nachrichtbearbeitung::class);
        $mail = $this->nachricht();
        $e = $bearbeitung->entwurf($mail);
        $this->assertSame(['Ihr Helferdienst', 'danke für Ihre Hilfe.'], [$e['betreff'], $e['text']]);

        $bearbeitung->speichern($this->ich->id, $mail, 'Neuer Betreff', "{{briefanrede}},\n\nganz **herzlichen** Dank.", $e['stand'], 'Ton');
        $n = DB::table('nachricht')->where('id', $mail)->first();
        $this->assertNotNull($n);
        $this->assertSame('Neuer Betreff', $n->betreff);
        $this->assertStringContainsString('<strong>herzlichen</strong>', (string) $n->inhalt_html);
        $this->assertStringContainsString('Sehr geehrte Frau Beispiel,', (string) $n->inhalt_text);
        $this->assertStringContainsString('Sehr geehrte Frau Beispiel,', $bearbeitung->entwurf($mail)['text']);
        $this->assertSame('Ton', $bearbeitung->verlauf($mail)[0]->grund);
        // Der frühere Wortlaut steht im Änderungsprotokoll
        $alt = (string) DB::table('aenderungsprotokoll')->where('tabelle', 'nachricht')->where('datensatz', (string) $mail)->orderByDesc('lfd_nr')->value('alt');
        $this->assertStringContainsString('Ihr Helferdienst', $alt);

        try {
            $bearbeitung->speichern($this->ich->id, $mail, 'Zu spät', 'x', $e['stand']);
            $this->fail('gleichzeitige Bearbeitung');
        } catch (\DomainException $f) {
            $this->assertStringContainsString('jemand anders', $f->getMessage());
        }

        $brief = $this->nachricht('brief');
        $vorher = (array) json_decode((string) DB::table('nachricht')->where('id', $brief)->value('inhalt_satz'), true);
        $bearbeitung->speichern($this->ich->id, $brief, 'Brief neu', 'Nur ein Satz.');
        $satz = (array) json_decode((string) DB::table('nachricht')->where('id', $brief)->value('inhalt_satz'), true);
        $this->assertSame('Brief neu', $satz['betreff']);
        $this->assertSame('Nur ein Satz.', $satz['bloecke'][0]['teile'][0]['text']);
        $this->assertSame([$vorher['anschrift'], $vorher['datum'], $vorher['qr']], [$satz['anschrift'], $satz['datum'], $satz['qr']]);

        app(Ausgang::class)->freigeben($this->ich->id, [$mail]);
        $this->expectExceptionMessage('schon entschieden');
        $bearbeitung->speichern($this->ich->id, $mail, 'Danach', 'Danach');
    }

    #[Test]
    public function wer_bearbeitet_gibt_mit_zweiter_person_nicht_frei(): void
    {
        $this->zweitePersonAn();
        $id = $this->nachricht();
        $andere = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($andere, Rolle::Schriftfuehrung, '2020-01-01');
        app(Nachrichtbearbeitung::class)->speichern($andere->id, $id, 'Geändert', 'Geändert');

        $this->assertSame([$andere->id], app(Ausgang::class)->offen()[0]->bearbeiter);
        $dritte = $this->mitZweitemFaktor($this->konto('Dritte'));
        $this->aktiveRolle($dritte, Rolle::Schriftfuehrung, '2020-01-01');
        try {
            app(Ausgang::class)->freigeben($andere->id, [$id]);
            $this->fail('Bearbeiter gibt frei');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('bearbeitet hat', $e->getMessage());
        }
        $this->assertSame(1, app(Ausgang::class)->freigeben($dritte->id, [$id]));
    }

    #[Test]
    public function die_datenbank_schuetzt_den_inhalt(): void
    {
        $id = $this->nachricht();
        $frei = $this->nachricht(sofort: true);
        foreach ([
            'ohne Vermerk' => fn () => DB::table('nachricht')->where('id', $id)->update(['betreff' => 'x']),
            'freigegeben' => fn () => app(Nachrichtbearbeitung::class)->speichern($this->ich->id, $frei, 'x', 'x'),
            'Empfänger' => fn () => DB::table('nachricht')->where('id', $id)->update(['ziel' => 'x@example.org']),
            'löschen' => fn () => DB::table('nachricht')->where('id', $id)->delete(),
            'Vermerk ändern' => fn () => DB::table('nachricht_bearbeitung')->update(['grund' => 'x']),
        ] as $was => $schritt) {
            try {
                DB::transaction($schritt);
                $this->fail($was);
            } catch (QueryException|\DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function werte_mit_sonderzeichen_wirken_beim_bearbeiten_nicht_als_formatierung(): void
    {
        $werte = ['name' => '*Weber* _x_ a_b@c', 'liste' => "1. Rate\n- zwei"];
        $quelle = Textsatz::quelltext("Hallo {{name}}\n\n{{liste}}", $werte);
        $html = Textsatz::html($quelle, []);
        $this->assertStringContainsString('*Weber* _x_ a_b@c', $html);
        $this->assertStringNotContainsString('<em>', $html);
        $this->assertStringNotContainsString('<li>', $html);
        $this->assertSame("Hallo *Weber* _x_ a_b@c\n\n1. Rate\n- zwei\n", Textsatz::text($quelle, []));
    }

    /**
     * Mahnung aus Vorlagen wie im Mahnwesen, im Ausgang; ohne E-Mail-Adresse als Brief
     *
     * @param  array{email: int, brief: int}  $vorlagen
     */
    private function mahnung(array $vorlagen, bool $mitEmail = true): int
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Herr', 'vorname' => 'Max', 'nachname' => 'Muster'],
            anschrift: ['strasse' => 'Testweg 2', 'plz' => '68159', 'ort' => 'Mannheim'], email: $mitEmail ? 'max@example.org' : null);

        return DB::transaction(function () use ($partner, $vorlagen): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Mahnung (Test)');
            $id = (int) app(Nachrichten::class)->erzeugen($partner, 'mahnung', $vorlagen, '2026-05-04',
                ['mahnstufe' => 'Zahlungserinnerung', 'betrag' => '24,00 €', 'forderungen' => 'Beitrag 2026: 24,00 €']);
            app(Ausgang::class)->ablegen($id, $this->ich->id);

            return $id;
        });
    }

    /** Versandweg im Ausgang ändern (4.12.2026): eine bearbeitete persönliche Nachricht behält ihren Text */
    #[Test]
    public function versandweg_wechseln_behaelt_den_bearbeiteten_text(): void
    {
        $wechsel = app(Versandwegwechsel::class);
        $id = $this->nachricht();
        $this->assertSame(['kanal' => 'brief', 'ziel' => 'Testweg 1, 68159 Mannheim', 'hindernis' => null], $wechsel->moeglich($id));

        $this->assertSame('brief', $wechsel->wechseln($this->ich->id, $id, 'hat keine Mail mehr'));
        $n = DB::table('nachricht')->where('id', $id)->first();
        $this->assertNotNull($n);
        $this->assertSame(['brief', 'Ihr Helferdienst', null], [$n->kanal, $n->betreff, $n->inhalt_html]);
        $this->assertStringContainsString('Testweg 1', (string) $n->ziel);
        $satz = (array) json_decode((string) $n->inhalt_satz, true);
        $this->assertStringContainsString('danke für Ihre Hilfe.', json_encode($satz['bloecke'], JSON_UNESCAPED_UNICODE) ?: '');
        $vermerk = DB::table('nachricht_bearbeitung')->where('nachricht_id', $id)->first(['kanal_vorher', 'grund', 'bearbeitet_von']);
        $this->assertSame(['email', 'hat keine Mail mehr', $this->ich->id], [$vermerk?->kanal_vorher, $vermerk?->grund, (int) $vermerk?->bearbeitet_von]);

        // Und zurück: wieder eine Mail an die Adresse aus der Kanalwahl
        $this->assertSame('email', $wechsel->wechseln($this->ich->id, $id));
        $n = DB::table('nachricht')->where('id', $id)->first();
        $this->assertNotNull($n);
        $this->assertSame(['email', 'eva@example.org', null], [$n->kanal, $n->ziel, $n->inhalt_satz]);
        $this->assertStringContainsString('danke für Ihre Hilfe.', (string) $n->inhalt_html);

        // Nach der Freigabe bleibt der Weg
        app(Ausgang::class)->freigeben($this->ich->id, [$id]);
        $this->expectExceptionMessage('schon entschieden');
        $wechsel->wechseln($this->ich->id, $id);
    }

    #[Test]
    public function versandweg_aus_der_vorlage_des_neuen_kanals_und_nur_mit_ziel(): void
    {
        $v = app(Vorlagen::class);
        $mail = $v->anlegen('mahnung', 'email', '2026-01-01', 'Mahnung Mail', '{{mahnstufe}}', "{{briefanrede}},\n\nper Mail: {{betrag}}{{#wenn brief}} (Brief){{/wenn}}");
        $brief = $v->anlegen('mahnung', 'brief', '2026-01-01', 'Mahnung Brief', '{{mahnstufe}}', "{{briefanrede}},\n\nper Post: {{betrag}}{{#wenn brief}} (Brief){{/wenn}}");
        $id = $this->mahnung(['email' => $mail, 'brief' => $brief]);
        $this->assertSame('email', DB::table('nachricht')->where('id', $id)->value('kanal'));

        // Unbearbeitet: neu aus der Brief-Vorlage des Zwecks, mit den gespeicherten Werten
        app(Versandwegwechsel::class)->wechseln($this->ich->id, $id);
        $n = DB::table('nachricht')->where('id', $id)->first();
        $this->assertNotNull($n);
        $this->assertStringContainsString('per Post: 24,00 € (Brief)', (string) $n->quelltext);
        $this->assertSame((int) $v->fassung($brief, '2026-05-04')?->id, (int) $n->vorlage_fassung_id);

        // Ohne E-Mail-Adresse geht es nur als Brief; der Knopf nennt den Grund
        $ohne = $this->mahnung(['email' => $mail, 'brief' => $brief], mitEmail: false);
        $this->assertSame('brief', DB::table('nachricht')->where('id', $ohne)->value('kanal'));
        $this->assertStringContainsString('keine zustellbare E-Mail-Adresse', (string) app(Versandwegwechsel::class)->moeglich($ohne)['hindernis']);
        Filament::setCurrentPanel(Filament::getPanel('verwaltung'));
        Livewire::test(Ausgangliste::class)
            ->assertTableActionDisabled('versandweg', (string) $ohne)
            ->assertTableActionEnabled('versandweg', (string) $id)
            ->callTableAction('versandweg', (string) $id, ['grund' => 'doch per Mail'])
            ->assertNotified('Versandweg geändert');
        $this->assertSame(['email', 'max@example.org'], array_values((array) DB::table('nachricht')->where('id', $id)->first(['kanal', 'ziel'])));
        $this->assertStringContainsString('per Mail: 24,00 €', (string) DB::table('nachricht')->where('id', $id)->value('inhalt_text'));
        $this->assertStringNotContainsString('(Brief)', (string) DB::table('nachricht')->where('id', $id)->value('inhalt_text'));
    }

    #[Test]
    public function die_datenbank_wechselt_den_kanal_nur_mit_vermerk(): void
    {
        $id = $this->nachricht();
        $ziel = ['kanal' => 'brief', 'ziel' => 'Testweg 1', 'inhalt_satz' => '{}', 'inhalt_html' => null];
        foreach ([
            'ohne Vermerk' => fn () => DB::table('nachricht')->where('id', $id)->update($ziel),
            'Vermerk ohne Kanal' => function () use ($id, $ziel): void {
                DB::table('nachricht_bearbeitung')->insert(['nachricht_id' => $id, 'bearbeitet_von' => $this->ich->id]);
                DB::table('nachricht')->where('id', $id)->update($ziel);
            },
            'nur das Ziel' => function () use ($id): void {
                DB::table('nachricht_bearbeitung')->insert(['nachricht_id' => $id, 'bearbeitet_von' => $this->ich->id, 'kanal_vorher' => 'email']);
                DB::table('nachricht')->where('id', $id)->update(['ziel' => 'andere@example.org']);
            },
        ] as $was => $schritt) {
            try {
                DB::transaction($schritt);
                $this->fail($was);
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function bearbeiten_in_der_ausgangsliste(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('verwaltung'));
        $id = $this->nachricht();
        $seite = Livewire::test(Ausgangliste::class)
            ->mountTableAction('bearbeiten', (string) $id)
            ->assertTableActionDataSet(['betreff' => 'Ihr Helferdienst'])
            ->setTableActionData(['betreff' => 'Aus der Maske', 'text' => 'Neuer Text'])
            ->callMountedTableAction(['vorschau' => true]);
        $this->assertSame('Ihr Helferdienst', DB::table('nachricht')->where('id', $id)->value('betreff'), 'die Vorschau speichert nichts');
        $seite->assertHasNoErrors();

        Livewire::test(Ausgangliste::class)
            ->callTableAction('bearbeiten', (string) $id, ['betreff' => 'Aus der Maske', 'text' => 'Neuer Text'])
            ->assertHasNoErrors()->assertSee('bearbeitet von');
        $this->assertSame('Aus der Maske', DB::table('nachricht')->where('id', $id)->value('betreff'));
    }

    /** Freigeben und Verwerfen im Fenster „Ansehen“ (28.11.2026, A6), mit „Freigeben und nächste“ */
    #[Test]
    public function freigeben_und_verwerfen_im_fenster_ansehen(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('verwaltung'));
        $this->nachricht();
        $this->nachricht();
        $this->nachricht();
        $seite = Livewire::test(Ausgangliste::class);
        // Reihenfolge der Liste, wie das Fenster sie blättert
        $ids = array_map(fn (array $z): string => (string) $z['nachricht_id'], array_values(collect(app(Ausgang::class)->offen())->map(fn (\stdClass $n): array => (array) $n)->all()));
        $this->assertCount(3, $ids);

        $seite->assertActionEnabled([TestAction::make('ansehen')->table($ids[0]), TestAction::make('fensterFreigeben')])
            ->callAction([TestAction::make('ansehen')->table($ids[0]), TestAction::make('fensterFreigebenWeiter')])
            ->assertHasNoErrors()
            ->assertActionMounted(TestAction::make('ansehen')->table($ids[1]))
            ->call('unmountAction');
        $this->assertSame('freigegeben', DB::table('nachricht_ausgang')->where('nachricht_id', $ids[0])->value('entscheidung'));

        $seite->callAction([TestAction::make('ansehen')->table($ids[1]), TestAction::make('fensterVerwerfen')], ['grund' => 'doppelt'])
            ->assertHasNoErrors()
            ->assertActionNotMounted(TestAction::make('ansehen')->table($ids[1]));
        $this->assertSame('verworfen', DB::table('nachricht_ausgang')->where('nachricht_id', $ids[1])->value('entscheidung'));

        // Die letzte: freigeben schließt das Fenster
        $seite->callAction([TestAction::make('ansehen')->table($ids[2]), TestAction::make('fensterFreigebenWeiter')])
            ->assertActionNotMounted(TestAction::make('ansehen')->table($ids[2]));
        $this->assertSame('freigegeben', DB::table('nachricht_ausgang')->where('nachricht_id', $ids[2])->value('entscheidung'));
    }

    /** „Bearbeiten“ im Fenster „Ansehen“ (28.12.2026): Vorschau speichert nichts, danach zeigt das Fenster den neuen Text */
    #[Test]
    public function bearbeiten_im_fenster_ansehen(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('verwaltung'));
        $id = (string) $this->nachricht();
        $fenster = TestAction::make('ansehen')->table($id);

        $seite = Livewire::test(Ausgangliste::class)
            ->mountAction([$fenster, TestAction::make('fensterBearbeiten')])
            ->assertSchemaStateSet(['betreff' => 'Ihr Helferdienst'])
            ->fillForm(['betreff' => 'Aus dem Fenster', 'text' => 'Neuer Text'])
            ->callMountedAction(['vorschau' => true]);
        $this->assertSame('Ihr Helferdienst', DB::table('nachricht')->where('id', $id)->value('betreff'), 'die Vorschau speichert nichts');
        $seite->assertHasNoErrors()->assertActionMounted([$fenster, TestAction::make('fensterBearbeiten'), TestAction::make('mailAnsicht')])
            ->call('unmountAction', false)
            ->callMountedAction()
            ->assertHasNoErrors()
            ->assertActionMounted($fenster)
            ->assertSee('Aus dem Fenster');
        $this->assertSame('Aus dem Fenster', DB::table('nachricht')->where('id', $id)->value('betreff'));
    }

    /** Die Vier-Augen-Regel gilt im Fenster wie in der Zeile: eigene Nachricht ausgegraut, verwerfen geht */
    #[Test]
    public function im_fenster_gilt_die_vier_augen_regel(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('verwaltung'));
        $this->zweitePersonAn();
        $id = (string) $this->nachricht();

        Livewire::test(Ausgangliste::class)
            ->assertActionDisabled([TestAction::make('ansehen')->table($id), TestAction::make('fensterFreigeben')])
            ->assertActionDisabled([TestAction::make('ansehen')->table($id), TestAction::make('fensterFreigebenWeiter')])
            ->assertActionEnabled([TestAction::make('ansehen')->table($id), TestAction::make('fensterVerwerfen')]);
    }

    /** Hinweis „im Ausgang“ auf jeder Seite (5.12.2026): zählt alle wartenden, nennt die eigenen, verschwindet bei leerem Ausgang */
    #[Test]
    public function der_hinweis_im_ausgang_steht_auf_jeder_seite(): void
    {
        Filament::setCurrentPanel('verwaltung');
        Livewire::test(Ausgangshinweis::class)->assertDontSee('im Ausgang');

        $id = $this->nachricht();
        $this->nachricht('brief');
        $this->get(Start::getUrl())->assertOk()->assertSee('data-fu-ausgangshinweis', false)->assertSee('2 Nachrichten warten im Ausgang auf die Freigabe, davon 2 von dir erstellt');

        app(Ausgang::class)->freigeben($this->ich->id, [$id]);
        Livewire::test(Ausgangshinweis::class)->assertSee('1')->assertSee('Eine Nachricht wartet im Ausgang');
    }
}
