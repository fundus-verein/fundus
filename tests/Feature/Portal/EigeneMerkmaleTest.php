<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Merkmale\Datentyp;
use App\Merkmale\Merkmale;
use App\Merkmale\Merkmalswerte;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Freie Merkmale im Portal (Fachkonzept 15.2): Die Datenbank lässt im Portal nur eigene Werte freigegebener
 * Merkmale zu, anhand des angemeldeten Kontos. Den Weg über die Seite und den Dienst prüft MeineAngabenTest.
 */
final class EigeneMerkmaleTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $mia;

    private int $ben;

    private int $klasse;

    private int $intern;

    protected function setUp(): void
    {
        parent::setUp();
        $partner = app(Partnerverwaltung::class);
        $this->mia = $partner->personAnlegen('2020-01-01', ['vorname' => 'Mia', 'nachname' => 'Portal']);
        $this->ben = $partner->personAnlegen('2020-01-01', ['vorname' => 'Ben', 'nachname' => 'Fremd']);
        $merkmale = app(Merkmale::class);
        $this->klasse = $merkmale->anlegen('Kind in Klasse', Datentyp::Auswahl, 'person', '2020-01-01', 'mitglieder_sehen',
            'mitgliedsunterlage', ['5a', '5b', '6a'], imPortal: true);
        $this->intern = $merkmale->anlegen('Interne Notiz', Datentyp::Text, 'person', '2020-01-01', 'mitglieder_sehen', 'mitgliedsunterlage');

        // Konto von Mia, angemeldet wie im Portal
        $konto = $this->konto('Mia');
        DB::transaction(function () use ($konto): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
            DB::insert("insert into benutzer_partner (user_id, partner_id, gueltig) values (?, ?, daterange('2020-01-01', null))", [$konto->id, $this->mia]);
        });
        Kontext::benutzer($konto->id);
    }

    private function wert(int $partner, int $definition): ?string
    {
        return DB::table('merkmalswert as w')->join('merkmalswert_zustand as z', 'z.merkmalswert_id', '=', 'w.id')
            ->where('w.partner_id', $partner)->where('w.merkmalsdefinition_id', $definition)
            ->whereRaw('z.gueltig @> current_date')->value('z.wert');
    }

    #[Test]
    public function die_datenbank_laesst_im_portal_nur_eigene_und_freigegebene_werte_zu(): void
    {
        $setzen = fn (int $partner, int $definition, string $wert) => DB::transaction(fn () => Kontext::vorrang(
            Aenderungsart::Fortschreibung, Quelle::Portal, 'Test', null,
            fn () => app(Merkmalswerte::class)->setzen($partner, $definition, now()->toDateString(), $wert),
        ));

        foreach ([[$this->ben, $this->klasse, '5a', 'eigenen Angaben'], [$this->mia, $this->intern, 'x', 'nicht pflegbar']] as [$partner, $definition, $wert, $meldung]) {
            try {
                $setzen($partner, $definition, $wert);
                $this->fail('Die Datenbank hätte ablehnen müssen: '.$meldung);
            } catch (QueryException $e) {
                $this->assertStringContainsString($meldung, $e->getMessage());
            }
        }

        // Aus der Verwaltung bleibt alles wie bisher
        app(Merkmalswerte::class)->setzen($this->ben, $this->intern, now()->toDateString(), 'Notiz');
        $this->assertSame('Notiz', $this->wert($this->ben, $this->intern));
    }
}
