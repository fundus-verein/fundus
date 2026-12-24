<?php

declare(strict_types=1);

namespace Tests\Feature\Datenschutz;

use App\Datenschutz\Datenschutzinformation;
use App\Filament\Seiten\Verwaltung\Datenschutzinformationliste;
use App\Gruppen\Gruppen;
use App\Kommunikation\Aussendungen;
use App\Kommunikation\Vorlagen;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Nachweis, wer welche Fassung der Datenschutzhinweise bekommen hat (Fachkonzept 17.3). Alle Daten sind erfunden. */
final class DatenschutzinformationTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $schrift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        $this->schrift = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($this->schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->schrift);
    }

    private function hinweise(string $ab, string $text): void
    {
        DB::transaction(function () use ($ab, $text): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Test');
            app(Vereinsparameter::class)->festlegen(Datenschutzinformation::PARAMETER, $ab, $text, grundlage: 'Test', kommentar: 'Test', heute: $ab);
        });
    }

    private function mitglied(string $nachname, ?string $email): int
    {
        $id = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Ida', 'nachname' => $nachname],
            anschrift: ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim'], email: $email);
        app(Mitgliederverwaltung::class)->aufnehmen($id, '2020-01-01', app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Art '.$nachname, true, true));

        return $id;
    }

    /** @return list<int> */
    private function offeneIds(): array
    {
        return array_map(fn (\stdClass $z): int => $z->partner_id, app(Datenschutzinformation::class)->offen(now()->toDateString()));
    }

    #[Test]
    public function mail_mit_link_im_fuss_gilt_als_information_briefe_vermerkt_man_von_hand(): void
    {
        $info = app(Datenschutzinformation::class);
        $mitMail = $this->mitglied('Mailinfo', 'ida@example.org');
        $ohneMail = $this->mitglied('Briefinfo', null);
        $this->assertSame([], $info->offen('2026-05-04'), 'Ohne hinterlegte Hinweise gibt es nichts nachzuweisen');

        $this->hinweise('2026-01-01', 'Wir verarbeiten Ihre Daten …');
        $this->assertEqualsCanonicalizing([$mitMail, $ohneMail], array_intersect($this->offeneIds(), [$mitMail, $ohneMail]));

        // Eine Aussendung per Mail: Der Fuß trägt den Link, also ist die Person mit der Fassung vom 01.01.2026 informiert
        $vorlage = app(Vorlagen::class)->anlegen('einladung_mv', 'email', '2026-01-01', 'Einladung', 'Einladung zur MV', "{{briefanrede}},\n\nwir laden ein.");
        $gruppe = app(Gruppen::class)->anlegen('Infotest', '2020-01-01');
        app(Gruppen::class)->aufnehmen($gruppe, [$mitMail], '2020-01-01');
        app(Aussendungen::class)->freigeben(app(Aussendungen::class)->vorbereiten('einladung_mv', 'MV', ['gruppe' => $gruppe], ['email' => $vorlage], '2026-05-04', '2026-05-04'));

        $vermerk = DB::table('partner_datenschutzinformation')->where('partner_id', $mitMail)->sole();
        $this->assertSame(['2026-01-01', '2026-05-04', 'email'], [$vermerk->fassung_ab, $vermerk->informiert_am, $vermerk->weg]);
        $this->assertNotNull($vermerk->nachricht_id);
        $this->assertNotContains($mitMail, $this->offeneIds());
        $zeile = collect($info->offen('2026-05-04'))->firstWhere('partner_id', $ohneMail);
        $this->assertNotNull($zeile);
        $this->assertFalse($zeile->email, 'Der Filter „ohne E-Mail“ zeigt, wer einen Brief braucht');

        // Von Hand: Brief; ein zweiter Vermerk derselben Fassung ändert nichts
        $this->assertSame(1, $info->vermerken([$ohneMail, $mitMail], '2026-05-03', 'brief', (int) $this->schrift->id, 'Beilage zum Rundbrief'));
        $this->assertNotContains($ohneMail, $this->offeneIds());
        $this->assertSame('email', DB::table('partner_datenschutzinformation')->where('partner_id', $mitMail)->value('weg'), 'Der erste Nachweis zählt');

        // Neue Fassung: Beide stehen wieder auf der Liste, mit der alten als „zuletzt informiert“
        $this->hinweise('2026-05-04', 'Wir verarbeiten Ihre Daten, neu …');
        $zeile = collect($info->offen('2026-05-04'))->firstWhere('partner_id', $ohneMail);
        $this->assertNotNull($zeile);
        $this->assertSame(['2026-05-03', '2026-01-01', 'brief'], [$zeile->zuletzt_am, $zeile->zuletzt_fassung, $zeile->zuletzt_weg]);
        $this->assertContains($mitMail, $this->offeneIds());
    }

    #[Test]
    public function vermerk_vor_der_fassung_oder_in_der_zukunft_geht_nicht(): void
    {
        $info = app(Datenschutzinformation::class);
        $partner = $this->mitglied('Fristinfo', null);
        $this->hinweise('2026-03-01', 'Wir verarbeiten …');

        try {
            $info->vermerken([$partner], '2026-02-01', 'brief', (int) $this->schrift->id);
            $this->fail('Vor der ersten Fassung gibt es nichts zu vermerken');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('noch keine Datenschutzhinweise', $e->getMessage());
        }
        $this->expectException(\DomainException::class);
        $info->vermerken([$partner], '2026-05-05', 'brief', (int) $this->schrift->id);
    }

    #[Test]
    public function die_datenbank_verlangt_einen_vermerkenden_und_mail_nur_als_weg_email(): void
    {
        $partner = $this->mitglied('Regelinfo', null);
        Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');

        $this->expectException(QueryException::class);
        DB::table('partner_datenschutzinformation')->insert(['partner_id' => $partner, 'fassung_ab' => '2026-01-01', 'informiert_am' => '2026-01-01', 'weg' => 'brief']);
    }

    #[Test]
    public function reiter_zeigt_die_offenen_fuer_wer_mitglieder_aendern_darf(): void
    {
        $this->hinweise('2026-01-01', 'Wir verarbeiten …');
        $this->mitglied('Seiteninfo', null);
        $this->get(Datenschutzinformationliste::getUrl())->assertOk()->assertSee('Seiteninfo')->assertSee('Fassung vom 01.01.2026');
    }
}
