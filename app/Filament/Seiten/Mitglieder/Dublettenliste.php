<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Bereiche\Mitglieder;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Partner\Dublettensuche;
use App\Zugang\Recht;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/** Verdacht auf doppelt angelegte Personen (Fachkonzept 6.4). Unterreiter der Stammdatenpflege (30.11.2026). */
final class Dublettenliste extends Listenseite implements Unterreiter
{
    use Zusammenfuehrungsdialog;

    protected static ?string $cluster = Mitglieder::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Dubletten';

    protected static ?string $slug = 'dubletten';

    protected static array $rechte = [Recht::MitgliedAendern];

    public static function unterreiterTitel(): string
    {
        return 'Dubletten';
    }

    /**
     * Vergleichsschärfe in Prozent für Namen, Anschriften und E-Mail-Adressen (30.11./2.12.2026: soll die Schärfe
     * steuern, nicht nur die Beschriftung). Gilt nur für
     * diese Ansicht; leer = Vorgabe aus dem Vereinsparameter (Dublettensuche::schwelle). In der Adresse, damit Neuladen sie behält.
     */
    #[Url]
    public ?int $schwelle = null;

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Html::make(fn (): string => Stammdatenpflege::unterreiter(self::class)),
            Html::make(fn (): string => view('filament.teile.schieberegler', [
                'modell' => 'schwelle', 'titel' => 'Vergleichsschärfe', 'wert' => $this->schwelleWert(), 'min' => 50, 'max' => 100, 'schritt' => 5,
                'vorgabe' => app(Dublettensuche::class)->schwelle(now()->toDateString()),
                'hilfe' => 'Wie ähnlich Namen, Straßen (bei gleicher Postleitzahl und Hausnummer) und E-Mail-Adressen (bei gleicher Domain) mindestens sein müssen. Ein Verdacht braucht einen ähnlichen Namen und ein gemeinsames Merkmal. 100 % = nur exakt Gleiches, weiter links = mehr Verdachtsfälle. Geburtsdatum und IBAN vergleicht Fundus immer exakt. Gilt nur für diese Ansicht; die Vorgabe steht im Vereinsparameter „Dublettenprüfung: Vergleichsschärfe“.',
            ])->render()),
            EmbeddedTable::make(),
        ]);
    }

    /** Regler bewegt: Liste neu rechnen */
    public function updatedSchwelle(): void
    {
        $this->schwelle = $this->schwelle === null ? null : max(50, min(100, $this->schwelle));
        $this->flushCachedTableRecords();
    }

    private function schwelleWert(): int
    {
        return $this->schwelle ?? app(Dublettensuche::class)->schwelle(now()->toDateString());
    }

    public function getSubheading(): string
    {
        return 'Personen mit ähnlichem Namen und einem gemeinsamen Merkmal, die ähnlichsten zuerst. Fundus führt nie von selbst zusammen.';
    }

    protected function zeileFaelltWegBei(): array
    {
        return ['a', 'b'];
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Dublettensuche::class)->paare(now()->toDateString(), $this->schwelleWert()))->mapWithKeys(fn (array $p): array => [$p['a'].'-'.$p['b'] => $p]))
            ->columns([
                Spalte::partner('name_a', 'Älterer Eintrag', 'a')->wrap(),
                Spalte::partner('name_b', 'Jüngerer Eintrag', 'b')->wrap(),
                TextColumn::make('gruende')->label('Warum')->wrap(),
                TextColumn::make('aehnlichkeit')->label('Name ähnlich')->alignEnd()->suffix(' %'),
            ])
            ->recordActions([
                $this->zusammenfuehrenAktion(),
            ])
            ->emptyStateHeading('Keine Dubletten gefunden'));
    }
}
