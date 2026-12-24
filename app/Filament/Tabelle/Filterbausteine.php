<?php

declare(strict_types=1);

namespace App\Filament\Tabelle;

use App\Filament\Listenverweis;
use App\Support\Anzeige;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Wiederkehrende Filter der Listen als Bausteine (6.12.2026).
 * Sie sind zugleich die Ziele der Links aus Berichten ({@see Listenverweis}): Ein Link setzt
 * `tableFilters[name]` mit denselben Feldern (`value`, `von`, `bis`), die der Baustein im Filtermenü zeigt.
 */
final class Filterbausteine
{
    public const string DATUM = 'datum';

    public const string ZAHL = 'zahl';

    public const string BETRAG = 'betrag';

    /**
     * Jahre einer Datumsspalte als Auswahl (Schlüssel und Text das Jahr), das jüngste zuerst; auch für Listen,
     * die ihre Filter selbst anwenden (records()).
     *
     * @param  literal-string  $tabelle
     * @param  literal-string  $spalte
     * @return array<string, string>
     */
    public static function jahre(string $tabelle, string $spalte): array
    {
        $jahre = DB::table($tabelle)->whereNotNull($spalte)
            ->selectRaw("distinct extract(year from {$spalte})::int as jahr")->orderByDesc('jahr')->pluck('jahr')->all();

        return array_combine(array_map('strval', $jahre), array_map('strval', $jahre));
    }

    /**
     * Spanne „von–bis“ als ein Filter, für Datum, Zahl oder Betrag. Beide Grenzen gehören dazu.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  self::DATUM|self::ZAHL|self::BETRAG  $art
     * @param  (\Closure(Builder<TModel>, array<string, mixed>): Builder<TModel>)|null  $abfrage
     *                                                                                            bekommt den ganzen Zustand des Filters (von, bis und Zusatzfelder);
     *                                                                                            null bei Listen, die ihre Filter selbst anwenden (records(), {@see self::bedingung()})
     * @param  list<Component>  $zusatz  weitere Felder im selben Filter, z. B. ein Grund
     * @param  (\Closure(array<string, mixed>): ?string)|null  $anzeige  eigener Text für den Hinweis über der Tabelle
     */
    public static function spanne(string $name, string $label, string $art, ?\Closure $abfrage = null, array $zusatz = [], ?\Closure $anzeige = null): Filter
    {
        $feld = fn (string $teil, string $text): Component => $art === self::DATUM
            ? DatePicker::make($teil)->label($text)
            : TextInput::make($teil)->label($text)->inputMode('decimal')->maxLength(15);

        return Filter::make($name)
            ->schema([Grid::make(2)->schema([$feld('von', $label.' von'), $feld('bis', 'bis'), ...$zusatz])])
            ->query(fn (Builder $query, array $data): Builder => $abfrage === null ? $query : $abfrage($query, $data))
            ->indicateUsing(fn (array $data): ?string => $anzeige !== null ? $anzeige($data)
                : self::spannenText($label, $data['von'] ?? null, $data['bis'] ?? null, $art));
    }

    /**
     * Bedingung einer Spanne für Listen, die ihr SQL selbst bauen (records()): [SQL, Werte] oder null ohne Grenzen.
     *
     * @param  array<string, mixed>  $filters  Zustand aller Tabellenfilter
     * @param  literal-string  $ausdruck  z. B. „b.gefasst_am“
     * @return array{0: string, 1: list<string>}|null
     */
    public static function bedingung(array $filters, string $name, string $ausdruck, string $art = self::DATUM): ?array
    {
        $teile = [];
        $werte = [];
        foreach (['von' => '>=', 'bis' => '<='] as $grenze => $vergleich) {
            $wert = $filters[$name][$grenze] ?? null;
            if (filled($wert) && is_scalar($wert)) {
                $teile[] = $art === self::DATUM ? "{$ausdruck} {$vergleich} ?::date" : "{$ausdruck} {$vergleich} ?::numeric";
                $werte[] = $art === self::DATUM ? (string) $wert : str_replace(',', '.', (string) $wert);
            }
        }

        return $teile === [] ? null : [implode(' and ', $teile), $werte];
    }

    /** „Alter 18–29“, „Jahresbeitrag ab 50,01 €“, „Ende 01.01.2026–31.12.2026“; null ohne Grenzen */
    public static function spannenText(string $label, mixed $von, mixed $bis, string $art = self::ZAHL): ?string
    {
        $text = fn (mixed $wert): ?string => blank($wert) || ! is_scalar($wert) ? null : match ($art) {
            self::DATUM => Anzeige::datum((string) $wert),
            self::BETRAG => Anzeige::euro(str_replace(',', '.', (string) $wert)),
            default => (string) $wert,
        };
        [$v, $b] = [$text($von), $text($bis)];

        return match (true) {
            $v === null && $b === null => null,
            $b === null => $label.' ab '.$v,
            $v === null => $label.' bis '.$b,
            $v === $b => $label.' '.$v,
            default => $label.' '.$v.'–'.$b,
        };
    }
}
