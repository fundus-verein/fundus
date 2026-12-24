<?php

declare(strict_types=1);

namespace Tests\Feature\Adressen;

use App\Adressen\Strassenschreibweise;
use App\Filament\Seiten\Mitglieder\Adressabgleichliste;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** „Str.“ in allen Anschriften ausschreiben, mit einem Knopf im Adressabgleich (20.11.2026) */
final class StrassenschreibweiseTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    /** @return array<string, array{string, string}> */
    public static function schreibweisen(): array
    {
        return [
            'angehängt' => ['Hauptstr.', 'Hauptstraße'],
            'angehängt mit Hausnummer' => ['Hauptstr. 5', 'Hauptstraße 5'],
            'angehängt ohne Leerzeichen' => ['Hauptstr.5', 'Hauptstraße5'],
            'eigenes Wort' => ['Mannheimer Str.', 'Mannheimer Straße'],
            'eigenes Wort klein' => ['Mannheimer str.', 'Mannheimer Straße'],
            'nach Bindestrich' => ['Konrad-Adenauer-Str.', 'Konrad-Adenauer-Straße'],
            'schon ausgeschrieben' => ['Hauptstraße', 'Hauptstraße'],
            'andere Abkürzung bleibt' => ['Bahnhofspl. 1', 'Bahnhofspl. 1'],
            'Str. mitten im Wort bleibt' => ['Strandweg', 'Strandweg'],
        ];
    }

    #[Test]
    #[DataProvider('schreibweisen')]
    public function schreibt_str_aus(string $alt, string $neu): void
    {
        $this->assertSame($neu, Strassenschreibweise::ausschreiben($alt));
    }

    #[Test]
    public function der_knopf_schreibt_alle_aus_als_korrektur(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $v = app(Partnerverwaltung::class);
        $v->personAnlegen('2026-01-01', ['vorname' => 'Eva', 'nachname' => 'Kurz'],
            anschrift: ['strasse' => 'Hauptstr.', 'hausnummer' => '5', 'plz' => '68159', 'ort' => 'Mannheim']);
        $v->personAnlegen('2026-01-01', ['vorname' => 'Udo', 'nachname' => 'Lang'],
            anschrift: ['strasse' => 'Mannheimer Str.', 'hausnummer' => '1', 'plz' => '68161', 'ort' => 'Mannheim']);
        $v->personAnlegen('2026-01-01', ['vorname' => 'Ina', 'nachname' => 'Richtig'],
            anschrift: ['strasse' => 'Q 7', 'hausnummer' => '1', 'plz' => '68161', 'ort' => 'Mannheim']);

        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Mitgliederverwaltung);
        $this->actingAs($user);

        Livewire::test(Adressabgleichliste::class)
            ->assertSee('„Str.“ ausschreiben (2)')
            ->callAction(TestAction::make('strAusschreiben')->table())
            ->assertNotified('2 Anschriften ausgeschrieben');

        $this->assertEqualsCanonicalizing(['Hauptstraße', 'Mannheimer Straße', 'Q 7'], DB::table('anschrift_zustand')->pluck('strasse')->all());
        $this->assertSame([], app(Strassenschreibweise::class)->kandidaten());
        // Als Korrektur mit Begründung im Änderungsprotokoll
        $this->assertSame(2, DB::table('aenderungsprotokoll')->where('tabelle', 'anschrift_zustand')
            ->where('kommentar', Strassenschreibweise::BEGRUENDUNG)->count());
    }

    #[Test]
    public function ohne_recht_ist_der_knopf_ausgegraut(): void
    {
        Filament::setCurrentPanel('verwaltung');
        app(Partnerverwaltung::class)->personAnlegen('2026-01-01', ['vorname' => 'Eva', 'nachname' => 'Kurz'],
            anschrift: ['strasse' => 'Hauptstr.', 'hausnummer' => '5', 'plz' => '68159', 'ort' => 'Mannheim']);
        $user = $this->mitZweitemFaktor($this->konto('Nur Lesen'));
        $this->aktiveRolle($user, Rolle::Kasse);
        $this->actingAs($user);

        Livewire::test(Adressabgleichliste::class)->assertActionDisabled(TestAction::make('strAusschreiben')->table());
    }
}
