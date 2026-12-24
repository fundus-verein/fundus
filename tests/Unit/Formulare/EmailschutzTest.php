<?php

declare(strict_types=1);

namespace Tests\Unit\Formulare;

use App\Formulare\Emailschutz;
use App\Kommunikation\Textsatz;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** E-Mail-Adressen auf Impressum und Datenschutzhinweisen nicht als Klartext im HTML (27.11.2026). */
final class EmailschutzTest extends TestCase
{
    #[Test]
    public function bloesse_adresse_steht_nicht_im_klartext(): void
    {
        $html = Emailschutz::html(Textsatz::seite("Kontakt: vorstand@verein.example.org\nSchulweg 1"));

        $this->assertStringNotContainsString('vorstand@verein.example.org', $html);
        $this->assertStringContainsString('vorstand [at] verein [punkt] example [punkt] org', $html);
        $this->assertStringContainsString('data-emailschutz="'.base64_encode(strrev('vorstand@verein.example.org')).'"', $html);
        $this->assertStringContainsString('Schulweg 1', $html);
    }

    #[Test]
    public function mailto_links_werden_geschuetzt_und_behalten_ihren_text(): void
    {
        $html = Emailschutz::html(Textsatz::seite('<kasse@verein.example.org> oder [Schreiben Sie uns](mailto:info@verein.example.org)'));

        $this->assertStringNotContainsString('@', $html);
        $this->assertStringNotContainsString('mailto:', $html);
        $this->assertStringContainsString('>kasse [at] verein [punkt] example [punkt] org</span>', $html);
        $this->assertStringContainsString('data-text="1">Schreiben Sie uns</span>', $html);
    }

    #[Test]
    public function text_ohne_adresse_bleibt_unveraendert(): void
    {
        $html = Textsatz::seite("**Verein**\nSchulweg 1, [Webseite](https://verein.example.org)");

        $this->assertSame($html, Emailschutz::html($html));
    }
}
