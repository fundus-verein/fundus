<?php

declare(strict_types=1);

namespace Tests\Unit\Dokumente;

use App\Dokumente\Stapel\Seitenbefund;
use App\Dokumente\Stapel\Stapelplan;
use App\Dokumente\Stapel\Stapelteil;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Die Regeln der Stapelaufteilung, ohne Datenbank und ohne Dateien (Fachkonzept 11.7, 11.9) */
final class StapelplanTest extends TestCase
{
    /** Eine Seite mit Inhalt; $titel: am Text erkannter Vordruck (Erkennungsregel) */
    private function befund(int $seite, ?string $titel = null, bool $leer = false, ?bool $ki = null): Seitenbefund
    {
        return new Seitenbefund($seite, $leer, $titel !== null ? 'beitrittserklaerung' : null, $titel, $ki);
    }

    #[Test]
    public function ein_erkannter_titel_beginnt_ein_dokument_und_folgeseiten_haengen_daran(): void
    {
        $befunde = [
            $this->befund(1, 'Beitrittserklärung'),
            $this->befund(2),
            $this->befund(3, 'Beitrittserklärung'),
            $this->befund(4),
        ];

        $v = Stapelplan::vorschlag($befunde, true, false);

        $this->assertSame([true, false, true, false], array_map(fn ($s) => $s->beginntDokument, $v));
        $this->assertSame(['Anfang', 'Ohne Kennung', 'Anfang', 'Ohne Kennung'], array_map(fn ($s) => $s->rolle, $v));
    }

    #[Test]
    public function leere_seiten_trennen_nichts_und_fallen_weg_wenn_gewuenscht(): void
    {
        $befunde = [$this->befund(1, 'Beitrittserklärung'), $this->befund(2, leer: true), $this->befund(3)];

        $v = Stapelplan::vorschlag($befunde, true, false);
        $this->assertTrue($v[1]->ausgeschlossen);
        $this->assertFalse($v[1]->beginntDokument);
        $this->assertSame('Leer', $v[1]->rolle);
        $this->assertFalse($v[2]->beginntDokument);

        $behalten = Stapelplan::vorschlag($befunde, false, false);
        $this->assertFalse($behalten[1]->ausgeschlossen);
    }

    #[Test]
    public function seiten_ohne_vordruck_haengen_an_oder_beginnen_neu(): void
    {
        $befunde = [$this->befund(1, 'Beitrittserklärung'), $this->befund(2), $this->befund(3)];

        $haengt = Stapelplan::vorschlag($befunde, true, false);
        $this->assertSame([true, false, false], array_map(fn ($s) => $s->beginntDokument, $haengt));

        $neu = Stapelplan::vorschlag($befunde, true, true);
        $this->assertSame([true, true, true], array_map(fn ($s) => $s->beginntDokument, $neu));
    }

    #[Test]
    public function der_hinweis_der_ki_geht_vor_der_regel(): void
    {
        $befunde = [$this->befund(1, ki: true), $this->befund(2, ki: false), $this->befund(3, ki: true)];

        $v = Stapelplan::vorschlag($befunde, true, true);

        $this->assertSame([true, false, true], array_map(fn ($s) => $s->beginntDokument, $v));
    }

    #[Test]
    public function aus_dem_geltenden_stand_werden_teile(): void
    {
        $zeile = fn (int $seite, bool $beginnt, bool $aus, ?string $art = null, ?string $stichwort = null): object => (object) [
            'seite' => $seite, 'dokumentklasse' => $art, 'erkannt_stichwort' => $stichwort, 'beginnt_dokument' => $beginnt, 'ausgeschlossen' => $aus,
        ];

        $teile = Stapelplan::teile([
            $zeile(1, true, false, 'beitrittserklaerung', 'Beitrittserklärung'),
            $zeile(2, false, true),                         // leere Rückseite, weggelassen
            $zeile(3, false, false),
            $zeile(4, true, true),                          // weggelassen, trennt aber
            $zeile(5, false, false),
        ]);

        $this->assertCount(2, $teile);
        $this->assertSame([1, 3], $teile[0]->seiten);
        $this->assertSame('1, 3', $teile[0]->seitenText());
        $this->assertSame('beitrittserklaerung', $teile[0]->dokumentklasse);
        $this->assertSame('regel', $teile[0]->artQuelle);
        $this->assertSame([5], $teile[1]->seiten);
        $this->assertNull($teile[1]->dokumentklasse);
    }

    #[Test]
    public function die_gewaehlte_art_geht_vor_regel_und_ki(): void
    {
        $teile = Stapelplan::teile([
            (object) ['seite' => 1, 'dokumentklasse' => 'beitrittserklaerung', 'beginnt_dokument' => true, 'ausgeschlossen' => false,
                'art_gewaehlt' => 'rechnung', 'ki_dokumentklasse' => 'quittung'],
            (object) ['seite' => 2, 'dokumentklasse' => null, 'beginnt_dokument' => true, 'ausgeschlossen' => false,
                'ki_dokumentklasse' => 'quittung'],
        ]);

        $this->assertSame(['rechnung', 'gewaehlt'], [$teile[0]->dokumentklasse, $teile[0]->artQuelle]);
        $this->assertSame(['quittung', 'ki'], [$teile[1]->dokumentklasse, $teile[1]->artQuelle]);
    }

    #[Test]
    public function die_lernende_erkennung_kommt_nach_regel_und_ki(): void
    {
        // Klasse: gewählt > Regel > KI > gelernt (Fachkonzept 11.9)
        $teile = Stapelplan::teile([
            (object) ['seite' => 1, 'dokumentklasse' => null, 'beginnt_dokument' => true, 'ausgeschlossen' => false, 'gelernt_dokumentklasse' => 'rechnung'],
            (object) ['seite' => 2, 'dokumentklasse' => null, 'beginnt_dokument' => true, 'ausgeschlossen' => false,
                'ki_dokumentklasse' => 'quittung', 'gelernt_dokumentklasse' => 'rechnung'],
        ]);
        $this->assertSame([['rechnung', 'gelernt'], ['quittung', 'ki']], [[$teile[0]->dokumentklasse, $teile[0]->artQuelle], [$teile[1]->dokumentklasse, $teile[1]->artQuelle]]);

        // Beginn: KI > gelernt > Vereinsparameter „Seite ohne Kennung beginnt neu“
        $befunde = [
            $this->befund(1),
            $this->befund(2)->mitGelernt(null, null, true),
            $this->befund(3)->mitGelernt('rechnung', 90, false),
            new Seitenbefund(4, false, null, null, false)->mitGelernt(null, null, true),
        ];
        $v = Stapelplan::vorschlag($befunde, true, true);
        $this->assertSame([true, true, false, false], array_map(fn ($s) => $s->beginntDokument, $v));
    }

    #[Test]
    public function seiten_werden_als_bereiche_geschrieben(): void
    {
        $teil = new Stapelteil(1, [1, 2, 3, 5, 7, 8], null);

        $this->assertSame('1–3, 5, 7–8', $teil->seitenText());
    }

    #[Test]
    public function wer_alle_seiten_ausschliesst_bekommt_keine_teile(): void
    {
        $this->assertSame([], Stapelplan::teile([
            (object) ['seite' => 1, 'dokumentklasse' => null, 'beginnt_dokument' => true, 'ausgeschlossen' => true],
        ]));
    }
}
