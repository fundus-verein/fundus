{{--
    Seite „Keine Verbindung“ der installierten Verwaltung (App\Http\Controllers\Verwaltung\OfflineSeite). Der Service
    Worker zeigt sie, wenn beim Öffnen einer Seite das Netz fehlt. Ganz ohne Daten und ohne Skripte von außen; Stil inline,
    weil die übrigen Dateien ohne Netz eventuell fehlen.
--}}
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="{{ \App\Http\Controllers\Verwaltung\AppManifest::FARBE }}">
    <title>Keine Verbindung · Fundus</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: Inter, system-ui, sans-serif; background: #f9fafb; color: #111827; }
        main { max-width: 28rem; padding: 2rem; text-align: center; }
        h1 { font-size: 1.25rem; margin: 1rem 0 .5rem; }
        p { color: #4b5563; line-height: 1.5; margin: 0 0 1.25rem; }
        button { font: inherit; padding: .5rem 1rem; border: 0; border-radius: .5rem; background: #0f766e; color: #fff; cursor: pointer; }
        button:focus-visible { outline: 2px solid #0f766e; outline-offset: 2px; }
        @media (prefers-color-scheme: dark) { body { background: #111827; color: #f9fafb; } p { color: #9ca3af; } }
    </style>
</head>
<body>
    <main>
        <svg width="48" height="48" viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" rx="7" fill="#0f766e"/><path d="M10 7h13v4h-8.5v4H21v4h-6.5v6H10z" fill="#fff"/></svg>
        <h1>Keine Verbindung zum Server</h1>
        <p>Fundus arbeitet nur mit Verbindung, damit alle dieselben, aktuellen Daten sehen. Bitte Netz oder WLAN prüfen und dann neu laden.</p>
        <button type="button" onclick="location.reload()">Neu laden</button>
    </main>
</body>
</html>
