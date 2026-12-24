<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Bereiche\Mitglieder;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Sammelaktion;
use App\Partner\Gemeinsamkeiten;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Blade;
use Livewire\Attributes\Url;

/**
 * Gruppen von Partnern mit gleicher E-Mail-Adresse oder IBAN, Unterreiter der Stammdatenpflege (Fachkonzept 6.4; 30.11.2026). Je Zeile eine Gruppe; ein Klick auf einen Namen öffnet den Partner im Seitenpanel. „So lassen“ blendet eine
 * geprüfte Gruppe aus, bis ein weiterer Partner dazukommt (Gemeinsamkeiten). Bei genau zwei Partnern gibt es auch
 * „Zusammenführen …“ wie bei den Dubletten.
 */
abstract class Gemeinsamkeitsliste extends Listenseite implements Unterreiter
{
    use Zusammenfuehrungsdialog;

    protected static ?string $cluster = Mitglieder::class;

    protected static bool $shouldRegisterNavigation = false;

    /** @return 'email'|'iban' */
    abstract protected static function art(): string;

    abstract protected static function spaltentitel(): string;

    /**
     * Nur E-Mail: Vergleichsschärfe dieser Ansicht in Prozent, Vorgabe 100 = nur gleiche Adressen (2.12.2026: der
     * Regler soll in allen Pflegeansichten die Schärfe steuern). In der Adresse, damit Neuladen sie behält.
     */
    #[Url]
    public ?int $schaerfe = null;

