<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragsinformationen;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\PostUndDokumente\Aussendungsliste;
use App\Gruppen\Gruppen;
use App\Kommunikation\Aussendungen;
use App\Kommunikation\Vorlagen;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Beitragsinformation an Selbstzahler nach dem Beitragslauf (Fachkonzept 7.4 Schritt 5, 11.3). Alle Daten sind erfunden. */
final class BeitragsinformationTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $schrift;

    private int $art;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-27 10:00');
        $this->schrift = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($this->schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->schrift);
        $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Testbeitrag');
    }

    private function person(string $nachname, ?string $email): int
    {
        return app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Ida', 'nachname' => $nachname],
            anschrift: ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim'], email: $email);
    }

    private function forderung(int $schuldner, string $zahlweise, string $grund = 'korrektur', string $jahr = '2027', bool $spaeter = false): void
    {
        // angelegt_am von Hand: In der Testtransaktion liefert now() in der Datenbank immer dieselbe Zeit, auch für die Nachricht
        Kontextpflicht::testaufbau(fn () => DB::table('forderung')->insert(['angelegt_am' => DB::raw($spaeter ? "now() + interval '1 minute'" : "now() - interval '1 minute'"), 'schuldner_partner_id' => $schuldner, 'beitragsart_id' => $this->art, 'leistungszeitraum' => "[{$jahr}-01-01,".((int) $jahr + 1).'-01-01)',
            'betrag' => '24.00', 'faellig_am' => "{$jahr}-01-01", 'entstehungsgrund' => $grund, 'zahlweise' => $zahlweise, 'bezug' => 'Test']));
    }

    /** @return array{email: int, brief: int} */
    private function vorlagen(): array
    {
        $text = "{{briefanrede}},\n\nIhr Beitrag {{beitrag_zeitraum}}: {{beitrag_offen}}.";

        return [
            'email' => app(Vorlagen::class)->anlegen('beitragsinformation', 'email', '2026-01-01', 'Beitrag Mail', 'Ihr Beitrag', $text),
            'brief' => app(Vorlagen::class)->anlegen('beitragsinformation', 'brief', '2026-01-01', 'Beitrag Brief', 'Ihr Beitrag', $text),
        ];
    }

    #[Test]
    public function offen_sind_selbstzahler_mit_offenem_beitrag_bis_sie_ein_schreiben_haben(): void
    {
        $info = app(Beitragsinformationen::class);
        $ueberweiser = $this->person('Ueberweiser', 'ida@example.org');
        $lastschrift = $this->person('Lastschrift', 'eva@example.org');
        $gebuehr = $this->person('Gebuehr', null);
        $this->forderung($ueberweiser, 'ueberweisung');
        $this->forderung($lastschrift, 'lastschrift');
        $this->forderung($gebuehr, 'ueberweisung', 'ruecklastschriftgebuehr');
        // Der Schuldner zählt, auch ohne eigene Mitgliedschaft (abweichender Zahler)
        $this->assertSame([$ueberweiser], $info->offen());
        $this->assertSame(1, $info->anzahl());

        $id = app(Aussendungen::class)->vorbereiten('beitragsinformation', 'Beitrag 2027', ['beitrag_offen' => true], $this->vorlagen(), '2026-11-27', '2026-11-27');
        $this->assertSame('beitrag_offen', DB::table('aussendung')->where('id', $id)->value('auswahl_art'));
        $this->assertStringContainsString('noch ohne Beitragsinformation', (string) DB::table('aussendung')->where('id', $id)->value('auswahl_klartext'));
        $this->assertSame([$ueberweiser], array_map(fn (\stdClass $e): int => (int) $e->partner_id, DB::table('aussendung_empfaenger')->where('aussendung_id', $id)->get()->all()));
        $this->assertSame(1, $info->anzahl(), 'Vorbereitet ist noch nicht verschickt');

        app(Aussendungen::class)->freigeben($id);
        $this->assertSame([], $info->offen());
        $this->assertStringContainsString('24,00 €', (string) DB::table('nachricht')->where('aussendung_id', $id)->value('inhalt_text'));

        // Eine neue Forderung nach dem Schreiben braucht wieder eines
        $this->travelTo('2026-12-01 10:00');
        $this->forderung($ueberweiser, 'ueberweisung', 'korrektur', '2026', spaeter: true);
        $this->assertTrue($info->brauchtNoch($ueberweiser));
    }

    #[Test]
    public function offener_beitrag_nur_bei_der_beitragsinformation(): void
    {
        $this->forderung($this->person('Ueberweiser', 'ida@example.org'), 'ueberweisung');
        $vorlage = app(Vorlagen::class)->anlegen('rundbrief', 'email', '2026-01-01', 'Rundbrief', 'Neues', "{{briefanrede}},\n\nNeues.");
        try {
            app(Aussendungen::class)->vorbereiten('rundbrief', 'Neues', ['beitrag_offen' => true], ['email' => $vorlage], '2026-11-27', '2026-11-27');
            $this->fail('Rundbrief an offene Beiträge');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('nur für die Beitragsinformation', $e->getMessage());
        }

        // Auch die Datenbank lässt es nicht zu
        $this->expectException(QueryException::class);
        DB::table('aussendung')->insert(['zweck' => 'rundbrief', 'titel' => 'X', 'fassung_email_id' => DB::table('vorlage_fassung')->where('vorlage_id', $vorlage)->value('id'),
            'auswahl_art' => 'beitrag_offen', 'auswahl_klartext' => 'X', 'stichtag' => '2026-11-27', 'versandtag' => '2026-11-27', 'vorbereitet_von' => $this->schrift->id]);
    }

    #[Test]
    public function die_kasse_darf_die_beitragsinformation_aber_keinen_rundbrief(): void
    {
        $ueberweiser = $this->person('Ueberweiser', 'ida@example.org');
        $this->forderung($ueberweiser, 'ueberweisung');
        $vorlagen = $this->vorlagen();
        $rundbrief = app(Vorlagen::class)->anlegen('rundbrief', 'email', '2026-01-01', 'Rundbrief', 'Neues', "{{briefanrede}},\n\nNeues.");
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse, '2020-01-01');
        $this->actingAs($kasse);

        $aussendungen = app(Aussendungen::class);
        $id = $aussendungen->vorbereiten('beitragsinformation', 'Beitrag 2027', ['beitrag_offen' => true], $vorlagen, '2026-11-27', '2026-11-27');
        $aussendungen->freigeben($id);
        $this->assertSame([], app(Beitragsinformationen::class)->offen());
        $this->assertNotNull(collect(Arbeitslisten::fuer($kasse->id))->firstWhere('titel', 'Beitragsinformation offen'));

        $gruppe = app(Gruppen::class)->anlegen('Kassenkreis', '2020-01-01');
        $this->expectExceptionMessage('Rundmail an alle');
        $aussendungen->vorbereiten('rundbrief', 'Neues', ['gruppe' => $gruppe], ['email' => $rundbrief], '2026-11-27', '2026-11-27');
    }

    #[Test]
    public function arbeitsliste_und_dialog_kommen_vorausgefuellt(): void
    {
        $this->forderung($this->person('Ueberweiser', 'ida@example.org'), 'ueberweisung');
        $vorlagen = $this->vorlagen();
        $liste = collect(Arbeitslisten::fuer($this->schrift->id))->firstWhere('titel', 'Beitragsinformation offen');
        $this->assertNotNull($liste);
        $this->assertSame(1, $liste['anzahl']);
        $this->assertStringContainsString('action=vorbereiten', urldecode($liste['url']));

        Filament::setCurrentPanel('verwaltung');
        Livewire::test(Aussendungsliste::class)
            ->mountAction(TestAction::make('vorbereiten')->table()->arguments(['zweck' => 'beitragsinformation']))
            ->assertSchemaStateSet(['zweck' => 'beitragsinformation', 'titel' => 'Beitragsinformation 2026', 'auswahl_art' => 'beitrag_offen',
                'vorlage_email' => $vorlagen['email'], 'vorlage_brief' => $vorlagen['brief']], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame('beitrag_offen', DB::table('aussendung')->value('auswahl_art'));
    }

    #[Test]
    public function herausgenommene_bleiben_offen_und_der_dialog_sagt_es_deutlich(): void
    {
        $info = app(Beitragsinformationen::class);
        $ida = $this->person('Ueberweiser', 'ida@example.org');
        $eva = $this->person('Zurueckgestellt', 'eva@example.org');
        $this->forderung($ida, 'ueberweisung');
        $this->forderung($eva, 'ueberweisung');
        $id = app(Aussendungen::class)->vorbereiten('beitragsinformation', 'Beitrag 2027', ['beitrag_offen' => true], $this->vorlagen(), '2026-11-27', '2026-11-27');

        // Vor dem Herausnehmen steht der Hinweis im Dialog …
        Filament::setCurrentPanel('verwaltung');
        Livewire::test(Aussendungsliste::class)
            ->mountAction(TestAction::make('empfaenger')->table((string) $id))
            ->assertMountedActionModalSee('Sie bleiben auf der Startseite unter „Beitragsinformation offen“')
            // … und danach als Warnung, die stehen bleibt
            ->fillForm(['partner' => [$eva], 'grund' => 'zahlt bar beim Sommerfest'])
            ->callMountedAction()
            ->assertNotified('1 Empfänger herausgenommen');
        $this->assertSame('2 Empfänger: 1 E-Mail, 1 herausgenommen', app(Aussendungen::class)->aufteilungKlartext($id));

        // Gewollt: Wer bewusst herausgenommen wurde, bleibt offen, bis er bezahlt oder ein Schreiben bekommt (1.12.2026)
        app(Aussendungen::class)->freigeben($id);
        $this->assertSame([$eva], $info->offen());
    }
}
