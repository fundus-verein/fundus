<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Verwaltung;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Models\Rollenzuweisung;
use App\Support\Anzeige;
use App\Zugang\Recht;
use App\Zugang\Rollenvergabe;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

/**
 * Reiter „Rollen“: alle Rollenzuweisungen mit Zeitraum und Status, offene Anträge zuerst.
 *
 * Freigeben und Ablehnen sieht nur, wer weder beantragt hat noch die Rolle bekommen soll (I63, I65).
 * Eine aktive Rolle lässt sich früher beenden (Rücktritt, Abwahl); verlängern heißt neu beantragen.
 */
final class Rollen extends Listenseite
{
    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Rollen';

    protected static ?string $title = 'Rollen';

    protected static ?int $navigationSort = 2;

    /** Reiter im Menü „Zugang“ (App\Filament\Reitergruppe, 26.11.2026). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Zugang;

    protected static ?string $slug = 'rollen';

    /**
     * Filter in der Adresse, damit Links (z. B. die Arbeitslisten der Startseite) eine
     * gefilterte Liste öffnen und sich eine Ansicht als Lesezeichen merken lässt.
     *
     * @var array<string, mixed>|null
     */
    #[Url]
    public ?array $tableFilters = null;

    protected static array $rechte = [Recht::BenutzerVerwalten];

    /** Zahl der Anträge, über die die angemeldete Person entscheiden kann. */
    public static function getNavigationBadge(): ?string
    {
        $ich = Auth::id();
        $anzahl = Rollenzuweisung::query()->where('status', 'beantragt')
            ->where('user_id', '<>', $ich)->where('beantragt_von', '<>', $ich)->count();

        return $anzahl > 0 ? (string) $anzahl : null;
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->query(Rollenzuweisung::mitZeitraum()->with(['person', 'antragsteller', 'entscheider']))
            ->defaultSort(fn ($query) => $query
                ->orderByRaw("rolle_zuweisung.status = 'beantragt' desc")
                ->orderByRaw('upper_inf(rolle_zuweisung.gueltig) desc, lower(rolle_zuweisung.gueltig) desc'))
            ->columns([
                TextColumn::make('person.name')->label('Person')->searchable(),
                // Prüfrollen lesen nur; die Datenbank lässt ihnen kein schreibendes Recht (Abgleich „Daten ohne Anzeige“)
                TextColumn::make('rollenname')->label('Rolle')
                    ->description(fn (Rollenzuweisung $z): ?string => $z->nur_lesend ? 'nur lesend' : null),
                Spalte::datum('ab', 'Ab'),
                Spalte::bis('bis', 'Bis'),
                TextColumn::make('pruefungszeitraum')->label('Prüfungszeitraum')->placeholder('–')
                    ->state(fn (Rollenzuweisung $z): ?string => $z->bezug_von === null ? null
                        : Anzeige::datum($z->bezug_von).' bis '.Anzeige::bis($z->bezug_bis)),
                Spalte::status('status', 'Status')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'beantragt' => 'wartet auf Freigabe', 'aktiv' => 'aktiv', 'abgelehnt' => 'abgelehnt',
                        'zurueckgezogen' => 'zurückgezogen', default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'beantragt' => 'warning', 'aktiv' => 'success', default => 'gray',
                    }),
                TextColumn::make('freigabe')->label('Freigabe')
                    ->state(fn (Rollenzuweisung $z): string => match (true) {
                        $z->ersteinrichtung => 'Ersteinrichtung',
                        $z->ohne_zweitfreigabe => 'gilt sofort, allein vergeben (Nachkontrolle)',
                        default => trim(($z->antragsteller->name ?? '?').' → '.($z->entscheider->name ?? '…')),
                    }),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options([
                    'beantragt' => 'wartet auf Freigabe', 'aktiv' => 'aktiv', 'abgelehnt' => 'abgelehnt', 'zurueckgezogen' => 'zurückgezogen',
                ])->query(fn ($query, array $data) => filled($data['value'] ?? null)
                    ? $query->where('rolle_zuweisung.status', $data['value']) : $query),
            ])
            ->recordActions([
                Action::make('freigeben')->label('Freigeben')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Rollenzuweisung $z): bool => $this->darfEntscheiden($z))
                    ->requiresConfirmation()
                    ->modalDescription('Mit der Freigabe gilt die Rolle im beantragten Zeitraum.')
                    ->action(fn (Rollenzuweisung $z) => $this->regelnBeachten(
                        fn () => app(Rollenvergabe::class)->freigeben($z->id, $this->ich()),
                    )),
                Action::make('ablehnen')->label('Ablehnen')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (Rollenzuweisung $z): bool => $this->darfEntscheiden($z))
                    ->schema([Begruendungsfeld::kommentar(null, 'grund', 'Grund (optional)')])
                    ->action(fn (Rollenzuweisung $z, array $data) => $this->regelnBeachten(
                        fn () => app(Rollenvergabe::class)->ablehnen($z->id, $this->ich(), $data['grund'] ?? null),
                    )),
                Action::make('zurueckziehen')->label('Zurückziehen')->icon('heroicon-o-arrow-uturn-left')
                    ->visible(fn (Rollenzuweisung $z): bool => $z->status === 'beantragt' && $z->beantragt_von === $this->ich())
                    ->requiresConfirmation()->modalDescription('Der Antrag ist damit erledigt, die Person bekommt die Rolle nicht. Er bleibt in der Liste stehen und lässt sich neu stellen.')
                    ->action(fn (Rollenzuweisung $z) => $this->regelnBeachten(
                        fn () => app(Rollenvergabe::class)->zurueckziehen($z->id, $this->ich()),
                    )),
                // Der Grund ist hier Pflicht (Rollenvergabe::beenden), deshalb ein eigenes Anlassfeld
                $this->beendenAktion(fn (Rollenzuweisung $z, string $ab, ?string $kommentar) => app(Rollenvergabe::class)->beenden($z->id, $this->ich(), $ab, (string) $kommentar),
                    anlass: Begruendungsfeld::grund('z. B. Rücktritt, Ende der Vertretung', 'kommentar'),
                    datum: 'Rolle gilt bis einschließlich', label: 'Beenden')
                    ->visible(fn (Rollenzuweisung $z): bool => $z->status === 'aktiv'),
            ]));
    }

    private function darfEntscheiden(Rollenzuweisung $z): bool
    {
        return $z->status === 'beantragt' && $z->user_id !== $this->ich() && $z->beantragt_von !== $this->ich();
    }

    private function ich(): int
    {
        return (int) Auth::id();
    }
}
