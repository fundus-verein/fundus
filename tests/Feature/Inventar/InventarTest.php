<?php

declare(strict_types=1);

namespace Tests\Feature\Inventar;

use App\Dokumente\Eingangsweg;
use App\Inventar\Anschaffungsvorschlaege;
use App\Inventar\Bestandsbestaetigungen;
use App\Inventar\Inventarnummer;
use App\Inventar\Inventarverzeichnis;
use App\Inventar\Verbleib;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Models\Inventargegenstand;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Inventar (Fachkonzept 10.15): zeitabhängiger Standort und Verbleib, Leihvertrag als Dokument,
 * Abgang mit Begründung und ab Wertgrenze mit Beschluss, Bestandsbestätigung, Vorschlag aus
 * Anschaffungsbuchungen. Alle Daten sind erfunden.
 */
final class InventarTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Inventarverzeichnis $inventar;

    private int $schule;

    /** @var list<string> */
    private array $dateien = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        $this->travelTo('2027-03-01 10:00:00');
        $this->inventar = app(Inventarverzeichnis::class);
        $this->schule = app(Partnerverwaltung::class)->organisationAnlegen('2020-01-01', ['name' => 'Grundschule Beispielstadt']);
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $this->actingAs($kasse);
    }

    protected function tearDown(): void
    {
        foreach ($this->dateien as $datei) {
            @unlink($datei);
        }
        parent::tearDown();
    }

    private function pdf(string $inhalt): string
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'inv');
        file_put_contents($pfad, "%PDF-1.4\n% {$inhalt}\n%%EOF\n");
        $this->dateien[] = $pfad;

        return $pfad;
    }

    private function beamer(string $wert = '529.00'): int
    {
        return $this->inventar->aufnehmen('Beamer', '2026-02-01', $wert, null, '2026-02-01', 'Raum 104');
    }

    private function stand(int $id, string $tag): Inventargegenstand
    {
        $g = Inventargegenstand::zumStichtag($tag)->find($id);
        $this->assertInstanceOf(Inventargegenstand::class, $g);

        return $g;
    }

    #[Test]
    public function standort_und_ueberlassung_sind_zeitabhaengig(): void
    {
        $beamer = $this->beamer();
        $this->inventar->ueberlassen($beamer, '2026-09-01', Verbleib::Ueberlassen, $this->schule, 'Aula', rueckgabeBis: '2027-07-31', kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->inventar->zuruecknehmen($beamer, '2027-08-01', 'Lager');

        // „Wo stand der Beamer am 01.03.?“ und „Seit wann hat die Schule ihn?“
        $this->assertSame(['in Nutzung', 'Raum 104', null], [$this->stand($beamer, '2026-03-01')->verbleib, $this->stand($beamer, '2026-03-01')->standort, $this->stand($beamer, '2026-03-01')->partner_id]);
        $am = $this->stand($beamer, '2027-03-01');
        $this->assertSame(['überlassen', 'Aula', $this->schule, 'Grundschule Beispielstadt', '2026-09-01'], [$am->verbleib, $am->standort, $am->partner_id, $am->partnername, $am->seit]);
        $this->assertSame('in Nutzung', $this->stand($beamer, '2027-09-01')->verbleib);
        $this->assertCount(3, $this->inventar->verlauf($beamer));
        $this->assertMatchesRegularExpression('/^INV-\d{3,}$/', app(Inventarnummer::class)->anzeigen((int) DB::table('inventargegenstand')->where('id', $beamer)->value('inventarnummer')));
    }

    #[Test]
    public function die_datenbank_verlangt_partner_und_begruendung(): void
    {
        $beamer = $this->beamer();

        $this->assertRegel(fn () => DB::table('inventargegenstand_zustand')->insert([
            'inventargegenstand_id' => $beamer, 'gueltig' => '[2030-01-01,)', 'verbleib' => 'überlassen',
        ]), 'inventar_partner_beim_partner');
        $this->assertRegel(fn () => DB::table('inventargegenstand_zustand')->insert([
            'inventargegenstand_id' => $beamer, 'gueltig' => '[2030-01-01,)', 'verbleib' => 'ausgesondert',
        ]), 'inventar_abgang_begruendet');
        $this->assertRegel(fn () => DB::table('inventargegenstand_zustand')->insert([
            'inventargegenstand_id' => $beamer, 'gueltig' => '[2030-01-01,2031-01-01)', 'verbleib' => 'verkauft', 'begruendung' => 'Ersatz',
        ]), 'inventar_abgang_endgueltig');
    }

    #[Test]
    public function abgang_ist_endgueltig_und_ab_der_wertgrenze_mit_beschluss(): void
    {
        $beamer = $this->beamer('529.00');
        $pavillon = $this->inventar->aufnehmen('Faltpavillon', '2024-04-01', '389.00', null, '2024-04-01');

        try {
            $this->inventar->abgang($beamer, '2027-02-01', Verbleib::Ausgesondert, 'defekt');
            $this->fail('Abgang über der Wertgrenze ohne Beschluss');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Beschluss', $e->getMessage());
        }
        $this->inventar->abgang($beamer, '2027-02-01', Verbleib::Ausgesondert, 'defekt', 'V-2027-003');
        $this->inventar->abgang($pavillon, '2027-02-01', Verbleib::Verschenkt, 'an die Schule weitergegeben', empfaengerId: $this->schule);

        $this->assertSame(['ausgesondert', 'V-2027-003'], [$this->stand($beamer, '2027-03-01')->verbleib, $this->stand($beamer, '2027-03-01')->beschluss]);
        $this->assertSame($this->schule, $this->stand($pavillon, '2027-03-01')->partner_id);

        // Nach dem Abgang gibt es nichts mehr, außer den Abgang am selben Tag zu ersetzen
        $this->expectException(\DomainException::class);
        $this->inventar->standortAendern($beamer, '2027-02-10', 'Keller');
    }

    #[Test]
    public function leihvertrag_haengt_als_dokument_an_mehreren_gegenstaenden(): void
    {
        $geraete = [
            $this->inventar->aufnehmen('Spielgerät Wippe', '2026-10-01', '620.00', null, '2026-10-01'),
            $this->inventar->aufnehmen('Spielgerät Rutsche', '2026-10-01', '1860.00', null, '2026-10-01'),
        ];
        $vertrag = $this->inventar->leihvertragAblegen($this->pdf('Leihvertrag'), 'leihvertrag.pdf', 'Leihvertrag Spielgeräte', Eingangsweg::Scan, '2026-10-28', $geraete, $this->schule);
        foreach ($geraete as $g) {
            $this->inventar->ueberlassen($g, '2026-10-28', Verbleib::Ueberlassen, $this->schule, 'Pausenhof', $vertrag, kommentar: 'Rückwirkend nachgetragen (Test)');
        }

        $this->assertSame('leihvertrag', DB::table('dokument')->where('id', $vertrag)->value('dokumentklasse'));
        $this->assertSame(2, DB::table('dokument_bezug')->where('dokument_id', $vertrag)->whereNotNull('inventargegenstand_id')->count());
        $this->assertSame(1, DB::table('dokument_bezug')->where('dokument_id', $vertrag)->where('partner_id', $this->schule)->count());
        $this->assertSame([$vertrag => 'Leihvertrag Spielgeräte'], $this->inventar->leihvertraege($geraete[0]));
        $this->assertSame('Leihvertrag Spielgeräte', $this->stand($geraete[1], '2027-01-01')->leihvertrag);

        // Ein Vertrag, der noch nicht am Gegenstand hängt, wird beim Überlassen verknüpft
        $beamer = $this->beamer();
        $this->inventar->ueberlassen($beamer, '2027-01-01', Verbleib::Ueberlassen, $this->schule, leihvertragId: $vertrag, kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->assertTrue(DB::table('dokument_bezug')->where('dokument_id', $vertrag)->where('inventargegenstand_id', $beamer)->exists());
    }

    #[Test]
    public function bestandsbestaetigung_haelt_die_liste_als_momentaufnahme_fest(): void
    {
        $bestand = app(Bestandsbestaetigungen::class);
        $wippe = $this->inventar->aufnehmen('Wippe', '2026-10-01', '620.00', null, '2026-10-01');
        $rutsche = $this->inventar->aufnehmen('Rutsche', '2026-10-01', '1860.00', null, '2026-10-01');
        foreach ([$wippe, $rutsche] as $g) {
            $this->inventar->ueberlassen($g, '2026-10-28', Verbleib::Ueberlassen, $this->schule, kommentar: 'Rückwirkend nachgetragen (Test)');
        }
        $this->assertSame([$this->schule], $bestand->offen('2027-03-01'));

        try {
            $bestand->erfassen($this->schule, 2027, '2027-02-20', $this->pdf('Bestätigung'), 'b.pdf', Eingangsweg::Scan, [$rutsche]);
            $this->fail('Fehlender Gegenstand ohne Bemerkung');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Bemerkung', $e->getMessage());
        }
        $id = $bestand->erfassen($this->schule, 2027, '2027-02-20', $this->pdf('Bestätigung'), 'b.pdf', Eingangsweg::Scan, [$rutsche], 'Rutsche abgebaut, Reparatur');

        $this->assertSame([], $bestand->offen('2027-03-01'));
        $this->assertSame('bestandsbestaetigung', DB::table('dokument')->where('id', DB::table('bestandsbestaetigung')->where('id', $id)->value('dokument_id'))->value('dokumentklasse'));
        $this->assertSame(
            ['Rutsche' => false, 'Wippe' => true],
            DB::table('bestandsbestaetigung_gegenstand')->where('bestandsbestaetigung_id', $id)->orderBy('bezeichnung')->pluck('vorhanden', 'bezeichnung')->all(),
        );

        // Unveränderlich: die Anwendung darf nichts ändern
        $this->expectException(QueryException::class);
        DB::table('bestandsbestaetigung')->where('id', $id)->update(['bemerkung' => 'geändert']);
    }

    #[Test]
    public function ohne_schalter_ist_keine_bestaetigung_offen(): void
    {
        $wippe = $this->inventar->aufnehmen('Wippe', '2026-10-01', '620.00', null, '2026-10-01');
        $this->inventar->ueberlassen($wippe, '2026-10-28', Verbleib::Ueberlassen, $this->schule, kommentar: 'Rückwirkend nachgetragen (Test)');
        app(Vereinsparameter::class)->festlegen('inventar.bestandsbestaetigung', '2027-01-01', false, kommentar: 'Test', heute: '2027-03-01');

        $this->assertSame([], app(Bestandsbestaetigungen::class)->offen('2027-03-01'));
        $this->assertSame([$this->schule], app(Bestandsbestaetigungen::class)->offen('2026-12-01'));
    }

    #[Test]
    public function anschaffungen_ab_der_wertgrenze_werden_vorgeschlagen(): void
    {
        app(Geschaeftsjahre::class)->anlegen(2027);
        $kategorien = app(Buchungskategorien::class);
        $anschaffung = $kategorien->mitSphaere('2027-01-01', 'Anschaffungen', Richtung::Ausgabe, Sphaere::Ideell);
        $buero = $kategorien->mitSphaere('2027-01-01', 'Bürobedarf', Richtung::Ausgabe, Sphaere::Ideell);
        $buchungen = app(Buchungen::class);
        $buche = fn (string $text, string $betrag, int $kategorie): int => $buchungen->erfassen(Buchungsart::Verrechnung, '2027-02-10', $text, [], [
            new Buchungszeile($betrag, $kategorie, Sphaere::Ideell),
            new Buchungszeile(ltrim($betrag, '-'), $buero, Sphaere::Ideell),
        ]);
        $beamer = $buche('Beamer', '-529.00', $anschaffung);
        $buche('Kabel', '-19.90', $anschaffung);
        $geschenk = $buche('Bücher für die Bibliothek', '-300.00', $anschaffung);

        $vorschlaege = app(Anschaffungsvorschlaege::class);
        $this->assertSame([$beamer, $geschenk], array_map(fn (\stdClass $v): int => (int) $v->buchung_id, $vorschlaege->offen()));
        $this->assertSame('529.00', $vorschlaege->offen()[0]->betrag);

        $this->inventar->aufnehmen('Beamer', '2027-02-10', '529.00', $beamer, '2027-02-10');
        $vorschlaege->keinInventar($geschenk, 'Sachförderung: Geschenk an die Schule');
        $this->assertSame([], $vorschlaege->offen());
    }

    #[Test]
    public function berichtigen_braucht_eine_begruendung_und_loeschen_geht_nicht(): void
    {
        $beamer = $this->beamer();
        $this->inventar->berichtigen($beamer, 'Beamer Epson', '2026-02-01', '549.00', null, 'Wert laut Rechnung');
        $this->assertSame(['Beamer Epson', '549.00'], [$this->stand($beamer, '2027-01-01')->bezeichnung, $this->stand($beamer, '2027-01-01')->anschaffungswert]);

        try {
            $this->inventar->berichtigen($beamer, 'Beamer', '2026-02-01', '549.00', null, ' ');
            $this->fail('Berichtigung ohne Begründung');
        } catch (\DomainException) {
        }
        $this->expectException(QueryException::class);
        DB::table('inventargegenstand')->where('id', $beamer)->delete();
    }

    private function assertRegel(callable $schritt, string $regel): void
    {
        try {
            DB::transaction(fn () => $schritt());
            $this->fail("Regel {$regel} hat nicht gegriffen");
        } catch (QueryException $e) {
            $this->assertStringContainsString($regel, $e->getMessage());
        }
    }
}
