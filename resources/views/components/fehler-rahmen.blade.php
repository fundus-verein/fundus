{{-- Rahmen der Fehlerseiten: ohne Sitzung, nur eigene Ressourcen (15.4), WCAG 2.1 AA (19). Verwaltung duzt, Portal und Formulare siezen. --}}
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $titel }} – {{ $verein }}</title>
    @if ($favicon)
        <link rel="icon" href="{{ $favicon }}" type="image/png">
    @else
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @endif
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-zinc-100 text-zinc-900 antialiased flex flex-col">
    <header class="bg-white border-b border-zinc-200">
        <div class="mx-auto max-w-3xl px-4 py-3 font-semibold flex items-center justify-between gap-4">
            <span>{{ $verein }}</span>
            @if ($logo)
                <img src="{{ $logo['adresse'] }}" alt="{{ $logo['alt'] }}" class="h-12 w-auto max-w-40 object-contain">
            @endif
        </div>
    </header>
    <main class="mx-auto w-full max-w-3xl flex-1 px-4 py-6">
        <section class="max-w-md rounded bg-white p-4 shadow-sm text-sm text-zinc-700">
            <h1 class="mb-3 text-lg font-semibold text-zinc-900">{{ $titel }}</h1>
            {{ $slot }}
            @if ($wo === 'portal')
                <a href="{{ route('portal.start') }}" class="inline-block rounded bg-zinc-900 px-3 py-1.5 text-white">Zum Mitgliederportal</a>
            @elseif ($wo === 'verwaltung')
                <a href="{{ url('/verwaltung') }}" class="inline-block rounded bg-zinc-900 px-3 py-1.5 text-white">Zur Startseite</a>
            @endif
        </section>
    </main>
    @if ($wo !== 'verwaltung')
        <x-pflichtlinks />
    @endif
</body>
</html>
