{{--
    Marke oben links in der Verwaltung und auf der Anmeldeseite (Filament brandLogo): das Vereinslogo, daneben klein
    „Fundus“, damit man weiß, dass man in der Verwaltung ist (26.11.2026). Ohne Logo
    steht wie bisher nur „Fundus“. Das Logo kommt als data:-Adresse, nichts von fremden Servern (15.4).
--}}
@props(['logo' => null])
<div style="display: flex; align-items: center; gap: 0.5rem; height: 100%;">
    @if ($logo)
        <img src="{{ $logo['adresse'] }}" alt="{{ $logo['alt'] }}" style="height: 100%; width: auto; max-width: 8rem; object-fit: contain;">
        <span style="font-size: 0.875rem; font-weight: 600; color: var(--gray-500);">Fundus</span>
    @else
        <span>Fundus</span>
    @endif
</div>
