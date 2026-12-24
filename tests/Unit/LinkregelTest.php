<?php

declare(strict_types=1);

namespace Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Eine Regel für Sprünge (Verknüpfungen V11, 6.12.2026; Handbuch „Grundlagen › Links“):
 *
 * - Partner öffnet sich in der Seitenleiste, die Liste oder das Fenster bleibt stehen.
 * - Buchung, Beleg, Dokument und Kontoumsatz öffnen sich im Fenster über der Seite.
 * - Ein Arbeitsbereich (Lauf, Akte, gefilterte Liste) ist ein Seitenwechsel; die Zurück-Taste führt zurück.
 * - Einen neuen Tab öffnet nur, wer Strg oder die mittlere Maustaste nimmt. Ausnahmen sind Druckansichten
 *   und Dateien sowie die unten genannten Stellen mit Grund.
 *
 * Der Test liest den Quelltext unter app/ und resources/views/ und meldet neue Tabs ohne Grund und Partnerlinks
 * mit target="_blank".
 */
final class LinkregelTest extends TestCase
{
    /** @var array<string, string> Datei => Grund, warum dort ein neuer Tab aufgeht */
    private const array NEUER_TAB = [
        'app/Filament/Seiten/Kassenbuch/Kontoabgleichliste.php' => 'Zählprotokoll ist eine Druckansicht',
        'app/Filament/Seiten/Vereinsleben/Bestandsbestaetigungsliste.php' => 'Bestandsliste ist eine Druckansicht',
        'app/Filament/Seiten/BeitraegeUndLastschrift/Beitragslaufseite.php' => 'Einstellungen ändern mitten im Ablauf, der Lauf bleibt offen; Partner gehen in die Seitenleiste',
        'app/Filament/Seiten/Kassenbuch/Auszugsvorschau.php' => 'Geldkonto einrichten, während der Auszug im Fenster wartet',
        'app/Filament/Seiten/PostUndDokumente/Stapelpruefung.php' => 'PDF-Datei',
        'app/Filament/Seiten/Mitglieder/Aufnahmedialog.php' => 'Scan der Beitrittserklärung (Datei)',
        'app/Filament/Handbuchhilfe.php' => 'Handbuch-Links aus dem Seitenpanel',
        'resources/views/filament/teile/handbuchhilfe.blade.php' => 'Handbuch in eigenem Fenster',
        'resources/views/filament/teile/version.blade.php' => 'Quellcode auf GitHub (fremde Seite)',
        'resources/views/filament/teile/beitragslauf-pruefpunkte.blade.php' => 'Klärungsliste neben dem offenen Beitragslauf',
        'resources/views/filament/seiten/buchung-ansicht.blade.php' => 'Datei herunterladen',
        'resources/views/filament/seiten/dokument-ansicht.blade.php' => 'Datei, die der Browser nicht anzeigt',
    ];

    #[Test]
    public function neuer_tab_nur_mit_grund(): void
    {
        $treffer = [];
        foreach ($this->dateien() as $datei => $text) {
            if (str_starts_with($datei, 'resources/views/portal/') || str_starts_with($datei, 'resources/views/formulare/')) {
                continue; // Öffentliche Formulare: Satzung und Datenschutz neben dem halb ausgefüllten Formular
            }
            if (preg_match('/openUrlInNewTab\(|target="_blank"/', $text) === 1 && ! isset(self::NEUER_TAB[$datei])) {
                $treffer[] = $datei;
            }
        }

        $this->assertSame([], $treffer, "Neuer Tab ohne Grund. Partner gehen in die Seitenleiste, Buchungen und Dokumente ins Fenster über der Seite.\n"
            .'Ist ein neuer Tab hier wirklich nötig (Druckansicht, Datei), die Datei mit Grund in LinkregelTest::NEUER_TAB eintragen.');
    }

