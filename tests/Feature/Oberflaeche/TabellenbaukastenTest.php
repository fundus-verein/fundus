<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Antraege\Antragsstatus;
use App\Filament\Seiten\BeitraegeUndLastschrift\Mahnungsliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Tabelle\Spalte;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use App\Zugang\Rolle;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Enums\Alignment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Spaltenarten des Tabellen-Baukastens (App\Filament\Tabelle\Spalte) und das Makro ->recht() */
final class TabellenbaukastenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    /** @param array<string, mixed> $zeile */
    private function text(TextColumn $spalte, array $zeile): string
    {
        $spalte->table(Table::make(new Mahnungsliste))->record(['__key' => 1, ...$zeile]);

        return (string) $spalte->formatState($spalte->getState());
    }

    #[Test]
    public function datum_geld_und_zeitraum_ende(): void
    {
        $this->assertSame('01.03.2026', $this->text(Spalte::datum('ab', 'Ab'), ['ab' => '2026-03-01']));
        $this->assertSame('1.234,56 €', $this->text(Spalte::geld('betrag', 'Betrag'), ['betrag' => '1234.56']));
        $this->assertSame('31.12.2026', $this->text(Spalte::bis('bis', 'Bis'), ['bis' => '2027-01-01']));
        $this->assertSame('offen', Spalte::bis('bis', 'Bis')->getPlaceholder());
        $this->assertSame(Alignment::End, Spalte::geld('betrag', 'Betrag')->getAlignment());
    }

    #[Test]
    public function mitgliedsnummer_folgt_dem_format_des_vereins(): void
    {
        // Vorher zeigten drei Listen die rohe Zahl (Nach Austritt, Lastschrift, Beitragsklärung)
        app(Vereinsparameter::class)->festlegen('mitgliedschaft.nummer_format', '2020-01-01', 'M-{nummer:5}', grundlage: 'Test', kommentar: 'Test', heute: '2020-01-01');

        $this->assertSame('M-00042', $this->text(Spalte::mitgliedsnummer(), ['mitgliedsnummer' => 42]));
    }

    #[Test]
    public function status_text_und_farbe_aus_dem_enum(): void
    {
        $spalte = Spalte::status('status', 'Stand', Antragsstatus::class);

        $this->assertSame('bewilligt', $this->text($spalte, ['status' => 'bewilligt']));
        $this->assertSame('success', $spalte->getColor('bewilligt'));
    }

    #[Test]
    public function status_mit_eigener_liste(): void
    {
        $spalte = Spalte::status('status', 'Stand', ['offen' => 'noch offen'], ['offen' => 'warning']);

        $this->assertSame('noch offen', $this->text($spalte, ['status' => 'offen']));
        $this->assertSame('warning', $spalte->getColor('offen'));
        $this->assertSame('gray', $spalte->getColor('anders'));
    }

    #[Test]
    public function partner_link_nur_mit_recht(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $spalte = Spalte::partner('name', 'Name')->table(Table::make(new Mahnungsliste));
        $spalte->record(['name' => 'Erika Muster', 'partner_id' => 7]);
        $this->assertSame(PartnerAnsicht::getUrl(['partner' => 7]), $spalte->getUrl());

        $this->anmelden(Rolle::Administrator);
        $this->assertFalse(Gate::allows(Recht::MitgliederSehen->value));
        $spalte = Spalte::partner('name', 'Name')->table(Table::make(new Mahnungsliste));
        $spalte->record(['name' => 'Erika Muster', 'partner_id' => 7]);
        $this->assertNull($spalte->getUrl());
    }

    /**
     * Baut eine Liste ihre Zeilen je Filter oder Reiter verschieden und vergisst dabei die Partner-ID, wird jeder Test rot,
     * der diese Ansicht zeigt (Rücklastschriften klären, 8.12.2026). Leer (kein Partner) ist erlaubt.
     */
    #[Test]
    public function partnerspalte_ohne_partner_id_in_der_zeile_ist_ein_fehler(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $spalte = Spalte::partner('name', 'Name')->table(Table::make(new Mahnungsliste));
        $spalte->record(['name' => 'Erika Muster', 'partner_id' => null]);
        $this->assertNull($spalte->getUrl());

        $spalte = Spalte::partner('name', 'Name')->table(Table::make(new Mahnungsliste));
        $spalte->record(['name' => 'Erika Muster']);
        $this->expectExceptionMessage('Partnerspalte „name“ ohne „partner_id“');
        $spalte->getUrl();
    }

    #[Test]
    public function makro_recht_graut_aus_und_nennt_das_recht(): void
    {
        $this->anmelden(Rolle::Administrator);
        $knopf = Action::make('x')->recht(Recht::MitgliederSehen);
        $this->assertTrue($knopf->isDisabled());
        $hinweis = $knopf->getTooltip();
        $this->assertIsString($hinweis);
        $this->assertStringContainsString('Dafür fehlt dir das Recht', $hinweis);

        $this->anmelden(Rolle::Mitgliederverwaltung);
        $this->assertFalse(Action::make('x')->recht(Recht::MitgliederSehen)->isDisabled());
        $this->assertNull(Action::make('x')->recht(Recht::MitgliederSehen)->getTooltip());
        $this->assertSame('Ändern', Action::make('x')->recht(Recht::MitgliederSehen, sonst: 'Ändern')->getTooltip());
    }

    #[Test]
    public function zahlen_in_der_seitenleiste_mit_deutschem_tausenderpunkt(): void
    {
        // Filament zählt „von 1.005 Ergebnissen“ mit Laravel Number (AppServiceProvider)
        $this->assertSame('1.005', Number::format(1005));
    }

    #[Test]
    public function zweizeilig_zeigt_die_untere_spalte_in_der_zelle_der_oberen(): void
    {
        // 24.11.2026: zwei Angaben übereinander, damit breite Listen auf 1280 px passen
        [$oben, $unten] = Spalte::zweizeilig(Spalte::datum('tag', 'Tag'), Spalte::kurz('konto', 'Konto'));
        $tabelle = Table::make(new Mahnungsliste)->columns([$oben, $unten]);
        $oben->table($tabelle)->record(['__key' => 1, 'tag' => '2027-03-31', 'konto' => 'Girokonto Sparkasse']);

        $beschreibung = $oben->getDescriptionBelow();
        $html = $beschreibung instanceof Htmlable ? $beschreibung->toHtml() : (string) $beschreibung;
        $this->assertStringContainsString('fu-untere-zeile', $html);
        $this->assertStringContainsString('Girokonto Sparkasse', $html);
        $this->assertStringNotContainsString('<div', $html, 'Filament setzt die Beschreibung in ein <p>');
        $this->assertSame($unten, Spalte::untenVon($oben));
        $this->assertTrue(Spalte::istUnten($unten));
        $this->assertFalse(Spalte::istUnten($oben));
        // Die untere bleibt Spalte der Tabelle (Suche, Sortierung, Trichter), ihre eigene Zelle ist ausgeblendet
        $this->assertStringContainsString('fu-unten-spalte', $unten->getExtraCellAttributeBag()->get('class'));
        $this->assertFalse($unten->isToggleable());
    }

    #[Test]
    public function zweizeilig_erlaubt_nur_festgelegte_paare(): void
    {
        // Ein Betrag gehört nie in die kleine zweite Zeile (Spalte::PAARE)
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('darf nicht unter');
        Spalte::zweizeilig(Spalte::datum('tag', 'Tag'), Spalte::geld('betrag', 'Betrag'));
    }

    #[Test]
    public function kurzer_text_hat_eine_hoechstbreite_und_den_ganzen_text_im_tooltip(): void
    {
        $spalte = Spalte::kurz('text', 'Text', '12rem');
        $spalte->table(Table::make(new Mahnungsliste))->record(['__key' => 1, 'text' => str_repeat('Langer Text ', 5)]);

        $this->assertStringContainsString('fu-hoechstbreite', $spalte->getExtraCellAttributeBag()->get('class'));
        $this->assertStringContainsString('12rem', $spalte->getExtraCellAttributeBag()->get('style'));
        $this->assertSame(trim(str_repeat('Langer Text ', 5)), trim((string) $spalte->formatState($spalte->getState())));
        $this->assertNotNull($spalte->getTooltip($spalte->getState()));
        $spalte->record(['__key' => 2, 'text' => 'kurz']);
        $this->assertNull($spalte->getTooltip($spalte->getState()));
    }
}
