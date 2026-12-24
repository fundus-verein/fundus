<?php

declare(strict_types=1);

namespace Tests\Feature\Gueltigkeit;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragsvereinbarungen;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Lastschrift\Bankverbindungen;
use App\Mitglieder\Mitgliederauskunft;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\MitgliedschaftNichtMoeglich;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerauskunft;
use App\Partner\Partnerverwaltung;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\FolgezustaendeVorhanden;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Rückwirkende Änderungen, die vor dem bisherigen Beginn liegen (18.11.2026):
 * „Eintritt vorverlegen“ und allgemein jedes „ab“-Datum vor dem ersten Zustand.
 *
 * Vorher meldeten die Dienste „gilt am … nicht; ändern geht nur innerhalb der Gültigkeit“.
 * Jetzt beginnt der Zustand früher; der bisherige Zeitraum steht im Änderungsprotokoll.
 * Schreibweise der Erwartungen: "ab–bis" mit bis exklusiv, leer = offen.
 */
final class RueckwirkendTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();

        // Uhr festhalten: Die Tests arbeiten mit festen Daten rund um den 1.1.2027. Ohne feste Uhr werden sie rot,
        // sobald diese mehr als 30 Tage zurückliegen (Begründungspflicht bei Rückwirkung, Fachkonzept 3.8).
        $this->travelTo('2026-12-15 10:00');
    }

    private const string IBAN = 'DE89370400440532013000';

    // --- Zeitreihe ---------------------------------------------------------------------------

    #[Test]
    public function gleiche_werte_vor_dem_beginn_verlaengern_den_ersten_zustand_ohne_nachfrage(): void
    {
        $reihe = $this->parameterreihe();
        $this->schreibe($reihe, '2026-06-01', 30);

        $this->schreibe($reihe, '2026-03-01', 30);

        $this->assertSame(['2026-03-01– = 30'], $this->verlauf($reihe));
    }

    #[Test]
    public function andere_werte_vor_dem_beginn_fragen_nach_und_erhalten_den_spaeteren(): void
    {
        $reihe = $this->parameterreihe();
        $this->schreibe($reihe, '2026-06-01', 30);

        try {
            $this->schreibe($reihe, '2026-03-01', 20);
            $this->fail('Ohne Angabe zu den Folgezuständen hätte nachgefragt werden müssen.');
        } catch (FolgezustaendeVorhanden $e) {
            $this->assertSame(['2026-06-01'], $e->beginne);
        }

        $this->schreibe($reihe, '2026-03-01', 20, Folgezustaende::Erhalten);
        $this->assertSame(['2026-03-01–2026-06-01 = 20', '2026-06-01– = 30'], $this->verlauf($reihe));
    }

    #[Test]
    public function ein_spaeterer_wert_kann_frueher_beginnen(): void
    {
        // 30 ab Januar, 20 ab Juli erfasst; in Wahrheit galt 20 schon ab April
        $reihe = $this->parameterreihe();
        $this->schreibe($reihe, '2026-01-01', 30);
        $this->schreibe($reihe, '2026-07-01', 20);

        $this->schreibe($reihe, '2026-04-01', 20);

        $this->assertSame(['2026-01-01–2026-04-01 = 30', '2026-04-01– = 20'], $this->verlauf($reihe));
    }

    #[Test]
    public function der_alte_zeitraum_steht_im_aenderungsprotokoll(): void
    {
        $reihe = $this->parameterreihe();
        $this->schreibe($reihe, '2026-06-01', 30);
        $this->schreibe($reihe, '2026-03-01', 30);

        $eintrag = DB::selectOne(
            "select alt->>'gueltig' as alt, neu->>'gueltig' as neu from aenderungsprotokoll
              where tabelle = 'parameter_wert' and aktion = 'UPDATE' order by lfd_nr desc limit 1",
        );
        $this->assertSame(['[2026-06-01,)', '[2026-03-01,)'], [$eintrag?->alt, $eintrag?->neu]);
    }

    #[Test]
    public function grenze_verschieben_nimmt_den_vorgaenger_mit(): void
    {
        $reihe = $this->parameterreihe();
        $this->schreibe($reihe, '2026-01-01', 30);
        $this->schreibe($reihe, '2026-07-01', 20);

        $reihe->grenzeVerschieben('2026-07-01', '2026-04-01');
        $this->assertSame(['2026-01-01–2026-04-01 = 30', '2026-04-01– = 20'], $this->verlauf($reihe));

        $reihe->grenzeVerschieben('2026-04-01', '2026-09-01');
        $this->assertSame(['2026-01-01–2026-09-01 = 30', '2026-09-01– = 20'], $this->verlauf($reihe));

        $reihe->grenzeVerschieben('2026-01-01', '2025-10-01');
        $this->assertSame(['2025-10-01–2026-09-01 = 30', '2026-09-01– = 20'], $this->verlauf($reihe));
    }

    #[Test]
    public function grenze_verschieben_laesst_keinen_zustand_leer_werden(): void
    {
        $reihe = $this->parameterreihe();
        $this->schreibe($reihe, '2026-01-01', 30);
        $this->schreibe($reihe, '2026-07-01', 20);

        foreach ([['2026-07-01', '2026-01-01'], ['2026-01-01', '2026-07-01'], ['2026-02-01', '2026-03-01']] as [$bisher, $neu]) {
            try {
                $reihe->grenzeVerschieben($bisher, $neu);
                $this->fail("{$bisher} → {$neu} hätte abgelehnt werden müssen.");
            } catch (\DomainException) {
                $this->assertSame(['2026-01-01–2026-07-01 = 30', '2026-07-01– = 20'], $this->verlauf($reihe));
            }
        }
    }

    // --- Mitgliedschaft ----------------------------------------------------------------------

    #[Test]
    public function eintritt_vorverlegen_verschiebt_status_und_mitgliedsart(): void
    {
        [$v, $id] = $this->mitglied('2026-06-01');
        $v->ruhenLassen($id, '2027-01-01');

        $this->assertSame('2026-06-01', $v->eintrittVerlegen($id, '2026-03-01', 'laut Aufnahmeantrag'));

        $auskunft = app(Mitgliederauskunft::class);
        $this->assertSame('2026-03-01', $auskunft->eintritt($id));
        $this->assertSame(['2026-03-01–2027-01-01 aktiv', '2027-01-01– ruhend'],
            array_map(fn (\stdClass $z): string => "{$z->ab}–{$z->bis} {$z->status}", $auskunft->statusverlauf($id)));
        $this->assertSame('2026-03-01', $auskunft->artverlauf($id)[0]->ab);

        $protokoll = DB::selectOne("select aenderungsart, kommentar from aenderungsprotokoll where tabelle = 'mitgliedschaft_status' order by lfd_nr desc limit 1");
        $this->assertSame(['Korrektur', 'laut Aufnahmeantrag'], [$protokoll?->aenderungsart, $protokoll?->kommentar]);
    }

    #[Test]
    public function eintritt_nach_einem_antrag_verschiebt_nur_die_grenze(): void
    {
        [$v, $id] = $this->mitglied('2026-02-01', nurBeantragt: true);
        $v->annehmen($id, '2026-04-01', kommentar: 'Rückwirkend nachgetragen (Test)');

        $v->eintrittVerlegen($id, '2026-03-01', 'Vorstandsbeschluss vom 01.03.');

        $this->assertSame(['2026-02-01–2026-03-01 beantragt', '2026-03-01– aktiv'],
            array_map(fn (\stdClass $z): string => "{$z->ab}–{$z->bis} {$z->status}", app(Mitgliederauskunft::class)->statusverlauf($id)));
        $this->assertSame('2026-02-01', app(Mitgliederauskunft::class)->artverlauf($id)[0]->ab);
    }

    #[Test]
    public function eintritt_verlegen_braucht_begruendung_und_bleibt_im_rahmen(): void
    {
        [$v, $id] = $this->mitglied('2026-06-01');
        $v->ruhenLassen($id, '2027-01-01');

        $this->assertStringContainsString('begründen', $this->fehler(fn () => $v->eintrittVerlegen($id, '2026-03-01', ' ')));
        $this->assertStringContainsString('gilt nur bis 31.12.2026', $this->fehler(fn () => $v->eintrittVerlegen($id, '2027-02-01', 'Test')));
        // Vor dem Beginn der Mitgliedsart geht es auch nicht
        $this->assertStringContainsString('gilt am 01.01.2019 nicht', $this->fehler(fn () => $v->eintrittVerlegen($id, '2019-01-01', 'Test')));
        $this->assertSame('2026-06-01', app(Mitgliederauskunft::class)->eintritt($id));
    }

    #[Test]
    public function eintritt_aendern_in_der_partneransicht(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Mitgliederverwaltung);
        $this->actingAs($user);
        [, $id, $partner] = $this->mitglied('2026-06-01');

        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->callAction(TestAction::make('schritt')->arguments(['mitgliedschaft' => $id, 'schritt' => 'eintritt']),
                ['ab' => '2026-03-01', 'kommentar' => 'laut Aufnahmeantrag'])
            ->assertHasNoActionErrors()
            ->assertNotified('Gespeichert');

        $this->assertSame('2026-03-01', app(Mitgliederauskunft::class)->eintritt($id));
    }

    // --- Partner, Bankverbindung, Beitragsvereinbarung ---------------------------------------

    #[Test]
    public function name_und_anschrift_rueckwirkend_vor_dem_beginn(): void
    {
        $verwaltung = app(Partnerverwaltung::class);
        $partner = $verwaltung->personAnlegen('2026-06-01', ['vorname' => 'Rita', 'nachname' => 'Rückwirkend'],
            anschrift: ['strasse' => 'Hauptstraße', 'hausnummer' => '1', 'plz' => '68159', 'ort' => 'Mannheim']);

        // Gleicher Name schon früher: der Partner gibt es einfach länger
        $verwaltung->fortschreiben(Merkmalsgruppe::Personenname, $partner, '2026-01-01', [], kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->assertSame(['2026-01-01'], array_column(app(Partnerauskunft::class)->verlauf(Merkmalsgruppe::Personenname, $partner), 'ab'));

        // Andere Anschrift davor: fragt nach, mit „behalten“ steht die alte davor
        $anschrift = (int) DB::scalar('select id from anschrift where partner_id = ?', [$partner]);
        $this->expectException(FolgezustaendeVorhanden::class);
        $verwaltung->fortschreiben(Merkmalsgruppe::Anschrift, $anschrift, '2026-01-01', ['strasse' => 'Nebenstraße'], kommentar: 'Rückwirkend nachgetragen (Test)');
    }

    #[Test]
    public function bankverbindung_rueckwirkend_vor_dem_beginn(): void
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Tom', 'nachname' => 'Kontofrueher']);
        $bank = app(Bankverbindungen::class);
        $id = $bank->anlegen($partner, '2026-06-01', 'Tom Kontofrueher', self::IBAN);

        $bank->aendern($id, '2026-02-01', [], kommentar: 'Rückwirkend nachgetragen (Test)');

        $this->assertSame(['2026-02-01'], array_column($bank->verlauf($id), 'ab'));
        $this->assertSame(self::IBAN, $bank->am($id, '2026-02-01')?->iban);
    }

    #[Test]
    public function beitragsvereinbarung_nach_vorverlegtem_eintritt(): void
    {
        [$v, $id] = $this->mitglied('2026-06-01');
        $art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Rückwirkend-Beitrag');
        $vereinbarungen = app(Beitragsvereinbarungen::class);
        $vereinbarung = $vereinbarungen->vereinbaren($id, $art, '2026-06-01', ['befreiungsgrund' => 'Ehrenmitglied (Test)']);

        // Vor dem Eintritt geht es nicht (I4) …
        $this->assertStringContainsString('läuft am 01.03.2026 nicht', $this->fehler(fn () => $vereinbarungen->aendern($vereinbarung, '2026-03-01', [])));

        // … nach dem Verlegen des Eintritts schon
        $v->eintrittVerlegen($id, '2026-03-01', 'laut Aufnahmeantrag');
        $vereinbarungen->aendern($vereinbarung, '2026-03-01', [], kommentar: 'Rückwirkend nachgetragen (Test)');

        $this->assertSame(['2026-03-01'], array_column($vereinbarungen->verlauf($vereinbarung), 'ab'));
    }

    // --- Hilfen ------------------------------------------------------------------------------

    private function parameterreihe(): Zeitreihe
    {
        Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Konsole);

        return new Zeitreihe('parameter_wert', ['schluessel' => 'anmeldung.abmeldung_nach_minuten']);
    }

    private function schreibe(Zeitreihe $reihe, string $ab, int $minuten, ?Folgezustaende $folge = null): void
    {
        $reihe->fortschreiben($ab, ['wert' => (string) $minuten, 'herkunft' => 'vom Verein festgelegt'], $folge);
    }

    /** @return list<string> */
    private function verlauf(Zeitreihe $reihe): array
    {
        return array_map(fn (\stdClass $z): string => "{$z->ab}–{$z->bis} = {$z->wert}", $reihe->verlauf());
    }

    /** @return array{0: Mitgliederverwaltung, 1: int, 2: int} Dienst, Mitgliedschaft, Partner */
    private function mitglied(string $ab, bool $nurBeantragt = false): array
    {
        $art = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Rückwirkend-Art', stimmberechtigt: true, beitragspflichtig: true);
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Eva', 'nachname' => 'Frueher']);
        $v = app(Mitgliederverwaltung::class);

        return [$v, $v->aufnehmen($partner, $ab, $art, $nurBeantragt), $partner];
    }

    private function fehler(callable $aufruf): string
    {
        try {
            $aufruf();
        } catch (MitgliedschaftNichtMoeglich|\DomainException $e) {
            return $e->getMessage();
        }
        $this->fail('Regel nicht gegriffen');
    }
}
