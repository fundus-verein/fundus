@php($eigeneFassung = app(\App\Regelwerke\Formularfassungen::class)->am($art, now()->toDateString()))
@if ($eigeneFassung?->erklaerung)
    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="erklaerung" value="1" required class="mt-1" @checked(old('erklaerung'))><span class="whitespace-pre-line">{{ $eigeneFassung->erklaerung }}</span></label>
@endif
