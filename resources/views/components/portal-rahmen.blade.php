{{-- Rahmen aller Portalseiten: nur eigene Ressourcen (15.4), Systemschriften, schlicht und gut lesbar (WCAG 2.1 AA, 19). --}}
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $titel ?? 'Mitgliederportal' }} – {{ $verein }}</title>
    {{-- Browser-Symbol: Vereinslogo, sonst das Fundus-Symbol (26.11.2026) --}}
    @if ($favicon)
        <link rel="icon" href="{{ $favicon }}" type="image/png">
    @else
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @endif
    @vite(['resources/css/app.css', 'resources/js/portal.js'])
</head>
<body class="min-h-screen bg-zinc-100 text-zinc-900 antialiased flex flex-col">
    <header class="bg-white border-b border-zinc-200">
        <div class="mx-auto max-w-3xl px-4 py-3 flex items-center justify-between gap-4">
            <a href="{{ route('portal.start') }}" class="font-semibold">{{ $verein }} · Mitgliederportal</a>
            <div class="flex items-center gap-4">
                @auth('portal')
                    <form method="post" action="{{ route('portal.abmelden') }}">
                        @csrf
                        <button type="submit" class="-my-2 min-h-11 px-2 text-sm text-zinc-600 underline hover:text-zinc-900">Abmelden</button>
                    </form>
                @endauth
                @if ($logo)
                    <img src="{{ $logo['adresse'] }}" alt="{{ $logo['alt'] }}" class="h-12 w-auto max-w-40 object-contain">
                @endif
            </div>
        </div>
    </header>
    <main class="mx-auto w-full max-w-3xl flex-1 px-4 py-6">
        @if (session('status'))
            <p role="status" class="mb-4 rounded border border-green-300 bg-green-50 px-3 py-2 text-sm">{{ session('status') }}</p>
        @endif
        <x-fehlerliste>
            @foreach ($errors->all() as $fehler)
                <p>{{ $fehler }}</p>
            @endforeach
        </x-fehlerliste>
        {{ $slot }}
    </main>
    <x-pflichtlinks />
</body>
</html>
