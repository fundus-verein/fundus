{{-- Band über jeder Seite: Hintergrunddienst steht (alle) und Betriebseinstellungen aus der .env, die im Echtbetrieb nicht bleiben dürfen (Administration); App\Betrieb\Betriebshinweise::fuerSeite --}}
<div style="padding: .3rem .75rem; background: #fee2e2; color: #7f1d1d; border-bottom: 1px solid #ef4444; font-size: .85em;">
    @foreach ($hinweise as $hinweis)
        <div><strong>Betrieb:</strong> {{ $hinweis }}</div>
    @endforeach
</div>
