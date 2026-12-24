<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\Anzeige;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Einheitliche Formate für Datum, Zeitraum-Ende und Geld (App\Support\Anzeige, Tabellen-Baukasten) */
final class AnzeigeTest extends TestCase
{
    #[Test]
    public function datum_aus_text_und_objekt(): void
    {
        $this->assertSame('20.11.2026', Anzeige::datum('2026-11-20'));
        $this->assertSame('20.11.2026', Anzeige::datum('2026-11-20 23:15:00'));
        $this->assertSame('20.11.2026', Anzeige::datum(CarbonImmutable::parse('2026-11-20')));
        $this->assertSame('19.11.2026', Anzeige::datum('2026-11-20', -1));
        $this->assertSame('–', Anzeige::datum(null));
        $this->assertSame('–', Anzeige::datum(''));
    }

    #[Test]
    public function ende_eines_halboffenen_zeitraums_ist_der_letzte_tag(): void
    {
        // [ab, bis): in der Datenbank der erste Tag danach (E-01)
        $this->assertSame('31.12.2026', Anzeige::bis('2027-01-01'));
        $this->assertSame('offen', Anzeige::bis(null));
        $this->assertSame('–', Anzeige::bis(null, '–'));
    }

    #[Test]
    public function zeitpunkt_mit_uhrzeit_in_der_zeitzone_der_anwendung(): void
    {
        config(['app.timezone' => 'Europe/Berlin']);
        date_default_timezone_set('Europe/Berlin');

        $this->assertSame('20.11.2026 10:34', Anzeige::zeitpunkt('2026-11-20 09:34:00+00'));
        $this->assertSame('–', Anzeige::zeitpunkt(null));
    }

    #[Test]
    public function euro_deutsch_mit_tausenderpunkt(): void
    {
        $this->assertSame('1.234,50 €', Anzeige::euro('1234.5'));
        $this->assertSame('-22,13 €', Anzeige::euro(-22.13));
        $this->assertSame('0,00 €', Anzeige::euro(0));
        $this->assertSame('–', Anzeige::euro(null));
        // Die früheren Kopien mit intdiv und % zeigten hier „-1,-50 €“ (Analyse 20.11.2026)
        $this->assertSame('-1,50 €', Anzeige::euro('-1.50'));
        $this->assertSame('-0,05 €', Anzeige::euro('-0.05'));
    }
}
