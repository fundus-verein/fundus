@php($eigeneFassung = app(\App\Regelwerke\Formularfassungen::class)->am($art, now()->toDateString()))
@if ($eigeneFassung?->einleitung)
    <div class="fliesstext mb-3 text-sm text-zinc-700">{!! \App\Kommunikation\Textsatz::seite($eigeneFassung->einleitung) !!}</div>
@endif
