<?php

declare(strict_types=1);

namespace Tests\Feature\Datenschutz;

use App\Datenschutz\Dokumentloeschung;
use App\Datenschutz\Loeschliste;
use App\Datenschutz\Merkmalsloeschung;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Seiten\Verwaltung\Loeschliste as PersonenSeite;
use App\Filament\Seiten\Verwaltung\LoeschlisteDokumente;
use App\Merkmale\Datentyp;
use App\Merkmale\Merkmale;
use App\Merkmale\Merkmalswerte;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Kontext;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Dokumente und Merkmalswerte nach Ablauf der Frist löschen (17.4, E-35). Daten erfunden. */
final class LoeschungDokumenteMerkmaleTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private string $heute;

    private int $aktiv;

    private int $ehemalig;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        // Die Datenbank prüft die Frist mit ihrem eigenen Datum; darum hier kein travelTo
        $this->heute = now()->toDateString();
        $art = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Löschtest2-Art', true, true);
        $v = app(Mitgliederverwaltung::class);
        $p = app(Partnerverwaltung::class);
        $this->aktiv = $p->personAnlegen('2010-01-01', ['vorname' => 'Aktiv', 'nachname' => 'Löschtest2']);
        $v->aufnehmen($this->aktiv, '2015-01-01', $art);
        $this->ehemalig = $p->personAnlegen('2010-01-01', ['vorname' => 'Ehemalig', 'nachname' => 'Löschtest2']);
        $m = $v->aufnehmen($this->ehemalig, '2015-01-01', $art);
        $v->kuendigen($m, '2019-10-01', '2020-01-01', kommentar: 'Testfall');
    }

    private function dokument(string $titel, string $eingang, ?string $art): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'loe');
        file_put_contents($pfad, "%PDF-1.4\n% {$titel}\n%%EOF\n");

        return app(Dokumente::class)->ablegen($pfad, $titel.'.pdf', $titel, Eingangsweg::Upload, $eingang, $art);
    }

    /** @return array<string, list<string>> Titel => Gründe */
    private function liste(): array
    {
        $ergebnis = [];
        foreach (app(Dokumentloeschung::class)->am($this->heute) as $d) {
            if (str_starts_with($d->titel, 'Testdok')) {
                $ergebnis[$d->titel] = $d->gruende;
            }
        }
        ksort($ergebnis);

        return $ergebnis;
    }

    #[Test]
    public function dokumente_nach_frist_mit_hinderungsgruenden(): void
    {
        $alt = $this->dokument('Testdok alt Irrläufer', '2015-03-01', null);
        $brief = $this->dokument('Testdok Brief 2015', '2015-03-01', 'schriftverkehr');
        $this->dokument('Testdok Protokoll', '2015-03-01', 'protokoll');
        $neu = $this->dokument('Testdok neu', $this->heute, null);
        $aktivErklaerung = $this->dokument('Testdok Beitritt aktiv', '2015-01-01', 'beitrittserklaerung');
        app(Dokumente::class)->partnerBezug($aktivErklaerung, $this->aktiv);
        $ehemaligErklaerung = $this->dokument('Testdok Beitritt ehemalig', '2015-01-01', 'beitrittserklaerung');
        app(Dokumente::class)->partnerBezug($ehemaligErklaerung, $this->ehemalig);

        // Protokoll dauerhaft, das neue Dokument noch in der Frist: nicht auf der Liste
        $this->assertSame([
            'Testdok Beitritt aktiv' => ['betrifft eine Person, deren Frist noch läuft'],
            'Testdok Beitritt ehemalig' => [],
            'Testdok Brief 2015' => [],
            'Testdok alt Irrläufer' => [],
        ], $this->liste());

        // Löschen: Dokument, Versionen, Bezüge und Datei weg; Nachweis ohne Titel; Protokoll geschwärzt, Kette intakt
        $sha = (string) DB::table('dokument_version')->where('dokument_id', $ehemaligErklaerung)->value('sha256');
        $this->assertTrue(Dokumente::ablage()->exists(Dokumente::ablagepfad($sha)));
        $this->assertSame(1, app(Dokumentloeschung::class)->loeschen($ehemaligErklaerung, 'Frist abgelaufen', $this->heute));
        $this->assertFalse(DB::table('dokument')->where('id', $ehemaligErklaerung)->exists());
        $this->assertFalse(DB::table('dokument_bezug')->where('dokument_id', $ehemaligErklaerung)->exists());
        $this->assertFalse(Dokumente::ablage()->exists(Dokumente::ablagepfad($sha)));
        $this->assertSame('beitrittserklaerung', DB::table('dokument_loeschung')->where('dokument_id', $ehemaligErklaerung)->value('dokumentklasse'));
        $this->assertSame(0, (int) DB::scalar("select count(*) from aenderungsprotokoll where coalesce(alt::text, '') || coalesce(neu::text, '') like '%Testdok Beitritt ehemalig%'"));
        $this->assertNull(DB::selectOne('select * from protokoll_pruefen()')->erste_abweichung);
        $this->assertContains($this->ehemalig, array_column(app(Loeschliste::class)->am($this->heute), 'partner_id'), 'Dokument löschen anonymisiert die Person nicht');

        // Gesperrte und noch nicht fällige lassen sich nicht löschen, auch nicht an der Datenbank vorbei
        $this->expectDomain(fn () => app(Dokumentloeschung::class)->loeschen($aktivErklaerung, 'x', $this->heute), 'Gesperrt');
        $this->expectDomain(fn () => app(Dokumentloeschung::class)->loeschen($neu, 'x', $this->heute), 'nicht abgelaufen');
        try {
            DB::transaction(fn () => DB::scalar('select dokument_loeschen(?, ?)', [$neu, 'Test']));
            $this->fail('Die Datenbank hätte die laufende Frist ablehnen müssen');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Aufbewahrungsfrist', $e->getMessage());
        }
        // Eine Version lässt sich weiterhin nicht einfach löschen
        try {
            DB::transaction(fn () => DB::table('dokument_version')->where('dokument_id', $brief)->delete());
            $this->fail('Versionen sind unveränderlich');
        } catch (QueryException $e) {
            // Die Anwendung darf ohnehin nicht löschen; als Eigentümer verhindert es der Trigger
            $this->assertMatchesRegularExpression('/nicht gelöscht|permission denied/', $e->getMessage());
        }
        $this->assertTrue(DB::table('dokument')->where('id', $alt)->exists());
    }

    #[Test]
    public function abgelaufene_merkmalswerte(): void
    {
        $klasse = app(Merkmale::class)->anlegen('Kind in Klasse (Löschtest)', Datentyp::Text, 'person', '2010-01-01', 'mitglieder_sehen', 'mitgliedsunterlage');
        $werte = app(Merkmalswerte::class);
        $werte->setzen($this->aktiv, $klasse, '2015-01-01', '3b');
        $werte->setzen($this->aktiv, $klasse, '2016-08-01', '4b', kommentar: 'Rückwirkend nachgetragen (Test)');
        $werte->beenden($this->aktiv, $klasse, '2017-08-01', kommentar: 'Rückwirkend nachgetragen (Test)');
        $werte->setzen($this->aktiv, $klasse, '2025-08-01', 'Elternbeirat 5a');
        $werte->setzen($this->ehemalig, $klasse, '2015-01-01', '1c');
        $werte->beenden($this->ehemalig, $klasse, '2020-01-01', kommentar: 'Rückwirkend nachgetragen (Test)');

        $faellig = array_filter(app(Merkmalsloeschung::class)->faellig($this->heute), fn (\stdClass $f): bool => $f->merkmal === 'Kind in Klasse (Löschtest)');
        $this->assertEqualsCanonicalizing(['3b', '4b', '1c'], array_column($faellig, 'wert'));

        app(Merkmalsloeschung::class)->loeschen($this->heute);
        $this->assertSame(['Elternbeirat 5a'], DB::table('merkmalswert_zustand as z')->join('merkmalswert as w', 'w.id', '=', 'z.merkmalswert_id')
            ->where('w.merkmalsdefinition_id', $klasse)->pluck('z.wert')->all());
        $this->assertSame(0, (int) DB::scalar("select count(*) from aenderungsprotokoll where coalesce(alt::text, '') || coalesce(neu::text, '') like '%\"3b\"%'"));
        $this->assertNull(DB::selectOne('select * from protokoll_pruefen()')->erste_abweichung);
        // Die ehemalige Person bleibt auf der Löschliste: nur Merkmale geschwärzt, nicht anonymisiert
        $this->assertContains($this->ehemalig, array_column(app(Loeschliste::class)->am($this->heute), 'partner_id'));
    }

    #[Test]
    public function oberflaeche_mit_dem_recht(): void
    {
        $irrlaeufer = $this->dokument('Testdok Oberfläche', '2015-03-01', null);
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Datenschutz);
        $this->actingAs($user);
        // Wie die Middleware im Betrieb: Das Protokoll nennt die angemeldete Person
        Kontext::benutzer($user->id);

        Livewire::test(LoeschlisteDokumente::class)
            ->assertSee('noch nicht klassifiziert')
            ->callAction(TestAction::make('loeschen')->table((string) $irrlaeufer), ['grund' => 'Irrläufer'])
            ->assertHasNoActionErrors()->assertNotified('Dokument gelöscht');
        $this->assertFalse(DB::table('dokument')->where('id', $irrlaeufer)->exists());

        // Mehrere auf einmal (8.12.2026); der Grund bekommt je Dokument Klasse und Tag angehängt
        $zwei = $this->dokument('Testdok Zwei', '2015-03-01', null);
        $drei = $this->dokument('Testdok Drei', '2015-03-01', null);
        Livewire::test(LoeschlisteDokumente::class)->selectTableRecords([(string) $zwei, (string) $drei])
            ->callAction(TestAction::make('alleLoeschen')->table()->bulk(), ['grund' => 'Frist abgelaufen (Test)'])
            ->assertNotified('2 Dokumente gelöscht');
        $this->assertFalse(DB::table('dokument')->whereIn('id', [$zwei, $drei])->exists());

        // Ansicht „Gelöscht“: der Nachweis ohne Titel, mit Grund (Abgleich „Daten ohne Anzeige“)
        Livewire::test(LoeschlisteDokumente::class)
            ->callAction(TestAction::make('ansicht')->table())
            ->assertSee('Dokument '.$irrlaeufer)->assertSee('Irrläufer')->assertSee('nach Ablauf der Frist')
            ->assertSee('Gelöscht von Testperson am');

        Livewire::test(PersonenSeite::class)->assertActionExists('merkmalswerteLoeschen');

        $andere = $this->mitZweitemFaktor($this->konto('Ohne Recht'));
        $this->aktiveRolle($andere, Rolle::Mitgliederverwaltung);
        $this->actingAs($andere);
        $this->assertFalse(LoeschlisteDokumente::canAccess());
    }

    private function expectDomain(callable $aufruf, string $text): void
    {
        try {
            $aufruf();
            $this->fail('hätte abgelehnt werden müssen');
        } catch (\DomainException $e) {
            $this->assertStringContainsString($text, $e->getMessage());
        }
    }
}
