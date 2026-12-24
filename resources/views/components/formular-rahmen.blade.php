{{-- Rahmen aller öffentlichen Formulare: nur eigene Ressourcen (15.4), Systemschriften, WCAG 2.1 AA (19). --}}
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $titel ?? 'Formular' }} – {{ $verein }}</title>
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
        <div class="mx-auto max-w-3xl px-4 py-3 font-semibold flex items-center justify-between gap-4">
            <span>{{ $verein }}</span>
            @if ($logo)
                <img src="{{ $logo['adresse'] }}" alt="{{ $logo['alt'] }}" class="h-12 w-auto max-w-40 object-contain">
            @endif
        </div>
    </header>
    <main class="mx-auto w-full max-w-3xl flex-1 px-4 py-6">
        <x-fehlerliste>
            {{-- Nur die Zeit passte nicht (Formularschutz): An den Angaben gibt es nichts zu prüfen --}}
            <p class="font-semibold">{{ $errors->keys() === [\App\Formulare\Formularschutz::ZEITFELD] ? 'Bitte noch einmal absenden:' : 'Bitte prüfen Sie Ihre Angaben:' }}</p>
            <ul class="list-disc pl-5">
                @foreach ($errors->all() as $fehler)
                    <li>{{ $fehler }}</li>
                @endforeach
            </ul>
        </x-fehlerliste>
        {{ $slot }}
    </main>
    <x-pflichtlinks />
</body>
</html>
