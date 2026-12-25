<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Filament\Reitergruppe;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragssatzliste;
use App\Filament\Seiten\BeitraegeUndLastschrift\Mahnstufenliste;
use App\Filament\Seiten\Kassenbuch\Aufteilungsschluesselliste;
use App\Filament\Seiten\Kassenbuch\Belegartenliste;
use App\Filament\Seiten\Kassenbuch\Geldkontenliste;
use App\Filament\Seiten\Kassenbuch\Kategorienliste;
use App\Filament\Seiten\Mitglieder\Merkmalsliste;
use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Filament\Seiten\Mitglieder\Mitgliedsartenliste;
use App\Filament\Seiten\Mitglieder\Partnerrollenliste;
use App\Filament\Seiten\PostUndDokumente\AutomatischeNachrichten;
use App\Filament\Seiten\PostUndDokumente\Dokumentklassenliste;
use App\Filament\Seiten\PostUndDokumente\Portaldateiliste;
use App\Filament\Seiten\PostUndDokumente\Vorlagenliste;
use App\Filament\Seiten\Rechnungen\Leistungsartenliste;
use App\Filament\Seiten\Rechnungen\Leistungsvereinbarungsliste;
use App\Filament\Seiten\Spenden\Bescheidliste;
use App\Filament\Seiten\Verwaltung\Abnahme;
use App\Filament\Seiten\Verwaltung\Benutzer;
use App\Filament\Seiten\Verwaltung\Betroffenenanfragenliste;
use App\Filament\Seiten\Verwaltung\Datenschutzinformationliste;
use App\Filament\Seiten\Verwaltung\Datenschutzvorfallliste;
use App\Filament\Seiten\Verwaltung\Einrichtung;
use App\Filament\Seiten\Verwaltung\Einrichtungsassistent;
use App\Filament\Seiten\Verwaltung\Loeschliste;
use App\Filament\Seiten\Verwaltung\LoeschlisteAblage;
use App\Filament\Seiten\Verwaltung\LoeschlisteDokumente;
use App\Filament\Seiten\Verwaltung\Rechte;
use App\Filament\Seiten\Verwaltung\Rollen;
use App\Filament\Seiten\Verwaltung\Schnittstellenliste;
use App\Filament\Seiten\Verwaltung\Zugriffsprotokoll;
use App\Filament\Seiten\Vorstand\Foerderstufenliste;
use App\Filament\Seiten\Vorstand\Formularfassungsliste;
use App\Filament\Seiten\Vorstand\Gremienliste;
use App\Filament\Seiten\Vorstand\Stimmberechtigtenliste;
use App\Zugang\Rolle;
use Filament\Clusters\Cluster;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Reiterleiste der Bereiche (Backlog „Navigation aufräumen“, 24.11.2026): Seiten, die nur Einstellungen
 * pflegen, stehen im Zahnrad-Menü ganz rechts (seit 26.11.2026), die Arbeitsreiter links (App\Filament\Reitergruppe).
 */
