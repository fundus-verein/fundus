<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Kommunikation\Platzhalter;
use App\Kommunikation\Textsatz;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Migration 2027_03_08_110000: bestehende Vorlagen mit Prosa-Platzhaltern bekommen eine neue Fassung mit Bedingungen
 * (23.11.2026). Die Nachricht soll danach so aussehen wie vorher.
 */
final class PlatzhalterUmstellungTest extends TestCase
{
    use DatabaseTransactions;

    /** Vorlage mit einer Fassung so anlegen, wie sie vor dem Update gespeichert war (ohne die heutige Prüfung) */
    private function alteVorlage(string $zweck, string $giltAb, string $betreff, string $text): int
    {
        Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
        $id = (int) DB::table('vorlage')->insertGetId(['zweck' => $zweck, 'kanal' => 'email']);
        DB::table('vorlage_fassung')->insert(['vorlage_id' => $id, 'version' => 1, 'gilt_ab' => $giltAb, 'bezeichnung' => 'Alt', 'betreff' => $betreff, 'text' => $text]);

        return $id;
    }

    private function migrieren(): void
    {
        $migration = require database_path('migrations/2027_03_08_110000_platzhalter_nur_werte.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up'));
        $migration->up();
    }

    #[Test]
    public function alte_platzhalter_werden_zu_bedingungen_mit_gleichem_text(): void
    {
        $heute = (string) DB::scalar('select current_date::text');
        $bestaetigung = $this->alteVorlage('mandat_bestaetigung', '2026-01-01', 'Mandat {{mandatsreferenz}}', "{{briefanrede}},\n\n{{ einzug }}\n\nGruß");
        $aenderung = $this->alteVorlage('beitragsaenderung', '2026-01-01', 'Beitrag', 'Ab {{aenderung_ab}} beträgt Ihr Beitrag {{jahresbeitrag}}.'."\n\n{{einzug}}\n\nDanke");
        $vorab = $this->alteVorlage('vorabankuendigung', $heute, 'Lastschrift {{termin}}', "{{betrag}} am {{termin}}\n\n{{mandatsaenderung}}\n\n{{zuwendungshinweis}}");
        $rundbrief = $this->alteVorlage('rundbrief', '2026-01-01', 'Neues', 'Hallo {{name}}');

        $this->migrieren();

        $neu = fn (int $id): \stdClass => DB::table('vorlage_fassung')->where('vorlage_id', $id)->orderByDesc('version')->first() ?? $this->fail('keine Fassung');
        $f = $neu($bestaetigung);
        $this->assertSame([2, $heute], [(int) $f->version, (string) $f->gilt_ab]);
        $this->assertStringContainsString('Softwareupdate', (string) $f->aenderungsgrund);
        $this->assertSame([], Platzhalter::unbekannt($f->betreff."\n".$f->text, 'mandat_bestaetigung'));
        $this->assertNull(Platzhalter::bedingungsfehler((string) $f->text));

        // Dieselben Sätze wie vorher aus Anlassnachrichten/Mandatsbestaetigungen
        $this->assertSame("X,\n\nVor dem ersten Einzug erhalten Sie von uns eine Vorabankündigung mit Betrag und Termin.\n\nGruß\n",
            Textsatz::text((string) $f->text, ['briefanrede' => 'X', 'dauerankuendigung' => '']));
        $this->assertSame("X,\n\nWir ziehen Ihren Mitgliedsbeitrag wie vereinbart ein:\n\n- Betrag: **24,00 €**\n- Fälligkeit: jährlich am 01.12., erstmals am 01.12.2026\n\n"
            ."Diese Nachricht ist zugleich die Vorabankündigung für alle künftigen Einzüge. Ändern sich Betrag, Termin oder Konto, kündigen wir neu an.\n\nGruß\n",
            Textsatz::text((string) $f->text, ['briefanrede' => 'X', 'dauerankuendigung' => 'ja', 'betrag' => '24,00 €', 'faelligkeit' => '01.12.2026', 'faelligkeit_jaehrlich' => '01.12.']));

        $text = (string) $neu($aenderung)->text;
        $this->assertSame("Ab 01.01.2027 beträgt Ihr Beitrag 30,00 € jährlich.\n\nDanke\n",
            Textsatz::text($text, ['aenderung_ab' => '01.01.2027', 'jahresbeitrag' => '30,00 €', 'rhythmus' => 'jährlich', 'lastschrift' => '']));
        $this->assertStringStartsWith('Ab 01.01.2027 beträgt Ihr Beitrag beitragsfrei.',
            Textsatz::text($text, ['aenderung_ab' => '01.01.2027', 'beitragsfrei' => 'ja', 'lastschrift' => 'ja']));

        // Neueste Fassung beginnt heute: die neue ab morgen; der leere Zuwendungshinweis fällt weg
        $f = $neu($vorab);
        $this->assertSame((string) DB::scalar('select (current_date + 1)::text'), (string) $f->gilt_ab);
        $this->assertStringNotContainsString('zuwendungshinweis', (string) $f->text);
        $this->assertSame('Lastschrift jährlich am 05.12., erstmals am 05.12.2026', Textsatz::betreff((string) $f->betreff,
            ['dauerankuendigung' => 'ja', 'faelligkeit' => '05.12.2026', 'faelligkeit_jaehrlich' => '05.12.']));
        $this->assertStringContainsString('neu M-2, bisher ALT-7.', Textsatz::text((string) $f->text, ['mandatsreferenz' => 'M-2', 'bisherige_mandatsreferenz' => 'ALT-7']));

        // Ohne alte Platzhalter keine neue Fassung
        $this->assertSame(1, (int) $neu($rundbrief)->version);
    }
}
