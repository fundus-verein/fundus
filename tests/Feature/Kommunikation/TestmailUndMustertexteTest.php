<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Filament\Seiten\PostUndDokumente\Aussendungsliste;
use App\Filament\Seiten\PostUndDokumente\Vorlagenliste;
use App\Gruppen\Gruppen;
use App\Kommunikation\Aussendungen;
use App\Kommunikation\Mustertexte;
use App\Kommunikation\Platzhalter;
use App\Kommunikation\Testmail;
use App\Kommunikation\Vorlagen;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mime\Email;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Testmail an mich vor dem Versand und mitgelieferte Mustertexte (19.11.2026). Daten erfunden. */
final class TestmailUndMustertexteTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $schrift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        $this->schrift = $this->mitZweitemFaktor(User::factory()->create(['name' => 'Schrift', 'email' => 'schrift@example.org']));
        $this->aktiveRolle($this->schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->schrift);
        Filament::setCurrentPanel('verwaltung');
    }

    /** @return list<Email> */
    private function postausgang(): array
    {
        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        return array_values(array_map(fn ($m): Email => $m->getOriginalMessage(), iterator_to_array($transport->messages())));
    }

    /** @return list<string> */
    private static function empfaenger(Email $mail): array
    {
        return array_values(array_map(fn ($a): string => $a->getAddress(), [...$mail->getTo(), ...$mail->getCc(), ...$mail->getBcc()]));
    }

    #[Test]
    public function jedes_muster_nutzt_nur_platzhalter_seines_zwecks(): void
    {
        $muster = app(Mustertexte::class)->alle();

        $this->assertArrayHasKey('vorabankuendigung', $muster);
        $this->assertArrayHasKey('mahnung', $muster);
        $this->assertArrayHasKey('einladung_mv', $muster);
        foreach ($muster as $schluessel => $m) {
            $this->assertSame([], Platzhalter::unbekannt($m['betreff']."\n".$m['text'], $m['zweck']), $schluessel);
            $this->assertNull(Platzhalter::bedingungsfehler($m['text']), $schluessel);
        }
    }

    #[Test]
    public function uebernehmen_legt_vorlagen_an_und_bietet_vorhandene_nicht_mehr_an(): void
    {
        $mustertexte = app(Mustertexte::class);
        $vorher = count($mustertexte->fehlende());

        $this->assertSame(2, $mustertexte->uebernehmen(['mahnung', 'vorabankuendigung'], '2026-05-04'));

        $this->assertSame($vorher - 2, count($mustertexte->fehlende()));
        $this->assertArrayNotHasKey('mahnung', $mustertexte->fehlende());
        $this->assertSame(1, DB::table('vorlage')->where(['zweck' => 'mahnung', 'kanal' => 'beide'])->count());
        $this->expectException(\DomainException::class);
        $mustertexte->uebernehmen(['mahnung'], '2026-05-04');
    }

    #[Test]
    public function oberflaeche_uebernimmt_alle_mustertexte(): void
    {
        $anzahl = count(app(Mustertexte::class)->fehlende());

        Livewire::withQueryParams(['thema' => Vorlagenliste::ALLE])->test(Vorlagenliste::class)
            ->callAction(TestAction::make('mustertexte')->table(), data: ['muster' => array_keys(app(Mustertexte::class)->fehlende()), 'gilt_ab' => '2026-05-04'])
            ->assertHasNoActionErrors()
            ->assertNotified("{$anzahl} Vorlagen aus Mustertexten angelegt");

        $this->assertSame([], app(Mustertexte::class)->fehlende());
        $this->assertSame($anzahl, DB::table('vorlage')->count());
    }

    #[Test]
    public function testmail_einer_vorlage_geht_nur_an_mich(): void
    {
        $id = app(Mustertexte::class)->uebernehmen(['rundbrief'], '2026-01-01');
        $vorlage = (int) DB::table('vorlage')->value('id');

        Livewire::withQueryParams(['thema' => Vorlagenliste::ALLE])->test(Vorlagenliste::class)
            ->callAction(TestAction::make('testmail')->table((string) $vorlage))
            ->assertNotified('Testmail');

        $mails = $this->postausgang();
        $this->assertSame(1, $id);
        $this->assertCount(1, $mails);
        $this->assertSame(['schrift@example.org'], self::empfaenger($mails[0]));
        $this->assertStringStartsWith('[Test] ', (string) $mails[0]->getSubject());
        // Keine Nachricht, keine Zustellung: Die Testmail ist keine Kommunikation mit einem Partner
        $this->assertSame(0, DB::table('nachricht')->count());
    }

    #[Test]
    public function testmail_vor_der_freigabe_einer_aussendung_zeigt_den_text_des_empfaengers(): void
    {
        $vorlage = app(Vorlagen::class)->anlegen('einladung_mv', 'email', '2026-01-01', 'Einladung', 'Einladung {{verein}}', "{{briefanrede}},\n\nwir laden ein.");
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Eva', 'nachname' => 'Muster'], email: 'eva@example.org');
        app(Mitgliederverwaltung::class)->aufnehmen($partner, '2020-01-01', app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Art Test', true, true));
        $gruppe = app(Gruppen::class)->anlegen('Testkreis', '2020-01-01');
        app(Gruppen::class)->aufnehmen($gruppe, [$partner], '2020-01-01');
        $id = app(Aussendungen::class)->vorbereiten('einladung_mv', 'MV', ['gruppe' => $gruppe], ['email' => $vorlage], '2026-05-04', '2026-05-04');

        Livewire::test(Aussendungsliste::class)
            ->mountAction(TestAction::make('vorschau')->table((string) $id))
            ->callMountedAction()
            ->assertNotified('Testmail');

        $mails = $this->postausgang();
        $this->assertCount(1, $mails);
        $this->assertSame(['schrift@example.org'], self::empfaenger($mails[0]));
        $this->assertStringContainsString('Sehr geehrte Frau Muster', (string) $mails[0]->getTextBody());
        $this->assertSame(0, DB::table('nachricht')->count(), 'Die Testmail gibt nichts frei.');
    }

    #[Test]
    public function testmail_dienst_hat_keinen_anderen_empfaenger(): void
    {
        $parameter = (new \ReflectionMethod(Testmail::class, 'senden'))->getParameters();

        $this->assertSame(User::class, (string) $parameter[0]->getType());
        $this->assertCount(5, $parameter, 'Nur Konto, Betreff, HTML, Text und Anhänge: kein Feld für eine fremde Adresse.');
        $this->assertSame('anlagen', $parameter[4]->getName());
    }

    #[Test]
    public function jeder_heutige_mustertext_steht_in_der_liste_der_bekannten(): void
    {
        foreach (app(Mustertexte::class)->alle() as $s => $m) {
            $this->assertContains(Mustertexte::pruefsumme($m['betreff'], $m['text']), Mustertexte::bekannte()[$m['zweck']] ?? [],
                "{$s}: Prüfsumme ".Mustertexte::pruefsumme($m['betreff'], $m['text']).' in resources/katalog/mustertexte-fassungen.json ergänzen (die alten bleiben).');
        }
    }

    #[Test]
    public function nie_geaenderte_vorlagen_werden_auf_den_mustertext_gehoben(): void
    {
        $dienst = app(Mustertexte::class);
        // Ein früherer Wortlaut aus der Liste der bekannten: das Dank-Muster mit der alten Grußformel
        $alt = str_replace("Ihr Vorstand\n{{verein}}", "Ihr Vorstand\n\n{{verein}}", $dienst->alle()['spendendank']['text']);
        $betreff = $dienst->alle()['spendendank']['betreff'];
        $this->assertContains(Mustertexte::pruefsumme($betreff, $alt), Mustertexte::bekannte()['spendendank']);
        $vorlagen = app(Vorlagen::class);
        $unveraendert = $vorlagen->anlegen('spendendank', 'email', '2026-01-01', 'Eigener Name', $betreff, $alt);
        $angepasst = $vorlagen->anlegen('spendendank', 'brief', '2026-01-01', 'Dank', $betreff, $alt."\n\nPS: Danke!");
        $aktuell = $dienst->uebernehmen(['rundbrief'], '2026-01-01');
        $this->assertSame(1, $aktuell);

        $vergleich = $dienst->vergleich();
        $this->assertSame([$unveraendert], array_keys($vergleich['veraltet']));
        $this->assertSame(1, $vergleich['angepasst']);

        // Nicht rückwärts vor die letzte Fassung, und nur nie geänderte
        foreach ([[[$unveraendert], '2025-12-31'], [[$unveraendert, $angepasst], '2026-05-04']] as [$ids, $ab]) {
            try {
                $dienst->aktualisieren($ids, $ab);
                $this->fail('hätte scheitern müssen');
            } catch (\DomainException) {
                $this->assertSame(1, DB::table('vorlage_fassung')->where('vorlage_id', $unveraendert)->count());
            }
        }

        Livewire::withQueryParams(['thema' => Vorlagenliste::ALLE])->test(Vorlagenliste::class)
            ->callAction(TestAction::make('aktualisieren')->table(), data: ['gilt_ab' => '2026-05-04', 'vorlagen' => [$unveraendert]])
            ->assertHasNoActionErrors()
            ->assertNotified('1 Vorlage aktualisiert')
            ->assertActionHidden(TestAction::make('aktualisieren')->table());
        $neu = $vorlagen->fassung($unveraendert, '2026-05-04');
        $this->assertSame([2, 'Eigener Name', $dienst->alle()['spendendank']['text']], [$neu?->version, $neu?->bezeichnung, $neu?->text]);
        $this->assertSame($alt, $vorlagen->fassung($unveraendert, '2026-05-03')?->text);
    }
}
