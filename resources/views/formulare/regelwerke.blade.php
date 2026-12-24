@php($imPortal = request()->routeIs('portal.*'))
<x-dynamic-component :component="$imPortal ? 'portal-rahmen' : 'formular-rahmen'" titel="Satzung und Ordnungen">
    <h1 class="mb-3 text-lg font-semibold">Satzung und Ordnungen</h1>
    @forelse ($regelwerke as $name => $fassungen)
        <section class="mb-4 rounded bg-white p-4 shadow-sm">
            <h2 class="mb-2 font-semibold">{{ $name }}</h2>
            <ul class="space-y-1 text-sm">
                @foreach ($fassungen as $f)
                    <li class="{{ $f->stand === 'gilt' ? 'font-medium' : 'text-zinc-600' }}">
                        <a href="{{ route($imPortal ? 'portal.satzung.fassung' : 'formulare.regelwerk', $f->id) }}" class="underline">Fassung {{ $f->nummer }}</a>:
                        @if ($f->stand === 'gilt') gilt seit {{ date('d.m.Y', strtotime($f->ab)) }}
                        @elseif ($f->stand === 'kommt') {{ $f->ab ? 'gilt ab '.date('d.m.Y', strtotime($f->ab)) : 'beschlossen, gilt nach Eintragung ins Vereinsregister' }}
                        @else galt ab {{ date('d.m.Y', strtotime($f->ab)) }} @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        <p class="text-sm text-zinc-600">Zurzeit ist nichts veröffentlicht.</p>
    @endforelse
</x-dynamic-component>
