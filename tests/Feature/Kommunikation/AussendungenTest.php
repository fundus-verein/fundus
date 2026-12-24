<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Filament\Seiten\PostUndDokumente\Aussendungsliste;
use App\Gruppen\Gruppen;
use App\Kommunikation\Aussendungen;
use App\Kommunikation\Vorlagen;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Aussendung: Auswahl, Vorschau nach Kanal, Freigabe mit Nachrichten als Momentaufnahme (Fachkonzept 11.3, I69). Daten erfunden. */
final class AussendungenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Aussendungen $aussendungen;

    private User $schrift;

    /** @var array{email: int, brief: int} */
    private array $vorlagen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        $this->aussendungen = app(Aussendungen::class);
        $this->schrift = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($this->schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->schrift);

        $v = app(Vorlagen::class);
        $this->vorlagen = [
            'email' => $v->anlegen('einladung_mv', 'email', '2026-01-01', 'Einladung MV', 'Einladung {{verein}}', "{{briefanrede}},\n\nwir laden **herzlich** ein."),
            'brief' => $v->anlegen('einladung_mv', 'brief', '2026-01-01', 'Einladung MV (Brief)', 'Einladung', "{{briefanrede}},\n\nwir laden ein."),
        ];
    }

    private function mitglied(string $nachname, ?string $email): int
    {
        $id = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Eva', 'nachname' => $nachname],
            anschrift: ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim'], email: $email);
        $art = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Art '.$nachname, true, true);
        app(Mitgliederverwaltung::class)->aufnehmen($id, '2020-01-01', $art);

        return $id;
    }

    /** @param  list<int>  $partner */
    private function gruppe(array $partner): int
    {
        $gruppen = app(Gruppen::class);
        $id = $gruppen->anlegen('Testkreis', '2020-01-01');
        $gruppen->aufnehmen($id, $partner, '2020-01-01');

        return $id;
    }

    #[Test]
    public function vorbereiten_zeigt_die_aufteilung_nach_kanal(): void
    {
        $mail = $this->mitglied('Mail', 'eva@example.org');
        $post = $this->mitglied('Post', null);
        $gruppe = $this->gruppe([$mail, $post]);

        $id = $this->aussendungen->vorbereiten('einladung_mv', 'MV 2026', ['gruppe' => $gruppe], $this->vorlagen, '2026-05-04', '2026-05-10');

        $this->assertSame(['email' => 1, 'brief' => 1, 'portal' => 0, 'ausgeschlossen' => 0, 'herausgenommen' => 0, 'klaerung' => 1,
            'klaerung_brief' => 1, 'klaerung_portal' => 0, 'klaerung_ohne' => 0, 'gesamt' => 2], $this->aussendungen->aufteilung($id));
        $this->assertSame('2 Empfänger: 1 E-Mail, 1 Brief (davon 1 ohne zustellbare E-Mail-Adresse)', $this->aussendungen->aufteilungKlartext($id));
        $this->assertSame('Gruppe „Testkreis“ am 04.05.2026 · 2 Empfänger', DB::table('aussendung')->where('id', $id)->value('auswahl_klartext'));

        // Ohne Briefvorlage bekommt der Brief-Empfänger nichts, und die Vorschau sagt warum
        $nurMail = $this->aussendungen->vorbereiten('einladung_mv', 'Nur Mail', ['gruppe' => $gruppe], ['email' => $this->vorlagen['email']], '2026-05-04', '2026-05-10');
        $this->assertSame('keine Brief-Vorlage in dieser Aussendung',
            DB::table('aussendung_empfaenger')->where(['aussendung_id' => $nurMail, 'partner_id' => $post])->value('ausgeschlossen'));
    }

    #[Test]
    public function freigabe_erzeugt_nachrichten_als_momentaufnahme(): void
    {
        $mail = $this->mitglied('Mail', 'eva@example.org');
        $post = $this->mitglied('Post', null);
        $id = $this->aussendungen->vorbereiten('einladung_mv', 'MV 2026', ['gruppe' => $this->gruppe([$mail, $post])], $this->vorlagen, '2026-05-04', '2026-05-10');

        // Eine spätere Fassung ändert die vorbereitete Aussendung nicht
        app(Vorlagen::class)->neueFassung($this->vorlagen['email'], '2026-05-05', 'Einladung MV', 'Neu', 'Neuer Text', 'Test');

        $this->assertSame(2, $this->aussendungen->freigeben($id));
        /** @var array<string, \stdClass> $n */
        $n = DB::table('nachricht')->where('aussendung_id', $id)->get()->keyBy('kanal')->all();
        $this->assertSame('eva@example.org', $n['email']->ziel);
        $this->assertStringStartsWith('Einladung', $n['email']->betreff, 'Fassung 1, nicht die spätere „Neu“');
        $this->assertStringNotContainsString('{{', $n['email']->betreff);
        $this->assertStringContainsString('<strong>herzlich</strong>', (string) $n['email']->inhalt_html);
        $this->assertStringStartsWith('Sehr geehrte Frau Post,', $n['brief']->inhalt_text);
        $this->assertNull($n['brief']->inhalt_html);
        $this->assertStringContainsString('Mannheim', $n['brief']->ziel);

        $this->expectExceptionMessage('bereits freigegeben');
        $this->aussendungen->freigeben($id);
    }

    #[Test]
    public function verworfen_bleibt_verworfen_und_ohne_freigabe_keine_nachricht(): void
    {
        $mail = $this->mitglied('Mail', 'eva@example.org');
        $id = $this->aussendungen->vorbereiten('einladung_mv', 'MV 2026', ['gruppe' => $this->gruppe([$mail])], $this->vorlagen, '2026-05-04', '2026-05-10');

        // Die Datenbank lässt keine Nachricht vor der Freigabe zu
        try {
            DB::transaction(fn () => DB::table('nachricht')->insert([
                'aussendung_id' => $id, 'partner_id' => $mail, 'zweck' => 'einladung_mv', 'kanal' => 'email', 'ziel' => 'x@example.org',
                'vorlage_fassung_id' => DB::table('aussendung')->where('id', $id)->value('fassung_email_id'), 'betreff' => 'X', 'inhalt_html' => 'X', 'inhalt_text' => 'X',
            ]));
            $this->fail('Nachricht vor Freigabe');
        } catch (QueryException $e) {
            $this->assertStringContainsString('erst mit der Freigabe', $e->getMessage());
        }

        $this->aussendungen->verwerfen($id, 'falsche Gruppe');
        $this->assertSame('verworfen', $this->aussendungen->liste()[0]->status);
        $this->expectExceptionMessage('bereits verworfen');
        $this->aussendungen->freigeben($id);
    }

    #[Test]
    public function falsche_vorlage_und_zweck_mit_eigenen_platzhaltern_werden_abgelehnt(): void
    {
        $gruppe = $this->gruppe([$this->mitglied('Mail', 'eva@example.org')]);
        try {
            $this->aussendungen->vorbereiten('veranstaltungseinladung', 'Fest', ['gruppe' => $gruppe], $this->vorlagen, '2026-05-04', '2026-05-10');
            $this->fail('Vorlage eines anderen Zwecks');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('gehört nicht zu diesem Zweck', $e->getMessage());
        }

        $this->expectExceptionMessage('auslöst');
        $this->aussendungen->vorbereiten('vorabankuendigung', 'Lastschrift', ['gruppe' => $gruppe], $this->vorlagen, '2026-05-04', '2026-05-10');
    }

    #[Test]
    public function oberflaeche_vorbereiten_und_freigeben(): void
    {
        $gruppe = $this->gruppe([$this->mitglied('Mail', 'eva@example.org'), $this->mitglied('Post', null)]);
        Filament::setCurrentPanel('verwaltung');
        Livewire::test(Aussendungsliste::class)
            ->callAction(TestAction::make('vorbereiten')->table(), data: [
                'zweck' => 'einladung_mv', 'titel' => 'MV 2026', 'auswahl_art' => 'gruppe', 'gruppe' => $gruppe,
                'vorlage_email' => $this->vorlagen['email'], 'vorlage_brief' => $this->vorlagen['brief'],
                'stichtag' => '2026-05-04', 'versandtag' => '2026-05-10',
            ])
            ->assertHasNoActionErrors()
            ->assertSee('2 Empfänger: 1 E-Mail, 1 Brief');

        $id = (int) DB::table('aussendung')->value('id');
        Livewire::test(Aussendungsliste::class)
            ->callAction(TestAction::make('freigeben')->table((string) $id))
            ->assertNotified('Freigegeben');
        $this->assertSame(2, DB::table('nachricht')->where('aussendung_id', $id)->count());
        Livewire::test(Aussendungsliste::class)->loadTable()->assertSee('E-Mail: 1 offen'); // Versandtag erst am 10.05.
    }

    #[Test]
    public function markierte_empfaenger_herausnehmen_und_wieder_aufnehmen_nur_vor_der_freigabe(): void
    {
        $mail = $this->mitglied('Mail', 'eva@example.org');
        $post = $this->mitglied('Post', null);
        $dritte = $this->mitglied('Dritte', 'dritte@example.org');
        $id = $this->aussendungen->vorbereiten('einladung_mv', 'MV 2026', ['gruppe' => $this->gruppe([$mail, $post, $dritte])], $this->vorlagen, '2026-05-04', '2026-05-10');

        try {
            $this->aussendungen->herausnehmen($id, [$mail], '  ');
            $this->fail('Ohne Begründung');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('begründen', $e->getMessage());
        }
        $this->assertSame(2, $this->aussendungen->herausnehmen($id, [$mail, $post], 'hat schon bezahlt'));
        $this->assertSame(0, $this->aussendungen->herausnehmen($id, [$mail], 'zweiter Grund'), 'Schon herausgenommene behalten ihren Grund');
        $this->assertSame('hat schon bezahlt', DB::table('aussendung_empfaenger')->where(['aussendung_id' => $id, 'partner_id' => $mail])->value('herausgenommen_grund'));
        $this->assertSame('3 Empfänger: 1 E-Mail, 2 herausgenommen', $this->aussendungen->aufteilungKlartext($id));
        // Wer und mit welchem Grund steht im Änderungsprotokoll
        $this->assertTrue(DB::table('aenderungsprotokoll')->where('tabelle', 'aussendung_empfaenger')->where('kommentar', 'hat schon bezahlt')->exists());

        $this->assertSame(1, $this->aussendungen->wiederAufnehmen($id, [$post]));
        $this->aussendungen->freigeben($id);
        $this->assertEqualsCanonicalizing([$post, $dritte], DB::table('nachricht')->where('aussendung_id', $id)->pluck('partner_id')->map(fn ($p): int => (int) $p)->all());

        // Nach der Freigabe nicht mehr, auch nicht an der Anwendung vorbei
        $this->expectException(\DomainException::class);
        $this->aussendungen->wiederAufnehmen($id, [$mail]);
    }

    #[Test]
    public function nach_der_freigabe_sperrt_die_datenbank_das_herausnehmen(): void
    {
        $mail = $this->mitglied('Mail', 'eva@example.org');
        $id = $this->aussendungen->vorbereiten('einladung_mv', 'MV 2026', ['gruppe' => $this->gruppe([$mail])], $this->vorlagen, '2026-05-04', '2026-05-10');
        $this->aussendungen->freigeben($id);
        $this->expectException(QueryException::class);
        DB::table('aussendung_empfaenger')->where('aussendung_id', $id)->update(['herausgenommen_grund' => 'zu spät']);
    }

    #[Test]
    public function oberflaeche_markierte_herausnehmen(): void
    {
        $mail = $this->mitglied('Mail', 'eva@example.org');
        $post = $this->mitglied('Post', null);
        $id = $this->aussendungen->vorbereiten('einladung_mv', 'MV 2026', ['gruppe' => $this->gruppe([$mail, $post])], $this->vorlagen, '2026-05-04', '2026-05-10');
        Filament::setCurrentPanel('verwaltung');
        Livewire::test(Aussendungsliste::class)
            ->callAction(TestAction::make('empfaenger')->table((string) $id), data: ['partner' => [$mail, $post], 'grund' => ''])
            ->assertNotified('Nicht möglich');
        $this->assertSame(0, DB::table('aussendung_empfaenger')->where('aussendung_id', $id)->whereNotNull('herausgenommen_grund')->count());
        Livewire::test(Aussendungsliste::class)
            ->callAction(TestAction::make('empfaenger')->table((string) $id), data: ['partner' => [$post], 'grund' => 'zieht um'])
            ->assertNotified('1 Empfänger herausgenommen');
        $this->assertSame('2 Empfänger: 1 E-Mail, 1 herausgenommen', $this->aussendungen->aufteilungKlartext($id));
        Livewire::test(Aussendungsliste::class)
            ->callAction(TestAction::make('empfaenger')->table((string) $id)->arguments(['wieder' => true]), data: ['partner' => [$post]])
            ->assertNotified('1 Empfänger wieder aufgenommen');
        $this->assertNull(DB::table('aussendung_empfaenger')->where(['aussendung_id' => $id, 'partner_id' => $post])->value('herausgenommen_grund'));
    }

    #[Test]
    public function eigener_text_gilt_nur_fuer_den_einen_empfaenger(): void
    {
        $mail = $this->mitglied('Mail', 'eva@example.org');
        $post = $this->mitglied('Post', null);
        $id = $this->aussendungen->vorbereiten('einladung_mv', 'MV 2026', ['gruppe' => $this->gruppe([$mail, $post])], $this->vorlagen, '2026-05-04', '2026-05-10');

        $this->assertStringContainsString('Sehr geehrte Frau Mail,', $this->aussendungen->entwurf($id, $mail)['text']);
        $this->aussendungen->textSetzen($id, $mail, ['betreff' => 'Nur für Sie', 'text' => '{{briefanrede}}, **bitte** kommen.']);
        $this->assertSame('Nur für Sie', $this->aussendungen->vorschau($id, $mail)['betreff']);
        $this->aussendungen->textSetzen($id, $mail, null);
        $this->assertStringStartsWith('Einladung', $this->aussendungen->vorschau($id, $mail)['betreff']);
        Filament::setCurrentPanel(Filament::getPanel('verwaltung'));
        Livewire::test(Aussendungsliste::class)
            ->callAction(TestAction::make('bearbeiten')->table((string) $id), ['partner_id' => $mail, 'betreff' => 'Nur für Sie', 'text' => 'Bitte kommen.'])
            ->assertHasNoErrors();

        $this->aussendungen->freigeben($id);
        $n = DB::table('nachricht')->where('aussendung_id', $id)->pluck('betreff', 'kanal');
        $this->assertSame(['Nur für Sie', 'Einladung'], [$n['email'], $n['brief']]);

        // Danach fest, auch in der Datenbank
        try {
            DB::transaction(fn () => DB::table('aussendung_empfaenger')->where('partner_id', $mail)->update(['eigener_betreff' => 'x', 'eigener_text' => 'x']));
            $this->fail('nach der Freigabe geändert');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        $this->expectExceptionMessage('bereits freigegeben');
        $this->aussendungen->textSetzen($id, $mail, ['betreff' => 'x', 'text' => 'x']);
    }

    #[Test]
    public function zweck_waehlt_je_versandweg_die_einzige_vorlage_vor(): void
    {
        // Veranstaltungseinladung: zwei Mailvorlagen, eine Briefvorlage (27.11.2026)
        $v = app(Vorlagen::class);
        $v->anlegen('veranstaltungseinladung', 'email', '2026-01-01', 'Sommerfest', 'Sommerfest', "{{briefanrede}},\n\nkommt!");
        $v->anlegen('veranstaltungseinladung', 'email', '2026-01-01', 'Lauf', 'Lauf', "{{briefanrede}},\n\nlauft!");
        $brief = $v->anlegen('veranstaltungseinladung', 'brief', '2026-01-01', 'Sommerfest (Brief)', 'Sommerfest', "{{briefanrede}},\n\nkommt!");

        Filament::setCurrentPanel('verwaltung');
        Livewire::test(Aussendungsliste::class)
            ->mountAction(TestAction::make('vorbereiten')->table())
            ->fillForm(['zweck' => 'einladung_mv'])
            ->assertSchemaStateSet(['vorlage_email' => $this->vorlagen['email'], 'vorlage_brief' => $this->vorlagen['brief']], 'mountedActionSchema0')
            // Bei zwei Mailvorlagen bleibt die Wahl offen, die Vorlage des vorigen Zwecks fällt weg
            ->fillForm(['zweck' => 'veranstaltungseinladung'])
            ->assertSchemaStateSet(['vorlage_email' => null, 'vorlage_brief' => $brief], 'mountedActionSchema0');
    }
}
