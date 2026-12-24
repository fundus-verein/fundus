<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Models\Dokument;
use App\Partner\Partnerverwaltung;
use App\Postfach\Postfachabruf;
use App\Postfach\Weiterleitungen;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Postfach\SpeicherPostfach;
use Tests\Feature\Postfach\Testmail;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Dokumente im Eingang löschen, solange sie nirgends zugeordnet sind (Fachkonzept 11.7, 23.11.2026). Daten erfunden. */
final class EingangLoeschenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
    }

    private function ablegen(string $titel, ?string $art = null, string $inhalt = ''): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'ein');
        file_put_contents($pfad, "%PDF-1.4\n% {$titel}{$inhalt}\n%%EOF\n");

        return app(Dokumente::class)->ablegen($pfad, $titel.'.pdf', $titel, Eingangsweg::Upload, now()->toDateString(), $art);
    }

    #[Test]
    public function ein_dokument_im_eingang_wird_mit_nachweis_geloescht(): void
    {
        $id = $this->ablegen('Versehentlich hochgeladen');
        $sha = (string) DB::table('dokument_version')->where('dokument_id', $id)->value('sha256');
        Storage::disk('dokumente')->assertExists(Dokumente::ablagepfad($sha));

        $versionen = app(Dokumente::class)->imEingangLoeschen($id, 'doppelt hochgeladen');

        $this->assertSame(1, $versionen);
        $this->assertFalse(DB::table('dokument')->where('id', $id)->exists());
        Storage::disk('dokumente')->assertMissing(Dokumente::ablagepfad($sha));
        $nachweis = DB::table('dokument_loeschung')->where('dokument_id', $id)->sole();
        $this->assertSame('eingang', $nachweis->anlass);
        $this->assertSame('doppelt hochgeladen', $nachweis->grund);
        // Nicht geschwärzt: Der Fehlgriff bleibt nachvollziehbar (G12)
        $this->assertSame('Versehentlich hochgeladen', DB::table('aenderungsprotokoll')
            ->where('tabelle', 'dokument')->where('datensatz', (string) $id)->where('aktion', 'DELETE')->selectRaw("alt->>'titel' as titel")->value('titel'));
    }

    #[Test]
    public function eine_datei_mit_gleichem_inhalt_in_einem_anderen_dokument_bleibt(): void
    {
        $erstes = $this->ablegen('Gleich');
        $zweites = $this->ablegen('Gleich');
        $sha = (string) DB::table('dokument_version')->where('dokument_id', $erstes)->value('sha256');

        app(Dokumente::class)->imEingangLoeschen($zweites, 'doppelt');

        Storage::disk('dokumente')->assertExists(Dokumente::ablagepfad($sha));
    }

    #[Test]
    public function eingeordnete_und_zugeordnete_dokumente_bleiben(): void
    {
        $eingeordnet = $this->ablegen('Mit Art', 'protokoll');
        $zugeordnet = $this->ablegen('Mit Bezug');
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Lea', 'nachname' => 'Eingangtest']);
        app(Dokumente::class)->partnerBezug($zugeordnet, $partner, Bezugsrolle::Betrifft);

        foreach ([$eingeordnet, $zugeordnet] as $id) {
            try {
                app(Dokumente::class)->imEingangLoeschen($id, 'Versuch');
                $this->fail('Dokument '.$id.' darf nicht gelöscht werden');
            } catch (QueryException $e) {
                $this->assertStringContainsString('lässt sich nicht mehr löschen', $e->getMessage());
            }
            $this->assertTrue(DB::table('dokument')->where('id', $id)->exists());
        }
    }

    #[Test]
    public function die_datenbank_verlangt_einen_grund_und_laesst_den_direkten_weg_nicht_zu(): void
    {
        $id = $this->ablegen('Ohne Grund');

        try {
            DB::transaction(fn () => DB::scalar('select dokument_eingang_loeschen(?, ?)', [$id, ' ']));
            $this->fail('Ohne Grund nicht erlaubt');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Grund', $e->getMessage());
        }

        $this->expectException(QueryException::class);
        DB::table('dokument_version')->where('dokument_id', $id)->delete();
    }

    #[Test]
    public function der_anhang_einer_mail_geht_die_mail_selbst_bleibt(): void
    {
        $postfach = new SpeicherPostfach;
        $postfach->hinein(Testmail::roh(von: 'Fremd <fremd@example.net>', anlagen: [['name' => 'logo.png', 'typ' => 'image/png', 'inhalt' => base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')]]));
        app(Postfachabruf::class)->abrufen($postfach, 'verein');
        $mail = DB::table('eingangsmail')->sole();
        $anhang = DB::table('eingangsmail_anlage')->where('eingangsmail_id', $mail->id)->sole();

        app(Dokumente::class)->imEingangLoeschen((int) $anhang->dokument_id, 'Logo aus der Signatur');

        $anhang = DB::table('eingangsmail_anlage')->where('id', $anhang->id)->sole();
        $this->assertNull($anhang->dokument_id);
        $this->assertSame('Im Eingang gelöscht: Logo aus der Signatur', $anhang->uebersprungen_grund);
    }

    #[Test]
    public function die_liste_bietet_loeschen_nur_im_eingang_an(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $eingang = $this->ablegen('Fehlgriff');
        $eingeordnet = $this->ablegen('Abgelegt', 'protokoll');

        Livewire::test(Dokumentliste::class, ['activeTab' => 'eingang'])
            ->assertActionVisible(TestAction::make('loeschen')->table(Dokument::find($eingang)))
            ->callAction(TestAction::make('loeschen')->table(Dokument::find($eingang)), ['grund' => 'falsche Datei'])
            ->assertHasNoFormErrors()
            ->assertNotified('Gelöscht');
        $this->assertFalse(DB::table('dokument')->where('id', $eingang)->exists());

        Livewire::test(Dokumentliste::class, ['activeTab' => 'alle'])
            ->assertActionHidden(TestAction::make('loeschen')->table(Dokument::find($eingeordnet)));
    }

    #[Test]
    public function markierte_werden_zusammen_geloescht(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $a = $this->ablegen('Erstes', inhalt: 'a');
        $b = $this->ablegen('Zweites', inhalt: 'b');

        Livewire::test(Dokumentliste::class, ['activeTab' => 'eingang'])
            ->selectTableRecords([$a, $b])
            ->callAction(TestAction::make('mehrereLoeschen')->table()->bulk(), ['grund' => 'ZIP mit Überflüssigem'])
            ->assertNotified('2 Dokumente gelöscht');

        $this->assertSame(0, DB::table('dokument')->whereIn('id', [$a, $b])->count());
        $this->assertSame(2, DB::table('dokument_loeschung')->whereIn('dokument_id', [$a, $b])->where('anlass', 'eingang')->count());
    }

    private function mailMitAnhang(string $von = 'Fremd <fremd@example.net>', string $messageId = '<werbung@example.net>'): SpeicherPostfach
    {
        $postfach = new SpeicherPostfach;
        $postfach->hinein(Testmail::roh(von: $von, messageId: $messageId, anlagen: [['name' => 'angebot.pdf', 'typ' => 'application/pdf', 'inhalt' => Testmail::PDF]]));
        app(Postfachabruf::class)->abrufen($postfach, 'verein');

        return $postfach;
    }

    #[Test]
    public function eine_nicht_zugeordnete_mail_geht_mit_anhang_und_kommt_nicht_wieder(): void
    {
        $this->mailMitAnhang();
        $mail = DB::table('eingangsmail')->sole();
        $anhang = (int) DB::table('eingangsmail_anlage')->value('dokument_id');
        $dateien = DB::table('dokument_version')->whereIn('dokument_id', [$mail->dokument_id, $anhang])->pluck('sha256');
        $this->assertCount(2, $dateien);

        $this->assertSame(2, app(Dokumente::class)->imEingangLoeschen((int) $mail->dokument_id, 'Werbung'));

        $this->assertSame(0, DB::table('eingangsmail')->count());
        $this->assertSame(0, DB::table('eingangsmail_anlage')->count());
        $this->assertSame(0, DB::table('dokument')->whereIn('id', [$mail->dokument_id, $anhang])->count());
        $this->assertSame(2, DB::table('dokument_loeschung')->whereIn('dokument_id', [$mail->dokument_id, $anhang])->where('anlass', 'eingang')->count());
        $this->assertSame('werbung@example.net', DB::table('eingangsmail_loeschung')->where('dokument_id', $mail->dokument_id)->value('message_id'));
        foreach ($dateien as $sha) {
            Storage::disk('dokumente')->assertMissing(Dokumente::ablagepfad((string) $sha));
        }

        // Dieselbe Mail liegt noch einmal im Postfach: bekannt, nicht neu
        $this->mailMitAnhang();
        $this->assertSame(0, DB::table('eingangsmail')->count());
        $this->assertSame(1, (int) DB::table('postfach_lauf')->orderByDesc('id')->value('doppelt'));
    }

    #[Test]
    public function ein_ungepruefter_vorschlag_sperrt_nicht_ein_bestaetigter_oder_eigener_bezug_schon(): void
    {
        app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Lea', 'nachname' => 'Eingangtest'], email: 'lea@example.org');
        $this->mailMitAnhang(von: 'Lea <lea@example.org>');
        $mail = DB::table('eingangsmail')->sole();
        $this->assertSame('Absenderadresse', $mail->partner_quelle);
        $ids = [(int) $mail->dokument_id, (int) DB::table('eingangsmail_anlage')->value('dokument_id')];
        $loeschbar = fn (): array => Dokument::liste()->whereIn('dokument.id', $ids)->orderBy('dokument.id')->get()
            ->map(fn (Dokument $d): bool => $d->im_eingang_loeschbar)->values()->all();

        $this->assertSame([true, true], $loeschbar());

        Kontextpflicht::testaufbau(fn () => DB::table('eingangsmail')->where('id', $mail->id)->update(['partner_geprueft_am' => now()]));
        $this->assertSame([false, false], $loeschbar());
        Kontextpflicht::testaufbau(fn () => DB::table('eingangsmail')->where('id', $mail->id)->update(['partner_geprueft_am' => null]));

        // Denselben Bezug hat ein Mensch später selbst hergestellt: zugeordnet
        Kontextpflicht::testaufbau(fn () => DB::table('dokument_bezug')->where('dokument_id', $ids[0])->delete());
        Kontextpflicht::testaufbau(fn () => DB::table('dokument_bezug')->insert(['dokument_id' => $ids[0], 'rolle' => 'betrifft', 'partner_id' => $mail->partner_id, 'angelegt_am' => now()->addDay()]));
        $this->assertSame([false, true], $loeschbar());
        Kontextpflicht::testaufbau(fn () => DB::table('dokument_bezug')->where('dokument_id', $ids[0])->delete());

        app(Dokumente::class)->imEingangLoeschen($ids[0], 'Werbung');
        $this->assertSame(0, DB::table('dokument_bezug')->whereIn('dokument_id', $ids)->count());
    }

    #[Test]
    public function ein_verwendeter_anhang_haelt_die_mail_fest_und_die_liste_nennt_den_grund(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $this->mailMitAnhang();
        $mail = DB::table('eingangsmail')->sole();
        app(Dokumente::class)->klassifizieren((int) DB::table('eingangsmail_anlage')->value('dokument_id'), 'rechnung');

        try {
            app(Dokumente::class)->imEingangLoeschen((int) $mail->dokument_id, 'Versuch');
            $this->fail('Die Mail darf nicht gelöscht werden');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Anhang „angebot.pdf“ ist schon eingeordnet', $e->getMessage());
        }
        $this->assertSame(1, DB::table('eingangsmail')->count());

        Livewire::test(Dokumentliste::class, ['activeTab' => 'eingang'])
            ->selectTableRecords([(int) $mail->dokument_id])
            ->callAction(TestAction::make('mehrereLoeschen')->table()->bulk(), ['grund' => 'Versuch'])
            ->assertNotified('Nichts gelöscht');
    }

    #[Test]
    public function eine_weitergeleitete_mail_bleibt(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $this->mailMitAnhang();
        $mail = DB::table('eingangsmail')->sole();
        app(Weiterleitungen::class)->anlegen((int) $mail->id, 'steuer@example.org', null, null, null, (int) auth()->id());

        $this->expectExceptionMessage('schon weitergeleitet');
        app(Dokumente::class)->imEingangLoeschen((int) $mail->dokument_id, 'Versuch');
    }

    #[Test]
    public function mail_und_anhang_zusammen_markiert_werden_geloescht(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $this->mailMitAnhang();
        $ids = [(int) DB::table('eingangsmail')->value('dokument_id'), (int) DB::table('eingangsmail_anlage')->value('dokument_id')];

        Livewire::test(Dokumentliste::class, ['activeTab' => 'eingang'])
            ->selectTableRecords($ids)
            ->callAction(TestAction::make('mehrereLoeschen')->table()->bulk(), ['grund' => 'Werbung'])
            ->assertNotified('2 Dokumente gelöscht');
        $this->assertSame(0, DB::table('dokument')->whereIn('id', $ids)->count());
    }
}