    #[Test]
    public function partnerlinks_nie_im_neuen_tab(): void
    {
        $treffer = [];
        foreach ($this->dateien() as $datei => $text) {
            foreach (explode("\n", $text) as $nr => $zeile) {
                if (preg_match('/PartnerAnsicht::getUrl|Querverweise::partner\(/', $zeile) === 1 && preg_match('/target="_blank"|openUrlInNewTab\(\)/', $zeile) === 1) {
                    $treffer[] = $datei.':'.($nr + 1);
                }
            }
        }

        $this->assertSame([], $treffer, 'Partnerlinks öffnen die Seitenleiste, nicht einen neuen Tab (Linkregel V11).');
    }

    /**
     * Namensspalten verlinken über Spalte::partner (Vereinheitlichen V15 B5): Sie prüft das Recht, öffnet die
     * Seitenleiste und kürzt lange Namen. Eine Spalte „name“ als nackte TextColumn war meist ein vergessener Link.
     */
    #[Test]
    public function namensspalten_ueber_spalte_partner(): void
    {
        $treffer = [];
        foreach ($this->dateien() as $datei => $text) {
            foreach (explode("\n", $text) as $nr => $zeile) {
                if (preg_match("/TextColumn::make\\('(name|person|partner|partner_name)'\\)/", $zeile) === 1) {
                    $treffer[] = $datei.':'.($nr + 1).': '.trim($zeile);
                }
            }
        }

        $this->assertSame([], $treffer, "Namensspalten über Spalte::partner (oder Spalte::text, wenn es keinen Partner gibt):\n".implode("\n", $treffer));
    }

    /**
     * Ein Partnerlink an einer gewöhnlichen Spalte (TextColumn, Spalte::text …) umgeht die Prüfungen von Spalte::partner:
     * Recht, Kürzen und die Meldung, wenn die Partner-ID in den Zeilen einer Ansicht fehlt (8.12.2026).
     */
    #[Test]
    public function partnerlinks_an_spalten_nur_ueber_spalte_partner(): void
    {
        $treffer = [];
        foreach ($this->dateien() as $datei => $text) {
            foreach (explode("\n", $text) as $nr => $zeile) {
                if (preg_match('/(TextColumn::make|Spalte::(text|kurz))\(/', $zeile) === 1 && preg_match('/PartnerAnsicht::getUrl|Querverweise::partner\(/', $zeile) === 1) {
                    $treffer[] = $datei.':'.($nr + 1).': '.trim($zeile);
                }
            }
        }

        $this->assertSame([], $treffer, "Partnerlinks an Spalten über Spalte::partner(name, label, id):\n".implode("\n", $treffer));
    }

    #[Test]
    public function die_ausnahmen_gibt_es_noch(): void
    {
        $dateien = $this->dateien();
        foreach (array_keys(self::NEUER_TAB) as $datei) {
            $this->assertArrayHasKey($datei, $dateien, "{$datei} gibt es nicht mehr: aus LinkregelTest::NEUER_TAB streichen.");
            $this->assertMatchesRegularExpression('/openUrlInNewTab\(|target="_blank"/', $dateien[$datei], "{$datei} öffnet keinen neuen Tab mehr: aus LinkregelTest::NEUER_TAB streichen.");
        }
    }

    /** @return array<string, string> Pfad ab Projektwurzel => Inhalt */
    private function dateien(): array
    {
        $wurzel = dirname(__DIR__, 2);
        $dateien = [];
        foreach (['app', 'resources/views'] as $ordner) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($wurzel.'/'.$ordner, FilesystemIterator::SKIP_DOTS));
            /** @var SplFileInfo $datei */
            foreach ($iterator as $datei) {
                if ($datei->isFile() && str_ends_with($datei->getFilename(), '.php')) {
                    $dateien[substr($datei->getPathname(), strlen($wurzel) + 1)] = (string) file_get_contents($datei->getPathname());
                }
            }
        }

        return $dateien;
    }
}
