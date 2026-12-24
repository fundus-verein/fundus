<?php

declare(strict_types=1);

namespace Tests\Feature\Protokoll;

use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Models\Protokolleintrag;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use App\Protokoll\Protokollanzeige;
use App\Protokoll\Protokollsuche;
use App\Protokoll\Protokollzeile;
use App\Protokoll\Protokollzeilen;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Der Verlauf am Partner liest sich fachlich (8.12.2026): Eine Sperre ab einem
 * Tag heißt „SEPA-Mandat gesperrt ab …“, nicht „SEPA-Mandat angelegt“; Anker und erster Zustand sind eine Zeile;
 * statt Nummern stehen Mandatsreferenz und Kontoinhaber. Daten erfunden.
 */
final class ProtokollzeilenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $partner;

    private int $mandat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-04 09:00');
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $this->partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Rita', 'nachname' => 'Rückgabe'],
            anschrift: ['strasse' => 'Testweg 3', 'plz' => '68159', 'ort' => 'Mannheim']);
        $konto = app(Bankverbindungen::class)->anlegen($this->partner, '2020-01-01', 'Rita Rückgabe', 'DE89370400440532013000');
        $this->mandat = app(Mandate::class)->erteilen($this->partner, $konto, '2020-01-01', 'Beitrittserklärung (Test)');
    }

    /** @return list<Protokollzeile> */
    private function verlauf(): array
    {
        return (new Protokollzeilen($this->partner))->aus(app(Protokollsuche::class)->fuerPartner($this->partner)->get());
    }

    private function zeile(string $was): Protokollzeile
    {
        foreach ($this->verlauf() as $z) {
            if ($z->was === $was) {
                return $z;
            }
        }
        $this->fail("Keine Zeile „{$was}“, nur: ".implode(' | ', array_map(fn (Protokollzeile $z): string => $z->was, $this->verlauf())));
    }

    /** @return array<string, array{0: ?string, 1: ?string}> */
    private function felder(Protokollzeile $z): array
    {
        $felder = [];
        foreach ($z->felder as $f) {
            $felder[$f['name']] = [$f['alt'], $f['neu']];
        }

        return $felder;
    }

    #[Test]
    public function eine_sperre_ab_einem_tag_heisst_gesperrt_und_nicht_angelegt(): void
    {
        app(Mandate::class)->sperren($this->mandat, '2026-12-04', 'Rücklastschrift AC04: Konto erloschen');

        $z = $this->zeile('SEPA-Mandat gesperrt ab 04.12.2026');
        $this->assertSame('geaendert', $z->art);
        $this->assertSame(['aktiv', 'gesperrt'], $this->felder($z)['Status']);
        $this->assertSame([null, 'Rücklastschrift AC04: Konto erloschen'], $this->felder($z)['Grund']);
        $this->assertCount(2, $z->eintraege, 'alter Zustand endet und neuer beginnt: ein Schritt');
        $this->assertArrayNotHasKey('SEPA-Mandat', $this->felder($z), 'der eigene Anker steht im Titel');
        $this->assertArrayNotHasKey('Bankverbindung', $this->felder($z), 'unverändert, also nicht da');

        $angelegt = array_filter($this->verlauf(), fn (Protokollzeile $z): bool => str_starts_with($z->was, 'SEPA-Mandat angelegt'));
        $this->assertCount(1, $angelegt, 'nur die Erteilung heißt „angelegt“');
    }

    #[Test]
    public function anker_und_erster_zustand_sind_eine_zeile_mit_lesbaren_bezuegen(): void
    {
        $z = $this->zeile('SEPA-Mandat angelegt ab 01.01.2020');
        $felder = $this->felder($z);

        $referenz = (string) DB::table('sepa_mandat')->where('id', $this->mandat)->value('mandatsreferenz');
        $this->assertSame($referenz, $felder['Mandatsreferenz'][1]);
        $this->assertSame('Rita Rückgabe', $felder['Bankverbindung'][1], 'Kontoinhaber statt Nummer; IBAN nur mit Recht Bankdaten');
        $this->assertSame('aktiv', $felder['Status'][1]);
        $this->assertSame('Beitrag', $felder['Zweck'][1], 'Code übersetzt');
        $this->assertArrayNotHasKey('Partner', $felder, 'der Partner des Verlaufs selbst sagt nichts');
        $this->assertCount(2, $z->eintraege);

        $alles = (string) json_encode(array_map(fn (Protokollzeile $z): array => $z->felder, $this->verlauf()), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Sepa mandat', $alles);
        $this->assertStringNotContainsString('Iban suchwert', $alles);
        $this->assertStringNotContainsString('Berufung offen', $alles, 'Leer-Vorgaben („nein“) erscheinen beim Anlegen nicht');
    }

    #[Test]
    public function mit_dem_recht_bankdaten_steht_die_iban_gekuerzt_da(): void
    {
        $this->anmelden(Rolle::Kasse, Rolle::Mitgliederverwaltung);

        $felder = $this->felder($this->zeile('Bankverbindung angelegt ab 01.01.2020'));

        $this->assertSame('DE89 … 3000', $felder['IBAN'][1]);
        $this->assertStringNotContainsString('0532013000', (string) json_encode($this->verlauf()), 'nie die ganze IBAN');
    }

    #[Test]
    public function ohne_das_recht_bankdaten_keine_iban(): void
    {
        $felder = $this->felder($this->zeile('Bankverbindung angelegt ab 01.01.2020'));

        $this->assertSame('(nicht angezeigt)', $felder['IBAN'][1]);
    }

    #[Test]
    public function aenderung_am_selben_tag_ersetzt_und_heisst_geaendert_nicht_geloescht(): void
    {
        $anschrift = (int) DB::table('anschrift')->where('partner_id', $this->partner)->value('id');
        app(Partnerverwaltung::class)->fortschreiben(Merkmalsgruppe::Anschrift, $anschrift, '2026-12-04', ['plz' => '69117', 'ort' => 'Heidelberg']);
        app(Partnerverwaltung::class)->fortschreiben(Merkmalsgruppe::Anschrift, $anschrift, '2026-12-04', ['plz' => '69115', 'ort' => 'Heidelberg']);

        $zeilen = array_values(array_filter($this->verlauf(), fn (Protokollzeile $z): bool => $z->was === 'Anschrift geändert ab 04.12.2026'));
        $this->assertCount(2, $zeilen, implode(' | ', array_map(fn (Protokollzeile $z): string => $z->was.' '.json_encode($z->felder, JSON_UNESCAPED_UNICODE), $this->verlauf())));
        $this->assertSame(['69117', '69115'], $this->felder($zeilen[0])['PLZ'], 'neueste zuerst; der ersetzte Zustand ist das „vorher“');
        foreach ($this->verlauf() as $z) {
            $this->assertStringNotContainsString('gelöscht', $z->was);
        }
    }

    #[Test]
    public function ein_einzelner_eintrag_sagt_beendet_zum(): void
    {
        $anschrift = (int) DB::table('anschrift')->where('partner_id', $this->partner)->value('id');
        app(Partnerverwaltung::class)->fortschreiben(Merkmalsgruppe::Anschrift, $anschrift, '2026-12-04', ['plz' => '69117', 'ort' => 'Heidelberg']);

        $ende = Protokolleintrag::query()->where('tabelle', 'anschrift_zustand')->where('aktion', 'UPDATE')->orderByDesc('lfd_nr')->firstOrFail();
        $this->assertSame('Anschrift beendet zum 03.12.2026', Protokollanzeige::was($ende));
        $neu = Protokolleintrag::query()->where('tabelle', 'anschrift_zustand')->where('aktion', 'INSERT')->orderByDesc('lfd_nr')->firstOrFail();
        $this->assertSame('Anschrift eingetragen ab 04.12.2026', Protokollanzeige::was($neu), 'für sich gelesen ein neuer Zustand, kein neues Anlegen');
    }

    #[Test]
    public function der_vorgang_steht_dabei_und_der_normalfall_nicht_als_grund(): void
    {
        app(Mandate::class)->sperren($this->mandat, '2026-12-04', 'Rücklastschrift AC04: Konto erloschen');

        $z = $this->zeile('SEPA-Mandat gesperrt ab 04.12.2026');

        $this->assertNotNull($z->vorgang());
        $this->assertNull($z->grund(), 'Fortschreibung aus der Verwaltung ist der Normalfall');
    }
}
