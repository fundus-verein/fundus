<?php

declare(strict_types=1);

namespace Tests\Feature\Barrierefreiheit;

use App\Formulare\Formularschutz;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Wächter für WCAG 2.1 AA auf den öffentlichen Formularen und der Portal-Anmeldung (Fachkonzept 15.4, 19). Die volle
 * Prüfung mit axe-core läuft von Hand im Browser (docs/technik/barrierefreiheit.md); dieser Test hält die Regeln fest,
 * die sich ohne Browser prüfen lassen und bei neuen Feldern am leichtesten verloren gehen: Sprache der Seite, jedes
 * Eingabefeld mit Beschriftung, Bilder mit Alternativtext, Fehler als vorgelesene Liste mit markierten Feldern.
 */
final class OeffentlicheSeitenTest extends TestCase
{
    use DatabaseTransactions;

    /** Seiten ohne Anmeldung */
    private const array SEITEN = [
        '/formulare/kontakt', '/formulare/spende', '/formulare/mitgliedsantrag', '/formulare/foerderantrag',
        '/formulare/impressum', '/formulare/datenschutz', '/portal/anmelden', '/portal/registrieren',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-05-04 10:00');
        foreach ([
            'verein.impressum' => 'Förderverein', 'verein.datenschutzhinweise' => 'Hinweise', 'formulare.kontakt_aktiv' => true,
            'formulare.spende_aktiv' => true, 'formulare.mitgliedsantrag_aktiv' => true, 'formulare.foerderantrag_aktiv' => true,
            'portal.aktiv' => true,
        ] as $schluessel => $wert) {
            DB::transaction(function () use ($schluessel, $wert): void {
                Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Test');
                app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Test', kommentar: 'Test', heute: '2020-01-01');
            });
        }
    }

    private function dokument(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new \DOMXPath($dom);
    }

    /** Anzahl Treffer eines XPath-Ausdrucks */
    private function anzahl(\DOMXPath $x, string $ausdruck, ?\DOMNode $bezug = null): int
    {
        return (int) $x->evaluate('count('.$ausdruck.')', $bezug);
    }

    /** @return list<\DOMElement> */
    private function elemente(\DOMXPath $x, string $ausdruck): array
    {
        $treffer = $x->query($ausdruck);

        return $treffer === false ? [] : array_values(array_filter(iterator_to_array($treffer), fn (\DOMNode|\DOMNameSpaceNode $k): bool => $k instanceof \DOMElement));
    }

    #[Test]
    public function felder_haben_beschriftungen_und_bilder_alternativtexte(): void
    {
        foreach (self::SEITEN as $seite) {
            $antwort = $this->get($seite);
            $antwort->assertOk();
            $x = $this->dokument((string) $antwort->getContent());
            $this->assertSame('de', $x->evaluate('string(/html/@lang)'), "{$seite}: Sprache der Seite (3.1.1)");
            $this->assertGreaterThan(0, $this->anzahl($x, '//h1'), "{$seite}: Hauptüberschrift");

            foreach ($this->elemente($x, '//input[not(@type="hidden") and not(@type="submit") and not(@type="button")] | //select | //textarea') as $feld) {
                if ($this->anzahl($x, 'ancestor::*[@aria-hidden="true"]', $feld) > 0) {
                    continue; // Spamschutz-Falle, für Menschen unsichtbar
                }
                $id = $feld->getAttribute('id');
                $beschriftet = $this->anzahl($x, 'ancestor::label', $feld) > 0
                    || ($id !== '' && $this->anzahl($x, '//label[@for="'.$id.'"]') > 0)
                    || trim($feld->getAttribute('aria-label')) !== '' || $feld->getAttribute('aria-labelledby') !== '';
                $this->assertTrue($beschriftet, "{$seite}: Feld „{$feld->getAttribute('name')}“ ohne Beschriftung (1.3.1, 4.1.2)");
            }
            foreach ($this->elemente($x, '//img') as $bild) {
                $this->assertTrue($bild->hasAttribute('alt'), "{$seite}: Bild ohne Alternativtext (1.1.1)");
            }
        }
    }

    #[Test]
    public function fehler_werden_vorgelesen_und_die_felder_markiert(): void
    {
        $stempel = Formularschutz::zeitstempel();
        $this->travel(10)->seconds();
        $antwort = $this->from('/formulare/kontakt')->followingRedirects()->post('/formulare/kontakt', [Formularschutz::ZEITFELD => $stempel]);
        $x = $this->dokument((string) $antwort->getContent());

        $this->assertSame(1, $this->anzahl($x, '//*[@id="fehlerliste" and @role="alert"]'), 'Fehlerliste wird sofort vorgelesen (4.1.3)');
        $skript = $x->evaluate('string(//*[@id="fehlerliste"]/following-sibling::script[1])');
        $this->assertStringContainsString('aria-invalid', $skript, 'Felder werden als ungültig markiert (3.3.1)');
        foreach (['vorname', 'email', 'datenschutz'] as $feld) {
            $this->assertStringContainsString('"'.$feld.'"', $skript);
        }
    }
}
