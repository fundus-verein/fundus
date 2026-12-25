<?php

declare(strict_types=1);

use App\Http\Controllers\Schnittstelle\Foerderantraege;
use App\Http\Middleware\EingabenPruefen;
use App\Http\Middleware\SchnittstellenToken;
use Illuminate\Support\Facades\Route;

/*
 * Schnittstelle für fremde Anwendungen (Fachkonzept 13.3; 2.12.2026). Unter /portal, weil der Reverse-Proxy der
 * Vereinswebsite nur /portal an Fundus weiterreicht und die Verwaltung nach außen gesperrt bleibt (VertrauteHosts).
 * Ohne Sitzung, Cookies und CSRF-Token: Es zählt nur das Sicherheitstoken in der Kopfzeile. Die Drosselung greift vor
 * der Tokenprüfung, damit niemand Tokens durchprobieren kann.
 */
Route::prefix('portal/api/v1')->name('schnittstelle.')
    ->middleware([EingabenPruefen::class, 'throttle:schnittstelle', SchnittstellenToken::class.':foerderantraege'])
    ->group(function (): void {
        Route::post('foerderantraege', [Foerderantraege::class, 'einreichen'])->name('foerderantraege');
        Route::get('foerderantraege/{nummer}', [Foerderantraege::class, 'stand'])->where('nummer', '[A-Za-z0-9][A-Za-z0-9._-]{0,99}')->name('foerderantrag');
        Route::get('antragsarten', [Foerderantraege::class, 'antragsarten'])->name('antragsarten');
    });
