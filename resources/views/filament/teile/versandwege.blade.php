{{--
    Versandwege eines Partners verdichtet (V13, 6.12.2026): Grundweg und Abweichungen mit Grund im Klartext.
    Erwartet $versand aus Kommunikationsschritte::kommunikation(). Zu Klärendes steht zuerst und farbig.
--}}
<div>
    <span style="font-weight: 600;">{{ $versand['grundweg'] ?? '–' }}</span>
    @if ($versand['abweichungen'] === [])
        <span style="opacity: .6;">für alle Zwecke</span>
    @endif
</div>
@foreach ($versand['abweichungen'] as $a)
    <div style="font-size: .8125rem;{{ $a['klaerung'] ? ' color: rgb(217,119,6);' : '' }}">
        <span style="opacity: .6;">{{ $a['klaerung'] ? 'zu klären:' : 'abweichend:' }}</span>
        <span style="font-weight: 600;">{{ $a['weg'] }}</span>
        <span>für {{ implode(', ', $a['zwecke']) }}</span>
        <span style="opacity: .6;">({{ $a['grund'] }})</span>
    </div>
@endforeach
