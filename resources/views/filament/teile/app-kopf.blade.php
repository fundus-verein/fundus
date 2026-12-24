{{--
    Installierbare Verwaltung (Fachkonzept 19, E-54): Manifest, Farbe der Titelleiste und Symbol für den Startbildschirm
    (iPhone/iPad, Safari am Mac). Alles vom eigenen Server (App\Http\Controllers\Verwaltung). Den Service Worker meldet
    resources/js/verwaltung.js an.
--}}
<link rel="manifest" href="{{ route('verwaltung.app.manifest', absolute: false) }}">
<meta name="theme-color" content="{{ \App\Http\Controllers\Verwaltung\AppManifest::FARBE }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Fundus">
<link rel="apple-touch-icon" href="{{ \App\Http\Controllers\Verwaltung\AppSymbol::adresse(180, logoVersion: once(fn () => \App\Kommunikation\Erscheinungsbild::logoVersion(now()->toDateString()))) }}">
