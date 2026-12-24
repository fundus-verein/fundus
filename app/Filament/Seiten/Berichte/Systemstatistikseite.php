<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Berichte;

use App\Berichte\Bericht;
use App\Betrieb\Systemstatistik;
use App\Filament\Bereiche\Berichte;
use App\Filament\Seiten\Verwaltung\Sicherung;
use App\Zugang\Recht;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;

/**
 * Reiter „System“ unter Berichte (24.11.2026): wie viele Dokumente, PDFs und Mails Fundus verwaltet und wie viel
 * Speicherplatz es braucht ({@see Systemstatistik}). Nur Anzahlen und Größen. Sehen darf, wer auch die Sicherung sieht
 * (Administration, Betrieb, Prüfung). Unter Berichte und nicht unter Verwaltung, weil dort die Reiterleiste auf 1280 px
 * sonst umbricht. Herunterladen als PDF/XLSX/ODS wie jeder Bericht (Vereinheitlichen V15 B2).
 */
final class Systemstatistikseite extends Page
{
    use Berichtsknoepfe;

    protected static ?string $cluster = Berichte::class;

    protected static ?string $navigationLabel = 'System';

    protected static ?string $title = 'Systemstatistik';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'system';

    protected string $view = 'filament.seiten.berichte.bericht';

    public static function canAccess(): bool
    {
        return Sicherung::canAccess();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['bericht' => $this->bericht(),
            'kopfzeile' => 'Stand '.now()->format('d.m.Y, H:i').' Uhr · nur Anzahlen und Größen'];
    }

    protected function bericht(): Bericht
    {
        return app(Systemstatistik::class)->bericht($this->heute());
    }

    protected function getHeaderActions(): array
    {
        // Zugang wie die Sicherung: „Benutzer verwalten“ oder „Protokoll sehen“. Wer die Zahlen sieht, darf sie mitnehmen;
        // der Knopf prüft das Recht, mit dem die Person die Seite sieht.
        return [$this->ausgabeKnoepfe(Gate::allows(Recht::BenutzerVerwalten->value) ? Recht::BenutzerVerwalten : Recht::ProtokollSehen)];
    }
}
