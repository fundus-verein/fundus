<?php

declare(strict_types=1);

namespace Tests\Feature\Zugang;

use App\Kassenbuch\Buchungen;
use App\Zugang\Recht;
use App\Zugang\RechtFehlt;
use App\Zugang\Rechtspruefung;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Audit 20.11.2026, B-06: Heikle Dienste prüfen das Recht selbst, nicht nur der Knopf in der Oberfläche.
 * Konten erfunden.
 */
final class RechtspruefungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function tearDown(): void
    {
        $this->konsole(null);
        parent::tearDown();
    }

    #[Test]
    public function angemeldet_zaehlt_das_recht_der_person(): void
    {
        $this->anmelden(Rolle::Kasse);
        Rechtspruefung::verlangen(Recht::KassenbuchBuchen, 'fehlt');
        Rechtspruefung::verlangen([Recht::BenutzerVerwalten, Recht::KassenbuchBuchen], 'fehlt');

        $this->expectException(RechtFehlt::class);
        Rechtspruefung::verlangen(Recht::BenutzerVerwalten, 'Dafür fehlt das Recht „Benutzer verwalten“.');
    }

    #[Test]
    public function ein_dienst_lehnt_ohne_recht_ab_auch_ohne_knopf(): void
    {
        // Wer nicht buchen darf, schreibt auch über den Dienst nichts fest, selbst wenn ein Knopf das Recht vergäße
        $this->anmelden(Rolle::Schriftfuehrung);

        $this->expectException(RechtFehlt::class);
        $this->expectExceptionMessage('Kassenbuch buchen');
        app(Buchungen::class)->festschreiben([1]);
    }

    #[Test]
    public function ohne_anmeldung_nur_aus_der_konsole(): void
    {
        // Befehle, Zeitplan und Warteschlange laufen ohne Anmeldung als Systemvorgang
        $this->konsole(true);
        Rechtspruefung::verlangen(Recht::KassenbuchBuchen, 'fehlt');

        // Eine Web-Anfrage ohne Anmeldung in der Verwaltung nicht, auch nicht mit Portal-Anmeldung
        $this->konsole(false);
        Auth::guard('portal')->setUser($this->konto('Portalkonto'));
        $this->expectException(RechtFehlt::class);
        Rechtspruefung::verlangen(Recht::KassenbuchBuchen, 'fehlt');
    }

    /** Stellt ein, ob Laravel glaubt, in der Konsole zu laufen (null = wieder selbst ermitteln). */
    private function konsole(?bool $ja): void
    {
        $eigenschaft = new \ReflectionProperty($this->app, 'isRunningInConsole');
        $eigenschaft->setValue($this->app, $ja);
    }
}
