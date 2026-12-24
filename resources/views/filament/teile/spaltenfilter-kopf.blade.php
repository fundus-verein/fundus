{{--
    Kopfzelle mit Spaltenfilter wie in Excel (App\Filament\Spaltenfilter). Aufbau und Klassen wie
    Filaments eigene Kopfzelle (filament-tables::index, <th> mit Sortierknopf), damit Stil und
    Sortierung gleich bleiben; dazu der Trichter. Das Menü selbst ist eine Alpine-Komponente
    (filament.teile.spaltenfilter-stil) und lädt seine Werte erst beim Öffnen. Beschriftung und
    Trichter stehen in filament.teile.spaltenfilter-kopfzeile; bei zweizeiligen Zellen kommt die
    untere Spalte ($untere) als zweite Zeile dazu.
--}}
@php
    use Filament\Support\Icons\Heroicon;

    $name = $column->getName();
    $sortiert = $sortiertNach === $name;
    $untere ??= null;
    $ausrichtung = $column->getAlignment();
    $breite = $column->getWidth();
@endphp
<th
    @if ($sortierbar) aria-sort="{{ $sortiert ? ($richtung === 'asc' ? 'ascending' : 'descending') : 'none' }}" @endif
    scope="col"
    {{
        $column->getExtraHeaderAttributeBag()->class([
            'fi-ta-header-cell',
            'fi-ta-header-cell-'.str($name)->camel()->kebab(),
            'fi-growable' => blank($breite) && $column->canGrow(default: false),
            'fi-wrapped' => $column->canHeaderWrap(),
            'fi-ta-header-cell-sorted' => $sortiert,
            'fu-spaltenfilter-zelle',
            'fu-kopf-zweizeilig' => $untere !== null,
            ($ausrichtung instanceof \Filament\Support\Enums\Alignment) ? "fi-align-{$ausrichtung->value}" : '',
            filled($versteckt = $column->getHiddenFrom()) ? "{$versteckt}:fi-hidden" : '',
            filled($sichtbar = $column->getVisibleFrom()) ? "{$sichtbar}:fi-visible" : '',
        ])->style(['width: '.e($breite) => filled($breite)])
    }}
>
    @include('filament.teile.spaltenfilter-kopfzeile', ['unten' => false])
    @if ($untere !== null)
        @include('filament.teile.spaltenfilter-kopfzeile', [...$untere, 'unten' => true])
    @endif
</th>
