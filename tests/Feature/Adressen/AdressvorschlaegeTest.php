<?php

declare(strict_types=1);

namespace Tests\Feature\Adressen;

use App\Adressen\Adressverzeichnis;
use App\Filament\Adresssuche;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerauskunft;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Vorschläge und Hinweis beim Eingeben einer Anschrift (Fachkonzept 18.7 Nr. 1), aus dem Adressverzeichnis (E-55) */
final class AdressvorschlaegeTest extends TestCase
{
    use DatabaseTransactions;
    use MitAdressverzeichnis;
    use MitRollen;

    private const FORMULAR = 'mountedActionSchema0';

    private int $partner;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Mitgliederverwaltung);
        $this->actingAs($user);
        $this->partner = app(Partnerverwaltung::class)->personAnlegen('2026-01-01', ['vorname' => 'Eva', 'nachname' => 'Lang']);
    }

    /** @return Testable<PartnerAnsicht> */
    private function dialog(): Testable
    {
        return Livewire::test(PartnerAnsicht::class, ['partner' => $this->partner])
            ->mountAction('anschriftHinzufuegen')
            ->fillForm(['art' => 'wohnanschrift', 'ab' => '2026-01-01', 'land' => 'DE'], self::FORMULAR);
    }

    /** @return array<string, mixed> die gespeicherte Anschrift */
    private function gespeichert(): array
    {
        $anker = app(Partnerauskunft::class)->anker(Merkmalsgruppe::Anschrift, $this->partner);
        $this->assertCount(1, $anker);
        $z = app(Partnerauskunft::class)->verlauf(Merkmalsgruppe::Anschrift, $anker[0]['id'])[0];

        return ['strasse' => $z->strasse, 'hausnummer' => $z->hausnummer, 'plz' => $z->plz, 'ort' => $z->ort];
    }

    #[Test]
    public function ohne_adresspruefung_kein_suchfeld_und_keine_pruefung(): void
    {
        $this->verzeichnis();

        $this->dialog()
            ->assertFormFieldHidden('adresssuche', self::FORMULAR)
            ->fillForm(['strasse' => 'Q7', 'hausnummer' => '24', 'plz' => '68159', 'ort' => 'Mannheim'], self::FORMULAR)
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame(['strasse' => 'Q7', 'hausnummer' => '24', 'plz' => '68159', 'ort' => 'Mannheim'], $this->gespeichert());
    }

    #[Test]
    public function gewaehlter_vorschlag_fuellt_die_felder_hausnummer_bleibt(): void
    {
        $this->adressverzeichnisEinschalten();
        $this->verzeichnis();

        $this->dialog()
            ->assertFormFieldVisible('adresssuche', self::FORMULAR)
            ->fillForm(['hausnummer' => '24'], self::FORMULAR)
            ->fillForm(['adresswahl' => json_encode([
                'felder' => ['strasse' => 'Q 7', 'plz' => '68161', 'ort' => 'Mannheim', 'land' => 'DE'],
                'text' => 'Q 7, 68161 Mannheim',
            ])], self::FORMULAR)
            // Der gewählte Text bleibt im Suchfeld stehen; die übernommenen Felder sind markiert.
            ->assertSchemaStateSet([
                'strasse' => 'Q 7', 'hausnummer' => '24', 'plz' => '68161', 'ort' => 'Mannheim',
                'adresssuche' => 'Q 7, 68161 Mannheim', 'adresse_uebernommen' => ['strasse', 'plz', 'ort', 'land'],
            ], self::FORMULAR)
            ->assertFormFieldHidden('adresspruefung', self::FORMULAR)
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame(['strasse' => 'Q 7', 'hausnummer' => '24', 'plz' => '68161', 'ort' => 'Mannheim'], $this->gespeichert());
    }

    #[Test]
    public function eigene_aenderung_nimmt_die_markierung_weg(): void
    {
        $this->adressverzeichnisEinschalten();
        $this->verzeichnis();

        $this->dialog()
            ->fillForm(['adresswahl' => json_encode([
                'felder' => ['strasse' => 'Q 7', 'plz' => '68161', 'ort' => 'Mannheim'],
                'text' => 'Q 7, 68161 Mannheim',
            ])], self::FORMULAR)
            ->fillForm(['strasse' => 'Q 6'], self::FORMULAR)
            ->assertSchemaStateSet(['adresse_uebernommen' => ['plz', 'ort']], self::FORMULAR);
    }

    #[Test]
    public function suche_findet_strasse_mit_hausnummer_im_verzeichnis(): void
    {
        $this->adressverzeichnisEinschalten();
        $this->verzeichnis();

        $seite = $this->dialog()->instance();
        $this->assertInstanceOf(PartnerAnsicht::class, $seite);
        $feld = $seite->getSchema(self::FORMULAR)?->getFlatFields(withHidden: true)['adresssuche'] ?? null;
        $this->assertInstanceOf(Adresssuche::class, $feld);

        $this->assertSame([[
            'text' => 'Q 1 2, 68159 Mannheim (Innenstadt)',
            'felder' => ['strasse' => 'Q 1', 'hausnummer' => '2', 'plz' => '68159', 'ort' => 'Mannheim', 'land' => 'DE'],
        ]], $feld->vorschlaegeFuerJs('Q1 2 Mannheim'));

        // Ohne geladenes Verzeichnis: keine Treffer statt Fehler
        $this->adressverzeichnisEinschalten();
        $this->assertSame([], $feld->vorschlaegeFuerJs('Q1 2 Mannheim'));
    }

    #[Test]
    public function getrennt_geschriebene_strasse_und_tippfehler_finden_die_richtige(): void
    {
        // 30.11.2026: „Trützschler Straße“ ergab bei Photon nichts
        $this->adressverzeichnisEinschalten();
        $this->verzeichnis();
        $verzeichnis = app(Adressverzeichnis::class);

        $this->assertSame('Trützschlerstraße 23, 68199 Mannheim (Neckarau)', $verzeichnis->vorschlaege('Trützschler Straße 23 Mannh', '2026-01-01')[0]->text());
        $this->assertSame('Trützschlerstraße, 68199 Mannheim (Neckarau)', $verzeichnis->vorschlaege('68199 Trützschler-Str', '2026-01-01')[0]->text());
        // Tippfehler über Trigramme: ohne Umlaut, ohne Ort beide Trützschlerstraßen
        $this->assertCount(2, $verzeichnis->vorschlaege('Trutzschlerstr', '2026-01-01'));
        // Nahe am Sitz des Vereins zuerst
        app(Vereinsparameter::class)->festlegen('verein.anschrift', '2020-01-01', 'Schulstraße 1 · 09111 Chemnitz', kommentar: 'Test', heute: '2020-01-01');
        $this->assertSame('Chemnitz', app(Adressverzeichnis::class)->vorschlaege('Trützschlerstraße', '2026-01-01')[0]->ort);
    }

    #[Test]
    public function eingabe_wird_in_ihre_teile_zerlegt(): void
    {
        $this->assertSame(['strasse' => 'Trützschler Straße', 'hausnummer' => '23', 'plz' => '68199', 'ort' => 'Mannheim'],
            Adressverzeichnis::eingabeZerlegen('Trützschler Straße 23, 68199 Mannheim'));
        $this->assertSame(['strasse' => 'Q 7', 'hausnummer' => '5', 'plz' => null, 'ort' => 'Mannheim'], Adressverzeichnis::eingabeZerlegen('Q 7, 5 Mannheim'));
        $this->assertSame(['strasse' => 'Trütz', 'hausnummer' => null, 'plz' => '681', 'ort' => null], Adressverzeichnis::eingabeZerlegen('681 Trütz'));
        $this->assertSame(['strasse' => 'Carl-Goerdeler-Str.', 'hausnummer' => '38/1', 'plz' => null, 'ort' => null], Adressverzeichnis::eingabeZerlegen('Carl-Goerdeler-Str. 38/1'));
        $this->assertSame(['strasse' => 'Mannheimer Straße', 'hausnummer' => null, 'plz' => null, 'ort' => 'Heidelberg'], Adressverzeichnis::eingabeZerlegen('Mannheimer Straße, Heidelberg'));
    }

    #[Test]
    public function browser_erreicht_die_suche_ueber_die_freigegebene_methode(): void
    {
        $this->adressverzeichnisEinschalten();
        $this->verzeichnis();

        $dialog = $this->dialog();
        $seite = $dialog->instance();
        $this->assertInstanceOf(PartnerAnsicht::class, $seite);
        $feld = $seite->getSchema(self::FORMULAR)?->getFlatFields(withHidden: true)['adresssuche'] ?? null;
        $this->assertInstanceOf(Adresssuche::class, $feld);

        $dialog->call('callSchemaComponentMethod', $feld->getKey(), 'vorschlaegeFuerJs', ['suche' => 'Q1 2 Mannheim'])
            ->assertReturned(fn (mixed $treffer): bool => is_array($treffer) && ($treffer[0]['text'] ?? null) === 'Q 1 2, 68159 Mannheim (Innenstadt)');
    }

    #[Test]
    public function abweichende_anschrift_braucht_eine_entscheidung(): void
    {
        $this->adressverzeichnisEinschalten();
        $this->verzeichnis();

        $dialog = $this->dialog()
            ->fillForm(['strasse' => 'Q7', 'hausnummer' => '24', 'plz' => '68159', 'ort' => 'Mannheim'], self::FORMULAR)
            ->assertFormFieldVisible('adresspruefung', self::FORMULAR)
            ->callMountedAction()
            ->assertHasFormErrors(['adresspruefung' => 'required'], self::FORMULAR);
        $this->assertSame([], app(Partnerauskunft::class)->anker(Merkmalsgruppe::Anschrift, $this->partner), 'nichts gespeichert');

        // Vorschlag übernehmen: Straße und PLZ in amtlicher Schreibweise, danach passt alles
        $dialog->fillForm(['adresspruefung' => 'vorschlag:0'], self::FORMULAR)
            ->assertSchemaStateSet(['strasse' => 'Q 7', 'plz' => '68161', 'hausnummer' => '24'], self::FORMULAR)
            ->assertFormFieldHidden('adresspruefung', self::FORMULAR)
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame(['strasse' => 'Q 7', 'hausnummer' => '24', 'plz' => '68161', 'ort' => 'Mannheim'], $this->gespeichert());
    }

    #[Test]
    public function so_lassen_speichert_wie_eingegeben(): void
    {
        $this->adressverzeichnisEinschalten();
        $this->verzeichnis();

        $this->dialog()
            ->fillForm(['strasse' => 'Am Neubaugebiet', 'hausnummer' => '1', 'plz' => '68199', 'ort' => 'Mannheim'], self::FORMULAR)
            ->assertFormFieldVisible('adresspruefung', self::FORMULAR)
            ->fillForm(['adresspruefung' => 'so_lassen'], self::FORMULAR)
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame(['strasse' => 'Am Neubaugebiet', 'hausnummer' => '1', 'plz' => '68199', 'ort' => 'Mannheim'], $this->gespeichert());
    }

    #[Test]
    public function ohne_geladenes_verzeichnis_wird_nicht_geprueft(): void
    {
        $this->adressverzeichnisEinschalten();

        $this->dialog()
            ->assertFormFieldHidden('adresssuche', self::FORMULAR)
            ->fillForm(['strasse' => 'Q7', 'hausnummer' => '24', 'plz' => '68159', 'ort' => 'Mannheim'], self::FORMULAR)
            ->assertFormFieldHidden('adresspruefung', self::FORMULAR)
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame('Q7', $this->gespeichert()['strasse']);
    }
}
