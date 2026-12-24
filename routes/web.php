<?php

declare(strict_types=1);

use App\Http\Controllers\Kalenderabo;
use App\Http\Controllers\Verwaltung\AppManifest;
use App\Http\Controllers\Verwaltung\AppSymbol;
use App\Http\Controllers\Verwaltung\OfflineSeite;
use App\Http\Controllers\Verwaltung\ServiceWorker;
use App\Portal\Portaladresse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    // Unter der eigenen Portaladresse (PORTAL_URL) führt die Startseite ins Portal
    if ($request->getHost() === Portaladresse::host()) {
        return redirect()->route('portal.start');
    }

    return view('welcome');
});

/*
 * Alte Adressen der Verwaltungsoberfläche (Navigation nach Arbeitsabläufen, 18.11.2026):
 * Lesezeichen, Links in Briefen und die Doku sollen weiter ankommen. Die Abfrageparameter
 * (Filter, Deep-Links) bleiben erhalten.
 */
$umgezogen = [
    'mitglieder/beitraege' => 'beitraege-lastschrift/beitraege',
    'mitglieder/beitragslauf' => 'beitraege-lastschrift/beitragslauf',
    'mitglieder/mahnungen' => 'beitraege-lastschrift/mahnungen',
    'mitglieder/beitrag-geaendert' => 'beitraege-lastschrift/beitrag-geaendert',
    'mitglieder/beitragssaetze' => 'beitraege-lastschrift/beitragssaetze',
    'finanzen/lastschrift' => 'beitraege-lastschrift/lastschrift',
    'finanzen/zahlungseingaenge' => 'beitraege-lastschrift/zahlungseingaenge',
];
foreach ($umgezogen as $alt => $neu) {
    Route::get("verwaltung/{$alt}", fn (Request $request) => redirect(
        url("verwaltung/{$neu}").($request->getQueryString() !== null ? '?'.$request->getQueryString() : ''),
        301,
    ));
}
// Alles Übrige aus „Finanzen“ liegt jetzt im „Kassenbuch“
Route::get('verwaltung/finanzen/{seite}', fn (Request $request, string $seite) => redirect(
    url("verwaltung/kassenbuch/{$seite}").($request->getQueryString() !== null ? '?'.$request->getQueryString() : ''),
    301,
))->where('seite', '[a-z0-9\-]+');

// Kalender-Abo (14.2): Kalenderprogramme rufen es ohne Anmeldung ab, darum ohne Sitzung und Cookies
Route::get('kalender/{token}.ics', Kalenderabo::class)->where('token', '[A-Za-z0-9]{48}')->withoutMiddleware('web')->middleware('throttle:60,1')->name('kalender.abo');

// Installierbare Verwaltung (Fachkonzept 19, E-54): Manifest, Symbole, Service Worker und die Seite „Keine Verbindung“.
// Ohne Anmeldung und ohne Sitzung: Der Browser holt Manifest und Symbole ohne Cookies; nichts davon enthält Daten,
// die nicht auch die Anmeldeseite zeigt (Vereinsname, Logo).
Route::prefix('verwaltung/app')->name('verwaltung.app.')->withoutMiddleware('web')->middleware('throttle:120,1')->group(function (): void {
    Route::get('manifest.webmanifest', AppManifest::class)->name('manifest');
    Route::get('symbol-{groesse}.png', AppSymbol::class)->whereNumber('groesse')->name('symbol');
    Route::get('symbol-{groesse}-maskable.png', AppSymbol::class)->whereNumber('groesse')->defaults('maskable', '1')->name('symbol.maskable');
    Route::get('sw.js', ServiceWorker::class)->name('service-worker');
    Route::get('offline', OfflineSeite::class)->name('offline');
});