    /** Regler bewegt: Liste neu rechnen */
    public function updatedSchaerfe(): void
    {
        $this->schaerfe = $this->schaerfe === null ? null : max(50, min(100, $this->schaerfe));
        $this->flushCachedTableRecords();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Html::make(fn (): string => Stammdatenpflege::unterreiter(static::class)),
            Html::make(fn (): string => static::art() === 'email'
                ? view('filament.teile.schieberegler', [
                    'modell' => 'schaerfe', 'titel' => 'Vergleichsschärfe', 'wert' => $this->schaerfe ?? 100, 'min' => 50, 'max' => 100, 'schritt' => 5, 'vorgabe' => 100,
                    'hilfe' => 'Ab welcher Ähnlichkeit zwei E-Mail-Adressen zu einer Gruppe gehören: gleiche Domain (googlemail.com = gmail.com) und der Teil vor dem @ mindestens so ähnlich. 100 % = nur gleiche Adressen, weiter links findet die Liste auch Tippfehler. Gilt nur für diese Ansicht.',
                ])->render()
                // Kein Regler bei der IBAN: Tippfehler fängt die Prüfziffer ab, eine „ähnliche“ IBAN wäre fast immer ein anderes Konto
                : Blade::render('<div style="display: flex; align-items: center; gap: .4rem; font-size: .8125rem; opacity: .8;">Vergleich immer exakt'
                    .'<span x-tooltip="{ content: @js($hilfe), theme: $store.theme }" style="display: inline-flex; opacity: .7; cursor: help;">'
                    .'<x-filament::icon :icon="\\App\\Filament\\Erlaeuterung::SYMBOL" style="width: 1rem; height: 1rem;" /></span></div>',
                    ['hilfe' => 'Die IBAN hat eine Prüfziffer, die fast jeden Tippfehler abfängt. Eine „ähnliche“ IBAN wäre darum fast immer ein anderes Konto; einen Regler wie bei Dubletten und E-Mail gibt es hier deshalb nicht.'])),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        $aendern = Recht::MitgliedAendern;

        return $this->mitSpaltenfiltern($table
            ->records(fn (array $filters): Collection => collect(app(Gemeinsamkeiten::class)->gruppen(static::art(), now()->toDateString(), ($filters['zeigen']['value'] ?? 'offen') === 'alle', $this->schaerfe ?? 100))
                ->mapWithKeys(fn (array $g): array => [$g['suchwert'] => self::zeile($g)]))
            ->columns([
                TextColumn::make('wert')->label(static::spaltentitel())->wrap(),
                TextColumn::make('partnerliste')->label('Partner')->html()->wrap(),
                TextColumn::make('anzahl')->label('Anzahl')->alignEnd(),
            ])
            ->filters([
                SelectFilter::make('zeigen')->label('Zeigen')->default('offen')->selectablePlaceholder(false)
                    ->options(['offen' => 'zu prüfen', 'alle' => 'auch „so lassen“']),
            ])
            ->recordActions([
                $this->zusammenfuehrenAktion()->visible(fn (array $record): bool => $record['anzahl'] === 2),
                // Ohne Rückfrage wie im Adressabgleich (20.11.2026); „Wieder zeigen“ macht es rückgängig
                Action::make('soLassen')->label('So lassen')->link()->color('gray')->recht($aendern)
                    ->visible(fn (array $record): bool => $record['ausgeblendet'] === null)
                    ->action(function (array $record): void {
                        app(Gemeinsamkeiten::class)->soLassen(static::art(), $record['suchwert'], $record['ids'], (int) auth()->id());
                        Notification::make()->success()->title('Gemerkt')->send();
                        $this->flushCachedTableRecords();
                    }),
                Action::make('wiederZeigen')->label('Wieder zeigen')->link()->color('gray')->recht($aendern)
                    ->visible(fn (array $record): bool => $record['ausgeblendet'] !== null)
                    ->action(function (array $record): void {
                        app(Gemeinsamkeiten::class)->wiederZeigen((int) $record['ausgeblendet'], (int) auth()->id());
                        $this->flushCachedTableRecords();
                    }),
            ])
            // Viele Fehltreffer (Familien mit gemeinsamer Adresse oder Konto) auf einmal abhaken (8.12.2026)
            ->toolbarActions([
                Sammelaktion::jeZeile('alleSoLassen', 'So lassen', ['Gruppe', 'Gruppen'], 'gemerkt', fn (array $z) => $z['ausgeblendet'] !== null
                    ? Sammelaktion::ueberspringen('schon „so lassen“')
                    : app(Gemeinsamkeiten::class)->soLassen(static::art(), $z['suchwert'], $z['ids'], (int) auth()->id()),
                    fn (array $z): string => (string) $z['wert'])->icon('heroicon-o-hand-thumb-up')->color('gray')->recht($aendern),
            ])
            ->emptyStateHeading('Keine Gruppen zu prüfen'));
    }

    /**
     * Eine Gruppe als Zeile; a/b/name_a/name_b für den Zusammenführen-Dialog (nur bei zwei Partnern sichtbar)
     *
     * @param  array{suchwert: string, wert: string, partner: list<array{id: int, anzeige: string, mitglied: string|null}>, ausgeblendet: int|null}  $g
     * @return array<string, mixed>
     */
    private static function zeile(array $g): array
    {
        $links = array_map(fn (array $p): string => '<a href="'.e(PartnerAnsicht::getUrl(['partner' => $p['id']])).'" style="text-decoration: underline;">'.e($p['anzeige']).'</a>'
            .($p['mitglied'] === null ? '' : ' <span style="opacity: .7;">· '.e($p['mitglied']).'</span>'), $g['partner']);

        return ['suchwert' => $g['suchwert'], 'wert' => $g['wert'], 'partnerliste' => implode('<br>', $links), 'anzahl' => count($g['partner']),
            'ids' => array_map(fn (array $p): int => $p['id'], $g['partner']), 'ausgeblendet' => $g['ausgeblendet'],
            'a' => $g['partner'][0]['id'], 'b' => $g['partner'][1]['id'], 'name_a' => $g['partner'][0]['anzeige'], 'name_b' => $g['partner'][1]['anzeige'],
            'gruende' => Gemeinsamkeiten::ARTEN[static::art()]];
    }
}
