<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Filament\Tabelle\Zeilenmenue;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Zugang\Rolle;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Menü „⋮“ je Zeile steht als Vorlage in der Seite und wird erst beim Öffnen aufgebaut (Audit 22.12.2026, P7) */
final class ZeilenmenueTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $konto = $this->mitZweitemFaktor($this->konto('Menütest'));
        $this->aktiveRolle($konto, Rolle::Kasse);
        $this->actingAs($konto);
        app(Geschaeftsjahre::class)->anlegen(2026);
    }

    private function buchen(int $anzahl): void
    {
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2026-01-01', 'Menükonto '.$anzahl);
        $kategorie = app(Buchungskategorien::class)->mitSphaere('2026-01-01', 'Menükategorie '.$anzahl, Richtung::Einnahme, Sphaere::Ideell);
        for ($i = 1; $i <= $anzahl; $i++) {
            $umsatz = app(Kontoumsaetze::class)->erfassen($giro, '2026-03-01', "$i.00");
            app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2026-03-01', "Menü $anzahl/$i", [$umsatz], [new Buchungszeile("$i.00", $kategorie, Sphaere::Ideell)]);
        }
    }

    private function seite(): string
    {
        return Livewire::test(Buchungsliste::class)->assertOk()->html();
    }

    #[Test]
    public function menue_steht_als_vorlage_in_der_zeile(): void
    {
        $this->buchen(3);
        $html = $this->seite();

        $zeilen = substr_count($html, 'fi-ta-row ');
        $this->assertGreaterThanOrEqual(3, substr_count($html, '<template data-fu-zeilenmenue'));
        // Filament baut das Menü noch so auf, wie Zeilenmenue es erwartet: kein Eintrag steht außerhalb einer Vorlage
        $ohneVorlagen = (string) preg_replace('/<template data-fu-zeilenmenue.*?<\/template>/s', '', $html);
        $this->assertStringContainsString('Informationen ergänzen', $html);
        $this->assertStringNotContainsString('Informationen ergänzen', $ohneVorlagen, "Menüeinträge außerhalb der Vorlage bei $zeilen Zeilen");
    }

    #[Test]
    public function gruppen_ausserhalb_einer_zeile_bleiben_wie_sie_sind(): void
    {
        $gruppe = ActionGroup::make([Action::make('eins')->label('Eins')->url('/eins')]);

        $this->assertInstanceOf(Zeilenmenue::class, $gruppe);
        $this->assertStringNotContainsString('<template', $gruppe->toHtml());
    }

    #[Test]
    public function kassenbuch_fragt_je_zeile_nicht_nach(): void
    {
        $abfragen = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->seite();
            $anzahl = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $anzahl;
        };
        $this->buchen(2);
        $this->seite(); // Zwischenspeicher der Anfrage füllen
        $wenige = $abfragen();
        $this->buchen(12);

        $this->assertSame($wenige, $abfragen(), 'Mehr Zeilen brauchen nicht mehr Abfragen');
    }
}
