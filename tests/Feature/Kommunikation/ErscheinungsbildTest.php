<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Kommunikation\Briefsatz;
use App\Kommunikation\Erscheinungsbild;
use App\Vereinsparameter\ParameterUngueltig;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Briefkopf und Fußzeile aus Vereinsparametern mit „gilt ab“, Logo als Dokument (Fachkonzept 5.4.0, 11.3). Daten erfunden. */
final class ErscheinungsbildTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Vereinsparameter $p;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        Storage::fake('local');
        $this->travelTo('2026-05-04 10:00');
        $konto = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($konto, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($konto);
        $this->p = app(Vereinsparameter::class);
    }

    private function setze(string $schluessel, mixed $wert, string $ab = '2026-01-01'): void
    {
        $this->p->festlegen($schluessel, $ab, $wert, grundlage: $schluessel === 'verein.name' ? 'Satzung § 1' : null, kommentar: 'Test', heute: '2026-05-04');
    }

    /** Kleines gültiges PNG (4 × 4 Pixel, blau), in eine Datei geschrieben; liefert den Pfad. */
    private function pngDatei(): string
    {
        $chunk = static fn (string $typ, string $daten): string => pack('N', strlen($daten)).$typ.$daten.pack('N', crc32($typ.$daten));
        $zeilen = str_repeat("\x00".str_repeat("\x1f\x5f\x8b", 4), 4);
        $pfad = (string) tempnam(sys_get_temp_dir(), 'logo');
        file_put_contents($pfad, "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 4, 4, 8, 2, 0, 0, 0)).$chunk('IDAT', (string) gzcompress($zeilen)).$chunk('IEND', ''));

        return $pfad;
    }

    private function logoAblegen(string $pfad, string $name = 'logo.png'): int
    {
        return app(Dokumente::class)->ablegen($pfad, $name, 'Logo', Eingangsweg::Upload, '2026-05-04', 'erscheinungsbild');
    }

    #[Test]
    public function ohne_angaben_gibt_es_einen_schlichten_briefkopf(): void
    {
        $d = Erscheinungsbild::daten('2026-05-04');

        $this->assertNull($d['logo']);
        $this->assertNull($d['akzent']);
        $this->assertSame([], $d['spalten']);
        $this->assertSame([], $d['kontakt']);
        $this->assertSame([], Erscheinungsbild::dateien('2026-05-04'));
    }

    #[Test]
    public function schriftgroesse_der_briefe_ist_11_pt_und_gilt_ab_ihrem_datum(): void
    {
        // 13.12.2026: Hausschrift Inter, 11 pt wirkt wie die frühere Libertinus in 12 pt (10.12.2026);
        // der Verein kann 10 bis 14 pt wählen
        $this->assertSame(11, Erscheinungsbild::daten('2026-05-04')['schrift']);

        $this->setze('verein.schriftgroesse', 13, '2026-06-01');

        $this->assertSame(11, Erscheinungsbild::daten('2026-05-04')['schrift']);
        $this->assertSame(13, Erscheinungsbild::daten('2026-06-01')['schrift']);

        $this->expectException(ParameterUngueltig::class);
        $this->setze('verein.schriftgroesse', 16, '2026-07-01');
    }

    #[Test]
    public function angaben_werden_zu_kopf_und_fusszeile_und_gelten_ab_ihrem_datum(): void
    {
        $this->setze('verein.name', 'Förderverein der Musterschule e. V.');
        $this->setze('verein.anschrift', 'Schulstraße 1 · 68159 Mannheim');
        $this->setze('verein.sitz', 'Mannheim');
        $this->setze('verein.telefon', '0621 555000');
        $this->setze('verein.email', 'vorstand@foerderverein-muster.example');
        $this->setze('verein.registergericht', 'Amtsgericht Mannheim');
        $this->setze('verein.registernummer', 'VR 12345');
        $this->setze('verein.steuernummer', '37/123/45678');
        $this->setze('verein.bankverbindung', 'Sparkasse Musterstadt · IBAN DE00 0000 0000 0000 0000 00');
        $this->setze('lastschrift.glaeubiger_id', 'DE98ZZZ09999999999', '2026-01-01');
        $this->setze('verein.vertretung', 'Vorstand: Anna Muster (Vorsitz)');
        $this->setze('verein.akzentfarbe', '#1f5f8b');
        // Ein späterer Umzug gilt erst ab seinem Datum
        $this->setze('verein.anschrift', 'Neue Straße 2 · 68161 Mannheim', '2026-09-01');

        $d = Erscheinungsbild::daten('2026-05-04');

        $this->assertSame(['Telefon 0621 555000', 'vorstand@foerderverein-muster.example'], $d['kontakt']);
        $this->assertSame('#1f5f8b', $d['akzent']);
        // Der Sitz steht schon in der Anschrift („Mannheim“) und kommt nicht doppelt
        $this->assertSame(['Förderverein der Musterschule e. V.', 'Schulstraße 1', '68159 Mannheim'], $d['spalten'][0]);
        $this->assertSame(['Sparkasse Musterstadt', 'IBAN DE00 0000 0000 0000 0000 00', 'Gläubiger-ID DE98ZZZ09999999999'], $d['spalten'][1]);
        $this->assertSame(['Amtsgericht Mannheim, VR 12345', 'Steuernummer 37/123/45678'], $d['spalten'][2]);
        $this->assertSame('Vorstand: Anna Muster (Vorsitz)', $d['vertretung']);
        $this->assertSame('Förderverein der Musterschule e. V. · Schulstraße 1 · 68159 Mannheim', Erscheinungsbild::absender('2026-05-04'));
        $this->assertSame('Förderverein der Musterschule e. V. · Neue Straße 2 · 68161 Mannheim', Erscheinungsbild::absender('2026-09-01'));
    }

    #[Test]
    public function absenderzeile_ist_einzeilig_und_laesst_sich_kuerzen(): void
    {
        $this->setze('verein.name', 'Förderverein der Musterschule e. V.');
        // Zeilenumbrüche der Anschrift werden zu „·“, die Zeile bleibt einzeilig (DIN 5008)
        $this->setze('verein.anschrift', "c/o Erika Beispiel\nSchulstraße 1, 68159 Mannheim");
        $this->assertSame('Förderverein der Musterschule e. V. · c/o Erika Beispiel · Schulstraße 1, 68159 Mannheim', Erscheinungsbild::absender('2026-05-04'));

        // Eine eigene, kürzere Absenderzeile ersetzt Name und Anschrift ab ihrem Datum
        $this->setze('verein.absenderzeile', 'FV Musterschule · Schulstr. 1 · 68159 Mannheim', '2026-06-01');
        $this->assertSame('Förderverein der Musterschule e. V. · c/o Erika Beispiel · Schulstraße 1, 68159 Mannheim', Erscheinungsbild::absender('2026-05-04'));
        $this->assertSame('FV Musterschule · Schulstr. 1 · 68159 Mannheim', Erscheinungsbild::absender('2026-06-01'));
    }

    #[Test]
    public function ungueltige_akzentfarbe_wird_abgelehnt(): void
    {
        $this->expectException(ParameterUngueltig::class);
        $this->setze('verein.akzentfarbe', 'blau');
    }

    #[Test]
    public function das_logo_kommt_aus_dem_verknuepften_dokument_und_gilt_ab_seinem_datum(): void
    {
        $pfad = $this->pngDatei();
        $alt = $this->logoAblegen($pfad);
        $this->setze('verein.logo', $alt, '2026-01-01');

        $d = Erscheinungsbild::daten('2026-05-04');
        $this->assertSame('logo.png', $d['logo']);
        $this->assertSame(['logo.png' => file_get_contents($pfad)], Erscheinungsbild::dateien('2026-05-04'));

        // Vor dem ersten Eintrag gab es noch kein Logo
        $this->assertNull(Erscheinungsbild::daten('2025-12-31')['logo']);
    }

    #[Test]
    public function eine_datei_die_kein_bild_ist_wird_nicht_gesetzt(): void
    {
        $pdf = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
        $this->setze('verein.logo', $this->logoAblegen($pdf, 'logo.pdf'));

        $this->assertNull(Erscheinungsbild::daten('2026-05-04')['logo']);
        $this->assertSame([], Erscheinungsbild::dateien('2026-05-04'));
    }

    #[Test]
    public function ein_kaputtes_bild_wird_nicht_gesetzt_und_bringt_keinen_brief_zu_fall(): void
    {
        $kaputt = $this->pngDatei();
        file_put_contents($kaputt, substr((string) file_get_contents($kaputt), 0, 40));   // abgeschnitten
        $this->setze('verein.logo', $this->logoAblegen($kaputt));

        $this->assertNull(Erscheinungsbild::daten('2026-05-04')['logo']);
    }

    #[Test]
    public function das_logo_steht_als_dauerhaft_aufbewahrtes_dokument_in_der_ablage(): void
    {
        $id = $this->logoAblegen($this->pngDatei());

        $art = \DB::table('dokument')->where('id', $id)->value('dokumentklasse');
        $this->assertSame('erscheinungsbild', $art);
        $this->assertNull(\DB::selectOne('select dokument_loeschbar_ab(?) as ab', [$id])->ab);
    }

    #[Test]
    public function der_brief_wird_mit_logo_und_fusszeile_zu_einem_pdf(): void
    {
        $this->setze('verein.name', 'Förderverein der Musterschule e. V.');
        $this->setze('verein.logo', $this->logoAblegen($this->pngDatei()));
        $this->setze('verein.vertretung', 'Vorstand: Anna Muster (Vorsitz)');
        $satz = ['anschrift' => ['Familie Weber', 'Lindenweg 12', '68161 Mannheim'], 'plz' => '68161', 'datum' => 'Mannheim, 04.05.2026',
            'betreff' => 'Einladung', 'bloecke' => Briefsatz::bloecke('Hallo {{vorname}}', ['vorname' => 'Anna'])];

        $pdf = Briefsatz::pdf($satz, 'Vorschau', '2026-05-04');

        $this->assertStringStartsWith('%PDF-', $pdf);
        // Hausschrift Inter eingebettet (13.12.2026), nicht mehr Typsts eingebaute Libertinus Serif
        $this->assertStringContainsString('+Inter-Regular', $pdf);
        $this->assertStringNotContainsString('Libertinus', $pdf);
    }
}
