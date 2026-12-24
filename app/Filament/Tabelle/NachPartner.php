<?php

declare(strict_types=1);

namespace App\Filament\Tabelle;

use App\Datenschutz\GesperrtePersonen;
use App\Partner\Darstellung;
use Filament\Actions\Action;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * Liste „nur dieser Partner“ über die Adresse (?partner=…), damit die Partneransicht auf seine Spenden, Mahnungen,
 * Zahlungseingänge, Buchungen oder Post verweisen kann (Verknüpfungen V4, 6.12.2026). Über der Liste steht
 * dann ein Knopf „Nur: Name ×“, der den Filter wieder aufhebt.
 *
 * Gefiltert wird in Spaltenfiltern::mitSpaltenfiltern, also in Listen mit Abfrage und in Listen mit Zeilen (records()):
 * - Zeilen: der Schlüssel partnerFeld() (Vorgabe partner_id) muss gleich sein.
 * - Abfrage: partnerEinschraenken() (Vorgabe: Spalte partnerFeld() gleich), Seiten mit Unterabfrage überschreiben es.
 */
trait NachPartner
{
    #[Url(as: 'partner')]
    public ?int $nurPartner = null;

    protected function partnerFeld(): string
    {
        return 'partner_id';
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    protected function partnerEinschraenken(Builder $query, int $partnerId): Builder
    {
        return $query->where($this->partnerFeld(), $partnerId);
    }

    /**
     * @param  Collection<array-key, mixed>  $zeilen
     * @return Collection<array-key, mixed>
     */
    public function nachPartnerZeilen(Collection $zeilen): Collection
    {
        if ($this->nurPartner === null) {
            return $zeilen;
        }
        if (app(GesperrtePersonen::class)->verborgen($this->nurPartner)) {
            return $zeilen->take(0);
        }
        $feld = $this->partnerFeld();

        return $zeilen->filter(fn (mixed $z): bool => (int) (is_array($z) ? ($z[$feld] ?? 0) : (is_object($z) ? ($z->{$feld} ?? 0) : 0)) === $this->nurPartner);
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function nachPartnerAbfrage(Builder $query): Builder
    {
        return match (true) {
            $this->nurPartner === null => $query,
            // Wer die Person nicht sehen darf, sieht auch nicht, welche Buchungen oder Spenden zu ihr gehören (Art. 18)
            app(GesperrtePersonen::class)->verborgen($this->nurPartner) => $query->whereRaw('false'),
            default => $this->partnerEinschraenken($query, $this->nurPartner),
        };
    }

    /** Knopf „Nur: Name ×“ in der Kopfzeile der Tabelle */
    public function nachPartnerKnopf(Table $table): void
    {
        $table->headerActions([
            ...$table->getHeaderActions(),
            Action::make('nurPartnerAufheben')
                ->label(fn (): string => 'Nur: '.(Darstellung::name((int) $this->nurPartner) ?? 'Partner '.$this->nurPartner))
                ->tooltip('Filter „nur dieser Partner“ aufheben')
                ->icon('heroicon-m-x-mark')->iconPosition('after')->color('primary')->size('sm')
                ->action(function (): void {
                    $this->nurPartner = null;
                    $this->resetTable();
                })
                ->visible(fn (): bool => $this->nurPartner !== null),
        ]);
    }
}
