<?php

declare(strict_types=1);

namespace App\Filament\Seiten\PostUndDokumente;

use App\Filament\Bereiche\PostUndDokumente;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Kommunikation\Kanalwahl;
use App\Kommunikation\Kommunikationsvorgaben;
use App\Zugang\Recht;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bericht „Wer bekommt Briefe und warum?“ (Fachkonzept 11.4): alle Mitglieder, die für einen Zweck
 * nicht per E-Mail erreicht werden, mit der Begründung aus der Kanalwahl (5.6). Damit der Briefanteil
 * klein bleibt: z. B. Mitglieder ohne E-Mail gezielt um einen Nachtrag bitten.
 */
final class Briefempfaenger extends Listenseite
{
    protected static ?string $cluster = PostUndDokumente::class;

    protected static ?string $navigationLabel = 'Briefempfänger';

    protected static ?string $title = 'Wer bekommt Briefe und warum?';

    protected static ?int $navigationSort = 5;

    /** Nicht mehr in der Reiterleiste (18.12.2026: Eingang · Ablage · Postausgang); erreichbar über „Postausgang“ */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'briefempfaenger';

    protected static array $rechte = [Recht::MitgliederSehen];

    public function getSubheading(): string
    {
        return 'Mitglieder (aktiv oder ruhend), die für den gewählten Zweck heute keine E-Mail bekommen. '
            .'„Zu klären“ heißt: E-Mail wäre gewünscht, fehlt aber oder ist unzustellbar.';
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (array $filters): Collection => $this->empfaenger(
                (string) ($filters['zweck']['value'] ?? 'beitragsinformation'), $filters['kanal']['value'] ?? null,
            ))
            ->columns([
                Spalte::partner('name', 'Name'),
                Spalte::status('kanal', 'Kanal')
                    ->color(fn (string $state): string => $state === 'kein Versand' ? 'danger' : 'warning'),
                Spalte::text('ziel', 'Anschrift'),
                Spalte::text('warum', 'Warum'),
                TextColumn::make('klaerung')->label('')->placeholder('')->color('warning'),
            ])
            ->filters([
                SelectFilter::make('zweck')->label('Zweck')->default('beitragsinformation')->selectablePlaceholder(false)
                    ->options(fn (): array => array_diff_key(app(Kommunikationsvorgaben::class)->zwecke(), ['alle' => true])),
                SelectFilter::make('kanal')->label('Kanal')
                    ->options(['brief' => 'Brief', 'portal' => 'Portal', 'kein' => 'kein Versand']),
            ])
            ->emptyStateHeading('Alle per E-Mail')
            ->emptyStateDescription('Für diesen Zweck bekommen alle Mitglieder eine E-Mail.'));
    }

    /** @return Collection<string, array<string, mixed>> */
    private function empfaenger(string $zweck, ?string $kanal): Collection
    {
        $heute = now()->toDateString();
        $wahl = app(Kanalwahl::class);
        $mitglieder = DB::select(
            "select distinct p.id, coalesce(concat_ws(' ', n.vorname, n.nachname), o.name) as name
               from mitgliedschaft_am(?::date) m
               join partner p on p.id = m.partner_id
               left join personenname n on n.partner_id = p.id and n.gueltig @> ?::date
               left join organisationsname o on o.partner_id = p.id and o.gueltig @> ?::date
              where m.mitglied
              order by name",
            [$heute, $heute, $heute],
        );

        // Alle auf einmal: je Mitglied einzeln waren es ~5.000 Abfragen und 2,3 s bei 1.000 Mitgliedern (Messung 1.12.2026)
        $wege = $wahl->fuerViele(array_map(fn (\stdClass $m): int => (int) $m->id, $mitglieder), $zweck, $heute);

        $liste = collect();
        foreach ($mitglieder as $m) {
            $weg = $wege[(int) $m->id];
            if ($weg->kanal === 'email' || ($kanal !== null && ($kanal === 'kein' ? $weg->kanal !== null : $weg->kanal !== $kanal))) {
                continue;
            }
            $liste->put((string) $m->id, [
                'partner_id' => (int) $m->id,
                'name' => (string) $m->name,
                'kanal' => $weg->kanal === null ? 'kein Versand' : Kommunikationsvorgaben::KANAELE[$weg->kanal],
                'ziel' => $weg->anschrift,
                'warum' => implode(' · ', $weg->ausgeschlossen === null ? $weg->begruendung : [$weg->ausgeschlossen, ...$weg->begruendung]),
                'klaerung' => $weg->klaerung ? 'zu klären' : null,
            ]);
        }

        return $liste;
    }
}
