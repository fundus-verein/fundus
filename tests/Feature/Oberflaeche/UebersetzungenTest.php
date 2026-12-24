<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Keine rohen Übersetzungsschlüssel in der Oberfläche („passwords.sent“, 19.11.2026).
 *
 * Fundus hat Deutsch als einzige Sprache und auch als Rückfallsprache (config/app.php). Fehlt ein deutscher Text,
 * zeigt Laravel deshalb den Schlüssel selbst. Der Test nimmt jeden englischen Text von Laravel und den
 * Filament-Paketen als Liste der Schlüssel, die es geben kann, und verlangt für jeden einen deutschen Text,
 * aus dem Paket oder aus `lang/`. Kommt mit einem Update ein neuer Schlüssel hinzu, wird der Test rot.
 */
final class UebersetzungenTest extends TestCase
{
    /** Platzhalter aus Laravels Vorlage, kein echter Text */
    private const array AUSGENOMMEN = ['validation.custom.attribute-name.rule-name'];

    #[Test]
    public function alle_texte_von_laravel_gibt_es_auf_deutsch(): void
    {
        $verzeichnis = base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en');
        $fehlend = [];
        foreach (glob($verzeichnis.'/*.php') ?: [] as $datei) {
            $gruppe = basename($datei, '.php');
            foreach ($this->schluessel(require $datei) as $schluessel) {
                $fehlend = [...$fehlend, ...$this->fehlt("{$gruppe}.{$schluessel}")];
            }
        }

        $this->assertSame([], $fehlend, 'Ohne deutschen Text (lang/de/…): '.implode(', ', $fehlend));
    }

    #[Test]
    public function alle_texte_der_filament_pakete_gibt_es_auf_deutsch(): void
    {
        $loader = $this->translator()->getLoader();
        $this->assertInstanceOf(FileLoader::class, $loader);
        $fehlend = [];
        foreach ($loader->namespaces() as $namensraum => $pfad) {
            $englisch = $pfad.'/en';
            if (! is_dir($englisch)) {
                continue;
            }
            $dateien = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($englisch, \FilesystemIterator::SKIP_DOTS));
            foreach ($dateien as $datei) {
                if (! $datei instanceof \SplFileInfo || $datei->getExtension() !== 'php') {
                    continue;
                }
                $gruppe = substr($datei->getPathname(), strlen($englisch) + 1, -4);
                foreach ($this->schluessel(require $datei->getPathname()) as $schluessel) {
                    $fehlend = [...$fehlend, ...$this->fehlt("{$namensraum}::{$gruppe}.{$schluessel}")];
                }
            }
        }

        $this->assertSame([], $fehlend, 'Ohne deutschen Text (lang/vendor/<paket>/de/…): '.implode(', ', $fehlend));
    }

    /** Die Verwaltung duzt überall (22.12.2026), auch in den Texten, die Filament mitbringt. Portal und Formulare nutzen sie nicht. */
    #[Test]
    public function die_texte_der_filament_pakete_duzen(): void
    {
        $loader = $this->translator()->getLoader();
        $this->assertInstanceOf(FileLoader::class, $loader);
        $siezt = [];
        foreach ($loader->namespaces() as $namensraum => $pfad) {
            if (! str_starts_with($namensraum, 'filament') || ! is_dir($pfad.'/de')) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($pfad.'/de', \FilesystemIterator::SKIP_DOTS)) as $datei) {
                if (! $datei instanceof \SplFileInfo || $datei->getExtension() !== 'php') {
                    continue;
                }
                $gruppe = substr($datei->getPathname(), strlen($pfad.'/de') + 1, -4);
                foreach ($this->schluessel(require $datei->getPathname()) as $schluessel) {
                    $text = $this->translator()->get("{$namensraum}::{$gruppe}.{$schluessel}", [], 'de');
                    // „… auf. Sie erscheinen“ meint die Codes davor; nur am Textanfang oder mitten im Satz ist „Sie“ eine Anrede
                    if (is_string($text) && preg_match('/\bIh(?:nen|re?[nmrs]?)\b|(?<=[\p{L},] )Sie\b|^Sie\b/u', $text) === 1) {
                        $siezt[] = "{$namensraum}::{$gruppe}.{$schluessel}: {$text}";
                    }
                }
            }
        }

        $this->assertSame([], $siezt, 'In lang/vendor/<paket>/de/… auf „du“ umstellen.');
    }

    /** @return list<string> */
    private function fehlt(string $schluessel): array
    {
        if (in_array($schluessel, self::AUSGENOMMEN, true) || $this->translator()->hasForLocale($schluessel, 'de')) {
            return [];
        }

        return [$schluessel];
    }

    /**
     * Schlüssel in Punktschreibweise, nur Blätter („password.mixed“).
     *
     * @param  array<mixed>  $texte
     * @return list<string>
     */
    private function schluessel(array $texte, string $praefix = ''): array
    {
        $ergebnis = [];
        foreach ($texte as $k => $v) {
            $ergebnis = is_array($v)
                ? [...$ergebnis, ...$this->schluessel($v, $praefix.$k.'.')]
                : [...$ergebnis, $praefix.$k];
        }

        return $ergebnis;
    }

    private function translator(): Translator
    {
        $t = app('translator');
        $this->assertInstanceOf(Translator::class, $t);

        return $t;
    }
}
