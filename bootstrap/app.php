<?php

declare(strict_types=1);

use App\Formulare\Formularschutz;
use App\Http\AbgelaufenerLink;
use App\Http\Middleware\Drossel;
use App\Http\Middleware\EingabenPruefen;
use App\Http\Middleware\ProtokollBenutzer;
use App\Http\Middleware\VertrauteHosts;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::group([], __DIR__.'/../routes/portal.php');
            Route::group([], __DIR__.'/../routes/formulare.php');
            Route::group([], __DIR__.'/../routes/schnittstelle.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Wer angemeldet ist, steht in jedem Eintrag des Änderungsprotokolls.
        // Die Zwei-Faktor-Pflicht und die Abmeldung nach Inaktivität hängen an der
        // Verwaltungsoberfläche (App\Providers\Filament\VerwaltungPanelProvider).
        $middleware->web(append: [ProtokollBenutzer::class]);

        // throttle:… zählt je Zweck und Konto statt alles in einen Topf
        $middleware->alias(['throttle' => Drossel::class]);

        // NUL-Bytes und ungültiges UTF-8 enden mit 400 statt als Serverfehler in Validierung oder Datenbank (Fuzzing 30.11.2026)
        $middleware->web(prepend: [EingabenPruefen::class]);

        // Nur der Hostname aus APP_URL gilt, vor allem anderen (H1 der Sicherheitsprüfung 19.11.2026)
        $middleware->prepend(VertrauteHosts::class);

        // Vertrauenswürdige Proxys (TRUSTED_PROXIES) stehen in config/trustedproxy.php, nicht
        // hier: Bei Web-Anfragen läuft dieser Block, bevor Laravel die .env lädt, env() sähe
        // dort nur echte Umgebungsvariablen.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Bankdaten aus öffentlichen Formularen nie in der Sitzung zwischenspeichern (Datenschutz, Fachkonzept 15.4)
        $exceptions->dontFlash(['iban', 'bic', 'kontoinhaber']);

        // Abgelaufener Link aus einer E-Mail: verständliche Seite statt „403 Invalid signature“ (Portal, Formulare)
        $exceptions->render(fn (InvalidSignatureException $e, Request $request) => AbgelaufenerLink::antwort($request));

        // Öffentliches Formular länger offen als die Sitzung: ausgefülltes Formular zurück statt „419 Page Expired“ (15.4)
        $exceptions->map(TokenMismatchException::class, fn (TokenMismatchException $e): Throwable => Formularschutz::sitzungAbgelaufen(request()) ?? $e);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'portal/api/*') || $request->expectsJson(),
        );
    })->create();
