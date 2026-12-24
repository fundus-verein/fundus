<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Filament\Seiten\PostUndDokumente\Briefstapelliste;
use App\Gruppen\Gruppen;
use App\Kommunikation\Aussendungen;
use App\Kommunikation\Briefstapel;
use App\Kommunikation\Nachrichten;
use App\Kommunikation\Vorlagen;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Briefstapel neu setzen und Briefe neu aus der Vorlage fassen (Fachkonzept 11.5, E-51). Daten erfunden. */
final class BriefstapelErsetzenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $schrift;

    private int $briefvorlage;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-05-04 10:00');
        $this->schrift = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($this->schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->schrift);
        app(Vereinsparameter::class)->festlegen('verein.ort', '2026-01-01', 'Mannheim', kommentar: 'Test', heute: '2026-05-04');
    }

    /** @return int ID der freigegebenen Aussendung mit zwei Briefen (Weber 68159, Berg 10115) */
    private function aussendung(bool $eigenerTextFuerWeber = false): int
    {
        $v = app(Vorlagen::class);
        $email = $v->anlegen('einladung_mv', 'email', '2026-01-01', 'Einladung', 'Einladung', 'Hallo');
        $this->briefvorlage = $v->anlegen('einladung_mv', 'brief', '2026-01-01', 'Einladung (Brief)', 'Einladung zur Mitgliederversammlung',
            "{{briefanrede}},\n\nwir laden herzlich ein.\n\nMit freundlichen Grüßen\nDer Vorstand");
        $partner = [];
        foreach ([['Weber', '68159'], ['Berg', '10115']] as [$name, $plz]) {
            $id = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Herr', 'vorname' => 'Ben', 'nachname' => $name],
                anschrift: ['strasse' => 'Testweg', 'hausnummer' => '1', 'plz' => $plz, 'ort' => 'Teststadt']);
            app(Mitgliederverwaltung::class)->aufnehmen($id, '2020-01-01', app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Art '.$name, true, true));
            $partner[] = $id;
        }
        $gruppe = app(Gruppen::class)->anlegen('Brieftest', '2020-01-01');
        app(Gruppen::class)->aufnehmen($gruppe, $partner, '2020-01-01');
        $id = app(Aussendungen::class)->vorbereiten('einladung_mv', 'MV 2026', ['gruppe' => $gruppe], ['email' => $email, 'brief' => $this->briefvorlage], '2026-05-04', '2026-05-04');
        if ($eigenerTextFuerWeber) {
            app(Aussendungen::class)->textSetzen($id, $partner[0], ['betreff' => 'Persönliche Einladung', 'text' => "Lieber Ben,\n\nkomm bitte auch."]);
        }
        app(Aussendungen::class)->freigeben($id);

        return $id;
    }

    private function briefAn(string $nachname, int $aussendung): int
    {
        return (int) DB::table('nachricht as n')->join('personenname as p', 'p.partner_id', '=', 'n.partner_id')
            ->where(['n.aussendung_id' => $aussendung, 'n.kanal' => 'brief', 'p.nachname' => $nachname])->value('n.id');
    }

    #[Test]
    public function neu_setzen_ersetzt_den_stapel_und_holt_die_vereinsdaten_von_heute(): void
    {
        $aussendung = $this->aussendung();
        $stapel = app(Briefstapel::class);
        $alt = $stapel->erstellen($aussendung);
        $stapel->gedruckt($alt, '2026-05-04');
        $text = DB::table('nachricht')->where('aussendung_id', $aussendung)->where('kanal', 'brief')->orderBy('id')->pluck('inhalt_satz')->all();

        app(Vereinsparameter::class)->festlegen('verein.telefon', '2026-05-04', '0621 000000', kommentar: 'Test', heute: '2026-05-04');
        $neu = $stapel->neuSetzen($alt);

        $liste = collect($stapel->liste())->keyBy('id')->all();
        $this->assertNotNull($liste[$alt]->ersetzt_am);
        $this->assertNull($liste[$neu]->ersetzt_am);
        $this->assertSame($alt, (int) $liste[$neu]->vorgaenger_id);
        $this->assertSame(2, (int) $liste[$neu]->briefe);
        // Der Text der Briefe bleibt, wie er freigegeben ist; die Datei des alten Stapels bleibt lesbar
        $this->assertSame($text, DB::table('nachricht')->where('aussendung_id', $aussendung)->where('kanal', 'brief')->orderBy('id')->pluck('inhalt_satz')->all());
        $this->assertStringStartsWith('%PDF-', $stapel->datei($alt));
        $this->assertNotSame($stapel->datei($alt), $stapel->datei($neu));
        $this->assertSame([], $stapel->offeneQuellen());

        // Der ersetzte Stapel geht nicht mehr zur Post, auch nicht am Dienst vorbei
        try {
            $stapel->zurPost($alt, '2026-05-04');
            $this->fail('Ersetzter Stapel ging zur Post');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('ersetzt', $e->getMessage());
        }
        try {
            DB::transaction(fn () => DB::table('briefstapel')->where('id', $alt)->update(['zur_post_am' => '2026-05-04', 'zur_post_von' => $this->schrift->id]));
            $this->fail('Ersetzter Stapel ging am Dienst vorbei zur Post');
        } catch (QueryException $e) {
            $this->assertStringContainsString('ist ersetzt und wird nicht mehr', $e->getMessage());
        }

        // Ein Brief steht nie in zwei gültigen Stapeln
        try {
            DB::transaction(fn () => DB::table('briefstapel_brief')->insert(['nachricht_id' => $this->briefAn('Weber', $aussendung), 'briefstapel_id' => $alt, 'nr' => 9]));
            $this->fail('Brief in zweitem gültigen Stapel');
        } catch (QueryException $e) {
            $this->assertStringContainsString('schon in einem gültigen Briefstapel', $e->getMessage());
        }

        $this->expectExceptionMessage('schon ersetzt');
        $stapel->neuSetzen($alt);
    }

    #[Test]
    public function nach_zur_post_bleibt_der_stapel(): void
    {
        $stapel = app(Briefstapel::class);
        $id = $stapel->erstellen($this->aussendung());
        $stapel->gedruckt($id, '2026-05-04');
        $stapel->zurPost($id, '2026-05-04');

        $this->expectExceptionMessage('schon zur Post gegeben');
        $stapel->neuSetzen($id);
    }

    #[Test]
    public function neu_aus_vorlage_nimmt_die_freigabe_zurueck_und_setzt_den_rest_neu(): void
    {
        $aussendung = $this->aussendung();
        $stapel = app(Briefstapel::class);
        $alt = $stapel->erstellen($aussendung);
        $weber = $this->briefAn('Weber', $aussendung);
        $berg = $this->briefAn('Berg', $aussendung);
        $this->assertSame(['{}', false], [DB::table('nachricht')->where('id', $weber)->value('platzhalterwerte'), DB::table('nachricht')->where('id', $weber)->value('eigener_text')]);
        $auswahl = collect($stapel->briefeZurAuswahl($alt))->keyBy('id')->all();
        $this->assertFalse($auswahl[$weber]->bearbeitet);
        $this->assertNull($auswahl[$weber]->hindernis);

        app(Vorlagen::class)->neueFassung($this->briefvorlage, '2026-05-04', 'Einladung (Brief)', 'Einladung zur Mitgliederversammlung 2026',
            "{{briefanrede}},\n\nwir laden Sie sehr herzlich ein.\n\nMit freundlichen Grüßen\nDer Vorstand", 'Neuer Wortlaut');
        $neu = $stapel->neuAusVorlage($alt, [$weber]);

        // Weber: neu gefasst, wartet auf Freigabe; Berg: sofort in einem neuen Stapel
        $n = DB::table('nachricht')->where('id', $weber)->firstOrFail();
        $this->assertSame('Einladung zur Mitgliederversammlung 2026', $n->betreff);
        $this->assertStringContainsString('sehr herzlich', (string) $n->inhalt_text);
        $this->assertNotNull($neu);
        $this->assertSame([$berg], DB::table('briefstapel_brief')->where('briefstapel_id', $neu)->pluck('nachricht_id')->map(intval(...))->all());
        $this->assertSame([$weber], array_map(fn (\stdClass $f): int => (int) $f->nachricht_id, $stapel->neufassungen()));
        $this->assertSame([], $stapel->offeneQuellen(), 'Ohne neue Freigabe kommt der Brief in keinen Stapel');

        // Ohne Neufassung bleibt ein freigegebener Brief fest
        try {
            DB::transaction(fn () => DB::table('nachricht')->where('id', $berg)->update(['betreff' => 'Anders']));
            $this->fail('Nachricht änderte sich ohne Neufassung');
        } catch (QueryException $e) {
            $this->assertStringContainsString('nicht (mehr) offen im Ausgang', $e->getMessage());
        }

        $this->assertSame(1, $stapel->neufassungFreigeben([$weber]));
        $quellen = app(Briefstapel::class)->offeneQuellen();
        $this->assertSame(['titel' => 'MV 2026', 'briefe' => 1], $quellen[$aussendung]);
        $dritter = $stapel->erstellen($aussendung);
        $this->assertSame([$weber], DB::table('briefstapel_brief')->where('briefstapel_id', $dritter)->pluck('nachricht_id')->map(intval(...))->all());
        $this->assertSame([], $stapel->neufassungen());
    }

    #[Test]
    public function mit_zweiter_person_gibt_nicht_frei_wer_neu_gefasst_hat(): void
    {
        $aussendung = $this->aussendung();
        $stapel = app(Briefstapel::class);
        $alt = $stapel->erstellen($aussendung);
        $this->assertNull($stapel->neuAusVorlage($alt, [$this->briefAn('Weber', $aussendung), $this->briefAn('Berg', $aussendung)]));
        app(Vereinsparameter::class)->festlegen('kommunikation.ausgang_zweite_person', '2026-01-01', true, kommentar: 'Test', heute: '2026-01-01');

        $this->expectExceptionMessage('nicht selbst frei');
        $stapel->neufassungFreigeben([$this->briefAn('Weber', $aussendung)]);
    }

    #[Test]
    public function werte_des_zwecks_tragen_die_neufassung(): void
    {
        $vorlage = app(Vorlagen::class)->anlegen('vorabankuendigung', 'brief', '2026-01-01', 'Vorabankündigung', 'Lastschrift am {{faelligkeit}}',
            "{{briefanrede}},\n\nwir ziehen {{betrag}} ein.");
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Herr', 'vorname' => 'Ben', 'nachname' => 'Berg'],
            anschrift: ['strasse' => 'Testweg', 'hausnummer' => '1', 'plz' => '68159', 'ort' => 'Teststadt']);
        $werte = ['glaeubiger_id' => 'DE98ZZZ09999999999', 'mandatsreferenz' => 'M-1', 'betrag' => '24,00 €', 'faelligkeit' => '01.06.2026', 'faelligkeit_jaehrlich' => '01.06.', 'dauerankuendigung' => '',
            'iban_gekuerzt' => 'DE89 **** 3000', 'kontoinhaber' => 'Ben Berg', 'bisherige_mandatsreferenz' => ''];
        $id = DB::transaction(function () use ($partner, $vorlage, $werte): ?int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');

            return app(Nachrichten::class)->erzeugen($partner, 'vorabankuendigung', ['brief' => $vorlage], '2026-05-04', $werte);
        });
        $this->assertEquals($werte, json_decode((string) DB::table('nachricht')->where('id', $id)->value('platzhalterwerte'), true));

        $stapel = app(Briefstapel::class);
        $alt = $stapel->erstellen(null);
        app(Vorlagen::class)->neueFassung($vorlage, '2026-05-04', 'Vorabankündigung', 'Einzug am {{faelligkeit}}',
            "{{briefanrede}},\n\nam {{faelligkeit}} buchen wir {{betrag}} ab.", 'Neuer Wortlaut');
        $stapel->neuAusVorlage($alt, [(int) $id]);

        $n = DB::table('nachricht')->where('id', $id)->firstOrFail();
        $this->assertSame('Einzug am 01.06.2026', $n->betreff);
        $this->assertStringContainsString('am 01.06.2026 buchen wir 24,00 € ab.', (string) $n->inhalt_text);
        $this->assertSame('Mannheim, 04.05.2026', json_decode((string) $n->inhalt_satz, true)['datum']);
    }

    #[Test]
    public function handbearbeitete_briefe_sind_markiert(): void
    {
        $aussendung = $this->aussendung(eigenerTextFuerWeber: true);
        $stapel = app(Briefstapel::class);
        $alt = $stapel->erstellen($aussendung);

        $auswahl = collect($stapel->briefeZurAuswahl($alt))->keyBy('id')->all();
        $this->assertTrue($auswahl[$this->briefAn('Weber', $aussendung)]->bearbeitet);
        $this->assertFalse($auswahl[$this->briefAn('Berg', $aussendung)]->bearbeitet);
        $this->assertFalse($auswahl[$this->briefAn('Berg', $aussendung)]->unbekannt);
    }

    #[Test]
    public function oberflaeche_aktualisieren_und_freigeben(): void
    {
        $aussendung = $this->aussendung(eigenerTextFuerWeber: true);
        $alt = app(Briefstapel::class)->erstellen($aussendung);
        app(Briefstapel::class)->gedruckt($alt, '2026-05-04');
        Filament::setCurrentPanel('verwaltung');

        // Weber ist von Hand bearbeitet und darum abgewählt; vorbelegt ist nur Berg
        Livewire::test(Briefstapelliste::class)
            ->mountAction(TestAction::make('neuAusVorlage')->table((string) $alt))
            ->assertActionDataSet(['briefe' => [(string) $this->briefAn('Berg', $aussendung)]])
            ->assertMountedActionModalSee('vernichten')
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Neu gefasst. Die Briefe stehen oben und warten auf die Freigabe.');

        $berg = $this->briefAn('Berg', $aussendung);
        Livewire::test(Briefstapelliste::class)
            ->assertSee('wartet auf die Freigabe')
            ->callAction(TestAction::make('freigeben')->table('f'.$berg))
            ->assertNotified('Freigegeben');
        $this->assertSame([], app(Briefstapel::class)->neufassungen());

        // Der Rest-Stapel mit Weber lässt sich neu setzen
        $rest = (int) DB::table('briefstapel')->where('vorgaenger_id', $alt)->value('id');
        Livewire::test(Briefstapelliste::class)
            ->callAction(TestAction::make('neuSetzen')->table((string) $rest));
        $this->assertNotNull(DB::table('briefstapel')->where('id', $rest)->value('ersetzt_am'));
    }
}
