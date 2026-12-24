<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Freigaben\Freigabeaktion;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Jeder Vereinsparameter wirkt irgendwo (Code-Scan 19.11.2026). Ein Schalter in
 * der Einrichtung, den kein Code liest, führt den Verein in die Irre. Wer einen Parameter vorab anlegt, trägt ihn
 * hier ein und sagt es in seiner Erklärung („Noch ohne Wirkung“).
 */
final class KatalogWirkungTest extends TestCase
{
    /** Parameter, deren Modul noch fehlt, mit Grund */
    private const array NOCH_OHNE_WIRKUNG = [
        'kassenbuch.ehrenamtspauschale' => 'Art „Ehrenamtspauschale“ im Auslagenantrag (Fachkonzept 10.13) noch nicht gebaut, Pilot aus',
    ];

    /** Parameter, deren Funktion entfallen ist; der Schlüssel bleibt, weil der Katalog nie löscht (KatalogAbgleich) */
    private const array NICHT_MEHR_WIRKSAM = [
        'dokumente.stapel_trenner_entfernen' => 'keine QR-Trennblätter mehr (24.11.2026)',
        'mitglieder.dubletten_empfindlichkeit' => 'abgelöst durch die Vergleichsschärfe in Prozent (mitglieder.dubletten_schaerfe, 2.12.2026)',
        'adresspruefung.gebiet' => 'eigenes Adressverzeichnis bundesweit, Vorschläge nach Nähe zur Vereins-PLZ (E-55, 30.11.2026)',
    ];

    #[Test]
    public function jeder_parameter_wird_gelesen_oder_ist_als_noch_ohne_wirkung_gekennzeichnet(): void
    {
        $basis = dirname(__DIR__, 2);
        /** @var array{parameter: list<array{schluessel: string, erklaerung: string}>} $katalog */
        $katalog = json_decode((string) file_get_contents($basis.'/resources/katalog/vereinsparameter.json'), true, flags: JSON_THROW_ON_ERROR);

        $code = '';
        foreach ((new Finder)->files()->in([$basis.'/app', $basis.'/resources/views', $basis.'/routes'])->name(['*.php']) as $datei) {
            $code .= $datei->getContents();
        }
        $ueberFreigaben = array_map(fn (Freigabeaktion $a): string => $a->parameter(), Freigabeaktion::cases());

        foreach ($katalog['parameter'] as $p) {
            $k = $p['schluessel'];
            if (isset(self::NOCH_OHNE_WIRKUNG[$k])) {
                $this->assertStringNotContainsString("'{$k}'", $code, "{$k} wird inzwischen gelesen: aus NOCH_OHNE_WIRKUNG streichen und die Erklärung anpassen.");
                $this->assertStringContainsString('Noch ohne Wirkung', $p['erklaerung'], "{$k}: Die Erklärung muss sagen, dass der Parameter noch nicht wirkt.");

                continue;
            }
            if (isset(self::NICHT_MEHR_WIRKSAM[$k])) {
                $this->assertStringNotContainsString("'{$k}'", $code, "{$k} wird wieder gelesen: aus NICHT_MEHR_WIRKSAM streichen und die Erklärung anpassen.");
                $this->assertStringContainsString('Ohne Wirkung seit', $p['erklaerung'], "{$k}: Die Erklärung muss sagen, seit wann der Parameter nicht mehr wirkt.");

                continue;
            }
            $this->assertTrue(
                str_contains($code, "'{$k}'") || in_array($k, $ueberFreigaben, true),
                "Vereinsparameter {$k} wird nirgends gelesen. Lesen (Vereinsparameter::wert) oder in NOCH_OHNE_WIRKUNG eintragen.",
            );
        }
    }

    /**
     * Umgekehrt: Jeder Schlüssel, den der Code mit wert('…') liest, steht im Katalog (Analyse 20.11.2026). Ein Tippfehler
     * fiele sonst erst zur Laufzeit auf, und dort meist als „Unbekannter Parameter“ mitten in einem Lauf.
     */
    #[Test]
    public function jeder_gelesene_schluessel_steht_im_katalog(): void
    {
        $basis = dirname(__DIR__, 2);
        /** @var array{parameter: list<array{schluessel: string}>} $katalog */
        $katalog = json_decode((string) file_get_contents($basis.'/resources/katalog/vereinsparameter.json'), true, flags: JSON_THROW_ON_ERROR);
        $bekannt = array_column($katalog['parameter'], 'schluessel');

        $gelesen = [];
        foreach ((new Finder)->files()->in([$basis.'/app', $basis.'/resources/views', $basis.'/routes', $basis.'/database/seeders'])->name(['*.php']) as $datei) {
            // Parameter-Schlüssel haben immer einen Bereich mit Punkt, z. B. „verein.name“; wert('art') u. Ä. sind etwas anderes
            preg_match_all("/->wert\\('([a-z_]+\\.[a-z_.]+)'/", $datei->getContents(), $treffer);
            foreach ($treffer[1] as $schluessel) {
                $gelesen[$schluessel][] = $datei->getRelativePathname();
            }
        }

        $this->assertNotEmpty($gelesen);
        foreach ($gelesen as $schluessel => $dateien) {
            $this->assertContains($schluessel, $bekannt, "{$schluessel} (gelesen in ".implode(', ', array_unique($dateien)).') fehlt in resources/katalog/vereinsparameter.json.');
        }
    }
}
