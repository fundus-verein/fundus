<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Kassenbuch\Tabellenformat\Tabellenformat;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Das Datenwörterbuch (docs/technik/kassenbuch-tabellenformat.md) muss zum Code passen. */
final class KassenbuchTabellenformatDokuTest extends TestCase
{
    #[Test]
    public function jede_spalte_ist_im_datenwoerterbuch_beschrieben(): void
    {
        $doku = (string) file_get_contents(dirname(__DIR__, 2).'/docs/technik/kassenbuch-tabellenformat.md');

        $this->assertStringContainsString('Formatversion **'.Tabellenformat::VERSION.'**', $doku);
        foreach (array_keys(Tabellenformat::SPALTEN) as $schluessel) {
            $titel = Tabellenformat::SPALTEN[$schluessel]['titel'];
            $zeile = '| '.Tabellenformat::buchstabe($schluessel).' | '.$titel.' |';
            $this->assertStringContainsString($zeile, $doku, "Spalte {$titel} fehlt oder steht an anderer Stelle im Datenwörterbuch.");
        }
        foreach ([Tabellenformat::LISTE_GELDKONTEN, Tabellenformat::LISTE_KATEGORIEN, Tabellenformat::LISTE_SPHAEREN, Tabellenformat::LISTE_SCHLUESSEL] as $liste) {
            $this->assertStringContainsString("`{$liste}`", $doku);
        }
    }
}
