<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Kommunikation\Nachrichten;
use App\Kommunikation\Vorlagen;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Einzelnachrichten anderer Bereiche (Fachkonzept 5.4.8), z. B. die Vorabankündigung. Daten erfunden. */
final class NachrichtenTest extends TestCase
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

    #[Test]
    public function einzelnachricht_mit_werten_des_zwecks(): void
    {
        $vorlage = app(Vorlagen::class)->anlegen('vorabankuendigung', 'email', '2026-01-01', 'Vorabankündigung', 'Lastschrift am {{faelligkeit}}',
            "{{briefanrede}},\n\nwir ziehen **{{betrag}}** von {{iban_gekuerzt}} ein.");
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Herr', 'vorname' => 'Ben', 'nachname' => 'Berg'], email: 'ben@example.org');
        $werte = ['glaeubiger_id' => 'DE98ZZZ09999999999', 'mandatsreferenz' => 'M-1', 'betrag' => '24,00 €', 'faelligkeit' => '01.06.2026', 'faelligkeit_jaehrlich' => '01.06.', 'dauerankuendigung' => '',
            'iban_gekuerzt' => 'DE89 **** 3000', 'kontoinhaber' => 'Ben Berg', 'bisherige_mandatsreferenz' => ''];

        $id = DB::transaction(function () use ($partner, $vorlage, $werte): ?int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');

            return app(Nachrichten::class)->erzeugen($partner, 'vorabankuendigung', ['email' => $vorlage], '2026-05-04', $werte);
        });

        $n = DB::table('nachricht')->where('id', $id)->first();
        $this->assertNotNull($n);
        $this->assertSame(['ben@example.org', 'Lastschrift am 01.06.2026', null], [$n->ziel, $n->betreff, $n->aussendung_id]);
        $this->assertStringContainsString('<strong>24,00 €</strong>', (string) $n->inhalt_html);
        $this->assertSame('Lastschrift am 01.06.2026', app(Nachrichten::class)->verlauf($partner)[0]->betreff);
        Filament::setCurrentPanel('verwaltung');
        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])->assertSee('Lastschrift am 01.06.2026');

        // Ohne Briefvorlage bekommt ein Brief-Empfänger keine Nachricht; fehlende Werte sind ein Programmfehler
        $ohneEmail = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Kim', 'nachname' => 'Kurz'],
            anschrift: ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim']);
        $this->assertNull(app(Nachrichten::class)->erzeugen($ohneEmail, 'vorabankuendigung', ['email' => $vorlage], '2026-05-04', $werte));
        $this->expectExceptionMessage('Werte fehlen für: betrag');
        unset($werte['betrag']);
        app(Nachrichten::class)->erzeugen($partner, 'vorabankuendigung', ['email' => $vorlage], '2026-05-04', $werte);
    }
}
