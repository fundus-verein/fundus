<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Betrieb\Absenderadresse;
use App\Filament\Bereiche\Verwaltung;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Models\Anmeldeprotokolleintrag;
use App\Zugang\Anmeldeereignis;
use App\Zugang\Recht;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Reiter „Anmeldeprotokoll“ (Fachkonzept 17.5): nur für Rollen mit Recht auf die Protokolle. */
final class Anmeldeprotokoll extends Listenseite
{
    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Anmeldeprotokoll';

    protected static ?string $title = 'Anmeldeprotokoll';

    protected static ?int $navigationSort = 9;

    protected static ?string $slug = 'anmeldeprotokoll';

    protected static array $rechte = [Recht::ProtokollSehen];

    /** Warnung, wenn Fundus nicht die echte Adresse des Browsers sieht (TRUSTED_PROXIES, Audit B-03) */
    public function getSubheading(): ?string
    {
        return Absenderadresse::hinweis(request()->ip(), (string) config('app.url'), app()->environment('local'));
    }

    public function table(Table $table): Table
    {
        $ereignisse = [];
        foreach (Anmeldeereignis::cases() as $e) {
            $ereignisse[$e->value] = $e->bezeichnung();
        }

        return $this->mitSpaltenfiltern($table
            ->query(Anmeldeprotokolleintrag::query()->with('benutzer'))
            ->defaultSort('zeitpunkt', 'desc')
            ->columns([
                TextColumn::make('zeitpunkt')->label('Zeitpunkt')->dateTime('d.m.Y H:i:s'),
                Spalte::status('ereignis', 'Ereignis')
                    ->formatStateUsing(fn (string $state): string => $ereignisse[$state] ?? $state)
                    ->color(fn (string $state): string => in_array($state, ['fehlversuch', 'zweiter_faktor_falsch', 'gesperrt'], true) ? 'danger' : 'gray'),
                TextColumn::make('benutzer.name')->label('Konto')->placeholder('unbekannt'),
                TextColumn::make('email')->label('Eingegebene E-Mail')->placeholder('–'),
                TextColumn::make('ip')->label('IP-Adresse'),
                TextColumn::make('user_agent')->label('Browser')->limit(40),
            ])
            ->filters([SelectFilter::make('ereignis')->label('Ereignis')->options($ereignisse)]));
    }
}
