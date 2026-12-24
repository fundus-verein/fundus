<?php

declare(strict_types=1);

namespace App\Filament\Tabelle;

use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Liste kennt „nur dieser Partner“ über die Adresse; umgesetzt vom Trait NachPartner (V4, 6.12.2026) */
interface FiltertNachPartner
{
    /**
     * @param  Collection<array-key, mixed>  $zeilen
     * @return Collection<array-key, mixed>
     */
    public function nachPartnerZeilen(Collection $zeilen): Collection;

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function nachPartnerAbfrage(Builder $query): Builder;

    public function nachPartnerKnopf(Table $table): void;
}
