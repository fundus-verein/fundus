<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Verwaltung;

use App\Filament\Bereiche\Verwaltung;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Models\Zugriff;
use App\Zugang\Recht;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Reiter „Zugriffsprotokoll“ (Fachkonzept 18.1): wer sensible Daten angesehen oder exportiert hat. Nur lesen. */
final class Zugriffsprotokoll extends Listenseite
{
    protected static ?string $cluster = Verwaltung::class;

    protected static ?string $navigationLabel = 'Zugriffsprotokoll';

    protected static ?string $title = 'Zugriffsprotokoll';

    protected static ?int $navigationSort = 15;

    /** Reiter im Menü „Datenschutz“ rechts (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Datenschutz;

    protected static ?string $slug = 'zugriffsprotokoll';

    protected static array $rechte = [Recht::ProtokollSehen];

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->query(Zugriff::liste())
            ->defaultSort('zeitpunkt', 'desc')
            ->columns([
                Spalte::zeitpunkt('zeitpunkt', 'Zeitpunkt'),
                TextColumn::make('wer')->label('Wer')->placeholder('System'),
                TextColumn::make('art')->label('Art'),
                Spalte::kurz('gegenstand', 'Was'),
                Spalte::partner('partnernummer', 'Partner-Nr.'),
                TextColumn::make('anzahl')->label('Zeilen')->placeholder('–'),
                Spalte::kurz('zweck', 'Zweck'),
                Spalte::kurz('empfaenger', 'Geht an'),
            ])
            ->emptyStateHeading('Noch keine Einträge'));
    }
}