final class ReiterleisteTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    /** Die abgestimmte Liste; eine neue Einstellungsseite gehört hier und im Handbuch (Grundlagen › Navigation) dazu. */
    private const EINSTELLUNGEN = [
        Stimmberechtigtenliste::class,
        Formularfassungsliste::class,
        Vorlagenliste::class,
        AutomatischeNachrichten::class,
        Dokumentklassenliste::class,
        Portaldateiliste::class,
        Mitgliedsartenliste::class,
        Merkmalsliste::class,
        Partnerrollenliste::class,
        Beitragssatzliste::class,
        Mahnstufenliste::class,
        Leistungsartenliste::class,
        Leistungsvereinbarungsliste::class,
        Geldkontenliste::class,
        Kategorienliste::class,
        Aufteilungsschluesselliste::class,
        Belegartenliste::class,
        Bescheidliste::class,
        Gremienliste::class,
        Foerderstufenliste::class,
        Einrichtungsassistent::class,
        Abnahme::class,
    ];

    /** Menü „Zugang“ in Verwaltung (26.11.2026) */
    private const ZUGANG = [Benutzer::class, Rollen::class, Rechte::class, Schnittstellenliste::class];

    /** Prüfsumme der Filament-Vorlage, nach der resources/views/vendor/…/sub-navigation/tabs.blade.php gebaut ist */
    private const TABS_VORLAGE_SHA256 = 'f998a6280e181d0ee6accc04f0d9b96c4d00560a4d16310a27e3650dcd659219';

    /** Menü „Datenschutz“ in Verwaltung (25.11.2026) */
    private const DATENSCHUTZ = [Loeschliste::class, LoeschlisteDokumente::class, LoeschlisteAblage::class, Betroffenenanfragenliste::class, Datenschutzinformationliste::class, Datenschutzvorfallliste::class, Zugriffsprotokoll::class];

    #[Test]
    public function genau_die_einstellungsseiten_stehen_im_menue_einstellungen(): void
    {
        $seiten = array_filter(
            Filament::getPanel('verwaltung')?->getPages() ?? [],
            fn (string $s): bool => ! is_subclass_of($s, Cluster::class) && is_subclass_of($s, Page::class),
        );

        $imMenue = array_values(array_filter($seiten, fn (string $s): bool => $s::getNavigationGroup() === Reitergruppe::Einstellungen));

        sort($imMenue);
        $erwartet = self::EINSTELLUNGEN;
        sort($erwartet);
        $this->assertSame($erwartet, $imMenue);

        // Andere Gruppen gibt es in den Reiterleisten nicht: jede Gruppe wird ein Menü-Reiter rechts
        foreach ($seiten as $seite) {
            $gruppe = $seite::getNavigationGroup();
            $this->assertTrue($gruppe === null || $gruppe === Reitergruppe::Einstellungen
                || in_array($seite, self::DATENSCHUTZ, true) && $gruppe === Reitergruppe::Datenschutz
                || in_array($seite, self::ZUGANG, true) && $gruppe === Reitergruppe::Zugang, "Unerwartete Reitergruppe an $seite");
        }
    }

    #[Test]
    public function arbeitsreiter_stehen_vor_dem_menue_einstellungen(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);

        $this->get(Mitgliederliste::getUrl(panel: 'verwaltung'))
            ->assertOk()
            ->assertSeeInOrder(['Partner', 'Gruppen', 'Nach Austritt', 'Stammdatenpflege', 'fu-zahnrad', 'Einstellungen', 'Listen im Bereich Mitglieder', 'Mitgliedsarten', 'Merkmale', 'Alle Einstellungen des Vereins']);
    }

    #[Test]
    public function das_zahnrad_ersetzt_den_menue_reiter_einstellungen(): void
    {
        $this->anmelden(Rolle::Vorsitz);

        $html = $this->get(Mitgliederliste::getUrl(panel: 'verwaltung'))->assertOk()->getContent();
        // Ein Zahnrad in der Leiste und eins für das Handy, kein Menü-Reiter „Einstellungen“ mehr und kein Zahnrad in der Aktionsleiste
        $this->assertSame(2, substr_count((string) $html, 'class="fu-zahnrad"'));
        $this->assertStringNotContainsString('fi-einstellungsknopf', (string) $html);
        $this->assertStringContainsString('Werte für diese Seite', (string) $html);

        // Verwaltung: Benutzer, Rollen, Rechte im Menü „Zugang“, nicht im Zahnrad
        $this->get(Rollen::getUrl(panel: 'verwaltung'))->assertOk()
            ->assertSeeInOrder(['Zugang', 'Benutzer', 'Rollen', 'Rechte', 'fu-zahnrad']);
    }

    #[Test]
    public function automatische_nachrichten_gibt_es_nur_im_zahnrad(): void
    {
        $this->anmelden(Rolle::Vorsitz);
        Filament::getPanel('verwaltung')?->boot();

        // Kein zweiter Weg über einen Knopf auf der Seite Vorlagen (26.11.2026)
        Livewire::test(Vorlagenliste::class)->assertActionDoesNotExist('automatik');
        $this->assertSame(Reitergruppe::Einstellungen, AutomatischeNachrichten::getNavigationGroup());
    }

    #[Test]
    public function die_eigene_reiterleiste_passt_zur_filament_vorlage(): void
    {
        // Ändert ein Filament-Update die Vorlage, die Abweichungen („Fundus:“) in die neue Fassung übernehmen und die Prüfsumme anpassen
        $this->assertSame(self::TABS_VORLAGE_SHA256, hash_file('sha256', base_path('vendor/filament/filament/resources/views/components/page/sub-navigation/tabs.blade.php')));
    }

    #[Test]
    public function verwaltung_fuehrt_im_normalbetrieb_direkt_zur_einrichtung(): void
    {
        $this->anmelden(Rolle::Vorsitz);

        $this->assertSame(Einrichtung::getUrl(panel: 'verwaltung'), $this->get('/verwaltung/verwaltung')->assertRedirect()->headers->get('Location'));
    }
}
